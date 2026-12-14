<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Controller;

use Monarc\Core\Controller\Handler\AbstractRestfulControllerRequestHandler;
use Monarc\Core\Controller\Handler\ControllerRequestResponseHandlerTrait;
use Monarc\FrontOffice\Campaign\Service\RiskCommentService;
use Monarc\FrontOffice\Entity\Anr;

/**
 * Échanges sur un risque de l'analyse de campagne. Sans risque précisé, la liste donne les messages non résolus
 * par risque.
 */
class ApiAnrRiskCommentsController extends AbstractRestfulControllerRequestHandler
{
    use ControllerRequestResponseHandlerTrait;

    public function __construct(private RiskCommentService $riskCommentService)
    {
    }

    public function getList()
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');
        $riskId = (int)$this->params()->fromQuery('riskId', 0);
        if ($riskId === 0) {
            return $this->getPreparedJsonResponse(['unresolved' => $this->riskCommentService->getUnresolvedCounts($anr)]);
        }

        return $this->getPreparedJsonResponse(['comments' => $this->riskCommentService->getComments($anr, [
            'riskType' => (int)$this->params()->fromQuery('riskType', 0),
            'riskId' => $riskId,
        ])]);
    }

    public function create($data)
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');

        return $this->getPreparedJsonResponse($this->riskCommentService->addComment($anr, $data));
    }
}
