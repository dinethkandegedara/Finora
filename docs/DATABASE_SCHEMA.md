# FINORA — AUTHORITATIVE MYSQL 8.0 DATABASE SCHEMA BLUEPRINT

**Last Updated:** 2026-12-10  
**Current Coverage:** Part 1 (19 Tables — `FIN-P02-S04`), Part 2 (25 Tables — `FIN-P02-S05`) — Total `44` Tables  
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
