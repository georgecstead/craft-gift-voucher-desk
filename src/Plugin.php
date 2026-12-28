<?php

namespace georgecstead\giftvoucherdesk;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterTemplateRootsEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\View;
use georgecstead\giftvoucherdesk\models\Settings;
use georgecstead\giftvoucherdesk\variables\GiftVoucherDeskVariable;
use yii\base\Event;

/**
 * Gift Voucher Desk — gift voucher order enquiries for restaurants, cafés,
 * bakeries, salons and spas, without Craft Commerce. No payment is taken
 * and no voucher code is generated or redeemed: the business confirms
 * payment and issues the code itself. No visitor data is stored and the
 * widget makes no external requests.
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = false;

    public static function config(): array
    {
        return ['components' => []];
    }

    public function init(): void
    {
        parent::init();

        // Site template root so the widget renders on the front end
        // (Craft only auto-registers the CP template root for plugins).
        Event::on(
            View::class,
            View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event): void {
                $event->roots['gift-voucher-desk'] = $this->getBasePath() . DIRECTORY_SEPARATOR . 'templates';
            }
        );

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('giftVoucherDesk', GiftVoucherDeskVariable::class);
            }
        );
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate(
            'gift-voucher-desk/settings',
            ['settings' => $this->getSettings()]
        );
    }
}
