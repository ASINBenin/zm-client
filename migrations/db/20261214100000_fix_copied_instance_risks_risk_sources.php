<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Risques de l'information copiés avec la source de risque de l'analyse d'origine :
 * on les rattache à la source de même libellé de leur analyse, sinon on retire le lien.
 */
class FixCopiedInstanceRisksRiskSources extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(
            'UPDATE instances_risks ir
            INNER JOIN risk_sources rs ON rs.id = ir.risk_source_id AND rs.anr_id <> ir.anr_id
            SET ir.risk_source_id = (
                SELECT MIN(own.id) FROM risk_sources own WHERE own.anr_id = ir.anr_id AND own.label = rs.label
            )'
        );
    }
}
