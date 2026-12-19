<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Store;

use OCA\FlzPlaner\Model\TeamSettings;
use OCA\FlzPlaner\Repository\TeamSettingsRepository;
use OCA\FlzPlaner\Service\ShiftConfigService;
use OCA\FlzPlaner\Model\PlanerOrganizationDefinition;
use OCA\FlzPlaner\Service\PlanerOrganizationGateway;

class TeamSettingsStore {
    public function __construct(
        private TeamSettingsRepository $repository,
        private ShiftConfigService $shiftConfig,
        private ?PlanerOrganizationGateway $organization = null,
    ) {
    }

    public function forTeam(string $teamCode): TeamSettings {
        $row = $this->repository->findByCode($teamCode);
        if ($row === null) {
            return new TeamSettings($teamCode, $this->defaultDisplayName($teamCode), $this->shiftConfig->defaults(), null);
        }

        $decoded = json_decode((string)($row['settings_json'] ?? ''), true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $displayName = trim((string)($row['display_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $this->defaultDisplayName($teamCode);
        }

        return new TeamSettings(
            $teamCode,
            $displayName,
            $this->shiftConfig->normalize($decoded),
            ($row['bureau_key'] ?? null) === null || trim((string)$row['bureau_key']) === '' ? null : trim((string)$row['bureau_key'])
        );
    }

    public function saveBureauKey(string $teamCode, string $bureauKey): TeamSettings {
        $bureauKey = trim($bureauKey);
        if ($bureauKey === '' || preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $bureauKey) !== 1) {
            throw new \InvalidArgumentException('Der Bürobereich ist ungültig.');
        }
        if ($this->repository->findByCode($teamCode) === null) {
            $defaults = $this->shiftConfig->defaults();
            $this->repository->save($teamCode, $this->defaultDisplayName($teamCode), $defaults);
        }
        $this->repository->saveBureauKey($teamCode, $bureauKey);
        return $this->forTeam($teamCode);
    }

    public function save(string $teamCode, string $displayName, array $config): TeamSettings {
        $displayName = trim($displayName);
        if ($displayName === '') {
            throw new \InvalidArgumentException('Der Anzeigename darf nicht leer sein.');
        }
        $displayNameLength = preg_match_all('/./us', $displayName);
        if ($displayNameLength === false) {
            throw new \InvalidArgumentException('Der Anzeigename muss gültiges UTF-8 enthalten.');
        }
        if ($displayNameLength > 255) {
            throw new \InvalidArgumentException('Der Anzeigename darf höchstens 255 Zeichen lang sein.');
        }

        $normalized = $this->shiftConfig->normalize($config);
        $this->repository->save($teamCode, $displayName, $normalized);

        return new TeamSettings($teamCode, $displayName, $normalized);
    }

    public function delete(string $teamCode): bool {
        return $this->repository->deleteByCode($teamCode);
    }

    private function defaultDisplayName(string $teamCode): string {
        $definition = $this->organization?->definitionOrDefaults() ?? PlanerOrganizationDefinition::defaults();
        return $definition->teamLabelPrefix() . ' ' . $teamCode;
    }
}
