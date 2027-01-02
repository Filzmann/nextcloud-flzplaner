<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Permission;

use DomainException;
use InvalidArgumentException;
use OCA\FlzPlaner\Service\PlanerPermissionOverrideService;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (right-change).
 *
 * Schreibt ausschließlich die app-lokalen Gruppen-Overrides
 * (permission_group_overrides in AppConfig). Zeilen anderer Apps, die
 * Demo-/Admin-Zeile und unbekannte Capability-Keys bleiben read-only bzw.
 * werden abgelehnt.
 */
final class PlanerPermissionChangeHandler implements DetailedPermissionChangeHandler
{
    private const APP_ID = 'flzplaner';

    public function __construct(
        private PlanerPermissionOverrideService $overrides,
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
            && in_array($permission, PlanerPermissionOverrideService::CONFIGURABLE, true);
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
        $result = $this->overrides->setGroupAssigned($permission, $group, true);

        return ['before' => $this->encode($result['before']), 'after' => $this->encode($result['after'])];
    }

    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        if (!$this->supportsDetailed($objectType, $object, $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        $result = $this->overrides->setGroupAssigned($permission, $group, false);

        return ['before' => $this->encode($result['before']), 'after' => $this->encode($result['after'])];
    }

    /** @param list<string> $groups */
    private function encode(array $groups): string
    {
        return (string)json_encode(array_values($groups), JSON_UNESCAPED_UNICODE);
    }
}
