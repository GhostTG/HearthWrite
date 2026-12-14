"""HearthWrite Bug Diagnosis & Regression Testing Workflow (Antigravity run_workflow).

Usage via run_workflow:
    run_workflow(
        ScriptPath="/home/tre/dev/HearthWrite/.agents/workflows/bug_diagnose.py",
        Description="Diagnose a HearthWrite bug, fix it, and verify zero regressions",
        Args={
            "symptom": "Clicking Follow on Collections hero returns -1 from admin-ajax.php",
            "repro": "Open http://localhost/WordPressWebsite/collections/ and click Follow on #1 story",
            "worktree": "/home/tre/hw-work/wt-fix-follow-nonce",
            "area": "fullstack",  # frontend | backend | fullstack
        },
    )
"""

symptom = args["symptom"]
repro = args.get("repro", "")
worktree = args.get("worktree", "/home/tre/dev/HearthWrite")
area = args.get("area", "fullstack")

DIAG_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["ROOT_CAUSE_FOUND", "BLOCKED", "NEEDS_DECISION"]},
        "root_cause": {"type": "string"},
        "evidence": {"type": "string"},
        "target_layer": {"type": "string", "enum": ["frontend", "backend", "both"]},
        "files_to_fix": {"type": "array", "items": {"type": "string"}},
        "regression_test_plan": {"type": "string"},
    },
    "required": ["status", "root_cause", "target_layer", "files_to_fix", "regression_test_plan"],
}

FIX_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["DONE", "BLOCKED", "NEEDS_DECISION"]},
        "summary": {"type": "string"},
        "files_changed": {"type": "array", "items": {"type": "string"}},
        "tests_added_or_run": {"type": "string"},
    },
    "required": ["status", "summary", "files_changed", "tests_added_or_run"],
}

VERIFY_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["PASS", "FAIL"]},
        "summary": {"type": "string"},
        "regressions": {"type": "array", "items": {"type": "string"}},
        "evidence": {"type": "string"},
    },
    "required": ["status", "summary", "regressions"],
}

phase("Diagnose")
log(f"Diagnosing bug in {worktree} (area={area}): {symptom}")
diag = await agent(
    prompt=(
        f"Diagnose HearthWrite bug in `{worktree}` without editing code.\n"
        f"Symptom: {symptom}\n"
        f"Reproduction: {repro or 'Inspect logs, graphify call paths, and source.'}\n"
        f"Suspected area: {area}\n"
        "Use graphify path/explain, hearthwrite-wordpress (if AJAX/PHP), or hearthwrite-frontend (if UI/CSS) "
        "to pinpoint exact file:line root cause and propose a minimal fix + regression test."
    ),
    schema=DIAG_SCHEMA,
    role="Root Cause Diagnosis",
    type_name="hw-architect",
    workspace="inherit",
)
log("Diagnosis status:", diag["status"], "| target_layer:", diag["target_layer"])

if diag["status"] != "ROOT_CAUSE_FOUND":
    print({"phase": "Diagnose", "diagnosis": diag})
else:
    phase("Fix & Regression Test")
    layers = (
        ["frontend", "backend"]
        if diag["target_layer"] == "both"
        else [diag["target_layer"]]
    )

    def make_fix(layer):
        tname = "hw-frontend" if layer == "frontend" else "hw-backend"
        return agent(
            prompt=(
                f"Apply minimal {layer} fix in `{worktree}` (NEVER touch main).\n"
                f"Symptom: {symptom}\n"
                f"Root cause: {diag['root_cause']}\n"
                f"Files to fix: {diag['files_to_fix']}\n"
                f"Regression test plan: {diag['regression_test_plan']}\n"
                "Fix the root cause cleanly, add or run the regression test, and run hw-quality-gate --quick."
            ),
            schema=FIX_SCHEMA,
            role=f"Fix ({layer})",
            type_name=tname,
            workspace="inherit",
        )

    fixes = await pipeline(layers, make_fix)

    phase("Regression Verification")
    verify = await agent(
        prompt=(
            f"Verify bug fix and check for regressions in `{worktree}`.\n"
            f"Original symptom: {symptom}\n"
            f"Reproduction: {repro or 'N/A'}\n"
            f"Fixes applied: {fixes}\n"
            "Run hw-quality-gate --quick, relevant unit/build checks, and Playwright check if UI was touched."
        ),
        schema=VERIFY_SCHEMA,
        role="Regression QA",
        type_name="hw-qa-reviewer",
        workspace="inherit",
    )

    phase("Report")
    print({"diagnosis": diag, "fixes": fixes, "verification": verify})
