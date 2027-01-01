# Changelog

All notable changes to **FunnelCAPI (Free Core)** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). New commits to `main` following [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `perf:`, `security:`) are automatically recorded under `## [Unreleased]`.

## [Unreleased]

### Added
- support standalone WordPress sites, lead/form CAPI tracking, and WP.org assets (`be8f75f`)
- add WP 7.2 Abilities API, SSRF-safe HTTP, REST args schemas, deactivation cleanup & i18n (`9f8b4a3`)
- add order-status purchase gate, completed recovery, and customer external_id (`432fb61`)
### Fixed
- count one form submission as one Lead in Meta (`00a1c6a`)
- align WordPress.org Text Domain and ZIP slug to funnelcapi (`324b2f9`)
- run order purchase hooks at priority 9 using save_meta_data and test WC 11.4 (`84cae32`)
### Changed
- keep access tokens out of Action Scheduler arguments (`41a7a93`)
- add non-WooCommerce standalone WordPress screenshots to WP.org assets and readme (`15e163c`)
- add official Repolit plugin URIs and build@repolit.com support link (`989b18c`)

## [1.0.0] - 2026-12-26

### Added
- Standalone WordPress.org Guideline-5 compliant core plugin for Meta Pixel and server-side Conversions API (BYOK).
- Encrypted access token storage (`sodium_crypto_secretbox` with authenticated OpenSSL AES-256-CBC fallback) plus `FCAPI_PIXEL_ID` and `FCAPI_META_TOKEN` `wp-config.php` constant overrides.
- Deferred vanilla JS storefront tracker (`assets/js/tracker.js`, `1,919` bytes gzipped, zero jQuery) with UUID `event_id` deduplication across browser Pixel and `POST /wp-json/funnel-capi/v1/event`.
- Non-blocking outbound Meta Graph API queue via WooCommerce Action Scheduler (`as_enqueue_async_action`) and deterministic Purchase deduplication (`order_{order_id}_{order_key_hash}`).
- Custom database tables (`wp_fcapi_events` and `wp_fcapi_dispatch_log`), WooCommerce HPOS (`custom_order_tables`) declaration, and clean `uninstall.php` teardown.
- WP Admin React dashboard (**WooCommerce > FunnelCAPI**) with Setup + live Test Event (`fbtrace_id`), 7-Day Summary card, 50-entry Dispatch Logs card, Consent Pause toggle, and Free vs Pro feature comparison tab.
- Documented WordPress extension hooks (`fcapi_event_destinations`, `fcapi_after_event_dispatched`, `fcapi_admin_tabs`, `fcapi_has_tracking_consent`, `fcapi_loaded`) for separate Pro add-on integration.
