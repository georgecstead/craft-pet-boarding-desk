<?php
// Standalone unit tests: php tests/run.php (no Craft needed).
require __DIR__ . '/../src/services/PetBoardingDesk.php';

use georgecstead\petboardingdesk\services\PetBoardingDesk;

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
function hasError(array $result, string $needle): bool
{
    foreach ($result['errors'] as $error) {
        if (str_contains($error, $needle)) {
            return true;
        }
    }
    return false;
}

function config(array $overrides = []): array
{
    return array_merge([
        'businessName' => 'Willow Creek Pet Boarding',
        'currencySymbol' => '$',
        'currencyCode' => 'USD',
        'whatsappNumber' => '+1 (555) 010-2030',
        'contactEmail' => 'stay@example.com',
        'leadTimeDays' => 3,
        'minNights' => 1,
        'maxNights' => 60,
        'depositPercent' => 25,
        'secondPetDiscountPercent' => 20,
        'longStayNights' => 14,
        'longStayDiscountPercent' => 10,
        'peakSurchargePercent' => 25,
        'peakRanges' => [['from' => '2027-01-15', 'to' => '2027-01-16', 'label' => 'Peak']],
        'blackoutDates' => [],
        'vaccinationText' => 'Vaccinations must be up to date.',
        'termsText' => 'Enquiry only.',
        'accommodations' => [
            ['id' => 'dog-suite', 'name' => 'Dog Suite', 'species' => 'Dogs',
                'description' => 'Heated suite', 'maxPets' => 3, 'nightlyRate' => 45],
            ['id' => 'cat-condo', 'name' => 'Cat Condo', 'species' => 'Cats',
                'description' => 'Cat wing', 'maxPets' => 2, 'nightlyRate' => 28],
            ['id' => 'small-pet-pen', 'name' => 'Small Pet Pen', 'species' => 'Rabbits & small pets',
                'description' => 'Pen', 'maxPets' => 4, 'nightlyRate' => 18],
        ],
        'extras' => [
            ['id' => 'extra-walk', 'name' => 'Extra One-to-One Walk', 'price' => 12, 'per' => 'pet-night'],
            ['id' => 'bath-before-home', 'name' => 'Bath Before Home Time', 'price' => 25, 'per' => 'pet'],
            ['id' => 'medication', 'name' => 'Medication Administration', 'price' => 5, 'per' => 'night'],
            ['id' => 'photo-updates', 'name' => 'Daily Photo Updates', 'price' => 4, 'per' => 'night'],
            ['id' => 'welcome-pack', 'name' => 'Welcome Pack', 'price' => 15, 'per' => 'stay'],
        ],
    ], $overrides);
}

function input(array $overrides = []): array
{
    return array_merge([
        'accommodationId' => 'dog-suite',
        'pets' => 2,
        'checkIn' => '2027-01-10',
        'checkOut' => '2027-01-20',
        'extras' => [
            ['id' => 'bath-before-home', 'qty' => 1],
            ['id' => 'medication', 'qty' => 1],
        ],
        'visitorName' => 'Alex',
        'petNames' => 'Buddy, Milo',
        'vaccinationsConfirmed' => true,
    ], $overrides);
}

$today = '2027-01-01';
$noPeak = ['peakRanges' => []];

// --- config validation ---
eq('default config valid', PetBoardingDesk::validateConfig(config()), []);
check('empty business invalid', PetBoardingDesk::validateConfig(config(['businessName' => ''])) !== []);
check('long business invalid', PetBoardingDesk::validateConfig(config(['businessName' => str_repeat('a', 121)])) !== []);
check('empty symbol invalid', PetBoardingDesk::validateConfig(config(['currencySymbol' => ''])) !== []);
check('bad currency code invalid', PetBoardingDesk::validateConfig(config(['currencyCode' => 'US'])) !== []);
check('numeric currency code invalid', PetBoardingDesk::validateConfig(config(['currencyCode' => '123'])) !== []);
check('bad whatsapp invalid', PetBoardingDesk::validateConfig(config(['whatsappNumber' => 'abc'])) !== []);
check('short whatsapp invalid', PetBoardingDesk::validateConfig(config(['whatsappNumber' => '+123'])) !== []);
check('bad contact email invalid', PetBoardingDesk::validateConfig(config(['contactEmail' => 'nope'])) !== []);
check('negative lead invalid', PetBoardingDesk::validateConfig(config(['leadTimeDays' => -1])) !== []);
check('fractional lead invalid', PetBoardingDesk::validateConfig(config(['leadTimeDays' => 1.5])) !== []);
check('minNights 0 invalid', PetBoardingDesk::validateConfig(config(['minNights' => 0])) !== []);
check('maxNights below min invalid', PetBoardingDesk::validateConfig(config(['minNights' => 10, 'maxNights' => 5])) !== []);
check('maxNights 366 invalid', PetBoardingDesk::validateConfig(config(['maxNights' => 366])) !== []);
check('deposit over 100 invalid', PetBoardingDesk::validateConfig(config(['depositPercent' => 101])) !== []);
check('deposit negative invalid', PetBoardingDesk::validateConfig(config(['depositPercent' => -1])) !== []);
check('deposit 0 valid', PetBoardingDesk::validateConfig(config(['depositPercent' => 0])) === []);
check('deposit 100 valid', PetBoardingDesk::validateConfig(config(['depositPercent' => 100])) === []);
check('second-pet discount over 100 invalid', PetBoardingDesk::validateConfig(config(['secondPetDiscountPercent' => 100.5])) !== []);
check('longStayNights 0 invalid', PetBoardingDesk::validateConfig(config(['longStayNights' => 0])) !== []);
check('long-stay discount negative invalid', PetBoardingDesk::validateConfig(config(['longStayDiscountPercent' => -5])) !== []);
check('peak surcharge over 500 invalid', PetBoardingDesk::validateConfig(config(['peakSurchargePercent' => 501])) !== []);
check('peak surcharge 500 valid', PetBoardingDesk::validateConfig(config(['peakSurchargePercent' => 500])) === []);
check('peak range reversed invalid', PetBoardingDesk::validateConfig(config([
    'peakRanges' => [['from' => '2027-01-16', 'to' => '2027-01-15', 'label' => 'X']]])) !== []);
check('peak range bad date invalid', PetBoardingDesk::validateConfig(config([
    'peakRanges' => [['from' => '2027-02-30', 'to' => '2027-03-01', 'label' => 'X']]])) !== []);
check('peak range non-object invalid', PetBoardingDesk::validateConfig(config(['peakRanges' => ['2027-01-15']])) !== []);
check('peak ranges non-list invalid', PetBoardingDesk::validateConfig(config(['peakRanges' => 'x'])) !== []);
check('blackout Feb 30 invalid', PetBoardingDesk::validateConfig(config(['blackoutDates' => ['2027-02-30']])) !== []);
check('duplicate blackout invalid', PetBoardingDesk::validateConfig(config(['blackoutDates' => ['2027-01-20', '2027-01-20']])) !== []);
check('no accommodations invalid', PetBoardingDesk::validateConfig(config(['accommodations' => []])) !== []);
check('duplicate accommodation id invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'a', 'name' => 'A', 'species' => 'Dogs', 'maxPets' => 1, 'nightlyRate' => 10],
    ['id' => 'a', 'name' => 'B', 'species' => 'Cats', 'maxPets' => 1, 'nightlyRate' => 10]]])) !== []);
check('bad accommodation id invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'Bad ID!', 'name' => 'A', 'species' => 'Dogs', 'maxPets' => 1, 'nightlyRate' => 10]]])) !== []);
check('empty species invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'a', 'name' => 'A', 'species' => '', 'maxPets' => 1, 'nightlyRate' => 10]]])) !== []);
check('maxPets 0 invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'a', 'name' => 'A', 'species' => 'Dogs', 'maxPets' => 0, 'nightlyRate' => 10]]])) !== []);
check('nightlyRate 0 invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'a', 'name' => 'A', 'species' => 'Dogs', 'maxPets' => 1, 'nightlyRate' => 0]]])) !== []);
check('nightlyRate negative invalid', PetBoardingDesk::validateConfig(config(['accommodations' => [
    ['id' => 'a', 'name' => 'A', 'species' => 'Dogs', 'maxPets' => 1, 'nightlyRate' => -10]]])) !== []);
check('duplicate extra id invalid', PetBoardingDesk::validateConfig(config(['extras' => [
    ['id' => 'a', 'name' => 'A', 'price' => 5, 'per' => 'night'],
    ['id' => 'a', 'name' => 'B', 'price' => 5, 'per' => 'stay']]])) !== []);
check('bad extra per invalid', PetBoardingDesk::validateConfig(config(['extras' => [
    ['id' => 'a', 'name' => 'A', 'price' => 5, 'per' => 'week']]])) !== []);
check('negative extra price invalid', PetBoardingDesk::validateConfig(config(['extras' => [
    ['id' => 'a', 'name' => 'A', 'price' => -5, 'per' => 'night']]])) !== []);
check('free extra valid', PetBoardingDesk::validateConfig(config(['extras' => [
    ['id' => 'a', 'name' => 'A', 'price' => 0, 'per' => 'stay']]])) === []);
check('empty extras valid', PetBoardingDesk::validateConfig(config(['extras' => []])) === []);

// --- per-night sharing maths ---
eq('perNight 1 pet', PetBoardingDesk::perNight(45, 20, 1)['perNightTotal'], 45.0);
eq('perNight additional rate', PetBoardingDesk::perNight(45, 20, 2)['additionalPetRate'], 36.0);
eq('perNight 2 pets', PetBoardingDesk::perNight(45, 20, 2)['perNightTotal'], 81.0);
eq('perNight 3 pets', PetBoardingDesk::perNight(45, 20, 3)['perNightTotal'], 117.0);
eq('perNight cat 2 pets', PetBoardingDesk::perNight(28, 20, 2)['perNightTotal'], 50.4);
eq('perNight small pen 4 pets', PetBoardingDesk::perNight(18, 20, 4)['perNightTotal'], 61.2);
eq('perNight 0% discount', PetBoardingDesk::perNight(45, 0, 2)['perNightTotal'], 90.0);
eq('perNight 100% discount', PetBoardingDesk::perNight(45, 100, 3)['perNightTotal'], 45.0);

// --- worked example (must match README exactly) ---
$r = PetBoardingDesk::quote(config(), input(), $today);
check('worked example ok', $r['ok']);
eq('worked nights', $r['nights'], 10);
eq('worked regular nights', $r['regularNights'], 8);
eq('worked peak nights', $r['peakNights'], 2);
eq('worked per night', $r['perNightTotal'], 81.0);
eq('worked regular amount', $r['regularAmount'], 648.0);
eq('worked peak amount', $r['peakAmount'], 202.5);
eq('worked accommodation subtotal', $r['accommodationSubtotal'], 850.5);
eq('worked no long-stay discount', $r['longStayDiscount'], 0.0);
eq('worked bath per pet', $r['extras'][0]['charge'], 50.0);
eq('worked medication per night', $r['extras'][1]['charge'], 50.0);
eq('worked extras total', $r['extrasTotal'], 100.0);
eq('worked total', $r['total'], 950.5);
eq('worked deposit half-up', $r['deposit'], 237.63);
eq('worked balance', $r['balance'], 712.87);
eq('worked reference', $r['reference'], 'PB-20270110-CCA6');
check('worked enquiry total line', str_contains($r['enquiryText'], 'Total: $950.50'));
check('worked enquiry deposit line', str_contains($r['enquiryText'], 'Deposit to confirm (25%): $237.63'));
check('worked enquiry peak line', str_contains($r['enquiryText'], 'Peak nights: 2 × $81.00 + 25% peak surcharge (Peak) = $202.50'));
check('worked enquiry honest scope', str_contains($r['enquiryText'], 'no payment has been taken and no space is reserved'));
check('worked whatsapp digits only', str_starts_with($r['whatsappUrl'], 'https://wa.me/15550102030?text='));
check('worked mailto subject', str_starts_with($r['mailtoUrl'], 'mailto:stay@example.com?subject=Boarding%20enquiry%20PB-20270110-CCA6'));

// --- peak boundaries and overlaps ---
$r = PetBoardingDesk::quote(config(), input(['checkIn' => '2027-01-14', 'checkOut' => '2027-01-17', 'extras' => []]), $today);
eq('peak boundary nights 14,15,16', $r['peakNights'], 2);
eq('peak boundary regular', $r['regularNights'], 1);
$r = PetBoardingDesk::quote(config(), input(['checkIn' => '2027-01-16', 'checkOut' => '2027-01-17', 'extras' => []]), $today);
eq('last peak night counts', $r['peakNights'], 1);
$r = PetBoardingDesk::quote(config(), input(['checkIn' => '2027-01-17', 'checkOut' => '2027-01-18', 'extras' => []]), $today);
eq('night after peak not peak', $r['peakNights'], 0);
$r = PetBoardingDesk::quote(config(), input(['checkIn' => '2027-01-13', 'checkOut' => '2027-01-15', 'extras' => []]), $today);
eq('peak starting on checkout day not counted', $r['peakNights'], 0);
$r = PetBoardingDesk::quote(config([
    'peakRanges' => [
        ['from' => '2027-01-15', 'to' => '2027-01-16', 'label' => 'Peak'],
        ['from' => '2027-01-16', 'to' => '2027-01-20', 'label' => 'Holiday'],
    ],
]), input(['extras' => []]), $today);
eq('overlapping peak ranges count night once', $r['peakNights'], 5);
eq('overlapping peak labels both kept', implode(',', $r['peakLabels']), 'Peak,Holiday');
$r = PetBoardingDesk::quote(config(['peakSurchargePercent' => 0]), input(['extras' => []]), $today);
eq('peak surcharge 0 still counts nights', $r['peakNights'], 2);
eq('peak surcharge 0 amount', $r['peakAmount'], 162.0);

// --- blackout nights ---
check('blackout first night rejected',
    hasError(PetBoardingDesk::quote(config(['blackoutDates' => ['2027-01-10']]), input(), $today), 'closed on 2027-01-10'));
check('blackout last night rejected',
    hasError(PetBoardingDesk::quote(config(['blackoutDates' => ['2027-01-19']]), input(), $today), 'closed on 2027-01-19'));
check('blackout checkout day allowed',
    PetBoardingDesk::quote(config(['blackoutDates' => ['2027-01-20']]), input(), $today)['ok']);
check('blackout day before checkin allowed',
    PetBoardingDesk::quote(config(['blackoutDates' => ['2027-01-09']]), input(), $today)['ok']);
check('blackout day after checkout allowed',
    PetBoardingDesk::quote(config(['blackoutDates' => ['2027-01-21']]), input(), $today)['ok']);

// --- lead time, min/max nights ---
check('lead boundary earliest ok',
    PetBoardingDesk::quote(config($noPeak), input(['checkIn' => '2027-01-04', 'checkOut' => '2027-01-05', 'extras' => []]), $today)['ok']);
check('lead one day short rejected',
    hasError(PetBoardingDesk::quote(config($noPeak), input(['checkIn' => '2027-01-03', 'checkOut' => '2027-01-05', 'extras' => []]), $today), 'earliest check-in is 2027-01-04'));
check('past checkin rejected',
    hasError(PetBoardingDesk::quote(config($noPeak), input(['checkIn' => '2026-12-31', 'checkOut' => '2027-01-05', 'extras' => []]), $today), 'cannot be in the past'));
check('lead 0 same-day ok',
    PetBoardingDesk::quote(config(array_merge(['leadTimeDays' => 0], $noPeak)),
        input(['checkIn' => '2027-01-01', 'checkOut' => '2027-01-02', 'extras' => []]), $today)['ok']);
check('min nights enforced',
    hasError(PetBoardingDesk::quote(config(array_merge(['minNights' => 2], $noPeak)),
        input(['checkOut' => '2027-01-11', 'extras' => []]), $today), 'between 2 and 60 nights'));
$r = PetBoardingDesk::quote(config($noPeak), input(['checkOut' => '2027-03-11', 'extras' => []]), $today);
check('max nights exact ok', $r['ok'] && $r['nights'] === 60);
check('max nights exceeded rejected',
    hasError(PetBoardingDesk::quote(config($noPeak), input(['checkOut' => '2027-03-12', 'extras' => []]), $today), 'between 1 and 60 nights'));

// --- pets and accommodation ---
check('maxPets exact ok', PetBoardingDesk::quote(config(), input(['pets' => 3, 'extras' => []]), $today)['ok']);
check('over maxPets rejected',
    hasError(PetBoardingDesk::quote(config(), input(['pets' => 4, 'extras' => []]), $today), 'at most 3 pets sharing'));
check('cat condo maxPets 2 enforced',
    hasError(PetBoardingDesk::quote(config(), input(['accommodationId' => 'cat-condo', 'pets' => 3, 'extras' => []]), $today), 'at most 2 pets sharing'));
check('pets 0 rejected', !PetBoardingDesk::quote(config(), input(['pets' => 0]), $today)['ok']);
check('pets negative rejected', !PetBoardingDesk::quote(config(), input(['pets' => -1]), $today)['ok']);
check('pets fractional rejected', !PetBoardingDesk::quote(config(), input(['pets' => 1.5]), $today)['ok']);
check('pets string number ok', PetBoardingDesk::quote(config(), input(['pets' => '2']), $today)['ok']);
check('pets text rejected', !PetBoardingDesk::quote(config(), input(['pets' => 'two']), $today)['ok']);
check('pets bool rejected', !PetBoardingDesk::quote(config(), input(['pets' => true]), $today)['ok']);
check('pets huge rejected', !PetBoardingDesk::quote(config(), input(['pets' => 1000000000]), $today)['ok']);
check('unknown accommodation rejected',
    hasError(PetBoardingDesk::quote(config(), input(['accommodationId' => 'penthouse']), $today), 'choose an accommodation'));
check('missing accommodation rejected', !PetBoardingDesk::quote(config(), input(['accommodationId' => null]), $today)['ok']);

// --- dates ---
check('Feb 30 rejected', !PetBoardingDesk::quote(config(), input(['checkIn' => '2027-02-30', 'checkOut' => '2027-03-02']), $today)['ok']);
check('Feb 29 non-leap rejected', !PetBoardingDesk::quote(config(), input(['checkIn' => '2027-02-29', 'checkOut' => '2027-03-02']), $today)['ok']);
$r = PetBoardingDesk::quote(config($noPeak), input(['checkIn' => '2028-02-29', 'checkOut' => '2028-03-01', 'extras' => []]), '2028-02-01');
check('Feb 29 leap ok', $r['ok'] && $r['nights'] === 1);
check('checkout equals checkin rejected',
    hasError(PetBoardingDesk::quote(config(), input(['checkOut' => '2027-01-10']), $today), 'Check-out must be after check-in'));
check('checkout before checkin rejected', !PetBoardingDesk::quote(config(), input(['checkOut' => '2027-01-09']), $today)['ok']);
check('bad date format rejected', !PetBoardingDesk::quote(config(), input(['checkIn' => '10/01/2027']), $today)['ok']);
eq('daysBetween year boundary', PetBoardingDesk::daysBetween('2026-12-30', '2027-01-02'), 3);
eq('addDays leap', PetBoardingDesk::addDays('2028-02-28', 1), '2028-02-29');

// --- long-stay discount ---
$r = PetBoardingDesk::quote(config($noPeak), input(['pets' => 1, 'checkOut' => '2027-01-24', 'extras' => []]), $today);
eq('long-stay threshold exact nights', $r['nights'], 14);
eq('long-stay subtotal', $r['accommodationSubtotal'], 630.0);
eq('long-stay discount amount', $r['longStayDiscount'], 63.0);
eq('long-stay total', $r['total'], 567.0);
eq('long-stay deposit', $r['deposit'], 141.75);
eq('long-stay balance', $r['balance'], 425.25);
$r = PetBoardingDesk::quote(config($noPeak), input(['pets' => 1, 'checkOut' => '2027-01-23', 'extras' => []]), $today);
eq('long-stay one under threshold no discount', $r['longStayDiscount'], 0.0);
eq('long-stay under total', $r['total'], 585.0);
$r = PetBoardingDesk::quote(config($noPeak), input(['pets' => 1, 'checkOut' => '2027-01-24',
    'extras' => [['id' => 'medication', 'qty' => 1]]]), $today);
eq('long-stay discount accommodation only', $r['total'], 637.0);
$r = PetBoardingDesk::quote(config(array_merge(['longStayDiscountPercent' => 0], $noPeak)),
    input(['pets' => 1, 'checkOut' => '2027-01-24', 'extras' => []]), $today);
eq('long-stay 0 percent no discount', $r['longStayDiscount'], 0.0);

// --- extras: all per types, quantities, merging ---
$r = PetBoardingDesk::quote(config(), input(['extras' => [
    ['id' => 'extra-walk', 'qty' => 1],
    ['id' => 'welcome-pack', 'qty' => 2],
    ['id' => 'photo-updates', 'qty' => 1],
]]), $today);
eq('extra pet-night charge', $r['extras'][0]['charge'], 240.0);
eq('extra stay charge qty 2', $r['extras'][1]['charge'], 30.0);
eq('extra night charge', $r['extras'][2]['charge'], 40.0);
eq('extras all types total', $r['extrasTotal'], 310.0);
$r = PetBoardingDesk::quote(config(), input(['extras' => [
    ['id' => 'medication', 'qty' => 1], ['id' => 'medication', 'qty' => 2],
]]), $today);
eq('duplicate extras merged count', count($r['extras']), 1);
eq('duplicate extras merged qty', $r['extras'][0]['qty'], 3);
eq('duplicate extras merged charge', $r['extras'][0]['charge'], 150.0);
$r = PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication']]]), $today);
eq('extra qty defaults to 1', $r['extras'][0]['qty'], 1);
check('unknown extra rejected',
    hasError(PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'spa-day', 'qty' => 1]]]), $today), 'not available'));
check('extra qty 0 rejected', !PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication', 'qty' => 0]]]), $today)['ok']);
check('extra qty negative rejected', !PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication', 'qty' => -1]]]), $today)['ok']);
check('extra qty fractional rejected', !PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication', 'qty' => 1.5]]]), $today)['ok']);
check('extra qty text rejected', !PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication', 'qty' => 'x']]]), $today)['ok']);
check('extra qty over cap rejected', !PetBoardingDesk::quote(config(), input(['extras' => [['id' => 'medication', 'qty' => 101]]]), $today)['ok']);
check('extra merged over cap rejected', !PetBoardingDesk::quote(config(), input(['extras' => [
    ['id' => 'medication', 'qty' => 60], ['id' => 'medication', 'qty' => 60]]]), $today)['ok']);
check('extras non-list rejected', !PetBoardingDesk::quote(config(), input(['extras' => 'medication']), $today)['ok']);
$r = PetBoardingDesk::quote(config(), input(['extras' => []]), $today);
eq('no extras total zero', $r['extrasTotal'], 0.0);

// --- deposit rounding and percents ---
$r = PetBoardingDesk::quote(config(array_merge(['depositPercent' => 0], $noPeak)),
    input(['pets' => 1, 'checkOut' => '2027-01-11', 'extras' => []]), $today);
eq('deposit 0 percent', $r['deposit'], 0.0);
eq('deposit 0 balance is total', $r['balance'], $r['total']);
$r = PetBoardingDesk::quote(config(array_merge(['depositPercent' => 100], $noPeak)),
    input(['pets' => 1, 'checkOut' => '2027-01-11', 'extras' => []]), $today);
eq('deposit 100 percent', $r['deposit'], $r['total']);
eq('deposit 100 balance zero', $r['balance'], 0.0);
$r = PetBoardingDesk::quote(config($noPeak), input(['accommodationId' => 'cat-condo', 'pets' => 1,
    'checkOut' => '2027-01-11', 'extras' => []]), $today);
eq('cat condo one night total', $r['total'], 28.0);
eq('cat condo deposit', $r['deposit'], 7.0);

// --- vaccination confirmation ---
check('vaccinations false rejected',
    hasError(PetBoardingDesk::quote(config(), input(['vaccinationsConfirmed' => false]), $today), 'vaccinations are up to date'));
$noVacc = input();
unset($noVacc['vaccinationsConfirmed']);
check('vaccinations missing rejected', !PetBoardingDesk::quote(config(), $noVacc, $today)['ok']);
check('vaccinations string rejected', !PetBoardingDesk::quote(config(), input(['vaccinationsConfirmed' => 'true']), $today)['ok']);
check('vaccinations 1 rejected', !PetBoardingDesk::quote(config(), input(['vaccinationsConfirmed' => 1]), $today)['ok']);

// --- visitor text limits and wrong types ---
check('long visitor name rejected', !PetBoardingDesk::quote(config(), input(['visitorName' => str_repeat('a', 81)]), $today)['ok']);
check('long pet names rejected', !PetBoardingDesk::quote(config(), input(['petNames' => str_repeat('a', 201)]), $today)['ok']);
check('long notes rejected', !PetBoardingDesk::quote(config(), input(['notes' => str_repeat('a', 501)]), $today)['ok']);
check('notes array rejected', !PetBoardingDesk::quote(config(), input(['notes' => ['x' => 1]]), $today)['ok']);
check('visitor name bool rejected', !PetBoardingDesk::quote(config(), input(['visitorName' => true]), $today)['ok']);
$r = PetBoardingDesk::quote(config(), input(['notes' => 'Raw fed, shy with strangers']), $today);
check('notes in enquiry', str_contains($r['enquiryText'], 'Notes: Raw fed, shy with strangers'));

// --- reference determinism and order independence ---
$refA = PetBoardingDesk::quote(config(), input(), $today)['reference'];
$refB = PetBoardingDesk::quote(config(), input(['extras' => [
    ['id' => 'medication', 'qty' => 1], ['id' => 'bath-before-home', 'qty' => 1],
]]), $today)['reference'];
eq('reference extras order independent', $refB, $refA);
check('reference changes with pets',
    PetBoardingDesk::quote(config(), input(['pets' => 3]), $today)['reference'] !== $refA);
check('reference format', (bool)preg_match('/^PB-20270110-[0-9A-F]{4}$/', $refA));

// --- links absent when not configured ---
$r = PetBoardingDesk::quote(config(['whatsappNumber' => '', 'contactEmail' => '']), input(), $today);
eq('no whatsapp url when blank', $r['whatsappUrl'], null);
eq('no mailto url when blank', $r['mailtoUrl'], null);

// --- XSS-ish strings raw in plain text, encoded in links ---
$xss = '<script>alert(1)</script>';
$r = PetBoardingDesk::quote(config(), input(['visitorName' => $xss, 'petNames' => $xss, 'notes' => $xss]), $today);
check('xss quote still ok', $r['ok']);
check('xss raw in plain-text enquiry', str_contains($r['enquiryText'], $xss));
check('xss encoded in whatsapp url', !str_contains($r['whatsappUrl'], '<script>')
    && str_contains($r['whatsappUrl'], rawurlencode($xss)));
check('xss encoded in mailto url', !str_contains($r['mailtoUrl'], '<script>'));

// --- today override and wrong-type input never throws ---
$r = PetBoardingDesk::quote(config($noPeak), input(['checkIn' => '2027-01-04', 'checkOut' => '2027-01-05',
    'extras' => [], 'today' => '2027-01-01']));
check('input.today override works', $r['ok']);
check('empty config+input no exception', !PetBoardingDesk::quote([], [], $today)['ok']);
check('empty input no exception', !PetBoardingDesk::quote(config(), [], $today)['ok']);
check('invalid today rejected', !PetBoardingDesk::quote(config(), input(), 'not-a-date')['ok']);
check('invalid config rejected with errors', PetBoardingDesk::quote(config(['accommodations' => []]), input(), $today)['errors'] !== []);
eq('formatMoney thousands', PetBoardingDesk::formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', PetBoardingDesk::formatMoney('£', 0), '£0.00');
check('isValidDate Feb 29 leap', PetBoardingDesk::isValidDate('2028-02-29'));
check('isValidDate Feb 29 non-leap false', !PetBoardingDesk::isValidDate('2027-02-29'));

echo "\nPHP: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
