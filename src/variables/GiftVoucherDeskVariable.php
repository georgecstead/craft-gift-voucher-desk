<?php

namespace georgecstead\giftvoucherdesk\variables;

use Craft;
use georgecstead\giftvoucherdesk\assets\GiftVoucherDeskAsset;
use georgecstead\giftvoucherdesk\Plugin;
use georgecstead\giftvoucherdesk\services\VoucherDesk;
use Twig\Markup;

class GiftVoucherDeskVariable
{
    /** Full plugin config (vouchers, custom amount, bonus tiers, delivery). */
    public function config(): array
    {
        return Plugin::getInstance()->getSettings()->toConfig();
    }

    /**
     * Build a voucher order enquiry server-side, same logic as the widget.
     * This takes no payment and issues no code — the business confirms
     * payment and issues the voucher code itself.
     *
     * {{ craft.giftVoucherDesk.order({voucherId: 'afternoon-tea-for-two',
     *    quantity: 2, recipientName: 'Sam', senderName: 'Alex',
     *    delivery: 'collect', sendDate: '2026-12-28'}) }}
     */
    public function order(array $input = []): array
    {
        return VoucherDesk::order($this->config(), $input);
    }

    /**
     * Render the gift voucher desk widget. Options: heading, intro, idPrefix.
     *
     * {{ craft.giftVoucherDesk.render() }}
     */
    public function render(array $options = []): Markup
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(GiftVoucherDeskAsset::class);
        $config = $this->config();

        $occasions = [];
        foreach ($config['vouchers'] as $voucher) {
            foreach (($voucher['occasions'] ?? []) as $occasion) {
                $occasions[$occasion] = true;
            }
        }

        $html = $view->renderTemplate('gift-voucher-desk/widget', [
            'config' => $config,
            'occasions' => array_keys($occasions),
            'heading' => $options['heading'] ?? 'Gift vouchers',
            'intro' => $options['intro'] ?? 'Build your voucher below, then send us the enquiry — '
                . 'we confirm payment and issue your voucher code.',
            'idPrefix' => $options['idPrefix'] ?? 'gift-voucher-desk',
        ]);

        return new Markup($html, Craft::$app->charset);
    }
}
