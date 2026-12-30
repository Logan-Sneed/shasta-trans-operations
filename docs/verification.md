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

The API test uses a fresh database. S03 adds one quote request. The mobile dispatch and exception screens (M02, M03) follow the invoice, so M02 shows one fewer booked load. The phone dashboard (M01) shows the opening state. The operations recording follows the new LD-0016 through the same controls. The website recording covers the quote form, employee intake, the customer portal and role access. Scene captions are in [the recording script](../tools/walkthrough_script.json).

## Dashboard reconciliation

The dashboard is captured twice from one run of `tools/screenshots.js`. State A is the fresh sample. State B follows the added quote request and the LD-0010 exercise. S01 and M01 are both state A.

| State | Requested + Quoted | Booked | Assigned | Dispatched | Delivered | Invoiced | Total | On time | Delivered revenue |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| A: opening queue | 2 | 4 | 1 | 1 | 1 | 6 | 15 | 85.7% (6 of 7) | $21,050 |
| B: after LD-0010 | 3 | 3 | 1 | 1 | 1 | 7 | 16 | 87.5% (7 of 8) | $26,250 |

The assignment queue opens the Booked filter. Search narrows the visible rows within each group. Filter totals represent the whole group.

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
node tools/layout_checks.js
node tools/hint_checks.js
node tools/visual_checks.js
node tools/label_exhibits.js
node tools/test_run_image.js
node tools/check_gallery.js
```

Recording also needs `ffmpeg` on the path. Set `CHANNEL=chromium` to use Playwright's Chromium instead of Chrome. Run `label_exhibits.js` once, after fresh captures, because it appends a band to each image.

The operations script signs in under the responsible employee before each renewal or state change. It checks the mobile layouts and invoice path. The archived navigation, phone menu and original quote fields remain separate from the current pages.

Start at the [freight homepage](http://127.0.0.1:8000). Use **Login** and the short-lived accounts printed in the terminal. Sign out between employees. Open a private browser window to track the same shipment as a customer. [API and security boundaries](portals.md).


## Browser and recording checks

To repeat the account handoff and navigation checks without updating the exhibits, start at the repository root and run the following command with Playwright and Chrome or Chromium. The tool launches a separate temporary server, reads its startup credentials in memory and discards the process after the run.

~~~sh
node tools/portal_checks.js
~~~

| Browser action | Result |
|---|---|
| Sign into Harbor and use the manager account in a different context | Harbor sees four confirmed loads. An employee records proof on LD-0008 and invoices it. Refresh shows the new reference and INV-0008 in the customer panel. |
| Sign out and retry tracking | Anonymous access returns 401. The Cedar user gets 404 for the Harbor reference and cannot find it in the register. |
| Open Login and Services at 1440, 1024, 981, 980, 768, 390, 320 CSS pixels | Nine public pages at seven widths, 137 link and asset targets including anchors. Both menus opened without horizontal overflow. |
| Inspect both authenticated pages | Seven employee and seven shipment widths at 1360, 980, 820, 414, 390, 375 and 320 pixels. Mobile login link and both mobile sign-in forms exercised. Fleet sees truck renewals and no driver renewal control. |
| Review intake and release | Quote review stays local. The browser workflow stopped a pairing, required both the Compliance and Fleet corrections, then assigned, dispatched, delivered and invoiced. Three employee phone views retained their headers. |
| Check the Next Action layout with `tools/layout_checks.js` | 21 widths from 320 to 1440 pixels, every status filter and a one-load search: 945 screen, width and filter combinations, 0 failures. The load table shows from a 1263-pixel window, which covers 1366 x 768 and 1920 x 1080 at 150% scaling with a scrollbar. No horizontal overflow or clipped labels, equal button sizes, one shared right edge, stable column widths and row heights. |
| Check input hints with `tools/hint_checks.js` | Every website page and every portal tab for each employee role, plus customer tracking: each width from 320 to 1460 pixels, then every 10 to 1920. No hint is cut off. |
| Compare with `tools/visual_checks.js` | Six approved images of Dispatch Management, full and filtered to one load, at 1360, 820 and 390 pixels. 6 of 6 match. Run `--update` only after reviewing a layout change. |
| Review V01 and V02 | 13 public website checkpoints and 17 operations checkpoints, each caption checked against what is on screen. `ffprobe` decoded all 520 and 680 frames. |
| Check documents and the offline viewer | 241 local links resolved. All 44 exhibits opened at 1360, 375 and 320 pixels. |

For fresh captures, run the commands above including `node tools/portal_checks.js --capture`. Use separate review copies when editing the fixtures. The interactive URLs depend on the local process. The offline exhibit viewer opens packaged media without starting Python.

## Test record

All 55 tests passed in one serial run, including the blocked assignment case. The baseline contains 45 cases. Seven new HTTP cases exercise authentication, authorization, expiry, ownership and customer visibility. Three additional static cases check navigation contracts, local entry points and responsive markup. Browser checks run separately. The [full record](test-results.txt) contains all test names. The [browser log](browser-results.txt) records the observed checks. The candidate run used Chromium 159 and Python 3.13.18.

The original role tests now sign in as the named roles. A separate case refuses the former role header. The existing ten-second client timeout, service assertions and status expectations remain. Each test gets a copy of the same freshly seeded, closed SQLite file. New databases use write-ahead logging for shared reads and writes. The public pages keep their connection block. Only login pages may contact the same origin.
