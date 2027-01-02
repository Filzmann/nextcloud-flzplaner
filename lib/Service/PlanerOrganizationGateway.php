<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

use OCA\FlzPlaner\Model\PlanerOrganizationDefinition;
use OCP\App\IAppManager;
use OCP\Server;
use Psr\Log\LoggerInterface;

/** Fail-closed consumer of the public flz_organization V1 organization contract. */
class PlanerOrganizationGateway
{
    private const PROVIDER_APP_ID = 'flz_organization';
    private const SUPPORTED_CONTRACT_VERSION = '1.0';

    public function __construct(
        private IAppManager $apps,
        private LoggerInterface $logger,
    )
    {
    }

    public function definition(): ?PlanerOrganizationDefinition
    {
        try
        {
            if (!in_array(self::PROVIDER_APP_ID, $this->apps->getEnabledApps(), true))
            {
                return null;
            }

            // Prüfe, ob die Provider-Klassen existieren
            if (!class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\Contract')
                || !class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\OrganizationSnapshotService'))
            {
                return null;
            }

            /** @var Contract $contract */
            $contract = 'OCA\\FlzOrganization\\PublicApi\\V1\\Contract';
            if (!$contract::supports(self::SUPPORTED_CONTRACT_VERSION))
            {
                return null;
            }

            $service = Server::get('OCA\\FlzOrganization\\PublicApi\\V1\\OrganizationSnapshotService');
            if (!$service instanceof \OCA\FlzOrganization\PublicApi\V1\OrganizationSnapshotService)
            {
                return null;
            }
            $snapshot = $service->snapshot();
            if ($snapshot->contractVersion() !== self::SUPPORTED_CONTRACT_VERSION || !$snapshot->isValid())
            {
                return null;
            }
            return PlanerOrganizationDefinition::fromArray($snapshot->definition());
        }
        catch (\Throwable $error)
        {
            $this->logger->warning(
                'Assistenzplanung organization snapshot unavailable',
                [
                    'app' => 'flzplaner',
                    'provider' => self::PROVIDER_APP_ID,
                    'exceptionClass' => $error::class,
                ],
            );
            return null;
        }
    }

    public function definitionOrDefaults(): PlanerOrganizationDefinition
    {
        return $this->definition() ?? PlanerOrganizationDefinition::defaults();
    }

    /** @return list<string> Peer-Gruppen eines Autorisierungsumfangs; fail-closed leer. */
    public function peerGroups(string $scope): array
    {
        try
        {
            if (!in_array(self::PROVIDER_APP_ID, $this->apps->getEnabledApps(), true)
                || !class_exists('OCA\\\\FlzOrganization\\\\PublicApi\\\\V1\\\\OrganizationAuthorizationService'))
            {
                return [];
            }
            $service = Server::get('OCA\\\\FlzOrganization\\\\PublicApi\\\\V1\\\\OrganizationAuthorizationService');
            if (!$service instanceof \OCA\FlzOrganization\PublicApi\V1\OrganizationAuthorizationService)
            {
                return [];
            }
            return array_values(array_map('strval', $service->peerGroups($scope)));
        }
        catch (\Throwable $error)
        {
            $this->logger->warning('Assistenzplanung authorization scope unavailable', [
                'app' => 'flzplaner',
                'provider' => self::PROVIDER_APP_ID,
                'scope' => $scope,
                'exceptionClass' => $error::class,
            ]);
            return [];
        }
    }

    /**
     * Kanonische Schreib-Durchreichung in flz_organization; null wenn der V1-Vertrag nicht verfügbar ist.
     * @return array{before: string, after: string}|null
     */
    public function grantPeerGroup(string $scope, string $groupId): ?array
    {
        return $this->changePeerGroup($scope, $groupId, true);
    }

    /** @return array{before: string, after: string}|null */
    public function revokePeerGroup(string $scope, string $groupId): ?array
    {
        return $this->changePeerGroup($scope, $groupId, false);
    }

    /** @return array{before: string, after: string}|null */
    private function changePeerGroup(string $scope, string $groupId, bool $grant): ?array
    {
        try
        {
            if (!in_array(self::PROVIDER_APP_ID, $this->apps->getEnabledApps(), true)
                || !class_exists('OCA\\\\FlzOrganization\\\\PublicApi\\\\V1\\\\AuthorizationChangeService'))
            {
                return null;
            }
            $service = Server::get('OCA\\\\FlzOrganization\\\\PublicApi\\\\V1\\\\AuthorizationChangeService');
            if (!$service instanceof \OCA\FlzOrganization\PublicApi\V1\AuthorizationChangeService)
            {
                return null;
            }
            return $grant
                ? $service->grantPeerGroup($scope, $groupId)
                : $service->revokePeerGroup($scope, $groupId);
        }
        catch (\Throwable $error)
        {
            $this->logger->warning('Assistenzplanung authorization change unavailable', [
                'app' => 'flzplaner',
                'provider' => self::PROVIDER_APP_ID,
                'scope' => $scope,
                'exceptionClass' => $error::class,
            ]);
            return null;
        }
    }
}
