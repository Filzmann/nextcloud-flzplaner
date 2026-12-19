<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Repository;

use DateTimeImmutable;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class TeamSettingsRepository {
    public function __construct(
        private IDBConnection $db
    ) {
    }

    public function findByCode(string $teamCode): ?array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from('flz_planer_team_settings')
            ->where($qb->expr()->eq('team_code', $qb->createNamedParameter($teamCode)));

        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $row;
    }

    public function save(string $teamCode, string $displayName, array $settings): void {
        $existing = $this->findByCode($teamCode);
        $now = new DateTimeImmutable();
        $json = json_encode($settings, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \InvalidArgumentException('Team-Einstellungen konnten nicht serialisiert werden.');
        }

        if ($existing === null) {
            $qb = $this->db->getQueryBuilder();
            $qb->insert('flz_planer_team_settings')
                ->values([
                    'team_code' => $qb->createNamedParameter($teamCode),
                    'display_name' => $qb->createNamedParameter($displayName),
                    'settings_json' => $qb->createNamedParameter($json),
                    'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
                    'updated_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
                ]);
            try {
                $qb->executeStatement();
                return;
            } catch (Exception $exception) {
                if ($exception->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                    throw $exception;
                }
            }
        }

        $qb = $this->db->getQueryBuilder();
        $qb->update('flz_planer_team_settings')
            ->set('display_name', $qb->createNamedParameter($displayName))
            ->set('settings_json', $qb->createNamedParameter($json))
            ->set('updated_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
            ->where($qb->expr()->eq('team_code', $qb->createNamedParameter($teamCode)));
        $qb->executeStatement();
    }

    public function saveBureauKey(string $teamCode, string $bureauKey): void {
        $existing = $this->findByCode($teamCode);
        if ($existing === null) {
            throw new \DomainException('Das Assistenzteam besitzt noch keine Einstellungen.');
        }
        $qb = $this->db->getQueryBuilder();
        $qb->update('flz_planer_team_settings')
            ->set('bureau_key', $qb->createNamedParameter($bureauKey))
            ->set('updated_at', $qb->createNamedParameter(new DateTimeImmutable(), IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
            ->where($qb->expr()->eq('team_code', $qb->createNamedParameter($teamCode)));
        $qb->executeStatement();
    }

    /** Entfernt nur die eine angegebene Team-Zeile; gibt zurueck, ob eine Zeile entfernt wurde. */
    public function deleteByCode(string $teamCode): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('flz_planer_team_settings')
            ->where($qb->expr()->eq('team_code', $qb->createNamedParameter($teamCode)));

        return $qb->executeStatement() > 0;
    }
}
