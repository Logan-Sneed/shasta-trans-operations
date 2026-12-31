# Business Rules and Regulatory Compliance Controls

I defined driver, vehicle and shipment eligibility rules to enforce operational and regulatory compliance. Each control has an assigned owner, reference and acceptance test.

BLOCK stops the step and cannot be waived. WARN lets work continue and stays open until someone resolves
or accepts it. Gates run at assignment and again at dispatch.

| ID | Control | Type | Owner | Reference | Control Scope | Test |
|---|---|---|---|---|---|---|
| R01 | Driver is active | BLOCK | Operations Manager | Company policy | A yes/no flag | inactive driver and out of service truck block |
| R02 | Driver's license on file and valid through the shipment due date | BLOCK | Compliance | Internal model | Expiry date only; no class or endorsement | missing license blocks |
| R03 | Medical certificate valid | BLOCK | Compliance | [391.45](https://www.law.cornell.edu/cfr/text/49/391.45), [391.51](https://www.ecfr.gov/current/title-49/subtitle-B/chapter-III/subchapter-B/part-391/subpart-F/section-391.51) | Expiry date only | expired medical certificate blocks; document expiring during the trip blocks |
| R04 | Annual driving record review current | BLOCK | Compliance | [391.25](https://www.law.cornell.edu/cfr/text/49/391.25) | A dated record; no review content | missing driving record review blocks |
| R05 | Pre-employment test record on file | BLOCK | Compliance | [385.311](https://www.law.cornell.edu/cfr/text/49/385.311) names testing records generally, not this record | Presence only; no testing program | missing pre employment test record blocks |
| R06 | Truck in service | BLOCK | Fleet | Company policy | A yes/no flag | inactive driver and out of service truck block |
| R07 | Annual inspection valid | BLOCK | Fleet | [396.17](https://www.law.cornell.edu/cfr/text/49/396.17) | Expiry date only | expired inspection blocks |
| R08 | Registration valid | BLOCK | Fleet | Internal model | Expiry date only | missing registration blocks |
| R09 | Insurance valid | BLOCK | Fleet | Internal model | Expiry date only; no coverage limits | missing insurance blocks |
| R10 | On-duty hours within 70 | BLOCK | Dispatch | [Hours of service summary](https://www.fmcsa.dot.gov/regulations/hours-service/summary-hours-service-regulations) | Hours in the 7 days before pickup plus the whole trip at 50 mph plus 2 h | on duty limit blocks |
| R11 | Schedule meets estimated driving-hour limits | BLOCK | Dispatch | Same summary (11-hour limit) | 11 h a day at 50 mph; no 14-hour window or breaks | impossible schedule and overweight block |
| R12 | No double booking | BLOCK | Dispatch | Company policy | Date overlap on driver or truck | double booking blocks |
| R13 | Payload at most 45,000 lb | BLOCK | Dispatch | Company policy | One figure for every truck | impossible schedule and overweight block |
| W01 | Document expires within 30 days of the due date | WARN | Compliance | Company policy | Fixed 30 days | warnings are recorded without blocking and can be accepted |
| W02 | Minimum freight rate of $2.00 per mile | WARN | Operations Manager | Company policy | One floor for every lane | warnings are recorded without blocking and can be accepted |
| W03 | Delivery meets the shipment due date | WARN | Operations Manager | Company policy | Dates, not times | warnings are recorded without blocking and can be accepted |

**Escalation:** a blocked item is due in 1 day, a warning in 7. The daily check escalates an overdue item once
to the Operations Manager.

**Outside Control Scope:** 14-hour window, 30-minute break, sleeper berth, 34-hour restart, random drug and alcohol
testing, road test, maintenance history, accident register and most of the driver qualification file.
