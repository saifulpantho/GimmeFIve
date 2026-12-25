=== GimmeFive – Reviews from Google ===
Contributors: saifulpantho
Tags: google reviews, reviews, schema, qr code, elementor
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.9.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sync Google reviews, get bad review alerts, and invite more reviews with QR codes. Works with SerpApi, Places API or Brownie AI.

== Description ==

GimmeFive is a lightweight, zero-bloat WordPress plugin built for agencies and local businesses.

Key Features:

* **Triple Sync Options (Including No-API-Key AI Sync):** Choose **SerpApi** (no credit card needed, newest reviews first, optional multi-page full history import), **Google Places API (New)**, or connect the optional **Brownie** companion plugin so your AI assistant can research Google Maps and add, update, reply to, and manage reviews safely with dry-run previews and 1-click Undo—even without any API key.
* **Zero Frontend API Calls:** Reviews are stored in the `gimmefive_review` Custom Post Type and reviewer avatars are cached locally in `/wp-content/uploads/gimmefive-avatars/`.
* **CSV / JSON Bulk Importer, CSV Export & Manual Entry:** Import historical Google reviews with field mapping, preview, and deterministic deduplication, or export a clean UTF-8 CSV backup anytime.
* **Bad Review Alerts & Missed-Review Audit:** Instant `wp_mail()` notifications for low-star reviews plus scheduled and on-demand audits comparing Google's total count against stored reviews.
* **Multi-Builder Display:** Works with Elementor Free & Pro (including Loop Grid helper shortcodes), a no-build Gutenberg block, sorting (`newest`, `highest`, `random`), optional Load More, and `[gimmefive_reviews]` shortcode.
* **Visual Design & JSON-LD Schema:** Pure CSS Grid, CSS Scroll-Snap Carousel, List, Compact Badge, Floating Corner Widget with mobile controls, and Yoast/Rank Math compatible LocalBusiness schema.
* **QR Code & Branded `/review-us/` Gateway:** Pure-PHP SVG & PNG QR code generator, printable counter card, crawler-filtered click tracking, Redirect or Welcome Card mode, and 1-click WhatsApp/SMS/Email share templates.

== Installation ==

1. Upload the `gimmefive` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **GimmeFive** in the WordPress admin sidebar.
4. Select your Sync Provider (SerpApi or Google Places API), enter your API key, search for your business, and click **Select & Sync** — or connect the optional Brownie plugin for AI-powered sync without API keys.

== Frequently Asked Questions ==

= Do I need a SerpApi or Google Places API key if I use Brownie? =

No. GimmeFive works 100% standalone with SerpApi, Google Places API, CSV/JSON imports, or manual entry. When you also install the optional Brownie companion plugin, your AI assistant can research your Google Maps listing directly and push new reviews, owner replies, and rating summaries through Brownie's dry-run and 1-click Undo bridge without needing any API key.

= Does GimmeFive require Brownie to function? =

No. Brownie is completely optional. GimmeFive never depends on Brownie and never modifies Brownie's files.

= Are my SerpApi or Google Places API keys exposed to AI assistants through Brownie? =

Never. GimmeFive's Brownie bridge strictly masks API credentials—tools only return boolean indicators (`has_serpapi_key`, `has_places_key`) and never read or expose raw API keys.

== Shortcode Usage ==

Primary shortcode:

    [gimmefive_reviews]

With custom attributes (also supports `[gimme_five_reviews]` alias):

    [gimmefive_reviews layout="carousel" min_rating="4" limit="6" columns="3" theme="light" sort="newest" load_more="0" keyword="friendly"]

Filters, pinning, carousel dots and the Auto light/dark theme (each one overrides the Design tab default):

    [gimmefive_reviews layout="carousel" theme="auto" hide_empty="1" min_length="40" pinned_first="1" dots="1"]

Rating box with the text and button in the middle (use bar_align="split" for text left and button right):

    [gimmefive_reviews bar_align="center"]

Rating breakdown bars, and the keyword marked inside the review text:

    [gimmefive_reviews breakdown="1" keyword="friendly" highlight="1"]

Bare markup (same gf-* class names, no plugin CSS, for styling it yourself):

    [gimmefive_reviews layout="grid" markup="bare"]

Loop helper shortcodes (for custom Elementor Pro Loop Grids and Gutenberg Query Loops):

    [gimmefive_review_stars]
    [gimmefive_review_avatar]
    [gimmefive_review_meta key="author_name"]

In an Elementor Pro Loop Grid, set the Query ID to gimmefive_reviews (or gimmefive_reviews_4star, gimmefive_reviews_5star) and use the "GimmeFive Reviews" dynamic tags in the Loop Item.

Theme templates: copy card.php, summary.php or badge.php from the plugin's templates folder to your-theme/gimmefive/ and edit the copy.

Supported `key` values for `[gimmefive_review_meta]`: `author_name`, `review_date`, `owner_reply`, `rating`.

== External Services ==

GimmeFive is an independent plugin. It is not made, endorsed or sponsored by Google. Google and Google Maps are trademarks of Google LLC.

This plugin connects to external APIs solely when initiated by a site administrator (manual business search, sync, or history import) or via scheduled WP-Cron syncs in the background. Frontend visitors never trigger external API calls.

1. **SerpApi** (`https://serpapi.com/`)
   * **Purpose:** Used when SerpApi is selected as the Sync Provider to search for your Google Business listing (`engine=google_maps`) and fetch your Google reviews and rating summary (`engine=google_maps_reviews`).
   * **Data Sent:** Your business search query, Google Place ID, and your SerpApi private API key.
   * **Terms & Privacy:**
     * Terms of Service: https://serpapi.com/terms
     * Privacy Policy: https://serpapi.com/privacy

2. **Google Places API (New)** (`https://places.googleapis.com/`)
   * **Purpose:** Used when Google Places API is selected as the Sync Provider to search for your business (`places:searchText`) and fetch Place Details and featured reviews.
   * **Data Sent:** Your business search query, Google Place ID, and your Google Cloud Places API key.
   * **Terms & Privacy:**
     * Google Terms of Service: https://policies.google.com/terms
     * Google Privacy Policy: https://policies.google.com/privacy
   * **Saved reviews:** GimmeFive saves reviews on your site, so they keep showing when a sync fails. Google's rules for the Places API limit how long its content may be stored; read them and decide whether this fits your use: https://developers.google.com/maps/documentation/places/web-service/policies

3. **Slack or your own webhook** (the https address you enter on the Alerts tab)
   * **Purpose:** Only when you turn on Slack or webhook alerts, or press Send a test message, to post new reviews to a Slack channel or another app.
   * **Data Sent:** The new review's reviewer name, rating, text, date and source, your site name, and the address of your Reviews tab.
   * **Terms & Privacy:** Those of the service you choose, for example Slack: https://slack.com/terms-of-service and https://slack.com/trust/privacy/privacy-policy

== Changelog ==

= 1.9.3 =
* Change: the code follows the WordPress coding standards more closely, ready for WordPress.org. Nothing changes in how the plugin looks or works.

= 1.9.2 =
* Change: the "Google Maps" line under the reviews is now a "View on Google Maps" link to your business.
* New: hide that link with the "Google Maps link" box on the Design tab, or for one widget in Elementor, the block or the shortcode (maps_link="0").

= 1.9.1 =
* Change: "Read more" now also opens the owner's reply, so one long reply no longer makes every card in the row tall. To always show full reviews and replies, set the review length on the Design tab to 0.
* Change: the reviewer's photo, name and date follow right under the review.
* Change: opening one review no longer stretches the cards beside it.

= 1.9.0 =
* Change: new order in the review cards: the stars and the Google logo on the first line, then the review, then the reviewer's photo, name and date at the bottom. A card.php copy in your theme keeps its own order.
* Fix: on the Design tab the live preview no longer slides over the Shortcodes section, and it now stays in view while you change settings.

= 1.8.9 =
* New: Rating box alignment on the Design tab, in the Elementor widget and in the block: "Text left, button right" (the default) or "All centered". In the shortcode use bar_align="center" or bar_align="split".

= 1.8.8 =
* Fix: "Read more", the carousel arrows and dots, "Load More Reviews" and the floating widget keep their own look on themes that style every button, such as Hello Elementor. If your custom CSS changes one of these buttons, start the rule with .gf-wrap, for example .gf-wrap .gf-read-more.
* Fix: in the carousel, the rating bar is now as wide as the review cards under it, instead of reaching over the arrows.

= 1.8.7 =
* Change: the plugin's name is now "GimmeFive – Reviews from Google".
* Change: the Verified Google badge now shows on every review that has a link to its Google page, and on no other review, so visitors can always click it and check. Older reviews get the badge once a sync adds their link.
* New: a small "Google Maps" credit under the reviews, as Google asks for.
* New: a note on the Business tab about Google's rules for saved reviews. Nothing changes in how your reviews are saved.
* Change: CSV and JSON imports now use WordPress's own upload function.
* Tested with WordPress 7.2.

= 1.8.6 =
* Fix: Slack and webhook alerts no longer post old reviews or the reviews from the first sync, the same as email alerts. Reviews you add by hand never send alerts.
* Fix: on some servers (Alpine Linux, some Docker images) starting a CSV or JSON import, and the weekly reviewer photo cleanup, stopped with an error.
* Fix: API keys set in wp-config.php now count everywhere: Brownie's sync and status, and a "Saved in wp-config.php" sign on the Business tab.
* Fix: keyword tags you typed on a synced review are kept when Google changes the review's wording.
* Fix: after Select & Sync, the business details form asks you to reload the page before saving, so the old business is not saved again.
* Fix: the sync history now shows the real number of reviews on Google instead of 0.
* Fix: a review date in the future is saved as today, so the review no longer disappears from your site until that date.
* Fix: editing a review's name, stars or text no longer lets a later import add it a second time.
* New: a Business name field in Business details, so you can finish the setup by hand without an API key.
* Fix: Elementor's button Text Color now also changes the "Leave a review" button.
* Fix: the carousel arrows, dots and counter follow Elementor's gap between cards.
* Fix: the welcome card shows the real star rating, and the Business tab shows a dash instead of 0.0 when there are no reviews yet.
* Fix: keyword highlighting works for keywords with an apostrophe, a quote or an ampersand.
* Fix: the live preview no longer sticks to the Auto theme, and the colour codes next to the pickers update as you change them.
* Fix: when you change to a different Place ID, an old review link you did not edit is cleared.
* Fix: failed alert emails are also retried after each scheduled sync, not only when a new review arrives.
* Fix: saving the Design tab no longer changes custom CSS you did not edit.
* Fix: a settings import now tells you when the review page address had to be renamed.
* Fix: linking a review to its Google copy also links the Google icon at once.
* Fix: a review in the trash can no longer be opened in the edit form.
* Change: Brownie can choose the Auto theme. The block editor allows up to 50 reviews, like the shortcode.
* Change: uninstall (when "Delete all plugin data" is on) also removes the temporary import folder, any scheduled reviews and the setup guide flag.
* Fix: with Elementor's Gap Between Cards, carousel cards now fit the row instead of overflowing.
* Fix: Elementor's Star Size no longer breaks part-filled stars such as the last star of a 4.6 rating.
* Fix: the printed counter card shows the real star rating, and no stars when there are no reviews yet.
* Fix: the live preview goes back to light colours when you switch from Dark to Auto.
* Fix: before any Google sync, the Alerts tab shows "No Google sync yet" instead of a made-up total.
* Fix: a carousel that loads hidden (for example in a tab) no longer shows "NaN" in its counter.
* Fix: re-importing the original row of a review you edited no longer adds it twice; Brownie edits follow the same rule.
* Fix: Brownie restores a trashed review from the trash when it brings it back with new wording.
* Fix: Brownie no longer clears a review's reply date when it sends only a new date.
* Fix: changing the Verified switch in the edit form clears an old "Not found on Google" tag.
* Fix: a broken settings file can no longer save "Array" as a setting.
* Fix: with WordPress debug display on, the CSV export, QR code download and settings download no longer start with a notice that broke the file, and the debug log no longer gets a translation notice on every page.
* New: an Off choice for Auto-Sync. Nothing syncs on a schedule, and the Sync Now button still works.
* Fix: the temporary file from a CSV or JSON import is now deleted as soon as the import finishes or is cancelled, also on Windows and on hosts that block the system temp folder. Import files now wait in a locked folder inside uploads.
* Fix: saving the Design tab without the floating badge page rule no longer shows a warning or clears the rule; it stays on All pages.
* Change: translation template updated.
* Security hardening.

= 1.8.5 =
* New: the small Google "G" on a review card now opens that exact review on Google, in a new tab. Reviews with no Google link keep the plain icon.
* Change: each synced review now stores its own Google link. Reviews already on your site get theirs the next time Google returns them; a history import covers all of them.

= 1.8.4 =
* Fix: "Save Connection & Schedule" did nothing on the Business tab, so an API key could not be saved. A settings-import form sat inside the sync form, which browsers do not allow; it now sits on its own.
* Change: the business details now show once, as a clean list. Each row has a copy button and a pen button to edit that detail in place.

= 1.8.3 =
* New: a Business details form on the Business tab. Edit the Place ID, Google Maps link, review link and address by hand, in "Fix or change your business" and in "Do it by hand".
* Fix: saving a Place ID now fills the Google Maps link when it is empty, so you no longer need an API key for that link.
* Fix: the business address from a sync is now saved. Before, it was read but never stored.
* Fix: when the Place ID changes to a different business, an old Maps link or address you did not edit is cleared.
* Fix: the "Copy prompt for Brownie" buttons are the normal button size again, so the text fits.
* Change: Brownie's "Update Google Summary" tool can now be used by Editors, like the review tools.

= 1.8.2 =
* New: theme template overrides. Copy card.php, summary.php or badge.php from the plugin's templates folder to your-theme/gimmefive/ to change the markup. The Design tab shows which files your theme replaces.
* New: filters for small markup changes without a template: gimmefive_review_data, gimmefive_card_html, gimmefive_summary_html, gimmefive_badge_html and gimmefive_template_path.
* New: Elementor dynamic tags in a "GimmeFive Reviews" group: reviewer name, review text, rating (number and stars), review date, owner reply, reviewer photo, and the site's average rating and review count.
* New: the Elementor Loop Grid Query ID gimmefive_reviews now uses the Design tab filters and shows pinned reviews first. New Query IDs gimmefive_reviews_4star and gimmefive_reviews_5star show only 4 and 5 star, or only 5 star, reviews.
* New: Elementor columns for tablets and phones.
* New: rating breakdown bars (5 stars to 1 star) under the summary bar: a Design tab setting, plus the breakdown option on the shortcode, block and Elementor widget.
* New: highlight the keyword inside review text (highlight="1" with a keyword).
* New: floating badge page rules (every page, only some pages, or all but some pages, by page ID or path), a stacking order setting, and its reviews are cached.
* New: a sync log of the last 20 results on the Business tab.
* New: download your Design, Alerts and Share settings as a file and load them on another site. API keys, the Place ID, the webhook address, the logo and reviews are never in the file.
* New: translation ready: a gimmefive.pot file in the languages folder, plural forms for counts and dates, and translatable block labels.
* Change: the floating badge is hidden on WooCommerce cart, checkout and account pages by default. Untick the new setting on the Design tab to show it there again.
* Change: random order now picks from the newest 50 matching reviews, which is much faster on sites with many reviews. Load More is not offered with random order.
* Change: "3 days ago" style dates are corrected in the browser when a page cache kept the page for more than a day.
* Change: Load More shows grey placeholder cards while it loads, moves keyboard focus to the first new review, and tells screen readers how many reviews were added.

= 1.8.1 =
* Security hardening.
* New: the average rating shows part-filled stars (for example 4.6 fills most of the fifth star).
* New: review filters on the Design tab: hide reviews with no text, set a minimum length, hide reviews that contain certain words or come from certain reviewers. Filters only change what the website shows; nothing is deleted and the average is not changed.
* New: pin favourite reviews so they show first (Pin link and bulk action on the Reviews tab).
* New: carousel dots and a "Reviews 1 to 3 of 12" counter, with arrows that stop at the ends.
* New: Auto theme that follows the visitor's light or dark setting.
* New: layouts adapt to the space they are in, so a widget in a narrow sidebar shows one column.
* New: Reviews tab shows the list first, with a stats card (average and 30-day trend, new this month, share link and QR visits, low ratings without a reply), bulk actions, and rating, reply, pinned and sort filters.
* New: weekly summary email at a day and hour you choose, sent only to the addresses you set.
* New: Slack or webhook alerts for new reviews at or under a star rating, with optional 5-star posts.
* New: shortcode, block and Elementor options hide_empty, min_length, pinned_first and dots, and theme="auto".
* Change: review text is cut at a whole word, the empty widget message is shown only to editors, and keyboard and screen reader support is better (Read more, carousel, floating widget).
* Change: share link and QR visits are also counted per month from this version on.

= 1.8.0 =
* Security hardening.
* Fix: the built-in updater now matches this repository's real name, so updates download again.
* Fix: with no reviews yet, the badge, summary bar and floating button no longer show a 5.0 score.
* Fix: Load More pages now use the same date style as the first page.
* Fix: editing a review without a reply, tags, visibility or date keeps the stored values instead of clearing them.
* Fix: changing the business resets the saved Google Maps link, and unused reviewer photos are cleaned up weekly.
* Fix: Maps links on country Google domains (for example google.co.uk) are accepted, and an invalid Place ID gives a clear error.
* New: Bare markup mode for the shortcode (markup="bare"), block and Elementor widget. It prints the same gf-* classes with no plugin CSS, so you can style everything yourself.
* Change: review schema is now switched off on every site, existing ones too, with a one-time notice that explains why (Google ignores review stars a business shows about itself and can treat them as spam). The stars on your pages look the same, and you can turn schema back on in Frontend Design.
* New: "When Google changes a review" setting on the Alerts tab. Update and notify me (default) puts the new wording live and saves the old wording so you can compare or restore it in one click; Ask me first waits for your approval; Notify me only never changes the text. An optional email lists the changes. Reviews you typed in or imported are never changed by a sync, and nothing is ever deleted.
* New: "My site is behind Cloudflare" setting on the Growth tab (off by default). When it is on, the review-us page reads the real visitor address from Cloudflare, but only when the request really comes from Cloudflare's published addresses.
* New: Verified Google badge check. Badges stay as they are; a full SerpApi history import tags any badged review it does not find on Google with "Not found on Google", shows one summary notice, and offers a "Link to Google review" button to fix the match. Reviews that a full import has not checked show "Couldn't check".
* Imports use a temporary folder outside the website folder where the server allows it.

= 1.7.0 =
* New look for the admin screens: soft Google blue, green, yellow and red, rounder cards, gentle shadows and light animation (switched off for people who prefer reduced motion).
* New 3D plugin logo in the admin header and a starburst menu icon.
* The Elementor widget now has full Style controls: block, cards, author name, review text, date, stars, owner reply, summary bar, buttons, carousel arrows and compact badge, plus a Review dates choice.
* The block editor now has Review dates and Extra CSS class settings.
* "Remove from site" now moves a review to a Removed reviews list, where you can see it, restore it, or delete it for good. Syncs and imports still never add removed reviews back.
* Tiny copy buttons for the Place ID, Google Maps link, review link and address, and a tidier layout for those details.

= 1.6.0 =
* Review dates now read like Google (for example "2 months ago"). New Design setting "Review dates": like Google, exact date, or hide. A date that was only a guess is never shown as an exact date.
* The Design tab preview is drawn by the server, so Carousel, List and Compact Rating Badge now look different there. A Refresh preview button with a loading circle was added.
* New Custom CSS box in the Design tab and an optional class="..." and dates="..." on the shortcode, so one page can look different from another.
* Wording: "Delete permanently" is now "Remove from site", because it never deletes anything on Google.

= 1.5.3 =
* The no-API-key question now offers copying the reviews from the browser first, and adding a free API key second, with shorter wording.

= 1.5.2 =
* When no sync API key is saved, Brownie now asks the owner to choose between adding a free SerpApi key or copying the reviews from the browser, instead of stopping or asking for a key.

= 1.5.1 =
* The Place ID Finder link now opens Google's standalone finder page, which has a working search box. Brownie's steps describe how to use it.

= 1.5.0 =
* The first tab is now "Business" and opens first. It shows your connected business as a card, with a simple way to connect (with Brownie or by hand). The separate "Start here" tab is gone.
* A slim setup progress strip stays above the other tabs, with a "Hide setup help" option.
* Each tab has its own "Let Brownie do this" box instead of one big prompt area.
* Settings are grouped in collapsible sections with plain names (fix the business, get reviews from Google automatically, remove data on uninstall, and more).
* The Place ID box now has its own Save and Clear buttons, and warns about the internal 0x... number.
* A business only counts as connected when it has a name and a real Place ID (or a Google review link). Otherwise the card says "Partly connected" and lists what is missing; a saved 0x... ID shows as "Wrong ID".
* Brownie status tools now return a plain next step, and Brownie must ask "Is this your business?" and wait for a yes before saving.

= 1.4.3 =
* Brownie now searches for the business by itself, using your site name and website address, and only asks for a Google Maps link (or business name and city) when it cannot find one clear match.

= 1.4.2 =
* Brownie now gets exact steps for finding the Place ID the way Google documents it (official Place ID Finder, match name and address, verify with a Maps link). The tool refuses the internal 0x... number and tells Brownie where to find the real Place ID. GhIJ Place IDs are accepted as well as ChIJ.

= 1.4.1 =
* Connect with a Google Maps link: paste it in the Brownie chat and Brownie reads the business name, address, rating, review count and Place ID, no API key needed. Brownie may now save these (with a preview and Undo) without an administrator; links must be https Google links.
* New business card at the top of Start here and Connection: shows the business as soon as it is connected, even with no reviews stored.
* Review link: only a real Place ID (starts with ChIJ) builds the Google review link; if none is found a pasted Google review link (g.page) is used. The internal 0x... ID is no longer used for the link.
* Start here: the business step is done when a Maps link, name or Place ID is saved; the review link step needs a working link.

= 1.4.0 =
* New "Start here" tab: a six-step setup checklist with copy-ready Brownie prompts (one full-setup prompt and one per step), plus a "set up by hand" path.
* Brownie: new read tool `gimmefive-setup-status` (11 tools in total) so Brownie can see what is still missing.
* Plain-language wording across all tabs (technical term in brackets), short hints under fields, labels and screen-reader text, scrollable tables on small screens.
* Safer actions: type DELETE to delete all reviews, separate confirm for resetting the visit counter, approve-all confirmation, a Danger zone card for uninstall data removal.
* New manual and imported reviews are no longer pre-ticked as real Google reviews. Status words are now Visible / Hidden / Waiting for approval.
* Design: sticky live preview, colour Reset buttons, shortcode builder fills on load. Gateway: friendlier public message, readable button text colour.

= 1.3.0 =
* Sync: new reviews from the first sync (or older than 14 days) no longer trigger alert emails; failed alert emails retry up to 3 times; more than 5 pending alerts go out as one digest.
* Sync: atomic sync lock, time-limited resumable history import, API keys can be set in wp-config.php (GIMMEFIVE_SERPAPI_KEY, GIMMEFIVE_PLACES_API_KEY), cron events self-heal.
* Reviews: summary rating is cached and refreshed automatically; hand-edited reviews are no longer overwritten by Google syncs; Load More works on cached pages and is cached for 10 minutes.
* Import: large CSV/JSON files import in batches with a Continue step; leftover staged files are cleaned up; spreadsheet guard characters round-trip safely.
* Place ID change: shows how many reviews belong to another place and lets you hide them.
* Gateway: own click counter (one hit per visitor per 30 minutes, bots skipped), real 404 when the gateway is off, automatic rename when the slug matches an existing page.
* Brownie: sync-now cooldown (10 minutes, filter gimmefive_bridge_sync_cooldown), undo of added reviews moves them to Trash, settings tool refuses list values.
* Uninstall: removes all plugin options, transients and (on multisite) every site's data; JSON-LD output is escaped against </script>.

= 1.2.0 =
* Added optional Brownie v2.3.2 Extension Bridge (`includes/class-brownie-bridge.php`) with 10 tools (`gimmefive-status`, `gimmefive-reviews-list`, `gimmefive-review-get`, `gimmefive-review-add`, `gimmefive-review-update`, `gimmefive-review-delete`, `gimmefive-summary-update`, `gimmefive-sync-now`, `gimmefive-settings-get`, `gimmefive-settings-update`), full dry-run previews, expected_old checks, 1-click Undo, and Watchdog URL discovery.
* Added `'ai_agent'` review source support along with `max_rating`, `has_reply`, and `status_filter` repository filters.
* Added an informational Brownie integration card inside Connection & Sync.

= 1.1.0 =
* Added SerpApi sync provider with business search and multi-page full history import.
* Added Google Places API (New) text search and auto-fill for blank business details.
* Renamed CPT to `gimmefive_review` with automatic one-time migration and `[gimmefive_reviews]` primary shortcode.
* Added sorting (`newest`, `highest`, `random`), optional Load More AJAX pagination, loop helper shortcodes, and floating mobile controls.
* Added CSV export backup, on-demand missed-review audit check, bot-filtered gateway clicks, and printable QR counter card.

= 1.0.0 =
* Initial release.
