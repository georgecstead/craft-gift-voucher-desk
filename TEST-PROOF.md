# Deep testing proof — Gift Voucher Desk 1.0.0 (2026-12-28)

- Unit tests: PHP `tests/run.php` **103/103 pass** (config validation edge
  cases, fixed/custom amounts, step alignment from min, bonus tier
  boundaries incl. exact-threshold and highest-tier-wins, rounding to 2dp,
  expiry month-end clamping incl. leap year, sendDate past/horizon
  boundary, quantity caps, sold out, email-delivery validation, reference
  determinism, money formatting, WhatsApp/mailto presence/absence,
  wrong-type/huge/invalid-date input with no exceptions, XSS-ish strings
  raw in plain-text enquiry and URL-encoded in links).
  JS `tests/run.js` **60/60 pass** (same fixture, parity with PHP;
  reference hash verified identical: `GV-20261228-9273` on both sides).
- `php -l` clean on all 6 PHP files.
- Live install: real Craft CMS 5 + MariaDB harness
  (~/workspace/live-test/craft-site). Note: the harness database had been
  wiped since the previous plugin test (no `craft_test` DB / `livetest`
  user); recreated both from the site's own `.env`, reinstalled Craft
  (project config reinstalled the existing 3 plugins), added the composer
  path repo (`COMPOSER_ALLOW_SUPERUSER=1` needed for the Craft plugin
  installer to regenerate `vendor/craftcms/plugins.php`), then
  `php craft plugin/install gift-voucher-desk` success. `plugin/list`:
  Gift Voucher Desk 1.0.0 Installed/Enabled Yes, alongside Servings Quote
  1.1.1 / Preorder Slots 1.0.1 / Allergen Menu Board 1.0.0.
- Settings: validate=yes; `savePluginSettings=ok` and persistence verified
  in a fresh process (businessName/WhatsApp/email read back — console
  scripts must flush Craft's deferred project-config write);
  invalid `vouchersJson` rejected by validation; CP settings template
  rendered 10,557 bytes with `vouchersJson` field.
- Server-side order inside Craft (variable): custom $50 × 2 → ok=1,
  subtotal=100, bonus=10, payable=100, value=110, expiry=2027-12-28,
  ref=GV-20261228-4803, WhatsApp URL digits-only; off-step $12 rejected
  with a clear error.
- Front end (php built-in server, temporary template section, restored
  byte-exact afterwards): HTTP 200, 29,474 bytes; widget rendered with all
  3 default vouchers, occasions, honest "no payment is taken here" note,
  live preview with saved business name, WhatsApp + email + print buttons,
  CSS+JS assets enqueued; Twig `order()` 2 × Afternoon Tea → ok=1
  subtotal=90 payable=90 expiry=2027-12-28 ref=GV-20261228-1A01.
- Existing plugins unaffected: Servings Quote calc ok=1 total=1050
  deposit=315 on the same page; Allergen Menu Board "Showing 4 of 4
  dishes".
- Security/privacy: no external requests, no visitor data stored, no
  payment taken, no voucher codes generated/redeemed (stated in README,
  widget, settings and every enquiry), JS renders visitor text with
  `textContent` only, config JSON attribute-escaped in widget, enquiry
  links URL-encoded.
- Not tested: real browser click-through of the JS widget (logic covered
  by Node parity tests + server render; no browser in this run), Craft 4
  (declared ^5.0.0 only), screenshots (none claimed), actual WhatsApp/email
  delivery (links only, by design).
