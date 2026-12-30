# Workflow, architecture, data model and API

![Workflow](../gallery/D01-workflow.svg)

![Architecture](../gallery/D02-architecture.svg)

![Entity relationships](../gallery/D03-erd.svg)

![Exception ownership and escalation](../gallery/D04-exceptions.svg)

Python standard library (HTTP server and SQLite) with plain HTML, CSS and JavaScript. Schema:
[sql/schema.sql](../sql/schema.sql). Reports with joins and aggregations: [sql/reports.sql](../sql/reports.sql).

See also [API and webhooks](api.md) and [data model and SQL](data-model.md).

## How a renewal reaches Dispatch

The register returns document IDs. A role-specific request updates a dated record and appends its old and new dates to the audit trail in one SQLite transaction. The load stays booked. Dispatch retries assignment. The application checks the pair again before releasing the truck. Each role has its own handoff in the sample workflow.

## Shipment dates

A booking holds its own schedule. Dispatch uses the later of the scenario date and the planned pickup date. Delivery takes the later of the scenario day and pickup plus the estimated driving days less one. The pickup day counts as day one. Billing uses the later of the scenario day and recorded delivery, with payment due 30 days after issue. Proof of delivery and billing follow the shipment events. The aging report uses the base date. Reports of completed trips include all delivered rows in this exercise, including simulated future events.

The model compresses travel into button clicks. The audit sequence records decisions in insertion order, so comparing different loads by calendar date alone can give a misleading sequence.

## Status filters

A request enters Pricing and leaves it after booking. Booked includes only bookings without an assignment. Assigned means Dispatch has selected an eligible pair. The dashboard counts assigned and dispatched loads under Loads in motion. The dashboard link for outstanding assignments opens only Booked and clears a previous search. A gate refusal preserves the current state. The query in [the SQL report](data-model.md) lists each state independently.

## What customers and staff see for a shipment

A customer sees a schedule after booking. Dispatch records proof on delivery, then Billing creates the shipment’s single invoice. Customer refresh reads the same rows with an ownership predicate and a restricted column list. No webhook or second tracking database sits between what the customer sees and what staff see. The [session contract and permissions](portals.md) cover both portals.

## Local safety
Listens on 127.0.0.1 only, checks the Host header, requires JSON, limits body size, sends a
content security policy and renders data as text. It is not built to be put on a network.

## Known limitations
- Credentials and sessions last only for the local server process. [Access controls and deployment requirements](portals.md) describe the operational boundary.
- The screen records replacement dates for expired records. It assumes an owner checked the paperwork outside the app. Missing records and new drivers or trucks require a separate process.
- Delivered trips do not add to a driver's on-duty hours, and the hours check ignores other scheduled loads
- Refusals for a wrong role, a skipped step or bad input are not written to the audit trail
- Cancelling a load leaves its exceptions open, and a warning stays open until someone closes it
- The hash chain shows edits, but not removal of the newest entries or a rebuild by someone with the file
- A note can close an exception while a document is still expired. Dispatch rechecks the source table.
- Invoices have no payment posting, so every invoice stays open
- One host with multiple local accounts. Capacity and accessibility certification remain outside this exercise.
