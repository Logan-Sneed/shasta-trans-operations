# Verification

[Requirements](traceability.md) · [Test record](test-results.txt)

All 55 automated tests passed, covering dispatch, compliance, billing, access control and website rules.

Production hosting, capacity testing and accessibility certification were outside the test scope.

Run the suite against a throwaway local WordPress with the theme and plugin activated. The tests erase and reload the test data.

```sh
php wordpress/tests/run.php /path/to/test-wordpress --reset-data
```

## Acceptance Checks

| Check | Input | Expected and observed |
|---|---|---|
| Both records expired | Assign Maya Ortiz and Tractor 103 on LD-0010 | Booked, HTTP 422, R03 and R07 |
| Only driver corrected | Assign the same pair | Booked, HTTP 422, R07 only |
| Fleet also corrected | Repeat with the same IDs | Assigned, then dispatched |
| Delivery and billing | Enter proof, deliver and invoice | INV-0010 appears and the event history passes its integrity check |

## Browser Checks

The scripts use Node and Playwright. Set `SHASTA_WP` to the test WordPress folder. `CHANNEL=chromium` selects Playwright's Chromium.

```sh
node tools/portal_checks.js
node tools/layout_checks.js
```
