<?php
/**
 * White-label (Premium and Custom plans): the agency's own name, logo and
 * admin menu label in place of TST MCP, optionally hiding every TST MCP /
 * Tricky Soft Tech reference.
 *
 * Text is rebranded through the plugin's own text domain (emcp-tools): the
 * PHP gettext filters for server-rendered strings and the wp.i18n
 * "i18n.gettext_emcp-tools" filters for the React screens, so no screen needs
 * its own change. Logos and links go through logo_url() / help_url().
 *
 * Settings are kept when the plan drops below Premium; they apply again
 * after an upgrade.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_White_Label {

	const OPTION     = 'emcp_tools_white_label';
	const PAGE       = 'tst-mcp-white-label';
	const ACTION     = 'tst_mcp_white_label';
	const CAPABILITY = 'manage_options';

	/** Upstream brand strings, longest first (strtr() prefers the longest match anyway). */
	const BRAND           = 'TST MCP';
	const BRAND_FULL      = 'MCP by Tricky Soft Tech';
	const COMPANY         = 'Tricky Soft Tech';
	const PRODUCT_HOST    = 'mcp.trickysofttech.com';
	const COMPANY_HOST    = 'trickysofttech.com';

	/** @var array<string,string>|null Per-request replacement map. */
	private static $map = null;

	/** @var array|null Per-request settings. */
	private static $settings = null;

	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 31 );
			add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
			add_filter( 'emcp_tools_admin_nav', array( __CLASS__, 'nav_entry' ) );
		}
		if ( ! self::active() ) {
			return;
		}
		$domain = 'emcp-tools';
		add_filter( 'gettext_' . $domain, array( __CLASS__, 'filter_gettext' ), 20 );
		add_filter( 'gettext_with_context_' . $domain, array( __CLASS__, 'filter_gettext' ), 20 );
		add_filter( 'ngettext_' . $domain, array( __CLASS__, 'filter_gettext' ), 20 );
		add_filter( 'ngettext_with_context_' . $domain, array( __CLASS__, 'filter_gettext' ), 20 );
		add_filter( 'all_plugins', array( __CLASS__, 'filter_plugins' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'script_translations' ), 1 );
	}

	/** Defaults and stored values. */
	public static function settings(): array {
		if ( null !== self::$settings ) {
			return self::$settings;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return self::$settings = array(
			'enabled'       => ! empty( $stored['enabled'] ),
			'name'          => (string) ( $stored['name'] ?? '' ),
			'menu_label'    => (string) ( $stored['menu_label'] ?? '' ),
			'logo'          => (string) ( $stored['logo'] ?? '' ),
			'company'       => (string) ( $stored['company'] ?? '' ),
			'support_url'   => (string) ( $stored['support_url'] ?? '' ),
			'hide_branding' => ! empty( $stored['hide_branding'] ),
		);
	}

	/**
	 * The plan that decides white-label: the verified plan, also while the
	 * license is paused (the signature still has to check out), so a white-labelled
	 * site does not show TST MCP on its paused License screen.
	 */
	public static function plan_allows(): bool {
		if ( ! class_exists( 'EMCP_Tools_License' ) || ! class_exists( 'EMCP_Tools_Plan_Gate' ) ) {
			return false;
		}
		if ( EMCP_Tools_License::is_active() ) {
			return EMCP_Tools_Plan_Gate::allows_feature( 'white_label' );
		}
		$plan = strtolower( (string) ( EMCP_Tools_License::state()['license']['plan'] ?? '' ) );
		return in_array( $plan, array( 'premium', 'custom' ), true );
	}

	/** White-label is on: switched on, has a name, and the plan includes it. */
	public static function active(): bool {
		$s = self::settings();
		return $s['enabled'] && '' !== trim( $s['name'] ) && self::plan_allows();
	}

	/** Display name (TST MCP when white-label is off). */
	public static function name(): string {
		return self::active() ? self::settings()['name'] : self::BRAND;
	}

	/** Admin menu label. */
	public static function menu_label(): string {
		if ( ! self::active() ) {
			return __( 'TST MCP', 'emcp-tools' );
		}
		$label = trim( self::settings()['menu_label'] );
		return '' !== $label ? $label : self::settings()['name'];
	}

	/** Whether TST MCP / Tricky Soft Tech references are hidden. */
	public static function hide_branding(): bool {
		return self::active() && self::settings()['hide_branding'];
	}

	/**
	 * Logo URL. Size 'sm' (32 px frame / page logo) or 'xs' (admin menu).
	 * '' when branding is hidden and no logo is set: callers show no image.
	 */
	public static function logo_url( string $size = 'sm' ): string {
		$default = EMCP_TOOLS_URL . 'assets/img/' . ( 'xs' === $size ? 'icon-xs.png' : 'icon-sm.png' );
		if ( ! self::active() ) {
			return $default;
		}
		$logo = self::settings()['logo'];
		if ( '' !== $logo ) {
			return $logo;
		}
		return self::hide_branding() ? '' : $default;
	}

	/** Admin menu icon: the logo, or a neutral dashicon when there is none. */
	public static function menu_icon(): string {
		$logo = self::logo_url( 'xs' );
		return '' !== $logo ? $logo : 'dashicons-admin-generic';
	}

	/** "Get help" link: the agency's support URL, '' to leave it out. */
	public static function help_url(): string {
		if ( ! self::hide_branding() ) {
			return 'https://' . self::PRODUCT_HOST;
		}
		return self::settings()['support_url'];
	}

	/**
	 * A vendor link (docs, upgrade, help): the agency's support URL while
	 * branding is hidden (the site's home page when none is set), else $url.
	 */
	public static function vendor_url( string $url ): string {
		if ( ! self::hide_branding() ) {
			return $url;
		}
		$support = self::settings()['support_url'];
		return '' !== $support ? $support : home_url( '/' );
	}

	/** Replacement map for the active settings. */
	private static function map(): array {
		if ( null !== self::$map ) {
			return self::$map;
		}
		$s   = self::settings();
		$map = array( self::BRAND => $s['name'] );
		if ( $s['hide_branding'] ) {
			$company = '' !== trim( $s['company'] ) ? $s['company'] : $s['name'];
			$support = $s['support_url'];
			$host    = '' !== $support ? (string) wp_parse_url( $support, PHP_URL_HOST ) : '';
			/* translators: stands in for the vendor's website in white-labelled messages. */
			$fallback = __( 'your site provider', 'emcp-tools' );
			$map     += array(
				self::BRAND . ' (' . self::BRAND_FULL . ')' => $s['name'],
				self::BRAND_FULL                      => $s['name'],
				'https://' . self::PRODUCT_HOST       => '' !== $support ? $support : $fallback,
				'https://' . self::COMPANY_HOST       => '' !== $support ? $support : $fallback,
				self::PRODUCT_HOST                    => '' !== $host ? $host : $fallback,
				self::COMPANY_HOST                    => '' !== $host ? $host : $fallback,
				self::COMPANY                         => $company,
			);
		}
		return self::$map = $map;
	}

	/** Rebrands a string (no-op while white-label is off). */
	public static function rebrand( string $text ): string {
		if ( '' === $text || ! self::active() ) {
			return $text;
		}
		return strtr( $text, self::map() );
	}

	/**
	 * gettext filters for the emcp-tools domain.
	 *
	 * @param mixed $translation Translated text.
	 * @return mixed
	 */
	public static function filter_gettext( $translation ) {
		return is_string( $translation ) && ( false !== strpos( $translation, 'TST' ) || false !== strpos( $translation, 'ricky' ) || false !== strpos( $translation, 'trickysoft' ) )
			? strtr( $translation, self::map() )
			: $translation;
	}

	/**
	 * The same replacements for the React screens (wp.i18n filters).
	 */
	public static function script_translations(): void {
		// Longest first, like strtr(). The vendor strings are base64 so the page
		// source of a white-labelled site does not spell them out.
		$map = self::map();
		uksort(
			$map,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		$pairs = array();
		foreach ( $map as $from => $to ) {
			$pairs[] = array( base64_encode( $from ), $to ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$script = '(function(h,p){if(!h||!h.addFilter){return;}'
			. 'p=p.map(function(x){return[decodeURIComponent(escape(atob(x[0]))),x[1]];});'
			. 'var f=function(t){if(typeof t!=="string"){return t;}for(var i=0;i<p.length;i++){t=t.split(p[i][0]).join(p[i][1]);}return t;};'
			. '["i18n.gettext_emcp-tools","i18n.gettext_with_context_emcp-tools","i18n.ngettext_emcp-tools","i18n.ngettext_with_context_emcp-tools"].forEach(function(n){h.addFilter(n,"wl/brand",f);});'
			. '})(window.wp&&window.wp.hooks,' . wp_json_encode( $pairs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ');';
		wp_add_inline_script( 'wp-i18n', $script, 'after' );
	}

	/**
	 * Plugins screen: the plugin's name (and, with branding hidden, author and links).
	 *
	 * @param mixed $plugins All plugins.
	 * @return mixed
	 */
	public static function filter_plugins( $plugins ) {
		$file = plugin_basename( EMCP_TOOLS_DIR . 'emcp-tools.php' );
		if ( ! is_array( $plugins ) || ! isset( $plugins[ $file ] ) || ! is_array( $plugins[ $file ] ) ) {
			return $plugins;
		}
		$p          = $plugins[ $file ];
		$p['Name']  = self::name();
		$p['Title'] = self::name();
		if ( self::hide_branding() ) {
			$s                 = self::settings();
			$company           = '' !== trim( $s['company'] ) ? $s['company'] : $s['name'];
			$p['Description']  = self::rebrand( (string) ( $p['Description'] ?? '' ) );
			$p['Author']       = $company;
			$p['AuthorName']   = $company;
			$p['AuthorURI']    = $s['support_url'];
			$p['PluginURI']    = $s['support_url'];
		}
		$plugins[ $file ] = $p;
		return $plugins;
	}

	/* ---------------------------------------------------------------------
	 * Settings screen.
	 * ------------------------------------------------------------------- */

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	private static function can_manage(): bool {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}
		return ! class_exists( 'EMCP_Tools_Management_Access' ) || EMCP_Tools_Management_Access::can_manage();
	}

	public static function menu(): void {
		if ( ! class_exists( 'EMCP_Tools_Admin' ) || ! EMCP_Tools_License::is_active() || ! self::can_manage() ) {
			return;
		}
		// With branding hidden the screen leaves the menus (still reachable by its URL), so clients do not find it.
		$parent = self::hide_branding() ? '' : EMCP_Tools_Admin::PAGE_SLUG;
		$hook   = add_submenu_page( $parent, __( 'White label', 'emcp-tools' ), __( 'White label', 'emcp-tools' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'render' ) );
		if ( $hook ) {
			add_action(
				'load-' . $hook,
				static function () {
					add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
				}
			);
		}
	}

	public static function assets(): void {
		wp_enqueue_style( 'tst-mcp-license', EMCP_TOOLS_URL . 'assets/css/license.css', array(), EMCP_TOOLS_VERSION );
		wp_enqueue_media();
	}

	/**
	 * Adds "White label" to the frame sidebar.
	 *
	 * @param mixed $entries Sidebar entries.
	 */
	public static function nav_entry( $entries ): array {
		$entries = (array) $entries;
		if ( ! self::can_manage() || self::hide_branding() ) {
			return $entries;
		}
		$entries[] = array(
			'id'    => 'white-label',
			'label' => __( 'White label', 'emcp-tools' ),
			'group' => 'setup',
			'icon'  => 'tag',
			'url'   => self::url(),
			'count' => null,
		);
		return $entries;
	}

	/** Cleans submitted settings. */
	public static function sanitize( array $in ): array {
		$url = static function ( $value ): string {
			$value = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
			return (string) $value;
		};
		$text = static function ( $value, int $max ): string {
			$value = sanitize_text_field( (string) $value );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
		};
		return array(
			'enabled'       => ! empty( $in['enabled'] ),
			'name'          => $text( $in['name'] ?? '', 60 ),
			'menu_label'    => $text( $in['menu_label'] ?? '', 40 ),
			'logo'          => $url( $in['logo'] ?? '' ),
			'company'       => $text( $in['company'] ?? '', 80 ),
			'support_url'   => $url( $in['support_url'] ?? '' ),
			'hide_branding' => ! empty( $in['hide_branding'] ),
		);
	}

	public static function handle(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'emcp-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		if ( ! EMCP_Tools_Plan_Gate::allows_feature( 'white_label' ) ) {
			self::notice( 'error', EMCP_Tools_Plan_Gate::upgrade_message( 'premium' ) );
		} elseif ( isset( $_POST['reset'] ) ) {
			delete_option( self::OPTION );
			self::notice( 'success', __( 'White label settings removed. The plugin shows its own branding again.', 'emcp-tools' ) );
		} else {
			$raw   = isset( $_POST['wl'] ) && is_array( $_POST['wl'] ) ? wp_unslash( $_POST['wl'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize() cleans every field.
			$clean = self::sanitize( $raw );
			if ( $clean['enabled'] && '' === trim( $clean['name'] ) ) {
				self::notice( 'error', __( 'Enter a display name to turn white label on.', 'emcp-tools' ) );
				$clean['enabled'] = false;
			} else {
				self::notice( 'success', __( 'White label settings saved.', 'emcp-tools' ) );
			}
			update_option( self::OPTION, $clean, false );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function notice( string $type, string $message ): void {
		set_transient( 'tst_mcp_wl_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	public static function render(): void {
		if ( ! self::can_manage() ) {
			return;
		}
		$s       = self::settings();
		$allowed = EMCP_Tools_Plan_Gate::allows_feature( 'white_label' );
		$notice  = get_transient( 'tst_mcp_wl_notice_' . get_current_user_id() );
		delete_transient( 'tst_mcp_wl_notice_' . get_current_user_id() );
		$logo    = self::logo_url( 'sm' );
		?>
		<div class="wrap tst-license">
			<div class="tst-license__head">
				<?php if ( '' !== $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48">
				<?php endif; ?>
				<div>
					<h1><?php esc_html_e( 'White label', 'emcp-tools' ); ?></h1>
					<p><?php /* translators: %s: TST MCP */ echo esc_html( sprintf( __( 'Show your own name and logo to your clients instead of %s.', 'emcp-tools' ), self::BRAND ) ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end">

			<?php if ( is_array( $notice ) && 2 === count( $notice ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $notice[0] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( (string) $notice[1] ); ?></p></div>
			<?php endif; ?>

			<div class="tst-license__card">
				<?php if ( ! $allowed ) : ?>
					<div class="tst-license__status tst-license__status--locked">
						<strong><?php esc_html_e( 'Not in your plan', 'emcp-tools' ); ?></strong>
						<?php echo esc_html( EMCP_Tools_Plan_Gate::upgrade_message( 'premium' ) ); ?>
						<?php if ( $s['enabled'] ) : ?>
							<?php esc_html_e( 'Your saved settings are kept and apply again after an upgrade.', 'emcp-tools' ); ?>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<div class="tst-license__status tst-license__status--<?php echo self::active() ? 'active' : 'none'; ?>">
						<strong><?php echo self::active() ? esc_html__( 'On', 'emcp-tools' ) : esc_html__( 'Off', 'emcp-tools' ); ?></strong>
						<?php
						echo self::active()
							/* translators: %s: white-label display name */
							? esc_html( sprintf( __( 'This site shows "%s" in place of the plugin\'s own name.', 'emcp-tools' ), $s['name'] ) )
							: esc_html__( 'Fill in your brand below and switch white label on.', 'emcp-tools' );
						?>
					</div>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tst-wl">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<fieldset <?php disabled( ! $allowed ); ?>>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'White label', 'emcp-tools' ); ?></th>
								<td><label><input type="checkbox" name="wl[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Use my brand on this site', 'emcp-tools' ); ?></label></td>
							</tr>
							<tr>
								<th scope="row"><label for="tst-wl-name"><?php esc_html_e( 'Display name', 'emcp-tools' ); ?></label></th>
								<td><input type="text" id="tst-wl-name" name="wl[name]" value="<?php echo esc_attr( $s['name'] ); ?>" class="regular-text" maxlength="60" placeholder="<?php esc_attr_e( 'Acme AI', 'emcp-tools' ); ?>">
									<p class="description"><?php /* translators: %s: TST MCP */ echo esc_html( sprintf( __( 'Replaces "%s" everywhere in the plugin: admin screens, notices, the admin bar, the Plugins screen and the MCP server name AI clients see.', 'emcp-tools' ), self::BRAND ) ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><label for="tst-wl-menu"><?php esc_html_e( 'Admin menu label', 'emcp-tools' ); ?></label></th>
								<td><input type="text" id="tst-wl-menu" name="wl[menu_label]" value="<?php echo esc_attr( $s['menu_label'] ); ?>" class="regular-text" maxlength="40">
									<p class="description"><?php esc_html_e( 'The entry in the WordPress admin menu. Leave empty to use the display name.', 'emcp-tools' ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><label for="tst-wl-logo"><?php esc_html_e( 'Logo', 'emcp-tools' ); ?></label></th>
								<td><input type="url" id="tst-wl-logo" name="wl[logo]" value="<?php echo esc_attr( $s['logo'] ); ?>" class="regular-text" placeholder="https://">
									<button type="button" class="button" id="tst-wl-logo-pick"><?php esc_html_e( 'Choose from Media Library', 'emcp-tools' ); ?></button>
									<p class="description"><?php esc_html_e( 'A square image (PNG or SVG, at least 64 × 64 px). Shown in the admin menu, the plugin\'s sidebar and its screens.', 'emcp-tools' ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><?php /* translators: %s: TST MCP */ echo esc_html( sprintf( __( '%s branding', 'emcp-tools' ), self::BRAND ) ); ?></th>
								<td><label><input type="checkbox" name="wl[hide_branding]" value="1" <?php checked( $s['hide_branding'] ); ?>> <?php /* translators: 1: TST MCP, 2: Tricky Soft Tech */ echo esc_html( sprintf( __( 'Hide all %1$s and %2$s references', 'emcp-tools' ), self::BRAND, self::COMPANY ) ); ?></label>
									<p class="description"><?php esc_html_e( 'Also replaces the author and links on the Plugins screen, the "Get help" link and the vendor name in license messages, and takes this White label screen out of the menus (bookmark its address to come back).', 'emcp-tools' ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><label for="tst-wl-company"><?php esc_html_e( 'Company name', 'emcp-tools' ); ?></label></th>
								<td><input type="text" id="tst-wl-company" name="wl[company]" value="<?php echo esc_attr( $s['company'] ); ?>" class="regular-text" maxlength="80">
									<p class="description"><?php esc_html_e( 'Shown as the plugin author and in "contact" messages while branding is hidden. Leave empty to use the display name.', 'emcp-tools' ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><label for="tst-wl-support"><?php esc_html_e( 'Support URL', 'emcp-tools' ); ?></label></th>
								<td><input type="url" id="tst-wl-support" name="wl[support_url]" value="<?php echo esc_attr( $s['support_url'] ); ?>" class="regular-text" placeholder="https://">
									<p class="description"><?php esc_html_e( 'Where "Get help" and upgrade messages point while branding is hidden. Leave empty to leave the help link out.', 'emcp-tools' ); ?></p></td>
							</tr>
						</table>
					</fieldset>
					<?php if ( $allowed ) : ?>
						<p class="tst-license__actions">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'emcp-tools' ); ?></button>
							<button type="submit" name="reset" value="1" class="button-link tst-license__danger" onclick="return confirm('<?php echo esc_js( __( 'Remove all white label settings?', 'emcp-tools' ) ); ?>');"><?php esc_html_e( 'Reset', 'emcp-tools' ); ?></button>
						</p>
					<?php endif; ?>
				</form>
			</div>
			<?php if ( $allowed ) : ?>
				<p class="tst-license__foot"><?php esc_html_e( 'The License screen stays available to administrators; with branding hidden it shows your name too.', 'emcp-tools' ); ?></p>
			<?php endif; ?>
		</div>
		<script>
		( function () {
			var pick = document.getElementById( 'tst-wl-logo-pick' );
			if ( ! pick ) { return; }
			var frame;
			// wp.media loads in the footer, after this script: look it up on click.
			pick.addEventListener( 'click', function () {
				if ( ! window.wp || ! wp.media ) { return; }
				if ( ! frame ) {
					frame = wp.media( { title: pick.textContent, library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON();
						document.getElementById( 'tst-wl-logo' ).value = a.url;
					} );
				}
				frame.open();
			} );
		} )();
		</script>
		<?php
	}
}
