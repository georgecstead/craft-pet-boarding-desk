# Deep testing proof — Pet Boarding Desk 1.0.0 (2026-12-30)

- Unit tests: PHP `tests/run.php` **173/173 pass** and JS
  `tests/run.js` **173/173 pass** (parent re-ran both 2026-12-30;
  config validation edges; per-night sharing maths 1-4 pets at
  0/20/100% discount; peak boundary nights, peak on check-out day,
  overlapping peak ranges counted once, surcharge 0; blackout
  first/last stay night rejected, check-out day allowed; lead-time
  boundary/past/same-day; min/max nights exact and exceeded; maxPets
  exact and over; invalid dates incl. Feb 30, leap-year stay;
  long-stay threshold exact/under, accommodation-only; extras all
  four per-types with quantities, duplicates merged, over-cap
  rejected; deposit 0/25/100% and half-up rounding 237.625→237.63;
  vaccination confirmation false/missing/string/1 rejected;
  wrong-type/huge inputs with no exceptions; XSS-ish strings raw in
  plain-text enquiry, URL-encoded in WhatsApp/mailto; reference
  determinism and extras-order independence; PHP/JS parity incl.
  reference `PB-20270110-CCA6` on the test fixture).
- `php -l` clean on all PHP files; `node --check` clean on the JS.
- Worked example (both suites + live Craft): Dog Suite $45, 2 dogs,
  2027-01-10 → 2027-01-20 (10 nights), peak 2027-01-15..16 at 25%,
  second pet 20% off → per night $81.00, regular 8 × $81 = $648.00,
  peak 2 × $81 × 1.25 = $202.50, accommodation $850.50, extras bath
  $50 + medication $50, total $950.50, deposit $237.63, balance
  $712.87.
- Live install: real Craft CMS 5 + MariaDB harness
  (~/workspace/live-test/craft-site). VM had restarted; PHP 8.3 +
  extensions and MariaDB installed via apt (archive.ubuntu.com —
  cogentco mirror was failing), harness DB recreated from site .env,
  Craft reinstalled (project config reinstalled existing 5 plugins),
  composer path repo added, `php craft plugin/install
  pet-boarding-desk` success; plugin/list: Pet Boarding Desk 1.0.0
  Installed/Enabled Yes alongside the other five.
- Settings: validate=yes; savePluginSettings=ok (business name,
  WhatsApp, email, peak range saved); invalid accommodationsJson
  (bad id, maxPets 0, rate 0) and invalid peak range (2027-02-30)
  both rejected; CP settings template rendered 13,551 bytes with
  accommodationsJson + peakRangesJson fields.
- Server-side quote inside Craft (variable): worked example ok=1,
  nights=10, peakNights=2, accommodation=850.5, extras=100,
  total=950.5, deposit=237.63, balance=712.87, WhatsApp URL
  digits-only (wa.me/447700900123) with full enquiry text.
- Front end (php built-in server, temporary template section inserted
  before </body>, restored byte-exact afterwards — sha256 verified):
  HTTP 200, 35,527 bytes; widget rendered with Dog Suite/Cat Condo,
  honest no-payment/no-reservation note, CSS+JS assets enqueued
  (cpresources pet-boarding-desk.css/.js), config JSON
  attribute-escaped; Twig quote() matched worked example exactly.
  Existing Servings Quote calc on same page ok=1 total=1050.
- Security/privacy: no external requests, no visitor data stored, no
  payment taken, no space reserved (stated in README, widget,
  settings and every enquiry), JS renders visitor text with
  textContent only, enquiry links URL-encoded.
- Not tested: real browser click-through of the JS widget (logic
  covered by Node parity tests + server render), Craft 4 (declared
  ^5.0.0 only), screenshots (none claimed), actual WhatsApp/email
  delivery (links only, by design).
