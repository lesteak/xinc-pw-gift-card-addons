<?php
/**
 * Gift card email designs for the free PW WooCommerce Gift Cards plugin
 * (replaces the PW Gift Cards Pro email designer).
 *
 *  - Designs live in the `xinc_pwgc_designs` option, keyed by integer ID (0 = default).
 *  - Each voucher product chooses which designs it offers (`_pwgc_email_design_ids`, the same
 *    meta Pro used). With more than one, the customer picks on the product page.
 *  - The chosen design is stored on the order item and used by the email, the PDF and previews.
 *  - Cards are rendered by templates/gift-card/card.php in three contexts: email, pdf, preview.
 */

defined('ABSPATH') || exit;

const XINC_PWGC_DESIGNS_OPTION   = 'xinc_pwgc_designs';
const XINC_PWGC_PRODUCT_DESIGNS  = '_pwgc_email_design_ids';
const XINC_PWGC_DESIGN_REQUEST   = 'xinc_pwgc_design';
const XINC_PWGC_DESIGN_ITEM_META = '_pw_gift_card_design_id';

add_action('xinc_pwgc_free_loaded', 'xinc_pwgc_designs_register_hooks');

function xinc_pwgc_designs_register_hooks(): void {
  // Product admin: which designs the product offers.
  add_action('woocommerce_product_options_general_product_data', 'xinc_pwgc_designs_product_field', 11);
  add_action('woocommerce_admin_process_product_object', 'xinc_pwgc_designs_product_save');

  // Product page: design picker + preview button.
  add_action('woocommerce_before_add_to_cart_button', 'xinc_pwgc_designs_render_picker', 26);
  add_action('woocommerce_after_add_to_cart_button', 'xinc_pwgc_designs_render_preview', 10);

  // Cart / order.
  add_filter('woocommerce_add_cart_item_data', 'xinc_pwgc_designs_cart_item_data', 21, 3);
  add_filter('woocommerce_get_cart_item_from_session', 'xinc_pwgc_designs_cart_from_session', 21, 2);
  add_filter('woocommerce_get_item_data', 'xinc_pwgc_designs_cart_display', 21, 2);
  add_action('woocommerce_checkout_create_order_line_item', 'xinc_pwgc_designs_order_line_item', 21, 3);
  add_filter('woocommerce_order_again_cart_item_data', 'xinc_pwgc_designs_order_again', 21, 2);

  // Previews (front end is public and read-only; admin one takes unsaved design values).
  add_action('wp_ajax_xinc_pwgc_preview', 'xinc_pwgc_designs_ajax_preview');
  add_action('wp_ajax_nopriv_xinc_pwgc_preview', 'xinc_pwgc_designs_ajax_preview');
  add_action('wp_ajax_xinc_pwgc_admin_preview', 'xinc_pwgc_designs_ajax_admin_preview');

  // Admin designs screen.
  add_action('admin_menu', 'xinc_pwgc_designs_admin_menu', 60);
  add_action('admin_post_xinc_pwgc_design_save', 'xinc_pwgc_designs_admin_save');
  add_action('admin_post_xinc_pwgc_design_delete', 'xinc_pwgc_designs_admin_delete');
}

/* -------------------------------------------------------------------------
 * Data model
 * ---------------------------------------------------------------------- */

/**
 * Field schema: drives sanitising and the admin form.
 * type: text | textarea | color | image | select | checkbox | number
 */
function xinc_pwgc_design_fields(): array {
  return [
    'name'               => ['type' => 'text',     'label' => 'Design name', 'group' => 'General', 'help' => 'Shown to customers when a product offers more than one design.'],
    'title'              => ['type' => 'text',     'label' => 'Card title', 'group' => 'General'],
    'image_id'           => ['type' => 'image',    'label' => 'Image', 'group' => 'Image'],
    'image_position'     => ['type' => 'select',   'label' => 'Image position', 'group' => 'Image', 'options' => ['top' => 'Banner above the card', 'inside' => 'Logo inside the card', 'none' => 'Hidden']],
    'image_max_width'    => ['type' => 'number',   'label' => 'Image max width (px)', 'group' => 'Image'],
    'card_bg'            => ['type' => 'color',    'label' => 'Card background', 'group' => 'Card colours'],
    'card_border'        => ['type' => 'color',    'label' => 'Card border', 'group' => 'Card colours'],
    'title_color'        => ['type' => 'color',    'label' => 'Title', 'group' => 'Card colours'],
    'text_color'         => ['type' => 'color',    'label' => 'Amount, number and date', 'group' => 'Card colours'],
    'label_color'        => ['type' => 'color',    'label' => 'Labels', 'group' => 'Card colours'],
    'show_button'        => ['type' => 'checkbox', 'label' => 'Show redeem button', 'group' => 'Redeem button'],
    'button_text'        => ['type' => 'text',     'label' => 'Button text', 'group' => 'Redeem button'],
    'button_bg'          => ['type' => 'color',    'label' => 'Button background', 'group' => 'Redeem button'],
    'button_color'       => ['type' => 'color',    'label' => 'Button text colour', 'group' => 'Redeem button'],
    'show_expiry'        => ['type' => 'checkbox', 'label' => 'Show expiry date (when the card has one)', 'group' => 'Content'],
    'message_color'      => ['type' => 'color',    'label' => 'From / message text', 'group' => 'Content'],
    'additional_content' => ['type' => 'textarea', 'label' => 'Additional content (below the card)', 'group' => 'Content'],
    'additional_color'   => ['type' => 'color',    'label' => 'Additional content colour', 'group' => 'Content'],
    'show_pdf_link'      => ['type' => 'checkbox', 'label' => 'Show "view or print" PDF link', 'group' => 'PDF'],
    'pdf_link_text'      => ['type' => 'text',     'label' => 'PDF link text', 'group' => 'PDF'],
    'link_color'         => ['type' => 'color',    'label' => 'PDF link colour', 'group' => 'PDF'],
  ];
}

function xinc_pwgc_design_defaults(): array {
  $base = get_option('woocommerce_email_base_color', '#7f54b3');
  $text = get_option('woocommerce_email_text_color', '#3c3c3c');
  $defaults = [
    'name'               => 'Default',
    'title'              => '{site_title} Gift Card',
    'image_id'           => 0,
    'image_position'     => 'top',
    'image_max_width'    => 360,
    'card_bg'            => '#f7f7f7',
    'card_border'        => '#333333',
    'title_color'        => '#000000',
    'text_color'         => '#000000',
    'label_color'        => '#666666',
    'show_button'        => 1,
    'button_text'        => 'Redeem',
    'button_bg'          => $base,
    'button_color'       => '#ffffff',
    'show_expiry'        => 1,
    'message_color'      => $text,
    'additional_content' => '',
    'additional_color'   => $text,
    'show_pdf_link'      => 1,
    'pdf_link_text'      => 'View or print your gift card (PDF)',
    'link_color'         => '#3871ac',
  ];
  /** Brand the default design, e.g. from a theme. Only used before designs are first saved. */
  return apply_filters('xinc_pwgc_design_defaults', $defaults);
}

/**
 * The newest published gift card product. The free plugin's pwgc_get_gift_card_product()
 * returns null on admin screens, so query the product_type taxonomy directly.
 */
function xinc_pwgc_gift_card_product(): ?WC_Product {
  $ids = get_posts([
    'post_type'      => 'product',
    'post_status'    => 'publish',
    'posts_per_page' => 1,
    'fields'         => 'ids',
    'orderby'        => 'date',
    'order'          => 'DESC',
    'tax_query'      => [['taxonomy' => 'product_type', 'field' => 'slug', 'terms' => PWGC_PRODUCT_TYPE_SLUG]],
  ]);
  $product = $ids ? wc_get_product($ids[0]) : null;
  return $product instanceof WC_Product ? $product : null;
}

/** @return array<int,array> */
function xinc_pwgc_get_designs(): array {
  $designs = get_option(XINC_PWGC_DESIGNS_OPTION);
  if (!is_array($designs) || !$designs) {
    // First run: one default design using the voucher product's image, saved so it stays stable.
    $default = xinc_pwgc_design_defaults();
    $product = xinc_pwgc_gift_card_product();
    if ($product) {
      $default['image_id'] = (int) $product->get_image_id();
    }
    $designs = [0 => $default];
    add_option(XINC_PWGC_DESIGNS_OPTION, $designs, '', false);
  }
  $out = [];
  foreach ($designs as $id => $design) {
    $out[(int) $id] = wp_parse_args((array) $design, xinc_pwgc_design_defaults());
  }
  ksort($out);
  return $out;
}

function xinc_pwgc_get_design($id): array {
  $designs = xinc_pwgc_get_designs();
  $id = is_numeric($id) ? (int) $id : -1;
  if (!isset($designs[$id])) {
    $id = (int) array_key_first($designs);
  }
  return $designs[$id] + ['id' => $id];
}

function xinc_pwgc_sanitize_design(array $raw): array {
  $clean = [];
  foreach (xinc_pwgc_design_fields() as $key => $field) {
    $value = $raw[$key] ?? null;
    switch ($field['type']) {
      case 'checkbox':
        $clean[$key] = empty($value) ? 0 : 1;
        break;
      case 'color':
        $clean[$key] = sanitize_hex_color((string) $value) ?: xinc_pwgc_design_defaults()[$key];
        break;
      case 'image':
      case 'number':
        $clean[$key] = absint($value);
        break;
      case 'select':
        $clean[$key] = array_key_exists((string) $value, $field['options']) ? (string) $value : array_key_first($field['options']);
        break;
      case 'textarea':
        $clean[$key] = wp_kses_post((string) $value);
        break;
      default:
        $clean[$key] = sanitize_text_field((string) $value);
    }
  }
  if ($clean['name'] === '') {
    $clean['name'] = 'Untitled design';
  }
  return $clean;
}

/** Design IDs a product offers; always at least one valid ID. */
function xinc_pwgc_product_design_ids($product): array {
  $all = array_keys(xinc_pwgc_get_designs());
  $ids = $product instanceof WC_Product ? (array) $product->get_meta(XINC_PWGC_PRODUCT_DESIGNS) : [];
  $ids = array_values(array_intersect(array_map('intval', $ids), $all));
  return $ids ?: [$all[0]];
}

/* -------------------------------------------------------------------------
 * Rendering
 * ---------------------------------------------------------------------- */

/**
 * @param array  $design  From xinc_pwgc_get_design().
 * @param array  $data    number, amount, from, message, expiry (Y-m-d), redeem_url, pdf_url, price_args
 * @param string $context email | pdf | preview
 */
function xinc_pwgc_render_card(array $design, array $data, string $context = 'email'): string {
  $data = wp_parse_args($data, [
    'number'     => '',
    'amount'     => 0,
    'from'       => '',
    'message'    => '',
    'expiry'     => '',
    'redeem_url' => '',
    'pdf_url'    => '',
    'price_args' => [],
  ]);

  $expiry_text = $data['expiry'] ? date_i18n(wc_date_format(), strtotime($data['expiry'])) : '';
  $amount_text = html_entity_decode(wp_strip_all_tags(wc_price((float) $data['amount'], $data['price_args'])));

  $replace = [
    '{site_title}'      => wp_specialchars_decode(get_option('blogname'), ENT_QUOTES),
    '{amount}'          => $amount_text,
    '{gift_card_number}' => $data['number'],
    '{sender}'          => $data['from'],
    '{expiration_date}' => $expiry_text,
  ];

  $vars = [
    'design'      => $design,
    'data'        => $data,
    'context'     => $context,
    'title'       => strtr($design['title'], $replace),
    'button_text' => strtr($design['button_text'], $replace),
    'additional'  => strtr($design['additional_content'], $replace),
    'amount_html' => wc_price((float) $data['amount'], $data['price_args']),
    'expiry_text' => $design['show_expiry'] ? $expiry_text : '',
    'image_src'   => $design['image_position'] !== 'none' ? xinc_pwgc_design_image_src((int) $design['image_id'], $context) : '',
    'font'        => $context === 'pdf' ? "'DejaVu Sans', sans-serif" : "Helvetica, Arial, sans-serif",
  ];

  $template = xinc_pwgc_locate_template('card.php');
  if (!$template) {
    return '';
  }
  ob_start();
  (function () use ($template, $vars) {
    extract($vars, EXTR_SKIP);
    include $template;
  })();
  return (string) ob_get_clean();
}

/** Emails get a URL; PDFs get a data URI so dompdf never fetches over the network. */
function xinc_pwgc_design_image_src(int $attachment_id, string $context): string {
  if (!$attachment_id) {
    return '';
  }
  if ($context === 'pdf') {
    $file = get_attached_file($attachment_id);
    $type = $file ? wp_check_filetype($file)['type'] : '';
    if ($file && is_readable($file) && in_array($type, ['image/png', 'image/jpeg', 'image/gif'], true)) {
      return 'data:' . $type . ';base64,' . base64_encode((string) file_get_contents($file));
    }
    return '';
  }
  return (string) wp_get_attachment_image_url($attachment_id, 'large');
}

/** Sample data for previews. */
function xinc_pwgc_sample_card_data(array $overrides = []): array {
  return array_merge([
    'number'     => 'ABCD-EFGH-JKLM-NPQR',
    'amount'     => 50,
    'from'       => 'Your name',
    'message'    => '',
    'expiry'     => wp_date('Y-m-d', strtotime('+2 years')),
    'redeem_url' => home_url('/'),
    'pdf_url'    => '#',
  ], $overrides);
}

/** Wrap a rendered card in a minimal HTML document (previews and PDFs). */
function xinc_pwgc_card_document(string $card_html, string $context = 'preview'): string {
  $body_style = $context === 'pdf'
    ? 'margin:0;padding:40px 48px;'
    : 'margin:0;padding:24px;background:#f7f7f7;';
  return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . esc_html__('Gift card', 'xinc-pwgc-addons') . '</title></head>'
    . '<body style="' . $body_style . '"><div style="max-width:600px;margin:0 auto;">' . $card_html . '</div></body></html>';
}

/* -------------------------------------------------------------------------
 * Email
 * ---------------------------------------------------------------------- */

/**
 * Build [design, data] for the gift card email from the free plugin's item data object.
 */
function xinc_pwgc_email_context($item_data): array {
  $number = (string) ($item_data->gift_card_number ?? '');
  $card = null;
  if ($number !== '' && class_exists('PW_Gift_Card')) {
    $card = new PW_Gift_Card($number);
    if (!$card->get_id()) {
      $card = null;
    }
  }

  $order_item_id = $card ? (int) $card->get_original_order_item_id() : 0;
  $design_id = $order_item_id ? wc_get_order_item_meta($order_item_id, XINC_PWGC_DESIGN_ITEM_META, true) : '';
  if ($design_id === '' || $design_id === false) {
    $product = !empty($item_data->parent_product) ? $item_data->parent_product : ($item_data->product ?? null);
    $design_id = xinc_pwgc_product_design_ids($product)[0];
  }

  $is_preview = !empty($item_data->preview);
  $data = [
    'number'     => $number,
    'amount'     => (float) ($item_data->amount ?? 0),
    'from'       => (string) ($item_data->from ?? ''),
    'message'    => (string) ($item_data->message ?? ''),
    'expiry'     => $card ? (string) $card->get_expiration_date() : ($is_preview ? xinc_pwgc_sample_card_data()['expiry'] : ''),
    'redeem_url' => (string) ($item_data->redeem_url ?? ''),
    'pdf_url'    => $card && function_exists('xinc_pwgc_pdf_url') ? xinc_pwgc_pdf_url($number) : ($is_preview ? '#' : ''),
    'price_args' => (array) ($item_data->wc_price_args ?? []),
  ];

  return [xinc_pwgc_get_design($design_id), $data];
}

/* -------------------------------------------------------------------------
 * Product admin
 * ---------------------------------------------------------------------- */

function xinc_pwgc_designs_product_field(): void {
  global $product_object;
  if (!$product_object) {
    return;
  }
  $selected = xinc_pwgc_product_design_ids($product_object);
  echo '<div class="options_group show_if_' . esc_attr(PWGC_PRODUCT_TYPE_SLUG) . '">';
  echo '<fieldset class="form-field"><legend style="float:left;width:150px;margin:0 0 0 -150px;">' . esc_html__('Email designs', 'xinc-pwgc-addons') . '</legend>';
  echo '<ul class="wc-radios" style="margin:0;">';
  foreach (xinc_pwgc_get_designs() as $id => $design) {
    printf(
      '<li><label><input type="checkbox" name="%s[]" value="%d" %s> %s</label></li>',
      esc_attr(XINC_PWGC_PRODUCT_DESIGNS),
      (int) $id,
      checked(in_array($id, $selected, true), true, false),
      esc_html($design['name'])
    );
  }
  echo '</ul>';
  printf(
    '<p class="description" style="clear:both;">%s <a href="%s">%s</a></p>',
    esc_html__('Customers choose when more than one is ticked.', 'xinc-pwgc-addons'),
    esc_url(admin_url('admin.php?page=xinc-pwgc-designs')),
    esc_html__('Edit designs', 'xinc-pwgc-addons')
  );
  echo '</fieldset></div>';
}

function xinc_pwgc_designs_product_save($product): void {
  if (!xinc_pwgc_is_gift_card($product) || !isset($_POST[XINC_PWGC_PRODUCT_DESIGNS])) {
    return;
  }
  $ids = array_map('intval', (array) wp_unslash($_POST[XINC_PWGC_PRODUCT_DESIGNS]));
  $ids = array_values(array_intersect($ids, array_keys(xinc_pwgc_get_designs())));
  $product->update_meta_data(XINC_PWGC_PRODUCT_DESIGNS, $ids ?: [0]);
}

/* -------------------------------------------------------------------------
 * Product page
 * ---------------------------------------------------------------------- */

function xinc_pwgc_designs_render_picker(): void {
  global $product;
  if (!xinc_pwgc_is_gift_card($product)) {
    return;
  }
  $ids = xinc_pwgc_product_design_ids($product);
  if (count($ids) < 2) {
    printf('<input type="hidden" name="%s" value="%d">', esc_attr(XINC_PWGC_DESIGN_REQUEST), (int) $ids[0]);
    return;
  }
  $current = isset($_REQUEST[XINC_PWGC_DESIGN_REQUEST]) ? (int) $_REQUEST[XINC_PWGC_DESIGN_REQUEST] : $ids[0];
  if (!in_array($current, $ids, true)) {
    $current = $ids[0];
  }
  ?>
  <fieldset id="pwgc-design-picker" class="pwgc-field-container xinc-pwgc-field">
    <legend class="pwgc-label"><?php esc_html_e('Design', 'xinc-pwgc-addons'); ?></legend>
    <div class="xinc-pwgc-designs">
      <?php foreach ($ids as $id) :
        $design = xinc_pwgc_get_design($id);
        $thumb = $design['image_id'] ? wp_get_attachment_image_url((int) $design['image_id'], 'medium') : '';
        ?>
        <label class="xinc-pwgc-design">
          <input type="radio" class="xinc-pwgc-design__input" name="<?php echo esc_attr(XINC_PWGC_DESIGN_REQUEST); ?>" value="<?php echo (int) $id; ?>" <?php checked($current, $id); ?>>
          <span class="xinc-pwgc-design__swatch" style="background-color:<?php echo esc_attr($design['card_bg']); ?>;<?php echo $thumb ? 'background-image:url(' . esc_url($thumb) . ');' : ''; ?>"></span>
          <span class="xinc-pwgc-design__name"><?php echo esc_html($design['name']); ?></span>
        </label>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <?php
}

function xinc_pwgc_designs_render_preview(): void {
  global $product;
  if (!xinc_pwgc_is_gift_card($product)) {
    return;
  }
  ?>
  <button type="button" id="pwgc-preview-button" class="button xinc-pwgc-preview-button" data-product="<?php echo (int) $product->get_id(); ?>">
    <?php esc_html_e('Preview', 'xinc-pwgc-addons'); ?>
  </button>
  <dialog id="pwgc-preview-dialog" class="xinc-pwgc-dialog">
    <div class="xinc-pwgc-dialog__box">
      <iframe title="<?php esc_attr_e('Gift card preview', 'xinc-pwgc-addons'); ?>" class="xinc-pwgc-dialog__frame"></iframe>
      <div class="xinc-pwgc-dialog__actions">
        <form method="dialog"><button class="button"><?php esc_html_e('Close', 'xinc-pwgc-addons'); ?></button></form>
      </div>
    </div>
  </dialog>
  <script>
  (function () {
    var btn = document.getElementById('pwgc-preview-button');
    var dialog = document.getElementById('pwgc-preview-dialog');
    if (!btn || !dialog) return;
    var form = btn.closest('form.variations_form') || document.querySelector('form.variations_form');
    btn.addEventListener('click', function () {
      var fd = new FormData();
      var val = function (sel) { var el = form && form.querySelector(sel); return el ? el.value : ''; };
      var design = form && form.querySelector('[name="<?php echo esc_js(XINC_PWGC_DESIGN_REQUEST); ?>"]:checked, input[type=hidden][name="<?php echo esc_js(XINC_PWGC_DESIGN_REQUEST); ?>"]');
      var select = form && form.querySelector('[name="attribute_<?php echo esc_js(PWGC_DENOMINATION_ATTRIBUTE_SLUG); ?>"]');
      var custom = form && form.querySelector('[name="<?php echo esc_js(XINC_PWGC_AMOUNT_KEY); ?>"]');
      var amount = (custom && !custom.disabled && custom.value) ? custom.value : (select && select.selectedIndex > 0 ? select.options[select.selectedIndex].text : '');
      fd.append('action', 'xinc_pwgc_preview');
      fd.append('product_id', btn.dataset.product);
      fd.append('design', design ? design.value : '');
      fd.append('amount', amount);
      fd.append('from', val('#pwgc-from'));
      fd.append('message', val('#pwgc-message'));
      fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.text(); })
        .then(function (html) { dialog.querySelector('iframe').srcdoc = html; dialog.showModal(); });
    });
  })();
  </script>
  <?php
}

/* -------------------------------------------------------------------------
 * Cart / order
 * ---------------------------------------------------------------------- */

function xinc_pwgc_designs_cart_item_data($cart_item_data, $product_id, $variation_id) {
  $product = wc_get_product($product_id);
  if (!xinc_pwgc_is_gift_card($product)) {
    return $cart_item_data;
  }
  $ids = xinc_pwgc_product_design_ids($product);
  $requested = $_REQUEST[XINC_PWGC_DESIGN_REQUEST] ?? ($cart_item_data[XINC_PWGC_DESIGN_REQUEST] ?? $ids[0]);
  $requested = (int) $requested;
  $cart_item_data[XINC_PWGC_DESIGN_REQUEST] = in_array($requested, $ids, true) ? $requested : $ids[0];
  return $cart_item_data;
}

function xinc_pwgc_designs_cart_from_session($cart_item, $values) {
  if (isset($values[XINC_PWGC_DESIGN_REQUEST])) {
    $cart_item[XINC_PWGC_DESIGN_REQUEST] = (int) $values[XINC_PWGC_DESIGN_REQUEST];
  }
  return $cart_item;
}

function xinc_pwgc_designs_cart_display($item_data, $cart_item) {
  if (!isset($cart_item[XINC_PWGC_DESIGN_REQUEST])) {
    return $item_data;
  }
  $product = wc_get_product($cart_item['product_id'] ?? 0);
  if (count(xinc_pwgc_product_design_ids($product)) > 1) {
    $item_data[] = ['key' => __('Design', 'xinc-pwgc-addons'), 'value' => esc_html(xinc_pwgc_get_design($cart_item[XINC_PWGC_DESIGN_REQUEST])['name'])];
  }
  return $item_data;
}

function xinc_pwgc_designs_order_line_item($item, $cart_item_key, $cart_item): void {
  if (isset($cart_item[XINC_PWGC_DESIGN_REQUEST])) {
    $item->update_meta_data(XINC_PWGC_DESIGN_ITEM_META, (int) $cart_item[XINC_PWGC_DESIGN_REQUEST]);
  }
}

function xinc_pwgc_designs_order_again($cart_item_data, $item) {
  $id = $item->get_meta(XINC_PWGC_DESIGN_ITEM_META);
  if ($id !== '') {
    $cart_item_data[XINC_PWGC_DESIGN_REQUEST] = (int) $id;
  }
  return $cart_item_data;
}

/* -------------------------------------------------------------------------
 * Previews
 * ---------------------------------------------------------------------- */

/** Public product-page preview. Read-only, no nonce: product pages are page-cached. */
function xinc_pwgc_designs_ajax_preview(): void {
  $product = wc_get_product(absint($_POST['product_id'] ?? 0));
  if (!xinc_pwgc_is_gift_card($product)) {
    wp_die('', '', ['response' => 400]);
  }
  $ids = xinc_pwgc_product_design_ids($product);
  $design_id = (int) ($_POST['design'] ?? $ids[0]);
  if (!in_array($design_id, $ids, true)) {
    $design_id = $ids[0];
  }

  $amount = xinc_pwgc_parse_amount((string) ($_POST['amount'] ?? ''));
  $from = sanitize_text_field(wp_unslash($_POST['from'] ?? ''));
  $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

  $card = xinc_pwgc_render_card(
    xinc_pwgc_get_design($design_id),
    xinc_pwgc_sample_card_data([
      'amount'  => $amount ?: 0,
      'from'    => $from ?: get_option('blogname'),
      'message' => mb_substr($message, 0, 500),
      'expiry'  => xinc_pwgc_preview_expiry($product),
    ]),
    'preview'
  );

  nocache_headers();
  header('Content-Type: text/html; charset=utf-8');
  echo xinc_pwgc_card_document($card); // phpcs:ignore -- built from escaped template output.
  exit;
}

/** Admin designer live preview, using unsaved form values. */
function xinc_pwgc_designs_ajax_admin_preview(): void {
  check_ajax_referer('xinc_pwgc_admin_preview');
  if (!current_user_can('manage_woocommerce')) {
    wp_die('', '', ['response' => 403]);
  }
  $design = xinc_pwgc_sanitize_design((array) wp_unslash($_POST['design'] ?? []));
  $card = xinc_pwgc_render_card($design, xinc_pwgc_sample_card_data([
    'from'    => 'Alex',
    'message' => 'Happy birthday! Enjoy a day in the workshop.',
  ]), 'preview');

  header('Content-Type: text/html; charset=utf-8');
  echo xinc_pwgc_card_document($card); // phpcs:ignore
  exit;
}

function xinc_pwgc_preview_expiry($product): string {
  $days = function_exists('xinc_pwgc_expiry_days') ? xinc_pwgc_expiry_days($product) : 0;
  return $days > 0 ? wp_date('Y-m-d', strtotime('+' . $days . ' days')) : '';
}

/* -------------------------------------------------------------------------
 * Admin: WooCommerce → Gift Card Designs
 * ---------------------------------------------------------------------- */

function xinc_pwgc_designs_admin_menu(): void {
  $hook = add_submenu_page(
    'woocommerce',
    __('Gift Card Designs', 'xinc-pwgc-addons'),
    __('Gift Card Designs', 'xinc-pwgc-addons'),
    'manage_woocommerce',
    'xinc-pwgc-designs',
    'xinc_pwgc_designs_admin_page'
  );
  add_action('load-' . $hook, function () {
    wp_enqueue_media();
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script('wp-color-picker');
  });
}

function xinc_pwgc_designs_admin_url(array $args = []): string {
  return add_query_arg($args, admin_url('admin.php?page=xinc-pwgc-designs'));
}

function xinc_pwgc_designs_admin_page(): void {
  if (!current_user_can('manage_woocommerce')) {
    return;
  }
  $designs = xinc_pwgc_get_designs();
  $tab = sanitize_key($_GET['tab'] ?? 'designs');
  $editing = isset($_GET['design']) ? sanitize_key($_GET['design']) : (string) array_key_first($designs);
  $is_new = $editing === 'new';
  $design = $is_new ? xinc_pwgc_design_defaults() : ($designs[(int) $editing] ?? reset($designs));
  $design_id = $is_new ? 'new' : (isset($designs[(int) $editing]) ? (int) $editing : (int) array_key_first($designs));
  if ($is_new && isset($_GET['copy'], $designs[(int) $_GET['copy']])) {
    $design = $designs[(int) $_GET['copy']];
    $design['name'] .= ' (copy)';
  }
  ?>
  <div class="wrap">
    <h1><?php esc_html_e('Gift Card Designs', 'xinc-pwgc-addons'); ?></h1>

    <nav class="nav-tab-wrapper">
      <a class="nav-tab <?php echo $tab === 'designs' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(xinc_pwgc_designs_admin_url()); ?>"><?php esc_html_e('Designs', 'xinc-pwgc-addons'); ?></a>
      <a class="nav-tab <?php echo $tab === 'cards' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(xinc_pwgc_designs_admin_url(['tab' => 'cards'])); ?>"><?php esc_html_e('Card expiry', 'xinc-pwgc-addons'); ?></a>
    </nav>

    <?php
    if ($tab === 'cards') {
      do_action('xinc_pwgc_admin_cards_tab');
      echo '</div>';
      return;
    }

    if (!empty($_GET['saved'])) {
      echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Design saved.', 'xinc-pwgc-addons') . '</p></div>';
    }
    if (!empty($_GET['deleted'])) {
      echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Design deleted.', 'xinc-pwgc-addons') . '</p></div>';
    }
    ?>

    <p style="margin-top:16px;">
      <?php foreach ($designs as $id => $d) : ?>
        <a class="button <?php echo $design_id === $id ? 'button-primary' : ''; ?>" href="<?php echo esc_url(xinc_pwgc_designs_admin_url(['design' => $id])); ?>"><?php echo esc_html($d['name']); ?></a>
      <?php endforeach; ?>
      <a class="button <?php echo $is_new ? 'button-primary' : ''; ?>" href="<?php echo esc_url(xinc_pwgc_designs_admin_url(['design' => 'new'])); ?>">+ <?php esc_html_e('New design', 'xinc-pwgc-addons'); ?></a>
    </p>

    <div style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;">
      <form id="xinc-pwgc-design-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="flex:1 1 420px;max-width:560px;">
        <input type="hidden" name="action" value="xinc_pwgc_design_save">
        <input type="hidden" name="design_id" value="<?php echo esc_attr((string) $design_id); ?>">
        <?php wp_nonce_field('xinc_pwgc_design_save'); ?>

        <?php
        $group = null;
        foreach (xinc_pwgc_design_fields() as $key => $field) {
          if ($field['group'] !== $group) {
            if ($group !== null) {
              echo '</tbody></table>';
            }
            $group = $field['group'];
            echo '<h2 class="title">' . esc_html($group) . '</h2><table class="form-table" role="presentation"><tbody>';
          }
          xinc_pwgc_designs_admin_field($key, $field, $design[$key] ?? '');
        }
        echo '</tbody></table>';
        ?>

        <p class="description">
          <?php esc_html_e('Placeholders for the title, button and additional content:', 'xinc-pwgc-addons'); ?>
          <code>{site_title}</code> <code>{amount}</code> <code>{sender}</code> <code>{gift_card_number}</code> <code>{expiration_date}</code>
        </p>

        <p class="submit">
          <?php submit_button(__('Save design', 'xinc-pwgc-addons'), 'primary', 'submit', false); ?>
          <?php if (!$is_new) : ?>
            <a class="button" href="<?php echo esc_url(xinc_pwgc_designs_admin_url(['design' => 'new', 'copy' => $design_id])); ?>"><?php esc_html_e('Duplicate', 'xinc-pwgc-addons'); ?></a>
          <?php endif; ?>
        </p>
      </form>

      <div style="flex:1 1 420px;position:sticky;top:48px;">
        <h2 class="title"><?php esc_html_e('Preview', 'xinc-pwgc-addons'); ?></h2>
        <iframe id="xinc-pwgc-preview" title="<?php esc_attr_e('Design preview', 'xinc-pwgc-addons'); ?>" style="width:100%;height:720px;border:1px solid #dcdcde;background:#fff;"></iframe>

        <?php if (!$is_new && count($designs) > 1) : ?>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;" onsubmit="return confirm('<?php echo esc_js(__('Delete this design? Products using it fall back to their next design.', 'xinc-pwgc-addons')); ?>');">
            <input type="hidden" name="action" value="xinc_pwgc_design_delete">
            <input type="hidden" name="design_id" value="<?php echo (int) $design_id; ?>">
            <?php wp_nonce_field('xinc_pwgc_design_delete'); ?>
            <button class="button button-link-delete"><?php esc_html_e('Delete design', 'xinc-pwgc-addons'); ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <script>
  jQuery(function ($) {
    var form = $('#xinc-pwgc-design-form');
    var frame = document.getElementById('xinc-pwgc-preview');
    var timer;
    function refresh() {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var data = form.serializeArray().filter(function (f) { return f.name.indexOf('design[') === 0; });
        data.push({ name: 'action', value: 'xinc_pwgc_admin_preview' });
        data.push({ name: '_ajax_nonce', value: <?php echo wp_json_encode(wp_create_nonce('xinc_pwgc_admin_preview')); ?> });
        $.post(ajaxurl, $.param(data), function (html) { frame.srcdoc = html; });
      }, 250);
    }
    form.on('input change', refresh);
    $('.xinc-pwgc-color').wpColorPicker({ change: refresh, clear: refresh });

    $('.xinc-pwgc-image-pick').on('click', function (e) {
      e.preventDefault();
      var wrap = $(this).closest('td');
      var media = wp.media({ title: 'Choose image', library: { type: 'image' }, multiple: false });
      media.on('select', function () {
        var a = media.state().get('selection').first().toJSON();
        wrap.find('input[type=hidden]').val(a.id);
        wrap.find('img').attr('src', (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url)).show();
        refresh();
      });
      media.open();
    });
    $('.xinc-pwgc-image-clear').on('click', function (e) {
      e.preventDefault();
      var wrap = $(this).closest('td');
      wrap.find('input[type=hidden]').val('0');
      wrap.find('img').hide();
      refresh();
    });
    refresh();
  });
  </script>
  <?php
}

function xinc_pwgc_designs_admin_field(string $key, array $field, $value): void {
  $name = 'design[' . $key . ']';
  $id = 'xinc-pwgc-' . $key;
  echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($field['label']) . '</label></th><td>';
  switch ($field['type']) {
    case 'color':
      printf('<input type="text" class="xinc-pwgc-color" id="%s" name="%s" value="%s">', esc_attr($id), esc_attr($name), esc_attr($value));
      break;
    case 'checkbox':
      printf('<input type="hidden" name="%s" value="0"><input type="checkbox" id="%s" name="%s" value="1" %s>', esc_attr($name), esc_attr($id), esc_attr($name), checked((int) $value, 1, false));
      break;
    case 'number':
      printf('<input type="number" class="small-text" min="0" id="%s" name="%s" value="%d">', esc_attr($id), esc_attr($name), (int) $value);
      break;
    case 'textarea':
      printf('<textarea class="large-text" rows="4" id="%s" name="%s">%s</textarea>', esc_attr($id), esc_attr($name), esc_textarea((string) $value));
      break;
    case 'select':
      printf('<select id="%s" name="%s">', esc_attr($id), esc_attr($name));
      foreach ($field['options'] as $opt => $label) {
        printf('<option value="%s" %s>%s</option>', esc_attr($opt), selected($value, $opt, false), esc_html($label));
      }
      echo '</select>';
      break;
    case 'image':
      $src = $value ? wp_get_attachment_image_url((int) $value, 'medium') : '';
      printf('<input type="hidden" id="%s" name="%s" value="%d">', esc_attr($id), esc_attr($name), (int) $value);
      printf('<img src="%s" alt="" style="max-width:200px;height:auto;display:%s;margin-bottom:8px;"><br>', esc_url((string) $src), $src ? 'block' : 'none');
      echo '<button class="button xinc-pwgc-image-pick">' . esc_html__('Choose image', 'xinc-pwgc-addons') . '</button> ';
      echo '<button class="button-link xinc-pwgc-image-clear">' . esc_html__('Remove', 'xinc-pwgc-addons') . '</button>';
      break;
    default:
      printf('<input type="text" class="regular-text" id="%s" name="%s" value="%s">', esc_attr($id), esc_attr($name), esc_attr((string) $value));
  }
  if (!empty($field['help'])) {
    echo '<p class="description">' . esc_html($field['help']) . '</p>';
  }
  echo '</td></tr>';
}

function xinc_pwgc_designs_admin_save(): void {
  check_admin_referer('xinc_pwgc_design_save');
  if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Sorry, you are not allowed to do that.', 'xinc-pwgc-addons'), 403);
  }
  $designs = xinc_pwgc_get_designs();
  $design = xinc_pwgc_sanitize_design((array) wp_unslash($_POST['design'] ?? []));
  $raw_id = sanitize_key(wp_unslash($_POST['design_id'] ?? 'new'));
  $id = ($raw_id === 'new' || !isset($designs[(int) $raw_id])) ? (max(array_keys($designs)) + 1) : (int) $raw_id;

  $designs[$id] = $design;
  update_option(XINC_PWGC_DESIGNS_OPTION, $designs, false);

  wp_safe_redirect(xinc_pwgc_designs_admin_url(['design' => $id, 'saved' => 1]));
  exit;
}

function xinc_pwgc_designs_admin_delete(): void {
  check_admin_referer('xinc_pwgc_design_delete');
  if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Sorry, you are not allowed to do that.', 'xinc-pwgc-addons'), 403);
  }
  $designs = xinc_pwgc_get_designs();
  $id = (int) ($_POST['design_id'] ?? -1);
  if (isset($designs[$id]) && count($designs) > 1) {
    unset($designs[$id]);
    update_option(XINC_PWGC_DESIGNS_OPTION, $designs, false);
  }
  wp_safe_redirect(xinc_pwgc_designs_admin_url(['deleted' => 1]));
  exit;
}
