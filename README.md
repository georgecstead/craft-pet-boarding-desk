# Pet Boarding Desk for Craft CMS

A boarding enquiry desk for kennels, catteries and small-pet boarding
businesses — **without Craft Commerce** and without a monthly kennel
SaaS subscription. Visitors pick an accommodation, say how many pets
are sharing, choose check-in and check-out dates and extras, confirm
vaccinations, and send you the enquiry by WhatsApp, email or print; you
confirm availability and the vaccination records your usual way.

**Honest scope, up front:** this plugin takes **no payment**, reserves
**no space**, stores **no visitor data** and makes **no external
requests**. It is a boarding enquiry builder with correct nightly
maths — not a kennel management system, not a calendar and not a
checkout. If you need live kennel-run availability, card payment and
pet records, you need dedicated kennel software; if you take boarding
enquiries by phone, DM and email today, this gives that process a
proper front door at a one-time price instead of a monthly fee.

Store price: **$39 + $15/yr** renewal on the Craft Plugin Store.

## Features

- Accommodations by species (dog suites, cat condos, small-pet pens…)
  with a nightly rate and a cap on pets sharing one unit.
- **Sharing discount:** the first pet pays the full nightly rate, each
  additional pet sharing gets a configurable discount (default 20%).
- **Peak-season surcharges:** date ranges (Christmas, school holidays…)
  with a percentage surcharge on those nights only. A night inside
  overlapping ranges is surcharged once, never twice. Regular and peak
  nights are split out on the enquiry.
- **Long-stay discount** on the accommodation subtotal once a stay
  reaches your threshold (default 10% at 14+ nights); extras are not
  discounted.
- Extras priced **per night, per stay, per pet or per pet per night**
  (extra walks, bath before home time, medication, photo updates…),
  each with a quantity.
- **Deposit/balance split** (default 25% deposit to confirm), each on
  its own line so there are no surprises.
- Lead time (minimum notice), minimum/maximum stay in nights, and
  blackout dates no stay night may fall on — checking out on a closed
  day is allowed, because the check-out day is not a night.
- **Vaccination confirmation:** the visitor must tick that vaccinations
  are up to date before the enquiry can be sent, with your own
  vaccination wording beside the checkbox. You still check the records
  yourself — the plugin says so.
- Deterministic enquiry reference (`PB-20270110-CCA6`) the visitor can
  quote. The reference is **not** a booking.
- One-tap enquiry buttons: WhatsApp (`wa.me`), email (`mailto:`) and
  print — each hidden automatically when not configured.
- Control-panel settings with validated JSON for accommodations,
  extras, peak ranges and blackout dates, so agencies can version them
  in project config.
- Server-side `craft.petBoardingDesk.quote()` with exactly the same
  rules as the frontend widget (PHP and JS logic are mirror-tested).
- Dependency-free frontend JS/CSS; all visitor text is rendered with
  `textContent`, never as HTML.

## Requirements

- Craft CMS 5.0+
- PHP 8.2+

## Installation

Install from the Craft Plugin Store, or with Composer:

```bash
composer require georgecstead/craft-pet-boarding-desk
php craft plugin/install pet-boarding-desk
```

## Setup

In **Settings → Plugins → Pet Boarding Desk**, set your business name,
currency, WhatsApp number and/or contact email, lead time, stay-length
limits, deposit percent, sharing discount, long-stay threshold and
discount, peak surcharge, peak ranges, blackout dates, accommodations
and extras as JSON:

```json
[
  {"id": "dog-suite", "name": "Dog Suite", "species": "Dogs",
   "description": "Heated indoor suite with outdoor run and raised bed",
   "maxPets": 3, "nightlyRate": 45},
  {"id": "cat-condo", "name": "Cat Condo", "species": "Cats",
   "description": "Quiet cat-only wing with climbing shelves",
   "maxPets": 2, "nightlyRate": 28}
]
```

```json
[
  {"id": "extra-walk", "name": "Extra One-to-One Walk",
   "description": "An extra solo walk with a familiar handler",
   "price": 12, "per": "pet-night"},
  {"id": "bath-before-home", "name": "Bath Before Home Time",
   "description": "Bath and brush on the last day",
   "price": 25, "per": "pet"}
]
```

Peak ranges are inclusive date ranges with a label:

```json
[{"from": "2027-12-24", "to": "2027-12-26", "label": "Christmas"}]
```

`maxPets` caps how many pets one enquiry can put in a unit — it does
**not** track live availability across enquiries; you confirm that
yourself.

Then add the widget to any template:

```twig
{{ craft.petBoardingDesk.render() }}
```

Options: `heading`, `intro` and `idPrefix` (for multiple widgets on one
page):

```twig
{{ craft.petBoardingDesk.render({heading: 'Book a stay'}) }}
```

## Server-side quotes

Build the same enquiry in Twig for custom templates, emails or landing
pages:

```twig
{% set quote = craft.petBoardingDesk.quote({
    accommodationId: 'dog-suite',
    pets: 2,
    checkIn: '2027-01-10',
    checkOut: '2027-01-20',
    extras: [
        {id: 'bath-before-home', qty: 1},
        {id: 'medication', qty: 1},
    ],
    visitorName: 'Alex',
    petNames: 'Buddy, Milo',
    vaccinationsConfirmed: true,
}) %}

{% if quote.ok %}
    <p>Total: ${{ quote.total|number_format(2) }}</p>
    <p>Deposit to confirm: ${{ quote.deposit|number_format(2) }}</p>
    <p>Balance: ${{ quote.balance|number_format(2) }}</p>
    <p>{{ quote.nights }} nights · Ref {{ quote.reference }}</p>
{% else %}
    <ul>{% for error in quote.errors %}<li>{{ error }}</li>{% endfor %}</ul>
{% endif %}
```

Worked example: with the default settings plus a peak range of
2027-01-15 to 2027-01-16 (25% surcharge), that example returns: Dog
Suite at $45/night, second dog at $36 (20% sharing discount), so
$81.00 per night for 2 dogs; 8 regular nights × $81 = $648.00; 2 peak
nights × $81 + 25% = $202.50; accommodation subtotal **$850.50** (no
long-stay discount — 10 nights is under the 14-night threshold);
extras bath $25 per pet = $50.00 plus medication $5 per night =
$50.00; total **$950.50**; deposit 25% = **$237.63**; balance
**$712.87**; reference `PB-20270110-CCA6`.

`craft.petBoardingDesk.config()` returns the full settings array if you
need it in a template.

## FAQ

**Does it need Craft Commerce?**
No. It is deliberately Commerce-free: no products, carts or checkout.

**Does it take payment or reserve a space?**
No. Visitors send an enquiry by WhatsApp, email or print; you confirm
availability and vaccinations, then take the deposit your usual way.

**How does the sharing discount work?**
The first pet pays the full nightly rate. Each additional pet sharing
the same accommodation pays the nightly rate minus your sharing
discount percent. Two dogs in a $45 suite at 20% sharing discount cost
$45 + $36 = $81 per night.

**How do peak nights work?**
Nights (check-in up to the night before check-out) that fall inside any
peak range get the surcharge percent added. Overlapping ranges never
double-charge a night. The enquiry splits regular and peak nights so
the visitor can see exactly what they are paying for.

**Does it check real availability or vaccination records?**
No — and it says so on the widget. Sharing caps and blackout dates stop
impossible enquiries, and the visitor must confirm vaccinations are up
to date, but two enquiries can ask for the same suite on the same
weekend and records still need your eyes. You confirm before anything
is reserved.

**Is any visitor data stored?**
No. Nothing is saved to the database and the widget makes no external
requests. The enquiry only leaves the browser when the visitor taps
WhatsApp or email.

## AI assistance disclosure

This plugin was built with AI assistance and then deep-tested by the
developer: automated PHP and JS test suites (including peak-night
boundaries and overlaps, blackout first/last/check-out days, lead-time
edges, sharing and long-stay thresholds, deposit rounding and
leap-year dates), a live install on real Craft CMS 5, settings
validation, and front-end widget rendering. Test evidence ships in
`TEST-PROOF.md`.

## License

Proprietary Craft License — see `LICENSE.md`. One licensed copy per
production project.
