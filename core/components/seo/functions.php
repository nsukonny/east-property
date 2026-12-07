<?php
/**
 * Sitemap, indexing and social preview rules.
 *
 * The XML sitemap is produced by Yoast SEO. Everything here narrows it down to
 * URLs that actually resolve and keeps generation cheap enough that a cold
 * request never runs into the gateway timeout.
 */

/**
 * Post types that have no public template and must stay out of the sitemap.
 *
 * Both archive.php and single.php redirect anything without a dedicated
 * template to /404, so these URLs are dead by construction.
 *
 * @return array
 */
function core_get_unroutable_post_types(): array {
	return array( 'agency' );
}

/**
 * Taxonomies without a public template.
 *
 * @return array
 */
function core_get_unroutable_taxonomies(): array {
	return array();
}

/**
 * Slugs of pages that must never be indexed. Shared by every language, since
 * Polylang keeps the slug per translation.
 *
 * @return array
 */
function core_get_noindex_page_slugs(): array {
	return array( 'account', 'register', 'reset-password' );
}

/**
 * Resolve the noindex page slugs to IDs across all languages.
 *
 * Only used while building the sitemap, so the queries run a handful of times
 * per generation rather than on every page view.
 *
 * @return array
 */
function core_get_noindex_page_ids(): array {
	static $ids = array();

	if ( ! empty( $ids ) ) {
		return $ids;
	}

	$found = array();
	foreach ( core_get_noindex_page_slugs() as $slug ) {
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'name'             => $slug,
				'post_status'      => 'publish',
				'numberposts'      => - 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $pages as $page ) {
			$found[] = absint( $page );
		}
	}

	$ids = array_values( array_unique( $found ) );

	return $ids;
}

/**
 * Keep unroutable post types out of the sitemap index.
 *
 * The incoming value is deliberately untyped: other callbacks on this filter
 * may hand over anything, and null on a typed parameter would be fatal.
 *
 * @param mixed $excluded Current decision.
 * @param string $post_type Post type name.
 *
 * @return bool
 */
function core_sitemap_exclude_post_type( $excluded, $post_type ): bool {
	if ( in_array( (string) $post_type, core_get_unroutable_post_types(), true ) ) {
		return true;
	}

	return (bool) $excluded;
}

add_filter( 'wpseo_sitemap_exclude_post_type', 'core_sitemap_exclude_post_type', 10, 2 );

/**
 * Keep unroutable taxonomies out of the sitemap index.
 *
 * @param mixed $excluded Current decision.
 * @param string $taxonomy Taxonomy name.
 *
 * @return bool
 */
function core_sitemap_exclude_taxonomy( $excluded, $taxonomy ): bool {
	if ( in_array( (string) $taxonomy, core_get_unroutable_taxonomies(), true ) ) {
		return true;
	}

	return (bool) $excluded;
}

add_filter( 'wpseo_sitemap_exclude_taxonomy', 'core_sitemap_exclude_taxonomy', 10, 2 );

/**
 * Drop post type archive links that have no template.
 *
 * Yoast puts the archive of a post type first in its section. `developers` and
 * `agency` declare has_archive but the theme has no archive-{type}.php, so
 * archive.php redirects them to /404.
 *
 * Hooked on the whole list at a late priority rather than on the single archive
 * URL, because Polylang appends a translated archive of its own — /ru/developers/
 * was dead the same way. Detected by template rather than by a list, so the
 * links return on their own once a template is added.
 *
 * @param mixed $links Links Yoast puts first in the section.
 * @param string $post_type Post type the section is for.
 *
 * @return array
 */
function core_sitemap_drop_templateless_archives( $links, $post_type ): array {
	$links     = (array) $links;
	$post_type = (string) $post_type;

	// For pages this holds the front page, not an archive.
	if ( 'page' === $post_type || 'post' === $post_type ) {
		return $links;
	}

	if ( '' !== locate_template( array( 'archive-' . $post_type . '.php' ) ) ) {
		return $links;
	}

	return array();
}

add_filter( 'wpseo_sitemap_post_type_first_links', 'core_sitemap_drop_templateless_archives', 99, 2 );

/**
 * Drop the account and auth pages from the sitemap.
 *
 * @param mixed $excluded_ids Post IDs Yoast already excludes.
 *
 * @return array
 */
function core_sitemap_exclude_utility_pages( $excluded_ids ): array {
	return array_merge( (array) $excluded_ids, core_get_noindex_page_ids() );
}

add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', 'core_sitemap_exclude_utility_pages' );

/**
 * Mark the account and auth pages noindex, so the sitemap and the meta robots
 * tag tell search engines the same thing.
 *
 * Matches on the slug of the page being rendered, which is already loaded — no
 * extra queries on a filter that runs for every request.
 *
 * @param mixed $robots Robots directives.
 *
 * @return array
 */
function core_noindex_utility_pages( $robots ): array {
	$robots = (array) $robots;

	if ( ! is_page() ) {
		return $robots;
	}

	$page = get_queried_object();
	if ( ! $page instanceof WP_Post ) {
		return $robots;
	}

	if ( ! in_array( $page->post_name, core_get_noindex_page_slugs(), true ) ) {
		return $robots;
	}

	$robots['index'] = 'noindex';

	return $robots;
}

add_filter( 'wpseo_robots_array', 'core_noindex_utility_pages' );

/**
 * Keep an empty project stub out of the index until someone fills it in.
 *
 * The unit importer has to publish a stub for a project the site lacks:
 * Unit::resolve_property_id() accepts a project only in `publish`, so under a
 * draft stub the unit counts as having no project at all — it moves to
 * /property/%unit%/ and the page drops everything about the building.
 * Publishing the stub is therefore the only way to keep the unit attached to
 * its project, and this is what stops the empty page being indexed meanwhile.
 *
 * Done here rather than through Yoast's own post meta on purpose: Yoast 28
 * serves robots from its indexables table, so writing
 * _yoast_wpseo_meta-robots-noindex during an import has no effect until the
 * indexable is rebuilt. This filter runs at output time and needs no reindex.
 *
 * Remove the flag once the project has content:
 *
 *     wp post meta delete <id> _core_import_stub
 *
 * @param mixed $robots Robots directives.
 *
 * @return array
 */
function core_noindex_import_stubs( $robots ): array {
	$robots = (array) $robots;

	// Без проверки is_singular(): она здесь возвращает false даже на странице
	// проекта — фильтр Yoast срабатывает в контексте, где состояние основного
	// запроса этому условию не отвечает. Проверено отладочным логом. Наличия
	// флага у запрошенного объекта достаточно и работает в любом контексте.
	$post_id = get_queried_object_id();
	if ( ! $post_id ) {
		return $robots;
	}

	if ( ! get_post_meta( $post_id, '_core_import_stub', true ) ) {
		return $robots;
	}

	$robots['index'] = 'noindex';

	return $robots;
}

add_filter( 'wpseo_robots_array', 'core_noindex_import_stubs' );

/**
 * Keep the same stubs out of the sitemap, so both channels agree.
 *
 * @param string $where WHERE clause Yoast built.
 * @param string $post_type Post type being listed.
 *
 * @return string
 */
function core_exclude_import_stubs_from_sitemap( $where, $post_type ): string {
	global $wpdb;

	if ( 'property' !== $post_type ) {
		return (string) $where;
	}

	return $where . $wpdb->prepare(
			" AND {$wpdb->posts}.ID NOT IN (
			SELECT post_id FROM {$wpdb->postmeta}
			WHERE meta_key = %s AND meta_value = %s
		)",
			'_core_import_stub',
			'1'
		);
}

add_filter( 'wpseo_posts_where', 'core_exclude_import_stubs_from_sitemap', 10, 2 );

/*
 * ---------------------------------------------------------------------------
 * Only units that resolve
 * ---------------------------------------------------------------------------
 *
 * A unit without a published project renders from its own data alone, at
 * /property/%unit%/ — no building, no location, no payment plan. That used to
 * be a 404 and the exclusion below followed from it; since
 * core_unit_project_slug() the page works, so keeping it out of the sitemap is
 * now a choice about thin content rather than about dead links. Filtered in
 * SQL rather than per entry, so the page counts in the sitemap index stay
 * consistent with the pages themselves.
 *
 * EXISTS rather than a JOIN on purpose: Yoast counts rows with a plain
 * COUNT(wp_posts.ID), so a duplicated meta row would inflate the count and
 * repeat URLs. Duplicated postmeta is a real condition in this database.
 */

/**
 * Restrict the unit sitemap to units whose project is a published property.
 *
 * Appended after Yoast's own WHERE conditions, hence the leading AND.
 *
 * @param mixed $where Existing SQL, false or an empty string by default.
 * @param string $post_type Post type being queried.
 *
 * @return string
 */
function core_sitemap_units_where( $where, $post_type ): string {
	global $wpdb;

	$where = is_string( $where ) ? $where : '';

	if ( 'unit' !== (string) $post_type ) {
		return $where;
	}

	return $where . "
		AND EXISTS (
			SELECT 1
			FROM {$wpdb->postmeta} AS core_pm_property
			INNER JOIN {$wpdb->posts} AS core_project
				ON core_project.ID = CAST( core_pm_property.meta_value AS UNSIGNED )
			WHERE core_pm_property.post_id = {$wpdb->posts}.ID
				AND core_pm_property.meta_key = 'property'
				AND core_project.post_type = 'property'
				AND core_project.post_status = 'publish'
		)
	";
}

add_filter( 'wpseo_posts_where', 'core_sitemap_units_where', 10, 2 );
add_filter( 'wpseo_typecount_where', 'core_sitemap_units_where', 10, 2 );

/*
 * ---------------------------------------------------------------------------
 * Generation cost
 * ---------------------------------------------------------------------------
 */

/**
 * Turn on Yoast's sitemap cache, which ships off — every request otherwise
 * rebuilds the whole sitemap.
 *
 * Skipped when Polylang serves languages from separate domains or subdomains:
 * it disables this cache on purpose there, because Yoast would keep only one
 * domain in the cached copy.
 *
 * @param mixed $enabled Current decision.
 *
 * @return bool
 */
function core_enable_sitemap_cache( $enabled ): bool {
	$options = get_option( 'polylang' );
	if ( is_array( $options ) && isset( $options['force_lang'] ) && (int) $options['force_lang'] > 1 ) {
		return (bool) $enabled;
	}

	return true;
}

add_filter( 'wpseo_enable_xml_sitemap_transient_caching', 'core_enable_sitemap_cache' );

// Images are the bulk of both the build time and the payload, and this catalogue
// does not rely on image search.
add_filter( 'wpseo_xml_sitemap_include_images', '__return_false' );

/**
 * Smaller pages: the cold build of a 1000 URL page was the source of the 504.
 *
 * @return int
 */
function core_sitemap_entries_per_page(): int {
	return 500;
}

add_filter( 'wpseo_sitemap_entries_per_page', 'core_sitemap_entries_per_page' );

/**
 * Let the page cache and the crawlers hold on to a sitemap. Yoast sends no
 * caching headers of its own.
 *
 * @param mixed $headers Headers to send.
 *
 * @return array
 */
function core_sitemap_cache_headers( $headers ): array {
	$headers = (array) $headers;

	$headers['Cache-Control: public, max-age=3600, stale-while-revalidate=86400'] = '';

	return $headers;
}

add_filter( 'wpseo_sitemap_http_headers', 'core_sitemap_cache_headers' );

/**
 * Query parameters that mark a listing as filtered. Pagination is not one of them.
 *
 * @return array
 */
function core_get_listing_filter_params(): array {
	return array(
		'country',
		'location',
		'developer',
		'beds',
		'baths',
		'available',
		'property_type',
		'min_price',
		'max_price',
		'price',
		'area',
		'sort',
		'orderby',
		'listing_type',
		'units',
		'search',
		'filtered',
	);
}

/**
 * Whether the address carries a listing filter. Reads the raw query string, not $_GET.
 *
 * @return bool
 */
function core_is_filtered_listing_request(): bool {
	$query = (string) ( $_SERVER['QUERY_STRING'] ?? '' );

	if ( '' === $query ) {
		return false;
	}

	$params = array();
	parse_str( $query, $params );

	foreach ( core_get_listing_filter_params() as $name ) {
		if ( ! isset( $params[ $name ] ) ) {
			continue;
		}

		$value = is_array( $params[ $name ] ) ? reset( $params[ $name ] ) : $params[ $name ];

		if ( '' !== trim( (string) $value ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Join and condition hiding projects that still wait for a translation.
 *
 * @param string $column   Primary key column of the projects table.
 * @param string $language Language being rendered.
 *
 * @return array{0:string,1:string} Join and WHERE fragment, both empty when nothing hides.
 */
function core_awaiting_translation_sql( string $column, string $language ): array {
	global $wpdb;

	if ( ! core_is_awaiting_translation_hidden( $language ) ) {
		return array( '', '' );
	}

	return array(
		"LEFT JOIN {$wpdb->postmeta} nt ON nt.post_id = {$column} AND nt.meta_key = 'need_translate'",
		'AND nt.post_id IS NULL',
	);
}

/**
 * Whether a listing narrowed by this join would show any project.
 *
 * @param string $join Join that narrows to one district or developer.
 * @param array $params Values for that join.
 *
 * @return bool
 */
function core_listing_has_projects( string $join, array $params ): bool {
	global $wpdb;

	$language      = core_get_current_language();
	$language_join = '';

	if ( '' !== $language ) {
		$language_join = "INNER JOIN {$wpdb->term_relationships} ltr ON ltr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} ltt
			        ON ltt.term_taxonomy_id = ltr.term_taxonomy_id AND ltt.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} lt ON lt.term_id = ltt.term_id AND lt.slug = %s";
		array_unshift( $params, $language );
	}

	list( $translation_join, $translation_where ) = core_awaiting_translation_sql( 'p.ID', $language );

	$sql = "SELECT 1
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} uc
		        ON uc.post_id = p.ID AND uc.meta_key = 'units_count'
		{$language_join}
		{$join}
		{$translation_join}
		WHERE p.post_type = 'property' AND p.post_status = 'publish'
		  AND CAST( uc.meta_value AS UNSIGNED ) > 0
		  {$translation_where}
		LIMIT 1";

	return (bool) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
}

/**
 * Whether a district has projects to show in the current language.
 *
 * @param int $term_id Term of the location taxonomy.
 *
 * @return bool
 */
function core_location_has_projects( int $term_id ): bool {
	return in_array( $term_id, core_locations_with_projects(), true );
}

/**
 * Districts whose listing shows at least one project in the current language.
 *
 * One query for the whole taxonomy: the sitemap used to ask per term, which
 * cost a query each and ran into the hundreds on a cold build.
 *
 * @return int[] Term ids.
 */
function core_locations_with_projects(): array {
	global $wpdb;

	static $known = array();

	$language = core_get_current_language();

	// Ключ включает метки изменений WP: иначе ответ, снятый один раз за запрос,
	// переживает сохранение проекта или перестройку дерева и остаётся старым.
	$cache_key = $language . '|'
	             . wp_cache_get_last_changed( 'posts' ) . '|'
	             . wp_cache_get_last_changed( 'terms' );

	if ( isset( $known[ $cache_key ] ) ) {
		return $known[ $cache_key ];
	}

	$params        = array();
	$language_join = '';

	if ( '' !== $language ) {
		$language_join = "INNER JOIN {$wpdb->term_relationships} ltr ON ltr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} ltt
			        ON ltt.term_taxonomy_id = ltr.term_taxonomy_id AND ltt.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} lt ON lt.term_id = ltt.term_id AND lt.slug = %s";
		$params[]      = $language;
	}

	list( $translation_join, $translation_where ) = core_awaiting_translation_sql( 'p.ID', $language );

	$sql = "SELECT DISTINCT ptt.term_id
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} uc
		        ON uc.post_id = p.ID AND uc.meta_key = 'units_count'
		INNER JOIN {$wpdb->term_relationships} ptr ON ptr.object_id = p.ID
		INNER JOIN {$wpdb->term_taxonomy} ptt
		        ON ptt.term_taxonomy_id = ptr.term_taxonomy_id AND ptt.taxonomy = 'location'
		{$language_join}
		{$translation_join}
		WHERE p.post_type = 'property' AND p.post_status = 'publish'
		  AND CAST( uc.meta_value AS UNSIGNED ) > 0
		  {$translation_where}";

	$rows = empty( $params )
		? $wpdb->get_col( $sql )
		: $wpdb->get_col( $wpdb->prepare( $sql, $params ) );

	$filled = array();

	// Проекты висят на конечных районах, поэтому город и страна наполнены
	// своими потомками: иначе их архивы уходят в noindex и из sitemap.
	foreach ( array_map( 'intval', (array) $rows ) as $term_id ) {
		$filled[ $term_id ] = true;

		foreach ( (array) get_ancestors( $term_id, 'location', 'taxonomy' ) as $ancestor ) {
			$filled[ (int) $ancestor ] = true;
		}
	}

	$known[ $cache_key ] = array_keys( $filled );

	return $known[ $cache_key ];
}

/**
 * Whether a developer has projects to show in the current language.
 *
 * @param int $post_id Developer post.
 *
 * @return bool
 */
function core_developer_has_projects( int $post_id ): bool {
	global $wpdb;

	static $known = array();

	$key = $post_id . '|' . core_get_current_language();

	if ( ! isset( $known[ $key ] ) ) {
		$known[ $key ] = core_listing_has_projects(
			"INNER JOIN {$wpdb->postmeta} dev
			         ON dev.post_id = p.ID AND dev.meta_key = 'developer_rel'
			        AND CAST( dev.meta_value AS UNSIGNED ) = %d",
			array( $post_id )
		);
	}

	return $known[ $key ];
}

/**
 * Keep filtered listings and empty district or developer pages out of the index.
 *
 * @param mixed $robots Robots directives.
 *
 * @return array
 */
function core_noindex_filtered_and_empty( $robots ): array {
	$robots = (array) $robots;

	if ( is_admin() || is_feed() ) {
		return $robots;
	}

	$hide = core_is_filtered_listing_request();

	if ( ! $hide && is_tax( 'location' ) ) {
		$term = get_queried_object();
		$hide = $term instanceof WP_Term && ! core_location_has_projects( (int) $term->term_id );
	}

	if ( ! $hide && is_singular( 'developers' ) ) {
		$developer_id = (int) get_queried_object_id();
		$hide         = ! core_developer_has_projects( $developer_id );
	}

	if ( $hide ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}

	return $robots;
}

add_filter( 'wpseo_robots_array', 'core_noindex_filtered_and_empty' );

/**
 * Exclude empty locations for the sitemap.
 *
 * @param mixed $excluded Term ids Yoast already skips.
 *
 * @return array
 */
function core_sitemap_exclude_empty_locations( $excluded ): array {
	$excluded = (array) $excluded;

	$terms = get_terms(
		array(
			'taxonomy'   => 'location',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);

	if ( is_wp_error( $terms ) ) {
		return $excluded;
	}

	$filled = core_locations_with_projects();

	foreach ( $terms as $term_id ) {
		if ( ! in_array( (int) $term_id, $filled, true ) ) {
			$excluded[] = (int) $term_id;
		}
	}

	return array_values( array_unique( $excluded ) );
}

add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', 'core_sitemap_exclude_empty_locations' );

/**
 * Hide empty developers from sitemap
 *
 * @param mixed $excluded Post ids Yoast already skips.
 *
 * @return array
 */
function core_sitemap_exclude_empty_developers( $excluded ): array {
	global $wpdb;

	$excluded      = (array) $excluded;
	$language      = core_get_current_language();
	$language_join = '';
	$params        = array();

	if ( '' !== $language ) {
		$language_join = "INNER JOIN {$wpdb->term_relationships} dtr ON dtr.object_id = d.ID
			INNER JOIN {$wpdb->term_taxonomy} dtt
			        ON dtt.term_taxonomy_id = dtr.term_taxonomy_id AND dtt.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} dt ON dt.term_id = dtt.term_id AND dt.slug = %s";
		$params[]      = $language;
	}

	list( $translation_join, $translation_where ) = core_awaiting_translation_sql( 'p.ID', $language );

	$project_language_join = '';

	if ( '' !== $language ) {
		// Проект тоже должен быть на этом языке: иначе застройщик с одними
		// английскими проектами считается наполненным на любом языке.
		$project_language_join = "INNER JOIN {$wpdb->term_relationships} ptr ON ptr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} ptt
			        ON ptt.term_taxonomy_id = ptr.term_taxonomy_id AND ptt.taxonomy = 'language'
			INNER JOIN {$wpdb->terms} pt ON pt.term_id = ptt.term_id AND pt.slug = %s";
		$params[]              = $language;
	}

	// Один проход: коррелированный NOT EXISTS считался на каждого из трёх тысяч
	// застройщиков и занимал пятнадцать секунд.
	$sql = "SELECT d.ID
		FROM {$wpdb->posts} d
		{$language_join}
		LEFT JOIN (
		    SELECT DISTINCT CAST( dev.meta_value AS UNSIGNED ) AS developer_id
		    FROM {$wpdb->postmeta} dev
		    INNER JOIN {$wpdb->posts} p
		            ON p.ID = dev.post_id AND p.post_type = 'property' AND p.post_status = 'publish'
		    INNER JOIN {$wpdb->postmeta} uc
		            ON uc.post_id = p.ID AND uc.meta_key = 'units_count'
		           AND CAST( uc.meta_value AS UNSIGNED ) > 0
		    {$project_language_join}
		    {$translation_join}
		    WHERE dev.meta_key = 'developer_rel' {$translation_where}
		) filled ON filled.developer_id = d.ID
		WHERE d.post_type = 'developers' AND d.post_status = 'publish'
		  AND filled.developer_id IS NULL";

	$ids = $wpdb->get_col( empty( $params ) ? $sql : $wpdb->prepare( $sql, $params ) );

	return array_values( array_unique( array_merge( $excluded, array_map( 'intval', $ids ) ) ) );
}

add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', 'core_sitemap_exclude_empty_developers' );

/**
 * The paginated listing a template is about to render.
 *
 * The listings paginate through custom /page-N/ rewrite rules instead of through
 * WP_Query, so WordPress never learns that a page number is out of range and
 * renders an empty listing under a 200 — a soft 404 — while Yoast, seeing no
 * paged query, resolves %%page%% to nothing and ships one title for the whole
 * sequence. Asking the same getter the template is about to ask answers both:
 * an empty page past the first one is out of range, and the total says how many
 * pages there are.
 *
 * @param string $template Basename of the template chosen by the loader.
 *
 * @return array|null Items, total and page size; null when this is no listing.
 */
function core_paginated_listing( string $template ): ?array {
	static $memo = array();

	$page = pagination_get_current_page();
	$key  = $template . '|' . $page;

	if ( array_key_exists( $key, $memo ) ) {
		return $memo[ $key ];
	}

	$per_page = defined( 'PROPERTIES_PER_PAGE' ) ? PROPERTIES_PER_PAGE : 20;
	$listing  = null;

	switch ( $template ) {
		case 'page-off-plan.php':
			$listing = core_listing_from_units( 'off-plan', $per_page );
			break;

		case 'page-secondary.php':
			$listing = core_listing_from_units( 'secondary', $per_page );
			break;

		case 'page-distress.php':
			$listing = core_listing_from_units( 'distress', $per_page );
			break;

		case 'page-properties.php':
		case 'taxonomy-location.php':
			// Шаблон архива выставляет фильтр у себя внутри, то есть уже после
			// template_include: здесь область берётся из запрошенного термина,
			// иначе страницы считались бы по всему каталогу.
			$properties = get_properties( $per_page, false, core_properties_listing_args( core_queried_location_scope() ) );
			$listing    = array(
				'items'    => $properties['items'] ?? array(),
				'total'    => (int) ( $properties['total'] ?? 0 ),
				'per_page' => $per_page,
			);
			break;

		case 'page-news.php':
			$query   = core_get_news( array( 'paged' => $page ) );
			$listing = array(
				'items'    => $query->posts,
				'total'    => (int) $query->found_posts,
				'per_page' => max( 1, (int) $query->get( 'posts_per_page' ) ),
			);
			break;

		case 'single-developers.php':
			$developer  = new Developer( get_queried_object_id() );
			$properties = $developer->get_properties();
			$listing    = array(
				'items'    => $properties['items'] ?? array(),
				'total'    => (int) ( $properties['total'] ?? 0 ),
				'per_page' => $per_page,
			);
			break;
	}

	$memo[ $key ] = $listing;

	return $listing;
}

/**
 * One page of a units listing, shaped for core_paginated_listing().
 *
 * @param string $listing_type Listing type slug.
 * @param int $per_page Page size.
 *
 * @return array
 */
function core_listing_from_units( string $listing_type, int $per_page ): array {
	$units = get_units( $listing_type, $per_page, array( 'galleries' => true ) );

	return array(
		'items'    => $units['items'] ?? array(),
		'total'    => (int) ( $units['total'] ?? 0 ),
		'per_page' => $per_page,
	);
}

/**
 * Template of the paginated listing being rendered past its first page.
 *
 * Set once the guard has confirmed the page exists, so the canonical and title
 * filters that run later during wp_head can tell a genuine page of a listing
 * from any other request without repeating the work.
 *
 * @param string|null $template Value to store, null to read the stored one.
 *
 * @return string Empty when this request is not such a page.
 */
function core_paginated_listing_template( ?string $template = null ): string {
	static $stored = '';

	if ( null !== $template ) {
		$stored = $template;
	}

	return $stored;
}

/**
 * Listing scope of the location archive being rendered.
 *
 * @return array Empty on any other request.
 */
function core_queried_location_scope(): array {
	$term = is_tax( 'location' ) ? get_queried_object() : null;

	if ( ! $term instanceof WP_Term ) {
		return array();
	}

	// Один фильтр на все виды, как и в шаблоне архива: он сам матчит термин
	// вместе с потомками, поэтому страна, город и район считаются одинаково.
	return array( 'location' => (string) $term->slug );
}

/**
 * Turn an out-of-range listing page into a real 404.
 *
 * The template_include filter is the last hook before the template starts
 * writing output, so a status set here still reaches the browser.
 *
 * @param string $template Template chosen by the template loader.
 *
 * @return string
 */
function core_pagination_soft_404( string $template ): string {
	if ( 2 > pagination_get_current_page() ) {
		return $template;
	}

	$basename = basename( $template );
	$listing  = core_paginated_listing( $basename );

	if ( null === $listing ) {
		return $template;
	}

	if ( ! empty( $listing['items'] ) ) {
		core_paginated_listing_template( $basename );

		return $template;
	}

	global $wp_query;

	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();

	return get_404_template();
}

add_filter( 'template_include', 'core_pagination_soft_404' );

/**
 * Point a page of a listing at itself.
 *
 * Yoast derives the canonical from the page permalink, which knows nothing about
 * the /page-N/ rewrites, so every page of a listing claimed to be page one.
 * Google treats each page of a sequence as a URL in its own right, so page N
 * canonicalises to page N — but only where the paginated URL is the canonical
 * path to begin with. /projects/{district}/ and the developer aliases
 * deliberately canonicalise onto a different path, and pinning a page number
 * onto those would invent a URL that does not resolve.
 *
 * @param string $canonical Canonical URL built by Yoast.
 *
 * @return string
 */
function core_pagination_canonical( $canonical ) {
	$page = pagination_get_current_page();
	if ( '' === core_paginated_listing_template() || 2 > $page || ! is_string( $canonical ) || '' === $canonical ) {
		return $canonical;
	}

	$canonical_path = (string) wp_parse_url( $canonical, PHP_URL_PATH );
	$request_uri    = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
	$request_path   = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

	if ( '' === $canonical_path || ! str_starts_with( $request_path, $canonical_path ) ) {
		return $canonical;
	}

	return user_trailingslashit( trailingslashit( $canonical ) . 'page-' . $page );
}

add_filter( 'wpseo_canonical', 'core_pagination_canonical' );

/**
 * Fill in the page counter the title template already asks for.
 *
 * The configured template carries %%page%%, which Yoast resolves from
 * $wp_query->max_num_pages and the paged query var — neither of which the custom
 * rewrites set, so it collapsed to nothing and every page of a listing shipped
 * an identical title. Filling the replacement instead of appending to the
 * finished title keeps the counter where the template puts it and carries over
 * to any other place the variable is used.
 *
 * @param mixed $replacements Replacement per variable, keyed with delimiters.
 *
 * @return mixed
 */
function core_pagination_replacements( $replacements ) {
	/*
	 * The filter fires for every replace-var pass — titles, descriptions, social
	 * and breadcrumbs alike — and resolving the separator reaches back into the
	 * same machinery, so a reentrant call would recurse until memory ran out.
	 */
	static $inside = false;

	$template = core_paginated_listing_template();
	if ( $inside || ! is_array( $replacements ) || '' === $template ) {
		return $replacements;
	}

	$page    = pagination_get_current_page();
	$listing = core_paginated_listing( $template );
	if ( 2 > $page || null === $listing ) {
		return $replacements;
	}

	$per_page = max( 1, (int) ( $listing['per_page'] ?? 1 ) );
	$total    = (int) ceil( (int) ( $listing['total'] ?? 0 ) / $per_page );
	if ( 2 > $total ) {
		return $replacements;
	}

	$inside    = true;
	$separator = function_exists( 'YoastSEO' )
		? (string) YoastSEO()->helpers->options->get_title_separator()
		: '-';
	$inside    = false;

	/* translators: 1: current page number, 2: total number of pages. */
	$replacements['%%page%%'] = $separator . ' ' . sprintf( __( 'Page %1$d of %2$d', 'east-property' ), $page, $total );

	return $replacements;
}

add_filter( 'wpseo_replacements', 'core_pagination_replacements' );

/**
 * Complete the hreflang set Polylang prints into the head.
 *
 * Two gaps are closed here. Polylang adds x-default only on the front page and
 * only while the default language keeps a directory of its own — with
 * hide_default enabled, as it is here, the tag never appears at all, leaving
 * speakers of every other language without a declared fallback. And its guard
 * against paginated views leans on is_paged(), which the custom /page-N/
 * rewrites never set: page two therefore declared the unpaginated URL as its own
 * alternate, pointing each language at a page listing different properties.
 *
 * Nothing is added where Polylang printed nothing: it emits the block only once
 * a translation actually exists, which is exactly the rule an hreflang set has
 * to follow — a reference to a missing translation is an error, not a hint.
 *
 * @param array $hreflangs URL per language code, self link included.
 *
 * @return array
 */
function core_hreflang_attributes( $hreflangs ) {
	if ( ! is_array( $hreflangs ) || empty( $hreflangs ) ) {
		return $hreflangs;
	}

	if ( 1 < pagination_get_current_page() ) {
		return array();
	}

	if ( isset( $hreflangs['x-default'] ) || ! function_exists( 'pll_default_language' ) ) {
		return $hreflangs;
	}

	$default = core_hreflang_default_url( $hreflangs );
	if ( '' !== $default ) {
		$hreflangs['x-default'] = $default;
	}

	return $hreflangs;
}

add_filter( 'pll_rel_hreflang_attributes', 'core_hreflang_attributes' );

/**
 * URL of the default language within a printed hreflang set.
 *
 * Polylang keys the set by bare language code and falls back to the display
 * locale once two languages share a code, so both spellings are looked up.
 *
 * @param array $hreflangs URL per language code.
 *
 * @return string Empty when the default language is not part of the set.
 */
function core_hreflang_default_url( array $hreflangs ): string {
	$candidates = array( (string) pll_default_language( 'slug' ) );

	$locale = (string) pll_default_language( 'locale' );
	if ( '' !== $locale ) {
		$candidates[] = str_replace( '_', '-', $locale );
	}

	foreach ( $candidates as $candidate ) {
		if ( '' !== $candidate && ! empty( $hreflangs[ $candidate ] ) ) {
			return (string) $hreflangs[ $candidate ];
		}
	}

	return '';
}

/*
 * ---------------------------------------------------------------------------
 * Installations that must never be indexed
 * ---------------------------------------------------------------------------
 *
 * The staging site is a byte-for-byte clone of production, canonicals and all,
 * so search engines treat it as a second site rather than folding it into the
 * first. Closing it through blog_public alone does not hold: that value lives in
 * the database, and every clone brings production's copy of it back. This lives
 * in the theme, so it survives the import — and unlike the option it can also
 * shut both sitemaps, which no database setting can.
 */

/**
 * Hosts whose content must stay out of search results.
 *
 * Named explicitly rather than derived as "anything that is not production".
 * A host missing from this list stays indexable, so a domain change, a bare IP
 * or a www variant can never silence the live site by accident: being too
 * permissive here costs one duplicate, being too strict costs real traffic.
 *
 * @return array
 */
function core_get_unindexable_hosts(): array {
	return array( 'stage.eastproperty.com' );
}

/**
 * Whether this installation must stay out of search results.
 *
 * Read from home_url() rather than from the request: it identifies the
 * installation itself, and a Host header cannot forge it.
 *
 * @return bool
 */
function core_is_unindexable_host(): bool {
	static $unindexable = null;

	if ( null === $unindexable ) {
		$host        = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$unindexable = in_array( $host, core_get_unindexable_hosts(), true );
	}

	return $unindexable;
}

/**
 * Answer noindex through the header as well as the meta tag.
 *
 * The header covers what a meta tag cannot — XML, PDFs, images — and reaches
 * responses that never render a document at all.
 *
 * @return void
 */
function core_unindexable_host_header(): void {
	if ( ! core_is_unindexable_host() || headers_sent() ) {
		return;
	}

	header( 'X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true );
}

add_action( 'send_headers', 'core_unindexable_host_header' );

/**
 * Add noindex to the robots directives WordPress builds.
 *
 * @param mixed $robots Robots directives keyed by directive name.
 *
 * @return array
 */
function core_unindexable_host_wp_robots( $robots ): array {
	$robots = (array) $robots;

	if ( ! core_is_unindexable_host() ) {
		return $robots;
	}

	unset( $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );

	$robots['noindex']  = true;
	$robots['nofollow'] = true;

	return $robots;
}

add_filter( 'wp_robots', 'core_unindexable_host_wp_robots' );

/**
 * Add noindex to the robots directives Yoast builds.
 *
 * Yoast assembles its own array and keys it differently from core, hence the
 * second callback rather than one shared with wp_robots.
 *
 * @param mixed $robots Robots directives.
 *
 * @return array
 */
function core_unindexable_host_yoast_robots( $robots ): array {
	$robots = (array) $robots;

	if ( ! core_is_unindexable_host() ) {
		return $robots;
	}

	$robots['index']  = 'noindex';
	$robots['follow'] = 'nofollow';

	return $robots;
}

add_filter( 'wpseo_robots_array', 'core_unindexable_host_yoast_robots', 20 );

/**
 * Switch the WordPress sitemap off.
 *
 * @param mixed $enabled Whether core should serve its sitemap.
 *
 * @return bool
 */
function core_unindexable_host_core_sitemap( $enabled ): bool {
	return core_is_unindexable_host() ? false : (bool) $enabled;
}

add_filter( 'wp_sitemaps_enabled', 'core_unindexable_host_core_sitemap' );

/**
 * Answer 404 for every sitemap of an unindexable installation.
 *
 * Yoast reads enable_xml_sitemap while the plugin loads, long before a theme
 * gets a say, so its sitemap cannot be filtered off from here — the request has
 * to be turned away instead. Matching the path also covers the per-type maps
 * (/unit-sitemap2.xml) and core's (/wp-sitemap-posts-page-1.xml) in one rule.
 *
 * @return void
 */
function core_unindexable_host_block_sitemaps(): void {
	if ( ! core_is_unindexable_host() ) {
		return;
	}

	$request = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
	$path    = (string) wp_parse_url( $request, PHP_URL_PATH );

	if ( ! preg_match( '~sitemap[^/]*\.xml$~i', $path ) ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	core_unindexable_host_header();

	exit;
}

add_action( 'init', 'core_unindexable_host_block_sitemaps', 0 );

/**
 * Stop robots.txt from advertising a sitemap that is gone.
 *
 * The crawl itself stays allowed: a Disallow would keep robots from ever
 * reading the noindex, and a URL found through a link could still be listed.
 *
 * @param mixed $output Contents of robots.txt.
 *
 * @return string
 */
function core_unindexable_host_robots_txt( $output ): string {
	$output = (string) $output;

	if ( ! core_is_unindexable_host() ) {
		return $output;
	}

	return (string) preg_replace( '~^\s*Sitemap:.*$~mi', '', $output );
}

// Yoast rebuilds robots.txt from scratch at 99999, so this has to come after.
add_filter( 'robots_txt', 'core_unindexable_host_robots_txt', 100000 );

/**
 * Attachment id of the first gallery image on a unit or project page.
 *
 * Neither post type carries a featured image, so Yoast has nothing to offer the
 * social networks on its own.
 *
 * @return int
 */
function core_social_gallery_image_id(): int {
	static $image_id = null;

	if ( null !== $image_id ) {
		return $image_id;
	}

	$image_id = 0;

	if ( is_singular( array( 'unit', 'property' ) ) ) {
		$post_id = get_queried_object_id();
		$entity  = 'unit' === get_post_type( $post_id )
			? new Entities\Unit( $post_id )
			: new Entities\Property( $post_id );

		$gallery_ids = $entity->get_gallery_ids();
		$image_id    = (int) ( reset( $gallery_ids ) ?: 0 );
	}

	return $image_id;
}

/**
 * Open Graph image for units and projects.
 *
 * @param Yoast\WP\SEO\Values\Open_Graph\Images $image_container
 *
 * @return void
 */
function core_opengraph_gallery_image( $image_container ): void {
	$image_id = core_social_gallery_image_id();

	if ( ! empty( $image_id ) ) {
		$image_container->add_image_by_id( $image_id );
	}
}

add_filter( 'wpseo_add_opengraph_images', 'core_opengraph_gallery_image' );

/**
 * Twitter card image for units and projects.
 *
 * @param string $image
 *
 * @return string
 */
function core_twitter_gallery_image( string $image ): string {
	if ( ! empty( $image ) ) {
		return $image;
	}

	$image_id = core_social_gallery_image_id();

	return ! empty( $image_id ) ? (string) wp_get_attachment_image_url( $image_id, 'full' ) : $image;
}

add_filter( 'wpseo_twitter_image', 'core_twitter_gallery_image' );

/**
 * Pagination links for location archives, from the listing's own paging.
 *
 * Yoast counts pages by the main query, which on these archives has nothing to
 * do with the listing: rel=next pointed at page two from every page, including
 * page two itself, and rel=prev was never printed at all.
 *
 * @param string $url   Address Yoast built.
 * @param string $which prev or next.
 *
 * @return string Empty string drops the link.
 */
function core_location_adjacent_rel_url( $url, $which ) {
	if ( ! is_tax( 'location' ) ) {
		return $url;
	}

	$term = get_queried_object();

	if ( ! $term instanceof WP_Term ) {
		return '';
	}

	$per_page = max( 1, (int) ( defined( 'PROPERTIES_PER_PAGE' ) ? PROPERTIES_PER_PAGE : 20 ) );

	// Те же аргументы, что и в шаблоне: ключ кэша совпадает, работа не дублируется.
	$listing = get_properties( $per_page, false, core_properties_listing_args( core_queried_location_scope() ) );

	$pages   = (int) ceil( (int) ( $listing['total'] ?? 0 ) / $per_page );
	$current = max( 1, pagination_get_current_page() );
	$target  = 'next' === $which ? $current + 1 : $current - 1;

	if ( 1 > $target || $target > $pages ) {
		return '';
	}

	$base = get_term_link( $term );

	if ( ! is_string( $base ) || '' === $base ) {
		return '';
	}

	return 1 === $target ? $base : trailingslashit( $base ) . 'page-' . $target . '/';
}

add_filter( 'wpseo_adjacent_rel_url', 'core_location_adjacent_rel_url', 10, 2 );
