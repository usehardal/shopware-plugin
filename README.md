<p align="center">
  <a href="https://usehardal.com/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://imge.usehardal.com/cdn/logo/new/svg/hnav0hronsb1fttdnmph.svg?raw=1">
      <source media="(prefers-color-scheme: light)" srcset="https://imge.usehardal.com/cdn/logo/new/svg/ptlior6hfvknmblekenh.svg?raw=1">
      <img src="https://imge.usehardal.com/cdn/logo/new/svg/ptlior6hfvknmblekenh.svg?raw=1" alt="Hardal" width="180">
    </picture>
  </a>
</p>

# Hardal Analytics for Shopware 6

Install the current Hardal web tracker on a Shopware 6 Storefront from **Extensions → My extensions → Upload extension**. The plugin registers Hardal in Shopware's cookie consent manager and sends the standard ecommerce and account events. Each sales channel has its own tracking domain, tenant, and source.

There is no Hardal account link and no OAuth. Compatible with Shopware 6.5, 6.6, and 6.7 (`shopware/core` and `shopware/storefront` `^6.5 || ^6.6 || ^6.7`) and the default Storefront theme.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

## Install

1. Build the zip from this repository:

   ```bash
   bash scripts/build-zip.sh
   ```

   The file is `dist/HardalAnalytics.zip`. It contains a top-level `HardalAnalytics/` folder.

2. In the Administration, open **Extensions → My extensions → Upload extension** and upload the zip.
3. Install the plugin, then activate it.
4. On the Hardal Analytics card, open **…** → **Configure** in Shopware 6.5 or use the **Configure** link where shown (6.7). Pick the sales channel at the top of the settings and save. Repeat for each sales channel that should track.

Uninstall keeps the settings unless you choose to remove the plugin data. Removing that data deletes every `HardalAnalytics.config.*` row, including sales-channel overrides, and the order custom field set `hardal_analytics_order`.

If the theme already contains a Hardal `<script src="…/tracker.js">`, remove that snippet (or the tag manager tag that injects it). Search the theme for `tracker.js` and `data-tenant-id`. Two installs send every event twice.

## Configuration

| Setting | Required | Default | Effect |
| --- | --- | --- | --- |
| Tracking domain | Yes | empty | HTTPS origin only, for example `https://track.example.com`. A path, query, fragment, or `http://` URL is rejected. A trailing slash is removed. |
| Tenant ID | Yes | empty | UUID written to `data-tenant-id`. |
| Source ID | Yes | empty | UUID written to `data-source-id`. |
| Auto-track | No | on | Writes `data-auto-track`. On collects `page_view`, scroll milestones, and outbound clicks. |
| SPA tracking | No | on | Writes `data-spa`. On tracks History API and hash route changes. |
| Identify logged-in customers | No | off | After statistics consent is granted, calls `hrd.identify` for a signed-in customer. |

**Nothing is output on the Storefront until Tracking domain, Tenant ID, and Source ID are all valid.** The Administration never receives the tracker tag. With the plugin active, saving an invalid origin or UUID returns a configuration error. If Shopware shows a generic save error, check these three fields. Clear channel overrides through inheritance.

Shopware resolves the config for the sales channel of the current request. Two sales channels with different values send to different tenants and sources.

## Tracker

The deferred Storefront helper loads one asynchronous `tracker.js` from the configured domain. It passes the tenant and source UUIDs, auto-track and SPA settings to Virgo.

Before loading the tracker, the helper sets `data-consent` on the script it creates in the browser so the first automatic page view uses the saved Shopware choice (`granted` or `denied`). Without a choice, it omits the attribute.

With auto-track on, the tracker sends `page_view`, `scroll` with `percent`, and `outbound_click` with `linkUrl` and `linkDomain`.

## Cookie consent and privacy

Hardal appears under **Statistics** in Shopware’s own cookie manager for configured sales channels. The helper reads the Shopware choice in the browser. The server never inserts a consent value into HTML.

- Before a choice, `hrd.consentStatus().data.consent` is `unknown`. Events can still be sent anonymously.
- Shopware sets `hardal-analytics=1` for acceptance. A saved preference (`cookie-preference=1`) without the Hardal entry means the visitor declined it.
- The helper listens for `CookieConfiguration_Update` and applies changes without a reload. It calls `hrd.consent` only for a known choice that differs from the tracker’s status. Only `"granted"` enables identification and browser markers.
- Shopware saves the consent choice. The plugin itself sets no cookies. With permission, the Hardal tracker may set a first-party identity cookie. Before approval it keeps its queue and duplicate checks in memory and leaves local and session storage untouched.

The helper checks the page URL, fragment and referrer before starting Virgo. Password recovery and credential parameters such as `hash`, `token`, `secure_key`, `password`, `email`, `id_customer` and `id_cart` block startup. Links containing credential parameters disable automatic tracking on that page. Hardal sets `Cache-Control: private, no-store` only when the page includes queued login or sign-up events, cart events, checkout steps or a purchase. Search results and signed-in browsing otherwise retain Shopware’s cache policy.

## Identify

**Identify logged-in customers** defaults to off per sales channel. `hrd.identify(customerId, traits)` runs only when both of these are true:

- the Hardal statistics cookie is granted
- `hrd.consentStatus().data.consent` is `"granted"`

The same call runs when `CookieConfiguration_Update` switches consent to granted while the visitor is already signed in, without a reload.

Traits are the non-empty values among `email`, `firstName`, `lastName`, `phone`, `city`, `state`, `zip`, and `country`. They are loaded from `GET /hardal/identify`, which responds with `Cache-Control: no-store` and returns no content for guests and for signed-out visitors. Anonymous cached HTML does not contain the customer profile.

## Events

Events wait until `window.hrd.track` and `window.hrd.consent` exist, then send once, in order, after checking the current choice.

Item prices and `value` are **without tax and without shipping**. Gross prices have their tax removed. Net and tax-free prices are sent as shown. `item_id` is the product number when Shopware has one, otherwise the plain product or variant ID.

| Event | When | Payload |
| --- | --- | --- |
| `view_item` | Product detail page | `currency`, `value` (net unit price), `items` with `quantity: 1` |
| `view_item_list` | Category, listing, and search results | `item_list_id`, `item_list_name`, `items` with `index` |
| `select_item` | Click a product in that list | `item_list_id`, `item_list_name`, `items` |
| `view_promotion` / `select_promotion` | Marked banner enters the viewport / is clicked | `promotion_id`, optional `promotion_name`, `creative_name`, `creative_slot` |
| `generate_lead` | Successful contact form or custom lead event | `lead_id`, optional `lead_source`, `value` with `currency` |
| `search` | Storefront search | `search_term` |
| `add_to_cart` | Add-to-cart submit on the product page, a listing card, or an add-to-cart form inside the off-canvas cart | Added item, quantity, `currency`, `value` (net unit price × quantity) |
| `remove_from_cart` | Remove a line in the cart or off-canvas cart | Removed item, `currency`, `value` |
| `view_cart` | Checkout cart page | `currency`, `value`, `items` |
| `add_to_wishlist` | Shopware wishlist button, only when the product is not already saved | `currency`, `value`, `items` |
| `begin_checkout` | Checkout confirm page | `currency`, `value`, optional `coupon`, `items` |
| `add_shipping_info` | Confirm page, and when the shipping method changes | `currency`, `value`, optional `coupon`, `shipping_tier`, `items` |
| `add_payment_info` | Confirm page, and when the payment method changes | `currency`, `value`, optional `coupon`, `payment_type`, `items` |
| `purchase` | Checkout finish page, once per order | `transaction_id` (order number), `value` (items total without shipping or tax), `currency`, `tax`, `shipping`, optional `coupon`, `items` |
| `login` / `sign_up` | Account form login or registration only, excluding guests and automatic login after registration | `{ method: "Shopware" }` |

Empty optional brand and category fields are omitted. Category listings use the navigation category when the product has no category path. Each item uses the Hardal item object: `item_id`, `item_name`, `item_brand`, `item_category` plus `item_category2` and `item_category3` when the category path has them, `item_variant`, `item_sku`, `item_url`, discounted net `price`, `discount` when a list price is higher, `quantity`, and `index` on lists.

`add_to_cart` listens in the capture phase for Storefront forms marked `data-add-to-cart` and for posts to `checkout/line-item/add`. That is the submit the Add to cart plugin uses before it opens the off-canvas cart. Listing buttons exist only when **Settings → Products → Allow purchase from product list** is on. Changing a quantity in the off-canvas cart is not an `add_to_cart`.

Shopware sets the order custom field `hardal_purchase_tracked` on the first finish page render and omits the purchase payload on subsequent renders. With consent, the browser also saves purchase and order guard markers in session and local storage and short-lived shipping and payment timestamps in session storage.

On a browser reload or a return from the same confirm URL path, the helper skips the three initial checkout events. It still tracks changes made on the page. On same-path redirects with consent, missing method timestamps allow the helper to retry steps lost during tracker startup. These timestamps are shared across checkouts in the tab, so recovery is best effort. A redirect without a referrer or reload signal can look like a new checkout. Without usable timestamps, a redirect before tracker startup can lose events. Custom method controls should provide a readable label or `data-hardal-label` when the confirm page has no method list. The helper skips unlabelled UUIDs.

### Promotions

Mark each banner with an ID. The helper observes banners present on page load and sends one impression per element when it becomes visible. Clicks on a banner or its children send `select_promotion`.

```html
<a href="/sale" data-hardal-promotion-id="summer"
   data-hardal-promotion-name="Summer sale"
   data-hardal-creative-name="beach" data-hardal-creative-slot="home_hero">
  Shop the summer sale
</a>
```

The equivalent `data-promotion-id`, `data-promotion-name`, `data-creative-name` and `data-creative-slot` attributes also work.

### Leads

A successful AJAX response from the built-in CMS contact form sends `generate_lead`. The helper uses the submission ID when available and generates one otherwise. It never copies contact form fields. For another form, dispatch this event once after confirmed success.

```js
document.dispatchEvent(new CustomEvent('hardal_analytics_lead', {
  detail: { lead_id: 'quote-42', lead_source: 'Quote request', value: 50, currency: 'EUR' }
}));
```

Use an opaque unique ID or omit it to generate one. The source and amount are optional. Include a three-letter currency with a numeric value.

## Known limitations

- v1 supports Shopware’s own consent manager only. Usercentrics, Cookiebot and other third-party tools are unsupported.
- Send refunds through the Hardal API. The Storefront plugin does not send them.
- Without consent, browser deduplication lasts only for this page. Across loads, purchases rely on the order flag.
- The order update can trigger order-written flows and webhooks. A blocked or interrupted finish page can lose a purchase.
- Credential checks run at startup. Keep sensitive values out of later SPA URLs, dynamic links and search terms.
- Promotion impressions require IntersectionObserver and banners present when the helper starts.
- The default Storefront has no reliable share or trial success signal. Newsletter requests can require confirmation on a protected URL, so the plugin does not infer subscriptions.
- Shopware 5 and headless or Store API storefronts are unsupported.

## Verify in Hardal

Use the same tenant and source saved in Shopware.

1. In a fresh browser profile open a configured storefront before making a choice. Confirm `hrd.consentStatus().data.consent` is `unknown`, the page source has no `data-consent` and no Hardal cookie or storage marker appears. With auto-track on, verify `page_view`, scroll milestones and an external link click in **Engagement → Events**.
2. Open a product. Confirm one `view_item`.
3. Add it from the product page, from a listing, and from an add-to-cart form in the off-canvas cart. Confirm one `add_to_cart` each, with the right item and quantity.
4. Open the cart and checkout confirm. Confirm `view_cart`, `begin_checkout`, `add_shipping_info`, and `add_payment_info`.
5. Place a test order. In **Engagement → Events**, confirm one `purchase` with the order number, currency, items, tax, shipping, and a value that excludes shipping and tax. Reload the finish page and confirm there is no second `purchase`.
6. Decline statistics cookies and confirm `hrd.consentStatus().data.consent` is `denied`. Accept them and confirm it becomes `granted` without a reload. If a customer is signed in and identify is on, confirm `hrd.identify` ran only after that grant.
7. With two sales channels configured differently, confirm each storefront sends its own tenant and source. Warm the same page with an accepting browser and revisit it in a fresh profile to verify consent isolation.
8. Filter a listing and click a product. Check the updated impression and selection. Scroll a marked banner into view and click it to verify both promotion events.
9. Submit the contact form unsuccessfully and then successfully. Verify only the success produces a lead. Dispatch the example event and check its ID.
10. In a fresh tab inspect Network on `/account/recover` and `/?token=example`. Neither should load the tracker or send events.

## Development

GitHub Actions workflow `validate`, job `checks`, runs on pull requests and on pushes to `main`:

- `php -l` on PHP sources, tests, and stubs
- PHPUnit (`phpunit.xml.dist`)
- `node --test tests/js/hardal-storefront.test.js`
- PHPStan level 8 (`phpstan.neon.dist`)
- `bash scripts/build-zip.sh`

The same commands can be run locally. The unit tests do not boot a Shopware kernel. They cover config validation, sales-channel isolation, the Storefront output guard, cookie `unknown` / `granted` / `denied` transitions, the standard events, consent-gated identify, and purchase reload deduplication.

## Links

- [Hardal documentation](https://docs.usehardal.com)
- [Hardal website](https://usehardal.com)
- [Report an issue](https://github.com/usehardal/shopware-plugin/issues)
