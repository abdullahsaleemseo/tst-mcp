<?php
/**
 * TST MCP > License screen.
 *
 * Works in both states: while licensed it is one more page of the TST MCP
 * menu; while locked it is the only page the plugin shows.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_License_Admin {

	const PAGE       = 'tst-mcp-license';
	const ACTION     = 'tst_mcp_license';
	const CAPABILITY = 'manage_options';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'redirect_locked_pages' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'emcp_tools_admin_nav', array( __CLASS__, 'nav_entry' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EMCP_TOOLS_DIR . 'emcp-tools.php' ), array( __CLASS__, 'action_link' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public static function menu(): void {
		if ( EMCP_Tools_License::is_active() && class_exists( 'EMCP_Tools_Admin' ) ) {
			// Licensed: a page of the TST MCP menu (the frame sidebar links it via nav_entry()).
			add_submenu_page( EMCP_Tools_Admin::PAGE_SLUG, __( 'License', 'emcp-tools' ), __( 'License', 'emcp-tools' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'render' ) );
			return;
		}
		// Locked: the plugin's only page.
		$wl = class_exists( 'EMCP_Tools_White_Label' );
		add_menu_page( __( 'TST MCP', 'emcp-tools' ), $wl ? EMCP_Tools_White_Label::menu_label() : __( 'TST MCP', 'emcp-tools' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'render' ), $wl ? EMCP_Tools_White_Label::menu_icon() : EMCP_TOOLS_URL . 'assets/img/icon-xs.png', 58 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'locked_menu_icon_style' ) );
	}

	/** Sizes the locked menu's PNG icon like a dashicon on every admin screen (as EMCP_Tools_Admin does for the full menu). */
	public static function locked_menu_icon_style(): void {
		wp_register_style( 'tst-mcp-license-menu', false, array(), EMCP_TOOLS_VERSION );
		wp_enqueue_style( 'tst-mcp-license-menu' );
		wp_add_inline_style( 'tst-mcp-license-menu', '#toplevel_page_' . self::PAGE . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;object-fit:contain;opacity:.95}' );
	}

	/** Adds "License" to the TST MCP frame sidebar. */
	public static function nav_entry( $entries ): array {
		$entries   = (array) $entries;
		$entries[] = array(
			'id'    => 'license',
			'label' => __( 'License', 'emcp-tools' ),
			'group' => 'setup',
			'icon'  => 'lock',
			'url'   => self::url(),
			'count' => null,
		);
		return $entries;
	}

	/** Server messages (not gettext) with the white-label name applied. */
	private static function brand( string $text ): string {
		return class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::rebrand( $text ) : $text;
	}

	/** What a plan includes, in one sentence. */
	public static function plan_summary( string $plan ): string {
		$summaries = array(
			'basic'    => __( 'SEO (Yoast, Rank Math), Schema, Elementor and Gutenberg page building, content, media, History and undo. Upgrade to Standard for all plugin and theme integrations and SEO audits.', 'emcp-tools' ),
			'standard' => __( 'Everything in Basic, plus all plugin and theme integrations (ACF, WooCommerce, Kadence, Astra and more), SEO and accessibility audits, backups, plugins, themes and users. Upgrade to Premium for advanced tools and white label.', 'emcp-tools' ),
			'premium'  => __( 'Everything in Standard, plus advanced tools (filesystem, database / SQL, WP-CLI, custom code) and white label.', 'emcp-tools' ),
			'custom'   => __( 'Every tool and feature.', 'emcp-tools' ),
		);
		return $summaries[ $plan ] ?? $summaries['basic'];
	}

	public static function action_link( $links ): array {
		$links = (array) $links;
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'License', 'emcp-tools' ) . '</a>' );
		return $links;
	}

	public static function admin_init(): void {
		if ( ! current_user_can( self::CAPABILITY ) || wp_doing_ajax() ) {
			return;
		}
		// WP-Cron fallback: check once a day from the admin.
		EMCP_Tools_License::maybe_check( DAY_IN_SECONDS );
	}

	/**
	 * While locked, old TST MCP links (their pages are not registered) land on the
	 * License screen instead of WordPress's "not allowed" page. Runs from
	 * wp-admin/menu.php, which denies access before admin_init fires.
	 */
	public static function redirect_locked_pages(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $page && 0 === strpos( $page, 'emcp-tools' ) && ! EMCP_Tools_License::is_active() ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function notices(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, self::PAGE ) ) {
			return; // The License screen shows its own status.
		}
		$s = EMCP_Tools_License::state();
		if ( 'active' !== $s['status'] ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'TST MCP is paused.', 'emcp-tools' ),
				esc_html( self::brand( $s['reason'] ) ),
				esc_url( self::url() ),
				esc_html__( 'Open License', 'emcp-tools' )
			);
		} elseif ( $s['in_grace'] ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'TST MCP cannot reach its license server.', 'emcp-tools' ),
				/* translators: %s: date and time. */
				esc_html( sprintf( __( 'It keeps working until %s; after that it pauses until a check succeeds.', 'emcp-tools' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $s['grace_until'] ) ) ),
				esc_url( self::url() ),
				esc_html__( 'Open License', 'emcp-tools' )
			);
		}
	}

	/** admin-post.php handler for Activate / Deactivate / Check now / Remove key. */
	public static function handle(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the TST MCP license.', 'emcp-tools' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$do = isset( $_POST['do'] ) && is_string( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		switch ( $do ) {
			case 'activate':
				$key    = isset( $_POST['license_key'] ) && is_string( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
				$result = EMCP_Tools_License::activate( $key );
				break;
			case 'deactivate':
				$result = EMCP_Tools_License::deactivate( false );
				break;
			case 'remove':
				$result = EMCP_Tools_License::deactivate( true );
				break;
			case 'check':
				$result = EMCP_Tools_License::validate();
				// A manual check should also look for a plugin update right away,
				// instead of waiting for the daily cron to clear the cached answer.
				if ( class_exists( 'EMCP_Tools_Updater' ) ) {
					EMCP_Tools_Updater::flush();
				} else {
					delete_site_transient( 'emcp_tools_update_check' );
				}
				break;
			default:
				$result = array( false, __( 'Unknown action.', 'emcp-tools' ) );
		}
		set_transient( 'tst_mcp_license_notice_' . get_current_user_id(), array( 'ok' => $result[0], 'message' => $result[1], 'do' => $do ), 60 );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$notice = get_transient( 'tst_mcp_license_notice_' . get_current_user_id() );
		delete_transient( 'tst_mcp_license_notice_' . get_current_user_id() );
		$s       = EMCP_Tools_License::state();
		$l       = $s['license'];
		$active  = 'active' === $s['status'];
		$has_key = '' !== $s['key'];
		$fmt     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$plans   = array( 'basic' => 'Basic', 'standard' => 'Standard', 'premium' => 'Premium', 'custom' => 'Custom' );
		wp_enqueue_style( 'tst-mcp-license', EMCP_TOOLS_URL . 'assets/css/license.css', array(), EMCP_TOOLS_VERSION );
		?>
		<div class="wrap tst-license">
			<div class="tst-license__head">
				<?php $logo = class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::logo_url( 'sm' ) : EMCP_TOOLS_URL . 'assets/img/icon-sm.png'; ?>
				<?php if ( '' !== $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48">
				<?php endif; ?>
				<div>
					<h1><?php esc_html_e( 'TST MCP License', 'emcp-tools' ); ?></h1>
					<?php if ( ! class_exists( 'EMCP_Tools_White_Label' ) || ! EMCP_Tools_White_Label::hide_branding() ) : ?>
						<p><?php esc_html_e( 'MCP by Tricky Soft Tech', 'emcp-tools' ); ?> · <a href="https://mcp.trickysofttech.com" target="_blank" rel="noopener">mcp.trickysofttech.com</a></p>
					<?php endif; ?>
				</div>
				<?php if ( $active && class_exists( 'EMCP_Tools_Admin' ) ) : ?>
					<a class="button tst-license__back" href="<?php echo esc_url( admin_url( 'admin.php?page=' . EMCP_Tools_Admin::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Back to TST MCP', 'emcp-tools' ); ?></a>
				<?php endif; ?>
			</div>
			<hr class="wp-header-end">

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice <?php echo $notice['ok'] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( self::brand( (string) $notice['message'] ) ); ?></p></div>
			<?php endif; ?>

			<div class="tst-license__card">
				<div class="tst-license__status tst-license__status--<?php echo esc_attr( $active ? ( $s['in_grace'] ? 'grace' : 'active' ) : ( $has_key ? 'locked' : 'none' ) ); ?>">
					<?php if ( $active && ! $s['in_grace'] ) : ?>
						<strong><?php esc_html_e( 'Active', 'emcp-tools' ); ?></strong> <?php esc_html_e( 'All TST MCP tools and features are on.', 'emcp-tools' ); ?>
					<?php elseif ( $active ) : ?>
						<strong><?php esc_html_e( 'Active (offline grace)', 'emcp-tools' ); ?></strong>
						<?php
						/* translators: %s: date and time. */
						echo esc_html( sprintf( __( 'The license server could not be reached recently. TST MCP keeps working until %s.', 'emcp-tools' ), wp_date( $fmt, $s['grace_until'] ) ) );
						?>
					<?php elseif ( $has_key ) : ?>
						<strong><?php esc_html_e( 'Paused', 'emcp-tools' ); ?></strong> <?php echo esc_html( self::brand( $s['reason'] ) ); ?> <?php esc_html_e( 'MCP tools and features are off until the license is active.', 'emcp-tools' ); ?>
					<?php else : ?>
						<strong><?php esc_html_e( 'Not activated', 'emcp-tools' ); ?></strong> <?php echo esc_html( self::brand( $s['reason'] ) ); ?>
					<?php endif; ?>
				</div>

				<?php if ( $has_key ) : ?>
					<table class="tst-license__details">
						<tr><th><?php esc_html_e( 'License key', 'emcp-tools' ); ?></th><td><code><?php echo esc_html( $s['masked_key'] ); ?></code></td></tr>
						<tr><th><?php esc_html_e( 'This site', 'emcp-tools' ); ?></th><td><code><?php echo esc_html( EMCP_Tools_License::site_domain() ); ?></code></td></tr>
						<?php if ( $l ) : ?>
							<tr><th><?php esc_html_e( 'Plan', 'emcp-tools' ); ?></th><td><?php echo esc_html( $plans[ $l['plan'] ?? '' ] ?? ucfirst( (string) ( $l['plan'] ?? '' ) ) ); ?></td></tr>
							<?php if ( $active && class_exists( 'EMCP_Tools_Plan_Gate' ) ) : ?>
								<tr><th><?php esc_html_e( 'Included', 'emcp-tools' ); ?></th><td><?php echo esc_html( self::plan_summary( EMCP_Tools_Plan_Gate::plan() ) ); ?></td></tr>
							<?php endif; ?>
							<tr><th><?php esc_html_e( 'Sites used', 'emcp-tools' ); ?></th><td><?php echo esc_html( (int) ( $l['sites_used'] ?? 0 ) . ' / ' . (int) ( $l['site_limit'] ?? 0 ) ); ?> <span class="description"><?php esc_html_e( '(staging, dev and local sites do not count)', 'emcp-tools' ); ?></span></td></tr>
							<tr><th><?php esc_html_e( 'Expires', 'emcp-tools' ); ?></th><td><?php echo esc_html( empty( $l['expiry_date'] ) ? __( 'Never (lifetime)', 'emcp-tools' ) : wp_date( get_option( 'date_format' ), strtotime( $l['expiry_date'] . ' 23:59:59 UTC' ) ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'License status', 'emcp-tools' ); ?></th><td><?php echo esc_html( ucfirst( (string) ( $l['status'] ?? '' ) ) ); ?></td></tr>
						<?php endif; ?>
						<tr><th><?php esc_html_e( 'Last verified check', 'emcp-tools' ); ?></th><td><?php echo $s['checked_at'] ? esc_html( wp_date( $fmt, $s['checked_at'] ) ) : '–'; ?></td></tr>
						<?php if ( '' !== $s['last_error'] ) : ?>
							<tr><th><?php esc_html_e( 'Last problem', 'emcp-tools' ); ?></th><td class="tst-license__error"><?php echo esc_html( self::brand( $s['last_error'] ) ); ?></td></tr>
						<?php endif; ?>
					</table>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tst-license__form">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<?php if ( ! $active ) : ?>
						<label for="tst-license-key"><?php esc_html_e( 'License key', 'emcp-tools' ); ?></label>
						<div class="tst-license__row">
							<input type="text" id="tst-license-key" name="license_key" class="regular-text code" placeholder="TST-XXXX-XXXX-XXXX" value="<?php echo esc_attr( $has_key ? $s['key'] : '' ); ?>" autocomplete="off" spellcheck="false" maxlength="40" required pattern="[Tt][Ss][Tt]-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}">
							<button type="submit" name="do" value="activate" class="button button-primary"><?php esc_html_e( 'Activate', 'emcp-tools' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'The key is in your purchase email. Activating uses one site slot of your plan.', 'emcp-tools' ); ?></p>
					<?php endif; ?>
				</form>

				<?php if ( $has_key ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tst-license__actions">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<?php wp_nonce_field( self::ACTION ); ?>
						<button type="submit" name="do" value="check" class="button"><?php esc_html_e( 'Check now', 'emcp-tools' ); ?></button>
						<button type="submit" name="do" value="deactivate" class="button tst-license__danger" onclick="return confirm('<?php echo esc_js( __( 'Deactivate the license on this site? Its slot is freed and TST MCP turns off here.', 'emcp-tools' ) ); ?>');"><?php esc_html_e( 'Deactivate', 'emcp-tools' ); ?></button>
						<?php if ( is_array( $notice ) && ! $notice['ok'] && 'deactivate' === $notice['do'] ) : ?>
							<button type="submit" name="do" value="remove" class="button-link tst-license__danger" onclick="return confirm('<?php echo esc_js( __( 'Remove the key from this site only? The server keeps the slot used until it frees it after 30 days without checks.', 'emcp-tools' ) ); ?>');"><?php esc_html_e( 'Remove the key from this site only', 'emcp-tools' ); ?></button>
						<?php endif; ?>
					</form>
				<?php endif; ?>

				<?php if ( $active && class_exists( 'EMCP_Tools_White_Label' ) && EMCP_Tools_White_Label::plan_allows() ) : ?>
					<p class="tst-license__wl-link">
						<a class="button" href="<?php echo esc_url( EMCP_Tools_White_Label::url() ); ?>"><?php esc_html_e( 'White-label settings', 'emcp-tools' ); ?></a>
						<span class="description"><?php esc_html_e( 'Change your brand name, logo, or turn white-label on or off. This link stays here even when branding is hidden.', 'emcp-tools' ); ?></span>
					</p>
				<?php endif; ?>
			</div>

			<p class="tst-license__foot description">
				<?php
				/* translators: %d: number of days. */
				echo esc_html( sprintf( __( 'TST MCP checks the license once a day. If the license server cannot be reached, the last verified check stays valid for %d days.', 'emcp-tools' ), EMCP_Tools_License::GRACE_DAYS ) );
				?>
			</p>
		</div>
		<?php
	}
}
