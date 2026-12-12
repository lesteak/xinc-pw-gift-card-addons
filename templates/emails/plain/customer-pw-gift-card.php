<?php
/**
 * Gift card email (plain text) — replaces the PW Gift Cards template (see xinc_pwgc_route_email_templates).
 *
 * @var PW_Gift_Card_Item_Data $item_data
 * @var string                 $email_heading
 */

defined('ABSPATH') || exit;


[$design, $data] = xinc_pwgc_email_context($item_data);

echo wp_strip_all_tags($email_heading) . "\n\n";

if ($data['from'] !== '') {
  echo sprintf(__('From: %s', 'xinc-pwgc-addons'), $data['from']) . "\n";
}
if ($data['message'] !== '') {
  echo "\n" . $data['message'] . "\n";
}

echo "\n" . str_replace('{site_title}', wp_specialchars_decode(get_option('blogname'), ENT_QUOTES), $design['title']) . "\n";
echo sprintf(__('Amount: %s', 'xinc-pwgc-addons'), html_entity_decode(wp_strip_all_tags(wc_price($data['amount'], $data['price_args'])))) . "\n";
echo sprintf(__('Gift card number: %s', 'xinc-pwgc-addons'), $data['number']) . "\n";

if ($design['show_expiry'] && $data['expiry']) {
  echo sprintf(__('Valid until: %s', 'xinc-pwgc-addons'), date_i18n(wc_date_format(), strtotime($data['expiry']))) . "\n";
}
if ($data['redeem_url']) {
  echo sprintf(__('Redeem: %s', 'xinc-pwgc-addons'), $data['redeem_url']) . "\n";
}
if ($design['show_pdf_link'] && $data['pdf_url']) {
  echo sprintf(__('View or print: %s', 'xinc-pwgc-addons'), $data['pdf_url']) . "\n";
}

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";
echo wp_strip_all_tags(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')));
