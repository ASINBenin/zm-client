<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Monarc\FrontOffice\Campaign\Exception\BoApiException;
use Monarc\FrontOffice\Campaign\Provider\BoApiProvider;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Exception\InvalidConfigurationException;
use Monarc\FrontOffice\Table\CampaignTable;
use Monarc\FrontOffice\Table\InstanceRiskOpTable;
use Monarc\FrontOffice\Table\InstanceRiskTable;

/**
 * Avancement des analyses des campagnes ouvertes, remonté au BO pour le suivi : nombre de risques évalués et date de
 * la dernière modification, sans aucune donnée de l'analyse.
 */
class CampaignProgressService
{
    public function __construct(
        private CampaignTable $campaignTable,
        private InstanceRiskTable $instanceRiskTable,
        private InstanceRiskOpTable $instanceRiskOpTable,
        private BoApiProvider $boApiProvider
    ) {
    }

    /**
     * Un BO injoignable n'arrête pas les autres campagnes ; il sera informé au passage suivant.
     *
     * @return int Nombre de campagnes dont l'avancement a été remonté.
     */
    public function reportProgress(): int
    {
        $reportedCount = 0;
        foreach ($this->campaignTable->findAllByStartDateDesc() as $campaign) {
            $anr = $campaign->getAnr();
            if ($anr === null || $campaign->isClosed()) {
                continue;
            }
            try {
                $this->boApiProvider->reportProgress($campaign->getBoCampaignId(), $this->getProgress($anr));
                $reportedCount++;
            } catch (BoApiException|InvalidConfigurationException $e) {
                error_log(sprintf('Campaign %d: progress not reported: %s', $campaign->getId(), $e->getMessage()));
            }
        }

        return $reportedCount;
    }

    private function getProgress(Anr $anr): array
    {
        $risks = $this->instanceRiskTable->getEvaluationProgress($anr);
        $operationalRisks = $this->instanceRiskOpTable->getEvaluationProgress($anr);
        $activityDates = array_filter([
            $anr->getUpdatedAt()?->format('Y-m-d H:i:s'),
            $risks['lastUpdatedAt'],
            $operationalRisks['lastUpdatedAt'],
        ]);

        return [
            'risksCount' => $risks['total'] + $operationalRisks['total'],
            'evaluatedRisksCount' => $risks['evaluated'] + $operationalRisks['evaluated'],
            'analysisCreatedAt' => $anr->getCreatedAt()->format(DateTimeInterface::ATOM),
            'lastActivityAt' => $activityDates === []
                ? null
                : (new DateTimeImmutable(max($activityDates)))->format(DateTimeInterface::ATOM),
        ];
    }
}
