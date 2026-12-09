<?php
/**
 * Al functionality for properties. Search, filters, etc.
 */

/**
 * Get properties list by filters if they is set
 *
 * @param int $limit
 * @param bool $skip_filters
 *
 * @return array
 */
function get_properties( int $limit = - 1, bool $skip_filters = false, array $args = array() ): array {
	$args['current_language'] = core_get_current_language();
	$args['current_page']     = pagination_get_current_page() ?? 1;
	$args['skip_filters']     = $skip_filters;
	$args['limit']            = $limit;

	if ( null !== core_request_price_bound( 'min_price' ) || null !== core_request_price_bound( 'max_price' ) ) {
		$args['currency'] = core_display_currency();
	}

	$cache_key = core_generate_cache_key(
		'properties',
		'properties_listings',
		array(
			'country',
			'location',
			'available',
			'developer',
			'property_type',
			'min_price',
			'max_price',
			'galleries',
			'sort',
		),
		$args
	);

	static $memo = array();
	if ( isset( $memo[ $cache_key ] ) ) {
		return $memo[ $cache_key ];
	}

	$is_cached  = empty( $args['no_cache'] );
	$properties = $is_cached ? wp_cache_get( $cache_key, 'properties' ) : false;
	if ( false !== $properties ) {
		$memo[ $cache_key ] = $properties;

		return $properties;
	}

	$properties = core_query_properties( $limit, $skip_filters, $args );

	if ( ! empty( $args['specifications'] ) ) {
		$specifications = \Entities\Property::get_specifications( array_column( $properties['items'], 'ID' ) );

		foreach ( $properties['items'] as $key => $item ) {
			$properties['items'][ $key ]['specifications'] = $specifications[ $item['ID'] ] ?? array();
		}
	}

	if ( ! empty( $args['galleries'] ) ) {
		$galleries = \Entities\Property::get_galleries( array_column( $properties['items'], 'ID' ) );

		foreach ( $properties['items'] as $key => $item ) {
			$properties['items'][ $key ]['gallery'] = $galleries[ $item['ID'] ] ?? array();
		}
	}

	if ( $is_cached ) {
		wp_cache_set( $cache_key, $properties, 'properties', DAY_IN_SECONDS );
	}
	$memo[ $cache_key ] = $properties;

	return $properties;
}

/**
 * Titles of every published project
 *
 * @return array
 */
function get_properties_names(): array {
	$current_language = core_get_current_language();
	$cache_key        = 'properties_names_' . $current_language;

	static $memo = array();
	if ( isset( $memo[ $cache_key ] ) ) {
		return $memo[ $cache_key ];
	}

	$names = wp_cache_get( $cache_key, 'properties' );
	if ( false === $names ) {
		$names = core_query_properties_names( $current_language );

		wp_cache_set( $cache_key, $names, 'properties', DAY_IN_SECONDS );
	}

	$memo[ $cache_key ] = $names;

	return $names;
}

/**
 * The project titles, uncached
 *
 * Split out of get_properties_names() the same way the listing is, so the cache
 * can rebuild it after the response.
 *
 * @param string $language Polylang slug; empty counts every language.
 *
 * @return array
 */
function core_query_properties_names( string $language = '' ): array {
	global $wpdb;

	$params = array( 'property', 'publish' );

	$language_join  = '';
	$language_where = '';
	if ( '' !== $language ) {
		$language_join  = "INNER JOIN {$wpdb->term_relationships} AS pll_language_relation
				ON pll_language_relation.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} AS pll_language_taxonomy
				ON pll_language_taxonomy.term_taxonomy_id = pll_language_relation.term_taxonomy_id
				AND pll_language_taxonomy.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} AS pll_language
				ON pll_language.term_id = pll_language_taxonomy.term_id";
		$language_where = 'AND pll_language.slug = %s';
		$params[]       = $language;
	}

	$sql = "SELECT 
    			p.ID,
    			p.post_title
			FROM {$wpdb->posts} AS p
			{$language_join}
			WHERE p.post_type = %s
			  AND p.post_status = %s
			  {$language_where}
			ORDER BY p.post_title ASC";

	return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) ?: array();
}

/**
 * Translated label of a property type or ownership choice
 *
 * @param string $value Stored choice key.
 *
 * @return string
 */
function core_property_choice_label( string $value ): string {
	$labels = array(
		'apartment'  => __( 'Apartment', 'east-property' ),
		'villa'      => __( 'Villa', 'east-property' ),
		'townhouse'  => __( 'Townhouse', 'east-property' ),
		'penthouse'  => __( 'Penthouse', 'east-property' ),
		'house'      => __( 'House', 'east-property' ),
		'office'     => __( 'Office', 'east-property' ),
		'freehold'   => __( 'Freehold', 'east-property' ),
		'leasehold'  => __( 'Leasehold', 'east-property' ),
		'commonhold' => __( 'Commonhold', 'east-property' ),
		'strata'     => __( 'Strata', 'east-property' ),
		'usufruct'   => __( 'Usufruct', 'east-property' ),
		'joint'      => __( 'Joint Ownership', 'east-property' ),
		'fractional' => __( 'Fractional Ownership', 'east-property' ),
	);

	$key = strtolower( trim( $value ) );

	return $labels[ $key ] ?? $value;
}

/**
 * Every property matching the current filters, shaped for the map
 *
 * The map tab has no pagination, so it gets the whole matching set instead of
 * the page the listing shows. Unit counts are counted from the units: the
 * units_count meta counts every row pointing at a project whatever its post
 * status or language, which is why a marker showed two units while the list
 * beside it showed one.
 *
 * @return array
 */
function get_map_properties( array $args = array() ): array {
	$args['current_language'] = core_get_current_language();

	if ( null !== core_request_price_bound( 'min_price' ) || null !== core_request_price_bound( 'max_price' ) ) {
		$args['currency'] = core_display_currency();
	}

	$cache_key = core_generate_cache_key(
		'map_properties',
		'properties_listings',
		array(
			'country',
			'location',
			'available',
			'developer',
			'property_type',
			'min_price',
			'max_price',
			'sort',
			'property_id',
		),
		$args
	);

	static $memo = array();
	if ( isset( $memo[ $cache_key ] ) ) {
		return $memo[ $cache_key ];
	}

	$properties = wp_cache_get( $cache_key, 'properties' );
	if ( false === $properties ) {
		$properties = core_query_map_properties( $args );

		wp_cache_set( $cache_key, $properties, 'properties', DAY_IN_SECONDS );
	}

	$memo[ $cache_key ] = $properties;

	return $properties;
}

/**
 * The map dataset, uncached
 *
 * @param string $language Polylang slug.
 * @param array $args Same extra filters get_properties() takes, developer among them.
 *
 * @return array
 */
function core_query_map_properties( array $args = array() ): array {
	$args['for_map'] = true;

	$properties = core_query_properties( 0, false, $args );
	$items      = $properties['items'] ?? array();

	if ( empty( $items ) ) {
		return array();
	}

	/*
	 * Units of both languages carry the id of the original project, so a
	 * translated project is referenced by none of them. Counts are collected
	 * across the whole translation group, the same way Property::get_units()
	 * looks units up.
	 */
	$groups = array();
	foreach ( $items as $item ) {
		$property_id            = (int) $item['ID'];
		$groups[ $property_id ] = core_property_linked_ids( $property_id );
	}

	$counts = core_property_unit_counts( array_merge( ...array_values( $groups ) ), $args['current_language'] );

	foreach ( $items as $key => $item ) {
		$count = 0;
		foreach ( $groups[ (int) $item['ID'] ] as $linked_id ) {
			$count += $counts[ $linked_id ] ?? 0;
		}

		if ( 0 === $count ) {
			unset( $items[ $key ] );

			continue;
		}

		$items[ $key ]['units_count'] = $count;
	}

	return array_values( $items );
}

/**
 * A project together with its translations
 *
 * Mirrors Property::linked_property_ids(), which is private to the entity.
 *
 * @param int $property_id Project id.
 *
 * @return array
 */
function core_property_linked_ids( int $property_id ): array {
	$ids = array( $property_id );

	if ( function_exists( 'pll_get_post_translations' ) ) {
		foreach ( pll_get_post_translations( $property_id ) as $translation ) {
			$ids[] = (int) $translation;
		}
	}

	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Published units per project, counted from the units themselves
 *
 * One aggregate for the whole page of projects instead of a count per project.
 *
 * @param array $property_ids Project ids.
 * @param string $language Polylang slug; empty counts every language. On a
 *                         language other than the default, units still awaiting
 *                         translation are left out, the way the listing does it.
 *
 * @return array Count per project id.
 */
function core_property_unit_counts( array $property_ids, string $language = '' ): array {
	global $wpdb;

	$property_ids = array_values( array_unique( array_filter( array_map( 'intval', $property_ids ) ) ) );

	if ( empty( $property_ids ) ) {
		return array();
	}

	$params = array( 'unit', 'publish' );

	$language_join = '';
	if ( '' !== $language ) {
		$language_join = "INNER JOIN {$wpdb->term_relationships} AS pll_language_relation
				ON pll_language_relation.object_id = u.ID
			INNER JOIN {$wpdb->term_taxonomy} AS pll_language_taxonomy
				ON pll_language_taxonomy.term_taxonomy_id = pll_language_relation.term_taxonomy_id
				AND pll_language_taxonomy.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} AS pll_language
				ON pll_language.term_id = pll_language_taxonomy.term_id
				AND pll_language.slug = %s";
		$params[]      = $language;
	}

	$flag_join  = '';
	$flag_where = '';
	if ( core_is_awaiting_translation_hidden( $language ) ) {
		$flag_join  = "LEFT JOIN {$wpdb->postmeta} AS pm_need_translate
				ON pm_need_translate.post_id = u.ID
				AND pm_need_translate.meta_key = 'need_translate'";
		$flag_where = 'AND pm_need_translate.post_id IS NULL';
	}

	$params[]     = 'property';
	$placeholders = implode( ',', array_fill( 0, count( $property_ids ), '%d' ) );
	$params       = array_merge( $params, $property_ids );

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT CAST(pm.meta_value AS UNSIGNED) AS property_id, COUNT(*) AS units_count
			FROM {$wpdb->postmeta} AS pm
			INNER JOIN {$wpdb->posts} AS u
				ON u.ID = pm.post_id
				AND u.post_type = %s
				AND u.post_status = %s
			{$language_join}
			{$flag_join}
			WHERE pm.meta_key = %s
			  AND CAST(pm.meta_value AS UNSIGNED) IN ({$placeholders})
			  {$flag_where}
			GROUP BY property_id",
			$params
		),
		ARRAY_A
	);

	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (int) $row['property_id'] ] = (int) $row['units_count'];
	}

	return $counts;
}

/**
 * The properties listing for the current filters, uncached.
 *
 * Split out of get_properties() so the cache can rebuild it after the response;
 * the body is unchanged.
 *
 * @param int $limit
 * @param bool $skip_filters
 * @param array $args
 *
 * @return array
 */
function core_query_properties(
	int $limit,
	bool $skip_filters,
	array $args = array()
): array {
	global $wpdb;

	$is_map = ! empty( $args['for_map'] );

	if ( 0 > $limit ) {
		$limit = PROPERTIES_PER_PAGE;
	}
	$offset = ( ( $args['current_page'] ?? 1 ) - 1 ) * $limit;

	$joins  = array();
	$where  = array( 'p.post_type = %s' );
	$params = array( 'property' );

	$country_where = core_country_listing_where( 'p.ID', (string) ( $args['country'] ?? '' ) );

	if ( '' !== $country_where ) {
		$where[] = $country_where;
	}

	if ( empty( $args['draft'] ) ) {
		$where[]  = 'p.post_status = %s';
		$params[] = 'publish';

		if ( core_is_awaiting_translation_hidden( (string) ( $args['current_language'] ?? '' ) ) ) {
			$joins[] = "LEFT JOIN {$wpdb->postmeta} AS pm_need_translate
				ON pm_need_translate.post_id = p.ID
				AND pm_need_translate.meta_key = 'need_translate'";
			$where[] = 'pm_need_translate.post_id IS NULL';
		}
	}

	if ( ! empty( $_REQUEST['available'] ) && 'all' !== $_REQUEST['available'] ) {
		if ( 'ready' === $_REQUEST['available'] ) {
			$date_to   = date( 'Ymd' );
			$date_from = '20000101';
		} elseif ( 'in_construction' === $_REQUEST['available'] ) {
			$date_to   = date( 'Ymd', strtotime( '+20 years' ) );
			$date_from = date( 'Ymd' );
		} else {
			$year      = sanitize_text_field( wp_unslash( $_REQUEST['available'] ) );
			$date_to   = date( 'Ymd', strtotime( $year . '1231' ) );
			$date_from = '20000101';
		}

		$joins[] = "
			INNER JOIN {$wpdb->postmeta} AS pm_delivery_date
				ON pm_delivery_date.post_id = p.ID
				AND pm_delivery_date.meta_key = 'delivery_date'
		";

		if ( ! empty( $date_from ) ) {
			$where[]  = 'pm_delivery_date.meta_value >= %s';
			$params[] = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where[]  = 'pm_delivery_date.meta_value <= %s';
			$params[] = $date_to;
		}
	}

	if ( ! empty( $_REQUEST['property_type'] ) && 'all' !== $_REQUEST['property_type'] ) {
		$property_type = sanitize_text_field( wp_unslash( $_REQUEST['property_type'] ) );
		$joins[]       = "
			INNER JOIN {$wpdb->postmeta} AS pm_property_type
				ON pm_property_type.post_id = p.ID
				AND pm_property_type.meta_key = 'property_type'
		";
		$where[]       = 'pm_property_type.meta_value = %s';
		$params[]      = $property_type;
	}

	$status = (string) ( $args['status'] ?? '' );

	if ( 'waiting' === $status ) {
		$where[]  = 'p.post_status = %s';
		$params[] = 'draft';
	}

	if ( 'promoted' === $status ) {
		$joins[] = "
			INNER JOIN {$wpdb->postmeta} AS pm_status
				ON pm_status.post_id = p.ID
				AND pm_status.meta_key = 'boost_score'
		";
		$where[] = 'CAST(pm_status.meta_value AS SIGNED) > 0';
	}

	if ( 'error' === $status ) {
		$joins[] = "
			INNER JOIN {$wpdb->postmeta} AS pm_status
				ON pm_status.post_id = p.ID
				AND pm_status.meta_key = 'is_wait_user_actions'
		";
		$where[] = 'CAST(pm_status.meta_value AS SIGNED) = 1';
	}

	$joins[]         = "
			LEFT JOIN {$wpdb->term_relationships} AS tr_location
				ON tr_location.object_id = p.ID
			LEFT JOIN {$wpdb->term_taxonomy} AS tt_location
				ON tt_location.term_taxonomy_id = tr_location.term_taxonomy_id
				AND tt_location.taxonomy = 'location'
			LEFT JOIN {$wpdb->terms} AS t_location
				ON t_location.term_id = tt_location.term_id
		";
	$location_filter = $args['location'] ?? $_REQUEST['location'] ?? '';
	$location_filter = is_scalar( $location_filter ) ? (string) $location_filter : '';
	if ( '' !== $location_filter && 'all' !== $location_filter ) {
		$scope_join = core_location_scope_join( 'p.ID', core_location_scope_term( wp_unslash( $location_filter ) ) );

		if ( '' === $scope_join ) {
			$where[] = '1 = 0';
		} else {
			$joins[] = $scope_join;
		}
	}

	$joins[] = "LEFT JOIN {$wpdb->postmeta} AS pm_units_count
				ON pm_units_count.post_id = p.ID
				AND pm_units_count.meta_key = 'units_count'";

	if ( ! $skip_filters && ! $is_map ) {
		$where[] = "CAST(COALESCE(pm_units_count.meta_value, '0') AS UNSIGNED) > 0";
	}

	$filter_min_price = core_request_price_bound( 'min_price' );
	$filter_max_price = core_request_price_bound( 'max_price' );
	if ( ! $skip_filters && ( null !== $filter_min_price || null !== $filter_max_price ) ) {
		$joins[] = "
			INNER JOIN {$wpdb->postmeta} AS pm_price
				ON pm_price.post_id = p.ID
				AND pm_price.meta_key = 'price'
			LEFT JOIN {$wpdb->postmeta} AS pm_price_base
				ON pm_price_base.post_id = p.ID
				AND pm_price_base.meta_key = 'price_base'
		";

		$price_sql = 'COALESCE( CAST( pm_price_base.meta_value AS UNSIGNED ), CAST( pm_price.meta_value AS UNSIGNED ) )';

		if ( null !== $filter_min_price ) {
			$where[]  = $price_sql . ' >= %d';
			$params[] = $filter_min_price;
		}
		if ( null !== $filter_max_price ) {
			$where[]  = $price_sql . ' <= %d';
			$params[] = $filter_max_price;
		}
	}

	$developer = $args['developer'] ?? $_REQUEST['developer'] ?? '';
	if ( ! empty( $developer ) && 'all' !== $developer ) {
		$developer_filter = (int) sanitize_text_field( wp_unslash( $developer ) );
		if ( ( ! $skip_filters || isset( $args['developer'] ) ) && $developer_filter > 0 ) {
			$joins[] = "
				INNER JOIN {$wpdb->postmeta} AS pm_developer
					ON pm_developer.post_id = p.ID
					AND pm_developer.meta_key = 'developer_rel'
			";

			$where[]  = 'CAST(pm_developer.meta_value AS UNSIGNED) = %d';
			$params[] = $developer_filter;
		}
	}

	$joins[] = "
		LEFT JOIN {$wpdb->postmeta} AS pm_label_delivery
			ON pm_label_delivery.post_id = p.ID
			AND pm_label_delivery.meta_key = 'delivery_date'
		LEFT JOIN {$wpdb->postmeta} AS pm_label_popular
			ON pm_label_popular.post_id = p.ID
			AND pm_label_popular.meta_key = 'is_popular'
		LEFT JOIN {$wpdb->postmeta} AS pm_label_premium
			ON pm_label_premium.post_id = p.ID
			AND pm_label_premium.meta_key = 'is_premium_developer'
		LEFT JOIN {$wpdb->postmeta} AS pm_latitude
			ON pm_latitude.post_id = p.ID
			AND pm_latitude.meta_key = 'latitude'
		LEFT JOIN {$wpdb->postmeta} AS pm_longitude
			ON pm_longitude.post_id = p.ID
			AND pm_longitude.meta_key = 'longitude'
	";

	// A marker without coordinates is dropped anyway, so it never leaves the database.
	if ( $is_map ) {
		$where[] = "pm_latitude.meta_value <> ''";
		$where[] = "pm_longitude.meta_value <> ''";
	}

	//add polylang support
	if ( function_exists( 'pll_current_language' ) ) {
		$joins[] = "INNER JOIN {$wpdb->term_relationships} AS pll_language_relation
    					ON pll_language_relation.object_id = p.ID";
		$joins[] = "INNER JOIN {$wpdb->term_taxonomy} AS pll_language_taxonomy
						ON pll_language_taxonomy.term_taxonomy_id =
						   pll_language_relation.term_taxonomy_id
						AND pll_language_taxonomy.taxonomy = 'language'";
		$joins[] = "INNER JOIN {$wpdb->terms} AS pll_language
						ON pll_language.term_id = pll_language_taxonomy.term_id
						AND pll_language.slug = '{$args['current_language']}'";
	}

	if ( ! empty( $args['author_id'] ) ) {
		$author_id = (int) $args['author_id'];
		if ( $author_id > 0 ) {
			$where[]  = 'p.post_author = %d';
			$params[] = $author_id;
		}
	}

	if ( ! empty( $args['search'] ) ) {
		$search   = 'p.post_title LIKE %s';
		$params[] = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';

		if ( ctype_digit( (string) $args['search'] ) ) {
			$search   .= ' OR p.ID = %d';
			$params[] = (int) $args['search'];
		}

		$where[] = '( ' . $search . ' )';
	}

	$sort = $is_map ? '' : core_get_listing_sort( $args['sort'] ?? null );

	if ( 'price_desc' === $sort || 'price_asc' === $sort ) {
		$joins[] = "
			LEFT JOIN (
				SELECT COALESCE(sort_sibling.object_id, sort_prices.property_id) AS project_id,
					MIN(sort_prices.min_price) AS min_price
				FROM (
					SELECT CAST(pm_sort_property.meta_value AS UNSIGNED) AS property_id,
						MIN(NULLIF(CAST(COALESCE(pm_sort_price_base.meta_value, pm_sort_price.meta_value) AS UNSIGNED), 0)) AS min_price
					FROM {$wpdb->posts} AS sort_unit
					INNER JOIN {$wpdb->postmeta} AS pm_sort_property
						ON pm_sort_property.post_id = sort_unit.ID
						AND pm_sort_property.meta_key = 'property'
					INNER JOIN {$wpdb->postmeta} AS pm_sort_price
						ON pm_sort_price.post_id = sort_unit.ID
						AND pm_sort_price.meta_key = 'price'
					LEFT JOIN {$wpdb->postmeta} AS pm_sort_price_base
						ON pm_sort_price_base.post_id = sort_unit.ID
						AND pm_sort_price_base.meta_key = 'price_base'
					WHERE sort_unit.post_type = 'unit'
						AND sort_unit.post_status = 'publish'
					GROUP BY property_id
				) AS sort_prices
				LEFT JOIN (
					{$wpdb->term_relationships} AS sort_group
					INNER JOIN {$wpdb->term_taxonomy} AS sort_group_taxonomy
						ON sort_group_taxonomy.term_taxonomy_id = sort_group.term_taxonomy_id
						AND sort_group_taxonomy.taxonomy = 'post_translations'
				) ON sort_group.object_id = sort_prices.property_id
				LEFT JOIN {$wpdb->term_relationships} AS sort_sibling
					ON sort_sibling.term_taxonomy_id = sort_group.term_taxonomy_id
				GROUP BY COALESCE(sort_sibling.object_id, sort_prices.property_id)
			) AS sort_price ON sort_price.project_id = p.ID
		";
	}

	$orders    = array(
		'price_desc'   => 'MIN(sort_price.min_price) IS NULL, MIN(sort_price.min_price) DESC, p.ID DESC',
		'price_asc'    => 'MIN(sort_price.min_price) IS NULL, MIN(sort_price.min_price) ASC, p.ID DESC',
		'newest'       => 'p.post_date DESC, p.ID DESC',
		'oldest'       => 'p.post_date ASC, p.ID ASC',
		'handover_asc' => "COALESCE(MIN(pm_label_delivery.meta_value), '') = '', MIN(pm_label_delivery.meta_value) ASC, p.ID DESC",
	);
	$order_sql = $orders[ $sort ] ?? 'p.post_title ASC';
	$join_sql  = implode( "\n", $joins );
	$where_sql = implode( "\nAND ", $where );
	/*
	 * The map draws markers only and is not paginated: it takes four columns
	 * and the whole matching set instead of one page of full rows.
	 */
	$select    = $is_map
		? "
			p.ID,
			p.post_title,
			pm_latitude.meta_value AS latitude,
			pm_longitude.meta_value AS longitude"
		: "
			p.ID,
			p.post_title,
			p.post_author AS author_id,
			t_location.term_id AS location_term_id,
			t_location.name AS location_name,
			pm_label_delivery.meta_value AS delivery_date,
			pm_label_popular.meta_value AS is_popular,
			pm_label_premium.meta_value AS is_premium_developer,
			pm_latitude.meta_value AS latitude,
			pm_longitude.meta_value AS longitude,
			pm_units_count.meta_value AS units_count,
			COUNT(*) OVER() AS total_count";
	$limit_sql = $is_map ? '' : 'LIMIT %d OFFSET %d';
	$sql       = "
		SELECT {$select}
		FROM {$wpdb->posts} AS p
		{$join_sql}
		WHERE {$where_sql}
		GROUP BY p.ID
		ORDER BY {$order_sql}
		{$limit_sql}
	";

	if ( ! $is_map ) {
		$params[] = $limit;
		$params[] = $offset;
	}

	$query            = $wpdb->prepare( $sql, $params );
	$properties_posts = $wpdb->get_results( $query, ARRAY_A );

	/*
	 * Terms are primed for the map only: permalinks go through Polylang, which
	 * reads the language term of every post, and hundreds of markers turn that
	 * into thousands of term queries.
	 */
	_prime_post_caches(
		array_column( $properties_posts, 'ID' ),
		$is_map,
		false
	);

	foreach ( $properties_posts as $key => $row ) {
		if ( ! $is_map ) {
			$properties_posts[ $key ]['labels'] = core_property_labels( $row );
		}

		$properties_posts[ $key ]['url'] = get_the_permalink( $row['ID'] );
	}

	return array(
		'items' => $properties_posts,
		'total' => $is_map
			? count( $properties_posts )
			: ( ! empty( $properties_posts[0]['total_count'] ) ? (int) $properties_posts[0]['total_count'] : 0 ),
	);
}

/**
 * Labels of a project, built from the values core_query_properties() selects.
 *
 * Mirrors Property::get_labels(); the dates and the wording stay in PHP because
 * date_i18n() and the text domain have no SQL equivalent.
 *
 * @param array $row Row with delivery_date, is_popular and is_premium_developer.
 *
 * @return array
 */
function core_property_labels( array $row ): array {
	$labels = array();

	$delivery_date = $row['delivery_date'] ?? '';
	if ( ! empty( $delivery_date ) ) {
		if ( strtotime( $delivery_date ) < time() ) {
			$labels[] = array(
				'name'  => __( 'Ready', 'east-property' ),
				'color' => 'black',
			);
		} else {
			$labels[] = array(
				'name'  => __( 'Handover:', 'east-property' ) . ' ' . get_handover_date( $delivery_date ),
				'color' => 'orange',
			);
		}
	}

	if ( ! empty( $row['is_popular'] ) ) {
		$labels[] = array(
			'name'  => 'Popular',
			'color' => 'red',
		);
	}

	if ( ! empty( $row['is_premium_developer'] ) ) {
		$labels[] = array(
			'name'  => 'Premium Developer',
			'color' => 'black',
		);
	}

	return $labels;
}

/**
 * Content for sidebar on the map.
 */
function ajax_get_map_property(): void {
	//check_ajax_referer( 'get_filtered_properties' ); //TODO Check, maybe javascript was cached it

	$property_id = sanitize_text_field( $_REQUEST['property_id'] ) ?? null;
	if ( null === $property_id ) {
		wp_send_json_error( array( 'message' => 'Property ID is required' ) );
	}

	$property = new \Entities\Property( $property_id );

	$units          = array();
	$property_units = $property->get_units();
	$units_total    = (int) ( $property_units['total'] ?? 0 );
	if ( ! empty( $property_units['items'] ) ) {
		foreach ( $property_units['items'] as $unit ) {
			$units[] = array(
				'id'    => $unit['ID'],
				'price' => get_price_html( $unit['price'] ),
				'image' => $unit['gallery'][0]['sizes']['medium'] ?? '',
				'beds'  => core_is_office_type( (string) ( $unit['unit_type'] ?? '' ) ) ? '' : $unit['bedrooms'],
				'area'  => $unit['area_size'],
				'url'   => $unit['url'],
			);
		}
	}

	$prop_images = array();
	$gallery     = $property->get_gallery();
	foreach ( $gallery as $image ) {
		if ( str_contains( $image['sizes']['large'], 'no-image' ) ) {
			continue;
		}

		$prop_images[] = ( ! empty( $image['sizes']['large'] ) ) ? $image['sizes']['large'] : $image['url'];
	}

	ob_start();

	get_component_template(
		'cards/map-sidebar',
		array(
			'title'           => $property->get_title(),
			'location'        => $property->get_location()->name ?? '',
			'gallery'         => $prop_images,
			'units_available' => $units_total,
			'price_from'      => $property->get_price_html(),
			'units'           => $units,
			'developer_name'  => $property->get_developer()?->get_title() ?? '',
			'delivery_date'   => $property->get_delivery_date(),
		)
	);

	$map_property_html = ob_get_clean();

	wp_send_json_success(
		array(
			'map_property_html' => $map_property_html,
		)
	);
}

add_action( 'wp_ajax_get_map_property', 'ajax_get_map_property' );
add_action( 'wp_ajax_nopriv_get_map_property', 'ajax_get_map_property' );

/**
 * Get array of properties with units more than 0 ordered by count
 *
 * @return array
 */
function get_properties_by_count_of_units(): array {
	global $wpdb;

	$current_language = core_get_current_language();

	$cache_key = core_generate_cache_key(
		'properties_by_count_of_units',
		'units_listings',
		array(),
		array(
			'current_language' => $current_language,
		)
	);

	static $memo = array();
	if ( isset( $memo[ $cache_key ] ) ) {
		return $memo[ $cache_key ];
	}

	$properties = wp_cache_get( $cache_key, 'properties' );
	if ( false !== $properties ) {
		$memo[ $cache_key ] = $properties;

		return $properties;
	}

	$params = array();

	$joins = "
				JOIN {$wpdb->term_relationships} tr ON tr.object_id = u.ID
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'language'
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = %s
			";

	$params[] = $current_language;

	$joins .= "
		LEFT JOIN {$wpdb->postmeta} AS pm_latitude
			ON pm_latitude.post_id = p.ID
			   AND pm_latitude.meta_key = 'latitude'
		LEFT JOIN {$wpdb->postmeta} AS pm_longitude
			ON pm_longitude.post_id = p.ID
			   AND pm_longitude.meta_key = 'longitude'
	";

	$query = "
			SELECT 
			    p.ID, 
			    COUNT(u.ID) as units_count,
				p.post_title,
				pm_latitude.meta_value AS latitude,
				pm_longitude.meta_value AS longitude
			FROM {$wpdb->posts} p
				JOIN {$wpdb->postmeta} pm ON pm.meta_value = p.ID AND pm.meta_key = 'property'
				JOIN {$wpdb->posts} u ON u.ID = pm.post_id AND u.post_type = 'unit' AND u.post_status = 'publish'
				{$joins}
			WHERE p.post_type = 'property' AND p.post_status = 'publish'
			GROUP BY p.ID
			HAVING units_count > 0
			ORDER BY units_count DESC
		";

	if ( ! empty( $params ) ) {
		$query = $wpdb->prepare( $query, $params );
	}

	$results = $wpdb->get_results( $query, ARRAY_A );

	_prime_post_caches(
		array_column( $results, 'ID' ),
		false,
		false
	);

	foreach ( $results as $key => $row ) {
		$results[ $key ]['url'] = get_the_permalink( $row['ID'] );
	}

	wp_cache_set( $cache_key, $results, 'properties', DAY_IN_SECONDS );

	$memo[ $cache_key ] = $results;

	return $results;
}

/**
 * Update important data for properties every 15 minutes
 *
 * @return void
 */
function auto_update_properties() {
	global $wpdb;

	//get 30 properties ordered by last_updated meta timestamp and call update_data()
	$posts = get_posts(
		array(
			'posts_per_page' => 30,
			'post_type'      => 'property',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'meta_key'       => 'last_updated',
			'orderby'        => 'meta_value_num',
			'order'          => 'DESC',
			'meta_query'     => array(
				array(
					'key'     => 'last_updated',
					'compare' => '<',
					'value'   => time(),
					'type'    => 'NUMERIC',
				),
			),
		)
	);

	if ( empty( $posts ) ) {
		return;
	}

	foreach ( $posts as $post_id ) {
		$property = new \Entities\Property( $post_id );
		$property->update_data();
	}
}

/**
 * Call WP Cron
 */
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'auto_update_properties' ) ) {
			wp_schedule_event( time(), 'twicedaily', 'auto_update_properties' );
		}

		auto_update_properties();
	}
);

/**
 * WhatsApp enquiry a visitor sends about a project.
 *
 * Carries a greeting and a question: the button used to send the listing line
 * meant for sharing, so the broker received a bare set of facts.
 *
 * @param Entities\Property $property
 *
 * @return string
 */
function core_property_enquiry_text( Entities\Property $property ): string {
	$decode    = static function ( string $value ): string {
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	};
	$title     = $decode( $property->get_title() );
	$developer = $property->get_developer();
	$url       = (string) get_permalink( $property->get_id() );

	if ( null !== $developer && '' !== trim( $developer->get_title() ) ) {
		return sprintf(
		/* translators: 1: project name, 2: developer name, 3: project URL. */
			__( 'Hello! I am interested in the %1$s project by %2$s. Could you tell me more about it? %3$s',
				'east-property' ),
			$title,
			$decode( $developer->get_title() ),
			$url
		);
	}

	return sprintf(
	/* translators: 1: project name, 2: project URL. */
		__( 'Hello! I am interested in the %1$s project. Could you tell me more about it? %2$s', 'east-property' ),
		$title,
		$url
	);
}

/**
 * Count the units bound to a project
 *
 * @param int $property_id
 *
 * @return int
 */
function core_count_property_units( int $property_id ): int {
	global $wpdb;

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(pm.post_id)
			 FROM {$wpdb->postmeta} pm
			 WHERE pm.meta_key = %s AND pm.meta_value = %s",
			'property',
			$property_id
		)
	);
}

/**
 * Store a fresh unit counter for a project
 *
 * @param int $property_id
 *
 * @return int
 */
function core_refresh_units_count( int $property_id ): int {
	$count = core_count_property_units( $property_id );

	update_post_meta( $property_id, 'units_count', $count );
	update_post_meta( $property_id, 'units_count_expired', time() + DAY_IN_SECONDS );

	return $count;
}

/**
 * Arguments the projects listing is built with.
 *
 * Shared so the SEO layer asks get_properties() for the same cache key the
 * template does, instead of running the listing a second time.
 *
 * @return array
 */
function core_properties_listing_args( array $scope = array() ): array {
	return $scope + array(
		'specifications' => true,
		'galleries'      => true,
	);
}

/**
 * Reset the project listings when a public project is saved, published or unpublished.
 *
 * @param int          $post_id     Post id.
 * @param WP_Post      $post        Post after the save.
 * @param bool         $update      Whether it was an update.
 * @param WP_Post|null $post_before Post before the save.
 *
 * @return void
 */
function core_flush_properties_on_save( int $post_id, WP_Post $post, bool $update, ?WP_Post $post_before ): void {
	if ( 'property' !== $post->post_type ) {
		return;
	}

	if ( 'publish' === $post->post_status || ( $post_before && 'publish' === $post_before->post_status ) ) {
		wp_cache_set_last_changed( 'properties_listings' );
	}
}

add_action( 'wp_after_insert_post', 'core_flush_properties_on_save', 10, 4 );

/**
 * Reset the project listings when a published project is deleted.
 *
 * @param int     $post_id Post id.
 * @param WP_Post $post    Deleted post.
 *
 * @return void
 */
function core_flush_properties_on_delete( int $post_id, WP_Post $post ): void {
	if ( 'property' === $post->post_type && 'publish' === $post->post_status ) {
		wp_cache_set_last_changed( 'properties_listings' );
	}
}

add_action( 'after_delete_post', 'core_flush_properties_on_delete', 10, 2 );

/**
 * Reset the project listings when a project gains its first unit or loses the last one.
 *
 * @param int    $meta_id    Meta id.
 * @param int    $post_id    Post id.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value New value.
 *
 * @return void
 */
function core_flush_properties_on_units_count( $meta_id, $post_id, $meta_key, $meta_value ): void {
	if ( 'units_count' !== $meta_key || 'property' !== get_post_type( (int) $post_id ) ) {
		return;
	}

	$was_listed = (int) get_post_meta( (int) $post_id, 'units_count', true ) > 0;

	if ( $was_listed !== (int) $meta_value > 0 ) {
		wp_cache_set_last_changed( 'properties_listings' );
	}
}

add_action( 'update_post_meta', 'core_flush_properties_on_units_count', 10, 4 );

/**
 * Reset the project listings when a project gets its first unit counter above zero.
 *
 * @param int    $post_id    Post id.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Value.
 *
 * @return void
 */
function core_flush_properties_on_units_count_added( $post_id, $meta_key, $meta_value ): void {
	if ( 'units_count' === $meta_key && (int) $meta_value > 0 && 'property' === get_post_type( (int) $post_id ) ) {
		wp_cache_set_last_changed( 'properties_listings' );
	}
}

add_action( 'add_post_meta', 'core_flush_properties_on_units_count_added', 10, 3 );
