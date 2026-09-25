<?php

namespace Tests\Feature\Payment;

use App\Http\Controllers\Api\CheckoutController;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * Jadwal reconcile: status (baca saja) tiap 2 menit, pesanan lunas (bisa membuat
 * order) tiap 5 menit, Tripay tiap 2 menit — tidak boleh saling tumpang tindih.
 */
class ReconcileScheduleTest extends TestCase
{
    /** @return array<int, Event> */
    private function eventsFor(string $needle): array
    {
        Artisan::call('schedule:list'); // memuat routes/console.php

        return array_values(array_filter(
            app(Schedule::class)->events(),
            fn(Event $e) => str_contains((string) $e->command, $needle)
        ));
    }

    public function test_vip_status_and_orphans_run_every_two_minutes_without_overlap(): void
    {
        $events = $this->eventsFor('vipayment:reconcile --only=orphans,status');

        $this->assertCount(1, $events);
        $this->assertSame('*/2 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
        $this->assertGreaterThanOrEqual(10, $events[0]->expiresAt, 'Mutex tidak boleh kedaluwarsa di tengah jalan yang wajar.');
    }

    public function test_paid_fulfillment_reconcile_stays_at_five_minutes_without_overlap(): void
    {
        $events = $this->eventsFor('vipayment:reconcile --only=paid');

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
        $this->assertGreaterThanOrEqual(10, $events[0]->expiresAt);
    }

    public function test_tripay_reconcile_runs_every_two_minutes_without_overlap(): void
    {
        $events = $this->eventsFor('tripay:reconcile');

        $this->assertCount(1, $events);
        $this->assertSame('*/2 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
        $this->assertGreaterThanOrEqual(10, $events[0]->expiresAt);
    }

    public function test_no_schedule_runs_the_combined_vip_reconcile(): void
    {
        // Tanpa --only, command menjalankan `paid` juga; jadwal 2 menit tidak boleh begitu.
        foreach ($this->eventsFor('vipayment:reconcile') as $event) {
            $this->assertStringContainsString('--only=', (string) $event->command);
        }
    }

    public function test_only_the_paid_schedule_can_reach_fulfillment(): void
    {
        foreach ($this->eventsFor('vipayment:reconcile') as $event) {
            if (str_contains((string) $event->command, '--only=paid')) {
                continue;
            }

            $this->assertStringNotContainsString('paid', (string) $event->command);
        }
    }

    public function test_queue_worker_and_unpaid_expiry_schedules_are_unchanged(): void
    {
        $queue = $this->eventsFor('queue:work');
        $this->assertCount(1, $queue);
        $this->assertSame('*/5 * * * *', $queue[0]->expression);

        $expire = $this->eventsFor('payments:expire-unpaid');
        $this->assertCount(1, $expire);
        $this->assertSame('*/15 * * * *', $expire[0]->expression);
    }

    public function test_watchdog_runs_every_ten_minutes_without_overlap(): void
    {
        $events = $this->eventsFor('ops:watchdog');
        $this->assertCount(1, $events);
        $this->assertSame('*/10 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    public function test_queue_worker_schedule_records_a_heartbeat_when_it_finishes(): void
    {
        $queue = $this->eventsFor('queue:work');

        \App\Support\Heartbeat::beat('probe');
        $this->assertNull(\App\Support\Heartbeat::last(\App\Support\Heartbeat::QUEUE_WORKER));

        $this->assertNotEmpty((fn() => $this->afterCallbacks)->call($queue[0]));

        foreach ((fn() => $this->afterCallbacks)->call($queue[0]) as $callback) {
            $callback();
        }

        $this->assertNotNull(\App\Support\Heartbeat::last(\App\Support\Heartbeat::QUEUE_WORKER));
    }

    public function test_sending_window_is_still_300_seconds(): void
    {
        $this->assertSame(300, \App\Services\Vipayment\OrderService::SENDING_WINDOW_SECONDS);
    }

    public function test_checkout_duplicate_click_lock_outlives_the_tripay_timeout(): void
    {
        $ttl = (new ReflectionClassConstant(CheckoutController::class, 'DUPLICATE_LOCK_SECONDS'))->getValue();

        $this->assertSame(45, $ttl);
        $this->assertGreaterThan((int) config('tripay.timeout'), $ttl);
    }

    public function test_vipayment_timeout_is_configurable_and_defaults_to_sixty(): void
    {
        $this->assertSame(60, config('vipayment.timeout'));
    }
}
