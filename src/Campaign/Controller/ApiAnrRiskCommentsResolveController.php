<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Controller;

use Monarc\Core\Controller\Handler\AbstractRestfulControllerRequestHandler;
use Monarc\Core\Controller\Handler\ControllerRequestResponseHandlerTrait;
use Monarc\FrontOffice\Campaign\Service\RiskCommentService;
use Monarc\FrontOffice\Entity\Anr;

/**
 * L'administrateur de campagne marque comme résolus les échanges en cours sur un risque.
 */
class ApiAnrRiskCommentsResolveController extends AbstractRestfulControllerRequestHandler
{
    use ControllerRequestResponseHandlerTrait;

    public function __construct(private RiskCommentService $riskCommentService)
    {
    }

    public function create($data)
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');
        $this->riskCommentService->resolve($anr, $data);

        return $this->getSuccessfulJsonResponse();
    }
}
