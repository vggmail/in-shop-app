# Development checklist

What is done and what is left, step by step. A step is ticked only when its tests pass.
"Spec" is the section of the requirements document *Cafe Management Software – Existing Laravel Multi-Tenant Project Enhancement*.

Last update: 18 December 2026, after step 3.3.

## Phase 1: Foundation and security

| | Step | Spec |
|---|---|---|
| ✅ | Audit of the existing project | 1 |
| ✅ | One database per cafe, checked for leaks between cafes; signup, Super Admin and cafe domains separated | 2 |
| ✅ | Configurable roles and permissions on every admin route | 11 |
| ✅ | Order numbers, double submits and double payments made safe; rate limits; friendly page when the database is down | 5, 12 |
| ✅ | Live updates by polling (works on cPanel) | 12 |
| ✅ | Sidebar, light/dark theme and font sizes of the admin panel | 12 |
| ⬜ | 1.1 Laravel / PHP upgrade (postponed) | 12 |
| ⬜ | 1.8 Automatic tests and deployment to staging (postponed) | – |

## Phase 2: Menu and tables

| | Step | Spec |
|---|---|---|
| ✅ | Items, categories, sizes, add-on groups, images, veg / non-veg / egg, availability hours, import and export | 4 |
| ✅ | Tables: floor plan, status, capacity, secure QR codes, print and download, orders per table | 8 |
| ⬜ | GST on the bill (needs a decision: do menu prices include GST?) | 6 |

## Phase 3: Ordering

| | Step | Spec |
|---|---|---|
| ✅ | 3.1 The server works out every price, discount and total | 5, 6 |
| ✅ | 3.2 Status flow, permissions per step, history, stock returned on cancel | 5 |
| ✅ | 3.3 Customer changes or cancels within 60 seconds; only the own order can be opened | 5, 13.6, 13.7 |
| ⬜ | 3.4 Cash counter: live orders, one bill per table, payment, changes by staff after 60 seconds | 5, 6 |
| ⬜ | 3.5 Kitchen display: kitchen and bar apart, history, notifications | 7 |

## Phase 4: Inventory and suppliers

| | Step | Spec |
|---|---|---|
| 🟡 | Recipe stock is deducted and returned with the order, every movement is recorded; a screen for it is missing | 9.3 |
| ⬜ | Purchases, wastage, adjustments, low-stock alerts, stock history screen, recipes for add-ons | 9.3 |
| ⬜ | Suppliers, invoices, partial payments, outstanding balances | 10 |

## Phase 5: Staff and reports

| | Step | Spec |
|---|---|---|
| ⬜ | Staff profiles, attendance, leave, holidays | 3 |
| ⬜ | Salary, overtime, extra duty | 3 |
| ⬜ | Live income dashboard, daily and weekly reports | 9.1, 9.2 |

## Decisions needed

1. Is the price of a size the full price, or an amount on top of the item's price?
2. Do menu prices include GST?
3. Which items get the happy hour discount? Today it is only a banner.
4. Payment keys: should online payment need the cafe's own PayU key? Today a cafe without one uses the key in `.env`.
5. May an existing cafe change its subdomain? Printed QR codes would stop working.

## Known gaps

- A phone number without a PIN can be claimed by anyone, who then sees that number's orders. A real OTP by SMS or WhatsApp is needed.
- PayU salts are stored unencrypted and are also written to the log and to `payment_attempts`.
- POS orders paid by UPI are saved with payment "Pending" (3.4).
- The coupon field of Express POS does nothing (3.4).
- A cafe's own domain is not supported yet.
