<?php
/**
 * Tests of the wp web-safe-fonts commands.
 *
 * @package Web_Safe_Fonts_for_Editor_by_RotiStudio
 */

namespace RotiStudio\WebSafeFonts\Tests\Unit;

use Brain\Monkey\Functions;
use Rswsfg_CLI_Command;
use RuntimeException;
use WP_CLI;

require_once dirname( __DIR__ ) . '/Stubs/wp-cli.php';
require_once RSWSFG_TESTS_PLUGIN_DIR . 'includes/cli/class-rswsfg-cli-command.php';

/**
 * The commands change the same options as the settings page, through the
 * same sanitize callback, and stop on bad input.
 */
final class CliCommandTest extends TestCase {

	/**
	 * Saved option values keyed by name.
	 *
	 * @var array<string, mixed>
	 */
	private $options = array();

	/**
	 * The command under test.
	 *
	 * @var Rswsfg_CLI_Command
	 */
	private $command;

	/**
	 * Stores options in memory; update_option() applies the plugin's sanitize callback like core does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::reset();
		$this->options = array();
		$this->command = new Rswsfg_CLI_Command();

		Functions\when( 'get_option' )->alias(
			function ( $name, $fallback = false ) {
				return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = rswsfg_sanitize_font_slugs( $value );
				return true;
			}
		);
	}

	/**
	 * Messages of one type.
	 *
	 * @param string $type success, warning or error.
	 * @return array<int, string>
	 */
	private function messages( $type ) {
		return array_column(
			array_filter(
				WP_CLI::$messages,
				static function ( $message ) use ( $type ) {
					return $type === $message[0];
				}
			),
			1
		);
	}

	public function test_enable_adds_to_the_saved_fonts() {
		$this->options['rswsfg_active_fonts'] = array( 'georgia' );

		$this->command->enable( array( 'arial', 'georgia', 'arial' ), array() );

		$this->assertSame( array( 'georgia', 'arial' ), $this->options['rswsfg_active_fonts'] );
		$this->assertSame( array( 'Enabled "arial".' ), $this->messages( 'success' ) );
	}

	public function test_enable_reports_when_nothing_changes() {
		$this->options['rswsfg_active_fonts'] = array( 'arial' );

		$this->command->enable( array( 'arial' ), array() );

		$this->assertSame( array( 'Nothing to change, "arial" is already enabled.' ), $this->messages( 'success' ) );
	}

	public function test_enable_all_follows_the_definition_order() {
		$this->command->enable( array(), array( 'all' => true ) );

		$this->assertSame( array_keys( rswsfg_get_fonts() ), $this->options['rswsfg_active_fonts'] );
	}

	public function test_disable_removes_only_the_given_fonts() {
		$this->options['rswsfg_active_fonts'] = array( 'arial', 'georgia', 'impact' );

		$this->command->disable( array( 'georgia' ), array() );

		$this->assertSame( array( 'arial', 'impact' ), $this->options['rswsfg_active_fonts'] );
		$this->assertSame( array( 'Disabled "georgia".' ), $this->messages( 'success' ) );
	}

	/**
	 * Bad arguments and the error each one gives.
	 *
	 * @return array<string, array{0: array, 1: array, 2: string}>
	 */
	public function bad_arguments_provider() {
		return array(
			'unknown slug'       => array( array( 'arial', 'comic-sans-pro' ), array(), 'Unknown font: "comic-sans-pro".' ),
			'no slug and no all' => array( array(), array(), 'Give at least one font slug or --all.' ),
			'slugs and all'      => array( array( 'arial' ), array( 'all' => true ), 'Give font slugs or --all, not both.' ),
		);
	}

	/**
	 * @dataProvider bad_arguments_provider
	 *
	 * @param array  $args       Positional arguments.
	 * @param array  $assoc_args Associative arguments.
	 * @param string $error      Start of the expected error.
	 */
	public function test_bad_arguments_stop_without_saving( array $args, array $assoc_args, $error ) {
		try {
			$this->command->enable( $args, $assoc_args );
			$this->fail( 'WP_CLI::error() was not called.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringStartsWith( $error, $exception->getMessage() );
		}

		$this->assertArrayNotHasKey( 'rswsfg_active_fonts', $this->options );
	}

	public function test_preload_both_devices_and_warn_about_a_disabled_font() {
		$this->options['rswsfg_active_fonts']         = array( 'arial' );
		$this->options['rswsfg_preload_mobile_fonts'] = array( 'arial' );

		$this->command->preload( array( 'arial', 'verdana' ), array( 'device' => 'both' ) );

		$this->assertSame( array( 'arial', 'verdana' ), $this->options['rswsfg_preload_mobile_fonts'] );
		$this->assertSame( array( 'arial', 'verdana' ), $this->options['rswsfg_preload_desktop_fonts'] );
		$this->assertSame(
			array( 'Preload on mobile turned on for "verdana".', 'Preload on desktop turned on for "arial", "verdana".' ),
			$this->messages( 'success' )
		);
		$this->assertSame( array( 'Not enabled, so the preload has no effect until it is: "verdana".' ), $this->messages( 'warning' ) );
	}

	public function test_preload_off_changes_only_the_given_device() {
		$this->options['rswsfg_preload_mobile_fonts']  = array( 'arial', 'georgia' );
		$this->options['rswsfg_preload_desktop_fonts'] = array( 'arial' );

		$this->command->preload( array( 'arial' ), array( 'device' => 'mobile', 'off' => true ) );

		$this->assertSame( array( 'georgia' ), $this->options['rswsfg_preload_mobile_fonts'] );
		$this->assertSame( array( 'arial' ), $this->options['rswsfg_preload_desktop_fonts'] );
		$this->assertSame( array(), $this->messages( 'warning' ) );
	}

	public function test_preload_needs_a_known_device() {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Choose a device' );

		$this->command->preload( array( 'arial' ), array( 'device' => 'tablet' ) );
	}

	public function test_list_shows_every_font_with_its_settings() {
		$this->options['rswsfg_active_fonts']          = array( 'georgia' );
		$this->options['rswsfg_preload_desktop_fonts'] = array( 'georgia' );

		$this->command->list_( array(), array( 'format' => 'json' ) );

		$rows = array_column( WP_CLI::$formatted['items'], null, 'slug' );

		$this->assertSame( 'json', WP_CLI::$formatted['format'] );
		$this->assertCount( count( rswsfg_get_fonts() ), $rows );
		$this->assertSame(
			array(
				'slug'            => 'georgia',
				'name'            => 'Georgia',
				'enabled'         => 'yes',
				'preload_mobile'  => 'no',
				'preload_desktop' => 'yes',
				'alternative'     => 'Liberation Serif',
			),
			$rows['georgia']
		);
		$this->assertSame( 'no', $rows['arial']['enabled'] );
	}
}
