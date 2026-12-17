# Shopware Store listing

Texts and images for the extension's Store listing, entered in the Shopware Account under the extension's **Description & images**. English only. The Store allows `<a> <p> <br> <b> <strong> <i> <ul> <ol> <li> <h2>`–`<h5>` in the long description.

## Name

Hardal Analytics

## Short description

Adds the Hardal tracker to your storefront, follows Shopware's cookie consent manager, and sends ecommerce, account and lead events to your Hardal workspace.

## Long description

```html
<p>Hardal Analytics adds the Hardal web tracker to your Shopware storefront and sends the shop's ecommerce, account and lead events to your Hardal workspace. The standard events need no theme changes or script snippets.</p>

<h3>Events</h3>
<ul>
  <li>Page views, scroll depth and outbound clicks</li>
  <li>Product views, product lists, product clicks and search</li>
  <li>Add to cart, remove from cart, cart view and wishlist</li>
  <li>Checkout steps with shipping and payment method, and purchase once per order</li>
  <li>Customer login and registration, and leads from the built-in contact form</li>
  <li>Impressions and clicks on promotion banners you mark with a data attribute</li>
</ul>
<p>Every event names a product the same way, with its product number (or its ID when it has none), net price and the category path of its product page breadcrumb, so a product is one row in your item reports.</p>

<h3>Cookie consent</h3>
<p>Hardal Analytics appears under <b>Statistics</b> in Shopware's own cookie consent manager. The tracker starts with the visitor's saved choice and follows later changes without a reload. Without consent, events are sent without identifying the visitor. Identifying logged-in customers is off by default and, when enabled, runs only after the visitor accepts statistics cookies. The plugin sets no cookies of its own. With consent, the Hardal tracker may set its own first-party identity cookie.</p>

<h3>Setup</h3>
<ol>
  <li>Install and activate the extension.</li>
  <li>Open its configuration and choose a sales channel.</li>
  <li>Enter the tracking domain, tenant ID and source ID from your Hardal workspace, and save.</li>
</ol>
<p>Each sales channel can send to its own tenant and source. The storefront shows nothing until all three settings are valid.</p>

<h3>Requirements</h3>
<ul>
  <li>A Hardal workspace with a tenant and a web source</li>
  <li>Shopware 6.5, 6.6 or 6.7 with the default Storefront theme</li>
  <li>Shopware's own cookie consent manager. Third-party consent tools are not supported.</li>
</ul>

<h3>Data protection</h3>
<p>The tracker sends page and event data from the visitor's browser to the tracking domain you configure, operated by Hardal as your processor. With consent, the tracker may set a first-party identity cookie. A customer's ID, email, name, phone, city, region, postcode and country are sent only when you enable identification and the visitor accepts statistics cookies.</p>
```

## Data protection (Subprocessor field)

Hardal (usehardal.com): receives page views, ecommerce events and, with consent and when enabled, customer identity fields, from the storefront visitor's browser. With consent, the tracker may set a first-party identity cookie.

## Images

At least one Storefront and one Administration image, all in English:

| File | Shows |
| --- | --- |
| `screenshots/storefront-cookie-consent.png` | Hardal Analytics under Statistics in the cookie consent manager |
| `screenshots/admin-settings.png` | The configuration page with tracking domain, tenant ID and source ID |
| `screenshots/admin-my-extensions.png` | The extension in Extensions → My extensions |

The images use placeholder IDs and `https://track.example.com`.
