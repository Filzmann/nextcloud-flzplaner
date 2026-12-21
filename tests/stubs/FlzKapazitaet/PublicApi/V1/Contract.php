<?php

declare(strict_types=1);

namespace OCA\FlzKapazitaet\PublicApi\V1;

/** Test-Stub des öffentlichen flz_kapazitaet-V1-Handshakes. */
final class Contract
{
    public const VERSION = '1.0';

    public static function supports(string $requestedVersion): bool
    {
        return $requestedVersion === self::VERSION;
    }
}
