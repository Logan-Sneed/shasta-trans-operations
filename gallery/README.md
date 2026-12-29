# Exhibit gallery

[Case study](../README.md) · [Skills](../docs/skill-coverage.md) · [Offline viewer](../index.html)

Select an exhibit for the source file. Mobile layouts use emulated viewports. The preserved company views appear in their own final section.

## Operations and the shipper

### 01 · Dispatch Dashboard (S01)

Review loads awaiting assignment, documents nearing expiry and invoices past due. The dashboard links each count to the team’s queue.

[![Dispatch Dashboard](S01-dashboard.png)](S01-dashboard.png)

### 02 · Dispatch to invoice (V01)

Follow LD-0016 from pricing to invoicing. Dispatch retries the same assignment after two teams renew separate documents. The customer can then verify the delivery and invoice.

[Open the recording](V01-walkthrough.mp4)

### 03 · Shipment Tracking (P03)

Harbor’s four shipments share a register. Select LD-0008 to check its route, scheduled dates and progress through dispatch.

[![Shipment Tracking](P03-shipment-register.png)](P03-shipment-register.png)

### 04 · Proof of delivery and invoice (P04)

The customer opens LD-0005 to match its delivery reference to the invoice, amount and due date.

[![Proof of delivery and invoice](P04-proof-and-invoice.png)](P04-proof-and-invoice.png)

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

### 14 · Invoice Management (P08)

Billing filters for delivered shipments. The invoice action becomes available once Dispatch records proof of delivery.

[![Invoice Management](P08-billing-queue.png)](P08-billing-queue.png)

### 15 · Invoice issued (S10)

Billing issues INV-0010 for $5,200 on June 15.

[![Invoice issued](S10-invoiced.png)](S10-invoiced.png)

### 16 · Audit trail (S07)

Read upward from the refusal. The audit trail shows both renewals, dispatch on June 12 and delivery and invoicing on June 15.

[![Audit trail](S07-audit-trail.png)](S07-audit-trail.png)

### 17 · Webhook deliveries and signature checks (S08)

Compare the event, delivery attempts and signature result. The loopback receiver verifies HMAC-SHA256 before it acknowledges a delivery.

[![Webhook deliveries and signature checks](S08-integration-events.png)](S08-integration-events.png)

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

### 22 · Dispatch Dashboard on a phone (M01)

Three booked loads need a driver and truck. Select Loads to assign to open the filtered queue.

<a href="M01-dashboard.png"><img src="M01-dashboard.png" width="338" alt="Dispatch Dashboard on a phone"></a>

### 23 · Mobile dispatch (M02)

The Booked filter shows three loads. Search isolates LD-0012 and keeps the assignment controls in view.

<a href="M02-dispatch.png"><img src="M02-dispatch.png" width="338" alt="Mobile dispatch"></a>

### 24 · Mobile exceptions (M03)

Each card lists the owner, deadline and corrective action. A resolution note alone cannot release the load.

<a href="M03-exception.png"><img src="M03-exception.png" width="338" alt="Mobile exceptions"></a>

### 25 · Shipment Tracking on a phone (P06)

Select a load to move from the shipment list to its timeline. The customer can refresh the status without signing in again.

<a href="P06-phone-tracking.png"><img src="P06-phone-tracking.png" width="338" alt="Shipment Tracking on a phone"></a>

## Freight services and portal access

### 26 · Homepage and freight lanes (W01)

Choose a freight service, review a quote or open the customer and employee sign-in menu from the homepage.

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

### 31 · Customer Portal sign-in (P01)

The shipper signs in to track shipments for one company. The server checks account ownership on each request.

[![Customer Portal sign-in](P01-customer-login.png)](P01-customer-login.png)

### 32 · Employee Portal sign-in (P02)

The server uses the employee’s account to check permissions for each dispatch, renewal and billing action.

[![Employee Portal sign-in](P02-employee-login.png)](P02-employee-login.png)

### 33 · Freight quote and customer tracking (V02)

Review a quote in the browser. Then sign in to the Customer Portal and check delivery proof and billing for an existing shipment.

[Open the recording](V02-quote-walkthrough.mp4)

### 34 · Mobile homepage (W04)

The complete phone page includes the logo, lane, service cards, quote action and sitemap.

<a href="W04-phone-home.png"><img src="W04-phone-home.png" width="338" alt="Mobile homepage"></a>

### 35 · Mobile services (W05)

The cards stack vertically so visitors can read each description and open the corresponding service.

<a href="W05-phone-services.png"><img src="W05-phone-services.png" width="338" alt="Mobile services"></a>

### 36 · Company and contact on a phone (W07)

The phone layout keeps the route, shipment tracking and quote options together beneath the company story.

<a href="W07-phone-contact.png"><img src="W07-phone-contact.png" width="338" alt="Company and contact on a phone"></a>

### 37 · Quote review on a phone (W08)

Check the lane, four pallets and 3,200 pounds in a single review before sharing the request.

<a href="W08-phone-quote.png"><img src="W08-phone-quote.png" width="338" alt="Quote review on a phone"></a>

### 38 · Customer Portal sign-in on a phone (P09)

The mobile Login menu leads to the customer sign-in form with empty username and password fields.

<a href="P09-phone-login.png"><img src="P09-phone-login.png" width="338" alt="Customer Portal sign-in on a phone"></a>

### 39 · Employee Portal sign-in on a phone (P10)

Employees sign in from the same site navigation. The server checks their access before opening the operations dashboard.

<a href="P10-phone-employee.png"><img src="P10-phone-employee.png" width="338" alt="Employee Portal sign-in on a phone"></a>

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

