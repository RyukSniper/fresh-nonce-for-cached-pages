# Fresh Nonce for Cached Pages

A tiny WordPress plugin for a very common, very silent bug: **forms and buttons that stop working on cached pages.**

> **Status:** this generic version is derived from three small fixes running in production on a WooCommerce shop (WP Rocket + Cloudflare). The packaged plugin itself has not yet been tested on a clean install — feedback and issues welcome.

## The problem

Page caches (WP Rocket, LiteSpeed Cache, W3 Total Cache, nginx FastCGI cache, Cloudflare APO...) store the HTML once and serve it for hours or days. Many plugins and themes put a **nonce** in that HTML. WordPress nonces expire after 12–24 hours, so after that:

- the AJAX request is rejected (`403`, `-1`, "security check failed");
- often the JavaScript doesn't handle the error, so the visitor clicks and **nothing happens**;
- guest REST calls made with an old `wp_rest` nonce return `403 rest_cookie_invalid_nonce`, which search engine crawlers see too.

Lowering the cache lifetime only reduces the problem, and excluding pages from the cache costs you performance.

## What the plugin does

1. **Fresh nonce at click time.** When the visitor clicks a registered button, the click is held for a moment, a fresh nonce is fetched from `admin-ajax.php` (POST, never cached), written into the form or button, and the click is replayed. The nonce is fetched in advance when the visitor focuses or hovers the form, so usually there is no delay at all.
   *The original nonce check is not touched or weakened:* the plugin only supplies a valid nonce.
2. **Guest REST reads with a stale nonce.** For logged-out visitors, `GET`/`HEAD` only, and only on the route prefixes you allow, a request with an expired `wp_rest` nonce is treated like a request without a nonce (anonymous). For a guest the nonce protects nothing, since there is no login cookie to defend. Logged-in users keep the normal behaviour.

If anything goes wrong (fetch fails, JS disabled), the original click goes ahead with the page nonce, so the site never behaves worse than without the plugin.

## Built-in profiles

| Profile | For |
|---|---|
| `woocommerce-waitlist` | WooCommerce Waitlist: "Join waitlist" button |
| `razox-login` | Razox theme: AJAX login popup (guests only) |
| REST prefix `yith/wishlist/` | YITH WooCommerce Wishlist REST reads |

A profile is only loaded on pages where its script handle is enqueued, so unused profiles cost nothing.

## Adding your own form

```php
add_filter( 'fncp_profiles', function ( $profiles ) {
	$profiles['my-newsletter'] = array(
		'nonce_action' => 'my_newsletter_nonce',            // the action used by wp_create_nonce()
		'script'       => 'my-newsletter-js',               // only on pages where this handle is enqueued ('' = everywhere)
		'trigger'      => '.my-newsletter button[type="submit"]',
		'warm'         => '.my-newsletter',                 // optional: prefetch on focus/hover
		'target'       => array( 'type' => 'input', 'selector' => 'input[name="_wpnonce"]' ),
		// or: array( 'type' => 'attr', 'name' => 'data-nonce', 'jquery_data' => 'nonce' )
		'guests_only'  => false,
	);
	return $profiles;
} );
```

- `target.type = input`: the nonce is written into the matching inputs inside the trigger's form (or the whole page if the trigger is not in a form).
- `target.type = attr`: the nonce is written into an attribute of the trigger itself; `jquery_data` also updates jQuery's `.data()` cache, which many plugins read instead of the attribute.

The browser only ever sends the **profile id**. The nonce action is chosen on the server from the registered profiles, so the endpoint cannot be used to create nonces for arbitrary actions.

## Allowing guest REST routes

```php
add_filter( 'fncp_rest_guest_routes', function ( $prefixes ) {
	$prefixes[] = 'my-plugin/v1/public/';
	return $prefixes;
} );
```

Only add routes that are meant to be readable by anonymous visitors.

## Other filters

- `fncp_max_age_ms`: how long a fetched nonce is reused in the browser before asking again (default 30 minutes).

## Requirements

WordPress 5.8+, PHP 7.4+. No settings page, no database writes, no external requests.

## Installation

Copy the folder to `wp-content/plugins/` and activate it, or put it in `wp-content/mu-plugins/` with a one-line loader:

```php
<?php require WPMU_PLUGIN_DIR . '/fresh-nonce-for-cached-pages/fresh-nonce-for-cached-pages.php';
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
