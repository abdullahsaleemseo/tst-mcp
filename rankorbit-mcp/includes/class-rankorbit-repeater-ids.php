<?php
/**
 * Rank Orbit MCP: give every Elementor repeater row the ids Elementor expects.
 *
 * Written for this fork. Elementor's own editor adds an `_id` to every
 * repeater row (form fields, icon list items, price list items, slides, tabs)
 * and Elementor Pro gives every form field a `custom_id`. Rows created through
 * MCP tools often had neither, so a form rendered its inputs as
 * name="form_fields[]" (Elementor maps submitted fields by custom_id, so
 * submissions break) and other repeaters lost per-row styling.
 *
 * Run on every Elementor save: it only fills ids that are missing or invalid
 * and never changes an existing valid id, so healthy pages are untouched.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repeater id repair.
 */
final class RankOrbit_MCP_Repeater_Ids {

	/**
	 * Repeater controls of common widgets, used when the widget type is not
	 * registered in this request (for example Elementor Pro widgets under
	 * WP-CLI). Registered controls are read first.
	 */
	const KNOWN = array(
		'form'                 => array( 'form_fields' ),
		'icon-list'            => array( 'icon_list' ),
		'social-icons'         => array( 'social_icon_list' ),
		'price-list'           => array( 'price_list' ),
		'price-table'          => array( 'features_list' ),
		'slides'               => array( 'slides' ),
		'testimonial-carousel' => array( 'slides' ),
		'reviews'              => array( 'slides' ),
		'media-carousel'       => array( 'slides' ),
		'accordion'            => array( 'tabs' ),
		'toggle'               => array( 'tabs' ),
		'tabs'                 => array( 'tabs' ),
		'share-buttons'        => array( 'share_buttons' ),
		'hotspot'              => array( 'hotspot' ),
	);

	/** @var array<string,string[]> Repeater control names per widget type (request cache). */
	private static $cache = array();

	/**
	 * Fix every widget in an element tree.
	 *
	 * @param array $elements Elementor elements.
	 * @return array
	 */
	public static function fix_tree( array $elements ): array {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( 'widget' === ( $element['elType'] ?? '' ) && ! empty( $element['widgetType'] ) && isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$element['settings'] = self::fix_settings( (string) $element['widgetType'], $element['settings'] );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::fix_tree( $element['elements'] );
			}
		}
		unset( $element );
		return $elements;
	}

	/**
	 * Fix one widget's settings.
	 *
	 * @param string $widget_type Widget type.
	 * @param array  $settings    Settings.
	 * @return array
	 */
	public static function fix_settings( string $widget_type, array $settings ): array {
		foreach ( self::repeaters( $widget_type ) as $control ) {
			if ( empty( $settings[ $control ] ) || ! is_array( $settings[ $control ] ) || ! array_is_list( $settings[ $control ] ) ) {
				continue;
			}
			$seen = array();
			foreach ( $settings[ $control ] as $i => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$id = isset( $row['_id'] ) ? (string) $row['_id'] : '';
				if ( '' === $id || isset( $seen[ $id ] ) ) {
					$id = self::new_id( $seen );
				}
				$seen[ $id ]                = true;
				$row['_id']                 = $id;
				$settings[ $control ][ $i ] = $row;
			}
			if ( 'form' === $widget_type && 'form_fields' === $control ) {
				$settings[ $control ] = self::fix_custom_ids( $settings[ $control ] );
			}
		}
		return $settings;
	}

	/**
	 * Give every form field a unique, valid custom_id (letters, digits, _).
	 * A missing one is derived from the label (or the field type for the
	 * usual name / email / message fields), else field_<_id>.
	 *
	 * @param array $fields form_fields rows.
	 * @return array
	 */
	public static function fix_custom_ids( array $fields ): array {
		$used = array();
		foreach ( $fields as $row ) {
			$cid = is_array( $row ) && isset( $row['custom_id'] ) ? (string) $row['custom_id'] : '';
			if ( '' !== $cid && preg_match( '/^\w+$/', $cid ) ) {
				$used[ $cid ] = ( $used[ $cid ] ?? 0 ) + 1;
			}
		}
		$taken = array();
		foreach ( $fields as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cid   = isset( $row['custom_id'] ) ? (string) $row['custom_id'] : '';
			$valid = '' !== $cid && preg_match( '/^\w+$/', $cid ) && ! isset( $taken[ $cid ] );
			if ( ! $valid ) {
				$cid = self::derive_custom_id( $row, $taken, $used );
			}
			$taken[ $cid ]             = true;
			$fields[ $i ]['custom_id'] = $cid;
		}
		return $fields;
	}

	/**
	 * @param array $row   Field row.
	 * @param array $taken custom_ids given so far.
	 * @param array $used  Valid custom_ids already in the form.
	 * @return string
	 */
	private static function derive_custom_id( array $row, array $taken, array $used ): string {
		$type  = (string) ( $row['field_type'] ?? 'text' );
		$label = strtolower( (string) ( $row['field_label'] ?? ( $row['placeholder'] ?? '' ) ) );
		$base  = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', $label ), '_' );
		if ( '' === $base ) {
			$base = in_array( $type, array( 'email', 'tel', 'textarea', 'url', 'date', 'number' ), true )
				? ( 'textarea' === $type ? 'message' : $type )
				: 'field_' . (string) ( $row['_id'] ?? substr( md5( wp_json_encode( $row ) ), 0, 7 ) );
		}
		$base = substr( $base, 0, 40 );
		$cid  = $base;
		$n    = 2;
		while ( isset( $taken[ $cid ] ) || isset( $used[ $cid ] ) ) {
			$cid = $base . '_' . $n;
			++$n;
		}
		return $cid;
	}

	/**
	 * Repeater control names for a widget type.
	 *
	 * @param string $widget_type Widget type.
	 * @return string[]
	 */
	private static function repeaters( string $widget_type ): array {
		if ( isset( self::$cache[ $widget_type ] ) ) {
			return self::$cache[ $widget_type ];
		}
		$names = self::KNOWN[ $widget_type ] ?? array();
		try {
			if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
				$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );
				if ( $widget && method_exists( $widget, 'get_controls' ) ) {
					foreach ( (array) $widget->get_controls() as $name => $control ) {
						if ( 'repeater' === ( $control['type'] ?? '' ) ) {
							$names[] = (string) $name;
						}
					}
				}
			}
		} catch ( \Throwable $e ) {
			// Keep the known list.
			$names = self::KNOWN[ $widget_type ] ?? array();
		}
		self::$cache[ $widget_type ] = array_values( array_unique( $names ) );
		return self::$cache[ $widget_type ];
	}

	/**
	 * @param array $seen Ids in use in this repeater.
	 * @return string
	 */
	private static function new_id( array $seen ): string {
		do {
			$id = class_exists( 'EMCP_Tools_Id_Generator' ) ? EMCP_Tools_Id_Generator::generate() : substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
		} while ( isset( $seen[ $id ] ) );
		return $id;
	}
}
