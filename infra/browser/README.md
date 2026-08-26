# Browser smoke + visual regression

Requires Node 18+ and network access to install `@playwright/test` once:

```bash
cd infra/browser
npm install
npx playwright install chromium
npm run test:smoke
```

If `npm install` fails with `ETIMEDOUT`, fix registry/proxy/IPv6 and retry — test sources under `tests/` are already committed.

After intentional redesign:

```bash
npm run test:update-baselines
```

Import suite (PHP, not Playwright):

```bash
C:\xampp\php\php.exe wp-content/themes/kadence-child/tools/hw-test-import-suite.php
```

Baselines live under `tests/**/*-snapshots/`. Update only when explicitly instructed.
