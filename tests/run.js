'use strict';
// Standalone unit tests: node tests/run.js (parity with tests/run.php).
const pbd = require('../src/assets/dist/pet-boarding-desk.js');

let pass = 0;
let fail = 0;
function check(label, cond) {
  if (cond) pass++;
  else { fail++; console.log('FAIL: ' + label); }
}
function eq(label, got, want) {
  check(label + ' (got ' + JSON.stringify(got) + ', want ' + JSON.stringify(want) + ')', got === want);
}
function hasError(result, needle) {
  return result.errors.some(function (e) { return e.includes(needle); });
}

function config(overrides) {
  return Object.assign({
    businessName: 'Willow Creek Pet Boarding',
    currencySymbol: '$',
    currencyCode: 'USD',
    whatsappNumber: '+1 (555) 010-2030',
    contactEmail: 'stay@example.com',
    leadTimeDays: 3,
    minNights: 1,
    maxNights: 60,
    depositPercent: 25,
    secondPetDiscountPercent: 20,
    longStayNights: 14,
    longStayDiscountPercent: 10,
    peakSurchargePercent: 25,
    peakRanges: [{ from: '2027-01-15', to: '2027-01-16', label: 'Peak' }],
    blackoutDates: [],
    vaccinationText: 'Vaccinations must be up to date.',
    termsText: 'Enquiry only.',
    accommodations: [
      { id: 'dog-suite', name: 'Dog Suite', species: 'Dogs', description: 'Heated suite', maxPets: 3, nightlyRate: 45 },
      { id: 'cat-condo', name: 'Cat Condo', species: 'Cats', description: 'Cat wing', maxPets: 2, nightlyRate: 28 },
      { id: 'small-pet-pen', name: 'Small Pet Pen', species: 'Rabbits & small pets', description: 'Pen', maxPets: 4, nightlyRate: 18 }
    ],
    extras: [
      { id: 'extra-walk', name: 'Extra One-to-One Walk', price: 12, per: 'pet-night' },
      { id: 'bath-before-home', name: 'Bath Before Home Time', price: 25, per: 'pet' },
      { id: 'medication', name: 'Medication Administration', price: 5, per: 'night' },
      { id: 'photo-updates', name: 'Daily Photo Updates', price: 4, per: 'night' },
      { id: 'welcome-pack', name: 'Welcome Pack', price: 15, per: 'stay' }
    ]
  }, overrides || {});
}
function input(overrides) {
  return Object.assign({
    accommodationId: 'dog-suite',
    pets: 2,
    checkIn: '2027-01-10',
    checkOut: '2027-01-20',
    extras: [
      { id: 'bath-before-home', qty: 1 },
      { id: 'medication', qty: 1 }
    ],
    visitorName: 'Alex',
    petNames: 'Buddy, Milo',
    vaccinationsConfirmed: true
  }, overrides || {});
}
const today = '2027-01-01';
const noPeak = { peakRanges: [] };

// --- config validation ---
eq('default config valid', pbd.validateConfig(config()).length, 0);
check('empty business invalid', pbd.validateConfig(config({ businessName: '' })).length > 0);
check('long business invalid', pbd.validateConfig(config({ businessName: 'a'.repeat(121) })).length > 0);
check('empty symbol invalid', pbd.validateConfig(config({ currencySymbol: '' })).length > 0);
check('bad currency code invalid', pbd.validateConfig(config({ currencyCode: 'US' })).length > 0);
check('numeric currency code invalid', pbd.validateConfig(config({ currencyCode: '123' })).length > 0);
check('bad whatsapp invalid', pbd.validateConfig(config({ whatsappNumber: 'abc' })).length > 0);
check('short whatsapp invalid', pbd.validateConfig(config({ whatsappNumber: '+123' })).length > 0);
check('bad contact email invalid', pbd.validateConfig(config({ contactEmail: 'nope' })).length > 0);
check('negative lead invalid', pbd.validateConfig(config({ leadTimeDays: -1 })).length > 0);
check('fractional lead invalid', pbd.validateConfig(config({ leadTimeDays: 1.5 })).length > 0);
check('minNights 0 invalid', pbd.validateConfig(config({ minNights: 0 })).length > 0);
check('maxNights below min invalid', pbd.validateConfig(config({ minNights: 10, maxNights: 5 })).length > 0);
check('maxNights 366 invalid', pbd.validateConfig(config({ maxNights: 366 })).length > 0);
check('deposit over 100 invalid', pbd.validateConfig(config({ depositPercent: 101 })).length > 0);
check('deposit negative invalid', pbd.validateConfig(config({ depositPercent: -1 })).length > 0);
check('deposit 0 valid', pbd.validateConfig(config({ depositPercent: 0 })).length === 0);
check('deposit 100 valid', pbd.validateConfig(config({ depositPercent: 100 })).length === 0);
check('second-pet discount over 100 invalid', pbd.validateConfig(config({ secondPetDiscountPercent: 100.5 })).length > 0);
check('longStayNights 0 invalid', pbd.validateConfig(config({ longStayNights: 0 })).length > 0);
check('long-stay discount negative invalid', pbd.validateConfig(config({ longStayDiscountPercent: -5 })).length > 0);
check('peak surcharge over 500 invalid', pbd.validateConfig(config({ peakSurchargePercent: 501 })).length > 0);
check('peak surcharge 500 valid', pbd.validateConfig(config({ peakSurchargePercent: 500 })).length === 0);
check('peak range reversed invalid', pbd.validateConfig(config({
  peakRanges: [{ from: '2027-01-16', to: '2027-01-15', label: 'X' }] })).length > 0);
check('peak range bad date invalid', pbd.validateConfig(config({
  peakRanges: [{ from: '2027-02-30', to: '2027-03-01', label: 'X' }] })).length > 0);
check('peak range non-object invalid', pbd.validateConfig(config({ peakRanges: ['2027-01-15'] })).length > 0);
check('peak ranges non-list invalid', pbd.validateConfig(config({ peakRanges: 'x' })).length > 0);
check('blackout Feb 30 invalid', pbd.validateConfig(config({ blackoutDates: ['2027-02-30'] })).length > 0);
check('duplicate blackout invalid', pbd.validateConfig(config({ blackoutDates: ['2027-01-20', '2027-01-20'] })).length > 0);
check('no accommodations invalid', pbd.validateConfig(config({ accommodations: [] })).length > 0);
check('duplicate accommodation id invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'a', name: 'A', species: 'Dogs', maxPets: 1, nightlyRate: 10 },
  { id: 'a', name: 'B', species: 'Cats', maxPets: 1, nightlyRate: 10 }] })).length > 0);
check('bad accommodation id invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'Bad ID!', name: 'A', species: 'Dogs', maxPets: 1, nightlyRate: 10 }] })).length > 0);
check('empty species invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'a', name: 'A', species: '', maxPets: 1, nightlyRate: 10 }] })).length > 0);
check('maxPets 0 invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'a', name: 'A', species: 'Dogs', maxPets: 0, nightlyRate: 10 }] })).length > 0);
check('nightlyRate 0 invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'a', name: 'A', species: 'Dogs', maxPets: 1, nightlyRate: 0 }] })).length > 0);
check('nightlyRate negative invalid', pbd.validateConfig(config({ accommodations: [
  { id: 'a', name: 'A', species: 'Dogs', maxPets: 1, nightlyRate: -10 }] })).length > 0);
check('duplicate extra id invalid', pbd.validateConfig(config({ extras: [
  { id: 'a', name: 'A', price: 5, per: 'night' },
  { id: 'a', name: 'B', price: 5, per: 'stay' }] })).length > 0);
check('bad extra per invalid', pbd.validateConfig(config({ extras: [
  { id: 'a', name: 'A', price: 5, per: 'week' }] })).length > 0);
check('negative extra price invalid', pbd.validateConfig(config({ extras: [
  { id: 'a', name: 'A', price: -5, per: 'night' }] })).length > 0);
check('free extra valid', pbd.validateConfig(config({ extras: [
  { id: 'a', name: 'A', price: 0, per: 'stay' }] })).length === 0);
check('empty extras valid', pbd.validateConfig(config({ extras: [] })).length === 0);

// --- per-night sharing maths ---
eq('perNight 1 pet', pbd.perNight(45, 20, 1).perNightTotal, 45);
eq('perNight additional rate', pbd.perNight(45, 20, 2).additionalPetRate, 36);
eq('perNight 2 pets', pbd.perNight(45, 20, 2).perNightTotal, 81);
eq('perNight 3 pets', pbd.perNight(45, 20, 3).perNightTotal, 117);
eq('perNight cat 2 pets', pbd.perNight(28, 20, 2).perNightTotal, 50.4);
eq('perNight small pen 4 pets', pbd.perNight(18, 20, 4).perNightTotal, 61.2);
eq('perNight 0% discount', pbd.perNight(45, 0, 2).perNightTotal, 90);
eq('perNight 100% discount', pbd.perNight(45, 100, 3).perNightTotal, 45);

// --- worked example (must match README exactly) ---
let r = pbd.quote(config(), input(), today);
check('worked example ok', r.ok);
eq('worked nights', r.nights, 10);
eq('worked regular nights', r.regularNights, 8);
eq('worked peak nights', r.peakNights, 2);
eq('worked per night', r.perNightTotal, 81);
eq('worked regular amount', r.regularAmount, 648);
eq('worked peak amount', r.peakAmount, 202.5);
eq('worked accommodation subtotal', r.accommodationSubtotal, 850.5);
eq('worked no long-stay discount', r.longStayDiscount, 0);
eq('worked bath per pet', r.extras[0].charge, 50);
eq('worked medication per night', r.extras[1].charge, 50);
eq('worked extras total', r.extrasTotal, 100);
eq('worked total', r.total, 950.5);
eq('worked deposit half-up', r.deposit, 237.63);
eq('worked balance', r.balance, 712.87);
eq('worked reference', r.reference, 'PB-20270110-CCA6');
check('worked enquiry total line', r.enquiryText.includes('Total: $950.50'));
check('worked enquiry deposit line', r.enquiryText.includes('Deposit to confirm (25%): $237.63'));
check('worked enquiry peak line', r.enquiryText.includes('Peak nights: 2 × $81.00 + 25% peak surcharge (Peak) = $202.50'));
check('worked enquiry honest scope', r.enquiryText.includes('no payment has been taken and no space is reserved'));
check('worked whatsapp digits only', r.whatsappUrl.startsWith('https://wa.me/15550102030?text='));
check('worked mailto subject', r.mailtoUrl.startsWith('mailto:stay@example.com?subject=Boarding%20enquiry%20PB-20270110-CCA6'));

// --- peak boundaries and overlaps ---
r = pbd.quote(config(), input({ checkIn: '2027-01-14', checkOut: '2027-01-17', extras: [] }), today);
eq('peak boundary nights 14,15,16', r.peakNights, 2);
eq('peak boundary regular', r.regularNights, 1);
r = pbd.quote(config(), input({ checkIn: '2027-01-16', checkOut: '2027-01-17', extras: [] }), today);
eq('last peak night counts', r.peakNights, 1);
r = pbd.quote(config(), input({ checkIn: '2027-01-17', checkOut: '2027-01-18', extras: [] }), today);
eq('night after peak not peak', r.peakNights, 0);
r = pbd.quote(config(), input({ checkIn: '2027-01-13', checkOut: '2027-01-15', extras: [] }), today);
eq('peak starting on checkout day not counted', r.peakNights, 0);
r = pbd.quote(config({
  peakRanges: [
    { from: '2027-01-15', to: '2027-01-16', label: 'Peak' },
    { from: '2027-01-16', to: '2027-01-20', label: 'Holiday' }
  ]
}), input({ extras: [] }), today);
eq('overlapping peak ranges count night once', r.peakNights, 5);
eq('overlapping peak labels both kept', r.peakLabels.join(','), 'Peak,Holiday');
r = pbd.quote(config({ peakSurchargePercent: 0 }), input({ extras: [] }), today);
eq('peak surcharge 0 still counts nights', r.peakNights, 2);
eq('peak surcharge 0 amount', r.peakAmount, 162);

// --- blackout nights ---
const blackout = { blackoutDates: ['2027-01-10'] };
check('blackout first night rejected',
  hasError(pbd.quote(config(blackout), input(), today), 'closed on 2027-01-10'));
check('blackout last night rejected',
  hasError(pbd.quote(config({ blackoutDates: ['2027-01-19'] }), input(), today), 'closed on 2027-01-19'));
check('blackout checkout day allowed',
  pbd.quote(config({ blackoutDates: ['2027-01-20'] }), input(), today).ok);
check('blackout day before checkin allowed',
  pbd.quote(config({ blackoutDates: ['2027-01-09'] }), input(), today).ok);
check('blackout day after checkout allowed',
  pbd.quote(config({ blackoutDates: ['2027-01-21'] }), input(), today).ok);

// --- lead time, min/max nights ---
check('lead boundary earliest ok',
  pbd.quote(config(noPeak), input({ checkIn: '2027-01-04', checkOut: '2027-01-05', extras: [] }), today).ok);
check('lead one day short rejected',
  hasError(pbd.quote(config(noPeak), input({ checkIn: '2027-01-03', checkOut: '2027-01-05', extras: [] }), today), 'earliest check-in is 2027-01-04'));
check('past checkin rejected',
  hasError(pbd.quote(config(noPeak), input({ checkIn: '2026-12-31', checkOut: '2027-01-05', extras: [] }), today), 'cannot be in the past'));
check('lead 0 same-day ok',
  pbd.quote(config(Object.assign({ leadTimeDays: 0 }, noPeak)),
    input({ checkIn: '2027-01-01', checkOut: '2027-01-02', extras: [] }), today).ok);
check('min nights enforced',
  hasError(pbd.quote(config(Object.assign({ minNights: 2 }, noPeak)),
    input({ checkOut: '2027-01-11', extras: [] }), today), 'between 2 and 60 nights'));
r = pbd.quote(config(noPeak), input({ checkOut: '2027-03-11', extras: [] }), today);
check('max nights exact ok', r.ok && r.nights === 60);
check('max nights exceeded rejected',
  hasError(pbd.quote(config(noPeak), input({ checkOut: '2027-03-12', extras: [] }), today), 'between 1 and 60 nights'));

// --- pets and accommodation ---
check('maxPets exact ok', pbd.quote(config(), input({ pets: 3, extras: [] }), today).ok);
check('over maxPets rejected',
  hasError(pbd.quote(config(), input({ pets: 4, extras: [] }), today), 'at most 3 pets sharing'));
check('cat condo maxPets 2 enforced',
  hasError(pbd.quote(config(), input({ accommodationId: 'cat-condo', pets: 3, extras: [] }), today), 'at most 2 pets sharing'));
check('pets 0 rejected', !pbd.quote(config(), input({ pets: 0 }), today).ok);
check('pets negative rejected', !pbd.quote(config(), input({ pets: -1 }), today).ok);
check('pets fractional rejected', !pbd.quote(config(), input({ pets: 1.5 }), today).ok);
check('pets string number ok', pbd.quote(config(), input({ pets: '2' }), today).ok);
check('pets text rejected', !pbd.quote(config(), input({ pets: 'two' }), today).ok);
check('pets bool rejected', !pbd.quote(config(), input({ pets: true }), today).ok);
check('pets huge rejected', !pbd.quote(config(), input({ pets: 1000000000 }), today).ok);
check('unknown accommodation rejected',
  hasError(pbd.quote(config(), input({ accommodationId: 'penthouse' }), today), 'choose an accommodation'));
check('missing accommodation rejected', !pbd.quote(config(), input({ accommodationId: undefined }), today).ok);

// --- dates ---
check('Feb 30 rejected', !pbd.quote(config(), input({ checkIn: '2027-02-30', checkOut: '2027-03-02' }), today).ok);
check('Feb 29 non-leap rejected', !pbd.quote(config(), input({ checkIn: '2027-02-29', checkOut: '2027-03-02' }), today).ok);
r = pbd.quote(config(noPeak), input({ checkIn: '2028-02-29', checkOut: '2028-03-01', extras: [] }), '2028-02-01');
check('Feb 29 leap ok', r.ok && r.nights === 1);
check('checkout equals checkin rejected',
  hasError(pbd.quote(config(), input({ checkOut: '2027-01-10' }), today), 'Check-out must be after check-in'));
check('checkout before checkin rejected', !pbd.quote(config(), input({ checkOut: '2027-01-09' }), today).ok);
check('bad date format rejected', !pbd.quote(config(), input({ checkIn: '10/01/2027' }), today).ok);
eq('daysBetween year boundary', pbd.daysBetween('2026-12-30', '2027-01-02'), 3);
eq('addDays leap', pbd.addDays('2028-02-28', 1), '2028-02-29');

// --- long-stay discount ---
r = pbd.quote(config(noPeak), input({ pets: 1, checkOut: '2027-01-24', extras: [] }), today);
eq('long-stay threshold exact nights', r.nights, 14);
eq('long-stay subtotal', r.accommodationSubtotal, 630);
eq('long-stay discount amount', r.longStayDiscount, 63);
eq('long-stay total', r.total, 567);
eq('long-stay deposit', r.deposit, 141.75);
eq('long-stay balance', r.balance, 425.25);
r = pbd.quote(config(noPeak), input({ pets: 1, checkOut: '2027-01-23', extras: [] }), today);
eq('long-stay one under threshold no discount', r.longStayDiscount, 0);
eq('long-stay under total', r.total, 585);
r = pbd.quote(config(noPeak), input({ pets: 1, checkOut: '2027-01-24',
  extras: [{ id: 'medication', qty: 1 }] }), today);
eq('long-stay discount accommodation only', r.total, 637);
r = pbd.quote(config(Object.assign({ longStayDiscountPercent: 0 }, noPeak)),
  input({ pets: 1, checkOut: '2027-01-24', extras: [] }), today);
eq('long-stay 0 percent no discount', r.longStayDiscount, 0);

// --- extras: all per types, quantities, merging ---
r = pbd.quote(config(), input({ extras: [
  { id: 'extra-walk', qty: 1 },
  { id: 'welcome-pack', qty: 2 },
  { id: 'photo-updates', qty: 1 }
] }), today);
eq('extra pet-night charge', r.extras[0].charge, 240);
eq('extra stay charge qty 2', r.extras[1].charge, 30);
eq('extra night charge', r.extras[2].charge, 40);
eq('extras all types total', r.extrasTotal, 310);
r = pbd.quote(config(), input({ extras: [
  { id: 'medication', qty: 1 }, { id: 'medication', qty: 2 }
] }), today);
eq('duplicate extras merged count', r.extras.length, 1);
eq('duplicate extras merged qty', r.extras[0].qty, 3);
eq('duplicate extras merged charge', r.extras[0].charge, 150);
r = pbd.quote(config(), input({ extras: [{ id: 'medication' }] }), today);
eq('extra qty defaults to 1', r.extras[0].qty, 1);
check('unknown extra rejected',
  hasError(pbd.quote(config(), input({ extras: [{ id: 'spa-day', qty: 1 }] }), today), 'not available'));
check('extra qty 0 rejected', !pbd.quote(config(), input({ extras: [{ id: 'medication', qty: 0 }] }), today).ok);
check('extra qty negative rejected', !pbd.quote(config(), input({ extras: [{ id: 'medication', qty: -1 }] }), today).ok);
check('extra qty fractional rejected', !pbd.quote(config(), input({ extras: [{ id: 'medication', qty: 1.5 }] }), today).ok);
check('extra qty text rejected', !pbd.quote(config(), input({ extras: [{ id: 'medication', qty: 'x' }] }), today).ok);
check('extra qty over cap rejected', !pbd.quote(config(), input({ extras: [{ id: 'medication', qty: 101 }] }), today).ok);
check('extra merged over cap rejected', !pbd.quote(config(), input({ extras: [
  { id: 'medication', qty: 60 }, { id: 'medication', qty: 60 }] }), today).ok);
check('extras non-list rejected', !pbd.quote(config(), input({ extras: 'medication' }), today).ok);
r = pbd.quote(config(), input({ extras: [] }), today);
eq('no extras total zero', r.extrasTotal, 0);

// --- deposit rounding and percents ---
r = pbd.quote(config(Object.assign({ depositPercent: 0 }, noPeak)),
  input({ pets: 1, checkOut: '2027-01-11', extras: [] }), today);
eq('deposit 0 percent', r.deposit, 0);
eq('deposit 0 balance is total', r.balance, r.total);
r = pbd.quote(config(Object.assign({ depositPercent: 100 }, noPeak)),
  input({ pets: 1, checkOut: '2027-01-11', extras: [] }), today);
eq('deposit 100 percent', r.deposit, r.total);
eq('deposit 100 balance zero', r.balance, 0);
r = pbd.quote(config(noPeak), input({ accommodationId: 'cat-condo', pets: 1,
  checkOut: '2027-01-11', extras: [] }), today);
eq('cat condo one night total', r.total, 28);
eq('cat condo deposit', r.deposit, 7);

// --- vaccination confirmation ---
check('vaccinations false rejected',
  hasError(pbd.quote(config(), input({ vaccinationsConfirmed: false }), today), 'vaccinations are up to date'));
check('vaccinations missing rejected', !pbd.quote(config(), input({ vaccinationsConfirmed: undefined }), today).ok);
check('vaccinations string rejected', !pbd.quote(config(), input({ vaccinationsConfirmed: 'true' }), today).ok);
check('vaccinations 1 rejected', !pbd.quote(config(), input({ vaccinationsConfirmed: 1 }), today).ok);

// --- visitor text limits and wrong types ---
check('long visitor name rejected', !pbd.quote(config(), input({ visitorName: 'a'.repeat(81) }), today).ok);
check('long pet names rejected', !pbd.quote(config(), input({ petNames: 'a'.repeat(201) }), today).ok);
check('long notes rejected', !pbd.quote(config(), input({ notes: 'a'.repeat(501) }), today).ok);
check('notes object rejected', !pbd.quote(config(), input({ notes: { x: 1 } }), today).ok);
check('visitor name bool rejected', !pbd.quote(config(), input({ visitorName: true }), today).ok);
r = pbd.quote(config(), input({ notes: 'Raw fed, shy with strangers' }), today);
check('notes in enquiry', r.enquiryText.includes('Notes: Raw fed, shy with strangers'));

// --- reference determinism and order independence ---
const refA = pbd.quote(config(), input(), today).reference;
const refB = pbd.quote(config(), input({ extras: [
  { id: 'medication', qty: 1 }, { id: 'bath-before-home', qty: 1 }
] }), today).reference;
eq('reference extras order independent', refB, refA);
check('reference changes with pets',
  pbd.quote(config(), input({ pets: 3 }), today).reference !== refA);
check('reference format', /^PB-20270110-[0-9A-F]{4}$/.test(refA));

// --- links absent when not configured ---
r = pbd.quote(config({ whatsappNumber: '', contactEmail: '' }), input(), today);
eq('no whatsapp url when blank', r.whatsappUrl, null);
eq('no mailto url when blank', r.mailtoUrl, null);

// --- XSS-ish strings raw in plain text, encoded in links ---
const xss = '<script>alert(1)</script>';
r = pbd.quote(config(), input({ visitorName: xss, petNames: xss, notes: xss }), today);
check('xss quote still ok', r.ok);
check('xss raw in plain-text enquiry', r.enquiryText.includes(xss));
check('xss encoded in whatsapp url', !r.whatsappUrl.includes('<script>'));
check('xss encoded in mailto url', !r.mailtoUrl.includes('<script>'));

// --- today override and wrong-type input never throws ---
r = pbd.quote(config(noPeak), input({ checkIn: '2027-01-04', checkOut: '2027-01-05',
  extras: [], today: '2027-01-01' }));
check('input.today override works', r.ok);
check('empty config+input no exception', !pbd.quote({}, {}, today).ok);
check('null config+input no exception', !pbd.quote(null, null, today).ok);
check('invalid today rejected', !pbd.quote(config(), input(), 'not-a-date').ok);
check('invalid config rejected with errors', pbd.quote(config({ accommodations: [] }), input(), today).errors.length > 0);
eq('formatMoney thousands', pbd.formatMoney('$', 1234.5), '$1,234.50');
eq('formatMoney zero', pbd.formatMoney('£', 0), '£0.00');
check('isValidDate Feb 29 leap', pbd.isValidDate('2028-02-29'));
check('isValidDate Feb 29 non-leap false', !pbd.isValidDate('2027-02-29'));

console.log('\nJS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail > 0 ? 1 : 0);
