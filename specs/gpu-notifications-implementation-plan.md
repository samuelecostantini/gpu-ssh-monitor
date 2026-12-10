# GPU Notifications — Implementation Plan (for a small model)

You are finishing a feature on branch `feature/gpu-notifications` in the repo
`/home/samuele/projects/lact-monitor`. Follow the tasks IN ORDER. Do not
invent APIs. If a task says "read file X", read it before editing.

## Golden rules

1. The Laravel app lives in `lact-monitor/lact-monitor/` (call this the APP ROOT).
   Run ALL `php artisan`, `vendor/bin/pint`, and `php artisan test` commands from the APP ROOT.
2. Do NOT invent class names or methods. Before calling anything, find it with grep
   and copy the exact signature from an existing file.
3. Match the style of existing files exactly (see `app/NativeComponents/Hosts.php`
   and `resources/views/native/hosts.blade.php`).
4. After ALL tasks: run `vendor/bin/pint --dirty --format agent` from the APP ROOT.
5. Run the tests after each task that touches PHP: `php artisan test --compact <path>`.

## Facts you can trust (already verified)

- Routes file: `routes/mobile.php`, style: `Route::native('/settings', NotificationSettings::class);`
- Components extend `Native\Mobile\Edge\NativeComponent` and define `render(): View`
  returning `view('native.<name>', [...])`. See `Hosts.php`.
- Method DI works on component methods AND `#[Poll(...)]` methods: class-typed
  params are filled from the container; scalar params are filled positionally
  from the registered expression (e.g. expression `setGpuSubscription(5, 0)` plus a
  toggle event bool fills `(int $hostId, int $index, bool $enabled)` AFTER any
  class param... actually: class params first in the signature, then scalars in
  expression order, then the event value LAST).
- `GpuNotifier` (`app/Services/GpuNotifier.php`) already has:
  - `upsert(NotifiedGpu $notifiedGpu, Gpu $gpu, GpuStats $stats, Host $host, string $updatedAt = ''): void`
  - `cancel(NotifiedGpu $notifiedGpu): void`
  - `cancelAll(): void`, `requestPermission(): void`, `setBackgroundRefresh(bool $enabled): void`
  - `areEnabled(): array` — currently returns `['enabled' => bool, 'armed' => bool]`
- SSH commands pattern (copy from `RefreshGpuNotifications.php`):
  `$client = SshClient::forHost($host);`
  `(new ListGpusCommand)->execute($client)` — returns CommandResult
  `(new GpuStatsCommand($gpu->pciId))->execute($client)` — returns CommandResult
  Parse with `(new App\Parsers\GpuListParser)->parse($result->output)` and
  `(new App\Parsers\GpuStatsParser)->parse($result->output)`.
- `NotifiedGpu` model: a ROW EXISTING = user is subscribed. It has
  `notification_id`, `nextNotificationId()`, `pci_id`, `gpu_name`.
  `Host` has a `notifiedGpus()` hasMany relation. Factory: `NotifiedGpu::factory()`.
- Tests: copy the style of `tests/Feature/HostsScreenTest.php`. Use
  `Native::fakeBridge()->respondTo('Notifications.AreEnabled', [...])`,
  `Native::assertCalled(...)`, `Native::assertNothingCalled()`,
  `AsyncTask::fake()` (+ `AsyncTask::clearFake()` in tearDown), `RefreshDatabase`.
  Create tests with `php artisan make:test --phpunit {Name}` (no directory prefix).

---

## Task 1 — Extend `GpuNotifier::areEnabled()`

File: `app/Services/GpuNotifier.php`

1. Read the file. Find `areEnabled()` (near the bottom).
2. Change its PHPDoc `@return` to `array{enabled: bool, armed: bool, permissionGranted: bool}`.
3. The Kotlin side already returns `permissionGranted`. Parse it the same way as
   `enabled`/`armed`:
   `$permissionGranted = (bool) ($decoded['permissionGranted'] ?? $decoded['data']['permissionGranted'] ?? false);`
4. Return `['enabled' => ..., 'armed' => ..., 'permissionGranted' => ...]`.
   ALSO update the two early returns (the `! function_exists` guard and the
   `$response === null` guard) to include `'permissionGranted' => false`.
5. Do NOT change any caller. Adding a key is backward compatible.

Verify: `php artisan test --compact` (nothing should break).

## Task 2 — Create the `GpuSubscriptionSync` service

File: `app/Services/GpuSubscriptionSync.php` (it exists but is EMPTY — replace it completely)

1. Read `app/Console/Commands/RefreshGpuNotifications.php` first. Its private
   method `refreshHost()` contains all the logic you must MOVE (not rewrite).
2. Create the service:

```php
<?php

namespace App\Services;

use App\Models\Host;
use App\Models\NotifiedGpu;
use Illuminate\Support\Facades\Log;

class GpuSubscriptionSync
{
    public function __construct(private readonly GpuNotifier $notifier) {}

    /**
     * Refresh every subscription of one host. A host that cannot be reached
     * keeps its last-good notifications: log and move on.
     */
    public function syncHost(Host $host, $subscriptions): void
    {
        // Move the body of RefreshGpuNotifications::refreshHost() here:
        // - SshClient::forHost($host), run ListGpusCommand, keyBy('pciId')
        // - on failure: Log::warning + return (keep last-good)
        // - for each subscription: GPU gone -> notifier->cancel() + delete row
        //   GPU present -> run GpuStatsCommand, on success notifier->upsert(...)
        //   on stats failure: Log::warning, keep last-good
    }
}
```

3. Type the `$subscriptions` param properly: it is an
   `Illuminate\Database\Eloquent\Collection` of `NotifiedGpu` (all belonging to `$host`).
4. Keep the exact same Log::warning keys and messages as the original method.
5. Delete nothing from the command yet.

Verify: `php artisan test --compact` still passes.

## Task 3 — Refactor `RefreshGpuNotifications` to delegate

File: `app/Console/Commands/RefreshGpuNotifications.php`

1. Change `handle(GpuNotifier $notifier)` to `handle(GpuNotifier $notifier, GpuSubscriptionSync $sync)`.
2. KEEP: the enabled+armed early-skip and the orphan-row cleanup (`$host === null` branch).
3. REPLACE the call `$this->refreshHost($notifier, $hostId, $hostSubscriptions, $host)`
   with `$sync->syncHost($host, $hostSubscriptions)`.
4. DELETE the private `refreshHost()` method and now-unused imports.
5. The try/catch around the per-host call stays in `handle()` OR moves into
   `syncHost()` — keep behavior: one broken host must not stop the others.

Verify: `php artisan test --compact`.

## Task 4 — Notification settings screen

Three files, follow `Hosts.php` / `hosts.blade.php` conventions closely.

### 4a. Component: `app/NativeComponents/NotificationSettings.php` (new)

1. `render(): View` passes:
   - `$status` = `$this->notifier->areEnabled()` (inject GpuNotifier via constructor promotion)
   - `$hosts` = hosts that have subscriptions: `Host::with('notifiedGpus')->whereHas('notifiedGpus')->orderBy('name')->get()`
2. Public method `toggleNotifications(bool $enabled): void`:
   - true  -> `$this->notifier->requestPermission(); $this->notifier->setBackgroundRefresh(true);`
   - false -> `$this->notifier->cancelAll(); $this->notifier->setBackgroundRefresh(false);`
   - Then re-render (just return; render() re-runs automatically).
3. Public method `setGpuSubscription(GpuNotifier $notifier, int $hostId, int $gpuIndex, bool $enabled): void`
   — signature order matters: class param FIRST, then scalars; the toggle event bool arrives LAST.
   - Load host + its current GPU list the same way the blade shows it
     (run `ListGpusCommand` via `SshClient::forHost($host)` + `GpuListParser`,
     exactly like Task 2's service — reuse `GpuSubscriptionSync` if convenient,
     but this method needs the CURRENT device list, not just subscribed rows).
   - `$gpu` = list item at `$gpuIndex`; find existing `NotifiedGpu` row by `host_id` + `pci_id`.
   - `$enabled` true and no row: create row (`NotifiedGpu::create([...])` with
     `notification_id` from `$row->nextNotificationId()` pattern — read the model to get it right),
     fetch stats and `upsert()` once.
   - `$enabled` false and row exists: `cancel()` the row, then `$row->delete()`.
   - Wrap SSH work in try/catch + `Log::warning` (never crash the screen).

### 4b. Blade: `resources/views/native/notification-settings.blade.php` (new)

1. Read `resources/views/native/hosts.blade.php` and copy its page structure EXACTLY.
2. Master toggle: a `<native:toggle>` bound to `$status['enabled']`, with a change
   handler calling `toggleNotifications($event.value)`. Search the repo for existing
   `<native:toggle` usage (`grep -rn "native:toggle" resources/views/`) and copy its
   attribute style; if none exists, use `value` + `on-change` attributes.
3. Show a warning line when `$status['permissionGranted']` is false.
4. One card per host in `$hosts`; inside, one row per subscribed GPU showing
   `gpu_name`, plus a toggle whose change handler is
   `setGpuSubscription({{ $host->id }}, {{ $loop->index }}, $event.value)`.
   NOTE: `$loop->index` must match the index of the CURRENT device list rendered
   server-side — render the device list from the same source used in 4a.3.

### 4c. Route: `routes/mobile.php`

Add: `Route::native('/settings', NotificationSettings::class);` and the `use` import.

Verify: `php artisan test --compact` (add a smoke test in Task 8).

## Task 5 — Hosts screen: settings button + poll + cancel on remove

Files: `resources/views/native/hosts.blade.php`, `app/NativeComponents/Hosts.php`

1. In `hosts.blade.php`: add a settings action in the top bar:
   `<x-native-top-bar-action id="settings" icon="settings" label="Settings" url="/settings" />`
   (match the exact component/attribute style already used in that file; if the
   file uses a different top-bar mechanism, copy it).
   RISK NOTE: if `icon="settings"` does not render on device, replace with a typed
   `AndroidSymbol` case used elsewhere — do not guess, grep for existing icons.
2. In `Hosts.php` add:

```php
#[\Native\Mobile\Server\Attributes\Poll(20000)]  // grep vendor/app for the real Poll attribute namespace first!
public function refreshNotifications(GpuNotifier $notifier, GpuSubscriptionSync $sync): void
{
    $status = $notifier->areEnabled();
    if (! $status['enabled'] || ! $status['armed']) {
        return;
    }
    // foreach host WITH subscriptions: $sync->syncHost($host, $subscriptions); try/catch per host
}
```

   IMPORTANT: find the real `Poll` attribute namespace by grepping
   `vendor/nativephp` / `vendor/native` for `Attribute` + `Poll` and an existing
   usage example. Use exactly that.
3. In `Hosts::remove(int $id)`: BEFORE deleting, load the host WITH `notifiedGpus`,
   loop `$notifier->cancel($row)` for each row, then delete. Inject `GpuNotifier`
   as a method param (DI works on component methods).

Verify: `php artisan test --compact` (HostsScreenTest must still pass).

## Task 6 — `HostForm::delete` cancels notifications

File: `app/NativeComponents/HostForm.php`

1. Find `delete()` (around lines 100–107).
2. Add a `GpuNotifier $notifier` method param.
3. Before the host is deleted: load `$host->notifiedGpus`, loop
   `$notifier->cancel($row)`. Then keep the existing delete logic untouched.

Verify: `php artisan test --compact tests/Feature/HostFormScreenTest.php`.

## Task 7 — `GpuDetail::fetchStats()` piggyback upsert

File: `app/NativeComponents/GpuDetail.php`

1. Read the file; find `fetchStats()` and its async finished callback (~lines 149–155).
2. Inside the FINISHED callback only (never in the blocking path), add:
   - Skip unless `$this->info?->gpuId` is set (that is the PCI id).
   - Find the `NotifiedGpu` row for this screen's host + that `pci_id`. If none: return.
   - `$status = $notifier->areEnabled();` skip if `! $status['enabled'] || ! $status['armed']`.
   - Build `new Gpu($index, $pciId, $notifiedGpu->gpu_name, $gpuType)` from the
     data you already have on the screen + the stored row.
   - `$notifier->upsert($notifiedGpu, $gpu, $stats, $host, $this->lastUpdated ?? '')`
     using the stats the callback just fetched.
   - Wrap EVERYTHING in try/catch + `Log::warning`. A failure must never break the screen.
3. The async closure rules (already established): closures must be Serializable —
   capture ONLY static/simple values, mutate state from `->finished()` / `->failed()`.

Verify: `php artisan test --compact tests/Feature/GpuDetailScreenTest.php`.

## Task 8 — Tests (three files)

Create with `php artisan make:test --phpunit {Name}` from the APP ROOT.

### 8a. `tests/Unit/GpuNotifierTextTest.php`
- Pure unit test, NO Native bridge, NO database.
- Test `collapsedText()`: VRAM + max temp + fan segments joined by ' · ';
  empty GpuStats -> empty string; missing segments omitted.
- Test `expandedText()`: one line per sensor/clock/voltage/power/fan;
  'Updated ...' line only when `$updatedAt !== ''`.
- Build `GpuStats` DTOs with named args (all params optional).

### 8b. `tests/Feature/NotificationSettingsTest.php`
- `RefreshDatabase`, style-copy from `tests/Feature/HostsScreenTest.php`.
- Test 1: screen renders (fake bridge `Notifications.AreEnabled` returns
  `{"enabled":true,"armed":true,"permissionGranted":true}`).
- Test 2: master toggle OFF calls `Notifications.CancelAll` +
  `Notifications.SetBackgroundRefresh` with enabled=false (use
  `->toggle(...)` targeting the toggle by its `ref` or full expression — with
  several toggles sharing a method name, target by ref).
- No SSH in these tests: only hosts WITHOUT subscriptions, or fake the bridge only.

### 8c. `tests/Feature/RefreshGpuNotificationsTest.php`
- `RefreshDatabase`.
- Test 1: disabled (`enabled=false`) -> `artisan gpu:refresh-notifications` exits,
  `Native::assertNothingCalled()` beyond AreEnabled, NO ssh (no hosts needed).
- Test 2: not armed (`armed=false`) -> same assertions.
- Test 3: orphan cleanup — a `NotifiedGpu` whose host row is gone gets deleted
  (fake bridge enabled+armed=true).

Verify: `php artisan test --compact` — ENTIRE suite green.

## Task 9 — Finalize

From the APP ROOT:

1. `vendor/bin/pint --dirty --format agent` (fix mode, NOT --test).
2. `lact-monitor/lact-monitor/README.md`: add one bullet under Features about
   persistent Android GPU notifications, plus this caveat sentence:
   "Notification timing uses exact alarms; some OEMs (Xiaomi, Samsung, Huawei) may
   still defer or kill background refresh unless the app is exempted from battery optimization."
3. Repo-root `specs/gpu-notifications.md`, section 2 migration table: DELETE the
   stale row describing an `enabled` column (~line 108). The design decision is:
   there is NO `enabled` column; row existence = subscription; master toggle state
   lives in the Kotlin armed marker file.
4. Build the debug APK: `php artisan native:build-debug-apk` (long; run and wait).
5. Manual checklist on a device — follow `specs/gpu-notifications.md` section 5
   exactly; report each item's result.

## Definition of done

- `php artisan test --compact` fully green.
- `vendor/bin/pint --dirty --format agent` reports no changes needed after running it.
- `git status` shows only intended files; `GpuSubscriptionSync.php` is no longer empty.
- README + specs updated; APK builds; checklist executed.