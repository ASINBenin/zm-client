<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use DateTimeImmutable;
use Monarc\Core\Service\ConfigService;
use Monarc\FrontOffice\Campaign\Exception\BoApiException;
use Monarc\FrontOffice\Campaign\Provider\BoApiProvider;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\Campaign;
use Monarc\FrontOffice\Entity\User;
use Monarc\FrontOffice\Entity\UserRole;
use Monarc\FrontOffice\Exception\InvalidConfigurationException;
use Monarc\FrontOffice\Service\AnrService;
use Monarc\FrontOffice\Table\CampaignTable;
use Monarc\FrontOffice\Table\UserTable;
use Throwable;

/**
 * Ouverture des campagnes dans l'entité, sans action de sa part : à la date de début, l'analyse est créée à partir du
 * modèle de la campagne, avec tous les droits pour les administrateurs, puis le BO en est informé.
 */
class CampaignOpeningService
{
    public function __construct(
        private CampaignTable $campaignTable,
        private UserTable $userTable,
        private AnrService $anrService,
        private BoApiProvider $boApiProvider,
        private ConfigService $configService,
        private CampaignReviewerService $campaignReviewerService,
        private CampaignModelAssetsService $campaignModelAssetsService
    ) {
    }

    /**
     * Répétable : une analyse dont la création a échoué, ou un BO injoignable, est repris au passage suivant.
     *
     * @return int Nombre d'analyses créées.
     */
    public function openStartedCampaigns(): int
    {
        $today = new DateTimeImmutable('today');
        $openedCount = 0;
        foreach ($this->campaignTable->findAllByStartDateDesc() as $campaign) {
            if ($campaign->isClosed() || $today < $campaign->getStartDate()) {
                continue;
            }
            if ($campaign->getAnr() === null) {
                if (!$this->createAnalysis($campaign)) {
                    continue;
                }
                $openedCount++;
            }
            if ($campaign->getParticipationStatus() !== Campaign::PARTICIPATION_STATUS_PARTICIPATING) {
                $this->informBo($campaign);
            }
        }

        return $openedCount;
    }

    private function createAnalysis(Campaign $campaign): bool
    {
        try {
            $data = [
                'label' => $campaign->getLabel(),
                'description' => (string)$campaign->getDescription(),
            ];
            $previousCampaign = $this->findPreviousCampaign($campaign);
            $campaign->setAnr($previousCampaign !== null
                ? $this->restartFromPreviousAnalysis($campaign, $previousCampaign, $data)
                : $this->anrService->createBasedOnModel($data + [
                    'model' => $campaign->getModelId(),
                    'language' => $this->configService->getLanguage()['defaultLanguageIndex'],
                ], $this->getAdministrators()));
            $this->campaignTable->save($campaign);
            $this->campaignReviewerService->applyReviewers($campaign);
        } catch (Throwable $e) {
            error_log(sprintf('Campaign %d: analysis creation failed: %s', $campaign->getId(), $e->getMessage()));

            return false;
        }

        return true;
    }

    /**
     * Campagne d'origine où l'entité a une analyse ; aucune si elle n'y participait pas ou l'a supprimée.
     */
    private function findPreviousCampaign(Campaign $campaign): ?Campaign
    {
        $previousBoCampaignId = $campaign->getPreviousBoCampaignId();
        $previousCampaign = $previousBoCampaignId === null
            ? null
            : $this->campaignTable->findOneByBoCampaignId($previousBoCampaignId);

        return $previousCampaign?->getAnr() === null ? null : $previousCampaign;
    }

    /**
     * Analyse de l'année précédente reprise avec ses évaluations, qui reste intacte. Les étapes de la méthode sont à
     * valider de nouveau. Si le modèle a été complété, ses nouveaux actifs sont ajoutés ; en cas d'échec, la copie est
     * supprimée pour être refaite au passage suivant.
     */
    private function restartFromPreviousAnalysis(Campaign $campaign, Campaign $previousCampaign, array $data): Anr
    {
        $anr = $this->anrService->duplicateAnr($previousCampaign->getAnr(), $data, false, $this->getAdministrators());
        $anr->resetMethodSteps();
        if ($previousCampaign->getModelId() !== $campaign->getModelId()) {
            try {
                $this->campaignModelAssetsService->addNewModelAssets($anr, $campaign->getModelId());
            } catch (Throwable $e) {
                $this->anrService->delete($anr);

                throw $e;
            }
        }

        return $anr;
    }

    private function informBo(Campaign $campaign): void
    {
        try {
            $campaign->setParticipationStatus($this->boApiProvider->participate($campaign->getBoCampaignId()));
            $this->campaignTable->save($campaign);
        } catch (BoApiException|InvalidConfigurationException $e) {
            error_log(sprintf('Campaign %d: BackOffice not informed: %s', $campaign->getId(), $e->getMessage()));
        }
    }

    /**
     * @return User[]
     */
    private function getAdministrators(): array
    {
        return array_values(array_filter(
            $this->userTable->findAll(),
            static fn (User $user) => $user->isActive() && $user->hasRole(UserRole::SUPER_ADMIN_FO)
        ));
    }
}
