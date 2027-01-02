<?php

declare(strict_types=1);

/**
 * Test, der sicherstellt, dass alle Stellen, die Provider-Klassen nutzen,
 * durch class_exists/interface_exists Guards abgesichert sind.
 * 
 * Dieser Test prüft, dass:
 * 1. Die use-Statements für Provider-Klassen entfernt wurden
 * 2. Application::register() prueft Provider-Praesenz ueber IAppManager::isEnabledForUser
 *    (class_exists auf FremdEvents im Boot-Reihenfolge wuerde den Autoload-Fehlschlag im
 *    Composer-Loader cachen); Laufzeit-Guards in Services/Listenern bleiben class_exists.
 */

// Testdaten: Welche Dateien dürfen keine use-Statements für Provider-Klassen haben
$forbiddenUses = [
    'lib/AppInfo/Application.php' => [
        'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilityQueryEvent',
        'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflictQueryEvent',
    ],
    'lib/Service/PlanerOrganizationGateway.php' => [
        'OCA\\FlzOrganization\\PublicApi\\V1\\Contract',
        'OCA\\FlzOrganization\\PublicApi\\V1\\OrganizationSnapshotService',
    ],
    'lib/Service/PlanningHintService.php' => [
        'OCA\\FlzOrganization\\PublicApi\\V1\\AbsenceInterval',
        'OCA\\FlzOrganization\\PublicApi\\V1\\AbsenceQueryEvent',
        'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflictQueryEvent',
    ],
    'lib/Listener/ScheduleConflictQueryListener.php' => [
        'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflict',
        'OCA\\FlzOrganization\\PublicApi\\V1\\ScheduleConflictQueryEvent',
    ],
    'lib/Listener/IntegrationCapabilityQueryListener.php' => [
        'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilities',
        'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilityQueryEvent',
    ],
];

// Testdaten: Welche Dateien müssen class_exists Guards haben
$requiredGuards = [
    'lib/AppInfo/Application.php' => [
        'APP_MANAGER_GUARD',  // Application.php: isEnabledForUser statt class_exists (siehe unten)
    ],
    'lib/Service/PlanerOrganizationGateway.php' => [
        'FlzOrganization',
    ],
    'lib/Service/PlanningHintService.php' => [
        'FlzOrganization',
    ],
    'lib/Listener/ScheduleConflictQueryListener.php' => [
        'FlzOrganization',
    ],
    'lib/Listener/IntegrationCapabilityQueryListener.php' => [
        'FlzOrganization',
    ],
];

$errors = [];

// Schritt 1: Prüfe, dass keine verbotenen use-Statements mehr vorhanden sind
foreach ($forbiddenUses as $file => $classes) {
    $fullPath = __DIR__ . '/../' . $file;
    if (!file_exists($fullPath)) {
        $errors[] = "Datei nicht gefunden: {$file}";
        continue;
    }

    $content = file_get_contents($fullPath);
    if ($content === false) {
        $errors[] = "Konnte nicht lesen: {$file}";
        continue;
    }

    foreach ($classes as $class) {
        if (str_contains($content, "use {$class};")) {
            $errors[] = "Datei {$file}: Enthält verbotener use-Statement für {$class}";
        }
    }
}

// Schritt 2: Prüfe, dass class_exists Guards für FlzOrganization vorhanden sind
foreach ($requiredGuards as $file => $patterns) {
    $fullPath = __DIR__ . '/../' . $file;
    if (!file_exists($fullPath)) {
        continue;
    }

    $content = file_get_contents($fullPath);
    if ($content === false) {
        continue;
    }

    foreach ($patterns as $pattern) {
        if ($pattern === 'APP_MANAGER_GUARD') {
            if (!str_contains($content, "isEnabledForUser('flz_organization')") || str_contains($content, 'class_exists(')) {
                $errors[] = "Datei {$file}: Application::register() muss isEnabledForUser('flz_organization') nutzen und darf keine class_exists-Fremdpruefung enthalten";
            }
            continue;
        }
        if (!str_contains($content, "class_exists('OCA\\\\{$pattern}")) {
            $errors[] = "Datei {$file}: Enthält keinen class_exists Guard für OCA\\{$pattern}";
        }
    }
}

if (!empty($errors)) {
    echo "Folgende Probleme wurden gefunden:\n";
    foreach ($errors as $error) {
        echo "  - {$error}\n";
    }
    exit(1);
}

echo "Filzmann Assistenzplanung provider missing guards test passed\n";
