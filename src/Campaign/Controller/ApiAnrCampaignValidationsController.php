<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Controller;

use Monarc\Core\Controller\Handler\AbstractRestfulControllerRequestHandler;
use Monarc\Core\Controller\Handler\ControllerRequestResponseHandlerTrait;
use Monarc\FrontOffice\Campaign\Service\RiskValidationService;
use Monarc\FrontOffice\Entity\Anr;

/**
 * Validations de l'analyse de campagne : la liste pour tous, la validation pour l'administrateur de campagne.
 */
class ApiAnrCampaignValidationsController extends AbstractRestfulControllerRequestHandler
{
    use ControllerRequestResponseHandlerTrait;

    public function __construct(private RiskValidationService $riskValidationService)
    {
    }

    public function getList()
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');

        return $this->getPreparedJsonResponse(['validations' => $this->riskValidationService->getValidations($anr)]);
    }

    public function create($data)
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');
        $this->riskValidationService->validate($anr, $data);

        return $this->getSuccessfulJsonResponse();
    }
}
