# Stopping the wrong load before dispatch: a freight operations control system

**Logan Sneed** · Data and systems implementation · PMP

Original WordPress website and portals built October 2024 to March 2025 · Demonstration shown here built in 2026

I knew the operating problem from running the fleet. I ran the project and built the original Shasta Trans website and its employee and customer portals on WordPress from October 2024 to March 2025. ChatGPT helped me implement them, including the database, API and webhooks. I wrote the requirements, risk register and acceptance criteria myself; I no longer have copies of those documents. Apart from three preserved screenshots, what you see here is a later demonstration that I directed in 2026, built with AI assistance. Neither the code nor the documents in it are the originals.

**What I did**

- **Original website (2024 to 2025):** I ran the project and built the site and its employee and customer portals on WordPress. ChatGPT helped me implement them, including the database, API and webhooks. I wrote the requirements, risk register and acceptance criteria myself. I no longer have copies of those documents.
- **Demonstration (2026):** I directed it. I set the scope around one dispatch decision, made the design choices behind it (such as checking the records again at dispatch) and drew the operating risks from running the fleet. Its website, portals, database, API, webhooks, requirements, risk register and acceptance criteria were made in 2026 for this demonstration, with AI assistance. They are not the original documents.
- **Artwork:** I created the logo, truck artwork and other artwork.

| At a glance | |
|---|---|
| **Problem** | A driver or truck can be eligible when a load is booked and ineligible before it is delivered. |
| **What the demonstration does** | A company website and employee and customer portals, with a quote-to-invoice workflow that refuses an ineligible driver and truck. |
| **Demonstration stack** | Python standard library HTTP server, SQLite and SQL, plain HTML, CSS and JavaScript, REST/JSON API, HMAC-signed webhooks |
| **Data and rules** | [12-table model](docs/data-model.md) with keys and constraints. [13 hard stops and 3 warnings](docs/control-matrix.md). Role-based access for five employee roles and separate customer accounts. An audit trail the application cannot edit or delete. |
| **How it was verified** | [55 automated tests pass](docs/test-results.txt). [23 requirements traced](docs/traceability.md) to code and tests. [Browser checks](docs/browser-results.txt) cover layouts and the handoffs. |
| **Limits** | It runs on one computer with test records. It is not deployed, and no business result was measured. |

I founded Shasta Trans in 2020 and managed dispatch, driver onboarding, equipment and compliance for a small interstate fleet. That work set the rules behind the system's main decision: can this driver and this truck cover this load through its due date? A booked load is not released until the driver and truck pass those checks.

![The system refuses to assign a booked Portland load because the driver’s medical certificate has expired and the truck inspection is overdue](gallery/S04-blocked-assignment.png)

| Background | What the portfolio shows | What this is not |
|---|---|---|
| Shasta Trans, a small interstate dry-freight business founded in 2020. The site navigation and quote form [preserved in the appendix](gallery/README.md#preserved-company-screens) come from the original company website. | A 2026 demonstration of the website and employee and customer portals. Every load, driver, truck and customer shown is test data. The captures, recordings and case-study pages were prepared in 2026. | The original code or documents, a deployed system or a measured business result. |

[Video 1: quote to customer portal (1:53)](gallery/V01-website-walkthrough.mp4) · [Video 2: operations (2:29)](gallery/V02-operations-walkthrough.mp4) · [12 case-study exhibits](gallery/README.md) · [Skills and evidence](docs/skill-coverage.md) · [Run it locally](#run-the-local-portals)

## 1. The operating problem

A truck can be eligible on the day a load is booked and overdue for inspection by pickup. A driver's medical certificate can cover today and lapse before the freight arrives. The dispatcher needs an answer for the whole trip, and needs to know who fixes each gap.

The application checks the driver and truck through the due date at assignment, then checks them again at dispatch. A failed check keeps the booking, names the owner of each correction and records the refusal.

## 2. Roles and handoffs

| Role | Decides | Cannot do |
|---|---|---|
| Dispatch | Price, book, assign, dispatch, enter proof of delivery | Waive a hard stop |
| Compliance | Renew driver records | Renew truck records |
| Fleet | Renew truck records | Renew driver records |
| Operations Manager | Resolve or accept warnings, receive escalations | Lift a block with a note |
| Billing | Invoice a delivered load | Invoice without proof of delivery |

![Workflow from quote to invoice, with the compliance gate](gallery/D01-workflow.svg)

![Exception ownership, escalation and corrective action](gallery/D04-exceptions.svg)

## 3. Blocking controls and warnings

13 hard stops cover driver status and documents, truck status and documents, hours, schedule, double booking and payload. Three warnings cover documents near expiry, thin rates and late delivery. A hard stop cannot be waived. A warning lets work continue and stays open until someone resolves or accepts it. The [control matrix](docs/control-matrix.md) lists each rule, its owner, how it is simplified and its test.

![Compliance and Fleet renewal controls beside the rule list](gallery/S06-compliance-controls.png)

### Risks behind the controls

| Risk | Control | What the control does not cover |
|---|---|---|
| Truck repairs and towing delay a promised delivery. This came from choosing used trucks mainly by mileage, brand and price. | A hard stop blocks a truck marked out of service. A warning flags late delivery. | No preventive maintenance control |
| A driver runs with a lapsed document | Hard stops check licence, medical certificate and records through the due date, at assignment and again at dispatch | Only as good as the dates entered |
| A load-board rate leaves a thin margin | A warning flags a rate under $2.00 a mile for review | Cost per mile is not calculated |

The first and third come from operating experience. The [risk register](docs/risk-register.md) rates each risk for illustration and names its owner.

## 4. Example: how the system stops an unsafe load

A dispatcher tried to assign a booked load to a driver whose medical certificate had expired and a truck whose annual inspection was overdue, so the system refused the assignment and kept the load booked. The Compliance role recorded the driver’s new certificate date, and the Fleet role recorded the truck’s new inspection date. When the dispatcher tried again, the system accepted the same driver and truck, and the load was later delivered and invoiced.

The table lists what had to happen for this example to pass, using test data. The automated test `test_renewals_by_two_roles_then_recheck` covers the first three criteria. The invoice and history criteria rest on the captures.

| Acceptance criterion | Result | Evidence |
|---|---|---|
| The pairing is refused with both reasons, and the booking is kept | Met: R03 and R07 | [Refusal](gallery/S04-blocked-assignment.png) |
| One fix is not enough | Met: R07 still blocks | [Retry](gallery/S11-recheck.png) |
| The same driver and truck pass after both fixes | Met: assigned | [Assignment](gallery/S09-cleared.png) |
| An invoice follows proof of delivery | Met: INV-0010 issued | [Invoice](gallery/S10-invoiced.png) |
| The history keeps the refusals and renewals | Met | [Audit trail](gallery/S07-audit-trail.png) |

On the June 8, 2030 planning date, Dispatch tries to put Maya Ortiz and Tractor 103 on LD-0010, a $5,200 Portland load due June 16. The medical certificate is three days overdue and the truck inspection is ten days overdue. The system keeps the booking and refuses the pairing with R03 and R07.

Compliance records the new medical expiry. The retry returns [R07 alone](gallery/S11-recheck.png), so Dispatch knows exactly what Fleet still owes. Fleet records the inspection. The same pair then passes.

| Recheck passes | Delivered, then invoiced |
|---|---|
| [![The original pairing is assigned to LD-0010](gallery/S09-cleared.png)](gallery/S09-cleared.png) | [![Billing issues INV-0010](gallery/S10-invoiced.png)](gallery/S10-invoiced.png) |

Dispatch releases the load on June 12. Four simulated driving days put delivery on June 15.

## 5. Proof and invoice

Dispatch enters a proof-of-delivery reference. Billing then issues one invoice for the agreed rate. The customer reads both from the same records, and a request from another company returns 404. The screen below shows a different, earlier test load, LD-0005, because LD-0010 belongs to another test customer.

![A test customer compares delivery proof with the invoice](gallery/P04-proof-and-invoice.png)

The audit history shows both refusals and both renewals before the release. The sample data also carries a June 5 refusal of the same pair, recorded under the Operations Manager when the test history was seeded. Renewal entries print dates without the year.

![Audit events from refusal through invoicing](gallery/S07-audit-trail.png)

### What the dashboard shows, before and after

Two captures, two states of the same test data. The difference is the LD-0010 exercise, not a business improvement.

| Measure | A: opening queue | B: after LD-0010 is invoiced |
|---|---:|---:|
| On-time delivery | 85.7% (6 of 7) | 87.5% (7 of 8) |
| Delivered revenue | $21,050 | $26,250 |
| Open exceptions | 12 (5 hard stops) | 10 (3 hard stops) |

| [State A](gallery/S01-dashboard.png) · [State A on a phone](gallery/M01-dashboard.png) | [State B](gallery/S13-dashboard-after.png) |
|---|---|
| [![Dashboard in the opening state](gallery/S01-dashboard.png)](gallery/S01-dashboard.png) | [![Dashboard after the exercise](gallery/S13-dashboard-after.png)](gallery/S13-dashboard-after.png) |

## 6. Data model and integration

A 12-table SQLite model joins shipments, proof and invoices by load ID. Python commits the status change, audit entry and outbound event together. Both portals use a [REST/JSON API](docs/api.md). A receiver on the same computer verifies each webhook with HMAC-SHA256.

![Entity relationships](gallery/D03-erd.svg)

![Portal access and event delivery on one computer](gallery/D02-architecture.svg)

## 7. Verification and limits

- [23 requirements](docs/traceability.md) map to code and acceptance tests. [55 tests pass](docs/test-results.txt).
- [Browser checks](docs/browser-results.txt) follow the handoff between employee and customer accounts on desktop and phone widths.
- It runs on one computer. It is not built to be put on a network.
- Expiry dates stand in for the underlying paperwork, and hours-of-service rules are simplified. The [technical notes](docs/technical.md#known-limitations) list the rest.
- The regulatory references give context. The rules are a training simplification, not a compliance tool.

## Methodology

I built the original Shasta Trans website and its employee and customer portals on WordPress from October 2024 to March 2025. ChatGPT helped me implement them, including the database, API and webhooks. The website and portals in this repository are a 2026 demonstration that I directed, written in HTML, CSS, JavaScript and Python with a SQLite database. They are not the original code. Both portals and the webhook receiver run on one computer. Screens carry a planning date of June 8, 2030 so that expiry checks repeat exactly.

To protect client privacy, the portfolio uses test freight records rather than actual customer information.

## Try it yourself

[Open the guided viewer](index.html) after extracting the ZIP and choose **See the example load**, or follow the [dispatch exercise](docs/case-study.md#repeat-the-check). The [appendix](gallery/README.md#appendix) holds the website, phone and sign-in screens.

### Run the local portals

Use Python 3.12 or later. The application needs only the standard library. From the folder containing `run.py`:

~~~sh
python run.py --as-of 2030-06-08
~~~

Open the address printed in the terminal and choose **Login**. The terminal prints new test passwords each time the server starts. Use the lowercase usernames below. Sign out between accounts or use separate browser profiles.

| What to inspect | Where to sign in | Username |
|---|---|---|
| Load LD-0008 in transit and invoiced freight | Customer Portal | harbor |
| Booked Portland load LD-0010 | Customer Portal | cedar |
| Dashboard, exception ownership, audit and integrations | Employee Portal | manager |
| Quote through delivery | Employee Portal | dispatch |
| Driver medical certificate and truck inspection | Employee Portal | compliance for drivers, fleet for trucks |
| Invoice after delivery | Employee Portal | billing |

Restart the server to restore the opening queue. Run `python -m unittest -v` for the test suite.

[Rights and notices](ASSETS.md)
