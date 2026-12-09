<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

/**
 * Fachlicher Fehler der optionalen flzrooms-Direktbuchung. status bildet den
 * Provider-Antwortstatus ab (conflict|denied|unavailable|invalid), damit der
 * Controller den passenden HTTP-Status liefern kann.
 */
final class RoomBookingException extends \DomainException
{
    public function __construct(string $message, public readonly string $status)
    {
        parent::__construct($message);
    }
}
