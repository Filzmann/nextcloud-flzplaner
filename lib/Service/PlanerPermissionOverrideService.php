<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * App-lokale Gruppen-Overrides für die Berechtigungsmatrix (right-change).
 *
 * Native Ablage: AppConfig-Schlüssel permission_group_overrides (JSON v1,
 * capability => list<string> groupIds). Overrides erweitern die aus dem
 * Organigramm abgeleiteten Teamrechte; Teammitgliedschaft bleibt Voraussetzung
 * für den Teamzugriff (assertTeamAccess), Self-/Admin-Zeilen bleiben read-only.
 */
final class PlanerPermissionOverrideService
{
    public const KEY = 'permission_group_overrides';

    public const CONFIGURABLE = [
        ...PlanerPermissionPolicy::TEAM_MEMBER_PERMISSIONS,
        ...PlanerPermissionPolicy::TEAM_EB_PERMISSIONS,
        'plan.admin-grant.manage',
    ];

    public function __construct(
        private IAppConfig $config,
        private IGroupManager $groups,
    ) {
    }

    /** @return array<string, list<string>> capability => Gruppen */
    public function overrides(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::KEY, '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['version'] ?? null) !== 1 || !is_array($decoded['overrides'] ?? null)) {
            return [];
        }
        $result = [];
        foreach ($decoded['overrides'] as $capability => $groupIds) {
            if (!is_string($capability) || !in_array($capability, self::CONFIGURABLE, true) || !is_array($groupIds)) {
                continue;
            }
            $result[$capability] = array_values(array_unique(array_map('strval', $groupIds)));
        }
        return $result;
    }

    /** @param list<string> $actorGroups @return list<string> capabilities, die für diese Gruppen über Overrides erteilt sind */
    public function capabilitiesForGroups(array $actorGroups): array
    {
        $groups = array_fill_keys(array_map('strval', $actorGroups), true);
        $result = [];
        foreach ($this->overrides() as $capability => $groupIds) {
            foreach ($groupIds as $groupId) {
                if (isset($groups[$groupId])) {
                    $result[$capability] = true;
                    break;
                }
            }
        }
        $list = array_keys($result);
        sort($list, SORT_STRING);
        return $list;
    }

    /**
     * Schreibzugriff der Berechtigungsmatrix: trägt die Gruppe für die Capability ein bzw. aus.
     *
     * @return array{before: list<string>, after: list<string>}
     */
    public function setGroupAssigned(string $capability, string $groupId, bool $grant): array
    {
        if (!in_array($capability, self::CONFIGURABLE, true)) {
            throw new \InvalidArgumentException('Unbekannte Planer-Berechtigung.');
        }
        if ($groupId === '' || $this->groups->get($groupId) === null) {
            throw new \InvalidArgumentException('Die Gruppe existiert nicht in Nextcloud.');
        }
        $overrides = $this->overrides();
        $before = $overrides[$capability] ?? [];
        $set = array_fill_keys($before, true);
        if ($grant) {
            $set[$groupId] = true;
        } else {
            unset($set[$groupId]);
        }
        $overrides[$capability] = array_keys($set);
        ksort($overrides);
        $this->config->setValueString(
            Application::APP_ID,
            self::KEY,
            (string)json_encode(['version' => 1, 'overrides' => $overrides], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
        return ['before' => array_values($before), 'after' => array_values($overrides[$capability])];
    }
}
