<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Campaign\Service;

use Doctrine\ORM\EntityNotFoundException;
use Monarc\Core\Service\ConfigService;
use Monarc\FrontOffice\Entity\Anr;
use Monarc\FrontOffice\Entity\Campaign;
use Monarc\FrontOffice\Entity\User;
use Monarc\FrontOffice\Entity\UserAnr;
use Monarc\FrontOffice\Entity\UserRole;
use Monarc\FrontOffice\Table\UserAnrTable;
use Monarc\FrontOffice\Table\UserTable;
use Monarc\FrontOffice\Table\UserTokenTable;

/**
 * Administrateurs de campagne du BO : un compte sans mot de passe dans l'entité, avec un droit sur l'analyse de la
 * campagne (écriture tant qu'elle est ouverte, lecture une fois clôturée). Le compte reste d'une campagne à l'autre.
 */
class CampaignReviewerService
{
    private const CREATOR = 'BO';

    public function __construct(
        private UserTable $userTable,
        private UserAnrTable $userAnrTable,
        private UserTokenTable $userTokenTable,
        private ConfigService $configService
    ) {
    }

    /**
     * Répétable : aligne les droits sur la liste reçue du BO. Sans analyse, rien n'est créé.
     */
    public function applyReviewers(Campaign $campaign): void
    {
        $anr = $campaign->getAnr();
        if ($anr === null) {
            return;
        }

        $rwd = $campaign->isClosed() ? 0 : 1;
        $reviewerEmails = [];
        foreach ($campaign->getReviewers() as $reviewer) {
            $user = $this->findOrCreateAccount($reviewer);
            if ($user !== null) {
                $this->grant($anr, $user, $rwd);
                $reviewerEmails[] = $user->getEmail();
            }
        }
        $this->revokeOthers($anr, $reviewerEmails);
        $this->userTable->flush();
    }

    private function findOrCreateAccount(array $reviewer): ?User
    {
        try {
            /** @var User $user */
            $user = $this->userTable->findByEmail($reviewer['email']);
        } catch (EntityNotFoundException) {
            $user = new User([
                'firstname' => $reviewer['firstname'],
                'lastname' => $reviewer['lastname'],
                'email' => $reviewer['email'],
                'language' => $this->configService->getLanguage()['defaultLanguageIndex'],
                'creator' => self::CREATOR,
                'role' => [UserRole::USER_FO, UserRole::REVIEWER],
            ]);
            $this->userTable->save($user, false);

            return $user;
        }

        // Un compte de l'entité à la même adresse n'est jamais repris ; un compte désactivé par l'entité le reste
        if (!$user->hasRole(UserRole::REVIEWER) || !$user->isActive()) {
            error_log(sprintf('Campaign reviewer %s: existing account left untouched.', $reviewer['email']));

            return null;
        }
        $user->setFirstname($reviewer['firstname'])->setLastname($reviewer['lastname']);

        return $user;
    }

    private function grant(Anr $anr, User $user, int $rwd): void
    {
        $userAnr = $user->getId() === null ? null : $this->userAnrTable->findByAnrAndUser($anr, $user);
        if ($userAnr === null) {
            $user->addUserAnr((new UserAnr())->setAnr($anr)->setRwd($rwd)->setCreator(self::CREATOR));

            return;
        }
        if ($userAnr->getRwd() !== $rwd) {
            $userAnr->setRwd($rwd)->setUpdater(self::CREATOR);
        }
    }

    /**
     * Retire l'analyse aux comptes venus du BO qui ne sont plus dans la liste (compte désactivé ou rôle retiré), et
     * ferme leurs sessions : ils repasseront par le BO pour leurs autres analyses.
     */
    private function revokeOthers(Anr $anr, array $reviewerEmails): void
    {
        foreach ($this->userTable->findAll() as $user) {
            /** @var User $user */
            if (!$user->hasRole(UserRole::REVIEWER) || \in_array($user->getEmail(), $reviewerEmails, true)) {
                continue;
            }
            $userAnr = $this->userAnrTable->findByAnrAndUser($anr, $user);
            if ($userAnr !== null) {
                $user->removeUserAnr($userAnr);
                $this->userAnrTable->remove($userAnr, false);
                foreach ($this->userTokenTable->findByUser($user) as $userToken) {
                    $this->userTokenTable->remove($userToken, false);
                }
            }
        }
    }
}
