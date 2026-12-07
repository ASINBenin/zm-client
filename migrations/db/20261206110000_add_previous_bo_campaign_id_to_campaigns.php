<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Campagne du BO dont l'entité reprend son analyse à l'ouverture.
 */
class AddPreviousBoCampaignIdToCampaigns extends AbstractMigration
{
    public function change(): void
    {
        $this->table('campaigns')
            ->addColumn('previous_bo_campaign_id', 'integer', ['null' => true, 'after' => 'model_id'])
            ->update();
    }
}
