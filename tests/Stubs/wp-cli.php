<?php
/**
 * Minimal WP-CLI stand-ins for the command tests: messages are recorded, and
 * WP_CLI::error() throws instead of exiting.
 *
 * @package Web_Safe_Fonts_for_Editor_by_RotiStudio
 */

namespace {

	/**
	 * Records the messages a command prints.
	 */
	class WP_CLI {

		/**
		 * Printed messages as [type, text] pairs.
		 *
		 * @var array<int, array{0: string, 1: string}>
		 */
		public static $messages = array();

		/**
		 * Arguments of the last WP_CLI\Utils\format_items() call.
		 *
		 * @var array<string, mixed>|null
		 */
		public static $formatted = null;

		/**
		 * Clears the recorded output.
		 *
		 * @return void
		 */
		public static function reset() {
			self::$messages  = array();
			self::$formatted = null;
		}

		/**
		 * Records a success message.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function success( $message ) {
			self::$messages[] = array( 'success', $message );
		}

		/**
		 * Records a warning.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function warning( $message ) {
			self::$messages[] = array( 'warning', $message );
		}

		/**
		 * Records an error and stops the command, like the real one.
		 *
		 * @param string $message Message.
		 * @return void
		 * @throws RuntimeException Always.
		 */
		public static function error( $message ) {
			self::$messages[] = array( 'error', $message );
			throw new RuntimeException( $message );
		}
	}
}

namespace WP_CLI\Utils {

	/**
	 * Stub of WP_CLI\Utils\get_flag_value().
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $flag       Flag name.
	 * @param mixed  $fallback   Value when the flag is missing.
	 * @return mixed
	 */
	function get_flag_value( $assoc_args, $flag, $fallback = null ) {
		return isset( $assoc_args[ $flag ] ) ? $assoc_args[ $flag ] : $fallback;
	}

	/**
	 * Stub of WP_CLI\Utils\format_items(): records its arguments.
	 *
	 * @param string       $format Output format.
	 * @param array        $items  Rows.
	 * @param array|string $fields Fields.
	 * @return void
	 */
	function format_items( $format, $items, $fields ) {
		\WP_CLI::$formatted = array(
			'format' => $format,
			'items'  => $items,
			'fields' => $fields,
		);
	}
}
