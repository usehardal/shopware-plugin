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

function notify(message, namespace = 'HardalAnalytics') {
    const notifications = [];
    const component = { namespace };
    const Shopware = {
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
                } } };
            },
        },
    };
    vm.runInNewContext(fs.readFileSync(path.join(admin, 'js/hardal-analytics.js'), 'utf8'), { Shopware });
    component.createNotificationError({ message, title: 'Error' });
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
