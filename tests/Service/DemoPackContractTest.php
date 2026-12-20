<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$service = file_get_contents($root . '/lib/Service/PlanerDemoPackService.php');
$command = file_get_contents($root . '/lib/Command/SeedDemoCommand.php');
$cleanupCommand = file_get_contents($root . '/lib/Command/CleanupDemoCommand.php');
$controller = file_get_contents($root . '/lib/Controller/DemoAdminController.php');
$routes = file_get_contents($root . '/appinfo/routes.php');
$info = file_get_contents($root . '/appinfo/info.xml');
$application = file_get_contents($root . '/lib/AppInfo/Application.php');
$listener = file_get_contents($root . '/lib/Listener/DemoContentStateChangedListener.php');
$template = file_get_contents($root . '/templates/admin.php');
if (in_array(false, [$service, $command, $cleanupCommand, $controller, $routes, $info, $application, $listener, $template], true)) throw new RuntimeException('Planer-Demo-Pack ist unvollständig.');
foreach (['DemoAccountProvisioningService', "->provision(self::PACK_ID", "PACK_ID = 'flzplaner-demo'", "['A', 'B', 'C']", 'TeamSettingsService', 'ShiftConfigService'] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("Planer-Demo-Vertrag fehlt: {$contract}");
foreach (['DemoContentPackInterface', 'function packId(', 'function cleanup(', 'function isActive(', 'function setActive(', '->cleanup(', 'demo_content_active'] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("DemoContentPackInterface-Vertrag fehlt: {$contract}");
foreach (['PlanerDemoPackService', '->install()'] as $contract) if (!str_contains($command, $contract)) throw new RuntimeException("Demo-Command delegiert nicht: {$contract}");
foreach (['PlanerDemoPackService', '->cleanup()', 'flzplaner:demo:cleanup'] as $contract) if (!str_contains($cleanupCommand, $contract)) throw new RuntimeException("Demo-Cleanup-Command delegiert nicht: {$contract}");
foreach (['/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup', "'verb' => 'POST'"] as $contract) if (!str_contains($routes, $contract)) throw new RuntimeException("Demo-Route fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'DemoContentStateChangedListener'] as $contract) if (!str_contains($application, $contract)) throw new RuntimeException("DemoContentStateChangedEvent-Listener-Registrierung fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'setActive('] as $contract) if (!str_contains($listener, $contract)) throw new RuntimeException("Demo-Event-Listener fehlt: {$contract}");
foreach (['<command>OCA\\FlzPlaner\\Command\\SeedDemoCommand</command>', '<command>OCA\\FlzPlaner\\Command\\CleanupDemoCommand</command>', '<admin>OCA\\FlzPlaner\\Settings\\Admin</admin>', '<admin-section>OCA\\FlzPlaner\\Settings\\AdminSection</admin-section>'] as $contract) if (!str_contains($info, $contract)) throw new RuntimeException("Admin-/Command-Registrierung fehlt: {$contract}");
foreach (['private function isAdmin()', '$this->groups->isAdmin(', 'Http::STATUS_FORBIDDEN', 'function cleanup(', '$confirmed !== true'] as $contract) if (!str_contains($controller, $contract)) throw new RuntimeException("Adminschutz fehlt: {$contract}");
if (str_contains($controller, 'temporaryAdminAccess')) throw new RuntimeException('Der ausschließlich synthetische Demo-Pack darf keine fachliche Adminfreigabe verlangen.');
if (str_contains($controller, 'NoCSRFRequired')) throw new RuntimeException('Demo-Installation umgeht CSRF.');
foreach (['id="flz-planer-demo-confirm"', 'id="flz-planer-demo-install"', 'id="flz-planer-demo-cleanup-confirm"', 'id="flz-planer-demo-cleanup"', 'id="flz-planer-demo-status"', 'Team A, Team B und Team C'] as $contract) if (!str_contains($template, $contract)) throw new RuntimeException("Demo-Adminoberfläche fehlt: {$contract}");

echo "DemoPackContractTest: OK\n";
