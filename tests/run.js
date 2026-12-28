'use strict';
// Standalone unit tests: node tests/run.js (parity with tests/run.php).
const gvd = require('../src/assets/dist/gift-voucher-desk.js');

let pass = 0;
let fail = 0;
function check(label, cond) {
  if (cond) pass++;
  else { fail++; console.log('FAIL: ' + label); }
}
function eq(label, got, want) {
  check(label + ' (got ' + JSON.stringify(got) + ', want ' + JSON.stringify(want) + ')', got === want);
}

function config(overrides) {
  return Object.assign({
    businessName: 'The Corner Café',
    currencySymbol: '$',
    currencyCode: 'USD',
    whatsappNumber: '+1 (555) 010-2030',
    contactEmail: 'hello@example.com',
    expiryMonths: 12,
    maxQuantity: 10,
    scheduleHorizonDays: 90,
    customAmount: { enabled: true, min: 10, max: 250, step: 5 },
    bonusTiers: [{ threshold: 100, bonusPercent: 10 }, { threshold: 200, bonusPercent: 15 }],
    deliveryMethods: ['email', 'print', 'collect'],
    termsText: 'Issued after payment is confirmed.',
    vouchers: [
      { id: 'afternoon-tea-for-two', name: 'Afternoon Tea for Two', description: 'Tea for two', price: 45, occasions: ['Birthday', 'Thank you'], featured: true },
      { id: 'sixty-minute-treatment', name: '60-Minute Treatment', description: 'One hour', price: 60, validityMonths: 6, occasions: ['Birthday'] },
      { id: 'choose-your-amount', name: 'Choose Your Amount', description: 'Any amount', price: null, occasions: [] },
      { id: 'sold-out-special', name: 'Sold Out Special', description: 'Gone', price: 30, soldOut: true }
    ]
  }, overrides || {});
}
function input(overrides) {
  return Object.assign({
    voucherId: 'afternoon-tea-for-two', quantity: 1, recipientName: 'Sam',
    senderName: 'Alex', occasion: 'Birthday', message: 'Happy birthday!',
    delivery: 'collect', sendDate: '2026-12-28'
  }, overrides || {});
}
const today = '2026-12-28';

eq('default config valid', gvd.validateConfig(config()).length, 0);
check('empty business invalid', gvd.validateConfig(config({ businessName: '' })).length > 0);
check('bad currency code invalid', gvd.validateConfig(config({ currencyCode: 'US' })).length > 0);
check('custom voucher but disabled invalid', gvd.validateConfig(config({
  customAmount: { enabled: false, min: 10, max: 250, step: 5 } })).length > 0);
check('duplicate voucher id invalid', gvd.validateConfig(config({ vouchers: [
  { id: 'a', name: 'A', price: 10 }, { id: 'a', name: 'B', price: 10 }] })).length > 0);
check('bad delivery invalid', gvd.validateConfig(config({ deliveryMethods: ['pigeon'] })).length > 0);

let r = gvd.order(config(), input(), today);
check('fixed order ok', r.ok);
eq('fixed unit price', r.unitPrice, 45);
eq('fixed subtotal', r.subtotal, 45);
eq('no bonus under threshold', r.bonusValue, 0);
eq('payable = subtotal', r.totalPayable, 45);
eq('expiry +12 months', r.expiryDate, '2027-12-28');
check('reference format', /^GV-20261228-[0-9A-F]{4}$/.test(r.reference));
check('enquiry honest note', r.enquiryText.includes('no payment has been taken'));
check('whatsapp digits only', r.whatsappUrl.startsWith('https://wa.me/15550102030?text='));
check('mailto url', r.mailtoUrl.startsWith('mailto:hello@example.com?subject='));
eq('reference deterministic', gvd.order(config(), input(), today).reference, r.reference);
check('reference changes with contents',
  gvd.order(config(), input({ recipientName: 'Jo' }), today).reference !== r.reference);

r = gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 50, quantity: 2, occasion: '' }), today);
check('custom order ok', r.ok);
eq('bonus at exact threshold', r.bonusValue, 10);
eq('bonus payable stays subtotal', r.totalPayable, 100);
eq('bonus total value', r.totalValue, 110);
r = gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 45, quantity: 2, occasion: '' }), today);
eq('just under threshold no bonus', r.bonusValue, 0);
r = gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 100, quantity: 2, occasion: '' }), today);
eq('highest tier percent', r.bonusPercent, 15);
eq('highest tier bonus', r.bonusValue, 30);
r = gvd.order(config({ bonusTiers: [{ threshold: 10, bonusPercent: 7.5 }] }),
  input({ voucherId: 'choose-your-amount', amount: 15, occasion: '' }), today);
eq('bonus rounds to 2dp', r.bonusValue, 1.13);

eq('addMonths Jan31+1 non-leap', gvd.addMonthsClamped('2027-01-31', 1), '2027-02-28');
eq('addMonths Jan31+1 leap', gvd.addMonthsClamped('2028-01-31', 1), '2028-02-29');
eq('addMonths invalid null', gvd.addMonthsClamped('2026-02-30', 1), null);
r = gvd.order(config(), input({ voucherId: 'sixty-minute-treatment', sendDate: '2026-08-31' }), '2026-08-01');
eq('validity override clamps', r.expiryDate, '2027-02-28');

check('unknown voucher rejected', !gvd.order(config(), input({ voucherId: 'nope' }), today).ok);
check('sold out rejected', !gvd.order(config(), input({ voucherId: 'sold-out-special', occasion: '' }), today).ok);
check('custom amount required', !gvd.order(config(), input({ voucherId: 'choose-your-amount', occasion: '' }), today).ok);
check('custom below min rejected', !gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 5, occasion: '' }), today).ok);
check('custom above max rejected', !gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 255, occasion: '' }), today).ok);
check('custom off-step rejected', !gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 12, occasion: '' }), today).ok);
check('custom on-step ok', gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 15, occasion: '' }), today).ok);
check('custom huge rejected', !gvd.order(config(), input({ voucherId: 'choose-your-amount', amount: 1e12, occasion: '' }), today).ok);
check('fixed mismatched amount rejected', !gvd.order(config(), input({ amount: 40 }), today).ok);
check('fixed matching amount ok', gvd.order(config(), input({ amount: 45 }), today).ok);

check('quantity 0 rejected', !gvd.order(config(), input({ quantity: 0 }), today).ok);
check('quantity over max rejected', !gvd.order(config(), input({ quantity: 11 }), today).ok);
check('quantity fractional rejected', !gvd.order(config(), input({ quantity: 1.5 }), today).ok);
check('quantity string int ok', gvd.order(config(), input({ quantity: '2' }), today).ok);
check('recipient required', !gvd.order(config(), input({ recipientName: '  ' }), today).ok);
check('message too long rejected', !gvd.order(config(), input({ message: 'a'.repeat(301) }), today).ok);
check('unlisted occasion rejected', !gvd.order(config(), input({ occasion: 'Wedding' }), today).ok);
check('email delivery needs recipient email', !gvd.order(config(), input({ delivery: 'email' }), today).ok);
check('email delivery bad email rejected',
  !gvd.order(config(), input({ delivery: 'email', recipientEmail: 'not-an-email' }), today).ok);
r = gvd.order(config(), input({ delivery: 'email', recipientEmail: 'sam@example.com' }), today);
check('email delivery ok', r.ok && r.enquiryText.includes('sam@example.com'));

check('past sendDate rejected', !gvd.order(config(), input({ sendDate: '2026-12-27' }), today).ok);
check('horizon boundary ok', gvd.order(config(), input({ sendDate: '2027-03-28' }), today).ok);
check('beyond horizon rejected', !gvd.order(config(), input({ sendDate: '2027-03-29' }), today).ok);
check('invalid date rejected', !gvd.order(config(), input({ sendDate: '2026-02-30' }), '2026-01-01').ok);
check('wrong-type input no exception', !gvd.order(config(), {
  voucherId: ['x'], quantity: [], recipientName: null, senderName: 5,
  delivery: 9, sendDate: 20261228, message: ['a'] }, today).ok);

r = gvd.order(config({ whatsappNumber: '', contactEmail: '' }), input(), today);
check('no whatsapp/email -> null urls', r.ok && r.whatsappUrl === null && r.mailtoUrl === null);

eq('formatMoney thousands', gvd.formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney negative', gvd.formatMoney('$', -12.3), '-$12.30');
eq('formatMoney rounds', gvd.formatMoney('$', 9.999), '$10.00');

r = gvd.order(config(), input({ recipientName: '<script>alert(1)</script>', message: '"><img src=x>' }), today);
check('xss-ish order ok, raw in text, encoded in url',
  r.ok && r.enquiryText.includes('<script>alert(1)</script>') && !r.whatsappUrl.includes('<script>'));

console.log('JS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail === 0 ? 0 : 1);
