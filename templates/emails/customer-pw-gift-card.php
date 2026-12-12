<?php
/**
 * Gift card email (HTML) — replaces the PW Gift Cards template (see xinc_pwgc_route_email_templates).
 * Renders the design chosen for the card (inc/custom/gift-card-designs.php).
 *
 * @var WC_Email                $email
 * @var PW_Gift_Card_Item_Data  $item_data
 * @var string                  $email_heading
 */

defined('ABSPATH') || exit;


$is_preview = !empty($item_data->preview);

if (!$is_preview) {
  do_action('woocommerce_email_header', $email_heading, $email);
}

[$design, $data] = xinc_pwgc_email_context($item_data);
echo xinc_pwgc_render_card($design, $data, 'email'); // phpcs:ignore -- escaped in templates/gift-card/card.php.

if (!$is_preview) {
  do_action('woocommerce_email_footer', $email);
}
