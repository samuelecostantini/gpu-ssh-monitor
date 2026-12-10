<?php

namespace Tests\Feature;

use App\Models\NotifiedGpu;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class RefreshGpuNotificationsTest extends TestCase
{
    // DatabaseMigrations, not RefreshDatabase: the orphan-cleanup test needs
    // Schema::withoutForeignKeyConstraints(), and SQLite ignores
    // PRAGMA foreign_keys inside RefreshDatabase's wrapping transaction.
    use DatabaseMigrations;

    public function test_it_exits_early_when_notifications_are_disabled(): void
    {
        $bridge = Native::fakeBridge()->respondTo('Notifications.AreEnabled', [
            'enabled' => false,
            'armed' => true,
            'permissionGranted' => true,
        ]);

        $this->artisan('gpu:refresh-notifications')
            ->assertExitCode(0);

        // The master check ran; nothing beyond it may touch the device.
        $bridge->assertCalled('Notifications.AreEnabled');
        $bridge->assertNotCalled('Notifications.Upsert');
        $bridge->assertNotCalled('Notifications.Cancel');
    }

    public function test_it_exits_early_when_notifications_are_not_armed(): void
    {
        $bridge = Native::fakeBridge()->respondTo('Notifications.AreEnabled', [
            'enabled' => true,
            'armed' => false,
            'permissionGranted' => true,
        ]);

        $this->artisan('gpu:refresh-notifications')
            ->assertExitCode(0);

        $bridge->assertCalled('Notifications.AreEnabled');
        $bridge->assertNotCalled('Notifications.Upsert');
        $bridge->assertNotCalled('Notifications.Cancel');
    }

    public function test_it_removes_subscriptions_whose_host_is_gone(): void
    {
        // The hosts FK would reject a row pointing at a missing host; the
        // command exists to clean those up if one ever appears anyway.
        $subscription = Schema::withoutForeignKeyConstraints(
            fn () => NotifiedGpu::factory()->create([
                'host_id' => 999,
                'pci_id' => '0000:01:00.0',
                'gpu_name' => 'GeForce RTX 3080',
            ])
        );

        Native::fakeBridge()->respondTo('Notifications.AreEnabled', [
            'enabled' => true,
            'armed' => true,
            'permissionGranted' => true,
        ]);

        $this->artisan('gpu:refresh-notifications')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('notified_gpus', ['id' => $subscription->id]);
    }
}
