<?php
declare(strict_types=1);
namespace OCA\FlzPlaner\Permission;
use OCA\FlzPermissionMatrix\PublicApi\V1\{PermissionCondition,PermissionProvider,PermissionProviderDescriptor,PermissionProviderResult,PermissionRule};
use OCA\FlzPlaner\Vendor\Filzmann\Shared\Permission\V1\{GroupPermissionLine,GroupPermissionModel,PermissionOperation,PermissionScope};
use OCP\IL10N;
final class PlanerPermissionProvider implements PermissionProvider {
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
    public function __construct(private PlanerPermissionSourceInterface $source, private ?IL10N $l10n = null) {}

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }
    public function descriptor():PermissionProviderDescriptor{return new PermissionProviderDescriptor('flzplaner',$this->t('Filzmann Assistenzplanung'),'1.0',['permissions']);}
    public function collect():PermissionProviderResult{
        $rules=[];$eb=$this->source->ebGroupId();
        // Teambezogene Rechte werden nicht pro Team (ASN-A, ASN-B, ...) einzeln projiziert,
        // sondern genau einmal "für das eigene Assistenzteam"; das konkrete Team folgt zur
        // Laufzeit aus der Teammitgliedschaft des Akteurs (TeamAccessService).
        $teams=$this->source->teamGroupIds();
        $teamCondition=$teams===[]?null:PermissionCondition::any(array_map(static fn(string $team):PermissionCondition=>PermissionCondition::group($team),$teams));
        if($teamCondition!==null){
            $own=$this->t('Eigenes Assistenzteam');
            $rules[]=$this->rule($this->t('Monatsplan'),$own,$this->t('Teamplan des eigenen Assistenzteams lesen'),'plan.team.read',$this->t('Lesen'),'team:own',$teamCondition);
            foreach([
                ['Schichtzuweisung',$this->t('Eigene Wünsche im eigenen Team'),'plan.assignment.manage-own',$this->t('Eigene Zuweisung')],
                ['Schichtpräferenz',$this->t('Eigene Reaktion und Anmerkung im eigenen Team'),'plan.assignment.preference.manage-own',$this->t('Eigene Präferenz')],
                ['Schichtgrenzen',$this->t('Eigene Wochen- und Monatsgrenzen'),'plan.workload.manage-own',$this->t('Eigene Grenzen')],
                ['Feste Schichten',$this->t('Eigene regelmäßige Schichten und Konflikteskalation im eigenen Team'),'plan.fixed-shift.manage-own',$this->t('Eigene feste Schichten')],
            ] as [$type,$detail,$key,$label]){
                $rules[]=$this->rule($type,$own,$detail,$key,$label,'team:own',PermissionCondition::all([$teamCondition,PermissionCondition::self()]));
            }
            $teamEb=PermissionCondition::all([$teamCondition,PermissionCondition::group($eb)]);
            foreach([
                ['Schichtzuweisung',$this->t('Fremde Zuweisungen im eigenen Assistenzteam bearbeiten'),'plan.assignment.manage-team',$this->t('Fremdzuweisungen bearbeiten')],
                ['Teamkonfiguration',$this->t('Schichten und Teameinstellungen des eigenen Assistenzteams bearbeiten'),'plan.team-settings.manage',$this->t('Team konfigurieren')],
                ['Monatsplan',$this->t('Status planned/approved des eigenen Teams ändern'),'plan.status.transition',$this->t('Status ändern')],
                ['Auslastungsübersicht',$this->t('Grenzen und Zählstände des eigenen Teams lesen'),'plan.workload.read-team',$this->t('Teamübersicht')],
                ['Festschichtkonflikt',$this->t('Eskalierte Konflikte des eigenen Teams lesen und auflösen'),'plan.fixed-conflict.resolve',$this->t('Konflikte lösen')],
            ] as [$type,$detail,$key,$label]){
                $rules[]=$this->rule($type,$own,$detail,$key,$label,'team:own',$teamEb);
            }
        }
        $grantConditions=[PermissionCondition::group('Datenschutzbeauftragte')];
        foreach($teams as $team)$grantConditions[]=PermissionCondition::all([PermissionCondition::group($team),PermissionCondition::group($eb)]);
        $rules[]=$this->rule($this->t('Administration'),$this->t('Demo-Pack'),$this->t('Native Nextcloud-Administration; ausschließlich synthetische Demodaten'),'plan.demo.manage',$this->t('Demo verwalten'),'app',PermissionCondition::nextcloudAdmin());
        $rules[]=$this->rule($this->t('Administration'),$this->t('Temporärer fachlicher Admin-Vollzugriff'),$this->t('Datenschutzbeauftragte oder zuständige Einsatzbegleitung'),'plan.admin-grant.manage',$this->t('Adminfreigaben verwalten'),'app',PermissionCondition::any($grantConditions));
        return new PermissionProviderResult($rules, true, [], $this->groupPermissionModel($teams));
    }

    /**
     * Gruppen-Berechtigungsmodell V1 (flz_shared/group-permission-model): Die
     * standardisierten own/group-Zeilen des Planers — eigene Einträge im eigenen
     * Assistenzteam lesen/bearbeiten, Gruppeneinträge des eigenen Teams
     * lesen/bearbeiten/verwalten. Fremde Teams haben keinen Zugriff (keine Zeile).
     *
     * @param list<string> $teams
     * @return array<string, mixed>|null
     */
    private function groupPermissionModel(array $teams): ?array
    {
        if ($teams === []) {
            return null;
        }
        $teamCondition = PermissionCondition::any(array_map(static fn(string $team): PermissionCondition => PermissionCondition::group($team), $teams));
        $ownCondition = PermissionCondition::all([$teamCondition, PermissionCondition::self()])->toArray();
        $model = new GroupPermissionModel('flzplaner', $this->t('Filzmann Assistenzplanung'), [
            new GroupPermissionLine(
                $this->t('Monatsplan'),
                $this->t('Eigene Einträge im eigenen Team'),
                $this->t('Eigene Wünsche, Präferenzen, Grenzen und feste Schichten im eigenen Assistenzteam lesen'),
                PermissionScope::Own,
                [PermissionOperation::Read],
                $ownCondition,
                'flzplaner:TeamAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Monatsplan'),
                $this->t('Eigene Einträge im eigenen Team'),
                $this->t('Eigene Wünsche, Präferenzen, Grenzen und feste Schichten im eigenen Assistenzteam bearbeiten'),
                PermissionScope::Own,
                [PermissionOperation::Write],
                $ownCondition,
                'flzplaner:TeamAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Monatsplan'),
                $this->t('Einträge des eigenen Assistenzteams'),
                $this->t('Zuweisungen, Teameinstellungen und Status des eigenen Teams lesen'),
                PermissionScope::Group,
                [PermissionOperation::Read],
                $teamCondition->toArray(),
                'flzplaner:TeamAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Monatsplan'),
                $this->t('Einträge des eigenen Assistenzteams'),
                $this->t('Zuweisungen, Teameinstellungen und Status des eigenen Teams bearbeiten'),
                PermissionScope::Group,
                [PermissionOperation::Write],
                $teamCondition->toArray(),
                'flzplaner:TeamAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Monatsplan'),
                $this->t('Einträge des eigenen Assistenzteams'),
                $this->t('Konflikte des eigenen Teams lösen'),
                PermissionScope::Group,
                [PermissionOperation::Execute],
                $teamCondition->toArray(),
                'flzplaner:TeamAccessService',
                'high',
            ),
        ]);
        return $model->toArray();
    }
    private function rule(string $type,string $name,string $detail,string $key,string $label,string $scope,PermissionCondition $condition):PermissionRule{
        // Kanonisch durchgereichte Autorisierungsumfänge aus flz_organization erweitern die Bedingung alternativ.
        $scopeKey = self::SCOPE_BY_PERMISSION[$key] ?? null;
        if ($scopeKey !== null) {
            $scopeGroups = $this->source->scopePeerGroups($scopeKey);
            if ($scopeGroups !== []) {
                $condition = PermissionCondition::any([$condition, ...array_map(static fn(string $g):PermissionCondition=>PermissionCondition::group($g), $scopeGroups)]);
            }
        }
        return new PermissionRule($type,$name,$detail,$key,$label,'allow',$scope,$condition,'flzplaner:TeamAccessService','high');
    }
}
