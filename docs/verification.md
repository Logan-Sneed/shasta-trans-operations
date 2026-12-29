# Verify the release

[Decision exercise](case-study.md#repeat-the-check) · [Requirements](traceability.md) · [Full suite](test-results.txt)

## Presentation and privacy

The customer and employee headings identify the task and portal. The README [methodology](../README.md#methodology) explains how the freight records protect privacy. The test suite verifies the approved wording alongside the loopback and session controls. Recordings use reserved contacts, temporary sign-ins and a fixed planning date so reviewers can repeat the expiry checks.

## Acceptance evidence

| Check | Input | Expected and observed |
|---|---|---|
| Both records expired | Assign Maya Ortiz and Tractor 103 on LD-0010 | Booked, HTTP 422, R03 and R07 |
| Wrong owner, expired date, malformed date or repeat | Attempt invalid renewals | HTTP 403 for a wrong role and 422 for invalid dates or duplicate renewal |
| Only driver corrected | Assign the same pair | Booked, HTTP 422, R07 only |
| Fleet also corrected | Repeat assignment with the same IDs | Assigned, followed by a successful dispatch |
| Delivery and billing | Enter proof, deliver, sign in as Billing and invoice | INV-0010 appears and the event history passes its integrity check |

The API test uses a fresh database. S03 adds one quote request. The mobile screens follow the invoice, so they show one fewer booked load. The recording follows the new LD-0016 through the same controls.

## Dashboard reconciliation

The browser check compares the actual load table with dashboard bars and dispatch filters on a fresh database. Pricing combines requests and quotes. Booked and Assigned are mutually exclusive. Loads in motion sums assigned and dispatched rows.

| Checkpoint | Pricing | Booked | Assigned | Dispatched | Delivered | Invoiced | Total |
|---|---:|---:|---:|---:|---:|---:|---:|
| Fresh sample | 2 | 4 | 1 | 1 | 1 | 6 | 15 |
| LD-0012 assigned | 2 | 3 | 2 | 1 | 1 | 6 | 15 |
| LD-0012 invoiced | 2 | 3 | 1 | 1 | 1 | 7 | 15 |

The assignment queue opens the Booked filter. The mobile queue shows three booked loads and one assigned after billing, plus the additional quote request in Pricing. Search narrows the visible rows within each group. Filter totals represent the whole group.

## Repeatable checks

From the root with Python 3.12 or later, run `python -m unittest -v`. The suite builds temporary SQLite databases. It tests service rules, reports, HTTP requests to loopback and the static site's file and contact rules.

The optional capture scripts use Node, Playwright and installed Chrome. Set `PYTHON` to your Python executable. Run these commands on a working copy because they replace exhibits.

```sh
python tools/diagrams.py
node tools/screenshots.js
node tools/website_capture.js
node tools/record.js
node tools/record.js --site
node tools/portal_checks.js --capture
```

The operations script signs in under the responsible employee before each renewal or state change. It checks the mobile layouts and invoice path. The archived navigation, phone menu and original quote fields remain separate from the rebuilt pages.

Start at the [freight homepage](http://127.0.0.1:8000). Use **Login** and the short-lived accounts printed in the terminal. Sign out between employees. Open a private browser window to track the same shipment as a customer. [API and security boundaries](portals.md).


## Browser and recording checks

To repeat the account handoff and navigation checks without updating the exhibits, start at the repository root and run the following command with Playwright and Chrome. The tool launches a separate temporary server, reads its startup credentials in memory and discards the process after the run.

~~~sh
node tools/portal_checks.js
~~~

| Browser action | Result |
|---|---|
| Sign into Harbor and use the manager account in a different context | Harbor sees four confirmed loads. An employee records proof on LD-0008 and invoices it. Refresh shows the new reference and INV-0008 in the customer panel. |
| Sign out and retry tracking | Anonymous access returns 401. The Cedar user gets 404 for the Harbor reference and cannot find it in the register. |
| Open Login and Services at 1440, 1024, 981, 980, 768, 390, 320 CSS pixels | Nine public pages at seven widths, 137 link and asset targets including anchors. Both menus opened without horizontal overflow. |
| Inspect both authenticated pages | Seven employee and seven shipment widths at 1360, 980, 820, 414, 390, 375 and 320 pixels. Mobile login link and both mobile sign-in forms exercised. Fleet sees truck renewals and no driver renewal control. |
| Review intake and release | Quote review stays local. The browser workflow stopped a pairing, required both owner corrections, then assigned, dispatched, delivered and invoiced. Three employee phone views retained their headers. |
| Review V01 and V02 | 19 employee-to-customer checkpoints and seven website-to-customer checkpoints. Chrome decoded both MP4s to their ends. |

For fresh captures, run the commands above including `node tools/portal_checks.js --capture`. Use separate review copies when editing the fixtures. The interactive URLs depend on the local process. The offline exhibit viewer opens packaged media without starting Python.

## Test record

All 55 tests passed in one serial run, including the blocked assignment case. The baseline contains 45 cases. Seven new HTTP cases exercise authentication, authorization, expiry, ownership and customer visibility. Three additional static cases check navigation contracts, local entry points and responsive markup. Browser checks run separately. The [full record](test-results.txt) contains all test names. The [browser log](browser-results.txt) records the observed checks.

The original role tests now sign in as the named owners. A separate case refuses the former role header. The existing ten-second client timeout, service assertions and status expectations remain. Each test gets a copy of the same freshly seeded, closed SQLite file. New databases use write-ahead logging for shared reads and writes. The public pages keep their connection block. Only login pages may contact the same origin.
