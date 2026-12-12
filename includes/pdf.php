<?php
/**
 * Printable PDF gift cards (replaces PW Gift Cards Pro's "View or print your gift card").
 *
 * The email links to /?xinc_pwgc_pdf=<number>&k=<signature>. The signature is an HMAC of the
 * card number with the site's auth salt, so links can't be guessed from a number alone.
 * Rendering uses dompdf, bundled in this plugin's vendor/ (see bin/build.sh).
 */

defined('ABSPATH') || exit;

const XINC_PWGC_PDF_QUERY = 'xinc_pwgc_pdf';

add_action('xinc_pwgc_free_loaded', function () {
  add_action('template_redirect', 'xinc_pwgc_pdf_maybe_render', 0);
});

function xinc_pwgc_pdf_signature(string $number): string {
  return substr(hash_hmac('sha256', 'gift-card-pdf|' . $number, wp_salt('auth')), 0, 32);
}

function xinc_pwgc_pdf_url(string $number): string {
  return add_query_arg(
    [XINC_PWGC_PDF_QUERY => rawurlencode($number), 'k' => xinc_pwgc_pdf_signature($number)],
    home_url('/')
  );
}

/** Build card data for a stored gift card from its original order item. */
function xinc_pwgc_card_data_from_number(string $number): ?array {
  $card = new PW_Gift_Card($number);
  if (!$card->get_id()) {
    return null;
  }

  $item_id = (int) $card->get_original_order_item_id();
  $amount = $item_id ? (float) wc_get_order_item_meta($item_id, PWGC_AMOUNT_META_KEY, true) : 0;
  if ($amount <= 0) {
    $amount = (float) $card->get_balance();
  }

  $design_id = $item_id ? wc_get_order_item_meta($item_id, XINC_PWGC_DESIGN_ITEM_META, true) : '';
  if ($design_id === '' || $design_id === false) {
    $design_id = xinc_pwgc_product_design_ids(xinc_pwgc_gift_card_product())[0];
  }

  $redeem_url = add_query_arg('pw_gift_card_number', rawurlencode($card->get_number()), get_permalink(wc_get_page_id('shop')) ?: home_url('/'));

  return [
    'design' => xinc_pwgc_get_design($design_id),
    'data'   => [
      'number'     => $card->get_number(),
      'amount'     => $amount,
      'from'       => $item_id ? (string) wc_get_order_item_meta($item_id, PWGC_FROM_META_KEY, true) : '',
      'message'    => $item_id ? (string) wc_get_order_item_meta($item_id, PWGC_MESSAGE_META_KEY, true) : '',
      'expiry'     => (string) $card->get_expiration_date(),
      'redeem_url' => $redeem_url,
      'pdf_url'    => '',
    ],
  ];
}

function xinc_pwgc_pdf_maybe_render(): void {
  if (!isset($_GET[XINC_PWGC_PDF_QUERY])) {
    return;
  }

  // Never let LiteSpeed or any page cache keep a copy.
  if (!defined('DONOTCACHEPAGE')) {
    define('DONOTCACHEPAGE', true);
  }
  do_action('litespeed_control_set_nocache', 'gift card pdf');
  nocache_headers();
  header('X-Robots-Tag: noindex, nofollow', true);

  $number = sanitize_text_field(wp_unslash($_GET[XINC_PWGC_PDF_QUERY]));
  $sig = sanitize_text_field(wp_unslash($_GET['k'] ?? ''));

  if ($number === '' || !hash_equals(xinc_pwgc_pdf_signature($number), $sig)) {
    wp_die(esc_html__('This gift card link is not valid.', 'xinc-pwgc-addons'), '', ['response' => 404]);
  }

  $card = xinc_pwgc_card_data_from_number($number);
  if (!$card) {
    wp_die(esc_html__('This gift card could not be found.', 'xinc-pwgc-addons'), '', ['response' => 404]);
  }

  $html = xinc_pwgc_card_document(xinc_pwgc_render_card($card['design'], $card['data'], 'pdf'), 'pdf');
  $pdf = xinc_pwgc_html_to_pdf($html);
  if ($pdf === null) {
    // No PDF library (e.g. vendor/ not deployed): still let them print the HTML version.
    header('Content-Type: text/html; charset=utf-8');
    echo $html; // phpcs:ignore -- built from escaped template output.
    exit;
  }

  $filename = 'gift-card-' . sanitize_file_name(substr($number, -4)) . '.pdf';
  header('Content-Type: application/pdf');
  header('Content-Disposition: inline; filename="' . $filename . '"');
  header('Content-Length: ' . strlen($pdf));
  echo $pdf; // phpcs:ignore
  exit;
}

/** @return string|null PDF bytes, or null if dompdf isn't available. */
function xinc_pwgc_html_to_pdf(string $html): ?string {
  $autoload = XINC_PWGC_DIR . 'vendor/autoload.php';
  if (!is_readable($autoload)) {
    return null;
  }
  require_once $autoload;
  if (!class_exists(\Dompdf\Dompdf::class)) {
    return null;
  }

  // Font metrics cache must be writable; keep it in uploads, not the plugin folder.
  $cache = trailingslashit(wp_upload_dir()['basedir']) . 'xinc-pwgc-dompdf';
  if (!is_dir($cache)) {
    wp_mkdir_p($cache);
  }

  $options = new \Dompdf\Options();
  $options->set('isRemoteEnabled', false);   // Images are inlined as data URIs.
  $options->set('isPhpEnabled', false);
  $options->set('defaultFont', 'DejaVu Sans');
  $options->set('fontCache', $cache);
  $options->set('tempDir', get_temp_dir());
  $options->setChroot([XINC_PWGC_DIR]);

  $dompdf = new \Dompdf\Dompdf($options);
  $dompdf->loadHtml($html, 'UTF-8');
  $dompdf->setPaper('A4', 'portrait');
  $dompdf->render();
  return $dompdf->output();
}
