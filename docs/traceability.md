# Requirements Traceability Matrix (RTM) and Acceptance Testing

The requirements traceability matrix links 23 business and technical requirements to implementation evidence and 55 passing automated checks. W identifies workflow tests, A identifies HTTP/API tests, and S identifies website tests. The code names are classes in the plugin, without the `Shasta_Freight_` prefix.

| ID | Requirement | Code | Tests |
|---|---|---|---|
| REQ-01 | Refuse invalid quote requests | Service::intake | W intake rejects bad requests |
| REQ-02 | Enforce workflow sequence, role permissions, proof of delivery and shipment date validation. | Service::act | W full lifecycle; steps cannot be skipped or repeated; delivery needs proof; roles are enforced |
| REQ-03 | Driver documents current | Rules | W expired medical certificate blocks; document expiring during the trip blocks; missing license blocks; missing driving record review blocks; missing pre-employment test record blocks |
| REQ-04 | Truck documents current | Rules | W expired inspection blocks; missing registration blocks; missing insurance blocks |
| REQ-05 | Driver and truck available | Rules | W inactive driver and out of service truck block; double booking blocks |
| REQ-06 | Trip is within hours, schedule and payload | Rules | W on duty limit blocks; impossible schedule and overweight block |
| REQ-07 | Recheck at dispatch; rule refusals preserve load status and leave evidence | Service::act | W records are rechecked at dispatch; blocked attempt is recorded but changes nothing |
| REQ-08 | Each exception has a responsible role; a block cannot be waived | Service::resolve_exception | W only the owner or a manager closes an exception; closing a block does not waive the gate; warnings are recorded without blocking and can be accepted |
| REQ-09 | Overdue exceptions escalate once | Service::sweep | W overdue exceptions escalate once |
| REQ-10 | Tamper-evident audit trail | Service::audit, Schema | W audit trail is append only; tampering breaks the hash chain |
| REQ-11 | Support notifications and signed webhooks with an internal receiver by default. | Webhooks | A api: webhooks reach the built-in receiver signed; api: receiver rejects a bad signature; failed delivery is retried then marked failed; webhook targets that are not https are refused |
| REQ-12 | Reconcile operational reports against database records. | Reports | W reports agree with the tables |
| REQ-13 | Intake to reporting through the API | REST_API | A api: intake to report; api: blocked assignment returns findings |
| REQ-14 | Enforce write-request security, intake limits, role-specific portal titles and customer-data privacy. | REST_API, Portals | A api: request guards; api: intake stops at the demonstration limit; portals: headings and no demonstration labels |
| REQ-15 | Operations screens show data that matches the tables | REST_API, portals | A api: compliance register matches the tables; api: exceptions carry the control and corrective action; api: seeded events are delivered and signature checked; api: dashboard revenue and miles reconcile |
| REQ-16 | The public website asks not to be indexed, sends nothing from the quote form and holds only reserved contact details | theme | S website: every page asks search engines to stay away; website: links and pictures inside the site all load; website: one header and footer, with the demonstration notice; website: the quote form cannot send anything; website: only reserved sample contact details |
| REQ-17 | Only Compliance and Fleet renew their own dated records. Both stops must clear before assignment. | Service::renew, REST_API | A api: renewals by two roles then recheck |
| REQ-18 | Require a session and reject portal mismatch or an injected role | Accounts, REST_API | A api: anonymous visitors are turned away; login: portals are separate, attempts are limited, passwords are hashed; login: demonstration accounts can be hidden from the sign-in page |
| REQ-19 | Retire old sessions on sign-out, rotation, idle and absolute expiry | Accounts, REST_API | A sessions rotate, end at sign-out and last an hour |
| REQ-20 | Refuse customer access to employee routes and other accounts | Accounts, REST_API | A customers only ever see their own shipments; customers cannot use staff endpoints or the site |
| REQ-21 | Expose delivery proof and invoicing through the shared record | Service::act, REST_API, tracking.js | A delivery proof and invoice reach the customer from the same record |
| REQ-22 | Enforce role, record owner and CSRF on writes | REST_API, Service, Accounts | A staff roles are limited |
| REQ-23 | Keep navigation, both logins and the responsive menu usable | theme, tools/portal_checks.js | S website: navigation and mobile layout rules; website: sign-in pages post a password into the right portal |

Full output: [test-results.txt](test-results.txt).

[Browser Acceptance Testing](browser-results.txt) cover routes, two simultaneous accounts, invoice propagation, logout and actual viewport sizes.
