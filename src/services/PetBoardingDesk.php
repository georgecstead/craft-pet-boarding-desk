<?php

namespace georgecstead\petboardingdesk\services;

/**
 * Pet Boarding Desk core logic. Pure PHP with no Craft dependencies so it
 * can be unit-tested standalone; the frontend JS mirrors quote() exactly.
 *
 * Honest scope: this builds a boarding ENQUIRY only. No payment is taken,
 * no space is reserved, no visitor data is stored and no external
 * requests are made. The business confirms availability and vaccinations
 * itself before anything is booked.
 */
class PetBoardingDesk
{
    public const EXTRA_PER = ['night', 'stay', 'pet', 'pet-night'];
    public const MAX_NAME_LENGTH = 80;
    public const MAX_PET_NAMES_LENGTH = 200;
    public const MAX_NOTES_LENGTH = 500;
    public const MAX_EXTRA_LINES = 50;
    public const MAX_EXTRA_QTY = 100;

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

        if (!self::isIntIn($config['leadTimeDays'] ?? null, 0, 365)) {
            $errors[] = 'Lead time days must be a whole number from 0 to 365.';
        }
        $minNights = $config['minNights'] ?? null;
        $maxNights = $config['maxNights'] ?? null;
        if (!self::isIntIn($minNights, 1, 365)) {
            $errors[] = 'Minimum nights must be a whole number from 1 to 365.';
        }
        if (!self::isIntIn($maxNights, 1, 365)) {
            $errors[] = 'Maximum nights must be a whole number from 1 to 365.';
        } elseif (self::isIntIn($minNights, 1, 365) && (int)$maxNights < (int)$minNights) {
            $errors[] = 'Maximum nights must be at least the minimum nights.';
        }

        if (!self::isPercent($config['depositPercent'] ?? null, 100)) {
            $errors[] = 'Deposit percent must be from 0 to 100.';
        }
        if (!self::isPercent($config['secondPetDiscountPercent'] ?? null, 100)) {
            $errors[] = 'Second-pet discount percent must be from 0 to 100.';
        }
        if (!self::isIntIn($config['longStayNights'] ?? null, 1, 365)) {
            $errors[] = 'Long-stay nights must be a whole number from 1 to 365.';
        }
        if (!self::isPercent($config['longStayDiscountPercent'] ?? null, 100)) {
            $errors[] = 'Long-stay discount percent must be from 0 to 100.';
        }
        if (!self::isPercent($config['peakSurchargePercent'] ?? null, 500)) {
            $errors[] = 'Peak surcharge percent must be from 0 to 500.';
        }

        $peakRanges = $config['peakRanges'] ?? [];
        if (!is_array($peakRanges) || count($peakRanges) > 100) {
            $errors[] = 'Peak ranges must be a list of at most 100 ranges.';
        } else {
            foreach ($peakRanges as $i => $range) {
                $label = 'Peak range ' . ($i + 1);
                if (!is_array($range)) {
                    $errors[] = "$label must be an object with from, to and label.";
                    continue;
                }
                $from = $range['from'] ?? null;
                $to = $range['to'] ?? null;
                if (!is_string($from) || !self::isValidDate($from)
                    || !is_string($to) || !self::isValidDate($to)) {
                    $errors[] = "$label from/to must be valid dates (YYYY-MM-DD).";
                } elseif ($to < $from) {
                    $errors[] = "$label to date must not be before its from date.";
                }
                $rangeLabel = $range['label'] ?? '';
                if (!is_string($rangeLabel) || self::len($rangeLabel) > 80) {
                    $errors[] = "$label label must be at most 80 characters.";
                }
            }
        }

        $blackout = $config['blackoutDates'] ?? [];
        if (!is_array($blackout) || count($blackout) > 366) {
            $errors[] = 'Blackout dates must be a list of at most 366 dates.';
        } else {
            $seen = [];
            foreach ($blackout as $date) {
                if (!is_string($date) || !self::isValidDate($date)) {
                    $errors[] = 'Blackout dates must be valid dates (YYYY-MM-DD).';
                    break;
                }
                if (isset($seen[$date])) {
                    $errors[] = 'Blackout dates must not repeat.';
                    break;
                }
                $seen[$date] = true;
            }
        }

        $vaccination = $config['vaccinationText'] ?? '';
        if (!is_string($vaccination) || self::len($vaccination) > 2000) {
            $errors[] = 'Vaccination text must be a string of at most 2000 characters.';
        }
        $terms = $config['termsText'] ?? '';
        if (!is_string($terms) || self::len($terms) > 2000) {
            $errors[] = 'Terms text must be a string of at most 2000 characters.';
        }

        $accommodations = $config['accommodations'] ?? null;
        if (!is_array($accommodations) || $accommodations === [] || count($accommodations) > 100) {
            $errors[] = 'At least one accommodation is required (max 100).';
        } else {
            $seenIds = [];
            foreach ($accommodations as $i => $acc) {
                $label = 'Accommodation ' . ($i + 1);
                if (!is_array($acc)) {
                    $errors[] = "$label must be an object.";
                    continue;
                }
                $id = $acc['id'] ?? null;
                if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $id)) {
                    $errors[] = "$label id must use lowercase letters, numbers, hyphens or underscores.";
                } elseif (isset($seenIds[$id])) {
                    $errors[] = "$label id '$id' is used more than once.";
                } else {
                    $seenIds[$id] = true;
                }
                $name = $acc['name'] ?? null;
                if (!is_string($name) || trim($name) === '' || self::len($name) > 100) {
                    $errors[] = "$label name is required (max 100 characters).";
                }
                $species = $acc['species'] ?? null;
                if (!is_string($species) || trim($species) === '' || self::len($species) > 60) {
                    $errors[] = "$label species is required (max 60 characters).";
                }
                $description = $acc['description'] ?? '';
                if (!is_string($description) || self::len($description) > 300) {
                    $errors[] = "$label description must be at most 300 characters.";
                }
                if (!self::isIntIn($acc['maxPets'] ?? null, 1, 100)) {
                    $errors[] = "$label maxPets must be a whole number from 1 to 100.";
                }
                $rate = $acc['nightlyRate'] ?? null;
                if (!self::isMoney($rate) || (float)$rate <= 0) {
                    $errors[] = "$label nightlyRate must be greater than zero.";
                }
            }
        }

        $extras = $config['extras'] ?? [];
        if (!is_array($extras) || count($extras) > 100) {
            $errors[] = 'Extras must be a list of at most 100 extras.';
        } else {
            $seenIds = [];
            foreach ($extras as $i => $extra) {
                $label = 'Extra ' . ($i + 1);
                if (!is_array($extra)) {
                    $errors[] = "$label must be an object.";
                    continue;
                }
                $id = $extra['id'] ?? null;
                if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $id)) {
                    $errors[] = "$label id must use lowercase letters, numbers, hyphens or underscores.";
                } elseif (isset($seenIds[$id])) {
                    $errors[] = "$label id '$id' is used more than once.";
                } else {
                    $seenIds[$id] = true;
                }
                $name = $extra['name'] ?? null;
                if (!is_string($name) || trim($name) === '' || self::len($name) > 100) {
                    $errors[] = "$label name is required (max 100 characters).";
                }
                $description = $extra['description'] ?? '';
                if (!is_string($description) || self::len($description) > 300) {
                    $errors[] = "$label description must be at most 300 characters.";
                }
                $price = $extra['price'] ?? null;
                if (!self::isMoney($price) || (float)$price < 0) {
                    $errors[] = "$label price must be zero or more.";
                }
                $per = $extra['per'] ?? null;
                if (!is_string($per) || !in_array($per, self::EXTRA_PER, true)) {
                    $errors[] = "$label per must be one of: night, stay, pet, pet-night.";
                }
            }
        }

        return $errors;
    }

    /**
     * Per-night accommodation total for $pets sharing: first pet at the
     * full nightly rate, each additional pet discounted.
     *
     * @return array{firstPetRate:float,additionalPetRate:float,perNightTotal:float}
     */
    public static function perNight(float $nightlyRate, float $secondPetDiscountPercent, int $pets): array
    {
        $first = round($nightlyRate, 2);
        $additional = round($first * (1 - $secondPetDiscountPercent / 100), 2);
        return [
            'firstPetRate' => $first,
            'additionalPetRate' => $additional,
            'perNightTotal' => round($first + max(0, $pets - 1) * $additional, 2),
        ];
    }

    /**
     * Build a boarding enquiry. Never throws on bad input.
     * $today (or $input['today']) overrides the reference date, for tests.
     *
     * @return array{ok:bool,errors:string[],reference:?string,
     *   accommodation:?array,pets:?int,checkIn:?string,checkOut:?string,
     *   nights:?int,regularNights:?int,peakNights:?int,peakLabels:string[],
     *   firstPetRate:?float,additionalPetRate:?float,perNightTotal:?float,
     *   regularAmount:?float,peakAmount:?float,accommodationSubtotal:?float,
     *   longStayDiscount:?float,accommodationTotal:?float,extras:array,
     *   extrasTotal:?float,total:?float,depositPercent:?float,
     *   deposit:?float,balance:?float,visitorName:string,petNames:string,
     *   notes:string,enquiryText:?string,whatsappUrl:?string,mailtoUrl:?string}
     */
    public static function quote(array $config, array $input, ?string $today = null): array
    {
        $fail = static fn(array $errors): array => [
            'ok' => false,
            'errors' => $errors,
            'reference' => null,
            'accommodation' => null,
            'pets' => null,
            'checkIn' => null,
            'checkOut' => null,
            'nights' => null,
            'regularNights' => null,
            'peakNights' => null,
            'peakLabels' => [],
            'firstPetRate' => null,
            'additionalPetRate' => null,
            'perNightTotal' => null,
            'regularAmount' => null,
            'peakAmount' => null,
            'accommodationSubtotal' => null,
            'longStayDiscount' => null,
            'accommodationTotal' => null,
            'extras' => [],
            'extrasTotal' => null,
            'total' => null,
            'depositPercent' => null,
            'deposit' => null,
            'balance' => null,
            'visitorName' => '',
            'petNames' => '',
            'notes' => '',
            'enquiryText' => null,
            'whatsappUrl' => null,
            'mailtoUrl' => null,
        ];

        $configErrors = self::validateConfig($config);
        if ($configErrors !== []) {
            return $fail($configErrors);
        }

        $today ??= is_string($input['today'] ?? null) ? $input['today'] : date('Y-m-d');
        if (!self::isValidDate($today)) {
            return $fail(['Invalid reference date.']);
        }

        $errors = [];
        $accommodationsById = [];
        foreach ($config['accommodations'] as $acc) {
            $accommodationsById[$acc['id']] = $acc;
        }
        $extrasById = [];
        foreach ($config['extras'] ?? [] as $extra) {
            $extrasById[$extra['id']] = $extra;
        }

        // --- accommodation and pets ---
        $accommodationId = $input['accommodationId'] ?? null;
        $accommodation = null;
        if (!is_string($accommodationId) || !isset($accommodationsById[$accommodationId])) {
            $errors[] = 'Please choose an accommodation.';
        } else {
            $accommodation = $accommodationsById[$accommodationId];
        }

        $pets = self::parseWhole($input['pets'] ?? null);
        if ($pets === null || $pets < 1) {
            $errors[] = 'Number of pets must be a whole number of at least 1.';
            $pets = null;
        } elseif ($accommodation !== null && $pets > (int)$accommodation['maxPets']) {
            $errors[] = trim($accommodation['name']) . ' can take at most '
                . (int)$accommodation['maxPets'] . ' pet'
                . ((int)$accommodation['maxPets'] === 1 ? '' : 's') . ' sharing.';
        }

        // --- dates and nights ---
        $checkIn = $input['checkIn'] ?? null;
        if (!is_string($checkIn) || !self::isValidDate($checkIn)) {
            $errors[] = 'Check-in date must be a valid date (YYYY-MM-DD).';
            $checkIn = null;
        } elseif ($checkIn < $today) {
            $errors[] = 'Check-in date cannot be in the past.';
        } elseif ($checkIn < self::addDays($today, (int)$config['leadTimeDays'])) {
            $errors[] = 'We need at least ' . (int)$config['leadTimeDays']
                . ' day' . ((int)$config['leadTimeDays'] === 1 ? '' : 's')
                . ' notice — earliest check-in is '
                . self::addDays($today, (int)$config['leadTimeDays']) . '.';
        }

        $checkOut = $input['checkOut'] ?? null;
        if (!is_string($checkOut) || !self::isValidDate($checkOut)) {
            $errors[] = 'Check-out date must be a valid date (YYYY-MM-DD).';
            $checkOut = null;
        }

        $nights = null;
        if ($checkIn !== null && $checkOut !== null) {
            $nights = self::daysBetween($checkIn, $checkOut);
            if ($nights < 1) {
                $errors[] = 'Check-out must be after check-in (at least 1 night).';
                $nights = null;
            } elseif ($nights < (int)$config['minNights'] || $nights > (int)$config['maxNights']) {
                $errors[] = 'Stay length must be between ' . (int)$config['minNights']
                    . ' and ' . (int)$config['maxNights'] . ' nights.';
            }
        }

        // Stay nights are check-in .. check-out minus one day; the
        // check-out day itself is not a night and may be a closed day.
        if ($checkIn !== null && $nights !== null && $nights >= 1 && $nights <= 366
            && !empty($config['blackoutDates'])) {
            $blackout = array_flip($config['blackoutDates']);
            for ($offset = 0; $offset < $nights; $offset++) {
                $date = self::addDays($checkIn, $offset);
                if (isset($blackout[$date])) {
                    $errors[] = 'We are closed on ' . $date
                        . ' — please choose dates that avoid that night.';
                    break;
                }
            }
        }

        // --- extras (duplicate ids are merged) ---
        $merged = []; // extraId => qty, first-seen order
        $rawExtras = $input['extras'] ?? [];
        if (!is_array($rawExtras)) {
            $errors[] = 'Extras must be a list.';
        } elseif (count($rawExtras) > self::MAX_EXTRA_LINES) {
            $errors[] = 'Too many extras (max ' . self::MAX_EXTRA_LINES . ').';
        } else {
            foreach ($rawExtras as $line) {
                if (!is_array($line)) {
                    $errors[] = 'Each extra must choose an extra and a quantity.';
                    continue;
                }
                $extraId = $line['id'] ?? null;
                if (!is_string($extraId) || !isset($extrasById[$extraId])) {
                    $errors[] = 'One of the chosen extras is not available.';
                    continue;
                }
                $qty = array_key_exists('qty', $line) ? self::parseWhole($line['qty']) : 1;
                if ($qty === null || $qty < 1 || $qty > self::MAX_EXTRA_QTY) {
                    $errors[] = 'Quantity for ' . trim($extrasById[$extraId]['name'])
                        . ' must be a whole number from 1 to ' . self::MAX_EXTRA_QTY . '.';
                    continue;
                }
                $merged[$extraId] = ($merged[$extraId] ?? 0) + $qty;
            }
            foreach ($merged as $extraId => $qty) {
                if ($qty > self::MAX_EXTRA_QTY) {
                    $errors[] = 'Quantity for ' . trim($extrasById[$extraId]['name'])
                        . ' must be at most ' . self::MAX_EXTRA_QTY . '.';
                }
            }
        }

        // --- visitor text and vaccination confirmation ---
        $visitorName = self::cleanText($input['visitorName'] ?? '');
        if ($visitorName === null) {
            $errors[] = 'Your name must be text.';
            $visitorName = '';
        } elseif (self::len($visitorName) > self::MAX_NAME_LENGTH) {
            $errors[] = 'Your name must be at most ' . self::MAX_NAME_LENGTH . ' characters.';
        }
        $petNames = self::cleanText($input['petNames'] ?? '');
        if ($petNames === null) {
            $errors[] = 'Pet names must be text.';
            $petNames = '';
        } elseif (self::len($petNames) > self::MAX_PET_NAMES_LENGTH) {
            $errors[] = 'Pet names must be at most ' . self::MAX_PET_NAMES_LENGTH . ' characters.';
        }
        $notes = self::cleanText($input['notes'] ?? '');
        if ($notes === null) {
            $errors[] = 'Notes must be text.';
            $notes = '';
        } elseif (self::len($notes) > self::MAX_NOTES_LENGTH) {
            $errors[] = 'Notes must be at most ' . self::MAX_NOTES_LENGTH . ' characters.';
        }

        if (($input['vaccinationsConfirmed'] ?? null) !== true) {
            $errors[] = 'Please confirm your pet\'s vaccinations are up to date — '
                . 'the business will check the records before confirming.';
        }

        if ($errors !== []) {
            return $fail($errors);
        }

        // --- peak nights (a night inside overlapping ranges counts once) ---
        $peakRanges = $config['peakRanges'] ?? [];
        $peakNights = 0;
        $peakLabels = [];
        for ($offset = 0; $offset < $nights; $offset++) {
            $date = self::addDays($checkIn, $offset);
            $isPeak = false;
            foreach ($peakRanges as $range) {
                if ($date >= $range['from'] && $date <= $range['to']) {
                    $isPeak = true;
                    $label = trim((string)($range['label'] ?? ''));
                    if ($label !== '' && !in_array($label, $peakLabels, true)) {
                        $peakLabels[] = $label;
                    }
                }
            }
            if ($isPeak) {
                $peakNights++;
            }
        }
        $regularNights = $nights - $peakNights;

        // --- pricing ---
        $perNight = self::perNight(
            (float)$accommodation['nightlyRate'],
            (float)$config['secondPetDiscountPercent'],
            $pets
        );
        $peakSurchargePercent = (float)$config['peakSurchargePercent'];
        $regularAmount = round($perNight['perNightTotal'] * $regularNights, 2);
        $peakAmount = round(
            $perNight['perNightTotal'] * $peakNights * (1 + $peakSurchargePercent / 100),
            2
        );
        $accommodationSubtotal = round($regularAmount + $peakAmount, 2);

        $longStayDiscount = 0.0;
        if ($nights >= (int)$config['longStayNights']) {
            $longStayDiscount = round(
                $accommodationSubtotal * (float)$config['longStayDiscountPercent'] / 100,
                2
            );
        }
        $accommodationTotal = round($accommodationSubtotal - $longStayDiscount, 2);

        $extraLines = [];
        $extrasTotal = 0.0;
        foreach ($merged as $extraId => $qty) {
            $extra = $extrasById[$extraId];
            $price = round((float)$extra['price'], 2);
            $multiplier = match ($extra['per']) {
                'night' => $nights,
                'pet' => $pets,
                'pet-night' => $pets * $nights,
                default => 1, // stay
            };
            $charge = round($price * $qty * $multiplier, 2);
            $extrasTotal = round($extrasTotal + $charge, 2);
            $extraLines[] = [
                'id' => $extraId,
                'name' => trim($extra['name']),
                'price' => $price,
                'per' => $extra['per'],
                'qty' => $qty,
                'charge' => $charge,
            ];
        }

        $total = round($accommodationTotal + $extrasTotal, 2);
        $depositPercent = (float)$config['depositPercent'];
        $deposit = round($total * $depositPercent / 100, 2);
        $balance = round($total - $deposit, 2);

        $canonicalExtras = [];
        foreach ($extraLines as $line) {
            $canonicalExtras[] = $line['id'] . ':' . $line['qty'];
        }
        sort($canonicalExtras);
        $reference = self::reference([
            $accommodationId, $pets, $checkIn, $checkOut,
            implode(',', $canonicalExtras), $visitorName, $petNames,
            number_format($total, 2, '.', ''),
            number_format($deposit, 2, '.', ''),
        ], $checkIn);

        $symbol = $config['currencySymbol'];
        $businessName = trim($config['businessName']);
        $text = ['Boarding enquiry ' . $reference . ' — ' . $businessName];
        if ($visitorName !== '') {
            $text[] = 'Name: ' . $visitorName;
        }
        $text[] = 'Pets: ' . $pets . ($petNames !== '' ? ' — ' . $petNames : '');
        $text[] = 'Accommodation: ' . trim($accommodation['name'])
            . ' (' . trim($accommodation['species']) . ')';
        $text[] = 'Check-in: ' . $checkIn . ' · Check-out: ' . $checkOut
            . ' (' . self::nightsLabel($nights) . ')';
        $text[] = 'Per night for ' . $pets . ' pet' . ($pets === 1 ? '' : 's') . ': '
            . self::formatMoney($symbol, $perNight['perNightTotal'])
            . ($pets > 1
                ? ' (first pet ' . self::formatMoney($symbol, $perNight['firstPetRate'])
                    . ', each additional pet '
                    . self::formatMoney($symbol, $perNight['additionalPetRate'])
                    . ' with ' . self::percentLabel((float)$config['secondPetDiscountPercent'])
                    . '% sharing discount)'
                : '');
        if ($regularNights > 0) {
            $text[] = 'Regular nights: ' . $regularNights . ' × '
                . self::formatMoney($symbol, $perNight['perNightTotal']) . ' = '
                . self::formatMoney($symbol, $regularAmount);
        }
        if ($peakNights > 0) {
            $text[] = 'Peak nights: ' . $peakNights . ' × '
                . self::formatMoney($symbol, $perNight['perNightTotal'])
                . ' + ' . self::percentLabel($peakSurchargePercent) . '% peak surcharge'
                . ($peakLabels !== [] ? ' (' . implode(', ', $peakLabels) . ')' : '')
                . ' = ' . self::formatMoney($symbol, $peakAmount);
        }
        $text[] = 'Accommodation subtotal: ' . self::formatMoney($symbol, $accommodationSubtotal);
        if ($longStayDiscount > 0) {
            $text[] = 'Long-stay discount ('
                . self::percentLabel((float)$config['longStayDiscountPercent'])
                . '% for ' . (int)$config['longStayNights'] . '+ nights): -'
                . self::formatMoney($symbol, $longStayDiscount);
            $text[] = 'Accommodation total: ' . self::formatMoney($symbol, $accommodationTotal);
        }
        foreach ($extraLines as $line) {
            $text[] = $line['name'] . ' × ' . $line['qty'] . ' ('
                . self::formatMoney($symbol, $line['price']) . ' '
                . self::perLabel($line['per']) . '): '
                . self::formatMoney($symbol, $line['charge']);
        }
        if ($extraLines !== []) {
            $text[] = 'Extras total: ' . self::formatMoney($symbol, $extrasTotal);
        }
        $text[] = 'Total: ' . self::formatMoney($symbol, $total);
        $text[] = 'Deposit to confirm (' . self::percentLabel($depositPercent) . '%): '
            . self::formatMoney($symbol, $deposit);
        $text[] = 'Balance: ' . self::formatMoney($symbol, $balance);
        $text[] = 'Vaccinations confirmed by visitor: yes (records to be checked by '
            . $businessName . ').';
        if ($notes !== '') {
            $text[] = 'Notes: ' . $notes;
        }
        $text[] = 'This is an enquiry only — no payment has been taken and no space is '
            . 'reserved yet. ' . $businessName
            . ' will confirm availability and vaccinations.';
        $enquiryText = implode("\n", $text);

        $whatsappUrl = null;
        $digits = preg_replace('/\D+/', '', (string)($config['whatsappNumber'] ?? ''));
        if ($digits !== '') {
            $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode($enquiryText);
        }

        $mailtoUrl = null;
        $contactEmail = trim((string)($config['contactEmail'] ?? ''));
        if ($contactEmail !== '') {
            $mailtoUrl = 'mailto:' . $contactEmail
                . '?subject=' . rawurlencode('Boarding enquiry ' . $reference)
                . '&body=' . rawurlencode($enquiryText);
        }

        return [
            'ok' => true,
            'errors' => [],
            'reference' => $reference,
            'accommodation' => [
                'id' => $accommodationId,
                'name' => trim($accommodation['name']),
                'species' => trim($accommodation['species']),
                'maxPets' => (int)$accommodation['maxPets'],
                'nightlyRate' => $perNight['firstPetRate'],
            ],
            'pets' => $pets,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'nights' => $nights,
            'regularNights' => $regularNights,
            'peakNights' => $peakNights,
            'peakLabels' => $peakLabels,
            'firstPetRate' => $perNight['firstPetRate'],
            'additionalPetRate' => $perNight['additionalPetRate'],
            'perNightTotal' => $perNight['perNightTotal'],
            'regularAmount' => $regularAmount,
            'peakAmount' => $peakAmount,
            'accommodationSubtotal' => $accommodationSubtotal,
            'longStayDiscount' => $longStayDiscount,
            'accommodationTotal' => $accommodationTotal,
            'extras' => $extraLines,
            'extrasTotal' => $extrasTotal,
            'total' => $total,
            'depositPercent' => $depositPercent,
            'deposit' => $deposit,
            'balance' => $balance,
            'visitorName' => $visitorName,
            'petNames' => $petNames,
            'notes' => $notes,
            'enquiryText' => $enquiryText,
            'whatsappUrl' => $whatsappUrl,
            'mailtoUrl' => $mailtoUrl,
        ];
    }

    /** Deterministic enquiry reference, e.g. PB-20270110-9F3A. Not a booking. */
    public static function reference(array $parts, string $checkIn): string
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
        return 'PB-' . str_replace('-', '', $checkIn) . '-'
            . strtoupper(substr(str_pad(dechex($hash), 8, '0', STR_PAD_LEFT), 0, 4));
    }

    public static function formatMoney(string $symbol, float $amount): string
    {
        $rounded = round($amount, 2);
        $sign = $rounded < 0 ? '-' : '';
        return $sign . $symbol . number_format(abs($rounded), 2, '.', ',');
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    public static function addDays(string $date, int $days): string
    {
        $dt = new \DateTimeImmutable($date . 'T00:00:00+00:00');
        return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    public static function daysBetween(string $from, string $to): int
    {
        $a = new \DateTimeImmutable($from . 'T00:00:00+00:00');
        $b = new \DateTimeImmutable($to . 'T00:00:00+00:00');
        return (int)$a->diff($b)->format('%r%a');
    }

    private static function nightsLabel(int $nights): string
    {
        return $nights . ' night' . ($nights === 1 ? '' : 's');
    }

    private static function perLabel(string $per): string
    {
        return match ($per) {
            'night' => 'per night',
            'pet' => 'per pet',
            'pet-night' => 'per pet per night',
            default => 'per stay',
        };
    }

    /** 25 -> "25", 12.5 -> "12.5" (mirrored in JS). */
    private static function percentLabel(float $percent): string
    {
        $label = number_format($percent, 2, '.', '');
        return rtrim(rtrim($label, '0'), '.');
    }

    /** Whole number from int/float/numeric-string input; null otherwise. */
    private static function parseWhole(mixed $value): ?int
    {
        if (is_bool($value) || $value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $float = (float)$value;
        if (!is_finite($float) || $float !== floor($float) || abs($float) > 1000000) {
            return null;
        }
        return (int)$float;
    }

    private static function isMoney(mixed $value): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && abs((float)$value) <= 100000;
    }

    private static function isPercent(mixed $value, float $max): bool
    {
        return !is_bool($value) && is_numeric($value) && is_finite((float)$value)
            && (float)$value >= 0 && (float)$value <= $max;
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
        if (is_bool($value) || (!is_string($value) && !is_numeric($value))) {
            return null;
        }
        return trim((string)$value);
    }

    private static function len(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
