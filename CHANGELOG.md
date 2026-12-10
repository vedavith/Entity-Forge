# Changelog

All notable changes to EntityForge are documented here.

---

## [v2.4.2] — 2026-12-10

### Fixed
- PHPStan 2.4.0 reported the circular-dependency check in `GenerateAllCommand::sortByDependencies()` as always false (`identical.alwaysFalse`), failing CI. This was a false positive: the recursive `$visit()` call reads the `'pending'` state through the by-reference `$visited` map. The map now declares its type (`array<string, 'pending'|'done'>`); static analysis passes on PHPStan 2.2–2.4. No runtime change.

---

## [v2.4.1] — 2026-12-03

### Fixed
- `ConfigValidator` rejects unknown `tenancy.strategy` values (allowed: `shared`, `database`) and unknown `tenancy.resolver` values (allowed: `header`, `subdomain`, `jwt`, `session`). Previously an unknown strategy failed late in `TenantConnectionResolver` or silently disabled tenant scoping in `BaseRepository`.
- `ConfigValidator` requires `tenancy.jwt_public_key` when the resolver is `jwt`.
- MySQL connections set `charset=utf8mb4` in the DSN (override with `database.charset`) instead of inheriting the server/client default.
- "DB Connection failed" exceptions keep the original `PDOException` as the previous exception.
- `generate:all` exits non-zero when any entity fails, and reports entity configs missing the `entity` key instead of raising an undefined-index warning.
- `config/saas.yaml` used the unsupported `shared_table` strategy; it now uses `shared`.

### Changed
- `TenantContext::getTenantId()` is declared to return `string`. It always threw instead of returning `null`, so callers are unaffected; the unreachable null checks in `Application`, `BaseRepository`, and `TenantConnectionResolver` are removed.
- The `App\` autoload mapping moved to `autoload-dev`. Projects using the generator map `App\` → `app/` in their own `composer.json`.

### Deprecated
- `TenantGuard` — `TenantContext::getTenantId()` throws the same exception when no tenant is set; use `TenantContext::hasTenantId()` to check without throwing.

### Upgrade notes
- Configs with an unknown `tenancy.strategy` (e.g. `shared_table`) or `tenancy.resolver` now fail at boot with a clear message.

---

## [v2.4.0] — 2026-12-03

### Security
- **Same-tenant foreign keys** — under the `shared` strategy, generated `belongsTo` foreign keys are `(tenant_id, <fk>) → <parent>(tenant_id, id)`, so a row can no longer reference another tenant's parent row.
- **Tenant ID length** — tenant IDs are limited to 1–64 characters (`TenantContext::ID_PATTERN`), and `TenantProvisioner::create()` rejects tenant database names over MySQL's 64-character limit before creating anything.

### Added
- **MySQL integration tests** (`tests/Integration/`) — 14 tests against a real MySQL server, each in a throwaway database: tenant-scoped repository CRUD, `FOUND_ROWS` update semantics, metadata JSON, transactions, generated schema constraints and indexes, migration run/rerun/rollback/dry-run, and provisioning a hyphenated tenant database. Skipped unless `EF_TEST_DB_HOST` is set.
- CI runs a `mysql:8.4` service for the integration tests.

### Changed
- Generated tables under the `shared` strategy get `UNIQUE INDEX uix_<table>_tenant_id_id (tenant_id, id)`, so tenant-scoped queries no longer do full table scans.
- `"timestamps": true` generates `created_at` / `updated_at` as `NOT NULL DEFAULT CURRENT_TIMESTAMP` (`updated_at` also `ON UPDATE CURRENT_TIMESTAMP`); previously they were always `NULL`.
- `generate --migration` and `generate:all --migration` skip writing a second create migration for a table that already has one, and report the skip. `EntityGenerator::generate()` now returns the existing migration path (`?string`) instead of `void`.
- `SchemaValidator` validates `hasMany` relations the same way as `belongsTo`.
- The `CRON CI` workflow is merged into `CI`, so each push runs the PHP 8.3 / 8.4 / 8.5 matrix once instead of twice.

### Upgrade notes
- Tables generated before v2.4.0 lack the `(tenant_id, id)` index. Before generating a child table that references one, run `ALTER TABLE <parent> ADD UNIQUE INDEX uix_<parent>_tenant_id_id (tenant_id, id);`.
- Tenant IDs longer than 64 characters are now rejected.

---

## [v2.3.0] — 2026-12-02

### Security
- **Tenant status is checked for every strategy** — `Application::boot()` now runs `assertTenantActive()` under both `shared` and `database` strategies. Previously, suspended or unregistered tenants were accepted under `shared`.
- **Tenant ID validation at the source** — `TenantContext::setTenantId()` rejects IDs outside `[a-zA-Z0-9_-]`, covering every resolver (header, subdomain, JWT, session). Request-supplied IDs can no longer alter the database DSN. `TenantService::onboard()` uses the same pattern (`TenantContext::ID_PATTERN`).

### Fixed
- `TenantProvisioner` quotes database names in `CREATE DATABASE` / `DROP DATABASE`, so hyphenated tenant IDs (e.g. `acme-co`) provision correctly.
- Header lookups are case-insensitive in `Request::header()`, `HeaderTenantResolver`, and `JwtTenantResolver` (PHP-FPM reports `X-Tenant-Id`, not `X-Tenant-ID`).
- `BaseRepository::update()` and `delete()` return `false` when no row matched (including another tenant's row) instead of always returning `true`. MySQL connections enable `ATTR_FOUND_ROWS` so an update writing identical values still counts as a match.
- `BaseRepository::update($id, [])` throws `InvalidArgumentException` instead of emitting invalid SQL; `where([])` returns all rows instead of an empty `WHERE`.
- PHPStan no longer fails on PHP 8.3 — the MySQL `FOUND_ROWS` constant is resolved by name, since `Pdo\Mysql` only exists on PHP 8.4+.

### Upgrade notes
- With the `shared` strategy, tenants must be registered in the `tenants` table (e.g. via `TenantService::onboard()`); unregistered tenants now get "Tenant not found".
- Callers that relied on `update()` / `delete()` always returning `true` will now see `false` when no row matches.

---

## [v2.2.1] — 2026-07-08

### Added
- Scheduled **CRON CI** GitHub Actions workflow for continuous validation across PHP 8.3, 8.4, and 8.5, with Composer validation, dependency caching, PHPStan, and code coverage (minimum 80% line coverage).
- `CHANGELOG.md` with the full release history.

### Changed
- Updated the author email in `composer.json`.

---

## [v2.2.0] — 2026-07-01

### Added
- **Dynamic Schema Extension** — opt-in `"metadata": true` flag in entity JSON schemas emits a `metadata JSON NULL` column in the migration and exposes `getMeta`, `setMeta`, and `getAllMeta` on `BaseRepository`. Allows tenants to store arbitrary custom field values without schema changes.
- **`tenant_fields` registry table** — auto-created by `CoreSchemaManager` on boot. Stores per-tenant custom field definitions (name, type, label, required). Works with both `shared` and `database` tenancy strategies.
- **`TenantFieldRegistry`** — new class for registering, listing, and removing custom field definitions per tenant. Includes `validate()` for checking submitted values against registered definitions.
- **`field:add` CLI command** — `php bin/ef field:add <entity> <field_name> <type> --tenant=<id> [--label] [--required]`
- **`field:list` CLI command** — `php bin/ef field:list <entity> --tenant=<id>`
- **`field:remove` CLI command** — `php bin/ef field:remove <id> --tenant=<id>`
- Added `keywords`, `homepage`, and `authors` to `composer.json` for Packagist discoverability.

---

## [v2.1.1] — 2026-06-27

### Fixed
- Minor stability and test coverage improvements.

---

## [v2.1.0] — 2026-06-27

### Added
- `migrate:all-tenants` command — runs pending migrations across every active tenant DB in parallel (configurable via `--parallel N`, default 5). Suspended tenants are skipped. Per-tenant failures are reported without halting other tenants.
- `TenantService::suspend()`, `resume()`, and `offboard()` — full tenant lifecycle management. `offboard()` drops the tenant DB (database strategy) and removes the registry entry atomically.
- Suspended tenants are blocked at `Application::boot()` — `assertTenantActive()` throws before any repository is instantiated.
- `TenantProvisioner` rolls back atomically on migration failure — if migrations fail after the DB is created, the DB is dropped before re-throwing. No orphaned databases.
- `RequestLifecycle::begin()` / `end()` — safe wrappers for persistent runtimes (Swoole, RoadRunner, Octane) that clear `TenantContext` and flush the connection cache between requests.
- Four tenant resolvers: `header`, `subdomain`, `jwt`, `session`. Configurable via `tenancy.resolver` in `application.yaml`.
- `make:middleware` and `make:controller` scaffolding commands.
- Streaming response support via `Response::stream(callable)`.
- `Request::withAttribute()` / `getAttribute()` — middleware-to-handler attribute passing.

---

## [v2.0.0] — 2026-06-14

### Added
- Initial public release.
- Configuration-driven code generation from JSON entity schemas: `EntityBuilder`, `RepositoryBuilder`, `MigrationBuilder`.
- Two tenancy strategies: `shared` (tenant_id column scoping) and `database` (one DB per tenant).
- `BaseRepository` with `create`, `findAll`, `findById`, `where`, `update`, `delete`, and transaction methods. Column names validated against `^[a-zA-Z0-9_]+$` before SQL interpolation.
- `CoreSchemaManager` — idempotent `tenants` table creation on every boot.
- `MigrationRunner` — batch-tracked forward and rollback migrations with dry-run mode.
- HTTP layer: `Router` (FastRoute), immutable `Pipeline`, immutable `Request` / `Response`.
- DI container with `bind`, `singleton`, `instance`, and reflection-based autowire.
- `TenantContext` static singleton with `LogicException` guard against double-set.
- `generate`, `generate:all`, `migrate`, `migrate:rollback`, `tenant:create` CLI commands.

[v2.4.2]: https://github.com/vedavith/Entity-Forge/compare/v2.4.1...v2.4.2
[v2.4.1]: https://github.com/vedavith/Entity-Forge/compare/v2.4.0...v2.4.1
[v2.4.0]: https://github.com/vedavith/Entity-Forge/compare/v2.3.0...v2.4.0
[v2.3.0]: https://github.com/vedavith/Entity-Forge/compare/v2.2.1...v2.3.0
[v2.2.1]: https://github.com/vedavith/Entity-Forge/compare/v2.2.0...v2.2.1
[v2.2.0]: https://github.com/vedavith/Entity-Forge/compare/v2.1.1...v2.2.0
[v2.1.1]: https://github.com/vedavith/Entity-Forge/compare/v2.1.0...v2.1.1
[v2.1.0]: https://github.com/vedavith/Entity-Forge/compare/v2.0.0...v2.1.0
[v2.0.0]: https://github.com/vedavith/Entity-Forge/releases/tag/v2.0.0
