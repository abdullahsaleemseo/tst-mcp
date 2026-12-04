<?php
/**
 * Rank Orbit MCP: Rank Math SEO adapter (free in this fork).
 *
 * Two dispatcher tools, `rankmath-read` / `rankmath-write`, over the data Rank
 * Math (free) stores:
 *
 * - Posts and terms: `rank_math_*` post meta and term meta (the same keys the
 *   Rank Math editor sidebar saves). Values go through Rank Math's own
 *   RankMath\Rest\Sanitize, as its REST endpoint does.
 * - Settings: an allowlist of the `rank-math-options-titles` and
 *   `rank-math-options-general` option arrays.
 *
 * Rank Math reads this meta directly when it renders a page, so a write is
 * live at once. History records a before-image of the meta (posts and terms)
 * or of the option arrays (settings).
 *
 * Robots: Rank Math keeps one `rank_math_robots` list per object. An empty list
 * means "use the post type default". Once any robots value is set, the list
 * always holds index or noindex, so noindex reads back as false instead of
 * null.
 *
 * Field names and storage were read from Rank Math 1.0.218
 * (includes/admin/metabox/class-screen.php, includes/rest/class-shared.php,
 * includes/rest/class-sanitize.php, includes/class-installer.php).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rank Math read/write adapter.
 */
class RankOrbit_MCP_RankMath_Integration extends RankOrbit_MCP_SEO_Meta_Integration {

	/** Meta key prefix Rank Math uses. */
	const PREFIX = 'rank_math_';

	/** Option arrays update-settings may change. */
	const OPT_TITLES  = 'rank-math-options-titles';
	const OPT_GENERAL = 'rank-math-options-general';

	/** Settings keys stored in the general option (everything else is titles). */
	const GENERAL_KEYS = array( 'breadcrumbs' );

	/** Unified field => Rank Math meta key (without prefix). */
	const MAP = array(
		'title'               => 'title',
		'description'         => 'description',
		'focus_keyword'       => 'focus_keyword',
		'canonical'           => 'canonical_url',
		'breadcrumb_title'    => 'breadcrumb_title',
		'cornerstone'         => 'pillar_content',
		'primary_category'    => 'primary_category',
		'og_title'            => 'facebook_title',
		'og_description'      => 'facebook_description',
		'og_image'            => 'facebook_image',
		'og_image_id'         => 'facebook_image_id',
		'twitter_use_og'      => 'twitter_use_facebook',
		'twitter_card_type'   => 'twitter_card_type',
		'twitter_title'       => 'twitter_title',
		'twitter_description' => 'twitter_description',
		'twitter_image'       => 'twitter_image',
		'twitter_image_id'    => 'twitter_image_id',
	);

	/** Twitter card types Rank Math offers. */
	const CARD_TYPES = array( 'summary_large_image', 'summary_card' );

	/** @return string */
	public function id(): string {
		return 'rankmath';
	}

	/** @return string */
	public function label(): string {
		return 'Rank Math SEO';
	}

	/** @return bool */
	public function is_active(): bool {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * Rank Math prints no SEO tags on the front end until its setup wizard is
	 * finished or skipped (RankMath\Helper::is_invalid_registration()).
	 *
	 * @return string[]
	 */
	protected function notices(): array {
		if ( class_exists( '\\RankMath\\Helper' ) && method_exists( '\\RankMath\\Helper', 'is_invalid_registration' ) && \RankMath\Helper::is_invalid_registration() ) {
			return array( 'Rank Math setup is not finished on this site, so Rank Math prints no SEO tags on the front end yet. Finish or skip the Rank Math setup wizard in wp-admin (Rank Math > Dashboard). Saved data is kept and shows up once setup is done.' );
		}
		return array();
	}

	/** @return array<string,string> */
	protected function post_fields(): array {
		return array(
			'title'               => 'string',
			'description'         => 'string',
			'focus_keyword'       => 'string',
			'secondary_keywords'  => 'list',
			'canonical'           => 'url',
			'noindex'             => 'tri',
			'nofollow'            => 'bool',
			'robots_advanced'     => 'robots',
			'breadcrumb_title'    => 'string',
			'cornerstone'         => 'bool',
			'primary_category'    => 'int',
			'og_title'            => 'string',
			'og_description'      => 'string',
			'og_image'            => 'url',
			'og_image_id'         => 'int',
			'twitter_use_og'      => 'bool',
			'twitter_card_type'   => 'string',
			'twitter_title'       => 'string',
			'twitter_description' => 'string',
			'twitter_image'       => 'url',
			'twitter_image_id'    => 'int',
		);
	}

	/** @return array<string,string> */
	protected function term_fields(): array {
		$fields = $this->post_fields();
		unset( $fields['cornerstone'], $fields['primary_category'] );
		return $fields;
	}

	/** Meta keys snapshotted for History (same keys for posts and terms). */
	protected function recordable_meta_keys( string $object ): array {
		$keys = array( self::PREFIX . 'robots' );
		foreach ( self::MAP as $field => $key ) {
			if ( 'term' === $object && in_array( $field, array( 'cornerstone', 'primary_category' ), true ) ) {
				continue;
			}
			$keys[] = self::PREFIX . $key;
		}
		return $keys;
	}

	/**
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	protected function read_post( int $post_id ): array {
		$out = $this->read_meta( 'post', $post_id );
		$out['schema_types'] = $this->schema_types( $post_id );
		return $out;
	}

	/**
	 * @param WP_Term $term Term.
	 * @return array<string,mixed>
	 */
	protected function read_term( $term ): array {
		$out = $this->read_meta( 'term', (int) $term->term_id );
		unset( $out['cornerstone'], $out['primary_category'] );
		return $out;
	}

	/**
	 * Read the unified view from post or term meta.
	 *
	 * @param string $type 'post'|'term'.
	 * @param int    $id   Object id.
	 * @return array<string,mixed>
	 */
	private function read_meta( string $type, int $id ): array {
		$get = static function ( string $key ) use ( $type, $id ) {
			return get_metadata( $type, $id, self::PREFIX . $key, true );
		};
		$out = array();
		foreach ( self::MAP as $field => $key ) {
			$value = $get( $key );
			switch ( $field ) {
				case 'focus_keyword':
					$list                      = array_values( array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'strlen' ) );
					$out['focus_keyword']      = (string) ( $list[0] ?? '' );
					$out['secondary_keywords'] = array_slice( $list, 1 );
					break;
				case 'cornerstone':
					$out[ $field ] = 'on' === $value;
					break;
				case 'twitter_use_og':
					$out[ $field ] = 'off' !== $value;
					break;
				case 'primary_category':
				case 'og_image_id':
				case 'twitter_image_id':
					$out[ $field ] = ( '' === $value || null === $value ) ? null : (int) $value;
					break;
				default:
					$out[ $field ] = is_scalar( $value ) ? (string) $value : '';
			}
		}
		$robots = $get( 'robots' );
		$robots = is_array( $robots ) ? array_map( 'strval', $robots ) : array();
		if ( ! $robots ) {
			$out['noindex']         = null;
			$out['nofollow']        = false;
			$out['robots_advanced'] = array();
		} else {
			$out['noindex']         = in_array( 'noindex', $robots, true );
			$out['nofollow']        = in_array( 'nofollow', $robots, true );
			$out['robots_advanced'] = array_values( array_intersect( $robots, self::ROBOTS_ADVANCED ) );
		}
		return $out;
	}

	/**
	 * Schema types Rank Math stores for the post (read-only).
	 *
	 * @param int $post_id Post id.
	 * @return string[]
	 */
	private function schema_types( int $post_id ): array {
		$types = array();
		foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
			if ( 0 === strpos( (string) $key, 'rank_math_schema_' ) ) {
				$types[] = substr( (string) $key, strlen( 'rank_math_schema_' ) );
			}
		}
		return $types;
	}

	/**
	 * @param int   $post_id Post id.
	 * @param array $fields  Unified fields.
	 * @return true|WP_Error
	 */
	protected function write_post( int $post_id, array $fields ) {
		if ( array_key_exists( 'primary_category', $fields ) && null !== $fields['primary_category'] ) {
			$terms = wp_get_post_categories( $post_id );
			if ( ! in_array( (int) $fields['primary_category'], array_map( 'intval', (array) $terms ), true ) ) {
				return $this->invalid( 'primary_category', 'a category already assigned to this post' );
			}
		}
		return $this->write_meta( 'post', $post_id, $fields );
	}

	/**
	 * @param WP_Term $term   Term.
	 * @param array   $fields Unified fields.
	 * @return true|WP_Error
	 */
	protected function write_term( $term, array $fields ) {
		return $this->write_meta( 'term', (int) $term->term_id, $fields );
	}

	/**
	 * Write unified fields to post or term meta.
	 *
	 * @param string $type   'post'|'term'.
	 * @param int    $id     Object id.
	 * @param array  $fields Unified fields.
	 * @return true|WP_Error
	 */
	private function write_meta( string $type, int $id, array $fields ) {
		foreach ( array( 'og', 'twitter' ) as $prefix ) {
			$ok = $this->resolve_image( $fields, $prefix );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		if ( isset( $fields['twitter_card_type'] ) && ! in_array( $fields['twitter_card_type'], self::CARD_TYPES, true ) ) {
			return $this->invalid( 'twitter_card_type', 'one of: ' . implode( ', ', self::CARD_TYPES ) );
		}

		$current = $this->read_meta( $type, $id );
		$values  = array();

		// Keywords: one comma separated meta, primary first.
		if ( array_key_exists( 'focus_keyword', $fields ) || array_key_exists( 'secondary_keywords', $fields ) ) {
			$primary   = array_key_exists( 'focus_keyword', $fields ) ? (string) $fields['focus_keyword'] : $current['focus_keyword'];
			$secondary = array_key_exists( 'secondary_keywords', $fields ) ? (array) $fields['secondary_keywords'] : $current['secondary_keywords'];
			if ( '' === $primary && $secondary ) {
				return $this->invalid( 'focus_keyword', 'set when secondary_keywords are set (Rank Math treats the first keyword as the focus keyword)' );
			}
			$list                     = array_values( array_unique( array_filter( array_merge( array( $primary ), $secondary ), 'strlen' ) ) );
			$values['focus_keyword']  = $list ? implode( ',', $list ) : null;
		}

		// Robots: one list for noindex, nofollow and the advanced directives.
		if ( array_key_exists( 'noindex', $fields ) || array_key_exists( 'nofollow', $fields ) || array_key_exists( 'robots_advanced', $fields ) ) {
			$noindex  = array_key_exists( 'noindex', $fields ) ? $fields['noindex'] : $current['noindex'];
			$nofollow = array_key_exists( 'nofollow', $fields ) ? (bool) $fields['nofollow'] : $current['nofollow'];
			$advanced = array_key_exists( 'robots_advanced', $fields ) ? (array) $fields['robots_advanced'] : $current['robots_advanced'];
			if ( null === $noindex && ! $nofollow && ! $advanced ) {
				$values['robots'] = null;
			} else {
				$list = array( true === $noindex ? 'noindex' : 'index' );
				if ( $nofollow ) {
					$list[] = 'nofollow';
				}
				$values['robots'] = array_values( array_unique( array_merge( $list, $advanced ) ) );
			}
		}

		foreach ( $fields as $field => $value ) {
			if ( ! isset( self::MAP[ $field ] ) || 'focus_keyword' === $field ) {
				continue;
			}
			$key = self::MAP[ $field ];
			if ( null === $value ) {
				$values[ $key ] = null;
			} elseif ( 'cornerstone' === $field ) {
				$values[ $key ] = $value ? 'on' : null;
			} elseif ( 'twitter_use_og' === $field ) {
				$values[ $key ] = $value ? 'on' : 'off';
			} else {
				$values[ $key ] = (string) $value;
			}
		}

		foreach ( $values as $key => $value ) {
			$meta_key = self::PREFIX . $key;
			if ( null === $value ) {
				delete_metadata( $type, $id, $meta_key );
				continue;
			}
			update_metadata( $type, $id, $meta_key, wp_slash( $this->sanitize( $meta_key, $value ) ) );
		}
		return true;
	}

	/**
	 * Sanitise a value the way Rank Math's REST endpoint does.
	 *
	 * @param string $meta_key Full meta key.
	 * @param mixed  $value    Value.
	 * @return mixed
	 */
	private function sanitize( string $meta_key, $value ) {
		if ( class_exists( '\\RankMath\\Rest\\Sanitize' ) ) {
			return \RankMath\Rest\Sanitize::get()->sanitize( $meta_key, $value );
		}
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}
		return 'rank_math_canonical_url' === $meta_key ? esc_url_raw( $value ) : sanitize_text_field( $value );
	}

	/**
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	protected function post_scores( int $post_id ): array {
		$score = get_post_meta( $post_id, self::PREFIX . 'seo_score', true );
		return array(
			'seo'  => '' === $score ? null : (int) $score,
			'note' => 'The score is the last value Rank Math saved from the editor; it is not recalculated by MCP writes.',
		);
	}

	/** @return string[] */
	protected function writable_settings(): array {
		return array(
			'title_separator',
			'homepage_title',
			'homepage_description',
			'knowledgegraph_type',
			'knowledgegraph_name',
			'knowledgegraph_logo',
			'website_name',
			'website_alternate_name',
			'open_graph_image',
			'social_url_facebook',
			'twitter_author_names',
			'twitter_card_type',
			'noindex_empty_taxonomies',
			'pt_*_title',
			'pt_*_description',
			'tax_*_title',
			'tax_*_description',
			'breadcrumbs',
		);
	}

	/** @return array<string,mixed> */
	protected function read_settings(): array {
		$titles  = get_option( self::OPT_TITLES, array() );
		$general = get_option( self::OPT_GENERAL, array() );
		$titles  = is_array( $titles ) ? $titles : array();
		$general = is_array( $general ) ? $general : array();
		$out     = array();
		foreach ( $this->writable_settings() as $key ) {
			if ( false !== strpos( $key, '*' ) ) {
				continue;
			}
			$out[ $key ] = in_array( $key, self::GENERAL_KEYS, true ) ? ( $general[ $key ] ?? null ) : ( $titles[ $key ] ?? null );
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$out[ 'pt_' . $type . '_title' ]       = $titles[ 'pt_' . $type . '_title' ] ?? null;
			$out[ 'pt_' . $type . '_description' ] = $titles[ 'pt_' . $type . '_description' ] ?? null;
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			$out[ 'tax_' . $tax . '_title' ]       = $titles[ 'tax_' . $tax . '_title' ] ?? null;
			$out[ 'tax_' . $tax . '_description' ] = $titles[ 'tax_' . $tax . '_description' ] ?? null;
		}
		return $out;
	}

	/**
	 * @param array $settings Allowlisted key => value.
	 * @return true|WP_Error
	 */
	protected function write_settings( array $settings ) {
		$titles  = get_option( self::OPT_TITLES, array() );
		$general = get_option( self::OPT_GENERAL, array() );
		$before  = array(
			self::OPT_TITLES  => get_option( self::OPT_TITLES, '__ABSENT__' ),
			self::OPT_GENERAL => get_option( self::OPT_GENERAL, '__ABSENT__' ),
		);
		$titles  = is_array( $titles ) ? $titles : array();
		$general = is_array( $general ) ? $general : array();

		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if ( is_bool( $value ) ) {
				$value = $value ? 'on' : 'off';
			}
			if ( ! is_scalar( $value ) ) {
				return $this->invalid( $key, 'text' );
			}
			$value = (string) $value;
			if ( 'knowledgegraph_type' === $key && ! in_array( $value, array( 'person', 'company' ), true ) ) {
				return $this->invalid( $key, 'person or company' );
			}
			if ( 'twitter_card_type' === $key && ! in_array( $value, self::CARD_TYPES, true ) ) {
				return $this->invalid( $key, 'one of: ' . implode( ', ', self::CARD_TYPES ) );
			}
			if ( in_array( $key, array( 'breadcrumbs', 'noindex_empty_taxonomies' ), true ) && ! in_array( $value, array( 'on', 'off' ), true ) ) {
				return $this->invalid( $key, 'true or false' );
			}
			if ( in_array( $key, array( 'knowledgegraph_logo', 'open_graph_image', 'social_url_facebook' ), true ) ) {
				$value = esc_url_raw( $value );
			} else {
				$value = sanitize_text_field( $value );
			}
			if ( in_array( $key, self::GENERAL_KEYS, true ) ) {
				$general[ $key ] = $value;
			} else {
				$titles[ $key ] = $value;
			}
		}

		update_option( self::OPT_TITLES, $titles );
		update_option( self::OPT_GENERAL, $general );

		$changed = array();
		foreach ( $before as $option => $value ) {
			if ( maybe_serialize( get_option( $option, '__ABSENT__' ) ) !== maybe_serialize( $value ) ) {
				$changed[ $option ] = $value;
			}
		}
		if ( $changed && class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			EMCP_Tools_Change_Recorder::record_options( $changed, __( 'Updated Rank Math settings', 'emcp-tools' ), 'rankmath:settings', 'seo', 'update-settings' );
		}
		return true;
	}
}
