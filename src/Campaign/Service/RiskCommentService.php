<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use Monarc\Core\Exception\Exception;
use Monarc\Core\Service\ConnectedUserService;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\AnrHistory;
use Monarc\FrontOffice\Entity\CampaignRiskComment;
use Monarc\FrontOffice\Entity\User;
use Monarc\FrontOffice\Entity\UserRole;
use Monarc\FrontOffice\Table\CampaignRiskCommentTable;
use Monarc\FrontOffice\Table\CampaignTable;
use Monarc\FrontOffice\Table\InstanceRiskOpTable;
use Monarc\FrontOffice\Table\InstanceRiskTable;

/**
 * Échanges entre l'administrateur de campagne et l'entité, risque par risque, dans l'analyse d'une campagne.
 * Les messages ne modifient pas l'analyse ; seul l'administrateur de campagne les marque résolus.
 */
class RiskCommentService
{
    private const MAX_LENGTH = 5000;

    private User $connectedUser;

    public function __construct(
        private CampaignRiskCommentTable $campaignRiskCommentTable,
        private CampaignTable $campaignTable,
        private InstanceRiskTable $instanceRiskTable,
        private InstanceRiskOpTable $instanceRiskOpTable,
        ConnectedUserService $connectedUserService
    ) {
        /** @var User $connectedUser */
        $connectedUser = $connectedUserService->getConnectedUser();
        $this->connectedUser = $connectedUser;
    }

    /**
     * Nombre de messages non résolus par risque, pour les pastilles des listes de risques.
     */
    public function getUnresolvedCounts(Anr $anr): array
    {
        if ($this->campaignTable->findOneByAnr($anr) === null) {
            return [];
        }

        return $this->campaignRiskCommentTable->countUnresolvedByAnr($anr);
    }

    public function getComments(Anr $anr, array $query): array
    {
        [$riskType, $riskId] = $this->getValidatedRisk($anr, $query);

        return array_map(
            fn (CampaignRiskComment $comment) => $this->prepareComment($comment),
            $this->campaignRiskCommentTable->findByAnrAndRisk($anr, $riskType, $riskId)
        );
    }

    public function addComment(Anr $anr, array $data): array
    {
        [$riskType, $riskId] = $this->getValidatedRisk($anr, $data);
        $content = trim((string)($data['content'] ?? ''));
        if ($content === '') {
            throw new Exception('Le message est vide.', 412);
        }
        if (mb_strlen($content) > self::MAX_LENGTH) {
            throw new Exception(sprintf('Le message dépasse %d caractères.', self::MAX_LENGTH), 412);
        }

        $comment = (new CampaignRiskComment())
            ->setAnr($anr)
            ->setRisk($riskType, $riskId)
            ->setContent($content)
            ->setAuthorName(trim($this->connectedUser->getFirstname() . ' ' . $this->connectedUser->getLastname()))
            ->setFromCampaignAdmin($this->connectedUser->hasRole(UserRole::REVIEWER))
            ->setCreator($this->connectedUser->getEmail());
        $this->campaignRiskCommentTable->save($comment);

        return $this->prepareComment($comment);
    }

    /**
     * Clôt les échanges en cours sur le risque ; un nouveau message les rouvre.
     */
    public function resolve(Anr $anr, array $data): void
    {
        if (!$this->connectedUser->hasRole(UserRole::REVIEWER)) {
            throw new Exception('Seul l\'administrateur de campagne peut marquer les échanges comme résolus.', 412);
        }
        [$riskType, $riskId] = $this->getValidatedRisk($anr, $data);

        $resolvedBy = trim($this->connectedUser->getFirstname() . ' ' . $this->connectedUser->getLastname());
        foreach ($this->campaignRiskCommentTable->findUnresolvedByAnrAndRisk($anr, $riskType, $riskId) as $comment) {
            $this->campaignRiskCommentTable->save($comment->resolve($resolvedBy), false);
        }
        $this->campaignRiskCommentTable->flush();
    }

    /**
     * @return array{0: int, 1: int} type et identifiant d'un risque de l'analyse, qui doit appartenir à une campagne
     */
    private function getValidatedRisk(Anr $anr, array $data): array
    {
        if ($this->campaignTable->findOneByAnr($anr) === null) {
            throw new Exception('Les échanges ne concernent que les analyses de campagne.', 412);
        }

        $riskType = (int)($data['riskType'] ?? 0);
        $riskId = (int)($data['riskId'] ?? 0);
        $risk = match ($riskType) {
            AnrHistory::INFORMATION_RISK => $this->instanceRiskTable->findByIdAndAnr($riskId, $anr, false),
            AnrHistory::OPERATIONAL_RISK => $this->instanceRiskOpTable->findByIdAndAnr($riskId, $anr, false),
            default => null,
        };
        if ($risk === null) {
            throw new Exception('Risque introuvable dans cette analyse.', 412);
        }

        return [$riskType, $riskId];
    }

    private function prepareComment(CampaignRiskComment $comment): array
    {
        return [
            'id' => $comment->getId(),
            'content' => $comment->getContent(),
            'authorName' => $comment->getAuthorName(),
            'fromCampaignAdmin' => $comment->isFromCampaignAdmin(),
            'mine' => $comment->getCreator() === $this->connectedUser->getEmail(),
            'createdDate' => $comment->getCreatedAt()->format('d/m/Y'),
            'createdTime' => $comment->getCreatedAt()->format('H:i'),
            'resolvedAt' => $comment->getResolvedAt()?->format('d/m/Y H:i'),
            'resolvedBy' => $comment->getResolvedBy(),
        ];
    }
}
