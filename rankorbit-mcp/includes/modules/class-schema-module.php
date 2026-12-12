<?php
/**
 * TST MCP: Schema module (free, on by default).
 *
 * Written for TST MCP. Outputs the site business profile and per-page
 * schema items as JSON-LD (joining the Yoast SEO or Rank Math graph when one
 * is present) and makes the schema-read / schema-write MCP tools available.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema module.
 */
class EMCP_Tools_Schema_Module extends EMCP_Tools_Module {

	const ID = 'schema';

	/** Build-local defaults version (kept apart from the base counter). */
	const DEFAULTS_OPTION  = 'emcp_tools_schema_defaults_version';
	const DEFAULTS_VERSION = 4;

	/**
	 * Preset v3: tools that delete content, change site-wide WordPress
	 * settings, or have no undo, switched off for client sites (found in the
	 * mcp.trickysofttech.com release audit). Each can be switched on per site.
	 */
	const PRESET_OFF_V3 = array(
		'emcp-tools/delete-post',
		'emcp-tools/delete-page-content',
		'emcp-tools/update-settings',
		'emcp-tools/menu-write',
	);

	/**
	 * Preset v4: raw SQL reads (query can read any plugin's stored secrets,
	 * such as SMTP passwords or payment keys), file reads and file search, and
	 * custom JavaScript on public pages, switched off for client sites.
	 */
	const PRESET_OFF_V4 = array(
		'emcp-tools/query',
		'emcp-tools/read-file',
		'emcp-tools/search-files',
		'emcp-tools/add-custom-js',
	);

	/** SEO-safe preset (defaults v2): SEO write tools switched on. */
	const SEO_PRESET_ON = array(
		'emcp-tools/yoast-write',
		'emcp-tools/rankmath-write',
		'emcp-tools/schema-write',
		'emcp-tools/create-redirect',
		'emcp-tools/update-redirect',
	);

	public function id(): string {
		return self::ID;
	}

	public function title(): string {
		return __( 'Schema', 'emcp-tools' );
	}

	public function description(): string {
		return __( 'Structured data (JSON-LD) for the whole site: a business profile (LocalBusiness and its subtypes, Organization or Person) on every page, and Service, FAQ, Contact, Product, Event, Article or any schema.org type on single pages. Joins the Yoast SEO or Rank Math schema when present. Every change is undoable from History.', 'emcp-tools' );
	}

	public function tier(): string {
		return 'free';
	}

	public function group(): string {
		return 'content';
	}

	public function icon(): string {
		return 'file-code';
	}

	public function default_active(): bool {
		return true;
	}

	/** Front-end output; only called while the module is on. */
	public function register(): void {
		EMCP_Tools_Schema::boot();
	}

	/** No inline settings: everything is managed through the MCP tools. */
	public function render_settings(): void {}

	public static function is_enabled(): bool {
		$active = (array) get_option( EMCP_Tools_Module::OPTION_ACTIVE, array() );
		return in_array( self::ID, $active, true );
	}

	/**
	 * Build-local tool defaults, each step applied once per site. Runs on
	 * admin_init after the base defaults (priority 20), so the base
	 * first-install step cannot switch the preset tools back off.
	 *
	 * v1: schema-write off (superseded by v2).
	 * v2: SEO-safe preset. The SEO write tools are on: they only change SEO
	 *     data, every change is in History and undoable, site-wide SEO changes
	 *     and noindexing live pages need confirm:true. A tool switched off by
	 *     hand after this step stays off.
	 * v3: delete-post, delete-page-content, WordPress update-settings and
	 *     menu-write (no undo) off. A tool switched on by hand after this step
	 *     stays on.
	 * v4: query, read-file, search-files and add-custom-js off.
	 */
	public static function apply_defaults(): void {
		$applied = (int) get_option( self::DEFAULTS_OPTION, 0 );
		if ( $applied >= self::DEFAULTS_VERSION ) {
			return;
		}
		// Same option as EMCP_Tools_Admin::OPTION_DISABLED_TOOLS; that class is
		// only loaded in wp-admin.
		$option   = 'emcp_tools_disabled_tools';
		$disabled = (array) get_option( $option, array() );
		if ( $applied < 2 ) {
			$disabled = array_values( array_diff( $disabled, self::SEO_PRESET_ON ) );
			if ( ! in_array( 'emcp-tools/delete-redirect', $disabled, true ) ) {
				$disabled[] = 'emcp-tools/delete-redirect';
			}
		}
		if ( $applied < 3 ) {
			$disabled = array_values( array_unique( array_merge( $disabled, self::PRESET_OFF_V3 ) ) );
		}
		if ( $applied < 4 ) {
			$disabled = array_values( array_unique( array_merge( $disabled, self::PRESET_OFF_V4 ) ) );
		}
		update_option( $option, array_values( $disabled ) );
		update_option( self::DEFAULTS_OPTION, self::DEFAULTS_VERSION, true );
	}

	/**
	 * Apply pending build defaults on any request (init), not only in wp-admin,
	 * so an update takes effect even when the next request is an MCP call.
	 * Waits until the base defaults ran once (first install happens in
	 * wp-admin), so the base first-install step cannot undo the preset.
	 */
	public static function apply_defaults_early(): void {
		EMCP_Tools_Schema::maybe_migrate();
		if ( (int) get_option( self::DEFAULTS_OPTION, 0 ) >= self::DEFAULTS_VERSION ) {
			return;
		}
		if ( (int) get_option( 'emcp_tools_defaults_applied', 0 ) < 1 ) {
			return;
		}
		self::apply_defaults();
	}
}
