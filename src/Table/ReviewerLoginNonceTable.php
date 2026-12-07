<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Table;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Monarc\Core\Table\AbstractTable;
use Monarc\FrontOffice\Entity\ReviewerLoginNonce;

class ReviewerLoginNonceTable extends AbstractTable
{
    public function __construct(EntityManager $entityManager, string $entityName = ReviewerLoginNonce::class)
    {
        parent::__construct($entityManager, $entityName);
    }

    /**
     * Enregistre le lien comme utilisé ; faux s'il l'était déjà (insertion atomique : deux clics, un seul succès).
     */
    public function markUsed(string $nonce, int $expiresAt): bool
    {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('DELETE FROM reviewer_login_nonces WHERE expires_at < ?', [time()]);
        try {
            $connection->insert('reviewer_login_nonces', ['nonce' => $nonce, 'expires_at' => $expiresAt]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
