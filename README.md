# GimmeFive: Google Reviews, Alerts & QR Invites

A lightweight WordPress plugin that shows your Google reviews on your site, emails you about low-star reviews, and helps you invite more reviews with QR codes.

**Version 1.7.0.** Tested on one real WordPress site. The automated tests use WordPress stand-ins, not a live site, so many features are not yet confirmed on live sites. Feedback and bug reports are welcome.

## Features

- Sync Google reviews through SerpApi or the Google Places API (New), with optional full history import.
- Import reviews from CSV or JSON, export a CSV backup, or add reviews by hand.
- Display reviews with a shortcode, the block editor, or an Elementor widget (Free and Pro). Layouts include grid, carousel, list, compact badge and a floating corner widget.
- Email alerts for low-star reviews, and a missed-review audit against Google's total count.
- QR codes and a branded `/review-us/` page for collecting new reviews, with click counting.
- JSON-LD LocalBusiness schema for search engines.
- Optional Brownie companion plugin, so an AI assistant can manage reviews with dry-run previews and one-click Undo.

## Requirements

- WordPress 6.2 or newer
- PHP 8.0 or newer
- A SerpApi key or a Google Places API key for automatic sync (or the optional Brownie plugin, or manual entry and CSV import)

## Installation

1. Download `gimmefive-v1.7.0.zip` from the Releases page. Do not use GitHub's automatic "Source code" zip: it unpacks to a differently named folder.
2. In WordPress, go to Plugins, then Add New, then Upload Plugin, and choose the zip. Or upload the `gimmefive` folder to `wp-content/plugins/`.
3. Activate the plugin, then open GimmeFive in the admin menu.
4. Enter your business (Place ID or Google review link), choose a sync provider, and run the first sync.

## Updates

After the first install, WordPress shows a normal "Update available" notice when a newer release is published here, and installs it from the release zip.
Pre-releases (betas) and drafts are never offered. To switch updates off, add `define( 'GIMMEFIVE_DISABLE_UPDATER', true );` to `wp-config.php`.

## Folder layout

- `gimmefive/`: the plugin itself. WordPress needs only this folder.

Main files inside `gimmefive/`:

- `gimmefive.php`: the main file. It holds the plugin version.
- `readme.txt`: the WordPress readme and the changelog.
- `uninstall.php`: runs when the plugin is deleted.
- `includes/`: PHP classes, one per job: sync, alerts, repository, importer, gateway, options, admin, display, renderer, Brownie bridge, QR and schema.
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

Common settings:

- API keys can be set in `wp-config.php`: `define( 'GIMMEFIVE_SERPAPI_KEY', '...' );` or `define( 'GIMMEFIVE_PLACES_API_KEY', '...' );`.
- The filter `gimmefive_bridge_sync_cooldown` changes the Brownie sync cooldown.
- The filter `gimmefive_avatar_hosts` changes the allowed reviewer photo hosts.

## Optional: Brownie integration

GimmeFive does not need Brownie. If Brownie is installed, GimmeFive can work as a Brownie companion plugin so AI agents can manage reviews through Brownie's tools.

Brownie approves companion plugins by file path (`gimmefive/gimmefive.php`), so keep the folder name `gimmefive`. Approve GimmeFive under Brownie's companion plugins, then turn its tools on in Brownie's Tools page.

## External services

GimmeFive contacts external services only when an administrator starts a sync, business search or history import, when scheduled background syncs run, or when WordPress checks for plugin updates. Visitors to your site never trigger external calls.

- **SerpApi** (`https://serpapi.com/`): used for business search and reviews. Sends your search query, Place ID and your SerpApi key. [Terms](https://serpapi.com/terms) · [Privacy](https://serpapi.com/privacy)
- **Google Places API (New)** (`https://places.googleapis.com/`): used for business search and details. Sends your search query, Place ID and your Google API key. [Google Terms](https://policies.google.com/terms) · [Google Privacy](https://policies.google.com/privacy)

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
