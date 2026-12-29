# Home Lab Companion

An Android app that keeps your home lab machine in your pocket: live GPU/CPU/RAM/temperature monitoring over SSH, plus one-tap remote actions (start services, power off) with their output streaming into a live terminal.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## What is Home Lab Companion?

Home Lab Companion turns your phone into a companion dashboard for a single Linux lab machine. It SSHes into the host and reads GPU stats from the [LACT](https://github.com/ilya-zlobintsev/LACT) daemon (Linux AMD GPU controller) plus system stats straight from `/proc`, `free` and `sensors` — no agent, no web server, no port forwarding beyond plain SSH:

- **Single host** — one lab machine, configured on first launch (credentials encrypted at rest on the phone).
- **Monitor tab** — CPU usage (overall + per core), load average, memory and swap, temperature sensors, and every GPU with live VRAM/temp/power stats. Tap a GPU for the full detail screen with trend charts.
- **Actions tab** — remote commands (start OpenCode, start cosyra, launch Strata, power off) that run detached on the host while a full-screen terminal streams their output live.
- **Tailscale-friendly** — designed to run over a Tailscale VPN; just use the host's `100.x.y.z` address or its Tailscale name.
- **Sudo support** — per-host toggle for when the LACT daemon socket is root-only; destructive actions carry their own `sudo -n`.

```
Phone ──(Tailscale VPN)──▶ Linux lab machine
                             │
                             ▼
                           sshd ──▶ lact cli ... / sensors / systemctl ...
```

## Download the app

Grab the latest APK from the [Releases](../../releases) page and install it on your Android device:

```bash
adb install -r -d home-lab-companion-v1.0.0-debug.apk
```

Or transfer the APK to the phone and open it (allow installs from unknown sources).

> **First launch** shows "Loading…" for 20–30 seconds while the app unpacks — that's normal, not a hang.

## Tutorial: get started

### 1. Prepare the Linux host

The host needs to be reachable over SSH. Most Linux distros already have an SSH server; if not:

```bash
# Debian / Ubuntu
sudo apt install openssh-server
sudo systemctl enable --now ssh

# Fedora / Arch
sudo systemctl enable --now sshd
```

If you're away from home, install [Tailscale](https://tailscale.com) on both the phone and the host — the app works great over the VPN.

### 2. Install LACT on the host (if it isn't there)

The GPU monitoring reads from the LACT daemon, so the host needs LACT installed. The app even checks for it: if it's missing, "Test connection" will tell you.

Install it with your package manager:

```bash
# Arch Linux
sudo pacman -S lact

# Fedora
sudo dnf install lact
# (or via COPR, for the latest version: sudo dnf copr enable ilyaz/LACT && sudo dnf install lact)

# Debian / Ubuntu
# Download the .deb from the LACT releases page and install it:
sudo apt install ./lact_*.deb
```

LACT is also on [Flathub](https://flathub.org/apps/io.github.ilya_zlobintsev.LACT) and in nixpkgs. Full instructions: [LACT README](https://github.com/ilya-zlobintsev/LACT#installation).

Then enable and start the daemon:

```bash
sudo systemctl enable --now lactd
```

Verify it works by running `lact cli list-gpus` — it should print your GPUs.

### 3. Add the host in the app

1. Open Home Lab Companion and tap **Add host**.
2. Fill in the form:
   - **Name** — a label for the machine (e.g. "Lab PC").
   - **Host** — IP address, hostname, or Tailscale name.
   - **Username** / **Password** — your SSH credentials.
   - **Use sudo** — enable when the LACT socket is root-only (the default). The app then runs its monitoring commands as `sudo -n lact ...`, which requires your user to have passwordless sudo for `lact`. Add this to the host's sudoers (via `sudo visudo`):
     ```
     youruser ALL=(root) NOPASSWD: /usr/bin/lact
     ```
     If your user can already access the LACT socket without root, leave the toggle off.
3. Tap **Test connection** — the app SSHes in and checks that `lact` is installed. You'll see "Connected — lact is installed.", a warning if LACT is missing, or the exact error.
4. Tap **Add host** to save. The dashboard opens with your machine's live stats.

### 4. Monitor and act

- **Monitor tab** — CPU, memory, temperatures and GPU cards refresh every few seconds. Tap a GPU for the detail screen: status line, trend charts, meters for VRAM/power/fan, and the full GPU info.
- **Actions tab** — tap an action to start it on the host and watch its output stream in a full-screen terminal. Closing the modal never kills a running command; reopen-free, the command finishes on its own.
- The **power off** action needs passwordless sudo for the SSH user:
  ```
  youruser ALL=(root) NOPASSWD: /usr/bin/systemctl poweroff
  ```
- **Host settings** — edit or forget the host from the bottom of the Actions tab.

> The action commands (OpenCode, cosyra, Strata) are placeholders wired in `app/Data/LabActions.php` — edit the command strings there to point at your real services.

## Repository layout

```
.
├── lact-monitor/   # The full project source code (Laravel + NativePHP)
└── README.md       # This file
```

## Run it yourself

The complete source code lives in the [`lact-monitor/`](lact-monitor) folder. See its [README](lact-monitor/README.md) for setup, building, and project layout.

## Credits

- **[LACT](https://github.com/ilya-zlobintsev/LACT)** by Ilya Zlobintsev and contributors — the Linux GPU controller this app is built around. All the GPU data comes from the LACT daemon and CLI. Go star it and use it to control your GPUs!
- **[NativePHP Mobile](https://nativephp.com)** — turning Laravel into real Android apps.
- **[phpseclib](https://github.com/phpseclib/phpseclib)** — the pure-PHP SSH2 client that makes the SSH connection possible.

## License

MIT.