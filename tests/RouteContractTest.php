<?php

declare(strict_types=1);

$configuration = require dirname(__DIR__) . '/appinfo/routes.php';
$routes = $configuration['routes'] ?? [];
$byName = [];
foreach ($routes as $route) {
    $byName[$route['name'] ?? ''] = $route;
}

foreach (['api#addShiftCandidate', 'api#removeShiftCandidate', 'api#updateCandidateMetadata'] as $name) {
    $slotRequirement = $byName[$name]['requirements']['slotId'] ?? null;
    if ($slotRequirement !== '\\d+') {
        throw new RuntimeException($name . ' muss nichtnumerische Schicht-IDs bereits an der Route abweisen.');
    }
}

$exportRequirement = $byName['api#export']['requirements']['format'] ?? null;
if ($exportRequirement !== 'json|csv|pdf') {
    throw new RuntimeException('api#export muss das Format bereits an der Route auf json|csv|pdf beschränken.');
}
if (($byName['api#export']['verb'] ?? '') !== 'GET') {
    throw new RuntimeException('api#export muss ein schreibfreier GET-Endpunkt bleiben.');
}

echo 'FlzPlaner route contract tests passed' . PHP_EOL;
