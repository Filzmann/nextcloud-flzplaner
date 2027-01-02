<?php
declare(strict_types=1);
namespace OCA\FlzPlaner\Permission;
interface PlanerPermissionSourceInterface { public function teamGroupIds(): array; public function ebGroupId(): string; /** @return list<string> Peer-Gruppen eines org-Autorisierungsumfangs; fail-closed leer. */ public function scopePeerGroups(string $scope): array; }
