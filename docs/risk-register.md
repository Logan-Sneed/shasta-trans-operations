# Operational Risk Register and Mitigation

I assessed operational, regulatory and financial risks to identify controls that protect service delivery, compliance and profitability.

<a name="operating-risks"></a>
## Operational Risk Identification
| Operating risk | Business effect | Control in the workflow |
|---|---|---|
| Equipment is unavailable | A promised delivery date is at risk | Check service status before assigning a truck. |
| Freight Rate and Margin Risk | Thin margins | Review the rate against the minimum before booking. |
| A required record lapses | A driver or truck is not eligible | Check records at assignment and at dispatch. |

<a name="rated-risks-illustrative-ratings-1-low-to-5-high"></a>
## Risk Analysis and Mitigation (illustrative 1–5 ratings)
Ratings guide which checks to implement first.

| ID | Risk | Likelihood | Impact | Control | Owner | Residual Risk |
|---|---|---|---|---|---|---|
| K1 | Driver runs with a lapsed document | 3 | 5 | R02 to R05, W01, daily check | Compliance | Accuracy depends on validated document dates. |
| K2 | Unfit truck is dispatched | 3 | 5 | R06 to R09 | Fleet | No defect reports or maintenance schedule |
| K3 | Hours limit exceeded | 3 | 5 | R10, R11 | Dispatch | No ELD feed; delivered trips do not add hours |
| K4 | Breakdown delays loads | 4 | 4 | R06, W03 | Fleet | No preventive maintenance control |
| K5 | Load accepted below margin | 4 | 3 | W02 | Operations Manager | Cost per mile is not calculated |
| K6 | Exception is ignored | 3 | 4 | Owner, due date, escalation | Operations Manager | The daily check is run by hand |
| K7 | Records altered after the fact | 2 | 4 | Append-only triggers, hash chain | Operations Manager | Privileged database access can compromise audit integrity. |
| K8 | Invoice not raised or not collected | 3 | 3 | Delivery notice, receivables report | Billing | No reminders or payment posting |


## Portal risks and controls

| Risk | Implemented control | Residual decision |
|---|---|---|
| A shipper guesses another reference | Read the account’s customer ID from the session. Apply it to list and detail queries. Return the same 404 for an unknown and a foreign shipment. | Verify customer identity and delegation independently before any use with real data. |
| An employee changes roles in a request | Require the authenticated role for state transitions. Owner checks still guard document renewals. | Separate sensitive reporting permissions and introduce account lifecycle reviews. |
| A session is reused on a shared device | Replace the session on login, end it on sign-out, require the session’s nonce on writes and expire it after an hour. | Replace shared sample accounts with named accounts before production access. |
