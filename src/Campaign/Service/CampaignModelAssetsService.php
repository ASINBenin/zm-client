<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use Monarc\Core\Entity\InstanceSuperClass;
use Monarc\Core\Entity\Model;
use Monarc\Core\Service\Export\ObjectExportService as CoreObjectExportService;
use Monarc\Core\Table\ModelTable as CoreModelTable;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\Instance;
use Monarc\FrontOffice\Entity\MonarcObject;
use Monarc\FrontOffice\Import\Service\ObjectImportService;
use Monarc\FrontOffice\Service\AnrInstanceService;
use Monarc\FrontOffice\Table\InstanceTable;
use Monarc\FrontOffice\Table\MonarcObjectTable;

/**
 * Analyse reprise de la campagne précédente, alors que l'ASIN a complété une copie du modèle : les actifs de premier
 * niveau du nouveau modèle absents de l'analyse y sont ajoutés, sans évaluation. Rien n'est retiré, l'entité garde
 * son travail.
 */
class CampaignModelAssetsService
{
    public function __construct(
        private CoreModelTable $coreModelTable,
        private CoreObjectExportService $coreObjectExportService,
        private ObjectImportService $objectImportService,
        private AnrInstanceService $anrInstanceService,
        private InstanceTable $instanceTable,
        private MonarcObjectTable $monarcObjectTable
    ) {
    }

    /**
     * @return int Nombre d'actifs ajoutés.
     */
    public function addNewModelAssets(Anr $anr, int $modelId): int
    {
        $presentObjectUuids = array_map(
            static fn (Instance $instance) => $instance->getObject()->getUuid(),
            $this->instanceTable->findRootInstancesByAnrAndOrderByPosition($anr)
        );

        $addedCount = 0;
        foreach ($this->getModelRootInstances($modelId) as $modelInstance) {
            $modelObject = $modelInstance->getObject();
            if (\in_array($modelObject->getUuid(), $presentObjectUuids, true)) {
                continue;
            }

            /** @var MonarcObject|null $object */
            $object = $this->monarcObjectTable->findByUuidAndAnr($modelObject->getUuid(), $anr, false);
            if ($object === null) {
                // Même import que depuis la bibliothèque commune, sans le contrôle d'accès au modèle : c'est celui
                // de la campagne
                $object = $this->objectImportService->importFromArray(
                    $anr,
                    $this->coreObjectExportService->prepareExportData($modelObject)
                );
            }
            $this->anrInstanceService->instantiateObjectToAnr($anr, ['object' => $object], true);
            $presentObjectUuids[] = $modelObject->getUuid();
            $addedCount++;
        }

        return $addedCount;
    }

    /**
     * @return InstanceSuperClass[] Dans l'ordre de l'arbre du modèle.
     */
    private function getModelRootInstances(int $modelId): array
    {
        /** @var Model $model */
        $model = $this->coreModelTable->findById($modelId);
        $rootInstances = array_filter(
            $model->getAnr()->getInstances()->toArray(),
            static fn (InstanceSuperClass $instance) => $instance->isRoot()
        );
        usort(
            $rootInstances,
            static fn (InstanceSuperClass $a, InstanceSuperClass $b) => $a->getPosition() <=> $b->getPosition()
        );

        return $rootInstances;
    }
}
