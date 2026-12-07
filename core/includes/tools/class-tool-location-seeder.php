<?php
/**
 * Seeding of countries, cities and areas into the location tree.
 *
 * @package east-property
 */

namespace Tools;

use WP_Error;
use WP_Term;

/**
 * Creates the missing part of a country → city → area tree from a JSON list.
 */
final class Location_Seeder {

	/**
	 * Taxonomy this works on.
	 */
	public const TAXONOMY = 'location';

	/**
	 * @var bool
	 */
	private bool $dry_run;

	/**
	 * Slugs taken by terms this run created or would create, to their country id.
	 *
	 * @var array<string,int>
	 */
	private array $planned_slugs = array();

	/**
	 * Next placeholder id of a term a dry run would create.
	 *
	 * @var int
	 */
	private int $next_fake_id = -1;

	/**
	 * Children by parent, including the planned ones.
	 *
	 * @var array<int,array<int,array{id:int,name:string,parent:int}>>
	 */
	private array $children = array();

	/**
	 * @param bool $dry_run Plan only.
	 */
	public function __construct( bool $dry_run ) {
		$this->dry_run = $dry_run;
	}

	/**
	 * Read and check the seed file.
	 *
	 * @param string $path JSON file.
	 *
	 * @return array|WP_Error Country slug to definition.
	 */
	public static function read( string $path ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'seed_missing', sprintf( 'Файл не найден: %s', $path ) );
		}

		$data = json_decode( (string) file_get_contents( $path ), true );

		if ( ! is_array( $data ) || empty( $data['countries'] ) || ! is_array( $data['countries'] ) ) {
			return new WP_Error( 'seed_invalid', 'В файле нет раздела countries' );
		}

		foreach ( $data['countries'] as $slug => $country ) {
			if ( sanitize_title( (string) $slug ) !== $slug || empty( $country['name'] ) || ! is_array( $country['cities'] ?? null ) ) {
				return new WP_Error( 'seed_invalid', sprintf( 'Страна %s описана неверно', $slug ) );
			}

			foreach ( $country['cities'] as $city ) {
				if ( empty( $city['name'] ) || ! is_array( $city['areas'] ?? null ) ) {
					return new WP_Error( 'seed_invalid', sprintf( 'Город в стране %s описан неверно', $slug ) );
				}
			}
		}

		return $data['countries'];
	}

	/**
	 * Bring the tree in line with the countries given.
	 *
	 * @param array $countries Country slug to definition.
	 *
	 * @return array<int,array<string,string>> One row per country, city and area.
	 */
	public function run( array $countries ): array {
		$rows = array();

		foreach ( $countries as $slug => $country ) {
			[ $country_id, $action ] = $this->country( (string) $slug, (string) $country['name'] );

			$rows[] = $this->row( (string) $slug, '', '', $action, (string) $slug );

			if ( 0 === $country_id ) {
				continue;
			}

			foreach ( $country['cities'] as $city ) {
				$city_name = $this->clean( (string) $city['name'] );

				[ $city_id, $city_action, $city_slug ] = $this->child( $country_id, $country_id, $city_name, 'city', (string) $slug, '' );

				$rows[] = $this->row( (string) $slug, $city_name, '', $city_action, $city_slug );

				foreach ( $city['areas'] as $area ) {
					$area_name = $this->clean( (string) ( is_array( $area ) ? ( $area['name'] ?? '' ) : $area ) );

					if ( '' === $area_name ) {
						continue;
					}

					[ , $area_action, $area_slug ] = $this->child( $city_id, $country_id, $area_name, 'area', (string) $slug, $city_slug );

					$rows[] = $this->row( (string) $slug, $city_name, $area_name, $area_action, $area_slug );
				}
			}
		}

		if ( ! $this->dry_run ) {
			core_location_flush_type_caches();
		}

		return $rows;
	}

	/**
	 * Find or create a country at the top of the tree.
	 *
	 * @param string $slug Country slug.
	 * @param string $name Country name.
	 *
	 * @return array{0:int,1:string} Term id (0 when it cannot be used) and what happened.
	 */
	private function country( string $slug, string $name ): array {
		$term = get_term_by( 'slug', $slug, self::TAXONOMY );

		if ( $term instanceof WP_Term ) {
			if ( 0 !== (int) $term->parent ) {
				return array( 0, 'пропуск: страна не на верхнем уровне, сначала setup-countries' );
			}

			if ( 'country' === core_location_type( (int) $term->term_id ) ) {
				return array( (int) $term->term_id, 'есть' );
			}

			if ( ! $this->dry_run ) {
				update_term_meta( (int) $term->term_id, CORE_LOCATION_TYPE_META, 'country' );
			}

			return array( (int) $term->term_id, 'есть, помечается страной' );
		}

		$id = $this->insert( $this->clean( $name ), $slug, 0, 'country', 0 );

		return is_wp_error( $id ) ? array( 0, 'ошибка: ' . $id->get_error_message() ) : array( $id, 'создаётся' );
	}

	/**
	 * Find or create a city or an area; an area filed straight under the country moves into the city.
	 *
	 * @param int    $parent_id    City or country id.
	 * @param int    $country_id   Country id.
	 * @param string $name         Term name.
	 * @param string $type         city or area.
	 * @param string $country_slug Country slug.
	 * @param string $city_slug    City slug, empty for a city.
	 *
	 * @return array{0:int,1:string,2:string} Term id, what happened, slug.
	 */
	private function child( int $parent_id, int $country_id, string $name, string $type, string $country_slug, string $city_slug ): array {
		$found = $this->find_child( $parent_id, $name );

		if ( null === $found && 'area' === $type && $parent_id !== $country_id ) {
			$loose = $this->find_child( $country_id, $name );

			if ( null !== $loose && 'area' === core_location_type( $loose['id'] ) ) {
				if ( ! $this->dry_run && $loose['id'] > 0 ) {
					$this->move( $loose['id'], $parent_id );
				}

				$this->forget_child( $country_id, $loose['id'] );
				$this->remember_child( $parent_id, $loose['id'], $name );

				return array( $loose['id'], 'есть, переносится в город', $this->slug_of( $loose['id'] ) );
			}
		}

		if ( null !== $found ) {
			$current = $found['id'] > 0 ? core_location_type( $found['id'] ) : $type;

			if ( '' === $current && ! $this->dry_run ) {
				update_term_meta( $found['id'], CORE_LOCATION_TYPE_META, $type );
			}

			$action = '' === $current ? 'есть, получает тип' : ( $current === $type ? 'есть' : sprintf( 'есть, тип %s оставлен', $current ) );

			return array( $found['id'], $action, $this->slug_of( $found['id'] ) );
		}

		$slug = $this->free_slug( $name, $country_id, $country_slug, $city_slug );
		$id   = $this->insert( $name, $slug, $parent_id, $type, $country_id );

		if ( is_wp_error( $id ) ) {
			return array( 0, 'ошибка: ' . $id->get_error_message(), $slug );
		}

		return array( $id, 'создаётся', $slug );
	}

	/**
	 * Create a term, or plan it on a dry run.
	 *
	 * @param string $name       Term name.
	 * @param string $slug       Term slug.
	 * @param int    $parent     Parent id.
	 * @param string $type       Location type.
	 * @param int    $country_id Country the term sits in, 0 for a country.
	 *
	 * @return int|WP_Error
	 */
	private function insert( string $name, string $slug, int $parent, string $type, int $country_id ) {
		if ( $this->dry_run || $parent < 0 ) {
			$id = $this->next_fake_id--;

			$this->planned_slugs[ $slug ] = $country_id ?: $id;

			$this->remember_child( $parent, $id, $name, $slug );

			return $id;
		}

		$created = wp_insert_term(
			$name,
			self::TAXONOMY,
			array(
				'slug'   => $slug,
				'parent' => $parent,
			)
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$id = (int) $created['term_id'];

		$this->planned_slugs[ $slug ] = $country_id ?: $id;

		update_term_meta( $id, CORE_LOCATION_TYPE_META, $type );
		$this->remember_child( $parent, $id, $name );

		return $id;
	}

	/**
	 * Child of a parent with the given name, case and entities ignored.
	 *
	 * @param int    $parent_id Parent id.
	 * @param string $name      Name to look for.
	 *
	 * @return array{id:int,name:string,parent:int}|null
	 */
	private function find_child( int $parent_id, string $name ): ?array {
		$key = $this->key( $name );

		foreach ( $this->children_of( $parent_id ) as $child ) {
			if ( $this->key( $child['name'] ) === $key ) {
				return $child;
			}
		}

		return null;
	}

	/**
	 * Children of a term, read once.
	 *
	 * @param int $parent_id Parent id.
	 *
	 * @return array<int,array{id:int,name:string,parent:int}>
	 */
	private function children_of( int $parent_id ): array {
		if ( isset( $this->children[ $parent_id ] ) ) {
			return $this->children[ $parent_id ];
		}

		$this->children[ $parent_id ] = array();

		if ( $parent_id <= 0 ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'parent'     => $parent_id,
				'hide_empty' => false,
			)
		);

		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$this->children[ $parent_id ][ (int) $term->term_id ] = array(
				'id'     => (int) $term->term_id,
				'name'   => (string) $term->name,
				'parent' => $parent_id,
			);
		}

		return $this->children[ $parent_id ];
	}

	/**
	 * Record a child the run created or moved.
	 *
	 * @param int    $parent_id Parent id.
	 * @param int    $id        Term id, negative when planned.
	 * @param string $name      Term name.
	 * @param string $slug      Planned slug.
	 *
	 * @return void
	 */
	private function remember_child( int $parent_id, int $id, string $name, string $slug = '' ): void {
		$this->children_of( $parent_id );

		$this->children[ $parent_id ][ $id ] = array(
			'id'     => $id,
			'name'   => $name,
			'parent' => $parent_id,
		);

		if ( '' !== $slug ) {
			$this->children[ $parent_id ][ $id ]['slug'] = $slug;
		}
	}

	/**
	 * Drop a moved child from its old parent.
	 *
	 * @param int $parent_id Old parent id.
	 * @param int $id        Term id.
	 *
	 * @return void
	 */
	private function forget_child( int $parent_id, int $id ): void {
		unset( $this->children[ $parent_id ][ $id ] );
	}

	/**
	 * Slug of a real or planned term.
	 *
	 * @param int $id Term id.
	 *
	 * @return string
	 */
	private function slug_of( int $id ): string {
		if ( $id > 0 ) {
			$term = get_term( $id, self::TAXONOMY );

			return $term instanceof WP_Term ? (string) $term->slug : '';
		}

		foreach ( $this->children as $children ) {
			if ( isset( $children[ $id ]['slug'] ) ) {
				return (string) $children[ $id ]['slug'];
			}
		}

		return '';
	}

	/**
	 * First free slug: plain, then with the city when the country already has the name, else with the country.
	 *
	 * @param string $name         Term name.
	 * @param int    $country_id   Country id.
	 * @param string $country_slug Country slug.
	 * @param string $city_slug    City slug, empty for a city.
	 *
	 * @return string
	 */
	private function free_slug( string $name, int $country_id, string $country_slug, string $city_slug ): string {
		$base  = sanitize_title( $name );
		$owner = $this->slug_country( $base );

		if ( null === $owner ) {
			return $base;
		}

		$candidates = '' !== $city_slug && $owner === $country_id
			? array( $base . '-' . $city_slug, $base . '-' . $city_slug . '-' . $country_slug )
			: array_filter( array( $base . '-' . $country_slug, '' !== $city_slug ? $base . '-' . $city_slug : '', $base . '-' . $city_slug . '-' . $country_slug ) );

		foreach ( $candidates as $candidate ) {
			if ( null === $this->slug_country( $candidate ) ) {
				return $candidate;
			}
		}

		return wp_unique_term_slug( end( $candidates ), (object) array( 'taxonomy' => self::TAXONOMY, 'parent' => 0 ) );
	}

	/**
	 * Country holding a slug, -1 for a term outside any country, null when free.
	 *
	 * @param string $slug Slug.
	 *
	 * @return int|null
	 */
	private function slug_country( string $slug ): ?int {
		if ( isset( $this->planned_slugs[ $slug ] ) ) {
			return $this->planned_slugs[ $slug ];
		}

		$term = get_term_by( 'slug', $slug, self::TAXONOMY );

		if ( ! $term instanceof WP_Term ) {
			return null;
		}

		$country = core_location_country( (int) $term->term_id );

		return $country > 0 ? $country : -1;
	}

	/**
	 * Move a term under another parent without touching its slug.
	 *
	 * @param int $term_id Term id.
	 * @param int $parent  New parent id.
	 *
	 * @return void
	 */
	private function move( int $term_id, int $parent ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->term_taxonomy,
			array( 'parent' => $parent ),
			array(
				'term_id'  => $term_id,
				'taxonomy' => self::TAXONOMY,
			),
			array( '%d' ),
			array( '%d', '%s' )
		);

		clean_term_cache( $term_id, self::TAXONOMY );
	}

	/**
	 * Name as stored: trimmed, single spaces.
	 *
	 * @param string $name Raw name.
	 *
	 * @return string
	 */
	private function clean( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * Comparison key of a name.
	 *
	 * @param string $name Name.
	 *
	 * @return string
	 */
	private function key( string $name ): string {
		return mb_strtolower( $this->clean( wp_specialchars_decode( $name, ENT_QUOTES ) ) );
	}

	/**
	 * One line of the report.
	 *
	 * @param string $country Country slug.
	 * @param string $city    City name.
	 * @param string $area    Area name.
	 * @param string $action  What happened.
	 * @param string $slug    Term slug.
	 *
	 * @return array<string,string>
	 */
	private function row( string $country, string $city, string $area, string $action, string $slug ): array {
		return compact( 'country', 'city', 'area', 'action', 'slug' );
	}
}
