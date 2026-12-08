# MageSuite_InstantPurchase

## Overview

- Module: `MageSuite_InstantPurchase`
- Namespace: `MageSuite\InstantPurchase`
- Package: `creativestyle/magesuite-instant-purchase`
- GitLab repo: `magesuite/instant-purchase`
- Project: reusable MageSuite module ("Rebuy"); fixes driven by client projects (IPET, HAAR)
- Depends on:
  - `Magento_InstantPurchase`: option loading, quote filling, shipping/payment configuration and `QuoteManagement\Purchase`, reused by the controllers; `sales/instant_purchase/active` gates the blocks
  - `Magento_Sales`, `Magento_Quote`, `Magento_Checkout`, `Magento_Customer`, `Magento_Catalog`, `Magento_ConfigurableProduct` (not declared)
  - `MageSuite_ThemeHelpers` (not declared): qty increment template vars used in `order/history.phtml`
  - `MageSuite_Pwa` (optional): A2HS guide mixin target in `requirejs-config.js`
  - theme-creativeshop: `src/MageSuite_InstantPurchase/` (offcanvas, user area) styles and scripts
- Admin config: MageSuite tab, section `magesuite_instant_purchase`; Magento's `sales/instant_purchase/*` for the feature itself
- ACL: `MageSuite_InstantPurchase::configuration`
- Config reader: `Helper/Configuration/OrderHistory.php`

## Summary

Replaces Magento's native instant purchase with a "Buy now"/"Rebuy" flow: from the PDP, the cart or the customer's order history, a separate quote is built with the saved payment token, addresses and the cheapest (or chosen) shipping method, shown in an offcanvas summary where address and shipping can be changed, and then placed with one click. It also replaces the customer account order history with an extended table where single items or whole past orders can be added to the cart or re-bought, and records the origin (`pdp`, `cart`, `order_history`) of instant orders on `quote` and `sales_order`.

## Features

### 1. Instant purchase quote and order (frontend controllers)

- Entry: `etc/frontend/routes.xml` front name `instant_purchase`; `Controller/Purchase/QuoteDetails.php` (POST, builds quote, returns JSON summary), `Controller/Purchase/Instant.php` (POST `quote_id`, places order); JS `view/frontend/web/js/action/instant-purchase-create.js` / `instant-purchase-place-order.js`, model `js/model/instant-purchase.js`
- Logic:
  - `Service/QuoteCreator.php`: deletes leftover instant quotes, then uses the checkout session quote when `cart` is posted (origin `cart`), else a new quote; imports customer shipping/billing address
  - items come from `Service/QuoteItemsGenerator.php`: first applicable strategy of `strategiesPool` (`etc/di.xml`): `use_order_items` (`reorder_item` + `qty`), then `product` (`product`); for `cart` none applies and the cart items stay
  - payment is configured before shipping (IPET-2821, IPET-2593 made `configurePayment()` public to be overridable for payment methods without token, e.g. iDEAL); without a chosen carrier, or when setting it fails, the cheapest rate is applied
  - `Instant` checks that the quote's `customer_id` equals the session customer, places it via Magento's `Purchase`, then cleans leftovers; JS redirects to `checkout/onepage/success` (MGS-4567: success page for tracking)
  - `etc/frontend/sections.xml` invalidates `cart` and `instant-purchase` sections
- Gotchas:
  - `Model/ResourceModel/QuoteCleaner.php` deletes all quotes of the customer with a non-empty origin other than `cart`, and inactive `cart` quotes; the origin column is what marks a quote as disposable
  - `Instant` and `QuoteDetails` do not check that a customer is logged in; for a guest, `null != null` passes the ownership check in `Instant` (see Known inaccuracies)
  - `QuoteDetails` returns nothing (no JSON) when the quote ends up with no items
  - `Product` strategy's `getRequestUnknownParams()` checks `isset()` on a list's keys, so known params (`form_key`, tokens) are never filtered out of the buy request

### 2. Reorder items from order history (IPET-2719, IPET-2751, HAAR-5026, HAAR-5386)

- Entry: `Service/QuoteItemsGeneratorStrategy/UseOrderItems.php`; also used by `Controller/Cart/Add.php` (POST, adds selected order items to the session cart)
- Logic:
  - order items are loaded by `Model/OrderItemsResolver.php` restricted to the session customer, then passed through event `magesuite_instant_purchase_order_items_resolved` (`transport.order_items`), where a sales archive module can add items from archive tables (HAAR-5386)
  - each item is re-added from its `info_buyRequest` (without `custom_price`) on a freshly loaded product, so each configurable option becomes its own quote item (HAAR-5026)
  - quantity from the posted `qty[item_id]`, else qty ordered
  - only the errors in `USER_VISIBLE_ERROR_MESSAGES` are shown to the customer, and only when `use_default_data` is truthy (the "Rebuy" button call); other errors are logged
  - `item_added_to_cart_flag` on the quote drives the success message and the minicart opening in `Cart/Add`
- Gotchas:
  - matching visible errors compares the translated phrase with the exception message; changed core wording silently hides the message

### 3. Extended order history table (MGS-5856)

- Entry: `Observer/AddExtendedOrderHistoryLayoutHandle.php` on `layout_load_before` (`etc/frontend/events.xml`) → `Service/AddExtendedOrderHistoryLayoutHandle.php` adds handle `instant_purchase_sales_order_history` when `sales_order_history` is loaded; layout replaces the `sales.order.history` template with `templates/order/history.phtml`
- Config: `magesuite_instant_purchase/order_history/enabled`, default `1`, store scope
- Logic:
  - view models: `ViewModel/OrderItemRenderer.php` (a `DefaultRenderer` block used as view model for item options), `ViewModel/OrderItemWrapper.php` + `Model/OrderItemToConfigurableItemWrapper.php` (order item as `ItemInterface` for `ItemResolverInterface`), `ViewModel/ItemResolver.php` (child product for price and URL, HAAR-5025, MGS-5752)
  - deleted products render with a placeholder and "no longer available" (IPET-3557, P2G-2182); unavailable ones get "Out of Stock" and no checkbox (MGS-5486)
  - form `#instant_purchase` posts `reorder_item[<item_id>]` and `qty[<item_id>]`; JS `js/instant-purchase-form.js`
- Gotchas:
  - with the option off, Magento's standard order history renders (per store view)
  - `$index` in the template is incremented per item, not per order, so `initially_expanded_orders_qty` (3) counts items
  - `OrderItemToConfigurableItemWrapper::hasChildren()` compares an array with `0`, which is always true

### 4. Buy now buttons on PDP and cart

- Entry: `view/frontend/layout/catalog_product_view.xml` (removes native `product.info.addtocart.instantPurchase`), `catalog_product_view_type_bundle.xml` (MGS-4635), `checkout_cart_index.xml`; components `js/view/instant-purchase-button.js`, `js/view/instant-purchase.js`
- Logic:
  - the button only shows when the `instant-purchase` customer data section says `available`
  - the summary component reads the form given by `formElementSelector` (`#product_addtocart_form`, `#form-validate`, `#instant_purchase`)
- Gotchas:
  - in `checkout_cart_index.xml` the two blocks carry each other's components (button block defines `instant-purchase`, summary block defines `instant-purchase-button`); it works because both register in the global UI registry
  - the cart and order history summary blocks have no `ifconfig`

### 5. Instant purchase origin

- DB: `quote.instant_purchase_origin`, `sales_order.instant_purchase_origin` (`pdp`, `cart`, `order_history`)
- Entry: `etc/fieldset.xml` (`sales_convert_quote` → order) and `Observer/CopyInstantPurchaseOriginToOrder.php` on `sales_model_service_quote_submit_before` (global)
- Gotchas:
  - copied twice (fieldset and observer); both do the same
  - read by `MageSuite_InstantPurchaseServerSideGa` (GA custom dimension)

## Known inaccuracies

- security: `Controller/Purchase/Instant.php` accepts any `quote_id`; a guest session passes the ownership check against any guest quote (`null != null`), so a guest quote with a payment method set could be placed by someone else. Needs verification and a logged-in check
- `etc/module.xml` sequences only `Magento_InstantPurchase`
- `Controller/Cart/Add.php` injects an unused order item collection factory
- `etc/changelog.xml` stops at 1.0.21 (MGS-5486); later changes (HAAR-5025, HAAR-5026, HAAR-5386, MGS-5741, MGS-5752, MGS-5856, IPET-3557) are missing, and 1.0.2 is dated before 1.0.1
- IPET-2723 (reward points review) is cited for "getQuoteData function for instant purchase model" in the changelog

## Tests

- `Test/Integration/Controller/Purchase/QuoteDetailsTest.php`: quote details for order history, cart, direct product; cheapest shipping by default
- `Test/Integration/Service/QuoteItemsGeneratorStrategy/UseOrderItemsTest.php`: simple, configurable and mixed reorders
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-instant-purchase/Test/` (run as in `mgs-cli`)
- Not covered: `Instant` (order placement, ownership check), `Cart/Add`, `QuoteCleaner`, the order history template and layout handle switch
