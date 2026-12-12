<?php
/**
 * Plugin Name:       Xinc PW WooCommerce Gift Card Addons
 * Description:       Adds custom amounts, email designs, expiry dates and printable PDF vouchers to the free PW WooCommerce Gift Cards plugin.
 * Version:           1.0.0
 * Author:            Xinc Digital
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce, pw-woocommerce-gift-cards
 * Text Domain:       xinc-pwgc-addons
 * License:           GPL-2.0-or-later
 *
 * Everything stays switched off while PW WooCommerce Gift Cards Pro is active, so this can be
 * installed before swapping Pro for the free plugin.
 *
 * Theme hooks:
 *  - Override the card markup by copying templates/card.php to <theme>/xinc-pwgc/card.php.
 *  - Override email templates at <theme>/woocommerce/emails/customer-pw-gift-card.php as usual.
 *  - Filter `xinc_pwgc_design_defaults` to brand the default design.
 *  - Filter `xinc_pwgc_load_frontend_css` (bool) to drop the bundled product-page styles.
 */

defined('ABSPATH') || exit;

const XINC_PWGC_VERSION = '1.0.0';
define('XINC_PWGC_FILE', __FILE__);
define('XINC_PWGC_DIR', plugin_dir_path(__FILE__));
define('XINC_PWGC_URL', plugin_dir_url(__FILE__));

require_once XINC_PWGC_DIR . 'includes/custom-amounts.php';
require_once XINC_PWGC_DIR . 'includes/designs.php';
require_once XINC_PWGC_DIR . 'includes/expiry.php';
require_once XINC_PWGC_DIR . 'includes/pdf.php';

/**
 * Bootstrap once the free plugin has loaded its classes (it requires them on woocommerce_init).
 */
add_action('woocommerce_init', function () {
  if (!class_exists('WC_Product_PW_Gift_Card') || !defined('PWGC_DENOMINATION_ATTRIBUTE_SLUG')) {
    return;
  }
  if (method_exists('WC_Product_PW_Gift_Card', 'get_pwgc_custom_amount_allowed')) {
    return; // PW Gift Cards Pro handles all of this itself.
  }
  $GLOBALS['xinc_pwgc_free_active'] = true;

  load_plugin_textdomain('xinc-pwgc-addons', false, dirname(plugin_basename(__FILE__)) . '/languages');

  add_filter('wc_get_template', 'xinc_pwgc_route_email_templates', 10, 2);
  add_action('wp_enqueue_scripts', 'xinc_pwgc_enqueue_frontend');

  do_action('xinc_pwgc_free_loaded');
}, 20);

add_action('admin_notices', function () {
  if (!current_user_can('activate_plugins') || xinc_pwgc_free_active()) {
    return;
  }
  if (class_exists('WC_Product_PW_Gift_Card') && method_exists('WC_Product_PW_Gift_Card', 'get_pwgc_custom_amount_allowed')) {
    $msg = __('Xinc Gift Card Addons is inactive while PW WooCommerce Gift Cards Pro is active.', 'xinc-pwgc-addons');
  } else {
    $msg = __('Xinc Gift Card Addons needs the free PW WooCommerce Gift Cards plugin to be active.', 'xinc-pwgc-addons');
  }
  echo '<div class="notice notice-warning"><p>' . esc_html($msg) . '</p></div>';
});

/* -------------------------------------------------------------------------
 * Shared helpers
 * ---------------------------------------------------------------------- */

/** True when the free PW Gift Cards plugin (not Pro) is running and the addons are wired. */
function xinc_pwgc_free_active(): bool {
  return !empty($GLOBALS['xinc_pwgc_free_active']);
}

function xinc_pwgc_is_gift_card($product): bool {
  return class_exists('WC_Product_PW_Gift_Card') && $product instanceof WC_Product_PW_Gift_Card;
}

/**
 * Locate a plugin template, letting the theme override it from <theme>/xinc-pwgc/<name>.
 */
function xinc_pwgc_locate_template(string $name): string {
  $theme = locate_template(['xinc-pwgc/' . $name]);
  return $theme ?: XINC_PWGC_DIR . 'templates/' . $name;
}

/**
 * Serve our gift card email templates instead of the free plugin's, unless the theme has its own
 * WooCommerce override (wc_locate_template already returned that, outside the plugin folder).
 */
function xinc_pwgc_route_email_templates($template, $template_name) {
  $ours = [
    'emails/customer-pw-gift-card.php'       => 'emails/customer-pw-gift-card.php',
    'emails/plain/customer-pw-gift-card.php' => 'emails/plain/customer-pw-gift-card.php',
  ];
  if (!isset($ours[$template_name]) || !defined('PWGC_PLUGIN_ROOT')) {
    return $template;
  }
  if (strpos(wp_normalize_path((string) $template), wp_normalize_path(PWGC_PLUGIN_ROOT)) !== 0) {
    return $template; // Theme override wins.
  }
  return XINC_PWGC_DIR . 'templates/' . $ours[$template_name];
}

function xinc_pwgc_enqueue_frontend(): void {
  if (!function_exists('is_product') || !is_product()) {
    return;
  }
  $product = wc_get_product(get_queried_object_id());
  if (!xinc_pwgc_is_gift_card($product) || !apply_filters('xinc_pwgc_load_frontend_css', true)) {
    return;
  }
  wp_enqueue_style('xinc-pwgc-frontend', XINC_PWGC_URL . 'assets/css/frontend.css', [], XINC_PWGC_VERSION . '.' . filemtime(XINC_PWGC_DIR . 'assets/css/frontend.css'));
}
