# Spec: Persistent GPU Notifications

Branch: `feature/gpu-notifications` (from `main`)
Status: planned
Scope: Android only (NativePHP Mobile 4.9 + mobile-ui 0.11)

> Note: written to the OpenCode plan directory because plan mode blocks writes elsewhere.
> Move to `specs/gpu-notifications.md` in the repo once a build agent is active.

## Goal

One **persistent notification per GPU** on the Android device, showing live lact stats:

- **Collapsed** (status bar / shade): GPU name + host, VRAM occupied, max temperature, fan speed.
- **Expanded** (pull-down): full stats — every temperature sensor, GPU/VRAM clocks, voltage, power usage + cap, throttling status, fan RPM + control mode, last-updated time.
- **Toggleable from a settings screen**: the user chooses which GPUs appear in the notification panel.
- **Background refresh**: notifications keep updating (~every 60 s) even when the app is closed.

## Non-goals (v1)

- Threshold alerts (heads-up on high temp / throttling) — easy follow-up on top of this.
- iOS / Dynamic Island (`nativephp/mobile-dynamic-notifications` is iOS-only).
- Per-GPU or per-host refresh intervals (fixed: 20 s foreground, 60 s background).
- Notification tap deep-linking to the GPU detail screen (v1 tap just opens the app).
- Rich/remote assets in the notification.

## Architecture

PHP drives everything (settings, formatting, scheduling); Kotlin stays a thin bridge
(notifications, permissions, alarms). Background updates reuse the exact same code path
as foreground refreshes:

```
AlarmReceiver (Kotlin, ~60s)
   └─> PHPBridge.runArtisan('gpu:refresh-notifications')   [headless PHP boot]
         └─> RefreshGpuNotifications command
               └─> for each enabled NotifiedGpu: SSH (phpseclib) → lact cli stats
                     └─> GpuNotifier::upsert() → nativephp_call('Notifications.Upsert')
```

Foreground refreshes piggyback on existing polling:

- Home screen (`Hosts`): `#[Poll(20000)]` async refresh of all subscribed GPUs.
- GPU detail (`GpuDetail`): piggyback on the existing 3 s stats poll.

Key enablers verified in the installed core (`nativephp/mobile` 4.9.0):

- `PHPBridge.runArtisan(context, command)` — headless artisan runner.
- `registerContextBridgeFunctions()` — bridge functions usable by screen-less PHP.
- Bridge registry pattern: `BridgeFunction` interface + `BridgeFunctionRegistry::register('Name.Action', fn)`.

## 1. Kotlin side (`nativephp/android/`)

### New files — package `com.nativephp.mobile.notifications`

`NotificationFunctions.kt` — bridge functions implementing `BridgeFunction`:

| Function | Behaviour |
| --- | --- |
| `Notifications.RequestPermission` | `POST_NOTIFICATIONS` prompt via `ActivityResultContracts.RequestPermission` (API 33+); needs the Activity. |
| `Notifications.AreEnabled` | Permission status + app notifications enabled; context-only. |
| `Notifications.Upsert` | Create/update the notification. Params: `id` (int), `title`, `subtitle`, `text` (collapsed), `expandedText`, `ongoing` (bool). Builds `NotificationCompat` with `FLAG_ONGOING_EVENT` when persistent (not swipeable), `BigTextStyle` for the expanded body, `setOnlyAlertOnce(true)` so periodic refreshes don't re-alert, `setAutoCancel(false)`, tap → launch intent for the app. |
| `Notifications.Cancel` | Dismiss by `id`. |
| `Notifications.CancelAll` | Dismiss everything the app posted. |

`GpuNotificationAlarmScheduler.kt`

- Arms/cancels a repeating exact alarm (~60 s) via `AlarmManager.setExactAndAllowWhileIdle`.
- Writes a marker file when notifications are enabled so the boot receiver knows to re-arm.

`GpuNotificationReceiver.kt` (`BroadcastReceiver`)

- `goAsync()` + background executor thread (never block the main thread — SSH work takes seconds).
- Runs `PHPBridge.runArtisan(context, 'gpu:refresh-notifications')`, then re-arms the next alarm, then `pendingResult.finish()`.

`GpuNotificationBootReceiver.kt` (`BroadcastReceiver`, `BOOT_COMPLETED`)

- If the marker file exists, re-arms the alarm.

`res/drawable/ic_gpu_monitor.xml`

- Small notification icon: white-silhouette vector (GPU/memory-chip glyph).

### Notification channel

- Id `gpu_monitoring`, name "GPU monitoring", **DEFAULT importance** (persistent monitoring;
  avoids a heads-up popup on every 60 s refresh), no sound, `setOnlyAlertOnce(true)`.

### Modified files

- `bridge/BridgeFunctionRegistration.kt` — one clearly-marked block registering the four
  functions. Activity-dependent ones in `registerBridgeFunctions()`; context-only ones
  (`AreEnabled`, `Cancel`, `CancelAll`, `Upsert`) also in the context path so headless PHP
  can call them.
- `AndroidManifest.xml` — add permissions `POST_NOTIFICATIONS`, `RECEIVE_BOOT_COMPLETED`,
  `SCHEDULE_EXACT_ALARM`, `USE_EXACT_ALARM`; register both receivers.

## 2. Database

Migration `create_notified_gpus_table`:

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `host_id` | FK → `hosts`, cascadeOnDelete | |
| `pci_id` | string | stable identity of the GPU |
| `gpu_name` | string | display name at subscribe time |
| `notification_id` | int, unique | assigned on subscribe (max+1) — stable Android notification id |
| `timestamps` | | |

Plus `NotifiedGpu` model (casts) and factory.

## 3. PHP side

### `app/Services/GpuNotifier.php`

Pure formatting + thin bridge calls (no SSH here — callers fetch stats):

- `payload(Gpu $gpu, GpuStats $stats, Host $host, string $updatedAt): array` — collapsed + expanded strings:
  - Collapsed text: `8.2/16.0 GiB · 72 °C · Fan 45 %` (max temp = highest across all sensors).
  - Expanded: all temp sensors, GPU/VRAM clocks, voltage, power usage + cap (+ per-sensor power), throttling, fan RPM + control mode, last-updated.
  - Null-tolerant: every `GpuStats` field is optional.
- `upsert(NotifiedGpu, Gpu, GpuStats, Host)` — builds the Upsert params, `nativephp_call('Notifications.Upsert', …)`.
- `cancel(NotifiedGpu)`, `cancelAllForHost(Host)`, `requestPermission()`, `areEnabled()`.
- Dev-machine safe: `nativephp_call` has a pure-PHP fallback off-device (core `NativeServiceProvider`), so this never crashes in tests/Jump.

### `app/Console/Commands/RefreshGpuNotifications.php` (`gpu:refresh-notifications`)

- Iterates enabled `NotifiedGpu` rows with an existing host; per GPU: SSH `GpuStatsCommand` → parse → `GpuNotifier::upsert()`.
- Cancels notifications for subscribed GPUs that no longer exist on the host.
- On SSH failure: keep the last-good notification (no flicker), log the error.
- Runs synchronously — it only ever runs from the background receiver or manually.

### Settings screen

- `app/NativeComponents/NotificationSettings.php` + `resources/views/native/notification-settings.blade.php`.
- Route `/settings` in `routes/mobile.php`.
- Content:
  - **Master enable** — requests `POST_NOTIFICATIONS` (bridge), shows permission status, arms/cancels the alarm scheduler (via a small bridge call or by running the scheduler through artisan), cancels everything when disabled.
  - **Per host** — async `ListGpusCommand` fetch, per-GPU toggle switches:
    - ON → create/enable `NotifiedGpu` row (assign `notification_id`), upsert an initial notification.
    - OFF → delete row + `Notifications.Cancel`.
- Entry point: trailing action on the home top-bar (verify `native:top-bar` trailing API during implementation; fallback: a list row on the home screen).

### Refresh hooks

- `Hosts` component: `#[Poll(20000)] refreshNotifications()` — async SSH stats for every enabled row → `upsert()` (same async/finished pattern as `GpuDetail`, render path never blocked).
- `GpuDetail::fetchStats()` finished callback: if that GPU is subscribed → `upsert()` (3 s freshness while watching).
- `Hosts::remove()`: cancel all notifications for the deleted host (DB cascade handles rows; notifications need the explicit bridge cancel).
- App launch: first home-screen poll covers it; alarm arming is idempotent.

## 4. Tests

- **Unit** — `GpuNotifierTest`: payload formatting (VRAM GiB math, max temp across sensors, fan formatting, expanded lines, all-null stats).
- **Feature** — settings component: toggling on creates `NotifiedGpu` + assigns unique `notification_id`; toggling off deletes row and calls cancel (assert via `Native::fakeBridge()`); master toggle requests permission.
- **Feature** — `RefreshGpuNotifications`: updates enabled rows, cancels orphans, skips disabled rows. SSH is not fakeable at the socket level — if `SshClient` proves hard to stub, cover the command's selection/cancellation logic with reachable-host fixtures and verify SSH paths manually.
- Follow project conventions: `php artisan make:test --phpunit`, factories, `vendor/bin/pint --dirty --format agent` before finalizing.

## 5. Build & manual verification

`php artisan native:build-debug-apk`, install with `adb install -r -d`, then:

1. Settings → enable → permission prompt appears.
2. Subscribe a GPU → persistent notification appears: collapsed shows VRAM / max temp / fan; expanded shows full stats; cannot be swiped away.
3. Numbers update while the app is open (≤ 20 s; 3 s on the detail screen).
4. Kill the app → notification keeps refreshing (~60 s).
5. Toggle GPU off → notification disappears.
6. Reboot device → alarm re-arms after first app-open or boot.
7. Delete a host → its notifications are gone.

## Risks & notes

- **Exact alarms (Android 12+):** `USE_EXACT_ALARM` is fine for the sideloaded debug APK; Play Store distribution would require the user to grant `SCHEDULE_EXACT_ALARM` in system settings. Fallback if needed: inexact repeating alarms (no permission, less precise under Doze).
- OEM battery optimizers can delay alarms — document in the app README.
- Headless PHP boot costs a few seconds on first wake — acceptable at 60 s intervals.
- `BridgeFunctionRegistration.kt` is a core file; the project tracks `nativephp/android` in git, so changes are diff-visible if a NativePHP update touches it. All custom code lives in its own package to minimise merge surface.
- Android-only: an iOS build later would need Swift twins of the bridge functions (or the paid plugin).

## Order of work

1. ~~Branch `feature/gpu-notifications`~~ (done)
2. DB: migration + `NotifiedGpu` model + factory
3. Kotlin: bridge functions, channel, icon, manifest, registration block
4. `GpuNotifier` service + unit tests
5. Settings screen: route, component, blade, home entry, toggles + feature tests
6. Refresh hooks: `Hosts` poll, `GpuDetail` piggyback, host-delete cancel
7. Background: artisan command, alarm scheduler, receivers, boot re-arm
8. Build APK + manual checklist above
9. README: notifications section + exact-alarm caveat