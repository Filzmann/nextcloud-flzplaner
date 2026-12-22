<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\Model\Assistant;
use OCA\FlzPlaner\Model\Team;
use OCA\FlzPlaner\Model\PlanerOrganizationDefinition;

use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Zweck: Leitet sichtbare Assistenzteams und EB-Koordinationsrechte aus aktuellen Nextcloud-Gruppen ab.
 * Zusammenspiel: API/ScheduleService -> TeamAccessService -> gemeinsame Organisationsdefinition und TeamSettingsService.
 * Vertrag: Deny by default; Teammitgliedschaft und EB-Rolle müssen für Koordinationsrechte gleichzeitig vorliegen.
 */
class TeamAccessService {
    public function __construct(
        private IGroupManager $groupManager,
        private IUserSession $userSession,
        private TeamSettingsService $settingsService,
        private ?PlanerOrganizationGateway $organization = null,
        private ?PlanerPermissionPolicy $permissionPolicy = null,
    ) {
    }

    public function currentUserId(): string {
        $user = $this->userSession->getUser();
        if ($user === null) {
            throw new \RuntimeException('Nicht angemeldet.');
        }

        return $user->getUID();
    }

    public function teamsForCurrentUser(): array {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return [];
        }

        $teamCodes = $this->teamCodes($this->groupManager->getUserGroupIds($user));
        return array_values(array_filter(array_map(
            fn(string $teamCode): ?Team => $this->teamForCode($teamCode),
            $teamCodes
        )));
    }

    /** Liefert die möglichen Bedienelemente ohne Teammitglieder oder Planungsdaten zu laden.
     * @return list<string>
     */
    public function permissionsFor(IUser $user): array
    {
        $groupIds = array_map('strval', $this->groupManager->getUserGroupIds($user));
        $permissions = [];
        foreach ($this->teamCodes($groupIds) as $teamCode)
        {
            $groupName = $this->teamGroupName($teamCode);
            if ($this->groupManager->get($groupName) === null)
            {
                continue;
            }
            $ebGroup = (string)$this->definition()->roleGroupId('eb');
            $permissions = array_merge($permissions, $this->policy()->forTeam($groupIds, $groupName, $ebGroup));
        }
        return array_values(array_unique($permissions));
    }

    /** @return list<string> */
    private function teamCodes(array $groupIds): array
    {
        $teamCodes = [];
        $prefix = $this->definition()->teamGroupPrefix();
        foreach ($groupIds as $groupId) {
            $groupId = (string)$groupId;
            if (!str_starts_with($groupId, $prefix) || $groupId === $prefix) continue;
            $code = substr($groupId, strlen($prefix));
            try {
                $teamCodes[] = $this->normalizeTeamCode($code);
            } catch (\InvalidArgumentException) {
            }
        }

        $teamCodes = array_values(array_unique($teamCodes));
        usort($teamCodes, 'strcasecmp');

        return $teamCodes;
    }

    private function teamForCode(string $teamCode): ?Team {
        $teamCode = $this->normalizeTeamCode($teamCode);
        $groupName = $this->teamGroupName($teamCode);
        $group = $this->groupManager->get($groupName);
        if ($group === null) {
            return null;
        }

        $settings = $this->settingsService->settingsForTeam($teamCode);
        $assistants = $this->assistantsForGroup($group);
        $actorGroups = $this->currentUserGroupIds();
        $ebGroup = (string)$this->definition()->roleGroupId('eb');

        return new Team(
            $teamCode,
            $groupName,
            $settings->displayName,
            $assistants,
            in_array($ebGroup, $actorGroups, true),
            $settings->config,
            $this->policy()->forTeam($actorGroups, $groupName, $ebGroup),
        );
    }

    public function assertTeamAccess(string $teamCode): Team {
        $teamCode = $this->normalizeTeamCode($teamCode);
        if (!$this->currentUserInGroup($this->teamGroupName($teamCode))) {
            throw new \DomainException('Kein Zugriff auf dieses Assistenzteam.');
        }

        $team = $this->teamForCode($teamCode);
        if ($team === null) {
            throw new \DomainException('Kein Zugriff auf dieses Assistenzteam.');
        }

        return $team;
    }

    public function assertCanCoordinate(string $teamCode): Team {
        return $this->assertPermission($teamCode, PlanerPermissionPolicy::ASSIGNMENT_MANAGE_TEAM);
    }

    public function assertPermission(string $teamCode, string $permission): Team {
        $team = $this->assertTeamAccess($teamCode);
        if (!$team->hasPermission($permission)) {
            throw new \DomainException('Keine Berechtigung für diese Aktion im Assistenzteam.');
        }
        return $team;
    }

    public function assertAssistantInTeam(string $teamCode, string $assistantUid): void {
        $team = $this->assertTeamAccess($teamCode);
        if ($team->assistantByUid($assistantUid) !== null) {
            return;
        }

        throw new \DomainException('Diese Assistenz gehört nicht zum Team.');
    }

    public function normalizeTeamCode(string $teamCode): string {
        return $this->definition()->normalizeTeamCode($teamCode);
    }

    public function currentUserIsEbForTeam(string $teamCode): bool {
        $teamCode = $this->normalizeTeamCode($teamCode);

        return $this->currentUserInGroup($this->teamGroupName($teamCode)) && $this->currentUserHasEbGroup();
    }

    public function assistantLabelMap(array $assistants): array {
        $map = [];
        foreach ($assistants as $assistant) {
            $assistant = $assistant instanceof Assistant ? $assistant : Assistant::get((array)$assistant);
            $map[$assistant->uid] = $assistant->displayName;
        }

        return $map;
    }

    private function assistantsForGroup($group): array {
        $assistants = [];
        foreach ($group->getUsers() as $user) {
            if (!$user->isEnabled()) {
                continue;
            }

            $isEb = $this->userHasEbGroup($user);
            $assistants[] = Assistant::fromUser($user, $isEb);
        }

        usort($assistants, static fn(Assistant $a, Assistant $b): int => strcasecmp($a->displayName, $b->displayName));

        return $assistants;
    }

    private function currentUserInGroup(string $groupName): bool {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return false;
        }

        return in_array($groupName, $this->groupManager->getUserGroupIds($user), true);
    }

    /** @return list<string> */
    private function currentUserGroupIds(): array {
        $user = $this->userSession->getUser();
        if ($user === null) return [];
        return array_values(array_unique(array_map('strval', $this->groupManager->getUserGroupIds($user))));
    }

    private function currentUserHasEbGroup(): bool {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return false;
        }

        return $this->userHasEbGroup($user);
    }

    private function userHasEbGroup($user): bool {
        if ($user === null) {
            return false;
        }

        return in_array($this->definition()->roleGroupId('eb'), array_map('strval', $this->groupManager->getUserGroupIds($user)), true);
    }

    private function teamGroupName(string $teamCode): string {
        return $this->definition()->teamGroupPrefix() . $teamCode;
    }

    public function organizationContract(): array {
        $definition = $this->definition();

        return [
            'teamGroupPrefix' => $definition->teamGroupPrefix(),
            'teamLabelPrefix' => $definition->teamLabelPrefix(),
            'teamCodeMaxLength' => $definition->teamCodeMaxLength(),
            'coordinatorGroupId' => $definition->roleGroupId('eb'),
            'coordinatorLabel' => $definition->roleLabel('eb'),
        ];
    }

    private function definition(): PlanerOrganizationDefinition {
        return $this->organization?->definitionOrDefaults() ?? PlanerOrganizationDefinition::defaults();
    }

    private function policy(): PlanerPermissionPolicy {
        return $this->permissionPolicy ??= new PlanerPermissionPolicy();
    }
}
