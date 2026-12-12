<?php
/**
 * Gift card body, shared by the email, the PDF and previews.
 * Table layout with inline styles so it survives email clients and dompdf.
 *
 * @var array  $design       Design settings (see xinc_pwgc_design_fields()).
 * @var array  $data         number, amount, from, message, expiry, redeem_url, pdf_url
 * @var string $context      email | pdf | preview
 * @var string $title        Title with placeholders applied.
 * @var string $button_text  Button text with placeholders applied.
 * @var string $additional   Additional content with placeholders applied.
 * @var string $amount_html  Formatted amount (wc_price markup).
 * @var string $expiry_text  Formatted expiry date, or '' to hide.
 * @var string $image_src    Image URL or data URI, or ''.
 * @var string $font         Font stack.
 */

defined('ABSPATH') || exit;

$label_style = 'font-size:12px;line-height:1.4;letter-spacing:0.04em;text-transform:uppercase;color:' . esc_attr($design['label_color']) . ';';
$value_style = 'color:' . esc_attr($design['text_color']) . ';';
$pad = 'padding:0 28px;';
$img_width = max(40, (int) $design['image_max_width']);
if ($context === 'pdf') {
  $img_width = min($img_width, 320); // Keep the whole voucher on one A4 page.
}
?>
<div style="font-family:<?php echo esc_attr($font); ?>;color:<?php echo esc_attr($design['message_color']); ?>;">

  <?php if ($image_src && $design['image_position'] === 'top') : ?>
    <div style="text-align:center;margin:0 0 24px;">
      <img src="<?php echo $context === 'pdf' ? esc_attr($image_src) : esc_url($image_src); ?>" alt="" style="display:inline-block;max-width:100%;width:<?php echo (int) $img_width; ?>px;height:auto;border:0;">
    </div>
  <?php endif; ?>

  <?php if ($data['from'] !== '') : ?>
    <p style="margin:0 0 8px;font-size:15px;">
      <?php esc_html_e('From', 'xinc-pwgc-addons'); ?>: <strong><?php echo esc_html($data['from']); ?></strong>
    </p>
  <?php endif; ?>

  <?php if ($data['message'] !== '') : ?>
    <p style="margin:0 0 24px;font-size:15px;line-height:1.5;"><?php echo nl2br(esc_html($data['message'])); ?></p>
  <?php endif; ?>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
         style="width:100%;page-break-inside:avoid;border-collapse:separate;background-color:<?php echo esc_attr($design['card_bg']); ?>;border:1px solid <?php echo esc_attr($design['card_border']); ?>;border-radius:16px;">
    <tr><td style="height:24px;line-height:24px;font-size:1px;">&nbsp;</td></tr>

    <?php if ($image_src && $design['image_position'] === 'inside') : ?>
      <tr><td style="<?php echo $pad; ?>text-align:center;padding-bottom:12px;">
        <img src="<?php echo $context === 'pdf' ? esc_attr($image_src) : esc_url($image_src); ?>" alt="" style="display:inline-block;max-width:100%;width:<?php echo (int) min($img_width, 240); ?>px;height:auto;border:0;">
      </td></tr>
    <?php endif; ?>

    <?php if ($title !== '') : ?>
      <tr><td style="<?php echo $pad; ?>text-align:center;font-size:24px;line-height:1.3;font-weight:bold;color:<?php echo esc_attr($design['title_color']); ?>;padding-bottom:20px;">
        <?php echo esc_html($title); ?>
      </td></tr>
    <?php endif; ?>

    <tr><td style="<?php echo $pad; ?>padding-bottom:16px;">
      <div style="<?php echo $label_style; ?>"><?php esc_html_e('Amount', 'xinc-pwgc-addons'); ?></div>
      <div style="<?php echo $value_style; ?>font-size:36px;line-height:1.1;font-weight:bold;"><?php echo wp_kses_post($amount_html); ?></div>
    </td></tr>

    <tr><td style="<?php echo $pad; ?>padding-bottom:16px;">
      <div style="<?php echo $label_style; ?>"><?php esc_html_e('Gift card number', 'xinc-pwgc-addons'); ?></div>
      <div style="<?php echo $value_style; ?>font-family:'Courier New',Courier,monospace;font-size:20px;font-weight:bold;letter-spacing:0.05em;"><?php echo esc_html($data['number']); ?></div>
    </td></tr>

    <?php if ($expiry_text !== '') : ?>
      <tr><td style="<?php echo $pad; ?>padding-bottom:16px;">
        <div style="<?php echo $label_style; ?>"><?php esc_html_e('Valid until', 'xinc-pwgc-addons'); ?></div>
        <div style="<?php echo $value_style; ?>font-size:16px;"><?php echo esc_html($expiry_text); ?></div>
      </td></tr>
    <?php endif; ?>

    <?php if ($design['show_button'] && $data['redeem_url'] !== '') : ?>
      <tr><td style="<?php echo $pad; ?>padding-top:4px;padding-bottom:4px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
          <td style="background-color:<?php echo esc_attr($design['button_bg']); ?>;border-radius:999px;padding:12px 28px;">
            <a href="<?php echo esc_url($data['redeem_url']); ?>" style="color:<?php echo esc_attr($design['button_color']); ?>;font-size:16px;font-weight:bold;text-decoration:none;display:inline-block;">
              <?php echo esc_html($button_text); ?>
            </a>
          </td>
        </tr></table>
      </td></tr>
    <?php endif; ?>

    <tr><td style="height:24px;line-height:24px;font-size:1px;">&nbsp;</td></tr>
  </table>

  <?php if ($additional !== '') : ?>
    <div style="margin:24px 0 0;font-size:14px;line-height:1.5;color:<?php echo esc_attr($design['additional_color']); ?>;">
      <?php echo wpautop(wp_kses_post($additional)); ?>
    </div>
  <?php endif; ?>

  <?php if ($context !== 'pdf' && $design['show_pdf_link'] && $data['pdf_url'] !== '') : ?>
    <p style="margin:24px 0 0;text-align:center;font-size:14px;">
      <a href="<?php echo esc_url($data['pdf_url']); ?>" target="_blank" style="color:<?php echo esc_attr($design['link_color']); ?>;"><?php echo esc_html($design['pdf_link_text']); ?></a>
    </p>
  <?php endif; ?>

</div>
