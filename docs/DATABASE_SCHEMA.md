# FINORA — AUTHORITATIVE MYSQL 8.0 DATABASE SCHEMA BLUEPRINT

**Last Updated:** 2026-12-10  
**Current Coverage:** Part 1 — Reference, Identity, Ledger & Financial Accounts (19 Tables — `FIN-P02-S04`)  
**Engine & Collation:** `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci`  
**Governing Rules:** [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) | [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) | [`ADR-007`](DECISION_LOG.md#adr-007--mysql-80-innodb-strict-mode--utc-timestamps-vs-sql-date)

### Global Schema Laws
1. **Zero Floating-Point Columns:** `FLOAT` and `DOUBLE` are prohibited everywhere. Money = `DECIMAL(19,4)`, FX/Quantities = `DECIMAL(24,10)`, Unit Prices = `DECIMAL(24,8)`, Rates = `DECIMAL(10,6)`, Ownership % = `DECIMAL(6,3)`.
2. **Tenant Isolation:** Every user-owned table includes `user_id BIGINT UNSIGNED NOT NULL` with `FOREIGN KEY (user_id) REFERENCES users(id)` and leading-column composite indexes `INDEX(user_id, ...)`.
3. **Financial History Preservation:** Every FK referencing `ledger_accounts`, `journal_entries`, `financial_accounts`, or posted `transactions` uses `ON DELETE RESTRICT`.
4. **Temporal Separation:** System timestamps (`created_at`, `updated_at`, `posted_at`) are UTC `TIMESTAMP`; business calendar dates (`transaction_date`, `due_date`, `valuation_date`, `pawn_date`, `maturity_date`) are SQL `DATE`.

---

## PART 1 — REFERENCE, IDENTITY, LEDGER & FINANCIAL ACCOUNTS (19 TABLES)

### 1.1 Reference & Identity (`Module 01` & `System C` — Phase 05)

#### 1. `currencies` *(Global Reference)*
- `code CHAR(3) PRIMARY KEY` (`ISO-4217` uppercase, e.g., `LKR`, `USD`, `JPY`, `KWD`)
- `name VARCHAR(100) NOT NULL`, `symbol VARCHAR(16) NOT NULL`, `symbol_position ENUM('prefix','suffix') NOT NULL DEFAULT 'prefix'`
- `decimal_digits TINYINT UNSIGNED NOT NULL DEFAULT 2`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 2. `countries` *(Global Reference)*
- `code CHAR(2) PRIMARY KEY` (`ISO-3166-1 alpha-2`, e.g., `LK`, `US`, `GB`)
- `name VARCHAR(120) NOT NULL`, `default_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `default_fy_start_month TINYINT UNSIGNED NOT NULL DEFAULT 1`, `default_fy_start_day TINYINT UNSIGNED NOT NULL DEFAULT 1`
- `default_locale VARCHAR(16) NOT NULL DEFAULT 'en-US'`, `default_timezone VARCHAR(64) NOT NULL DEFAULT 'UTC'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 3. `users` *(PII / Credential Protected)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- `name VARCHAR(150) NOT NULL`, `email VARCHAR(255) NOT NULL UNIQUE`, `email_verified_at TIMESTAMP NULL`
- `password VARCHAR(255) NOT NULL` *(Argon2id/Bcrypt hashed; never serialized)*
- `two_factor_secret TEXT NULL` *(Encrypted at rest; never serialized)*, `two_factor_recovery_codes TEXT NULL` *(Encrypted at rest)*, `two_factor_confirmed_at TIMESTAMP NULL`
- `remember_token VARCHAR(100) NULL`, `status ENUM('active','deactivated','pending_deletion') NOT NULL DEFAULT 'active'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`, `deleted_at TIMESTAMP NULL`

#### 4. `user_profiles`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> users.id ON DELETE RESTRICT`)
- `country_code CHAR(2) NOT NULL` (`FK -> countries.code ON DELETE RESTRICT`), `locale VARCHAR(16) NOT NULL DEFAULT 'en-US'`
- `timezone VARCHAR(64) NOT NULL DEFAULT 'UTC'`, `date_format VARCHAR(20) NOT NULL DEFAULT 'YYYY-MM-DD'`
- `phone VARCHAR(32) NULL` *(PII-redacted for AI)*, `avatar_path VARCHAR(512) NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 5. `financial_profiles`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> users.id ON DELETE RESTRICT`)
- `base_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `financial_year_start_month TINYINT UNSIGNED NOT NULL DEFAULT 1` (`CHECK (financial_year_start_month BETWEEN 1 AND 12)`)
- `financial_year_start_day TINYINT UNSIGNED NOT NULL DEFAULT 1` (`CHECK (financial_year_start_day BETWEEN 1 AND 28)`)
- `experience_mode ENUM('essential','balanced','advanced') NOT NULL DEFAULT 'essential'`
- `default_cost_basis_method ENUM('fifo','weighted_average') NOT NULL DEFAULT 'fifo'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 6. `user_settings`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> users.id ON DELETE RESTRICT`)
- `theme VARCHAR(32) NOT NULL DEFAULT 'bg-theme1'` (`bg-theme1`..`bg-theme15`, `bg-theme-light`)
- `privacy_blur_enabled BOOLEAN NOT NULL DEFAULT FALSE`, `sidebar_collapsed BOOLEAN NOT NULL DEFAULT FALSE`
- `ai_assistant_enabled BOOLEAN NOT NULL DEFAULT FALSE`, `preferences_json JSON NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 7. `user_sessions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `session_token_hash CHAR(64) NOT NULL UNIQUE`, `device_name VARCHAR(120) NULL`, `ip_hash CHAR(64) NOT NULL`, `user_agent VARCHAR(512) NULL`
- `last_active_at TIMESTAMP NOT NULL`, `revoked_at TIMESTAMP NULL`, `created_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, revoked_at, last_active_at DESC)`

#### 8. `onboarding_progress`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> users.id ON DELETE CASCADE`)
- `current_step VARCHAR(40) NOT NULL DEFAULT 'currency'`, `completed_steps_json JSON NOT NULL`, `completed_at TIMESTAMP NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 9. `audit_logs` *(Append-Only)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NULL` (`FK -> users.id ON DELETE SET NULL`)
- `event_type VARCHAR(80) NOT NULL`, `auditable_type VARCHAR(80) NULL`, `auditable_id BIGINT UNSIGNED NULL`
- `request_id CHAR(36) NULL`, `ip_hash CHAR(64) NULL`, `user_agent VARCHAR(512) NULL`
- `metadata_json JSON NULL` *(Scrubbed: zero passwords/tokens/secrets)*, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, created_at DESC)`, `INDEX(auditable_type, auditable_id)`, `INDEX(event_type, created_at DESC)`

---

### 1.2 Ledger & Multi-Currency (`System A & C` — Phase 06)

#### 10. `exchange_rates`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- `user_id BIGINT UNSIGNED NULL` (`FK -> users.id ON DELETE CASCADE`; `NULL` = global market rate, non-null = user override)
- `from_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `to_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `rate DECIMAL(24,10) NOT NULL` (`CHECK (rate > 0)`), `rate_date DATE NOT NULL`, `source VARCHAR(40) NOT NULL DEFAULT 'manual'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, from_currency_code, to_currency_code, rate_date DESC)`

#### 11. `ledger_accounts`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `code VARCHAR(64) NOT NULL`, `name VARCHAR(150) NOT NULL`, `classification ENUM('asset','liability','equity','income','expense') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `is_system BOOLEAN NOT NULL DEFAULT FALSE`, `system_slug VARCHAR(64) NULL`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(user_id, code)`, `UNIQUE(user_id, system_slug)`, `INDEX(user_id, classification, is_active)`

#### 12. `journal_entries` *(Immutable Once Posted)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `entry_date DATE NOT NULL`, `posted_at TIMESTAMP NOT NULL`, `reference_type VARCHAR(64) NOT NULL`, `reference_id BIGINT UNSIGNED NULL`
- `description VARCHAR(255) NOT NULL`, `status ENUM('posted','reversed') NOT NULL DEFAULT 'posted'`
- `reversal_of_entry_id BIGINT UNSIGNED NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, entry_date DESC, id DESC)`, `INDEX(user_id, reference_type, reference_id)`, `INDEX(user_id, status)`

#### 13. `journal_lines` *(Strictly Immutable Monetary Lines)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `journal_entry_id BIGINT UNSIGNED NOT NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `ledger_account_id BIGINT UNSIGNED NOT NULL` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `debit_native_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000` (`CHECK (debit_native_amount >= 0)`)
- `credit_native_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000` (`CHECK (credit_native_amount >= 0)`)
- `fx_rate_to_base DECIMAL(24,10) NOT NULL DEFAULT 1.0000000000` (`CHECK (fx_rate_to_base > 0)`)
- `debit_base_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000` (`CHECK (debit_base_amount >= 0)`)
- `credit_base_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000` (`CHECK (credit_base_amount >= 0)`)
- `memo VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Check Constraints:** `CHECK ((debit_native_amount > 0 AND credit_native_amount = 0) OR (credit_native_amount > 0 AND debit_native_amount = 0))` and `CHECK ((debit_base_amount > 0 AND credit_base_amount = 0) OR (credit_base_amount > 0 AND debit_base_amount = 0))`
- **Indexes:** `INDEX(user_id, journal_entry_id)`, `INDEX(user_id, ledger_account_id, id)`

#### 14. `idempotency_records`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `idempotency_key VARCHAR(128) NOT NULL`, `endpoint_hash CHAR(64) NOT NULL`, `payload_hash CHAR(64) NOT NULL`
- `response_status SMALLINT UNSIGNED NOT NULL`, `response_body_json JSON NOT NULL`, `expires_at TIMESTAMP NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, idempotency_key, endpoint_hash)`, `INDEX(expires_at)`

#### 15. `ledger_balance_snapshots`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `ledger_account_id BIGINT UNSIGNED NOT NULL` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `snapshot_date DATE NOT NULL`, `native_balance DECIMAL(19,4) NOT NULL`, `base_balance DECIMAL(19,4) NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, ledger_account_id, snapshot_date)`

---

### 1.3 Financial Accounts (`Module 02` — Phase 07)

#### 16. `financial_accounts`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `ledger_account_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `name VARCHAR(150) NOT NULL`, `account_type ENUM('cash','bank','savings','current','fixed_deposit','digital_wallet','credit_card','investment','foreign_currency') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `institution_name VARCHAR(150) NULL`, `account_number_last4 VARCHAR(8) NULL`
- `opening_balance DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `opening_balance_date DATE NOT NULL`
- `current_balance DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `available_balance DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `credit_limit DECIMAL(19,4) NULL`, `statement_day TINYINT UNSIGNED NULL`, `payment_due_day TINYINT UNSIGNED NULL`
- `fd_interest_rate DECIMAL(10,6) NULL`, `fd_maturity_date DATE NULL`, `fd_early_withdrawal_penalty DECIMAL(19,4) NULL`
- `include_in_budget BOOLEAN NOT NULL DEFAULT TRUE`, `include_in_net_worth BOOLEAN NOT NULL DEFAULT TRUE`, `is_archived BOOLEAN NOT NULL DEFAULT FALSE`
- `metadata_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_archived, account_type)`, `INDEX(user_id, currency_code)`

#### 17. `account_reconciliations`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `financial_account_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `statement_date DATE NOT NULL`, `statement_balance DECIMAL(19,4) NOT NULL`, `book_balance DECIMAL(19,4) NOT NULL`, `discrepancy_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `adjustment_journal_entry_id BIGINT UNSIGNED NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `status ENUM('in_progress','completed','needs_review') NOT NULL DEFAULT 'in_progress'`, `completed_at TIMESTAMP NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, financial_account_id, statement_date DESC)`

#### 18. `account_reconciliation_items`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `reconciliation_id BIGINT UNSIGNED NOT NULL` (`FK -> account_reconciliations.id ON DELETE CASCADE`)
- `journal_line_id BIGINT UNSIGNED NOT NULL` (`FK -> journal_lines.id ON DELETE RESTRICT`)
- `is_cleared BOOLEAN NOT NULL DEFAULT FALSE`, `cleared_at TIMESTAMP NULL`, `created_at TIMESTAMP`
- **Indexes:** `UNIQUE(reconciliation_id, journal_line_id)`, `INDEX(user_id, is_cleared)`

#### 19. `account_balance_snapshots`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_account_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `snapshot_date DATE NOT NULL`, `native_balance DECIMAL(19,4) NOT NULL`, `base_balance DECIMAL(19,4) NOT NULL`, `fx_rate_used DECIMAL(24,10) NOT NULL DEFAULT 1.0000000000`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, financial_account_id, snapshot_date)`
