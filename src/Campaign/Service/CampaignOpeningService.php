<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use DateTimeImmutable;
use Monarc\Core\Service\ConfigService;
use Monarc\FrontOffice\Campaign\Exception\BoApiException;
use Monarc\FrontOffice\Campaign\Provider\BoApiProvider;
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
        private ConfigService $configService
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
            $campaign->setAnr($this->anrService->createBasedOnModel([
                'label' => $campaign->getLabel(),
                'description' => (string)$campaign->getDescription(),
                'model' => $campaign->getModelId(),
                'language' => $this->configService->getLanguage()['defaultLanguageIndex'],
            ], $this->getAdministrators()));
            $this->campaignTable->save($campaign);
        } catch (Throwable $e) {
            error_log(sprintf('Campaign %d: analysis creation failed: %s', $campaign->getId(), $e->getMessage()));

            return false;
        }

        return true;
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
