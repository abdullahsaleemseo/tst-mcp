<?php
/**
 * WordPress scheduled-events (WP-Cron) MCP abilities.
 *
 * Four tools — list-cron-events (read), run-cron-event, schedule-cron-event
 * (write) and unschedule-cron-event (destructive) — over the WP-Cron queue.
 * All require manage_options.
 *
 * @package EMCP_Tools
 * @since   3.30.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WP-Cron abilities.
 *
 * @since 3.30.0
 */
class EMCP_Tools_Cron_Abilities {

	/** @since 3.30.0 @var string[] */
	private $ability_names = array();

	/** @since 3.30.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.30.0 */
	public function register(): void {
		$this->register_list_cron_events();
		$this->register_run_cron_event();
		$this->register_schedule_cron_event();
		$this->register_unschedule_cron_event();
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------
	// list-cron-events
	// -------------------------------------------------------------------

	private function register_list_cron_events(): void {
		$this->ability_names[] = 'emcp-tools/list-cron-events';
		emcp_tools_register_ability(
			'emcp-tools/list-cron-events',
			array(
				'label'               => __( 'List Cron Events', 'emcp-tools' ),
				'description'         => __( 'Lists scheduled WP-Cron events: hook name, next run time, recurrence schedule and arguments. Optionally filter by hook name. Also returns the available recurrence schedules.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_cron_events' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'hook' => array( 'type' => 'string', 'description' => __( 'Only events for this hook.', 'emcp-tools' ) ) ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'events'    => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'schedules' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_cron_events( $input ): array {
		$filter = isset( $input['hook'] ) ? sanitize_text_field( (string) $input['hook'] ) : '';
		$cron   = function_exists( '_get_cron_array' ) ? (array) _get_cron_array() : array();
		$events = array();
		foreach ( $cron as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $instances ) {
				if ( '' !== $filter && $hook !== $filter ) {
					continue;
				}
				foreach ( (array) $instances as $sig => $data ) {
					$events[] = array(
						'hook'     => (string) $hook,
						'next_run' => (int) $timestamp,
						'next_run_gmt' => gmdate( 'Y-m-d H:i:s', (int) $timestamp ),
						'schedule' => (string) ( $data['schedule'] ?? '' ),
						'interval' => isset( $data['interval'] ) ? (int) $data['interval'] : 0,
						'args'     => array_values( (array) ( $data['args'] ?? array() ) ),
					);
				}
			}
		}
		return array(
			'events'    => $events,
			'schedules' => array_keys( (array) wp_get_schedules() ),
		);
	}

	// -------------------------------------------------------------------
	// run-cron-event
	// -------------------------------------------------------------------

	private function register_run_cron_event(): void {
		$this->ability_names[] = 'emcp-tools/run-cron-event';
		emcp_tools_register_ability(
			'emcp-tools/run-cron-event',
			array(
				'label'               => __( 'Run Cron Event', 'emcp-tools' ),
				'description'         => __( 'Runs a scheduled hook immediately by firing its callbacks now, instead of waiting for its next scheduled time. The recurring schedule is left in place.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_run_cron_event' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'hook' => array( 'type' => 'string', 'description' => __( 'The hook to run now.', 'emcp-tools' ) ) ),
					'required'   => array( 'hook' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'hook' => array( 'type' => 'string' ), 'ran' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_run_cron_event( $input ) {
		$hook = isset( $input['hook'] ) ? sanitize_text_field( (string) $input['hook'] ) : '';
		if ( '' === $hook ) {
			return new \WP_Error( 'missing_params', __( 'A "hook" is required.', 'emcp-tools' ) );
		}
		if ( false === wp_next_scheduled( $hook ) && ! has_action( $hook ) ) {
			return new \WP_Error( 'hook_not_found', __( 'No scheduled event or action is registered for that hook.', 'emcp-tools' ) );
		}
		// Fire the hook's callbacks now. Find the args of the soonest instance.
		$args = array();
		$cron = function_exists( '_get_cron_array' ) ? (array) _get_cron_array() : array();
		foreach ( $cron as $hooks ) {
			if ( isset( $hooks[ $hook ] ) && is_array( $hooks[ $hook ] ) ) {
				$first = reset( $hooks[ $hook ] );
				$args  = array_values( (array) ( $first['args'] ?? array() ) );
				break;
			}
		}
		do_action_ref_array( $hook, $args );
		return array( 'hook' => $hook, 'ran' => true );
	}

	// -------------------------------------------------------------------
	// schedule-cron-event
	// -------------------------------------------------------------------

	private function register_schedule_cron_event(): void {
		$this->ability_names[] = 'emcp-tools/schedule-cron-event';
		emcp_tools_register_ability(
			'emcp-tools/schedule-cron-event',
			array(
				'label'               => __( 'Schedule Cron Event', 'emcp-tools' ),
				'description'         => __( 'Schedules a WP-Cron event for a hook. Provide a recurrence (e.g. hourly, twicedaily, daily) for a repeating event, or omit it for a one-off run. "timestamp" sets the first run (default: now).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_schedule_cron_event' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'hook'       => array( 'type' => 'string', 'description' => __( 'The hook to schedule.', 'emcp-tools' ) ),
						'recurrence' => array( 'type' => 'string', 'description' => __( 'A schedule name from list-cron-events (e.g. hourly). Omit for a single event.', 'emcp-tools' ) ),
						'timestamp'  => array( 'type' => 'integer', 'description' => __( 'Unix time of the first run. Default: now.', 'emcp-tools' ) ),
						'args'       => array( 'type' => 'array', 'description' => __( 'Positional arguments passed to the hook.', 'emcp-tools' ) ),
					),
					'required'   => array( 'hook' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'hook' => array( 'type' => 'string' ), 'scheduled' => array( 'type' => 'boolean' ), 'recurring' => array( 'type' => 'boolean' ), 'next_run' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_schedule_cron_event( $input ) {
		$hook = isset( $input['hook'] ) ? sanitize_text_field( (string) $input['hook'] ) : '';
		if ( '' === $hook ) {
			return new \WP_Error( 'missing_params', __( 'A "hook" is required.', 'emcp-tools' ) );
		}
		$timestamp = absint( $input['timestamp'] ?? 0 );
		if ( ! $timestamp ) {
			$timestamp = time();
		}
		$args = array_values( (array) ( $input['args'] ?? array() ) );

		if ( ! empty( $input['recurrence'] ) ) {
			$recurrence = sanitize_key( (string) $input['recurrence'] );
			if ( ! array_key_exists( $recurrence, (array) wp_get_schedules() ) ) {
				return new \WP_Error( 'invalid_recurrence', __( 'Unknown recurrence. Use one from list-cron-events.', 'emcp-tools' ) );
			}
			$ok = wp_schedule_event( $timestamp, $recurrence, $hook, $args );
			if ( false === $ok ) {
				return new \WP_Error( 'schedule_failed', __( 'The event could not be scheduled.', 'emcp-tools' ) );
			}
			return array( 'hook' => $hook, 'scheduled' => true, 'recurring' => true, 'next_run' => $timestamp );
		}

		$ok = wp_schedule_single_event( $timestamp, $hook, $args );
		if ( false === $ok ) {
			return new \WP_Error( 'schedule_failed', __( 'The event could not be scheduled.', 'emcp-tools' ) );
		}
		return array( 'hook' => $hook, 'scheduled' => true, 'recurring' => false, 'next_run' => $timestamp );
	}

	// -------------------------------------------------------------------
	// unschedule-cron-event
	// -------------------------------------------------------------------

	private function register_unschedule_cron_event(): void {
		$this->ability_names[] = 'emcp-tools/unschedule-cron-event';
		emcp_tools_register_ability(
			'emcp-tools/unschedule-cron-event',
			array(
				'label'               => __( 'Unschedule Cron Event', 'emcp-tools' ),
				'description'         => __( 'Removes scheduled events for a hook. By default it clears every scheduled instance of the hook, pass a timestamp to remove only the instance at that time.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_unschedule_cron_event' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'hook'      => array( 'type' => 'string', 'description' => __( 'The hook to unschedule.', 'emcp-tools' ) ),
						'timestamp' => array( 'type' => 'integer', 'description' => __( 'Only the instance at this Unix time. Omit to clear all.', 'emcp-tools' ) ),
						'args'      => array( 'type' => 'array', 'description' => __( 'The exact args of the instance (when targeting one timestamp).', 'emcp-tools' ) ),
					),
					'required'   => array( 'hook' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'hook' => array( 'type' => 'string' ), 'cleared' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_unschedule_cron_event( $input ) {
		$hook = isset( $input['hook'] ) ? sanitize_text_field( (string) $input['hook'] ) : '';
		if ( '' === $hook ) {
			return new \WP_Error( 'missing_params', __( 'A "hook" is required.', 'emcp-tools' ) );
		}
		$timestamp = absint( $input['timestamp'] ?? 0 );
		if ( $timestamp ) {
			$args = array_values( (array) ( $input['args'] ?? array() ) );
			$ok   = wp_unschedule_event( $timestamp, $hook, $args );
			return array( 'hook' => $hook, 'cleared' => ( false === $ok ) ? 0 : 1 );
		}
		$cleared = wp_clear_scheduled_hook( $hook );
		return array( 'hook' => $hook, 'cleared' => is_int( $cleared ) ? $cleared : 0 );
	}
}
