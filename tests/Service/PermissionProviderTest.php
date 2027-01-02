<?php
declare(strict_types=1);

namespace OCP\EventDispatcher {
    class Event {}
    interface IEventListener { public function handle(Event $event):void; }
}

namespace OCA\FlzPermissionMatrix\PublicApi\V1 {
    interface PermissionProvider { public function descriptor(): PermissionProviderDescriptor; public function collect(): PermissionProviderResult; }
    final class PermissionProviderDescriptor { public function __construct(...$args) {} }
    final class PermissionCondition { private function __construct(public string $operator, public ?string $groupId=null, public array $children=[]) {} public static function group(string $id):self{return new self('group',$id);} public static function all(array $c):self{return new self('all',null,$c);} public static function any(array $c):self{return new self('any',null,$c);} public static function self():self{return new self('self');} public static function authenticated():self{return new self('authenticated');} public static function nextcloudAdmin():self{return new self('nextcloud-admin');} public static function temporaryAppAdminGrant():self{return new self('app-admin-grant');} public function toArray():array{ if($this->operator==='group')return ['operator'=>'group','group_id'=>$this->groupId]; if($this->operator==='all'||$this->operator==='any')return ['operator'=>$this->operator,'children'=>array_map(static fn(self $c):array=>$c->toArray(),$this->children)]; return ['operator'=>$this->operator]; } }
    final class PermissionRule { public function __construct(public string $type,public string $name,public string $detail,public string $permission,public string $label,public string $effect,public string $scope,public PermissionCondition $condition,public string $source,public string $confidence){} }
    final class PermissionProviderResult { public function __construct(public array $rules,public bool $complete=true,public array $warnings=[],public ?array $groupPermissionModel=null){} }
    final class RegisterPermissionProvidersEvent extends \OCP\EventDispatcher\Event { public array $providers=[]; public function register(PermissionProvider $p):void{$this->providers[]=$p;} }
}
namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Permission\PlanerPermissionProvider;
    use OCA\FlzPlaner\Permission\PlanerPermissionProviderListener;
    use OCA\FlzPlaner\Permission\PlanerPermissionSourceInterface;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
    $source=new class implements PlanerPermissionSourceInterface { public function teamGroupIds():array{return ['ASN-A','ASN-B'];} public function ebGroupId():string{return 'EB';} public function scopePeerGroups(string $scope):array{return [];} };
    $provider=new PlanerPermissionProvider($source); $result=$provider->collect(); $by=[]; foreach($result->rules as $rule)$by[$rule->permission][]=$rule;
    // Teambezogene Rechte werden NICHT pro Team (ASN-A, ASN-B, ...) einzeln projiziert,
    // sondern genau einmal "für das eigene Team"; das Team folgt zur Laufzeit aus der
    // Teammitgliedschaft des Akteurs.
    $teamPermissions=['plan.team.read','plan.assignment.manage-own','plan.assignment.preference.manage-own','plan.workload.manage-own','plan.fixed-shift.manage-own','plan.assignment.manage-team','plan.team-settings.manage','plan.status.transition','plan.workload.read-team','plan.fixed-conflict.resolve'];
    foreach($teamPermissions as $permission){
        $rules=$by[$permission]??[];
        if(count($rules)!==1)throw new RuntimeException("{$permission} muss genau einmal (nicht pro Team) gemeldet werden, ist aber ".count($rules).'x vorhanden.');
        $rule=$rules[0];
        if($rule->name!=='Eigenes Assistenzteam'||$rule->scope!=='team:own')throw new RuntimeException("{$permission} muss auf das eigene Team lauten (name/scope), ist aber {$rule->name}/{$rule->scope}.");
        $condition=$rule->condition;
        if(in_array($permission,['plan.team.read'],true)){
            if($condition->operator!=='any'||array_map(fn($c)=>$c->groupId,$condition->children)!==['ASN-A','ASN-B'])throw new RuntimeException('plan.team.read muss alle Teamgruppen alternativ verlangen.');
        }elseif(in_array($permission,['plan.assignment.manage-own','plan.assignment.preference.manage-own','plan.workload.manage-own','plan.fixed-shift.manage-own'],true)){
            if($condition->operator!=='all'||$condition->children[0]->operator!=='any'||array_map(fn($c)=>$c->groupId,$condition->children[0]->children)!==['ASN-A','ASN-B']||$condition->children[1]->operator!=='self')throw new RuntimeException("{$permission} muss alle Teamgruppen UND Selbstbezug verlangen.");
        }else{
            if($condition->operator!=='all'||$condition->children[0]->operator!=='any'||array_map(fn($c)=>$c->groupId,$condition->children[0]->children)!==['ASN-A','ASN-B']||$condition->children[1]->groupId!=='EB')throw new RuntimeException("{$permission} muss alle Teamgruppen UND EB verlangen.");
        }
    }
    if(count($result->rules)!==12)throw new RuntimeException('Erwartet werden 10 teamübergreifende + 2 Verwaltungsregeln, nicht pro Team dupliziert.');
    if(isset($by['plan.team.coordinate']))throw new RuntimeException('Die Sammelberechtigung plan.team.coordinate darf getrennte Fachrechte nicht überlagern.');
    $demo=$by['plan.demo.manage'][0]??null;if($demo?->condition->operator!=='nextcloud-admin')throw new RuntimeException('Die rein synthetische Demo-Verwaltung muss ausschließlich native Administration verlangen.');
    $grants=$by['plan.admin-grant.manage'][0]??null;if($grants?->condition->operator!=='any')throw new RuntimeException('Temporäre Adminfreigaben müssen DPO oder zuständige Team-EB abbilden.');
    $event=new RegisterPermissionProvidersEvent();$listener=new PlanerPermissionProviderListener($provider);if(!$listener instanceof \OCP\EventDispatcher\IEventListener)throw new RuntimeException('Der PermissionProvider-Listener erfüllt den Nextcloud-EventListener-Vertrag nicht.');$listener->handle($event);if(($event->providers[0]??null)!==$provider)throw new RuntimeException('Lazy-Registrierung fehlt.');
    // Gruppen-Berechtigungsmodell V1 (flz_shared/group-permission-model): own/group-Zeilen, fail-closed parsebar
    $modelData=$result->groupPermissionModel;
    if(!is_array($modelData))throw new RuntimeException('Provider muss das gruppenbezogene Berechtigungsmodell (Array) liefern.');
    $model=\OCA\FlzPlaner\Vendor\Filzmann\Shared\Permission\V1\GroupPermissionModel::fromArray($modelData);
    $lines=$model->lines();
    if($model->appId()!=='flzplaner'||count($lines)!==5)throw new RuntimeException('Modell muss 5 Zeilen liefern (own lesen/schreiben + group lesen/schreiben/ausführen).');
    $scope=\OCA\FlzPlaner\Vendor\Filzmann\Shared\Permission\V1\PermissionScope::class;
    $op=\OCA\FlzPlaner\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation::class;
    $ownCondition=['operator'=>'all','children'=>[['operator'=>'any','children'=>[['operator'=>'group','group_id'=>'ASN-A'],['operator'=>'group','group_id'=>'ASN-B']]],['operator'=>'self']]];
    $groupCondition=['operator'=>'any','children'=>[['operator'=>'group','group_id'=>'ASN-A'],['operator'=>'group','group_id'=>'ASN-B']]];
    $expected=[[$scope::Own,$op::Read,$ownCondition],[$scope::Own,$op::Write,$ownCondition],[$scope::Group,$op::Read,$groupCondition],[$scope::Group,$op::Write,$groupCondition],[$scope::Group,$op::Execute,$groupCondition]];
    foreach($lines as $i=>$line){
        [$wantScope,$wantOp,$wantCondition]=$expected[$i];
        if($line->scope()!==$wantScope||$line->operations()!==[$wantOp]||$line->condition()!==$wantCondition)throw new RuntimeException('Modell-Zeile '.($i+1).' muss einzeln getrennt sein (genau eine Operation, korrekter Scope/Bedingung).');
    }
    // Ohne Teams kein Modell (fail-closed null)
    $emptySource=new class implements PlanerPermissionSourceInterface { public function teamGroupIds():array{return [];} public function ebGroupId():string{return 'EB';} public function scopePeerGroups(string $scope):array{return [];} };
    if((new PlanerPermissionProvider($emptySource))->collect()->groupPermissionModel!==null)throw new RuntimeException('Ohne Teamgruppen darf kein Modell geliefert werden.');
    echo "Planer permission provider tests passed\n";
}
