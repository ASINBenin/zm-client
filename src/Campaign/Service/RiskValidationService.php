<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use Monarc\Core\Exception\Exception;
use Monarc\Core\Service\ConnectedUserService;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\CampaignValidation;
use Monarc\FrontOffice\Entity\Instance;
use Monarc\FrontOffice\Entity\User;
use Monarc\FrontOffice\Entity\UserRole;
use Monarc\FrontOffice\Table\CampaignTable;
use Monarc\FrontOffice\Table\CampaignValidationTable;
use Monarc\FrontOffice\Table\InstanceRiskOpTable;
use Monarc\FrontOffice\Table\InstanceRiskTable;
use Monarc\FrontOffice\Table\InstanceTable;

/**
 * Validation, par l'administrateur de campagne, des valeurs qui calculent un risque : probabilité et vulnérabilité
 * d'un risque, impacts C, I, D d'un actif. L'entité ne peut plus les modifier ; seul l'administrateur dévalide.
 * Le traitement, les recommandations et l'acceptation résiduelle restent libres.
 */
class RiskValidationService
{
    private ?User $connectedUser;

    public function __construct(
        private CampaignValidationTable $campaignValidationTable,
        private CampaignTable $campaignTable,
        private InstanceRiskTable $instanceRiskTable,
        private InstanceRiskOpTable $instanceRiskOpTable,
        private InstanceTable $instanceTable,
        ConnectedUserService $connectedUserService
    ) {
        /** @var User|null $connectedUser */
        $connectedUser = $connectedUserService->getConnectedUser();
        $this->connectedUser = $connectedUser;
    }

    public function getValidations(Anr $anr): array
    {
        if ($this->campaignTable->findOneByAnr($anr) === null) {
            return [];
        }

        return array_map(static fn (CampaignValidation $validation) => [
            'targetType' => $validation->getTargetType(),
            'targetId' => $validation->getTargetId(),
            'validatedBy' => $validation->getValidatedBy(),
            'validatedAt' => $validation->getCreatedAt()->format('d/m/Y H:i'),
        ], $this->campaignValidationTable->findByAnr($anr));
    }

    public function validate(Anr $anr, array $data): void
    {
        [$targetType, $targetId] = $this->getValidatedTarget($anr, $data);
        if ($this->campaignValidationTable->findOneByTarget($anr, $targetType, $targetId) !== null) {
            return;
        }

        $this->campaignValidationTable->save((new CampaignValidation())
            ->setAnr($anr)
            ->setTarget($targetType, $targetId)
            ->setValidatedBy(trim($this->connectedUser->getFirstname() . ' ' . $this->connectedUser->getLastname()))
            ->setCreator($this->connectedUser->getEmail()));
    }

    public function unvalidate(Anr $anr, array $data): void
    {
        [$targetType, $targetId] = $this->getValidatedTarget($anr, $data);
        $validation = $this->campaignValidationTable->findOneByTarget($anr, $targetType, $targetId);
        if ($validation !== null) {
            $this->campaignValidationTable->remove($validation);
        }
    }

    /**
     * Probabilité, vulnérabilité (ou valeurs d'un risque opérationnel) d'un risque bloqué : refusé à l'entité.
     */
    public function assertRiskValuesEditable(Anr $anr, int $riskType, int $riskId): void
    {
        if ($this->isCampaignAdmin()
            || !$this->campaignValidationTable->existsForTargets($anr, $riskType, [$riskId])
        ) {
            return;
        }

        throw new Exception('Ce risque a été bloqué par l\'administrateur de campagne : les valeurs qui '
            . 'calculent le risque ne sont plus modifiables.', 412);
    }

    /**
     * Impacts d'un actif : refusé à l'entité si l'actif, un actif qui en hérite ou une autre instance du même
     * actif global a ses impacts bloqués.
     */
    public function assertInstanceImpactsEditable(Instance $instance): void
    {
        if ($this->isCampaignAdmin()) {
            return;
        }

        /** @var Anr $anr */
        $anr = $instance->getAnr();
        $instances = [$instance];
        if ($instance->getObject()->isScopeGlobal()) {
            $instances = $this->instanceTable->findByAnrAndObject($anr, $instance->getObject());
        }
        $instanceIds = [];
        foreach ($instances as $affectedInstance) {
            $instanceIds = array_merge($instanceIds, $this->getInstanceAndDescendantIds($affectedInstance));
        }

        if ($this->campaignValidationTable->existsForTargets(
            $anr,
            CampaignValidation::INSTANCE_IMPACTS,
            array_values(array_unique($instanceIds))
        )) {
            throw new Exception('Les impacts de cet actif ont été bloqués par l\'administrateur de campagne : '
                . 'ils ne sont plus modifiables.', 412);
        }
    }

    private function isCampaignAdmin(): bool
    {
        // Tâches sans utilisateur connecté (duplication, synchronisation) : jamais bloquées
        return $this->connectedUser === null || $this->connectedUser->hasRole(UserRole::REVIEWER);
    }

    /**
     * @return int[]
     */
    private function getInstanceAndDescendantIds(Instance $instance): array
    {
        $ids = [$instance->getId()];
        foreach ($instance->getChildren() as $child) {
            $ids = array_merge($ids, $this->getInstanceAndDescendantIds($child));
        }

        return $ids;
    }

    /**
     * @return array{0: int, 1: int} type et identifiant d'une cible de l'analyse de campagne
     */
    private function getValidatedTarget(Anr $anr, array $data): array
    {
        if ($this->connectedUser === null || !$this->connectedUser->hasRole(UserRole::REVIEWER)) {
            throw new Exception('Seul l\'administrateur de campagne peut bloquer ou débloquer.', 412);
        }
        if ($this->campaignTable->findOneByAnr($anr) === null) {
            throw new Exception('La validation ne concerne que les analyses de campagne.', 412);
        }

        $targetType = (int)($data['targetType'] ?? 0);
        $targetId = (int)($data['targetId'] ?? 0);
        $target = match ($targetType) {
            CampaignValidation::INFORMATION_RISK => $this->instanceRiskTable->findByIdAndAnr($targetId, $anr, false),
            CampaignValidation::OPERATIONAL_RISK => $this->instanceRiskOpTable->findByIdAndAnr($targetId, $anr, false),
            CampaignValidation::INSTANCE_IMPACTS => $this->instanceTable->findByIdAndAnr($targetId, $anr, false),
            default => null,
        };
        if ($target === null) {
            throw new Exception('Élément introuvable dans cette analyse.', 412);
        }

        return [$targetType, $targetId];
    }
}
