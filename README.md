# Shasta Trans | Front-End Development & SQL Database Design

**Logan Sneed, PMP** · Technical Project Manager

**Technology:** PHP, WordPress, Elementor, JavaScript, HTML, CSS, SQL and MariaDB

I founded Shasta Trans during the COVID-19 pandemic to help address supply chain disruptions. I operated the company part-time while continuing my full-time work at Waypoint Consulting. During that time, I managed approximately three trucks and three drivers.

I paused the company in January 2022 for personal reasons. In late 2024, I began preparing to relaunch Shasta Trans. From October 2024 to March 2025, I redesigned and implemented the company’s website.

![Shasta Trans homepage with a truck in the mountains, lane summary and quote button](gallery/W01-home.png)

*Shasta Trans homepage and freight quote experience in the later website build.*

| When | My role and work |
|---|---|
| August 2020 to January 2022 | **Founder and Fleet Operator.** Managed freight dispatch, route scheduling, driver management, fleet operations and regulatory compliance. |
| October 2024 to March 2025 | **Website Implementation Lead and Front-End Developer.** Redesigned the brand and website. |

[Skills and evidence](docs/skill-coverage.md) · [Exhibits](gallery/README.md) · [Install](docs/setup.md)

## Operations Management and Regulatory Compliance

Shasta Trans built upon my existing experience in business operations and regulatory compliance at Waypoint Consulting. Managing a fleet strengthened my skills in operational planning, resource management, scheduling and regulatory compliance. It reinforced the importance of proactive risk management and staying ahead of competing priorities to maintain business continuity.

### Regulatory Compliance

From August 2020 to January 2022, I managed the state and federal regulatory requirements for the business. My responsibilities included compliance documentation, driver qualification, equipment compliance, driver dispatching and risk management. I established operational controls to verify driver and vehicle eligibility before assigning freight. The company passed its Federal Motor Carrier Safety Administration (FMCSA) New Entrant safety audit with no follow-up corrective actions.

## Front-End Development and Website Implementation

After leading the Monarch Development website implementation earlier in 2024, I wanted to develop my hands-on technical skills. For Shasta Trans, I took on the front-end development role. I used WordPress, Elementor and AI-assisted coding to translate my designs and business requirements into a functioning website.

- **Requirements Analysis:** I defined the website requirements using my industry experience.
- **Brand Design:** I created the original logo, applied the color palette and set the visual direction.
- **Front-End Development:** I wrote front-end code, customized the WordPress theme and Elementor pages, and configured the plugins.
- **Contractor Management:** I hired a back-end developer and coordinated the technical handoff.

## UX/UI Design, User Flows and Branding

I used my transportation industry experience to design user flows for shippers, dispatchers and fleet personnel. I translated their operational requirements into intuitive navigation, quote requests and workflows.

The quote experience collects the route, contact and pallet details needed to price a shipment.

![Services menu groups three freight services under one navigation item](gallery/W02-services-menu.png)

![Quote form collects route, contact and shipment details before pricing](gallery/W03-quote-form.png)

| Quote form at phone width | Brand mark |
|---|---|
| <img src="gallery/W04-quote-form-phone.png" alt="Quote fields stack in one column on a phone" width="300"> | <img src="gallery/B01-logo.png" alt="Shasta Trans logo with a truck and mountains" width="300"> |

## Dispatch Business Logic and Compliance

I previously managed dispatch through email and spreadsheets. I wanted to centralize those processes to improve operational efficiency. In a later stage of the project, I defined the business requirements and data model for a SQL-backed dispatch system. The system connects route planning, driver assignments, fleet management, compliance and invoicing.

### Dispatch and Route Planning

I defined the business logic to separate customer bookings from driver and equipment assignments. A customer can receive a date while eligibility is still being checked.

I designed business rules to enforce compliance at assignment and again at dispatch. A load cannot proceed if the driver or truck fails a required check. The second check catches records that changed after assignment.

![Workflow from quote to invoice with the compliance gate](gallery/D01-workflow.svg)

### Automated Compliance Rules and Exception Routing

I defined 13 mandatory compliance rules with no override. A failed requirement cannot be waived under schedule pressure. The system also flags expiring documents, low freight rates and late deliveries without automatically stopping work.

Driver compliance exceptions go to Compliance. Equipment exceptions go to Fleet. Each exception has an assigned owner. The load remains blocked until all mandatory checks pass. [Exception flow](gallery/D04-exceptions.svg)

![The dispatch screen refuses a Portland load for an expired medical certificate and an overdue truck inspection](gallery/S04-blocked-assignment.png)

| Acceptance criterion | Evidence |
|---|---|
| Both compliance failures block assignment without canceling the booking. | [Refusal](gallery/S04-blocked-assignment.png) |
| Assignment remains blocked after only one correction. | [Retry](gallery/S11-recheck.png) |
| The driver and vehicle become eligible after both corrections. | [Assignment](gallery/S09-cleared.png) |
| An invoice follows proof of delivery. | [Invoice](gallery/S10-invoiced.png) |
| The audit trail records blocked assignments and renewals. | [Audit trail](gallery/S07-audit-trail.png) |

The [control matrix](docs/control-matrix.md) names each rule's owner and test. The [risk register](docs/risk-register.md) rates the risks behind the rules.

### Role-Based Access Control (RBAC)

I defined role-based access requirements to protect operational and customer data. Compliance personnel maintain driver records. Fleet personnel maintain equipment records. Customers can access only their own shipments. Server-side authorization enforces these permissions.

![A customer compares delivery proof with the invoice](gallery/P04-proof-and-invoice.png)

## SQL Database Design and Data Modeling

I defined the data requirements and relationships for dispatch, fleet management, compliance and billing. The relational SQL database connects 13 tables to trace each shipment from request to payment. A unique invoice constraint prevents duplicate billing. HMAC-signed status messages support data integrity. The [data model](docs/data-model.md) explains each relationship.

![Entity relationships](gallery/D03-erd.svg)

The system screens use sample freight data to protect customer privacy.

## Results

- I completed the company website and brand implementation.
- The dispatch system enforces driver and vehicle eligibility, routes compliance exceptions to the responsible team, and maintains an audit trail.
- All 55 automated tests passed, covering dispatch, access control and website rules.
- Planned live site: `shastatrans.net` (not yet online).

[Architecture](gallery/D02-architecture.svg) · [Data model](docs/data-model.md) · [API](docs/api.md) · [Requirements traceability](docs/traceability.md) · [Verification](docs/verification.md) · [Rights and notices](ASSETS.md)

## From Shasta Trans to Technology Project Management

By March 2025, I had completed the website and discovered how much I enjoyed technology implementation. Ultimately, I chose not to relaunch Shasta Trans. When my Checkmate Roofing & Construction contract ended in June 2025, I chose not to extend it. I focused my career on technology project management and resumed my education to formalize my technical background. I completed my B.S. in Information Technology at Purdue Global in November 2026.
