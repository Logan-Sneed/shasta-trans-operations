# Exhibit gallery

[Case study](../README.md) · [Skills](../docs/skill-coverage.md) · [Offline viewer](../index.html)

Every operations and customer screen uses invented records with a planning date of June 8, 2030. A band under each capture says so and names the state. Twelve case-study exhibits come first; some hold two or three related captures. The appendix holds supporting screens.

## Case-study exhibits

### 01 · Workflow and customer milestones (D01)

Quote to invoice. The compliance gate can stop a load before equipment is released.

[![Workflow and customer milestones](D01-workflow.svg)](D01-workflow.svg)

### 02 · Exception ownership (D04)

Who fixes what. A missed deadline escalates on the next daily check. A note alone never lifts a hard stop.

[![Exception ownership](D04-exceptions.svg)](D04-exceptions.svg)

### 03 · Assignment refused (S04)

The main example. LD-0010 stays booked while R03 (medical certificate) and R07 (annual inspection) refuse the pairing. Test data.

[![Assignment refused](S04-blocked-assignment.png)](S04-blocked-assignment.png)

### 04 · Renewal register (S06)

Compliance owns the driver record and Fleet owns the truck inspection. Captured before either renewal. Test data.

[![Renewal register](S06-compliance-controls.png)](S06-compliance-controls.png)

### 05 · Assignment accepted (S09)

Recheck passes. After both renewals, Maya Ortiz and Tractor 103 are assigned to LD-0010. Test data.

[![Assignment accepted](S09-cleared.png)](S09-cleared.png)

### 05 · Invoice issued (S10)

After the recheck and delivery. Billing issues INV-0010 for $5,200 after proof of delivery. Test data.

[![Invoice issued](S10-invoiced.png)](S10-invoiced.png)

### 06 · Proof of delivery and invoice (P04)

A fictional customer, Harbor Lane Furnishings, compares proof of delivery with the invoice on LD-0005.

[![Proof of delivery and invoice](P04-proof-and-invoice.png)](P04-proof-and-invoice.png)

### 07 · Audit trail (S07)

Accountability. Read upward from the June 8 entries: two refusals by Dispatch, two renewals, release, delivery, invoice. Renewal dates print without the year. Test data.

[![Audit trail](S07-audit-trail.png)](S07-audit-trail.png)

### 08 · Dashboard, opening state (S01)

State A, the opening queue: 85.7% on time (6 of 7) and $21,050 delivered revenue. Test data, not a business result.

[![Dashboard, opening state](S01-dashboard.png)](S01-dashboard.png)

### 08 · Dispatch Dashboard on a phone (M01)

State A on a phone, captured at the same moment as S01. Four booked loads need a driver and truck. Test data.

<a href="M01-dashboard.png"><img src="M01-dashboard.png" width="338" alt="Dispatch Dashboard on a phone"></a>

### 08 · Dashboard after the exercise (S13)

State B, after LD-0010 is invoiced: 87.5% on time (7 of 8) and $26,250. The change comes from the exercise. Test data.

[![Dashboard after the exercise](S13-dashboard-after.png)](S13-dashboard-after.png)

### 09 · Shared freight model (D03)

12 business tables. One invoice at most per load.

[![Shared freight model](D03-erd.svg)](D03-erd.svg)

### 10 · Portal authorization and signed events (D02)

A one-computer prototype, not a deployment. Events go to a receiver on the same machine.

[![Portal authorization and signed events](D02-architecture.svg)](D02-architecture.svg)

### 11 · Operations walkthrough (V02)

A screen recording of the internal operations portal, 2:29: LD-0016 is quoted, booked, refused, corrected, assigned, dispatched, delivered and invoiced. Captions explain each rule. 2026 demonstration with test data, planning date 2030-06-08.

[Open the recording](V02-operations-walkthrough.mp4)

### 12 · Test evidence (Q01)

55 tests, rendered from [docs/test-results.txt](../docs/test-results.txt) by `tools/test_run_image.js`. The 23 requirements are mapped in [traceability](../docs/traceability.md).

[![Test evidence](Q01-test-run.png)](Q01-test-run.png)

## Appendix

### Supporting operations, customer and phone screens

### A01 · One check still fails (S11)

After the driver renewal, R07 alone still blocks LD-0010. Test data.

[![One check still fails](S11-recheck.png)](S11-recheck.png)

### A02 · Dispatch queue (S03)

Two requests need prices and LD-0013 has a quote ready to book. Test data.

[![Dispatch queue](S03-dispatch.png)](S03-dispatch.png)

### A03 · Exception queue (S05)

LD-0010 findings with the owner, deadline and corrective action for each. Test data.

[![Exception queue](S05-exceptions.png)](S05-exceptions.png)

### A04 · Quote intake (S02)

Check driving time, capacity and suggested rate before submitting a request. Test data.

[![Quote intake](S02-quote-intake.png)](S02-quote-intake.png)

### A05 · Proof of delivery (S12)

Proof of delivery for LD-0010, confirmed June 15. Test data.

[![Proof of delivery](S12-delivered.png)](S12-delivered.png)

### A06 · Webhook deliveries and signature checks (S08)

Delivery attempts and signature results from the local receiver. Test data.

[![Webhook deliveries and signature checks](S08-integration-events.png)](S08-integration-events.png)

### A07 · Shipment Tracking (P03)

Harbor’s four shipments share a register. Select LD-0008 to check its route, scheduled dates and progress through dispatch.

[![Shipment Tracking](P03-shipment-register.png)](P03-shipment-register.png)

### A08 · Invoice Management (P08)

Billing filters for delivered shipments. The invoice action becomes available once Dispatch records proof of delivery.

[![Invoice Management](P08-billing-queue.png)](P08-billing-queue.png)

### A09 · Fleet renewal controls (P07)

Fleet can update inspection records. Driver renewals remain with Compliance.

[![Fleet renewal controls](P07-fleet-register.png)](P07-fleet-register.png)

### A10 · Mobile dispatch (M02)

State B on a phone. Three loads are booked and search isolates LD-0012. Test data.

<a href="M02-dispatch.png"><img src="M02-dispatch.png" width="338" alt="Mobile dispatch"></a>

### A11 · Mobile exceptions (M03)

State B. A payload hard stop on LD-0015 with its owner and corrective action. Test data.

<a href="M03-exception.png"><img src="M03-exception.png" width="338" alt="Mobile exceptions"></a>

### A12 · Shipment Tracking on a phone (P06)

Select a load to move from the shipment list to its timeline. The customer can refresh the status without signing in again.

<a href="P06-phone-tracking.png"><img src="P06-phone-tracking.png" width="338" alt="Shipment Tracking on a phone"></a>

### A13 · Customer Portal sign-in (P01)

The shipper signs in to track shipments for one company. The server checks account ownership on each request.

[![Customer Portal sign-in](P01-customer-login.png)](P01-customer-login.png)

### A14 · Employee Portal sign-in (P02)

The server uses the employee’s account to check permissions for each dispatch, renewal and billing action.

[![Employee Portal sign-in](P02-employee-login.png)](P02-employee-login.png)

### A15 · Customer sign-in on a phone (P09)

The mobile Login menu leads to the customer sign-in form with empty username and password fields.

<a href="P09-phone-login.png"><img src="P09-phone-login.png" width="338" alt="Customer sign-in on a phone"></a>

### A16 · Employee sign-in on a phone (P10)

Employees sign in from the same site navigation. The server checks their access before opening the operations dashboard.

<a href="P10-phone-employee.png"><img src="P10-phone-employee.png" width="338" alt="Employee sign-in on a phone"></a>

## Demonstration website

Made for this portfolio in 2026. It is not the original WordPress site. The quote form sends nothing.

### A17 · Homepage and freight lanes (W01)

Demonstration homepage with the service choices and sign-in menu.

[![Homepage and freight lanes](W01-home.png)](W01-home.png)

### A18 · Service comparison (W02)

Compare an enclosed dry van, a dedicated full truckload and freight sharing a trailer.

[![Service comparison](W02-services.png)](W02-services.png)

### A19 · Company and contact (W06)

The company page describes the lanes and links to shipment tracking.

[![Company and contact](W06-about-contact.png)](W06-about-contact.png)

### A20 · Quote review (W03)

A shipper reviews four pallets weighing 3,200 pounds from St. Louis to Denver. The page builds a summary in the browser.

[![Quote review](W03-quote-review.png)](W03-quote-review.png)

### A21 · Mobile homepage (W04)

The complete phone page includes the logo, lane, service cards, quote action and sitemap.

<a href="W04-phone-home.png"><img src="W04-phone-home.png" width="338" alt="Mobile homepage"></a>

### A22 · Mobile services (W05)

The cards stack vertically so visitors can read each description and open the corresponding service.

<a href="W05-phone-services.png"><img src="W05-phone-services.png" width="338" alt="Mobile services"></a>

### A23 · Company and contact on a phone (W07)

The phone layout keeps the route, shipment tracking and quote options together beneath the company story.

<a href="W07-phone-contact.png"><img src="W07-phone-contact.png" width="338" alt="Company and contact on a phone"></a>

### A24 · Quote review on a phone (W08)

Check the lane, four pallets and 3,200 pounds in a single review before sharing the request.

<a href="W08-phone-quote.png"><img src="W08-phone-quote.png" width="338" alt="Quote review on a phone"></a>

### A25 · Login on a phone (W09)

The expanded Login menu separates customer tracking from employee work.

<a href="W09-login-menu.png"><img src="W09-login-menu.png" width="338" alt="Login on a phone"></a>

### A26 · Public website walkthrough (V01)

A screen recording, 1:53: the quote form and its field validation, employee intake, the customer portal and role-based access. Captions explain each step. 2026 demonstration with test data.

[Open the recording](V01-website-walkthrough.mp4)

## Preserved company screens

From the original company website. The capture date is not recorded.

### A27 · Preserved website navigation (O01)

A header strip preserved from the original company website. It is not a full page.

[![Preserved website navigation](O01-original-site.png)](O01-original-site.png)

### A28 · Original mobile navigation (O02)

The expanded menu puts services and the quote action on a small screen.

<a href="O02-mobile-menu.png"><img src="O02-mobile-menu.png" width="338" alt="Original mobile navigation"></a>

### A29 · Original quote fields (O03)

Pickup and delivery postal codes sit above contact and pallet fields. This form is empty.

[![Original quote fields](O03-quote-fields.png)](O03-quote-fields.png)
