<?php
/**
 * Custom ("Other") amounts for the stock PW WooCommerce Gift Cards (free) plugin.
 *
 * The free plugin only sells fixed denominations. This re-adds the Pro behaviour we relied on:
 *  - an "Other amount" variation (regular price 0) on the voucher product
 *  - a customer-entered amount, validated against a per-product min/max
 *  - that amount used as both the cart price and the gift card credit
 *
 * Meta keys and the request key deliberately match PW Gift Cards Pro, so a site moving off Pro
 * keeps its product settings and any links using ?pw_gift_cards_custom_amount=… keep working.
 */

defined('ABSPATH') || exit;

const XINC_PWGC_AMOUNT_KEY    = 'pw_gift_cards_custom_amount';
const XINC_PWGC_OTHER_LABEL   = 'Other amount';
const XINC_PWGC_META_ALLOWED  = '_pwgc_custom_amount_allowed';
const XINC_PWGC_META_MIN      = '_pwgc_custom_amount_min';
const XINC_PWGC_META_MAX      = '_pwgc_custom_amount_max';

add_action('xinc_pwgc_free_loaded', 'xinc_pwgc_register_hooks');

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

function xinc_pwgc_custom_allowed($product): bool {
  return xinc_pwgc_is_gift_card($product) && (bool) $product->get_meta(XINC_PWGC_META_ALLOWED);
}

function xinc_pwgc_limits($product): array {
  $min = (float) $product->get_meta(XINC_PWGC_META_MIN);
  $max = (float) $product->get_meta(XINC_PWGC_META_MAX);
  return [$min > 0 ? $min : 1, $max > 0 ? $max : 1000];
}

/**
 * The "Other amount" prompt as shown in the dropdown. Kept as a function so the
 * gift CTA partial can build the pre-select query arg from it.
 */
function xinc_pwgc_other_amount_label(): string {
  return XINC_PWGC_OTHER_LABEL;
}

function xinc_pwgc_is_other_variation($variation): bool {
  if (!$variation instanceof WC_Product_Variation) {
    return false;
  }
  return xinc_pwgc_is_gift_card(wc_get_product($variation->get_parent_id()))
    && (float) $variation->get_regular_price('edit') <= 0;
}

function xinc_pwgc_find_other_variation_id($product): int {
  foreach ($product->get_children() as $child_id) {
    $child = wc_get_product($child_id);
    if ($child && (float) $child->get_regular_price('edit') <= 0) {
      return (int) $child_id;
    }
  }
  return 0;
}

/** Parse a customer-entered amount ("£50", "50.00", "1,250") to a float, or 0. */
function xinc_pwgc_parse_amount($raw): float {
  global $pw_gift_cards;
  $raw = is_string($raw) ? wp_unslash($raw) : (string) $raw;
  $raw = str_replace(html_entity_decode(get_woocommerce_currency_symbol()), '', $raw);
  if ($pw_gift_cards && method_exists($pw_gift_cards, 'sanitize_amount')) {
    $raw = $pw_gift_cards->sanitize_amount($raw);
  }
  $amount = (float) wc_format_decimal($raw, wc_get_price_decimals());
  return $amount > 0 ? $amount : 0.0;
}

/* -------------------------------------------------------------------------
 * Hooks
 * ---------------------------------------------------------------------- */

function xinc_pwgc_register_hooks(): void {
  // Admin: min/max/allowed fields.
  add_action('woocommerce_product_options_general_product_data', 'xinc_pwgc_admin_fields');
  add_action('woocommerce_admin_process_product_object', 'xinc_pwgc_admin_save');

  // Keep the "Other amount" variation intact when the free plugin re-syncs amounts.
  add_action('woocommerce_before_product_object_save', 'xinc_pwgc_protect_other_variation');

  // Dropdown label: the free plugin formats every option as a price ("£0.00").
  add_filter('woocommerce_variation_option_name', 'xinc_pwgc_option_name_capture', 9, 4);
  add_filter('woocommerce_variation_option_name', 'xinc_pwgc_option_name_restore', 11, 4);

  // Front end: the amount field on the voucher page.
  add_action('woocommerce_before_add_to_cart_button', 'xinc_pwgc_render_amount_field', 25);

  // Cart.
  add_filter('woocommerce_add_cart_item_data', 'xinc_pwgc_add_cart_item_data', 20, 3);
  add_filter('woocommerce_add_cart_item', 'xinc_pwgc_apply_cart_price', 20);
  add_filter('woocommerce_get_cart_item_from_session', 'xinc_pwgc_cart_item_from_session', 20, 2);
  add_filter('woocommerce_get_item_data', 'xinc_pwgc_cart_item_display', 20, 2);
  add_filter('woocommerce_cart_item_permalink', 'xinc_pwgc_cart_item_permalink', 20, 2);

  // Order: credit the gift card with the custom amount (free uses the regular price).
  add_action('woocommerce_checkout_create_order_line_item', 'xinc_pwgc_order_line_item', 20, 3);
  add_filter('woocommerce_order_again_cart_item_data', 'xinc_pwgc_order_again', 20, 2);
}

/* ---- Admin ------------------------------------------------------------ */

function xinc_pwgc_admin_fields(): void {
  global $product_object;
  if (!$product_object) {
    return;
  }
  $slug = PWGC_PRODUCT_TYPE_SLUG;
  [$min, $max] = xinc_pwgc_limits($product_object);

  echo '<div class="options_group show_if_' . esc_attr($slug) . '">';
  woocommerce_wp_checkbox([
    'id'          => XINC_PWGC_META_ALLOWED,
    'label'       => __('Allow custom amount', 'xinc-pwgc-addons'),
    'description' => sprintf(__('Adds an "%s" choice where the customer types the value.', 'xinc-pwgc-addons'), XINC_PWGC_OTHER_LABEL),
    'value'       => $product_object->get_meta(XINC_PWGC_META_ALLOWED) ? 'yes' : 'no',
  ]);
  woocommerce_wp_text_input([
    'id'        => XINC_PWGC_META_MIN,
    'label'     => __('Custom amount minimum', 'xinc-pwgc-addons') . ' (' . get_woocommerce_currency_symbol() . ')',
    'data_type' => 'price',
    'value'     => wc_format_localized_price($min),
  ]);
  woocommerce_wp_text_input([
    'id'        => XINC_PWGC_META_MAX,
    'label'     => __('Custom amount maximum', 'xinc-pwgc-addons') . ' (' . get_woocommerce_currency_symbol() . ')',
    'data_type' => 'price',
    'value'     => wc_format_localized_price($max),
  ]);
  echo '</div>';
}

function xinc_pwgc_admin_save($product): void {
  if (!xinc_pwgc_is_gift_card($product)) {
    return;
  }
  $allowed = isset($_POST[XINC_PWGC_META_ALLOWED]);
  $product->update_meta_data(XINC_PWGC_META_ALLOWED, $allowed ? 1 : 0);

  foreach ([XINC_PWGC_META_MIN, XINC_PWGC_META_MAX] as $key) {
    if (isset($_POST[$key])) {
      $product->update_meta_data($key, wc_format_decimal(wc_clean(wp_unslash($_POST[$key]))));
    }
  }

  // Create the "Other amount" variation the first time custom amounts are switched on.
  if ($allowed && $product->get_id() && !xinc_pwgc_find_other_variation_id($product)) {
    $variation = new WC_Product_Variation();
    $variation->set_parent_id($product->get_id());
    $variation->set_virtual(true);
    $variation->set_regular_price('0');
    $variation->set_attributes([PWGC_DENOMINATION_ATTRIBUTE_SLUG => XINC_PWGC_OTHER_LABEL]);
    $variation->save();
  }
}

/* ---- Protect the variation from the free plugin's amount sync --------- */

/**
 * The free plugin's sync_gift_card_amount_attributes() renames every variation's attribute to
 * its formatted price and drops £0 variations from the parent's options. That would turn
 * "Other amount" into "£0" and make it unselectable, so put both back just before saving.
 */
function xinc_pwgc_protect_other_variation($product): void {
  $slug = PWGC_DENOMINATION_ATTRIBUTE_SLUG;

  if ($product instanceof WC_Product_Variation) {
    if (!xinc_pwgc_is_other_variation($product)) {
      return;
    }
    $attrs = $product->get_attributes('edit');
    if (($attrs[$slug] ?? '') !== XINC_PWGC_OTHER_LABEL) {
      $attrs[$slug] = XINC_PWGC_OTHER_LABEL;
      $product->set_attributes($attrs);
    }
    return;
  }

  if (!xinc_pwgc_is_gift_card($product) || !xinc_pwgc_find_other_variation_id($product)) {
    return;
  }
  $attributes = $product->get_attributes('edit');
  if (empty($attributes[$slug]) || !$attributes[$slug] instanceof WC_Product_Attribute) {
    return;
  }
  $options = array_values(array_filter(
    $attributes[$slug]->get_options(),
    fn($o) => $o !== XINC_PWGC_OTHER_LABEL && xinc_pwgc_parse_amount($o) > 0
  ));
  if (xinc_pwgc_custom_allowed($product)) {
    $options[] = XINC_PWGC_OTHER_LABEL;
  }
  $attributes[$slug]->set_options($options);
  $product->set_attributes($attributes);
}

/* ---- Dropdown label --------------------------------------------------- */

function xinc_pwgc_option_name_capture($name, $term = null, $attribute = null, $product = null) {
  $GLOBALS['xinc_pwgc_option_original'] = $name;
  return $name;
}

function xinc_pwgc_option_name_restore($name, $term = null, $attribute = null, $product = null) {
  $original = $GLOBALS['xinc_pwgc_option_original'] ?? null;
  unset($GLOBALS['xinc_pwgc_option_original']);
  if (is_string($original) && strcasecmp(trim($original), XINC_PWGC_OTHER_LABEL) === 0) {
    return __(XINC_PWGC_OTHER_LABEL, 'xinc-pwgc-addons');
  }
  return $name;
}

/* ---- Front end -------------------------------------------------------- */

function xinc_pwgc_render_amount_field(): void {
  global $product;
  if (!xinc_pwgc_custom_allowed($product) || !xinc_pwgc_find_other_variation_id($product)) {
    return;
  }

  [$min, $max] = xinc_pwgc_limits($product);
  $value = isset($_REQUEST[XINC_PWGC_AMOUNT_KEY]) ? xinc_pwgc_parse_amount($_REQUEST[XINC_PWGC_AMOUNT_KEY]) : 0;
  $field_id = 'pwgc-custom-amount';
  $other_slug = sanitize_title(XINC_PWGC_OTHER_LABEL);
  $select_name = 'attribute_' . PWGC_DENOMINATION_ATTRIBUTE_SLUG;
  ?>
  <div id="pwgc-custom-amount-form" class="pwgc-field-container xinc-pwgc-field" hidden
       data-other="<?php echo esc_attr(XINC_PWGC_OTHER_LABEL); ?>"
       data-other-slug="<?php echo esc_attr($other_slug); ?>">
    <label for="<?php echo esc_attr($field_id); ?>" class="pwgc-label">
      <?php echo esc_html__(XINC_PWGC_OTHER_LABEL, 'xinc-pwgc-addons'); ?> (<?php echo esc_html(html_entity_decode(get_woocommerce_currency_symbol())); ?>)
    </label>
    <input type="number" inputmode="decimal" step="0.01"
           id="<?php echo esc_attr($field_id); ?>"
           name="<?php echo esc_attr(XINC_PWGC_AMOUNT_KEY); ?>"
           min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"
           value="<?php echo $value ? esc_attr(wc_format_decimal($value, wc_get_price_decimals())) : ''; ?>">
    <div class="pwgc-subtitle">
      <?php
      printf(
        /* translators: 1: minimum amount, 2: maximum amount */
        esc_html__('Between %1$s and %2$s.', 'xinc-pwgc-addons'),
        wp_strip_all_tags(wc_price($min, ['decimals' => 0])),
        wp_strip_all_tags(wc_price($max, ['decimals' => 0]))
      );
      ?>
    </div>
  </div>
  <script>
  (function () {
    var box = document.getElementById('pwgc-custom-amount-form');
    if (!box) return;
    var form = box.closest('form.variations_form');
    var input = box.querySelector('input');
    var select = form && form.querySelector('[name="<?php echo esc_js($select_name); ?>"]');
    if (!form || !select) return;

    function sync() {
      var v = select.value;
      var on = v === box.dataset.other || v === box.dataset.otherSlug;
      box.hidden = !on;
      input.required = on;
      input.disabled = !on;
      if (on && !input.value) input.focus();
    }
    select.addEventListener('change', sync);
    if (window.jQuery) jQuery(form).on('woocommerce_variation_has_changed reset_data', sync);
    sync();
  })();
  </script>
  <?php
}

/* ---- Cart ------------------------------------------------------------- */

function xinc_pwgc_add_cart_item_data($cart_item_data, $product_id, $variation_id) {
  $variation = $variation_id ? wc_get_product($variation_id) : null;
  if (!xinc_pwgc_is_other_variation($variation)) {
    unset($cart_item_data[XINC_PWGC_AMOUNT_KEY]);
    return $cart_item_data;
  }

  $parent = wc_get_product($product_id);
  if (!xinc_pwgc_custom_allowed($parent)) {
    throw new Exception(__('Custom amounts are not available for this gift card.', 'xinc-pwgc-addons'));
  }

  $raw = $_REQUEST[XINC_PWGC_AMOUNT_KEY] ?? ($cart_item_data[XINC_PWGC_AMOUNT_KEY] ?? '');
  $amount = xinc_pwgc_parse_amount($raw);
  [$min, $max] = xinc_pwgc_limits($parent);

  // WC_Cart::add_to_cart() catches this and shows it as an error notice, for both
  // the classic form and the Store API, so nothing is added with a £0 price.
  if ($amount <= 0) {
    throw new Exception(__('Please enter the gift card amount.', 'xinc-pwgc-addons'));
  }
  if ($amount < $min) {
    throw new Exception(sprintf(__('The minimum amount is %s.', 'xinc-pwgc-addons'), html_entity_decode(wp_strip_all_tags(wc_price($min)))));
  }
  if ($amount > $max) {
    throw new Exception(sprintf(__('The maximum amount is %s.', 'xinc-pwgc-addons'), html_entity_decode(wp_strip_all_tags(wc_price($max)))));
  }

  $cart_item_data[XINC_PWGC_AMOUNT_KEY] = wc_format_decimal($amount, wc_get_price_decimals());
  return $cart_item_data;
}

function xinc_pwgc_apply_cart_price($cart_item) {
  if (!empty($cart_item[XINC_PWGC_AMOUNT_KEY]) && isset($cart_item['data']) && $cart_item['data'] instanceof WC_Product) {
    $amount = (float) $cart_item[XINC_PWGC_AMOUNT_KEY];
    $cart_item['data']->set_price($amount);
    // The free plugin credits the card with get_regular_price(), so set that too.
    $cart_item['data']->set_regular_price($amount);
  }
  return $cart_item;
}

function xinc_pwgc_cart_item_from_session($cart_item, $values) {
  if (!empty($values[XINC_PWGC_AMOUNT_KEY])) {
    $cart_item[XINC_PWGC_AMOUNT_KEY] = $values[XINC_PWGC_AMOUNT_KEY];
  }
  return xinc_pwgc_apply_cart_price($cart_item);
}

function xinc_pwgc_cart_item_display($item_data, $cart_item) {
  if (!empty($cart_item[XINC_PWGC_AMOUNT_KEY])) {
    $item_data[] = [
      'key'   => __('Amount', 'xinc-pwgc-addons'),
      'value' => wc_price((float) $cart_item[XINC_PWGC_AMOUNT_KEY]),
    ];
  }
  return $item_data;
}

function xinc_pwgc_cart_item_permalink($permalink, $cart_item) {
  if ($permalink && !empty($cart_item[XINC_PWGC_AMOUNT_KEY])) {
    $permalink = add_query_arg([
      XINC_PWGC_AMOUNT_KEY => $cart_item[XINC_PWGC_AMOUNT_KEY],
      'attribute_' . PWGC_DENOMINATION_ATTRIBUTE_SLUG => sanitize_title(XINC_PWGC_OTHER_LABEL),
    ], $permalink);
  }
  return $permalink;
}

/* ---- Order ------------------------------------------------------------ */

function xinc_pwgc_order_line_item($item, $cart_item_key, $cart_item): void {
  if (!empty($cart_item[XINC_PWGC_AMOUNT_KEY]) && defined('PWGC_AMOUNT_META_KEY')) {
    // Runs after the free plugin (priority 10) has added its amount meta.
    $item->update_meta_data(PWGC_AMOUNT_META_KEY, (float) $cart_item[XINC_PWGC_AMOUNT_KEY]);
  }
}

function xinc_pwgc_order_again($cart_item_data, $item) {
  $variation = wc_get_product($item->get_variation_id());
  if (xinc_pwgc_is_other_variation($variation) && defined('PWGC_AMOUNT_META_KEY')) {
    $amount = (float) $item->get_meta(PWGC_AMOUNT_META_KEY);
    if ($amount <= 0 && $item->get_quantity() > 0) {
      $amount = (float) $item->get_subtotal() / $item->get_quantity();
    }
    if ($amount > 0) {
      $cart_item_data[XINC_PWGC_AMOUNT_KEY] = wc_format_decimal($amount, wc_get_price_decimals());
    }
  }
  return $cart_item_data;
}
