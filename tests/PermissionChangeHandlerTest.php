<?php
declare(strict_types=1);

namespace OCP {
    interface IAppConfig {
        public function getValueString(string $appId, string $key, string $default = ''): string;
        public function setValueString(string $appId, string $key, string $value): void;
    }
    interface IGroupManager {
        public function get(string $gid): ?object;
    }
}

namespace OCP\EventDispatcher {
    class Event {}
    interface IEventListener { public function handle(Event $event):void; }
}

namespace OCA\FlzPermissionMatrix\PublicApi\V1 {
    interface PermissionProvider { public function descriptor(): PermissionProviderDescriptor; public function collect(): PermissionProviderResult; }
    final class PermissionProviderDescriptor { public function __construct(...$args) {} }
    final class PermissionProviderResult { public function __construct(public array $rules, public bool $complete = true, public array $warnings = []) {} }
    interface PermissionChangeHandler {
        public function descriptor(): PermissionChangeHandlerDescriptor;
        public function supports(string $objectType, string $object, string $appId): bool;
        public function grant(string $object, string $appId, string $group): array;
        public function revoke(string $object, string $appId, string $group): array;
    }
    interface DetailedPermissionChangeHandler extends PermissionChangeHandler {
        public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool;
        public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
        public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
    }
    final class PermissionChangeHandlerDescriptor {
        public function __construct(private string $appId, private string $displayName, private string $contractVersion, private array $capabilities) {}
        public function appId(): string { return $this->appId; }
        public function capabilities(): array { return $this->capabilities; }
    }
    final class RegisterPermissionChangeHandlersEvent extends \OCP\EventDispatcher\Event {
        public array $registered = [];
        public function register(PermissionChangeHandler $handler): void { $this->registered[$handler->descriptor()->appId()] = $handler; }
        public function handlers(): array { return $this->registered; }
    }
    final class PermissionCondition {
        private function __construct(public string $operator, public ?string $groupId = null, public array $children = []) {}
        public static function group(string $id): self { return new self('group', $id); }
        public static function all(array $c): self { return new self('all', null, $c); }
        public static function any(array $c): self { return new self('any', null, $c); }
        public static function self(): self { return new self('self'); }
        public static function authenticated(): self { return new self('authenticated'); }
        public static function nextcloudAdmin(): self { return new self('nextcloud-admin'); }
        public static function temporaryAppAdminGrant(): self { return new self('app-admin-grant'); }
        public function toArray(): array {
            if ($this->operator === 'group') { return ['operator' => 'group', 'group_id' => $this->groupId]; }
            if ($this->operator === 'all' || $this->operator === 'any') { return ['operator' => $this->operator, 'children' => array_map(static fn (self $c): array => $c->toArray(), $this->children)]; }
            return ['operator' => $this->operator];
        }
    }
    final class PermissionRule {
        public function __construct(public string $type, public string $name, public string $detail, public string $permission, public string $label, public string $effect, public string $scope, public PermissionCondition $condition, public string $source, public string $confidence) {}
    }
}

namespace OCA\FlzPlaner\AppInfo {
    final class Application { public const APP_ID = 'flzplaner'; }
}

namespace {
    require_once __DIR__ . '/bootstrap.php';

    use OCA\FlzPlaner\Permission\PlanerPermissionChangeHandler;
    use OCA\FlzPlaner\Permission\PlanerPermissionChangeHandlerListener;
    use OCA\FlzPlaner\Permission\PlanerPermissionProvider;
    use OCA\FlzPlaner\Permission\PlanerPermissionSourceInterface;
    use OCA\FlzPlaner\Service\PlanerOrganizationGateway;
    use OCA\FlzPlaner\Service\PlanerPermissionPolicy;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;

    // Gateway-Fake: zeichnet die Durchreichung auf, liefert before/after wie der org-V1-Dienst.
    $gateway = new class extends PlanerOrganizationGateway {
        /** @var list<array{0:string,1:string,2:bool}> */
        public array $calls = [];
        public bool $available = true;
        /** @var array<string,list<string>> */
        public array $scopes = [];
        public function __construct() {}
        public function peerGroups(string $scope): array { return $this->available ? ($this->scopes[$scope] ?? []) : []; }
        public function grantPeerGroup(string $scope, string $groupId): ?array {
            return $this->record($scope, $groupId, true);
        }
        public function revokePeerGroup(string $scope, string $groupId): ?array {
            return $this->record($scope, $groupId, false);
        }
        private function record(string $scope, string $groupId, bool $grant): ?array {
            if (!$this->available) return null;
            $this->calls[] = [$scope, $groupId, $grant];
            $groups = $this->scopes[$scope] ?? [];
            if ($grant) { $groups[] = $groupId; } else { $groups = array_values(array_diff($groups, [$groupId])); }
            $this->scopes[$scope] = $groups;
            $after = $grant ? array_values(array_unique(array_merge($this->scopes[$scope] ?? [], [$groupId]))) : array_values(array_diff($this->scopes[$scope] ?? [], [$groupId]));
            return ['before' => '[]', 'after' => (string)json_encode($after, JSON_UNESCAPED_UNICODE)];
        }
    };
    $handler = new PlanerPermissionChangeHandler($gateway);

    // Descriptor + Supports
    if ($handler->descriptor()->appId() !== 'flzplaner') throw new RuntimeException('Descriptor-App-ID');
    if ($handler->descriptor()->capabilities() !== ['right-change']) throw new RuntimeException('Descriptor-Capability');
    if (!$handler->supports('Monatsplan', 'Eigenes Assistenzteam', 'flzplaner')) throw new RuntimeException('supports eigene App');
    if ($handler->supports('Monatsplan', 'Eigenes Assistenzteam', 'flzurlaub')) throw new RuntimeException('supports fremde App abgelehnt');
    if (!$handler->supportsDetailed('Monatsplan', 'Eigenes Assistenzteam', 'plan.team.read', 'flzplaner')) throw new RuntimeException('supportsDetailed Team-Recht');
    if ($handler->supportsDetailed('Administration', 'Demo-Pack', 'plan.demo.manage', 'flzplaner')) throw new RuntimeException('Demo-Zeile bleibt read-only');
    if ($handler->supportsDetailed('Administration', 'Temporärer fachlicher Admin-Vollzugriff', 'plan.admin-grant.manage', 'flzplaner')) throw new RuntimeException('Admin-Zeile bleibt read-only');
    if ($handler->supportsDetailed('Monatsplan', 'Eigenes Assistenzteam', 'unbekannt', 'flzplaner')) throw new RuntimeException('unbekanntes Recht abgelehnt');

    // Base grant/revoke ohne Permission-Key -> DomainException
    foreach (['grant', 'revoke'] as $method) {
        try { $handler->{$method}('Eigenes Assistenzteam', 'flzplaner', 'ASN-A'); throw new RuntimeException('Base ' . $method . ' muss DomainException werfen'); }
        catch (DomainException) {}
    }

    // grantDetailed reicht in den kanonischen org-Scope durch (plan.team.read)
    $result = $handler->grantDetailed('Monatsplan', 'Eigenes Assistenzteam', 'plan.team.read', 'flzplaner', 'Leitung');
    if ($result !== ['before' => '[]', 'after' => '["Leitung"]']) throw new RuntimeException('grantDetailed before/after: ' . json_encode($result));
    if ($gateway->calls !== [['planer.team.read', 'Leitung', true]]) throw new RuntimeException('Durchreichung muss an Scope planer.team.read gehen: ' . json_encode($gateway->calls));

    // EB-Zeile landet im Scope planer.team.manage-team
    $handler->grantDetailed('Schichtzuweisung', 'Eigenes Assistenzteam', 'plan.assignment.manage-team', 'flzplaner', 'Leitung');
    if ($gateway->calls[1] !== ['planer.team.manage-team', 'Leitung', true]) throw new RuntimeException('manage-team muss an Scope planer.team.manage-team gehen');

    // revokeDetailed reicht als revoke durch
    $handler->revokeDetailed('Monatsplan', 'Eigenes Assistenzteam', 'plan.team.read', 'flzplaner', 'Leitung');
    if ($gateway->calls[2] !== ['planer.team.read', 'Leitung', false]) throw new RuntimeException('revokeDetailed muss revoke durchreichen');

    // Provider ohne V1-Schreibzugriff -> DomainException, kein stiller No-Op
    $gateway->available = false;
    try { $handler->grantDetailed('Monatsplan', 'Eigenes Assistenzteam', 'plan.team.read', 'flzplaner', 'Leitung'); throw new RuntimeException('fehlender org-V1-Vertrag muss DomainException werfen'); }
    catch (DomainException) {}
    $gateway->available = true;

    // unbekannte Capability -> InvalidArgumentException ohne Durchreichung
    $callCount = count($gateway->calls);
    try { $handler->grantDetailed('Monatsplan', 'Eigenes Assistenzteam', 'unbekannt', 'flzplaner', 'Leitung'); throw new RuntimeException('unbekannte Capability muss werfen'); }
    catch (InvalidArgumentException) {}
    if (count($gateway->calls) !== $callCount) throw new RuntimeException('Bei unbekannter Capability darf nichts durchgereicht werden');

    // Runtime: Policy liest die kanonischen Scopes (manage-team wirkt innerhalb des Teams)
    $gateway->scopes['planer.team.manage-team'] = ['Leitung'];
    $policy = new PlanerPermissionPolicy($gateway);
    $perms = $policy->forTeam(['ASN-A', 'Leitung'], 'ASN-A', 'EB');
    if (!in_array('plan.assignment.manage-team', $perms, true)) throw new RuntimeException('Scope-Capability fehlt im Team');
    $permsOhne = $policy->forTeam(['ASN-A'], 'ASN-A', 'EB');
    if (in_array('plan.assignment.manage-team', $permsOhne, true)) throw new RuntimeException('Scope-Capability darf ohne Gruppenmitgliedschaft nicht greifen');

    // Provider: kanonische Scope-Gruppe erweitert die Zeilenbedingung alternativ
    $source = new class($gateway) implements PlanerPermissionSourceInterface {
        public function __construct(private $gateway) {}
        public function teamGroupIds(): array { return ['ASN-A']; }
        public function ebGroupId(): string { return 'EB'; }
        public function scopePeerGroups(string $scope): array { return $this->gateway->peerGroups($scope); }
    };
    $provider = new PlanerPermissionProvider($source);
    foreach ($provider->collect()->rules as $rule) {
        if ($rule->permission === 'plan.assignment.manage-team') {
            $c = $rule->condition;
            if ($c->operator !== 'any' || !in_array('Leitung', array_map(fn($x) => $x->groupId, array_filter($c->children, fn($x) => $x->operator === 'group')), true)) {
                throw new RuntimeException('Provider muss Scope-Gruppe alternativ in die Bedingung aufnehmen');
            }
        }
    }

    // Listener registriert den Handler am Matrix-Event
    $event = new RegisterPermissionChangeHandlersEvent();
    (new PlanerPermissionChangeHandlerListener($handler))->handle($event);
    if (($event->handlers()['flzplaner'] ?? null) !== $handler) throw new RuntimeException('Listener-Registrierung fehlt');

    echo "Planer permission change handler tests passed\n";
}
