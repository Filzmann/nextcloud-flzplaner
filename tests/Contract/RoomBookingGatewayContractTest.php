<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event { public function __construct() {} }
    }
    if (!interface_exists(IEventDispatcher::class)) {
        interface IEventDispatcher { public function dispatchTyped(object $event): object; }
    }
}

namespace OCA\FlzPlaner\Tests\Contract {

    use OCA\FlzOrganization\PublicApi\V1\IntegrationCapabilities;
    use OCA\FlzOrganization\PublicApi\V1\IntegrationCapabilityQueryEvent;
    use OCA\FlzPlaner\Model\ShiftSlot;
    use OCA\FlzPlaner\Model\Team;
    use OCA\FlzPlaner\Service\FixedShiftService;
    use OCA\FlzPlaner\Service\PlanningHintService;
    use OCA\FlzPlaner\Service\PlanerPermissionPolicy;
    use OCA\FlzPlaner\Service\RoomBookingException;
    use OCA\FlzPlaner\Service\RoomBookingGateway;
    use OCA\FlzPlaner\Service\ScheduleService;
    use OCA\FlzPlaner\Service\ShiftConfigService;
    use OCA\FlzPlaner\Service\TeamAccessService;
    use OCA\FlzPlaner\Service\WorkloadPreferenceService;
    use OCA\FlzPlaner\Store\ShiftPlanStore;
    use OCA\FlzRooms\PublicApi\V1\RoomBookingRequestEvent;
    use OCP\EventDispatcher\IEventDispatcher;

    use function OCA\FlzPlaner\Tests\assertSameValue;

    // Drift-Check: Der Consumer muss gegen die echte Provider-Datei passen.
    $providerFile = null;
    foreach ([dirname(__DIR__, 2) . '/../flzroom', dirname(__DIR__, 2) . '/../flzrooms'] as $base) {
        $candidate = $base . '/lib/PublicApi/V1/RoomBookingRequestEvent.php';
        if (is_file($candidate)) { $providerFile = $candidate; break; }
    }
    if (!is_file($providerFile)) throw new \RuntimeException('Provider-Vertrag fehlt: ' . $providerFile);
    $providerSource = (string)file_get_contents($providerFile);
    foreach (['CONTRACT_VERSION', 'function respond(', 'function status(', 'function booking(', 'function subjectUid(', 'function actorUid('] as $needle) {
        if (!str_contains($providerSource, $needle)) {
            throw new \RuntimeException('Provider-Vertrag hat ' . $needle . ' nicht.');
        }
    }

    final class RecordingDispatcher implements IEventDispatcher {
        public bool $provideRooms = true;
        public string $bookingStatus = 'booked';
        public ?array $booking = ['id' => 77];
        public array $dispatched = [];
        public function dispatchTyped(object $event): object {
            $this->dispatched[] = $event;
            if ($event instanceof IntegrationCapabilityQueryEvent && $this->provideRooms) {
                $event->provide('flzrooms', [IntegrationCapabilities::ROOM_BOOKING_WRITE]);
            }
            if ($event instanceof RoomBookingRequestEvent) {
                $event->respond($this->bookingStatus, $this->booking);
            }
            return $event;
        }
    }

    class FakeStoreForRoomBooking extends ShiftPlanStore {
        public array $added = [];
        public function __construct() {}
        public function slotForMonth(int $slotId, string $teamCode, string $month): ?ShiftSlot {
            return new ShiftSlot($slotId, $teamCode, $month, $month . '-01', 'early', 'Früh', '08:00', '14:00', true);
        }
        public function addCandidate(int $slotId, string $assistantUid, string $createdByUid): void {
            $this->added[] = compact('slotId', 'assistantUid', 'createdByUid');
        }
        public function ensureMonthStatus(string $teamCode, string $month, string $updatedByUid): void {}
        public function transactional(callable $operation): mixed { return $operation(); }
        public function lockMonthStatus(string $teamCode, string $month, array $expectedStatuses): ?string {
            return in_array('draft', $expectedStatuses, true) ? 'draft' : null;
        }
    }

    final class FakeTeamAccessForRoomBooking extends TeamAccessService {
        public function __construct() {}
    }

    final class FakePlanningHintsForRoomBooking extends PlanningHintService {
        public function __construct() {}
        public function assertAvailableForSlot(ShiftSlot $slot, string $employeeUid): void {}
    }

    $assistants = [
        ['uid' => 'assistant-a', 'displayName' => 'Assistant A', 'isEb' => false, 'canReceiveShifts' => true],
    ];
    $team = new Team('A1', 'ASN-A1', 'Team A1', $assistants, false, [], PlanerPermissionPolicy::TEAM_MEMBER_PERMISSIONS);

    $dispatcher = new RecordingDispatcher();
    $gateway = new RoomBookingGateway($dispatcher);

    // 1) Capability-Discovery: flzrooms liefert ROOM_BOOKING_WRITE -> verfügbar.
    assertSameValue(true, $gateway->isRoomBookingAvailable(), 'gateway: available expected when flzrooms provides ROOM_BOOKING_WRITE.');

    // 2) Kein Provider -> nicht verfügbar.
    $dispatcher->provideRooms = false;
    assertSameValue(false, $gateway->isRoomBookingAvailable(), 'gateway: unavailable expected without provider.');
    $dispatcher->provideRooms = true;

    // 3) bookRoom baut das Event korrekt (echte Vertragsklasse) und liefert die Provider-Antwort.
    $result = $gateway->bookRoom(3, new \DateTimeImmutable('2026-07-01 08:00'), new \DateTimeImmutable('2026-07-01 14:00'), 'Früh', 'assistant-a', 'test-eb');
    $event = null;
    foreach ($dispatcher->dispatched as $e) if ($e instanceof RoomBookingRequestEvent) $event = $e;
    if ($event === null) throw new \RuntimeException('gateway: RoomBookingRequestEvent wurde nicht dispatched.');
    assertSameValue('flz_planer', $event->consumerAppId(), 'gateway: consumerAppId.');
    assertSameValue(RoomBookingRequestEvent::CONTRACT_VERSION, $event->requestedContractVersion(), 'gateway: contract version.');
    assertSameValue(3, $event->roomId(), 'gateway: roomId.');
    assertSameValue('2026-07-01T08:00', $event->start(), 'gateway: start im flzrooms-Format.');
    assertSameValue('2026-07-01T14:00', $event->end(), 'gateway: end im flzrooms-Format.');
    assertSameValue('Früh', $event->title(), 'gateway: title.');
    assertSameValue('assistant-a', $event->subjectUid(), 'gateway: subjectUid.');
    assertSameValue('test-eb', $event->actorUid(), 'gateway: actorUid.');
    assertSameValue(['status' => 'booked', 'booking' => ['id' => 77]], $result, 'gateway: Antwort.');

    // 4) addCandidate mit roomId: Raum wird vor dem Kandidateneintrag gebucht.
    $store = new FakeStoreForRoomBooking();
    $service = new ScheduleService($store, new ShiftConfigService(), new FakeTeamAccessForRoomBooking(), new FakePlanningHintsForRoomBooking(), new WorkloadPreferenceService($store), new FixedShiftService($store, new ShiftConfigService()), $gateway);
    $booking = $service->addCandidate($team, '2026-07', 9, 'assistant-a', 'assistant-a', 3);
    assertSameValue('booked', $booking['status'] ?? '', 'addCandidate: booked erwartet.');
    assertSameValue('assistant-a', $store->added[0]['assistantUid'] ?? null, 'addCandidate: Kandidat muss eingetragen werden.');

    // 5) Raum-Konflikt: RoomBookingException(conflict), kein Kandidateneintrag (kein Orphan).
    $store = new FakeStoreForRoomBooking();
    $service = new ScheduleService($store, new ShiftConfigService(), new FakeTeamAccessForRoomBooking(), new FakePlanningHintsForRoomBooking(), new WorkloadPreferenceService($store), new FixedShiftService($store, new ShiftConfigService()), $gateway);
    $dispatcher->bookingStatus = 'conflict';
    $dispatcher->booking = null;
    try {
        $service->addCandidate($team, '2026-07', 9, 'assistant-a', 'assistant-a', 3);
        throw new \RuntimeException('addCandidate conflict: Exception erwartet.');
    } catch (RoomBookingException $e) {
        assertSameValue('conflict', $e->status, 'addCandidate conflict: status conflict.');
    }
    assertSameValue([], $store->added, 'addCandidate conflict: kein Kandidateneintrag ohne Raum.');
    $dispatcher->bookingStatus = 'booked';
    $dispatcher->booking = ['id' => 77];

    // 6) Ohne roomId: kein Event, Rückgabe null, Verhalten unverändert.
    $store = new FakeStoreForRoomBooking();
    $service = new ScheduleService($store, new ShiftConfigService(), new FakeTeamAccessForRoomBooking(), new FakePlanningHintsForRoomBooking(), new WorkloadPreferenceService($store), new FixedShiftService($store, new ShiftConfigService()), $gateway);
    $before = count($dispatcher->dispatched);
    $booking = $service->addCandidate($team, '2026-07', 9, 'assistant-a', 'assistant-a');
    assertSameValue(null, $booking, 'addCandidate ohne roomId: null.');
    foreach (array_slice($dispatcher->dispatched, $before) as $e) {
        if ($e instanceof RoomBookingRequestEvent) throw new \RuntimeException('ohne roomId darf kein RoomBookingRequestEvent dispatched werden.');
    }
    assertSameValue(1, count($store->added), 'addCandidate ohne roomId: Kandidat muss eingetragen werden.');

    // 7) Provider nicht verfügbar + roomId > 0: fail-closed, nichts wird gebucht oder eingetragen.
    $dispatcher->provideRooms = false;
    $store = new FakeStoreForRoomBooking();
    $service = new ScheduleService($store, new ShiftConfigService(), new FakeTeamAccessForRoomBooking(), new FakePlanningHintsForRoomBooking(), new WorkloadPreferenceService($store), new FixedShiftService($store, new ShiftConfigService()), $gateway);
    try {
        $service->addCandidate($team, '2026-07', 9, 'assistant-a', 'assistant-a', 3);
        throw new \RuntimeException('addCandidate ohne Provider: Exception erwartet.');
    } catch (RoomBookingException $e) {
        assertSameValue('unavailable', $e->status, 'addCandidate ohne Provider: status unavailable.');
    }
    assertSameValue([], $store->added, 'addCandidate ohne Provider: kein Kandidateneintrag.');
    $dispatcher->provideRooms = true;

    // 8) Über-Nacht-Schicht (endsAt < startsAt): Endzeit wird auf den Folgetag gelegt.
    $overnightStore = new class extends FakeStoreForRoomBooking {
        public function slotForMonth(int $slotId, string $teamCode, string $month): ?ShiftSlot {
            return new ShiftSlot($slotId, $teamCode, $month, $month . '-01', 'night', 'Nacht', '22:00', '06:00', true);
        }
    };
    $service = new ScheduleService($overnightStore, new ShiftConfigService(), new FakeTeamAccessForRoomBooking(), new FakePlanningHintsForRoomBooking(), new WorkloadPreferenceService($overnightStore), new FixedShiftService($overnightStore, new ShiftConfigService()), $gateway);
    $service->addCandidate($team, '2026-07', 9, 'assistant-a', 'assistant-a', 3);
    $event = null;
    foreach ($dispatcher->dispatched as $e) if ($e instanceof RoomBookingRequestEvent) $event = $e;
    assertSameValue('2026-07-01T22:00', $event->start(), 'overnight: start.');
    assertSameValue('2026-07-02T06:00', $event->end(), 'overnight: end am Folgetag.');
    assertSameValue('Nacht', $event->title(), 'overnight: Slot-Label als Titel.');

    echo "FlzPlaner room booking consumer contract passed\n";
}
