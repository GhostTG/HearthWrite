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

## Room matrix

`npm run test:room` renders routes across pack, time and breakpoint. The `room-*` projects (`room-360` through `room-2560`) match only `room-*.spec.js`. Desktop, tablet and mobile are unchanged, and `npm run test:smoke` does not run Room tests.

```bash
cd infra/browser
npm install
npm run test:room -- --grep @room-blank
npm run test:room -- --grep @room-boot
```

`@room-blank` is the harness self-test: `/privacy/`, five looks (E-Day, E-Dark, Cinder, Midnight, Parchment), at 360, 390 and 1440. `@room-boot` is the boot check deferred from P0-05 and P0-06: `/`, `/privacy/`, and a story page when `sample_story_id` or `HW_ROOM_STORY_ID` is set. T3 looks, same widths. Both read `data-hw-room`, `data-hw-theme`, `data-hw-scheme`, `data-hw-time` and `data-hw-fx`, and fail if `window.innerWidth` is not the project width.

QA URLs are `?hw_room=1&hw_theme=<pack>&hw_room_time=<day|dusk|night>&hw_fx=off`. Guest cookies `hw_ui_theme_guest`, `hw_ui_scheme_guest` and `hw_room_time` are set as well. Those params apply for an admin (`npm run auth:admin` writes `.auth/admin.json`) or when local `wp-config.php` defines `HW_ROOM_QA_ANY_VISITOR`. A guest `?hw_room=1` is ignored without that constant.

Each run writes `infra/reports/room-evidence/<slice>/summary.json` (default slice `P0-13`, override `HW_ROOM_SLICE`) plus viewport screenshots. That directory is gitignored.

Room-on visits also run `helpers/room-probes.js` (P0-14). The summary records minimum text contrast, focus contrast, axe serious/critical counts, LCP, CLS, DOM nodes and filtered elements. The probe throws on a miss (axe serious or critical, text under 4.5:1, focus under 3:1, DOM/filter budgets, or motion that ignores reduced motion). LCP (≤ 2500 ms) and CLS (≤ 0.05) throw only when enforced. They are advisory on localhost, 127.0.0.1, and ::1: the summary records `perfWarnings` and the run still passes. Set `ROOM_PERF_MODE=enforced` to fail those budgets on XAMPP, or `ROOM_PERF_MODE=advisory` to warn on any host. Staging and production enforce them. When `html[data-hw-room="1"]`, contrast, focus, axe, reduced motion and reduced transparency gate on Room surfaces only: `[data-hw-room-root]`, `.hw-room-root`, `[data-hw-room-owned]`, `.hw-room-owned`, and their descendants. The page stamp (`html[data-hw-room]`, `body.hw-room`) is not a surface. A flag-on page with no surface passes those probes. A marked surface keeps the same thresholds, and a surface with no measurable text fails. DOM count and the filtered-element budget stay page-wide and always fail the run. LCP and CLS stay page-wide and follow the advisory/enforced rule above. Fixture pages with no `data-hw-room` still scan the whole document. Legacy misses are listed in `~/hw-design/room/PROGRESS.md` (outside git on Tre's Linux PC). Storybook matches that opt-in: the preview default stays `test: 'todo'`, and a title segment that is exactly `Room`, or the `room` tag, sets `test: 'error'`. `@room-probes` proves the throw on a fixture page and does not need WordPress:

```bash
cd infra/browser
HW_ROOM_SLICE=P0-14 npm run test:room -- --project=room-390 --grep @room-probes
```

Local content for those pages is `php infra/bin/hw-room-fixtures.php --yes` on a WP_DEBUG localhost. It refuses any other host. `--self-check` does not load WordPress.

Flag-off baselines (plan §6.6), captured per PR and not committed:

```bash
cd infra/browser
export HW_ROOM_BASE_SHA="<base-sha>"
npm run test:room:baseline:capture -- --grep @room-blank
npm run test:room:baseline -- --grep @room-blank
```

Snapshots go to `infra/reports/room-baselines/<sha>/<platform>/…` with `maxDiffPixelRatio` 0.002. Dynamic regions (dates, counts, ads, avatars) are masked. Two flag-off modes: a guest with the pack cookie and no `hw_room` param, and an admin with `?hw_room=0`.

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
