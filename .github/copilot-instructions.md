# Copilot instructions — HearthWrite

Read these before any change. Full locks: [`hard/LOCKED.md`](../hard/LOCKED.md). Full orchestrator brief: [`docs/ORCHESTRATOR_ONBOARDING.md`](../docs/ORCHESTRATOR_ONBOARDING.md).

## Base branch

**`develop` is the ONLY base branch for pull requests.** Never open, retarget, or merge a PR into `main`. Never target `Deploy`. The GitHub default branch is `main`; Copilot coding-agent PRs often land there. On every PR, confirm the base is `develop` before review. A push to `main` runs HearthWrite Deploy Droplet.

## Non-negotiable guardrails

- Do **not** add `room-contract-approved` markers, waivers, or any other bypass of `frontend/scripts/check-room-guards.mjs`. Contract findings go to Tre.
- Do **not** raise CI caps, ratchets, or baselines. Do not regenerate baselines to make a check pass.
- Do **not** edit `~/dev/HearthWrite` directly for feature work. Work in `~/hw-work/` git worktrees branched off `origin/develop`.
- Use clay theme tokens (`frontend/src/tokens/`, including `clay.css`). No hex, literal `rgb()`/`rgba()`, or literal radii in component/page CSS. Palette and button experiments go in token files only.
- Fonts: Cormorant Garamond, Lora, DM Sans only.
- Never touch `main`, Deploy, or the live droplet without Tre's explicit go-ahead.
- Never force-push, rewrite history, or use `git stash`.
- Do not edit or seed database data. Integration tests use the test database, never the site DB.
- After pulling `develop`, run `cd frontend && npm run build`.
- For frontend lint checks, run `node frontend/scripts/eslint-ratchet.mjs` (never run `npm run lint` to chase the pre-existing ESLint backlog).
- Every PR body must include a **Replaces / deleted** section.

## Design

Clay (`docs/design/clay-handoff/`) is the active theme. The Nov-26 Visual Guidelines are stale in places and are history only. Story Manager locks are in `hard/LOCKED.md`. No keyboard-shortcut hints in UI. Follow, never Like. Explanations live only in the Guidebook.
