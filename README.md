# Fog Brain

[Visit Fog Brain](https://myfogbrain.com) · [Setup](#run-locally) · [Notifications](#notification-scheduling) · [Development](#development)

Fog Brain remembers the dates you keep forgetting and does the math for you. Save a birthday once and see the person's current age. Record a milestone and watch the time since it happened grow. Turn on email reminders when you want a heads-up.

This repository contains the custom WordPress theme behind **myfogbrain.com** and a GitHub Actions workflow that triggers WordPress cron.

## What can I save?

| Try entering                     | What Fog Brain tracks                                                                          |
| -------------------------------- | ---------------------------------------------------------------------------------------------- |
| I moved here yesterday           | The calendar date in your profile timezone                                                     |
| Sarah was born May 5, 1990       | Sarah’s age                                                                                   |
| My anniversary is June 12        | The next June 12, without guessing a year                                                      |
| I worked there from 2010 to 2018 | The eight-year span                                                                            |
| I moved to Boston in August 2016 | The month and year, without inventing a day                                                    |
| Kevin got sober December 4, 2020 | Days for the first week, then weeks and days until one month, then completed calendar months with total days in parentheses until the first anniversary, then completed years |

## Using Fog Brain

1. **Sign in** with an emailed code. The first successful login creates an account and a personal reminder page. Codes expire after 10 minutes.
2. **Add a reminder** in your own words or choose **Enter manually**. A few straightforward past milestones save immediately. Other entries open for review.
3. **Organize your list.** New reminders appear first. Search events, notes and categories, filter by upcoming dates, or drag entries into your preferred order in **Edit** mode.
4. **Update an entry** under **Edit event and dates**. For a full birth date, check **This is a birthday** and choose whose age to show. Select **Finish Editing** to save. An undo button stays available for 25 seconds after deletion.
5. **Open Profile** to set your timezone and delivery hour, review email history, manage sharing, or download your reminders as CSV or JSON.

### Privacy and AI

Reminders start private. To share an entry, mark it public and set a share code in Profile. Anyone with the share link can see public entries and their notes. Clear the share code to turn off sharing. Keep exports private because they also contain private entries and original wording.

Fog Brain first tries to interpret familiar date patterns locally. For other natural-language entries, it can send the reminder text and local date to the OpenAI Responses API using `gpt-5.4-mini`. PHP validates dates and calculates ages and durations. **Enter manually** bypasses the AI request. Manual entry also works when the API is unavailable.

## Run locally

The repository tracks [the theme](wp-content/themes/fogbrain/) and the [cron workflow](.github/workflows/wordpress-cron.yml). Supply your own WordPress installation, database, configuration and plugins.

1. Copy or symlink `wp-content/themes/fogbrain/` into a local WordPress installation under the same path. Activate **Fogbrain** under **Appearance → Themes**.
2. Install Advanced Custom Fields PRO for the flexible content layouts. The theme includes [ACF field groups](wp-content/themes/fogbrain/acf-json/) for local JSON sync.
3. Publish pages with the slugs `login` and `profile`. Choose a pretty permalink structure and save **Settings → Permalinks** to register the personal and shared page routes.
4. Configure WordPress mail delivery. Use a local mail catcher for development so you can retrieve login codes and inspect reminders without emailing real users.
5. Visit `/login/` with a test email address to create a profile. Personal pages use `/u/{slug}/` and shared links use `/u/{slug}/share/{code}/`.

For optional AI interpretation, set the `FOG_CHATGPT_KEY` environment variable on the server and read it in `wp-config.php` before WordPress loads.

```php
define( 'FOG_CHATGPT_KEY', getenv( 'FOG_CHATGPT_KEY' ) ?: '' );
```

Keep credentials out of Git. Before running a separate copy, review the production links in [front-page.php](wp-content/themes/fogbrain/front-page.php), analytics in [functions.php](wp-content/themes/fogbrain/functions.php), the sender address in [authentication.php](wp-content/themes/fogbrain/inc/authentication.php), and the workflow URL below.

## Notification scheduling

Choose Email, Push or both for each alert. For reminders with a specific start day, choose any combination of **1 week before**, **1 day before** and **On the day**. These alerts repeat annually. Emails go to the account owner. Push goes to the owner's enrolled devices. The public checkbox only controls page sharing. The default delivery hour is 9 a.m. in the profile timezone. February 29 alerts run in leap years.

For a sobriety reminder with a full start date and no end date, select **Weekly sobriety milestone** to receive a count every seven calendar days. The first alert comes seven days after the start. Select the Sobriety category or include “sober” or “sobriety” in the event. Weekly alerts continue past one year until disabled.

### Web Push setup

1. Use HTTPS and Super Progressive Web Apps (SuperPWA). The theme extends its worker through the `superpwa_sw_template` filter. No separate worker registration is needed.
2. Push delivery requires PHP 8.2+, cURL, mbstring and OpenSSL with EC support. Run `composer install --no-dev --no-plugins --no-scripts --prefer-dist` in the theme directory locally and deploy the resulting `vendor/` directory with the theme. Git ignores it.
3. Save SuperPWA settings after deployment to refresh static worker files. Purge server and CDN caches, including the service worker, then close and reopen the app.
4. On iPhone (iOS 16.4+), launch from the Home Screen. Open **Profile → Push notifications**, enable the current device, allow permission and send a test. Repeat for each device. Then edit a reminder and check Push. Disable on shared devices before signing out. Lock screens may display private events and notes.
5. The first Profile visit generates a VAPID key pair in the non-autoloaded WordPress option `fogbrain_vapid_keys`. Keep database backups private. Alternatively set both `FOG_VAPID_PUBLIC_KEY` and `FOG_VAPID_PRIVATE_KEY` in server configuration before first use. Changing keys requires re-enrollment. Avoid sending production alerts from staging copies.

### How delivery works

- **WordPress** registers `fogbrain_email_check` every 15 minutes. It checks dates and preferences, prevents duplicate sends, and retries failed mail submissions on later checks that day.
- **GitHub Actions** calls the production `wp-cron.php` endpoint at minutes **07 and 37** of every hour so a quiet site can still process due events. The [workflow](.github/workflows/wordpress-cron.yml) also supports **Actions → Trigger WordPress Cron → Run workflow**. It runs due WordPress jobs and can send real emails.
- **Delivery** happens on the first eligible check at or after the selected hour. A 30-minute external trigger can leave a 15-minute WordPress job waiting. Delays are possible, and missed days are not backfilled.

If you fork this project, change the workflow URL or disable the workflow before enabling Actions. Use one reliable external scheduler. Keep visitor-triggered WP-Cron enabled until you have verified the external trigger.

### Troubleshooting delivery

1. Open **Edit** and check the saved alert date, then confirm your timezone and delivery hour in **Profile**.
2. As an administrator, use **Send Test** on your own dated reminder. Use **Send Test Push** to preview the saved reminder on all enrolled devices. For sobriety this previews the next weekly milestone. Neither test changes scheduled alerts.
3. Check **Profile → Recent notification history** for the last 30 email and push attempts. “Accepted” means the mailer or push service accepted the message. It does not confirm inbox delivery.
4. If no attempt appears, check the Actions run log and inspect the WordPress schedule with `wp cron event list` from the WordPress root. A successful HTTP request alone does not confirm that a reminder was due.

## Development

Paths below are relative to [wp-content/themes/fogbrain/](wp-content/themes/fogbrain/).

| File                                             | Responsibility                                                |
| ------------------------------------------------ | ------------------------------------------------------------- |
| `functions.php`                                | Theme setup, assets, content types, routes and module loading |
| `inc/authentication.php`, `inc/profiles.php` | Email login, page access and profile settings                 |
| `inc/reminders.php`, `inc/editor.php`        | Saving, editing, duplicate checks and undo                    |
| `inc/reminder-parser.php`, `inc/openai.php`  | Local interpretation and optional AI extraction               |
| `inc/reminder-display.php`                     | Reminder lists, date formatting and elapsed time              |
| `inc/reminder-emails.php`                      | Scheduling, HTML email, test sends and history                |
| `inc/utilities.php`                            | Timezones, profile ownership and exports                      |
| `single-brain.php`, `js/site.js`             | Reminder page and browser interactions                        |
| `scss/`, `css/`                              | Sass sources and compiled stylesheets                         |

Each user’s `user_profile_page` metadata points to a WordPress `brain` post. Its `user_reminders` post metadata stores the ordered list. Back up the database as well as the theme files.

Compiled CSS is committed. When changing styles, edit the SCSS and rebuild the matching CSS. The original development environment has a local `npm run watch` script. On a fresh clone with the Sass CLI installed, run this from the repository root.

```sh
sass --watch --style=compressed --no-source-map wp-content/themes/fogbrain/scss:wp-content/themes/fogbrain/css
```

For a quick syntax check with PHP and Node.js installed, run the following from the repository root.

```sh
cd wp-content/themes/fogbrain
for file in *.php inc/*.php; do php -l "$file" || exit 1; done
node --check js/site.js
```

Before release, check a private reminder from a signed-out browser, edit and undo a deletion, download both exports, and verify a test email using a staging mailbox.

## Deployment

Back up the existing theme and database. Deploy the complete theme directory together. For a manual upload, transfer `inc/` before replacing `functions.php` so all required modules are present. Clear caches and keep authenticated pages, personal pages and shared links out of full-page caching.

The GitHub workflow triggers cron only. Theme deployment is separate.

## License

The [theme header](wp-content/themes/fogbrain/style.css) declares GNU GPL v3.0.
