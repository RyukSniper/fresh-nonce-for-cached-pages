=== Fresh Nonce for Cached Pages ===
Tags: cache, nonce, ajax, wp rocket, woocommerce
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fixes buttons and forms that silently stop working on cached pages because the nonce in the cached HTML has expired.

== Description ==

Page caches serve the same HTML for hours or days, but WordPress nonces expire after 12-24 hours. After that, AJAX forms embedded in cached pages fail with 403 / -1 and often nothing visible happens.

This plugin fetches a fresh nonce right before the click (POST to admin-ajax, never cached), writes it into the form or button and replays the click. The original nonce check is not weakened. For guests it also lets read-only REST calls on allowed routes ignore a stale wp_rest nonce.

Built-in support: WooCommerce Waitlist, Razox theme login popup, YITH WooCommerce Wishlist REST reads. Add your own forms with the `fncp_profiles` filter. See README.md for examples.

No settings page, no database writes, no external requests.

== Changelog ==

= 1.0.0 =
* First public release.
