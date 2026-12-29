<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Model;

use OCA\FlzPlaner\Vendor\Filzmann\Shared\Organization\V1\OrganizationDefinitionSnapshot;

/**
 * App-local, read-only projection of the public flz_organization definition.
 * Zugriffs- und Teamlogik liegt zentral in der Kategorie-A-Basisklasse
 * OrganizationDefinitionSnapshot; hier stehen nur die app-lokalen Defaults.
 */
final class PlanerOrganizationDefinition extends OrganizationDefinitionSnapshot
{
    public static function defaults(): self
    {
        return static::fromArray([
            'teamGroupPrefix' => 'ASN-',
            'teamLabelPrefix' => 'Assistenzteam',
            'teamCodeMaxLength' => 16,
            'roles' => [
                'eb' => ['groupId' => 'EB', 'label' => 'Einsatzbegleitung'],
            ],
            'areas' => [
                'northeast' => ['groupId' => 'Bereich-Nordost', 'label' => 'Nordost'],
                'west' => ['groupId' => 'Bereich-West', 'label' => 'West'],
                'south' => ['groupId' => 'Bereich-Sued', 'label' => 'Süd'],
            ],
            'hierarchy' => [],
            'organizationTeams' => [],
        ]);
    }
}
