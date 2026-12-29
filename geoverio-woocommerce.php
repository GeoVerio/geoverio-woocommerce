<?php
/**
 * Plugin Name: GeoVerio US Tax Preview
 * Description: Preview estimated sales tax for a sample US destination without changing checkout, orders or tax tables.
 * Version: 0.1.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: GeoVerio
 * Plugin URI: https://www.geoverio.com/
 * Requires Plugins: woocommerce
 */
namespace GeoVerio\WooCommerce;

defined('ABSPATH') || exit;
const CAP = 'manage_woocommerce';
const SLUG = 'geoverio-woocommerce';

add_action('admin_menu', static function () {
    add_submenu_page('woocommerce', 'GeoVerio US Tax Preview', 'GeoVerio Tax Preview', CAP, SLUG, __NAMESPACE__ . '\\screen');
});

function screen(): void
{
    if (!current_user_can(CAP)) {
        wp_die('Access denied.', '', ['response' => 403]);
        return;
    }
    echo '<div class="wrap"><h1>GeoVerio US Tax Preview</h1>';
    if (!defined('GEOVERIO_API_KEY') || !is_string(GEOVERIO_API_KEY) ||
        GEOVERIO_API_KEY === '' || preg_match('/[^\x21-\x7e]/', GEOVERIO_API_KEY)) {
        echo '<p>Set GEOVERIO_API_KEY in wp-config.php before using this tool.</p></div>';
        return;
    }
    echo '<p>Use sample data. Each estimate sends the address or ZIP to GeoVerio, consuming API allowance. The subtotal stays here. The estimate assumes the entire subtotal is taxable. Verify product, shipping and exemption rules separately.</p><form method="post" autocomplete="off">';
    wp_nonce_field(SLUG);
    echo '<p><label for="gv-value">Sample US address or five-digit ZIP code</label></p>';
    echo '<input id="gv-value" name="gv_value" type="text" maxlength="300" class="regular-text" required>';
    echo '<p><label for="gv-subtotal">Taxable subtotal in USD</label></p>';
    echo '<input type="number" id="gv-subtotal" name="gv_subtotal" min="0.01" max="999999.99" step="0.01" required>';
    submit_button('Preview tax');
    echo '</form>';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        check_admin_referer(SLUG);
        try {
            $rows = report();
            echo '<table class="widefat striped"><tbody>';
            foreach ($rows as $label => $value) {
                echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' .
                    esc_html(is_scalar($value) && $value !== '' ? (string) $value : 'Unavailable') . '</td></tr>';
            }
            echo '</tbody></table>';
        } catch (\RuntimeException $error) {
            echo '<p role="alert">' . esc_html($error->getMessage()) . '</p>';
        }
    }
    echo '<p><a href="https://www.geoverio.com/docs/sales-tax">Read the API documentation</a></p></div>';
}

function report(): array
{
    $raw = $_POST['gv_value'] ?? null;
    $query = is_string($raw) ? trim(sanitize_text_field(wp_unslash($raw))) : '';
    $amount = $_POST['gv_subtotal'] ?? null;
    if (strlen($query) < 3 || strlen($query) > 300 || !is_string($amount)
        || !preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $amount) || (float) $amount <= 0) {
        throw new \RuntimeException('Enter a sample US destination and a positive USD subtotal.');
    }
    $bucket = SLUG . '_' . get_current_user_id();
    if (get_transient($bucket)) {
        throw new \RuntimeException('Wait five seconds before looking up another value.');
    }
    set_transient($bucket, 1, 5);
    $response = wp_safe_remote_get('https://tax.geoverio.com/v1/tax?address=' . rawurlencode($query), [
        'timeout' => 12,
        'redirection' => 0,
        'limit_response_size' => 262144,
        'headers' => ['Authorization' => 'Bearer ' . GEOVERIO_API_KEY, 'Accept' => 'application/json'],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        throw new \RuntimeException('Lookup failed. Check API access and remaining quota.');
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data)) {
        throw new \RuntimeException('No usable response. Try again later.');
    }
    $rate = $data['rate']['total_rate'] ?? null;
    if (($data['rate']['status'] ?? '') !== 'resolved' || (!is_int($rate) && !is_float($rate)) || $rate < 0 || $rate > 1) {
        throw new \RuntimeException('Rate unresolved. Check the destination or try a full street address.');
    }
    $supported = ['rooftop', 'coordinates', 'zip+4', 'zip-level', 'zip-centroid', 'jurisdiction', 'statewide-flat'];
    if (!in_array($data['rate']['confidence'] ?? null, $supported, true)) {
        throw new \RuntimeException('Estimate unavailable. Verify the current local rate before charging.');
    }
    $cents = (int) round((float) $amount * 100);
    $tax = (int) round($cents * $rate);
    return [
        'Matched destination' => $data['geo']['matched_address'] ?? $query,
        'Rate precision' => $data['rate']['confidence'] ?? null,
        'Estimated rate' => round(100 * $rate, 5) . '%',
        'Estimated tax' => '$' . number_format($tax / 100, 2),
        'Estimated total' => '$' . number_format(($tax + $cents) / 100, 2),
    ];
}
