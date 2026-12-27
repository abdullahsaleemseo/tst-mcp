<?php
/**
 * Plan gating: which MCP tools and features the site's verified TST MCP plan includes.
 *
 * The plan comes only from the license server's signed answer
 * (EMCP_Tools_License::state()), never from an option a user can edit.
 *
 * Gating is a separate layer on top of the Tools screen toggles: it never
 * writes to emcp_tools_disabled_tools. A tool outside the plan is hidden and
 * refuses to run; the admin's own on/off choice for it is kept, so it comes
 * back exactly as it was after an upgrade.
 *
 * Enforced in three places so it cannot be bypassed:
 *  1. emcp_tools_ability_names: out-of-plan tools leave the active tool list
 *     (MCP tools/list, compact mode list-tools, AI chat, admin bar count).
 *  2. EMCP_Tools_Schema_Compat::register_ability(): every TST MCP ability's
 *     execute callback asks allows() first, whatever path calls it (MCP,
 *     compact mode call-tool, the Abilities REST API, PHP).
 *  3. rest_dispatch_request on the MCP route: a tools/call for an out-of-plan
 *     tool gets the upgrade message instead of "tool not found".
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Plan_Gate {

	/** Plan ranks. custom = everything. */
	const RANKS = array(
		'basic'    => 1,
		'standard' => 2,
		'premium'  => 3,
		'custom'   => 4,
	);

	/** Where customers upgrade. */
	const UPGRADE_URL = 'https://mcp.trickysofttech.com';

	/**
	 * Premium: advanced tools (filesystem, database/SQL, WP-CLI, server, custom code).
	 * Tool slugs without the emcp-tools/ prefix.
	 */
	const PREMIUM_TOOLS = array(
		// Filesystem.
		'read-file', 'list-directory', 'search-files', 'write-file', 'edit-file', 'delete-file',
		'list-quarantine', 'quarantine-file', 'restore-quarantined-file', 'list-fs-backups', 'purge-fs-backups',
		// Database / SQL.
		'list-tables', 'describe-table', 'query', 'insert-row', 'update-rows', 'delete-rows',
		// WP-CLI.
		'run-wp-cli', 'dispatch-wp-cli', 'get-wp-cli-job', 'list-wp-cli-jobs',
		// Server.
		'list-processes', 'kill-process', 'search-access-log',
		// Roles & capabilities (high privilege).
		'list-roles', 'create-role', 'update-role-caps', 'delete-role',
		// High-privilege user administration.
		'set-user-role', 'delete-user',
		// Raw options (beyond the curated get-settings allowlist).
		'get-option', 'update-option', 'delete-option',
		// Custom code (CSS / JS / code snippets).
		'add-custom-css', 'add-custom-js', 'add-code-snippet', 'list-code-snippets', 'update-code-snippet', 'delete-code-snippet',
		// Custom widgets and blocks (generated code) and their export / import.
		'list-control-types', 'validate-widget-spec', 'set-widget-status',
		'list-block-control-types', 'validate-block-spec', 'set-block-status',
		'export-sandbox-artifact', 'import-sandbox-artifact',
	);

	/** Premium by name pattern (families of code tools). */
	const PREMIUM_PATTERNS = array(
		'/php-snippet/',          // PHP snippets (Sandbox).
		'/theme-php-template/',   // Themer PHP templates.
		'/custom-(widget|block)/', // Custom widget / block builder.
		'/wp-cli/',
	);

	/** Standard: SEO audit and site-management tools beyond Basic. */
	const STANDARD_TOOLS = array(
		// SEO and accessibility audit.
		'audit-page-seo', 'extract-keywords-from-content', 'generate-meta-tags', 'generate-schema-markup',
		'list-page-schema', 'set-social-image', 'audit-page-a11y', 'fix-color-contrast', 'add-alt-text-from-context',
		// Performance and security audit.
		'analyze-performance', 'scan-security', 'harden-site', 'get-hardening-status',
		// Backup and migrate.
		'create-backup', 'get-backup-status', 'delete-backup', 'list-backups', 'migrate-site', 'sync-to-live',
		'list-syncable-changes', 'sync-content-item', 'discard-sync-change',
		// Content export as files and WXR import.
		'export-content', 'restore-content', 'list-content-exports', 'import-content',
		// Elementor Pro form submissions (collected visitor data).
		'list-form-submissions', 'get-form-submission', 'delete-form-submission',
		// Plugins and themes.
		'list-plugins', 'search-plugins', 'install-plugin', 'activate-plugin', 'deactivate-plugin', 'update-plugin', 'delete-plugin',
		'list-themes', 'search-themes', 'install-theme', 'switch-theme', 'update-theme', 'delete-theme',
		// Users.
		'list-users', 'get-user', 'create-user', 'update-user',
		// Comments / moderation.
		'list-comments', 'get-comment', 'create-comment', 'update-comment', 'delete-comment',
		// Post revisions.
		'list-revisions', 'get-revision', 'restore-revision',
		// Post meta (custom fields).
		'get-post-meta', 'set-post-meta', 'delete-post-meta',
		// Transients (cache).
		'get-transient', 'set-transient', 'delete-transient',
		// Scheduled events (WP-Cron).
		'list-cron-events', 'run-cron-event', 'schedule-cron-event', 'unschedule-cron-event',
		// Project memory.
		'recall', 'remember', 'save-session-summary',
	);

	/**
	 * Standard by name pattern: plugin, theme and block-pack integrations.
	 * Integration tools are named <integration>-read / <integration>-write.
	 */
	const STANDARD_PATTERNS = array(
		'/-(read|write)$/',
		'/acf/',
		'/^(spectra|kadence-blocks|generateblocks|blocksy)-/',
		'/^cloud-/',
	);

	/** Integration-shaped tools that are part of Basic: SEO (Yoast, Rank Math), Schema, menus. */
	const BASIC_EXCEPTIONS = array(
		'yoast-read', 'yoast-write', 'rankmath-read', 'rankmath-write',
		'schema-read', 'schema-write', 'menu-read', 'menu-write',
	);

	/** Never gated: compact mode's dispatcher (call-tool gates its target itself). */
	const ALWAYS = array( 'list-tools', 'get-tool-schema', 'call-tool' );

	/** Feature => minimum plan. */
	const FEATURES = array(
		'white_label' => 'premium',
	);

	/** @var array<string,string> Per-request cache of required plans. */
	private static $cache = array();

	public static function init(): void {
		// After filter_disabled_tools (10): the toggles stay the admin's own choice.
		add_filter( 'emcp_tools_ability_names', array( __CLASS__, 'filter_ability_names' ), 50 );
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'mcp_tools_call' ), 5, 4 );
	}

	/**
	 * The verified plan: basic | standard | premium | custom. Anything else
	 * (or nothing) counts as basic.
	 */
	public static function plan(): string {
		$plan = '';
		if ( class_exists( 'EMCP_Tools_License' ) && EMCP_Tools_License::is_active() ) {
			$state = EMCP_Tools_License::state();
			$plan  = strtolower( (string) ( $state['license']['plan'] ?? '' ) );
		}
		$plan = isset( self::RANKS[ $plan ] ) ? $plan : 'basic';
		/**
		 * Filters the plan used for gating. For tests; the license still has to be active.
		 *
		 * @param string $plan Verified plan.
		 */
		$filtered = (string) apply_filters( 'emcp_tools_plan_gate_plan', $plan );
		return isset( self::RANKS[ $filtered ] ) && self::RANKS[ $filtered ] <= self::RANKS[ $plan ] ? $filtered : $plan;
	}

	public static function plan_label( string $plan ): string {
		$labels = array(
			'basic'    => __( 'Basic', 'emcp-tools' ),
			'standard' => __( 'Standard', 'emcp-tools' ),
			'premium'  => __( 'Premium', 'emcp-tools' ),
			'custom'   => __( 'Custom', 'emcp-tools' ),
		);
		return $labels[ $plan ] ?? ucfirst( $plan );
	}

	/**
	 * The lowest plan that includes a tool.
	 *
	 * @param string $name Ability name (emcp-tools/<slug>) or bare slug.
	 */
	public static function required_plan( string $name ): string {
		if ( isset( self::$cache[ $name ] ) ) {
			return self::$cache[ $name ];
		}
		$slug = 0 === strpos( $name, 'emcp-tools/' ) ? substr( $name, 11 ) : $name;
		if ( false !== strpos( $slug, '/' ) ) {
			$required = 'basic'; // Not a TST MCP tool (core/..., other plugins).
		} elseif ( in_array( $slug, self::ALWAYS, true ) || in_array( $slug, self::BASIC_EXCEPTIONS, true ) ) {
			$required = 'basic';
		} elseif ( in_array( $slug, self::PREMIUM_TOOLS, true ) || self::matches( $slug, self::PREMIUM_PATTERNS ) ) {
			$required = 'premium';
		} elseif ( in_array( $slug, self::STANDARD_TOOLS, true ) || self::matches( $slug, self::STANDARD_PATTERNS ) ) {
			$required = 'standard';
		} else {
			// Elementor and Gutenberg page building, content, media, SEO,
			// Schema, History / undo, redirects, menus, settings, search.
			$required = 'basic';
		}
		/**
		 * Filters the plan a tool needs. Can only raise it, never lower it.
		 *
		 * @param string $required basic | standard | premium | custom.
		 * @param string $slug     Tool slug.
		 */
		$filtered = (string) apply_filters( 'emcp_tools_plan_gate_required_plan', $required, $slug );
		if ( isset( self::RANKS[ $filtered ] ) && self::RANKS[ $filtered ] > self::RANKS[ $required ] ) {
			$required = $filtered;
		}
		return self::$cache[ $name ] = $required;
	}

	private static function matches( string $slug, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether the site's plan includes a tool. */
	public static function allows( string $name ): bool {
		return self::RANKS[ self::plan() ] >= self::RANKS[ self::required_plan( $name ) ];
	}

	/** Whether the site's plan includes a feature (white_label). */
	public static function allows_feature( string $feature ): bool {
		$required = self::FEATURES[ $feature ] ?? 'custom';
		return self::RANKS[ self::plan() ] >= self::RANKS[ $required ];
	}

	/** The upgrade message for a tool, or '' when the plan includes it. */
	public static function message( string $name ): string {
		if ( self::allows( $name ) ) {
			return '';
		}
		return self::upgrade_message( self::required_plan( $name ), $name );
	}

	/**
	 * "Not in your plan, upgrade" sentence.
	 *
	 * @param string $required Plan needed.
	 * @param string $what     Tool name, or '' for a feature.
	 */
	public static function upgrade_message( string $required, string $what = '' ): string {
		$what    = 0 === strpos( $what, 'emcp-tools/' ) ? substr( $what, 11 ) : $what;
		$message = sprintf(
			/* translators: 1: tool name, or "This feature", 2: current plan, 3: plan needed, 4: upgrade URL */
			__( '%1$s is not included in your TST MCP %2$s plan. It needs the %3$s plan or higher. Upgrade your plan at %4$s to use it.', 'emcp-tools' ),
			'' !== $what ? sprintf( /* translators: %s: tool name */ __( 'The "%s" tool', 'emcp-tools' ), $what ) : __( 'This feature', 'emcp-tools' ),
			self::plan_label( self::plan() ),
			self::plan_label( $required ),
			self::UPGRADE_URL
		);
		// White-label: the agency's name and support URL instead of the vendor's.
		return class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::rebrand( $message ) : $message;
	}

	/** WP_Error for a tool outside the plan, or null. */
	public static function error( string $name ): ?WP_Error {
		$message = self::message( $name );
		if ( '' === $message ) {
			return null;
		}
		return new WP_Error(
			'emcp_tools_plan_required',
			$message,
			array(
				'status'        => 403,
				'plan'          => self::plan(),
				'required_plan' => self::required_plan( $name ),
				'upgrade_url'   => class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::help_url() : self::UPGRADE_URL,
			)
		);
	}

	/**
	 * Wraps an ability's execute callback with the plan check (called from
	 * EMCP_Tools_Schema_Compat::register_ability for every TST MCP tool).
	 *
	 * @param callable $callback Execute callback.
	 * @param string   $name     Ability name.
	 */
	public static function wrap( callable $callback, string $name ): callable {
		if ( 'basic' === self::required_plan( $name ) ) {
			return $callback; // In every plan.
		}
		return static function ( ...$input ) use ( $callback, $name ) {
			$error = self::error( $name );
			return null !== $error ? $error : $callback( ...$input );
		};
	}

	/**
	 * Drops out-of-plan tools from the active tool list.
	 *
	 * @param mixed $names Ability names.
	 * @return mixed
	 */
	public static function filter_ability_names( $names ) {
		if ( ! is_array( $names ) ) {
			return $names;
		}
		return array_values(
			array_filter(
				$names,
				static function ( $name ) {
					return ! is_string( $name ) || self::allows( $name );
				}
			)
		);
	}

	/**
	 * MCP tools/call for an out-of-plan tool: answer with the upgrade message
	 * (as a tool error the AI can relay) instead of "tool not found". Runs
	 * after the route's permission check, so only authenticated callers get it.
	 *
	 * @param mixed           $result  Dispatch result so far.
	 * @param WP_REST_Request $request Request.
	 * @param string          $route   Matched route.
	 * @param array           $handler Route handler.
	 * @return mixed
	 */
	public static function mcp_tools_call( $result, $request, $route, $handler ) {
		unset( $handler );
		if ( null !== $result || ! $request instanceof WP_REST_Request || 0 !== strpos( (string) $route, '/mcp/tst-mcp-server' ) ) {
			return $result;
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || 'tools/call' !== ( $body['method'] ?? '' ) ) {
			return $result;
		}
		$tool = (string) ( $body['params']['name'] ?? '' );
		$name = self::ability_for_tool( $tool );
		if ( '' === $name ) {
			return $result;
		}
		$message = self::message( $name );
		if ( '' === $message ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $body['id'] ?? null,
				'result'  => array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $message,
						),
					),
					'isError' => true,
				),
			),
			200
		);
	}

	/**
	 * Ability name for an MCP tool name (the adapter turns emcp-tools/x into
	 * emcp-tools-x). '' when it is not a TST MCP tool.
	 */
	public static function ability_for_tool( string $tool ): string {
		if ( 0 === strpos( $tool, 'emcp-tools/' ) ) {
			return $tool;
		}
		if ( 0 === strpos( $tool, 'emcp-tools-' ) ) {
			return 'emcp-tools/' . substr( $tool, 11 );
		}
		return '';
	}

	/**
	 * A line for the MCP server instructions, so the AI can tell the user why a
	 * capability is missing. '' when the plan has every tool.
	 */
	public static function instructions(): string {
		$plan = self::plan();
		if ( self::RANKS[ $plan ] >= self::RANKS['premium'] ) {
			return '';
		}
		$missing = 'basic' === $plan
			? 'plugin and theme integrations (ACF, WooCommerce, Kadence, Astra and others), SEO and accessibility audits, backups, plugin/theme/user management, and advanced tools (files, database, WP-CLI, custom code)'
			: 'advanced tools (files, database / SQL, WP-CLI, custom code)';
		$text = sprintf(
			'License: this site is on the TST MCP %1$s plan, so %2$s are not available here. If the user asks for one of those, say it needs a plan upgrade (%3$s) instead of trying a workaround.',
			self::plan_label( $plan ),
			$missing,
			self::UPGRADE_URL
		);
		return class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::rebrand( $text ) : $text;
	}

	/**
	 * Plan info for admin screens: tool slug => required plan, for tools outside the plan.
	 *
	 * @param string[] $slugs Tool slugs.
	 * @return array<string,string>
	 */
	public static function locked( array $slugs ): array {
		$out = array();
		foreach ( $slugs as $slug ) {
			if ( is_string( $slug ) && ! self::allows( $slug ) ) {
				$out[ $slug ] = self::required_plan( $slug );
			}
		}
		return $out;
	}
}
