<?php
/**
 * Component for check if user authorized and show account page. If user not authorized show login form
 */

use Entities\Estate_User;
use Entities\Property;
use Entities\Unit;

global $post, $current_user;

if ( ! empty( $post ) && 'reset-password' === $post->post_name ) {
	$key   = $_GET['key'] ?? '';
	$login = $_GET['login'] ?? '';

	if ( empty( $key ) || empty( $login ) ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	$valid_key = check_password_reset_key( $key, $login );
	if ( is_wp_error( $valid_key ) ) {
		show_notify_error( 'account', 'expired_reset_key' );
	}

	get_component_template(
		'account/reset-password',
		array(
			'user' => $user,
			'key'  => $key,
		),
	);

	return;
}

if ( ! is_user_logged_in() ) {
	$agencies_posts = get_agencies();
	$user_roles     = get_existing_user_roles();

	get_component_template(
		'account/login-form',
		array(
			'agencies_posts' => $agencies_posts,
			'user_roles'     => $user_roles,
		),
	);

	return;
}

$estate_user = new Estate_User( $current_user );
if ( isset( $_GET['action'] ) && in_array( $_GET['action'], array( 'add_unit', 'edit_unit' ) ) ) {
	$unit_type_field = function_exists( 'get_field_object' ) ? get_field_object( 'field_694ea57c4ae1f' ) : null;

	$unit_type_choices = ! empty( $unit_type_field['choices'] ) && is_array( $unit_type_field['choices'] )
		? $unit_type_field['choices']
		: array();

	get_component_template(
		'account/edit-unit',
		array(
			'unit'              => isset( $_GET['id'] ) ? new Unit( $_GET['id'] ) : null,
			'properties'        => get_properties_names(),
			'unit_type_choices' => $unit_type_choices,
		)
	);

	return;
}

if ( isset( $_GET['action'] ) && in_array( $_GET['action'], array( 'add_property', 'edit_property' ) ) ) {
	$property_type_options  = function_exists( 'get_field_object' ) ? get_field_object( 'field_694ea826a1147' )['choices'] : null;
	$ownership_type_options = function_exists( 'get_field_object' ) ? get_field_object( 'field_694ea884a114c' )['choices'] : null;
	$developers             = get_posts(
		array(
			'post_type'      => 'developers',
			'posts_per_page' => - 1,
		)
	);

	$property         = isset( $_GET['id'] ) ? new Property( $_GET['id'] ) : null;
	$property_place   = $property ? $property->get_location() : null;
	$default_country  = get_term_by( 'slug', core_default_country(), 'location' );
	$property_country = $property_place instanceof WP_Term
		? core_location_country( (int) $property_place->term_id )
		: ( $default_country instanceof WP_Term ? (int) $default_country->term_id : 0 );

	get_component_template(
		'account/edit-property',
		array(
			'property'               => $property,
			'countries'              => core_country_choices(),
			'country_id'             => $property_country,
			'locations'              => core_country_location_choices( $property_country ),
			'developers'             => $developers ?: array(),
			'property_type_options'  => $property_type_options,
			'ownership_type_options' => $ownership_type_options,
		)
	);

	return;
}

$agencies_posts = get_agencies();
$favourite_sort = core_get_listing_sort( wp_unslash( $_GET['favourite_sort'] ?? '' ) );

if ( $estate_user->is_broker() || $estate_user->is_admin() ) {
	$unit_filters    = core_get_account_list_filters( 'unit' );
	$project_filters = core_get_account_list_filters( 'project' );
	$language        = core_get_current_language();

	get_component_template(
		'account/profile',
		array(
			'agencies_posts'         => $agencies_posts,
			'user_units'             => get_units(
				$unit_filters['listing_type'],
				20,
				array_merge(
					array(
						'author_id' => get_current_user_id(),
						'galleries' => true,
						'draft'     => true,
						'no_cache'  => true,
					),
					array_filter(
						array(
							'search'    => $unit_filters['search'],
							'location'  => $unit_filters['location'],
							'beds'      => $unit_filters['beds'],
							'unit_type' => $unit_filters['type'],
							'status'    => $unit_filters['status'],
							'sort'      => $unit_filters['sort'],
						)
					)
				)
			),
			'user_properties'        => get_properties(
				20,
				true,
				array_merge(
					array(
						'author_id'      => get_current_user_id(),
						'specifications' => true,
						'galleries'      => true,
						'draft'          => true,
						'no_cache'       => true,
					),
					array_filter(
						array(
							'search'    => $project_filters['search'],
							'location'  => $project_filters['location'],
							'developer' => $project_filters['developer'],
							'status'    => $project_filters['status'],
							'sort'      => $project_filters['sort'],
						)
					)
				)
			),
			'favourites'             => core_get_current_user_favorite_units( PROPERTIES_PER_PAGE, $favourite_sort ),
			'favourite_sort'         => $favourite_sort,
			'unit_filters'           => $unit_filters,
			'project_filters'        => $project_filters,
			'unit_filter_options'    => array(
				'locations' => core_query_account_locations( 'unit', get_current_user_id(), $language ),
			),
			'project_filter_options' => array(
				'locations'  => core_query_account_locations( 'property', get_current_user_id(), $language ),
				'developers' => core_query_account_developers( get_current_user_id(), $language ),
			),
		)
	);

	return;
}

$user_favorite_units = get_user_meta( $current_user->ID, 'favorite_units', true );
get_component_template(
	'account/profile-client',
	array(
		'favourites'     => core_get_current_user_favorite_units( PROPERTIES_PER_PAGE, $favourite_sort ),
		'favourite_sort' => $favourite_sort,
	)
);
