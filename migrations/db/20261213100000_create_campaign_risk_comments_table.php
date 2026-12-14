<?php

use Phinx\Migration\AbstractMigration;

/**
 * Échanges entre l'administrateur de campagne et l'entité sur un risque de l'analyse de campagne.
 */
class CreateCampaignRiskCommentsTable extends AbstractMigration
{
    public function change(): void
    {
        $required = ['null' => false];

        $this->table('campaign_risk_comments', ['signed' => false])
            ->addColumn('anr_id', 'integer', $required + ['signed' => false])
            // 1 : risque de l'information, 2 : risque opérationnel (mêmes valeurs que anr_history.target_type)
            ->addColumn('risk_type', 'smallinteger', $required + ['signed' => false])
            ->addColumn('risk_id', 'integer', $required + ['signed' => false])
            ->addColumn('content', 'text', $required)
            ->addColumn('author_name', 'string', $required + ['limit' => 255])
            ->addColumn('from_campaign_admin', 'boolean', $required + ['default' => false])
            ->addColumn('resolved_at', 'datetime', ['null' => true])
            ->addColumn('resolved_by', 'string', ['null' => true, 'limit' => 255])
            ->addColumn('creator', 'string', ['null' => true, 'limit' => 255])
            ->addColumn('created_at', 'datetime', ['null' => true])
            ->addIndex(['anr_id', 'risk_type', 'risk_id'])
            ->addForeignKey('anr_id', 'anrs', 'id', ['delete' => 'CASCADE', 'update' => 'RESTRICT'])
            ->create();
    }
}
