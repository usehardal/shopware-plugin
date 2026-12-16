const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const admin = path.resolve(__dirname, '../../src/Resources/public/administration');

test('Shopware 6.7 loads the same admin script as 6.5 and 6.6', () => {
    const manifest = JSON.parse(fs.readFileSync(path.join(admin, '.vite/entrypoints.json'), 'utf8'));
    assert.deepEqual(manifest.entryPoints['hardal-analytics'].js, [
        '/bundles/hardalanalytics/administration/js/hardal-analytics.js',
    ]);
});

function administration(version = '6.7') {
    const growlNotifications = {};
    const store = { growlNotifications };
    function remove({ uuid }) {
        delete growlNotifications[uuid];
    }
    const notifications = [];
    const component = { namespace: 'HardalAnalytics' };
    if (version === '6.7') {
        store.removeGrowlNotification = remove;
    } else {
        component.$store = {
            state: { notification: store },
            commit(name, notification) {
                assert.equal(name, 'notification/removeGrowlNotification');
                remove(notification);
            },
        };
    }
    const Shopware = {
        Store: version === '6.5' ? undefined : {
            get(name) {
                assert.equal(version, '6.7');
                assert.equal(name, 'notification');
                return store;
            },
        },
        Component: {
            override(name, options) {
                assert.equal(name, 'sw-extension-config');
                Object.assign(component, options.methods);
            },
        },
        Mixin: {
            getByName(name) {
                assert.equal(name, 'notification');
                return { methods: { createNotificationError(config) {
                    assert.equal(this, component);
                    notifications.push(config);
                    const uuid = 'toast-' + notifications.length;
                    growlNotifications[uuid] = { ...config, uuid };
                } } };
            },
        },
    };
    vm.runInNewContext(fs.readFileSync(path.join(admin, 'js/hardal-analytics.js'), 'utf8'), { Shopware });
    function show(message) {
        component.createNotificationError({ message, title: 'Error' });
    }
    return { component, show, notifications, growlNotifications };
}

function notify(message, namespace = 'HardalAnalytics') {
    const { component, show, notifications } = administration();
    component.namespace = namespace;
    show(message);
    assert.equal(notifications.length, 1);
    assert.equal(notifications[0].title, 'Error');
    return notifications[0].message;
}

function failure(detail, status = 400) {
    return Object.assign(new Error('Request failed'), {
        response: { status, data: { errors: [{ detail }] } },
    });
}

test('the notification shows the API validation detail for each Hardal setting', () => {
    for (const detail of [
        'Invalid Hardal tracking domain. Enter an HTTPS origin.',
        'Invalid Hardal Tenant ID. Enter a UUID.',
        'Invalid Hardal Source ID. Enter a UUID.',
    ]) {
        assert.equal(notify(failure(detail)), detail);
    }
});

test('missing, unsafe and unrelated errors keep the original notification', () => {
    for (const error of [
        'Network error', new Error(), failure(undefined), failure('  '), failure({}),
        failure('Invalid Hardal Source ID. <img src=x>'), failure('Internal error', 500),
    ]) {
        assert.equal(notify(error), error);
    }
    const error = failure('Invalid Hardal Source ID. Enter a UUID.');
    assert.equal(notify(error, 'AnotherPlugin'), error);
});

for (const version of ['6.5', '6.6', '6.7']) {
    test(`Shopware ${version} replaces only the previous Hardal validation toast`, () => {
        const { component, show, growlNotifications } = administration(version);
        const tenant = failure('Invalid Hardal Tenant ID. Enter a UUID.');
        const source = 'Invalid Hardal Source ID. Enter a UUID.';
        show(tenant);
        show('Network error');
        component.namespace = 'AnotherPlugin';
        show(tenant);
        assert.equal(Object.keys(growlNotifications).length, 3);

        component.namespace = 'HardalAnalytics';
        show(failure(source));
        show(failure(source));
        assert.deepEqual(Object.keys(growlNotifications), ['toast-2', 'toast-3', 'toast-5']);
        assert.equal(growlNotifications['toast-5'].message, source);
    });
}
