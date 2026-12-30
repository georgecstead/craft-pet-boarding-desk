# Release Notes for Pet Boarding Desk

## 1.0.0 - 2026-12-30

### Added
- Boarding enquiry widget (`craft.petBoardingDesk.render()`) for kennels,
  catteries and small-pet boarding businesses: accommodation select with
  species and sharing caps, pet count, check-in/check-out dates, extras
  with quantities, pet names and notes, and a vaccination confirmation —
  without Craft Commerce or any kennel SaaS subscription.
- Nightly pricing with a sharing discount for each additional pet,
  peak-season surcharge ranges (a night inside overlapping ranges is
  surcharged once), long-stay discount on accommodation, extras priced
  per night, per stay, per pet or per pet per night, and a
  deposit/balance split. Lead time, minimum/maximum stay and blackout
  nights (checking out on a closed day is allowed) are enforced.
- Live summary with regular/peak night split, deterministic enquiry
  reference, and WhatsApp / email / print enquiry buttons. The plugin
  takes no payment and reserves no space — the business confirms
  availability and vaccinations itself. No visitor data stored, no
  external requests; dependency-free JS mirrors the tested PHP logic.
- Control-panel settings with validated JSON for accommodations, extras,
  peak ranges and blackout dates.
- Server-side `craft.petBoardingDesk.quote()` and `config()` for custom
  templates, with identical validation to the widget.
