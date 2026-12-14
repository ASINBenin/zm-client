<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Table;

use Doctrine\ORM\EntityManager;
use Monarc\Core\Table\AbstractTable;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\CampaignValidation;

class CampaignValidationTable extends AbstractTable
{
    public function __construct(EntityManager $entityManager, string $entityName = CampaignValidation::class)
    {
        parent::__construct($entityManager, $entityName);
    }

    public function findOneByTarget(Anr $anr, int $targetType, int $targetId): ?CampaignValidation
    {
        return $this->getRepository()->findOneBy(
            ['anr' => $anr, 'targetType' => $targetType, 'targetId' => $targetId]
        );
    }

    /**
     * @param int[] $targetIds
     */
    public function existsForTargets(Anr $anr, int $targetType, array $targetIds): bool
    {
        return $targetIds !== [] && (int)$this->getRepository()->createQueryBuilder('cv')
            ->select('COUNT(cv.id)')
            ->where('cv.anr = :anr')
            ->andWhere('cv.targetType = :targetType')
            ->andWhere('cv.targetId IN (:targetIds)')
            ->setParameter('anr', $anr)
            ->setParameter('targetType', $targetType)
            ->setParameter('targetIds', $targetIds)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
