# Skills and implementation evidence

[Overview](../README.md) · [Website walkthrough](../gallery/V01-website-walkthrough.mp4) · [Operations walkthrough](../gallery/V02-operations-walkthrough.mp4)

| Skill | Decision or check | Evidence |
|---|---|---|
| Operations technology implementation | Define the release decision and the roles responsible, then follow one shipment through Dispatch, Billing and customer review. | [Dispatch Dashboard](../gallery/S01-dashboard.png) · [Invoice Management](../gallery/P08-billing-queue.png) · [Shipment Tracking](../gallery/P04-proof-and-invoice.png) |
| Business analysis | Separate a commercial booking from the decision to release equipment. | [Operating decision](case-study.md#the-operating-decision) · [Dispatch queue](../gallery/S03-dispatch.png) |
| Regulatory requirements analysis | Translate document coverage into explicit rules with a test and known simplifications. | [R03 and R07](control-matrix.md) · [Refusal](../gallery/S04-blocked-assignment.png) |
| Risk identification and mitigation | Identify inspection lapses, double bookings and thin rates. Give each risk an owner and a response. | [Risk register](risk-register.md) · [Corrective actions](../gallery/S05-exceptions.png) |
| Process mapping | Decide where booking ends, where the dispatch check repeats and when Billing can act. | [State diagram](../gallery/D01-workflow.svg) |
| Requirements engineering | Give each requirement a stable ID, implementation location and test name. | [23 requirements](traceability.md) |
| Acceptance criteria | Require two stops, a single remaining stop after one correction, then acceptance of the original pairing. | [Expected and observed results](verification.md) · [Recheck](../gallery/S11-recheck.png) |
| Technical documentation | Explain role-bound sessions, the shipment JSON contract, document renewals and error codes. | [API examples](api.md) · [Technical notes](technical.md) |
| Relational modeling and ERDs | Trace a shipment to its driver, truck, document dates, event history and one possible invoice. | [Entity relationships](../gallery/D03-erd.svg) · [Data model](data-model.md) |
| SQL and SQLite | Join operational records, aggregate revenue, enforce invoice uniqueness and preserve renewals in a transaction. | [Reporting SQL](data-model.md) · [Transaction design](technical.md#how-a-renewal-reaches-dispatch) |
| Python and workflow automation | Reuse the dispatch checks at assignment and release. Route exceptions and escalate overdue items during the daily check. | [Exception flow](../gallery/D04-exceptions.svg) · [REQ-07 to REQ-09](traceability.md) |
| JavaScript and UI/UX | Estimate driving days while the user edits the quote. Keep the attempted pair available for correction. | [Quote screen](../gallery/S02-quote-intake.png) · [Recheck](../gallery/S11-recheck.png) |
| HTML/CSS and responsive design | Keep route, due date and assignment controls together as the table becomes a phone card. | [Desktop](../gallery/S03-dispatch.png) · [Mobile](../gallery/M02-dispatch.png) |
| Dashboards | Reconcile status totals and turn the assignment count into a filtered work queue. | [Opening state](../gallery/S01-dashboard.png) · [After the exercise](../gallery/S13-dashboard-after.png) · [Phone queue](../gallery/M01-dashboard.png) |
| REST APIs and JSON | Send structured requests and return individual refusal codes that the interface can explain. | [HTTP 422 example](api.md) · [Architecture](../gallery/D02-architecture.svg) |
| HMAC and integration testing | Sign the outbound body, check it at a loopback receiver and exercise invalid signatures and retries. | [Integration events](../gallery/S08-integration-events.png) · [REQ-11](traceability.md) |
| Test evidence | Show the recorded test run. | [Test run](../gallery/Q01-test-run.png) |
| QA | Run 55 tests across eligibility, lifecycle, session isolation and public routes. Validate sign-in and billing in separate browser contexts. | [Test record](test-results.txt) · [Verification steps](verification.md) |
| Implementation leadership | Define scope, assign correction ownership, specify the gate and choose the evidence required to accept a retry. | [Case study](case-study.md) · [Renewal register](../gallery/S06-compliance-controls.png) · [Audit trail](../gallery/S07-audit-trail.png) |
| Access control | Authenticate separately, bind employee permissions to a session and reject write requests with forged roles or CSRF tokens. | [Account contract](portals.md) · [REQ-18 to REQ-22](traceability.md) |
| Customer tracking | Display pickup and delivery windows, proof and billing from the same records Dispatch updates. | [Shipment register](../gallery/P03-shipment-register.png) · [Invoice detail](../gallery/P04-proof-and-invoice.png) |
| Browser acceptance | Open nine public pages at seven widths. Check both menus, driver and vehicle renewal ownership, invoice visibility and phone tracking. | [Desktop](../gallery/W01-home.png) · [Phone](../gallery/W04-phone-home.png) · [Browser record](browser-results.txt) · [Acceptance tests](verification.md) |
