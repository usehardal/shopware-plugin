(function (root, factory) {
    'use strict';

    var api = factory();
    var hasModule = typeof module === 'object' && module && module.exports;
    if (hasModule) {
        module.exports = api;
    }
    if (!hasModule && root && root.document) {
        api.boot(root, root.document);
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    var SIGNAL_PREFIX = 'hardal-analytics:signal:';
    var COOKIE_NAME = 'hardal-analytics';
    var COOKIE_CONFIGURATION_UPDATE = 'CookieConfiguration_Update';

    function toCents(amount) {
        return Math.round((Number(amount) + Number.EPSILON) * 100);
    }

    function fromCents(cents) {
        return cents / 100;
    }

    function roundMoney(amount) {
        return fromCents(toCents(amount));
    }

    function normalizeItem(source, quantity, index) {
        var sku = String((source && (source.item_sku || source.productNumber)) || '').trim();
        var productId = String((source && source.productId) || '').trim();
        var itemId = String((source && source.item_id) || '').trim() || sku || productId;
        var qty = Number.isFinite(quantity) && quantity > 0 ? Math.round(quantity) : 1;
        var item = {
            item_id: itemId,
            item_name: (source && source.item_name) || '',
            price: roundMoney(source && source.price != null ? source.price : source && source.unitNet),
            quantity: qty
        };
        if (sku) {
            item.item_sku = sku;
        }
        ['item_brand', 'item_category', 'item_category2', 'item_category3', 'item_variant', 'item_url'].forEach(function (key) {
            var value = source && source[key] != null ? String(source[key]).trim() : '';
            if (value) {
                item[key] = value;
            }
        });
        var discount = roundMoney(source && source.discount);
        if (discount > 0) {
            item.discount = discount;
        }
        if (index === undefined || index === null) {
            if (source && source.index != null && source.index !== '') {
                index = Number(source.index);
            }
        }
        if (index !== undefined && index !== null && !Number.isNaN(index)) {
            item.index = index;
        }
        return item;
    }

    function buildAddToCartPayload(currency, item, quantity) {
        var normalized = normalizeItem(item, quantity, item && item.index != null ? Number(item.index) : null);
        return {
            currency: String(currency || '').toUpperCase(),
            value: fromCents(toCents(normalized.price) * normalized.quantity),
            items: [normalized]
        };
    }

    function identifyTraits(traits) {
        var clean = {};
        ['email', 'firstName', 'lastName', 'phone', 'city', 'state', 'zip', 'country'].forEach(function (key) {
            var value = traits && traits[key] != null ? String(traits[key]).trim() : '';
            if (value) {
                clean[key] = value;
            }
        });
        return clean;
    }

    function shouldIdentify(input) {
        return !!(input
            && input.identifyEnabled === true
            && input.consent === 'granted'
            && input.consentStatus === 'granted'
            && input.userId);
    }

    function commercePayload(name, input) {
        input = input || {};
        if (name === 'search') {
            var term = String(input.search_term || '').trim();
            if (!term) {
                return null;
            }
            return { name: 'search', dedupeKey: 'search:' + term, payload: { search_term: term } };
        }
        if (name === 'login' || name === 'sign_up') {
            return { name: name, dedupeKey: name, payload: { method: 'Shopware' } };
        }
        if (name === 'view_item_list' || name === 'select_item') {
            var listed = [];
            var sourceItems = input.items || input.lines || [];
            sourceItems.forEach(function (line, position) {
                if (!line || line.type === 'shipping' || line.type === 'promotion') {
                    return;
                }
                var built = normalizeItem(line, line.quantity || 1, line.index != null ? Number(line.index) : position);
                listed.push(built);
            });
            if (!listed.length || !input.item_list_id || !input.item_list_name) {
                return null;
            }
            return {
                name: name,
                dedupeKey: name + ':' + input.item_list_id + ':' + (name === 'select_item'
                    ? listed[0].item_id
                    : JSON.stringify([input.item_list_name, listed.map(function (item) { return item.item_id; })])),
                payload: {
                    item_list_id: input.item_list_id,
                    item_list_name: input.item_list_name,
                    items: listed
                }
            };
        }

        var currency = String(input.currency || '').toUpperCase();
        var items = [];
        var cents = 0;
        var lines = input.lines || [];
        var index;
        for (index = 0; index < lines.length; index += 1) {
            var line = lines[index];
            var type = line.type || 'product';
            if (type === 'shipping') {
                continue;
            }
            if (type !== 'product' && type !== 'promotion') {
                continue;
            }
            cents += toCents(line.totalNet);
            if (type === 'promotion') {
                continue;
            }
            items.push(normalizeItem(line, name === 'view_item' ? 1 : line.quantity, name === 'view_item' ? null : line.index));
        }

        if (name === 'view_item' && items[0]) {
            return {
                name: 'view_item',
                dedupeKey: 'view_item:' + items[0].item_id,
                payload: {
                    currency: currency,
                    value: items[0].price,
                    items: [items[0]]
                }
            };
        }

        var value = fromCents(cents);
        if (name === 'purchase') {
            var purchase = {
                transaction_id: input.transaction_id,
                value: value,
                currency: currency,
                tax: roundMoney(input.tax || 0),
                shipping: roundMoney(input.shipping || 0)
            };
            if (input.coupon) {
                purchase.coupon = input.coupon;
            }
            purchase.items = items;
            return {
                name: 'purchase',
                dedupeKey: 'purchase:' + input.transaction_id,
                payload: purchase
            };
        }

        var payload = { currency: currency, value: value };
        if (input.coupon && (name === 'begin_checkout' || name === 'add_shipping_info' || name === 'add_payment_info')) {
            payload.coupon = input.coupon;
        }
        if (name === 'add_shipping_info') {
            if (!input.shipping_tier) {
                return null;
            }
            payload.shipping_tier = input.shipping_tier;
        }
        if (name === 'add_payment_info') {
            if (!input.payment_type) {
                return null;
            }
            payload.payment_type = input.payment_type;
        }
        payload.items = items;
        var dedupeKey = name;
        if (name === 'add_shipping_info') {
            dedupeKey += ':' + payload.shipping_tier;
        }
        if (name === 'add_payment_info') {
            dedupeKey += ':' + payload.payment_type;
        }
        return { name: name, dedupeKey: dedupeKey, payload: payload };
    }

    function readConsentCookie(document, name) {
        var cookie = (document && document.cookie) || '';
        var parts = cookie.split(';');
        var index;
        for (index = 0; index < parts.length; index += 1) {
            var piece = parts[index].replace(/^\s+/, '');
            var eq = piece.indexOf('=');
            if (eq === -1) {
                continue;
            }
            if (piece.slice(0, eq) === (name || COOKIE_NAME)) {
                return piece.slice(eq + 1);
            }
        }
        return null;
    }

    function consentFromUpdate(document, event) {
        var detail = event && event.detail && typeof event.detail === 'object' ? event.detail : null;
        if (detail && Object.prototype.hasOwnProperty.call(detail, COOKIE_NAME)) {
            var value = detail[COOKIE_NAME];
            if (value === true || value === 1 || value === '1') {
                return 'granted';
            }
            if (value === false || value === 0 || value === '0') {
                return 'denied';
            }
        }
        var choice = readConsentCookie(document);
        if (choice === '1') {
            return 'granted';
        }
        // Shopware removes unchecked entries when saving the visitor's preferences.
        return choice === '0' || readConsentCookie(document, 'cookie-preference') === '1' ? 'denied' : 'unknown';
    }

    function memoryStorage() {
        var data = {};
        return {
            getItem: function (key) {
                return Object.prototype.hasOwnProperty.call(data, key) ? data[key] : null;
            },
            setItem: function (key, value) {
                data[key] = String(value);
            }
        };
    }

    function safeGet(store, key) {
        try {
            return store.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function safeSet(store, key, value) {
        try {
            store.setItem(key, value);
        } catch (error) {
            /* Private mode can reject storage writes. The in-memory set still blocks a second send. */
        }
    }

    function createPurchaseLedger(storage) {
        var session = storage && storage.session ? storage.session : memoryStorage();
        var local = storage && storage.local ? storage.local : memoryStorage();
        var memory = {};

        function purchaseKey(id) {
            return 'hardal-analytics:purchase:' + id;
        }

        function guardKey(id) {
            return 'hardal-analytics:order-guard:' + id;
        }

        return {
            wasSent: function (transactionId) {
                if (!transactionId || memory[transactionId]) {
                    return !!transactionId && !!memory[transactionId];
                }
                var key = purchaseKey(transactionId);
                var guard = guardKey(transactionId);
                return safeGet(session, key) === '1'
                    || safeGet(local, key) === '1'
                    || safeGet(session, guard) === transactionId
                    || safeGet(local, guard) === transactionId;
            },
            mark: function (transactionId) {
                memory[transactionId] = true;
                safeSet(session, purchaseKey(transactionId), '1');
                safeSet(local, purchaseKey(transactionId), '1');
                safeSet(session, guardKey(transactionId), transactionId);
                safeSet(local, guardKey(transactionId), transactionId);
            }
        };
    }

    function createRuntime(options) {
        var window = options.window || {};
        var ledger = options.ledger;
        var queue = [];
        var sent = {};
        var recentActions = {};
        var consent = 'unknown';
        var consentSent = null;
        var identifyPayload = null;
        var identifySent = false;
        var identifyEnabled = options.identifyEnabled === true;
        var checkout = null;

        function isReady() {
            return !!(window.hrd && typeof window.hrd.track === 'function' && typeof window.hrd.consent === 'function');
        }

        function dispatch(event) {
            var method = event.name === 'add_shipping_info' || event.name === 'add_payment_info';
            if (method) {
                var previous = sent[event.name];
                var selection = event.payload.shipping_tier || event.payload.payment_type;
                if (previous === selection) {
                    return;
                }
                sent[event.name] = selection;
                if (consent === 'granted' && !signalAllowed(window, event.dedupeKey, Date.now(), !!previous)) {
                    return;
                }
            } else if (sent[event.dedupeKey]) {
                return;
            }
            if (event.name === 'purchase') {
                var transactionId = event.payload && event.payload.transaction_id;
                if (consent === 'granted' && !ledger) {
                    ledger = createPurchaseLedger(options.storage || {
                        session: readStorage(window, 'sessionStorage'),
                        local: readStorage(window, 'localStorage')
                    });
                }
                if (!transactionId || (consent === 'granted' && ledger.wasSent(transactionId))) {
                    sent[event.dedupeKey] = true;
                    return;
                }
                window.hrd.track(event.name, event.payload);
                sent[event.dedupeKey] = true;
                if (consent === 'granted') {
                    ledger.mark(transactionId);
                }
                return;
            }
            window.hrd.track(event.name, event.payload);
            if (!method) {
                sent[event.dedupeKey] = true;
            }
        }

        function consentStatus() {
            try {
                var report = window.hrd.consentStatus && window.hrd.consentStatus();
                return report && report.data ? report.data.consent : null;
            } catch (error) {
                return null;
            }
        }

        function applyConsent() {
            // Virgo treats every value except "granted" as a denial.
            if (consent === 'unknown' || consentSent === consent || !isReady()) {
                return;
            }
            if (consentStatus() !== consent) {
                window.hrd.consent(consent);
            }
            consentSent = consent;
        }

        function maybeIdentify() {
            if (identifySent || !identifyPayload || !identifyPayload.userId || !isReady()) {
                return;
            }
            if (!shouldIdentify({
                identifyEnabled: identifyEnabled,
                consent: consent,
                consentStatus: consentStatus(),
                userId: identifyPayload.userId
            })) {
                return;
            }
            window.hrd.identify(String(identifyPayload.userId), identifyTraits(identifyPayload.traits));
            identifySent = true;
        }

        return {
            isReady: isReady,
            currentConsent: function () {
                return consent;
            },
            setIdentifyEnabled: function (enabled) {
                identifyEnabled = enabled === true;
            },
            setIdentifyPayload: function (payload) {
                identifyPayload = payload;
            },
            setConsent: function (state) {
                if (state !== 'granted' && state !== 'denied') {
                    return;
                }
                if (state === 'denied') {
                    identifySent = false;
                    identifyPayload = null;
                }
                consent = state;
                applyConsent();
            },
            enqueue: function (event, repeatedConfirm) {
                if (!event || typeof event.name !== 'string' || !event.payload) {
                    return;
                }
                if (event.name === 'begin_checkout' || event.name === 'view_cart') {
                    checkout = event.payload;
                }
                if (repeatedConfirm && event.name === 'begin_checkout') {
                    return;
                }
                if (repeatedConfirm && (event.name === 'add_shipping_info' || event.name === 'add_payment_info')) {
                    sent[event.name] = event.payload.shipping_tier || event.payload.payment_type;
                    return;
                }
                queue.push({
                    name: event.name,
                    dedupeKey: event.dedupeKey || event.name,
                    payload: event.payload
                });
            },
            flush: function () {
                if (!isReady()) {
                    return false;
                }
                applyConsent();
                maybeIdentify();
                while (queue.length) {
                    dispatch(queue.shift());
                }
                return true;
            },
            trackCheckoutSignal: function (name, field, value, now) {
                if (!checkout || !value) {
                    return false;
                }
                var payload = {
                    currency: checkout.currency,
                    value: checkout.value,
                    items: checkout.items
                };
                if (checkout.coupon) {
                    payload.coupon = checkout.coupon;
                }
                payload[field] = value;
                var dedupeKey = name + ':' + value;
                queue.push({ name: name, dedupeKey: dedupeKey, payload: payload });
                this.flush();
                return true;
            },
            trackAddToCart: function (payload, now) {
                return this.trackItemAction('add_to_cart', payload, now);
            },
            trackItemAction: function (name, payload, now) {
                if (!payload || !payload.items || !payload.items[0]) {
                    return false;
                }
                var item = payload.items[0];
                var stamp = typeof now === 'number' ? now : Date.now();
                var key = name + ':' + item.item_id + ':' + item.quantity;
                var last = recentActions[key];
                if (last !== undefined && stamp - last < 1000) {
                    return false;
                }
                recentActions[key] = stamp;
                queue.push({
                    name: name,
                    dedupeKey: key + ':' + stamp,
                    payload: payload
                });
                this.flush();
                return true;
            }
        };
    }

    function readPageEvents(document) {
        if (!document || typeof document.getElementById !== 'function') {
            return [];
        }
        var node = document.getElementById('hardal-analytics-page-events');
        if (!node) {
            return [];
        }
        try {
            var parsed = JSON.parse(node.textContent || node.innerHTML || '');
            return parsed && Array.isArray(parsed.events) ? parsed.events : [];
        } catch (error) {
            return [];
        }
    }

    function isAddToCartForm(form) {
        if (!form || typeof form.getAttribute !== 'function') {
            return false;
        }
        if (typeof form.hasAttribute === 'function' && form.hasAttribute('data-add-to-cart')) {
            return true;
        }
        var action = String(form.getAttribute('action') || form.action || '');
        return action.indexOf('checkout/line-item/add') !== -1;
    }

    function readQuantity(form, productId) {
        var named = productId && form.querySelector
            ? form.querySelector('[name="lineItems[' + productId + '][quantity]"]')
            : null;
        var input = named || (form.querySelector ? form.querySelector('input[name$="[quantity]"]') : null);
        var qty = input ? parseInt(input.value, 10) : 1;
        return Number.isFinite(qty) && qty > 0 ? qty : 1;
    }

    function parseAddToCartForm(form) {
        if (!isAddToCartForm(form)) {
            return null;
        }
        var node = form.querySelector ? form.querySelector('[data-hardal-item]') : null;
        var raw = node && node.getAttribute ? node.getAttribute('data-hardal-item') : form.getAttribute('data-hardal-item');
        if (!raw) {
            return null;
        }
        try {
            var parsed = JSON.parse(raw);
            if (!parsed || !parsed.item) {
                return null;
            }
            return buildAddToCartPayload(parsed.currency, parsed.item, readQuantity(form, parsed.productId));
        } catch (error) {
            return null;
        }
    }

    function signalAllowed(window, key, now, changed) {
        var storage = readStorage(window, 'sessionStorage') || memoryStorage();
        var storageKey = SIGNAL_PREFIX + key;
        var raw = safeGet(storage, storageKey);
        var last = raw ? parseInt(raw, 10) : 0;
        if (!changed && now - last < 2000) {
            return false;
        }
        safeSet(storage, storageKey, String(now));
        return true;
    }

    function readItemPayload(root) {
        if (!root) {
            return null;
        }
        var node = root.getAttribute && root.getAttribute('data-hardal-item') ? root : null;
        if (!node && root.querySelector) {
            node = root.querySelector('[data-hardal-item]');
        }
        if (!node || !node.getAttribute) {
            return null;
        }
        try {
            return JSON.parse(node.getAttribute('data-hardal-item'));
        } catch (error) {
            return null;
        }
    }

    function closest(node, selector) {
        var current = node;
        while (current) {
            if (current.matches && current.matches(selector)) {
                return current;
            }
            current = current.parentNode || null;
        }
        return null;
    }

    function bindAddToCart(document, runtime) {
        if (!document || typeof document.addEventListener !== 'function') {
            return;
        }
        document.addEventListener('submit', function (event) {
            var form = event && event.target;
            var payload = parseAddToCartForm(form);
            if (!payload) {
                return;
            }
            runtime.trackAddToCart(payload, Date.now());
        }, true);

        document.addEventListener('submit', function (event) {
            var form = event && event.target;
            var action = form && form.getAttribute ? String(form.getAttribute('action') || form.action || '') : '';
            if (action.indexOf('line-item/delete') === -1 && action.indexOf('line-item/remove') === -1) {
                return;
            }
            var removed = readItemPayload(form);
            if (!removed || !removed.item) {
                return;
            }
            runtime.trackItemAction('remove_from_cart', linePayload(removed));
        }, true);

        document.addEventListener('click', function (event) {
            var target = event && event.target;
            var button = closest(target, '[data-add-to-wishlist="true"]');
            if (button) {
                if (button.classList && button.classList.contains('product-wishlist-added')) {
                    return;
                }
                var host = closest(button, '[data-hardal-wishlist-host]') || button.parentNode;
                var wished = readItemPayload(host);
                if (!wished || !wished.item) {
                    return;
                }
                runtime.trackItemAction('add_to_wishlist', linePayload(wished));
                return;
            }
            var link = closest(target, 'a');
            var box = link ? closest(link, '.product-box') : null;
            var selectNode = box && box.querySelector ? box.querySelector('[data-hardal-select]') : null;
            if (!selectNode) {
                return;
            }
            try {
                var parsed = JSON.parse(selectNode.getAttribute('data-hardal-select'));
                runtime.enqueue(commercePayload('select_item', {
                    item_list_id: parsed.item_list_id,
                    item_list_name: parsed.item_list_name,
                    items: [parsed.item]
                }));
                runtime.flush();
            } catch (error) {
                /* Ignore a product card without list context. */
            }
        }, true);

        document.addEventListener('change', function (event) {
            var input = event && event.target;
            if (!input) {
                return;
            }
            var shipping = input.name === 'shippingMethodId' || (input.classList && input.classList.contains('shipping-method-input'));
            var payment = input.name === 'paymentMethodId' || (input.classList && input.classList.contains('payment-method-input'));
            if (!shipping && !payment) {
                return;
            }
            var label = input.getAttribute && input.getAttribute('data-hardal-label');
            if (!label && document.querySelector && /^[a-f0-9]{32}$/i.test(input.value)) {
                var kind = shipping ? 'shipping' : 'payment';
                var method = document.querySelector('meta[data-hardal-' + kind + '="' + input.value + '"]');
                label = method && method.content;
            }
            var option = input.selectedOptions && input.selectedOptions[0];
            if (!label && option) {
                label = option.label || option.textContent;
            }
            if (!label) {
                var labelNode = input.labels && input.labels[0];
                if (!labelNode && input.id && document.querySelector) {
                    labelNode = document.querySelector('label[for="' + input.id + '"]');
                }
                var nameNode = labelNode && labelNode.querySelector && labelNode.querySelector('strong, .payment-method-name, .shipping-method-name');
                label = ((nameNode || labelNode || {}).textContent || '').trim();
                if (!label && labelNode && labelNode.querySelector) {
                    var logo = labelNode.querySelector('img[alt]');
                    label = logo && logo.alt;
                }
            }
            if (!label && input.getAttribute) {
                label = input.getAttribute('aria-label') || input.getAttribute('title');
            }
            label = (label || input.value || '').trim().split(/\r?\n/)[0].trim();
            if (/^[a-f0-9-]{32,36}$/i.test(label)) {
                return;
            }
            runtime.trackCheckoutSignal(
                shipping ? 'add_shipping_info' : 'add_payment_info',
                shipping ? 'shipping_tier' : 'payment_type',
                label
            );
        }, true);
    }

    function linePayload(parsed) {
        return buildAddToCartPayload(parsed.currency, parsed.item, parsed.item.quantity || 1);
    }

    function bindConsent(window, document, runtime, config) {
        // Shopware's required-only button saves preferences without publishing an update.
        document.addEventListener('click', function (event) {
            if (closest(event.target, '.js-cookie-permission-button')) {
                window.setTimeout(function () {
                    runtime.setConsent(consentFromUpdate(document));
                }, 0);
            }
        }, true);

        var handler = function (event) {
            runtime.setConsent(consentFromUpdate(document, event));
            refreshIdentify(window, runtime, config || {});
        };
        if (document.$emitter && typeof document.$emitter.subscribe === 'function') {
            document.$emitter.subscribe(COOKIE_CONFIGURATION_UPDATE, handler);
            return;
        }
        document.addEventListener(COOKIE_CONFIGURATION_UPDATE, handler);
        if (window && typeof window.addEventListener === 'function') {
            window.addEventListener(COOKIE_CONFIGURATION_UPDATE, handler);
        }
    }

    function flushWhenReady(window, document, runtime) {
        if (runtime.flush()) {
            return;
        }
        if (typeof window.setInterval !== 'function') {
            return;
        }
        var timer = window.setInterval(function () {
            if (runtime.flush() && typeof window.clearInterval === 'function') {
                window.clearInterval(timer);
            }
        }, 50);
        if (typeof window.setTimeout === 'function') {
            window.setTimeout(function () {
                if (typeof window.clearInterval === 'function') {
                    window.clearInterval(timer);
                }
            }, 15000);
        }
        var script = document && document.getElementById
            ? document.getElementById('hardal-analytics-tracker')
            : null;
        if (script && typeof script.addEventListener === 'function') {
            script.addEventListener('load', function () {
                runtime.flush();
            });
        }
    }

    function readStorage(window, name) {
        try {
            return window[name] || null;
        } catch (error) {
            return null;
        }
    }

    function readRuntimeConfig(document) {
        if (!document || !document.getElementById) {
            return { identifyEnabled: false, identifyUrl: '' };
        }
        var node = document.getElementById('hardal-analytics-runtime');
        if (!node) {
            return { identifyEnabled: false, identifyUrl: '' };
        }
        try {
            var parsed = JSON.parse(node.textContent || node.innerHTML || '');
            return {
                identifyEnabled: parsed.identifyEnabled === true,
                identifyUrl: parsed.identifyUrl || ''
            };
        } catch (error) {
            return { identifyEnabled: false, identifyUrl: '' };
        }
    }

    function loadIdentify(window, url) {
        if (!url || typeof window.fetch !== 'function') {
            return Promise.resolve(null);
        }
        return window.fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(function (response) {
            if (!response || response.status === 204) {
                return null;
            }
            return response.json();
        }).catch(function () {
            return null;
        });
    }

    function refreshIdentify(window, runtime, config) {
        if (!runtime.currentConsent || runtime.currentConsent() !== 'granted' || !config.identifyEnabled) {
            runtime.flush();
            return;
        }
        loadIdentify(window, config.identifyUrl).then(function (body) {
            if (runtime.currentConsent() !== 'granted') {
                runtime.flush();
                return;
            }
            if (body && body.userId) {
                runtime.setIdentifyPayload(body);
            }
            runtime.flush();
        });
    }

    function bindListingRefresh(document, runtime) {
        document.addEventListener('Listing/afterRenderResponse', function (event) {
            var node = event && event.target && event.target.querySelector
                ? event.target.querySelector('#hardal-analytics-listing')
                : document.getElementById('hardal-analytics-listing');
            if (!node) {
                return;
            }
            try {
                var parsed = JSON.parse(node.textContent || '');
                (parsed.events || []).forEach(function (event) {
                    runtime.enqueue(event);
                });
                runtime.flush();
            } catch (error) {
                /* The next full page load sends the list again. */
            }
        }, true);
    }

    function bindMarketing(window, document, runtime) {
        var sequence = 0;
        function send(name, payload) {
            sequence += 1;
            runtime.enqueue({ name: name, payload: payload, dedupeKey: name + ':' + sequence });
            runtime.flush();
        }

        function lead(detail) {
            var id = detail.lead_id || detail.submission_id || 'lead-' + Date.now() + '-' + Math.random().toString(36).slice(2);
            var payload = { lead_id: String(id) };
            if (typeof detail.lead_source === 'string' && detail.lead_source) {
                payload.lead_source = detail.lead_source;
            }
            if (typeof detail.value === 'number' && isFinite(detail.value)
                && typeof detail.currency === 'string' && /^[a-z]{3}$/i.test(detail.currency)) {
                payload.value = detail.value;
                payload.currency = detail.currency.toUpperCase();
            }
            send('generate_lead', payload);
        }

        document.addEventListener('hardal_analytics_lead', function (event) {
            lead(event.detail || {});
        });
        document.addEventListener('onFormResponse', function (event) {
            var form = event.target;
            if (!form || (form.id !== 'cms-form-contact' && !/\/form\/contact\/?(?:[?#]|$)/.test(form.action || ''))) {
                return;
            }
            var response;
            try {
                response = JSON.parse(event.detail);
            } catch (error) {
                return;
            }
            if (Array.isArray(response) && response.length && response.every(function (entry) {
                return entry && entry.type === 'success';
            })) {
                lead({ submission_id: response[0].submission_id, lead_source: 'Shopware' });
            }
        }, true);

        var selector = '[data-hardal-promotion-id], [data-promotion-id]';
        function promotion(name, node) {
            var payload = {};
            ['promotion-id', 'promotion-name', 'creative-name', 'creative-slot'].forEach(function (key) {
                var value = node.getAttribute('data-hardal-' + key) || node.getAttribute('data-' + key);
                if (value) {
                    payload[key.replace('-', '_')] = value;
                }
            });
            if (payload.promotion_id) {
                send(name, payload);
            }
        }
        document.addEventListener('click', function (event) {
            var node = closest(event.target, selector);
            if (node) {
                promotion('select_promotion', node);
            }
        }, true);
        if (window.IntersectionObserver && document.querySelectorAll) {
            var observer = new window.IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        observer.unobserve(entry.target);
                        promotion('view_promotion', entry.target);
                    }
                });
            });
            Array.prototype.forEach.call(document.querySelectorAll(selector), function (node) {
                observer.observe(node);
            });
        }
    }

    function sensitiveUrl(href, link) {
        var url = new URL(href);
        var blocked = !!(url.username || url.password || !link && /\/account\/recover(?:\/|$)/i.test(decodeURIComponent(url.pathname)));
        function check(value, name) {
            if (/(?:key|token|hash|password|passwd)$|^(?:id_cart|id_customer|email|reset_token.*|token_.+)$/i.test(name.split('[')[0])) {
                blocked = true;
            }
        }
        url.searchParams.forEach(check);
        new URLSearchParams(url.hash.slice(1).split('?').pop()).forEach(check);
        return blocked;
    }

    function startTracker(window, document, consent) {
        try {
            if (window.location && (sensitiveUrl(window.location.href) || (document.referrer && sensitiveUrl(document.referrer)))) {
                return false;
            }
            var tag = document.getElementById('hardal-analytics-tracker');
            if (tag && tag.getAttribute && tag.getAttribute('data-src')) {
                var script = document.createElement('script');
                script.async = true;
                script.id = tag.id;
                script.src = tag.getAttribute('data-src');
                ['data-tenant-id', 'data-source-id', 'data-auto-track', 'data-spa'].forEach(function (name) {
                    script.setAttribute(name, tag.getAttribute(name));
                });
                if (Array.prototype.some.call(document.querySelectorAll('a[href], area[href]'), function (link) {
                    return sensitiveUrl(new URL(link.href, window.location.href).href, true);
                })) {
                    script.setAttribute('data-auto-track', 'false');
                }
                if (consent !== 'unknown') {
                    script.setAttribute('data-consent', consent);
                }
                tag.parentNode.replaceChild(script, tag);
            }
            return true;
        } catch (error) {
            return false;
        }
    }

    function boot(window, document) {
        if (!window || !document) {
            return null;
        }
        if (window.__hardalAnalyticsStarted) {
            return window.__hardalAnalyticsRuntime;
        }
        var consent = consentFromUpdate(document);
        if (!startTracker(window, document, consent)) {
            return null;
        }
        var runtime = createRuntime({ window: window });
        var config = readRuntimeConfig(document);
        window.__hardalAnalyticsStarted = true;
        window.__hardalAnalyticsRuntime = runtime;
        runtime.setIdentifyEnabled(config.identifyEnabled);
        runtime.setConsent(consent);
        // Shopware reloads or redirects back to confirm after a method change.
        // Keep the new cart and selections for subsequent changes without replaying the page.
        var navigation = window.performance && window.performance.getEntriesByType
            && window.performance.getEntriesByType('navigation')[0];
        var reload = navigation && navigation.type === 'reload';
        var repeatedConfirm = reload || (document.referrer && window.location
            && document.referrer.split(/[?#]/)[0] === window.location.href.split(/[?#]/)[0]);
        var events = readPageEvents(document);
        var missing = [];
        if (repeatedConfirm && !reload && consent === 'granted') {
            // A redirect can discard the queue before tracker startup. Consult only
            // the existing method timestamps, without creating a checkout marker.
            var seen = false;
            for (var i = 0; i < events.length; i++) {
                var step = events[i];
                if (!step || !step.dedupeKey || (step.name !== 'add_shipping_info' && step.name !== 'add_payment_info')) {
                    continue;
                }
                var storage = readStorage(window, 'sessionStorage');
                if (!storage) {
                    break;
                }
                try {
                    if (storage.getItem(SIGNAL_PREFIX + step.dedupeKey)) {
                        seen = true;
                    } else {
                        missing.push(step.name);
                    }
                } catch (error) {
                    missing = [];
                    break;
                }
            }
            if (!seen && missing.length) {
                missing.push('begin_checkout');
            }
        }
        events.forEach(function (event) {
            runtime.enqueue(event, repeatedConfirm && event && missing.indexOf(event.name) === -1);
        });
        bindAddToCart(document, runtime);
        bindConsent(window, document, runtime, config);
        bindListingRefresh(document, runtime);
        bindMarketing(window, document, runtime);
        if (config.identifyEnabled && runtime.currentConsent() === 'granted') {
            refreshIdentify(window, runtime, config);
        }
        flushWhenReady(window, document, runtime);
        return runtime;
    }

    return {
        COOKIE_NAME: COOKIE_NAME,
        COOKIE_CONFIGURATION_UPDATE: COOKIE_CONFIGURATION_UPDATE,
        buildAddToCartPayload: buildAddToCartPayload,
        normalizeItem: normalizeItem,
        identifyTraits: identifyTraits,
        shouldIdentify: shouldIdentify,
        commercePayload: commercePayload,
        readConsentCookie: readConsentCookie,
        consentFromUpdate: consentFromUpdate,
        createPurchaseLedger: createPurchaseLedger,
        memoryStorage: memoryStorage,
        createRuntime: createRuntime,
        parseAddToCartForm: parseAddToCartForm,
        boot: boot
    };
});
