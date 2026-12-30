# Requirements-to-test traceability

Written in 2026 for the demonstration in this repository. This is not the 2024 to 2025 project document.

The following 23 requirements map to 55 passing checks. W identifies workflow tests, A the HTTP cases and S website checks.

| ID | Requirement | Code | Tests |
|---|---|---|---|
| REQ-01 | Refuse invalid quote requests | service.intake | W test_intake_rejects_bad_requests |
| REQ-02 | Steps follow one order, by permitted roles, with proof and ordered shipment dates | service.act | W test_full_lifecycle; test_steps_cannot_be_skipped_or_repeated; test_delivery_needs_proof; test_roles_are_enforced |
| REQ-03 | Driver documents current | rules | W test_expired_medical_certificate_blocks; test_document_expiring_during_the_trip_blocks; test_missing_document_blocks; test_missing_driving_record_review_blocks; test_missing_pre_employment_test_record_blocks |
| REQ-04 | Truck documents current | rules | W test_expired_inspection_blocks; test_missing_registration_blocks; test_missing_insurance_blocks |
| REQ-05 | Driver and truck available | rules | W test_inactive_driver_and_out_of_service_truck_block; test_double_booking_blocks |
| REQ-06 | Trip is within hours, schedule and payload | rules | W test_on_duty_limit_blocks; test_impossible_schedule_and_overweight_block |
| REQ-07 | Recheck at dispatch; rule refusals preserve load status and leave evidence | service.act | W test_records_are_rechecked_at_dispatch; test_blocked_attempt_is_recorded_but_changes_nothing |
| REQ-08 | Each exception has a responsible role; a block cannot be waived | service.resolve_exception | W test_only_owner_or_manager_closes_an_exception; test_closing_a_block_does_not_waive_the_gate; test_warnings_are_recorded_without_blocking_and_can_be_accepted |
| REQ-09 | Overdue exceptions escalate once | service.sweep | W test_overdue_exceptions_escalate_once |
| REQ-10 | Tamper-evident audit trail | service.audit, schema | W test_audit_trail_is_append_only; test_tampering_breaks_the_hash_chain |
| REQ-11 | Notifications and signed webhooks, local only | webhooks | A test_webhooks_reach_the_mock_receiver_signed; test_receiver_rejects_a_bad_signature; test_failed_delivery_is_retried_then_marked_failed; test_live_targets_are_refused |
| REQ-12 | Reports agree with the data | sql/reports.sql | W test_reports_agree_with_the_tables |
| REQ-13 | Intake to reporting through the API | api | A test_intake_to_report_over_http; test_blocked_assignment_returns_findings |
| REQ-14 | Loopback-only service, role-specific portal titles and a privacy note in the methodology | api, web | A test_request_guards; test_portal_headings_and_record_privacy |
| REQ-15 | Operations screens show data that matches the tables | api, web | A test_compliance_register_matches_the_tables; test_exceptions_carry_the_control_and_corrective_action; test_seeded_events_are_delivered_and_signature_checked; test_dashboard_revenue_and_miles_reconcile; test_logo_route_serves_only_the_brand_folder |
| REQ-16 | The website copy is static, local and holds only reserved contact details | website | S test_only_static_file_types; test_every_page_blocks_connections_and_search_indexing; test_links_stay_inside_the_site; test_no_inline_script_handlers; test_only_reserved_sample_contact_details |
| REQ-17 | Only Compliance and Fleet renew their own dated records. Both stops must clear before assignment. | Service.renew, api | A test_renewals_by_two_roles_then_recheck |
| REQ-18 | Require a session and reject portal mismatch or an injected role | access, api | A test_anonymous_routes_and_legacy_override; test_login_separation_rate_limit_and_password_storage |
| REQ-19 | Retire old sessions on sign-out, rotation, idle and absolute expiry | access, api | A test_session_rotation_logout_and_expiry |
| REQ-20 | Refuse customer access to employee routes and other accounts | access.shipments, api | A test_customer_filters_and_references_cannot_cross_accounts; test_customers_cannot_use_staff_endpoints_or_overrides |
| REQ-21 | Expose delivery proof and invoicing through the shared record | service.act, access.shipments, tracking.js | A test_delivery_proof_and_invoice_propagate_without_copying |
| REQ-22 | Enforce role, record owner and CSRF on writes | api, service, access | A test_staff_roles_and_csrf |
| REQ-23 | Keep navigation, both logins and the responsive menu usable | website, tools/portal_checks.js | S test_header_footer_and_fragment_coverage; test_navigation_and_mobile_layout_contract; test_portal_entrypoints_use_same_origin |

Full output: [test-results.txt](test-results.txt).

[Live browser checks](browser-results.txt) cover routes, two simultaneous accounts, invoice propagation, logout and actual viewport sizes.
