<?php

namespace georgecstead\petboardingdesk\models;

use craft\base\Model;
use georgecstead\petboardingdesk\services\PetBoardingDesk;

/**
 * Pet Boarding Desk settings, edited in Settings → Plugins.
 * Accommodations, extras, peak ranges and blackout dates are stored as
 * validated JSON so agencies can version them in project config;
 * validation reuses PetBoardingDesk::validateConfig(), the same rules
 * the widget uses.
 *
 * The plugin builds boarding enquiries only: no payment is taken and no
 * space is reserved — the business confirms availability and
 * vaccinations itself.
 */
class Settings extends Model
{
    public string $businessName = 'Willow Creek Pet Boarding';
    public string $currencySymbol = '$';
    public string $currencyCode = 'USD';
    public string $whatsappNumber = '';
    public string $contactEmail = '';
    public int $leadTimeDays = 3;
    public int $minNights = 1;
    public int $maxNights = 60;
    public float $depositPercent = 25.0;
    public float $secondPetDiscountPercent = 20.0;
    public int $longStayNights = 14;
    public float $longStayDiscountPercent = 10.0;
    public float $peakSurchargePercent = 25.0;

    /** @var string JSON list of {from,to,label} peak-season date ranges */
    public string $peakRangesJson = '[]';

    /** @var string JSON list of YYYY-MM-DD closed dates (no stay night may fall on one) */
    public string $blackoutDatesJson = '[]';

    /** @var string JSON list of accommodations */
    public string $accommodationsJson = '[{"id":"dog-suite","name":"Dog Suite","species":"Dogs","description":"Heated indoor suite with outdoor run and raised bed","maxPets":3,"nightlyRate":45},{"id":"cat-condo","name":"Cat Condo","species":"Cats","description":"Quiet cat-only wing with climbing shelves and window perch","maxPets":2,"nightlyRate":28},{"id":"small-pet-pen","name":"Small Pet Pen","species":"Rabbits & small pets","description":"Spacious pen with hideaway house and daily greens","maxPets":4,"nightlyRate":18}]';

    /** @var string JSON list of extras; per is night|stay|pet|pet-night */
    public string $extrasJson = '[{"id":"extra-walk","name":"Extra One-to-One Walk","description":"An extra solo walk with a familiar handler","price":12,"per":"pet-night"},{"id":"bath-before-home","name":"Bath Before Home Time","description":"Bath and brush on the last day","price":25,"per":"pet"},{"id":"medication","name":"Medication Administration","description":"Tablets or drops given as directed","price":5,"per":"night"},{"id":"photo-updates","name":"Daily Photo Updates","description":"A photo update every day of the stay","price":4,"per":"night"}]';

    public string $vaccinationText = 'All pets must be up to date with their vaccinations. '
        . 'Please bring the vaccination record at check-in — we check it before confirming '
        . 'any stay.';

    public string $termsText = 'Enquiries only — availability is confirmed by the business '
        . 'before anything is reserved, and no payment is taken on this site. The deposit '
        . 'shown is payable to confirm once we reply. Please quote your enquiry reference.';

    public function rules(): array
    {
        return [
            [['businessName', 'currencySymbol', 'currencyCode'], 'required'],
            [['currencyCode'], 'string', 'length' => 3],
            [['leadTimeDays', 'minNights', 'maxNights', 'longStayNights'], 'integer'],
            [[
                'depositPercent', 'secondPetDiscountPercent',
                'longStayDiscountPercent', 'peakSurchargePercent',
            ], 'number'],
            [['accommodationsJson'], 'validateJsonConfig'],
        ];
    }

    public function validateJsonConfig(string $attribute): void
    {
        $jsonFields = [
            'accommodationsJson' => 'Accommodations must be a JSON list of accommodation objects.',
            'extrasJson' => 'Extras must be a JSON list of extra objects.',
            'peakRangesJson' => 'Peak ranges must be a JSON list, e.g. '
                . '[{"from":"2027-12-24","to":"2027-12-26","label":"Christmas"}].',
            'blackoutDatesJson' => 'Blackout dates must be a JSON list of dates, e.g. ["2026-12-25"].',
        ];
        foreach ($jsonFields as $field => $message) {
            if (!is_array(json_decode($this->$field, true))) {
                $this->addError($attribute, $message);
                return;
            }
        }
        foreach (PetBoardingDesk::validateConfig($this->toConfig()) as $error) {
            $this->addError($attribute, $error);
        }
    }

    /** Config array consumed by PetBoardingDesk and the frontend widget. */
    public function toConfig(): array
    {
        return [
            'businessName' => $this->businessName,
            'currencySymbol' => $this->currencySymbol,
            'currencyCode' => strtoupper($this->currencyCode),
            'whatsappNumber' => $this->whatsappNumber,
            'contactEmail' => $this->contactEmail,
            'leadTimeDays' => $this->leadTimeDays,
            'minNights' => $this->minNights,
            'maxNights' => $this->maxNights,
            'depositPercent' => $this->depositPercent,
            'secondPetDiscountPercent' => $this->secondPetDiscountPercent,
            'longStayNights' => $this->longStayNights,
            'longStayDiscountPercent' => $this->longStayDiscountPercent,
            'peakSurchargePercent' => $this->peakSurchargePercent,
            'peakRanges' => json_decode($this->peakRangesJson, true) ?: [],
            'blackoutDates' => json_decode($this->blackoutDatesJson, true) ?: [],
            'vaccinationText' => $this->vaccinationText,
            'termsText' => $this->termsText,
            'accommodations' => json_decode($this->accommodationsJson, true) ?: [],
            'extras' => json_decode($this->extrasJson, true) ?: [],
        ];
    }
}
