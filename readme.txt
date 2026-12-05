=== SuperWoo ===
Contributors: Aksshit Wadhwa
Tags: woocommerce, cart drawer, product benefits, faq, bundle discounts
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.6.77
License: GPLv2 or later

SuperWoo adds WooCommerce product benefit icons, how-to content, product FAQs, shoppable videos, bundle offer rules, cart notices, and an AJAX cart drawer.

SuperWoo does not implement a payment gateway. Its cart and currency features can update WooCommerce cart totals according to configured offers and currency settings; WooCommerce and the active gateway handle checkout and payment. Order Recovery supports individually approved payment-only review orders from captured-payment records, including CSV-reported payments when live verification is unavailable. Administrators can enrich matching records and add catalog items only after recording evidence and reconciling line totals to the payment. Orders without reviewed product lines are not fulfillment-ready.

When Shoppable Videos is enabled, SuperWoo stores pseudonymous, on-site video engagement events (views, product clicks, add-to-cart actions, and completions) for 90 days. It does not send those events to an external service. If Multi-Currency location detection or an exchange-rate provider is enabled, the site administrator is responsible for reviewing that provider's privacy policy and informing visitors as required.

Optional Meta Tracking observes genuine payment-method selection changes on standard WooCommerce Classic checkout. It is disabled by default, requires an existing Meta Pixel, an explicitly configured Pixel ID, and granted marketing consent, and does not initialize a Pixel or participate in payment processing. WooCommerce Checkout Blocks and Razorpay Magic Checkout are not supported by this feature.

Razorpay Magic Checkout abandoned-cart notifications can be received through a private callback URL shown under SuperWoo → Logs. The receiver records a redacted receipt summary only; it does not store customer/cart payloads, modify orders or payments, or forward events to Meta.

== Description ==

SuperWoo converts the current WPCode snippet features into a reusable plugin while preserving existing data keys:

* `product_benefit` taxonomy
* `benefit_icon` term meta
* `product_how_to_use` product meta
* `product_faqs` product meta
* `pbi_bundle_rules` option

Shortcodes:

* `[product_benefits]`
* `[product_benefits id="123"]`
* `[product_faqs]`
* `[product_faqs id="123"]`
* `[bundle_offers_notice]`
* `[superwoo_product_reviews]`
* `[superwoo_product_reviews id="123"]`
* `[superwoo_cart_button]`
* `[superwoo_shoppable_videos]`

The review section includes a responsive summary, customer avatars, search and filters, and three-column review cards. Customize its palette under SuperWoo → Colors & Style → Review Section Colors. Star colors use the existing Review star color control. Poppins is bundled locally under the SIL Open Font License (public/fonts/poppins/OFL.txt).

Elementor:

* Dynamic Tag: `SuperWoo Cart Drawer Trigger`
* Use it in an Elementor link URL field, such as an Icon widget link, to open the cart drawer.
* Links using the trigger automatically receive a live cart-count badge.
* Widget: `SuperWoo Product Reviews` renders reviews without the WooCommerce Product Data Tabs wrapper.

== Installation ==

1. Upload the `superwoo` folder to `wp-content/plugins/`.
2. Activate `SuperWoo` from WordPress admin.
3. Disable the old WPCode snippet after confirming the plugin is active.
4. Configure settings under WooCommerce > SuperWoo.
5. Configure offer rules under WooCommerce > Offers.

== Changelog ==

= 1.6.77 =
* The cart drawer header and empty cart use the outline shopping bag icon from the mobile bottom nav.

= 1.6.75 =
* The cart drawer shows the real shipping rate (flat fee or Free) as soon as WooCommerce has one, instead of "Calculated at checkout" until an address is typed.

= 1.6.73 =
* Shop filters start collapsed on mobile, so phones show the Filter button instead of the full panel while page optimizers delay scripts.

= 1.6.71 =
* Redesigned shop filters: removable active-filter chips with Clear all, collapsible sections, category counts, Show all for long lists, chip-style options, a sticky desktop panel and a mobile bottom sheet opened from a Filter button above the bottom nav.

= 1.6.69 =
* Refreshed mobile bottom navigation: slimmer frosted bar, no dividers, lighter icons, a highlighted pill for the current page and a tidier cart badge.

= 1.6.67 =
* Removed the temporary administrator cart diagnostic added in 1.6.61.

= 1.6.65 =
* Background job runs (Action Scheduler: WP Rocket preload, Facebook batches) no longer overwrite a shopper's cart with an older copy. Items added or changed while a job ran could disappear.
* Product page: the quantity chosen before the first Add to cart (box, -/+ or mobile sticky bar) is now added, instead of always 1.

= 1.6.63 =
* Signed-in shoppers: after a Razorpay Buy Now, the cart saved on their account is restored too, so it can no longer turn into the abandoned Buy Now product later.
* Temporary diagnostic (administrator carts only): logs every cart reload and the cart state before and after WooCommerce saves the session.

= 1.6.61 =
* Temporary diagnostic: logs how a store administrator's own cart changes (product ids and quantities only) to trace a signed-in cart reverting after Buy Now. Shoppers' requests are not logged.

= 1.6.59 =
* Signed-in shoppers get their original cart back after closing a Razorpay Buy Now checkout, even when their WooCommerce session was discarded. SuperWoo keeps a backup in their account and restores it while the cart is still only the Buy Now product.

= 1.6.57 =
* Signed-in shoppers keep their cart after closing a Razorpay Buy Now checkout. Razorpay's abandoned-cart request arrives without a login nonce and was making WooCommerce discard their cart session.
* On mobile, the Razorpay Buy Now button no longer covers Add to cart before the page scripts load.

= 1.6.55 =
* Cart drawer images keep the original small sizes when EWWW has no WebP copy for them, so the browser no longer falls back to a much larger WebP (116 KB → 27 KB for one GGM product).

= 1.6.53 =
* After a SuperWoo update, shoppers with an open cart now get the new cart drawer on their next page view instead of the previous version's saved copy.

= 1.6.51 =
* Refreshed cart drawer design: count badge and icon close button in the header, a thin free-delivery bar with the amounts below it, the quantity stepper and a remove icon on one row, compact related-product cards so checkout stays on screen, and no Discount row when there is no discount.

= 1.6.49 =
* Hide the header and mobile bottom-bar cart badge while the cart is empty (the drawer title keeps "(0)").

= 1.6.47 =
* Cart drawer images now load only when the drawer opens, as small WebP copies sized to the drawer. A closed drawer no longer downloads full-size product images on every page view (about 1.2 MB per product page on large catalogues).

= 1.6.45 =
* Fix products being added to the cart twice from the product page.
* Recover a stale cart drawer instead of showing "Invalid cart item" after the cart changed elsewhere.
* Show "Calculated at checkout" in the drawer until shipping rates are known, instead of "Free!".
* Stop an uncached cart request after every page view; the cart count now comes from WooCommerce's cart fragments (about one server request less per page view).

= 1.6.43 =
* Product page blocks load their styles in the Elementor editor and preview, and keep the design's text case, heading sizes and button colours over theme kit styles.
* Pack card lines wrap in narrow columns; tidier "Add to cart · ₹total"; hide the duplicate variation label inside the redesigned buy box.

= 1.6.41 =
* Add per-product content blocks for the Elementor product template: heading, price row, benefits, ingredients, how to use, dropdowns, reviews, related products and a mobile buy bar.
* Redesign pack cards (tag, pack line, per-unit price and saving) and the buy row inside the new template.

= 1.6.39 =
* Refresh the WooCommerce cart page table and totals after quantity changes in the cart drawer, so its +/- buttons never act on stale quantities.
* Clear WP Rocket's minified script and page cache once after each SuperWoo update, so stores stop serving old SuperWoo JavaScript.

= 1.6.37 =
* Fix Razorpay Magic Checkout showing "Pay ₹1" when checking out from the cart drawer or product page. The sheet now waits for its order before opening (8-second fallback so checkout is never blocked).

= 1.6.36 =
* Fix Add to Cart resetting an existing cart line to quantity 1; the line now increases.
* Fix Proceed to Checkout staying blocked after a stalled cart request; requests time out after 20 seconds.
* Keep the original cart after a Buy Now payment and stop cart-drawer checkout from using a leftover Buy Now product.
* Keep cart edits made on the cart page after a Buy Now attempt.
* Fix a crash on shop URLs with nested filter parameters.
* Load review photos and videos in one query per product page.
* Stop storing media for spam reviews and delete a review's media when the review is deleted.
* Correct the review video limit shown on the form (20 MB each).

= 1.6.35 =
* Add an independent Buy Now cart-preservation control with safe, freshness-checked handling of in-flight snapshots.
* Harden quantity re-entry/stock rollback and durable Buy Now session concurrency; release only incomplete Order Recovery claims before order save begins.

= 1.6.34 =
* Reconcile cart quantity updates and totals after WooCommerce validation and stock checks.
* Preserve external dynamic prices during offer recalculation and prevent repeated discounts.
* Align cart price summaries with WooCommerce tax display settings and correct variable-product sale badges.
* Disable unsupported multi-currency display controls and use the WooCommerce store currency consistently.

= 1.6.33 =
* Persist the original cart before acknowledging Buy Now so its checkout request cannot race the session save.
* Retain recovery through background cart refreshes and gateway session replacement; restore the original cart before repeated Buy Now attempts and normal cart edits.

= 1.6.32 =
* Improve progress-bar label contrast across both the filled and unfilled track.

= 1.6.31 =
* Finalize and clear the Buy Now cart snapshot when the customer opens the cart after cancelling or returning from the isolated checkout.

= 1.6.30 =
* Show only the free-delivery message and progress bar until delivery is unlocked; then show the next configured offer progress.
* Include the progress-priority template in the release package.

= 1.6.29 =
* Preserve the existing cart around product-page Buy Now flows, including recognized theme/gateway buttons, and refresh the saved cart snapshot on each Buy Now attempt.

= 1.6.28 =
* Show one cart progress bar at a time: free delivery takes priority until WooCommerce confirms it is unlocked, then the next configured offer appears.
* Add top spacing to the shared cart progress card and show pending free-delivery progress before shipping rates are calculated.

= 1.6.27 =
* Move free-delivery information into the offer progress card and refine drawer typography and total spacing.
* Open the drawer immediately during add-to-cart requests, show pending feedback until totals are confirmed, refresh cached carts on demand, and reduce duplicate rendering and count requests.
* Keep keyboard focus inside the open cart dialog, honor reduced-motion preferences, and give cart quantity fields product-specific accessible names.

= 1.6.26 =
* Prevent percentage offers from applying twice when free-gift additions or removals trigger nested WooCommerce cart calculations.
* Calculate every offer from the saved pre-offer sale price, retain unit precision until WooCommerce rounds totals, and clear stale pricing metadata when restoring a cart session.

= 1.6.25 =
* Combine the latest cart and offer improvements, including Buy Now cart preservation, cross-sells, reliable quantity updates, and refreshed WooCommerce totals.
* Improve payment recovery from matched Razorpay CSV exports and allow evidence-reviewed product lines on payment-only review orders with amount and duplicate safeguards.

= 1.6.24 =
* Invalidate saved WooCommerce cart totals when restoring an offer base from the session, so the current sale price and offer rule are recalculated together.
* Refresh the cart drawer once on page load from the server, replacing stale cached prices before customers open it.

= 1.6.23 =
* Show paid cart items at their pre-offer WooCommerce prices without allocating free-gift value to product rows.
* Keep offer savings in the separate cart Discount row and show free delivery only when WooCommerce has calculated a free shipping rate.

= 1.6.22 =
* Restore a required privacy acknowledgement checkbox in the cart drawer and keep the Privacy Policy link underlined at the same text size.

= 1.6.21 =
* Replace the cart drawer WhatsApp updates checkbox with a linked Privacy Policy acknowledgement before checkout.

= 1.6.20 =
* Show crossed-out regular and sale subtotals on paid cart cards using the same free-gift value included in the bottom subtotal; leave the discount and checkout total unchanged.

= 1.6.19 =
* Restore crossed-out regular and pre-offer sale prices on paid cart cards; keep free-gift savings in the cart summary.

= 1.6.18 =
* Show the full pre-discount subtotal on paid cart cards when a free gift adds value to the cart subtotal, without changing checkout prices.

= 1.6.17 =
* Show each cart item's subtotal beside its quantity controls and show free-gift value on the gift row so item subtotals reconcile with the cart summary.

= 1.6.16 =
* Calculate the cart summary discount from pre-offer sale prices so catalog sale savings are not counted again.
* Refresh offer base prices when a cart session is restored, so a changed sale price receives the correct offer.

= 1.6.15 =
* Let customers swipe cart recommendations horizontally on mobile while preserving vertical cart scrolling.
* Show the pre-offer sale price on cart items; keep offer savings in the cart summary.

= 1.6.14 =
* Make cart recommendation arrows work independently of cached cart scripts and advance one product card per click.

= 1.6.13 =
* Save and verify the existing WooCommerce cart before Razorpay product-page Buy Now starts.
* Hydrate carts created late during admin AJAX, restore the saved cart for normal cart reads, and block Buy Now with a visible error if preservation fails.

= 1.6.12 =
* Confirm quantity changes were saved in the WooCommerce session before reporting success; show a clear error otherwise.

= 1.6.11 =
* Send compact, authoritative quantity responses without rebuilding recommendation products or duplicate cart fragments.
* Keep cart scroll position, combine rapid clicks, and serialize cart writes so stale responses cannot replace newer quantities.

= 1.6.10 =
* Use WooCommerce's storefront AJAX route for cart quantity and removal updates, avoiding the admin bootstrap.
* Show requested quantities immediately, restore them on failure, and use WooCommerce's confirmed response for all prices and totals.
* Avoid a redundant Store API cart-count request after SuperWoo has already received the updated count.

= 1.6.9 =
* Restore the original WooCommerce cart immediately after Razorpay product-page Buy Now creates its draft order, and after later gateway callbacks.
* Preserve the original coupons and logged-in persistent cart, including when the original cart was empty.

= 1.6.8 =
* Make cart recommendations show two complete cards so each arrow moves exactly one product on desktop and mobile.

= 1.6.7 =
* Keep cart quantity and prices at their last confirmed values until the AJAX update completes, then refresh them together.
* Retry an expired cart nonce once on cached pages and show a visible error if an update is rejected.
* Avoid a second WooCommerce fragment request that could replace freshly calculated cart prices.

= 1.6.6 =
* Show the cart drawer subtotal at regular merchandise prices, with sale, offer, coupon and gift savings on a separate green Discount line.
* Keep the payable Total sourced from WooCommerce and show applicable tax or fee rows so the summary reconciles.

= 1.6.5 =
* Send cart quantity increase, decrease, and line removal through the same WordPress AJAX route used by working add-to-cart actions.
* Refresh the drawer's item quantities and totals from the saved WooCommerce cart response.

= 1.6.4 =
* Keep existing cart items and coupons when Razorpay Magic Checkout Buy Now is used from a product page.
* Build the Buy Now draft order from only the selected product and restore the saved cart when the shopper returns to the storefront or opens the cart drawer.

= 1.6.3 =
* Update cart drawer quantities through AJAX and refresh the line price, subtotal, shipping, and total together.
* Keep requested quantities stable during cart recalculation and restore the previous input if an AJAX request fails.

= 1.6.2 =
* Make cart recommendation arrows move exactly one product card per click on desktop and mobile, including after drawer updates.

= 1.6.1 =
* Add working previous/next controls and scrolling for cart recommendations on desktop and mobile.
* Restore regular-price strike-through styling across product cards.
* Apply eligible percentage offers to the current sale price in cart and checkout totals without compounding on repeated calculations.

= 1.6.0 =
* Improve order recovery and reconciliation, including individually approved payment-only review orders for verified captured Razorpay payments with duplicate and Workshop safeguards.
* Recognize additional Razorpay reconciliation exports, support day-first dates, and allow safe refresh of imported CSV records without duplicate order creation.
* Preserve zero-priced gift identity on normal WooCommerce order lines and improve order filtering by original order ID.

= 1.5.7 =
* Add individually approved payment-only WooCommerce recovery review orders for verified captured Razorpay payments, with duplicate and Workshop safeguards.
* Recognize the supplied Razorpay reconciliation export format and retain zero-priced gift identity on normal WooCommerce order lines.

= 1.5.5 =
* Fix price-range free gifts displaying as free while still contributing their catalog price to cart totals.

= 1.5.4 =
Remove SuperWoo's checkout, order-status, payment-complete, and payment-failure diagnostic callbacks so it does not run on WooCommerce payment or order-status lifecycle hooks.

= 1.5.3 =
Add a compact Razorpay abandoned-cart callback URL with a 24-character token, preserve the existing route, and authenticate the route token separately from payload fields.

= 1.5.2 =
Allow Razorpay callback URL validation probes without writing receipts, and add a copy control for the complete private webhook URL.

= 1.5.1 =
Add a token-protected, receive-only Razorpay Magic Checkout abandoned-cart webhook with redacted receipt logs. Harden public endpoints and diagnostic log storage.

= 1.5.0 =
Add an opt-in, browser-only Meta AddPaymentInfo observer for standard Classic checkout. Tracking is off by default, requires explicit consent and an existing configured Pixel, and does not change WooCommerce payment processing. Blocks and Razorpay Magic Checkout are unsupported.

= 1.4.2 =
Fix intermittent Razorpay Magic Checkout activation when clicks land on nested mini-cart button content.

= 1.4.1 =
Prepare Razorpay Magic Checkout before pointer and keyboard activation so the first mini-cart checkout click opens checkout.

= 1.4 =
Fix the first-click launch of Razorpay Magic Checkout from the mini cart.

= 1.3 =
Show the next configured offer threshold in cart progress, including transitions from free gifts to upcoming price-range discounts.

= 1.2 =
Add offer priority and WhatsApp order consent, min/max amount and quantity limits for flat product discount offers, progress toward the next gift threshold, and improved cart drawer scrolling.

= 1.1.8 =
Route the cart drawer through Razorpay Magic Checkout when its mini-cart checkout is enabled, with standard WooCommerce checkout as the fallback.

= 1.1.7 =
Add order lifecycle, checkout, WooCommerce payment-status, and categorized error logs without changing gateway or payment handling.

= 1.1.6 =
Route SuperWoo checkout controls through WooCommerce, leave Buy Now and payment gateway behavior to their owning plugins, and remove payment-status diagnostics and gateway-specific checkout styling.

= 1.1.5 =
Keep cart pricing and offer rules stable across all Razorpay Magic Checkout REST requests, including WooCommerce shipping calculations.

= 1.1.4 =
Preserve authored line breaks in Elementor product description tabs.

= 1.1.3 =
Restore paragraph, heading, and list spacing in WooCommerce product description tabs.

= 1.1.2 =
Require a positive subtotal from eligible products before unlocking a price-range free gift.

= 1.1.1 =
Remove free-gift cart lines whenever no customer-added products remain, including zero-minimum gift rules.

= 1.1 =
Move to version 1.1 and clear stale update entries after the installed plugin reaches the offered version.

= 1.0.304 =
Remove qualifying free gifts immediately when a cart item is removed and hide the duplicate drawer success notice.

= 1.0.303 =
Show crossed-out regular prices alongside sale prices in cart-drawer product lines.

= 1.0.302 =
Add qualifying free-gift products to the cart automatically and show their cart-line price as Free.

= 1.0.301 =
Allow selected and hovered review stars to use the configured orange review-star color.

= 1.0.300 =
Force review rating and upload controls visible with inline styles that take precedence over theme form rules.

= 1.0.245 =
Replace theme-sensitive review rating and file-upload labels with visible button controls.

= 1.0.244 =
Add a Black & White color theme and remove duplicate square color swatches from Colors & Style.

= 1.0.243 =
Ensure the review form always uses multipart submission so uploaded photos and videos reach WordPress.

= 1.0.242 =
Show every customer review photo in a top gallery and place each review's attached media above its content.

= 1.0.241 =
Keep review rating stars and the upload-files control visible when a theme applies global dialog, label, or SVG rules.

= 1.0.240 =
Add Ocean, Forest, Violet, Sunset, and Midnight predefined color themes to Colors & Style settings.

= 1.0.239 =
Remove the Customer Review badge from review cards.

= 1.0.238 =
Restore the intended review-search input height and search icon under theme CSS overrides.

= 1.0.237 =
Add synchronized native color pickers and active-color swatches to Colors & Style settings.

= 1.0.236 =
Fix the mobile bottom-navigation cart action and ensure the cart drawer opens above fixed navigation.

= 1.0.235 =
Restore SuperWoo feature loading by removing an incomplete Cart Recovery bootstrap from the plugin runtime.

= 1.0.234 =
Ensure regular MRP prices are crossed out beside sale prices in Elementor product carousels.

= 1.0.233 =
Fix the internal release version, prevent mobile reviews-tab blank space, and add the SuperWoo Product Reviews Elementor widget.

= 1.0.232 =
Restore the compatible review-rating control markup so rating selection works with existing frontend caches.

= 1.0.231 =
Remove a page-specific Elementor hook that could leave blank space after the review shortcode on mobile.

= 1.0.230 =
Replace review-star label hit areas with explicit buttons so every star selects its own exact value.

= 1.0.229 =
Force every selected review-star SVG path to render filled, and harden cart icons against theme SVG overrides.

= 1.0.228 =
Fix review star hit areas so each visible star selects its exact rating, and keep cart icons visible under theme CSS overrides.

= 1.0.227 =
Fix a fatal error in the 1.0.226 package caused by references to files not included in the release archive.

= 1.0.226 =
Fix review star clicks selecting the rating below the clicked star.

= 1.0.225 =
Add a Cart setting to hide mobile bottom navigation on selected pages, including the Shop and posts pages, without leaving reserved bottom spacing.

= 1.0.224 =
Fix review button and filter visibility under theme overrides, enforce circular customer avatars, remove field focus outlines, style the submit button, and compact the review modal with inline uploads and no tips section.

= 1.0.223 =
Redesign product reviews with configurable colors, customer avatars, search and filters, and a responsive review modal with star ratings, character count, uploads, and submission confirmation.

= 1.0.222 =
* On mobile, route product-page Buy Now through the persisted WooCommerce cart before opening Razorpay Magic Checkout, preserving calculated shipping and variation quantities.
* Preserve Razorpay's existing native product-page Buy Now behavior on desktop.
* Fall back to the standard WooCommerce checkout if Razorpay's cart checkout overlay cannot be opened.

= 1.0.221 =
* Reset Elementor's cached display settings after applying the carousel product limit so the requested number of products is queried.
* Keep pagination state synchronized, honor Pause on Hover, and contain peek-mode slides within the carousel viewport.

= 1.0.220 =
* Apply carousel product limits at Elementor's pre-render-content stage, before its WooCommerce query is built.

= 1.0.219 =
* Package the plugin in the required SuperWoo directory so WordPress can safely replace and activate the existing installation.

= 1.0.218 =
* Apply the Products Carousel product limit before Elementor caches widget display settings, restoring the requested item count and carousel navigation.

= 1.0.217 =
* Enforce Products Carousel limits through Elementor's final query hook, restoring extra slides, navigation arrows, dots, drag, and autoplay.

= 1.0.216 =
* Make Products Carousel query the full Products to Display total instead of being limited by Elementor's native grid rows.

= 1.0.215 =
* Hide legacy cached play/pause controls from Products Carousel output.

= 1.0.214 =
* Refine Products Carousel arrows with a minimal professional design and make the selected Arrow Icon control apply in live preview.

= 1.0.213 =
* Remove the visible play/pause control from Products Carousel autoplay.

= 1.0.212 =
* Preselect the active product category in Shop Filters on category archive pages.

= 1.0.211 =
* Remove duplicate review-card title headings; review content is shown once.

= 1.0.210 =
* Hide native number-input spinner arrows inside mini-cart quantity controls.

= 1.0.209 =
* Make the initial product-page Add button set quantity to one instead of incrementing an existing stale cart line.

= 1.0.208 =
* Record the originating call stack when the same cart line is added twice during one request.

= 1.0.207 =
* Enforce requested quantity inside recursive product-page add hooks before nested and outer additions complete.

= 1.0.206 =
* Correct third-party product-page quantity recursion without re-emitting WooCommerce quantity-update hooks.

= 1.0.205 =
* Avoid no-op quantity updates that caused third-party product-page hooks to add a second unit.

= 1.0.204 =
* Preserve the exact requested product-page quantity when third-party WooCommerce hooks mutate a newly added cart line.

= 1.0.203 =
* Prevent duplicate simple and variation product additions when frontend scripts or handlers execute more than once.

= 1.0.202 =
* Ensure the initial product-page Add to Cart action adds exactly one unit, including variation products with stale quantity inputs.

= 1.0.201 =
* Remove a cart line when decrementing quantity one and restore the product-page Add to Cart action.

= 1.0.200 =
* Protect variation cart lines from third-party quantity mutations so one Add to Cart action adds exactly the requested quantity.

= 1.0.199 =
* Normalize mini-cart checkout taps to Razorpay's button target so Magic Checkout opens reliably on mobile.

= 1.0.198 =
* Force Razorpay Magic Checkout to use the full mobile viewport and hide SuperWoo sticky navigation while checkout is open.

= 1.0.197 =
* Fix product-to-cart quantity matching by normalizing native and jQuery form references before cart-line lookup.

= 1.0.196 =
* Keep single-product and cart-drawer quantities synchronized using the confirmed WooCommerce cart value.

= 1.0.195 =
* Process each product quantity click once and reset quantity-button margins to zero.

= 1.0.194 =
* Normalize delayed theme quantity controls so product actions contain exactly one minus and one plus button.

= 1.0.193 =
* Add products from single-product pages through validated WooCommerce AJAX without refreshing the page.

= 1.0.192 =
* Preserve the established product-button design while showing quantity only after the real Add to Cart control is clicked.

= 1.0.191 =
* Present Add to Cart and Buy Now as equal-width product actions and replace Add to Cart with inline WooCommerce quantity controls after selection.

= 1.0.190 =
* Preserve product-link click targets by capturing the pointer only after a genuine carousel drag begins.

= 1.0.189 =
* Make carousel initialization reliable when scripts are delayed and exclude the essential carousel runtime from WP Rocket Delay JavaScript.

= 1.0.188 =
* Preserve product-card clicks in looping carousels by requiring a deliberate drag before suppressing navigation and keeping boundary slides pointer-accessible.

= 1.0.187 =
* Replace Shop Filter price fields with a WooCommerce-priced dual-handle range slider that works with automatic filtering.

= 1.0.186 =
* Make Shop Filter visibility settings apply globally to existing and new Elementor widgets as well as shortcodes.

= 1.0.185 =
* Add an accessible mobile filter toggle that expands all shop filters and remains open across automatic filter refreshes.

= 1.0.184 =
* Add automatic shop-filter application with debounced search and price inputs, immediate selection updates, and safe Elementor editor behavior.

= 1.0.183 =
* Ensure Slides to Show overrides Elementor Columns immediately in the initial Elementor editor preview as well as on the public page.

= 1.0.182 =
* Make Elementor carousel controls update in real time across the editor and preview iframe, with clean reinitialization and no duplicate generated UI or event handlers.

= 1.0.181 =
* Restore immediate Elementor editor preview updates for carousel heading, CTA, and interaction controls; improve horizontal drag responsiveness.

= 1.0.180 =
* Simplify carousel arrows to one vertically centered left/right placement; retain responsive pixel offsets for fine positioning.

= 1.0.179 =
* Harden the Elementor Products Carousel with accessible autoplay controls, off-screen focus management, seamless boundary looping, drag safety, RTL handling, live announcements, lazy initialization, and horizontal-only wheel navigation.
* Add optional carousel heading, subheading, accessibility label, and View All controls.

= 1.0.178 =
* Expand structured diagnostics for cart changes, cart-drawer AJAX failures, checkout validation, order creation, payment completion, and failed orders.
* Add safe context redaction, request IDs, log rotation, and a Logs screen that includes fatal errors.

= 1.0.177 =
* Add Shoppable Videos with native video management, collections, timed product cards, WooCommerce cart attribution, optional Quick Buy, product-page placement, analytics, shortcodes, and Elementor support.
* Add accessible fullscreen viewing, WordPress Media Library selection, SKU-aware product search, and explicit privacy/retention disclosure for local video engagement analytics.

= 1.0.176 =
* Add optional infinite mouse-wheel and trackpad scrolling for product carousels.

= 1.0.175 =
* Add global Shop Filter visibility options for search, category, price, attributes, availability, sale, rating, and sorting controls.

= 1.0.174 =
* Correct Elementor mobile and tablet carousel preview sizing by using the active preview device values.

= 1.0.173 =
* Add responsive left and right arrow pixel offsets for product carousels, including negative values.

= 1.0.172 =
* Update the Elementor carousel preview immediately when carousel controls and responsive settings change.
* Add per-filter visibility controls to the Shop Filters widget and star-rating filter choices.

= 1.0.171 =
* Register the SuperWoo Shop Filters Elementor widget in the Elementor editor widget library.

= 1.0.170 =
* Add reusable Shop Filters with shortcode and Elementor widget support for search, categories, price, attributes, stock, sale, rating, and sorting.
* Add carousel product-limit and arrow-icon controls, plus live Elementor editor preview for carousel settings.
* Hide native quantity-input spinner controls when SuperWoo minus/plus buttons are present.

= 1.0.169 =
* Keep the cart drawer checkout button text and icon visible on hover and keyboard focus.
* Include the latest product quantity-control styling updates.

= 1.0.168 =
* Show the calculated WooCommerce grand total on the cart drawer checkout button.
* Refine variation-card controls by removing the surrounding shaded panel, duplicate variation price, and reset link.
* Normalize plus/minus quantity control spacing across themes.

= 1.0.149 =
* Prepare the WordPress.org submission build with GPL metadata, privacy disclosure, and WordPress-managed updates.

= 1.0.145 =
* Improve diagnostics and resolve the previous GitHub updater issue in the development distribution.

= 1.0.144 =
* Remove SuperWoo's duplicate Razorpay Magic Checkout script, metadata and direct-order request so Woo Razorpay exclusively controls the native Buy Now flow.
* Route the cart drawer checkout button through the standard WooCommerce checkout URL.

= 1.0.143 =
* Restore raw WooCommerce catalog prices before and after Razorpay 1CC calculates payment totals, preventing temporary ₹1 values from reaching checkout.
* Isolate frontend cart and pricing modules from normal WordPress admin requests and record SuperWoo fatal activation errors.
* Close the cart drawer when customers click outside it.

= 1.0.115 =
Remove the SuperWoo percentage badge from single-product prices and variation price data, leaving native sale prices unchanged.

= 1.0.114 =
Hide theme discount spans only inside the open cart drawer while leaving page badges visible.

= 1.0.113 =
Set mobile variation cards to a consistent 200px width.

= 1.0.112 =
Keep mobile variation forms and selectors full width while limiting the 30/70 quantity and Add to Cart grid to the purchase controls.

= 1.0.111 =
Keep variation cards on one horizontally scrollable mobile row, contain page overflow, and hide the row scrollbar without disabling touch scrolling.

= 1.0.110 =
Remove SuperWoo's duplicate product-card sale flash and its obsolete badge-hiding cleanup so WooCommerce or the active theme owns the existing sale badge.

= 1.0.109 =
Consolidate cart-drawer.css: removed every duplicate rule and merged conflicting overrides into one declaration per selector (207 rules / 1942 lines down to 153 rules / 1639 lines), removed `!important` from same-origin overrides (kept only the theme-compat, Elementor, mobile-layout and badge force rules), compacted the drawer header/title/count and bundle-notice styling, removed the redundant dashboard inline style, guarded duplicate bundle-offers CSS enqueues, and restored the product-card discount badge fallback. See CSS-AUDIT.md.

= 1.0.106 =
Keep cart drawer cross-sell Add buttons from becoming overly rounded on hover while preserving the hover color change.

= 1.0.105 =
Refine cart drawer typography by keeping product title weight stable on hover and reducing the Your Cart heading and checkout button size/weight.

= 1.0.104 =
Force the single-product sale-price percentage discount badge to render as the green pill even in theme price widgets outside the standard summary markup.

= 1.0.103 =
Place the single-product percentage discount badge beside the sale price itself, including Elementor price widget fallbacks, using the existing green badge design.

= 1.0.102 =
Lock mobile inline product quantity and Add to Cart controls onto the same row and make custom minus/input/plus quantity controls fit inside the 30% column.

= 1.0.101 =
Stop mobile Buy Now layout code from forcing form.cart to display block and apply the 30/70 inline product purchase grid directly with inline priority.

= 1.0.100 =
Apply the mobile 30/70 product-page purchase layout to inner WooCommerce and Elementor add-to-cart wrappers so inline quantity, Add to Cart, and Buy Now align correctly.

= 1.0.99 =
Fix mobile sticky and inline product purchase layouts with 30/70 quantity and Add to Cart rows, and place Buy Now full width below the inline row.

= 1.0.98 =
Hide the cart drawer delivery notice unless an offer is active or an Offers free-delivery threshold is configured, and add the threshold setting to the Offers admin page.

= 1.0.97 =
Add a live fallback that inserts the percentage discount badge into single-product Elementor/theme price widgets and keeps it on the same row.

= 1.0.96 =
Use the requested green percentage discount badge styling, set badge font weight to 400, and show the percentage badge beside the main single-product price.

= 1.0.95 =
Replace generic WooCommerce Sale badges with green percentage discount badges and keep theme percentage discount badges visible.

= 1.0.94 =
Remove all remaining SuperWoo discount badge hiding logic and force product sale/discount badges back to visible on shop and product pages.

= 1.0.93 =
Show active offer-applied messages in the cart drawer's delivery notice strip and remove the separate offer popup notification.

= 1.0.92 =
Fix duplicate single-product add-to-cart handling, refresh cart drawer offer/product/checkout styling, keep sale badges visible outside the drawer, make product-card buttons full width, and restore the inline mobile Add to Cart button alongside the floating bar.

= 1.0.90 =
Merge product review photo and video uploads into one designed media upload field while preserving separate image/video display.

= 1.0.89 =
Add product review testimonial video uploads alongside photo uploads, save both as review media, and render playable videos in review cards.

= 1.0.88 =
Keep offer-applied popup notifications visible above the cart drawer and move them beside the open drawer on desktop.

= 1.0.87 =
Prevent offer logic from increasing paid product quantities, avoid optimistic cart-count doubling, and show clearer cart-updated offer popups with discount or free gift worth.

= 1.0.86 =
Move offer-applied notifications to the site bottom-right and send explicit AJAX offer events when discounts or free gifts unlock.

= 1.0.85 =
Keep cart drawer notices to one flat and one price-range offer when configured, and add right-side AJAX toasts when a discount unlocks or a free gift is actually added.

= 1.0.84 =
Show contextual cart-drawer offer notices by selecting the next quantity discount milestone and next price gift milestone instead of rendering every configured offer.

= 1.0.83 =
Harden Offers AJAX saving so Save button clicks and form submits use one reliable request path and refresh the list after saving.

= 1.0.82 =
Make Offers product search return selectable variations for variable products so admins choose the exact variant in the offer setup.

= 1.0.81 =
Show selectable product variations in Offers product search when variable products match, with clean variation names, thumbnails, and prices.

= 1.0.80 =
Keep Offers product-search prices readable on highlighted results and show only the product name in selected product chips.

= 1.0.79 =
Simplify Offers product search output to clean product name, thumbnail, and current price only.

= 1.0.78 =
Show product prices alongside thumbnails and names in Offers product search dropdowns and selected product chips.

= 1.0.77 =
Add inline editor delete, show product thumbnails in offer product selectors, and refresh the Offers list from AJAX responses after save, delete, and status changes.

= 1.0.76 =
Make Edit use the same inline AJAX Offers editor as Create, keeping the offer list visible while loading and saving edits.

= 1.0.75 =
Keep Create New Offer on the Offers list page with an inline AJAX editor, update the visible list after saving, and label the offer title field clearly.

= 1.0.74 =
Rework Offers admin into AJAX-powered list and dedicated create/edit pages, open Create New Offer in a new tab, and allow multiple free products in one price-range gift offer.

= 1.0.73 =
Add PHP, CSS, and JavaScript dashboard safeguards so the mobile bottom navigation is removed on /dashboard/ even if cached markup is present.

= 1.0.72 =
Keep the mobile bottom navigation hidden on dashboard URLs, including child dashboard paths and subdirectory installs.

= 1.0.71 =
Restore mobile bottom navigation clicks by fully hiding the search sheet layer when closed.

= 1.0.70 =
Allow mobile page scrolling while the product search panel is open.

= 1.0.69 =
Remove the dark page overlay behind the mobile product search panel.

= 1.0.68 =
Force bottom-nav Search to use the SuperWoo product search panel only, avoid review-search hijacking, and harden mobile search sheet layout.

= 1.0.67 =
Improve the mobile search sheet spacing and hide the product sticky Add to Cart bar while search is open.

= 1.0.66 =
Set the mobile bottom navigation active underline color to the site blue.

= 1.0.65 =
Restyle the mobile bottom navigation with a rounded floating layout, website color variables, active states, separators, and a stronger cart badge.

= 1.0.64 =
Hide the mobile bottom navigation on the dashboard page so it does not conflict with dashboard bottom controls.

= 1.0.63 =
Point the mobile bottom navigation Account icon to the site dashboard page.

= 1.0.62 =
Improve mobile bottom navigation spacing so the product sticky Add to Cart bar does not overlap icons or the cart count badge.

= 1.0.61 =
Add a mobile bottom navigation bar with Home, Search, Account, Wishlist, and Cart icons, plus a mobile search sheet and product sticky Add to Cart spacing above the nav.

= 1.0.60 =
Keep the desktop Add to Cart layout stable during AJAX by intercepting native theme click handlers and showing a spinner-only pending state.

= 1.0.59 =
Prevent desktop product Add to Cart from reflowing during AJAX submission by avoiding theme loading classes and locking the button dimensions until the request completes.

= 1.0.58 =
Force the Razorpay PDP Buy Now button and its form wrapper to full width on mobile when the sticky Add to Cart bar is active.

= 1.0.57 =
Make the mobile Buy Now button and its theme wrapper full width, with top spacing reset, while keeping the sticky quantity Add to Cart bar.

= 1.0.56 =
Audit mobile product buttons by behavior/text so Buy Now stays visible even when the theme gives it WooCommerce add-to-cart classes, while only the native Add to Cart button is hidden behind the sticky bar.

= 1.0.55 =
Keep mobile Buy Now visible, preserve the sticky quantity Add to Cart bar, and prevent initial product-page layout flash before SuperWoo enhancements load.

= 1.0.54 =
Package manual plugin updates.

= 1.0.53 =
Add mobile product sticky Add to Cart quantity bar, hide duplicate inline mobile cart buttons, and strengthen sale regular-price strikethrough styling.

= 1.0.52 =
Use IP/location-only currency auto-detection and fall back to INR when visitor location is unavailable.

= 1.0.51 =
Improve visitor currency detection by honoring currency query requests, CDN country headers, WooCommerce geolocation fallback, and uncacheable multi-currency pages.

= 1.0.50 =
Update multi-currency exchange-rate integration for Currencylayer live API, including access_key/source/currencies URL defaults and quotes parsing.

= 1.0.49 =
Restyle the Multi-Currency settings tab with a compact card layout, labeled currency defaults, and cache hours.

= 1.0.48 =
Split the SuperWoo settings screen into General and Multi-Currency tabs.

= 1.0.47 =
Add settings-driven multi-currency support with INR base prices, detected/default visitor currency, exchange-rate API/cache/manual fallback rates, per-product manual currency extras, converted checkout/cart totals, and Razorpay Magic Checkout currency context.

= 1.0.46 =
Hide inline mobile Buy Now controls when SuperWoo's sticky mobile Buy Now button is active.

= 1.0.45 =
Remove mobile variation card indentation and make the mobile sticky Buy Now button edge-to-edge.

= 1.0.44 =
Harden mobile variation card equal sizing and render the mobile sticky Buy Now button from the product page footer.

= 1.0.43 =
Normalize mobile variation card sizing and add a mobile sticky Buy Now button on product pages.

= 1.0.42 =
Stack variable product option cards in a mobile column while keeping the desktop one-row layout.

= 1.0.41 =
Keep variable product option cards in one horizontal row with responsive overflow when space is limited.

= 1.0.40 =
Add variable product option cards with title and price display, using WooCommerce variation data and site color styling.

= 1.0.39 =
Package current plugin state after manual changes.

= 1.0.38 =
Vertically center the empty cart drawer message and Continue Shopping button in the drawer body.

= 1.0.37 =
Clamp cart drawer cross-sell titles to two lines and center the empty-cart Continue Shopping button.

= 1.0.36 =
Center the external Elementor reviews View All button and make it load more reviews in place only when more reviews are available.

= 1.0.35 =
Add product photo upload support to the SuperWoo review form and display uploaded review images in the modern reviews layout.

= 1.0.34 =
Render the reviews View All button only when more reviews exist, keep it as an in-place load-more action, and center the Elementor-style button text span.

= 1.0.33 =
Center the reviews View All button and strengthen website font-family inheritance across the modern reviews section.

= 1.0.32 =
Refine the modern reviews section to match the reference layout more closely, keep neutral review styling inside Product Data Tabs, use site colors only for action buttons, and fix filter hover states.

= 1.0.31 =
Replace the WooCommerce product reviews tab content with a modern SuperWoo reviews layout, including summary bars, search, rating filters, sorting, review cards, image-meta support, and the standard WooCommerce review form.

= 1.0.30 =
Open Razorpay Magic Checkout from the SuperWoo cart drawer Pay Now button when Magic Checkout is active, and remove the drawer's order-pay redirect path.

= 1.0.29 =
Change drawer Pay Now from a checkout link to a direct payment starter that creates a pending order and redirects to the WooCommerce order payment URL.

= 1.0.28 =
Fix cart drawer full-fragment replacement so product rows render again when subtotal/count update.

= 1.0.27 =
Clamp cart drawer quantities to one, keep removal on the remove button only, always show Pay Now for non-empty carts, and force full drawer refresh after cross-sell adds.

= 1.0.26 =
Add realtime cart drawer offer-notice fragments and persist recalculated offer/gift cart state before rendering drawer updates.

= 1.0.25 =
Prevent duplicate single-product AJAX add submissions and avoid stale fragment races that can show incorrect drawer subtotals.

= 1.0.24 =
Add AJAX add-to-cart support for single product pages and open the cart drawer after successful add.

= 1.0.23 =
Adjust Elementor cart counter badge position to sit farther outside the icon.

= 1.0.22 =
Harden Elementor cart icon trigger clicks, open from `#superwoo-cart` hash loads, re-attach live counters after Elementor/header rerenders, and sync count through the WooCommerce Store API.

= 1.0.21 =
Add an automatic live cart-count badge to Elementor icon/link widgets using the SuperWoo cart drawer trigger.

= 1.0.20 =
Add an Elementor URL dynamic tag for triggering the SuperWoo cart drawer from Icon/link widgets.

= 1.0.19 =
Hide theme `<span class="discount">` sale labels only inside the SuperWoo cart drawer while keeping page product-card badges visible.

= 1.0.18 =
Audit persistent floating percentage badges with text-node detection, hide overlapping badge wrappers, and restore them after closing the drawer.

= 1.0.17 =
Improve floating percentage badge detection to hide small wrapper badges overlapping the drawer.

= 1.0.16 =
Hide only discount badges that overlap the cart drawer, while keeping normal product-card badges visible.

= 1.0.15 =
Make cart drawer buttons inherit site/theme primary and secondary colors.

= 1.0.14 =
Remove broad page-hiding badge CSS and add direct realtime subtotal/pay button fragments.

= 1.0.13 =
Audit cart drawer layout, remove visible backdrop, measure scroll offsets, and ensure one fixed checkout/pay button.

= 1.0.12 =
Rework cart drawer into fixed header, scrollable body, fixed footer, lighter backdrop, and stronger sale badge hiding.

= 1.0.11 =
Show Pay Now only for logged-in users, use checkout redirect for guests, and hide floating sale badges while drawer is open.

= 1.0.10 =
Fix cart drawer remove/quantity-zero behavior and avoid stale fragment refresh after removal.

= 1.0.9 =
Make cart drawer body scroll independently, keep Pay Now footer visible, and hide floating sale badges while cart is open.

= 1.0.8 =
Add offer scope controls for whole store, category, and specific products; improve admin product search UI.

= 1.0.7 =
Rebuild Offers admin UI and add two offer types: flat product discount and price-range free product.

= 1.0.6 =
Rename WooCommerce menu label from Bundle Offers to Offers.

= 1.0.5 =
Fix cart drawer scroll fallback and force product discount badges below the drawer layer.

= 1.0.4 =
Harden cart drawer quantity AJAX controls against theme script conflicts.

= 1.0.3 =
Fix drawer scrolling/title hover behavior and add bundle offer ranges with free product gifts.

= 1.0.2 =
Fix cart drawer vertical centering caused by aggressive theme layout styles.

= 1.0.1 =
Cart drawer theme-compatibility CSS hardening.

= 1.0.0 =
Initial plugin build.
