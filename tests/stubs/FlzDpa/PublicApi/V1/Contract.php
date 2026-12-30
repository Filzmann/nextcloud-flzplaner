<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

/** Test-Stub des öffentlichen flz_dpa-V1-Handshakes. */
final class Contract
{
    public const APP_ID = 'flz_dpa';
    public const VERSION = '1.0';

    public static function supports(string $requestedVersion): bool
    {
        return $requestedVersion === self::VERSION;
    }
}
