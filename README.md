# Gift Voucher Desk for Craft CMS

A gift voucher desk for restaurants, cafés, bakeries, salons and spas —
**without Craft Commerce**. Visitors build a voucher order on your site and
send it to you as a WhatsApp, email or print enquiry; you confirm payment
your usual way (bank transfer, payment link, in store) and issue the voucher
code yourself.

**Honest scope, up front:** this plugin takes **no payment**, generates and
redeems **no voucher codes**, stores **no visitor data** and makes **no
external requests**. It is an enquiry builder with a polished live preview —
not a checkout and not a voucher ledger. If you need online card payment and
automatic code redemption, you need Craft Commerce or a dedicated voucher
service; if you sell vouchers by phone, DM and email today, this gives that
process a proper front door.

Store price: **$39 + $15/yr** renewal on the Craft Plugin Store.

## Features

- Fixed-price vouchers (e.g. "Afternoon Tea for Two", "60-Minute Treatment")
  and custom-amount vouchers with min/max/step rules.
- Bonus-value tiers: spend over a threshold and the voucher is worth extra
  (e.g. orders over $100 get +10% value) — the amount payable stays the
  subtotal, the bonus is extra voucher value.
- Occasions (Birthday, Anniversary, Thank you…), personal message,
  recipient/sender names, quantity limits, sold-out and featured toggles.
- Delivery by email, print-at-home or collect-in-store; email delivery
  requires a valid recipient email.
- Send-date scheduling with a configurable horizon, and validity periods
  (per-voucher override) with month-end-safe expiry dates
  (31 Jan + 1 month = 28/29 Feb, never 3 Mar).
- Live voucher preview card with print styles, order summary, and a
  deterministic enquiry reference (`GV-20261228-9273`) your customer can
  quote when they pay. The reference is **not** a voucher code.
- One-tap enquiry buttons: WhatsApp (`wa.me`), email (`mailto:`) and print —
  each hidden automatically when not configured.
- Control-panel settings with validated JSON for vouchers and bonus tiers,
  so agencies can version them in project config.
- Server-side `craft.giftVoucherDesk.order()` with exactly the same rules
  as the frontend widget (PHP and JS logic are mirror-tested).
- Dependency-free frontend JS/CSS; all visitor text is rendered with
  `textContent`, never as HTML.

## Requirements

- Craft CMS 5.0+
- PHP 8.2+

## Installation

Install from the Craft Plugin Store, or with Composer:

```bash
composer require georgecstead/craft-gift-voucher-desk
php craft plugin/install gift-voucher-desk
```

## Setup

1. Go to **Settings → Plugins → Gift Voucher Desk**.
2. Set your business name, currency, WhatsApp number and/or contact email.
3. Edit the **Vouchers (JSON)** list. `price` is a fixed number, or `null`
   for a custom-amount voucher:

   ```json
   [
     {"id":"afternoon-tea-for-two","name":"Afternoon Tea for Two",
      "description":"Sandwiches, scones and cakes for two","price":45,
      "occasions":["Birthday","Anniversary","Thank you"],"featured":true},
     {"id":"choose-your-amount","name":"Choose Your Amount",
      "description":"A voucher for any amount","price":null}
   ]
   ```

4. Optionally set bonus tiers, e.g. `[{"threshold":100,"bonusPercent":10}]`
   means orders of $100+ carry 10% extra voucher value.
5. Add the widget to any template:

   ```twig
   {{ craft.giftVoucherDesk.render() }}
   ```

   Options: `heading`, `intro`, `idPrefix`.

## Worked example

With the default settings (custom amounts $10–$250 in $5 steps, bonus tier
$100 → +10%, 12-month validity), a visitor orders **2 × $50 custom-amount
vouchers** for Sam, from Alex, for a birthday, collect in store, send date
28 December 2026:

- Subtotal: **$100.00**
- Bonus value (+10%): **+$10.00**
- Total voucher value: **$110.00**
- **Total to pay: $100.00** (the bonus is extra value, not a discount)
- Valid until: **28 December 2027**
- Enquiry reference: `GV-20261228-XXXX`, quoted by the customer when paying

The enquiry arrives on your WhatsApp/email with every detail plus the line:
*"This is an enquiry only — no payment has been taken and no voucher code has
been issued. [Your business] will confirm payment and issue the voucher
code."* You take payment your usual way, then send the customer your own
voucher code.

Server-side, the same calculation is available in Twig:

```twig
{% set enquiry = craft.giftVoucherDesk.order({
    voucherId: 'choose-your-amount', amount: 50, quantity: 2,
    recipientName: 'Sam', senderName: 'Alex', occasion: 'Birthday',
    delivery: 'collect', sendDate: '2026-12-28'
}) %}
{% if enquiry.ok %}
    Total to pay: {{ enquiry.totalPayable }} · Reference: {{ enquiry.reference }}
{% endif %}
```

`craft.giftVoucherDesk.config()` returns the full settings array for custom
templates.

## FAQ

**Does it take card payments?**
No. There is no checkout and no payment gateway. The visitor sends an order
enquiry; you confirm payment however you normally do (bank transfer, your
existing payment link, cash/card in store) and then issue the code.

**Does it generate or redeem voucher codes?**
No. The `GV-…` reference identifies the enquiry so the customer can quote it
when paying — it is not a redeemable code. You issue and track your own
codes, exactly as you do today.

**Why not just use Craft Commerce?**
If you already run Commerce, use it. This plugin is for the many hospitality
and salon sites on Craft that don't: no Commerce licence, no gateway setup,
no product catalogue to maintain — just vouchers and enquiries.

**Is visitor data stored anywhere?**
No. Nothing is written to the database, no cookies are set by the widget,
and the only outbound links are the `wa.me` / `mailto:` enquiry buttons the
visitor chooses to tap.

**Can I run promotions like "buy $100, get $110"?**
Yes — bonus tiers. The highest tier the subtotal reaches applies, and the
enquiry and preview show the bonus value and total voucher value separately
from the amount payable.

**What stops silly orders?**
Custom amounts are bounded by your min/max/step, quantities are capped,
send dates can't be in the past or beyond your scheduling horizon, sold-out
vouchers can't be ordered, and every field is validated identically in PHP
and JS.

## Support

Issues and feature requests: https://github.com/georgecstead/craft-gift-voucher-desk/issues

## License

Proprietary — see [LICENSE.md](LICENSE.md) (the Craft License). One licence
per production site.

---

*AI-assistance disclosure: this plugin was built with AI assistance and
deep-tested before release — PHP and JS unit suites with edge cases plus a
live Craft CMS 5 install/render test (see TEST-PROOF.md).*
