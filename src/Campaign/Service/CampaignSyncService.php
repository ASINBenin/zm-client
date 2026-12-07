<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use DateTimeImmutable;
use Monarc\FrontOffice\Campaign\Provider\BoApiProvider;
use Monarc\FrontOffice\Entity\Campaign;
use Monarc\FrontOffice\Entity\CampaignNotification;
use Monarc\FrontOffice\Table\CampaignNotificationTable;
use Monarc\FrontOffice\Table\CampaignTable;

class CampaignSyncService
{
    /**
     * Marge de relecture : les écritures sont idempotentes, alors qu'une modification validée dans le BO
     * juste avant l'heure qu'il renvoie pourrait sinon n'être jamais reçue.
     */
    private const SINCE_MARGIN_SECONDS = 60;

    public function __construct(
        private BoApiProvider $boApiProvider,
        private CampaignTable $campaignTable,
        private CampaignNotificationTable $campaignNotificationTable,
        private CampaignReviewerService $campaignReviewerService
    ) {
    }

    /**
     * Récupère auprès du BO les campagnes créées ou modifiées depuis la dernière synchronisation.
     *
     * @return int Nombre de campagnes enregistrées.
     */
    public function sync(): int
    {
        $lastSyncedAt = $this->campaignTable->findLastSyncedAt();
        $since = $lastSyncedAt === null
            ? null
            : (new DateTimeImmutable())->setTimestamp($lastSyncedAt - self::SINCE_MARGIN_SECONDS);

        $response = $this->boApiProvider->getCampaigns($since);
        $syncedAt = $response['serverTime']->getTimestamp();
        foreach ($response['campaigns'] as $boCampaign) {
            $this->saveCampaign($boCampaign, $syncedAt);
        }
        $this->campaignTable->flush();
        // Toutes les campagnes, même inchangées : un administrateur désactivé dans le BO perd ses accès partout
        $campaigns = $this->campaignTable->findAll();
        foreach ($campaigns as $campaign) {
            $campaign->setReviewers($response['campaignManagers']);
        }
        $this->campaignTable->flush();
        foreach ($campaigns as $campaign) {
            $this->campaignReviewerService->applyReviewers($campaign);
        }

        return \count($response['campaigns']);
    }

    private function saveCampaign(array $boCampaign, int $syncedAt): void
    {
        $campaign = $this->campaignTable->findOneByBoCampaignId($boCampaign['id'])
            ?? (new Campaign($boCampaign['id']))->setCreator('BO');
        $endDate = $this->toDate($boCampaign['endDate']);
        if ($campaign->getId() !== null && $endDate > $campaign->getEndDate()) {
            // Une fin repoussée relance le compte à rebours : les relances J-7 et J-1 repartiront
            $this->campaignNotificationTable->removeSent(
                $campaign->getBoCampaignId(),
                [CampaignNotification::TYPE_REPORT_J7, CampaignNotification::TYPE_REPORT_J1]
            );
        }

        $campaign->setLabel($boCampaign['label'])
            ->setDescription($boCampaign['description'])
            ->setModelId($boCampaign['modelId'])
            ->setPreviousBoCampaignId($boCampaign['previousCampaignId'] ?? null)
            ->setStatus($boCampaign['status'])
            ->setParticipationStatus($boCampaign['participation']['status'])
            ->setDates($this->toDate($boCampaign['startDate']), $endDate)
            ->setIsSignatureRequired($boCampaign['isSignatureRequired'])
            ->setSyncedAt($syncedAt)
            ->setUpdater('BO');
        // L'entité ne peut pas renommer l'analyse d'une campagne : elle suit le BO
        $campaign->getAnr()?->setLabel($campaign->getLabel());

        $this->campaignTable->save($campaign, false);
    }

    private function toDate(string $value): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    }
}
