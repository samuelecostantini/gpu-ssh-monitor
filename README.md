# Lact Monitor

An Android app for monitoring AMD GPUs on your Linux machines over SSH. It talks to the [LACT](https://github.com/ilya-zlobintsev/LACT) daemon (Linux AMD GPU controller) and pretty-prints what the CLI knows: your GPUs, their live stats, and their full info.

Built with [NativePHP Mobile](https://nativephp.com) v4 and the SuperNative EDGE UI — a real Android app written in Laravel, no web view in sight.

## What is Lact Monitor?

Lact Monitor turns your phone into a pocket dashboard for the GPUs on your Linux boxes. It SSHes into each machine and reads everything from the LACT daemon — no agent, no web server, no port forwarding beyond plain SSH:

- **Multiple hosts** — monitor as many machines as you like, each with its own credentials (encrypted at rest on the phone).
- **Tailscale-friendly** — designed to run over a Tailscale VPN; just use the host's `100.x.y.z` address or its Tailscale name.
- **GPU list** — every GPU on the host, with PCI ID and name.
- **Live stats** — per-GPU polling of clocks, voltage, power, temperatures, VRAM, fan speed, and throttling reasons.
- **Trend charts** — temperature and power history, drawn live on the GPU detail screen.
- **Full GPU info** — the complete `lact` info breakdown for any GPU.
- **Sudo support** — per-host toggle for when the LACT daemon socket is root-only.

```
Phone ──(Tailscale VPN)──▶ Linux host
                             │
                             ▼
                           sshd ──▶ lact cli ...
```

## Download the app

Grab the latest APK from the [Releases](../../releases) page and install it on your Android device:

```bash
adb install -r -d lact-monitor-v1.0.0-debug.apk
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

The app reads everything from the LACT daemon, so the host needs LACT installed. The app even checks for it: if it's missing, "Test connection" will tell you.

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

1. Open Lact Monitor and tap **Add host** (or the **+** button).
2. Fill in the form:
   - **Name** — a label for the machine (e.g. "Gaming PC").
   - **Host** — IP address, hostname, or Tailscale name.
   - **Username** / **Password** — your SSH credentials.
   - **Use sudo** — enable when the LACT socket is root-only (the default). The app then runs every command as `sudo -n lact ...`, which requires your user to have passwordless sudo for `lact`. Add this to the host's sudoers (via `sudo visudo`):
     ```
     youruser ALL=(root) NOPASSWD: /usr/bin/lact
     ```
     If your user can already access the LACT socket without root, leave the toggle off.
3. Tap **Test connection** — the app SSHes in and checks that `lact` is installed. You'll see "Connected — lact is installed.", a warning if LACT is missing, or the exact error.
4. Tap **Add host** to save.

### 4. Watch your GPUs

- Tap a host in the list to see its **GPUs** (name, PCI ID, type).
- Tap a GPU to open the **detail screen**: a Healthy/Throttled status line, headline tiles (max temp, power, clock, fan), live **trend charts** for temperature and power, meters for VRAM, power and fan, plus the full GPU info. Stats refresh automatically while the screen is open.
- To edit or delete a host, open it from the pencil icon on the home screen.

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