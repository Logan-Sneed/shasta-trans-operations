# Shasta Trans | Logistics Technology & Compliance Workflow Implementation

**Logan Sneed, PMP | Technology Implementation & Operations Lead**

[Watch both workflows](#watch-the-two-workflows) · [Exhibits](gallery/README.md) · [Skills and evidence](docs/skill-coverage.md) · [Run locally](#run-the-local-portals)

I ran dispatch, driver onboarding, equipment and compliance records for a small interstate fleet. A good rate meant little if the driver or truck became ineligible halfway through a trip. I turned that risk into a rule for the software. **Check the driver and truck when Dispatch assigns them and again at pickup.**

I defined the responsibilities for Dispatch, Compliance, Fleet and Billing and directed the implementation of a local freight application. A dispatcher can see which record failed, who owns the correction and whether the load is still eligible. The application records each refusal and routes the work to the right team.

## Watch the two workflows

| [Dispatch to invoice](gallery/V01-walkthrough.mp4) · 1:08 | [Quote review and tracking](gallery/V02-quote-walkthrough.mp4) · 0:25 |
|---|---|
| [![Play the assignment, delivery and billing walkthrough](gallery/S03-dispatch.png)](gallery/V01-walkthrough.mp4) | [![Play the website and Customer Portal walkthrough](gallery/W03-quote-review.png)](gallery/V02-quote-walkthrough.mp4) |
| Follow a blocked assignment through renewal, dispatch, delivery proof and invoicing. | Review a quote locally, then sign in to find proof and billing for an existing shipment. |

## Stack and skills in practice

| Customer Portal | Employee Portal |
|---|---|
| A shipper signs in to check a lane, pickup and delivery windows, shipment history, proof and invoice. | Staff sign in to quote, book, inspect, dispatch and bill. The server checks the account before each change. |
| [![The customer checks shipment progress](gallery/P03-shipment-register.png)](gallery/P03-shipment-register.png) | [![The employee reviews fleet and dispatch metrics](gallery/S01-dashboard.png)](gallery/S01-dashboard.png) |

**One shipment, two views.** For LD-0008, Dispatch enters delivery proof and Billing issues an invoice. The customer refreshes the register and sees both changes. A second account receives 404 for that reference. [Tracking and proof](gallery/P04-proof-and-invoice.png) · [Account and API checks](docs/portals.md)

![Full homepage with the freight lane, company mark and service choices](gallery/W01-home.png)

- **Access control and workflow automation.** The Python service checks a salted password hash, creates a session and applies role or customer ownership rules. The two views share the same load, proof and invoice. [Customer query](docs/data-model.md) · [Delivery test](docs/verification.md)

- **Workflow design and compliance.** I mapped the handoffs from Pricing to Billing and assigned each exception to a role. A document renewal changes the record. Dispatch must still retry assignment and recheck the pair at pickup. [Decision exercise](docs/case-study.md#repeat-the-check) · [Exception map](gallery/D04-exceptions.svg)
- **Python and SQLite.** The service checks eligibility and writes the load, audit entry and outbound event in one transaction. The [ERD](gallery/D03-erd.svg) shows how 12 tables support [SQL reporting](docs/data-model.md).
- **JavaScript, HTML and CSS.** Employees filter the dispatch board on a [phone](gallery/M02-dispatch.png). The [Python REST API](docs/api.md) returns JSON to both portals. The browser builds the tracking view without an external library.
- **Integration and QA.** A loopback receiver checks HMAC-SHA256 signatures on local events. The sender rejects external destinations. The [test suite](docs/test-results.txt) checks failed signatures, retries, rejected assignments and invoicing. [Skills and evidence](docs/skill-coverage.md)

| Implementation scope | Where to verify it |
|---|---|
| 13 blocking controls and three warning rules | [Control matrix](docs/control-matrix.md) · [Risk register](docs/risk-register.md) |
| 23 traceable requirements and 55 passing tests | [Requirements and acceptance tests](docs/traceability.md) · [Results](docs/test-results.txt) |
| 12 relational tables and SQL reports | [Entity relationships](gallery/D03-erd.svg) · [Model and queries](docs/data-model.md) |
| Quote, booking, compliance checks, dispatch, delivery and invoice | [Workflow](gallery/D01-workflow.svg) · [Recorded run](gallery/V01-walkthrough.mp4) |
| Role-specific corrections, escalation and audit history | [Exception ownership](gallery/D04-exceptions.svg) · [Event history](gallery/S07-audit-trail.png) |
| REST API and signed local webhook events | [Architecture](docs/technical.md) · [API examples](docs/api.md) · [Delivery log](gallery/S08-integration-events.png) |

## One load, two owners

On June 8, the medical certificate is three days overdue and the truck inspection is ten days overdue. Dispatch tries to assign the pair to a trip due June 16.

Portland-bound **LD-0010** is booked at $5,200. Dispatch selects Maya Ortiz and Tractor 103. The system keeps the booking, rejects the pairing and gives Compliance and Fleet separate work to do.

![Two findings stop the assignment on LD-0010](gallery/S04-blocked-assignment.png)

| Decision | What the application checks | Evidence |
|---|---|---|
| Can the driver take the trip? | The medical certificate must cover the delivery date. Compliance records the replacement. | [Document register](gallery/S06-compliance-controls.png) |
| Can the truck go now? | The inspection still fails after the driver record changes. Fleet records a separate renewal. | [One remaining refusal](gallery/S11-recheck.png) |
| Can Dispatch release the same pair? | Assignment checks the corrected records. Dispatch checks them again before release. | [Assignment accepted](gallery/S09-cleared.png) |
| Can Billing invoice? | Dispatch enters proof of delivery and Billing raises the invoice. | [Delivery](gallery/S12-delivered.png) · [Invoice](gallery/S10-invoiced.png) |

![Quote, booking, gate, assignment, dispatch, proof of delivery and invoicing](gallery/D01-workflow.svg)

### Why the first correction is insufficient

Compliance records the new medical expiry. The next attempt returns **R07 alone**. This tells Dispatch exactly what remains for Fleet to correct.

![Compliance and Fleet renewal controls](gallery/S06-compliance-controls.png)

| Fleet still needs to act | Both replacement dates now cover the trip |
|---|---|
| [![R07 keeps the truck on hold](gallery/S11-recheck.png)](gallery/S11-recheck.png) | [![The original pairing passes](gallery/S09-cleared.png)](gallery/S09-cleared.png) |

Dispatch releases the same pair on June 12. Four simulated driving days put delivery on June 15. Billing receives the proof reference and issues **INV-0010** for the agreed $5,200.

### What a reviewer can verify

The audit history shows what changed and in what order. The integration log shows which events reached the local receiver and passed signature verification.

| [Audit history](gallery/S07-audit-trail.png) | [Webhook delivery and signature checks](gallery/S08-integration-events.png) |
|---|---|
| [![Audit events from refusal through invoicing](gallery/S07-audit-trail.png)](gallery/S07-audit-trail.png) | [![Verified local deliveries](gallery/S08-integration-events.png)](gallery/S08-integration-events.png) |

[Case study and dispatch exercise](docs/case-study.md) · [Workflow, architecture and ERD](docs/technical.md) · [Skills matrix](docs/skill-coverage.md) · [Verification guide](docs/verification.md)

## Try the decision

The [offline gallery](gallery/README.md) has 42 exhibits. **Portals** follows a shipper and an employee. **Follow one load** follows LD-0010 through the two refusals and invoicing.

Open [the guided viewer](index.html) after extracting the ZIP. Select **Follow one load** to step through the two refusals, corrections and invoice. **Reset** returns to exhibit 01. The viewer uses recorded screens. Start the local server below to try the controls.

### Run the local portals

Extract the ZIP. From the folder containing run.py, use Python 3.12 or later. The application needs only the standard library.

~~~sh
python run.py --as-of 2030-06-08
~~~

Open the address printed in the terminal. On the website, open **Login**. The terminal prints new test passwords each time you start the server. Use the lowercase usernames below. Sign out between accounts or use separate browser profiles.

| What to inspect | Where to sign in | Username |
|---|---|---|
| Load LD-0008 in transit and invoiced freight | Customer Portal | harbor |
| Booked Portland load LD-0010 | Customer Portal | cedar |
| Dashboard, exception ownership, audit and integrations | Employee Portal | manager |
| Quote through delivery | Employee Portal | dispatch |
| Driver medical certificate and truck inspection | Employee Portal | compliance for drivers, fleet for trucks |
| Invoice after delivery | Employee Portal | billing |

**Try the handoff.** Open LD-0008 as harbor. Sign in as dispatch in another browser profile. Open Dispatch and deliver LD-0008 with proof POD-820. Select **Refresh status** in the customer view. Sign out of the employee account, sign in as billing and invoice the delivered load. Refresh the customer page again to see INV-0008. To test account separation, sign in as cedar and look for the same reference.

Restart without a database path to restore the initial queue for the [LD-0010 decision exercise](docs/case-study.md#repeat-the-check). Run `python -m unittest -v` for the complete suite. File previews show the screens. Both portals require the running loopback server.

## Freight services and shipper contact

**In business since 2020** · Dedicated lanes, Midwest to the West Coast.

The **Login** menu separates shipment tracking from staff work. [Customer sign-in](gallery/P01-customer-login.png) · [Employee sign-in](gallery/P02-employee-login.png) · [Mobile menu](gallery/W09-login-menu.png)

A shipper chooses a service, enters the lane and checks the shipment details. The form builds a summary in the browser. Dispatch starts a [separate quote](gallery/S02-quote-intake.png) because it also needs mileage, dates and available equipment.

| W02 Freight services | W06 Company background and inquiries |
|---|---|
| ![Freight services](gallery/W02-services.png) | ![Company background and inquiries](gallery/W06-about-contact.png) |

| Shipment details and local review | Phone layout |
|---|---|
| ![Postal codes, contact, four pallets and the reviewed weight](gallery/W03-quote-review.png) | <img src="gallery/W04-phone-home.png" alt="Phone layout from the hero to the footer" width="180"> |

[Full mobile contact page](gallery/W07-phone-contact.png) · [Mobile quote review](gallery/W08-phone-quote.png) · [Open the website](website/index.html) · [Original navigation](gallery/O01-original-site.png)

**Evidence note.** I founded Shasta Trans in 2020 and managed dispatch, onboarding, equipment and compliance. The logo and three preserved website views come from the business. For this portfolio, I later directed the website reconstruction and the development of both local portals. The shipment, customer and billing examples are fictional.
