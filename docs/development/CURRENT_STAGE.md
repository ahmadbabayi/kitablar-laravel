# Current stage — 01 Setup

**State:** Laravel base installation confirmed by the owner; read-only inventory not yet run in the development environment.

**Confirmed:** The local welcome page opened in `~/projects/kitablar-laravel` after installing Laravel 12.74.0 on PHP 8.2.36. `composer.lock` and `vendor/autoload.php` exist. Composer completed despite a Packagist timeout and cache fallback. Node.js and npm were absent at the previous check; recheck rather than assume.

**Expected, not yet verified:** Legacy root `~/projects/kitablar-new`, dump `data/backup/mybackup.sql`, asset tree `data/books/`, and any unique assets in either project. Do not carry a historical row count or inventory result forward as current evidence.

**Owner-led Git review:** The owner initialized a local repository on `master`; the reported status showed no commits or staged files. The owner verified that `.env`, `database/database.sqlite`, `old.sqlite`, SQL dumps and private book assets are ignored for the tested paths. The new project's `/data/` exclusion remains undecided. Git review is outside Prompt 01A.

**Authorized so far:** Prepare this documentation and the English prompts. No prompt execution has been authorized by publishing these docs.

**Next candidate:** [Prompt 01A — read-only baseline](stages/01-setup.md#prompt-01a--read-only-baseline). Run it in the real development environment after owner approval. Return the report before 01B or any change. Do not run migrations, seeders, imports, asset copies, commits or deployments as part of 01A.
