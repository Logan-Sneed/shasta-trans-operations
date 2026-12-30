# Case study: how dispatch handles a load that cannot be assigned

[Overview](../README.md) · [Workflow](../gallery/D01-workflow.svg) · [Website recording](../gallery/V01-website-walkthrough.mp4) · [Operations recording](../gallery/V02-operations-walkthrough.mp4)

I knew the operating problem from running the fleet. I ran the project and built the original Shasta Trans website and its employee and customer portals on WordPress from October 2024 to March 2025. ChatGPT helped me implement them, including the database, API and webhooks. I wrote the requirements, risk register and acceptance criteria myself; I no longer have copies of those documents. Apart from three preserved screenshots, what you see here is a later demonstration that I directed in 2026, built with AI assistance. Neither the code nor the documents in it are the originals.

## The operating decision

I founded Shasta Trans in 2020. This exercise uses test records. I managed a fleet of about three trucks and three drivers on dry-freight lanes between St. Louis and the West Coast. A rate from a load board told me what the customer would pay. It took a separate review of the driver, truck and schedule to decide whether we could cover the trip. Repairs and towing had already shown me how quickly a truck choice could affect a promised delivery.

I set the scope around one decision a dispatcher has to defend. **Can this driver and truck cover this load through its due date?** A valid record today can lapse before the freight arrives. That distinction shaped the assignment and dispatch checks.

## Designing the handoffs

| User | Information needed | Acceptance criterion |
|---|---|---|
| Dispatch | Customer, lane, mileage, weight, pickup and due dates | Reject a reversed date range. Show estimated drive time and pricing before submission. |
| Compliance | Specific driver record and expiry | A truck renewal cannot clear a driver finding. Record the new dates and the acting role. |
| Fleet | Inspection for the selected unit | Keep assignment blocked until the inspection covers the trip. |
| Operations Manager | Exception owner, due date and resolution | Escalate overdue items once when the daily check runs. A closure note cannot override the underlying rule. |
| Billing | Delivered load, rate and proof reference | Require proof at delivery. Allow one invoice per load. |

### Why the records are checked again at dispatch

If a truck goes out of service between assignment and departure, an earlier pass is stale. I required a second check at dispatch so a stale assignment could not authorize release. The service reads current records, evaluates the pairing and commits its decision in a SQLite write transaction. A failed gate creates an exception with a reason and owner. The load stays booked.

![The driver now passes and only the inspection still fails](../gallery/S11-recheck.png)

A warning needs a different response. For example, a low rate prompts a margin review while the load can proceed. The [control matrix](control-matrix.md) distinguishes those decisions, and the [risk register](risk-register.md) shows what each check leaves unresolved.

## Repeat the check

The exercise starts on June 8, 2030. Dispatch releases LD-0010 on June 12. Its 2,050 miles require four planning days, so delivery and invoicing fall on June 15. The recording follows LD-0016, an 850-mile trip on June 8 and 9.

1. Start the [local application](../README.md#try-it-yourself). Sign in as **dispatch** through Employee Portal. In **Dispatch**, search for **LD-0010**. Choose **Maya Ortiz** and **Tractor 103**. Press **Assign**. Look for R03 and R07.
2. Sign out. Sign in as **compliance**, open Compliance and renew the expired medical certificate. Return as **dispatch**. Search for LD-0010, choose the same driver and truck and retry assignment. Only R07 should remain.
3. Sign in as **fleet**. Renew the annual inspection in Compliance. Return as **dispatch**, select the same pair and retry. Assignment must pass. Dispatch rechecks the records before release.
4. Deliver with proof **POD-0010**. Sign in as **billing** to issue the invoice. Use **manager** to inspect the audit history.

5. In a different browser profile, open the Customer Portal as **cedar**. Refresh LD-0010 at each handoff. The status comes from the employee load. Proof arrives on delivery and INV-0010 appears after Billing acts. **harbor** cannot read this load.

## Delivery choices

I treated the refusal as a separate decision from the booking. The application needed to hold the load, give each issue an owner and retain the reason for the refusal. A second requirement let Compliance and Fleet renew their records and let Dispatch retry the original pair. Billing could proceed only after a delivery reference was entered.

I used one regression scenario to make the handoff testable. Dispatch gets two findings, Compliance clears one and Fleet clears the other. Compliance and Fleet each have to complete their own fix before the assignment can pass. The browser walkthrough then checks the result at dispatch and follows it through invoicing.

The desktop board keeps the rate, due date and next action on the same row. On a phone the row becomes a labeled card, and search narrows the queue to one load. [Desktop view](../gallery/S03-dispatch.png) · [Phone view](../gallery/M02-dispatch.png)

## How the system fits together

The browser submits JSON to a local Python service. SQLite enforces relationships between loads, people, trucks and invoices. The same transaction that changes a load queues its event. A local receiver checks the signature so a tester can inspect the message without connecting a carrier or billing account.

![Application components, decision rules, database and local receiver](../gallery/D02-architecture.svg)

[Database model](data-model.md) · [API examples](api.md) · [Operating limits](technical.md#known-limitations) · [Verification](traceability.md)

## Demonstration website

The public pages shown here are part of the 2026 demonstration, not the original WordPress site and portals. The quote form assembles the route and weight in the browser and sends nothing. The [appendix](../gallery/README.md#appendix) holds the current and preserved screens.

## From quote request to shipment tracking

The freight form checks the route, pallet count and weight in the browser. The shipper can review those details locally. An employee confirms the remaining fields and creates a dispatch request separately.

Once the booking exists, the [tracking register](../gallery/P03-shipment-register.png) and [employee queue](../gallery/S03-dispatch.png) refer to the same load. The customer sees status and dates. The assigned employee can act on documents and exceptions. I used the [ownership tests](portals.md) to check that a change of reference could never substitute for account ownership.
