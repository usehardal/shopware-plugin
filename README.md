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
4. Open **Hardal Analytics → Configure**. Pick the sales channel at the top of the settings and save. Repeat for each sales channel that should track.

Uninstall keeps the settings unless you choose to remove the plugin data. Removing that data deletes every `HardalAnalytics.config.*` row, including sales-channel overrides, and the order custom field set `hardal_analytics_order`.

If the theme already contains a Hardal `<script src="…/tracker.js">`, remove that snippet (or the tag manager tag that injects it). Search the theme for `tracker.js` and `data-tenant-id`. Two installs send every event twice.

## Configuration

| Setting | Required | Default | Effect |
| --- | --- | --- | --- |
| Tracking domain | Yes | empty | HTTPS origin only, for example `https://track.example.com`. A path, query, fragment, or `http://` URL is rejected. A trailing slash is removed. |
| Tenant ID | Yes | empty | Written to `data-tenant-id`. |
| Source ID | Yes | empty | Written to `data-source-id`. |
| Auto-track | No | on | Writes `data-auto-track`. On collects `page_view`, scroll milestones, and outbound clicks. |
| SPA tracking | No | on | Writes `data-spa`. On tracks History API and hash route changes. |
| Identify logged-in customers | No | on | After statistics consent is granted, calls `hrd.identify` for a signed-in customer. |

The settings screen states which required value is missing. **Nothing is output on the Storefront until Tracking domain, Tenant ID, and Source ID are all valid.** The Administration never receives the tracker tag.

Shopware resolves the config for the sales channel of the current request. Two sales channels with different values send to different tenants and sources.

## Tracker

On each Storefront page the plugin adds one tag in `layout_head_javascript_tracking`:

```html
<script async
        src="https://track.example.com/tracker.js"
        data-tenant-id="…"
        data-source-id="…"
        data-auto-track="true"
        data-spa="true"
        data-consent="denied"></script>
```

`data-consent` is `granted` only when the visitor has already accepted the Hardal statistics cookie. Otherwise it is `denied`, so Hardal does not write an identity cookie before a choice.

## Cookie consent

Hardal is an entry in Shopware's cookie consent manager, in the **Statistics** group, under the cookie name `hardal-analytics`. The entry is added only on a Storefront request whose sales channel has a valid configuration.

The storefront script:

- reads that cookie on load and calls `hrd.consent("granted")` or `hrd.consent("denied")`
- listens for Shopware's `CookieConfiguration_Update` event on `document.$emitter` and calls `hrd.consent` again on every change, without a reload

In the browser console, `hrd.consentStatus().data.consent` matches the latest choice. Declining keeps measurement anonymous and clears identity. Accepting allows the identity cookie.

## Identify

**Identify logged-in customers** defaults to on. `hrd.identify(customerId, traits)` runs only when both of these are true:

- the Hardal statistics cookie is granted
- `hrd.consentStatus().data.consent` is `"granted"`

The same call runs when `CookieConfiguration_Update` switches consent to granted while the visitor is already signed in, without a reload.

Traits are the non-empty values among `email`, `firstName`, `lastName`, `phone`, `city`, `state`, `zip`, and `country`. They are loaded from `GET /hardal/identify`, which responds with `Cache-Control: no-store` and returns no content for guests and for signed-out visitors. Anonymous cached HTML does not contain the customer profile.

## Events

Events wait until `window.hrd.track` and `window.hrd.consent` exist, then send once, in order, after the consent call.

Item prices and `value` are **without tax and without shipping**. Gross prices have their tax removed. Net and tax-free prices are sent as shown. `item_id` is the product number when Shopware has one, otherwise the product id.

| Event | When | Payload |
| --- | --- | --- |
| `view_item` | Product detail page | `currency`, `value` (net unit price), `items` with `quantity: 1` |
| `view_item_list` | Category, listing, and search results | `item_list_id`, `item_list_name`, `items` with `index` |
| `select_item` | Click a product in that list | `item_list_id`, `item_list_name`, `items` |
| `search` | Storefront search | `search_term` |
| `add_to_cart` | Add-to-cart submit on the product page, a listing card, or an add-to-cart form inside the off-canvas cart | Added item, quantity, `currency`, `value` (net unit price × quantity) |
| `remove_from_cart` | Remove a line in the cart or off-canvas cart | Removed item, `currency`, `value` |
| `view_cart` | Checkout cart page | `currency`, `value`, `items` |
| `add_to_wishlist` | Shopware wishlist button, only when the product is not already saved | `currency`, `value`, `items` |
| `begin_checkout` | Checkout confirm page | `currency`, `value`, optional `coupon`, `items` |
| `add_shipping_info` | Confirm page, and when the shipping method changes | `currency`, `value`, optional `coupon`, `shipping_tier`, `items` |
| `add_payment_info` | Confirm page, and when the payment method changes | `currency`, `value`, optional `coupon`, `payment_type`, `items` |
| `purchase` | Checkout finish page, once per order | `transaction_id` (order number), `value` (items total without shipping or tax), `currency`, `tax`, `shipping`, optional `coupon`, `items` |
| `login` / `sign_up` | Customer login or registration | `{ method: "Shopware" }` |

Each item uses the Hardal item object: `item_id`, `item_name`, `item_brand`, `item_category` plus `item_category2` and `item_category3` when the category path has them, `item_variant`, `item_sku`, `item_url`, discounted net `price`, `discount` when a list price is higher, `quantity`, and `index` on lists.

`add_to_cart` listens in the capture phase for Storefront forms marked `data-add-to-cart` and for posts to `checkout/line-item/add`. That is the submit the Add to cart plugin uses before it opens the off-canvas cart. Listing buttons exist only when **Settings → Products → Allow purchase from product list** is on. Changing a quantity in the off-canvas cart is not an `add_to_cart`.

`purchase` is stored on the order custom field `hardal_purchase_tracked` the first time the finish page renders. The browser also stores `hardal-analytics:purchase:{order number}` in `sessionStorage` and `localStorage`, plus the order guard `hardal-analytics:order-guard:{order number}`. A reload does not send a second `purchase`. After the order flag is stored, the finish page no longer includes the purchase payload.

## Verify in Hardal

Use the same tenant and source saved in Shopware.

1. Open a storefront page. In **Engagement → Events**, confirm `page_view` when auto-track is on.
2. Open a product. Confirm one `view_item`.
3. Add it from the product page, from a listing, and from an add-to-cart form in the off-canvas cart. Confirm one `add_to_cart` each, with the right item and quantity.
4. Open the cart and checkout confirm. Confirm `view_cart`, `begin_checkout`, `add_shipping_info`, and `add_payment_info`.
5. Place a test order. In **Commerce**, confirm one `purchase` with the order number, currency, items, tax, shipping, and a value that excludes shipping and tax. Reload the finish page and confirm there is no second `purchase`.
6. Decline statistics cookies and confirm `hrd.consentStatus().data.consent` is `denied`. Accept them and confirm it becomes `granted` without a reload. If a customer is signed in and identify is on, confirm `hrd.identify` ran only after that grant.
7. With two sales channels configured differently, confirm each storefront sends its own tenant and source.

## Development

GitHub Actions workflow `validate`, job `checks`, runs on pull requests and on pushes to `main`:

- `php -l` on PHP sources, tests, and stubs
- PHPUnit (`phpunit.xml.dist`)
- `node --test tests/js/hardal-storefront.test.js`
- PHPStan level 8 (`phpstan.neon.dist`)
- `bash scripts/build-zip.sh`

The same commands can be run locally. The unit tests do not boot a Shopware kernel. They cover config validation, sales-channel isolation, the Storefront output guard, cookie `granted` / `denied` transitions, the standard events, consent-gated identify, and purchase reload deduplication.

## Links

- [Hardal documentation](https://docs.usehardal.com)
- [Hardal website](https://usehardal.com)
- [Report an issue](https://github.com/usehardal/shopware-plugin/issues)
