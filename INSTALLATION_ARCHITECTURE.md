# Finora — Installation & Configuration Wizard Architecture

> **Status:** Architecture Specification for Phase 28 (`P28-01` – `P28-13`)  
> **Audience:** System Administrators & Self-Hosted Deployers (NOT ordinary end-user registration).  
> **Security Classification:** Critical (Handles `.env`, MySQL credentials, SMTP secrets, AI API keys, and initial admin provisioning).

---

## 1. Security-First Installation Model

### 1.1 Installation State & Lock Mechanism
- Finora determines installation state via a server-side lock file (`backend/storage/app/installed.lock`, containing JSON metadata: `installed_at`, `app_version`, `schema_hash`) combined with verified DB connectivity and at least one administrator user (`users.is_admin = true`).
- **Pre-Install Mode (No `installed.lock`):**
  - `/install` frontend route and `/api/v1/install/*` backend endpoints are active, protected by a single-use/time-bound **Setup Token** (generated via `FINORA_INSTALL_TOKEN` in `.env` or auto-written to `storage/app/install-token.txt` with `0600` permissions on fresh deployments without SSH).
- **Post-Install Mode (`installed.lock` exists):**
  - Middleware `EnsureNotInstalled` immediately returns `403 Forbidden` / `404 Not Found` on all `/api/v1/install/*` endpoints and redirects `/install` to `/login`.
  - No public route may ever read, reveal, or overwrite `.env` after installation.

### 1.2 Web Wizard vs. Server-Level Operations
| Operation | Web Wizard (`/install`) | Server CLI (`artisan`) | Hosting Compatibility |
| :--- | :--- | :--- | :--- |
| System Requirements Check (PHP, extensions, permissions) | Supported | `finora:system-status` | Shared / VPS / Docker |
| App, URL, Timezone, Locale, Currency Config | Supported | `.env` edit | Shared / VPS / Docker |
| MySQL Connection Test & `.env` Update | Supported (with atomic backup) | `.env` edit | Shared / VPS / Docker |
| `APP_KEY` Generation | Supported (only if empty) | `php artisan key:generate` | Shared / VPS / Docker |
| Fresh Migrations & Reference Seeders (`CurrencySeeder`) | Supported (`--force`, non-destructive) | `php artisan migrate --force` | Shared / VPS / Docker |
| Initial Admin User Creation | Supported (strong password policy) | `finora:create-admin` | Shared / VPS / Docker |
| Queue Worker / Cron / Nginx TLS Setup | Guided copy-ready instructions | Server supervisor / systemd | VPS / Docker |

---

## 2. Safe `.env` Writer Design (`EnvFileManagerService`)
1. **Backup First:** Before any authorized write, creates a timestamped backup in `storage/app/private/env-backups/.env.YYYYMMDD-HHMMSS.bak` with restrictive permissions.
2. **Preserve Existing Keys:** Parses `.env` line-by-line, preserving comments and unmanaged keys; quotes values safely and prevents newline/injection characters (`\r`, `\n`).
3. **Zero Secret Leakage:** Masks passwords, SMTP credentials, `APP_KEY`, and AI API keys in all HTTP responses, validation errors, and Laravel logs (`LogScrubber`).
4. **Atomic Write:** Writes to a temporary file in `backend/` and renames atomically to `.env`.

---

## 3. Optional AI Provider Integration Architecture
- Extends Phase 22's `AiGatewayContract` (`backend/app/Domains/Intelligence/Contracts/AiGatewayContract.php`) with:
  - `backend/config/finora.php` (`ai.driver`: `deterministic_fallback` | `gemini` | `openai` | `anthropic`, `ai.model`, `ai.timeout_seconds`, `ai.max_tokens`, `documents.max_file_size_bytes`, `documents.user_quota_bytes`).
  - Concrete read-only HTTP adapters (`GeminiAiGateway`, `OpenAiGateway`) using Laravel `Http::withHeaders(...)->timeout(...)` that strictly send only `PiiRedactionService`-sanitized prompts and `FinancialContextSnapshotBuilder` authoritative JSON snapshots.
  - Encrypted database storage (`system_settings` table using Laravel `Crypt::encryptString()`) for admin-managed API keys so keys are never exposed to frontend JavaScript.
  - Built-in **"Test AI Connection"** button in the Wizard and Post-Install Admin Settings.

---

## 4. Post-Install Administrator Configuration Panel
- Adds `is_admin` boolean (default `false`) to `users` table + `EnsureUserIsAdmin` middleware + `AdminConfigurationController` (`/api/v1/admin/config/*`).
- Allows authenticated administrators to safely update supported runtime settings (App Name, Locale, SMTP + Test Email, AI Provider + Test Connection, Storage Quotas), displaying clear notices when a setting requires `php artisan config:clear` or queue worker restart.
- Distinguishes **Fresh Installation** vs. **Upgrade Mode** (runs only pending migrations via `php artisan migrate --force`, never `migrate:fresh` or `migrate:reset`).
