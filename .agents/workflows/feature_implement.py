"""HearthWrite Feature Implementation & Verification Workflow (Antigravity run_workflow).

Usage via run_workflow:
    run_workflow(
        ScriptPath="/home/tre/dev/HearthWrite/.agents/workflows/feature_implement.py",
        Description="Plan, implement, verify, and review a HearthWrite feature",
        Args={
            "goal": "Add reading-time badge to Story page header",
            "worktree": "/home/tre/hw-work/wt-reading-time",
            "needs_frontend": True,
            "needs_backend": False,
            "verify_url": "http://localhost/WordPressWebsite/collections/",
        },
    )
"""

goal = args["goal"]
worktree = args.get("worktree", "/home/tre/dev/HearthWrite")
needs_frontend = bool(args.get("needs_frontend", True))
needs_backend = bool(args.get("needs_backend", False))
verify_url = args.get("verify_url", "")

PLAN_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["DONE", "BLOCKED", "NEEDS_DECISION"]},
        "summary": {"type": "string"},
        "frontend_files": {"type": "array", "items": {"type": "string"}},
        "backend_files": {"type": "array", "items": {"type": "string"}},
        "contract_impacts": {"type": "array", "items": {"type": "string"}},
        "acceptance_criteria": {"type": "array", "items": {"type": "string"}},
        "open_questions": {"type": "array", "items": {"type": "string"}},
    },
    "required": [
        "status",
        "summary",
        "frontend_files",
        "backend_files",
        "contract_impacts",
        "acceptance_criteria",
    ],
}

BUILD_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["DONE", "BLOCKED", "NEEDS_DECISION"]},
        "summary": {"type": "string"},
        "files_changed": {"type": "array", "items": {"type": "string"}},
        "replaces_deleted": {"type": "array", "items": {"type": "string"}},
        "verification": {"type": "string"},
        "risks": {"type": "array", "items": {"type": "string"}},
    },
    "required": ["status", "summary", "files_changed", "verification"],
}

REVIEW_SCHEMA = {
    "type": "object",
    "properties": {
        "status": {"type": "string", "enum": ["PASS", "FAIL", "BLOCKED", "NEEDS_DECISION"]},
        "summary": {"type": "string"},
        "findings": {"type": "array", "items": {"type": "string"}},
        "evidence": {"type": "string"},
    },
    "required": ["status", "summary", "findings"],
}

phase("Plan")
log(f"Planning feature in {worktree}: {goal}")
plan = await agent(
    prompt=(
        f"Plan HearthWrite feature in worktree `{worktree}` (branch off develop).\n"
        f"Goal: {goal}\n"
        f"Scopes requested: frontend={needs_frontend}, backend={needs_backend}.\n"
        "Use graphify + /home/tre/hw-work/vault/ + docs/ first. "
        "Ensure frontend_files and backend_files are strictly disjoint. "
        "Flag any AJAX/shortcode/Pods/DB contract impacts or unlocked design questions."
    ),
    schema=PLAN_SCHEMA,
    role="Architecture Plan",
    type_name="hw-architect",
    workspace="inherit",
)
log("Plan status:", plan["status"])

if plan["status"] != "DONE":
    print({"phase": "Plan", "plan": plan, "next": "Resolve open questions or blockers before implementing."})
else:
    phase("Implement")
    builders = []
    if needs_frontend and plan["frontend_files"]:
        builders.append(("frontend", "hw-frontend", plan["frontend_files"]))
    if needs_backend and plan["backend_files"]:
        builders.append(("backend", "hw-backend", plan["backend_files"]))

    async def run_builder(item):
        kind, type_name, files = item
        return await agent(
            prompt=(
                f"Implement the {kind} slice in worktree `{worktree}` (NEVER touch main).\n"
                f"Goal: {goal}\n"
                f"Plan summary: {plan['summary']}\n"
                f"Owned files (edit ONLY these or closely scoped siblings in your layer): {files}\n"
                f"Acceptance criteria: {plan['acceptance_criteria']}\n"
                "Follow all HearthWrite locks, run verification commands before finishing, "
                "and report files_changed + replaces_deleted + verification evidence."
            ),
            schema=BUILD_SCHEMA,
            role=f"Implement ({kind})",
            type_name=type_name,
            workspace="inherit",
        )

    if len(builders) > 1:
        log("Running disjoint frontend + backend builders in parallel")
        build_results = await parallel(builders, run_builder)
    elif len(builders) == 1:
        log(f"Running single builder: {builders[0][0]}")
        build_results = [await run_builder(builders[0])]
    else:
        log("No builder slices matched plan; skipping Implement phase")
        build_results = []

    phase("Verify & Audit")
    review_jobs = [
        (
            "qa",
            "hw-qa-reviewer",
            (
                f"Verify and review changes in `{worktree}` against develop.\n"
                f"Goal: {goal}\n"
                f"Acceptance criteria: {plan['acceptance_criteria']}\n"
                f"Verify URL (if UI): {verify_url or 'N/A'}\n"
                "Run hw-quality-gate --quick, typecheck/lint/build/phpunit as applicable, "
                "check no-buildup and Clay locks, and inspect rendered dark/light/phone screenshots if UI changed."
            ),
        )
    ]
    if needs_backend:
        review_jobs.append(
            (
                "security",
                "hw-security-auditor",
                (
                    f"Audit backend/DB changes in `{worktree}` against develop.\n"
                    f"Goal: {goal}\n"
                    "Check SQL prepare, nonces, capabilities, escaping, rate limits, and schema drift."
                ),
            )
        )

    review_results = await parallel(
        review_jobs,
        lambda j: agent(
            prompt=j[2],
            schema=REVIEW_SCHEMA,
            role=f"Review ({j[0]})",
            type_name=j[1],
            workspace="inherit",
        ),
    )

    phase("Report")
    print(
        {
            "plan": plan,
            "builds": build_results,
            "reviews": review_results,
        }
    )
