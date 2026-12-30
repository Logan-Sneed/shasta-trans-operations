# Dispatch control matrix

Written in 2026 for the demonstration in this repository. This is not the 2024 to 2025 project document.

This matrix describes the local application. References give context for the selection of controls. The rules simplify document, schedule and equipment checks for a training scenario.

BLOCK stops the step and cannot be waived. WARN lets work continue and stays open until someone resolves
or accepts it. Gates run at assignment and again at dispatch.

| ID | Control | Type | Owner | Reference | How it is simplified | Test |
|---|---|---|---|---|---|---|
| R01 | Driver is active | BLOCK | Operations Manager | Company policy | A yes/no flag | test_inactive_driver_and_out_of_service_truck_block |
| R02 | Licence on file and valid through the due date | BLOCK | Compliance | Internal model | Expiry date only; no class or endorsement | test_missing_document_blocks |
| R03 | Medical certificate valid | BLOCK | Compliance | [391.45](https://www.law.cornell.edu/cfr/text/49/391.45), [391.51](https://www.ecfr.gov/current/title-49/subtitle-B/chapter-III/subchapter-B/part-391/subpart-F/section-391.51) | Expiry date only | test_expired_medical_certificate_blocks; test_document_expiring_during_the_trip_blocks |
| R04 | Annual driving record review current | BLOCK | Compliance | [391.25](https://www.law.cornell.edu/cfr/text/49/391.25) | A dated record; no review content | test_missing_driving_record_review_blocks |
| R05 | Pre-employment test record on file | BLOCK | Compliance | [385.311](https://www.law.cornell.edu/cfr/text/49/385.311) names testing records generally, not this record | Presence only; no testing programme | test_missing_pre_employment_test_record_blocks |
| R06 | Truck in service | BLOCK | Fleet | Company policy | A yes/no flag | test_inactive_driver_and_out_of_service_truck_block |
| R07 | Annual inspection valid | BLOCK | Fleet | [396.17](https://www.law.cornell.edu/cfr/text/49/396.17) | Expiry date only | test_expired_inspection_blocks |
| R08 | Registration valid | BLOCK | Fleet | Internal model | Expiry date only | test_missing_registration_blocks |
| R09 | Insurance valid | BLOCK | Fleet | Internal model | Expiry date only; no coverage limits | test_missing_insurance_blocks |
| R10 | On-duty hours within 70 | BLOCK | Dispatch | [Hours of service summary](https://www.fmcsa.dot.gov/regulations/hours-service/summary-hours-service-regulations) | Hours in the 7 days before pickup plus the whole trip at 50 mph plus 2 h | test_on_duty_limit_blocks |
| R11 | Schedule is drivable | BLOCK | Dispatch | Same summary (11-hour limit) | 11 h a day at 50 mph; no 14-hour window or breaks | test_impossible_schedule_and_overweight_block |
| R12 | No double booking | BLOCK | Dispatch | Company policy | Date overlap on driver or truck | test_double_booking_blocks |
| R13 | Payload at most 45,000 lb | BLOCK | Dispatch | Company policy | One figure for every truck | test_impossible_schedule_and_overweight_block |
| W01 | Document expires within 30 days of the due date | WARN | Compliance | Company policy | Fixed 30 days | test_warnings_are_recorded_without_blocking_and_can_be_accepted |
| W02 | Rate at least $2.00 a mile | WARN | Operations Manager | Company policy | One floor for every lane | test_warnings_are_recorded_without_blocking_and_can_be_accepted |
| W03 | Delivered by the due date | WARN | Operations Manager | Company policy | Dates, not times | test_warnings_are_recorded_without_blocking_and_can_be_accepted |

**Escalation:** a blocked item is due in 1 day, a warning in 7. The daily check escalates an overdue item once
to the Operations Manager.

**Not modelled:** 14-hour window, 30-minute break, sleeper berth, 34-hour restart, random drug and alcohol
testing, road test, maintenance history, accident register and most of the driver qualification file.
