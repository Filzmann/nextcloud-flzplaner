<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\AppInfo\Application;
use OCA\FlzPlaner\Model\PlanerOrganizationDefinition;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
use OCP\IAppConfig;

/**
 * Zweck: Installiert die neutralen Assistenzteams Team A, Team B und Team C mit lokalen Demokonten und räumt sie vollständig wieder auf.
 * Vertrag: Bestehende fremde Konten und read-only LDAP-Gruppen werden vom Provisioning-Preflight vor jeder Änderung abgewiesen.
 * Demo-Content-Vertrag V1 (DC-01): install()/cleanup() wirken ausschließlich auf app-eigene Daten und die über die gemeinsame
 * Suite-Demokonto-Registry registrierten Demokonten; setActive() setzt nur den app-eigenen AppConfig-Status.
 */
final class PlanerDemoPackService implements DemoContentPackInterface {
    public const PACK_ID = 'flzplaner-demo';
    private const ACTIVE_KEY = 'demo_content_active';
    private const TEAM_CODES = ['A', 'B', 'C'];

    public function __construct(
        private DemoAccountProvisioningService $accounts,
        private TeamSettingsService $settings,
        private ShiftConfigService $shiftConfig,
        private IAppConfig $config,
        private ?PlanerOrganizationGateway $organization = null,
    ) {}

    public function packId(): string {
        return self::PACK_ID;
    }

    /** @return array{accounts:array,teams:list<string>,bureaux:array<string,string>} */
    public function install(): array {
        $definition = $this->organization?->definitionOrDefaults() ?? PlanerOrganizationDefinition::defaults();
        $teamCodes = self::TEAM_CODES;
        $ebGroup = $definition->roleGroupId('eb');
        $fixtures = [];
        foreach ($teamCodes as $index => $teamCode) {
            $teamGroup = $definition->teamGroupPrefix() . $teamCode;
            $coordinatorNames = ['Enna Busch', 'Emil Weber', 'Eda Sommer'];
            $fixtures[] = [
                'uid' => 'flz-demo-eb-' . strtolower($teamCode),
                'displayName' => $coordinatorNames[$index] . " (EB, Team {$teamCode})",
                'groups' => [$ebGroup, $teamGroup],
            ];
            foreach ([1, 2] as $number) {
                $fixtures[] = [
                    'uid' => 'flz-demo-assistenz-' . strtolower($teamCode) . $number,
                    'displayName' => "Demo Assistenz {$teamCode}{$number} (Team {$teamCode})",
                    'groups' => [$teamGroup],
                ];
            }
        }

        $accounts = $this->accounts->provision(self::PACK_ID, $fixtures);
        // Jedem Demoteam ein Büro aus der Organisationsdefinition zuordnen, damit
        // bereichsbezogene Ansichten (z. B. flz_akut) nach dem Seed befüllt sind.
        $areaKeys = array_keys($definition->areas());
        $bureaux = [];
        foreach ($teamCodes as $index => $teamCode) {
            $this->settings->save($teamCode, "Team {$teamCode}", $this->shiftConfig->defaults());
            if ($areaKeys !== []) {
                $bureauKey = $areaKeys[$index % count($areaKeys)];
                $this->settings->saveBureauKey($teamCode, $bureauKey);
                $bureaux[$teamCode] = $bureauKey;
            }
        }
        $this->setActive(true);
        return ['accounts' => $accounts, 'teams' => $teamCodes, 'bureaux' => $bureaux];
    }

    /**
     * Entfernt die app-eigenen Demoteam-Einstellungen und ruft das Cleanup der
     * registrierten Demokonten/Demo-Gruppen des Packs auf. Idempotent; Fremddaten
     * werden weder hier noch im Provisioning-Service angefasst.
     *
     * @return array{teams:list<string>,deletedUsers:int,deletedGroups:int,keptGroups:list<string>}
     */
    public function cleanup(): array {
        $removedTeams = [];
        foreach (self::TEAM_CODES as $teamCode) {
            if ($this->settings->delete($teamCode)) {
                $removedTeams[] = $teamCode;
            }
        }
        $accounts = $this->accounts->cleanup(self::PACK_ID);
        $this->setActive(false);
        return ['teams' => $removedTeams] + $accounts;
    }

    public function isActive(): bool {
        return $this->config->getValueBool(Application::APP_ID, self::ACTIVE_KEY, false);
    }

    public function setActive(bool $active): void {
        $this->config->setValueBool(Application::APP_ID, self::ACTIVE_KEY, $active);
    }
}
