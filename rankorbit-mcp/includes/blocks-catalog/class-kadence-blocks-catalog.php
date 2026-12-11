<?php
/**
 * Kadence Blocks catalog.
 *
 * Both halves are sourced from Kadence Blocks itself, so nothing is guessed:
 *  - the block LIST + each block's ATTRIBUTES and DEFAULTS come from the live
 *    `WP_Block_Type_Registry` (Kadence registers full attribute schemas with
 *    defaults, unlike Spectra which needs its attributes.php read).
 * A curated TITLES/CATEGORY map gives friendlier labels + grouping, HIGHLIGHT
 * records the most useful attributes to surface first, and STRUCTURE records
 * container inner-block templates + RichText-content hints that can't be read
 * from the registry (structural, not attribute-guessing). All 32 top-level
 * blocks + their container relationships were live-verified on Kadence Blocks
 * 3.7.9 (see docs/superpowers/specs/2026-08-07-kadence-integration-design.md).
 *
 * @package EMCP_Tools
 * @since   3.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kadence Blocks catalog (list + real attributes + curation).
 */
class EMCP_Tools_Kadence_Blocks_Catalog {

	const PLUGIN_FILE = 'kadence-blocks/kadence-blocks.php';
	const DEFAULT_CAP = 30;

	/**
	 * The 32 top-level (placeable) Kadence block slugs. Child/structural blocks
	 * (column-child, singlebtn, listitem, table-row, advanced-form-*, header-*)
	 * are excluded from the catalog list; they are inserted via STRUCTURE.
	 *
	 * @var string[]
	 */
	const TOP_LEVEL = array(
		'rowlayout', 'column', 'spacer',
		'advancedheading', 'advancedbtn', 'infobox', 'iconlist', 'icon', 'image',
		'advancedgallery', 'testimonials', 'accordion', 'tabs', 'table', 'countup',
		'countdown', 'progress-bar', 'lottie', 'videopopup', 'vector', 'googlemaps',
		'tableofcontents', 'show-more', 'posts', 'form', 'advanced-form',
		'header', 'navigation', 'navigation-link', 'off-canvas-trigger', 'identity', 'search',
	);

	/**
	 * Curated grouping for the catalog (registry category is a flat
	 * "kadence-blocks" for most). Keyed by slug.
	 *
	 * @var array<string,string>
	 */
	const CATEGORY = array(
		'rowlayout' => 'layout', 'column' => 'layout', 'spacer' => 'layout',
		'advancedheading' => 'content', 'advancedbtn' => 'content', 'infobox' => 'content',
		'iconlist' => 'content', 'icon' => 'content', 'image' => 'media',
		'advancedgallery' => 'media', 'testimonials' => 'content', 'accordion' => 'content',
		'tabs' => 'content', 'table' => 'content', 'countup' => 'content', 'countdown' => 'content',
		'progress-bar' => 'content', 'lottie' => 'media', 'videopopup' => 'media', 'vector' => 'media',
		'googlemaps' => 'embed', 'tableofcontents' => 'content', 'show-more' => 'layout',
		'posts' => 'dynamic', 'form' => 'form', 'advanced-form' => 'form',
		'header' => 'header', 'navigation' => 'header', 'navigation-link' => 'header',
		'off-canvas-trigger' => 'header', 'identity' => 'header', 'search' => 'header',
	);

	/**
	 * Friendlier titles/descriptions than the raw registry values. Keyed by slug.
	 *
	 * @var array<string,array{title:string,desc:string}>
	 */
	const TITLES = array(
		// Served by the license server (EMCP_Tools_Builder_Knowledge::map). The
		// bundled copy is intentionally empty so the full curation does not ship in
		// the plugin; this empty set is used only when the server is unreachable
		// (get-block-schema then uses the registry / first DEFAULT_CAP attributes).
	);

	/**
	 * Curated highlight attribute names per full block name (real registry
	 * names). Empty/absent -> get-block-schema returns the first DEFAULT_CAP
	 * attributes. These are the attributes an agent most often sets.
	 *
	 * @var array<string,string[]>
	 */
	const HIGHLIGHT = array(
		// Served by the license server (EMCP_Tools_Builder_Knowledge::map). The
		// bundled copy is intentionally empty so the full curation does not ship in
		// the plugin; this empty set is used only when the server is unreachable
		// (get-block-schema then uses the registry / first DEFAULT_CAP attributes).
	);

	/**
	 * Structural hints not derivable from the registry, keyed by full block name.
	 * `inner`: container inner-block template (child name + count key/default).
	 * `text` : the block stores display text as a RichText `content`/`title`
	 *          attribute rendered into the saved HTML (not the attrs JSON) —
	 *          add-block emits a tag wrapper. { attr, tag_attr?, tag?, class }.
	 * `note` : an editor-only/structural caveat surfaced in get-block-schema.
	 *
	 * @var array<string,array>
	 */
	const STRUCTURE = array(
		// colLayout MUST be non-empty or the editor shows Kadence's "Select Your
		// Layout" picker instead of the columns (the frontend renders regardless).
		// "equal" = equal-width columns for any count; verified against the block's
		// own `!colLayout` gate in blocks-rowlayout.js.
		'kadence/rowlayout'    => array(
			'inner'           => array( 'child' => 'kadence/column', 'count_attr' => 'columns', 'default_count' => 2 ),
			'container_attrs' => array( 'colLayout' => 'equal' ),
		),
		'kadence/advancedbtn'  => array( 'inner' => array( 'child' => 'kadence/singlebtn', 'default_count' => 1 ) ),
		'kadence/icon'         => array( 'inner' => array( 'child' => 'kadence/single-icon', 'default_count' => 1 ) ),
		'kadence/iconlist'     => array( 'inner' => array( 'child' => 'kadence/listitem', 'default_count' => 3 ) ),
		'kadence/testimonials' => array( 'inner' => array( 'child' => 'kadence/testimonial', 'default_count' => 2 ) ),
		'kadence/advancedheading' => array( 'text' => array( 'attr' => 'content', 'tag_attr' => 'htmlTag', 'tag' => 'h2', 'class' => 'kt-adv-heading-wrap' ) ),
		'kadence/tabs'         => array( 'note' => 'Tab panes are inner blocks added in the editor; set tab titles via the titles attribute. add-block inserts the container only.' ),
		'kadence/accordion'    => array( 'note' => 'Accordion panes are inner blocks added in the editor. add-block inserts the container only.' ),
		'kadence/table'        => array( 'note' => 'Rows/cells are kadence/table-row -> kadence/table-data children, added in the editor. add-block inserts the container only.' ),
		'kadence/form'         => array( 'note' => 'Form fields live in the "fields" attribute array (not inner blocks); see the block docs for field shapes.' ),
		'kadence/advanced-form' => array( 'note' => 'The Advanced Form binds to a form CPT (id attribute) whose fields are advanced-form-* child blocks; author it in the editor.' ),
		'kadence/column'       => array( 'container' => true ),
	);

	/**
	 * @return bool Whether Kadence Blocks is active.
	 */
	public static function is_active(): bool {
		if ( defined( 'KADENCE_BLOCKS_VERSION' ) ) {
			return true;
		}
		return function_exists( 'is_plugin_active' ) && is_plugin_active( self::PLUGIN_FILE );
	}

	/**
	 * Compact block index (curated title/desc/category, dynamic flag), filtered
	 * to the registered top-level blocks.
	 *
	 * @param string $category Optional curated-category filter.
	 * @param string $search   Optional case-insensitive filter.
	 * @return array<int,array>
	 */
	public static function blocks_index( string $category = '', string $search = '' ): array {
		$search = strtolower( trim( $search ) );
		$out    = array();
		foreach ( self::TOP_LEVEL as $slug ) {
			$name = 'kadence/' . $slug;
			if ( ! self::block_exists( $name ) ) {
				continue;
			}
			$bt  = self::registered( $name );
			$cat = self::category_map()[ $slug ] ?? 'content';
			if ( '' !== $category && $cat !== $category ) {
				continue;
			}
			$titles = self::titles_map();
			$title  = $titles[ $slug ]['title'] ?? ( ( $bt && is_string( $bt->title ) ) ? $bt->title : $name );
			$desc   = $titles[ $slug ]['desc'] ?? ( ( $bt && is_string( $bt->description ) ) ? $bt->description : '' );
			if ( '' !== $search
				&& false === strpos( strtolower( $title ), $search )
				&& false === strpos( strtolower( $desc ), $search )
				&& false === strpos( strtolower( $name ), $search ) ) {
				continue;
			}
			$out[] = array(
				'name'        => $name,
				'title'       => $title,
				'description' => $desc,
				'category'    => $cat,
			);
		}
		return $out;
	}

	/**
	 * Whether a block is present — seeded test attributes take precedence, else
	 * the live registry. Lets the catalog be exercised without real blocks.
	 *
	 * @param string $name Full block name.
	 * @return bool
	 */
	public static function block_exists( string $name ): bool {
		if ( isset( $GLOBALS['_kadence_block_attributes'][ $name ] ) ) {
			return true;
		}
		return null !== self::registered( $name );
	}

	/**
	 * The registered block type for a full name, or null.
	 *
	 * @param string $name Full block name.
	 * @return WP_Block_Type|null
	 */
	public static function registered( string $name ) {
		if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return null;
		}
		return WP_Block_Type_Registry::get_instance()->get_registered( $name );
	}

	/**
	 * A block's real attributes (name => default) from the live registry. Tests
	 * seed $GLOBALS['_kadence_block_attributes'][$name].
	 *
	 * @param string $name Full block name.
	 * @return array<string,mixed>
	 */
	public static function real_attributes( string $name ): array {
		if ( isset( $GLOBALS['_kadence_block_attributes'][ $name ] ) ) {
			return (array) $GLOBALS['_kadence_block_attributes'][ $name ];
		}
		$bt = self::registered( $name );
		if ( null === $bt || empty( $bt->attributes ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) $bt->attributes as $key => $def ) {
			$out[ $key ] = is_array( $def ) && array_key_exists( 'default', $def ) ? $def['default'] : null;
		}
		return $out;
	}

	/**
	 * @param string $name Full block name.
	 * @return string[] Curated highlight attribute names, or [].
	 */
	public static function highlight( string $name ): array {
		return self::highlight_map()[ $name ] ?? array();
	}

	/**
	 * @param string $name Full block name.
	 * @return array Structure hint ({ inner?, text?, note?, container? }), or [].
	 */
	public static function structure( string $name ): array {
		return self::structure_map()[ $name ] ?? array();
	}

	/**
	 * Curated maps, served from the license server when available (so the full
	 * curation need not ship in the plugin), falling back to the bundled
	 * constant. The fallback makes behaviour identical when the server is
	 * unreachable, the site is unlicensed, or the answer cannot be verified.
	 */
	private static function curated( string $name, array $fallback ): array {
		return class_exists( 'EMCP_Tools_Builder_Knowledge' )
			? EMCP_Tools_Builder_Knowledge::map( 'kadence', $name, $fallback )
			: $fallback;
	}

	/** @return array<string,string> slug => curated category. */
	public static function category_map(): array {
		return self::curated( 'CATEGORY', self::CATEGORY );
	}

	/** @return array<string,array{title:string,desc:string}> slug => curated title/desc. */
	public static function titles_map(): array {
		return self::curated( 'TITLES', self::TITLES );
	}

	/** @return array<string,array> full block name => curated highlight attribute names. */
	private static function highlight_map(): array {
		return self::curated( 'HIGHLIGHT', self::HIGHLIGHT );
	}

	/** @return array<string,array> full block name => curated structure hint. */
	private static function structure_map(): array {
		return self::curated( 'STRUCTURE', self::STRUCTURE );
	}

	/**
	 * Whether a full block name is a known top-level Kadence block.
	 *
	 * @param string $name Full block name.
	 * @return bool
	 */
	public static function is_known( string $name ): bool {
		$slug = ( 0 === strpos( $name, 'kadence/' ) ) ? substr( $name, 8 ) : $name;
		return in_array( $slug, self::TOP_LEVEL, true ) && self::block_exists( 'kadence/' . $slug );
	}

	/**
	 * The Kadence docs URL for a block.
	 *
	 * @param string $name Full block name.
	 * @return string
	 */
	public static function doc_url( string $name ): string {
		$slug = ( 0 === strpos( $name, 'kadence/' ) ) ? substr( $name, 8 ) : $name;
		return 'https://www.kadencewp.com/kadence-blocks/';
	}
}
