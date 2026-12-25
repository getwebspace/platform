# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

WebSpace Platform (WSE) — a multi-tenant CMS/shop engine: pages, publications,
a product catalog with orders, dynamic forms, a guestbook, a file store with
image conversion, and a plugin/theme system. PHP 8.3+, Slim 4, Eloquent
(via `illuminate/database`) outside Laravel, Twig 3. Ships as a single Docker
image (nginx + php-fpm + cron via runit).

`plugin/` and `theme/*` (except `theme/default`) are **not part of this git
repo** — they're gitignored and maintained in separate projects, copied in
locally. `git grep`/`git log` over them will find nothing; check the working
tree directly if you need to know what's actually installed.

## Commands

All commands run inside the dev container (`make up` first, or point at
whatever's already running):

```bash
make up              # docker-compose up + composer install + phinx migrate
make run-test         # ./vendor/bin/phpunit --configuration phpunit.xml
make run-stan         # ./vendor/bin/phpstan analyse (level 5, known findings in phpstan-baseline.neon)
make run-lint         # ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php
make run-e2e         # Playwright UI tests of the admin panel (tests/e2e, needs the dev container up)
make migrate-up       # phinx migrate
make migrate-down     # phinx rollback
make migrate-create   # phinx create (new empty migration)
make migrate-status   # phinx status
```

Single test / single file, from inside the container (or via
`docker-compose exec platform ...`):

```bash
vendor/bin/phpunit --configuration phpunit.xml --filter testMethodName
vendor/bin/phpunit --configuration phpunit.xml tests/Domain/Service/User/UserServiceTest.php
```

`./phpunit`, `./phpcs`, `./phpstan`, `./phinx`, `./composer` at the repo root are thin
wrappers around the same commands via `docker-compose exec`, for running
from the host without `make`.

Building the image directly (no compose), e.g. for CI-equivalent testing:

```bash
docker build -f docker/Dockerfile -t platform:local .
```

The image needs `nginx`+`php-fpm` actually running to serve `/api/*` and
other HTTP-level behavior — start it via its normal entrypoint (`CMD
["/bin/docker-entrypoint.sh"]`), not `--entrypoint sh`, when a test depends
on real HTTP. `tests/API/*Test.php` do exactly this (Guzzle against
`http://127.0.0.1:80`), and `TestCase::setUp()` re-migrates the SQLite
database fresh before every test.

The full suite needs the environment CI has, otherwise ~30 tests fail for no
reason in the code: `TEST=1`, `DEBUG=1`, `TZ=UTC`, and in `var/` (writable)
the key files, `cache/`, `log/`, `upload/`, `xml/` and an empty `.lock`
(without it the panel counts as not installed and redirects to
`/cup/system`). This matters when you mount your own `var/` over the image's.
Three tests in `CupRoutesTest`/`CupToolsTest` read the application log, so
without `DEBUG` they fail on lines other tests left there.

## Bootstrap flow

`public/index.php` → `src/bootstrap.php`: builds a PHP-DI container from
`src/settings.php` (env-driven config) → `src/dependencies.php` (service
factories — DB connection, cache stores, Twig `'view'`, etc.) →
`src/services.php`, includes `plugin/installed.php` (where plugins register
themselves against the `'plugin'` container entry), then builds the Slim
`App`. `src/middleware.php` and `src/routes.php` are loaded in
`public/index.php` after that. `config/vars.php` defines the path constants
used everywhere (`SRC_DIR`, `VAR_DIR`, `THEME_DIR`, `PLUGIN_DIR`, ...).

## Domain layer shape

Every domain concept (`User`, `CatalogProduct`, `Page`, ...) follows the same
three-part pattern — read one to understand the others:

- **Model** (`src/Domain/Models/*.php`) — Eloquent, UUID primary keys via
  `HasUuids`, custom `Casts\*` classes for enum-like columns (`Status`,
  etc.) and JSON columns. `$hidden` must be set explicitly per model — it is
  *not* inherited from anywhere, and several models historically didn't set
  it. Check before assuming a field is safe to serialize.
- **Service** (`src/Domain/Service/*/*Service.php`, extends
  `AbstractService`) — the *only* place business rules and queries live.
  Every one implements `create/read/update/delete`. `read()` takes a single
  associative array: some keys are strict-equality criteria, and (since this
  session) two more are handled uniformly by `AbstractService::buildQuery()`:
  - `search` — non-strict, case-insensitive substring match across the
    columns a service opts into via `protected static array $search_columns`.
    Case-insensitivity on non-ASCII text needs SQLite-specific handling — see
    Gotchas.
  - `with` — overrides which relations get eager-loaded (service default is
    `protected static array $eager`). **This is a PHP-internal knob, not a
    caller-facing filter** — anything that forwards raw HTTP query params
    into `read()` (`EntityAction` does) must strip `with` first, or a caller
    can force-serialize an arbitrary relation (this exact hole existed and
    was fixed — see `docs/notes/`).
  A scalar value for a unique-ish field (`uuid`, `title`, ...) routes `read()`
  to `firstWhere`-style single-result lookup and throws a `*NotFoundException`
  on a miss; wrapping it in an array (`['uuid' => [...]]`) instead does
  `whereIn` and returns a `Collection`. This distinction matters when writing
  a caller — don't pass a scalar when you want "give me a possibly-empty
  list".
- **Action** (`src/Application/Actions/**/*Action.php`, extends
  `AbstractAction`) — one per route, `protected function action()`. Three
  route trees mirror three audiences: `Actions/Cup/*` (admin panel, session
  auth), `Actions/Common/*` (public site), `Actions/Api/v1/*` (REST). Actions
  never touch models directly, only services.

`App\Domain\References\ApiEntity::MAP` is the single source of truth for
what `/api/v1/{entity}` and `/cup/api/v1/{entity}` resolve to — check there
before assuming an entity isn't API-accessible. `CUP_ONLY_MAP` entities
(currently just `parameter` — raw settings, including secrets) are reachable
only from `/cup/api/v1/*`, never the public API, regardless of any API key's
scopes.

## Auth

Two independent JWT-based systems, both signed with the same RS256 key pair
(`var/private.secret.key` / `var/public.secret.key`, generated on first
visit to `/cup/system` — **a fresh install has neither file until then**, so
registration/login can fail until an admin opens that page once):

- **User sessions** — short-lived access token (JWT, ~10 min) + long-lived
  opaque refresh token (`UserToken.unique`, a plain sha256, stored server-side)
  for `/auth/refresh-token`. `App\Domain\Traits\UseSecurity::encodeJWT()`
  takes an optional `$ttl`; passing `0` means "no `exp` claim at all" —
  used for tokens whose validity is checked by a DB row's status instead of
  a clock (API keys, see below).
- **API keys** (`App\Domain\Models\ApiKey` / `ApiKeyService`) — a key *is* a
  JWT (`sub: 'api-key'`, `uuid: <row uuid>`, no expiry), but nothing about
  its authority is trusted from the token itself: every request re-reads the
  `api_key` row by uuid and checks `status` + `scopes` fresh, so revoking or
  re-scoping a key takes effect on the very next request with no re-issue
  needed. `ApiKey::can($entity, 'read'|'write')` is the scope check;
  `is_full_access` bypasses it (but never reaches `CUP_ONLY_MAP`). Managed at
  `/cup/api-key`.

Password recovery and e-mail confirmation (`UserRecoveryAction`,
`UserConfirmationAction`, `UseConfirmation` trait) use the same
sign-a-JWT-instead-of-storing-a-code pattern, each bound to something that
changes when the flow completes (password hash, e-mail address) so the link
self-invalidates without a cleanup job.

**MCP for customers** (`/api/v1/mcp/shop`, `/api/v1/mcp/account`, OAuth under `/oauth/*`, off by default) has its own
tool registry and tokens that must never work as site sessions — see `docs/notes/2026-12-12-mcp-client-mode.md`.

## Scheduler and workers

- `bin/cron_worker.php` (cron, every minute) → `App\Application\Cron::pass()`. Jobs are registered on the
  `'scheduler'` container entry (`register($job, $cronLine, ?$key, $catchUp)`, or `addSchedule()` in a plugin);
  the line is validated by `dragonmantank/cron-expression` at registration (bad → logged, `false`), and the job
  object is made when it runs. Day of month and day of week are joined by OR, as in cron. State per job key is
  in the `schedule` table (`ScheduleService`): `last_run` guards against a second run in the same minute and
  drives `catch_up` (once after a downtime, never before the first run); `run_now` is set from `/cup/schedule`
  and picked up by the next pass. A job is guarded by `flock` on `var/cron-<md5 key>.lock`.
- Task workers (`bin/task_worker.php`): `AbstractTask::workerLock()` is a non-blocking `flock` on
  `var/<action>.worker.lock` (the PID-file methods are deprecated). A working task is stuck when its
  `heartbeat` (set on state change and in `setProgress()`) is older than 10 minutes. Lock files are created
  `0666`: cron (root) and php-fpm (www-data) both start workers. `flock` is not enforced between processes on
  a macOS bind mount, so the two-process tests skip there.
- Maintenance buttons of the panel's side bar (`cup/sidebar.twig`) queue tasks: `ClearCacheTask` (keeps the search
  index, which lives in `var/cache` too, and files younger than an hour), `ClearLogsTask`, `ClearTaskHistoryTask`
  (finished tasks only). They replace the ClearCache plugin.

## Twig / theming

Two independent tree roots feed the same Twig loader: `src/Template/`
(admin panel `cup/*`, shared `mixin/*` includes, error pages — always
available) and `theme/{name}/` (front-end site templates, selected by the
`common_theme` parameter, added to the loader per-request in
`HasRenderer::render()`). The engine's folder is searched **first**, so a
theme file named like one of `src/Template/` (`layout.twig`, `mixin/*`) is
never loaded — only the error pages can be replaced by a theme. In `DEBUG` a
PHP warning raised while a template renders becomes an error naming the
template and line, and an `{% extends %}` cycle is reported with its chain
(without `DEBUG` neither check runs). `App\Application\TwigExtension` is where all
custom Twig functions/filters live (`parameter()`, `page()`, `catalog_product()`,
`df`/date-format, etc.) — most of them are thin wrappers calling straight
into a domain service.

## Plugins

`plugin/{Name}/{Name}Plugin.php` extends `AbstractPlugin` (or one of the
more specific `src/Domain/Plugin/Abstract*Plugin.php` — OAuth, Payment,
Delivery, Language, Mail, Legacy), registered in `plugin/installed.php`.
Which base class it extends is what determines its kind, not a config flag.
Locale packs (Russian, Ukrainian) are shipped as `AbstractLanguagePlugin`
plugins, each with its own `Locale/*.php` files — a missing translation key
falls back to displaying the raw key string, never an error.

## Gotchas

- **Variants are products that share an address** (the product page lists
  them all and `?v=<external_id|uuid>` picks one, see `CatalogProduct::url()`;
  a theme's canonical link must be `canonical_url()`, without `?v=`); they must differ by `external_id` or `dimension`, the unique key
  is category + address + dimension + external_id. The panel's product form
  has a *Variants* tab that lists the siblings and "Add variant"
  (`/cup/catalog/product/add?variant_of=<uuid>`) opens a new product form
  prefilled from the source (address, title, category, prices; code, barcode
  and external ID left empty).
- **Reference `description` and `kind`** are in the REST API (`/api/v1/reference`)
  and in the MCP tools `reference_list`, `reference_create`, `reference_update`.

- **`price_self` in the public cart** is charged the client's own price, so
  it works only with `catalog_order_price_self = on` (off by default); the
  cart otherwise charges the catalog price.

- **Image and CPU.** Tagged images are built for `linux/amd64` and
  `linux/arm64` (native runners in parallel, then one multi-arch manifest;
  `.github/workflows/docker.yml`). An amd64 image run on an arm64 host is
  emulated, and the PHP JIT can hang a request there until
  `max_execution_time` — start such a container with `PHP_JIT=off`
  (`tracing` is the default; `function` and `off` are the others;
  `docker-compose.dev.yml` sets `off`). Read at start by
  `docker/rootfs/docker-entrypoint-init.d/10-php-jit.sh`.
- **SQLite is the default DB** (`sqlite://./var/database.sqlite`,
  `database-test.sqlite` under `TEST=1`) unless `DATABASE` env is set. Two
  consequences that have caused real bugs: its `lower()` only folds ASCII
  (`AbstractService` registers a `mb_lower` PDO function to work around
  this for `search`), and it allows exactly one writer — `PDO::ATTR_TIMEOUT`
  is set in `src/dependencies.php` and `phinx.php` specifically because
  concurrent writes otherwise fail outright with "database is locked"
  rather than queuing.
- **Phinx migrations using `change()` with `changeColumn` cannot be
  auto-reversed** — write explicit `up()`/`down()` for those, or `rollback`
  dies partway through and leaves the schema half-migrated.
- **Relation names can collide with Eloquent's own `Model` properties** —
  a model with an `attributes()` or `relations()` relation must be read via
  `getRelationValue('name')`, not `$this->attributes`/`$this->relations`,
  or you get the base class's internal array instead of the relation (and
  `->getResults()` "works" but always re-queries, silently defeating
  eager-loading).
- `docker buildx build --cache-to` requires a non-default builder driver
  (`docker/setup-buildx-action` in CI, or `docker buildx create` locally) —
  the plain `docker` driver fails the whole build rather than skipping the
  cache.
- Each request is a fresh PHP-FPM process/bootstrap — there is no
  request-to-request in-memory state to reason about (the `ArrayStore`
  cache included). If a change to the DB "isn't taking effect", the DB
  itself is almost always the answer, not caching.

## More detail

`docs/notes/` holds dated write-ups from past work sessions — narrower and
more detailed than this file (specific bugs found/fixed, before/after
numbers, verification steps). Check there for the history behind a
particular area before re-deriving it from scratch.
