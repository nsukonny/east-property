<?php
/**
 * Bot check on the sign-in and sign-up forms: Yandex SmartCaptcha behind the Moscow proxy, Cloudflare Turnstile elsewhere.
 */

/**
 * Keys of each provider, read from .env.
 *
 * @return array<string,array{site:string,secret:string}>
 */
function core_captcha_keys(): array {
	return array(
		'turnstile'    => array(
			'site'   => core_env( 'TURNSTILE_SITE_KEY' ),
			'secret' => core_env( 'TURNSTILE_SECRET' ),
		),
		'smartcaptcha' => array(
			'site'   => core_env( 'SMARTCAPTCHA_SITE_KEY' ),
			'secret' => core_env( 'SMARTCAPTCHA_SECRET' ),
		),
	);
}

/**
 * Whether a local-only .env flag is on.
 *
 * @param string $name Variable name.
 *
 * @return string Its value, empty outside the local environment.
 */
function core_captcha_local_flag( string $name ): string {
	return 'local' === wp_get_environment_type() ? core_env( $name ) : '';
}

/**
 * Provider for the current request, empty while it is not configured; CAPTCHA_PROVIDER forces one locally.
 *
 * @return string
 */
function core_captcha_provider(): string {
	$forced   = core_captcha_local_flag( 'CAPTCHA_PROVIDER' );
	$provider = in_array( $forced, array( 'turnstile', 'smartcaptcha' ), true )
		? $forced
		: ( core_is_trusted_proxy_request() ? 'smartcaptcha' : 'turnstile' );
	$keys     = core_captcha_keys()[ $provider ];

	return '' !== $keys['site'] && '' !== $keys['secret'] ? $provider : '';
}

/**
 * Provider and site key for the browser of this route; CAPTCHA_VISIBLE=1 puts SmartCaptcha into test mode locally.
 *
 * @return array{provider:string,sitekey:string,visible:bool}
 */
function core_captcha_client(): array {
	$provider = core_captcha_provider();

	$allowed_logins        = array_map( 'trim', explode( ',', ( core_env( 'CAPTCHA_ALLOWED_LOGINS' ) ?? '' ) ) );

	return array(
		'provider'              => $provider,
		'sitekey'               => '' !== $provider ? core_captcha_keys()[ $provider ]['site'] : '',
		'visible'               => '1' === core_captcha_local_flag( 'CAPTCHA_VISIBLE' ),
		'allowed_logins' => $allowed_logins,
	);
}

/**
 * Send the captcha settings of this route; asked by the browser, so the page cache never holds them.
 *
 * @return void
 */
function core_ajax_captcha_config(): void {
	wp_send_json_success( core_captcha_client() );
}

add_action( 'wp_ajax_core_captcha_config', 'core_ajax_captcha_config' );
add_action( 'wp_ajax_nopriv_core_captcha_config', 'core_ajax_captcha_config' );

/**
 * Place the widget renders into, the same for every route so a cached page fits any visitor.
 *
 * @return void
 */
function core_captcha_placeholder(): void {

	if ( core_captcha_allowed_for() ) {
		return;
	}

	foreach ( core_captcha_keys() as $keys ) {
		if ( '' !== $keys['site'] && '' !== $keys['secret'] ) {
			echo '<div class="captcha-widget" data-captcha-widget></div>';

			return;
		}
	}
}

/**
 * Check the token sent with the form by the provider of this request.
 *
 * @param string $action Form action: login, register or reset.
 *
 * @return bool
 */
function core_captcha_verify( string $action ): bool {

	if ( core_captcha_allowed_for() ) {
		return true;
	}

	switch ( core_captcha_provider() ) {
		case 'turnstile':
			return core_turnstile_verify( $action );
		case 'smartcaptcha':
			return core_smartcaptcha_verify();
		default:
			return true;
	}
}

/**
 * Hide captcha for our users and IPs.
 * @return bool
 */
function core_captcha_allowed_for(): bool {
	$allowed_ips_string = core_env( 'CAPTCHA_ALLOWED_IPS' ) ?? '';
	$allowed_ips        = array_map( 'trim', explode( ',', $allowed_ips_string ) );
	$client_ip          = core_lead_client_ip();
	if ( in_array( $client_ip, $allowed_ips, true ) ) {
		return true;
	}

	$allowed_logins_string = core_env( 'CAPTCHA_ALLOWED_LOGINS' ) ?? '';
	$allowed_logins        = array_map( 'trim', explode( ',', $allowed_logins_string ) );
	$current_user          = $_REQUEST['log'] ?? '';
	if ( in_array( $current_user, $allowed_logins, true ) ) {
		return true;
	}

	return false;
}

/**
 * Turnstile siteverify; fails closed.
 *
 * @param string $action Action the widget was rendered with.
 *
 * @return bool
 */
function core_turnstile_verify( string $action ): bool {
	$token = sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) );

	if ( '' === $token || strlen( $token ) > 2048 ) {
		return false;
	}

	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout' => 10,
			'body'    => array(
				'secret'   => core_captcha_keys()['turnstile']['secret'],
				'response' => $token,
			),
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return false;
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), true );

	return is_array( $result )
	       && true === ( $result['success'] ?? false )
	       && $action === ( $result['action'] ?? '' )
	       && wp_parse_url( home_url(), PHP_URL_HOST ) === ( $result['hostname'] ?? '' );
}

/**
 * SmartCaptcha validate; lets the visitor through on a timeout or a 5xx from Yandex, refuses on a 4xx such as a wrong secret.
 *
 * @return bool
 */
function core_smartcaptcha_verify(): bool {
	$token = sanitize_text_field( wp_unslash( $_POST['smart-token'] ?? '' ) );

	if ( '' === $token || strlen( $token ) > 2048 ) {
		return false;
	}

	$response = wp_remote_post(
		'https://smartcaptcha.cloud.yandex.ru/validate',
		array(
			'timeout' => 3,
			'body'    => array(
				'secret' => core_captcha_keys()['smartcaptcha']['secret'],
				'token'  => $token,
				'ip'     => core_lead_client_ip(),
			),
		)
	);

	$code = (int) wp_remote_retrieve_response_code( $response );

	if ( is_wp_error( $response ) || $code >= 500 ) {
		return true;
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), true );

	return 200 === $code
	       && is_array( $result )
	       && 'ok' === ( $result['status'] ?? '' )
	       && wp_parse_url( home_url(), PHP_URL_HOST ) === ( $result['host'] ?? '' );
}
