# Release Notes for Gift Voucher Desk

## 1.0.0 - 2026-12-28

### Added
- Gift voucher desk widget (`craft.giftVoucherDesk.render()`) for
  restaurants, cafés, bakeries, salons and spas: fixed-price and
  custom-amount vouchers (min/max/step), occasions, personal messages,
  quantity caps, sold-out and featured toggles — without Craft Commerce.
- Bonus-value tiers (highest tier reached applies; bonus is extra voucher
  value, amount payable stays the subtotal), delivery by email / print /
  collect, send-date scheduling with horizon, and month-end-safe expiry
  dates with per-voucher validity overrides.
- Live voucher preview card with print styles, order summary, deterministic
  enquiry reference, and WhatsApp / email / print enquiry buttons. The
  plugin takes no payment and generates or redeems no voucher codes — the
  business confirms payment and issues the code itself. No visitor data
  stored, no external requests; dependency-free JS mirrors the tested PHP
  logic.
- Control-panel settings with validated JSON for vouchers and bonus tiers.
- Server-side `craft.giftVoucherDesk.order()` and `config()` for custom
  templates, with identical validation to the widget.
