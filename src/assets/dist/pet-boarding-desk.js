'use strict';
/*
 * Pet Boarding Desk — dependency-free frontend mirror of
 * src/services/PetBoardingDesk.php quote(). Builds a boarding ENQUIRY
 * only: no payment is taken, no space is reserved, no visitor data is
 * stored and no external requests are made. The business confirms
 * availability and vaccinations itself.
 */
(function () {
  var EXTRA_PER = ['night', 'stay', 'pet', 'pet-night'];
  var MAX_NAME_LENGTH = 80;
  var MAX_PET_NAMES_LENGTH = 200;
  var MAX_NOTES_LENGTH = 500;
  var MAX_EXTRA_LINES = 50;
  var MAX_EXTRA_QTY = 100;

  function isNum(v) {
    return (typeof v === 'number' || (typeof v === 'string' && v.trim() !== ''))
      && isFinite(Number(v));
  }
  function isMoney(v) { return isNum(v) && Math.abs(Number(v)) <= 100000; }
  function isPercent(v, max) {
    return isNum(v) && Number(v) >= 0 && Number(v) <= max;
  }
  function isIntIn(v, min, max) {
    return isNum(v) && Math.floor(Number(v)) === Number(v) && Number(v) >= min && Number(v) <= max;
  }
  function isEmail(v) {
    return typeof v === 'string' && v.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
  }
  function cleanText(v) {
    if (typeof v === 'string') return v.trim();
    if (typeof v === 'number' && isFinite(v)) return String(v).trim();
    return null;
  }
  // Round half up to 2dp, matching PHP round($v, 2) — the exponent shift
  // avoids binary float error (e.g. 2.675 -> 2.68, 237.625 -> 237.63).
  function round2(v) {
    return Number(Math.round(Number(v + 'e2')) + 'e-2');
  }
  function strLen(v) { return Array.from(v).length; }

  function formatMoney(symbol, amount) {
    var rounded = round2(amount);
    var sign = rounded < 0 ? '-' : '';
    var parts = Math.abs(rounded).toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return sign + symbol + parts.join('.');
  }

  function daysInMonth(year, month) {
    if (month === 2) {
      var leap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
      return leap ? 29 : 28;
    }
    return [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][month - 1];
  }

  function isValidDate(date) {
    if (typeof date !== 'string') return false;
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
    if (!m) return false;
    var month = Number(m[2]);
    var day = Number(m[3]);
    return month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth(Number(m[1]), month);
  }

  function addDays(date, days) {
    var parts = date.split('-').map(Number);
    var dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
    function pad(n) { return String(n).padStart(2, '0'); }
    return dt.getUTCFullYear() + '-' + pad(dt.getUTCMonth() + 1) + '-' + pad(dt.getUTCDate());
  }

  function daysBetween(from, to) {
    var a = from.split('-').map(Number);
    var b = to.split('-').map(Number);
    return Math.round(
      (Date.UTC(b[0], b[1] - 1, b[2]) - Date.UTC(a[0], a[1] - 1, a[2])) / 86400000
    );
  }

  function nightsLabel(nights) { return nights + ' night' + (nights === 1 ? '' : 's'); }

  function perLabel(per) {
    if (per === 'night') return 'per night';
    if (per === 'pet') return 'per pet';
    if (per === 'pet-night') return 'per pet per night';
    return 'per stay';
  }

  function percentLabel(percent) {
    return String(Number(Number(percent).toFixed(2)));
  }

  function reference(parts, checkIn) {
    // Money values are passed pre-formatted by quote() so both sides hash
    // identical strings (PHP formats floats with 2dp).
    var canonical = parts.map(function (part) { return String(part); }).join('|');
    var hash = 2166136261;
    // FNV-1a over UTF-8 bytes to match PHP ord() on the raw string.
    var bytes = new TextEncoder().encode(canonical);
    for (var i = 0; i < bytes.length; i++) {
      hash ^= bytes[i];
      hash = Math.imul(hash, 16777619);
    }
    var hex = (hash >>> 0).toString(16).padStart(8, '0');
    return 'PB-' + checkIn.replace(/-/g, '') + '-' + hex.slice(0, 4).toUpperCase();
  }

  function validateConfig(config) {
    var errors = [];
    config = config && typeof config === 'object' ? config : {};

    var businessName = config.businessName;
    if (typeof businessName !== 'string' || businessName.trim() === '' || strLen(businessName) > 120) {
      errors.push('Business name is required (max 120 characters).');
    }
    var symbol = config.currencySymbol;
    if (typeof symbol !== 'string' || symbol.trim() === '' || strLen(symbol) > 5) {
      errors.push('Currency symbol is required (max 5 characters).');
    }
    if (typeof config.currencyCode !== 'string' || !/^[A-Za-z]{3}$/.test(config.currencyCode)) {
      errors.push('Currency code must be a 3-letter ISO code.');
    }
    var whatsapp = config.whatsappNumber == null ? '' : config.whatsappNumber;
    if (typeof whatsapp !== 'string') {
      errors.push('WhatsApp number must be a string.');
    } else if (whatsapp.trim() !== '') {
      var digits = whatsapp.replace(/\D+/g, '');
      if (!/^\+?[\d\s\-()]+$/.test(whatsapp.trim()) || digits.length < 7 || digits.length > 15) {
        errors.push('WhatsApp number must contain 7 to 15 digits.');
      }
    }
    var email = config.contactEmail == null ? '' : config.contactEmail;
    if (typeof email !== 'string' || (email.trim() !== '' && !isEmail(email.trim()))) {
      errors.push('Contact email must be a valid email address.');
    }
    if (!isIntIn(config.leadTimeDays, 0, 365)) {
      errors.push('Lead time days must be a whole number from 0 to 365.');
    }
    if (!isIntIn(config.minNights, 1, 365)) {
      errors.push('Minimum nights must be a whole number from 1 to 365.');
    }
    if (!isIntIn(config.maxNights, 1, 365)) {
      errors.push('Maximum nights must be a whole number from 1 to 365.');
    } else if (isIntIn(config.minNights, 1, 365) && Number(config.maxNights) < Number(config.minNights)) {
      errors.push('Maximum nights must be at least the minimum nights.');
    }
    if (!isPercent(config.depositPercent, 100)) {
      errors.push('Deposit percent must be from 0 to 100.');
    }
    if (!isPercent(config.secondPetDiscountPercent, 100)) {
      errors.push('Second-pet discount percent must be from 0 to 100.');
    }
    if (!isIntIn(config.longStayNights, 1, 365)) {
      errors.push('Long-stay nights must be a whole number from 1 to 365.');
    }
    if (!isPercent(config.longStayDiscountPercent, 100)) {
      errors.push('Long-stay discount percent must be from 0 to 100.');
    }
    if (!isPercent(config.peakSurchargePercent, 500)) {
      errors.push('Peak surcharge percent must be from 0 to 500.');
    }

    var peakRanges = config.peakRanges == null ? [] : config.peakRanges;
    if (!Array.isArray(peakRanges) || peakRanges.length > 100) {
      errors.push('Peak ranges must be a list of at most 100 ranges.');
    } else {
      peakRanges.forEach(function (range, i) {
        var label = 'Peak range ' + (i + 1);
        if (!range || typeof range !== 'object' || Array.isArray(range)) {
          errors.push(label + ' must be an object with from, to and label.');
          return;
        }
        if (!isValidDate(range.from) || !isValidDate(range.to)) {
          errors.push(label + ' from/to must be valid dates (YYYY-MM-DD).');
        } else if (range.to < range.from) {
          errors.push(label + ' to date must not be before its from date.');
        }
        var rangeLabel = range.label == null ? '' : range.label;
        if (typeof rangeLabel !== 'string' || strLen(rangeLabel) > 80) {
          errors.push(label + ' label must be at most 80 characters.');
        }
      });
    }

    var blackout = config.blackoutDates == null ? [] : config.blackoutDates;
    if (!Array.isArray(blackout) || blackout.length > 366) {
      errors.push('Blackout dates must be a list of at most 366 dates.');
    } else {
      var seenDates = {};
      for (var b = 0; b < blackout.length; b++) {
        if (!isValidDate(blackout[b])) {
          errors.push('Blackout dates must be valid dates (YYYY-MM-DD).');
          break;
        }
        if (seenDates[blackout[b]]) {
          errors.push('Blackout dates must not repeat.');
          break;
        }
        seenDates[blackout[b]] = true;
      }
    }

    var vaccination = config.vaccinationText == null ? '' : config.vaccinationText;
    if (typeof vaccination !== 'string' || strLen(vaccination) > 2000) {
      errors.push('Vaccination text must be a string of at most 2000 characters.');
    }
    var terms = config.termsText == null ? '' : config.termsText;
    if (typeof terms !== 'string' || strLen(terms) > 2000) {
      errors.push('Terms text must be a string of at most 2000 characters.');
    }

    var accommodations = config.accommodations;
    if (!Array.isArray(accommodations) || accommodations.length === 0 || accommodations.length > 100) {
      errors.push('At least one accommodation is required (max 100).');
    } else {
      var seenIds = {};
      accommodations.forEach(function (acc, i) {
        var label = 'Accommodation ' + (i + 1);
        if (!acc || typeof acc !== 'object' || Array.isArray(acc)) {
          errors.push(label + ' must be an object.');
          return;
        }
        if (typeof acc.id !== 'string' || !/^[a-z0-9][a-z0-9\-_]*$/.test(acc.id)) {
          errors.push(label + ' id must use lowercase letters, numbers, hyphens or underscores.');
        } else if (seenIds[acc.id]) {
          errors.push(label + " id '" + acc.id + "' is used more than once.");
        } else {
          seenIds[acc.id] = true;
        }
        if (typeof acc.name !== 'string' || acc.name.trim() === '' || strLen(acc.name) > 100) {
          errors.push(label + ' name is required (max 100 characters).');
        }
        if (typeof acc.species !== 'string' || acc.species.trim() === '' || strLen(acc.species) > 60) {
          errors.push(label + ' species is required (max 60 characters).');
        }
        var description = acc.description == null ? '' : acc.description;
        if (typeof description !== 'string' || strLen(description) > 300) {
          errors.push(label + ' description must be at most 300 characters.');
        }
        if (!isIntIn(acc.maxPets, 1, 100)) {
          errors.push(label + ' maxPets must be a whole number from 1 to 100.');
        }
        if (!isMoney(acc.nightlyRate) || Number(acc.nightlyRate) <= 0) {
          errors.push(label + ' nightlyRate must be greater than zero.');
        }
      });
    }

    var extras = config.extras == null ? [] : config.extras;
    if (!Array.isArray(extras) || extras.length > 100) {
      errors.push('Extras must be a list of at most 100 extras.');
    } else {
      var seenExtraIds = {};
      extras.forEach(function (extra, i) {
        var label = 'Extra ' + (i + 1);
        if (!extra || typeof extra !== 'object' || Array.isArray(extra)) {
          errors.push(label + ' must be an object.');
          return;
        }
        if (typeof extra.id !== 'string' || !/^[a-z0-9][a-z0-9\-_]*$/.test(extra.id)) {
          errors.push(label + ' id must use lowercase letters, numbers, hyphens or underscores.');
        } else if (seenExtraIds[extra.id]) {
          errors.push(label + " id '" + extra.id + "' is used more than once.");
        } else {
          seenExtraIds[extra.id] = true;
        }
        if (typeof extra.name !== 'string' || extra.name.trim() === '' || strLen(extra.name) > 100) {
          errors.push(label + ' name is required (max 100 characters).');
        }
        var extraDescription = extra.description == null ? '' : extra.description;
        if (typeof extraDescription !== 'string' || strLen(extraDescription) > 300) {
          errors.push(label + ' description must be at most 300 characters.');
        }
        if (!isMoney(extra.price) || Number(extra.price) < 0) {
          errors.push(label + ' price must be zero or more.');
        }
        if (EXTRA_PER.indexOf(extra.per) === -1) {
          errors.push(label + ' per must be one of: night, stay, pet, pet-night.');
        }
      });
    }
    return errors;
  }

  function perNight(nightlyRate, secondPetDiscountPercent, pets) {
    var first = round2(nightlyRate);
    var additional = round2(first * (1 - secondPetDiscountPercent / 100));
    return {
      firstPetRate: first,
      additionalPetRate: additional,
      perNightTotal: round2(first + Math.max(0, pets - 1) * additional)
    };
  }

  function parseWhole(value) {
    if (typeof value === 'boolean' || value == null || value === '' || !isNum(value)) return null;
    var num = Number(value);
    if (!isFinite(num) || num !== Math.floor(num) || Math.abs(num) > 1000000) return null;
    return num;
  }

  function quote(config, input, today) {
    function fail(errors) {
      return {
        ok: false, errors: errors, reference: null, accommodation: null,
        pets: null, checkIn: null, checkOut: null, nights: null,
        regularNights: null, peakNights: null, peakLabels: [],
        firstPetRate: null, additionalPetRate: null, perNightTotal: null,
        regularAmount: null, peakAmount: null, accommodationSubtotal: null,
        longStayDiscount: null, accommodationTotal: null, extras: [],
        extrasTotal: null, total: null, depositPercent: null, deposit: null,
        balance: null, visitorName: '', petNames: '', notes: '',
        enquiryText: null, whatsappUrl: null, mailtoUrl: null
      };
    }
    config = config && typeof config === 'object' ? config : {};
    input = input && typeof input === 'object' ? input : {};

    var configErrors = validateConfig(config);
    if (configErrors.length) return fail(configErrors);

    if (today == null) {
      today = typeof input.today === 'string' ? input.today : null;
    }
    if (today == null) {
      var now = new Date();
      today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0')
        + '-' + String(now.getDate()).padStart(2, '0');
    }
    if (!isValidDate(today)) return fail(['Invalid reference date.']);

    var errors = [];
    var accommodationsById = {};
    config.accommodations.forEach(function (acc) { accommodationsById[acc.id] = acc; });
    var extrasById = {};
    (config.extras || []).forEach(function (extra) { extrasById[extra.id] = extra; });

    var accommodationId = input.accommodationId;
    var accommodation = null;
    if (typeof accommodationId !== 'string' || !accommodationsById[accommodationId]) {
      errors.push('Please choose an accommodation.');
    } else {
      accommodation = accommodationsById[accommodationId];
    }

    var pets = parseWhole(input.pets);
    if (pets === null || pets < 1) {
      errors.push('Number of pets must be a whole number of at least 1.');
      pets = null;
    } else if (accommodation !== null && pets > Number(accommodation.maxPets)) {
      errors.push(accommodation.name.trim() + ' can take at most '
        + Number(accommodation.maxPets) + ' pet'
        + (Number(accommodation.maxPets) === 1 ? '' : 's') + ' sharing.');
    }

    var checkIn = input.checkIn;
    if (!isValidDate(checkIn)) {
      errors.push('Check-in date must be a valid date (YYYY-MM-DD).');
      checkIn = null;
    } else if (checkIn < today) {
      errors.push('Check-in date cannot be in the past.');
    } else if (checkIn < addDays(today, Number(config.leadTimeDays))) {
      errors.push('We need at least ' + Number(config.leadTimeDays)
        + ' day' + (Number(config.leadTimeDays) === 1 ? '' : 's')
        + ' notice — earliest check-in is ' + addDays(today, Number(config.leadTimeDays)) + '.');
    }

    var checkOut = input.checkOut;
    if (!isValidDate(checkOut)) {
      errors.push('Check-out date must be a valid date (YYYY-MM-DD).');
      checkOut = null;
    }

    var nights = null;
    if (checkIn !== null && checkOut !== null) {
      nights = daysBetween(checkIn, checkOut);
      if (nights < 1) {
        errors.push('Check-out must be after check-in (at least 1 night).');
        nights = null;
      } else if (nights < Number(config.minNights) || nights > Number(config.maxNights)) {
        errors.push('Stay length must be between ' + Number(config.minNights)
          + ' and ' + Number(config.maxNights) + ' nights.');
      }
    }

    // Stay nights are check-in .. check-out minus one day.
    if (checkIn !== null && nights !== null && nights >= 1 && nights <= 366
        && Array.isArray(config.blackoutDates) && config.blackoutDates.length) {
      var blackout = {};
      config.blackoutDates.forEach(function (date) { blackout[date] = true; });
      for (var offset = 0; offset < nights; offset++) {
        var date = addDays(checkIn, offset);
        if (blackout[date]) {
          errors.push('We are closed on ' + date
            + ' — please choose dates that avoid that night.');
          break;
        }
      }
    }

    var merged = {};
    var mergedOrder = [];
    var rawExtras = input.extras == null ? [] : input.extras;
    if (!Array.isArray(rawExtras)) {
      errors.push('Extras must be a list.');
    } else if (rawExtras.length > MAX_EXTRA_LINES) {
      errors.push('Too many extras (max ' + MAX_EXTRA_LINES + ').');
    } else {
      rawExtras.forEach(function (line) {
        if (!line || typeof line !== 'object' || Array.isArray(line)) {
          errors.push('Each extra must choose an extra and a quantity.');
          return;
        }
        if (typeof line.id !== 'string' || !extrasById[line.id]) {
          errors.push('One of the chosen extras is not available.');
          return;
        }
        var qty = line.qty === undefined ? 1 : parseWhole(line.qty);
        if (qty === null || qty < 1 || qty > MAX_EXTRA_QTY) {
          errors.push('Quantity for ' + extrasById[line.id].name.trim()
            + ' must be a whole number from 1 to ' + MAX_EXTRA_QTY + '.');
          return;
        }
        if (merged[line.id] == null) mergedOrder.push(line.id);
        merged[line.id] = (merged[line.id] || 0) + qty;
      });
      mergedOrder.forEach(function (extraId) {
        if (merged[extraId] > MAX_EXTRA_QTY) {
          errors.push('Quantity for ' + extrasById[extraId].name.trim()
            + ' must be at most ' + MAX_EXTRA_QTY + '.');
        }
      });
    }

    var visitorName = cleanText(input.visitorName == null ? '' : input.visitorName);
    if (visitorName === null) {
      errors.push('Your name must be text.');
      visitorName = '';
    } else if (strLen(visitorName) > MAX_NAME_LENGTH) {
      errors.push('Your name must be at most ' + MAX_NAME_LENGTH + ' characters.');
    }
    var petNames = cleanText(input.petNames == null ? '' : input.petNames);
    if (petNames === null) {
      errors.push('Pet names must be text.');
      petNames = '';
    } else if (strLen(petNames) > MAX_PET_NAMES_LENGTH) {
      errors.push('Pet names must be at most ' + MAX_PET_NAMES_LENGTH + ' characters.');
    }
    var notes = cleanText(input.notes == null ? '' : input.notes);
    if (notes === null) {
      errors.push('Notes must be text.');
      notes = '';
    } else if (strLen(notes) > MAX_NOTES_LENGTH) {
      errors.push('Notes must be at most ' + MAX_NOTES_LENGTH + ' characters.');
    }

    if (input.vaccinationsConfirmed !== true) {
      errors.push("Please confirm your pet's vaccinations are up to date — "
        + 'the business will check the records before confirming.');
    }

    if (errors.length) return fail(errors);

    // Peak nights (a night inside overlapping ranges counts once).
    var peakRanges = config.peakRanges || [];
    var peakNights = 0;
    var peakLabels = [];
    for (var n = 0; n < nights; n++) {
      var nightDate = addDays(checkIn, n);
      var isPeak = false;
      peakRanges.forEach(function (range) {
        if (nightDate >= range.from && nightDate <= range.to) {
          isPeak = true;
          var label = (range.label || '').trim();
          if (label !== '' && peakLabels.indexOf(label) === -1) peakLabels.push(label);
        }
      });
      if (isPeak) peakNights++;
    }
    var regularNights = nights - peakNights;

    var pn = perNight(
      Number(accommodation.nightlyRate),
      Number(config.secondPetDiscountPercent),
      pets
    );
    var peakSurchargePercent = Number(config.peakSurchargePercent);
    var regularAmount = round2(pn.perNightTotal * regularNights);
    var peakAmount = round2(pn.perNightTotal * peakNights * (1 + peakSurchargePercent / 100));
    var accommodationSubtotal = round2(regularAmount + peakAmount);

    var longStayDiscount = 0;
    if (nights >= Number(config.longStayNights)) {
      longStayDiscount = round2(
        accommodationSubtotal * Number(config.longStayDiscountPercent) / 100
      );
    }
    var accommodationTotal = round2(accommodationSubtotal - longStayDiscount);

    var extraLines = [];
    var extrasTotal = 0;
    mergedOrder.forEach(function (extraId) {
      var extra = extrasById[extraId];
      var qty = merged[extraId];
      var price = round2(Number(extra.price));
      var multiplier = 1;
      if (extra.per === 'night') multiplier = nights;
      else if (extra.per === 'pet') multiplier = pets;
      else if (extra.per === 'pet-night') multiplier = pets * nights;
      var charge = round2(price * qty * multiplier);
      extrasTotal = round2(extrasTotal + charge);
      extraLines.push({
        id: extraId, name: extra.name.trim(), price: price,
        per: extra.per, qty: qty, charge: charge
      });
    });

    var total = round2(accommodationTotal + extrasTotal);
    var depositPercent = Number(config.depositPercent);
    var deposit = round2(total * depositPercent / 100);
    var balance = round2(total - deposit);

    var canonicalExtras = extraLines.map(function (line) {
      return line.id + ':' + line.qty;
    }).sort();
    var ref = reference([
      accommodationId, pets, checkIn, checkOut,
      canonicalExtras.join(','), visitorName, petNames,
      total.toFixed(2), deposit.toFixed(2)
    ], checkIn);

    var symbol = config.currencySymbol;
    var businessName = config.businessName.trim();
    var text = ['Boarding enquiry ' + ref + ' — ' + businessName];
    if (visitorName !== '') text.push('Name: ' + visitorName);
    text.push('Pets: ' + pets + (petNames !== '' ? ' — ' + petNames : ''));
    text.push('Accommodation: ' + accommodation.name.trim()
      + ' (' + accommodation.species.trim() + ')');
    text.push('Check-in: ' + checkIn + ' · Check-out: ' + checkOut
      + ' (' + nightsLabel(nights) + ')');
    text.push('Per night for ' + pets + ' pet' + (pets === 1 ? '' : 's') + ': '
      + formatMoney(symbol, pn.perNightTotal)
      + (pets > 1
        ? ' (first pet ' + formatMoney(symbol, pn.firstPetRate)
          + ', each additional pet ' + formatMoney(symbol, pn.additionalPetRate)
          + ' with ' + percentLabel(Number(config.secondPetDiscountPercent))
          + '% sharing discount)'
        : ''));
    if (regularNights > 0) {
      text.push('Regular nights: ' + regularNights + ' × '
        + formatMoney(symbol, pn.perNightTotal) + ' = '
        + formatMoney(symbol, regularAmount));
    }
    if (peakNights > 0) {
      text.push('Peak nights: ' + peakNights + ' × '
        + formatMoney(symbol, pn.perNightTotal)
        + ' + ' + percentLabel(peakSurchargePercent) + '% peak surcharge'
        + (peakLabels.length ? ' (' + peakLabels.join(', ') + ')' : '')
        + ' = ' + formatMoney(symbol, peakAmount));
    }
    text.push('Accommodation subtotal: ' + formatMoney(symbol, accommodationSubtotal));
    if (longStayDiscount > 0) {
      text.push('Long-stay discount ('
        + percentLabel(Number(config.longStayDiscountPercent))
        + '% for ' + Number(config.longStayNights) + '+ nights): -'
        + formatMoney(symbol, longStayDiscount));
      text.push('Accommodation total: ' + formatMoney(symbol, accommodationTotal));
    }
    extraLines.forEach(function (line) {
      text.push(line.name + ' × ' + line.qty + ' ('
        + formatMoney(symbol, line.price) + ' ' + perLabel(line.per) + '): '
        + formatMoney(symbol, line.charge));
    });
    if (extraLines.length) {
      text.push('Extras total: ' + formatMoney(symbol, extrasTotal));
    }
    text.push('Total: ' + formatMoney(symbol, total));
    text.push('Deposit to confirm (' + percentLabel(depositPercent) + '%): '
      + formatMoney(symbol, deposit));
    text.push('Balance: ' + formatMoney(symbol, balance));
    text.push('Vaccinations confirmed by visitor: yes (records to be checked by '
      + businessName + ').');
    if (notes !== '') text.push('Notes: ' + notes);
    text.push('This is an enquiry only — no payment has been taken and no space is '
      + 'reserved yet. ' + businessName
      + ' will confirm availability and vaccinations.');
    var enquiryText = text.join('\n');

    var whatsappUrl = null;
    var digits = String(config.whatsappNumber || '').replace(/\D+/g, '');
    if (digits !== '') {
      whatsappUrl = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(enquiryText);
    }
    var mailtoUrl = null;
    var contactEmail = String(config.contactEmail || '').trim();
    if (contactEmail !== '') {
      mailtoUrl = 'mailto:' + contactEmail
        + '?subject=' + encodeURIComponent('Boarding enquiry ' + ref)
        + '&body=' + encodeURIComponent(enquiryText);
    }

    return {
      ok: true, errors: [], reference: ref,
      accommodation: {
        id: accommodationId,
        name: accommodation.name.trim(),
        species: accommodation.species.trim(),
        maxPets: Number(accommodation.maxPets),
        nightlyRate: pn.firstPetRate
      },
      pets: pets, checkIn: checkIn, checkOut: checkOut, nights: nights,
      regularNights: regularNights, peakNights: peakNights,
      peakLabels: peakLabels,
      firstPetRate: pn.firstPetRate, additionalPetRate: pn.additionalPetRate,
      perNightTotal: pn.perNightTotal,
      regularAmount: regularAmount, peakAmount: peakAmount,
      accommodationSubtotal: accommodationSubtotal,
      longStayDiscount: longStayDiscount,
      accommodationTotal: accommodationTotal,
      extras: extraLines, extrasTotal: extrasTotal,
      total: total, depositPercent: depositPercent,
      deposit: deposit, balance: balance,
      visitorName: visitorName, petNames: petNames, notes: notes,
      enquiryText: enquiryText, whatsappUrl: whatsappUrl, mailtoUrl: mailtoUrl
    };
  }

  var api = {
    quote: quote,
    validateConfig: validateConfig,
    perNight: perNight,
    formatMoney: formatMoney,
    isValidDate: isValidDate,
    addDays: addDays,
    daysBetween: daysBetween,
    reference: reference
  };
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }

  /* ---- Browser widget wiring (textContent only: user text is never HTML) ---- */
  if (typeof document === 'undefined') return;

  function initWidget(root) {
    var config;
    try { config = JSON.parse(root.getAttribute('data-pbd-config') || '{}'); }
    catch (e) { return; }
    var form = root.querySelector('[data-pbd-form]');
    if (!form) return;
    var accommodationField = form.querySelector('[name="accommodationId"]');
    var petsField = form.querySelector('[name="pets"]');
    var checkInField = form.querySelector('[name="checkIn"]');
    var checkOutField = form.querySelector('[name="checkOut"]');
    var nameField = form.querySelector('[name="visitorName"]');
    var petNamesField = form.querySelector('[name="petNames"]');
    var notesField = form.querySelector('[name="notes"]');
    var vaccinationField = form.querySelector('[name="vaccinationsConfirmed"]');
    var errorsBox = root.querySelector('[data-pbd-errors]');
    var summary = root.querySelector('[data-pbd-summary]');
    var whatsappBtn = root.querySelector('[data-pbd-whatsapp]');
    var emailBtn = root.querySelector('[data-pbd-email]');
    var printBtn = root.querySelector('[data-pbd-print]');

    function setText(el, text) { if (el) el.textContent = text; }
    function setButton(el, url) {
      if (!el) return;
      if (url) { el.setAttribute('href', url); el.removeAttribute('aria-disabled'); el.classList.remove('pbd-disabled'); }
      else { el.removeAttribute('href'); el.setAttribute('aria-disabled', 'true'); el.classList.add('pbd-disabled'); }
    }

    function update() {
      var extras = [];
      Array.prototype.forEach.call(form.querySelectorAll('[data-pbd-extra]'), function (box) {
        if (!box.checked) return;
        var qtyField = form.querySelector(
          '[data-pbd-extra-qty="' + box.getAttribute('data-pbd-extra') + '"]'
        );
        extras.push({
          id: box.getAttribute('data-pbd-extra'),
          qty: qtyField ? Number(qtyField.value) : 1
        });
      });
      var result = quote(config, {
        accommodationId: accommodationField ? accommodationField.value : '',
        pets: petsField ? Number(petsField.value) : null,
        checkIn: checkInField ? checkInField.value : '',
        checkOut: checkOutField ? checkOutField.value : '',
        extras: extras,
        visitorName: nameField ? nameField.value : '',
        petNames: petNamesField ? petNamesField.value : '',
        notes: notesField ? notesField.value : '',
        vaccinationsConfirmed: vaccinationField ? vaccinationField.checked : false
      });

      if (result.ok) {
        var symbol = config.currencySymbol;
        var summaryLines = [
          result.accommodation.name + ' · ' + result.pets + ' pet'
            + (result.pets === 1 ? '' : 's') + ' · ' + nightsLabel(result.nights)
            + ' (' + result.checkIn + ' to ' + result.checkOut + ')',
          'Per night: ' + formatMoney(symbol, result.perNightTotal)
        ];
        if (result.peakNights > 0) {
          summaryLines.push('Peak nights: ' + result.peakNights + ' of ' + result.nights
            + ' (surcharge included below)');
        }
        summaryLines.push('Accommodation: ' + formatMoney(symbol, result.accommodationTotal));
        if (result.extras.length) {
          summaryLines.push('Extras: ' + formatMoney(symbol, result.extrasTotal));
        }
        summaryLines.push('Total: ' + formatMoney(symbol, result.total));
        summaryLines.push('Deposit to confirm: ' + formatMoney(symbol, result.deposit)
          + ' · Balance: ' + formatMoney(symbol, result.balance));
        summaryLines.push('Ref ' + result.reference
          + ' — enquiry only, no space reserved yet');
        setText(summary, summaryLines.join('\n'));
        setText(errorsBox, '');
      } else {
        setText(summary, '');
        setText(errorsBox, result.errors.join('\n'));
      }
      setButton(whatsappBtn, result.ok ? result.whatsappUrl : null);
      setButton(emailBtn, result.ok ? result.mailtoUrl : null);
      if (printBtn) printBtn.disabled = !result.ok;
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', function (event) { event.preventDefault(); });
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
    update();
  }

  function initAll() {
    document.querySelectorAll('[data-pbd-root]').forEach(initWidget);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
