# Home Lab Companion

An Android app that keeps your home lab machine in your pocket: live GPU/CPU/RAM/temperature monitoring over SSH, plus one-tap remote actions with their output streaming into a live terminal.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## Features

- **Single host** — the lab machine is configured on first launch (name, host, port, user, password; password encrypted at rest with Laravel's `encrypted` cast). Edit or forget it from the Actions tab.
- **Tailscale-friendly** — designed to run over a Tailscale VPN; just use the host's `100.x.y.z` address (or its tailscale name).
- **Monitor tab** — CPU usage (overall + per core) and load average from two `/proc/stat` samples, memory and swap from `free -b`, temperatures from `sensors -j` (falling back to `/sys/class/thermal`), all in one SSH round trip every 3 seconds.
- **GPU monitoring** — every GPU from the [LACT](https://github.com/ilya-zlobintsev/LACT) daemon with live VRAM, temperature, power and throttling stats; tap through for the full detail screen (trend charts, meters, complete `lact` info).
- **Actions tab** — remote commands (start OpenCode, start cosyra, launch Strata, power off) run detached on the host via `nohup`; a full-screen terminal modal streams their log file live, 1 line/second, until an exit sentinel closes the stream.
- **Sudo toggle** — per-host switch to wrap monitoring calls in `sudo -n`, for when the lact daemon socket is root-only. Actions define their own privileges (poweroff carries its own `sudo -n`).
- **Strata placeholder** — the Strata monitor card is muted until step 2 wires it up over HTTP.

## How it works

```
Phone ──(Tailscale VPN)──▶ Linux lab machine
                             │
                             ▼
                       sshd ──▶ lact cli ... / sensors / systemctl ...
```

- **SSH**: [phpseclib](https://github.com/phpseclib/phpseclib) 4 (pure-PHP SSH2) — no shell exec, no external binaries. `SshClient::run()` never throws; connection and auth problems come back as a failed `CommandResult`.
- **Command pattern**: every remote operation is a small command class (`ListGpusCommand`, `GpuStatsCommand`, `SystemStatsCommand`, `RunActionCommand`, `TailActionLogCommand`, …) implementing a shared `RemoteCommand` interface.
- **Parsing**: dedicated parsers turn remote text output into typed DTOs (`Gpu`, `GpuStats`, `SystemStats`), covered by unit tests with real output samples. `ActionLogParser` splits streamed terminal chunks into complete lines, a held-back partial tail, and the `__HLC_EXIT:<code>` sentinel.
- **UI**: NativePHP SuperNative components (`NativeComponent` + `<native:*>` Blade elements). The dashboard is a `native:pager` (Monitor | Actions) with `#[Poll]` on the screen component; SSH work always runs off the render path via `$this->async()`.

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
├── NativeComponents/   # Screens: Dashboard, HostForm, GpuList, GpuDetail
├── Ssh/
│   ├── SshClient.php   # phpseclib SSH2 wrapper (never throws)
│   └── Commands/       # Command pattern: one class per remote operation
├── Parsers/            # Remote output → DTOs (incl. the action log tail)
├── Data/               # Gpu, GpuStats, SystemStats, LabActions (JSON-round-trippable)
└── Models/Host.php     # Encrypted password, sudo flag
resources/views/native/ # EDGE Blade views for each screen
```

The remote action commands live in `app/Data/LabActions.php` — edit the command strings there to point at your real services. The power off action needs passwordless sudo for the SSH user (`NOPASSWD` in sudoers).

## License

MIT.