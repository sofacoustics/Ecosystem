# SONICOM Ecosystem

Web platform for publishing acoustic databases (SOFA, HRTFs, SRIRs, etc.) and tools, with DOIs assigned via the RADAR (datathek) API.

- Code: https://github.com/sofacoustics/Ecosystem
- Issues: https://github.com/sofacoustics/Ecosystem/issues — reference issue URLs in commit messages when fixing a ticket.
- Feature history / metadata status: `history.txt` (outdated currently)

## Repository layout

- `laravel/` — the web app (Laravel 12, Livewire 3, Reverb, Sanctum, spatie/laravel-permission, spatie/laravel-data, Tailwind + Vite).
- `octave/` — scripts to build a custom Octave 10.2 (with GL2PS + PNG support) used by the services; see `octave/README.md`.
- `git-hooks/` — post-checkout/post-merge automation for the servers (see Deployment).
- `scripts/` — server helper scripts.

## Domain model

- **Database** → has **Datasetdefs** (dataset definitions: which datafiles a dataset contains, each with a **Datafiletype**) → has **Datasets** → each with **Datafiles**.
- **Tool** — standalone software/model/text resource, also publishable with a DOI.
- **Metadata** (Creator, Publisher, Rightsholder, Keyword, SubjectArea, RelatedIdentifier) is attached to Databases and Tools via polymorphic one-to-many relations.
- **Widgets** display a datafile (image, audio, SOFA properties, STL viewer, CSV table…); **Services** process a datafile (e.g. Octave scripts that generate figures). Which widgets/services apply is defined per Datafiletype.
- Service scripts live in `laravel/storage/app/services/<id>/` (e.g. `1/HRTFGeneral.m`) and are run by the queued job `app/Jobs/Service.php` as external processes.
- RADAR integration: `app/Services/*RadarBridge.php` (mapping to RADAR datasets/folders/files), `app/Jobs/DatabasePublishToRadar.php`, `app/Jobs/DatabasePollForPublicationDate.php`, `app/Livewire/*RadarActions.php`. Config in `config/services.php` (`radar` key).

## Seeders

- `database/seeders/Static/` — reference data needed in production (Datafiletypes, Widgets, Services, DatafiletypeWidget, Metadataschema, Roles/Permissions, MenuItems). Run via `StaticSeeder`.
- `database/seeders/Test/` — fake data for development only. Never run against the live database.
- Adding a new widget or service usually requires updating `ServiceSeeder`, `WidgetSeeder` and `DatafiletypeWidgetSeeder` consistently.
- Static seeders are re-run automatically on deployment, so they must be idempotent (update-or-create, no duplicates).

## Development & testing workflow

- There is no local runtime. Changes are copied to a **dev server** and tested there in the browser. Claude cannot run the app, so state clearly what was changed and what should be tested manually.
- The user copies the modified (uncommitted) files to the dev server and tests them there. Only if the fix works, the user commits manually. So code on the dev server may be ahead of git: don't assume uncommitted changes are not deployed. Copied files do not trigger the deploy hook, so queue workers (`php artisan queue:restart` / `supervisorctl restart all`) and caches (`php artisan optimize`) may need a manual restart/rebuild — mention this when relevant.
- The dev server is connected to a **RADAR test endpoint**; the live server to production RADAR. DOI assignment/publishing on production cannot be undone.
- `laravel/tests/` contains only the default Breeze tests; there is no meaningful automated test suite.
- Main branch: `dev`.

## Deployment

`git-hooks/laravel-automation.sh` runs on checkout/merge on the servers and automatically:
- runs `composer install`, `npm ci && npm run build`
- runs `php artisan migrate --force` if migrations changed
- runs `db:seed --class StaticSeeder` if static seeders changed
- always clears and rebuilds the Laravel caches (`optimize:clear` + `optimize`: config, events, routes, views), since package updates (`composer.lock`) and the generated `config/version.php` also affect them
- restarts queues via `supervisorctl`

Consequences: migrations must be safe to run on live data (no destructive changes without explicit agreement), and code must not call `env()` outside `config/` (config is always cached).

## Rules

- **Always plan first.** Before changing any code or deploying the project (pushing, merging, or anything that triggers the deployment hooks), present a plan and wait for the user's approval. The plan should cover the files to be changed, the approach, the risks (migrations, seeders, config, RADAR), and what to test manually on the dev server. Do not start editing or deploying until the plan is approved.
- **Never run `git commit`** (or push, merge, amend, rebase). The user commits manually after testing on the dev server. Suggest a commit message if useful.
- **Never read, print, modify or commit `.env*` files** (`.env`, `.env.dev`, `.env.live`, backups). They contain credentials. Only `.env.example` may be edited.
- Do not run `migrate:fresh`, `migrate:reset`, `db:wipe` or test seeders unless explicitly asked.
- Do not call the RADAR API or trigger DOI actions.
- Dataset names and dataset definition names must be unique within a database. Dataset names, dataset definition names, datafile names and database titles must not contain `/:"*?<>|\&` or control characters (they are used as file/folder names in downloads and RADAR uploads); `[]` are allowed. These characters are removed (with a warning to the user), not rejected. The rule is defined once in `App\Support\SafeName` (also used by the bulk upload JavaScript) — use it for any new name field.
- Metadata fields follow the RADAR schema; check `history.txt` ("Metadata status") before adding or changing metadata.
- Production code runs on Linux; the development machine is Windows. Use forward slashes in paths and keep LF line endings in shell scripts.
