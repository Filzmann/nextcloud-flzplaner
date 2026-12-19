<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__, 2);
$technicalAdminTemplate = (string)file_get_contents($root . '/templates/admin.php');
$template = flzplaner_template_source($root);
// Das Admin-Access-Overlay wird als shared UI-Element (flz_shared) gerendert;
// die Overlay-internen Marker werden am gerenderten Partial geprueft.
require_once $root . '/vendor/flz-shared/php/vendor/autoload.php';
$_['showMissingAdminGrant'] = true;
$_['canManageAdminAccess'] = true;
ob_start();
require $root . '/templates/partials/frontend/admin-access-overlay.php';
$overlayHtml = (string)ob_get_clean();
$script = is_file($root . '/js/admin-access.js') ? (string)file_get_contents($root . '/js/admin-access.js') : '';
$bundleOverlay = is_file($root . '/js/shared/overlay.js') ? (string)file_get_contents($root . '/js/shared/overlay.js') : '';
$routes = (string)file_get_contents($root . '/appinfo/routes.php');
$migration = (string)file_get_contents($root . '/lib/Migration/Version000005Date202608250001.php');
$application = (string)file_get_contents($root . '/lib/AppInfo/Application.php');
$pageController = (string)file_get_contents($root . '/lib/Controller/PageController.php');
$accessController = (string)file_get_contents($root . '/lib/Controller/TemporaryAdminAccessController.php');

foreach (['flz-planer-full-access-form', 'flz-planer-full-access-enabled', 'flz-planer-full-access-history', 'value="1440"'] as $value) {
    if (!str_contains($overlayHtml, $value)) throw new RuntimeException('Freigabesteuerung fehlt: ' . $value);
}
foreach (['Datenschutzbeauftragte', 'zuständige Einsatzbegleitungen', 'Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff'] as $value) {
    if (!str_contains($overlayHtml, $value)) throw new RuntimeException('Sichere rollenabhängige Eintrittsmeldung fehlt: ' . $value);
}

// Overlay-Vertrag: Das Warn-Icon am App-Titel ist ein Button, der ein modales Overlay öffnet.
$overlayId = 'flz-planer-admin-access-overlay';
foreach ([
    'id="' . $overlayId . '"',
    'role="dialog"',
    'aria-modal="true"',
    'flz-planer-admin-access-overlay-close',
] as $value) {
    if (!str_contains($overlayHtml, $value)) throw new RuntimeException('Overlay-Vertrag fehlt im gerenderten Overlay: ' . $value);
}
foreach ([
    'id="flz-planer-admin-access-warning"',
    'aria-haspopup="dialog"',
    'aria-controls="' . $overlayId . '"',
    'aria-expanded',
] as $value) {
    if (!str_contains($template, $value)) throw new RuntimeException('Overlay-Vertrag fehlt in der Vorlage: ' . $value);
}
if (str_contains($template, '<details class="flz-planer-admin-access-warning"')) throw new RuntimeException('Warn-Icon ist noch als aufklappbares details-Element umgesetzt.');
if (str_contains($template, 'target="_blank"')) throw new RuntimeException('Veralteter Verweis "Freigabesteuerung in neuem Tab öffnen" ist noch vorhanden.');
$overlayPos = strpos($overlayHtml, 'id="' . $overlayId . '"');
$sectionPos = strpos($overlayHtml, 'id="flz-planer-full-access"');
if ($overlayPos === false || $sectionPos === false || $overlayPos >= $sectionPos) throw new RuntimeException('Freigabesteuerung liegt nicht innerhalb des Overlays.');
foreach (['Kein fachlicher Admin-Vollzugriff aktiv.'] as $value) {
    $pos = strpos($overlayHtml, $value);
    if ($pos === false || $pos < $overlayPos) throw new RuntimeException('Warntext liegt nicht im Overlay: ' . $value);
}

foreach (['/api/admin/full-access', 'durationMinutes', 'targetUid', $overlayId] as $value) {
    if (!str_contains($script . $routes, $value)) throw new RuntimeException('Adminfreigabe-UI/API-Vertrag fehlt: ' . $value);
}
foreach (['AdminAccessOverlay', 'Overlay', 'Escape', 'aria-expanded', 'flz-shared-overlay', 'flz-shared-warn-trigger', 'Widerrufen', 'hidden'] as $value) {
    if (!str_contains($bundleOverlay, $value)) throw new RuntimeException('Das geteilte Overlay-Bundle fehlt: ' . $value);
}
if (!str_contains($script, 'AdminAccessOverlay')) throw new RuntimeException('admin-access.js bootstrapped nicht das geteilte AdminAccessOverlay.');
foreach (["addScript('flzplaner', 'shared/overlay')", 'class="flz-shared-warn-trigger"'] as $value) {
    if (!str_contains($template, $value)) throw new RuntimeException('Overlay-Vertrag fehlt in der Vorlage: ' . $value);
}
if (!str_contains($overlayHtml, 'class="flz-shared-overlay"')) throw new RuntimeException('Overlay-Vertrag fehlt im gerenderten Overlay: class="flz-shared-overlay"');
foreach (['flz_planer_admin_access', 'target_uid', 'granted_by', 'starts_at', 'ends_at', 'revoked_at', 'revoked_by', 'created_at'] as $value) {
    if (!str_contains($migration, $value)) throw new RuntimeException('Adminfreigabe-Migration fehlt: ' . $value);
}
if (str_contains($technicalAdminTemplate, 'flz-planer-full-access-form')) throw new RuntimeException('Freigabesteuerung ist noch an den technischen Adminbereich gebunden.');
foreach (['canManageAdminAccess', 'showMissingAdminGrant'] as $value) {
    if (!str_contains($template, $value) || !str_contains($pageController, "'{$value}'")) throw new RuntimeException('Rollenabhängige Eintrittsgrenze fehlt: ' . $value);
}
if (!str_contains($pageController, "'showAdminAccessLink'")) throw new RuntimeException('Rollenabhängige Eintrittsgrenze fehlt: showAdminAccessLink');
if (!str_contains($pageController, "'showAdminAccessLink' => \$canManageAdminAccess && \$showMissingAdminGrant")) throw new RuntimeException('Direktlink ist nicht auf gleichzeitige Datenschutz- und Adminrolle begrenzt.');
if (str_contains($accessController, 'PublicPage')) throw new RuntimeException('Freigaberouten dürfen nicht öffentlich erreichbar sein.');
// ADR 0004: Der AdminAccess-Stack kommt aus dem Kategorie-A-Bundle; Tabelle und app-lokale
// Manager-Policy (Datenschutzbeauftragte oder EB mit ASN-Team) bleiben app-lokal in der DI konfiguriert.
foreach (['OCA\\FlzPlaner\\Vendor\\Filzmann\\Shared\\AdminAccess\\DbTemporaryAdminAccessRepository', 'flz_planer_admin_access', 'PlanerTemporaryAdminAccessManagerPolicy', 'Datenschutzbeauftragte', 'TemporaryAdminAccessManager::class, TemporaryAdminAccessService::class'] as $value) {
    if (!str_contains($application, $value)) throw new RuntimeException('AdminAccess-DI-Registrierung fehlt in Application.php: ' . $value);
}
foreach (['lib/Service/TemporaryAdminAccessService.php', 'lib/Service/TemporaryAdminAccessChecker.php', 'lib/Service/TemporaryAdminAccessDeniedException.php', 'lib/Repository/TemporaryAdminAccessRepository.php', 'lib/Repository/TemporaryAdminAccessRepositoryInterface.php'] as $removed) {
    if (is_file($root . '/' . $removed)) throw new RuntimeException('App-lokaler AdminAccess-Bestand darf nicht mehr existieren: ' . $removed);
}

echo "FlzPlaner admin full access overlay contract tests passed\n";
