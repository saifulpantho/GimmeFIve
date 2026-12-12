# GimmeFive: Google Reviews, Alerts & QR Invites

A lightweight WordPress plugin that shows your Google reviews on your site, emails you about low-star reviews, and helps you invite more reviews with QR codes.

**Version 1.8.1.** Feedback and bug reports are welcome.

## Features

- Sync Google reviews through SerpApi or the Google Places API (New), with optional full history import.
- Import reviews from CSV or JSON, export a CSV backup, or add reviews by hand.
- Display reviews with a shortcode, the block editor, or an Elementor widget (Free and Pro). Layouts include grid, carousel, list, compact badge and a floating corner widget.
- Bare markup mode: the same HTML and class names with no plugin CSS, so you can style it all in Elementor, your theme or with AI. See `docs/design-reference.md`.
- Email alerts for low-star reviews, and a missed-review audit against Google's total count.
- A weekly summary email, and Slack or webhook messages for new reviews.
- Review filters (hide empty or short reviews, hidden words and reviewers) and pinned favourites, without deleting anything.
- A Reviews tab with a stats card, bulk actions and filters.
- QR codes and a branded `/review-us/` page for collecting new reviews, with click counting.
- Optional JSON-LD LocalBusiness schema for search engines (off by default on every site since 1.8.0; read the note on the Design tab before turning it on).
- Optional Brownie companion plugin, so an AI assistant can manage reviews with dry-run previews and one-click Undo.

## Requirements

- WordPress 6.2 or newer
- PHP 8.0 or newer
- A SerpApi key or a Google Places API key for automatic sync (or the optional Brownie plugin, or manual entry and CSV import)

## Installation

1. Download `gimmefive-v1.8.1.zip` from the Releases page. Do not use GitHub's automatic "Source code" zip: it unpacks to a differently named folder.
2. In WordPress, go to Plugins, then Add New, then Upload Plugin, and choose the zip. Or upload the `gimmefive` folder to `wp-content/plugins/`.
3. Activate the plugin, then open GimmeFive in the admin menu.
4. Enter your business (Place ID or Google review link), choose a sync provider, and run the first sync.

## Updates

After the first install, WordPress shows a normal "Update available" notice when a newer release is published here, and installs it from the release zip.
Pre-releases (betas) and drafts are never offered. To switch updates off, add `define( 'GIMMEFIVE_DISABLE_UPDATER', true );` to `wp-config.php`.

## Folder layout

- `gimmefive/`: the plugin itself. This is the folder you upload; WordPress needs only this folder.
- `docs/design-reference.md`: every class name, CSS variable and data attribute the front end prints, with starter CSS. Paste it into an AI chat to get CSS for your design. Not part of the plugin.
- `README.md` and `LICENSE`: this file and the licence. Not uploaded.

Main files inside `gimmefive/`:

- `gimmefive.php`: the main file. It holds the plugin version.
- `readme.txt`: the WordPress readme and the changelog. It stays inside `gimmefive/` because the WordPress.org plugin directory reads it from there.
- `uninstall.php`: runs when the plugin is deleted.
- `includes/`: PHP classes, one per job: sync, alerts, repository, importer, gateway, options, admin, display, renderer, review watch (Google changes and badge check), Brownie bridge, QR and schema.
- `views/`: templates for the admin tabs.
- `assets/`: CSS, JavaScript and the logo.

## Making changes by hand

You can change the plugin without any special tools. Follow these steps.

1. Edit the file you need inside `gimmefive/`.
2. Keep a one-line plain-English comment above each function or block, saying what it does.
3. Check the PHP syntax with `php -l path/to/file.php`.
4. For a new version, change the version in two places in `gimmefive.php`: the header and the `GIMMEFIVE_VERSION` constant. Then update `Stable tag` in `readme.txt` and add a changelog entry there.
5. Build the zip by hand. Copy the `gimmefive` folder, zip it, and name the zip `gimmefive-vX.Y.Z.zip`.
6. Open the zip and check that the first folder inside it is `gimmefive`.

Common changes:

- **Change how the reviews look:** set the widget or shortcode to bare markup and write your own CSS using `docs/design-reference.md`, or override the `--gf-*` variables on `.gf-wrap`. The plugin's own styles are in `gimmefive/assets/frontend.css`.
- **Change the review card HTML:** `render_card()` in `gimmefive/includes/class-renderer.php`. Keep the class names listed under "Parts the script relies on" in the design reference.
- **Add a shortcode option:** add it to the defaults in `handle_shortcode()` in `class-display.php`, then read it in `merge_attributes()` in `class-renderer.php`.
- **Change admin screens:** the templates are in `gimmefive/views/`, the admin script is `assets/admin.js`.
- **Change the weekly summary email:** `send_weekly_report()` in `gimmefive/includes/class-alerts.php`. The numbers come from `get_dashboard_stats()` in `class-repository.php`.
- **Change the Slack or webhook message:** `chat_payload_one()` and `chat_payload_many()` in `class-alerts.php`.
- **Change the stats card on the Reviews tab:** the top of the list section in `gimmefive/views/tab-reviews.php`.
- **Change which reviews the filters hide:** `build_query_filters()` in `class-renderer.php` (the website) and `filter_reason()` (the label on the Reviews tab).

Common settings:

- API keys can be set in `wp-config.php` (recommended, so they are not stored in the database): `define( 'GIMMEFIVE_SERPAPI_KEY', '...' );` or `define( 'GIMMEFIVE_PLACES_API_KEY', '...' );`.
- The filter `gimmefive_bridge_sync_cooldown` changes the Brownie sync cooldown.
- The filter `gimmefive_avatar_hosts` changes the allowed reviewer photo hosts.
- The filter `gimmefive_reviews_in_rest` (return `true`) shows reviews in the WordPress REST API again. Off by default, because the API is public.
- The filter `gimmefive_gateway_visitor_ip` lets you give the real visitor IP when the site is behind a proxy or CDN, so the review-us page counts visitors correctly.
- The setting "My site is behind Cloudflare" (Growth tab) makes the review-us page read Cloudflare's visitor address, only for requests from Cloudflare's own addresses. The filter `gimmefive_cloudflare_ip_ranges` changes that address list (the built-in list is copied from https://www.cloudflare.com/ips/).
- The setting "When Google changes a review" (Alerts tab) decides what a sync does when a reviewer edits a review on Google: update and notify (default), ask first, or notify only. Reviews typed in or imported are never changed by a sync.
- Verified Google badges are checked only by a full SerpApi history import, because the regular SerpApi sync sees only the newest page and the Places API only about 5 reviews.
- Review filters (Design tab) only change what the website shows. Hidden reviews stay on the Reviews tab with a "Hidden by filter" label, and the average still counts them.
- The weekly summary email (Alerts tab) goes only to the weekly report addresses, at the chosen day and hour in the site's time zone. WordPress sends it on the first visit after that time, so a quiet site may send it a little later.
- Slack or webhook alerts (Alerts tab) need an https address. Messages are sent with `wp_safe_remote_post`, which refuses local and private network addresses. When more than 5 matching reviews arrive at once, one summary message is sent instead. The Brownie agent tools cannot set or read this address.
- The filter `gimmefive_gateway_hourly_ceiling` changes how many new visitors the review-us page records per hour (default 300).
- The filter `gimmefive_import_outside_webroot` (return `false`) keeps import files in the uploads folder instead of the system temp folder.

## Optional: Brownie integration

GimmeFive does not need Brownie. If Brownie is installed, GimmeFive can work as a Brownie companion plugin so AI agents can manage reviews through Brownie's tools.

Brownie approves companion plugins by file path (`gimmefive/gimmefive.php`), so keep the folder name `gimmefive`. Approve GimmeFive under Brownie's companion plugins, then turn its tools on in Brownie's Tools page.

## External services

GimmeFive contacts external services only when an administrator starts a sync, business search or history import, when scheduled background syncs run, when WordPress checks for plugin updates, or when you turn on Slack or webhook alerts. Visitors to your site never trigger external calls.

- **SerpApi** (`https://serpapi.com/`): used for business search and reviews. Sends your search query, Place ID and your SerpApi key. [Terms](https://serpapi.com/terms) · [Privacy](https://serpapi.com/privacy)
- **Google Places API (New)** (`https://places.googleapis.com/`): used for business search and details. Sends your search query, Place ID and your Google API key. [Google Terms](https://policies.google.com/terms) · [Google Privacy](https://policies.google.com/privacy)

- **Slack or your own webhook** (the https address you enter on the Alerts tab): only when you turn on Slack or webhook alerts, or press Send a test message. Sends the new review's reviewer name, rating, text, date and source, your site name and the address of your Reviews tab.

- **GitHub** (`https://api.github.com/`): used by the built-in update checker to ask for the latest release of this repository, at most once an hour. It sends no site data, only a User-Agent with the plugin version. Turn it off with `GIMMEFIVE_DISABLE_UPDATER`.

Reviewer photos are cached on your own server from Google's image hosts. API keys are stored in your WordPress database, or can be defined in `wp-config.php` (`GIMMEFIVE_SERPAPI_KEY`, `GIMMEFIVE_PLACES_API_KEY`).

## Known limitations

- Several features have not yet been run on live WordPress sites, including some admin layouts across colour schemes and phone widths, and the Elementor Style controls.
- Reviews removed before version 1.7.0 were deleted permanently and cannot be restored.
- The Brownie review-update tools may return list values as the text "Array". The settings tool is not affected.

## Feedback, bugs and security

- Bugs and feature ideas: open an issue on this repository.
- Security issues: please report them privately through GitHub's security advisory form on this repository, not in a public issue.

## Licence and author

GimmeFive is free software, released under the GNU General Public License version 2 or later (see `LICENSE`).

Copyright (C) 2026 Saiful Pantho.

Built by Saiful Pantho. Profile: https://profiles.wordpress.org/saifulpantho/
