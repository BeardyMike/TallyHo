# TallyHo — In-House Live Polling, Q&A & Quiz Engine

**Stack:** PHP 8.2+ (MVC/MCP) · Vanilla JS · Microsoft SQL Server (`pdo_sqlsrv`)  
**Design:** Swiss Utility (`0px–4px` sharp radius, `1px` hairlines, `Inter` + `JetBrains Mono`)

## Directory Structure

```text
tallyho/
├── config/
│   ├── app.php             # Domain, base URL, session & security settings
│   └── database.php        # Least-privilege PDO SQL Server connection factory
├── sql/
│   ├── 01_schema_and_tables.sql       # Schemas (core, live, audit) & tables
│   └── 02_security_users_and_roles.sql # SQL Server logins, users, roles & grants
├── src/
│   ├── Support/            # Env loader, Security (CSRF, escaping, profanity filter)
│   ├── Models/             # Parameterized PDO models (Session, Question, Response, Qa)
│   ├── Controllers/        # Home, Host, Stage, Participant, Api
│   └── Views/              # Clean HTML/PHP templates (zero business logic)
├── public/
│   ├── index.php           # Front controller, router, security headers
│   ├── .htaccess           # URL rewrite & dotfile protection
│   └── assets/             # CSS (tallyho.css) & JS (tallyho-live.js)
├── .env.example
└── README.md
```

## Setup Instructions

1. **Provision SQL Server Database & Users:**
   - Run `sql/01_schema_and_tables.sql` as a SQL Server `sysadmin` / `db_owner` to create `TallyHoDB` with `core`, `live`, and `audit` schemas.
   - Update the passwords in `sql/02_security_users_and_roles.sql` and execute it to create the three least-privilege accounts:
     - `tallyho_reader` — `SELECT` only on `core` and `live` (used by Stage/Projector & read endpoints).
     - `tallyho_participant` — `SELECT` on `core`/`live`, `INSERT` on `live.responses` & `live.qa_items`, `UPDATE` on `live.qa_items` upvotes & `live.participants` score.
     - `tallyho_host` — Full read/write on `core` and `live`, `INSERT` on `audit.moderation_logs` (no `DROP`/`ALTER` DDL).

2. **Configure PHP & Environment:**
   - Ensure PHP 8.2+ with `pdo_sqlsrv` and `sqlsrv` extensions enabled.
   - Copy `.env.example` to `.env` and fill in your SQL Server host, database, passwords, and `APP_SECRET`.
   - Point your web server (Apache/Nginx/IIS) document root to `public/`.

3. **Security Notes:**
   - All SQL queries use prepared PDO statements (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
   - All state-changing API requests require a valid CSRF token (`X-CSRF-Token`).
   - Host routes are protected by session authentication + `HOST_ADMIN_PASSCODE` (swap `HostController::requireHostAuth()` for your corporate SSO/LDAP header when deploying).
   - Output is escaped via `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8).
