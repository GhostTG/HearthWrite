---
name: hearthwrite-git-worktrees
description: >-
  Actionable Git branching, isolated worktree management under ~/hw-work/,
  parallel file-ownership rules, develop integration, and PR base-branch safety
  for HearthWrite. Activate before creating branches, worktrees, commits,
  merges, or PRs.
---

# HearthWrite Git & Worktree Management

## 1. Branch & Deploy Locks (Non-Negotiable)
- **`develop` is the integration trunk** and the **only** base branch for feature branches and PRs.
- **`main` is live deploy — HANDS OFF.** Every push to `main` triggers `HearthWrite Deploy Droplet` (`143.244.175.36`). Never checkout, commit, push, or merge to `main` without Tre's explicit promote approval (`docs/closed-beta-promote.md`).
- **Default-branch trap:** GitHub's default branch is `main`. Always pass `--base develop` to `gh pr create` and immediately retarget any Copilot/external PR from `main` to `develop`.
- **Hygiene lock:** Never delete local branches, stashes, or `~/hw-work/*` worktrees without asking Tre first.

## 2. Isolated Worktree Procedure
Always perform feature or parallel agent work in a dedicated worktree under `/home/tre/hw-work/`:
```bash
# 1. Create worktree off develop (requires BypassSandbox: true)
cd /home/tre/dev/HearthWrite
git worktree add -b feat/<slug> /home/tre/hw-work/wt-<slug> develop

# 2. Symlink node_modules for fast frontend typecheck/lint/build in the worktree
ln -s /home/tre/dev/HearthWrite/frontend/node_modules /home/tre/hw-work/wt-<slug>/frontend/node_modules
```
- **Parallel assignments:** Only run parallel builders when their file sets are **strictly disjoint** (e.g., `frontend/src/**` vs `wp-content/themes/kadence-child/PHP/**`). Give each parallel writer its own worktree and integrate sequentially into `develop`.

## 3. Integration & Local Sync Procedure
1. Verify all checks pass in the worktree (`tsc`, `eslint`, `npm run build`, `hw-quality-gate --quick`, `phpunit` if PHP changed).
2. Commit cleanly on `feat/<slug>` with a concise conventional message and `Replaces / deleted` note if applicable.
3. Confirm primary clone is on `develop` (`git branch --show-current`) and fast-forward merge:
   ```bash
   cd /home/tre/dev/HearthWrite && git merge --ff-only feat/<slug>
   ```
4. **Rebuild local frontend bundle** (sandboxed) so `http://localhost/WordPressWebsite/` serves the update:
   ```bash
   cd /home/tre/dev/HearthWrite/frontend && npm run build
   ```
5. Refresh AST graph (`/home/tre/.local/bin/graphify update .`) and add a vault decision note if product/design choices changed.
