<?php
/**
 * Gift card expiry dates for the free PW WooCommerce Gift Cards plugin
 * (replaces PW Gift Cards Pro's "expire after N days").
 *
 * The free plugin already stores `expiration_date` and refuses expired cards at redemption,
 * but never sets one. This:
 *  - adds "Expires after (days)" to voucher products (Pro's `_pwgc_expire_days` meta),
 *  - stamps the expiry on newly created cards before the gift card email is sent,
 *  - adds WooCommerce → Gift Card Designs → Card expiry to look up a card and change its expiry.
 */

defined('ABSPATH') || exit;

const XINC_PWGC_EXPIRE_DAYS_META  = '_pwgc_expire_days';
const XINC_PWGC_EXPIRY_DONE_META  = '_xinc_pwgc_expiry_set';

add_action('xinc_pwgc_free_loaded', function () {
  add_action('woocommerce_product_options_general_product_data', 'xinc_pwgc_expiry_product_field', 12);
  add_action('woocommerce_admin_process_product_object', 'xinc_pwgc_expiry_product_save');

  // The free plugin fires this after creating cards; its email manager listens at priority 10.
  add_action('pw_gift_cards_send_emails', 'xinc_pwgc_expiry_apply_to_order', 5);

  add_action('xinc_pwgc_admin_cards_tab', 'xinc_pwgc_expiry_admin_tab');
  add_action('admin_post_xinc_pwgc_set_expiry', 'xinc_pwgc_expiry_admin_save');
});

function xinc_pwgc_expiry_days($product): int {
  return $product instanceof WC_Product ? absint($product->get_meta(XINC_PWGC_EXPIRE_DAYS_META)) : 0;
}

/**
 * Set (Y-m-d) or clear ('') a card's expiry. The free plugin's setter is a no-op, so write directly.
 */
function xinc_pwgc_set_card_expiry(PW_Gift_Card $card, string $date): bool {
  global $wpdb;
  if (!$card->get_id()) {
    return false;
  }
  $value = $date === '' ? null : $date;
  return false !== $wpdb->update(
    $wpdb->pimwick_gift_card,
    ['expiration_date' => $value],
    ['pimwick_gift_card_id' => (int) $card->get_id()],
    ['%s'],
    ['%d']
  );
}

/* ---- Product field ---------------------------------------------------- */

function xinc_pwgc_expiry_product_field(): void {
  global $product_object;
  if (!$product_object) {
    return;
  }
  echo '<div class="options_group show_if_' . esc_attr(PWGC_PRODUCT_TYPE_SLUG) . '">';
  woocommerce_wp_text_input([
    'id'                => XINC_PWGC_EXPIRE_DAYS_META,
    'label'             => __('Expires after (days)', 'xinc-pwgc-addons'),
    'type'              => 'number',
    'value'             => xinc_pwgc_expiry_days($product_object),
    'custom_attributes' => ['min' => 0, 'step' => 1],
    'desc_tip'          => true,
    'description'       => __('Counted from the purchase date. 0 = never expires. 730 ≈ 24 months.', 'xinc-pwgc-addons'),
  ]);
  echo '</div>';
}

function xinc_pwgc_expiry_product_save($product): void {
  if (xinc_pwgc_is_gift_card($product) && isset($_POST[XINC_PWGC_EXPIRE_DAYS_META])) {
    $product->update_meta_data(XINC_PWGC_EXPIRE_DAYS_META, absint(wp_unslash($_POST[XINC_PWGC_EXPIRE_DAYS_META])));
  }
}

/* ---- Stamp new cards -------------------------------------------------- */

function xinc_pwgc_expiry_apply_to_order($order_id): void {
  $order = wc_get_order($order_id);
  if (!$order) {
    return;
  }
  foreach ($order->get_items('line_item') as $item_id => $item) {
    $product = wc_get_product($item->get_product_id());
    $days = xinc_pwgc_expiry_days($product);
    if (!xinc_pwgc_is_gift_card($product) || $days <= 0) {
      continue;
    }

    // Only stamp each card once, so an admin's manual change survives order re-processing.
    $done = (array) wc_get_order_item_meta($item_id, XINC_PWGC_EXPIRY_DONE_META, true);
    $numbers = (array) wc_get_order_item_meta($item_id, PWGC_GIFT_CARD_NUMBER_META_KEY, false);

    foreach ($numbers as $number) {
      if (in_array($number, $done, true)) {
        continue;
      }
      $card = new PW_Gift_Card($number);
      if (!$card->get_id()) {
        continue;
      }
      if (!$card->get_expiration_date()) {
        $from = $card->get_create_date() ? strtotime($card->get_create_date()) : time();
        xinc_pwgc_set_card_expiry($card, wp_date('Y-m-d', strtotime('+' . $days . ' days', $from)));
      }
      $done[] = $number;
    }
    wc_update_order_item_meta($item_id, XINC_PWGC_EXPIRY_DONE_META, array_values(array_filter($done)));
  }
}

/* ---- Admin: Card expiry tab ------------------------------------------- */

function xinc_pwgc_expiry_admin_tab(): void {
  $number = sanitize_text_field(wp_unslash($_GET['card'] ?? ''));
  $card = $number !== '' ? new PW_Gift_Card($number) : null;
  $tab_url = admin_url('admin.php');

  if (!empty($_GET['updated'])) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Expiry date updated.', 'xinc-pwgc-addons') . '</p></div>';
  }
  ?>
  <form method="get" action="<?php echo esc_url($tab_url); ?>" style="margin:20px 0;">
    <input type="hidden" name="page" value="xinc-pwgc-designs">
    <input type="hidden" name="tab" value="cards">
    <label for="xinc-pwgc-card" class="screen-reader-text"><?php esc_html_e('Gift card number', 'xinc-pwgc-addons'); ?></label>
    <input type="search" id="xinc-pwgc-card" name="card" class="regular-text" placeholder="<?php esc_attr_e('Gift card number', 'xinc-pwgc-addons'); ?>" value="<?php echo esc_attr($number); ?>">
    <?php submit_button(__('Look up', 'xinc-pwgc-addons'), 'secondary', '', false); ?>
  </form>

  <?php if ($card && !$card->get_id()) : ?>
    <p><?php esc_html_e('No gift card found with that number.', 'xinc-pwgc-addons'); ?></p>
  <?php elseif ($card) : ?>
    <table class="widefat striped" style="max-width:640px;">
      <tbody>
        <tr><th><?php esc_html_e('Number', 'xinc-pwgc-addons'); ?></th><td><code><?php echo esc_html($card->get_number()); ?></code></td></tr>
        <tr><th><?php esc_html_e('Status', 'xinc-pwgc-addons'); ?></th><td><?php echo $card->get_active() ? esc_html__('Active', 'xinc-pwgc-addons') : esc_html__('Inactive', 'xinc-pwgc-addons'); ?></td></tr>
        <tr><th><?php esc_html_e('Balance', 'xinc-pwgc-addons'); ?></th><td><?php echo wp_kses_post(wc_price($card->get_balance())); ?></td></tr>
        <tr><th><?php esc_html_e('Created', 'xinc-pwgc-addons'); ?></th><td><?php echo esc_html($card->get_create_date() ? date_i18n(wc_date_format(), strtotime($card->get_create_date())) : '—'); ?></td></tr>
        <tr><th><?php esc_html_e('Expires', 'xinc-pwgc-addons'); ?></th><td><?php echo $card->get_expiration_date() ? wp_kses_post($card->get_expiration_date_html()) : esc_html__('Never', 'xinc-pwgc-addons'); ?></td></tr>
      </tbody>
    </table>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
      <input type="hidden" name="action" value="xinc_pwgc_set_expiry">
      <input type="hidden" name="card" value="<?php echo esc_attr($card->get_number()); ?>">
      <?php wp_nonce_field('xinc_pwgc_set_expiry'); ?>
      <label for="xinc-pwgc-expiry"><strong><?php esc_html_e('New expiry date', 'xinc-pwgc-addons'); ?></strong></label><br>
      <input type="date" id="xinc-pwgc-expiry" name="expiry" value="<?php echo esc_attr((string) $card->get_expiration_date()); ?>">
      <?php submit_button(__('Save expiry', 'xinc-pwgc-addons'), 'primary', 'submit', false); ?>
      <p class="description"><?php esc_html_e('Leave empty and save to remove the expiry date.', 'xinc-pwgc-addons'); ?></p>
    </form>
  <?php endif;
}

function xinc_pwgc_expiry_admin_save(): void {
  check_admin_referer('xinc_pwgc_set_expiry');
  if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Sorry, you are not allowed to do that.', 'xinc-pwgc-addons'), 403);
  }
  $number = sanitize_text_field(wp_unslash($_POST['card'] ?? ''));
  $date = sanitize_text_field(wp_unslash($_POST['expiry'] ?? ''));
  if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    wp_die(esc_html__('Invalid date.', 'xinc-pwgc-addons'), 400);
  }

  $card = new PW_Gift_Card($number);
  xinc_pwgc_set_card_expiry($card, $date);

  wp_safe_redirect(add_query_arg(
    ['page' => 'xinc-pwgc-designs', 'tab' => 'cards', 'card' => rawurlencode($number), 'updated' => 1],
    admin_url('admin.php')
  ));
  exit;
}
