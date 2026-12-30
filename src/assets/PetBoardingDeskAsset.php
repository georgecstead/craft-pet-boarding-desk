<?php

namespace georgecstead\petboardingdesk\assets;

use craft\web\AssetBundle;

class PetBoardingDeskAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->css = ['pet-boarding-desk.css'];
        $this->js = ['pet-boarding-desk.js'];
        parent::init();
    }
}
