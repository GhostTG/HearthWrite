"""HearthWrite Release Readiness & Integration Review Workflow (Antigravity run_workflow).

Runs 3 parallel read-only audits (Security/DB, QA/Visual/Gates, Architecture/Contracts/Freshness)
and aggregates a GO / NO-GO checklist for Tre. Never pushes, merges to main, or deploys.

Usage via run_workflow:
    run_workflow(
        ScriptPath="/home/tre/dev/HearthWrite/.agents/workflows/release_readiness.py",
        Description="Run parallel security, QA, and contract release-readiness audits",
        Args={
            "base_ref": "origin/develop",
            "target_ref": "HEAD",
            "repo_path": "/home/tre/dev/HearthWrite",
            "urls": ["http://localhost/WordPressWebsite/collections/"],
        },
    )
"""

base_ref = args.get("base_ref", "origin/develop")
target_ref = args.get("target_ref", "HEAD")
repo_path = args.get("repo_path", "/home/tre/dev/HearthWrite")
urls = args.get("urls", [])

AUDIT_SCHEMA = {
    "type": "object",
    "properties": {
        "area": {"type": "string"},
        "status": {"type": "string", "enum": ["GO", "NO-GO", "NEEDS_DECISION"]},
        "blockers": {"type": "array", "items": {"type": "string"}},
        "warnings": {"type": "array", "items": {"type": "string"}},
        "evidence": {"type": "string"},
    },
    "required": ["area", "status", "blockers", "warnings", "evidence"],
}

phase("Parallel Release Audits")
log(f"Auditing {base_ref}...{target_ref} in {repo_path}")

audit_specs = [
    (
        "Security & DB Audit",
        "hw-security-auditor",
        (
            f"Run a release-readiness security & DB audit on `git diff {base_ref}...{target_ref}` in `{repo_path}`.\n"
            "Check SQL prepare, nonces, capabilities, output escaping, secret hygiene, wp-config.php untouched, "
            "and run `php infra/bin/hw-infra.php drift --ci` if backend/schema changed. Set area='security'."
        ),
    ),
    (
        "QA, Gates & Visual Audit",
        "hw-qa-reviewer",
        (
            f"Run a release-readiness QA & visual audit on `git diff {base_ref}...{target_ref}` in `{repo_path}`.\n"
            f"Local routes to verify (if UI changed): {urls}\n"
            "Run `/home/tre/.local/bin/hw-quality-gate --quick`, verify frontend build freshness (`kadence-child/app/`), "
            "check `no-buildup` (`Replaces / deleted`), Clay locks, and Dark/Light/Phone visuals. Set area='qa'."
        ),
    ),
    (
        "Contracts & 3-Way Freshness",
        "hw-architect",
        (
            f"Run a release-readiness contract & freshness audit on `git diff {base_ref}...{target_ref}` in `{repo_path}`.\n"
            "Verify no undocumented breaks to AJAX actions, nonces, shortcodes, permalinks, Pods meta, or shared H3 APIs. "
            "Check 3-way freshness: affected `docs/*.md`, `graphify-out/graph.json` (<7d), and `/home/tre/hw-work/vault/`. "
            "Verify target branch is `develop` (never `main`). Set area='contracts'."
        ),
    ),
]

results = await parallel(
    audit_specs,
    lambda spec: agent(
        prompt=spec[2],
        schema=AUDIT_SCHEMA,
        role=spec[0],
        type_name=spec[1],
        workspace="inherit",
    ),
)

phase("Release Gate Summary")
all_blockers = [b for r in results for b in r["blockers"]]
overall = "GO" if all(r["status"] == "GO" for r in results) and not all_blockers else "NO-GO"
log(f"Release readiness overall: {overall} (blockers={len(all_blockers)})")
print(
    {
        "overall": overall,
        "range": f"{base_ref}...{target_ref}",
        "blockers": all_blockers,
        "audits": results,
        "deploy_note": "Merging to main / running Deploy Droplet remains manual and requires Tre's explicit sign-off.",
    }
)
