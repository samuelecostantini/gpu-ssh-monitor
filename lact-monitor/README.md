# Home Lab Companion

An Android app that keeps your home lab machine in your pocket: live GPU, Strata and system monitoring over SSH, remote actions with their output streaming into a live terminal, and a native GPU status notification.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## Features

- **Single host** — the lab machine is configured on first launch (name, host, port, user, password; password encrypted at rest). Edit or forget it from the Settings tab.
- **Tailscale-friendly** — designed to run over a Tailscale VPN; just use the host's `100.x.y.z` address (or its tailscale name).
- **Monitor tab** — uptime, CPU, memory, temperatures, GPUs, Strata and OpenCode, all from one script in one SSH round trip every 3 seconds (`LabSnapshotCommand`).
- **Strata** — status through `strata status --json`, presets through `strata launch --list-presets`. That list contains API keys: `StrataParser` drops them, they never reach the UI or the phone's storage.
- **GPU monitoring** — every GPU from the [LACT](https://github.com/ilya-zlobintsev/LACT) daemon; wattage and load fall back to sysfs for cards `lact` prints no power line for.
- **Actions tab** — commands run detached on the host via `nohup` (custom ones in `tmux`); a terminal modal streams their log until an exit sentinel closes it.
- **Power off** — `systemd-run --user`, then `sudo -n`, then `sudo -S` with the saved password written to stdin, never to an argument list (`PowerOffCommand`).
- **GPU notification** — a Kotlin foreground service in `nativephp/android/app/src/main/java/com/nativephp/mobile/gpumonitor/`, not a NativePHP plugin. It has its own SSH connection and never boots PHP. `App\Services\GpuStatusNotification` switches it through the `GpuMonitor.*` bridge functions.
- **Sudo toggle** — per-host switch to run `lact` through `sudo -n`, for when the daemon socket is root-only.

## How it works

```
Phone ──(Tailscale VPN)──▶ Linux lab machine
                             │
                             ▼
                       sshd ──▶ lact cli ... / sensors / systemctl ...
```

- **SSH**: [phpseclib](https://github.com/phpseclib/phpseclib) 4 (pure-PHP SSH2) — no shell exec, no external binaries. `SshClient::run()` never throws; connection and auth problems come back as a failed `CommandResult`.
- **Command pattern**: every remote operation is a small command class (`ListGpusCommand`, `GpuStatsCommand`, `LabSnapshotCommand`, `RunActionCommand`, `TailActionLogCommand`, …) implementing a shared `RemoteCommand` interface.
- **Parsing**: dedicated parsers turn remote text output into typed DTOs (`Gpu`, `GpuStats`, `SystemStats`, `StrataStatus`, `LabSnapshot`), covered by unit tests with real output samples. `ActionLogParser` splits streamed terminal chunks into complete lines, a held-back partial tail, and the `__HLC_EXIT:<code>` sentinel.
- **UI**: NativePHP SuperNative components (`NativeComponent` + `<native:*>` Blade elements). The dashboard is a `native:pager` (Monitor | Actions | Settings) with `#[Poll]` on the screen component; SSH work always runs off the render path via `$this->async()`.

## Requirements

- PHP 8.3+ and Composer
- Node.js (for the NativePHP mobile toolchain)
- JDK 17
- Android SDK (for building the APK)
- A Linux lab machine reachable over SSH, with [LACT](https://github.com/ilya-zlobintsev/LACT) installed for GPU stats

## Setup

All commands below are run from inside the `lact-monitor/` folder (the project root):

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

## Building the app

Run on a connected Android device with USB debugging enabled:

```bash
php artisan native:run android
```

Or build a debug APK without a device:

```bash
php artisan native:build-debug-apk
```

The APK lands in `nativephp/android/app/build/outputs/apk/debug/app-debug.apk`. Install it with:

```bash
adb install -r -d nativephp/android/app/build/outputs/apk/debug/app-debug.apk
```

> **First launch** shows "Loading…" for 20–30 seconds while the app unpacks — that's normal, not a hang.

## Project layout

```
app/
├── NativeComponents/   # Screens: Dashboard, StrataMonitor, HostForm, GpuList, GpuDetail
├── Ssh/
│   ├── SshClient.php   # phpseclib SSH2 wrapper (never throws)
│   └── Commands/       # Command pattern: one class per remote operation
├── Parsers/            # Remote output → DTOs (incl. the action log tail)
├── Data/               # Gpu, GpuStats, SystemStats, LabActions (JSON-round-trippable)
└── Models/Host.php     # Encrypted password, sudo flag
resources/views/native/ # EDGE Blade views for each screen
```

The remote action commands live in `app/Data/LabActions.php`.

The Kotlin side has its own unit tests:

```bash
cd nativephp/android && ./gradlew testDebugUnitTest --tests '*gpumonitor*'
```

## License

MIT.