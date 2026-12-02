<?php

/**
 * Load the cover picker on the edit screens that carry a gallery
 *
 * @param string $hook Current admin page.
 *
 * @return void
 */
function core_gallery_cover_assets( string $hook ): void {
	if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
		return;
	}

	$screen = get_current_screen();

	if ( null === $screen || ! in_array( $screen->post_type, array( 'unit', 'property' ), true ) ) {
		return;
	}

	$path = THEME_PATH . '/core/components/gallery-cover/';
	$url  = THEME_URL . '/core/components/gallery-cover/';

	wp_enqueue_style(
		'ep-gallery-cover',
		$url . 'gallery-cover.css',
		array( 'dashicons' ),
		filemtime( $path . 'gallery-cover.css' )
	);

	wp_enqueue_script(
		'ep-gallery-cover',
		$url . 'gallery-cover.js',
		array(),
		filemtime( $path . 'gallery-cover.js' ),
		true
	);

	wp_localize_script(
		'ep-gallery-cover',
		'galleryCover',
		array(
			'cover'     => __( 'Cover', 'east-property' ),
			'makeCover' => __( 'Make cover', 'east-property' ),
		)
	);
}

add_action( 'admin_enqueue_scripts', 'core_gallery_cover_assets' );

/**
 * Keep the gallery, and with it the cover, the same in every translation
 *
 * @param int|string $post_id Post the fields were saved for.
 *
 * @return void
 */
function core_gallery_cover_sync_translations( $post_id ): void {
	if ( ! is_numeric( $post_id ) || ! function_exists( 'pll_get_post_translations' ) ) {
		return;
	}

	$post_id = (int) $post_id;

	if ( ! in_array( get_post_type( $post_id ), array( 'unit', 'property' ), true ) ) {
		return;
	}

	$gallery = get_field( 'gallery', $post_id );
	$ids     = is_array( $gallery ) ? array_column( $gallery, 'ID' ) : array();

	foreach ( pll_get_post_translations( $post_id ) as $translation_id ) {
		if ( (int) $translation_id !== $post_id ) {
			update_field( 'gallery', $ids, (int) $translation_id );
		}
	}
}

add_action( 'acf/save_post', 'core_gallery_cover_sync_translations', 20 );
