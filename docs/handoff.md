# Technical Handoff and Deployment

[Overview](../README.md) · [Install](setup.md) · [API](api.md) · [Data model](data-model.md) · [Technical notes](technical.md)

This handoff guide documents the system architecture, installation, testing and future development requirements.

<a id="how-the-pieces-fit"></a>
## Modular System Architecture

| Path | What it holds |
|---|---|
| `wordpress/plugins/shasta-freight/includes` | One class per job: rules, service (workflow and audit), schema, database access, REST API, accounts, portals, webhooks, reports, seed data and the admin screen. |
| `wordpress/plugins/shasta-freight/templates` and `assets` | The two portals. They are standalone pages with their own styles and plain JavaScript. |
| `wordpress/themes/shasta-trans` | Header, footer, page template, styles and the starting page text in `content/`. |
| `wordpress/tests` | The test runner and 55 tests. |
| `tools` | Browser-check and diagram scripts. |

A request goes from the portal JavaScript to `/wp-json/shasta/v1`, through `Shasta_Freight_REST_API` for the permission check, into `Shasta_Freight_Service`. The service runs the rules and writes the change, the audit entry and the outbound event in one database transaction.

The theme holds no business logic. The plugin works with another theme, and the portals look the same.

<a id="delivered"></a>
## Delivered Capabilities

- Fully functional WordPress website with quote requests, authentication, employee and customer portals.
- End-to-end freight dispatch and billing workflow with 13 mandatory rules and three warnings.
- Role-based access control (RBAC), customer data isolation, audit trail and signed webhooks.
- Sample freight records with manual and scheduled data reset.

<a id="deployment-prerequisites"></a>
## Deployment Requirements

- Domain, hosting, installation and HTTPS
- A test on the target host. Current results use WordPress 6.8.3, PHP 8.3.6 and MariaDB 10.11.14 ([test record](test-results.txt)).
- Database trigger permission. **Tools → Shasta Freight** shows whether the append-only triggers exist. Without them the hash chain still shows edits.
- Before real records: remove the shared accounts and meet the [production requirements](portals.md#production-requirements).
- A review of the [known limitations](technical.md#known-limitations)

<a id="tests-to-run"></a>
## Quality Assurance and Acceptance Testing

```sh
php wordpress/tests/run.php /path/to/test-wordpress --reset-data
```

Browser checks need Node, Playwright and Chrome or Chromium. See [verification](verification.md).

<a id="conventions"></a>
## Development Standards and Data Security

The PHP follows WordPress naming and escaping conventions. All SQL goes through `Shasta_Freight_DB`, which takes `{table}` names and `%s`, `%d` and `%f` placeholders. Screens render data as text, and the portals allow no inline script.
