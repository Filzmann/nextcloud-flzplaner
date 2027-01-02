<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Permission;

use DomainException;
use InvalidArgumentException;
use OCA\FlzPlaner\Service\PlanerOrganizationGateway;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (right-change).
 *
 * Reicht Team-Zeilen ausschließlich in die kanonische Autorisierung von
 * flz_organization durch (AuthorizationChangeService V1, Scopes planer.team.*);
 * es gibt keine app-lokale Zweitablage. Demo-/Admin-Zeilen, Zeilen anderer
 * Apps und unbekannte Capability-Keys bleiben read-only bzw. werden abgelehnt.
 */
final class PlanerPermissionChangeHandler implements DetailedPermissionChangeHandler
{
    private const APP_ID = 'flzplaner';

    private const SCOPE_BY_PERMISSION = [
        'plan.team.read' => 'planer.team.read',
        'plan.assignment.manage-own' => 'planer.team.manage-own',
        'plan.assignment.preference.manage-own' => 'planer.team.manage-own',
        'plan.workload.manage-own' => 'planer.team.manage-own',
        'plan.fixed-shift.manage-own' => 'planer.team.manage-own',
        'plan.assignment.manage-team' => 'planer.team.manage-team',
        'plan.team-settings.manage' => 'planer.team.manage-team',
        'plan.status.transition' => 'planer.team.manage-team',
        'plan.workload.read-team' => 'planer.team.manage-team',
        'plan.fixed-conflict.resolve' => 'planer.team.manage-team',
    ];

    public function __construct(
        private PlanerOrganizationGateway $organization,
    ) {
    }

    public function descriptor(): PermissionChangeHandlerDescriptor
    {
        return new PermissionChangeHandlerDescriptor(self::APP_ID, 'Assistenzplanung', '1.0', ['right-change']);
    }

    public function supports(string $objectType, string $object, string $appId): bool
    {
        return $appId === self::APP_ID;
    }

    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool
    {
        return $appId === self::APP_ID
            && isset(self::SCOPE_BY_PERMISSION[$permission]);
    }

    public function grant(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function revoke(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        if (!$this->supportsDetailed($objectType, $object, $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        return $this->change($permission, $appId, $group, true);
    }

    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        if (!$this->supportsDetailed($objectType, $object, $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        return $this->change($permission, $appId, $group, false);
    }

    /** @return array{before: string, after: string} */
    private function change(string $permission, string $appId, string $group, bool $grant): array
    {
        if (!$this->supportsDetailed('', '', $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        $scope = self::SCOPE_BY_PERMISSION[$permission];
        $result = $grant
            ? $this->organization->grantPeerGroup($scope, $group)
            : $this->organization->revokePeerGroup($scope, $group);
        if ($result === null) {
            throw new DomainException('flz_organization V1 (AuthorizationChangeService) ist nicht verfügbar; die Zeile bleibt unverändert.');
        }
        return $result;
    }
}
