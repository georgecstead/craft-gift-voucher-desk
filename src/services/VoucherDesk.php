<?php

namespace georgecstead\giftvoucherdesk\services;

/**
 * Gift Voucher Desk core logic. Pure PHP with no Craft dependencies so it
 * can be unit-tested standalone; the frontend JS mirrors order() exactly.
 *
 * Honest scope: this builds a voucher order ENQUIRY only. No payment is
 * taken, no voucher code is generated or redeemed, no visitor data is
 * stored and no external requests are made. The business confirms payment
 * and issues the actual code itself.
 */
class VoucherDesk
{
    public const DELIVERY_METHODS = ['email', 'print', 'collect'];
    public const MAX_NAME_LENGTH = 80;
    public const MAX_MESSAGE_LENGTH = 300;
    public const MAX_OCCASION_LENGTH = 40;

    /** @return string[] validation errors (empty = valid) */
    public static function validateConfig(array $config): array
    {
        $errors = [];

        $businessName = $config['businessName'] ?? null;
        if (!is_string($businessName) || trim($businessName) === '' || self::len($businessName) > 120) {
            $errors[] = 'Business name is required (max 120 characters).';
        }

        $symbol = $config['currencySymbol'] ?? null;
        if (!is_string($symbol) || trim($symbol) === '' || self::len($symbol) > 5) {
            $errors[] = 'Currency symbol is required (max 5 characters).';
        }

        $code = $config['currencyCode'] ?? null;
        if (!is_string($code) || !preg_match('/^[A-Za-z]{3}$/', $code)) {
            $errors[] = 'Currency code must be a 3-letter ISO code.';
        }

        $whatsapp = $config['whatsappNumber'] ?? '';
        if (!is_string($whatsapp)) {
            $errors[] = 'WhatsApp number must be a string.';
        } elseif (trim($whatsapp) !== '') {
            $digits = preg_replace('/\D+/', '', $whatsapp);
            if (!preg_match('/^\+?[\d\s\-()]+$/', trim($whatsapp)) || strlen($digits) < 7 || strlen($digits) > 15) {
                $errors[] = 'WhatsApp number must contain 7 to 15 digits.';
            }
        }

        $email = $config['contactEmail'] ?? '';
        if (!is_string($email) || (trim($email) !== '' && !self::isEmail(trim($email)))) {
            $errors[] = 'Contact email must be a valid email address.';
        }

        if (!self::isIntIn($config['expiryMonths'] ?? null, 1, 60)) {
            $errors[] = 'Expiry months must be a whole number from 1 to 60.';
        }
        if (!self::isIntIn($config['maxQuantity'] ?? null, 1, 100)) {
            $errors[] = 'Max quantity must be a whole number from 1 to 100.';
        }
        if (!self::isIntIn($config['scheduleHorizonDays'] ?? null, 0, 730)) {
            $errors[] = 'Schedule horizon days must be a whole number from 0 to 730.';
        }

        $custom = $config['customAmount'] ?? null;
        $customEnabled = is_array($custom) && ($custom['enabled'] ?? false) === true;
        if (!is_array($custom)) {
            $errors[] = 'Custom amount settings are required.';
        } elseif ($customEnabled) {
            $min = $custom['min'] ?? null;
            $max = $custom['max'] ?? null;
            $step = $custom['step'] ?? null;
            if (!self::isMoney($min) || $min <= 0) {
                $errors[] = 'Custom amount minimum must be greater than zero.';
            }
            if (!self::isMoney($max) || (self::isMoney($min) && $max < $min)) {
                $errors[] = 'Custom amount maximum must be at least the minimum.';
            }
            if (!self::isMoney($step) || $step <= 0) {
                $errors[] = 'Custom amount step must be greater than zero.';
            }
        }

        $tiers = $config['bonusTiers'] ?? [];
        if (!is_array($tiers) || count($tiers) > 10) {
            $errors[] = 'Bonus tiers must be a list of at most 10 tiers.';
        } else {
            $seenThresholds = [];
            foreach ($tiers as $i => $tier) {
                $label = 'Bonus tier ' . ($i + 1);
                if (!is_array($tier)) {
                    $errors[] = "$label must be an object with threshold and bonusPercent.";
                    continue;
                }
                $threshold = $tier['threshold'] ?? null;
                $percent = $tier['bonusPercent'] ?? null;
                if (!self::isMoney($threshold) || $threshold <= 0) {
                    $errors[] = "$label threshold must be greater than zero.";
                } elseif (isset($seenThresholds[(string)$threshold])) {
                    $errors[] = "$label duplicates another tier threshold.";
                } else {
                    $seenThresholds[(string)$threshold] = true;
                }
                if (!is_numeric($percent) || is_bool($percent) || !is_finite((float)$percent)
                    || (float)$percent <= 0 || (float)$percent > 100) {
                    $errors[] = "$label bonusPercent must be greater than 0 and at most 100.";
                }
            }
        }

        $delivery = $config['deliveryMethods'] ?? null;
        if (!is_array($delivery) || $delivery === []) {
            $errors[] = 'At least one delivery method is required.';
        } else {
            foreach ($delivery as $method) {
                if (!in_array($method, self::DELIVERY_METHODS, true)) {
                    $errors[] = 'Delivery methods must be chosen from: email, print, collect.';
                    break;
                }
            }
            if (count($delivery) !== count(array_unique($delivery))) {
                $errors[] = 'Delivery methods must not repeat.';
            }
        }

        $terms = $config['termsText'] ?? '';
        if (!is_string($terms) || self::len($terms) > 2000) {
            $errors[] = 'Terms text must be a string of at most 2000 characters.';
        }

        $vouchers = $config['vouchers'] ?? null;
        if (!is_array($vouchers) || $vouchers === [] || count($vouchers) > 50) {
            $errors[] = 'At least one voucher is required (max 50).';
        } else {
            $seenIds = [];
            foreach ($vouchers as $i => $voucher) {
                $label = 'Voucher ' . ($i + 1);
                if (!is_array($voucher)) {
                    $errors[] = "$label must be an object.";
                    continue;
                }
                $id = $voucher['id'] ?? null;
                if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $id)) {
                    $errors[] = "$label id must use lowercase letters, numbers, hyphens or underscores.";
                } elseif (isset($seenIds[$id])) {
                    $errors[] = "$label id '$id' is used more than once.";
                } else {
                    $seenIds[$id] = true;
                }
                $name = $voucher['name'] ?? null;
                if (!is_string($name) || trim($name) === '' || self::len($name) > 100) {
                    $errors[] = "$label name is required (max 100 characters).";
                }
                $description = $voucher['description'] ?? '';
                if (!is_string($description) || self::len($description) > 300) {
                    $errors[] = "$label description must be at most 300 characters.";
                }
                if (!array_key_exists('price', $voucher)) {
                    $errors[] = "$label price is required (a number, or null for a custom amount).";
                } elseif ($voucher['price'] === null) {
                    if (!$customEnabled) {
                        $errors[] = "$label uses a custom amount but custom amounts are disabled.";
                    }
                } elseif (!self::isMoney($voucher['price']) || $voucher['price'] <= 0) {
                    $errors[] = "$label price must be greater than zero, or null for a custom amount.";
                }
                if (isset($voucher['validityMonths'])
                    && !self::isIntIn($voucher['validityMonths'], 1, 60)) {
                    $errors[] = "$label validityMonths must be a whole number from 1 to 60.";
                }
                $occasions = $voucher['occasions'] ?? [];
                if (!is_array($occasions) || count($occasions) > 10) {
                    $errors[] = "$label occasions must be a list of at most 10.";
                } else {
                    foreach ($occasions as $occasion) {
                        if (!is_string($occasion) || trim($occasion) === ''
                            || self::len($occasion) > self::MAX_OCCASION_LENGTH) {
                            $errors[] = "$label occasions must be non-empty strings (max 40 characters).";
                            break;
                        }
                    }
                }
                foreach (['featured', 'soldOut'] as $flag) {
                    if (isset($voucher[$flag]) && !is_bool($voucher[$flag])) {
                        $errors[] = "$label $flag must be true or false.";
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Build a voucher order enquiry. Never throws on bad input.
     *
     * @return array{ok:bool,errors:string[],reference:?string,unitPrice:?float,
     *   quantity:?int,subtotal:?float,bonusPercent:float,bonusValue:?float,
     *   totalPayable:?float,totalValue:?float,expiryDate:?string,
     *   enquiryText:?string,whatsappUrl:?string,mailtoUrl:?string,voucher:?array}
     */
    public static function order(array $config, array $input, ?string $today = null): array
    {
        $fail = static fn(array $errors): array => [
            'ok' => false,
            'errors' => $errors,
            'reference' => null,
            'unitPrice' => null,
            'quantity' => null,
            'subtotal' => null,
            'bonusPercent' => 0.0,
            'bonusValue' => null,
            'totalPayable' => null,
            'totalValue' => null,
            'expiryDate' => null,
            'enquiryText' => null,
            'whatsappUrl' => null,
            'mailtoUrl' => null,
            'voucher' => null,
        ];

        $configErrors = self::validateConfig($config);
        if ($configErrors !== []) {
            return $fail($configErrors);
        }

        $today ??= date('Y-m-d');
        if (!self::isValidDate($today)) {
            return $fail(['Invalid reference date.']);
        }

        $errors = [];

        $voucher = null;
        $voucherId = $input['voucherId'] ?? null;
        if (!is_string($voucherId) || trim($voucherId) === '') {
            $errors[] = 'Please choose a voucher.';
        } else {
            foreach ($config['vouchers'] as $candidate) {
                if ($candidate['id'] === $voucherId) {
                    $voucher = $candidate;
                    break;
                }
            }
            if ($voucher === null) {
                $errors[] = 'That voucher is not available.';
            } elseif (($voucher['soldOut'] ?? false) === true) {
                $errors[] = 'That voucher is sold out.';
            }
        }

        $unitPrice = null;
        $amount = $input['amount'] ?? null;
        if ($voucher !== null && ($voucher['soldOut'] ?? false) !== true) {
            if ($voucher['price'] === null) {
                $custom = $config['customAmount'];
                if ($amount === null || $amount === '') {
                    $errors[] = 'Please enter an amount for this voucher.';
                } elseif (!self::isMoney($amount)) {
                    $errors[] = 'Amount must be a number.';
                } else {
                    $amount = round((float)$amount, 2);
                    if ($amount < (float)$custom['min']) {
                        $errors[] = 'Amount must be at least ' . self::formatMoney($config['currencySymbol'], (float)$custom['min']) . '.';
                    } elseif ($amount > (float)$custom['max']) {
                        $errors[] = 'Amount must be at most ' . self::formatMoney($config['currencySymbol'], (float)$custom['max']) . '.';
                    } else {
                        $steps = ($amount - (float)$custom['min']) / (float)$custom['step'];
                        if (abs($steps - round($steps)) > 0.000001) {
                            $errors[] = 'Amount must increase in steps of '
                                . self::formatMoney($config['currencySymbol'], (float)$custom['step'])
                                . ' from ' . self::formatMoney($config['currencySymbol'], (float)$custom['min']) . '.';
                        } else {
                            $unitPrice = $amount;
                        }
                    }
                }
            } else {
                $unitPrice = round((float)$voucher['price'], 2);
                if ($amount !== null && $amount !== '') {
                    if (!self::isMoney($amount) || abs(round((float)$amount, 2) - $unitPrice) > 0.004) {
                        $errors[] = 'This voucher has a fixed price of '
                            . self::formatMoney($config['currencySymbol'], $unitPrice) . '.';
                        $unitPrice = null;
                    }
                }
            }
        }

        $quantity = null;
        $rawQuantity = $input['quantity'] ?? null;
        if (is_bool($rawQuantity) || $rawQuantity === null || $rawQuantity === ''
            || !is_numeric($rawQuantity) || (float)$rawQuantity !== floor((float)$rawQuantity)) {
            $errors[] = 'Quantity must be a whole number.';
        } else {
            $quantity = (int)$rawQuantity;
            if ($quantity < 1 || $quantity > (int)$config['maxQuantity']) {
                $errors[] = 'Quantity must be between 1 and ' . (int)$config['maxQuantity'] . '.';
                $quantity = null;
            }
        }

        $recipientName = self::cleanText($input['recipientName'] ?? null);
        if ($recipientName === null || $recipientName === '') {
            $errors[] = 'Recipient name is required.';
        } elseif (self::len($recipientName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Recipient name must be at most ' . self::MAX_NAME_LENGTH . ' characters.';
        }

        $senderName = self::cleanText($input['senderName'] ?? null);
        if ($senderName === null || $senderName === '') {
            $errors[] = 'Your name is required.';
        } elseif (self::len($senderName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Your name must be at most ' . self::MAX_NAME_LENGTH . ' characters.';
        }

        $occasion = self::cleanText($input['occasion'] ?? '');
        if ($occasion === null) {
            $errors[] = 'Occasion must be text.';
            $occasion = '';
        } elseif (self::len($occasion) > self::MAX_OCCASION_LENGTH) {
            $errors[] = 'Occasion must be at most ' . self::MAX_OCCASION_LENGTH . ' characters.';
        } elseif ($occasion !== '' && $voucher !== null && !empty($voucher['occasions'])
            && !in_array($occasion, $voucher['occasions'], true)) {
            $errors[] = 'Please choose one of the listed occasions.';
        }

        $message = self::cleanText($input['message'] ?? '');
        if ($message === null) {
            $errors[] = 'Message must be text.';
            $message = '';
        } elseif (self::len($message) > self::MAX_MESSAGE_LENGTH) {
            $errors[] = 'Message must be at most ' . self::MAX_MESSAGE_LENGTH . ' characters.';
        }

        $delivery = $input['delivery'] ?? null;
        if (!is_string($delivery) || !in_array($delivery, $config['deliveryMethods'], true)) {
            $errors[] = 'Please choose a delivery method.';
            $delivery = null;
        }

        $recipientEmail = self::cleanText($input['recipientEmail'] ?? '');
        if ($recipientEmail === null) {
            $errors[] = 'Recipient email must be text.';
            $recipientEmail = '';
        } elseif ($delivery === 'email' && $recipientEmail === '') {
            $errors[] = 'Recipient email is required for email delivery.';
        } elseif ($recipientEmail !== '' && !self::isEmail($recipientEmail)) {
            $errors[] = 'Recipient email must be a valid email address.';
        }

        $sendDate = $input['sendDate'] ?? null;
        if (!is_string($sendDate) || !self::isValidDate($sendDate)) {
            $errors[] = 'Send date must be a valid date (YYYY-MM-DD).';
            $sendDate = null;
        } else {
            if ($sendDate < $today) {
                $errors[] = 'Send date cannot be in the past.';
            }
            $latest = self::addDays($today, (int)$config['scheduleHorizonDays']);
            if ($sendDate > $latest) {
                $errors[] = 'Send date must be within ' . (int)$config['scheduleHorizonDays'] . ' days.';
            }
        }

        if ($errors !== []) {
            return $fail($errors);
        }

        $subtotal = round($unitPrice * $quantity, 2);

        $bonusPercent = 0.0;
        $bestThreshold = null;
        foreach (($config['bonusTiers'] ?? []) as $tier) {
            $threshold = (float)$tier['threshold'];
            if ($subtotal >= $threshold && ($bestThreshold === null || $threshold > $bestThreshold)) {
                $bestThreshold = $threshold;
                $bonusPercent = (float)$tier['bonusPercent'];
            }
        }
        $bonusValue = round($subtotal * $bonusPercent / 100, 2);
        $totalPayable = $subtotal;
        $totalValue = round($subtotal + $bonusValue, 2);

        $validityMonths = isset($voucher['validityMonths'])
            ? (int)$voucher['validityMonths']
            : (int)$config['expiryMonths'];
        $expiryDate = self::addMonthsClamped($sendDate, $validityMonths);

        $reference = self::reference([
            $voucher['id'], $unitPrice, $quantity, $recipientName, $senderName,
            $occasion, $message, $delivery, $sendDate, $recipientEmail, $totalPayable,
        ], $sendDate);

        $symbol = $config['currencySymbol'];
        $deliveryLabels = ['email' => 'Email to recipient', 'print' => 'Print at home', 'collect' => 'Collect in store'];
        $lines = [
            'Gift voucher enquiry ' . $reference . ' — ' . trim($config['businessName']),
            'Voucher: ' . trim($voucher['name']) . ' × ' . $quantity
                . ' at ' . self::formatMoney($symbol, $unitPrice) . ' each',
            'For: ' . $recipientName,
            'From: ' . $senderName,
        ];
        if ($occasion !== '') {
            $lines[] = 'Occasion: ' . $occasion;
        }
        if ($message !== '') {
            $lines[] = 'Message: ' . $message;
        }
        $lines[] = 'Delivery: ' . $deliveryLabels[$delivery]
            . ($delivery === 'email' ? ' (' . $recipientEmail . ')' : '');
        $lines[] = 'Send date: ' . $sendDate;
        $lines[] = 'Valid until: ' . $expiryDate;
        $lines[] = 'Subtotal: ' . self::formatMoney($symbol, $subtotal);
        if ($bonusValue > 0) {
            $lines[] = 'Bonus value (' . rtrim(rtrim(number_format($bonusPercent, 2, '.', ''), '0'), '.')
                . '%): +' . self::formatMoney($symbol, $bonusValue);
            $lines[] = 'Total voucher value: ' . self::formatMoney($symbol, $totalValue);
        }
        $lines[] = 'Total to pay: ' . self::formatMoney($symbol, $totalPayable);
        $lines[] = 'This is an enquiry only — no payment has been taken and no voucher code '
            . 'has been issued. ' . trim($config['businessName'])
            . ' will confirm payment and issue the voucher code.';
        $enquiryText = implode("\n", $lines);

        $whatsappUrl = null;
        $digits = preg_replace('/\D+/', '', (string)($config['whatsappNumber'] ?? ''));
        if ($digits !== '') {
            $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode($enquiryText);
        }

        $mailtoUrl = null;
        $contactEmail = trim((string)($config['contactEmail'] ?? ''));
        if ($contactEmail !== '') {
            $mailtoUrl = 'mailto:' . $contactEmail
                . '?subject=' . rawurlencode('Gift voucher enquiry ' . $reference)
                . '&body=' . rawurlencode($enquiryText);
        }

        return [
            'ok' => true,
            'errors' => [],
            'reference' => $reference,
            'unitPrice' => $unitPrice,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'bonusPercent' => $bonusPercent,
            'bonusValue' => $bonusValue,
            'totalPayable' => $totalPayable,
            'totalValue' => $totalValue,
            'expiryDate' => $expiryDate,
            'enquiryText' => $enquiryText,
            'whatsappUrl' => $whatsappUrl,
            'mailtoUrl' => $mailtoUrl,
            'voucher' => $voucher,
        ];
    }

    /** Deterministic enquiry reference, e.g. GV-20261228-9F3A. Not a voucher code. */
    public static function reference(array $parts, string $sendDate): string
    {
        $canonical = implode('|', array_map(
            static fn($part): string => is_float($part) ? number_format($part, 2, '.', '') : (string)$part,
            $parts
        ));
        // FNV-1a 32-bit, mirrored in JS so both sides agree.
        $hash = 2166136261;
        $length = strlen($canonical);
        for ($i = 0; $i < $length; $i++) {
            $hash ^= ord($canonical[$i]);
            $hash = ($hash * 16777619) & 0xFFFFFFFF;
        }
        return 'GV-' . str_replace('-', '', $sendDate) . '-'
            . strtoupper(substr(str_pad(dechex($hash), 8, '0', STR_PAD_LEFT), 0, 4));
    }

    public static function formatMoney(string $symbol, float $amount): string
    {
        $rounded = round($amount, 2);
        $sign = $rounded < 0 ? '-' : '';
        return $sign . $symbol . number_format(abs($rounded), 2, '.', ',');
    }

    /** Add months, clamping the day to the target month's last day. */
    public static function addMonthsClamped(string $date, int $months): ?string
    {
        if (!self::isValidDate($date)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        $total = ($year * 12 + ($month - 1)) + $months;
        $newYear = intdiv($total, 12);
        $newMonth = ($total % 12) + 1;
        if ($newMonth <= 0) {
            $newMonth += 12;
            $newYear--;
        }
        $lastDay = self::daysInMonth($newYear, $newMonth);
        return sprintf('%04d-%02d-%02d', $newYear, $newMonth, min($day, $lastDay));
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    private static function addDays(string $date, int $days): string
    {
        $dt = new \DateTimeImmutable($date . 'T00:00:00+00:00');
        return $dt->modify('+' . $days . ' days')->format('Y-m-d');
    }

    private static function daysInMonth(int $year, int $month): int
    {
        if ($month === 2) {
            $leap = ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
            return $leap ? 29 : 28;
        }
        return [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
    }

    private static function isMoney(mixed $value): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && abs((float)$value) <= 100000;
    }

    private static function isIntIn(mixed $value, int $min, int $max): bool
    {
        if (is_bool($value) || !is_numeric($value) || (float)$value !== floor((float)$value)) {
            return false;
        }
        return (int)$value >= $min && (int)$value <= $max;
    }

    private static function isEmail(string $email): bool
    {
        return strlen($email) <= 254
            && (bool)preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email);
    }

    private static function cleanText(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        if (is_bool($value)) {
            return null;
        }
        return trim((string)$value);
    }

    private static function len(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
