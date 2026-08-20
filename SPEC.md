# carcin-wp-migrator — Spec

Trojan-horse WordPress plugin that gives the Carcin migration pipeline complete, read-only-except-when-necessary access to a live WordPress site so it can be lifted onto a tenant's Cloudflare (R2 + D1 + Workers) infrastructure without SSH, cPanel, or filesystem access.

## Deployment model

1. Client invites `carcin@carcin.ai` as a WordPress **Administrator** (email invite, one click for them).
2. Carcin operator (human or agent) logs in, installs `carcin-wp-migrator` (uploaded as a zip, or from a self-hosted URL on `carcin.app/plugins`).
3. On activation the plugin:
   - Generates a 256-bit bearer token, stores it in `wp_options` (`carcin_migrator_token`).
   - Registers REST routes under `carcin/v1`.
   - Shows a one-time admin notice with the token (also visible on the Settings page).
4. Carcin backend calls the REST API with `Authorization: Bearer <token>` and streams the site into the tenant's provisioned R2 bucket + D1 database.
5. After cutover the plugin stays installed as the rollback path until the client confirms migration success. Deactivation wipes the token; uninstall wipes all plugin state.

## Auth

- Bearer token, 32 bytes hex (64 chars), stored hashed (`wp_hash_password`) in options; raw token shown once at activation.
- All REST routes require `Authorization: Bearer <token>`.
- IP allowlist optional (settings page).
- Token can be rotated from the settings page.
- All access is logged to a custom table `wp_carcin_migrator_log` (route, IP, timestamp, status).

## REST surface — namespace `carcin/v1`

### Discovery
- `GET /status` — plugin version, WP version, PHP version, MySQL version, `home_url`, `site_url`, active theme, active plugin count, DB size (MB), uploads size (MB), row counts by table (summary).

### Site manifest
- `GET /manifest` — one shot dump of everything a migration planner needs:
  - `options` (whitelisted, plus all `siteurl`/`home`/`blogname`/`template`/`stylesheet`/`active_plugins`/permalink/timezone/etc.)
  - `theme` (active parent + child, version, screenshot URL)
  - `plugins` (all installed, active flags, versions, update URIs)
  - `users` (id, login, email, display_name, roles, registered) — **excludes** password hashes here; those come from `/db/dump?table=wp_users`.
  - `post_types` (registered, incl. custom via `get_post_types()`)
  - `taxonomies`
  - `menus` + `sidebars` + `widgets`
  - `rewrites` (`get_option('rewrite_rules')`)
  - `constants` (safe subset: `WP_DEBUG`, `WP_HOME`, `WP_SITEURL`, `WPLANG`, `WP_CONTENT_DIR` relative)
  - `mu_plugins`
  - `dropins` (`advanced-cache.php`, `object-cache.php`, `db.php`)

### Database
- `GET /db/tables` — every table (including non-WP): `name`, `engine`, `rows`, `data_length`, `create_options`, `collation`.
- `GET /db/schema?table=X` — `SHOW CREATE TABLE` for exact recreation.
- `GET /db/dump?table=X&offset=N&limit=M` — chunked JSON rows. Default limit 1000. Binary columns base64-encoded with `__b64` suffix on the key.
- `GET /db/checksum?table=X` — `CHECKSUM TABLE` for parity.

### Filesystem
- `GET /fs/tree?path=wp-content&depth=N` — recursive listing: `path`, `size`, `mtime`, `sha256` (skipped if `size > 10MB` unless `?hash=1`).
- `GET /fs/file?path=wp-content/uploads/2024/01/foo.jpg` — streams raw bytes with correct `Content-Type`. Path is validated to stay inside `ABSPATH`.
- `POST /fs/push-to-r2` — body `{ paths: [...], presigned: { path: url } }`. Plugin PUTs each file directly to R2 (streaming, no local buffer). Returns per-file `{ status, bytes, sha256 }`.

### Verify
- `POST /verify` — body `{ files: [{path, sha256}], tables: [{name, checksum}] }`. Recomputes and returns diff. Used for cutover parity check.

### Rollback
- `POST /rollback/arm` — writes a flag file `wp-content/carcin-rollback.flag`. If present, plugin adds a `template_redirect` action that 302s all frontend requests back to `home_url` (which by then points at the tenant's CF domain, so this is a "leave-me-here" mode). Removed on `/rollback/disarm`.
- `POST /rollback/disarm` — deletes the flag.

### Housekeeping
- `POST /token/rotate` — invalidates current token, returns new one (must be called with current token).
- `DELETE /self` — deactivates + uninstalls the plugin (after final cutover).

## Storage model on the tenant side

- R2 layout: `sites/{tenant}/{migration_id}/wp-content/...` mirrors the source tree; `sites/{tenant}/{migration_id}/db/{table}.jsonl.gz` for row dumps; `sites/{tenant}/{migration_id}/manifest.json`.
- D1: reserved for post-import structured data (posts, terms, users) once Carcin's tenant importer transforms the JSONL.

## Security

- Deny-by-default: routes 401 without valid bearer.
- All FS reads path-validated with `realpath()` and prefix-checked against `ABSPATH`.
- No write routes except `/rollback/*`, `/token/rotate`, `/fs/push-to-r2` (writes to R2, not local), `/self`.
- Rate limit: 60 req / 10s per IP via transient counter.
- Every request logged.

## Out of scope (for v0)

- Automatic DNS cutover (Carcin backend handles).
- Media CDN rewriting (tenant-side importer).
- Live sync / incremental migration (v1).
