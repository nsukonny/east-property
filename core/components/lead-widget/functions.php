<?php

/**
 * Lead widget: the request form pinned to every front end page and its storage.
 */

/**
 * Advertising parameters of the current request.
 *
 * @return array<string, string>
 */
function core_lead_campaign_params(): array {
	$params = array();

	foreach (
		array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'li_fat_id' )
		as $key
	) {
		if ( ! empty( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
			$params[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}

	return $params;
}

/**
 * Whether the widget belongs on the page being rendered.
 *
 * @return bool
 */
function core_show_lead_widget(): bool {
	if ( is_admin() || is_404() ) {
		return false;
	}

	$page = get_queried_object();

	if ( $page instanceof WP_Post && 'page' === $page->post_type
		 && in_array( $page->post_name, core_get_noindex_page_slugs(), true ) ) {
		return false;
	}

	return (bool) apply_filters( 'core_show_lead_widget', true );
}

/**
 * Print the widget at the end of the page.
 */
function core_render_lead_widget(): void {
	if ( ! core_show_lead_widget() ) {
		return;
	}

	get_template_part( 'core/components/lead-widget/lead-widget' );
}

add_action( 'wp_footer', 'core_render_lead_widget', 5 );

/**
 * Visitor address, taken from behind the proxy when the request came through a known one.
 *
 * Russian traffic reaches the origin through the Moscow reverse proxy. Its own address
 * stands for every visitor from that country at once, so a request that carries no
 * forwarded address is reported as unknown rather than counted against the whole route.
 *
 * @return string Empty when the visitor cannot be told apart from the rest.
 */
function core_lead_client_ip(): string {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';

	if ( ! in_array( $remote, (array) apply_filters( 'core_trusted_proxies', array( '200.165.225.181' ) ), true ) ) {
		return $remote;
	}

	$forwarded = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] )
		? explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) )
		: array();

	return trim( (string) reset( $forwarded ) );
}

/**
 * Count this request against the hourly allowance of its visitor.
 *
 * The counter lives in the object cache, so a full cache flush clears it: the limit
 * holds back a flood, it is not an audit of who sent what.
 *
 * @return bool Whether the allowance is already spent.
 */
function core_lead_rate_exceeded(): bool {
	$limit = (int) apply_filters( 'core_lead_hourly_limit', 10 );
	$ip    = core_lead_client_ip();

	if ( 1 > $limit || '' === $ip ) {
		return false;
	}

	$key  = 'lead_rate_' . md5( $ip . wp_salt() );
	$sent = (int) get_transient( $key );

	if ( $sent >= $limit ) {
		return true;
	}

	set_transient( $key, $sent + 1, HOUR_IN_SECONDS );

	return false;
}

/**
 * Lead with the same number left a moment ago.
 *
 * @param string $phone Formatted number.
 *
 * @return int
 */
function core_lead_recent_duplicate( string $phone ): int {
	global $wpdb;

	$window = (int) apply_filters( 'core_lead_duplicate_window', 15 * MINUTE_IN_SECONDS );

	if ( 1 > $window || '' === $phone ) {
		return 0;
	}

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_lead_phone'
			WHERE p.post_type = 'lead' AND m.meta_value = %s AND p.post_date_gmt > %s
			LIMIT 1",
			$phone,
			gmdate( 'Y-m-d H:i:s', time() - $window )
		)
	);
}

/**
 * Store a request from the widget as a lead.
 *
 * @return void
 */
function ajax_add_lead(): void {
	check_ajax_referer( 'get_filtered_properties' );

	$trap = isset( $_POST['lead_website'] ) ? trim( (string) wp_unslash( $_POST['lead_website'] ) ) : '';

	if ( '' !== $trap ) {
		wp_send_json_success( array( 'message' => __( 'Thank you! We will call you back shortly.', 'east-property' ) ) );

		return;
	}

	if ( core_lead_rate_exceeded() ) {
		wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again later.', 'east-property' ) ) );

		return;
	}

	$opened_at = absint( $_POST['lead_opened_at'] ?? 0 );
	$fill_time = 0 < $opened_at ? max( 0, time() - $opened_at ) : 0;

	$name    = sanitize_text_field( wp_unslash( $_POST['lead_name'] ?? '' ) );
	$phone   = core_format_phone( sanitize_text_field( wp_unslash( $_POST['lead_phone'] ?? '' ) ) );
	$digits  = preg_replace( '/\D+/', '', $phone );
	$comment = sanitize_textarea_field( wp_unslash( $_POST['lead_comment'] ?? '' ) );

	if ( '' === $name ) {
		wp_send_json_error( array( 'message' => __( 'Please tell us your name.', 'east-property' ) ) );

		return;
	}

	if ( 7 > strlen( (string) $digits ) ) {
		wp_send_json_error( array( 'message' => __( 'Please provide a valid phone number.', 'east-property' ) ) );

		return;
	}

	if ( 0 < core_lead_recent_duplicate( $phone ) ) {
		wp_send_json_success( array( 'message' => __( 'Thank you! We will call you back shortly.', 'east-property' ) ) );

		return;
	}

	$unit_id     = absint( $_POST['lead_unit_id'] ?? 0 );
	$property_id = absint( $_POST['lead_property_id'] ?? 0 );
	$campaign    = json_decode( (string) wp_unslash( $_POST['lead_campaign'] ?? '[]' ), true );
	$page_url    = esc_url_raw( wp_unslash( $_POST['lead_page_url'] ?? '' ) );

	$post_id = wp_insert_post(
		array(
			'post_title'   => $name . ' — ' . $phone,
			'post_content' => $comment,
			'post_type'    => 'lead',
			'post_status'  => 'publish',
		),
		true
	);

	if ( is_wp_error( $post_id ) || 1 > (int) $post_id ) {
		wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again later.', 'east-property' ) ) );

		return;
	}

	update_post_meta( $post_id, '_lead_name', $name );
	update_post_meta( $post_id, '_lead_phone', $phone );
	update_post_meta( $post_id, '_lead_page_url', $page_url );
	update_post_meta( $post_id, '_lead_language', core_get_current_language() );
	update_post_meta( $post_id, '_lead_campaign', is_array( $campaign ) ? $campaign : array() );
	update_post_meta( $post_id, '_lead_fill_seconds', $fill_time );

	if ( 0 < $unit_id && 'unit' === get_post_type( $unit_id ) ) {
		update_post_meta( $post_id, '_lead_unit_id', $unit_id );
	}

	if ( 0 < $property_id && 'property' === get_post_type( $property_id ) ) {
		update_post_meta( $post_id, '_lead_property_id', $property_id );
	}

	do_action( 'core_lead_created', $post_id );

	wp_send_json_success( array( 'message' => __( 'Thank you! We will call you back shortly.', 'east-property' ) ) );
}

add_action( 'wp_ajax_add_lead', 'ajax_add_lead' );
add_action( 'wp_ajax_nopriv_add_lead', 'ajax_add_lead' );

/**
 * Addresses a new lead is announced to.
 *
 * @return string[]
 */
function core_lead_notification_recipients(): array {
	$raw  = function_exists( 'get_field' ) ? (string) get_field( 'lead_emails', 'option' ) : '';
	$list = array_filter( array_map( 'sanitize_email', (array) preg_split( '/[\s,;]+/', $raw ) ) );

	if ( empty( $list ) ) {
		$list = array( sanitize_email( (string) get_option( 'admin_email' ) ) );
	}

	$list = (array) apply_filters( 'core_lead_notification_recipients', $list );

	return array_values( array_unique( array_filter( $list ) ) );
}

/**
 * Lines of the notification about a lead.
 *
 * @param int $post_id Lead.
 *
 * @return string
 */
function core_lead_notification_body( int $post_id ): string {
	$phone = (string) get_post_meta( $post_id, '_lead_phone', true );
	$rows  = array(
		__( 'Name', 'east-property' )  => esc_html( (string) get_post_meta( $post_id, '_lead_name', true ) ),
		__( 'Phone', 'east-property' ) => '<a href="tel:'
										  . esc_attr( (string) preg_replace( '/[^0-9+]/', '', $phone ) ) . '">'
										  . esc_html( $phone ) . '</a>',
	);

	$comment = (string) get_post_field( 'post_content', $post_id );
	if ( '' !== $comment ) {
		$rows[ __( 'Comment', 'east-property' ) ] = nl2br( esc_html( $comment ) );
	}

	$subject_id = (int) ( get_post_meta( $post_id, '_lead_unit_id', true )
						  ?: get_post_meta( $post_id, '_lead_property_id', true ) );
	if ( 0 < $subject_id ) {
		$rows[ __( 'Listing', 'east-property' ) ] = '<a href="' . esc_url( (string) get_permalink( $subject_id ) )
													. '">' . esc_html( get_the_title( $subject_id ) ) . '</a>';
	}

	$page_url = (string) get_post_meta( $post_id, '_lead_page_url', true );
	if ( '' !== $page_url ) {
		$rows[ __( 'Page', 'east-property' ) ] = '<a href="' . esc_url( $page_url ) . '">'
												 . esc_html( $page_url ) . '</a>';
	}

	$language = (string) get_post_meta( $post_id, '_lead_language', true );
	if ( '' !== $language ) {
		$rows[ __( 'Language', 'east-property' ) ] = esc_html( $language );
	}

	$campaign = (array) get_post_meta( $post_id, '_lead_campaign', true );
	if ( ! empty( $campaign ) ) {
		$pairs = array();
		foreach ( $campaign as $key => $value ) {
			$pairs[] = $key . '=' . $value;
		}

		$rows[ __( 'Source', 'east-property' ) ] = esc_html( implode( ', ', $pairs ) );
	}

	$html = '<p>' . esc_html__( 'A new request has been left on the website.', 'east-property' ) . '</p><p>';
	foreach ( $rows as $label => $value ) {
		$html .= '<b>' . esc_html( $label ) . ':</b> ' . $value . '<br>';
	}

	return $html . '</p><p><a href="'
		   . esc_url( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) ) . '">'
		   . esc_html__( 'Open the lead', 'east-property' ) . '</a></p>';
}

/**
 * Send the notification about a lead in the language of the site itself.
 *
 * @param int $post_id Lead.
 *
 * @return void
 */
function core_send_lead_notification( int $post_id ): void {
	$recipients = core_lead_notification_recipients();

	if ( empty( $recipients ) ) {
		return;
	}

	$locale   = function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'locale' ) : '';
	$switched = '' !== $locale && switch_to_lang( $locale );

	get_template_part(
		'core/components/email/send',
		null,
		array(
			'email'   => implode( ',', $recipients ),
			'subject' => __( 'New lead', 'east-property' ) . ': '
						 . (string) get_post_meta( $post_id, '_lead_name', true ),
			'content' => core_lead_notification_body( $post_id ),
		)
	);

	if ( $switched ) {
		restore_previous_locale();
	}
}

/**
 * Hold the notification back until the visitor already has the answer.
 *
 * @param int $post_id Lead.
 *
 * @return void
 */
function core_queue_lead_notification( int $post_id ): void {
	add_action(
		'shutdown',
		static function () use ( $post_id ): void {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			}

			core_send_lead_notification( $post_id );
		},
		100
	);
}

add_action( 'core_lead_created', 'core_queue_lead_notification' );

/**
 * Columns of the leads list.
 *
 * @param array $columns Default columns.
 *
 * @return array
 */
function core_lead_admin_columns( array $columns ): array {
	return array(
		'cb'            => $columns['cb'] ?? '',
		'title'         => __( 'Lead', 'east-property' ),
		'lead_phone'    => __( 'Phone', 'east-property' ),
		'lead_subject'  => __( 'Listing', 'east-property' ),
		'lead_language' => __( 'Language', 'east-property' ),
		'lead_source'   => __( 'Source', 'east-property' ),
		'date'          => $columns['date'] ?? __( 'Date', 'east-property' ),
	);
}

add_filter( 'manage_lead_posts_columns', 'core_lead_admin_columns' );

/**
 * Fill one cell of the leads list.
 *
 * @param string $column  Column key.
 * @param int    $post_id Lead.
 *
 * @return void
 */
function core_lead_admin_column( string $column, int $post_id ): void {
	if ( 'lead_phone' === $column ) {
		$phone = (string) get_post_meta( $post_id, '_lead_phone', true );
		echo '' === $phone
			? '—'
			: '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';

		return;
	}

	if ( 'lead_subject' === $column ) {
		$subject_id = (int) ( get_post_meta( $post_id, '_lead_unit_id', true )
							  ?: get_post_meta( $post_id, '_lead_property_id', true ) );

		if ( 0 === $subject_id ) {
			$url = (string) get_post_meta( $post_id, '_lead_page_url', true );
			echo '' === $url ? '—' : '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html(
					wp_parse_url( $url, PHP_URL_PATH ) ?: $url
				) . '</a>';

			return;
		}

		echo '<a href="' . esc_url( (string) get_permalink( $subject_id ) ) . '" target="_blank">'
			 . esc_html( get_the_title( $subject_id ) ) . '</a>';

		return;
	}

	if ( 'lead_language' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, '_lead_language', true ) ?: '—' );

		return;
	}

	if ( 'lead_source' === $column ) {
		$campaign = (array) get_post_meta( $post_id, '_lead_campaign', true );

		if ( empty( $campaign ) ) {
			echo '—';

			return;
		}

		$pairs = array();
		foreach ( $campaign as $key => $value ) {
			$pairs[] = esc_html( $key . '=' . $value );
		}

		echo '<span title="' . esc_attr( implode( ', ', $pairs ) ) . '">'
			 . esc_html( (string) ( $campaign['utm_source'] ?? array_key_first( $campaign ) ) ) . '</span>';
	}
}

add_action( 'manage_lead_posts_custom_column', 'core_lead_admin_column', 10, 2 );

/**
 * Link to the export of the leads the list is showing.
 *
 * @return string
 */
function core_lead_export_url(): string {
	$args = array( 'action' => 'export_leads' );

	foreach ( array( 's', 'm', 'post_status' ) as $key ) {
		if ( ! empty( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}

	return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'export_leads' );
}

/**
 * Export button beside the filters of the leads list.
 *
 * @param string $which Half of the table the row belongs to.
 *
 * @return void
 */
function core_lead_export_button( string $which ): void {
	$screen = get_current_screen();

	if ( 'top' !== $which || null === $screen || 'lead' !== $screen->post_type ) {
		return;
	}

	echo '<div class="alignleft actions"><a class="button" href="' . esc_url( core_lead_export_url() ) . '">'
		 . esc_html__( 'Export to CSV', 'east-property' ) . '</a></div>';
}

add_action( 'manage_posts_extra_tablenav', 'core_lead_export_button' );

/**
 * Keep a value a spreadsheet would otherwise run as a formula.
 *
 * @param mixed $value Cell of the export.
 *
 * @return string
 */
function core_lead_export_cell( $value ): string {
	$value = (string) $value;

	return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

/**
 * One line of the export.
 *
 * @param WP_Post $lead Lead.
 *
 * @return string[]
 */
function core_lead_export_row( WP_Post $lead ): array {
	$subject_id = (int) ( get_post_meta( $lead->ID, '_lead_unit_id', true )
						  ?: get_post_meta( $lead->ID, '_lead_property_id', true ) );

	$source = array();
	foreach ( (array) get_post_meta( $lead->ID, '_lead_campaign', true ) as $key => $value ) {
		$source[] = $key . '=' . $value;
	}

	return array_map(
		'core_lead_export_cell',
		array(
			$lead->post_date,
			(string) get_post_meta( $lead->ID, '_lead_name', true ),
			(string) get_post_meta( $lead->ID, '_lead_phone', true ),
			$lead->post_content,
			0 < $subject_id ? get_the_title( $subject_id ) : '',
			(string) get_post_meta( $lead->ID, '_lead_page_url', true ),
			(string) get_post_meta( $lead->ID, '_lead_language', true ),
			implode( ', ', $source ),
			(string) get_post_meta( $lead->ID, '_lead_fill_seconds', true ),
		)
	);
}

/**
 * Hand the leads of the current filter over as a CSV file.
 *
 * @return void
 */
function core_export_leads(): void {
	$type = get_post_type_object( 'lead' );

	if ( null === $type || ! current_user_can( $type->cap->edit_posts ) ) {
		wp_die(
			esc_html__( 'You are not allowed to export leads.', 'east-property' ),
			'',
			array( 'response' => 403 )
		);
	}

	check_admin_referer( 'export_leads' );

	$status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
	$query  = new WP_Query(
		array(
			'post_type'      => 'lead',
			'post_status'    => '' !== $status && 'all' !== $status ? $status : 'any',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			's'              => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'm'              => isset( $_GET['m'] ) ? absint( $_GET['m'] ) : 0,
		)
	);

	$subjects = array();
	foreach ( $query->posts as $lead ) {
		$subject = (int) ( get_post_meta( $lead->ID, '_lead_unit_id', true )
						   ?: get_post_meta( $lead->ID, '_lead_property_id', true ) );

		if ( 0 < $subject ) {
			$subjects[] = $subject;
		}
	}

	if ( ! empty( $subjects ) ) {
		_prime_post_caches( array_unique( $subjects ), false, false );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=leads-' . gmdate( 'Y-m-d' ) . '.csv' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv(
		$out,
		array(
			__( 'Date', 'east-property' ),
			__( 'Name', 'east-property' ),
			__( 'Phone', 'east-property' ),
			__( 'Comment', 'east-property' ),
			__( 'Listing', 'east-property' ),
			__( 'Page', 'east-property' ),
			__( 'Language', 'east-property' ),
			__( 'Source', 'east-property' ),
			__( 'Fill time, s', 'east-property' ),
		),
		';',
		'"',
		'',
		"\r\n"
	);

	foreach ( $query->posts as $lead ) {
		fputcsv( $out, core_lead_export_row( $lead ), ';', '"', '', "\r\n" );
	}

	fclose( $out );
	exit;
}

add_action( 'admin_post_export_leads', 'core_export_leads' );
