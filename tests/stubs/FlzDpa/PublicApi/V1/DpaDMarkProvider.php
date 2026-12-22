<?php

declare(strict_types=1);

namespace OCA\FlzDpa\PublicApi\V1;

/** Test-Stub des Vertrags „dpa-d-marked“: Payload kommt über den Konstruktor. */
final class DpaDMarkProvider
{
    public const CONTRACT = 'dpa-d-marked';

    public function __construct(private mixed $payload)
    {
    }

    public function dMarkedUids(): array
    {
        if ($this->payload instanceof \Throwable)
        {
            throw $this->payload;
        }
        return $this->payload;
    }
}
