<?php

/**
 * Load template for component.
 *
 * If fine not exists in theme/template-parts, we load it from theme/core/template-parts
 *
 * @param string $template_path The slug name for the generic template.
 * @param array $args The arguments to pass to the template.
 *
 * @return void
 */
function get_component_template( string $template_path, array $args = array() ): void {
	static $resolved = array();

	if ( ! isset( $resolved[ $template_path ] ) ) {
		$candidate = 'template-parts/' . $template_path;
		if ( ! locate_template( $candidate . '.php' ) ) {
			$candidate = 'core/' . $candidate;
			if ( ! locate_template( $candidate . '.php' ) ) {
				$candidate = '';
			}
		}

		$resolved[ $template_path ] = $candidate;
	}

	if ( '' === $resolved[ $template_path ] ) {
		return;
	}

	get_template_part(
		$resolved[ $template_path ],
		null,
		$args
	);
}

/**
 * Reset transient on request reset cache in W3 Total cache
 */
function ep_flush_all_transients(): void {
	global $wpdb;

	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		WHERE option_name LIKE '\_transient\_%'
		   OR option_name LIKE '\_transient\_timeout\_%'
		   OR option_name LIKE '\_site\_transient\_%'
		   OR option_name LIKE '\_site\_transient\_timeout\_%'"
	);

	wp_cache_flush();
}

add_action( 'w3tc_flush_all', 'ep_flush_all_transients', 9999 );

/**
 * Disable wp-admin access for any instead administrator
 */
function restrict_broker_admin_access(): void {
	if ( ! is_user_logged_in() ) {
		return;
	}

	if ( wp_doing_ajax() ) {
		return;
	}

	$user = wp_get_current_user();
	if ( empty( $user->roles ) || ! in_array( 'administrator', (array) $user->roles, true ) ) {
		wp_safe_redirect( core_get_account_page_url() );
		exit;
	}
}

add_action( 'admin_init', 'restrict_broker_admin_access' );

function restrict_wp_login(): void {
	if ( str_contains( $_SERVER['REQUEST_URI'] ?? '', 'wp-login.php' ) ) {
		wp_safe_redirect( core_get_account_page_url() );
		exit;
	}
}

add_action( 'init', 'restrict_wp_login' );

$current_user = wp_get_current_user();
if ( ! $current_user || ! in_array( 'administrator', (array) $current_user->roles, true ) ) {
	add_filter( 'show_admin_bar', '__return_false' );
}

/**
 * Wrapper for home_url. Support polylang.
 *
 * @param string $path
 *
 * @return string
 */
function core_home_url( string $path = '' ): string {
	if ( function_exists( 'pll_home_url' ) ) {
		$path = ltrim( $path, '/' );

		return pll_home_url() . $path;
	}

	return home_url( $path );
}

/**
 * Current language, the default one where the request carries none
 *
 * @return string
 */
function core_get_current_language(): string {
	$current_language = '';

	if ( function_exists( 'pll_current_language' ) ) {
		$current_language = (string) pll_current_language();
	}

	if ( '' === $current_language && function_exists( 'pll_default_language' ) ) {
		$current_language = (string) pll_default_language( 'slug' );
	}

	return '' === $current_language ? 'en' : $current_language;
}

/**
 * Language an url belongs to, empty when it belongs to none of them
 *
 * @param string $url Url or path on this site.
 *
 * @return string
 */
function core_language_from_url( string $url ): string {
	if ( '' === $url || ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_home_url' ) ) {
		return '';
	}

	$path     = trailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$language = '';
	$matched  = 0;

	foreach ( (array) pll_languages_list() as $slug ) {
		$home = trailingslashit( (string) wp_parse_url( pll_home_url( $slug ), PHP_URL_PATH ) );

		if ( str_starts_with( $path, $home ) && strlen( $home ) > $matched ) {
			$language = (string) $slug;
			$matched  = strlen( $home );
		}
	}

	return $language;
}

/**
 * Keep the account area out of every shared cache.
 *
 * The account template serves personal broker data to signed-in visitors and a
 * form carrying a fresh nonce to everyone else, so a copy held by a proxy, a CDN
 * or another visitor's browser is either a leak or an expired nonce that breaks
 * logging in. Matching on the resolved template rather than on a slug keeps this
 * true for every translation of the page.
 *
 * @param string $template Template chosen by the template loader.
 *
 * @return string
 */
function core_never_cache_account( string $template ): string {
	if ( 'page-account.php' !== basename( $template ) ) {
		return $template;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	nocache_headers();

	return $template;
}

add_filter( 'template_include', 'core_never_cache_account' );

/**
 * Run a callback once the response has been sent.
 *
 * Under PHP-FPM the connection is closed first with fastcgi_finish_request(), so
 * the visitor does not wait for the work. Without it (Apache mod_php on the local
 * stand) the callback simply runs at the end of the request.
 *
 * @param callable $callback Work to run.
 *
 * @return void
 */
function core_after_response( callable $callback ): void {
	static $queue = null;

	if ( null === $queue ) {
		$queue = array();

		add_action(
			'shutdown',
			static function () use ( &$queue ) {
				if ( empty( $queue ) ) {
					return;
				}

				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				}

				$jobs  = $queue;
				$queue = array();

				foreach ( $jobs as $job ) {
					$job();
				}
			},
			PHP_INT_MAX
		);
	}

	$queue[] = $callback;
}

/**
 * Placeholder picture from the theme settings, the bundled one when it is not set.
 *
 * @return string
 */
function core_no_image_url(): string {
	$image = function_exists( 'get_field' ) ? get_field( 'no_image', 'option' ) : null;
	$url   = is_array( $image ) ? (string) ( $image['sizes']['large'] ?? $image['url'] ?? '' ) : '';

	return '' !== $url ? $url : THEME_URL . '/assets/img/no-image.jpg';
}

/**
 * Get property price
 *
 * @param $price
 *
 * @return string
 */
function get_price_html( $price ): string {
	return core_format_price( $price );
}

/**
 * Get date for display in handover labels, as a quarter and a year
 *
 * @param $delivery_date
 *
 * @return string
 */
function get_handover_date( $delivery_date ): string {
	$timestamp = $delivery_date ? strtotime( (string) $delivery_date ) : false;
	if ( false === $timestamp ) {
		return '';
	}

	$quarters = array(
		1 => _x( 'Q1', 'handover quarter', 'east-property' ),
		2 => _x( 'Q2', 'handover quarter', 'east-property' ),
		3 => _x( 'Q3', 'handover quarter', 'east-property' ),
		4 => _x( 'Q4', 'handover quarter', 'east-property' ),
	);
	$quarter  = intdiv( (int) wp_date( 'n', $timestamp ) - 1, 3 ) + 1;

	/* translators: 1: quarter, 2: year. */
	$format = _x( '%1$s %2$d', 'handover date', 'east-property' );

	return sprintf( $format, $quarters[ $quarter ], (int) wp_date( 'Y', $timestamp ) );
}