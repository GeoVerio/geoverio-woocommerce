# GeoVerio US Tax Preview · 0.1.2

Preview estimated sales tax for a sample US destination without changing checkout, orders or tax tables.

## Install

Use WordPress 6.5 or later with PHP 8.1 or later. Activate WooCommerce first. Upload the plugin ZIP from the [GitHub release](https://github.com/GeoVerio/geoverio-woocommerce/releases/tag/v0.1.2) under Plugins → Add New → Upload Plugin. Alternatively, copy `geoverio-woocommerce.php` into `wp-content/plugins/geoverio-woocommerce/`.

Set the server environment variable `GEOVERIO_API_KEY` using your host's secret manager. Add this line to `wp-config.php` above the WordPress bootstrap, once even when both integrations are installed.

```php
define('GEOVERIO_API_KEY', getenv('GEOVERIO_API_KEY') ?: '');
```

Activate the plugin. Visit WooCommerce → GeoVerio Tax Preview using a staff account with `manage_woocommerce`. Try a US ZIP such as 60606 and a sample taxable subtotal of 100.00.

## Privacy and limits

Use sample data. Each estimate sends the address or ZIP to GeoVerio, consuming API allowance. The subtotal stays here. State-only, historical and unknown precision results are excluded from estimates, even when the status is resolved. The estimate assumes the entire subtotal is taxable. Verify product, shipping and exemption rules separately. The tool sends an HTTPS GET to `https://tax.geoverio.com/v1/tax` after a staff submission. Requests include the server credential in the Authorization header. Keep logs private. Avoid personal or sensitive test data.

The plugin stores a five-second staff cooldown transient. It creates no public lookup endpoint and stores no result history. No scheduled checks run. Deactivation stops the tool. Remove the credential if no other integration uses it.

[API documentation](https://www.geoverio.com/docs/sales-tax) · [Privacy](https://www.geoverio.com/page/privacy) · [Terms](https://www.geoverio.com/page/terms)

## Changes in 0.1.2

The preview withholds monetary totals when a resolved response contains a state-only, historical or unsupported confidence value. It accepts a numeric zero and rejects strings and out-of-range rates.

## Offline checks

Run `php tests/plugin.php` with PHP CLI. The test uses WordPress stubs and performs no network requests. Verify activation and menu access in a staging WordPress site before deployment.

Licensed under [GPL-2.0-or-later](LICENSE).
