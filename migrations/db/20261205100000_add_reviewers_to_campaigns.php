<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Administrateurs de campagne du BO, reçus à la synchronisation des campagnes.
 */
class AddReviewersToCampaigns extends AbstractMigration
{
    public function change(): void
    {
        $this->table('campaigns')
            ->addColumn('reviewers', 'json', ['null' => true, 'after' => 'anr_id'])
            ->update();
    }
}
