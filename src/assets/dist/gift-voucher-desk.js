'use strict';
/*
 * Gift Voucher Desk — dependency-free frontend mirror of
 * src/services/VoucherDesk.php order(). Builds a voucher order ENQUIRY only:
 * no payment is taken, no voucher code is generated or redeemed, no visitor
 * data is stored and no external requests are made. The business confirms
 * payment and issues the actual code itself.
 */
(function () {
  var DELIVERY_METHODS = ['email', 'print', 'collect'];
  var MAX_NAME_LENGTH = 80;
  var MAX_MESSAGE_LENGTH = 300;
  var MAX_OCCASION_LENGTH = 40;

  function isNum(v) {
    return (typeof v === 'number' || (typeof v === 'string' && v.trim() !== ''))
      && isFinite(Number(v));
  }
  function isMoney(v) { return isNum(v) && Math.abs(Number(v)) <= 100000; }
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
  function round2(v) { return Math.round((v + Number.EPSILON) * 100) / 100; }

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

  function addMonthsClamped(date, months) {
    if (!isValidDate(date)) return null;
    var parts = date.split('-').map(Number);
    var total = parts[0] * 12 + (parts[1] - 1) + months;
    var newYear = Math.floor(total / 12);
    var newMonth = (total % 12) + 1;
    var newDay = Math.min(parts[2], daysInMonth(newYear, newMonth));
    function pad(n, w) { return String(n).padStart(w, '0'); }
    return pad(newYear, 4) + '-' + pad(newMonth, 2) + '-' + pad(newDay, 2);
  }

  function addDays(date, days) {
    var parts = date.split('-').map(Number);
    var dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
    function pad(n) { return String(n).padStart(2, '0'); }
    return dt.getUTCFullYear() + '-' + pad(dt.getUTCMonth() + 1) + '-' + pad(dt.getUTCDate());
  }

  function reference(parts, sendDate) {
    var canonical = parts.map(function (part) {
      return typeof part === 'number' && !Number.isInteger(part)
        ? part.toFixed(2)
        : (typeof part === 'number' && String(part).indexOf('.') !== -1 ? part.toFixed(2) : String(part));
    }).join('|');
    // PHP formats floats with 2dp; unitPrice/totalPayable are passed pre-formatted
    // by order() below so both sides hash identical strings.
    var hash = 2166136261;
    // FNV-1a over UTF-8 bytes to match PHP ord() on the raw string.
    var bytes = new TextEncoder().encode(canonical);
    for (var i = 0; i < bytes.length; i++) {
      hash ^= bytes[i];
      hash = Math.imul(hash, 16777619);
    }
    var hex = (hash >>> 0).toString(16).padStart(8, '0');
    return 'GV-' + sendDate.replace(/-/g, '') + '-' + hex.slice(0, 4).toUpperCase();
  }

  function validateConfig(config) {
    var errors = [];
    config = config || {};
    if (typeof config.businessName !== 'string' || config.businessName.trim() === ''
      || config.businessName.length > 120) {
      errors.push('Business name is required (max 120 characters).');
    }
    if (typeof config.currencySymbol !== 'string' || config.currencySymbol.trim() === ''
      || config.currencySymbol.length > 5) {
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
    if (!isIntIn(config.expiryMonths, 1, 60)) errors.push('Expiry months must be a whole number from 1 to 60.');
    if (!isIntIn(config.maxQuantity, 1, 100)) errors.push('Max quantity must be a whole number from 1 to 100.');
    if (!isIntIn(config.scheduleHorizonDays, 0, 730)) errors.push('Schedule horizon days must be a whole number from 0 to 730.');

    var custom = config.customAmount;
    var customEnabled = !!custom && typeof custom === 'object' && custom.enabled === true;
    if (!custom || typeof custom !== 'object') {
      errors.push('Custom amount settings are required.');
    } else if (customEnabled) {
      if (!isMoney(custom.min) || Number(custom.min) <= 0) errors.push('Custom amount minimum must be greater than zero.');
      if (!isMoney(custom.max) || (isMoney(custom.min) && Number(custom.max) < Number(custom.min))) {
        errors.push('Custom amount maximum must be at least the minimum.');
      }
      if (!isMoney(custom.step) || Number(custom.step) <= 0) errors.push('Custom amount step must be greater than zero.');
    }

    var tiers = config.bonusTiers == null ? [] : config.bonusTiers;
    if (!Array.isArray(tiers) || tiers.length > 10) {
      errors.push('Bonus tiers must be a list of at most 10 tiers.');
    } else {
      var seen = {};
      tiers.forEach(function (tier, i) {
        var label = 'Bonus tier ' + (i + 1);
        if (!tier || typeof tier !== 'object') {
          errors.push(label + ' must be an object with threshold and bonusPercent.');
          return;
        }
        if (!isMoney(tier.threshold) || Number(tier.threshold) <= 0) {
          errors.push(label + ' threshold must be greater than zero.');
        } else if (seen[String(tier.threshold)]) {
          errors.push(label + ' duplicates another tier threshold.');
        } else {
          seen[String(tier.threshold)] = true;
        }
        if (!isNum(tier.bonusPercent) || Number(tier.bonusPercent) <= 0 || Number(tier.bonusPercent) > 100) {
          errors.push(label + ' bonusPercent must be greater than 0 and at most 100.');
        }
      });
    }

    var delivery = config.deliveryMethods;
    if (!Array.isArray(delivery) || delivery.length === 0) {
      errors.push('At least one delivery method is required.');
    } else {
      if (delivery.some(function (m) { return DELIVERY_METHODS.indexOf(m) === -1; })) {
        errors.push('Delivery methods must be chosen from: email, print, collect.');
      }
      if (new Set(delivery).size !== delivery.length) errors.push('Delivery methods must not repeat.');
    }

    var terms = config.termsText == null ? '' : config.termsText;
    if (typeof terms !== 'string' || terms.length > 2000) {
      errors.push('Terms text must be a string of at most 2000 characters.');
    }

    var vouchers = config.vouchers;
    if (!Array.isArray(vouchers) || vouchers.length === 0 || vouchers.length > 50) {
      errors.push('At least one voucher is required (max 50).');
    } else {
      var seenIds = {};
      vouchers.forEach(function (voucher, i) {
        var label = 'Voucher ' + (i + 1);
        if (!voucher || typeof voucher !== 'object') {
          errors.push(label + ' must be an object.');
          return;
        }
        if (typeof voucher.id !== 'string' || !/^[a-z0-9][a-z0-9\-_]*$/.test(voucher.id)) {
          errors.push(label + ' id must use lowercase letters, numbers, hyphens or underscores.');
        } else if (seenIds[voucher.id]) {
          errors.push(label + " id '" + voucher.id + "' is used more than once.");
        } else {
          seenIds[voucher.id] = true;
        }
        if (typeof voucher.name !== 'string' || voucher.name.trim() === '' || voucher.name.length > 100) {
          errors.push(label + ' name is required (max 100 characters).');
        }
        var description = voucher.description == null ? '' : voucher.description;
        if (typeof description !== 'string' || description.length > 300) {
          errors.push(label + ' description must be at most 300 characters.');
        }
        if (!('price' in voucher)) {
          errors.push(label + ' price is required (a number, or null for a custom amount).');
        } else if (voucher.price === null) {
          if (!customEnabled) errors.push(label + ' uses a custom amount but custom amounts are disabled.');
        } else if (!isMoney(voucher.price) || Number(voucher.price) <= 0) {
          errors.push(label + ' price must be greater than zero, or null for a custom amount.');
        }
        if (voucher.validityMonths != null && !isIntIn(voucher.validityMonths, 1, 60)) {
          errors.push(label + ' validityMonths must be a whole number from 1 to 60.');
        }
        var occasions = voucher.occasions == null ? [] : voucher.occasions;
        if (!Array.isArray(occasions) || occasions.length > 10) {
          errors.push(label + ' occasions must be a list of at most 10.');
        } else if (occasions.some(function (o) {
          return typeof o !== 'string' || o.trim() === '' || o.length > MAX_OCCASION_LENGTH;
        })) {
          errors.push(label + ' occasions must be non-empty strings (max 40 characters).');
        }
        ['featured', 'soldOut'].forEach(function (flag) {
          if (voucher[flag] != null && typeof voucher[flag] !== 'boolean') {
            errors.push(label + ' ' + flag + ' must be true or false.');
          }
        });
      });
    }
    return errors;
  }

  function order(config, input, today) {
    function fail(errors) {
      return {
        ok: false, errors: errors, reference: null, unitPrice: null, quantity: null,
        subtotal: null, bonusPercent: 0, bonusValue: null, totalPayable: null,
        totalValue: null, expiryDate: null, enquiryText: null, whatsappUrl: null,
        mailtoUrl: null, voucher: null
      };
    }
    var configErrors = validateConfig(config);
    if (configErrors.length) return fail(configErrors);
    input = input || {};
    if (today == null) {
      var now = new Date();
      today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0')
        + '-' + String(now.getDate()).padStart(2, '0');
    }
    if (!isValidDate(today)) return fail(['Invalid reference date.']);

    var errors = [];
    var voucher = null;
    if (typeof input.voucherId !== 'string' || input.voucherId.trim() === '') {
      errors.push('Please choose a voucher.');
    } else {
      voucher = config.vouchers.find(function (v) { return v.id === input.voucherId; }) || null;
      if (!voucher) errors.push('That voucher is not available.');
      else if (voucher.soldOut === true) errors.push('That voucher is sold out.');
    }

    var unitPrice = null;
    var amount = input.amount == null ? null : input.amount;
    if (voucher && voucher.soldOut !== true) {
      if (voucher.price === null) {
        var custom = config.customAmount;
        if (amount === null || amount === '') {
          errors.push('Please enter an amount for this voucher.');
        } else if (!isMoney(amount)) {
          errors.push('Amount must be a number.');
        } else {
          amount = round2(Number(amount));
          if (amount < Number(custom.min)) {
            errors.push('Amount must be at least ' + formatMoney(config.currencySymbol, Number(custom.min)) + '.');
          } else if (amount > Number(custom.max)) {
            errors.push('Amount must be at most ' + formatMoney(config.currencySymbol, Number(custom.max)) + '.');
          } else {
            var steps = (amount - Number(custom.min)) / Number(custom.step);
            if (Math.abs(steps - Math.round(steps)) > 0.000001) {
              errors.push('Amount must increase in steps of '
                + formatMoney(config.currencySymbol, Number(custom.step)) + ' from '
                + formatMoney(config.currencySymbol, Number(custom.min)) + '.');
            } else {
              unitPrice = amount;
            }
          }
        }
      } else {
        unitPrice = round2(Number(voucher.price));
        if (amount !== null && amount !== '') {
          if (!isMoney(amount) || Math.abs(round2(Number(amount)) - unitPrice) > 0.004) {
            errors.push('This voucher has a fixed price of ' + formatMoney(config.currencySymbol, unitPrice) + '.');
            unitPrice = null;
          }
        }
      }
    }

    var quantity = null;
    if (!isNum(input.quantity) || Math.floor(Number(input.quantity)) !== Number(input.quantity)) {
      errors.push('Quantity must be a whole number.');
    } else {
      quantity = Number(input.quantity);
      if (quantity < 1 || quantity > Number(config.maxQuantity)) {
        errors.push('Quantity must be between 1 and ' + Number(config.maxQuantity) + '.');
        quantity = null;
      }
    }

    var recipientName = cleanText(input.recipientName);
    if (!recipientName) errors.push('Recipient name is required.');
    else if (recipientName.length > MAX_NAME_LENGTH) errors.push('Recipient name must be at most ' + MAX_NAME_LENGTH + ' characters.');

    var senderName = cleanText(input.senderName);
    if (!senderName) errors.push('Your name is required.');
    else if (senderName.length > MAX_NAME_LENGTH) errors.push('Your name must be at most ' + MAX_NAME_LENGTH + ' characters.');

    var occasion = cleanText(input.occasion == null ? '' : input.occasion);
    if (occasion === null) { errors.push('Occasion must be text.'); occasion = ''; }
    else if (occasion.length > MAX_OCCASION_LENGTH) errors.push('Occasion must be at most ' + MAX_OCCASION_LENGTH + ' characters.');
    else if (occasion !== '' && voucher && Array.isArray(voucher.occasions) && voucher.occasions.length
      && voucher.occasions.indexOf(occasion) === -1) {
      errors.push('Please choose one of the listed occasions.');
    }

    var message = cleanText(input.message == null ? '' : input.message);
    if (message === null) { errors.push('Message must be text.'); message = ''; }
    else if (message.length > MAX_MESSAGE_LENGTH) errors.push('Message must be at most ' + MAX_MESSAGE_LENGTH + ' characters.');

    var delivery = input.delivery;
    if (typeof delivery !== 'string' || config.deliveryMethods.indexOf(delivery) === -1) {
      errors.push('Please choose a delivery method.');
      delivery = null;
    }

    var recipientEmail = cleanText(input.recipientEmail == null ? '' : input.recipientEmail);
    if (recipientEmail === null) { errors.push('Recipient email must be text.'); recipientEmail = ''; }
    else if (delivery === 'email' && recipientEmail === '') errors.push('Recipient email is required for email delivery.');
    else if (recipientEmail !== '' && !isEmail(recipientEmail)) errors.push('Recipient email must be a valid email address.');

    var sendDate = input.sendDate;
    if (!isValidDate(sendDate)) {
      errors.push('Send date must be a valid date (YYYY-MM-DD).');
      sendDate = null;
    } else {
      if (sendDate < today) errors.push('Send date cannot be in the past.');
      if (sendDate > addDays(today, Number(config.scheduleHorizonDays))) {
        errors.push('Send date must be within ' + Number(config.scheduleHorizonDays) + ' days.');
      }
    }

    if (errors.length) return fail(errors);

    var subtotal = round2(unitPrice * quantity);
    var bonusPercent = 0;
    var bestThreshold = null;
    (config.bonusTiers || []).forEach(function (tier) {
      var threshold = Number(tier.threshold);
      if (subtotal >= threshold && (bestThreshold === null || threshold > bestThreshold)) {
        bestThreshold = threshold;
        bonusPercent = Number(tier.bonusPercent);
      }
    });
    var bonusValue = round2(subtotal * bonusPercent / 100);
    var totalPayable = subtotal;
    var totalValue = round2(subtotal + bonusValue);
    var validityMonths = voucher.validityMonths != null
      ? Number(voucher.validityMonths) : Number(config.expiryMonths);
    var expiryDate = addMonthsClamped(sendDate, validityMonths);

    var ref = reference([
      voucher.id, unitPrice.toFixed(2), quantity, recipientName, senderName,
      occasion, message, delivery, sendDate, recipientEmail, totalPayable.toFixed(2)
    ], sendDate);

    var symbol = config.currencySymbol;
    var deliveryLabels = { email: 'Email to recipient', print: 'Print at home', collect: 'Collect in store' };
    var lines = [
      'Gift voucher enquiry ' + ref + ' — ' + config.businessName.trim(),
      'Voucher: ' + voucher.name.trim() + ' × ' + quantity + ' at ' + formatMoney(symbol, unitPrice) + ' each',
      'For: ' + recipientName,
      'From: ' + senderName
    ];
    if (occasion !== '') lines.push('Occasion: ' + occasion);
    if (message !== '') lines.push('Message: ' + message);
    lines.push('Delivery: ' + deliveryLabels[delivery] + (delivery === 'email' ? ' (' + recipientEmail + ')' : ''));
    lines.push('Send date: ' + sendDate);
    lines.push('Valid until: ' + expiryDate);
    lines.push('Subtotal: ' + formatMoney(symbol, subtotal));
    if (bonusValue > 0) {
      var pct = String(round2(bonusPercent)).replace(/\.?0+$/, '');
      lines.push('Bonus value (' + pct + '%): +' + formatMoney(symbol, bonusValue));
      lines.push('Total voucher value: ' + formatMoney(symbol, totalValue));
    }
    lines.push('Total to pay: ' + formatMoney(symbol, totalPayable));
    lines.push('This is an enquiry only — no payment has been taken and no voucher code '
      + 'has been issued. ' + config.businessName.trim()
      + ' will confirm payment and issue the voucher code.');
    var enquiryText = lines.join('\n');

    var whatsappUrl = null;
    var digits = String(config.whatsappNumber || '').replace(/\D+/g, '');
    if (digits !== '') whatsappUrl = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(enquiryText);

    var mailtoUrl = null;
    var contactEmail = String(config.contactEmail || '').trim();
    if (contactEmail !== '') {
      mailtoUrl = 'mailto:' + contactEmail
        + '?subject=' + encodeURIComponent('Gift voucher enquiry ' + ref)
        + '&body=' + encodeURIComponent(enquiryText);
    }

    return {
      ok: true, errors: [], reference: ref, unitPrice: unitPrice, quantity: quantity,
      subtotal: subtotal, bonusPercent: bonusPercent, bonusValue: bonusValue,
      totalPayable: totalPayable, totalValue: totalValue, expiryDate: expiryDate,
      enquiryText: enquiryText, whatsappUrl: whatsappUrl, mailtoUrl: mailtoUrl, voucher: voucher
    };
  }

  var api = {
    validateConfig: validateConfig,
    order: order,
    formatMoney: formatMoney,
    addMonthsClamped: addMonthsClamped,
    isValidDate: isValidDate,
    reference: reference
  };

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }

  /* ---- Browser widget wiring (textContent only: user text is never HTML) ---- */
  if (typeof document === 'undefined') return;

  function initWidget(root) {
    var config;
    try { config = JSON.parse(root.getAttribute('data-gvd-config') || '{}'); }
    catch (e) { return; }
    var form = root.querySelector('[data-gvd-form]');
    if (!form) return;
    var fields = {};
    ['voucherId', 'amount', 'quantity', 'recipientName', 'senderName', 'occasion',
      'message', 'delivery', 'sendDate', 'recipientEmail'].forEach(function (name) {
      fields[name] = form.querySelector('[name="' + name + '"]');
    });
    var amountRow = root.querySelector('[data-gvd-amount-row]');
    var emailRow = root.querySelector('[data-gvd-email-row]');
    var errorsBox = root.querySelector('[data-gvd-errors]');
    var summary = root.querySelector('[data-gvd-summary]');
    var preview = {
      business: root.querySelector('[data-gvd-preview-business]'),
      voucher: root.querySelector('[data-gvd-preview-voucher]'),
      value: root.querySelector('[data-gvd-preview-value]'),
      recipient: root.querySelector('[data-gvd-preview-recipient]'),
      sender: root.querySelector('[data-gvd-preview-sender]'),
      message: root.querySelector('[data-gvd-preview-message]'),
      meta: root.querySelector('[data-gvd-preview-meta]')
    };
    var whatsappBtn = root.querySelector('[data-gvd-whatsapp]');
    var emailBtn = root.querySelector('[data-gvd-email]');
    var printBtn = root.querySelector('[data-gvd-print]');

    function setText(el, text) { if (el) el.textContent = text; }
    function setButton(el, url) {
      if (!el) return;
      if (url) { el.setAttribute('href', url); el.removeAttribute('aria-disabled'); el.classList.remove('gvd-disabled'); }
      else { el.removeAttribute('href'); el.setAttribute('aria-disabled', 'true'); el.classList.add('gvd-disabled'); }
    }

    function update() {
      var voucher = (config.vouchers || []).find(function (v) {
        return fields.voucherId && v.id === fields.voucherId.value;
      });
      var isCustom = !!voucher && voucher.price === null;
      if (amountRow) amountRow.hidden = !isCustom;
      if (emailRow) emailRow.hidden = !(fields.delivery && fields.delivery.value === 'email');

      var input = {
        voucherId: fields.voucherId ? fields.voucherId.value : '',
        amount: isCustom && fields.amount && fields.amount.value !== '' ? Number(fields.amount.value) : null,
        quantity: fields.quantity ? Number(fields.quantity.value) : null,
        recipientName: fields.recipientName ? fields.recipientName.value : '',
        senderName: fields.senderName ? fields.senderName.value : '',
        occasion: fields.occasion ? fields.occasion.value : '',
        message: fields.message ? fields.message.value : '',
        delivery: fields.delivery ? fields.delivery.value : '',
        sendDate: fields.sendDate ? fields.sendDate.value : '',
        recipientEmail: fields.recipientEmail ? fields.recipientEmail.value : ''
      };
      var result = order(config, input);

      setText(preview.business, config.businessName || '');
      setText(preview.voucher, voucher ? voucher.name : 'Gift voucher');
      setText(preview.recipient, input.recipientName.trim() ? 'For ' + input.recipientName.trim() : 'For …');
      setText(preview.sender, input.senderName.trim() ? 'From ' + input.senderName.trim() : '');
      setText(preview.message, input.message.trim());
      if (result.ok) {
        setText(preview.value, formatMoney(config.currencySymbol, result.totalValue));
        setText(preview.meta, 'Ref ' + result.reference + ' · Valid until ' + result.expiryDate
          + ' · Code issued by ' + (config.businessName || 'the business') + ' after payment is confirmed');
        var lines = [
          result.quantity + ' × ' + formatMoney(config.currencySymbol, result.unitPrice)
            + ' = ' + formatMoney(config.currencySymbol, result.subtotal)
        ];
        if (result.bonusValue > 0) {
          lines.push('Bonus value: +' + formatMoney(config.currencySymbol, result.bonusValue));
          lines.push('Total voucher value: ' + formatMoney(config.currencySymbol, result.totalValue));
        }
        lines.push('Total to pay: ' + formatMoney(config.currencySymbol, result.totalPayable));
        setText(summary, lines.join('\n'));
        setText(errorsBox, '');
      } else {
        setText(preview.value, voucher && voucher.price !== null
          ? formatMoney(config.currencySymbol, Number(voucher.price)) : '');
        setText(preview.meta, 'Preview only — the voucher code is issued by the business after payment is confirmed.');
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
    document.querySelectorAll('[data-gvd-root]').forEach(initWidget);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
