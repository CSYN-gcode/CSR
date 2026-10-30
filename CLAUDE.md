# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

CSR (Customer Specific Requirements) document tracking system for Pricon Microelectronics, built on the in-house Laravel 8 template (README is the stock Laravel README). It runs as a sub-app under the **RapidX** portal on a shared server and does not have its own login; RapidX handles authentication.

## Tech stack and constraints (from `.github/copilot-instructions.md`)

- Laravel 8, **PHP 7.4 compatible**: no PHP 8 syntax (match, nullsafe `?->`, named args, constructor promotion).
- MySQL. Legacy Composer v1 environment: **do not add Composer or npm packages** unless asked. Use native Laravel 8 or plain JS.
- The repo lives on the shared server `\\192.168.3.188\RapidX Systems\CSR` and is served under the RapidX web root. `docker/` and `sail` are template leftovers.
- Frontend: jQuery + Bootstrap 5 + Select2 (`bootstrap-5` theme) + DataTables (yajra server side). No ES modules and nothing that needs a build step.
- Select2: feed options as `{ id, text }` JSON, not concatenated `<option>` strings. Normalize preselected values with `Array.isArray(v) ? v : [v]`. Call `.select2('destroy').empty()` before re-initializing.
- AJAX endpoints return JSON. Wrap multi-table writes in transactions. Eager-load relationships with `with()`.

## Commands

- `composer install`, then `php artisan serve` for local dev. In production the app is served from the RapidX web root, so asset URLs include `public/` (e.g. `asset('public/js/main/...')`).
- `php artisan migrate` runs the migrations in `database/migrations/`. The `old/` subfolder is legacy and is not part of the current schema.
- `php artisan test` or `vendor/bin/phpunit`. Run one test with `php artisan test --filter=TestName`. Only the example tests exist.
- `npm run dev` (Laravel Mix) exists, but the app JS is **not** compiled. Edit `public/js/main/*.js` directly.
- The database name is `DB_DATABASE` in `.env` (connection `mysql`).

## Rules

- **Database safety:** never concatenate user input into SQL. Use Eloquent or the query builder with bindings, including `whereRaw('x = ?', [$v])`. Ask before running any migration or query that drops, truncates or alters tables, and never run destructive queries.
- **Don't touch:** `.env`, `vendor/`.
- **Style:** PSR-12 for PHP, but match the surrounding code.
- **Git:** never commit or push unless asked. Never push to `main` and never force-push.

## Architecture

**Auth/session bridge.** RapidX sets native PHP `$_SESSION` keys (`rapidx_user_id`, `rapidx_user_level_id`, `rapidx_user_accesses`).
- `AppServiceProvider::boot()` calls `session_start()`, looks up the local `users` row by `rapidx_user_id`, and stores it as Laravel `session('global_user')`. It also shares it with views as `$globalUser`.
- Layouts in `resources/views/layouts/*_layout.blade.php` check the RapidX session and module access (module_id 16). Unauthorized users are redirected to `../RapidX/`.
- Role checks use `users.position`: 0 = Admin, 1 = QC Inspector, 2 = QC Supervisor (reviewer), 3 = Section Head (approver), 4 = QAS Validator.

**DB connections** (`config/database.php`): `mysql` is the app's own DB. `rapidx` is the RapidX portal DB, used in `UserController::getRapidxUsers` to choose which portal users to register locally. `mysql_rapid` and `wbs_*` are template leftovers that only `app/Models/old/` uses.

**Page pattern.** Each page has a closure route in `routes/web.php` that returns a Blade view, plus one controller of AJAX endpoints (snake_case route names such as `view_csr_document` and `add_csr_document`). Each page also has a jQuery file in `public/js/main/`.
- Every page JS file is loaded globally from `resources/views/shared/js_links/js_links.blade.php`, with a `?YmdHis` cache-buster. A new page script must be registered there.
- DataTables endpoints build the action-button and status-badge HTML **on the server**, in `addColumn(...)` plus `rawColumns`. The JS binds to button classes such as `.btnEdit`, `.btnView`, `.btnFinalSubmit`, `.btnFinalSubmitReview`, `.btnDisable` and `.btnEnable`.

**CSR status flow** (`csr_documents.status`, logic in `CsrDocumentController::viewCsrDocumentInfo`). Which buttons appear depends on both the status and the user's position:
- 1 Pending (preparer edits, then final-submits) → 2 For Review (reviewer, position 0/2, fills in evidence, then final-submits the review) → 4 For Approval (approver, position 0/3) → 6 Done, or 5 Disapproved (returns to editable).
- 3 Cancelled/disabled can be re-enabled. `updateCsrDocumentStatus` simply sets `new_status` from the request.
- `addCsrDocumentInfo` handles several form parts, selected by the request's `process` param (e.g. `qas_dcc`). On the JS side, `$csrParts` at the top of `CsrDocuments.js` maps each part to its form and UI elements.

**Files.** Uploads go through `uploadFile()` to `storage/app/public/file_attachments`, using sanitized timestamped names. Metadata is stored in `csr_attachments` (the CSR's PDF/Excel) and `csr_evidence_files` (reviewer evidence: PDF, Excel, images). Re-uploading a file deletes the previous file and its row. Downloads go through `download_file/{id}/{type}` and `download_evidence_file/{id}/{type}`.

**Soft deletes** are handled manually with `whereNull('deleted_at')`, not the `SoftDeletes` trait.

## Legacy cruft

These are leftovers from the template or the earlier PTHS app and are not active: `app/Http/Controllers/old/`, `app/Models/old/`, `public/js/main/backup/`, `Defects.js`, `Situations.js`, `PastTroubleHistory.js`, `*_old*` views, the commented-out routes, and `GetDmrpqcDetailsTrait`. Don't extend them.

## Testing
- PHP and MySQL are NOT available in this environment. Do not try to run
  PHP, tests, syntax checks, or database commands.
- I test manually on my own server.
- Instead, carefully re-read your code before finishing: check syntax
  (brackets, semicolons, quotes), variable names, and that every function
  or file you reference actually exists.
- Clearly list which files you changed and what I should test.
- Never claim something works. Say "untested".