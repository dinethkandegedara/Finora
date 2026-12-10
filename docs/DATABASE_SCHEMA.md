# FINORA — AUTHORITATIVE MYSQL 8.0 DATABASE SCHEMA BLUEPRINT

**Last Updated:** 2026-12-10  
**Current Coverage:** Complete — Part 1 (19), Part 2 (25), Part 3 (19), Part 4 (26) — **Total `89` Normalized MySQL 8.0 Tables**  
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

---

## PART 2 — CATEGORIES, TRANSACTIONS, INCOME, EXPENSES & BUDGETS (25 TABLES)

### 2.1 Categories & Organization (`Module 04` — Phase 08)

#### 20. `categories`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `parent_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`), `parent_key BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(parent_id, 0)) STORED`
- `ledger_account_id BIGINT UNSIGNED NULL` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `domain_type ENUM('income','expense','asset','liability') NOT NULL`, `name VARCHAR(120) NOT NULL`, `slug VARCHAR(120) NOT NULL`
- `icon_key VARCHAR(64) NULL`, `color_token VARCHAR(32) NULL`, `is_system BOOLEAN NOT NULL DEFAULT FALSE`, `is_archived BOOLEAN NOT NULL DEFAULT FALSE`, `sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(user_id, domain_type, parent_key, slug)`, `INDEX(user_id, domain_type, is_archived)`

#### 21. `tags`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(64) NOT NULL`, `slug VARCHAR(64) NOT NULL`, `color_token VARCHAR(32) NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(user_id, slug)`

#### 22. `taggables`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `tag_id BIGINT UNSIGNED NOT NULL` (`FK -> tags.id ON DELETE CASCADE`), `taggable_type VARCHAR(64) NOT NULL`, `taggable_id BIGINT UNSIGNED NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, tag_id, taggable_type, taggable_id)`, `INDEX(user_id, taggable_type, taggable_id)`

#### 23. `categorization_rules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(120) NOT NULL`, `priority SMALLINT UNSIGNED NOT NULL DEFAULT 100`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `match_conditions_json JSON NOT NULL`, `assign_category_id BIGINT UNSIGNED NOT NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `assign_tag_ids_json JSON NULL`, `assign_income_activity_id BIGINT UNSIGNED NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active, priority)`

---

### 2.2 Transactions & CSV Ingestion (`Module 03` — Phase 09)

#### 24. `transactions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `journal_entry_id BIGINT UNSIGNED NOT NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `financial_account_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `counter_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `parent_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `merchant_id BIGINT UNSIGNED NULL` (`FK -> merchants.id ON DELETE SET NULL`)
- `income_activity_id BIGINT UNSIGNED NULL` *(FK -> `income_activities.id` added in Phase 18)*, `vehicle_id BIGINT UNSIGNED NULL` *(FK -> `vehicles.id` added in Phase 18)*
- `transaction_type ENUM('income','expense','transfer','refund','adjustment','debt_receipt','debt_repayment','asset_purchase','asset_disposal','investment_buy','investment_sell','investment_income') NOT NULL`
- `transaction_date DATE NOT NULL`, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `amount DECIMAL(19,4) NOT NULL` (`CHECK (amount > 0)`), `base_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `fx_rate_to_base DECIMAL(24,10) NOT NULL DEFAULT 1.0000000000`, `base_amount DECIMAL(19,4) NOT NULL`
- `transfer_fee_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `is_split BOOLEAN NOT NULL DEFAULT FALSE`
- `status ENUM('posted','voided') NOT NULL DEFAULT 'posted'`, `reconciliation_status ENUM('unreconciled','cleared','reconciled') NOT NULL DEFAULT 'unreconciled'`
- `payee_name VARCHAR(150) NULL`, `reference_no VARCHAR(80) NULL`, `notes TEXT NULL`, `duplicate_fingerprint CHAR(64) NOT NULL`
- `import_batch_id BIGINT UNSIGNED NULL` (`FK -> import_batches.id ON DELETE SET NULL`), `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, transaction_date DESC, id DESC)`, `INDEX(user_id, financial_account_id, transaction_date)`, `INDEX(user_id, duplicate_fingerprint)`, `INDEX(user_id, category_id, transaction_date)`, `INDEX(user_id, status)`

#### 25. `transaction_splits`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `transaction_id BIGINT UNSIGNED NOT NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `category_id BIGINT UNSIGNED NOT NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `income_activity_id BIGINT UNSIGNED NULL`, `amount DECIMAL(19,4) NOT NULL` (`CHECK (amount > 0)`), `base_amount DECIMAL(19,4) NOT NULL`
- `notes VARCHAR(255) NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, transaction_id)`, `INDEX(user_id, category_id)`

#### 26. `transaction_templates`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(120) NOT NULL`, `transaction_type VARCHAR(32) NOT NULL`, `financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`)
- `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE SET NULL`), `default_amount DECIMAL(19,4) NULL`, `payload_json JSON NOT NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, name)`

#### 27. `transaction_revisions` *(Append-Only Audit Trail)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `transaction_id BIGINT UNSIGNED NOT NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `revision_number INT UNSIGNED NOT NULL`, `action ENUM('created','edited','voided') NOT NULL`
- `reversed_journal_entry_id BIGINT UNSIGNED NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `replacement_journal_entry_id BIGINT UNSIGNED NULL` (`FK -> journal_entries.id ON DELETE RESTRICT`)
- `before_json JSON NULL`, `after_json JSON NULL`, `reason VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(transaction_id, revision_number)`, `INDEX(user_id, created_at DESC)`

#### 28. `import_batches`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `financial_account_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `original_filename VARCHAR(255) NOT NULL`, `storage_path VARCHAR(512) NOT NULL`, `column_mapping_json JSON NOT NULL`
- `status ENUM('uploaded','previewed','processing','completed','failed','rolled_back') NOT NULL DEFAULT 'uploaded'`
- `total_rows INT UNSIGNED NOT NULL DEFAULT 0`, `imported_rows INT UNSIGNED NOT NULL DEFAULT 0`, `duplicate_rows INT UNSIGNED NOT NULL DEFAULT 0`, `error_rows INT UNSIGNED NOT NULL DEFAULT 0`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, created_at DESC)`

#### 29. `import_rows`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `import_batch_id BIGINT UNSIGNED NOT NULL` (`FK -> import_batches.id ON DELETE CASCADE`), `row_number INT UNSIGNED NOT NULL`
- `raw_payload_json JSON NOT NULL`, `parsed_date DATE NULL`, `parsed_amount DECIMAL(19,4) NULL`, `duplicate_fingerprint CHAR(64) NULL`
- `status ENUM('pending','valid','duplicate','imported','skipped','error') NOT NULL DEFAULT 'pending'`, `error_message VARCHAR(255) NULL`
- `created_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE SET NULL`), `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(import_batch_id, status)`, `INDEX(user_id, duplicate_fingerprint)`

---

### 2.3 Income Management (`Module 05` — Phase 10)

#### 30. `income_sources`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `name VARCHAR(150) NOT NULL`, `source_type ENUM('salary','freelance','business','gig','commission','rental','investment','gift','other') NOT NULL`
- `variability ENUM('fixed','variable') NOT NULL DEFAULT 'fixed'`, `pay_frequency VARCHAR(32) NOT NULL DEFAULT 'monthly'`
- `default_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`), `default_category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE SET NULL`)
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `expected_amount DECIMAL(19,4) NULL`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active, source_type)`

#### 31. `income_records`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `income_source_id BIGINT UNSIGNED NOT NULL` (`FK -> income_sources.id ON DELETE RESTRICT`)
- `transaction_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> transactions.id ON DELETE RESTRICT`)
- `received_date DATE NOT NULL`, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `gross_amount DECIMAL(19,4) NOT NULL`, `total_deductions DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `net_amount DECIMAL(19,4) NOT NULL`
- `notes TEXT NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, received_date DESC)`, `INDEX(user_id, income_source_id)`

#### 32. `income_deductions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `income_record_id BIGINT UNSIGNED NOT NULL` (`FK -> income_records.id ON DELETE CASCADE`)
- `deduction_type ENUM('tax','pension','insurance','platform_fee','other') NOT NULL`, `label VARCHAR(120) NOT NULL`
- `amount DECIMAL(19,4) NOT NULL` (`CHECK (amount > 0)`), `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `linked_asset_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`), `created_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, income_record_id)`

#### 33. `expected_incomes`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `income_source_id BIGINT UNSIGNED NOT NULL` (`FK -> income_sources.id ON DELETE RESTRICT`), `title VARCHAR(150) NOT NULL`
- `expected_date DATE NOT NULL`, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `expected_amount DECIMAL(19,4) NOT NULL`, `received_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `status ENUM('expected','partial','received','overdue','cancelled') NOT NULL DEFAULT 'expected'`
- `matched_income_record_id BIGINT UNSIGNED NULL` (`FK -> income_records.id ON DELETE SET NULL`), `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, expected_date)`

---

### 2.4 Expense Management (`Module 06` — Phase 11)

#### 34. `merchants`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `normalized_name VARCHAR(150) NOT NULL`, `default_category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE SET NULL`)
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(user_id, normalized_name)`

#### 35. `expense_details`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `transaction_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> transactions.id ON DELETE RESTRICT`)
- `expense_nature ENUM('fixed','variable','discretionary') NOT NULL DEFAULT 'variable'`
- `is_essential BOOLEAN NOT NULL DEFAULT FALSE`, `is_shared BOOLEAN NOT NULL DEFAULT FALSE`, `is_tax_deductible BOOLEAN NOT NULL DEFAULT FALSE`
- `personal_share_amount DECIMAL(19,4) NOT NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, expense_nature, is_essential)`

#### 36. `subscriptions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `merchant_id BIGINT UNSIGNED NULL` (`FK -> merchants.id ON DELETE SET NULL`), `category_id BIGINT UNSIGNED NOT NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`), `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `amount DECIMAL(19,4) NOT NULL`, `previous_amount DECIMAL(19,4) NULL`, `billing_cycle ENUM('weekly','monthly','quarterly','semi_annual','annual') NOT NULL DEFAULT 'monthly'`
- `next_renewal_date DATE NOT NULL`, `cancellation_remind_days TINYINT UNSIGNED NOT NULL DEFAULT 3`
- `status ENUM('active','paused','cancelled') NOT NULL DEFAULT 'active'`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, next_renewal_date)`

#### 37. `shared_expense_splits`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `transaction_id BIGINT UNSIGNED NOT NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `participant_name VARCHAR(120) NOT NULL` *(PII-redacted for AI)*, `share_amount DECIMAL(19,4) NOT NULL` (`CHECK (share_amount > 0)`)
- `reimbursed_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `status ENUM('pending','partial','settled','forgiven') NOT NULL DEFAULT 'pending'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status)`, `INDEX(user_id, transaction_id)`

#### 38. `expense_reimbursements`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `shared_expense_split_id BIGINT UNSIGNED NOT NULL` (`FK -> shared_expense_splits.id ON DELETE RESTRICT`)
- `reimbursement_transaction_id BIGINT UNSIGNED NOT NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `amount DECIMAL(19,4) NOT NULL` (`CHECK (amount > 0)`), `received_date DATE NOT NULL`, `created_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, shared_expense_split_id)`

#### 39. `spending_limits`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`), `merchant_id BIGINT UNSIGNED NULL` (`FK -> merchants.id ON DELETE SET NULL`)
- `period_type ENUM('weekly','monthly') NOT NULL DEFAULT 'monthly'`, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `limit_amount DECIMAL(19,4) NOT NULL`, `warning_threshold_pct TINYINT UNSIGNED NOT NULL DEFAULT 80`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active, period_type)`

---

### 2.5 Budgeting & Money Allocation (`Module 07` — Phase 12)

*(Virtual allocation tables: `budget_envelopes` and `envelope_movements` NEVER hold foreign keys mutating `financial_accounts.current_balance`.)*

#### 40. `budgets`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `methodology ENUM('category','zero_based','envelope','percentage','flexible') NOT NULL DEFAULT 'category'`
- `cadence ENUM('weekly','monthly','custom_cycle') NOT NULL DEFAULT 'monthly'`, `cycle_start_day TINYINT UNSIGNED NOT NULL DEFAULT 1`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `default_rollover_mode ENUM('reset','carry_surplus','carry_deficit_and_surplus','sweep_surplus_to_goal') NOT NULL DEFAULT 'reset'`
- `is_active BOOLEAN NOT NULL DEFAULT TRUE`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active)`

#### 41. `budget_periods`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `budget_id BIGINT UNSIGNED NOT NULL` (`FK -> budgets.id ON DELETE CASCADE`), `start_date DATE NOT NULL`, `end_date DATE NOT NULL`
- `planned_income DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `total_allocated DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `unallocated_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `status ENUM('open','closed') NOT NULL DEFAULT 'open'`, `closed_at TIMESTAMP NULL`, `closed_snapshot_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(budget_id, start_date)`, `INDEX(user_id, status, start_date DESC)`

#### 42. `budget_allocations`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `budget_period_id BIGINT UNSIGNED NOT NULL` (`FK -> budget_periods.id ON DELETE CASCADE`), `category_id BIGINT UNSIGNED NOT NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `allocated_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `rollover_in_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `allocation_percentage DECIMAL(10,6) NULL`, `rollover_mode ENUM('reset','carry_surplus','carry_deficit_and_surplus','sweep_surplus_to_goal') NOT NULL DEFAULT 'reset'`
- `alert_threshold_pct TINYINT UNSIGNED NOT NULL DEFAULT 80`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(budget_period_id, category_id)`, `INDEX(user_id, category_id)`

#### 43. `budget_envelopes`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `budget_id BIGINT UNSIGNED NOT NULL` (`FK -> budgets.id ON DELETE CASCADE`), `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `name VARCHAR(120) NOT NULL`, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `current_virtual_balance DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `is_archived BOOLEAN NOT NULL DEFAULT FALSE`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, budget_id, is_archived)`

#### 44. `envelope_movements`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `from_envelope_id BIGINT UNSIGNED NULL` (`FK -> budget_envelopes.id ON DELETE RESTRICT`), `to_envelope_id BIGINT UNSIGNED NULL` (`FK -> budget_envelopes.id ON DELETE RESTRICT`)
- `movement_type ENUM('fund','reallocate','rollover','sweep_to_goal') NOT NULL`, `amount DECIMAL(19,4) NOT NULL` (`CHECK (amount > 0)`)
- `movement_date DATE NOT NULL`, `notes VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, movement_date DESC)`

---

## PART 3 — LIABILITIES, GOLD PAWN, ASSETS, CALENDAR & GOALS (19 TABLES)

### 3.1 Liabilities & Gold Pawn (`Module 08` — Phase 13)

#### 45. `liabilities`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `linked_ledger_account_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `linked_asset_id BIGINT UNSIGNED NULL` *(Nullable FK -> `assets.id ON DELETE SET NULL`, avoiding circular non-null FKs)*
- `name VARCHAR(150) NOT NULL`, `lender_name VARCHAR(150) NULL` *(PII-redacted for AI)*
- `liability_type ENUM('personal_loan','vehicle_lease','gold_pawn','credit_card','borrowed_money','mortgage','business_personal_liability','custom') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `interest_convention ENUM('simple_interest','compound_interest','fixed_interest_or_fee','reducing_balance_amortized','flat_rate_loan','daily_interest_accrual','monthly_interest_accrual','annual_interest_accrual','custom_tiered_lender_rules') NOT NULL`
- `day_count_basis ENUM('act_365','act_360','30_360','whole_months') NOT NULL DEFAULT 'act_365'`
- `compounding_frequency ENUM('none','daily','monthly','quarterly','annually') NOT NULL DEFAULT 'none'`
- `interest_rate DECIMAL(10,6) NOT NULL DEFAULT 0.000000`, `custom_rule_config JSON NULL`
- `principal_original DECIMAL(19,4) NOT NULL`, `principal_outstanding DECIMAL(19,4) NOT NULL`, `accrued_interest_unpaid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `accrued_fees_unpaid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `start_date DATE NOT NULL`, `maturity_date DATE NULL`, `prepayment_mode ENUM('reduce_term','recast_installment') NOT NULL DEFAULT 'reduce_term'`
- `is_short_term BOOLEAN NOT NULL DEFAULT FALSE`, `status ENUM('active','paid_off','defaulted','forfeited','closed') NOT NULL DEFAULT 'active'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, liability_type)`, `INDEX(user_id, maturity_date)`

#### 46. `liability_schedules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `liability_id BIGINT UNSIGNED NOT NULL` (`FK -> liabilities.id ON DELETE CASCADE`), `installment_number SMALLINT UNSIGNED NOT NULL`
- `due_date DATE NOT NULL`, `scheduled_principal DECIMAL(19,4) NOT NULL`, `scheduled_interest DECIMAL(19,4) NOT NULL`, `scheduled_fee DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `scheduled_total DECIMAL(19,4) NOT NULL`, `projected_ending_principal DECIMAL(19,4) NOT NULL`
- `status ENUM('upcoming','due','partial','paid','overdue') NOT NULL DEFAULT 'upcoming'`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(liability_id, installment_number)`, `INDEX(user_id, status, due_date)`

#### 47. `liability_payments`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `liability_id BIGINT UNSIGNED NOT NULL` (`FK -> liabilities.id ON DELETE RESTRICT`), `transaction_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> transactions.id ON DELETE RESTRICT`)
- `payment_date DATE NOT NULL`, `total_paid DECIMAL(19,4) NOT NULL`, `principal_paid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `interest_paid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `late_fee_paid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `payment_type ENUM('scheduled','partial','advance_prepayment','renewal_interest','early_settlement','redemption') NOT NULL`, `notes VARCHAR(255) NULL`, `created_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, liability_id, payment_date DESC)`

#### 48. `pawn_pledges` *(PII-Protected Extension of `liabilities`)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `liability_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> liabilities.id ON DELETE RESTRICT`)
- `linked_asset_id BIGINT UNSIGNED NULL` *(Nullable FK -> `assets.id ON DELETE SET NULL`)*
- `lender_name VARCHAR(150) NOT NULL` *(PII-redacted)*, `branch_name VARCHAR(150) NULL` *(PII-redacted)*, `ticket_number VARCHAR(80) NOT NULL` *(PII-redacted)*
- `pawn_date DATE NOT NULL`, `accrual_anchor_date DATE NOT NULL`, `maturity_date DATE NOT NULL`
- `min_interest_days TINYINT UNSIGNED NOT NULL DEFAULT 0`, `assessed_value DECIMAL(19,4) NOT NULL`
- `redemption_status ENUM('active','renewed','redeemed','forfeited') NOT NULL DEFAULT 'active'`, `redeemed_at DATE NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, redemption_status, maturity_date)`

#### 49. `pawn_items`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `pawn_pledge_id BIGINT UNSIGNED NOT NULL` (`FK -> pawn_pledges.id ON DELETE CASCADE`)
- `description VARCHAR(200) NOT NULL`, `item_count TINYINT UNSIGNED NOT NULL DEFAULT 1`
- `gross_weight_grams DECIMAL(12,4) NOT NULL`, `stone_deduction_grams DECIMAL(12,4) NOT NULL DEFAULT 0.0000`, `net_gold_weight_grams DECIMAL(12,4) NOT NULL`
- `karat_purity DECIMAL(5,2) NOT NULL` (e.g., `22.00`, `24.00`), `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, pawn_pledge_id)`

#### 50. `pawn_renewals` *(Immutable Renewal History)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `pawn_pledge_id BIGINT UNSIGNED NOT NULL` (`FK -> pawn_pledges.id ON DELETE RESTRICT`), `liability_payment_id BIGINT UNSIGNED NOT NULL` (`FK -> liability_payments.id ON DELETE RESTRICT`)
- `cycle_start_date DATE NOT NULL`, `renewal_date DATE NOT NULL`, `new_maturity_date DATE NOT NULL`
- `old_ticket_number VARCHAR(80) NOT NULL` *(PII-redacted)*, `new_ticket_number VARCHAR(80) NULL` *(PII-redacted)*
- `interest_paid DECIMAL(19,4) NOT NULL`, `principal_paid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `renewal_fee_paid DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `principal_after_renewal DECIMAL(19,4) NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, pawn_pledge_id, renewal_date DESC)`

#### 51. `debt_receivables` *(Money Lent to Others)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `counterparty_name VARCHAR(150) NOT NULL` *(PII-redacted)*, `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `principal_lent DECIMAL(19,4) NOT NULL`, `principal_outstanding DECIMAL(19,4) NOT NULL`, `interest_rate DECIMAL(10,6) NOT NULL DEFAULT 0.000000`
- `lent_date DATE NOT NULL`, `due_date DATE NULL`, `status ENUM('active','partial','settled','written_off') NOT NULL DEFAULT 'active'`
- `disbursement_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE RESTRICT`), `notes TEXT NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, due_date)`

---

### 3.2 Assets, Investments & Net Worth (`Module 09` — Phase 14)

#### 52. `assets`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `linked_ledger_account_id BIGINT UNSIGNED NULL` (`FK -> ledger_accounts.id ON DELETE RESTRICT`)
- `linked_financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`; nullable brokerage sleeve link)
- `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `name VARCHAR(150) NOT NULL`, `asset_class ENUM('vehicle','property','gold_jewellery','stock','bond','mutual_fund','cryptocurrency','business_ownership','equipment','other_valuable') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `acquisition_date DATE NOT NULL`, `acquisition_cost DECIMAL(19,4) NOT NULL` *(Immutable historical fact)*
- `ownership_percentage DECIMAL(6,3) NOT NULL DEFAULT 100.000` (`CHECK (ownership_percentage > 0 AND ownership_percentage <= 100)`)
- `depreciation_method ENUM('none','straight_line','declining_balance') NOT NULL DEFAULT 'none'`, `salvage_value DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `useful_life_years SMALLINT UNSIGNED NULL`, `depreciation_rate DECIMAL(10,6) NULL`
- `is_liquid BOOLEAN NOT NULL DEFAULT FALSE`, `pledge_status ENUM('free','pledged') NOT NULL DEFAULT 'free'`, `status ENUM('active','disposed','archived') NOT NULL DEFAULT 'active'`
- `disposed_date DATE NULL`, `metadata_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, asset_class)`, `INDEX(user_id, linked_financial_account_id)`

#### 53. `asset_valuations` *(Non-Destructive Valuation History)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `asset_id BIGINT UNSIGNED NOT NULL` (`FK -> assets.id ON DELETE CASCADE`), `valuation_date DATE NOT NULL`
- `valued_amount DECIMAL(19,4) NOT NULL`, `valuation_method ENUM('manual','market_price_quote','straight_line_depreciation','declining_balance') NOT NULL DEFAULT 'manual'`
- `notes VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, asset_id, valuation_date DESC)`

#### 54. `investment_holdings`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `asset_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> assets.id ON DELETE RESTRICT`)
- `financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `ticker_symbol VARCHAR(32) NOT NULL`, `exchange_name VARCHAR(64) NULL`, `cost_basis_method ENUM('fifo','weighted_average') NOT NULL DEFAULT 'fifo'`
- `total_quantity DECIMAL(24,10) NOT NULL DEFAULT 0.0000000000`, `latest_unit_price DECIMAL(24,8) NOT NULL DEFAULT 0.00000000`, `latest_price_date DATE NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, ticker_symbol)`

#### 55. `investment_lots`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `investment_holding_id BIGINT UNSIGNED NOT NULL` (`FK -> investment_holdings.id ON DELETE RESTRICT`)
- `purchase_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE RESTRICT`)
- `lot_date DATE NOT NULL`, `quantity DECIMAL(24,10) NOT NULL`, `remaining_quantity DECIMAL(24,10) NOT NULL`, `unit_cost DECIMAL(24,8) NOT NULL`, `fees_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, investment_holding_id, lot_date ASC, id ASC)`

#### 56. `net_worth_snapshots`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `snapshot_date DATE NOT NULL`, `base_currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`)
- `total_assets DECIMAL(19,4) NOT NULL`, `total_liabilities DECIMAL(19,4) NOT NULL`, `net_worth DECIMAL(19,4) NOT NULL`, `liquid_net_worth DECIMAL(19,4) NOT NULL`
- `breakdown_json JSON NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, snapshot_date)`, `INDEX(user_id, snapshot_date DESC)`

---

### 3.3 Recurring Payments & Financial Calendar (`Module 10` — Phase 15)

#### 57. `recurring_schedules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `title VARCHAR(150) NOT NULL`, `schedule_type ENUM('income','expense','transfer','loan_installment','interest_payment','subscription','insurance','tax','licensing','renewal','maturity','one_time_event') NOT NULL`
- `financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`), `category_id BIGINT UNSIGNED NULL` (`FK -> categories.id ON DELETE RESTRICT`)
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `auto_post BOOLEAN NOT NULL DEFAULT FALSE`
- `remind_days_before TINYINT UNSIGNED NOT NULL DEFAULT 3`, `status ENUM('active','paused','ended','deleted') NOT NULL DEFAULT 'active'`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, schedule_type)`

#### 58. `recurring_schedule_versions` *(Immutable Prospective Versioning)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `recurring_schedule_id BIGINT UNSIGNED NOT NULL` (`FK -> recurring_schedules.id ON DELETE CASCADE`), `version_number SMALLINT UNSIGNED NOT NULL`
- `effective_from_date DATE NOT NULL`, `effective_to_date DATE NULL`, `expected_amount DECIMAL(19,4) NOT NULL`
- `recurrence_rule_json JSON NOT NULL` *(cadence, interval, day_of_month, weekend_shift)*, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(recurring_schedule_id, version_number)`, `INDEX(user_id, effective_from_date)`

#### 59. `schedule_occurrences`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `recurring_schedule_id BIGINT UNSIGNED NOT NULL` (`FK -> recurring_schedules.id ON DELETE CASCADE`)
- `schedule_version_id BIGINT UNSIGNED NOT NULL` (`FK -> recurring_schedule_versions.id ON DELETE RESTRICT`)
- `due_date DATE NOT NULL`, `expected_amount DECIMAL(19,4) NOT NULL`, `actual_amount DECIMAL(19,4) NULL`
- `status ENUM('upcoming','due','overdue','completed','skipped','cancelled') NOT NULL DEFAULT 'upcoming'`
- `linked_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE RESTRICT`), `skip_reason VARCHAR(255) NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, due_date, status)`, `INDEX(recurring_schedule_id, due_date)`

---

### 3.4 Savings & Financial Goals (`Module 11` — Phase 16)

#### 60. `financial_goals`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `goal_type ENUM('emergency_fund','short_term','long_term','purchase','education','vehicle','property','retirement','debt_free') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `target_amount DECIMAL(19,4) NOT NULL`, `current_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `target_date DATE NULL`, `priority TINYINT UNSIGNED NOT NULL DEFAULT 3`, `linked_liability_id BIGINT UNSIGNED NULL` (`FK -> liabilities.id ON DELETE SET NULL`)
- `status ENUM('active','completed','paused','archived') NOT NULL DEFAULT 'active'`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, status, priority)`

#### 61. `goal_funding_accounts`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_goal_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_goals.id ON DELETE CASCADE`)
- `financial_account_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_accounts.id ON DELETE RESTRICT`)
- `earmarked_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(financial_goal_id, financial_account_id)`, `INDEX(user_id, financial_account_id)`

#### 62. `goal_contributions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_goal_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_goals.id ON DELETE CASCADE`), `financial_account_id BIGINT UNSIGNED NULL` (`FK -> financial_accounts.id ON DELETE SET NULL`)
- `linked_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE SET NULL`)
- `contribution_type ENUM('deposit','withdrawal','auto_rule','envelope_sweep') NOT NULL`, `amount DECIMAL(19,4) NOT NULL`, `contribution_date DATE NOT NULL`
- `notes VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, financial_goal_id, contribution_date DESC)`

#### 63. `goal_milestones`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_goal_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_goals.id ON DELETE CASCADE`)
- `title VARCHAR(120) NOT NULL`, `target_amount DECIMAL(19,4) NOT NULL`, `achieved_at TIMESTAMP NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, financial_goal_id)`

---

## PART 4 — PLANNING, COST CENTERS/VEHICLES, DOCUMENTS, REPORTS, AUTOMATION, AI & PORTABILITY (26 TABLES)

### 4.1 Cash-Flow Planning & Isolated What-If Scenarios (`Module 12` — Phase 17)
*(Zero outbound write links from scenario tables to `journal_entries` or `transactions`.)*

#### 64. `financial_safety_rules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL UNIQUE` (`FK -> users.id ON DELETE CASCADE`)
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `minimum_cash_floor DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `emergency_runway_months DECIMAL(5,2) NOT NULL DEFAULT 3.00`, `alert_on_projected_shortfall BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`

#### 65. `financial_scenarios`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `description TEXT NULL`, `horizon_months SMALLINT UNSIGNED NOT NULL DEFAULT 12`
- `base_snapshot_date DATE NOT NULL`, `cached_projection_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, created_at DESC)`

#### 66. `scenario_adjustments`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_scenario_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_scenarios.id ON DELETE CASCADE`)
- `adjustment_type ENUM('income_delta','expense_delta','one_time_purchase','new_loan','extra_debt_payment','interest_rate_shock') NOT NULL`
- `label VARCHAR(150) NOT NULL`, `effective_date DATE NOT NULL`, `end_date DATE NULL`
- `amount DECIMAL(19,4) NOT NULL`, `parameters_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, financial_scenario_id, effective_date)`

---

### 4.2 Income Activities, Cost Centers & Vehicle Operations (`Module 13` — Phase 18)

#### 67. `income_activities`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `name VARCHAR(150) NOT NULL`, `activity_type ENUM('gig_work','ride_hailing','food_delivery','freelancing','rental','personal_project','other') NOT NULL`
- `currency_code CHAR(3) NOT NULL` (`FK -> currencies.code ON DELETE RESTRICT`), `linked_vehicle_id BIGINT UNSIGNED NULL`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active, activity_type)`

#### 68. `activity_summaries` *(Summary-First Gig Logging)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `income_activity_id BIGINT UNSIGNED NOT NULL` (`FK -> income_activities.id ON DELETE RESTRICT`)
- `period_granularity ENUM('shift','daily','weekly','monthly') NOT NULL DEFAULT 'daily'`, `period_start_date DATE NOT NULL`, `period_end_date DATE NOT NULL`
- `gross_earnings DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `platform_fees DECIMAL(19,4) NOT NULL DEFAULT 0.0000`, `tips_amount DECIMAL(19,4) NOT NULL DEFAULT 0.0000`
- `working_hours DECIMAL(8,2) NULL`, `trips_count INT UNSIGNED NULL`, `distance_km DECIMAL(10,2) NULL`
- `linked_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE SET NULL`), `notes VARCHAR(255) NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, income_activity_id, period_start_date DESC)`

#### 69. `vehicles`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `linked_asset_id BIGINT UNSIGNED NULL` (`FK -> assets.id ON DELETE SET NULL`), `name VARCHAR(150) NOT NULL`, `vehicle_type ENUM('motorcycle','car','tuk_tuk','van','bicycle','other') NOT NULL`
- `make_model VARCHAR(120) NULL`, `registration_number VARCHAR(40) NULL` *(PII-redacted)*, `manufacture_year SMALLINT UNSIGNED NULL`
- `current_odometer_km DECIMAL(12,2) NOT NULL DEFAULT 0.00`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active)`

#### 70. `odometer_logs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `vehicle_id BIGINT UNSIGNED NOT NULL` (`FK -> vehicles.id ON DELETE CASCADE`), `reading_date DATE NOT NULL`, `odometer_km DECIMAL(12,2) NOT NULL`, `notes VARCHAR(255) NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, vehicle_id, reading_date DESC)`

#### 71. `fuel_logs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `vehicle_id BIGINT UNSIGNED NOT NULL` (`FK -> vehicles.id ON DELETE CASCADE`), `linked_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE SET NULL`)
- `fill_date DATE NOT NULL`, `odometer_km DECIMAL(12,2) NULL`, `liters DECIMAL(10,3) NOT NULL`, `price_per_liter DECIMAL(19,4) NOT NULL`, `total_cost DECIMAL(19,4) NOT NULL`, `is_full_tank BOOLEAN NOT NULL DEFAULT TRUE`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, vehicle_id, fill_date DESC)`

#### 72. `vehicle_service_records`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `vehicle_id BIGINT UNSIGNED NOT NULL` (`FK -> vehicles.id ON DELETE CASCADE`), `linked_transaction_id BIGINT UNSIGNED NULL` (`FK -> transactions.id ON DELETE SET NULL`)
- `service_type ENUM('fuel','engine_oil','oil_filter','air_filter','fuel_filter','chain_sprockets','tyres','brake_pads','bearings','cables','routine_service','major_repair','insurance','licensing','accident_repair','other') NOT NULL`
- `service_date DATE NOT NULL`, `odometer_km DECIMAL(12,2) NULL`, `cost_amount DECIMAL(19,4) NOT NULL`
- `next_due_km DECIMAL(12,2) NULL`, `next_due_date DATE NULL`, `service_provider VARCHAR(150) NULL`, `notes TEXT NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, vehicle_id, service_date DESC)`, `INDEX(user_id, next_due_date)`

#### 73. `vehicle_component_rules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `vehicle_id BIGINT UNSIGNED NOT NULL` (`FK -> vehicles.id ON DELETE CASCADE`), `component_type VARCHAR(40) NOT NULL`
- `expected_lifespan_km DECIMAL(12,2) NULL`, `expected_lifespan_days SMALLINT UNSIGNED NULL`, `estimated_replacement_cost DECIMAL(19,4) NOT NULL`
- `last_replaced_km DECIMAL(12,2) NULL`, `last_replaced_date DATE NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(vehicle_id, component_type)`, `INDEX(user_id, vehicle_id)`

---

### 4.3 Private Documents Vault (`Module 15` — Phase 19)

#### 74. `financial_documents`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `title VARCHAR(200) NOT NULL`, `document_category ENUM('receipt','bank_statement','loan_agreement','lease_agreement','gold_pawn_ticket','insurance','tax_document','vehicle_service_invoice','warranty','other') NOT NULL`
- `storage_disk VARCHAR(32) NOT NULL DEFAULT 'private'`, `storage_path VARCHAR(512) NOT NULL` *(UUID path outside webroot)*
- `original_filename VARCHAR(255) NOT NULL`, `detected_mime_type VARCHAR(100) NOT NULL`, `file_size_bytes BIGINT UNSIGNED NOT NULL`, `sha256_checksum CHAR(64) NOT NULL`
- `document_date DATE NULL`, `expires_at DATE NULL`, `notes TEXT NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`, `deleted_at TIMESTAMP NULL`
- **Indexes:** `INDEX(user_id, expires_at)`, `INDEX(user_id, document_category)`, `INDEX(user_id, sha256_checksum)`

#### 75. `document_attachments` *(Polymorphic Link Table)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `financial_document_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_documents.id ON DELETE CASCADE`)
- `attachable_type VARCHAR(64) NOT NULL`, `attachable_id BIGINT UNSIGNED NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `UNIQUE(user_id, financial_document_id, attachable_type, attachable_id)`, `INDEX(user_id, attachable_type, attachable_id)`

#### 76. `document_access_logs` *(Append-Only Security Audit)*
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE RESTRICT`)
- `financial_document_id BIGINT UNSIGNED NOT NULL` (`FK -> financial_documents.id ON DELETE CASCADE`)
- `action ENUM('preview','download','delete') NOT NULL`, `ip_hash CHAR(64) NOT NULL`, `user_agent VARCHAR(512) NULL`, `accessed_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, financial_document_id, accessed_at DESC)`

---

### 4.4 Reports & Analytics (`Module 14` — Phase 20)

#### 77. `saved_report_configs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `report_type VARCHAR(64) NOT NULL`, `filters_json JSON NOT NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, report_type)`

#### 78. `report_export_jobs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `report_type VARCHAR(64) NOT NULL`, `export_format ENUM('csv','pdf') NOT NULL`, `parameters_json JSON NOT NULL`
- `status ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued'`, `storage_path VARCHAR(512) NULL`, `error_message VARCHAR(255) NULL`
- `expires_at TIMESTAMP NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, created_at DESC)`

---

### 4.5 Notifications & Deterministic Automation (`Module 16.1 & System E` — Phase 21)

#### 79. `notification_preferences`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `event_channel VARCHAR(64) NOT NULL`, `in_app_enabled BOOLEAN NOT NULL DEFAULT TRUE`, `email_enabled BOOLEAN NOT NULL DEFAULT FALSE`, `quiet_hours_json JSON NULL`
- `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `UNIQUE(user_id, event_channel)`

#### 80. `financial_alerts`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `alert_type VARCHAR(64) NOT NULL`, `severity ENUM('info','warning','critical') NOT NULL DEFAULT 'info'`
- `title VARCHAR(180) NOT NULL`, `message TEXT NOT NULL`, `action_url VARCHAR(255) NULL`, `context_json JSON NULL`
- `is_read BOOLEAN NOT NULL DEFAULT FALSE`, `read_at TIMESTAMP NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, is_read, created_at DESC)`

#### 81. `automation_rules`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `name VARCHAR(150) NOT NULL`, `trigger_event VARCHAR(64) NOT NULL`, `conditions_json JSON NOT NULL`, `actions_json JSON NOT NULL`
- `priority SMALLINT UNSIGNED NOT NULL DEFAULT 100`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, is_active, trigger_event, priority)`

#### 82. `automation_execution_logs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `automation_rule_id BIGINT UNSIGNED NOT NULL` (`FK -> automation_rules.id ON DELETE CASCADE`)
- `target_type VARCHAR(64) NOT NULL`, `target_id BIGINT UNSIGNED NOT NULL`, `outcome ENUM('matched','skipped','failed') NOT NULL`
- `details_json JSON NULL`, `executed_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, automation_rule_id, executed_at DESC)`

#### 83. `scheduled_report_subscriptions`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `saved_report_config_id BIGINT UNSIGNED NULL` (`FK -> saved_report_configs.id ON DELETE SET NULL`)
- `report_type VARCHAR(64) NOT NULL`, `cadence ENUM('weekly','monthly','quarterly') NOT NULL`, `delivery_channel ENUM('in_app','email') NOT NULL DEFAULT 'email'`
- `next_run_at TIMESTAMP NOT NULL`, `is_active BOOLEAN NOT NULL DEFAULT TRUE`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(is_active, next_run_at)`, `INDEX(user_id, is_active)`

---

### 4.6 Guardrailed AI & Financial Intelligence (`Module 16.2` — Phase 22)

#### 84. `financial_insights`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `insight_type VARCHAR(64) NOT NULL`, `period_start DATE NULL`, `period_end DATE NULL`
- `title VARCHAR(180) NOT NULL`, `summary TEXT NOT NULL`, `supporting_metrics_json JSON NOT NULL` *(Verified PHP decimal DTOs)*
- `is_dismissed BOOLEAN NOT NULL DEFAULT FALSE`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, is_dismissed, created_at DESC)`

#### 85. `ai_conversations`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `title VARCHAR(180) NOT NULL`, `context_scope VARCHAR(64) NOT NULL DEFAULT 'general'`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, updated_at DESC)`

#### 86. `ai_messages`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `ai_conversation_id BIGINT UNSIGNED NOT NULL` (`FK -> ai_conversations.id ON DELETE CASCADE`)
- `role ENUM('user','assistant','system') NOT NULL`, `content TEXT NOT NULL`, `redacted_context_json JSON NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(ai_conversation_id, created_at)`, `INDEX(user_id, created_at DESC)`

#### 87. `ai_usage_logs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `provider VARCHAR(64) NOT NULL`, `model_name VARCHAR(80) NOT NULL`, `prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0`, `completion_tokens INT UNSIGNED NOT NULL DEFAULT 0`
- `latency_ms INT UNSIGNED NOT NULL DEFAULT 0`, `status ENUM('success','rate_limited','error') NOT NULL`, `created_at TIMESTAMP NOT NULL`
- **Indexes:** `INDEX(user_id, created_at DESC)`

---

### 4.7 Data Portability & Migration (`System B` — Phase 23)

#### 88. `portability_exports`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `export_format ENUM('json_zip','csv_zip') NOT NULL DEFAULT 'json_zip'`, `include_documents BOOLEAN NOT NULL DEFAULT TRUE`
- `status ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued'`, `storage_path VARCHAR(512) NULL`, `sha256_checksum CHAR(64) NULL`
- `expires_at TIMESTAMP NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, created_at DESC)`

#### 89. `migration_jobs`
- `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `user_id BIGINT UNSIGNED NOT NULL` (`FK -> users.id ON DELETE CASCADE`)
- `source_format VARCHAR(64) NOT NULL`, `storage_path VARCHAR(512) NOT NULL`, `status ENUM('uploaded','validated','processing','completed','failed','rolled_back') NOT NULL DEFAULT 'uploaded'`
- `summary_json JSON NULL`, `error_report_json JSON NULL`, `created_at TIMESTAMP`, `updated_at TIMESTAMP`
- **Indexes:** `INDEX(user_id, created_at DESC)`

---

## COMPLETE TABLE-OF-TABLES SUMMARY (89 TABLES)

| Part | Implementation Phases | Modules / Systems | Table Count | Table Numbers |
| :---: | :--- | :--- | :---: | :---: |
| **Part 1** | Phases 05, 06, 07 | Reference, Identity (`M01`), Ledger (`Sys A/C`), Accounts (`M02`) | **19** | `#01` – `#19` |
| **Part 2** | Phases 08–12 | Categories (`M04`), Transactions (`M03`), Income (`M05`), Expenses (`M06`), Budgets (`M07`) | **25** | `#20` – `#44` |
| **Part 3** | Phases 13–16 | Liabilities & Gold Pawn (`M08`), Assets & Net Worth (`M09`), Calendar (`M10`), Goals (`M11`) | **19** | `#45` – `#63` |
| **Part 4** | Phases 17–23 | Planning (`M12`), Activities/Vehicles (`M13`), Documents (`M15`), Reports (`M14`), Automation (`M16.1`), AI (`M16.2`), Portability (`Sys B`) | **26** | `#64` – `#89` |
| **Total** | **Phases 05–23** | **All 16 Product Modules + All Cross-Cutting Persistence** | **89** | **`#01` – `#89`** |
