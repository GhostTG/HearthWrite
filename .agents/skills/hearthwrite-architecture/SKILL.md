---
name: hearthwrite-architecture
description: >-
  Actionable guide to HearthWrite's WordPress + Pods + custom table + Vite/React
  island architecture, context routing (graphify + Obsidian vault + docs/), and
  3-way freshness rules. Activate before planning, scoping, or refactoring
  cross-cutting HearthWrite features.
---

# HearthWrite Architecture & Context Routing

## 1. Context Routing Order (Always Run Before Broad Reads)
1. **WHERE (code structure, call paths, symbols):**
   - Run `/home/tre/.local/bin/graphify query "<question>"` | `path "<A>" "<B>"` | `explain "<X>"` | `section "<doc#heading>"` against `/home/tre/dev/HearthWrite/graphify-out/graph.json`.
   - If `graph.json` is missing or >7 days old, refresh AST-only from repo root: `/home/tre/.local/bin/graphify update .` (never run `graphify label` or `graphify extract` unless Tre asks).
2. **WHY (past product/design decisions & locks):**
   - Check `/home/tre/hw-work/vault/Home.md`, `/home/tre/hw-work/vault/decisions/`, and dated `2026-12-*` notes.
   - Pre-Dec-2 visual notes are superseded by Dec 2026 Clay & Story Manager locks (`hard/LOCKED.md`, `docs/design/clay-handoff/`). Report vault misses explicitly.
3. **SYSTEM SPECS:** Read the specific doc in `docs/` (`wordpress-architecture.md`, `frontend-architecture.md`, `database-schema.md`, `pods-schema.md`, `ajax-endpoints.md`, `collections-architecture.md`, `story-page-system.md`, `chapter-reader.md`, `backend-platform.md`).

## 2. System Topology
- **Backend (`wp-content/themes/kadence-child/`):**
  - `functions.php` + thin `CoreSystems` loader (`PHP/HearthWriteCoreSystems.php` and domain modules under `PHP/`).
  - Data layer: WordPress CPTs + Pods meta (`docs/pods-schema.md`) + custom `hw_*` tables (`docs/database-schema.md`, table-backed facts).
  - Endpoints: Classic `admin-ajax.php` (`wp_ajax_*` / `wp_ajax_nopriv_*`) and REST (`hw/v1/`, `hearthwrite/v1/`).
- **Frontend (`frontend/`):**
  - Vite + React + TypeScript islands compiled into gitignored `wp-content/themes/kadence-child/app/` (loaded via Vite manifest bridge in PHP).
  - Design tokens live exclusively in `frontend/src/tokens/` (`clay.css`, `h3-home.css`).
  - Shared shelf/card/modal kit lives in `frontend/src/shared/h3/`, `frontend/src/shared/story-modal/`, and `frontend/src/shared/hw-icons/`.
- **Local Site:** `http://localhost/WordPressWebsite/` (Apache, PHP, MariaDB on CachyOS). After every `develop` pull or frontend merge, run `cd /home/tre/dev/HearthWrite/frontend && npm run build`.

## 3. Architectural Guardrails
- **Replace, don't layer (`no-buildup`):** Delete or replace obsolete code/CSS in place. Never create `-v2`, `_old`, or page-scoped forks of `frontend/src/shared/h3/`.
- **Contract stability:** Never rename public AJAX actions, nonces, shortcodes, permalinks, or Pods meta keys without documenting impact and getting Tre's approval.
- **3-Way Freshness (on every merge to `develop`):**
  1. Update affected `docs/*.md` (and `AGENTS.md` if topology changed).
  2. Run AST-only `/home/tre/.local/bin/graphify update .`.
  3. Add a decision note in `/home/tre/hw-work/vault/YYYY-MM-DD-<slug>.md` and link it in `/home/tre/hw-work/vault/Home.md`.
