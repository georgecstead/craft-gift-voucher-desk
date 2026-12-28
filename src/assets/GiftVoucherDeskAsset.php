<?php

namespace georgecstead\giftvoucherdesk\assets;

use craft\web\AssetBundle;

class GiftVoucherDeskAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->css = ['gift-voucher-desk.css'];
        $this->js = ['gift-voucher-desk.js'];
        parent::init();
    }
}
