# Browser smoke + visual regression

Requires Node 18+ and a **browser** (bundled Chromium **or** installed Google Chrome / Edge).

## Quick start (local XAMPP — no CDN download)

If `npx playwright install` times out, use **system Chrome** (default on Windows when `CI` is unset):

```bash
cd infra/browser
npm install
npm run test:smoke
```

`playwright.config.js` sets `channel: 'chrome'` on Windows locally and uses Chrome viewports for tablet (768) / mobile (390) — not WebKit device presets. You need [Google Chrome](https://www.google.com/chrome/) installed — no Playwright CDN download required.

Override browser: `set PLAYWRIGHT_CHANNEL=msedge` (Microsoft Edge) or `set PLAYWRIGHT_CHANNEL=` and run `npx playwright install chromium` when CDN works.

## Full install (CI / when CDN is reachable)

```bash
cd infra/browser
npm install
npx playwright install chromium
npm run test:smoke
```

## Config

Copy `infra/config/urls.local.json.example` → `infra/config/urls.local.json` and set `sample_story_id` / `sample_chapter_id`.

`base_url` must match your local WordPress path (default `http://localhost/WordPressWebsite`).

## Local fixtures

Clay CI visual content is seeded by `php infra/bin/hw-room-fixtures.php --yes` on a WP_DEBUG localhost (the filename is historical; the Room matrix it once served is retired). It refuses any other host. `--self-check` does not load WordPress.

## Import suite (PHP, not Playwright)

```bash
C:\xampp\php\php.exe wp-content\themes\kadence-child\tools\hw-test-import-suite.php
```

## Visual baselines

After intentional redesign:

```bash
npm run test:update-baselines
```

Baselines live under `tests/**/*-snapshots/`. Update only when explicitly instructed.

---

## Playwright install times out (but other sites work)

This is common. `npx playwright install` downloads ~150MB from **`cdn.playwright.dev`** (Azure CDN). That host can be blocked, throttled, or broken on IPv6 even when Netflix/YouTube work fine.

### Option A — Use system Chrome (recommended locally)

Already the default on Windows. Just run `npm run test:smoke`. No `playwright install` needed.

### Option B — Longer download timeout

The env var controls the **entire** download, not just connecting (default 30s):

```powershell
$env:PLAYWRIGHT_DOWNLOAD_CONNECTION_TIMEOUT = "600000"   # 10 minutes
npx playwright install chromium
```

### Option C — Download in your browser, install manually

1. Find the zip URL from the error message, e.g.  
   `https://cdn.playwright.dev/builds/cft/153.0.8010.12/win64/chrome-win64.zip`
2. Download in **Chrome/Edge** (often succeeds when Node fails).
3. Playwright **1.63** expects revision folders **`chromium-1243`** and **`chromium_headless_shell-1243`** under `%LOCALAPPDATA%\ms-playwright\`.
4. Layout:

```
%LOCALAPPDATA%\ms-playwright\
  chromium-1243\
    chrome-win64\chrome.exe
    INSTALLATION_COMPLETE
  chromium_headless_shell-1243\
    chrome-headless-shell-win64\chrome-headless-shell.exe
    INSTALLATION_COMPLETE
```

If you extracted into `chrome-win64\` or `chromium-1234\`, junction/copy into the `*-1243` names above (revision must match `node_modules/playwright-core/browsers.json`).
5. Verify: `cd infra/browser && set CI=true&& set PLAYWRIGHT_CHANNEL=&& npx playwright test --grep "@smoke" --project=desktop`

### Option D — Mirror host (slow regions / corporate network)

```powershell
$env:PLAYWRIGHT_DOWNLOAD_HOST = "https://npmmirror.com/mirrors/playwright"
npx playwright install chromium
```

(Use your org’s approved mirror if you have one.)

### Option E — Proxy / antivirus

- Corporate proxy: set `HTTPS_PROXY` before install.
- Custom TLS inspection: set `NODE_EXTRA_CA_CERTS` to your org root cert.
- Temporarily allow **Node.js** through antivirus for the install.
- Try disabling IPv6 for a test (some Azure Front Door paths prefer IPv6 and stall).

### Option F — CI only

GitHub Actions installs browsers on the runner; local install is optional if you use system Chrome.

---

## Phase 2 / browser auth

```bash
# One-time (or when cookies expire): mint admin storageState
C:\xampp\php\php.exe infra\bin\hw-playwright-auth.php infra\browser\.auth\admin.json

cd infra\browser
npm run test:phase2
```

`.auth/` is gitignored.
