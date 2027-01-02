Task: Sync the final verified HealthSync workspace, run a quick pre-package sanity check, and build a clean, cross-platform `.zip` archive ready for Google Drive submission.

Paths & Rules:
- Workspace root: current HealthSync project directory
- Live XAMPP folder to cross-check against: D:\Xampp_370\htdocs\healthsync
- Output archive path: save `HealthSync_CSE370_Submission.zip` ONE level outside the project folder (or on the Desktop / parent directory) so the zip does NOT end up nested inside the project tree or archived inside itself.
- Use Python's `zipfile` module (`ZIP_DEFLATED`) with POSIX forward-slash (`/`) internal paths so the archive extracts cleanly on Windows, macOS, and Linux. Do NOT use PowerShell Compress-Archive.
- Do NOT modify any PHP logic, SQL DDL/seed rows, or `Site/frontend/` source files.

Step 1 — Pre-Package Sync & Integrity Check
1. Verify workspace `healthsync/` matches `D:\Xampp_370\htdocs\healthsync` cleanly (exact 16 runtime files: `index.html`, `README.md`, `css/style.css`, `fonts/Inter-var.woff2`, `js/api.js`, `js/app.js`, `js/ux.js`, and 9 files in `api/*.php`).
   - Confirm `healthsync/js/data.js` and `healthsync/tools/` do NOT exist.
   - Confirm `healthsync/api/users.php` contains `delete_history` and `healthsync/index.html` uses `?v=12`.
2. Run `php -l` on all 9 files in `healthsync/api/*.php` and verify 0 errors.
3. Verify `Site/DB/` contains exactly the 3 clean artifacts (`HealthSync_db_1.sql`, `EER_HealthSync.drawio.xml`, `healthSync_Schema.xml`) and no placeholder stubs (`description`, `HealthSync_readme.md`, `scraper/`).
4. Verify root `README.md` is updated (no stale `frontend/` / `DB/` root-level path instructions, no student IDs/names if intentionally anonymized to Member G, S, I).

Step 2 — Build Clean Archive (`HealthSync_CSE370_Submission.zip`)
Create a zip archive with top-level folder `HealthSync/` containing ONLY:
- `HealthSync/README.md`
- `HealthSync/LICENSE` (if present in workspace)
- `HealthSync/healthsync/` (all 16 verified files)
- `HealthSync/Site/DB/HealthSync_db_1.sql`
- `HealthSync/Site/DB/EER_HealthSync.drawio.xml`
- `HealthSync/Site/DB/healthSync_Schema.xml`
- `HealthSync/Site/frontend/` (static preview files) and `HealthSync/wrangler.jsonc` (if present)

Strictly EXCLUDE from the archive:
- `.git/`, `.github/`, `.vscode/`, `.idea/`, `node_modules/`, `__pycache__/`, `.venv/`
- Any `.zip`, `.rar`, `.7z`, `.log`, `.tmp`, `.bak`, `.DS_Store`, `Thumbs.db`, `desktop.ini`
- Any temporary test scripts, screenshots, or PDFs not explicitly part of the codebase

Step 3 — Post-Zip Verification & Summary
1. Open the generated `HealthSync_CSE370_Submission.zip` with Python `zipfile.ZipFile.testzip()` to confirm CRC integrity (`None` = zero corrupt entries).
2. Print:
   - Exact output path and file size (KB/MB)
   - Total file count and complete sorted internal path listing
   - SHA-256 checksum of the zip
   - Confirmation that `healthsync/` inside the zip has all 16 verified files, `Site/DB/` has all 3 verified DB/diagram files, and zero forbidden/junk files were included.
