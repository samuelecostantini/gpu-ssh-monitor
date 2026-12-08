# Lact Monitor

An Android app for monitoring AMD GPUs on your Linux machines over SSH. It talks to the [lact](https://github.com/ambient-Linux/lact) daemon (Linux AMD GPU controller) and pretty-prints what the CLI knows: your GPUs, their live stats, and their full info.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## Repository layout

```
.
├── lact-monitor/   # The full project source code (Laravel + NativePHP)
└── README.md       # This file
```

## Download the app

Grab the latest APK from the [Releases](../../releases) page and install it on your Android device:

```bash
adb install -r -d lact-monitor-v1.0.0-debug.apk
```

> **First launch** shows "Loading…" for 20–30 seconds while the app unpacks — that's normal, not a hang.

## Run it yourself

The complete source code lives in the [`lact-monitor/`](lact-monitor) folder. See its [README](lact-monitor/README.md) for setup, building, and project layout.

## License

MIT.