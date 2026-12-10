# Lact Monitor

An Android app for monitoring AMD GPUs on your Linux machines over SSH. It speaks to the [LACT](https://github.com/ilya-zlobintsev/LACT) daemon (Linux AMD GPU controller) and pretty-prints what the CLI knows: your GPUs, their live stats, and their full info.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## Features

- **Multiple hosts** — save as many Linux boxes as you like (name, host, port, user, password). Passwords are encrypted at rest with Laravel's `encrypted` cast.
- **Tailscale-friendly** — designed to run over a Tailscale VPN; just add the host's `100.x.y.z` address (or its tailscale name).
- **Sudo toggle** — per-host switch to wrap every remote call in `sudo -n`, for when the lact daemon socket is root-only.
- **lact detection** — the app checks that `lact` is actually installed on the host before trying to use it.
- **GPU list** — see every GPU on the host with its PCI ID, name, and type.
- **Live stats** — per-GPU polling of clocks, voltage, power, temperatures, VRAM, fan speed, and throttling reasons.
- **GPU info** — the full `lact cc info`-style breakdown for any GPU.
- **Persistent GPU notifications** — subscribe to individual GPUs from the notification settings screen; each subscribed GPU keeps a persistent Android notification refreshed in the background over SSH. Notification timing uses exact alarms; some OEMs (Xiaomi, Samsung, Huawei) may still defer or kill background refresh unless the app is exempted from battery optimization.

## How it works

```
Phone ──(Tailscale VPN)──▶ Linux host
                             │
                             ▼
                       sshd ──▶ lact cli ...
```

- **SSH**: [phpseclib](https://github.com/phpseclib/phpseclib) 4 (pure-PHP SSH2) — no shell exec, no external binaries.
- **Command pattern**: every remote operation is a small command class (`CheckLactInstalledCommand`, `ListGpusCommand`, `GpuInfoCommand`, `GpuStatsCommand`) implementing a shared `RemoteCommand` interface.
- **Parsing**: dedicated parsers turn `lact` CLI text output into typed DTOs (`Gpu`, `GpuInfo`, `GpuStats`), covered by unit tests with real `lact` output samples.
- **UI**: NativePHP SuperNative components (`NativeComponent` + `<native:*>` Blade elements) with `#[Poll]` for live stats. SSH work always runs off the render path via `$this->async()`.

## Requirements

- PHP 8.3+ and Composer
- Node.js (for the NativePHP mobile toolchain)
- JDK 17
- Android SDK (for building the APK)
- A Linux host with [LACT](https://github.com/ilya-zlobintsev/LACT) installed, reachable over SSH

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
├── NativeComponents/   # Screens: Hosts, HostForm, GpuList, GpuDetail
├── Ssh/
│   ├── SshClient.php   # phpseclib SSH2 wrapper (never throws)
│   └── Commands/       # Command pattern: one class per remote operation
├── Parsers/            # lact CLI output → DTOs
├── Data/               # Gpu, GpuInfo, GpuStats (JSON-round-trippable)
└── Models/Host.php     # Encrypted password, sudo flag
resources/views/native/ # EDGE Blade views for each screen
```

## License

MIT.
