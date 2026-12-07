<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use Doctrine\ORM\EntityNotFoundException;
use Monarc\Core\Exception\Exception;
use Monarc\Core\Service\AuthenticationService;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\User;
use Monarc\FrontOffice\Entity\UserRole;
use Monarc\FrontOffice\Table\CampaignTable;
use Monarc\FrontOffice\Table\ReviewerLoginNonceTable;
use Monarc\FrontOffice\Table\UserAnrTable;
use Monarc\FrontOffice\Table\UserTable;
use Throwable;

/**
 * Connexion d'un administrateur de campagne du BO par lien signé (voir CampaignAnalysisLinkService côté BO) :
 * signature HMAC-SHA256 avec l'empreinte du jeton qui relie l'entité au BO, une minute de validité, une seule
 * utilisation, et un compte sans mot de passe créé par la synchronisation, avec un droit sur l'analyse.
 */
class ReviewerLoginService
{
    // Écart toléré entre les horloges du BO et du FO
    private const CLOCK_SKEW_SECONDS = 30;
    private const MAX_TTL_SECONDS = 60;

    public function __construct(
        private array $config,
        private CampaignTable $campaignTable,
        private UserTable $userTable,
        private UserAnrTable $userAnrTable,
        private ReviewerLoginNonceTable $reviewerLoginNonceTable,
        private AuthenticationService $authenticationService,
        private CampaignSyncService $campaignSyncService
    ) {
    }

    /**
     * @return array{token: string, userId: int, anrId: int}
     */
    public function login(string $link): array
    {
        $payload = $this->verify($link);
        $boCampaignId = (int)$payload['campaignId'];
        $email = (string)$payload['email'];

        $access = $this->findAccess($boCampaignId, $email);
        if ($access === null) {
            // Compte pas encore créé (nouvel administrateur, analyse ouverte depuis) : le BO a la liste à jour
            try {
                $this->campaignSyncService->sync();
            } catch (Throwable $e) {
                error_log(sprintf('Campaign link login: synchronization failed: %s', $e->getMessage()));
            }
            $access = $this->findAccess($boCampaignId, $email);
        }
        if ($access === null) {
            throw new Exception('Votre accès à cette analyse n\'est pas ouvert dans le MONARC de l\'entité.', 403);
        }
        [$user, $anr] = $access;

        $session = $this->authenticationService->createSessionForUser($user);

        return ['token' => $session['token'], 'userId' => $user->getId(), 'anrId' => $anr->getId()];
    }

    /**
     * @return array{0: User, 1: Anr}|null
     */
    private function findAccess(int $boCampaignId, string $email): ?array
    {
        $anr = $this->campaignTable->findOneByBoCampaignId($boCampaignId)?->getAnr();
        try {
            /** @var User $user */
            $user = $this->userTable->findByEmail($email);
        } catch (EntityNotFoundException) {
            return null;
        }
        if ($anr === null
            || !$user->isActive()
            || !$user->hasRole(UserRole::REVIEWER)
            || $this->userAnrTable->findByAnrAndUser($anr, $user) === null
        ) {
            return null;
        }

        return [$user, $anr];
    }

    private function verify(string $link): array
    {
        $boToken = (string)($this->config['boApi']['token'] ?? '');
        $parts = explode('.', $link);
        if ($boToken === '' || \count($parts) !== 2) {
            throw new Exception('Lien de connexion invalide.', 403);
        }

        [$encodedPayload, $encodedSignature] = $parts;
        $expected = hash_hmac('sha256', $encodedPayload, hash('sha256', $boToken), true);
        if (!hash_equals($expected, $this->base64UrlDecode($encodedSignature))) {
            throw new Exception('Lien de connexion invalide.', 403);
        }

        $payload = json_decode($this->base64UrlDecode($encodedPayload), true);
        $now = time();
        if (!\is_array($payload)
            || !isset($payload['email'], $payload['campaignId'], $payload['exp'], $payload['nonce'])
            || (int)$payload['exp'] < $now - self::CLOCK_SKEW_SECONDS
            || (int)$payload['exp'] > $now + self::MAX_TTL_SECONDS + self::CLOCK_SKEW_SECONDS
        ) {
            throw new Exception('Ce lien de connexion a expiré : relancez l\'ouverture depuis le BO.', 403);
        }
        if (!$this->reviewerLoginNonceTable->markUsed(
            (string)$payload['nonce'],
            (int)$payload['exp'] + self::CLOCK_SKEW_SECONDS
        )) {
            throw new Exception('Ce lien de connexion a déjà servi : relancez l\'ouverture depuis le BO.', 403);
        }

        return $payload;
    }

    private function base64UrlDecode(string $data): string
    {
        return (string)base64_decode(strtr($data, '-_', '+/'), true);
    }
}
