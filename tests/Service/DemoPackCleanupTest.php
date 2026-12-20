<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
        interface IAppConfig {
            public function getValueString(string $app, string $key, string $default = ''): string;
            public function setValueString(string $app, string $key, string $value): void;
            public function deleteKey(string $app, string $key): void;
            public function getValueBool(string $app, string $key, bool $default = false): bool;
            public function setValueBool(string $app, string $key, bool $value): void;
        }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser {
            public function getUID(): string;
            public function getBackendClassName(): string;
            public function canChangePassword(): bool;
            public function canChangeDisplayName(): bool;
            public function setPassword(string $password): bool;
            public function setDisplayName(string $displayName): void;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IUserManager::class)) {
        interface IUserManager {
            public function get(string $userId): ?IUser;
            public function createUser(string $uid, string $password): ?IUser;
        }
    }
    if (!interface_exists(IGroup::class)) {
        interface IGroup {
            public function getGID(): string;
            public function canAddUser(): bool;
            public function canRemoveUser(): bool;
            public function addUser(IUser $user): void;
            public function removeUser(IUser $user): void;
            public function inGroup(IUser $user): bool;
            public function getUsers(): array;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function get(string $gid): ?IGroup;
            public function createGroup(string $gid): ?IGroup;
        }
    }
}

namespace OCA\FlzPlaner\AppInfo {
    if (!class_exists(Application::class)) {
        final class Application { public const APP_ID = 'flzplaner'; }
    }
}

namespace OCA\FlzPlaner\Service {
    if (!class_exists(ShiftConfigService::class)) {
        class ShiftConfigService {
            public function defaults(): array { return ['shifts' => ['08-14', '14-20', '20-08']]; }
        }
    }
    if (!class_exists(TeamSettingsService::class)) {
        class TeamSettingsService {
            /** @var array<string, array> */
            public array $saved = [];
            /** @var array<string, string> */
            public array $bureauKeys = [];
            /** @var list<string> */
            public array $deleted = [];
            public function save(string $teamCode, string $displayName, array $config): array {
                $this->saved[$teamCode] = ['displayName' => $displayName, 'config' => $config];
                return ['teamCode' => $teamCode];
            }
            public function saveBureauKey(string $teamCode, string $bureauKey): array {
                $this->bureauKeys[$teamCode] = $bureauKey;
                return ['teamCode' => $teamCode, 'bureauKey' => $bureauKey];
            }
            public function delete(string $teamCode): bool {
                $this->deleted[] = $teamCode;
                $existed = isset($this->saved[$teamCode]);
                unset($this->saved[$teamCode]);
                unset($this->bureauKeys[$teamCode]);
                return $existed;
            }
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Service\PlanerDemoPackService;
    use OCA\FlzPlaner\Service\ShiftConfigService;
    use OCA\FlzPlaner\Service\TeamSettingsService;
    use OCA\FlzPlaner\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\FlzPlaner\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    final class FakeAppConfig implements IAppConfig {
        /** @var array<string, array<string, mixed>> */
        public array $values = [];
        public function getValueString(string $app, string $key, string $default = ''): string {
            return (string)($this->values[$app][$key] ?? $default);
        }
        public function setValueString(string $app, string $key, string $value): void {
            $this->values[$app][$key] = $value;
        }
        public function deleteKey(string $app, string $key): void {
            unset($this->values[$app][$key]);
        }
        public function getValueBool(string $app, string $key, bool $default = false): bool {
            return (bool)($this->values[$app][$key] ?? $default);
        }
        public function setValueBool(string $app, string $key, bool $value): void {
            $this->values[$app][$key] = $value;
        }
    }

    final class FakeUser implements IUser {
        public bool $deleted = false;
        public function __construct(public string $uid) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): string { return 'Database'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return true; }
        public function setDisplayName(string $displayName): void {}
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class FakeUserManager implements IUserManager {
        /** @var array<string, FakeUser> */
        public array $users = [];
        public function get(string $userId): ?IUser {
            $user = $this->users[$userId] ?? null;
            return $user === null || $user->deleted ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new FakeUser($uid);
            $this->users[$uid] = $user;
            return $user;
        }
    }

    final class FakeGroup implements IGroup {
        /** @var array<string, IUser> */
        public array $members = [];
        public bool $deleted = false;
        public function __construct(public string $gid) {}
        public function getGID(): string { return $this->gid; }
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return true; }
        public function addUser(IUser $user): void { $this->members[$user->getUID()] = $user; }
        public function removeUser(IUser $user): void { unset($this->members[$user->getUID()]); }
        public function inGroup(IUser $user): bool { return isset($this->members[$user->getUID()]); }
        public function getUsers(): array { return array_values($this->members); }
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class FakeGroupManager implements IGroupManager {
        /** @var array<string, FakeGroup> */
        public array $groups = [];
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return $group === null || $group->deleted ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            $group = new FakeGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
    }

    $config = new FakeAppConfig();
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    // Fremde Daten, die der Demo-Pack niemals anrühren darf.
    $foreignUser = $users->createUser('real-user', 'secret');
    $foreignGroup = $groups->createGroup('fremde-gruppe');
    $foreignGroup->addUser($foreignUser);

    $settings = new TeamSettingsService();
    $pack = new PlanerDemoPackService(
        new DemoAccountProvisioningService($users, $groups, $config),
        $settings,
        new ShiftConfigService(),
        $config,
    );

    if (!$pack instanceof DemoContentPackInterface) {
        throw new RuntimeException('PlanerDemoPackService muss den gemeinsamen Demo-Content-Vertrag V1 implementieren.');
    }
    if ($pack->packId() !== 'flzplaner-demo') {
        throw new RuntimeException('Die Pack-ID muss stabil "flzplaner-demo" sein.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Ohne Installation darf der Demo-Content nicht aktiv gemeldet werden.');
    }

    $pack->setActive(true);
    if (!$pack->isActive() || $config->getValueBool('flzplaner', 'demo_content_active', false) !== true) {
        throw new RuntimeException('setActive(true) muss den app-eigenen AppConfig-Status setzen.');
    }
    $pack->setActive(false);
    if ($pack->isActive()) {
        throw new RuntimeException('setActive(false) muss den app-eigenen AppConfig-Status zuruecksetzen.');
    }

    $installed = $pack->install();
    if (($installed['teams'] ?? []) !== ['A', 'B', 'C']) {
        throw new RuntimeException('install() muss die Demoteams A, B und C anlegen.');
    }
    foreach (['flz-demo-eb-a', 'flz-demo-eb-b', 'flz-demo-eb-c', 'flz-demo-assistenz-a1', 'flz-demo-assistenz-c2'] as $uid) {
        if ($users->get($uid) === null) {
            throw new RuntimeException("Demokonto {$uid} fehlt nach der Installation.");
        }
    }
    foreach (['A', 'B', 'C'] as $teamCode) {
        if (!isset($settings->saved[$teamCode])) {
            throw new RuntimeException("Teameinstellungen fuer Team {$teamCode} fehlen nach der Installation.");
        }
    }
    // Regression: install() muss jedem Demoteam ein Büro aus der Organisationsdefinition zuordnen
    // (Default-Definition: A->northeast, B->west, C->south), damit Bereichsansichten befüllt sind.
    if (($installed['bureaux'] ?? null) !== ['A' => 'northeast', 'B' => 'west', 'C' => 'south']) {
        throw new RuntimeException('install() muss die Bürozuordnungen A->northeast, B->west, C->south melden.');
    }
    if ($settings->bureauKeys !== ['A' => 'northeast', 'B' => 'west', 'C' => 'south']) {
        throw new RuntimeException('install() muss jedem Demoteam ein Büro aus der Organisationsdefinition persistieren: ' . json_encode($settings->bureauKeys));
    }
    if (!$pack->isActive()) {
        throw new RuntimeException('Nach install() muss der Demo-Content aktiv gemeldet werden.');
    }

    $cleaned = $pack->cleanup();
    if (($cleaned['deletedUsers'] ?? 0) !== 9) {
        throw new RuntimeException('cleanup() muss alle neun Demokonten entfernen.');
    }
    foreach (['flz-demo-eb-a', 'flz-demo-assistenz-b1', 'flz-demo-assistenz-c2'] as $uid) {
        if ($users->get($uid) !== null) {
            throw new RuntimeException("Demokonto {$uid} wurde nicht entfernt.");
        }
    }
    if ($users->get('real-user') === null || $foreignUser->deleted) {
        throw new RuntimeException('Fremde Konten duerfen durch das Cleanup niemals entfernt werden.');
    }
    if ($groups->get('fremde-gruppe') === null || $foreignGroup->deleted || !$foreignGroup->inGroup($foreignUser)) {
        throw new RuntimeException('Fremde Gruppen duerfen durch das Cleanup niemals entfernt oder geleert werden.');
    }
    if (($cleaned['teams'] ?? []) !== ['A', 'B', 'C'] || $settings->deleted !== ['A', 'B', 'C']) {
        throw new RuntimeException('cleanup() muss die app-eigenen Demoteam-Einstellungen entfernen.');
    }
    if ($settings->bureauKeys !== []) {
        throw new RuntimeException('cleanup() muss die Bürozuordnungen der Demoteams mit entfernen.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Nach cleanup() darf der Demo-Content nicht mehr aktiv gemeldet werden.');
    }

    $again = $pack->cleanup();
    if (($again['deletedUsers'] ?? 1) !== 0 || ($again['teams'] ?? ['?']) !== []) {
        throw new RuntimeException('Ein wiederholtes cleanup() muss idempotent sein und nichts weiter entfernen.');
    }
    if ($users->get('real-user') === null || $groups->get('fremde-gruppe') === null) {
        throw new RuntimeException('Auch das idempotente Cleanup darf Fremddaten nicht beruehren.');
    }

    echo 'FlzPlaner demo pack cleanup tests passed' . PHP_EOL;
}
