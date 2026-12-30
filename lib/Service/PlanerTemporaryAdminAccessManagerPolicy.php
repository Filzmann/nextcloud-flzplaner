<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\Permission\PlanerPermissionSourceInterface;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessHistoryViewerPolicy;
use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * App-lokale Manager-Policy für den Admin-Vollzugriff (ADR 0004):
 * Datenschutzbeauftragte oder eine EB mit gültigem ASN-Team — exakt die
 * bisherige flzplaner-Fachregel aus mayManageTemporaryAdminGrants().
 * Die Freigabe-Historie darf derselbe Personenkreis einsehen; eine
 * feinere Trennung von Lese- und Verwaltungsrecht ist hier nicht separat
 * konfigurierbar.
 */
final class PlanerTemporaryAdminAccessManagerPolicy implements TemporaryAdminAccessManagerPolicy, TemporaryAdminAccessHistoryViewerPolicy
{
    public const GRANT_MANAGER_GROUP = 'Datenschutzbeauftragte';

    public function __construct(
        private IGroupManager $groups,
        private IUserManager $users,
        private PlanerPermissionSourceInterface $permissionSource,
        private PlanerPermissionPolicy $permissionPolicy,
    ) {}

    public function canManageGrants(string $uid): bool
    {
        if ($uid === '') {
            return false;
        }
        $user = $this->users->get($uid);
        if ($user === null) {
            return false;
        }
        return $this->permissionPolicy->mayManageTemporaryAdminGrants(
            array_map('strval', $this->groups->getUserGroupIds($user)),
            self::GRANT_MANAGER_GROUP,
            $this->permissionSource->ebGroupId(),
            $this->permissionSource->teamGroupIds(),
        );
    }

    public function canViewGrantHistory(string $uid): bool
    {
        return $this->canManageGrants($uid);
    }
}
