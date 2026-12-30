<?php

namespace georgecstead\petboardingdesk\variables;

use Craft;
use georgecstead\petboardingdesk\assets\PetBoardingDeskAsset;
use georgecstead\petboardingdesk\Plugin;
use georgecstead\petboardingdesk\services\PetBoardingDesk;
use Twig\Markup;

class PetBoardingDeskVariable
{
    /** Full plugin config (accommodations, extras, peak ranges, blackouts). */
    public function config(): array
    {
        return Plugin::getInstance()->getSettings()->toConfig();
    }

    /**
     * Build a boarding enquiry server-side, same logic as the widget.
     * This takes no payment and reserves no space — the business
     * confirms availability and vaccinations itself.
     *
     * {{ craft.petBoardingDesk.quote({accommodationId: 'dog-suite',
     *    pets: 2, checkIn: '2027-01-10', checkOut: '2027-01-20',
     *    extras: [{id: 'bath-before-home', qty: 1}],
     *    vaccinationsConfirmed: true}) }}
     */
    public function quote(array $input = []): array
    {
        return PetBoardingDesk::quote($this->config(), $input);
    }

    /**
     * Render the pet boarding desk widget. Options: heading, intro, idPrefix.
     *
     * {{ craft.petBoardingDesk.render() }}
     */
    public function render(array $options = []): Markup
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(PetBoardingDeskAsset::class);
        $config = $this->config();

        $html = $view->renderTemplate('pet-boarding-desk/widget', [
            'config' => $config,
            'heading' => $options['heading'] ?? 'Boarding enquiry',
            'intro' => $options['intro'] ?? 'Choose your accommodation and dates, then send '
                . 'us the enquiry — we confirm availability and vaccinations.',
            'idPrefix' => $options['idPrefix'] ?? 'pet-boarding-desk',
        ]);

        return new Markup($html, Craft::$app->charset);
    }
}
