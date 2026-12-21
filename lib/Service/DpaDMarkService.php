<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCP\App\IAppManager;
use OCP\IServerContainer;
use Throwable;

/**
 * Fail-closed Consumer des öffentlichen flz_dpa-V1-Vertrags „dpa-d-marked“:
 * Liefert die UIDs aller D-markierten Fälle, damit fremde EB-Zuweisungen und
 * Absagen an DPA-AS mitgeloggt werden können. Ohne aktivierte flz_dpa-App,
 * ohne ladbare Vertragsklassen, ohne unterstützte Version oder bei
 * Provider-Fehlern ist das Ergebnis leer (Standalone: kein Logging).
 */
final class DpaDMarkService
{
    public function __construct(
        private readonly IAppManager $appManager,
        private readonly IServerContainer $container,
        private readonly string $providerClass = 'OCA\\FlzDpa\\PublicApi\\V1\\DpaDMarkProvider',
        private readonly string $contractClass = 'OCA\\FlzDpa\\PublicApi\\V1\\Contract',
    )
    {
    }

    /**
     * @return list<string> sortierte, eindeutige UIDs der D-markierten Fälle
     */
    public function dMarkedUids(): array
    {
        if (!$this->appManager->isEnabledForUser('flz_dpa'))
        {
            return [];
        }
        if (!class_exists($this->contractClass) || !class_exists($this->providerClass))
        {
            return [];
        }
        if (!($this->contractClass)::supports('1.0'))
        {
            return [];
        }
        try
        {
            $provider = $this->container->get($this->providerClass);
            $payload = $provider->dMarkedUids();
        }
        catch (Throwable)
        {
            return [];
        }
        if (!is_array($payload)
            || ($payload['contract'] ?? null) !== 'dpa-d-marked'
            || ($payload['version'] ?? null) !== '1.0'
            || !isset($payload['uids']) || !is_array($payload['uids']))
        {
            return [];
        }
        $uids = [];
        foreach ($payload['uids'] as $uid)
        {
            if (is_string($uid) && trim($uid) !== '')
            {
                $uids[] = trim($uid);
            }
        }
        $uids = array_values(array_unique($uids));
        sort($uids, SORT_STRING);
        return $uids;
    }

    public function isDMarked(string $uid): bool
    {
        $uid = trim($uid);
        return $uid !== '' && in_array($uid, $this->dMarkedUids(), true);
    }
}
