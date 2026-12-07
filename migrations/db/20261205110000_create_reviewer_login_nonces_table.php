<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Liens de connexion des relecteurs déjà utilisés, jusqu'à leur expiration.
 */
class CreateReviewerLoginNoncesTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('reviewer_login_nonces', ['id' => false, 'primary_key' => ['nonce']])
            ->addColumn('nonce', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'integer', ['null' => false])
            ->addIndex(['expires_at'])
            ->create();
    }
}
