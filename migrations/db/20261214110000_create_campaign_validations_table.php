<?php

use Phinx\Migration\AbstractMigration;

/**
 * Valeurs validées par l'administrateur de campagne : données de calcul d'un risque, ou impacts d'un actif.
 */
class CreateCampaignValidationsTable extends AbstractMigration
{
    public function change(): void
    {
        $required = ['null' => false];

        $this->table('campaign_validations', ['signed' => false])
            ->addColumn('anr_id', 'integer', $required + ['signed' => false])
            // 1 : risque de l'information, 2 : risque opérationnel, 3 : impacts d'un actif de l'analyse
            ->addColumn('target_type', 'smallinteger', $required + ['signed' => false])
            ->addColumn('target_id', 'integer', $required + ['signed' => false])
            ->addColumn('validated_by', 'string', $required + ['limit' => 255])
            ->addColumn('creator', 'string', ['null' => true, 'limit' => 255])
            ->addColumn('created_at', 'datetime', ['null' => true])
            ->addIndex(['anr_id', 'target_type', 'target_id'], ['unique' => true])
            ->addForeignKey('anr_id', 'anrs', 'id', ['delete' => 'CASCADE', 'update' => 'RESTRICT'])
            ->create();
    }
}
