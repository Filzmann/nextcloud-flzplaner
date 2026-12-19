<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

$template = flzplaner_template_source(dirname(__DIR__, 2));
$css = file_get_contents(__DIR__ . '/../../css/style.css');
$appShell = file_get_contents(__DIR__ . '/../../js/shared/app-shell.js');
$info = file_get_contents(__DIR__ . '/../../appinfo/info.xml');
if ($template === false || $css === false || $appShell === false || $info === false) throw new RuntimeException('FlzPlaner-Vertragsdatei konnte nicht gelesen werden.');
if (str_contains($info, '<app>') || str_contains($info, '<navigations>')) throw new RuntimeException('Standalone-Appvertrag fehlt.');
foreach (['data-orgsuite data-suite="flz" data-current-app="flzplaner"'] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException("Suite-Navigationsvertrag fehlt: {$contract}");
}
if (str_contains($template, "addScript('orgsuite'") || str_contains($template, "addStyle('orgsuite'")) throw new RuntimeException('Direkte OrgSuite-Assetkopplung vorhanden.');
foreach (['role="tablist"', 'role="tab"', 'aria-controls="flz-planer-panel"', 'role="tabpanel"', 'aria-labelledby="flz-planer-tab-month"'] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException("Semantischer Tabvertrag fehlt: {$contract}");
}
if (preg_match('/^\\s*(?:script|style)\\s*\\(/m', $template) === 1) throw new RuntimeException('Veralteter globaler Templatehelfer gefunden.');
foreach (['class="flz-app-shell"', 'flz-tabs" role="tablist"', "addScript('flzplaner', 'shared/app-shell')"] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException("App-Shell-/Tab-Basisklassenvertrag fehlt: {$contract}");
}
foreach (['.flz-app-shell{', 'height:100%', 'min-height:0', 'overflow-y:auto', 'overflow-x:hidden', 'background:var(--color-main-background)', '.flz-tabs{', '.flz-tabs [role="tab"]:focus-visible'] as $contract) {
    if (!str_contains($appShell, $contract)) throw new RuntimeException("Scroll-/Hintergrund-/Tab-Vertrag fehlt in shared/app-shell.js: {$contract}");
}
if (str_contains($css, '#content')) throw new RuntimeException('FlzPlaner darf den globalen Nextcloud-Content nicht ueberschreiben.');
echo "FlzPlaner suite navigation smoke test passed\n";
