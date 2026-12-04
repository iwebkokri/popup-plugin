=== MCC Popup ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show a popup made from an image (with a click-through link) or any shortcode. Works alongside Bricks, Elementor and Advanced Custom Fields (ACF).

== Description ==

Create popups under **Popups > Add New**. Each popup is either:

* **An image** from the Media Library (or from an ACF field), with an optional link. Visitors who click the image go to the linked page. You can upload a separate **desktop image** and **mobile image** (phones under 768px get the mobile one; only the matching image is downloaded). Without a mobile image, the desktop image is used everywhere.
* **A shortcode / HTML** - any shortcode, including `[elementor-template id="123"]`, `[bricks_template id="123"]`, a form plugin shortcode or `[acf field="promo_text"]`.

Settings (one tab each):

* **Trigger & frequency** - after a delay, after scrolling, exit intent, or only when a button is clicked. Show every page view, once per visit, once every N days, or once ever. Optionally stop for good after the image link is clicked.
* **Display rules** - entire site, front page, or selected post types / individual pages (search as you type). Exclude pages or URLs. Logged-in / logged-out only. Desktop / mobile. Start and end date. ACF field condition.
* **Appearance** - position (center, top, bottom, corners); separate **desktop and mobile widths** in px, % of screen or vw, with an optional desktop max width (the popup is never wider than the screen); animation; overlay colour and opacity, optionally different on mobile; close behaviour, rounded corners, background, spacing, extra CSS class. "Mobile" means screens under 768px.

= Turning popups on and off =

Every popup has an **On / Off** switch: in the Popups list (saves instantly), in the popup editor (right-hand box) and as the bulk actions "Turn popup ON / OFF". A popup is live only when it is ON and Published. Turning it OFF keeps all its settings, hides it everywhere (display rules and `[mcc_popup]` shortcodes) and removes its `[mcc_popup_button]` buttons. Admin previews still work while it is OFF.

= Show a popup on one page with a shortcode =

Place `[mcc_popup id="ID"]` in any page, post, Bricks "Shortcode" element or Elementor "Shortcode" widget. The popup is added to that page and opens with its own trigger. The On/Off switch, Published status, schedule, "Who sees it" and ACF condition still apply. The "Show on" / "Never show on" rules do not, because the placement decides where it appears.

= Open a popup from any button =

Link a Bricks / Elementor / block-editor button (or any link or menu item) to `#mcc-popup-ID`, or give the element the CSS class `mcc-popup-open-ID`, or use the shortcode `[mcc_popup_button id="ID"]Open[/mcc_popup_button]`. The exact values are shown in the box on the right of every popup.

To add a "No thanks" button inside a template, give it the CSS class `mcc-popup-close`.

= Compatibility =

* **Bricks** - popups are never printed inside the builder canvas. The popup script is plain JavaScript (Bricks does not load jQuery on the front end). Use `[bricks_template id="123"]` in a Shortcode popup; the editor has a dropdown that inserts it for you. For dynamic data (e.g. `{post_title}`), build the popup as a Bricks template: Bricks renders those tags itself. The Shortcode box deliberately does not expand Bricks tags (see Security).
* **Elementor** - popups are never printed in the editor or preview. Use `[elementor-template id="123"]`; the editor has a dropdown that inserts it for you. The plugin does not run the `the_content` filter, so Elementor never re-renders the current page inside the popup.
* **ACF (free or Pro)** - the popup image can come from an ACF field (on the page being viewed, an Options page, or any ACF context such as `term_5` / `user_2`), so one popup can show a different image per page. The link can come from an ACF Link, URL, Page Link or Post Object field. A display rule can check an ACF field (is empty / not empty / equals / does not equal / contains). The `[acf]` shortcode works inside popups: ACF 6.3+ disables it by default, so a per-popup checkbox enables it for that popup only. You can also attach your own ACF field groups to the Popup post type.
* **Caching plugins** - frequency, device, trigger and end-date logic run in the browser, so full-page caches keep working. If you use "delay JavaScript" in an optimisation plugin, exclude `mcc-popup` / `frontend.js` from it, otherwise timed popups wait for the first user interaction.

= Previewing =

Click **Preview on site** in the popup editor (or in the popups list). Previews ignore display rules and frequency, work for drafts, and are only available to users who can edit popups.

= Security =

* Only **administrators** (`manage_options`) can create, edit, publish, switch on/off or preview popups, because popups appear site-wide. To let Editors manage them: `add_filter( 'mcc_popup/capability', function () { return 'edit_others_posts'; } );`
* Every form, AJAX request and bulk action is protected by WordPress nonces and capability checks.
* All settings are validated on save (allow-lists, number ranges, colour and URL checks) and escaped on output. Links go through `esc_url`, so `javascript:` links are impossible.
* HTML in the Shortcode box is filtered (`wp_kses_post`) unless the user has WordPress's `unfiltered_html` capability (on multisite, only Super Admins).
* The `[acf]` shortcode is switched on only while a popup that opted in is being rendered, never site-wide. ACF still escapes its output.
* Text that lower-level users control (page titles, ACF values, `[mcc_popup_button]` labels) can never inject shortcodes or scripts into a popup.
* Visitors cannot change anything: frequency is stored in their own browser only, and the preview URL does nothing for anyone who cannot edit popups.
* No database queries are hand-written (only WordPress APIs), and every PHP file refuses direct access.

= Developer hooks =

* `mcc_popup/capability` - capability required to manage popups (default `manage_options`).

* `mcc_popup/query_args` - filter the query that loads live popups.
* `mcc_popup/is_builder_context` - return true to suppress popups on a request.
* `mcc_popup/use_autop` - return false to stop wpautop running on Shortcode popups.
* JavaScript: `MCCPopup.open(id)`, `MCCPopup.close(id)`; events `mcc-popup:open` and `mcc-popup:close` on `document`.
* CSS variables on `.mcc-popup`: `--mcc-width`, `--mcc-radius`, `--mcc-bg`, `--mcc-pad`, `--mcc-overlay`, `--mcc-z`.

== Installation ==

1. Upload the `mcc-popup` folder to `/wp-content/plugins/` (or upload the zip under Plugins > Add New > Upload Plugin).
2. Activate **MCC Popup**.
3. Go to **Popups > Add New**, choose Image or Shortcode, set the options and click **Publish**.

== Changelog ==

= 1.0.0 =
* First release.
