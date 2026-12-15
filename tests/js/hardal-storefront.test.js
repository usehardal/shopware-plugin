const test = require('node:test');
const assert = require('node:assert/strict');
const hardal = require('../../src/Resources/public/hardal-analytics.js');

const tee = {
    type: 'product',
    item_id: 'SW10001',
    item_name: 'Tee',
    unitNet: 100,
    totalNet: 100,
    quantity: 1,
    item_category: 'Shirts',
    item_brand: 'Hardal',
    tax: 19
};

const cap = {
    type: 'product',
    item_id: 'SW10002',
    item_name: 'Cap',
    unitNet: 10,
    totalNet: 20,
    quantity: 2,
    item_category: 'Accessories',
    item_brand: 'Hardal',
    tax: 3.8
};

const shipping = {
    type: 'shipping',
    item_id: 'shipping',
    item_name: 'Shipping',
    unitNet: 5.99,
    totalNet: 5.99,
    quantity: 1
};

const promotion = {
    type: 'promotion',
    totalNet: -10,
    unitNet: -10,
    quantity: 1
};

function hrdRecorder() {
    const calls = [];
    return {
        calls,
        hrd: {
            consent(state) {
                calls.push(['consent', state]);
            },
            track(name, payload) {
                calls.push(['track', name, payload]);
            }
        }
    };
}

function storagePair() {
    return {
        session: hardal.memoryStorage(),
        local: hardal.memoryStorage()
    };
}

test('view_item, add_to_cart, begin_checkout and purchase exclude tax and shipping', () => {
    const view = hardal.commercePayload('view_item', { currency: 'eur', lines: [tee, shipping] });
    assert.equal(view.payload.currency, 'EUR');
    assert.equal(view.payload.value, 100);
    assert.equal(view.payload.items.length, 1);
    assert.equal(view.payload.items[0].quantity, 1);
    assert.equal(view.payload.items[0].price, 100);
    assert.equal(view.payload.items[0].item_id, 'SW10001');
    assert.equal(view.payload.items[0].item_brand, 'Hardal');
    assert.equal(view.payload.items[0].item_category, 'Shirts');
    assert.equal('tax' in view.payload, false);
    assert.equal('shipping' in view.payload, false);

    const added = hardal.buildAddToCartPayload('EUR', {
        item_id: 'SW10002',
        item_name: 'Cap',
        price: 10,
        item_category: 'Accessories',
        item_brand: 'Hardal'
    }, 2);
    assert.equal(added.value, 20);
    assert.equal(added.items[0].quantity, 2);
    assert.equal(added.items[0].price, 10);
    assert.equal('tax' in added, false);

    const checkout = hardal.commercePayload('begin_checkout', {
        currency: 'EUR',
        lines: [tee, cap, shipping, promotion]
    });
    assert.equal(checkout.name, 'begin_checkout');
    assert.equal(checkout.payload.value, 110);
    assert.equal(checkout.payload.items.length, 2);
    assert.equal(checkout.payload.items[1].quantity, 2);

    const purchase = hardal.commercePayload('purchase', {
        currency: 'EUR',
        transaction_id: '10001',
        lines: [tee, cap, shipping, promotion]
    });
    assert.deepEqual(Object.keys(purchase.payload), ['transaction_id', 'value', 'currency', 'tax', 'shipping', 'items']);
    assert.equal(purchase.payload.transaction_id, '10001');
    assert.equal(purchase.payload.value, 110);
    assert.equal(purchase.payload.tax, 0);
    assert.equal(purchase.payload.shipping, 0);
    assert.equal(purchase.payload.currency, 'EUR');
    assert.equal(purchase.payload.items[0].item_id, 'SW10001');
});

test('events wait for hrd.track and then send once, consent first, in order', () => {
    const recorder = hrdRecorder();
    const window = {};
    const runtime = hardal.createRuntime({ window, ledger: hardal.createPurchaseLedger(storagePair()) });
    runtime.setConsent('denied');
    runtime.enqueue(hardal.commercePayload('view_item', { currency: 'EUR', lines: [tee] }));
    runtime.enqueue(hardal.commercePayload('begin_checkout', { currency: 'EUR', lines: [tee, cap] }));
    runtime.enqueue(hardal.commercePayload('purchase', {
        currency: 'EUR',
        transaction_id: '10001',
        lines: [tee]
    }));

    assert.equal(runtime.flush(), false);
    assert.equal(recorder.calls.length, 0);

    window.hrd = { track: recorder.hrd.track };
    assert.equal(runtime.flush(), false);

    window.hrd = recorder.hrd;
    assert.equal(runtime.flush(), true);
    assert.equal(runtime.flush(), true);
    assert.deepEqual(recorder.calls.map((call) => call[0] === 'consent' ? call[1] : call[1]), [
        'denied',
        'view_item',
        'begin_checkout',
        'purchase'
    ]);
    assert.equal(recorder.calls[0][0], 'consent');
    assert.equal(recorder.calls[1][2].value, 100);
    assert.equal(recorder.calls[2][2].value, 120);
    assert.equal(recorder.calls[3][2].transaction_id, '10001');
    assert.equal(recorder.calls[3][2].value, 100);
});

test('purchase reload is deduped across sessionStorage, localStorage and the order guard', () => {
    const storage = storagePair();
    const recorder = hrdRecorder();
    const window = { hrd: recorder.hrd };
    const purchase = hardal.commercePayload('purchase', {
        currency: 'EUR',
        transaction_id: '10001',
        lines: [tee, shipping]
    });

    const first = hardal.createRuntime({ window, ledger: hardal.createPurchaseLedger(storage) });
    first.setConsent('granted');
    first.enqueue(purchase);
    first.flush();
    assert.equal(recorder.calls.filter((call) => call[1] === 'purchase').length, 1);
    assert.equal(storage.session.getItem('hardal-analytics:purchase:10001'), '1');
    assert.equal(storage.local.getItem('hardal-analytics:purchase:10001'), '1');
    assert.equal(storage.session.getItem('hardal-analytics:order-guard:10001'), '10001');
    assert.equal(storage.local.getItem('hardal-analytics:order-guard:10001'), '10001');

    const reloaded = hardal.createRuntime({ window, ledger: hardal.createPurchaseLedger(storage) });
    reloaded.setConsent('granted');
    reloaded.enqueue(purchase);
    reloaded.flush();
    assert.equal(recorder.calls.filter((call) => call[1] === 'purchase').length, 1);

    const guardOnly = storagePair();
    guardOnly.session.setItem('hardal-analytics:order-guard:10002', '10002');
    const guarded = hardal.createRuntime({
        window,
        ledger: hardal.createPurchaseLedger(guardOnly)
    });
    guarded.setConsent('granted');
    guarded.enqueue(hardal.commercePayload('purchase', {
        currency: 'EUR',
        transaction_id: '10002',
        lines: [tee]
    }));
    guarded.flush();
    assert.equal(recorder.calls.filter((call) => call[2] && call[2].transaction_id === '10002').length, 0);
});

test('cookie consent starts from the cookie and follows COOKIE_CONFIGURATION_UPDATE without reload', () => {
    assert.equal(hardal.COOKIE_CONFIGURATION_UPDATE, 'CookieConfiguration_Update');
    assert.equal(hardal.readConsentCookie({ cookie: 'session-=1; hardal-analytics=1' }), '1');
    assert.equal(hardal.readConsentCookie({ cookie: '' }), null);
    assert.equal(hardal.consentFromUpdate({ cookie: '' }, { detail: { 'hardal-analytics': true } }), 'granted');
    assert.equal(hardal.consentFromUpdate({ cookie: 'hardal-analytics=1' }, { detail: { 'hardal-analytics': false } }), 'denied');

    const handlers = {};
    const recorder = hrdRecorder();
    const document = {
        cookie: '',
        getElementById() {
            return null;
        },
        addEventListener() {},
        $emitter: {
            subscribe(name, handler) {
                handlers[name] = handler;
            }
        }
    };
    const window = {
        hrd: recorder.hrd,
        sessionStorage: hardal.memoryStorage(),
        localStorage: hardal.memoryStorage(),
        document
    };

    hardal.boot(window, document);
    assert.equal(window.__hardalAnalyticsRuntime.currentConsent(), 'unknown');
    assert.deepEqual(recorder.calls, []);

    handlers[hardal.COOKIE_CONFIGURATION_UPDATE]({ detail: { 'hardal-analytics': true } });
    handlers[hardal.COOKIE_CONFIGURATION_UPDATE]({ detail: { 'hardal-analytics': false } });
    assert.deepEqual(recorder.calls.map((call) => call[1]), ['granted', 'denied']);
});

test('Only technically required denies consent without reload or Hardal storage writes', async () => {
    const captures = [];
    const writes = [];
    const storage = {
        getItem() { return null; },
        setItem(key) { writes.push(key); },
        removeItem(key) { writes.push(key); }
    };
    const { hrd, calls } = hrdRecorder();
    let cookie = '';
    const document = {
        get cookie() { return cookie; },
        set cookie(value) { writes.push(value); },
        getElementById() { return null; },
        $emitter: { subscribe() {} },
        addEventListener(name, handler, capture) {
            if (name === 'click' && capture) captures.push(handler);
        }
    };
    const runtime = hardal.boot({ hrd, setTimeout, localStorage: storage, sessionStorage: storage }, document);
    assert.equal(runtime.currentConsent(), 'unknown');

    const button = {
        matches: selector => selector === '.js-cookie-permission-button',
        onclick() { cookie = 'cookie-preference=1'; }
    };
    captures.forEach(handler => handler({ target: button }));
    button.onclick();
    await new Promise(resolve => setTimeout(resolve, 0));

    assert.equal(runtime.currentConsent(), 'denied');
    assert.deepEqual(calls.map(call => call[1]), ['denied']);
    assert.deepEqual(writes, []);
});

test('a stored statistics cookie grants consent before the page event is sent', () => {
    const recorder = hrdRecorder();
    const document = {
        cookie: 'hardal-analytics=1',
        getElementById(id) {
            if (id !== 'hardal-analytics-page-events') {
                return null;
            }
            return {
                textContent: JSON.stringify({
                    events: [hardal.commercePayload('view_item', { currency: 'EUR', lines: [tee] })]
                })
            };
        },
        addEventListener() {},
        $emitter: { subscribe() {} }
    };
    hardal.boot({
        hrd: recorder.hrd,
        sessionStorage: hardal.memoryStorage(),
        localStorage: hardal.memoryStorage(),
        document
    }, document);

    assert.deepEqual(recorder.calls.map((call) => call[1]), ['granted', 'view_item']);
    assert.equal(recorder.calls[1][2].value, 100);
});

test('add to cart reads the product form once for product, listing and off-canvas forms', () => {
    const form = {
        action: '/checkout/line-item/add',
        hasAttribute(name) {
            return name === 'data-add-to-cart';
        },
        getAttribute(name) {
            return name === 'action' ? '/checkout/line-item/add' : null;
        },
        querySelector(selector) {
            if (selector === '[data-hardal-item]') {
                return {
                    getAttribute() {
                        return JSON.stringify({
                            productId: 'product-id',
                            currency: 'EUR',
                            item: {
                                item_id: 'SW10002',
                                item_name: 'Cap',
                                price: 10,
                                quantity: 1,
                                item_category: 'Accessories',
                                item_brand: 'Hardal'
                            }
                        });
                    }
                };
            }
            if (String(selector).indexOf('quantity') !== -1) {
                return { value: '3' };
            }
            return null;
        }
    };

    const payload = hardal.parseAddToCartForm(form);
    assert.equal(payload.value, 30);
    assert.equal(payload.items[0].quantity, 3);
    assert.equal(payload.items[0].item_id, 'SW10002');

    const recorder = hrdRecorder();
    const runtime = hardal.createRuntime({
        window: { hrd: recorder.hrd },
        ledger: hardal.createPurchaseLedger(storagePair())
    });
    runtime.setConsent('granted');
    assert.equal(runtime.trackAddToCart(payload, 1000), true);
    assert.equal(runtime.trackAddToCart(payload, 1500), false);
    assert.equal(runtime.trackAddToCart(payload, 2000), true);
    assert.equal(recorder.calls.filter((call) => call[1] === 'add_to_cart').length, 2);

    const listeners = [];
    const document = {
        cookie: '',
        getElementById() { return null; },
        addEventListener(type, handler, capture) {
            listeners.push({ type, handler, capture });
        },
        $emitter: { subscribe() {} }
    };
    hardal.boot({
        hrd: recorder.hrd,
        sessionStorage: hardal.memoryStorage(),
        localStorage: hardal.memoryStorage(),
        document,
        setInterval() { return 1; },
        clearInterval() {},
        setTimeout() { return 1; }
    }, document);
    const submit = listeners.find((listener) => listener.type === 'submit' && listener.capture === true);
    assert.ok(submit);
    submit.handler({ target: form });
    assert.equal(recorder.calls.filter((call) => call[1] === 'add_to_cart').length, 3);
});

test('cart and wishlist actions suppress duplicates only within one second', (t) => {
    let now = 1000;
    t.mock.method(Date, 'now', () => now);
    const { hrd, calls } = hrdRecorder();
    const listeners = {};
    const document = {
        cookie: '',
        getElementById() { return null; },
        addEventListener(type, handler) {
            (listeners[type] ||= []).push(handler);
        },
        $emitter: { subscribe() {} }
    };
    hardal.boot({ hrd, ...storagePair(), document }, document);
    const data = JSON.stringify({
        currency: 'EUR',
        item: { item_id: 'SW10002', item_name: 'Cap', price: 10, quantity: 1 }
    });
    const form = {
        getAttribute(name) {
            if (name === 'data-hardal-item') return data;
            return name === 'action' ? this.action : null;
        },
        querySelector() { return null; }
    };
    function submit(action) {
        form.action = '/checkout/line-item/' + action;
        listeners.submit.forEach((handler) => handler({ target: form }));
    }
    const button = {
        parentNode: form,
        matches(selector) { return selector === '[data-add-to-wishlist="true"]'; }
    };
    const wish = () => listeners.click.forEach((handler) => handler({ target: button }));
    submit('delete');
    wish();
    now += 500;
    submit('delete');
    wish();
    submit('add');
    now += 500;
    submit('delete');
    wish();

    const events = calls.filter(([method]) => method === 'track');
    assert.deepEqual(events.map(([, name]) => name), [
        'remove_from_cart', 'add_to_wishlist', 'add_to_cart', 'remove_from_cart', 'add_to_wishlist'
    ]);
    for (const [, , payload] of events) {
        assert.equal(payload.currency, 'EUR');
        assert.equal(payload.value, 10);
        assert.equal(payload.items[0].item_id, 'SW10002');
        assert.equal(payload.items[0].quantity, 1);
    }
});

test('canonical item, list, search, checkout and account events keep value free of shipping', () => {
    const item = hardal.normalizeItem({
        item_id: 'SW10001',
        item_sku: 'SW10001',
        productId: 'product-id',
        item_name: 'Tee',
        item_brand: 'Hardal',
        item_category: 'Clothes',
        item_category2: 'Shirts',
        item_category3: 'Tees',
        item_variant: 'Blue / M',
        item_url: 'https://shop.example/tee',
        price: 100,
        discount: 25.21,
        index: 2
    }, 1, 2);
    assert.equal(item.item_id, 'SW10001');
    assert.equal(item.item_sku, 'SW10001');
    assert.equal(item.item_category2, 'Shirts');
    assert.equal(item.item_category3, 'Tees');
    assert.equal(item.item_variant, 'Blue / M');
    assert.equal(item.discount, 25.21);
    assert.equal(item.index, 2);

    const list = hardal.commercePayload('view_item_list', {
        item_list_id: 'cat-1',
        item_list_name: 'Shirts',
        items: [{ ...tee, index: 0 }, shipping]
    });
    assert.equal(list.payload.items.length, 1);
    assert.equal(list.payload.items[0].index, 0);

    const selected = hardal.commercePayload('select_item', {
        item_list_id: 'search',
        item_list_name: 'speaker',
        items: [tee]
    });
    assert.equal(selected.payload.item_list_id, 'search');
    assert.equal(selected.payload.items[0].item_id, 'SW10001');

    assert.deepEqual(hardal.commercePayload('search', { search_term: 'bluetooth speaker' }).payload, {
        search_term: 'bluetooth speaker'
    });
    assert.deepEqual(hardal.commercePayload('login', {}).payload, { method: 'Shopware' });
    assert.deepEqual(hardal.commercePayload('sign_up', {}).payload, { method: 'Shopware' });

    const checkout = hardal.commercePayload('begin_checkout', {
        currency: 'EUR',
        coupon: 'WELCOME10',
        lines: [tee, shipping, promotion]
    });
    assert.equal(checkout.payload.value, 90);
    assert.equal(checkout.payload.coupon, 'WELCOME10');

    const shippingInfo = hardal.commercePayload('add_shipping_info', {
        currency: 'EUR',
        shipping_tier: 'Standard',
        lines: [tee, shipping]
    });
    assert.equal(shippingInfo.payload.shipping_tier, 'Standard');
    assert.equal(shippingInfo.payload.value, 100);

    const payment = hardal.commercePayload('add_payment_info', {
        currency: 'EUR',
        payment_type: 'Invoice',
        lines: [tee]
    });
    assert.equal(payment.payload.payment_type, 'Invoice');

    const removed = hardal.commercePayload('remove_from_cart', { currency: 'EUR', lines: [tee] });
    assert.equal(removed.payload.value, 100);
    const saved = hardal.commercePayload('add_to_wishlist', { currency: 'EUR', lines: [tee] });
    assert.equal(saved.name, 'add_to_wishlist');

    const priced = hardal.commercePayload('purchase', {
        currency: 'EUR',
        transaction_id: '10001',
        tax: 19,
        shipping: 4.2,
        lines: [tee, shipping]
    });
    assert.equal(priced.payload.value, 100);
    assert.equal(priced.payload.tax, 19);
    assert.equal(priced.payload.shipping, 4.2);
});

test('identify runs only after consent is granted and again when consent is switched on', async () => {
    assert.equal(hardal.shouldIdentify({
        identifyEnabled: true,
        consent: 'granted',
        consentStatus: 'granted',
        userId: 'customer-1'
    }), true);
    assert.equal(hardal.shouldIdentify({
        identifyEnabled: true,
        consent: 'denied',
        consentStatus: 'granted',
        userId: 'customer-1'
    }), false);
    assert.equal(hardal.shouldIdentify({
        identifyEnabled: false,
        consent: 'granted',
        consentStatus: 'granted',
        userId: 'customer-1'
    }), false);
    assert.equal(hardal.shouldIdentify({
        identifyEnabled: true,
        consent: 'granted',
        consentStatus: 'denied',
        userId: 'customer-1'
    }), false);
    assert.deepEqual(hardal.identifyTraits({
        email: 'ada@example.com',
        firstName: 'Ada',
        lastName: '',
        phone: '   ',
        city: 'Berlin',
        password: 'secret'
    }), { email: 'ada@example.com', firstName: 'Ada', city: 'Berlin' });

    let consentState = 'denied';
    const calls = [];
    const fetches = [];
    const handlers = {};
    const hrd = {
        consent(state) {
            consentState = state;
            calls.push(['consent', state]);
        },
        consentStatus() {
            return { data: { consent: consentState } };
        },
        identify(userId, traits) {
            calls.push(['identify', userId, traits]);
        },
        track(name, payload) {
            calls.push(['track', name, payload]);
        }
    };
    const document = {
        cookie: '',
        getElementById(id) {
            if (id === 'hardal-analytics-runtime') {
                return { textContent: JSON.stringify({ identifyEnabled: true, identifyUrl: '/hardal/identify' }) };
            }
            if (id === 'hardal-analytics-page-events') {
                return { textContent: JSON.stringify({ events: [hardal.commercePayload('view_item', { currency: 'EUR', lines: [tee] })] }) };
            }
            return null;
        },
        addEventListener() {},
        $emitter: {
            subscribe(name, handler) {
                handlers[name] = handler;
            }
        }
    };
    hardal.boot({
        hrd,
        sessionStorage: hardal.memoryStorage(),
        localStorage: hardal.memoryStorage(),
        document,
        fetch(url) {
            fetches.push(url);
            return Promise.resolve({
                status: 200,
                json: async () => ({
                    userId: 'customer-1',
                    traits: { email: 'ada@example.com', firstName: 'Ada', lastName: '' }
                })
            });
        }
    }, document);

    assert.equal(fetches.length, 0);
    assert.equal(calls.some((call) => call[0] === 'identify'), false);
    assert.equal(calls.some((call) => call[1] === 'view_item'), true);

    handlers[hardal.COOKIE_CONFIGURATION_UPDATE]({ detail: { 'hardal-analytics': true } });
    await new Promise((resolve) => setTimeout(resolve, 0));
    const identify = calls.find((call) => call[0] === 'identify');
    assert.ok(identify);
    assert.equal(identify[1], 'customer-1');
    assert.deepEqual(identify[2], { email: 'ada@example.com', firstName: 'Ada' });
    assert.equal(fetches[0], '/hardal/identify');
    const identifyAt = calls.findIndex((call) => call[0] === 'identify');
    const consentAt = calls.findIndex((call) => call[0] === 'consent' && call[1] === 'granted');
    assert.ok(consentAt !== -1 && identifyAt > consentAt);

    const updateConsent = async (granted) => {
        handlers[hardal.COOKIE_CONFIGURATION_UPDATE]({ detail: { 'hardal-analytics': granted } });
        await new Promise((resolve) => setImmediate(resolve));
    };
    const identifications = () => calls.filter((call) => call[0] === 'identify');
    await updateConsent(false);
    assert.equal(consentState, 'denied');
    assert.deepEqual(identifications(), [identify]);
    await updateConsent(true);
    assert.deepEqual(identifications(), [identify, identify]);
    await updateConsent(true);
    assert.deepEqual(identifications(), [identify, identify]);
});

for (const status of [200, 204]) {
    test(`identify returns ${status} before tracker load and queued events send exactly once`, async () => {
        const { hrd, calls } = hrdRecorder();
        hrd.consentStatus = () => ({ data: { consent: 'granted' } });
        hrd.identify = (id) => calls.push(['identify', id]);
        const events = [
            hardal.commercePayload('begin_checkout', { currency: 'EUR', lines: [tee] }),
            hardal.commercePayload('purchase', { currency: 'EUR', transaction_id: '10001', lines: [tee] })
        ];
        let load;
        let poll;
        let fetched;
        const nodes = {
            'hardal-analytics-runtime': { textContent: JSON.stringify({ identifyEnabled: true, identifyUrl: '/hardal/identify' }) },
            'hardal-analytics-page-events': { textContent: JSON.stringify({ events }) },
            'hardal-analytics-tracker': { addEventListener(name, callback) { if (name === 'load') load = callback; } }
        };
        const window = {
            setInterval(callback) { poll = callback; },
            async fetch(url) {
                fetched = url;
                return { status, json: async () => ({ userId: 'customer-1', traits: {} }) };
            }
        };
        hardal.boot(window, {
            cookie: 'hardal-analytics=1',
            getElementById: (id) => nodes[id],
            addEventListener() {}
        });
        await new Promise(setImmediate);
        assert.equal(fetched, '/hardal/identify');
        window.hrd = hrd;
        load();
        const expected = [];
        if (status === 200) expected.push(['identify', 'customer-1']);
        expected.push(...events.map((event) => ['track', event.name, event.payload]));
        assert.deepEqual(calls, expected);
        poll();
        assert.deepEqual(calls, expected);
    });
}

test('listing refresh suppresses repeated markup and sends changed impressions without internal keys', () => {
    const { hrd, calls } = hrdRecorder();
    const handlers = {};
    const impression = (term, item) => hardal.commercePayload('view_item_list', {
        item_list_id: 'search', item_list_name: term, items: [item]
    });
    const initial = impression('clothing', tee);
    let listing = initial;
    hardal.boot({ hrd }, {
        cookie: '',
        addEventListener(name, callback, capture) { if (capture) handlers[name] = callback; },
        getElementById(id) {
            if (id === 'hardal-analytics-page-events' || id === 'hardal-analytics-listing') {
                return { textContent: JSON.stringify({ events: [listing] }) };
            }
            return null;
        }
    });
    const refresh = () => handlers['Listing/afterRenderResponse']({
        target: { querySelector(selector) {
            assert.equal(selector, '#hardal-analytics-listing');
            return { textContent: JSON.stringify({ events: [listing] }) };
        } }
    });
    refresh();
    const nextPage = impression('clothing', cap);
    listing = nextPage;
    refresh();
    listing = impression('cap', cap);
    refresh();
    refresh();
    assert.deepEqual(calls.filter(([method]) => method === 'track'), [
        ['track', 'view_item_list', initial.payload],
        ['track', 'view_item_list', nextPage.payload],
        ['track', 'view_item_list', listing.payload]
    ]);
});

for (const choice of ['unknown', 'denied', 'granted']) {
    test('mounted storefront storage and events with ' + choice + ' consent', () => {
        const writes = [];
        const handlers = {};
        const { hrd, calls } = hrdRecorder();
        hrd.consentStatus = () => ({ data: { consent: choice } });
        hrd.identify = () => assert.fail('identify disabled');
        const store = (type) => ({
            getItem() { return null; },
            setItem(key) { writes.push([type, key]); },
            removeItem(key) { writes.push([type, key]); }
        });
        const events = [
            { name: 'view_item', payload: {} },
            { name: 'begin_checkout', payload: { currency: 'EUR', items: [tee], value: 100 } },
            { name: 'purchase', payload: { transaction_id: '42' } }
        ];
        const data = JSON.stringify({ currency: 'EUR', item: tee, item_list_id: 'sale', item_list_name: 'Sale' });
        const banner = { matches: (s) => s.includes('promotion-id'), getAttribute: (key) => key === 'data-hardal-promotion-id' ? 'hero' : null };
        let intersect;
        const runtime = hardal.boot({
            hrd, sessionStorage: store('session'), localStorage: store('local'),
            IntersectionObserver: class {
                constructor(callback) { intersect = callback; }
                observe() {}
                unobserve() {}
            }
        }, {
            get cookie() { return choice === 'unknown' ? '' : choice === 'denied' ? 'cookie-preference=1' : 'hardal-analytics=1'; },
            set cookie(value) { writes.push(['cookie', value]); },
            getElementById(id) { return id.endsWith('page-events') ? { textContent: JSON.stringify({ events }) } : null; },
            querySelectorAll(selector) { return selector.includes('promotion-id') ? [banner] : []; },
            addEventListener(name, callback) { (handlers[name] ||= []).push(callback); }
        });
        const emit = (name, event) => (handlers[name] || []).forEach(fn => fn(event));
        emit('click', { target: { matches: s => s === 'a' || s === '.product-box', querySelector: () => ({ getAttribute: () => data }) } });
        emit('submit', { target: { hasAttribute: () => true, getAttribute: () => data } });
        for (const name of ['shippingMethodId', 'paymentMethodId']) emit('change', { target: { name, value: 'test' } });
        emit('click', { target: banner });
        emit('hardal_analytics_lead', { detail: { lead_id: '123', email: 'private' } });
        if (choice !== 'granted') assert.deepEqual(writes, []);
        else {
            assert.equal(writes.filter(([type]) => type === 'local').length, 2);
            assert.deepEqual(writes.filter(([type]) => type === 'session').map(([, key]) => key), [
                'hardal-analytics:purchase:42', 'hardal-analytics:order-guard:42',
                'hardal-analytics:signal:add_shipping_info:test', 'hardal-analytics:signal:add_payment_info:test'
            ]);
        }
        assert.equal(runtime.currentConsent(), choice);
        assert.ok(!calls.some(([method]) => method === 'consent'));
        intersect([{ target: banner, isIntersecting: true }]);
        assert.deepEqual(calls.map(call => call[1]), ['view_item', 'begin_checkout', 'purchase', 'select_item',
            'add_to_cart', 'add_shipping_info', 'add_payment_info', 'select_promotion', 'generate_lead', 'view_promotion']);
        assert.deepEqual(calls[8][2], { lead_id: '123' });
        const target = { id: 'cms-form-contact' };
        emit('onFormResponse', { target, detail: '[{"type":"danger"}]' });
        assert.equal(calls.length, 10);
        emit('onFormResponse', { target, detail: '[{"type":"success"}]' });
        assert.equal(calls[10][1], 'generate_lead');
        assert.ok(calls[10][2].lead_id);
        emit('onFormResponse', {
            target: { action: 'https://shop.example/en/form/contact' },
            detail: '[{"type":"success","submission_id":42}]'
        });
        assert.deepEqual(calls[11], ['track', 'generate_lead', { lead_id: '42', lead_source: 'Shopware' }]);
        if (choice !== 'granted') assert.deepEqual(writes, []);
    });
}

test('credential URLs and referrers prevent startup', () => {
    for (const suffix of ['/account/recover/password', '?secure_key=x', '?hash=x', '#route?access_token=x', '?EMAIL=x']) {
        const url = 'https://shop.example' + suffix;
        assert.equal(hardal.boot({ location: { href: url } }, {}), null);
        assert.equal(hardal.boot({ location: { href: 'https://shop.example' } }, { referrer: url }), null);
    }
});

test('tracker starts with the stored choice and preserves automatic events on safe pages', () => {
    for (const [link, cookie, expected] of [
        ['https://other.example/offer', '', 'unknown'],
        ['https://other.example/?key=x', '', 'unknown'],
        ['https://other.example/offer', 'hardal-analytics=1', 'granted'],
        ['https://other.example/offer', 'cookie-preference=1', 'denied']
    ]) {
        const attrs = {
            'data-src': 'https://track.example/tracker.js',
            'data-auto-track': 'true', 'data-spa': 'true',
            'data-source-id': 'source', 'data-tenant-id': 'tenant'
        };
        const output = {};
        let loaded;
        const tag = {
            id: 'hardal-analytics-tracker',
            getAttribute: key => attrs[key],
            parentNode: { replaceChild(script) { loaded = script; } }
        };
        const { hrd, calls } = hrdRecorder();
        hrd.consentStatus = () => ({ data: { consent: output['data-consent'] || 'unknown' } });
        hardal.boot({ hrd, location: { href: 'https://shop.example/' } }, {
            cookie,
            getElementById: id => id === tag.id ? tag : null,
            createElement: () => ({ setAttribute(key, value) { output[key] = value; } }),
            querySelectorAll: () => [{ href: link }],
            addEventListener() {}
        });
        assert.equal(loaded.src, attrs['data-src']);
        assert.equal(output['data-auto-track'], link.includes('?') ? 'false' : 'true');
        assert.equal(output['data-spa'], 'true');
        assert.equal(output['data-tenant-id'], 'tenant');
        assert.equal(output['data-source-id'], 'source');
        if (expected === 'unknown') {
            assert.ok(!('data-consent' in output));
        } else {
            assert.equal(output['data-consent'], expected);
        }
        assert.deepEqual(calls, []);
    }
});

test('checkout tracks method names, real transitions and one start through confirm reloads', () => {
    const { hrd, calls } = hrdRecorder();
    const sessionStorage = hardal.memoryStorage();
    function confirm(payment, shipping, returning = false) {
        const events = [
            ['begin_checkout', {}],
            ['add_shipping_info', { shipping_tier: shipping }],
            ['add_payment_info', { payment_type: payment }]
        ].map(([name, fields]) => ({
            name, dedupeKey: [name, ...Object.values(fields)].join(':'),
            payload: { currency: 'EUR', items: [tee], ...fields }
        }));
        let change;
        const href = 'https://shop.example/checkout/confirm';
        const runtime = hardal.boot({ hrd, sessionStorage, location: { href } }, {
            referrer: returning ? href : 'https://shop.example/checkout/cart',
            cookie: 'hardal-analytics=1',
            getElementById: id => id.endsWith('page-events') ? { textContent: JSON.stringify({ events }) } : null,
            addEventListener(name, fn) { if (name === 'change') change = fn; },
            querySelector: () => ({ textContent: 'Wrong name and description', querySelector: s =>
                s.includes('strong') ? { textContent: '  Paid in advance  ' } : null })
        });
        change({ target: { name: 'paymentMethodId', id: 'method' } });
        return runtime;
    }
    const first = confirm('Invoice', 'Standard');
    first.trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Express');
    const next = confirm('Paid in advance', 'Express', true);
    next.trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Standard');
    next.trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Express');
    assert.deepEqual(calls.filter(c => c[0] === 'track').map(([, name, p]) => p.payment_type || p.shipping_tier || name),
        ['begin_checkout', 'Standard', 'Invoice', 'Paid in advance', 'Express', 'Standard', 'Express']);
    next.enqueue({ name: 'purchase', payload: { transaction_id: 'test-order' } });
    next.flush();
    confirm('Invoice', 'Standard');
    assert.equal(calls.filter(c => c[1] === 'begin_checkout').length, 2);
});

test('identify repeats on new pages without accessing storage', () => {
    const ids = [];
    const hrd = { ...hrdRecorder().hrd, consentStatus: () => ({ data: { consent: 'granted' } }),
        identify: id => ids.push(id) };
    let reads = 0;
    for (const userId of ['1','1','2','2']) {
        const runtime = hardal.createRuntime({ window: { hrd, get sessionStorage() { reads++; return null; } }, identifyEnabled: true });
        runtime.setConsent('granted');
        runtime.setIdentifyPayload({ userId });
        runtime.flush();
    }
    assert.equal(reads, 0);
    assert.deepEqual(ids, ['1','1','2','2']);
});

test('missing brand and category stay absent on removal', () => {
    const item = hardal.normalizeItem({ productId: 'variant', item_brand: ' ', item_category: '', item_url: '/detail/variant' }, 1);
    assert.equal(item.item_id, 'variant');
    assert.equal(item.item_url, '/detail/variant');
    assert.ok(!('item_brand' in item || 'item_category' in item));
});

test('checkout uses memory before grant and existing signal timestamps only within the same storage', () => {
    const { hrd, calls } = hrdRecorder();
    const sessionStorage = hardal.memoryStorage();
    let reads = 0;
    const window = { hrd, get sessionStorage() { reads++; return sessionStorage; } };
    function start(channel, item, state) {
        const runtime = hardal.createRuntime({ window: channel === 'a' ? window : { hrd, sessionStorage: hardal.memoryStorage() } });
        runtime.setConsent(state);
        for (let i = 0; i < 2; i++) {
            runtime.enqueue({ name: 'begin_checkout', payload: { items: [item] } });
            runtime.trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Express');
        }
        return runtime;
    }
    start('a', tee, 'denied');
    const pending = start('a', tee, 'unknown');
    assert.equal(reads, 0);
    pending.setConsent('granted');
    start('a', tee, 'granted');
    start('a', cap, 'granted');
    start('b', cap, 'granted');
    assert.deepEqual(calls.filter(c => c[0] === 'track').map(c => c[1]),
        ['begin_checkout', 'add_shipping_info', 'begin_checkout', 'add_shipping_info',
            'begin_checkout', 'add_shipping_info', 'begin_checkout', 'begin_checkout', 'add_shipping_info']);
});

test('regrant after loading a denied page identifies again without storage', () => {
    const store = hardal.memoryStorage();
    const ids = [];
    const hrd = { ...hrdRecorder().hrd, consentStatus: () => ({ data: { consent: 'granted' } }),
        identify: id => ids.push(id) };
    let reads = 0;
    const window = { hrd, get sessionStorage() { reads++; return store; } };
    const start = () => hardal.createRuntime({ window, identifyEnabled: true });
    function grant(runtime) {
        runtime.setConsent('granted');
        runtime.setIdentifyPayload({ userId: 'customer' });
        runtime.flush();
    }
    grant(start());
    const denied = start();
    reads = 0;
    denied.setConsent('denied');
    assert.equal(reads, 0);
    grant(denied);
    assert.deepEqual(ids, ['customer', 'customer']);
});

test('method changes use wrapping label names and selected option text', () => {
    const { hrd, calls } = hrdRecorder();
    let change;
    const runtime = hardal.boot({ hrd }, {
        getElementById: () => null,
        querySelector: selector => selector === 'meta[data-hardal-payment="' + 'c'.repeat(32) + '"]'
            ? { content: 'Direct debit' } : null,
        addEventListener(name, fn) { if (name === 'change') change = fn; }
    });
    runtime.enqueue({ name: 'begin_checkout', payload: { items: [tee] } });
    change({ target: { name: 'shippingMethodId', id: 's', value: 'internal-id',
        labels: [{ textContent: 'Express\n    Guaranteed next day' }] } });
    change({ target: { name: 'paymentMethodId', id: 'p', value: 'internal-id',
        selectedOptions: [{ textContent: 'Invoice' }] } });
    assert.equal(calls[1][2].shipping_tier, 'Express');
    assert.equal(calls[2][2].payment_type, 'Invoice');
    change({ target: { name: 'paymentMethodId', value: 'a'.repeat(32) } });
    assert.equal(calls.length, 3);
    change({ target: { name: 'paymentMethodId', value: 'b'.repeat(32),
        labels: [{ textContent: '  ', querySelector: selector => selector === 'img[alt]' ? { alt: 'Pay by card' } : null }] } });
    assert.equal(calls[3][2].payment_type, 'Pay by card');
    change({ target: { name: 'paymentMethodId', value: 'c'.repeat(32) } });
    assert.equal(calls[4][2].payment_type, 'Direct debit');
});

test('a changed cart invalidates checkout even if the original quantity returns', () => {
    const { hrd, calls } = hrdRecorder();
    const window = { hrd, sessionStorage: hardal.memoryStorage() };
    for (const [name, quantity] of [['begin_checkout', 1], ['view_cart', 2], ['view_cart', 1], ['begin_checkout', 1]]) {
        const runtime = hardal.createRuntime({ window });
        runtime.setConsent('granted');
        runtime.enqueue({ name, payload: { items: [{ ...tee, quantity }] } });
        runtime.flush();
    }
    assert.equal(calls.filter(c => c[1] === 'begin_checkout').length, 2);
});

test('off-canvas removal and re-add start a fresh checkout for identical items', () => {
    const { hrd, calls } = hrdRecorder();
    const window = { hrd, sessionStorage: hardal.memoryStorage() };
    for (const name of ['begin_checkout', 'remove_from_cart', 'add_to_cart', 'begin_checkout']) {
        const runtime = hardal.createRuntime({ window });
        runtime.setConsent('granted');
        runtime.enqueue({ name, payload: { items: [tee] } });
        runtime.flush();
    }
    assert.equal(calls.filter(c => c[1] === 'begin_checkout').length, 2);
});

test('existing cart signal timestamps suppress immediate repeats on separate checkout entries', () => {
    const { hrd, calls } = hrdRecorder();
    const window = { hrd, sessionStorage: hardal.memoryStorage() };
    function page(name, tier) {
        const runtime = hardal.createRuntime({ window });
        runtime.setConsent('granted');
        runtime.enqueue({ name, payload: { items: [tee] } });
        runtime.trackCheckoutSignal('add_shipping_info', 'shipping_tier', tier);
    }
    page('view_cart', 'Express');
    page('begin_checkout', 'Express');
    page('view_cart', 'Standard');
    page('begin_checkout', 'Standard');
    assert.deepEqual(calls.filter(c => c[0] === 'track').map(([, name, p]) => p.shipping_tier || name),
        ['view_cart', 'Express', 'begin_checkout', 'view_cart', 'Standard', 'begin_checkout']);
});

test('deferred browser helper boots alone without CommonJS', () => {
    const vm = require('node:vm');
    const fs = require('node:fs');
    const calls = [];
    const browser = vm.createContext({
        document: {
            getElementById: id => id.endsWith('page-events') ? {
                textContent: JSON.stringify({ events: [{ name: 'view_item', payload: {} }] })
            } : null,
            addEventListener() {}
        },
        hrd: { track: name => calls.push(name), consent() {} }
    });
    vm.runInContext(fs.readFileSync(require.resolve('../../src/Resources/public/hardal-analytics.js'), 'utf8'), browser);
    assert.deepEqual(calls, ['view_item']);
});

for (const choice of ['unknown', 'denied', 'granted']) {
    test('confirm reload keeps checkout data without replay under ' + choice + ' consent', () => {
        const { hrd, calls } = hrdRecorder();
        const events = [
            { name: 'begin_checkout', payload: { currency: 'EUR', items: [tee], value: 100 } },
            { name: 'add_shipping_info', dedupeKey: 'add_shipping_info:Standard', payload: { shipping_tier: 'Standard' } },
            { name: 'add_payment_info', dedupeKey: 'add_payment_info:Invoice', payload: { payment_type: 'Invoice' } },
            { name: 'login', payload: { method: 'Shopware' } }
        ];
        let reads = 0;
        const runtime = hardal.boot({
            hrd, performance: { getEntriesByType: () => [{ type: 'reload' }] },
            get sessionStorage() {
                reads++;
                return hardal.memoryStorage();
            }
        }, {
            cookie: choice === 'unknown' ? '' : 'hardal-analytics=' + (choice === 'granted' ? '1' : '0'),
            getElementById: id => id.endsWith('page-events') ? { textContent: JSON.stringify({ events }) } : null,
            addEventListener() {}
        });
        runtime.trackCheckoutSignal('add_payment_info', 'payment_type', 'Invoice');
        runtime.trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Express');
        assert.equal(reads, choice === 'granted' ? 1 : 0);
        const tracked = calls.filter(c => c[0] === 'track');
        assert.deepEqual(tracked.map(c => c[1]), ['login', 'add_shipping_info']);
        assert.deepEqual(tracked[1][2], { ...events[0].payload, shipping_tier: 'Express' });
    });
}

test('confirm redirect recovers a checkout queued before tracker readiness with granted consent', () => {
    const { hrd, calls } = hrdRecorder();
    const href = 'https://shop.example/checkout/confirm';
    const sessionStorage = hardal.memoryStorage();
    function page(tracker, tier) {
        const events = [
            { name: 'begin_checkout', payload: { items: [tee] } },
            { name: 'add_shipping_info', dedupeKey: 'add_shipping_info:' + tier, payload: { shipping_tier: tier } },
            { name: 'add_payment_info', dedupeKey: 'add_payment_info:Invoice', payload: { payment_type: 'Invoice' } }
        ];
        return hardal.boot({ hrd: tracker, sessionStorage, location: { href } }, {
            cookie: 'hardal-analytics=1', referrer: tracker ? href : '',
            getElementById: id => id.endsWith('page-events') ? { textContent: JSON.stringify({ events }) } : null,
            addEventListener() {}
        });
    }
    page(null, 'Standard').trackCheckoutSignal('add_shipping_info', 'shipping_tier', 'Express');
    page(hrd, 'Express');
    page(hrd, 'Express');
    page(hrd, 'Pickup');
    assert.deepEqual(calls.filter(c => c[0] === 'track').map(([, name, p]) => p.shipping_tier || p.payment_type || name),
        ['begin_checkout', 'Express', 'Invoice', 'Pickup']);
});
