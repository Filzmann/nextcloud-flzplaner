<?php

declare(strict_types=1);

namespace OCP\App {
    if (!interface_exists(IAppManager::class)) { interface IAppManager { public function isEnabledForUser($appId, $user = null); } }
}

namespace OCP {
    if (!interface_exists(IServerContainer::class)) { interface IServerContainer { public function get(string $class); } }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzPlaner\Vendor\Filzmann\Shared\Dpa\V1\DpaDMarkClient;
    use OCA\FlzDpa\PublicApi\V1\DpaDMarkProvider;
    use OCP\App\IAppManager;
    use OCP\IServerContainer;

    /*
     * Invariante: Der Consumer des öffentlichen flz_dpa-V1-Vertrags „dpa-d-marked“
     * ist fail-closed (App deaktiviert, Vertragsklasse fehlt, Provider-Fehler,
     * unsauberes Payload => leere Liste) und liefert nur saubere, eindeutige,
     * sortierte UIDs. isDMarked akzeptiert keine leeren UIDs.
     */
    $fail = static function (string $message): void { throw new RuntimeException($message); };
    $assertSame = static function (mixed $expected, mixed $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    };

    $appManager = static function (bool $enabled): IAppManager {
        return new class($enabled) implements IAppManager {
            public function __construct(private bool $enabled) {}
            public function isEnabledForUser($appId, $user = null) { return $this->enabled && $appId === 'flz_dpa'; }
        };
    };
    $container = static function (mixed $provider): IServerContainer {
        return new class($provider) implements IServerContainer {
            public function __construct(private mixed $provider) {}
            public function get(string $class) {
                if ($this->provider instanceof \Throwable) throw $this->provider;
                if ($class !== DpaDMarkProvider::class) throw new RuntimeException('Unbekannte Klasse: ' . $class);
                return $this->provider;
            }
        };
    };
    $payload = static fn (array $uids): array => ['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => $uids];

    // Allow: aktivierte App, sauberer Payload — sortiert, eindeutig, nur Strings.
    $service = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider($payload(['bob', 'alice', 'bob', '  ', 42, 'alice']))));
    $assertSame(['alice', 'bob'], $service->dMarkedUids(), 'UIDs müssen bereinigt, eindeutig und sortiert sein.');
    $assertSame(true, $service->isDMarked('alice'), 'D-markierte UID muss erkannt werden.');
    $assertSame(false, $service->isDMarked('mallory'), 'Unmarkierte UID darf nicht als D-markiert gelten.');
    $assertSame(false, $service->isDMarked(''), 'Leere UID darf nicht als D-markiert gelten.');
    $assertSame(false, $service->isDMarked('  '), 'Leerzeichen-UID darf nicht als D-markiert gelten.');
    $assertSame(null, $service->capacityFor('alice'), 'Ohne capacities-Feld muss capacityFor null liefern (abwärts kompatibel).');
    $withCap = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider(['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => ['alice'], 'capacities' => ['alice' => 4000]])));
    $assertSame(4000, $withCap->capacityFor('alice'), 'capacityFor muss die deklarierte Absicherung in Hundertstel-Stunden liefern.');
    $assertSame(null, $withCap->capacityFor('bob'), 'Unbekannte UID muss null liefern.');

    // Fail-closed: App deaktiviert.
    $off = new DpaDMarkClient($appManager(false), $container(new DpaDMarkProvider($payload(['alice']))));
    $assertSame([], $off->dMarkedUids(), 'Ohne aktivierte flz_dpa-App muss die Liste leer sein.');
    // Fail-closed: Vertragsklassen nicht ladbar.
    $missing = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider($payload(['alice']))), 'OCA\\FlzDpa\\PublicApi\\V1\\Missing', 'OCA\\FlzDpa\\PublicApi\\V1\\MissingContract');
    $assertSame([], $missing->dMarkedUids(), 'Ohne ladbare Vertragsklassen muss die Liste leer sein.');
    // Fail-closed: Provider wirft.
    $broken = new DpaDMarkClient($appManager(true), $container(new RuntimeException('kaputt')));
    $assertSame([], $broken->dMarkedUids(), 'Provider-Fehler müssen fail-closed leer liefern.');
    // Fail-closed: unsauberes Payload.
    $wrongContract = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider(['contract' => 'other', 'version' => '1.0', 'uids' => ['alice']])));
    $assertSame([], $wrongContract->dMarkedUids(), 'Falsche Vertragskennung muss fail-closed leer liefern.');
    $wrongVersion = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider(['contract' => 'dpa-d-marked', 'version' => '9.9', 'uids' => ['alice']])));
    $assertSame([], $wrongVersion->dMarkedUids(), 'Falsche Version muss fail-closed leer liefern.');
    $malformed = new DpaDMarkClient($appManager(true), $container(new DpaDMarkProvider(['contract' => 'dpa-d-marked', 'version' => '1.0', 'uids' => 'alice'])));
    $assertSame([], $malformed->dMarkedUids(), 'Nicht-Array-uids müssen fail-closed leer liefern.');

    echo "DpaDMarkClientTest: OK\n";
}
