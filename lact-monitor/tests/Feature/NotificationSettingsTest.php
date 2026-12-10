<?php

namespace Tests\Feature;

use App\Models\Host;
use App\NativeComponents\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_the_configured_hosts(): void
    {
        // 127.0.0.1:1 — nothing listens, so render()'s synchronous
        // list-gpus fetch gets an instant connection refusal instead of
        // a 10 s timeout per host (the factory's random IPv4 default).
        Host::factory()->create([
            'name' => 'Gaming PC',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        Native::fakeBridge()->respondTo('Notifications.AreEnabled', [
            'enabled' => true,
            'armed' => true,
            'permissionGranted' => true,
        ]);

        Native::test(NotificationSettings::class)
            ->assertSee('Gaming PC');
    }

    public function test_the_master_toggle_off_cancels_every_notification_and_disarms_refresh(): void
    {
        Host::factory()->create([
            'name' => 'Gaming PC',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'test',
            'password' => 'test',
        ]);

        $bridge = Native::fakeBridge()->respondTo('Notifications.AreEnabled', [
            'enabled' => true,
            'armed' => true,
            'permissionGranted' => true,
        ]);

        Native::test(NotificationSettings::class)
            ->toggle('toggleNotifications', false);

        $bridge->assertCalled('Notifications.CancelAll');
        $bridge->assertCalled('Notifications.SetBackgroundRefresh', fn (array $params) => $params === ['enabled' => false]);
    }
}
