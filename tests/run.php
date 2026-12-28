<?php
// Standalone unit tests: php tests/run.php (no Craft needed).
require __DIR__ . '/../src/services/VoucherDesk.php';

use georgecstead\giftvoucherdesk\services\VoucherDesk;

$pass = 0;
$fail = 0;
function check(string $label, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $label\n";
    }
}
function eq(string $label, mixed $got, mixed $want): void
{
    check($label . ' (got ' . var_export($got, true) . ', want ' . var_export($want, true) . ')', $got === $want);
}

function config(array $overrides = []): array
{
    return array_merge([
        'businessName' => 'The Corner Café',
        'currencySymbol' => '$',
        'currencyCode' => 'USD',
        'whatsappNumber' => '+1 (555) 010-2030',
        'contactEmail' => 'hello@example.com',
        'expiryMonths' => 12,
        'maxQuantity' => 10,
        'scheduleHorizonDays' => 90,
        'customAmount' => ['enabled' => true, 'min' => 10, 'max' => 250, 'step' => 5],
        'bonusTiers' => [['threshold' => 100, 'bonusPercent' => 10], ['threshold' => 200, 'bonusPercent' => 15]],
        'deliveryMethods' => ['email', 'print', 'collect'],
        'termsText' => 'Issued after payment is confirmed.',
        'vouchers' => [
            ['id' => 'afternoon-tea-for-two', 'name' => 'Afternoon Tea for Two', 'description' => 'Tea for two',
                'price' => 45, 'occasions' => ['Birthday', 'Thank you'], 'featured' => true],
            ['id' => 'sixty-minute-treatment', 'name' => '60-Minute Treatment', 'description' => 'One hour',
                'price' => 60, 'validityMonths' => 6, 'occasions' => ['Birthday']],
            ['id' => 'choose-your-amount', 'name' => 'Choose Your Amount', 'description' => 'Any amount',
                'price' => null, 'occasions' => []],
            ['id' => 'sold-out-special', 'name' => 'Sold Out Special', 'description' => 'Gone',
                'price' => 30, 'soldOut' => true],
        ],
    ], $overrides);
}

function input(array $overrides = []): array
{
    return array_merge([
        'voucherId' => 'afternoon-tea-for-two',
        'quantity' => 1,
        'recipientName' => 'Sam',
        'senderName' => 'Alex',
        'occasion' => 'Birthday',
        'message' => 'Happy birthday!',
        'delivery' => 'collect',
        'sendDate' => '2026-12-28',
    ], $overrides);
}

$today = '2026-12-28';

// --- config validation ---
eq('default config valid', VoucherDesk::validateConfig(config()), []);
check('empty business invalid', VoucherDesk::validateConfig(config(['businessName' => ''])) !== []);
check('bad currency code invalid', VoucherDesk::validateConfig(config(['currencyCode' => 'US'])) !== []);
check('bad whatsapp invalid', VoucherDesk::validateConfig(config(['whatsappNumber' => 'abc'])) !== []);
check('short whatsapp invalid', VoucherDesk::validateConfig(config(['whatsappNumber' => '+123'])) !== []);
check('bad contact email invalid', VoucherDesk::validateConfig(config(['contactEmail' => 'nope'])) !== []);
check('expiry 0 invalid', VoucherDesk::validateConfig(config(['expiryMonths' => 0])) !== []);
check('maxQuantity 101 invalid', VoucherDesk::validateConfig(config(['maxQuantity' => 101])) !== []);
check('horizon negative invalid', VoucherDesk::validateConfig(config(['scheduleHorizonDays' => -1])) !== []);
check('custom max<min invalid', VoucherDesk::validateConfig(config([
    'customAmount' => ['enabled' => true, 'min' => 50, 'max' => 10, 'step' => 5]])) !== []);
check('custom step 0 invalid', VoucherDesk::validateConfig(config([
    'customAmount' => ['enabled' => true, 'min' => 10, 'max' => 250, 'step' => 0]])) !== []);
check('custom voucher but disabled invalid', VoucherDesk::validateConfig(config([
    'customAmount' => ['enabled' => false, 'min' => 10, 'max' => 250, 'step' => 5]])) !== []);
check('bonus percent >100 invalid', VoucherDesk::validateConfig(config([
    'bonusTiers' => [['threshold' => 100, 'bonusPercent' => 101]]])) !== []);
check('duplicate tier threshold invalid', VoucherDesk::validateConfig(config([
    'bonusTiers' => [['threshold' => 100, 'bonusPercent' => 10], ['threshold' => 100, 'bonusPercent' => 5]]])) !== []);
check('bad delivery method invalid', VoucherDesk::validateConfig(config(['deliveryMethods' => ['pigeon']])) !== []);
check('empty delivery invalid', VoucherDesk::validateConfig(config(['deliveryMethods' => []])) !== []);
check('duplicate voucher id invalid', VoucherDesk::validateConfig(config(['vouchers' => [
    ['id' => 'a', 'name' => 'A', 'price' => 10], ['id' => 'a', 'name' => 'B', 'price' => 10]]])) !== []);
check('bad voucher id invalid', VoucherDesk::validateConfig(config(['vouchers' => [
    ['id' => 'Bad ID!', 'name' => 'A', 'price' => 10]]])) !== []);
check('negative price invalid', VoucherDesk::validateConfig(config(['vouchers' => [
    ['id' => 'a', 'name' => 'A', 'price' => -5]]])) !== []);
check('missing price invalid', VoucherDesk::validateConfig(config(['vouchers' => [
    ['id' => 'a', 'name' => 'A']]])) !== []);
check('no vouchers invalid', VoucherDesk::validateConfig(config(['vouchers' => []])) !== []);
check('huge price invalid', VoucherDesk::validateConfig(config(['vouchers' => [
    ['id' => 'a', 'name' => 'A', 'price' => 999999999]]])) !== []);

// --- happy paths ---
$r = VoucherDesk::order(config(), input(), $today);
check('fixed order ok', $r['ok']);
eq('fixed unit price', $r['unitPrice'], 45.0);
eq('fixed subtotal', $r['subtotal'], 45.0);
eq('no bonus under threshold', $r['bonusValue'], 0.0);
eq('payable = subtotal', $r['totalPayable'], 45.0);
eq('value = subtotal', $r['totalValue'], 45.0);
eq('expiry +12 months', $r['expiryDate'], '2027-12-28');
check('reference format', (bool)preg_match('/^GV-20261228-[0-9A-F]{4}$/', $r['reference']));
check('enquiry honest note', str_contains($r['enquiryText'], 'no payment has been taken'));
check('enquiry says business issues code', str_contains($r['enquiryText'], 'will confirm payment and issue the voucher code'));
check('whatsapp url digits only', str_starts_with($r['whatsappUrl'], 'https://wa.me/15550102030?text='));
check('mailto url', str_starts_with($r['mailtoUrl'], 'mailto:hello@example.com?subject='));

$r2 = VoucherDesk::order(config(), input(), $today);
eq('reference deterministic', $r2['reference'], $r['reference']);
$r3 = VoucherDesk::order(config(), input(['recipientName' => 'Jo']), $today);
check('reference changes with contents', $r3['reference'] !== $r['reference']);

// bonus tiers: boundary exactly at threshold, highest tier wins
$r = VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 50, 'quantity' => 2, 'occasion' => '']), $today);
check('custom order ok', $r['ok']);
eq('bonus at exact threshold subtotal', $r['subtotal'], 100.0);
eq('bonus 10% at threshold', $r['bonusValue'], 10.0);
eq('bonus payable stays subtotal', $r['totalPayable'], 100.0);
eq('bonus total value', $r['totalValue'], 110.0);

$r = VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 45, 'quantity' => 2, 'occasion' => '']), $today);
eq('just under threshold no bonus', $r['bonusValue'], 0.0);

$r = VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 100, 'quantity' => 2, 'occasion' => '']), $today);
eq('highest tier percent', $r['bonusPercent'], 15.0);
eq('highest tier bonus', $r['bonusValue'], 30.0);
eq('highest tier value', $r['totalValue'], 230.0);

// rounding
$r = VoucherDesk::order(config(['bonusTiers' => [['threshold' => 10, 'bonusPercent' => 7.5]]]),
    input(['voucherId' => 'choose-your-amount', 'amount' => 15, 'quantity' => 1, 'occasion' => '']), $today);
eq('bonus rounds to 2dp', $r['bonusValue'], 1.13);

// validity override + month-end clamping / leap year
eq('addMonths Jan31+1 non-leap', VoucherDesk::addMonthsClamped('2027-01-31', 1), '2027-02-28');
eq('addMonths Jan31+1 leap', VoucherDesk::addMonthsClamped('2028-01-31', 1), '2028-02-29');
eq('addMonths Mar31-1 via +11', VoucherDesk::addMonthsClamped('2026-03-31', 11), '2027-02-28');
eq('addMonths invalid date null', VoucherDesk::addMonthsClamped('2026-02-30', 1), null);
$r = VoucherDesk::order(config(), input(['voucherId' => 'sixty-minute-treatment', 'sendDate' => '2026-08-31']), '2026-08-01');
eq('validity override clamps', $r['expiryDate'], '2027-02-28');

// --- order validation ---
check('unknown voucher rejected', !VoucherDesk::order(config(), input(['voucherId' => 'nope']), $today)['ok']);
check('missing voucher rejected', !VoucherDesk::order(config(), input(['voucherId' => '']), $today)['ok']);
check('sold out rejected', !VoucherDesk::order(config(), input(['voucherId' => 'sold-out-special', 'occasion' => '']), $today)['ok']);
check('custom amount required', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'occasion' => '']), $today)['ok']);
check('custom below min rejected', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 5, 'occasion' => '']), $today)['ok']);
check('custom above max rejected', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 255, 'occasion' => '']), $today)['ok']);
check('custom off-step rejected', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 12, 'occasion' => '']), $today)['ok']);
check('custom on-step from min ok', VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 15, 'occasion' => '']), $today)['ok']);
check('custom at min ok', VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 10, 'occasion' => '']), $today)['ok']);
check('custom at max ok', VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 250, 'occasion' => '']), $today)['ok']);
check('custom non-numeric rejected', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 'lots', 'occasion' => '']), $today)['ok']);
check('custom huge rejected', !VoucherDesk::order(config(), input(['voucherId' => 'choose-your-amount', 'amount' => 1e12, 'occasion' => '']), $today)['ok']);
check('fixed mismatched amount rejected', !VoucherDesk::order(config(), input(['amount' => 40]), $today)['ok']);
check('fixed matching amount ok', VoucherDesk::order(config(), input(['amount' => 45]), $today)['ok']);

check('quantity 0 rejected', !VoucherDesk::order(config(), input(['quantity' => 0]), $today)['ok']);
check('quantity over max rejected', !VoucherDesk::order(config(), input(['quantity' => 11]), $today)['ok']);
check('quantity at max ok', VoucherDesk::order(config(), input(['quantity' => 10]), $today)['ok']);
check('quantity fractional rejected', !VoucherDesk::order(config(), input(['quantity' => 1.5]), $today)['ok']);
check('quantity string int ok', VoucherDesk::order(config(), input(['quantity' => '2']), $today)['ok']);
check('quantity bool rejected', !VoucherDesk::order(config(), input(['quantity' => true]), $today)['ok']);
check('quantity negative rejected', !VoucherDesk::order(config(), input(['quantity' => -2]), $today)['ok']);

check('recipient required', !VoucherDesk::order(config(), input(['recipientName' => '  ']), $today)['ok']);
check('sender required', !VoucherDesk::order(config(), input(['senderName' => '']), $today)['ok']);
check('recipient too long rejected', !VoucherDesk::order(config(), input(['recipientName' => str_repeat('a', 81)]), $today)['ok']);
check('message too long rejected', !VoucherDesk::order(config(), input(['message' => str_repeat('a', 301)]), $today)['ok']);
check('message at cap ok', VoucherDesk::order(config(), input(['message' => str_repeat('a', 300)]), $today)['ok']);
check('unlisted occasion rejected', !VoucherDesk::order(config(), input(['occasion' => 'Wedding']), $today)['ok']);
check('empty occasion ok', VoucherDesk::order(config(), input(['occasion' => '']), $today)['ok']);

check('delivery not offered rejected', !VoucherDesk::order(config(['deliveryMethods' => ['collect']]),
    input(['delivery' => 'print']), $today)['ok']);
check('email delivery needs recipient email', !VoucherDesk::order(config(),
    input(['delivery' => 'email']), $today)['ok']);
check('email delivery bad email rejected', !VoucherDesk::order(config(),
    input(['delivery' => 'email', 'recipientEmail' => 'not-an-email']), $today)['ok']);
$r = VoucherDesk::order(config(), input(['delivery' => 'email', 'recipientEmail' => 'sam@example.com']), $today);
check('email delivery ok', $r['ok']);
check('enquiry includes recipient email', str_contains($r['enquiryText'], 'sam@example.com'));
check('bad optional email rejected', !VoucherDesk::order(config(),
    input(['recipientEmail' => 'bad@']), $today)['ok']);

check('past sendDate rejected', !VoucherDesk::order(config(), input(['sendDate' => '2026-12-27']), $today)['ok']);
check('today sendDate ok', VoucherDesk::order(config(), input(['sendDate' => $today]), $today)['ok']);
check('horizon boundary ok', VoucherDesk::order(config(), input(['sendDate' => '2027-03-28']), $today)['ok']);
check('beyond horizon rejected', !VoucherDesk::order(config(), input(['sendDate' => '2027-03-29']), $today)['ok']);
check('invalid date 2026-02-30 rejected', !VoucherDesk::order(config(), input(['sendDate' => '2026-02-30']), '2026-01-01')['ok']);
check('garbage date rejected', !VoucherDesk::order(config(), input(['sendDate' => 'next Friday']), $today)['ok']);
check('wrong-type input no exception', !VoucherDesk::order(config(),
    ['voucherId' => ['x'], 'quantity' => [], 'recipientName' => null, 'senderName' => 5,
     'delivery' => 9, 'sendDate' => 20261228, 'message' => ['a']], $today)['ok']);
check('invalid config order fails cleanly', !VoucherDesk::order(['vouchers' => []], input(), $today)['ok']);
check('invalid today fails cleanly', !VoucherDesk::order(config(), input(), '2026-13-01')['ok']);

// whatsapp / mailto absence
$r = VoucherDesk::order(config(['whatsappNumber' => '', 'contactEmail' => '']), input(), $today);
check('no whatsapp -> null url', $r['ok'] && $r['whatsappUrl'] === null);
check('no email -> null mailto', $r['mailtoUrl'] === null);

// money formatting
eq('formatMoney thousands', VoucherDesk::formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', VoucherDesk::formatMoney('£', 0), '£0.00');
eq('formatMoney negative', VoucherDesk::formatMoney('$', -12.3), '-$12.30');
eq('formatMoney rounds', VoucherDesk::formatMoney('$', 9.999), '$10.00');

// XSS-ish strings stay raw in data; escaping is the view layer's job, and the
// enquiry is plain text (URL-encoded in links).
$r = VoucherDesk::order(config(), input(['recipientName' => '<script>alert(1)</script>', 'message' => '"><img src=x>']), $today);
check('xss-ish order still ok', $r['ok']);
check('xss raw in enquiry text', str_contains($r['enquiryText'], '<script>alert(1)</script>'));
check('xss encoded in whatsapp url', !str_contains($r['whatsappUrl'], '<script>'));

echo "PHP: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
