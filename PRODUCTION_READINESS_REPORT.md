# Finora — Production Readiness Report (Baseline Pre-Phase 29)

> **Status:** PRE-QA BASELINE — **NOT YET SIGNED OFF FOR PRODUCTION**  
> **Current Codebase State:** Phases 01–25 complete (46 migrations, 20 backend domains, 20 frontend modules, 122 Pest files, 64 Vitest specs).  
> **Release Gate:** Production readiness may only be declared after Phases 26–29 are executed and every Critical/High finding below is resolved and verified.

---

## 1. Baseline Verification Snapshot

| Domain / Check | Current Baseline | Status |
| :--- | :--- | :--- |
| Double-Entry Ledger Integrity (`php artisan finora:audit-ledger`) | 16/16 live journal entries zero-sum balanced | Verified (Baseline) |
| Operational Health (`php artisan finora:system-status`) | MySQL + Private Storage Disk healthy | Verified (Baseline) |
| Frontend Production Build (`npm run build`) | 485 modules transformed, 0 build errors | Verified (Baseline) |
| Frontend ESLint (`npm run lint`) | 0 errors, **23 warnings** (`BudgetsView`, `BudgetAllocationWorksheetTab`) | Needs Cleanup (`P26-12`) |
| Backend Static Analysis (`composer analyse` / Larastan) | Pending full post-Phase 25 audit | Required (`P29-01`) |
| E2E Browser Automation (Playwright) | Not yet installed in `frontend/package.json` | Required (`P29-06`) |

---

## 2. Critical & High Pre-Production Gaps Discovered

1. **[HIGH — Security] `SecurityHeadersMiddleware` Not Registered Globally:**  
   `backend/app/Shared/Http/Middleware/SecurityHeadersMiddleware.php` exists from Phase 24, but `backend/bootstrap/app.php` does not yet append it to the `api` or `web` middleware stacks. Must be wired and tested in `P29-04`.
2. **[HIGH — Configuration] Missing `backend/config/finora.php`:**  
   Document upload limits (`max_file_size_bytes`, `user_quota_bytes`) and AI provider settings currently rely on inline fallback defaults rather than a dedicated published config file. Must be centralized in `P28-01` / `P28-07`.
3. **[HIGH — Admin Governance] No `is_admin` Role Separation Yet:**  
   All users are currently standard individual users. An explicit administrator role + middleware is required before exposing post-install configuration management (`P28-10`, `P28-12`, `P29-03`).
4. **[MEDIUM — Frontend Hygiene] Unused `@fullcalendar/*` v6 Packages:**  
   `frontend/package.json` still lists `@fullcalendar/core`, `daygrid`, `interaction`, and `list` v6 alongside `@fullcalendar/vue3` v7.1.5 (which bundles its own v7 plugins). Must be pruned in `P26-06`.
5. **[MEDIUM — UX & Education] No Contextual Help (`FinInfoTip`), Help Center, or Safe Demo Isolation:**  
   Beginners have no in-app explanations of reducing balance, gold pawn daily accrual, or net worth anti-double-counting rules. Addressed in Phase 27 (`P27-01`–`P27-12`).
6. **[HIGH — Deployment] No Web Installation Wizard or Install Lock:**  
   Self-hosted deployments currently require manual `.env` editing and CLI commands. Addressed in Phase 28 (`P28-01`–`P28-13`).

---

## 3. Phase 29 Sign-Off Gates (Mandatory Before Release)

Production readiness will be updated to **APPROVED** in `P29-12` only when all of the following pass with zero unresolved critical defects:
- [ ] `P29-01`: Full Backend (`composer quality`: Pint + Larastan + all 122+ Pest suites) & Frontend (`npm run quality`: `vue-tsc` + 0-warning ESLint + all Vitest specs + Vite build) pass 100%.
- [ ] `P29-02`: Financial Integrity Deep Audit (zero-sum ledger, multi-currency FX, loan/pawn interest, anti-double-counting net worth, reversal immutability) passes 100%.
- [ ] `P29-03`: Authentication, Authorization, Admin RBAC & Cross-Tenant IDOR Audit passes across all 20 domains.
- [ ] `P29-04`: OWASP Security Audit (SecurityHeadersMiddleware active, CSRF, XSS, SQLi, private file isolation, secrets scrubbing) passes 100%.
- [ ] `P29-05`: Database Query, Indexing & Frontend Bundle Performance Audit passes with zero N+1 hotspots.
- [ ] `P29-06` & `P29-07`: Cross-Browser Responsive E2E (Playwright) & WCAG 2.1 AA Accessibility Audit pass.
- [ ] `P29-08` & `P29-09`: Fresh Install / Upgrade / Lock Protection & Backup/Disaster-Recovery Restore Drill pass.
- [ ] `P29-10` & `P29-11`: Production Error Handling, Log Scrubbing & Complete Documentation Audit pass.
- [ ] `P29-12`: Final Production Readiness Report updated with sign-off metrics and release checklist.
