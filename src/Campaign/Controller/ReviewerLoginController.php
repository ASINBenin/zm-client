<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Controller;

use Laminas\Mvc\Controller\AbstractActionController;
use Monarc\Core\Exception\Exception;
use Monarc\FrontOffice\Campaign\Service\ReviewerLoginService;
use Throwable;

/**
 * Lien signé du BO : ouvre la session du relecteur, puis la page de fin de connexion du front l'amène sur l'analyse.
 */
class ReviewerLoginController extends AbstractActionController
{
    public function __construct(private ReviewerLoginService $reviewerLoginService)
    {
    }

    public function indexAction()
    {
        try {
            $login = $this->reviewerLoginService->login((string)$this->params()->fromQuery('link', ''));
            $query = http_build_query([
                'token' => $login['token'],
                'uid' => $login['userId'],
                'anr' => $login['anrId'],
            ]);
        } catch (Exception $e) {
            $query = http_build_query(['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            error_log('Reviewer login failed: ' . $e->getMessage());
            $query = http_build_query(['error' => 'Échec de la connexion du relecteur.']);
        }

        return $this->redirect()->toUrl($this->getLandingUrl() . '?' . $query);
    }

    // Page du front qui termine la connexion, sous le préfixe de l'entité (/anip/...)
    private function getLandingUrl(): string
    {
        $prefix = trim((string)($_SERVER['HTTP_X_FORWARDED_PREFIX'] ?? ''), '/');

        return ($prefix === '' ? '' : '/' . $prefix) . '/#/sso-landing';
    }
}
