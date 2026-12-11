<?php
/**
 * Account component functions.
 */

use Entities\Estate_User;
use Entities\Property;
use Entities\Unit;

/**
 * Get account page URL.
 *
 * @param array $args Query args.
 *
 * @return string
 */
function core_get_account_page_url( array $args = array() ): string {
	$page = get_page_by_path( 'account' );
	$url  = $page ? get_permalink( $page ) : core_home_url( '/account/' );

	if ( ! empty( $args ) ) {
		$url = add_query_arg( $args, $url );
	}

	return $url;
}

/**
 * Validate redirect URL.
 *
 * @param string $redirect_url Requested redirect URL.
 *
 * @return string
 */
function core_validate_account_redirect_url( string $redirect_url = '' ): string {
	$redirect_url = trim( $redirect_url );

	return wp_validate_redirect( $redirect_url, core_get_account_page_url() );
}

/**
 * Encode messages for redirect query args.
 *
 * @param array $messages Messages list.
 *
 * @return string
 */
function core_encode_account_messages( array $messages ): string {
	$messages = array_filter( array_map( 'sanitize_text_field', $messages ) );

	return rawurlencode( wp_json_encode( array_values( $messages ) ) );
}

/**
 * Redirect back to account page.
 *
 * @param string $action Active page action.
 * @param array $errors Error messages.
 * @param array $notices Success messages.
 * @param array $args Additional query args.
 *
 * @return void
 */
function core_account_redirect(
	string $action,
	array $errors = array(),
	array $notices = array(),
	array $args = array()
): void {
	$query_args = array_merge(
		array(
			'action' => $action,
		),
		$args
	);

	if ( ! empty( $errors ) ) {
		$query_args['status'] = 'error';
		$query_args['error']  = core_encode_account_messages( $errors );
	}

	if ( ! empty( $notices ) ) {
		$query_args['status'] = 'error';
		$query_args['notice'] = core_encode_account_messages( $notices );
	}

	wp_safe_redirect( core_get_account_page_url( $query_args ) );
	exit;
}

/**
 * Get active account tab.
 *
 * @return string
 */
function core_get_account_active_tab(): string {
	$allowed_tabs = array( 'login', 'register', 'units', 'add_unit', 'add_property', 'account', 'projects' );
	$default_tab  = is_user_logged_in() ? 'units' : 'login';
	$tab          = sanitize_key( $_GET['tab'] ?? $default_tab );

	if ( ! in_array( $tab, $allowed_tabs, true ) ) {
		return $default_tab;
	}

	if ( ! is_user_logged_in() && in_array( $tab, array( 'units', 'add_unit', 'account' ), true ) ) {
		return 'login';
	}

	return $tab;
}

/**
 * Get available unit type choices.
 *
 * @return array
 */
function core_get_unit_type_choices(): array {
	$field = function_exists( 'get_field_object' ) ? get_field_object( 'field_694ea57c4ae1f' ) : null;

	if ( ! empty( $field['choices'] ) && is_array( $field['choices'] ) ) {
		return $field['choices'];
	}

	return array(
		'apartment' => __( 'Apartments', 'east-property' ),
		'villa'     => __( 'Villas', 'east-property' ),
		'townhouse' => __( 'Townhouses', 'east-property' ),
		'penthouse' => __( 'Penthouses', 'east-property' ),
		'house'     => __( 'Houses', 'east-property' ),
		'office'    => __( 'Offices', 'east-property' ),
	);
}

/**
 * Statuses an account list can be filtered by, named after the labels on the cards.
 *
 * @return array<string, string>
 */
function core_get_account_status_choices(): array {
	return array(
		'error'    => __( 'Contains an error', 'east-property' ),
		'promoted' => __( 'Promoted', 'east-property' ),
		'waiting'  => __( 'Waiting for approval', 'east-property' ),
	);
}

/**
 * Filters of an account list from the query string, under the `unit_` or `project_` prefix.
 *
 * @param string $list unit or project.
 *
 * @return array<string, string> Values by filter; empty when a filter is not set or not allowed.
 */
function core_get_account_list_filters( string $list ): array {
	$read = static function ( string $name, array $allowed = array() ) use ( $list ): string {
		$value = trim( sanitize_text_field( wp_unslash( $_GET[ $list . '_' . $name ] ?? '' ) ) );

		if ( array() !== $allowed ) {
			return in_array( $value, array_map( 'strval', $allowed ), true ) ? $value : '';
		}

		return 'all' === $value ? '' : mb_substr( $value, 0, 100 );
	};

	if ( 'project' === $list ) {
		$developer = absint( $read( 'developer' ) );

		return array(
			'search'    => $read( 'search' ),
			'location'  => sanitize_title( $read( 'location' ) ),
			'developer' => 0 < $developer ? (string) $developer : '',
			'status'    => $read( 'status', array_keys( core_get_account_status_choices() ) ),
			'sort'      => core_get_listing_sort( $read( 'sort' ) ),
		);
	}

	return array(
		'search'       => $read( 'search' ),
		'listing_type' => $read( 'listing_type', array_keys( core_get_listing_type_choices() ) ),
		'location'     => sanitize_title( $read( 'location' ) ),
		'beds'         => $read( 'beds', wp_list_pluck( get_filter_beds_options()['options'], 'value' ) ),
		'type'         => $read( 'type', array_keys( core_get_unit_type_choices() ) ),
		'status'       => $read( 'status', array_keys( core_get_account_status_choices() ) ),
		'sort'         => core_get_listing_sort( $read( 'sort' ) ),
	);
}

/**
 * Query string of the filters set on an account list.
 *
 * @param string $list unit or project.
 * @param array $filters Filters from core_get_account_list_filters().
 *
 * @return array<string, string>
 */
function core_get_account_filters_query( string $list, array $filters ): array {
	$query = array();

	foreach ( array_filter( $filters, 'strlen' ) as $name => $value ) {
		$query[ $list . '_' . $name ] = $value;
	}

	return $query;
}

/**
 * Locations of a broker's units or projects in one language, with the number of posts in each.
 *
 * Joined from the broker's own posts, so the cost follows their inventory rather than every location on the site.
 *
 * @param string $post_type unit or property.
 * @param int $author_id Broker ID.
 * @param string $language Polylang slug, empty for every language.
 *
 * @return array<string, string> Labels by location slug, sorted by name.
 */
function core_query_account_locations( string $post_type, int $author_id, string $language ): array {
	global $wpdb;

	$language_id   = '' === $language ? 0 : core_language_term_taxonomy_id( $language );
	$language_join = '';
	$params        = array();

	if ( 0 !== $language_id ) {
		$language_join = "JOIN {$wpdb->term_relationships} tr_l ON tr_l.object_id = p.ID AND tr_l.term_taxonomy_id = %d";
		$params[]      = $language_id;
	}

	$params[] = $post_type;
	$params[] = $author_id;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT STRAIGHT_JOIN t.slug, MIN( t.name ) AS name, COUNT( DISTINCT p.ID ) AS posts
			FROM {$wpdb->posts} p
				{$language_join}
				JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'location'
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE p.post_type = %s AND p.post_author = %d
			GROUP BY t.slug
			ORDER BY name",
			$params
		)
	);

	$locations = array();
	foreach ( (array) $rows as $row ) {
		$locations[ $row->slug ] = html_entity_decode( $row->name,
				ENT_QUOTES | ENT_HTML5,
				'UTF-8' ) . ' (' . (int) $row->posts . ')';
	}

	return $locations;
}

/**
 * Developers of a broker's projects in one language, with the number of projects of each.
 *
 * Joined from the broker's own projects, so the cost follows their inventory rather than every developer relation on the site.
 *
 * @param int $author_id Broker ID.
 * @param string $language Polylang slug, empty for every language.
 *
 * @return array<int, string> Labels by developer ID, sorted by name.
 */
function core_query_account_developers( int $author_id, string $language ): array {
	global $wpdb;

	$language_id   = '' === $language ? 0 : core_language_term_taxonomy_id( $language );
	$language_join = '';
	$params        = array();

	if ( 0 !== $language_id ) {
		$language_join = "JOIN {$wpdb->term_relationships} tr_l ON tr_l.object_id = p.ID AND tr_l.term_taxonomy_id = %d";
		$params[]      = $language_id;
	}

	$params[] = $author_id;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT STRAIGHT_JOIN d.ID, d.post_title, COUNT(*) AS posts
			FROM {$wpdb->posts} p
				{$language_join}
				JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'developer_rel'
				JOIN {$wpdb->posts} d ON d.ID = CAST( pm.meta_value AS UNSIGNED ) AND d.post_type = 'developers'
			WHERE p.post_type = 'property' AND p.post_author = %d
			GROUP BY d.ID, d.post_title
			ORDER BY d.post_title",
			$params
		)
	);

	$developers = array();
	foreach ( (array) $rows as $row ) {
		$developers[ (int) $row->ID ] = html_entity_decode( $row->post_title,
				ENT_QUOTES | ENT_HTML5,
				'UTF-8' ) . ' (' . (int) $row->posts . ')';
	}

	return $developers;
}

/**
 * Arguments of the account/list-filters template for one account list.
 *
 * Choices use `all` for "any": the dropdown script falls back to the option text when a value is empty.
 *
 * @param string $list unit or project.
 * @param array $filters Filters from core_get_account_list_filters().
 * @param array $options Labels by value under `locations`, and `developers` for projects.
 * @param array $keep Query string of the other list's filters, carried over on submit.
 *
 * @return array
 */
function core_get_account_filters_form( string $list, array $filters, array $options, array $keep ): array {
	$tab      = 'project' === $list ? 'projects' : 'units';
	$location = array( 'all' => __( 'Any Locations', 'east-property' ) ) + ( $options['locations'] ?? array() );
	$status   = array( 'all' => __( 'All', 'east-property' ) ) + core_get_account_status_choices();

	if ( 'project' === $list ) {
		$fields = array(
			'location'  => $location,
			'developer' => array(
				               'all' => __( 'Any Developers',
					               'east-property' ),
			               ) + ( $options['developers'] ?? array() ),
			'status'    => $status,
		);
	} else {
		$beds = array( 'all' => __( 'Any bedrooms', 'east-property' ) );
		foreach ( get_filter_beds_options()['options'] as $option ) {
			$beds[ $option['value'] ] = 'studio' === $option['value']
				? $option['label']
				/* translators: %s: number of bedrooms, "7+" for the last option. */
				: sprintf( _n( '%s bedroom', '%s bedrooms', (int) $option['value'], 'east-property' ),
					$option['label'] );
		}

		$types = array( 'all' => __( 'All unit types', 'east-property' ) );
		foreach ( array_keys( core_get_unit_type_choices() ) as $type ) {
			$types[ $type ] = core_property_choice_label( (string) $type );
		}

		$fields = array(
			'listing_type' => array(
				                  'all' => __( 'All listing types',
					                  'east-property' ),
			                  ) + core_get_listing_type_choices(),
			'location'     => $location,
			'beds'         => $beds,
			'type'         => $types,
			'status'       => $status,
		);
	}

	$form = array(
		'tab'       => $tab,
		'search'    => array(
			'name'        => $list . '_search',
			'value'       => $filters['search'] ?? '',
			'placeholder' => 'project' === $list ? __( 'Name or ID', 'east-property' ) : __( 'Name, project or ID',
				'east-property' ),
		),
		'fields'    => array(),
		'keep'      => $keep,
		'sort'      => array(
			'name'  => $list . '_sort',
			'value' => $filters['sort'] ?? '',
		),
		'reset_url' => array() === core_get_account_filters_query( $list, $filters )
			? ''
			: add_query_arg( array_merge( array( 'tab' => $tab ), $keep ), core_home_url( '/account/' ) ),
	);

	foreach ( $fields as $name => $items ) {
		$form['fields'][] = array(
			'name'  => $list . '_' . $name,
			'value' => '' === ( $filters[ $name ] ?? '' ) ? 'all' : $filters[ $name ],
			'items' => $items,
		);
	}

	return $form;
}

/**
 * Get favorite units
 *
 * @param int $limit Items per page.
 * @param string $sort Sort order from core_get_listing_sort(), empty for the default one.
 *
 * @return array
 */
function core_get_current_user_favorite_units( int $limit = PROPERTIES_PER_PAGE, string $sort = '' ): array {
	if ( ! is_user_logged_in() ) {
		return array(
			'items' => array(),
			'total' => 0,
		);
	}

	$favorite_unit_ids = get_user_meta( get_current_user_id(), 'favorite_units', true );
	if ( empty( $favorite_unit_ids ) ) {
		return array(
			'items' => array(),
			'total' => 0,
		);
	}

	return get_units(
		'',
		$limit,
		array(
			'unit_ids'       => array_values( $favorite_unit_ids ),
			'specifications' => true,
			'galleries'      => true,
			'no_cache'       => true,
			'sort'           => $sort,
		)
	);
}

/**
 * Get properties created by current user.
 *
 * @param int $limit
 *
 * @return array
 */
function core_get_current_user_properties( int $limit = PROPERTIES_PER_PAGE ): array {
	if ( ! is_user_logged_in() ) {
		return array(
			'items' => array(),
			'total' => 0,
		);
	}

	$user_properties = get_properties( $limit, true, array(
		'author_id'      => get_current_user_id(),
		'specifications' => true,
		'galleries'      => true,
	) );

	return array(
		'items' => $user_properties['items'],
		'total' => $user_properties['total'],
	);
}

/**
 * Build unique username from provided base.
 *
 * @param string $base Username base.
 *
 * @return string
 */
function core_build_unique_username( string $base ): string {
	$base = sanitize_user( $base, true );
	if ( empty( $base ) ) {
		$base = 'user';
	}

	$username = $base;
	$index    = 1;
	while ( username_exists( $username ) ) {
		++ $index;
		$username = $base . $index;
	}

	return $username;
}

/**
 * Resolve user login value from username or email.
 *
 * @param string $user_login Username or email.
 *
 * @return string
 */
function core_resolve_user_login( string $user_login ): string {
	if ( is_email( $user_login ) ) {
		$user = get_user_by( 'email', $user_login );
		if ( $user ) {
			return (string) $user->user_login;
		}
	}

	return $user_login;
}

/**
 * Handle frontend login.
 *
 * @return void
 */
function core_handle_account_login(): void {
	$nonce = $_POST['core_account_login_nonce'] ?? '';
	if ( ! wp_verify_nonce( $nonce, 'core_account_login' ) ) {
		show_notify_error( 'account', 'security_error' );
	}

	if ( ! core_captcha_verify( 'login' ) ) {
		show_notify_error( 'account', 'captcha_error' );
	}

	$user_login = sanitize_text_field( wp_unslash( $_POST['log'] ?? '' ) );
	$password   = (string) wp_unslash( $_POST['pwd'] ?? '' );
	$remember   = ! empty( $_POST['rememberme'] );

	if ( empty( $user_login ) || empty( $password ) ) {
		show_notify_error( 'account', 'credentials_empty' );
	}

	$user = wp_signon(
		array(
			'user_login'    => core_resolve_user_login( $user_login ),
			'user_password' => $password,
			'remember'      => $remember,
		),
		is_ssl()
	);

	if ( is_wp_error( $user ) ) {
		show_notify_error( 'account', 'error', $user->get_error_message() );
	}

	$redirect_to = core_validate_account_redirect_url( sanitize_text_field( wp_unslash( $_POST['redirect_to'] ?? '' ) ) );

	wp_safe_redirect( $redirect_to );
	exit;
}

add_action( 'admin_post_nopriv_core_account_login', 'core_handle_account_login' );
add_action( 'admin_post_core_account_login', 'core_handle_account_login' );

/**
 * Logout user from account
 *
 * @return void
 */
function init_logout(): void {
	if ( isset( $_GET['logout'] ) ) {
		wp_logout();
		wp_safe_redirect( core_get_account_page_url() );
		exit;
	}
}

add_action( 'init', 'init_logout' );

/**
 * Reset password for user
 *
 * @return void
 */
function reset_user_password_handler(): void {
	$nonce = $_POST['_wpnonce'] ?? '';
	if ( ! wp_verify_nonce( $nonce, 'upd_account_passwd' ) ) {
		show_notify_error( 'account', 'security_error' );
	}

	$user_id = $_POST['user_id'] ? (int) $_POST['user_id'] : 0;
	$key     = $_POST['key'] ?? '';
	if ( empty( $user_id ) || empty( $key ) ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	$valid_key = check_password_reset_key( $key, $user->user_login );
	if ( is_wp_error( $valid_key ) ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	$password        = (string) wp_unslash( $_POST['password'] ?? '' );
	$repeat_password = (string) wp_unslash( $_POST['repeat_password'] ?? '' );

	$reset_link_path = 'reset-password/?key=' . $key . '&login=' . $user->user_login;
	if ( empty( $password ) || strlen( $password ) < 8 ) {
		show_notify_error( $reset_link_path, 'password_length' );
	}

	if ( $password !== $repeat_password ) {
		show_notify_error( $reset_link_path, 'password_mismatch' );
	}

	reset_password( $user, $password );

	show_notify_success( 'account', 'password_updated' );
}

add_action( 'admin_post_nopriv_reset_user_password', 'reset_user_password_handler' );
add_action( 'admin_post_reset_user_password', 'reset_user_password_handler' );

/**
 * Handle frontend registration.
 *
 * @return void
 */
function core_handle_account_register(): void {
	$nonce = $_POST['core_account_register_nonce'] ?? '';
	if ( ! wp_verify_nonce( $nonce, 'core_account_register' ) ) {
		show_notify_error( 'account?tab=register', 'security_error' );
	}

	if ( ! core_captcha_verify( 'register' ) ) {
		show_notify_error( 'account?tab=register', 'captcha_error' );
	}

	$raw_first_name = (string) wp_unslash( $_POST['first_name'] ?? '' );
	if ( mb_strlen( $raw_first_name ) > 80 || ! preg_match( "/^[\p{L}\p{M}][\p{L}\p{M} '\x{2019}\-]*$/u", $raw_first_name ) ) {
		show_notify_error( 'account?tab=register', 'security_error' );
	}

	$email         = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
	$password      = (string) wp_unslash( $_POST['user_password'] ?? '' );
	$first_name    = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
	$phone_number  = sanitize_text_field( wp_unslash( $_POST['phone_number'] ?? '' ) );
	$agency_id     = absint( $_POST['agency_id'] ?? 0 );
	$user_role     = sanitize_text_field( wp_unslash( $_POST['user_role'] ?? '' ) );
	$allowed_roles = get_existing_user_roles();
	if ( ! isset( $allowed_roles[ $user_role ] ) ) {
		$user_role = array_key_first( $allowed_roles );
	}

	if ( empty( $email ) || ! is_email( $email ) || strlen( $password ) < 8 ) {
		show_notify_error( 'account?tab=register', 'required_fields' );
	}

	if ( email_exists( $email ) ) {
		show_notify_error( 'account?tab=register', 'email_exists' );
	}

	$user_login   = core_build_unique_username( current( explode( '@', $email ) ) );
	$display_name = trim( $first_name );
	if ( empty( $display_name ) ) {
		$display_name = $user_login;
	}

	$user_id = wp_insert_user(
		array(
			'user_login'   => $user_login,
			'user_pass'    => $password,
			'user_email'   => $email,
			'first_name'   => $first_name,
			'display_name' => $display_name,
			'role'         => $user_role,
		)
	);

	if ( is_wp_error( $user_id ) ) {
		show_notify_error( 'account?tab=register', 'error', $user_id->get_error_message() );
	}

	wp_set_current_user( (int) $user_id );
	wp_set_auth_cookie( (int) $user_id );

	$estate_user = new Estate_User( $user_id );
	$estate_user->update_phones( $phone_number );

	if ( 'broker' === $user_role ) {
		$estate_user->register_broker();
		$estate_user->update_whatsapp( $phone_number );

		update_field( 'agency', $agency_id, 'user_' . $user_id );
	}

	$redirect_to = $_POST['redirect_to'] ?? 'account';
	$user        = get_user_by( 'id', $user_id );

	send_email_verification_token( $user );

	show_notify_success( $redirect_to, 'profile_created' );
}

add_action( 'admin_post_nopriv_core_account_register', 'core_handle_account_register' );
add_action( 'admin_post_core_account_register', 'core_handle_account_register' );

/**
 * Give every translation the slug of the default language.
 *
 * A title in Cyrillic turns into a percent encoded slug, so a Russian unit ends
 * up at /ru/property/.../%d0%ba%d0%b2%d0%b0.... Reusing the English slug keeps
 * the URL readable and identical across locales.
 *
 * Call after pll_save_post_translations(): the language has to be set before the
 * slug, or wp_unique_post_slug() treats the other translation as a clash and
 * appends -2.
 *
 * @param array $translations Language slug => post ID.
 *
 * @return void
 */
function core_sync_translation_slugs( array $translations ): void {
	if ( count( $translations ) < 2 || ! function_exists( 'pll_default_language' ) ) {
		return;
	}

	$default = (string) pll_default_language( 'slug' );
	if ( '' === $default || empty( $translations[ $default ] ) ) {
		return;
	}

	$source_id   = (int) $translations[ $default ];
	$source_post = get_post( $source_id );
	if ( ! $source_post ) {
		return;
	}

	// A draft has no slug yet: WordPress derives one only on publish, and a title
	// in Cyrillic becomes a percent encoded slug at that point. Settle it now from
	// the default language title so the URL never carries encoded characters.
	$slug = $source_post->post_name;
	if ( '' === $slug ) {
		$slug = wp_unique_post_slug(
			sanitize_title( $source_post->post_title ),
			$source_id,
			$source_post->post_status,
			$source_post->post_type,
			$source_post->post_parent
		);
	}

	if ( '' === $slug ) {
		return;
	}

	foreach ( $translations as $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || $post->post_name === $slug ) {
			continue;
		}

		// The language is already assigned, so wp_unique_post_slug() lets the
		// translations share one slug instead of appending -2.
		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $slug,
			)
		);
	}
}

/**
 * Whether a language tab of the account forms was filled in: a tab without a title is skipped.
 *
 * @param string $slug Language slug, the key of the submitted fields.
 * @param string $title_key Name of the title field in that language.
 *
 * @return bool
 */
function core_is_translation_filled( string $slug, string $title_key ): bool {
	return '' !== trim( sanitize_text_field( wp_unslash( $_POST[ $slug ][ $title_key ] ?? '' ) ) );
}

/**
 * Handle frontend unit creation.
 *
 * @return void
 */
function account_create_unit(): void {
	if ( ! isset( $_POST['action'] ) || 'create_unit' !== $_POST['action'] ) {
		return;
	}

	$current_user = wp_get_current_user();
	if ( ! $current_user || ! $current_user->exists() ) {
		return;
	}
	//get user roles
	$current_user_roles = $current_user->roles ?? array();
	if ( ! in_array( 'broker', $current_user_roles, true )
	     && ! in_array( 'administrator', $current_user_roles, true ) ) {
		show_notify_error( 'account', 'permission_denied' );
	}

	$nonce = $_POST['_wpnonce'] ?? '';
	if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) || ! wp_verify_nonce(
			$nonce,
			'account_create_unit_nonce'
		) ) {
		show_notify_error( 'account', 'security_error' );
	}

	$final_image_selection_json = $_POST['final_image_selection'] ?? '';

	$languages = array_filter(
		get_all_languages(),
		static fn( $language ) => core_is_translation_filled( $language['slug'], 'unit_title' )
	);

	if ( empty( $languages ) ) {
		core_account_redirect( 'add_unit', array( __( 'Unit title is required.', 'east-property' ) ) );
	}

	$unit_translations = array();
	foreach ( $languages as $language ) {
		$unit_id = update_unit_translation( $language, $_POST[ $language['slug'] ] );
		if ( is_wp_error( $unit_id ) ) {
			core_account_redirect( 'add_unit', array( $unit_id->get_error_message() ) );
		}

		$property_id           = absint( $_POST[ $language['slug'] ]['property_id'] ?? 0 );
		$final_image_selection = ! empty( $final_image_selection_json ) ? json_decode(
			wp_unslash( $final_image_selection_json ),
			true
		) : array();
		$gallery_thumbs_ids    = array();
		if ( ! empty( $final_image_selection['fullOrder'] ) ) {
			$gallery_thumbs_ids = array_merge(
				$gallery_thumbs_ids,
				array_map( 'absint', $final_image_selection['fullOrder'] )
			);
		}

		if ( ! empty( $_POST['user_thumbnails_ids'] ) ) {
			$exploded_ids = explode( ',', $_POST['user_thumbnails_ids'] );
			foreach ( $exploded_ids as $user_thumbnails_id ) {
				$user_thumbnails_id = absint( $user_thumbnails_id );
				if ( ! in_array( $user_thumbnails_id, $gallery_thumbs_ids, true ) ) {
					$gallery_thumbs_ids[] = $user_thumbnails_id;
				}
			}
		}

		$gallery_thumbs_ids = array_unique( $gallery_thumbs_ids );
		$gallery_thumbs_ids = array_values( array_filter( $gallery_thumbs_ids, fn( $value ) => $value !== 0 ) );

		if ( empty( $gallery_thumbs_ids ) ) {
			$property           = new Property( $property_id );
			$gallery_thumbs_ids = $property->get_random_gallery_ids();
		}
		update_field( 'gallery', $gallery_thumbs_ids, $unit_id );

		if ( ! isset( $location_terms ) ) {
			$location_terms = wp_get_post_terms( $property_id, 'location', array( 'fields' => 'ids' ) );
		}

		if ( ! is_wp_error( $location_terms ) && ! empty( $location_terms ) ) {
			wp_set_post_terms( $unit_id, $location_terms, 'location', false );
		}

		delete_post_meta( $unit_id, 'auto_approve_errors' );
		delete_post_meta( $unit_id, 'is_wait_user_actions' );

		core_refresh_units_count( $property_id );

		$unit_translations[ $language['slug'] ] = $unit_id;
	}

	if ( count( $unit_translations ) > 1 ) {
		pll_save_post_translations( $unit_translations );
	}

	core_sync_translation_slugs( $unit_translations );
	wp_cache_set_last_changed( 'units_listings' );

	show_notify_success( 'account', 'property_added' );
}

/**
 * Room counter as the broker left it, empty when nothing was picked
 *
 * @param mixed $value
 *
 * @return string|int
 */
function core_optional_room_count( mixed $value ): string|int {
	return '' === trim( (string) $value ) ? '' : max( 0, (int) $value );
}

/**
 * Insert or update unit translation for the given language.
 *
 * @param mixed $language
 * @param array $unit_data
 *
 * @return int|WP_Error
 */
function update_unit_translation( mixed $language, array $unit_data ): int|WP_Error {
	$title       = sanitize_text_field( wp_unslash( $unit_data['unit_title'] ?? '' ) );
	$property_id = absint( $_POST[ $language['slug'] ]['property_id'] ?? 0 );
	$price       = absint( $unit_data['price'] ?? 0 );
	$area_size   = round( abs( (float) ( $unit_data['area'] ?? 0 ) ), 2 );
	$unit_type   = sanitize_text_field( wp_unslash( $unit_data['unit_type'] ?? '' ) );

	$description  = wp_kses_post( wp_unslash( $unit_data['description'] ?? '' ) );
	$listing_type = core_sanitize_listing_type(
		sanitize_text_field( wp_unslash( $unit_data['listing_type'] ?? '' ) )
	);

	// The original price and the discount off it only make sense for a distress deal.
	$original_price = 'distress' === $listing_type ? absint( $unit_data['original_price'] ?? 0 ) : 0;
	$discount       = 0;
	if ( 'distress' === $listing_type ) {
		if ( 0 >= $price || $original_price <= $price ) {
			return new WP_Error(
				'invalid_original_price',
				__( 'A distress listing needs an original price higher than the asking price.', 'east-property' )
			);
		}

		// Keep in sync with discountPercent() in submit-unit.js.
		$discount = (int) round( ( ( $original_price - $price ) / $original_price ) * 100 );
	}

	$price_per_sqft = absint( $unit_data['price_per_square'] ?? 0 );
	$bedrooms       = 'office' === $unit_type ? '' : core_optional_room_count( $unit_data['bedrooms'] ?? '' );
	$bathrooms      = core_optional_room_count( $unit_data['bathrooms'] ?? '' );

	if ( ! empty( $unit_data['unit_id'] ) ) {
		$unit_id = absint( $unit_data['unit_id'] );
		$unit    = new Unit( $unit_id );
		if ( ! $unit->exists() ) {
			core_account_redirect( 'add_unit', array( __( 'Unit not found.', 'east-property' ) ) );
		}

		wp_update_post(
			array(
				'ID'           => $unit_id,
				'post_title'   => $title,
				'post_content' => wp_slash( $description ),
				'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description ), 30, '...' ),
				'post_status'  => apply_filters( 'core_frontend_unit_status', 'draft' ),
			)
		);
	} else {
		$unit_id = wp_insert_post(
			array(
				'post_type'    => 'unit',
				'post_status'  => apply_filters( 'core_frontend_unit_status', 'draft' ),
				'post_title'   => $title,
				'post_content' => wp_slash( $description ),
				'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description ), 30, '...' ),
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( function_exists( 'pll_set_post_language' ) ) {
			pll_set_post_language( $unit_id, $language['slug'] );
		}
	}

	if ( is_wp_error( $unit_id ) ) {
		return $unit_id;
	}

	if ( $property_id > 0 ) {
		update_field( 'property', $property_id, $unit_id );
	}

	update_field( 'broker', get_current_user_id(), $unit_id );
	update_field( 'listing_type', $listing_type, $unit_id );
	update_field( 'unit_type', $unit_type, $unit_id );
	update_field( 'price', $price, $unit_id );
	update_field( 'original_price', $original_price, $unit_id );
	update_field( 'discount', $discount, $unit_id );
	update_field( 'price_per_square_foot', $price_per_sqft, $unit_id );
	update_field( 'bedrooms', $bedrooms, $unit_id );
	update_field( 'bathrooms', $bathrooms, $unit_id );
	update_field( 'area_size', $area_size, $unit_id );

	return $unit_id;
}

add_action( 'init', 'account_create_unit' );

/**
 * Validate one language's worth of submitted property data.
 *
 * Shared fields repeat in every language, so the caller deduplicates. Errors on
 * the two per-language fields name the language they belong to.
 *
 * @param array $property_data Submitted values for one language.
 * @param array $language Language definition from get_all_languages().
 * @param bool $name_language Whether to point at the language in per-language errors.
 *
 * @return array List of error messages.
 */
function core_validate_property_translation(
	array $property_data,
	array $language,
	bool $name_language = false
): array {
	$errors   = array();
	$suffix   = $name_language ? ' (' . $language['name'] . ')' : '';
	$required = array(
		'title'       => __( 'Property title is required.', 'east-property' ) . $suffix,
		'description' => __( 'Property description is required.', 'east-property' ) . $suffix,
	);

	foreach ( $required as $field => $message ) {
		if ( '' === trim( (string) ( $property_data[ $field ] ?? '' ) ) ) {
			$errors[] = $message;
		}
	}

	$shared = array(
		'latitude'       => __( 'Latitude is required.', 'east-property' ),
		'longitude'      => __( 'Longitude is required.', 'east-property' ),
		'location_id'    => __( 'Please select a valid location.', 'east-property' ),
		'ownership_type' => __( 'Please select a valid ownership type.', 'east-property' ),
		'property_types' => __( 'Please select a valid property type.', 'east-property' ),
	);

	foreach ( $shared as $field => $message ) {
		if ( '' === trim( (string) ( $property_data[ $field ] ?? '' ) ) ) {
			$errors[] = $message;
		}
	}

	$country_id  = absint( $property_data['country_id'] ?? 0 );
	$location_id = absint( $property_data['location_id'] ?? 0 );
	if ( $country_id < 1 || ! core_location_is_country( $country_id ) ) {
		$errors[] = __( 'Please select a valid country.', 'east-property' );
	} else if ( $location_id > 0 && ( $location_id === $country_id || core_location_country( $location_id ) !== $country_id ) ) {
		$errors[] = $shared['location_id'];
	}

	return $errors;
}

/**
 * Locations of the country picked in the project form.
 *
 * @return void
 */
function core_ajax_account_locations(): void {
	check_ajax_referer( 'get_filtered_properties' );

	if ( ! is_user_logged_in() ) {
		wp_send_json_error( null, 403 );
	}

	$options = array();

	foreach ( core_country_location_choices( absint( $_POST['country_id'] ?? 0 ) ) as $id => $name ) {
		$options[] = array(
			'id'   => $id,
			'name' => $name,
		);
	}

	wp_send_json_success( array( 'options' => $options ) );
}

add_action( 'wp_ajax_core_account_locations', 'core_ajax_account_locations' );

/**
 * Insert or update the property translation for the given language.
 *
 * @param mixed $language Language definition from get_all_languages().
 * @param array $property_data Submitted values for that language.
 *
 * @return int|WP_Error
 */
function update_property_translation( mixed $language, array $property_data ): int|WP_Error {
	$title          = sanitize_text_field( wp_unslash( $property_data['title'] ?? '' ) );
	$description    = wp_kses_post( wp_unslash( $property_data['description'] ?? '' ) );
	$latitude       = sanitize_text_field( wp_unslash( $property_data['latitude'] ?? '' ) );
	$longitude      = sanitize_text_field( wp_unslash( $property_data['longitude'] ?? '' ) );
	$developer_id   = absint( $property_data['developer_id'] ?? 0 );
	$ownership_type = sanitize_text_field( wp_unslash( $property_data['ownership_type'] ?? '' ) );
	$property_types = sanitize_text_field( wp_unslash( $property_data['property_types'] ?? '' ) );
	$delivery_date  = sanitize_text_field( wp_unslash( $property_data['delivery_date'] ?? '' ) );
	$is_completed   = ! empty( $property_data['is_completed'] );

	if ( $is_completed || empty( $delivery_date ) ) {
		$delivery_date = date( 'Ymd', strtotime( '-1 month' ) );
	} else {
		$delivery_date = date( 'Ymd', strtotime( $delivery_date ) );
	}

	if ( ! empty( $property_data['property_id'] ) ) {
		$property_id = absint( $property_data['property_id'] );
		$property    = new Property( $property_id );
		if ( ! $property->exists() ) {
			return new WP_Error( 'property_not_found', __( 'Property not found.', 'east-property' ) );
		}

		wp_update_post(
			array(
				'ID'           => $property_id,
				'post_title'   => $title,
				'post_content' => wp_slash( $description ),
				'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description ), 30, '...' ),
			)
		);
	} else {
		$property_id = wp_insert_post(
			array(
				'post_type'    => 'property',
				'post_status'  => apply_filters( 'core_frontend_property_status', 'draft' ),
				'post_title'   => $title,
				'post_content' => wp_slash( $description ),
				'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description ), 30, '...' ),
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $property_id ) ) {
			return $property_id;
		}

		if ( function_exists( 'pll_set_post_language' ) ) {
			pll_set_post_language( $property_id, $language['slug'] );
		}
	}

	if ( is_wp_error( $property_id ) ) {
		return $property_id;
	}

	update_field( 'latitude', $latitude, $property_id );
	update_field( 'longitude', $longitude, $property_id );
	update_field( 'developer_rel', $developer_id, $property_id );
	update_field( 'ownership_type', $ownership_type, $property_id );
	update_field( 'delivery_date', $delivery_date, $property_id );
	update_field( 'property_type', explode( ',', $property_types ), $property_id );

	return $property_id;
}

/**
 * Create or update new property project
 *
 * @return void
 */
function core_handle_account_create_property(): void {
	if ( ! isset( $_POST['action'] ) || 'core_account_create_property' !== $_POST['action'] ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		core_account_redirect( 'login', array( __( 'Please sign in to add a property.', 'east-property' ) ) );
	}

	if ( ! current_user_can( 'edit_posts' ) ) {
		core_account_redirect( 'account',
			array( __( 'Your account does not have permission to add property.', 'east-property' ) ) );
	}

	$nonce = $_POST['_wpnonce'] ?? '';
	if ( ! wp_verify_nonce( $nonce, 'account_create_property_nonce' ) ) {
		core_account_redirect( 'add_property',
			array( __( 'Security check failed. Please try again.', 'east-property' ) ) );
	}

	$languages     = get_all_languages();
	$name_language = 1 < count( $languages );
	$languages     = array_filter(
		$languages,
		static fn( $language ) => core_is_translation_filled( $language['slug'], 'title' )
	);

	if ( empty( $languages ) ) {
		show_notify_error(
			'account?action=add_property',
			array( __( 'Property title is required.', 'east-property' ) )
		);
	}

	// Validate every language before writing anything, so a mistake in one tab
	// does not leave half of the translations saved.
	$errors = array();
	foreach ( $languages as $language ) {
		if ( empty( $_POST[ $language['slug'] ] ) ) {
			continue;
		}

		$errors = array_merge(
			$errors,
			core_validate_property_translation( $_POST[ $language['slug'] ], $language, $name_language )
		);
	}

	if ( ! empty( $errors ) ) {
		show_notify_error( 'account?action=add_property', array_values( array_unique( $errors ) ) );
	}

	$final_image_selection_json = $_POST['final_image_selection'] ?? '';
	$property_translations      = array();

	foreach ( $languages as $language ) {
		if ( empty( $_POST[ $language['slug'] ] ) ) {
			continue;
		}

		$property_data = $_POST[ $language['slug'] ];
		$property_id   = update_property_translation( $language, $property_data );
		if ( is_wp_error( $property_id ) ) {
			core_account_redirect( 'add_property', array( $property_id->get_error_message() ) );
		}

		// The gallery is picked once for the whole form, not per language.
		$final_image_selection = ! empty( $final_image_selection_json ) ? json_decode(
			wp_unslash( $final_image_selection_json ),
			true
		) : array();
		$gallery_thumbs_ids    = array();
		if ( ! empty( $final_image_selection['fullOrder'] ) ) {
			$gallery_thumbs_ids = array_map( 'absint', $final_image_selection['fullOrder'] );
		}

		if ( ! empty( $_POST['user_thumbnails_ids'] ) ) {
			foreach ( explode( ',', $_POST['user_thumbnails_ids'] ) as $user_thumbnails_id ) {
				$user_thumbnails_id = absint( $user_thumbnails_id );
				if ( ! in_array( $user_thumbnails_id, $gallery_thumbs_ids, true ) ) {
					$gallery_thumbs_ids[] = $user_thumbnails_id;
				}
			}
		}

		$gallery_thumbs_ids = array_values( array_filter( array_unique( $gallery_thumbs_ids ) ) );
		update_field( 'gallery', $gallery_thumbs_ids, $property_id );

		// The location taxonomy is not translated, so every language carries the
		// same term.
		$location_id = absint( $property_data['location_id'] ?? 0 );
		if ( $location_id > 0 ) {
			wp_set_post_terms( $property_id, array( $location_id ), 'location', false );
		}

		$property_translations[ $language['slug'] ] = $property_id;
	}

	if ( count( $property_translations ) > 1 && function_exists( 'pll_save_post_translations' ) ) {
		pll_save_post_translations( $property_translations );
	}

	core_sync_translation_slugs( $property_translations );
	wp_cache_set_last_changed( 'properties_listings' );

	show_notify_success( 'account?tab=projects', 'property_added' );
}

add_action( 'init', 'core_handle_account_create_property' );

/**
 * Create or update new property project
 *
 * @return void
 */
function account_update_profile(): void {
	if ( ! isset( $_POST['action'] ) || 'account_update_profile' !== $_POST['action'] ) {
		return;
	}

	$nonce = $_POST['_wpnonce'] ?? '';
	if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'update_profile' ) ) {
		show_notify_error( 'account?tab=account', 'security_error' );
	}

	$user_display_name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
	$agency_id         = absint( $_POST['agency_id'] ?? 0 );
	$keep_number       = static fn( string $number ): bool => '' !== $number;
	$phones            = array_map( 'sanitize_text_field', wp_unslash( $_POST['phone'] ?? array() ) );
	$phones            = array_filter( array_map( 'core_format_phone', $phones ), $keep_number );
	$whatsapps         = array_map( 'sanitize_text_field', wp_unslash( $_POST['whatsapp'] ?? array() ) );
	$whatsapps         = array_filter( array_map( 'core_format_phone', $whatsapps ), $keep_number );

	$current_user_id = get_current_user_id();
	$updated         = wp_update_user(
		array(
			'ID'           => $current_user_id,
			'display_name' => $user_display_name,
			'first_name'   => $user_display_name,
			//'user_email'   => $email, //TODO For change email, we need approve it by links from email
		)
	);

	if ( is_wp_error( $updated ) ) {
		show_notify_error( 'account', 'error_on_update' );
	}

	$estate_user = new Estate_User( $current_user_id );
	$estate_user->update_phones( $phones );
	$estate_user->update_whatsapp( $whatsapps );

	update_field( 'agency', $agency_id, 'user_' . $current_user_id );

	$current_avatar_id = $_POST['current_avatar_id'] ?? 0;
	if ( empty( $current_avatar_id ) || 0 === (int) $current_avatar_id ) {
		//upload new avatar from file
		if ( ! empty( $_FILES['avatar'] ) && ! empty( $_FILES['avatar']['tmp_name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';

			$attachment_id = media_handle_upload( 'avatar', 0 );

			if ( is_wp_error( $attachment_id ) ) {
				show_notify_error( 'account', 'error_on_avatar_upload' );
			} else {
				update_field( 'avatar', $attachment_id, 'user_' . $current_user_id );
			}
		}
	}

	show_notify_success( 'account?tab=account', 'profile_updated' );
}

add_action( 'init', 'account_update_profile' );

/**
 * Add pretty pagination for account page.
 *
 * @return void
 */
function core_register_account_pagination_rewrite(): void {
	foreach ( core_language_url_prefixes() as $prefix ) {
		$lang = '' === $prefix ? '' : '&lang=' . rtrim( $prefix, '/' );

		add_rewrite_rule(
			'^' . $prefix . 'account/page-([0-9]+)/?$',
			'index.php?pagename=account&cur_page=$matches[1]' . $lang,
			'top'
		);
	}
}

add_action( 'init', 'core_register_account_pagination_rewrite' );

/**
 * Get presets lists for property.
 *
 * @return void
 */
function ajax_get_property_presets(): void {
	//check_ajax_referer( 'get_filtered_properties' );

	$property_id = absint( $_POST['property_id'] ?? 0 );
	if ( empty( $property_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Property ID is required.', 'east-property' ) ) );
	}

	$property = new Property( $property_id );
	if ( ! $property->exists() ) {
		wp_send_json_error( array( 'message' => __( 'Property not found.', 'east-property' ) ) );
	}

	$html            = '';
	$property_images = $property->get_gallery();
	if ( ! empty( $property_images ) ) {
		ob_start();
		foreach ( $property_images as $property_image ) {
			?>
			<div class="uploader-item"
			     data-id="<?php echo esc_attr( $property_image['ID'] ); ?>"
			     data-url="<?php echo esc_url( $property_image['sizes']['large'] ); ?>">
				<img src="<?php echo esc_url( $property_image['sizes']['thumbnail'] ); ?>"
				     alt="<?php esc_html_e( 'Property image', 'east-property' ); ?>">
			</div>
			<?php
		}
		$html = ob_get_clean();
	}

	wp_send_json_success( array( 'html' => $html ) );
}

add_action( 'wp_ajax_get_property_presets', 'ajax_get_property_presets' );

/**
 * Upload user images to the library
 *
 * @return void
 */
function ajax_upload_user_images(): void {
	if ( empty( $_FILES ) ) {
		wp_send_json_error(
			array(
				'message' => 'No file uploaded',
			),
			400
		);
	}

	$file_key = array_key_first( $_FILES );

	if ( ! $file_key || empty( $_FILES[ $file_key ] ) ) {
		wp_send_json_error(
			array(
				'message' => 'Invalid upload payload',
			),
			400
		);
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$attachment_id = media_handle_upload( $file_key, 0 );

	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error(
			array(
				'message' => $attachment_id->get_error_message(),
			),
			400
		);
	}

	wp_send_json_success(
		array(
			'attachment_id' => (int) $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
		)
	);
}

add_action( 'wp_ajax_upload_user_images', 'ajax_upload_user_images' );

/**
 * Remove images from the library by attachment id
 *
 * @return void
 */
function ajax_remove_user_images() {
	$attachment_id = isset( $_POST['attachment_id'] ) ? (int) $_POST['attachment_id'] : 0;

	if ( ! $attachment_id ) {
		wp_send_json_error(
			array(
				'message' => '',
			),
			400
		);
	}

	$current_user_id    = get_current_user_id();
	$attachment_user_id = get_post_field( 'post_author', $attachment_id );
	if ( (int) $current_user_id !== (int) $attachment_user_id ) {
		wp_send_json_error(
			array(
				'message' => 'You do not have permission to delete this attachment',
			),
			403
		);
	}

	$deleted = wp_delete_attachment( $attachment_id, true );

	if ( ! $deleted ) {
		wp_send_json_error(
			array(
				'message' => 'Failed to delete attachment',
			),
			400
		);
	}

	wp_send_json_success(
		array(
			'message' => 'Deleted',
		)
	);
}

add_action( 'wp_ajax_remove_user_images', 'ajax_remove_user_images' );

/**
 * Approve draft units by wp cron
 *
 * @return void
 */
add_action(
	'autoapprove_draft_units',
	static function () {
		$draft_unit_ids = get_posts(
			array(
				'post_type'      => 'unit',
				'post_status'    => 'draft',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		if ( empty( $draft_unit_ids ) ) {
			return;
		}

		foreach ( $draft_unit_ids as $draft_unit_id ) {
			$unit = new Unit( $draft_unit_id );
			if ( ! $unit->exists() ) {
				continue;
			}

			$unit->auto_approve();
		}
	}
);

if ( isset( $_GET['autoapprove_draft_units'] ) ) {
	add_action(
		'init',
		static function () {
			do_action( 'autoapprove_draft_units' );
		}
	);
}

/**
 * Approve draft properties by wp cron
 *
 * @return void
 */
add_action(
	'autoapprove_draft_properties',
	static function () {
		$draft_properties_ids = get_posts(
			array(
				'post_type'      => 'property',
				'post_status'    => 'draft',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		if ( empty( $draft_properties_ids ) ) {
			return;
		}

		foreach ( $draft_properties_ids as $draft_properties_id ) {
			wp_update_post(
				array(
					'ID'          => $draft_properties_id,
					'post_status' => 'publish',
				)
			);
		}
	}
);

/**
 * Call WP Cron every 3 minutes for approve units
 */
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'autoapprove_draft_units' ) ) {
			wp_schedule_event( time(), 'every_3_minutes', 'autoapprove_draft_units' );
		}

		if ( ! wp_next_scheduled( 'autoapprove_draft_properties' ) ) {
			wp_schedule_event( time(), 'every_3_minutes', 'autoapprove_draft_properties' );
		}
	}
);

add_filter(
	'cron_schedules',
	static function ( $schedules ) {
		$schedules['every_3_minutes'] = array(
			'interval' => 3 * MINUTE_IN_SECONDS,
			'display'  => 'Every 3 minutes',
		);

		return $schedules;
	}
);

const BOOST_PLANS = array(
	1 => array(
		'title'  => '1 day - 250 boost points',
		'days'   => 1,
		'points' => 250,
	),
	3 => array(
		'title'  => '3 days - 500 boost points',
		'days'   => 3,
		'points' => 500,
	),
	7 => array(
		'title'  => '1 week on top - 1000 boost points',
		'days'   => 7,
		'points' => 1000,
	),
);

/**
 * Boost unit in the search results
 *
 * @return void
 */
function ajax_boost_property(): void {
	//check_ajax_referer( 'boost_property_nonce' );

	$unit_id = absint( $_POST['unit_id'] ?? 0 );
	if ( empty( $unit_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Property ID is required.', 'east-property' ) ) );
	}

	$unit = new Unit( $unit_id );
	if ( ! $unit->exists() ) {
		wp_send_json_error( array( 'message' => __( 'Property not found.', 'east-property' ) ) );
	}

	$default_boost_plan_key = array_key_first( BOOST_PLANS );
	$boost_plan_key         = $_POST['boost_plan'] ?? $default_boost_plan_key;

	$current_user_id = get_current_user_id();
	$is_boosted      = $unit->boost( $boost_plan_key, $current_user_id );
	if ( ! $is_boosted ) {
		wp_send_json_error( array( 'message' => __( 'Not enough boost points for boost plan.', 'east-property' ) ) );
	}

	wp_cache_set_last_changed( 'units_listings' );

	wp_send_json_success( array( 'message' => __( 'Property boosted successfully.', 'east-property' ) ) );
}

add_action( 'wp_ajax_boost_property', 'ajax_boost_property' );

/**
 * Get user boost points
 *
 * @return void
 */
function ajax_get_boost_points(): void {
	check_ajax_referer( 'get_filtered_properties' );

	$current_user = wp_get_current_user();
	$broker       = new Estate_User( $current_user );

	if ( ! $broker->exists() || ! $broker->is_broker() ) {
		wp_send_json_error( array( 'message' => __( 'Broker not found.', 'east-property' ) ) );
	}

	wp_send_json_success( array( 'boost_points' => $broker->get_boost_points() ) );
}

add_action( 'wp_ajax_get_boost_points', 'ajax_get_boost_points' );

/**
 * Remove unit
 *
 * @return void
 */
function delete_unit(): void {
	if ( ! isset( $_GET['action'] ) || 'delete_unit' !== $_GET['action'] ) {
		return;
	}

	$unit_id = absint( $_GET['unit_id'] ?? 0 );
	if ( empty( $unit_id ) ) {
		show_notify_error( 'account', 'security_error' );
	}

	$unit = new Unit( $unit_id );
	if ( ! $unit->exists() ) {
		show_notify_error( 'account', 'security_error' );
	}

	if ( $unit->delete() ) {
		wp_cache_set_last_changed( 'units_listings' );
		show_notify_success( 'account', 'unit_deleted' );
	}

	show_notify_error( 'account', 'security_error' );
}

add_action( 'init', 'delete_unit' );

/**
 * Get list of user roles
 *
 * @return array
 */
function get_existing_user_roles(): array {
	return array(
		'client' => __( 'Client', 'east-property' ),
		'broker' => __( 'Broker', 'east-property' ),
	);
}

/**
 * Add or remove unit from favorite list of this user
 *
 * @return void
 */
function ajax_toggle_favorite(): void {
	//check_ajax_referer( 'get_filtered_properties' );
	$unit_id = absint( $_POST['unit_id'] ?? 0 );
	if ( empty( $unit_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Property ID is required.', 'east-property' ) ) );
	}

	global $current_user;
	if ( ! $current_user || ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'YOu are not authenticated.', 'east-property' ) ) );
	}

	$favorites = get_user_meta( $current_user->ID, 'favorite_units', true );
	if ( ! is_array( $favorites ) ) {
		$favorites = array();
	}

	$is_favorite = false;
	if ( ! in_array( $unit_id, $favorites, true ) ) {
		$favorites[] = $unit_id;
		$is_favorite = true;
	} else {
		foreach ( $favorites as $key => $favorite ) {
			if ( (int) $favorite === (int) $unit_id ) {
				unset( $favorites[ $key ] );
			}
		}
	}

	update_user_meta( $current_user->ID, 'favorite_units', $favorites );
	wp_send_json_success( array( 'is_favorite' => $is_favorite ) );
}


/**
 * Send for user an email with verification token
 *
 * @param WP_User|false $user
 *
 * @return void
 */
function send_email_verification_token( WP_User|false $user ): void {
	if ( ! $user ) {
		return;
	}

	$verification_token = get_password_reset_key( $user );
	if ( is_wp_error( $verification_token ) ) {
		return;
	}

	$verify_email_link = core_home_url( '/account/?verify_email_token=' . $verification_token );

	if ( mb_strlen( $user->display_name ) > 80 || ! preg_match( "/^[\p{L}\p{M}][\p{L}\p{M} '\x{2019}\-]*$/u", $user->display_name ) ) {
		show_notify_error( 'account?tab=register', 'security_error' );
	}

	$display_name = sanitize_text_field( wp_unslash( $user->display_name ) );
	$display_name = trim( preg_replace(
		                      array( '~(?:https?://|www\.)\S+~iu', "/[^\p{L}\p{M} '\x{2019}\-]/u" ),
		                      '',
		                      $display_name ) ?? '' );

	$html = __( 'Hello ', 'east-property' ) . $display_name . '.';
	$html .= '<br><br>';
	$html .= __( 'Thank you for registering with', 'east-property' ) . ' ' . PROJECT_NAME . '.';
	$html .= '<br><br>';
	$html .= __( 'To complete your registration and activate your account, please verify your email address by clicking the link below:',
		'east-property' );
	$html .= '<br><br>';
	$html .= '<a href="' . $verify_email_link . '">' . __( 'Verify email address', 'east-property' ) . '</a>';
	$html .= '<br><br>';
	$html .= __( 'or copy and paste the following link into your browser:', 'east-property' );
	$html .= '<br><b>' . preg_replace( '~^https?://~i', '', $verify_email_link ) . '</b><br>';

	if ( IS_DEV ) {
		error_log( '--- Verification email link for user ' . $user->user_email . ': ' . $verify_email_link );
	}

	get_template_part(
		'core/components/email/send',
		null,
		array(
			'email'   => $user->user_email,
			'subject' => __( 'Verify your email address on East-Property', 'east-property' ),
			'content' => $html,
		)
	);
}

add_action( 'wp_ajax_toggle_favorite', 'ajax_toggle_favorite' );

/**
 * Add or remove unit from favorite list of this user
 *
 * @return void
 */
function ajax_toggle_favorite_unauthenticated(): void {
	wp_send_json_error(
		array(
			'message' => __(
				'Sign in to save this property to your favorites.',
				'east-property'
			),
		)
	);
}

add_action( 'wp_ajax_nopriv_toggle_favorite', 'ajax_toggle_favorite_unauthenticated' );

/**
 * Resend verification email
 *
 * @return void
 */
function ajax_resend_verification_email(): void {
	check_ajax_referer( 'get_filtered_properties' );

	global $current_user;

	if ( ! $current_user || ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'east-property' ) ) );
	}

	send_email_verification_token( $current_user );

	wp_send_json_success( array( 'message' => __( 'Verification email resent. Check your email.', 'east-property' ) ) );
}

add_action( 'wp_ajax_resend_verification_email', 'ajax_resend_verification_email' );

/**
 * Check verification email token and mark email as verified
 *
 * @return void
 */
function check_verification_email(): void {
	global $current_user;
	if ( ! $current_user || ! is_user_logged_in() ) {
		show_notify_error( 'account', 'security_error' );

		return;
	}

	$token = sanitize_text_field( $_GET['verify_email_token'] );
	if ( empty( $token ) || is_wp_error( check_password_reset_key( $token, $current_user->user_login ) ) ) {
		show_notify_error( 'account', 'invalid_verification_token' );

		return;
	}

	$user = new Estate_User( $current_user->ID );
	$user->mark_email_as_verified();

	show_notify_success( 'account', 'email_verified' );
}

if ( ! empty( $_GET['verify_email_token'] ) ) {
	add_action( 'init', 'check_verification_email' );
}

/**
 * Check this ad is distress or not
 *
 * @return void
 */
function ajax_verify_distress(): void {
	//check_ajax_referer( 'get_filtered_properties' );
	if ( 5 <= (int) $_REQUEST['discount'] ) {
		wp_send_json_success();
	}

	include_once WPMU_PLUGIN_DIR . '/distress/below_market.php';

	$path = GENIEMAP_SQLITE_PATH;
	if ( ! file_exists( $path ) ) {
		wp_send_json_success();
	}

	$pdo = new PDO( 'sqlite:' . $path );
	$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	$stmt = $pdo->prepare( 'SELECT project_id, raw_json FROM project_units ORDER BY project_id ASC LIMIT :limit OFFSET :offset' );
	$stmt->bindValue( ':limit', 700, PDO::PARAM_INT );
	$stmt->bindValue( ':offset', 0, PDO::PARAM_INT );
	$stmt->execute();
	$rows = $stmt->fetchAll( PDO::FETCH_ASSOC );

	$units_rows = array();
	foreach ( $rows as $row ) {
		$units = gm_decode_json( $row['raw_json'] );
		if ( empty( $units ) || ! is_array( $units ) ) {
			continue;
		}

		foreach ( $units as $unit ) {
			$units_rows[] = array(
				'id'           => $unit['id'] ?? null,
				'property_id'  => $unit['projectId'] ?? null,
				'price'        => $unit['price'] ?? null,
				'area_m2'      => $unit['square'] ?? null,
				'rooms'        => isset( $unit['layout']['name'] ) ? ( 'Studio' === $unit['layout']['name'] ? 0 : (int) $unit['layout']['name'] ) : null,
				'district'     => $row['districtId'] ?? null,
				'floor'        => $unit['floor'] ?? null,
				'floors_total' => null,
				'condition'    => null,
				'listing_date' => isset( $unit['createdAt'] ) ? date( 'Y-m-d', strtotime( $unit['createdAt'] ) ) : null,
				// 'price_history' => json_encode( [ array( 'price' => 100000 ), array( 'price' => $unit['price'] ?? null ) ] ), // mock price history
			);
		}
	}

	//Place out $_REQUEST data to rows as another data
	/**
	 * in $_REQUEST we have
	 * Array
	 * (
	 * [action] => verify_distress
	 * [unit_id] =>
	 * [_wpnonce] => 084d180abf
	 * [_wp_http_referer] => /account/?action=add_unit
	 * [unit_title] =>
	 * [price] =>
	 * [price_per_square] => 0
	 * [original_price] =>
	 * [discount] => 0
	 * [area] =>
	 * [property_id] => 9015
	 * [unit_type] => apartment
	 * [bedrooms] =>
	 * [bathrooms] =>
	 * [description] =>
	 * [user_thumbnails_ids] =>
	 * [_ajax_nonce] => 362e78bbae
	 * )
	 */

	$property      = new Property( absint( $_REQUEST['property_id'] ?? 0 ) );
	$delivery_date = $property && $property->exists() ? date(
		'Y-m-d',
		strtotime( $property->get_delivery_date( false ) )
	) : null;

	$units_rows[] = array(
		'id'           => 1,
		'property_id'  => null,
		'price'        => $_REQUEST['price'] ?? null,
		'area_m2'      => $_REQUEST['area'] ?? null,
		'rooms'        => $_REQUEST['bedrooms'] ?? null,
		'district'     => null,
		'floor'        => null,
		'floors_total' => null,
		'condition'    => null,
		'listing_date' => $delivery_date,
	);

	$distress_units     = BelowMarketDetector::detect( $units_rows );
	$below_market_score = 0;
	foreach ( $distress_units as $distress_unit ) {
		$below_market_score = $distress_unit['below_market_score'];
		if ( 1 === (int) $distress_unit['id'] && 0 < $distress_unit['below_market_score'] ) {
			wp_send_json_success();
		}
	}

	wp_send_json_error(
		array(
			'message' => __(
				             'This property is not a distress deal. Below Market Score : ',
				             'east-property'
			             ) . $below_market_score,
		)
	);
}

add_action( 'wp_ajax_verify_distress', 'ajax_verify_distress' );

/**
 * Change from defal logout url to account/?logout=1
 *
 * @param string $logout_url
 *
 * @return string
 */
function change_logout_url( string $logout_url ): string {
	return add_query_arg( array( 'logout' => 1 ), core_get_account_page_url() );
}

add_filter( 'logout_url', 'change_logout_url' );

/**
 * Statuses whose listing page is open to everyone.
 *
 * @return string[]
 */
function core_public_listing_statuses(): array {
	return array( 'publish', 'archived' );
}

/**
 * Whether the current user may open a listing that is not published yet.
 *
 * @param int $post_id Unit or property.
 *
 * @return bool
 */
function core_can_preview_listing( int $post_id ): bool {
	$post = get_post( $post_id );

	if ( null === $post ) {
		return false;
	}

	if ( in_array( $post->post_status, core_public_listing_statuses(), true ) ) {
		return true;
	}

	return is_user_logged_in()
	       && ( (int) $post->post_author === get_current_user_id() || current_user_can( 'manage_options' ) );
}

/**
 * Pull a listing waiting for approval into the single query, so its author can open it.
 */
add_action( 'pre_get_posts', static function ( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! is_user_logged_in() ) {
		return;
	}

	if ( '' === (string) $query->get( 'name' ) ) {
		return;
	}

	if ( ! array_intersect( (array) $query->get( 'post_type' ), array( 'unit', 'property' ) ) ) {
		return;
	}

	$query->set(
		'post_status',
		array_merge( core_public_listing_statuses(), array( 'draft', 'pending' ) )
	);
} );

/**
 * Keep an unpublished listing hidden from everyone but its author and an administrator.
 *
 * The broker role is cloned from editor and so carries edit_others_posts, which
 * makes the stock `perm` check useless here.
 */
add_action( 'template_redirect', static function (): void {
	if ( ! is_singular( array( 'unit', 'property' ) ) ) {
		return;
	}

	if ( core_can_preview_listing( get_queried_object_id() ) ) {
		return;
	}

	global $wp_query;

	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
} );

/**
 * Keep a listing that is not published out of search results.
 */
add_filter( 'wpseo_robots_array', static function ( $robots ) {
	if ( ! is_singular( array( 'unit', 'property' ) ) ) {
		return $robots;
	}

	$post = get_post( get_queried_object_id() );

	if ( null === $post || in_array( $post->post_status, core_public_listing_statuses(), true ) ) {
		return $robots;
	}

	$robots          = (array) $robots;
	$robots['index'] = 'noindex';

	return $robots;
}, 20 );

/**
 * Group a phone number as 971 58 523 5351.
 *
 * @param string $number Any shape, non digits are dropped.
 *
 * @return string Empty string when the number holds no digits.
 */
function core_format_phone( string $number ): string {
	$digits = (string) preg_replace( '/\D+/', '', $number );

	if ( '' === $digits ) {
		return '';
	}

	$parts  = array();
	$offset = 0;

	foreach ( array( 3, 2, 3, 4 ) as $size ) {
		if ( $offset >= strlen( $digits ) ) {
			break;
		}

		$parts[] = substr( $digits, $offset, $size );
		$offset  += $size;
	}

	if ( $offset < strlen( $digits ) ) {
		$parts[] = substr( $digits, $offset );
	}

	return implode( ' ', $parts );
}

/**
 * Saved numbers of one field by language.
 *
 * @param Estate_User $user User to read.
 * @param string $field phone or whatsapp.
 *
 * @return array<string, string>
 */
function core_user_number_map( Estate_User $user, string $field ): array {
	$numbers = array();
	$rows    = (array) $user->get_field( 'phone' === $field ? 'phones' : 'whatsapps' );

	foreach ( $rows as $row ) {
		if ( empty( $row['language'] ) || empty( $row[ $field ] ) ) {
			continue;
		}

		$numbers[ $row['language'] ] = core_format_phone( (string) $row[ $field ] );
	}

	return $numbers;
}