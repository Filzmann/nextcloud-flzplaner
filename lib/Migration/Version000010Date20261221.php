<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * DPA-Angebots-Log (Merkmal „D“): flz_planer_dpa_log protokolliert fremde
 * EB-Zuweisungen (addCandidate) und Absagen (removeCandidate) an D-markierte
 * Assistenzen. Fail-closed: ohne flz_dpa-Vertrag dpa-d-marked bleibt die
 * Tabelle leer.
 */
final class Version000010Date20261221 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('flz_planer_dpa_log')) {
            $t = $schema->createTable('flz_planer_dpa_log');
            $t->addColumn('id', Types::BIGINT, ['autoincrement'=>true,'notnull'=>true,'unsigned'=>true]);
            $t->addColumn('slot_id', Types::BIGINT, ['notnull'=>true,'unsigned'=>true]);
            $t->addColumn('assistant_uid', Types::STRING, ['length'=>255,'notnull'=>true]);
            $t->addColumn('kind', Types::STRING, ['length'=>16,'notnull'=>true]); // offer
            $t->addColumn('channel', Types::STRING, ['length'=>16,'notnull'=>false]); // planer
            $t->addColumn('outcome', Types::STRING, ['length'=>16,'notnull'=>false]); // null|declined
            $t->addColumn('actor_uid', Types::STRING, ['length'=>255,'notnull'=>true]);
            $t->addColumn('occurred_at', Types::DATETIME_IMMUTABLE, ['notnull'=>true]);
            $t->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull'=>true]);
            $t->setPrimaryKey(['id']);
            $t->addIndex(['slot_id'],'flz_planer_dpa_log_slot');
            $t->addIndex(['assistant_uid'],'flz_planer_dpa_log_as');
        }
        return $schema;
    }
}
