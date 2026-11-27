<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Une campagne n'a plus que deux dates : elle s'ouvre au début, sans relance de démarrage.
 */
class RemoveResponseDeadlineFromCampaigns extends AbstractMigration
{
    public function up(): void
    {
        $this->table('campaigns')->removeColumn('response_deadline')->update();
        $this->execute("DELETE FROM campaign_notifications WHERE type IN ('answer_j7', 'answer_j1')");
    }

    public function down(): void
    {
        $this->table('campaigns')
            ->addColumn('response_deadline', 'date', ['null' => true, 'after' => 'start_date'])
            ->update();
        $this->execute('UPDATE campaigns SET response_deadline = start_date');
        $this->table('campaigns')->changeColumn('response_deadline', 'date', ['null' => false])->update();
    }
}
