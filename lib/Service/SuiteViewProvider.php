<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCP\IL10N;
use OCP\IUser;

/** Nur Berechtigungen und statische UI-Texte für die OrgSuite-Vorschau. */
final class SuiteViewProvider
{
    public function __construct(
        private TeamAccessService $access,
        private TemporaryAdminAccessManagerPolicy $grants,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function __invoke(IUser $target, bool $includeControls): array
    {
        $permissions = $this->access->permissionsFor($target);
        $plans = in_array(PlanerPermissionPolicy::TEAM_READ, $permissions, true);
        $manageGrants = $this->grants->canManageGrants($target->getUID());
        $sections = [];
        if ($plans && $includeControls)
        {
            $controls = [];
            foreach ([
                PlanerPermissionPolicy::ASSIGNMENT_MANAGE_OWN => $this->l10n->t('Meine gewünschten Schichten'),
                PlanerPermissionPolicy::FIXED_SHIFT_MANAGE_OWN => $this->l10n->t('Feste Schichten'),
                PlanerPermissionPolicy::TEAM_SETTINGS_MANAGE => $this->l10n->t('Team konfigurieren'),
                PlanerPermissionPolicy::WORKLOAD_READ_TEAM => $this->l10n->t('Teamauslastung'),
                PlanerPermissionPolicy::STATUS_TRANSITION => $this->l10n->t('Genehmigen'),
            ] as $permission => $label)
            {
                if (in_array($permission, $permissions, true))
                {
                    $controls[] = $label;
                }
            }
            $sections[] = ['label' => $this->l10n->t('Monatsplan'), 'controls' => $controls];
        }
        if ($manageGrants && $includeControls)
        {
            $sections[] = ['label' => $this->l10n->t('Adminfreigaben verwalten'), 'controls' => []];
        }
        return ['visible' => $plans || $manageGrants, 'sections' => $sections, 'complete' => !$plans];
    }
}
