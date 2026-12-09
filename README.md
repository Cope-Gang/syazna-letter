# Syazna Letter

Standalone Laravel application for the Syazna Letter module. It uses its own
application session and authenticates against active Syazna users and
organization memberships in the shared core database. It must not read or
share E-Leave session cookies.

The application requires PHP 8.3 or newer. Composer dependency resolution
targets PHP 8.4, which is supported for hosting and deployment.

## Local setup

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8765
```

The local default database is SQLite so the application can boot before the
Letter MySQL database is provisioned. Letter domain models and migrations must
use the dedicated `letter` connection. Set `LETTER_DB_*` in the local `.env`
when that database is ready; never commit credentials.
Local development uses the SQLite `letter` connection. For a provisioned
MySQL database, set `LETTER_DB_CONNECTION=mysql` and configure the `LETTER_DB_*`
credentials.

The `letter-private` disk stores documents outside `public/`. Do not expose it
through a public storage link. Set `SESSION_SECURE_COOKIE=true` in HTTPS
deployments; the example keeps it disabled for local HTTP development.

Run tests with:

```powershell
php artisan test
```

## Sign-in

Users sign in directly to Letter with their Syazna email and password. Letter
requires an active user and active organization membership; signing out ends
only the Letter session.

## Workspace and access

The authenticated workspace uses separate pages for Dashboard, Templates,
Create a letter, Generated letters, Members, Departments, Roles & permissions,
Activity log, Organizations, My account, and Help. The sidebar groups these
pages under MAIN, ADMINISTRATION, and SYAZNA. Global super administrators can
select any active organization from the workspace picker; other users see their
active organization as a badge.

Letter reads users, organizations, memberships, departments, subsidiaries, and
organization details from the shared Core database. It does not create local
user accounts, memberships, or role records. Navigation and route authorization
use the shared membership role: administrators and HR can manage templates,
departments, and generated-letter tracking; all active members can view
templates, generate letters, and access their own account. When generating a
letter, users select an active organization member as the recipient. Only
global super administrators can manage organizations, change organization
names/industries, or switch the managed organization.

Generated-letter tracking uses the existing `generated_letters`,
`letter_template_versions`, and `letter_templates` records. The list is scoped
to the active organization and omits recipient snapshots and field values.
Available rendered files are downloaded through the private Letter storage
disk.

Follow the staged checklist in [the Laravel implementation plan](../plan-laravel.md).
