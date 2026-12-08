<?php
/**
 * WP-CLI commands: wp web-safe-fonts.
 *
 * @package Web_Safe_Fonts_for_Editor_by_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the web-safe fonts, and enables them or their preloading.
 *
 * The commands change the same settings as Settings > Writing. On Multisite
 * they act on one site; choose it with --url=<site>.
 *
 * ## EXAMPLES
 *
 *     # List the fonts and their settings.
 *     $ wp web-safe-fonts list
 *
 *     # Enable two fonts in the block editor.
 *     $ wp web-safe-fonts enable arial georgia
 *     Success: Enabled "arial", "georgia".
 *
 *     # Preload Arial on mobile devices.
 *     $ wp web-safe-fonts preload arial --device=mobile
 *     Success: Preload on mobile turned on for "arial".
 */
class Rswsfg_CLI_Command {

	/**
	 * Option names of the preload lists, keyed by device type.
	 *
	 * @var array<string, string>
	 */
	private $preload_options = array(
		'mobile'  => 'rswsfg_preload_mobile_fonts',
		'desktop' => 'rswsfg_preload_desktop_fonts',
	);

	/**
	 * Lists the fonts and their settings.
	 *
	 * ## OPTIONS
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * slug, name, enabled, preload_mobile, preload_desktop, alternative
	 *
	 * ## EXAMPLES
	 *
	 *     # List the fonts and two of their settings.
	 *     $ wp web-safe-fonts list --fields=slug,enabled,preload_mobile
	 *     +---------------------+---------+----------------+
	 *     | slug                | enabled | preload_mobile |
	 *     +---------------------+---------+----------------+
	 *     | arial               | yes     | yes            |
	 *     | verdana             | no      | no             |
	 *     ...
	 *
	 *     # Print the fonts and whether they are enabled as JSON.
	 *     $ wp web-safe-fonts list --fields=slug,enabled --format=json
	 *     [{"slug":"arial","enabled":"yes"},{"slug":"verdana","enabled":"no"},...]
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$rswsfg_active  = rswsfg_get_active_font_slugs();
		$rswsfg_mobile  = rswsfg_get_preload_font_slugs( 'mobile' );
		$rswsfg_desktop = rswsfg_get_preload_font_slugs( 'desktop' );
		$rswsfg_rows    = array();

		foreach ( rswsfg_get_fonts() as $rswsfg_slug => $rswsfg_font ) {
			$rswsfg_rows[] = array(
				'slug'            => $rswsfg_slug,
				'name'            => $rswsfg_font['name'],
				'enabled'         => in_array( $rswsfg_slug, $rswsfg_active, true ) ? 'yes' : 'no',
				'preload_mobile'  => in_array( $rswsfg_slug, $rswsfg_mobile, true ) ? 'yes' : 'no',
				'preload_desktop' => in_array( $rswsfg_slug, $rswsfg_desktop, true ) ? 'yes' : 'no',
				'alternative'     => $rswsfg_font['altName'],
			);
		}

		WP_CLI\Utils\format_items(
			WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ),
			$rswsfg_rows,
			WP_CLI\Utils\get_flag_value( $assoc_args, 'fields', array( 'slug', 'name', 'enabled', 'preload_mobile', 'preload_desktop', 'alternative' ) )
		);
	}

	/**
	 * Enables fonts in the block editor.
	 *
	 * ## OPTIONS
	 *
	 * [<slug>...]
	 * : Slugs of the fonts (see wp web-safe-fonts list).
	 *
	 * [--all]
	 * : Enable every font.
	 *
	 * ## EXAMPLES
	 *
	 *     # Enable two fonts.
	 *     $ wp web-safe-fonts enable arial georgia
	 *     Success: Enabled "arial", "georgia".
	 *
	 *     # Enable every font.
	 *     $ wp web-safe-fonts enable --all
	 *     Success: Enabled "verdana", "tahoma", "trebuchet-ms", ...
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function enable( $args, $assoc_args ) {
		$rswsfg_slugs = $this->get_slugs( $args, $assoc_args );

		$this->change_list( 'rswsfg_active_fonts', $rswsfg_slugs, true, 'Enabled', 'already enabled' );
	}

	/**
	 * Disables fonts in the block editor.
	 *
	 * Content that already uses a disabled font falls back to the theme's font.
	 * The preload settings of the font are kept, but have no effect until the
	 * font is enabled again.
	 *
	 * ## OPTIONS
	 *
	 * [<slug>...]
	 * : Slugs of the fonts (see wp web-safe-fonts list).
	 *
	 * [--all]
	 * : Disable every font.
	 *
	 * ## EXAMPLES
	 *
	 *     # Disable one font.
	 *     $ wp web-safe-fonts disable georgia
	 *     Success: Disabled "georgia".
	 *
	 *     # Disable every font.
	 *     $ wp web-safe-fonts disable --all
	 *     Success: Disabled "arial", "georgia".
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function disable( $args, $assoc_args ) {
		$rswsfg_slugs = $this->get_slugs( $args, $assoc_args );

		$this->change_list( 'rswsfg_active_fonts', $rswsfg_slugs, false, 'Disabled', 'already disabled' );
	}

	/**
	 * Turns preloading of fonts on or off for a device type.
	 *
	 * A preloaded font file is requested early, in the page head. It only
	 * takes effect for enabled fonts.
	 *
	 * ## OPTIONS
	 *
	 * <slug>...
	 * : Slugs of the fonts (see wp web-safe-fonts list).
	 *
	 * --device=<device>
	 * : Device type the preload applies to.
	 * ---
	 * options:
	 *   - mobile
	 *   - desktop
	 *   - both
	 * ---
	 *
	 * [--off]
	 * : Turn preloading off instead of on.
	 *
	 * ## EXAMPLES
	 *
	 *     # Preload Arial on mobile devices.
	 *     $ wp web-safe-fonts preload arial --device=mobile
	 *     Success: Preload on mobile turned on for "arial".
	 *
	 *     # Stop preloading two fonts on every device.
	 *     $ wp web-safe-fonts preload arial georgia --device=both --off
	 *     Success: Preload on mobile turned off for "arial".
	 *     Success: Nothing to change, "arial", "georgia" are already off on desktop.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function preload( $args, $assoc_args ) {
		$rswsfg_slugs  = $this->get_slugs( $args, array() );
		$rswsfg_device = WP_CLI\Utils\get_flag_value( $assoc_args, 'device', '' );
		$rswsfg_on     = ! WP_CLI\Utils\get_flag_value( $assoc_args, 'off', false );

		if ( ! in_array( $rswsfg_device, array( 'mobile', 'desktop', 'both' ), true ) ) {
			WP_CLI::error( 'Choose a device with --device=<mobile|desktop|both>.' );
		}

		$rswsfg_devices = 'both' === $rswsfg_device ? array( 'mobile', 'desktop' ) : array( $rswsfg_device );
		$rswsfg_done    = $rswsfg_on ? 'turned on for' : 'turned off for';

		foreach ( $rswsfg_devices as $rswsfg_type ) {
			$this->change_list(
				$this->preload_options[ $rswsfg_type ],
				$rswsfg_slugs,
				$rswsfg_on,
				'Preload on ' . $rswsfg_type . ' ' . $rswsfg_done,
				'already ' . ( $rswsfg_on ? 'on' : 'off' ) . ' on ' . $rswsfg_type
			);
		}

		if ( $rswsfg_on ) {
			$rswsfg_inactive = array_diff( $rswsfg_slugs, rswsfg_get_active_font_slugs() );

			if ( ! empty( $rswsfg_inactive ) ) {
				WP_CLI::warning( 'Not enabled, so the preload has no effect until it is: ' . $this->quote( $rswsfg_inactive ) . '.' );
			}
		}
	}

	/**
	 * Font slugs from the arguments; stops on unknown or missing slugs.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments (only --all is read).
	 * @return array<int, string> Known font slugs, without duplicates.
	 */
	private function get_slugs( $args, $assoc_args ) {
		$rswsfg_known = array_keys( rswsfg_get_fonts() );

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false ) ) {
			if ( ! empty( $args ) ) {
				WP_CLI::error( 'Give font slugs or --all, not both.' );
			}

			return $rswsfg_known;
		}

		if ( empty( $args ) ) {
			WP_CLI::error( 'Give at least one font slug or --all. See wp web-safe-fonts list.' );
		}

		$rswsfg_unknown = array_diff( $args, $rswsfg_known );

		if ( ! empty( $rswsfg_unknown ) ) {
			WP_CLI::error( 'Unknown font: ' . $this->quote( $rswsfg_unknown ) . '. See wp web-safe-fonts list.' );
		}

		return array_values( array_unique( $args ) );
	}

	/**
	 * Adds the slugs to a saved list or removes them from it, and reports the change.
	 *
	 * The option is saved through update_option(), so the plugin's sanitize
	 * callback validates it like a save from the settings page.
	 *
	 * @param string             $rswsfg_option    Option name.
	 * @param array<int, string> $rswsfg_slugs     Font slugs.
	 * @param bool               $rswsfg_add       True to add, false to remove.
	 * @param string             $rswsfg_done      Message start for the changed fonts.
	 * @param string             $rswsfg_unchanged Message end when nothing changed.
	 * @return void
	 */
	private function change_list( $rswsfg_option, $rswsfg_slugs, $rswsfg_add, $rswsfg_done, $rswsfg_unchanged ) {
		$rswsfg_saved   = rswsfg_get_saved_font_slugs( $rswsfg_option );
		$rswsfg_changed = $rswsfg_add ? array_diff( $rswsfg_slugs, $rswsfg_saved ) : array_intersect( $rswsfg_slugs, $rswsfg_saved );

		if ( empty( $rswsfg_changed ) ) {
			WP_CLI::success( 'Nothing to change, ' . $this->quote( $rswsfg_slugs ) . ' ' . ( count( $rswsfg_slugs ) > 1 ? 'are ' : 'is ' ) . $rswsfg_unchanged . '.' );
			return;
		}

		$rswsfg_new = $rswsfg_add ? array_merge( $rswsfg_saved, $rswsfg_changed ) : array_diff( $rswsfg_saved, $rswsfg_slugs );

		update_option( $rswsfg_option, array_values( $rswsfg_new ) );

		WP_CLI::success( $rswsfg_done . ' ' . $this->quote( $rswsfg_changed ) . '.' );
	}

	/**
	 * Quoted, comma-separated slugs for messages.
	 *
	 * @param array<int, string> $rswsfg_slugs Font slugs.
	 * @return string For example "arial", "georgia".
	 */
	private function quote( $rswsfg_slugs ) {
		return '"' . implode( '", "', $rswsfg_slugs ) . '"';
	}
}
