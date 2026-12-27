4.3.0
=====

### Before you start

* Back up the database, the configuration directory and the attachments, then run the database migrations (`bin/console doctrine:migrations:migrate`). There are 35 of them since 4.2.0.

### Configuration

* Sentry was removed. The `AUGIAS_SENTRY_*` environment variables no longer do anything and can be deleted. Errors are kept in the application's own database.
* Cloudflare Turnstile was replaced on the sign-up form by a proof of work served by Augias itself (ALTCHA). `AUGIAS_TURNSTILE_SITE_KEY` and `AUGIAS_TURNSTILE_SECRET_KEY` can be deleted; there is nothing to set instead.
* The search works without Meilisearch.
* The MCP server can be limited to named hosts with the new, optional `AUGIAS_MCP_ALLOWED_HOSTS`.

### API

* The API no longer answers in HAL (`application/hal+json`). Use JSON-LD, the default, or one of the other formats.

### Docker image

* The `augias/augias` image runs as an unprivileged user, `augias` (uid 10001), instead of root. New volumes are created writable by it. A volume created by an earlier image belongs to root: hand it over once, with the container stopped, before starting the new image, e.g. `docker run --rm -v <volume>:/v alpine chown -R 10001:10001 /v` for the configuration volume (`/etc/augias`) and the attachments volume. The Helm chart already ran the container as a non-root user and is unaffected.

4.0.0
=====

### From 4.0.0-beta1

* Run the database migrations (`bin/console doctrine:migrations:migrate`). They add credit notes, disbursements and their receipts, the account journals and the attachments behind book entries; nothing already recorded is recomputed.
* Supporting documents (receipts behind book entries and disbursements) are stored on disk under `AUGIAS_ATTACHMENTS_DIR` (default `var/attachments`). Point it at a persistent volume in container deployments, or they are lost with the container.
* New optional environment variables: `AUGIAS_RESERVED_HOSTS` (host names a deployment keeps for itself), `AUGIAS_TRUSTED_HOSTS`, `AUGIAS_SESSION_NAME` (the session cookie's name) and `AUGIAS_PRESERVED_TABLES` (tables the installer must never drop).
* Telemetry is off by default (`AUGIAS_ENABLE_TELEMETRY=0`), and even when enabled it sends nothing unless `AUGIAS_TELEMETRY_URL` names where to.

### From 3.x

**The application was renamed from SolidInvoice to Augias.** This is a hard
break with no compatibility layer, so read this section before upgrading.

* Every `SOLIDINVOICE_*` environment variable is now `AUGIAS_*`. Rename them in
  your `.env`, systemd unit, Docker Compose file or Helm values before starting
  the new version; nothing falls back to the old names, so a missed variable
  silently reverts to its default.
* The PHP namespace `SolidInvoice\` is now `Augias\`, and every bundle class
  follows (`SolidInvoiceCoreBundle` → `AugiasCoreBundle`). Any code of your own
  that extends or references these classes must be updated.
* Data paths changed with the names: the default SQLite file is `augias.db`
  rather than `solidinvoice.db`, and the Meilisearch index prefix is `augias_`.
  **Rename the database file and reindex Meilisearch**, or the application will
  come up against an empty database and an empty search index.
* The `app_config.field_type` column stores fully-qualified class names. Rows
  written before the upgrade still name `SolidInvoice\…` form types and will
  not resolve; settings screens fail until they are rewritten to `Augias\…`.
* The npm package is `augias`, the Docker image `herc-si/augias`, and the Helm
  chart moved from `helm/solidinvoice` to `helm/augias`.
* The application was upgraded to **Symfony 8.1** and now requires **PHP 8.4.1 or
  higher**.
* The **Sms77** and **Gitter** notification transports were removed, as the
  underlying Symfony bridges are discontinued. If you had a notification
  transport configured for one of these services, configure a different
  transport after upgrading.
* All existing remember-me cookies are invalidated by the upgrade; users simply
  need to log in again.
* Client website URLs are now validated to require a proper domain (URLs such as
  `http://localhost` are rejected).

2.3.17
======

* API tokens are now stored as HMAC-SHA256 hashes (keyed by `SOLIDINVOICE_APP_SECRET`)
  instead of plaintext. The `Version20317` migration re-hashes all existing tokens
  in place, so previously issued tokens continue to work without user action.
* Existing tokens are no longer recoverable from the database or visible in the UI.
  After upgrading, the management page only lists token names; the value itself is
  shown exactly once at creation time and must be copied immediately.
* Rotating `SOLIDINVOICE_APP_SECRET` now invalidates all API tokens (previously it
  only invalidated sessions). After rotating the secret, users must generate new
  API tokens.

2.0.0
=====

* `SolidInvoice\NotificationBundle\Notification\ChainedNotificationInterface::addNotifications` and `SolidInvoice\NotificationBundle\Notification\ChainedNotification::addNotifications` has been renamed to `addNotification`
