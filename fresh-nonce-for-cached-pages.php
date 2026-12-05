<?php
/**
 * Plugin Name:       Fresh Nonce for Cached Pages
 * Plugin URI:        https://github.com/RyukSniper/fresh-nonce-for-cached-pages
 * Description:       Fixes forms and buttons that silently stop working on cached pages because the nonce baked into the cached HTML has expired. Fetches a fresh nonce right before the click, and lets guests read selected REST routes even with a stale wp_rest nonce.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Samuele Corrieri
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fresh-nonce-for-cached-pages
 *
 * @package FreshNonceForCachedPages
 */

defined( 'ABSPATH' ) || exit;

define( 'FNCP_VERSION', '1.0.0' );
define( 'FNCP_AJAX_ACTION', 'fncp_fresh_nonce' );

/**
 * Profiles: one per form/button whose nonce goes stale in the page cache.
 *
 * Keys of each profile:
 * - nonce_action (string, required) Action passed to wp_create_nonce() by the original plugin/theme.
 * - script       (string)  Script handle of the original plugin/theme. The profile is only loaded on
 *                          pages where this handle is enqueued. Empty = every front-end page.
 * - trigger      (string, required) CSS selector of the element whose click sends the request.
 * - warm         (string)  CSS selector: when the visitor focuses/touches/hovers it, the nonce is
 *                          fetched in advance so the click is not delayed.
 * - target       (array, required) Where to write the fresh nonce:
 *                   [ 'type' => 'input', 'selector' => 'input[name="security"]' ]  (searched inside the
 *                   trigger's form, or the whole document if the trigger is not in a form), or
 *                   [ 'type' => 'attr', 'name' => 'data-nonce', 'jquery_data' => 'nonce' ]  (set on the
 *                   trigger element itself; jquery_data also updates jQuery's .data() cache).
 * - guests_only  (bool)    Only serve this profile to logged-out visitors. Default false.
 *
 * @return array<string, array>
 */
function fncp_get_profiles() {
	$defaults = array(
		// WooCommerce Waitlist (Pie Register / pie_wcwl): "Join waitlist" button.
		'woocommerce-waitlist' => array(
			'nonce_action' => 'wcwl-ajax-process-user-request-nonce',
			'script'       => 'wcwl_frontend',
			'trigger'      => 'a.wcwl_control',
			'warm'         => '.wcwl_elements, .wcwl_frontend_wrap',
			'target'       => array(
				'type'        => 'attr',
				'name'        => 'data-nonce',
				'jquery_data' => 'nonce',
			),
			'guests_only'  => false,
		),
		// Razox theme: AJAX login popup in the header.
		'razox-login'          => array(
			'nonce_action' => 'ajax-razox-login-nonce',
			'script'       => 'razox-ajax-login',
			'trigger'      => '.razox-login-form-ajax button[type="submit"]',
			'warm'         => '.razox-login-form-ajax, .site-header-account',
			'target'       => array(
				'type'     => 'input',
				'selector' => 'input[name="security-login"]',
			),
			'guests_only'  => true,
		),
	);

	/**
	 * Filters the fresh-nonce profiles. Add your own, change or unset the built-in ones.
	 *
	 * @param array $profiles Profiles keyed by id.
	 */
	$profiles = apply_filters( 'fncp_profiles', $defaults );

	$clean = array();
	foreach ( (array) $profiles as $id => $p ) {
		$id = sanitize_key( $id );
		if ( '' === $id || ! is_array( $p ) || empty( $p['nonce_action'] ) || empty( $p['trigger'] ) || empty( $p['target']['type'] ) ) {
			continue;
		}
		if ( ! in_array( $p['target']['type'], array( 'input', 'attr' ), true ) ) {
			continue;
		}
		$clean[ $id ] = wp_parse_args(
			$p,
			array(
				'script'      => '',
				'warm'        => '',
				'guests_only' => false,
			)
		);
	}
	return $clean;
}

/**
 * The request comes from a page of this site (defence in depth on top of CORS).
 *
 * @return bool
 */
function fncp_is_same_origin_request() {
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
	if ( '' === $origin ) {
		$origin = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
	}
	if ( '' === $origin ) {
		return true; // Some privacy setups strip both headers; CORS still blocks cross-site reads.
	}
	$host = wp_parse_url( $origin, PHP_URL_HOST );
	foreach ( array( home_url(), site_url() ) as $own ) {
		if ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * AJAX endpoint: returns a fresh nonce for one registered profile.
 * The client only sends the profile id; the nonce action is chosen server-side,
 * so it is impossible to mint nonces for arbitrary actions.
 */
function fncp_ajax_fresh_nonce() {
	nocache_headers();
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );

	if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
		wp_send_json_error( 'method', 405 );
	}
	if ( ! fncp_is_same_origin_request() ) {
		wp_send_json_error( 'origin', 403 );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this endpoint exists because the page nonce is stale.
	$id       = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : '';
	$profiles = fncp_get_profiles();
	if ( ! isset( $profiles[ $id ] ) ) {
		wp_send_json_error( 'profile', 400 );
	}
	if ( $profiles[ $id ]['guests_only'] && is_user_logged_in() ) {
		wp_send_json_error( 'guests_only', 403 );
	}

	wp_send_json_success( array( 'nonce' => wp_create_nonce( $profiles[ $id ]['nonce_action'] ) ) );
}
add_action( 'wp_ajax_' . FNCP_AJAX_ACTION, 'fncp_ajax_fresh_nonce' );
add_action( 'wp_ajax_nopriv_' . FNCP_AJAX_ACTION, 'fncp_ajax_fresh_nonce' );

/**
 * Loads the client script with only the profiles needed on this page.
 * Runs late in the footer so the original scripts are already enqueued.
 */
function fncp_enqueue_client() {
	$active = array();
	foreach ( fncp_get_profiles() as $id => $p ) {
		if ( $p['guests_only'] && is_user_logged_in() ) {
			continue;
		}
		if ( '' !== $p['script'] && ! wp_script_is( $p['script'], 'enqueued' ) && ! wp_script_is( $p['script'], 'done' ) ) {
			continue;
		}
		$active[] = array(
			'id'      => $id,
			'trigger' => (string) $p['trigger'],
			'warm'    => (string) $p['warm'],
			'target'  => array_map( 'strval', (array) $p['target'] ),
		);
	}
	if ( ! $active ) {
		return;
	}

	wp_enqueue_script( 'fncp', plugins_url( 'assets/fresh-nonce.js', __FILE__ ), array(), FNCP_VERSION, true );
	wp_add_inline_script(
		'fncp',
		'window.FNCP = ' . wp_json_encode(
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => FNCP_AJAX_ACTION,
				/**
				 * Filters how long (ms) a fetched nonce is reused before asking again. Default 30 minutes.
				 *
				 * @param int $max_age Milliseconds.
				 */
				'maxAge'   => (int) apply_filters( 'fncp_max_age_ms', 30 * MINUTE_IN_SECONDS * 1000 ),
				'profiles' => $active,
			)
		) . ';',
		'before'
	);
}
add_action( 'wp_footer', 'fncp_enqueue_client', 5 );

/**
 * REST: guests with a stale wp_rest nonce.
 *
 * Cached pages embed the wp_rest nonce of the moment they were cached. Once it expires, read-only
 * REST calls made by guests fail with 403 rest_cookie_invalid_nonce. For a logged-out visitor the
 * nonce protects nothing (there is no login cookie to defend), so for guests, GET/HEAD only, and
 * only on the allowed route prefixes, the request is treated as anonymous, exactly like a request
 * without a nonce. Logged-in users keep the normal WordPress behaviour.
 *
 * @param WP_Error|null|true $result Authentication result.
 * @return WP_Error|null|true
 */
function fncp_rest_guest_stale_nonce( $result ) {
	if ( ! is_wp_error( $result ) || 'rest_cookie_invalid_nonce' !== $result->get_error_code() ) {
		return $result;
	}
	if ( is_user_logged_in() ) {
		return $result;
	}
	$method = strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : '' );
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return $result;
	}

	/**
	 * Filters the REST route prefixes (without leading slash) where guests may ignore a stale nonce.
	 *
	 * @param string[] $prefixes Default: YITH WooCommerce Wishlist.
	 */
	$prefixes = (array) apply_filters( 'fncp_rest_guest_routes', array( 'yith/wishlist/' ) );

	$route = '';
	if ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
		$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
	} elseif ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	$route = ltrim( $route, '/' );

	foreach ( $prefixes as $prefix ) {
		$prefix = ltrim( (string) $prefix, '/' );
		if ( '' !== $prefix && 0 === strpos( $route, $prefix ) ) {
			wp_set_current_user( 0 );
			return true;
		}
	}
	return $result;
}
add_filter( 'rest_authentication_errors', 'fncp_rest_guest_stale_nonce', 110 ); // After rest_cookie_check_errors (100).
