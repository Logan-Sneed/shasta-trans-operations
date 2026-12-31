# System Architecture and Workflow Design

The system centralizes freight booking, dispatch, regulatory compliance, billing and customer tracking. A relational SQL database connects these business processes.

![Workflow](../gallery/D01-workflow.svg)

![Architecture](../gallery/D02-architecture.svg)

![Entity relationships](../gallery/D03-erd.svg)

![Exception ownership and escalation](../gallery/D04-exceptions.svg)

The application uses a PHP-based WordPress plugin, a WordPress theme, MySQL or MariaDB, and JavaScript. The database schema defines record relationships. SQL joins and aggregations generate operational reports.

- [Database schema](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-schema.php)
- [SQL reporting code](../wordpress/plugins/shasta-freight/includes/class-shasta-freight-reports.php)

See also [API and webhooks](api.md) and [data model and SQL](data-model.md).

<a name="how-a-renewal-reaches-dispatch"></a>
## Compliance Workflow and Exception Resolution

Compliance personnel update driver documentation. Fleet personnel update equipment records. The register returns document IDs so each authorized request can update the correct record. Each renewal records the previous and new dates in the audit trail within a single database transaction.

The load remains booked until Dispatch revalidates driver and vehicle eligibility. Each role has its own handoff.

<a name="shipment-dates"></a>
## Scheduling and Date Logic

- **Booking:** Each shipment retains its own schedule. The planning date is set in the application.
- **Dispatch:** The pickup date uses the later of the planning date and planned pickup date.
- **Delivery:** The delivery date uses the later of the planning date and pickup date plus the estimated driving days, minus one. Pickup counts as day one.
- **Billing:** The invoice date uses the later of the planning date and recorded delivery date. Payment is due 30 days after issue. Proof of delivery and billing follow shipment events.
- **Reporting:** Aging uses the planning date. Completed-trip reports include all delivered records, including future-dated test events.

Workflow actions advance shipment status without waiting for travel time. The audit trail records decisions in insertion order. Calendar dates alone cannot establish the sequence of decisions across different shipments.

<a name="status-filters"></a>
## Shipment Status and Workflow Controls

- **Pricing:** Requests enter Pricing and leave it after booking.
- **Booked:** Displays bookings without a driver and vehicle assignment.
- **Assigned:** Dispatch has selected an eligible driver and vehicle.
- **Loads in Motion:** The dashboard counts assigned and dispatched loads.
- **Outstanding Assignments:** Opens the Booked view and clears prior search filters.
- **Gate Refusal:** Preserves the shipment's current status when a compliance check fails.

The [SQL report](data-model.md) lists each state independently.

<a name="what-customers-and-staff-see-for-a-shipment"></a>
## Customer and Staff Portals

Customers can view shipment schedules after booking. Dispatch records proof of delivery. Billing then creates the shipment's single invoice.

Both portals use the same shipment records. Customer requests apply ownership restrictions and return only authorized columns. No separate tracking database or webhook is needed to synchronize customer and staff views.

The [session contract and permissions](portals.md) define access for both portals.

<a name="request-safety"></a>
## Application Security

Write requests require an authorized user role, a valid WordPress REST nonce and a JSON body under 16 KB. Requests from foreign origins are refused. The portals send a content security policy and render data as text. See the [account contract](portals.md).

<a name="known-limitations"></a>
## Operational Scope and Deployment Requirements

### Security and Audit Controls

- The included accounts are shared, with passwords displayed on the sign-in pages. Review [access controls](portals.md) before deployment.
- Append-only audit triggers require the database TRIGGER privilege. The settings screen indicates whether these triggers are available.
- Refusals for unauthorized roles, skipped workflow steps or invalid inputs are not recorded in the audit trail.
- The hash chain detects edits. It does not detect removal of the newest entries or a rewrite by someone with file access.

### Compliance and Dispatch

- Record renewals update expiry dates. Document verification occurs outside the application.
- Missing records and new drivers or vehicles require separate onboarding.
- Delivered trips do not add to a driver's on-duty hours. The hours check does not include other scheduled loads.
- Cancellation leaves associated exceptions open. Warnings stay open until resolved.
- An exception can be closed with a note while a document remains expired. Dispatch still rechecks the source record before assignment.

### Billing

- Payment posting is not included. Invoices remain open until handled through a separate payment process.
