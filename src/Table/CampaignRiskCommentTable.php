<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Table;

use Doctrine\ORM\EntityManager;
use Monarc\Core\Table\AbstractTable;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\CampaignRiskComment;

class CampaignRiskCommentTable extends AbstractTable
{
    public function __construct(EntityManager $entityManager, string $entityName = CampaignRiskComment::class)
    {
        parent::__construct($entityManager, $entityName);
    }

    /**
     * Messages d'un risque, du plus ancien au plus récent.
     *
     * @return CampaignRiskComment[]
     */
    public function findByAnrAndRisk(Anr $anr, int $riskType, int $riskId): array
    {
        return $this->getRepository()->findBy(
            ['anr' => $anr, 'riskType' => $riskType, 'riskId' => $riskId],
            ['id' => 'ASC']
        );
    }

    /**
     * @return CampaignRiskComment[]
     */
    public function findUnresolvedByAnrAndRisk(Anr $anr, int $riskType, int $riskId): array
    {
        return $this->getRepository()->findBy(
            ['anr' => $anr, 'riskType' => $riskType, 'riskId' => $riskId, 'resolvedAt' => null]
        );
    }

    /**
     * Nombre de messages non résolus par risque de l'analyse.
     *
     * @return array{riskType: int, riskId: int, unresolved: int}[]
     */
    public function countUnresolvedByAnr(Anr $anr): array
    {
        return array_map(
            static fn (array $row) => [
                'riskType' => (int)$row['riskType'],
                'riskId' => (int)$row['riskId'],
                'unresolved' => (int)$row['unresolved'],
            ],
            $this->getRepository()->createQueryBuilder('c')
                ->select('c.riskType, c.riskId, COUNT(c.id) AS unresolved')
                ->where('c.anr = :anr')
                ->andWhere('c.resolvedAt IS NULL')
                ->setParameter('anr', $anr)
                ->groupBy('c.riskType, c.riskId')
                ->getQuery()
                ->getArrayResult()
        );
    }
}
