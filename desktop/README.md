# Al Mairaaj — Student Desktop App (Tauri)

A Windows desktop app that opens the Al Mairaaj student portal (https://almairaaj.com/login).

- **Students only:** if a teacher or admin logs in, the app blocks `/admin/*` and `/teacher/*`
  (except the student-facing `/teacher/{id}` profile page), logs them out and shows a notice.
- **Live classes:** Jitsi links (`meet.almairaaj.com`) open in an in-app window (camera/mic supported).
  Zoom and any other outside links open in the default browser.
- **Offline screen:** if there is no internet at launch, a retry screen is shown.
- **Single instance:** launching it again focuses the open window.

## One-time setup

1. Install Rust: `winget install Rustlang.Rustup` (or https://rustup.rs), then open a new terminal.
2. Visual Studio C++ build tools (already installed on this machine).
3. `npm install` in this folder.

## Build the installer

```bash
npm run build
```

The installer is written to:

```
src-tauri/target/release/bundle/nsis/Al Mairaaj_1.0.0_x64-setup.exe
```

Give that `.exe` to students. It installs per user (no admin rights needed) and downloads
Microsoft Edge WebView2 automatically if the PC doesn't have it (Windows 10/11 usually do).

## Run in development

```bash
npm run dev
```

## Changing things

- **Portal URL:** `PORTAL_HOST` / `MEET_HOST` in `src-tauri/src/lib.rs`, and `PORTAL` in `dist/index.html`.
- **Version:** `version` in `src-tauri/tauri.conf.json` (and `Cargo.toml`), then rebuild.
- **Icon:** replace `icon-source.png` (square, 1024×1024) and run `npm run icon`.
- **Blocked routes:** `is_staff_only` in `src-tauri/src/lib.rs` (unit-tested: `cargo test` in `src-tauri`).
