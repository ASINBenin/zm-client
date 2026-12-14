<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Controller;

use Monarc\Core\Controller\Handler\AbstractRestfulControllerRequestHandler;
use Monarc\Core\Controller\Handler\ControllerRequestResponseHandlerTrait;
use Monarc\FrontOffice\Campaign\Service\RiskValidationService;
use Monarc\FrontOffice\Entity\Anr;

/**
 * L'administrateur de campagne dévalide un risque ou les impacts d'un actif.
 */
class ApiAnrCampaignValidationsRemoveController extends AbstractRestfulControllerRequestHandler
{
    use ControllerRequestResponseHandlerTrait;

    public function __construct(private RiskValidationService $riskValidationService)
    {
    }

    public function create($data)
    {
        /** @var Anr $anr */
        $anr = $this->getRequest()->getAttribute('anr');
        $this->riskValidationService->unvalidate($anr, $data);

        return $this->getSuccessfulJsonResponse();
    }
}
