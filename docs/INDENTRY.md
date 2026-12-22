# Indentry guide

Indenting platform for traders of machinery, spares and chemicals. This page follows one deal from enquiry to commission.

## The flow

1. **Parties**: buyers, principals (suppliers) and sales persons. Master data holds units, currencies, ports and terms.
2. **Catalogue**: item templates, items and price lists per principal.
3. **Leads and activities**: enquiries from buyers, follow-ups and a calendar.
4. **Quotations**: priced lines, a PDF, and approvals where a rule asks for one. Inspections are recorded before an order where needed.
5. **Orders**: proforma invoice, purchase order to the principal, order and letter of credit.
6. **Shipments**: planned, booked, shipped, arrived, delivered, with the shipping documents checked off.
7. **Commission**: rules give the commission of each shipped line; it accrues on shipping.
8. **Billing**: commission invoices to the principal, money receipts, vouchers for the sales person's share, and ledgers per principal and sales person.
9. **Reports**: sales, commission statement and commission receivable (aged), each with a CSV download.

After delivery, each unit keeps its serial number, installation and warranty; chemicals are traced by batch and expiry date; spares supplied later are recorded against the unit (the After shipment panel on the shipment page).

## Roles

`admin` and `manager` see everything; `accounts` sees billing and reports; `sales` works leads to orders and sees the sales report; `viewer` reads. A superadmin bypasses checks. Permissions are declared in `api/config/permissions.php` and applied with `permissions:sync`.

## Company details

Company name, logo, bank accounts and document headers come from settings. Nothing is fixed in the code.

## Sample data

`make demo` adds sample parties, catalogue, leads, quotations, an order and a delivered shipment with its commission, serial number, batch and spare. `make demo-reset` wipes the development database and rebuilds it (local only). All names are dummy.

## Money

Amounts are kept per currency and never converted in reports. Commission uses decimal arithmetic; a line's commission is a percentage of its value after discount, and the most specific rule (principal, then category) wins.

See DECISIONS.md for the rules behind each step, DEPLOY.md to go live and SECURITY.md for the review.
