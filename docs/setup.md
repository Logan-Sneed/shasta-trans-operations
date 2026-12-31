# WordPress Installation and Deployment Guide

[Overview](../README.md) · [Developer handoff](handoff.md)

The solution consists of a WordPress theme for public pages and a plugin for the employee and customer portals. Both install through the WordPress administration dashboard without command-line access. The included sample accounts are shared, so install on a separate test site.

## Deployment prerequisites

- WordPress 6.4 or later
- PHP 8.1 or later
- MySQL 8 or MariaDB 10.4 or later
- HTTPS turned on for the domain

The [test record](test-results.txt) covers WordPress 6.8.3, PHP 8.3.6 and MariaDB 10.11.14.

<a name="steps"></a>
## Installation and Configuration

1. Make two ZIP files from this repository: one of the folder `wordpress/themes/shasta-trans` and one of `wordpress/plugins/shasta-freight`. Each ZIP must contain the folder itself.
2. In WordPress, open **Appearance → Themes → Add New → Upload Theme**. Upload the theme ZIP and activate it. It creates the public pages and sets the home page.
3. Open **Plugins → Add New → Upload Plugin**. Upload the plugin ZIP and activate it. It creates the database tables, sample data, sample accounts and the two portal pages.
4. Open **Settings → Permalinks** and choose **Post name** if it is not already selected.
5. Delete the “Sample Page” that WordPress adds by default.
6. Visit the site, choose **Login**, and use one of the sample account buttons.

Use a WordPress installation that holds nothing else. The sample account passwords are intentionally visible to every visitor.

<a name="settings"></a>
## System Configuration

**Tools → Shasta Freight** has three controls:

- **Show the demonstration accounts on the sign-in pages.** Turn this off to hide the buttons and passwords.
- **Reset the demonstration data every day.** Visitors change the data, so this is on by default.
- **Reset demo data now.** Reloads the sample loads dated from today.

WordPress runs daily jobs when someone visits the site. A quiet site resets on its next visit. A host cron job calling `wp-cron.php` makes the time exact.

<a name="what-the-shared-accounts-are-limited-to"></a>
## Sample Account Security Controls

- The sample accounts cannot open the WordPress admin, change their password or call other WordPress APIs.
- The quote form runs only in the visitor's browser. It sends and stores nothing, so there is nothing for spam to reach.
- Intake stops at 200 loads until the next reset.
- Sign-in allows six attempts a minute for each account and address.
- Every page asks search engines not to list it, and the footer identifies the sample environment.

<a name="removing-it"></a>
## Uninstallation and Data Cleanup

Deleting the plugin from the WordPress admin removes its tables, sample accounts, roles, portal pages and settings. The theme's pages stay until you delete them.

<a name="run-it-on-a-test-computer"></a>
## Development and Acceptance Testing Environment

You need PHP with the `mysqli` and `curl` extensions, MySQL or MariaDB, and a throwaway WordPress folder with the theme and plugin activated. Set the site address to a local one such as `http://127.0.0.1:8080`.

```sh
php wordpress/tests/run.php /path/to/test-wordpress --reset-data
```

The tests erase and reload the sample data. Never point them at a live site.
