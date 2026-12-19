# Development checklist

What is done and what is left, step by step. A step is ticked only when its tests pass.
"Spec" is the section of the requirements document *Cafe Management Software – Existing Laravel Multi-Tenant Project Enhancement*.

Last update: 19 December 2026, after Phase 5.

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
| 🟡 | 1.8 Automatic tests and deployment of `master` to staging: ready and tried on a local copy; the secrets on GitHub and the first run are open ([DEPLOY.md](DEPLOY.md)) | – |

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
| ✅ | 3.4 Cash counter: one bill per table (paid together, one payment per order), printable table bill, staff change items with `orders.edit` (also after 60 seconds, not after payment), Express POS coupon, cash counted per shift by payment time | 5, 6 |
| ✅ | 3.5 Kitchen and bar: each line made by its station (kitchen or bar), each station marks its lines done, the order is Ready when all are done, station screens, order history of the day, new-order alerts | 7 |

Phase 3 is complete.

## Phase 4: Inventory and suppliers

| | Step | Spec |
|---|---|---|
| ✅ | 4.1 Stock: opening, received, used by orders, wastage, physical count; every change is recorded and the history adds up to the stock on hand; low-stock notice on the stock page and the dashboard | 9.3 |
| ✅ | 4.2 Suppliers, purchase bills (put their items into stock), part payments, outstanding balances; a wrong payment can be removed and a wrong bill cancelled | 10 |
| ✅ | 4.3 Recipes for add-ons (an item's own add-ons and shared groups) | 9.3 |
| ✅ | Activity log: who changed what, old and new value, tabs and filters; also staff, roles, settings, offers, expenses, stock and logins | 12 |

Phase 4 is complete.

## Phase 5: Staff and reports

| | Step | Spec |
|---|---|---|
| ✅ | Staff profiles, with or without a login; salary visible only with `payroll.manage` | 3.1 |
| ✅ | Daily attendance with check-in and check-out, late, half day, night shifts; monthly report and CSV | 3.2 |
| ✅ | Leave types, requests, approval, yearly balance; holidays and weekly offs | 3.6 |
| ✅ | Salary per month (÷ 30), day or hour; overtime, extra duty, bonus, deduction, advance; approval, part payments, salary slip | 3.3, 3.4, 3.5 |
| ✅ | "My Work": own attendance, leaves and salary slips for staff with a login | 3 |
| ✅ | Live income of today on the dashboard | 9.1 |
| ✅ | Day-wise and week-wise reports with date filters and CSV | 9.2 |
| ✅ | Super Admin switches the new menus per cafe; a menu that is off cannot be opened by its address either | 11 |

### Rules used for salary

- One day of a monthly salary is the salary ÷ 30, in every month. Weekly offs and holidays are paid for monthly staff, and not for daily and hourly staff.
- Overtime is what goes beyond the normal hours, from 30 minutes on, at 1 × the normal hourly pay. Both can be changed under Salary → Rules, and a person can have an own rate.
- Coming late is shown, nothing is deducted for it.
- Working on a day off is shown. For monthly staff it is paid by entering an extra duty.
- Casual leave 12 and sick leave 6 days a year, paid; unpaid leave without a limit. All can be changed.
- A month can be approved once every working day is marked. Approval closes the attendance of that month.

## Security and Super Admin control

| | Step | Spec |
|---|---|---|
| ✅ | PayU: each cafe uses its own key and salt; a cafe without them has no online payment | 12 |
| ✅ | PayU: a payment counts only when it is signed for this cafe, was started here and has the right amount | 12 |
| ✅ | PayU: the salt is encrypted in the database and never shown, logged or saved with a payment | 12 |
| ✅ | PayU: a refund goes through the account that was paid, also for older orders paid into the `.env` account | 12 |
| ✅ | Every main menu has a switch per cafe on the Super Admin's tenant page, also Tables & QR Codes, My Work and System Settings; a menu that is off cannot be opened by its address either | 11 |

### Good to know

- `php artisan tenants:migrate` encrypts the saved salts with `APP_KEY`. Keep that key safe: if it changes, every cafe must enter its salt again.
- PayU in test mode marks orders as paid without any money. Use it only for trying out.
- `PAYU_KEY` and `PAYU_SALT` in `.env` are only used to refund older orders.
- With POS on, the shift pages and the bill print stay open even when Shift History or Orders is off: the POS needs them.
- A new sidebar menu needs an entry in `Tenant::MENUS` and `menu:...` on its routes. A test fails if one is missing.

## Decisions needed

1. Is the price of a size the full price, or an amount on top of the item's price?
2. Do menu prices include GST?
3. Which items get the happy hour discount? Today it is only a banner.
4. May an existing cafe change its subdomain? Printed QR codes would stop working.

## Known gaps

- A phone number without a PIN can be claimed by anyone, who then sees that number's orders. A real OTP by SMS or WhatsApp is needed.
- Log files from before the PayU change still hold the old salt, and the log was not cleaned. Create a new salt in the PayU dashboard and delete those files on the server.
- Orders are not refused when an ingredient runs out: its stock goes below zero and shows in red. Only the item's own stock stops an order.
- A supplier paid in cash does not change the cash of the open shift.
- A purchase bill does not change the ingredient's cost per unit.
- Low stock shows on the screen only; no WhatsApp or email.
- A paid order cannot be changed by staff. Cancel it and make a new one (a refund or extra payment for the difference is not built yet).
- A table bill is paid with one method. Split payments (part cash, part UPI) are not built yet.
- Kitchen notes are per order, not per item.
- Station screens do not limit what a logged-in user may do beyond `kds.view` / `kds.update`.
- Salary payments are not added to Expenses, and paying one in cash does not change the cash of the open shift.
- A new salary amount counts for every month that is not approved yet; there is no salary history by date.
- Staff cannot check in by themselves; attendance is marked by a manager.
- Tax is shown as 0 in the reports until GST is built.
- A cafe's own domain is not supported yet.
