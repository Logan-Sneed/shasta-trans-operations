# Exhibit gallery

[Case study](../README.md) · [Skills](../docs/skill-coverage.md) · [Offline viewer](../index.html)

Select an exhibit for the source file. Mobile layouts use emulated viewports. The preserved company views appear in their own final section.

## Operations and the shipper

### 01 · Employee operations dashboard (S01)

The manager can review revenue, on-time delivery, aging, the assignment queue and upcoming document renewals.

[![Employee operations dashboard](S01-dashboard.png)](S01-dashboard.png)

### 02 · Two checks before dispatch (V01)

Follow LD-0016 through pricing, two refusals, separate renewals, dispatch, proof and billing. The customer opens the same reference after invoice.

[Open the recording](V01-walkthrough.mp4)

### 03 · Customer shipment register (P03)

Harbor’s register shows four confirmed loads. LD-0008 is in transit. The pickup and delivery dates come from the dispatch schedule.

[![Customer shipment register](P03-shipment-register.png)](P03-shipment-register.png)

### 04 · Delivery proof and invoice (P04)

Select LD-0005 to inspect a delivered shipment. Proof comes from the load and the invoice is joined by load ID.

[![Delivery proof and invoice](P04-proof-and-invoice.png)](P04-proof-and-invoice.png)

### 05 · Quote intake (S02)

Check the planned driving time, capacity and suggested rate before submitting a request.

[![Quote intake](S02-quote-intake.png)](S02-quote-intake.png)

### 06 · Dispatch queue (S03)

Two requests need prices. LD-0013 has a quote and is ready to book. Booked and Assigned count separate states.

[![Dispatch queue](S03-dispatch.png)](S03-dispatch.png)

### 07 · Assignment refused (S04)

The Portland load remains booked. R03 flags the medical certificate and R07 flags the annual inspection.

[![Assignment refused](S04-blocked-assignment.png)](S04-blocked-assignment.png)

### 08 · Exception queue (S05)

Find LD-0010 and compare the deadlines and corrective actions for Compliance and Fleet.

[![Exception queue](S05-exceptions.png)](S05-exceptions.png)

### 09 · Renewal register (S06)

Compliance owns the driver record. Fleet owns the truck inspection. The manager can inspect both queues.

[![Renewal register](S06-compliance-controls.png)](S06-compliance-controls.png)

### 10 · Fleet renewal controls (P07)

Fleet can update inspection records. Driver renewals remain with Compliance.

[![Fleet renewal controls](P07-fleet-register.png)](P07-fleet-register.png)

### 11 · One check still fails (S11)

Dispatch retries the same pairing. The certificate clears R03 while the inspection still fails R07.

[![One check still fails](S11-recheck.png)](S11-recheck.png)

### 12 · Assignment accepted (S09)

After both corrections, Maya Ortiz and Tractor 103 appear on the same Portland load. Dispatch is now available.

[![Assignment accepted](S09-cleared.png)](S09-cleared.png)

### 13 · Proof of delivery (S12)

Dispatch enters proof and confirms delivery on June 15, four planning days from the June 12 pickup.

[![Proof of delivery](S12-delivered.png)](S12-delivered.png)

### 14 · Billing queue (P08)

The Delivered filter isolates a shipment awaiting its invoice. Billing issues the invoice after delivery proof is recorded.

[![Billing queue](P08-billing-queue.png)](P08-billing-queue.png)

### 15 · Invoice issued (S10)

Billing issues INV-0010 for $5,200 on June 15.

[![Invoice issued](S10-invoiced.png)](S10-invoiced.png)

### 16 · Audit trail (S07)

Read upward from the refusal. The audit trail shows both renewals, dispatch on June 12 and delivery and invoicing on June 15.

[![Audit trail](S07-audit-trail.png)](S07-audit-trail.png)

### 17 · Integration events (S08)

The outbox records delivery attempts. A local receiver verifies signatures before acknowledging events.

[![Integration events](S08-integration-events.png)](S08-integration-events.png)

## Design and controls

### 18 · Workflow and customer milestones (D01)

Dispatch books, assigns and releases a load. A separate customer session reads progress through billing.

[![Workflow and customer milestones](D01-workflow.svg)](D01-workflow.svg)

### 19 · Portal authorization and signed events (D02)

Trace the login, server session and distinct API paths. The mock receiver verifies an HMAC signature on loopback.

[![Portal authorization and signed events](D02-architecture.svg)](D02-architecture.svg)

### 20 · Shared freight model (D03)

The 12 business tables connect customers, loads and invoices. A shipment query uses the account owner and load reference together.

[![Shared freight model](D03-erd.svg)](D03-erd.svg)

### 21 · Exception ownership (D04)

A missed deadline triggers escalation on the next sweep. A note alone cannot make the pair eligible.

[![Exception ownership](D04-exceptions.svg)](D04-exceptions.svg)

## Operations on a phone

### 22 · Mobile dashboard (M01)

Three loads await assignment after invoicing. Tap Loads to assign in the running application to open those three bookings.

<a href="M01-dashboard.png"><img src="M01-dashboard.png" width="338" alt="Mobile dashboard"></a>

### 23 · Mobile dispatch (M02)

The Booked filter shows three loads. Search isolates LD-0012 and keeps the assignment controls in view.

<a href="M02-dispatch.png"><img src="M02-dispatch.png" width="338" alt="Mobile dispatch"></a>

### 24 · Mobile exceptions (M03)

Each card lists the owner, deadline and corrective action. A resolution note alone cannot release the load.

<a href="M03-exception.png"><img src="M03-exception.png" width="338" alt="Mobile exceptions"></a>

### 25 · Phone shipment timeline (P06)

Refresh the status and select a booked shipment. Completed steps stay distinct from pending steps.

<a href="P06-phone-tracking.png"><img src="P06-phone-tracking.png" width="338" alt="Phone shipment timeline"></a>

## Rebuilt website and local sign-in

### 26 · Homepage and freight lanes (W01)

The retained mountain hero leads to freight services, a local quote review and separate customer and employee entry points.

[![Homepage and freight lanes](W01-home.png)](W01-home.png)

### 27 · Service comparison (W02)

Compare an enclosed dry van, a dedicated full truckload and freight sharing a trailer.

[![Service comparison](W02-services.png)](W02-services.png)

### 28 · Company and contact (W06)

In business since 2020. Read the lane description and follow the customer link to shipment tracking.

[![Company and contact](W06-about-contact.png)](W06-about-contact.png)

### 29 · Quote review (W03)

A shipper reviews four pallets weighing 3,200 pounds from St. Louis to Denver. The page builds a summary in the browser.

[![Quote review](W03-quote-review.png)](W03-quote-review.png)

### 30 · Login on a phone (W09)

The expanded Login menu separates customer tracking from employee work.

<a href="W09-login-menu.png"><img src="W09-login-menu.png" width="338" alt="Login on a phone"></a>

### 31 · Customer sign-in (P01)

A customer signs in with a shipper account. The server checks both the credential and the selected portal.

[![Customer sign-in](P01-customer-login.png)](P01-customer-login.png)

### 32 · Employee sign-in (P02)

The operations account determines the available tools. Employees cannot select their own roles.

[![Employee sign-in](P02-employee-login.png)](P02-employee-login.png)

### 33 · Quote review and customer login (V02)

A shipper reviews a request locally. A separate account session opens the shipment register, proof and invoice.

[Open the recording](V02-quote-walkthrough.mp4)

### 34 · Mobile homepage (W04)

The complete phone page includes the logo, lane, service cards, quote action and sitemap.

<a href="W04-phone-home.png"><img src="W04-phone-home.png" width="338" alt="Mobile homepage"></a>

### 35 · Mobile services (W05)

The cards stack vertically so visitors can read each description and open the corresponding service.

<a href="W05-phone-services.png"><img src="W05-phone-services.png" width="338" alt="Mobile services"></a>

### 36 · Company and contact on a phone (W07)

The operating status, customer route and local review option fit below the freight history.

<a href="W07-phone-contact.png"><img src="W07-phone-contact.png" width="338" alt="Company and contact on a phone"></a>

### 37 · Quote review on a phone (W08)

The route, four pallets and 3,200 pounds appear in one local review.

<a href="W08-phone-quote.png"><img src="W08-phone-quote.png" width="338" alt="Quote review on a phone"></a>

### 38 · Customer sign-in on a phone (P09)

The Login menu opens the shipper form without exposing a password or a customer roster.

<a href="P09-phone-login.png"><img src="P09-phone-login.png" width="338" alt="Customer sign-in on a phone"></a>

### 39 · Employee sign-in on a phone (P10)

The employee path uses the same header and a separate account check.

<a href="P10-phone-employee.png"><img src="P10-phone-employee.png" width="338" alt="Employee sign-in on a phone"></a>

## Preserved company screens

### 40 · Preserved website navigation (O01)

The archived navigation identifies the original service choices. Compare it with the rebuilt public pages.

[![Preserved website navigation](O01-original-site.png)](O01-original-site.png)

### 41 · Original mobile navigation (O02)

The expanded menu puts services and the quote action on a small screen.

<a href="O02-mobile-menu.png"><img src="O02-mobile-menu.png" width="338" alt="Original mobile navigation"></a>

### 42 · Original quote fields (O03)

Pickup and delivery postal codes sit above contact and pallet fields. This form is empty.

[![Original quote fields](O03-quote-fields.png)](O03-quote-fields.png)

