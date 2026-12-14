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

## Front-end asset deployment

Run `npm ci` and `npm run build` before deploying changes to JavaScript, CSS, or
Blade controls. Deploy `public/build/manifest.json` and its matching hashed
assets together, or build them during deployment; otherwise updated markup can
be served with stale JavaScript.

## Sign-in

Users sign in directly to Letter with their Syazna email and password. Letter
requires an active user and active organization membership; signing out ends
only the Letter session.

## Workspace and access

The authenticated workspace uses separate pages for Dashboard, Templates,
Create a letter, Generated letters, Members, Departments, Roles & permissions,
Activity log, Organizations, My account, Help, and Super-Admin-only
Maintenance. The sidebar groups these pages under MAIN, ADMINISTRATION,
SYAZNA, and SYSTEM. Global super administrators can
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

Template authors can add member data fields for employee number, job title,
department, probation end date, join date, gender, marital status, the legacy
home address, three separate address lines, last working date, phone number,
and identification number. The letter form shows only fields used as
placeholders, loads their saved values from the selected recipient, and keeps
those values read-only. Address-line fields may be blank; date fields use date
inputs and phone numbers use telephone inputs.

The Letter member editor keeps the shared legacy `home_address` visible but
read-only and edits `address_line_1`, `address_line_2`, and `address_line_3`.
These new columns belong to the shared Core membership schema and must be
migrated there before deploying Letter code that reads or writes them. The old
column is not removed or overwritten, so other Syazna systems can continue
using it during migration.

## System maintenance

After signing in with an active organization context, a Super Admin can open
Maintenance from the SYSTEM navigation group. Categories, letter types,
maintenance mode, and their audit history are scoped to the selected
organization. A new install starts with empty organization catalogs. Create
categories first, then add and activate letter types before creating templates.
Category lists are sorted by name, and letter-type lists are sorted
alphabetically. Identifiers are generated from display names and remain fixed
after creation. Unused letter types can be permanently deleted; categories
can be deleted when no templates use them, and deletion also removes their
letter types. Deactivation preserves existing template and generated-letter
references. Super Admins can use the same identifier in different
organizations without sharing the catalog entries. Maintenance changes are
audited with the organization, actor, record, action, and timestamp.
Organization administrators cannot access this area or its endpoints.

The same page can enable maintenance mode for the selected organization. Users
can still sign in, but non-Super-Admins in that organization are shown a
maintenance notice until a Super Admin disables the mode. Other organizations
remain available. Super Admins retain access to the workspace and the
Maintenance page. The mode is off by default until a Super Admin enables it.

Generated-letter tracking uses the existing `generated_letters`,
`letter_template_versions`, and `letter_templates` records. The list is scoped
to the active organization and omits recipient snapshots and field values.
Available rendered files are downloaded through the private Letter storage
disk.

Templates and generated letters can be assigned organization-wide or to an
active subsidiary. Template, letter-creation, and generated-letter lists
include a scope filter and show the selected scope. The scope selected when a
letter is generated is stored on the generated letter independently of the
template's scope.

Follow the staged checklist in [the Laravel implementation plan](../plan-laravel.md).
