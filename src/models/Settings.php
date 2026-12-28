<?php

namespace georgecstead\giftvoucherdesk\models;

use craft\base\Model;
use georgecstead\giftvoucherdesk\services\VoucherDesk;

/**
 * Gift Voucher Desk settings, edited in Settings → Plugins.
 * Vouchers and bonus tiers are stored as validated JSON so agencies can
 * version them in project config; validation reuses
 * VoucherDesk::validateConfig(), the same rules the widget uses.
 *
 * The plugin builds order enquiries only: no payment is taken and no
 * voucher code is generated or redeemed — the business confirms payment
 * and issues the code itself.
 */
class Settings extends Model
{
    public string $businessName = 'The Corner Café';
    public string $currencySymbol = '$';
    public string $currencyCode = 'USD';
    public string $whatsappNumber = '';
    public string $contactEmail = '';
    public int $expiryMonths = 12;
    public int $maxQuantity = 10;
    public int $scheduleHorizonDays = 90;
    public bool $customAmountEnabled = true;
    public float $customAmountMin = 10.0;
    public float $customAmountMax = 250.0;
    public float $customAmountStep = 5.0;

    /** @var string comma-separated subset of email, print, collect */
    public string $deliveryMethods = 'email,print,collect';

    /** @var string JSON list of {threshold, bonusPercent} */
    public string $bonusTiersJson = '[{"threshold":100,"bonusPercent":10}]';

    /** @var string JSON list of vouchers; price null = custom amount */
    public string $vouchersJson = '[{"id":"afternoon-tea-for-two","name":"Afternoon Tea for Two","description":"Sandwiches, scones and cakes for two, with tea or coffee","price":45,"occasions":["Birthday","Anniversary","Thank you"],"featured":true},{"id":"sixty-minute-treatment","name":"60-Minute Treatment","description":"A one-hour treatment of their choice","price":60,"occasions":["Birthday","Thank you","Just because"]},{"id":"choose-your-amount","name":"Choose Your Amount","description":"A voucher for any amount, to spend as they like","price":null,"occasions":["Birthday","Anniversary","Thank you","Just because"]}]';

    public string $termsText = 'Vouchers are issued by the business once payment is confirmed. '
        . 'Please quote your enquiry reference when you pay. Vouchers cannot be exchanged for cash.';

    public function rules(): array
    {
        return [
            [['businessName', 'currencySymbol', 'currencyCode'], 'required'],
            [['currencyCode'], 'string', 'length' => 3],
            [['expiryMonths', 'maxQuantity', 'scheduleHorizonDays'], 'integer'],
            [['customAmountMin', 'customAmountMax', 'customAmountStep'], 'number'],
            [['customAmountEnabled'], 'boolean'],
            [['vouchersJson'], 'validateVouchersJson'],
        ];
    }

    public function validateVouchersJson(string $attribute): void
    {
        if (!is_array(json_decode($this->vouchersJson, true))) {
            $this->addError($attribute, 'Vouchers must be a JSON list of voucher objects.');
            return;
        }
        if (!is_array(json_decode($this->bonusTiersJson, true))) {
            $this->addError($attribute, 'Bonus tiers must be a JSON list, e.g. [{"threshold":100,"bonusPercent":10}].');
            return;
        }
        foreach (VoucherDesk::validateConfig($this->toConfig()) as $error) {
            $this->addError($attribute, $error);
        }
    }

    /** Config array consumed by VoucherDesk and the frontend widget. */
    public function toConfig(): array
    {
        $delivery = array_values(array_filter(array_map(
            static fn(string $method): string => trim($method),
            explode(',', $this->deliveryMethods)
        )));

        return [
            'businessName' => $this->businessName,
            'currencySymbol' => $this->currencySymbol,
            'currencyCode' => strtoupper($this->currencyCode),
            'whatsappNumber' => $this->whatsappNumber,
            'contactEmail' => $this->contactEmail,
            'expiryMonths' => $this->expiryMonths,
            'maxQuantity' => $this->maxQuantity,
            'scheduleHorizonDays' => $this->scheduleHorizonDays,
            'customAmount' => [
                'enabled' => $this->customAmountEnabled,
                'min' => $this->customAmountMin,
                'max' => $this->customAmountMax,
                'step' => $this->customAmountStep,
            ],
            'bonusTiers' => json_decode($this->bonusTiersJson, true) ?: [],
            'deliveryMethods' => $delivery,
            'termsText' => $this->termsText,
            'vouchers' => json_decode($this->vouchersJson, true) ?: [],
        ];
    }
}
