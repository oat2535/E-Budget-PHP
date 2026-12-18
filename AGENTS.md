# Project Rules & Workflow Instructions

## 1. Branch & Deployment Policy (PHP 8.3 & Laravel 13)
- **UAT & Development Environment (`c:\E-Budget - PHP`)**: Commit and push directly to branch **`main`** (and sync to branch **`uat`** for UAT server).
- **Production Environment (`c:\E-Budget_PRD_PHP`)**: Commit and push directly to branch **`main`** of `https://github.com/oat2535/E-Budget-PHP-Production.git`.
- **Legacy Framework Status**: Python Django framework has been officially decommissioned and sunsetted. All ongoing operations are strictly PHP 8.3 & Laravel 13.

## 2. Process Cleanup & Dev Server Lifecycle
- On Windows development environments, `php artisan serve` can leave orphaned background processes bound to port 8000 (or custom port).
- **Rule**: Prior to testing or restarting the dev server, always check and kill any lingering processes holding the target port (e.g. `Stop-Process -Id <pid> -Force`).

## 3. Laravel Caching & Optimization
- In production (`APP_ENV=production`):
  1. Run `php artisan config:cache` to optimize configuration loading.
  2. Run `php artisan route:cache` to compile route mappings.
  3. Run `php artisan view:cache` to precompile Blade templates into native PHP.
- When modifying templates or configuration in development:
  1. Run `php artisan optimize:clear` (clears cache, routes, views, config).
  2. Bump version query string on CSS/JS links (e.g. `?v=YYYYMMDD_XX`) to prevent client-side browser caching.

## 4. Best Practices & Stability
- Adhere strictly to clean architecture, performance optimization, and rock-solid stability.
- Always verify changes end-to-end via automated tests (`php artisan test`) before committing and pushing.
- Never alter or drop existing PostgreSQL tables in `imedx_tlp_for_it` (`intra_tl`) or `imedx_uat` (`public`).

## 5. Domain & Business Rules
- **Expense (GL Entry / ค่าใช้จ่ายต่างๆ / C02 Expense) GL Filtering Rule**:
  - ในหน้า Expense (ทั้งหน้าสร้าง `/add_gl_entry`, หน้าแก้ไขเอกสาร C02 / GL Entry, และ API `/api/general_ledgers` สำหรับ `GL Entry` และ `EXPENSE`) **จะต้องกรองเอา GL ที่ขึ้นต้นด้วยคำว่า `ค่าเสื่อม%` ออกทั้งหมด (Exclude)** ห้ามนำมาแสดงเป็นตัวเลือกโดยเด็ดขาด เนื่องจากค่าเสื่อมราคาจะถูกคำนวณและจัดการจากฝั่ง Asset และระบบคำนวณเฉพาะแยกต่างหาก
  - ใช้ `BudgetService::getGeneralLedgersJson(null, null, 'ค่าเสื่อม')` เสมอ ห้ามส่ง `'ค่าเสื่อม'` เป็น parameter ตัวที่สอง (`$nameStartswith`) เป็นอันขาด

## 6. Skill Routing (Ask Matt)
- The engineering skills (`ask-matt` and every skill it routes to) and the `workflow-agent` subagent are installed **machine-wide** in `~/.claude/skills/<name>/` and `~/.claude/agents/`. This repo keeps no copy of them.
- **On every new request**, before starting work, read `~/.claude/skills/ask-matt/SKILL.md` (and `PHASE-BOUNDARIES.md` beside it when deciding between continue / clear / compact / handoff) and pick the flow or skill that fits the situation: bug → `diagnosing-bugs`, new feature/idea → `grill-with-docs` → `to-spec` / `implement` → `tdd` → `code-review`, codebase upkeep → `improve-codebase-architecture`, etc.
- State the chosen flow/skill in one short line at the start of the reply (e.g. `Flow: diagnosing-bugs`). If nothing fits (a quick question, a one-line fix), say `Flow: none` and proceed directly.
- Read a skill's `~/.claude/skills/<name>/SKILL.md` before following, summarising, or skipping a step of it.
- Work inline in the main session by default; hand steps to the `workflow-agent` subagent only when the user asks for an agent or the build spans many files or sessions (subagents start cold and re-read the code, which costs many tokens).
- Code review: for a small change (a few files, no new module), do one inline review pass that covers both axes (Standards + Spec). Run the full two-sub-agent `code-review` only for large features or when the user asks.
- Append one entry per request to `docs/ask-matt-workflow-log.md` (date, request, flow, decisions, result + commit hash).
- Sections 1–5 of this file always take precedence over a skill's workflow (e.g. commit directly to `main` rather than opening PRs/tickets on a tracker, the GL filtering rule, never altering production tables).

## Agent skills

### Issue tracker

Issues and specs live as local markdown files under `.scratch/<feature>/` in this repo. See `docs/agents/issue-tracker.md`.

### Triage labels

The five default triage roles (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`), recorded as a `Status:` line in each issue file. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` plus `docs/adr/` at the repo root, created lazily. See `docs/agents/domain.md`.
