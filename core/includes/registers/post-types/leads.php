<?php

/**
 * Register Post Type: Leads
 */
function register_post_type_leads(): void {
	$labels = array(
		'name'               => _x( 'Leads', 'Post Type General Name', 'east-property' ),
		'singular_name'      => _x( 'Lead', 'Post Type Singular Name', 'east-property' ),
		'menu_name'          => __( 'Leads', 'east-property' ),
		'name_admin_bar'     => __( 'Lead', 'east-property' ),
		'all_items'          => __( 'All Leads', 'east-property' ),
		'edit_item'          => __( 'Lead', 'east-property' ),
		'view_item'          => __( 'View Lead', 'east-property' ),
		'search_items'       => __( 'Search Leads', 'east-property' ),
		'not_found'          => __( 'No leads yet', 'east-property' ),
		'not_found_in_trash' => __( 'Not found in Trash', 'east-property' ),
		'items_list'         => __( 'Leads list', 'east-property' ),
	);

	$args = array(
		'label'               => __( 'Lead', 'east-property' ),
		'labels'              => $labels,
		'supports'            => array( 'title', 'editor' ),
		'hierarchical'        => false,
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_position'       => 6,
		'menu_icon'           => 'dashicons-megaphone',
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		'can_export'          => true,
		'has_archive'         => false,
		'exclude_from_search' => true,
		'publicly_queryable'  => false,
		'capability_type'     => 'post',
		'map_meta_cap'        => true,
		'capabilities'        => array(
			'create_posts'           => 'do_not_allow',
			'edit_posts'             => 'manage_options',
			'edit_others_posts'      => 'manage_options',
			'edit_private_posts'     => 'manage_options',
			'edit_published_posts'   => 'manage_options',
			'publish_posts'          => 'manage_options',
			'read_private_posts'     => 'manage_options',
			'delete_posts'           => 'manage_options',
			'delete_others_posts'    => 'manage_options',
			'delete_private_posts'   => 'manage_options',
			'delete_published_posts' => 'manage_options',
		),
	);

	register_post_type( 'lead', $args );
}

add_action( 'init', 'register_post_type_leads', 0 );
