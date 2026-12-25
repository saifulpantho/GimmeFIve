# GimmeFive design reference

This file lists every class name, CSS variable and data attribute that GimmeFive prints on the front end, and what each one controls. It is written so you can paste the whole file into an AI chat (or hand it to a designer) together with a short description of the look you want, and get CSS back that targets the plugin's markup correctly.

This file is not part of the plugin and is not uploaded to WordPress.

## How to use this with an AI

1. Decide which output you are styling: the styled default (plugin CSS loaded) or bare markup (no plugin CSS, see below).
2. Paste this whole file into the chat, then add something like:

   > Write CSS for the GimmeFive reviews markup described above. The widget uses bare markup, so nothing is styled yet. I want a 3-column grid of white cards with 12px rounded corners, a soft shadow, gold stars and the author's name in bold. Scope every rule under `.gf-wrap.gf-bare` so it does not touch anything else on the page. On screens under 768px use one column.

3. Put the CSS the AI gives you in one of these places:
   - Elementor: the widget's Advanced > Custom CSS box (Elementor Pro), or the page or site Custom CSS.
   - WordPress: Appearance > Customize > Additional CSS, or your child theme's style.css.
   - GimmeFive's own Custom CSS box (Frontend Design tab). Note that this box only prints when the plugin stylesheet loads, so it does nothing for a page that uses bare markup only.

## Two ways to output the reviews

| Mode | How to pick it | What loads |
| --- | --- | --- |
| Styled (default) | Nothing to set | `frontend.css`, the small `frontend.js`, inline CSS variables on the wrapper, your GimmeFive Custom CSS |
| Bare markup | Shortcode `markup="bare"`, block setting Markup > Bare HTML, or Elementor widget Content > Markup > Bare HTML | Only `frontend.js` (Read more, carousel arrows, Load More keep working). No plugin CSS, no inline style attributes |

Bare markup keeps exactly the same elements and class names as the styled output, so the class list below is the same for both. What changes in bare mode:

- The wrapper gets `gf-bare` and loses `gf-theme-*`, `gf-has-shadow` / `gf-no-shadow` and `gf-custom`.
- The wrapper has no `style="--gf-..."` attribute, so the CSS variables below are not set. Use your own values.
- Avatars print as `<img class="gf-avatar" width="40" height="40">` with no inline style.
- Star icons print with `fill="currentColor"`; empty stars also get `fill-opacity="0.25"`, so the rating is readable before you add any CSS. Any CSS `fill` you set overrides this.
- The Elementor Style tab controls for the widget do not apply, because they write to the plugin's classes through the plugin stylesheet's variables.

Known limit: the plugin stylesheet is not scoped to styled widgets only. If the same page also has a styled GimmeFive widget, or the floating reviews widget is turned on (it loads on every page), the plugin CSS loads and also styles the bare widget. Scope your rules under `.gf-wrap.gf-bare` and use enough specificity to win, or turn the floating widget off on that site.

Example shortcode:

```
[gimmefive_reviews layout="grid" columns="3" limit="6" markup="bare" extra_class="my-reviews"]
```

## Markup structure

Grid and list layouts:

```html
<div class="gf-wrap gf-bare gf-layout-grid my-reviews" data-gf-layout="grid" data-gf-columns="3">
  <div class="gf-summary-bar">                     <!-- only when "show header" is on -->
    <div class="gf-summary-left">
      <svg>…Google G…</svg>
      <span class="gf-summary-score">4.8</span>     <!-- score, stars and total only when at least one review exists -->
      <span class="gf-stars" data-rating="5">…5 × svg.gf-star…</span>
      <span class="gf-summary-total">(120 Google reviews)</span>
    </div>
    <a class="gf-cta-btn" href="…">Leave a Review</a>
  </div>

  <div class="gf-items">
    <article class="gf-card">                        <!-- pinned reviews also get gf-card-pinned -->
      <header class="gf-card-head">
        <div class="gf-card-rating">
          <span class="gf-stars" role="img" aria-label="5 out of 5 stars" data-rating="5" data-score="5">
            <svg class="gf-star gf-star-on">…</svg> … <svg class="gf-star gf-star-off">…</svg>
          </span>
        </div>
        <a class="gf-verified-badge gf-verified-link" href="…">…Google G…</a>   <!-- only when the review has a Google link -->
      </header>
      <div class="gf-card-body">
        <p class="gf-review-text">Full text when it is short.</p>
        <!-- long text instead prints: -->
        <p class="gf-review-text gf-text-short">Shortened text...</p>
        <p class="gf-review-text gf-text-full" hidden>Full text</p>
        <button class="gf-read-more" aria-expanded="false" aria-controls="…">Read more</button>
      </div>
      <footer class="gf-card-foot">
        <div class="gf-author-wrap">
          <img class="gf-avatar" …>                 <!-- or <span class="gf-avatar-fallback">A</span> -->
          <div>
            <div class="gf-author-name">Alex Smith</div>
            <time class="gf-review-date" datetime="2026-10-02">2 months ago</time>
          </div>
        </div>
      </footer>
      <div class="gf-owner-reply" id="…" data-gf-fold="1" hidden>   <!-- opened by Read more; not hidden when the review length is 0 -->
        <div class="gf-owner-reply-label">Response from the owner</div>
        <p>Thank you!</p>
      </div>
    </article>
    …
  </div>

  <div class="gf-load-more-wrap">                    <!-- only when Load More is on and there are more pages -->
    <button class="gf-load-more-btn" data-page="1" data-max-pages="3" data-args="…" data-sig="…">Load More Reviews</button>
  </div>
</div>
```

Carousel layout replaces `.gf-items` with:

```html
<div class="gf-carousel-shell">
  <button class="gf-nav-btn gf-nav-prev" aria-label="Previous reviews"><svg>…</svg></button>
  <div class="gf-track" tabindex="0" role="region" aria-label="Customer reviews"> …article.gf-card… </div>
  <button class="gf-nav-btn gf-nav-next" aria-label="Next reviews"><svg>…</svg></button>
</div>
<div class="gf-car-foot">                           <!-- only when dots are on (the default) -->
  <div class="gf-dots" role="group" aria-label="Choose which reviews to show">
    <!-- the script adds one button per page of cards, because the count depends on the width -->
    <button class="gf-dot" aria-current="true"><span class="gf-dot-label">Show reviews 1 to 3</span></button>
  </div>
  <p class="gf-counter" aria-live="polite">Reviews 1 to 3 of 12</p>
</div>
```

The arrows get `disabled` at the first and last cards. In bare mode the dot labels are visible text; in styled mode they are hidden and only screen readers read them.

Part-filled stars (the average, for example 4.6) print one star like this. It needs no CSS to look right:

```html
<svg class="gf-star gf-star-partial" viewBox="0 0 20 20">
  <path class="gf-star-bg" d="…"/>                 <!-- the faded full star -->
  <svg width="12" height="20"><path class="gf-star-fg" d="…"/></svg>   <!-- the filled part, clipped -->
</svg>
```

Badge layout:

```html
<div class="gf-wrap gf-bare gf-layout-badge">
  <div class="gf-badge-card">
    <div class="gf-badge-brand">
      <svg>…Google G…</svg>
      <div>
        <div class="gf-badge-title">Google Rating</div>
        <div class="gf-badge-metrics">
          <strong>4.8</strong> <span class="gf-stars">…</span>
          <span class="gf-badge-count">Based on 120 reviews</span>   <!-- "No reviews yet" when there are none -->
        </div>
        <p class="gf-maps-credit"><a class="gf-maps-link" href="…">View on Google Maps</a></p>
      </div>
    </div>
    <a class="gf-cta-btn" href="…">Review Us</a>
  </div>
</div>
```

No matching reviews: visitors see nothing at all. Logged-in editors see a note that only they can see, with the filters in use:

```html
<div class="gf-wrap gf-layout-grid gf-empty-wrap">
  <p class="gf-empty gf-empty-admin"><strong>Only editors see this:</strong> …</p>
</div>
```

## Class reference

### Wrapper and state

| Class | What it is |
| --- | --- |
| `gf-wrap` | Outer wrapper of every reviews widget. Start every rule here. |
| `gf-bare` | Added in bare markup mode. Use it to scope your own CSS. |
| `gf-layout-grid`, `gf-layout-carousel`, `gf-layout-list`, `gf-layout-badge` | The layout chosen for this widget. |
| `gf-bar-center` | Added when the rating box is set to "All centered". |
| `gf-theme-light`, `gf-theme-dark`, `gf-theme-auto` | Colour theme (styled mode only). Auto follows the visitor's light or dark setting. |
| `gf-has-shadow`, `gf-no-shadow` | Card shadow on or off (styled mode only). |
| `gf-custom` | Present when the GimmeFive Custom CSS box has content (styled mode only). |
| your `extra_class` | Up to three extra classes from the shortcode, block or widget setting. |
| `gf-empty` | Message shown when no reviews match (editors only). |
| `gf-empty-wrap`, `gf-empty-admin` | The wrapper and note of that editors-only message. |
| `gf-sr-only` | Text only screen readers read. Keep it hidden visually in your CSS if you use bare mode. |

### Summary bar (above grid, carousel and list)

| Class | What it is |
| --- | --- |
| `gf-summary-bar` | The whole bar. |
| `gf-summary-left` | Google logo, score, stars and count. |
| `gf-summary-score` | The average score, e.g. 4.8. |
| `gf-summary-total` | "(120 Google reviews)". |
| `gf-cta-btn` | "Leave a Review" link (also the "Review Us" link in the badge). |

### Rating breakdown (under the summary bar, when turned on)

| Class | What it is |
| --- | --- |
| `gf-breakdown` | The whole breakdown box. |
| `gf-breakdown-list` | The list of five rows (`<ul>`). |
| `gf-breakdown-row` | One row; `data-stars` is 5 to 1. |
| `gf-breakdown-label` | "5 stars". |
| `gf-breakdown-bar`, `gf-breakdown-fill` | The bar and its filled part (styled mode). The fill width is set inline in percent. |
| `gf-breakdown-meter` | A `<meter>` (0 to 100) used instead of the bar in bare mode. |
| `gf-breakdown-pct` | "80%". |
| `gf-breakdown-note` | Shown when the site holds fewer reviews than Google counts. |
| `gf-maps-credit`, `gf-maps-link` | The "View on Google Maps" line under the reviews and its link to the business. Without a saved Maps link it only says "Google Maps". Google asks for this credit, so keep it readable. |

### Cards

| Class | What it is |
| --- | --- |
| `gf-items` | Container of the cards in grid and list layouts. Set your grid or flex rules here. |
| `gf-card` | One review (`<article>`). |
| `gf-card-pinned` | Added to a pinned review. |
| `gf-card-head` | First line of a card: stars and the Google logo. |
| `gf-card-foot` | The author block under the review (photo, name and date). |
| `gf-author-wrap` | Avatar plus name and date. |
| `gf-avatar` | Reviewer photo (`<img>`). |
| `gf-avatar-fallback` | Initial letter shown when there is no photo (`<span>`). |
| `gf-author-name` | Reviewer name. |
| `gf-review-date` | Date (`<time>`); has `datetime` only for real dates. |
| `gf-verified-badge` | Small Google logo that links to the review on Google. Shown only when the review has that link. |
| `gf-card-rating` | Holds the stars. |
| `gf-card-body` | Holds the review text and Read more button. |
| `gf-review-text` | Review text paragraph. |
| `gf-text-short`, `gf-text-full` | Short and full versions of a long review; the script swaps them. |
| `gf-read-more` | Read more / Show less button. It opens the full text and the owner's reply together. Its `aria-expanded` is true while they show. |
| `gf-owner-reply` | Owner's reply box. With `data-gf-fold` it is closed until Read more is clicked. |
| `gf-owner-reply-label` | "Response from the owner" label. |
| `gf-mark` | The keyword marked inside review text (`<mark>`) when highlight is on. |
| `gf-card-skeleton`, `gf-sk-line`, `gf-sk-line-short` | Grey placeholder cards while Load More fetches (styled mode only). |
| `gf-live` | Hidden status text that tells screen readers how many reviews Load More added. |

### Stars

| Class | What it is |
| --- | --- |
| `gf-stars` | The row of five star icons, with the readable "4.6 out of 5 stars" label. `data-rating` is the rounded number, `data-score` the exact one. |
| `gf-star` | One star (`<svg>`). Colour it with `fill`. |
| `gf-star-on`, `gf-star-off` | Filled and empty star. |
| `gf-star-partial` | A part-filled star (averages only). |
| `gf-star-bg`, `gf-star-fg` | Inside a part-filled star: the faded star and the filled part. Colour them like `gf-star-off` and `gf-star-on`. |

### Carousel

| Class | What it is |
| --- | --- |
| `gf-carousel-shell` | Holds the arrows and the track. |
| `gf-track` | The scrolling row of cards. Needs `overflow-x: auto` and `display: flex` in bare mode. |
| `gf-nav-btn`, `gf-nav-prev`, `gf-nav-next` | Arrow buttons. They get `disabled` at the ends. |
| `gf-car-foot` | Row under the carousel with the dots and the counter. |
| `gf-dots` | Holds the dots (filled in by the script). |
| `gf-dot` | One dot (`<button>`); the current one has `aria-current="true"`. |
| `gf-dot-label` | The dot's text, such as "Show reviews 1 to 3". |
| `gf-counter` | "Reviews 1 to 3 of 12". |

### Load More

| Class | What it is |
| --- | --- |
| `gf-load-more-wrap` | Holds the button. |
| `gf-load-more-btn` | The button. Its `data-args` and `data-sig` must stay as printed. |

### Badge

| Class | What it is |
| --- | --- |
| `gf-badge-card` | Badge box. |
| `gf-badge-brand` | Logo plus title and metrics. |
| `gf-badge-title` | "Google Rating". |
| `gf-badge-metrics` | Score (`<strong>`), stars and count. |
| `gf-badge-count` | "Based on 120 reviews" or "No reviews yet". |

### Floating widget (always styled, no bare mode)

| Class | What it is |
| --- | --- |
| `gf-floating` | The fixed-position widget. |
| `gf-floating-bottom-left`, `gf-floating-bottom-right` | Corner it sits in. |
| `gf-floating-hide-mobile` | Hidden on small screens. |
| `gf-floating-pill` | The small button with score and stars. |
| `gf-floating-score`, `gf-floating-count`, `gf-stars-inline` | Parts of the pill. |
| `gf-floating-drawer` | The panel that opens. |
| `gf-floating-drawer-head`, `gf-floating-drawer-body`, `gf-floating-drawer-foot` | Its sections. |
| `gf-floating-close` | Close button. |

## CSS variables (styled mode only)

Set on the `.gf-wrap` element from the widget's settings. Override them in your own CSS on `.gf-wrap` (or `.gf-wrap.your-class`) to restyle without touching individual rules.

| Variable | Controls | Default comes from |
| --- | --- | --- |
| `--gf-bg` | Wrapper background | Design tab background colour (dark theme: #111827) |
| `--gf-card-bg` | Card background | Card background colour (dark theme: #1f2937) |
| `--gf-text` | Text colour | Text colour (dark theme: #f3f4f6) |
| `--gf-star` | Filled star colour | Star colour |
| `--gf-star-off` | Empty star colour | #d1d5db (dark theme: #4b5563) |
| `--gf-bg-dark`, `--gf-card-bg-dark`, `--gf-text-dark`, `--gf-star-off-dark` | Colours the Auto theme uses when the visitor prefers dark | #111827, #1f2937, #f3f4f6, #4b5563 |
| `--gf-accent` | Buttons and links | Accent colour |
| `--gf-radius` | Card corner radius | Border radius (px) |
| `--gf-cols` | Number of grid columns | Columns |
| `--gf-float-bottom` | Floating widget distance from the bottom | Floating widget settings |
| `--gf-float-z` | Floating widget stacking order (z-index) | Stacking order on the Design tab (default 9990) |
| `--gf-gap` | Space between carousel cards, used to size each card | Elementor's Gap Between Cards (default 16px) |
| `--gf-btn-text`, `--gf-btn-text-hover` | "Leave a review" button text colour, normal and on hover | Elementor's button Text Color (default #ffffff) |

## Options that change which reviews show

These work the same in styled and bare mode. Each one overrides the Design tab default for one widget.

| Shortcode attribute | Block and Elementor setting | What it does |
| --- | --- | --- |
| `hide_empty="1"` | Hide reviews with no text | Leaves out star-only reviews. |
| `min_length="40"` | Minimum text length | Leaves out reviews shorter than this many characters (0 to 500). |
| `pinned_first="1"` | Pinned reviews first | Pinned reviews come before the chosen sort order. |
| `dots="1"` | Carousel dots | Shows the dots and counter under a carousel. |
| `breakdown="1"` | Rating breakdown bars | Shows the 5 to 1 star bars under the summary bar. |
| `bar_align="center"` | Rating box alignment | Puts the score and the "Leave a Review" button in the middle; `split` keeps the text left and the button right. |
| `maps_link="0"` | Show "View on Google Maps" | Hides the Google Maps link under the reviews; `1` shows it. |
| `highlight="1"` | Highlight the keyword in reviews | With `keyword="..."`, marks the keyword in the text with `<mark class="gf-mark">`. |
| `theme="auto"` | Theme > Auto | Light or dark, following the visitor's setting. |

Words and reviewers to hide are set once on the Design tab and apply to every widget.

## Data attributes

| Attribute | On | Holds |
| --- | --- | --- |
| `data-gf-layout` | `.gf-wrap` | grid, carousel, list or badge |
| `data-gf-columns` | `.gf-wrap` | Column count chosen for this widget. In bare mode use it in selectors, e.g. `.gf-bare[data-gf-columns="3"] .gf-items { grid-template-columns: repeat(3, 1fr); }` |
| `data-gf-ts`, `data-gf-built` | `time.gf-review-date` | Review time and page build time (Unix seconds). The script rewrites "3 days ago" dates when a cached page is over a day old. |
| `data-stars` | `.gf-breakdown-row` | 5 to 1 |
| `data-rating` | `.gf-stars` | Rounded number of stars (0 to 5) |
| `data-score` | `.gf-stars` | Exact rating, for example 4.6 |
| `data-page`, `data-max-pages`, `data-args`, `data-sig` | `.gf-load-more-btn` | Used by the script. Do not change them. |

## Parts the script relies on

The small front-end script finds elements by these classes, so keep them in any markup you build around the plugin: `gf-wrap`, `gf-items`, `gf-card`, `gf-card-body`, `gf-text-short`, `gf-text-full`, `gf-read-more`, `gf-carousel-shell`, `gf-track`, `gf-nav-btn`, `gf-nav-prev`, `gf-nav-next`, `gf-dots`, `gf-counter`, `gf-load-more-btn`, `gf-load-more-wrap`, `gf-floating`, `gf-floating-pill`, `gf-floating-drawer`, `gf-floating-close`.

## Changing the small buttons with custom CSS

From 1.8.8 the plugin protects its own buttons from theme styles. To change one with custom CSS, start the rule with `.gf-wrap` (or `.gf-floating` for the floating widget), for example:

```css
.gf-wrap .gf-read-more { color: #c2185b; }
.gf-wrap .gf-nav-btn { background: #ffffff; }
```

To change the hover look too, repeat the rule with `:hover` added.

## Building your own layout in Elementor (Loop Grid)

For full control over the card layout, skip the GimmeFive widget and use an Elementor Pro Loop Grid:

1. Make a Loop Item template. Inside it, use these shortcodes in Shortcode widgets:
   - `[gimmefive_review_stars]` prints the star row for the current review.
   - `[gimmefive_review_avatar size="48"]` prints the photo or initial.
   - `[gimmefive_review_meta key="author_name"]`; other keys: `review_date`, `review_text`, `owner_reply`, `rating`, `keyword_tags`. Add `raw="1"` to `review_date` for the stored date instead of the formatted one.
   - Or use dynamic tags instead of shortcodes: in any text, heading, number or image setting, open the dynamic tags list and pick from the "GimmeFive Reviews" group: Reviewer name, Review text, Rating (number), Rating (stars), Review date, Owner reply, Reviewer photo (for an Image widget), and, anywhere on the site, Average rating and Review count.
2. Add a Loop Grid widget, choose that template, and under Query set the Query ID to `gimmefive_reviews`. GimmeFive then fills the loop with visible reviews, pinned ones first, using the Design tab filters (no text, short text, hidden words and reviewers). Use `gimmefive_reviews_4star` for 4 and 5 star reviews only, or `gimmefive_reviews_5star` for 5 star reviews only.
3. Style the stars and avatar with the classes above (`gf-stars`, `gf-star-on`, `gf-star-off`, `gf-avatar`, `gf-avatar-fallback`). These shortcodes load the plugin stylesheet.

## Starter CSS for bare markup

A neutral starting point you can paste and then change, or give to an AI along with this file:

```css
.gf-wrap.gf-bare { font: inherit; color: inherit; }
.gf-wrap.gf-bare .gf-items { display: grid; gap: 20px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.gf-wrap.gf-bare.gf-layout-list .gf-items { grid-template-columns: 1fr; }
.gf-wrap.gf-bare .gf-card { padding: 20px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; }
.gf-wrap.gf-bare .gf-card-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.gf-wrap.gf-bare .gf-author-wrap { display: flex; align-items: center; gap: 10px; }
.gf-wrap.gf-bare .gf-avatar, .gf-wrap.gf-bare .gf-avatar-fallback { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
.gf-wrap.gf-bare .gf-avatar-fallback { display: inline-flex; align-items: center; justify-content: center; background: #e5e7eb; font-weight: 600; }
.gf-wrap.gf-bare .gf-author-name { font-weight: 600; }
.gf-wrap.gf-bare .gf-review-date { font-size: 0.85em; opacity: 0.7; }
.gf-wrap.gf-bare .gf-stars { display: inline-flex; gap: 2px; }
.gf-wrap.gf-bare .gf-star-on { fill: #f5b301; fill-opacity: 1; }
.gf-wrap.gf-bare .gf-star-off { fill: #d1d5db; fill-opacity: 1; }
.gf-wrap.gf-bare .gf-read-more { background: none; border: 0; padding: 0; color: inherit; text-decoration: underline; cursor: pointer; }
.gf-wrap.gf-bare .gf-track { display: flex; gap: 20px; overflow-x: auto; scroll-snap-type: x mandatory; }
.gf-wrap.gf-bare .gf-track .gf-card { flex: 0 0 min(320px, 85%); scroll-snap-align: start; }
.gf-wrap.gf-bare .gf-star-fg { fill: #f5b301; fill-opacity: 1; }
.gf-wrap.gf-bare .gf-star-bg { fill: #d1d5db; fill-opacity: 1; }
.gf-wrap.gf-bare .gf-car-foot { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; }
.gf-wrap.gf-bare .gf-dots { display: flex; gap: 6px; }
.gf-wrap.gf-bare .gf-dot { width: 10px; height: 10px; padding: 0; border: 0; border-radius: 50%; background: #d1d5db; cursor: pointer; }
.gf-wrap.gf-bare .gf-dot[aria-current="true"] { background: #111827; }
.gf-wrap.gf-bare .gf-dot-label, .gf-wrap.gf-bare .gf-sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
@media (max-width: 767px) { .gf-wrap.gf-bare .gf-items { grid-template-columns: 1fr; } }
```

## Theme templates (change the markup)

Copy a file from `gimmefive/templates/` to a `gimmefive` folder in your theme and edit the copy. A child theme's copy wins over the parent theme's.

| File | Prints |
| --- | --- |
| `card.php` | One review card. |
| `summary.php` | The summary bar and the rating breakdown. |
| `badge.php` | The compact badge layout. |

Each template sees one array, `$gf`. Every `*_html` value is already escaped HTML; escape anything else you print with `esc_html()` or `esc_attr()`.

`card.php` keys: `review` (the stored review), `args` (widget settings), `bare`, `id`, `card_class`, `author`, `rating`, `text`, `short`, `is_long`, `full_id`, `has_more` (print the Read more button), `more_ids` (what it opens), `reply_folded`, `reply_id`, `reply`, `date_text`, `pinned`, `show_avatar`, `avatar_html`, `date_html`, `badge_html`, `stars_html`, `text_html`, `short_html`, `reply_html`.

`summary.php` keys: `summary`, `args`, `bare`, `google_icon_html`, `has_reviews`, `score_text`, `stars_html`, `total_text`, `write_url`, `breakdown` (rows of `stars`, `count`, `percent`, `label`, `percent_text`), `breakdown_note`.

`badge.php` keys: `summary`, `args`, `bare`, `wrap_class`, `style_attr`, `google_icon_html`, `has_reviews`, `score_text`, `stars_html`, `count`, `count_text`, `link_url`, `credit_html` (the "View on Google Maps" line; print it in your own copy too).

Filters for small changes without a template:

| Filter | Receives | Use it to |
| --- | --- | --- |
| `gimmefive_review_data` | `$review`, `$args` | Change a review's values before its card is built (for example shorten a name). |
| `gimmefive_card_html` | `$html`, `$review`, `$args`, `$gf` | Change or wrap the finished card HTML. |
| `gimmefive_summary_html` | `$html`, `$gf` | Change the finished summary bar HTML. |
| `gimmefive_badge_html` | `$html`, `$gf` | Change the finished badge HTML. |
| `gimmefive_template_path` | `$file`, `$name`, `$plugin_file` | Load a template from somewhere else (must be a readable .php file). |
| `gimmefive_show_floating` | `$show`, `$design` | Show or hide the floating badge on a page. |
