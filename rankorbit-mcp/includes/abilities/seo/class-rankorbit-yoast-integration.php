<?php
/**
 * Rank Orbit MCP: Yoast SEO adapter (free in this fork).
 *
 * Two dispatcher tools, `yoast-read` / `yoast-write`, over the data Yoast SEO
 * (free) stores:
 *
 * - Posts: `_yoast_wpseo_*` post meta, written through WPSEO_Meta so Yoast's
 *   own sanitising filters run.
 * - Terms: the `wpseo_taxonomy_meta` option, written through
 *   WPSEO_Taxonomy_Meta::set_values() with the full merged set, because Yoast's
 *   validator resets some keys (canonical) that are missing from the input.
 * - Settings: an allowlist of `wpseo`, `wpseo_titles` and `wpseo_social` keys,
 *   written through WPSEO_Options::set() so Yoast validates them.
 *
 * Yoast renders pages from its indexables table, not from the meta directly.
 * Yoast rebuilds a post's indexable on shutdown after its meta changes, which
 * a long-running MCP process (WP-CLI stdio) may never reach, so every write
 * here rebuilds the post or term indexable at once. Undo from History restores
 * the meta or option, and RankOrbit_MCP_Yoast_Sync rebuilds those indexables.
 *
 * Field names and storage were read from Yoast SEO 28.9 (inc/class-wpseo-meta.php,
 * inc/options/class-wpseo-taxonomy-meta.php, src/integrations/watchers/).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast SEO read/write adapter.
 */
class RankOrbit_MCP_Yoast_Integration extends RankOrbit_MCP_SEO_Meta_Integration {

	/** Post meta prefix Yoast uses. */
	const PREFIX = '_yoast_wpseo_';

	/** Option holding every term's SEO data. */
	const TAX_OPTION = 'wpseo_taxonomy_meta';

	/** Unified post field => Yoast meta key (without prefix). */
	const POST_MAP = array(
		'title'               => 'title',
		'description'         => 'metadesc',
		'focus_keyword'       => 'focuskw',
		'canonical'           => 'canonical',
		'noindex'             => 'meta-robots-noindex',
		'nofollow'            => 'meta-robots-nofollow',
		'robots_advanced'     => 'meta-robots-adv',
		'breadcrumb_title'    => 'bctitle',
		'cornerstone'         => 'is_cornerstone',
		'primary_category'    => 'primary_category',
		'og_title'            => 'opengraph-title',
		'og_description'      => 'opengraph-description',
		'og_image'            => 'opengraph-image',
		'og_image_id'         => 'opengraph-image-id',
		'twitter_title'       => 'twitter-title',
		'twitter_description' => 'twitter-description',
		'twitter_image'       => 'twitter-image',
		'twitter_image_id'    => 'twitter-image-id',
		'schema_page_type'    => 'schema_page_type',
		'schema_article_type' => 'schema_article_type',
	);

	/** Unified term field => key inside wpseo_taxonomy_meta. */
	const TERM_MAP = array(
		'title'               => 'wpseo_title',
		'description'         => 'wpseo_desc',
		'focus_keyword'       => 'wpseo_focuskw',
		'canonical'           => 'wpseo_canonical',
		'noindex'             => 'wpseo_noindex',
		'breadcrumb_title'    => 'wpseo_bctitle',
		'cornerstone'         => 'wpseo_is_cornerstone',
		'og_title'            => 'wpseo_opengraph-title',
		'og_description'      => 'wpseo_opengraph-description',
		'og_image'            => 'wpseo_opengraph-image',
		'og_image_id'         => 'wpseo_opengraph-image-id',
		'twitter_title'       => 'wpseo_twitter-title',
		'twitter_description' => 'wpseo_twitter-description',
		'twitter_image'       => 'wpseo_twitter-image',
		'twitter_image_id'    => 'wpseo_twitter-image-id',
	);

	/** Option groups update-settings may touch. */
	const SETTING_OPTIONS = array( 'wpseo', 'wpseo_titles', 'wpseo_social' );

	/** @return string */
	public function id(): string {
		return 'yoast';
	}

	/** @return string */
	public function label(): string {
		return 'Yoast SEO';
	}

	/** @return bool */
	public function is_active(): bool {
		return defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Meta' ) && class_exists( 'WPSEO_Taxonomy_Meta' ) && class_exists( 'WPSEO_Options' );
	}

	/** @return array<string,string> */
	protected function post_fields(): array {
		return array(
			'title'               => 'string',
			'description'         => 'string',
			'focus_keyword'       => 'string',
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
			'twitter_title'       => 'string',
			'twitter_description' => 'string',
			'twitter_image'       => 'url',
			'twitter_image_id'    => 'int',
			'schema_page_type'    => 'string',
			'schema_article_type' => 'string',
		);
	}

	/** @return array<string,string> */
	protected function term_fields(): array {
		$out = array();
		foreach ( array_keys( self::TERM_MAP ) as $field ) {
			$out[ $field ] = $this->post_fields()[ $field ];
		}
		return $out;
	}

	/** Post meta keys snapshotted for History before a post write. */
	protected function recordable_meta_keys( string $object ): array {
		if ( 'post' !== $object ) {
			// Term data lives in an option; write_term() records it itself.
			return array();
		}
		return array_map(
			static function ( $key ) {
				return self::PREFIX . $key;
			},
			array_values( self::POST_MAP )
		);
	}

	/**
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	protected function read_post( int $post_id ): array {
		$raw = array();
		foreach ( self::POST_MAP as $field => $key ) {
			$raw[ $field ] = (string) get_post_meta( $post_id, self::PREFIX . $key, true );
		}
		$out = array();
		foreach ( $raw as $field => $value ) {
			switch ( $field ) {
				case 'noindex':
					$out[ $field ] = '1' === $value ? true : ( '2' === $value ? false : null );
					break;
				case 'nofollow':
					$out[ $field ] = '1' === $value;
					break;
				case 'cornerstone':
					$out[ $field ] = '1' === $value;
					break;
				case 'robots_advanced':
					$list          = array_filter( array_map( 'trim', explode( ',', $value ) ) );
					$out[ $field ] = array_values( array_intersect( $list, self::ROBOTS_ADVANCED ) );
					break;
				case 'primary_category':
				case 'og_image_id':
				case 'twitter_image_id':
					$out[ $field ] = '' === $value ? null : (int) $value;
					break;
				default:
					$out[ $field ] = $value;
			}
		}
		$out['resolved'] = $this->resolved_post( $post_id );
		return $out;
	}

	/**
	 * What Yoast actually outputs for the post (templates applied).
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>|null
	 */
	private function resolved_post( int $post_id ): ?array {
		if ( ! function_exists( 'YoastSEO' ) ) {
			return null;
		}
		try {
			$meta = YoastSEO()->meta->for_post( $post_id );
			if ( ! $meta ) {
				return null;
			}
			return array(
				'title'       => (string) $meta->title,
				'description' => (string) $meta->description,
				'canonical'   => (string) $meta->canonical,
				'robots'      => array_values( array_filter( (array) $meta->robots ) ),
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * @param int   $post_id Post id.
	 * @param array $fields  Unified fields.
	 * @return true|WP_Error
	 */
	protected function write_post( int $post_id, array $fields ) {
		foreach ( array( 'og', 'twitter' ) as $prefix ) {
			$ok = $this->resolve_image( $fields, $prefix );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		$check = $this->check_schema( $fields, (string) get_post_type( $post_id ) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( array_key_exists( 'primary_category', $fields ) && null !== $fields['primary_category'] ) {
			$terms = wp_get_post_categories( $post_id );
			if ( ! in_array( (int) $fields['primary_category'], array_map( 'intval', (array) $terms ), true ) ) {
				return $this->invalid( 'primary_category', 'a category already assigned to this post' );
			}
		}

		foreach ( $fields as $field => $value ) {
			$key   = self::POST_MAP[ $field ];
			$value = $this->to_post_meta( $field, $value );
			if ( null === $value ) {
				WPSEO_Meta::delete( $key, $post_id );
			} else {
				WPSEO_Meta::set_value( $key, $value, $post_id );
			}
		}
		RankOrbit_MCP_Yoast_Sync::rebuild_post( $post_id );
		return true;
	}

	/**
	 * Unified value => stored Yoast meta value, or null to delete the key.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Validated value.
	 * @return string|null
	 */
	private function to_post_meta( string $field, $value ): ?string {
		if ( null === $value ) {
			return null;
		}
		switch ( $field ) {
			case 'noindex':
				return $value ? '1' : '2';
			case 'nofollow':
			case 'cornerstone':
				return $value ? '1' : null;
			case 'robots_advanced':
				return $value ? implode( ',', $value ) : null;
			default:
				return (string) $value;
		}
	}

	/**
	 * Check schema page/article types against Yoast's own lists.
	 *
	 * @param array  $fields    Fields.
	 * @param string $post_type Post type.
	 * @return true|WP_Error
	 */
	private function check_schema( array $fields, string $post_type ) {
		$class = '\\Yoast\\WP\\SEO\\Config\\Schema_Types';
		$lists = array(
			'schema_page_type'    => class_exists( $class ) ? array_keys( $class::PAGE_TYPES ) : array(),
			'schema_article_type' => class_exists( $class ) ? array_keys( $class::ARTICLE_TYPES ) : array(),
		);
		foreach ( $lists as $field => $allowed ) {
			if ( ! isset( $fields[ $field ] ) || null === $fields[ $field ] || ! $allowed ) {
				continue;
			}
			if ( ! in_array( $fields[ $field ], $allowed, true ) ) {
				return $this->invalid( $field, 'one of: ' . implode( ', ', $allowed ) );
			}
		}
		if ( isset( $fields['schema_article_type'] ) && 'page' === $post_type ) {
			return $this->invalid( 'schema_article_type', 'set on posts only (Yoast hides it on pages)' );
		}
		return true;
	}

	/**
	 * @param WP_Term $term Term.
	 * @return array<string,mixed>
	 */
	protected function read_term( $term ): array {
		$meta = WPSEO_Taxonomy_Meta::get_term_meta( (int) $term->term_id, (string) $term->taxonomy );
		$meta = is_array( $meta ) ? $meta : array();
		$out  = array();
		foreach ( self::TERM_MAP as $field => $key ) {
			$value = (string) ( $meta[ $key ] ?? '' );
			switch ( $field ) {
				case 'noindex':
					$out[ $field ] = 'noindex' === $value ? true : ( 'index' === $value ? false : null );
					break;
				case 'cornerstone':
					$out[ $field ] = '1' === $value;
					break;
				case 'og_image_id':
				case 'twitter_image_id':
					$out[ $field ] = '' === $value ? null : (int) $value;
					break;
				default:
					$out[ $field ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param WP_Term $term   Term.
	 * @param array   $fields Unified fields.
	 * @return true|WP_Error
	 */
	protected function write_term( $term, array $fields ) {
		foreach ( array( 'og', 'twitter' ) as $prefix ) {
			$ok = $this->resolve_image( $fields, $prefix );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		$term_id  = (int) $term->term_id;
		$taxonomy = (string) $term->taxonomy;
		$current  = WPSEO_Taxonomy_Meta::get_term_meta( $term_id, $taxonomy );
		$values   = is_array( $current ) ? $current : array();
		foreach ( $fields as $field => $value ) {
			$key = self::TERM_MAP[ $field ];
			if ( 'noindex' === $field ) {
				$values[ $key ] = null === $value ? 'default' : ( $value ? 'noindex' : 'index' );
			} elseif ( 'cornerstone' === $field ) {
				$values[ $key ] = $value ? '1' : '0';
			} else {
				$values[ $key ] = null === $value ? '' : (string) $value;
			}
		}

		$before = get_option( self::TAX_OPTION, '__ABSENT__' );
		WPSEO_Taxonomy_Meta::set_values( $term_id, $taxonomy, $values );
		RankOrbit_MCP_Yoast_Sync::rebuild_term( $term_id );

		if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			EMCP_Tools_Change_Recorder::record_options(
				array( self::TAX_OPTION => $before ),
				/* translators: %d: term id */
				sprintf( __( 'Updated Yoast SEO data for term #%d', 'emcp-tools' ), $term_id ),
				'yoast:term:' . $term_id,
				'seo',
				'update'
			);
		}
		return true;
	}

	/**
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	protected function post_scores( int $post_id ): array {
		$seo  = get_post_meta( $post_id, self::PREFIX . 'linkdex', true );
		$read = get_post_meta( $post_id, self::PREFIX . 'content_score', true );
		return array(
			'seo'         => '' === $seo ? null : (int) $seo,
			'readability' => '' === $read ? null : (int) $read,
			'note'        => 'Scores are the last values Yoast saved from the block or classic editor; they are not recalculated by MCP writes.',
		);
	}

	/** @return string[] */
	protected function writable_settings(): array {
		return array(
			'separator',
			'title-home-wpseo',
			'metadesc-home-wpseo',
			'website_name',
			'alternate_website_name',
			'company_or_person',
			'company_name',
			'company_logo',
			'breadcrumbs-enable',
			'title-*',
			'metadesc-*',
			'noindex-*',
			'title-tax-*',
			'metadesc-tax-*',
			'noindex-tax-*',
			'facebook_site',
			'twitter_site',
			'other_social_urls',
			'og_default_image',
			'opengraph',
			'twitter',
			'enable_xml_sitemap',
		);
	}

	/** @return array<string,mixed> */
	protected function read_settings(): array {
		$keys = array(
			'separator',
			'title-home-wpseo',
			'metadesc-home-wpseo',
			'website_name',
			'alternate_website_name',
			'company_or_person',
			'company_name',
			'company_logo',
			'breadcrumbs-enable',
			'facebook_site',
			'twitter_site',
			'other_social_urls',
			'og_default_image',
			'opengraph',
			'twitter',
			'enable_xml_sitemap',
		);
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$keys[] = 'title-' . $type;
			$keys[] = 'metadesc-' . $type;
			$keys[] = 'noindex-' . $type;
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			$keys[] = 'title-tax-' . $tax;
			$keys[] = 'metadesc-tax-' . $tax;
			$keys[] = 'noindex-tax-' . $tax;
		}
		$out = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = WPSEO_Options::get( $key, null );
		}
		return $out;
	}

	/**
	 * @param array $settings Allowlisted key => value.
	 * @return true|WP_Error
	 */
	protected function write_settings( array $settings ) {
		$before = array();
		foreach ( self::SETTING_OPTIONS as $option ) {
			$before[ $option ] = get_option( $option, '__ABSENT__' );
		}
		$not_applied = array();
		foreach ( $settings as $key => $value ) {
			if ( is_string( $value ) ) {
				$value = sanitize_text_field( $value );
			}
			$old = WPSEO_Options::get( (string) $key, null );
			WPSEO_Options::set( (string) $key, $value );
			// Yoast may normalise a value (URLs, lists); only an unchanged value
			// after asking for a different one means it was rejected.
			if ( $old !== $value && WPSEO_Options::get( (string) $key, null ) === $old ) {
				$not_applied[] = (string) $key;
			}
		}
		$changed = array();
		foreach ( $before as $option => $value ) {
			if ( maybe_serialize( get_option( $option, '__ABSENT__' ) ) !== maybe_serialize( $value ) ) {
				$changed[ $option ] = $value;
			}
		}
		if ( $changed && class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			EMCP_Tools_Change_Recorder::record_options( $changed, __( 'Updated Yoast SEO settings', 'emcp-tools' ), 'yoast:settings', 'seo', 'update-settings' );
		}
		if ( $not_applied ) {
			return $this->error(
				'setting_rejected',
				sprintf(
					/* translators: %s: comma separated keys */
					__( 'Yoast SEO did not accept these values (wrong type or format): %s. Other settings were saved and can be undone from History.', 'emcp-tools' ),
					implode( ', ', $not_applied )
				),
				400
			);
		}
		return true;
	}
}
