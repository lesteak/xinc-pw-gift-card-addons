# Xinc PW WooCommerce Gift Card Addons

Adds features that are otherwise only in PW WooCommerce Gift Cards **Pro** to the free
[PW WooCommerce Gift Cards](https://wordpress.org/plugins/pw-woocommerce-gift-cards/) plugin.

Requires WooCommerce and the free PW WooCommerce Gift Cards plugin. Does nothing while Pro is active,
so it can be installed before swapping Pro out.

## Features

| Feature | Where |
|---|---|
| **Custom amounts**: an "Other amount" choice with min/max | Product → General: *Allow custom amount*, min, max |
| **Email designs**: multiple designs, image, colours, button, extra content, live preview | WooCommerce → Gift Card Designs |
| **Design choice**: per product; customer picks when more than one is offered | Product → General: *Email designs* |
| **Preview button** on the product page | Automatic |
| **Expiry dates**: "expires after N days", shown in the email, enforced at redemption | Product → General: *Expires after (days)* |
| **Change a card's expiry** | WooCommerce → Gift Card Designs → Card expiry |
| **PDF gift card**: signed "view or print" link in the email | Design → PDF |

Uses Pro's meta keys (`_pwgc_custom_amount_*`, `_pwgc_expire_days`, `_pwgc_email_design_ids`) and
Pro's `?pw_gift_cards_custom_amount=` request key, so a site moving off Pro keeps its product settings and links.

## Customising from a theme

- **Card markup:** copy `templates/card.php` to `<theme>/xinc-pwgc/card.php`.
- **Email templates:** a theme's `woocommerce/emails/customer-pw-gift-card.php` (and `plain/`) still wins.
- **Default design branding:** `add_filter('xinc_pwgc_design_defaults', fn($d) => array_merge($d, [...]));`
  This applies only until designs are first saved.
- **Product page styles:** restyle the `.xinc-pwgc-*` classes, or drop the bundled CSS with
  `add_filter('xinc_pwgc_load_frontend_css', '__return_false');`
- **Helper:** `xinc_pwgc_other_amount_label()` gives the "Other amount" label, e.g. to build a link
  that pre-selects it: `?attribute_gift-card-amount=other-amount&pw_gift_cards_custom_amount=50`.

## Building

PDFs use [dompdf](https://github.com/dompdf/dompdf), installed with Composer into `vendor/`
(gitignored). To make an installable zip that includes it:

```sh
bin/build.sh   # → dist/xinc-pw-gift-card-addons-<version>.zip
```

Upload the zip under Plugins → Add New → Upload Plugin. Without `vendor/`, the PDF link falls back
to a printable HTML page.

## Notes

- The free plugin renames any £0 variation when amounts are saved; this plugin puts the
  "Other amount" variation back automatically.
- The free plugin's own *Email Designer* colour settings are ignored once this plugin's designs are in use.
- Not included from Pro: scheduled delivery dates, reloading, physical cards.
