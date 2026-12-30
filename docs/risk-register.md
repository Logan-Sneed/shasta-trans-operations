# Risk register

Written in 2026 for the demonstration in this repository. This is not the 2024 to 2025 project document.

## Operating experience
| Operating risk | Observed effect | Lesson for the workflow |
|---|---|---|
| Choosing used trucks primarily by mileage, brand and price | Repairs, delays, downtime and towing | Check service availability before assigning equipment. Consider repair costs when comparing truck purchases. |
| Load-board pricing | Thin margins | Review the rate against estimated cost before booking. |

## Demonstrated process (illustrative ratings, 1 low to 5 high)
Ratings below guide which checks to implement first.

| ID | Risk | Likelihood | Impact | Control | Owner | What remains |
|---|---|---|---|---|---|---|
| K1 | Driver runs with a lapsed document | 3 | 5 | R02 to R05, W01, daily check | Compliance | Only as good as the dates entered |
| K2 | Unfit truck is dispatched | 3 | 5 | R06 to R09 | Fleet | No defect reports or maintenance schedule |
| K3 | Hours limit exceeded | 3 | 5 | R10, R11 | Dispatch | No ELD feed; delivered trips do not add hours |
| K4 | Breakdown delays loads | 4 | 4 | R06, W03 | Fleet | No preventive maintenance control |
| K5 | Load accepted below margin | 4 | 3 | W02 | Operations Manager | Cost per mile is not calculated |
| K6 | Exception is ignored | 3 | 4 | Owner, due date, escalation | Operations Manager | The daily check is run by hand |
| K7 | Records altered after the fact | 2 | 4 | Append-only triggers, hash chain | Operations Manager | Someone with the database file can rebuild it |
| K8 | Invoice not raised or not collected | 3 | 3 | Delivery notice, receivables report | Billing | No reminders or payment posting |


## Portal risks and acceptance

| Risk | Implemented control | Residual decision |
|---|---|---|
| A shipper guesses another reference | Read the account’s customer ID from the session. Apply it to list and detail queries. Return the same 404 for an unknown and a foreign shipment. | Verify customer identity and delegation independently before any use with real data. |
| An employee changes roles in a request | Require the authenticated role for state transitions. Owner checks still guard document renewals. | Separate sensitive reporting permissions and introduce account lifecycle reviews. |
| A session is reused on a shared device | Rotate on login, revoke on sign-out, block stale write tokens and enforce time limits. | Keep the terminal private and use separate browser profiles on loopback. |
