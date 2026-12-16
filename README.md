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

No theme snippet is required. Custom themes overriding `layout_head_javascript_tracking` in `storefront/layout/meta.html.twig` should call `{{ parent() }}` once. When upgrading, refresh the plugin assets and clear the Shopware and storefront caches so the HTML and helper update together.

If the theme already contains a Hardal `<script src="…/tracker.js">`, remove that snippet (or the tag manager tag that injects it). Search the theme for `tracker.js` and `data-tenant-id`. Two installs send every event twice.

## Configuration

| Setting | Required | Default | Effect |
| --- | --- | --- | --- |
| Tracking domain | Yes | empty | HTTPS origin only, for example `https://track.example.com`. A path, query, fragment, or `http://` URL is rejected. A trailing slash is removed. |
| Tenant ID | Yes | empty | UUID written to `data-tenant-id`. |
| Source ID | Yes | empty | UUID written to `data-source-id`. |
| Auto-track | No | on | Writes `data-auto-track`. On collects `page_view`, scroll milestones, and outbound clicks. |
| SPA tracking | No | on | Writes `data-spa`. On tracks History API and hash route changes. |
| Identify logged-in customers | No | off | With statistics consent, calls `hrd.identify` once at login or registration. |

**Nothing is output on the Storefront until Tracking domain, Tenant ID, and Source ID are all valid.** The Administration never receives the tracker tag. With the plugin active, saving an invalid origin or UUID returns an error naming the invalid field. Clear channel overrides through inheritance.

Shopware resolves the config for the sales channel of the current request. Two sales channels with different values send to different tenants and sources.

## Tracker

Shopware renders a small inline loader that adds one asynchronous `tracker.js` script with the configured tenant, source, auto-track and SPA settings. Links on the page never change these settings. The loader reads Shopware’s saved choice in the browser and starts the tracker with it as `data-consent`, so the first `page_view` already carries it. The deferred helper reports later changes with `hrd.consent`.

With auto-track on, the tracker sends `page_view`, `scroll` with `percent`, and `outbound_click` with `linkUrl` and `linkDomain`.

## Cookie consent and privacy

Hardal appears under **Statistics** in Shopware’s own cookie manager for configured sales channels. The loader and the helper read the Shopware choice in the browser. The server never inserts a consent value into HTML, so the page is the same for every visitor and stays safe for shared caches.

- Before a choice, `hrd.consentStatus().data.consent` is `unknown`. Events can still be sent anonymously.
- Shopware sets `hardal-analytics=1` for acceptance. A saved preference (`cookie-preference=1`) without the Hardal entry means the visitor declined it.
- The helper listens for `CookieConfiguration_Update` and applies changes without a reload. It calls `hrd.consent` only for a known choice that differs from the tracker’s status. Only `"granted"` enables identification.
- For a visitor with a saved choice, the loader starts the tracker with that choice (`granted` or `denied`), so page views carry it from the start and the helper sends no extra `consent_*` event on each page.
- Shopware saves the consent choice. The plugin sets no cookies and uses neither local nor session storage. With permission, the tracker may set its own first-party identity cookie.

On a fresh render, Shopware omits the tracker on password recovery pages and when the request or referrer has credential parameters such as `hash`, `token` or `email`. The helper also checks the browser URL, fragment and referrer and limits itself to consent reporting on sensitive pages. The server cannot see fragments, and cached pages may bypass server checks. The helper cannot stop the standard script’s automatic events. Keep sensitive data out of URLs and outbound links.

Account events, cart events, checkout steps and purchases use `Cache-Control: private, no-store`. Ordinary signed-in browsing and search results retain Shopware’s cache policy.

**Exclude logged-in pages from all shared and full-page caches**, including the HTTP cache, reverse proxies, CDNs and caching plugins. With identify enabled, the first eligible page after login or sign-up can contain customer data that another visitor could receive from the cache.

## Identify

**Identify logged-in customers** defaults to off per sales channel. Shopware login and non-guest registration events leave a one-use entry in the server session. On the next eligible page for that customer and channel, the plugin clears the entry and, when enabled, renders the customer ID and non-empty traits in private page JSON. Traits can include `email`, `firstName`, `lastName`, `phone`, `city`, `state`, `zip` and `country`.

The helper calls `hrd.identify(customerId, traits)` at most once on that page, only when Shopware and `hrd.consentStatus().data.consent` both report a grant. A denial discards the pending identity. Browsing, reloading or granting consent on a later page does not trigger identify.

## Events

Events wait until `window.hrd.track` and `window.hrd.consent` exist, then send once, in order, after checking the current choice.

Item prices and `value` are **without tax and without shipping**. Gross prices have their tax removed. Net and tax-free prices are sent as shown. `item_id` is the product number when Shopware has one, otherwise the plain product or variant ID.

| Event | When | Payload |
| --- | --- | --- |
| `view_item` | Product detail page | `currency`, `value` (net unit price), `items` with `quantity: 1` |
| `view_item_list` | Category, listing, and search results | `item_list_id`, `item_list_name`, `items` with `index` |
| `select_item` | Click a product in that list | `item_list_id`, `item_list_name`, `items` |
| `view_promotion` / `select_promotion` | Marked banner enters the viewport / is clicked | `promotion_id`, optional `promotion_name`, `creative_name`, `creative_slot` |
| `generate_lead` | Successful contact form or custom lead event | Optional `lead_id`, `lead_source`, `value` with `currency` |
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

Empty optional brand and category fields are omitted. Every event names a product's categories the same way, wherever it is seen: the category Shopware uses for the product page breadcrumb (its main category, otherwise its first category in the sales channel), named below the sales channel's root category. A product shows as one row in Hardal's item reports across lists, search, product page, cart and purchase. Each item uses the Hardal item object: `item_id`, `item_name`, `item_brand`, `item_category` plus `item_category2` and `item_category3` when the category path has them, `item_variant`, `item_sku`, `item_url`, discounted net `price`, `discount` when a list price is higher, `quantity`, and `index` on lists.

`add_to_cart` listens in the capture phase for Storefront forms marked `data-add-to-cart` and for posts to `checkout/line-item/add`. That is the submit the Add to cart plugin uses before it opens the off-canvas cart. Listing buttons exist only when **Settings → Products → Allow purchase from product list** is on. Changing a quantity in the off-canvas cart is not an `add_to_cart`.

Shopware sets the order custom field `hardal_purchase_tracked` on the first finish page render and omits the purchase payload on subsequent renders. The plugin does not replay purchases or product selections after navigation. A redirect before tracker readiness can lose these events. If the order flag cannot be saved, reloading may repeat the purchase.

Each visit to checkout confirm can send `begin_checkout`, `add_shipping_info` and `add_payment_info` again, including reloads and returns after a method change. Custom method controls should provide a readable label or `data-hardal-label` when the confirm page has no method list. The helper skips unlabelled UUIDs.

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

A successful AJAX response from the built-in CMS contact form sends `generate_lead`. The helper uses the submission ID when available and omits `lead_id` otherwise. It never copies contact form fields. For another form, dispatch this event once after confirmed success.

```js
document.dispatchEvent(new CustomEvent('hardal_analytics_lead', {
  detail: { lead_id: 'quote-42', lead_source: 'Quote request', value: 50, currency: 'EUR' }
}));
```

Use an opaque unique ID if available, or omit it. The source and amount are optional. Include a three-letter currency with a numeric value.

## Known limitations

- v1 supports Shopware’s own consent manager only. Usercentrics, Cookiebot and other third-party tools are unsupported.
- Send refunds through the Hardal API. The Storefront plugin does not send them.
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
6. Decline statistics cookies and confirm `hrd.consentStatus().data.consent` is `denied`. Accept them and confirm it becomes `granted` without a reload. With identify enabled and consent granted, register and then log out and log back in. Verify one identify per action and none on reload, later navigation or another consent grant.
7. With two sales channels configured differently, confirm each storefront sends its own tenant and source. Warm the same page with an accepting browser and revisit it in a fresh profile to verify consent isolation.
8. Filter a listing and click a product. Check the updated impression and selection. Scroll a marked banner into view and click it to verify both promotion events.
9. Submit the contact form unsuccessfully and then successfully. Verify only the success produces a lead and no ID is invented. Dispatch the example event and check its ID.
10. In a fresh tab inspect Network on `/account/recover` and `/?token=example`. Neither should load the tracker or send events.

## Development

GitHub Actions workflow `validate`, job `checks`, runs on pull requests and on pushes to `main`:

- `php -l` on PHP sources, tests, and stubs
- PHPUnit (`phpunit.xml.dist`)
- `node --test tests/js/*.test.js`
- PHPStan level 8 (`phpstan.neon.dist`)
- `bash scripts/build-zip.sh`

The same commands can be run locally. The unit tests do not boot a Shopware kernel. They cover config validation, sales-channel isolation, the Storefront output guard, cookie `unknown` / `granted` / `denied` transitions, the standard events, consent-gated identify, and purchase reload deduplication.

## Links

- [Hardal documentation](https://docs.usehardal.com)
- [Hardal website](https://usehardal.com)
- [Report an issue](https://github.com/usehardal/shopware-plugin/issues)
