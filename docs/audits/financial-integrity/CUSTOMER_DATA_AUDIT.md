# Customer Data Audit — Phase A

**Date:** 2026-10-31 · **Status:** Local source only.

No active SuperWoo hook was found collecting or persisting normal billing/shipping checkout fields, or updating Woo customer addresses. Ordinary field validation and order/customer persistence are owned by the active checkout and gateway plugins. `includes/class-buy-now-cart.php:167-190` validates product identity/options and copies Razorpay `fieldObj` scalar product custom fields into the temporary product cart; it does not map billing first/last name, street, city, state or PIN to an order. Order Recovery saves email/phone only when present and labels those records payment-only.

Incident #8784 missing name/street cannot be classified as never collected, omitted by Magic Checkout, or lost during gateway synchronization without the checkout form/payload, gateway order, webhook/callback and saved order metadata. Do not fabricate data or reuse an unverified old address.

A disposable WooCommerce CRUD control with synthetic billing and shipping names/address fields reloaded those values correctly. This establishes that WooCommerce persists values supplied to the order object, but does not establish whether the production checkout or Razorpay supplied the missing fields in #8784.

**Severity:** High fulfillment/customer impact; root cause unverified. **Test:** guest/registered × Classic/Blocks/Magic Checkout field matrix in staging, including empty-field preservation and fulfillment readiness. **Verification:** not run; no Razorpay runtime in local site.
