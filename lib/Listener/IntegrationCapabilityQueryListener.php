<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Listener;

use OCA\FlzPlaner\AppInfo\Application;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/** @template-implements IEventListener<IntegrationCapabilityQueryEvent> */
final class IntegrationCapabilityQueryListener implements IEventListener {
    public function handle(Event $event): void {
        // Nur verarbeiten, wenn die Event-Klasse existiert
        $queryEventClass = 'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilityQueryEvent';
        if (!class_exists($queryEventClass) || !$event instanceof $queryEventClass) {
            return;
        }

        // Nur IntegrationCapabilities verwenden, wenn die Klasse existiert
        if (class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilities')) {
            $capability = 'OCA\\FlzOrganization\\PublicApi\\V1\\IntegrationCapabilities';
            $event->provide(Application::APP_ID, [$capability::ASSISTANT_SCHEDULE_READ]);
        }
    }
}
