<?php
/**
 * Tests for Adaptive_Colors per-block channel injection.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Unit\Core;

use Aggressive_Apparel\Core\Adaptive_Colors;
use ReflectionMethod;
use WP_UnitTestCase;

/**
 * Tests for the Adaptive_Colors class.
 *
 * @covers \Aggressive_Apparel\Core\Adaptive_Colors
 */
class Adaptive_Colors_Test extends WP_UnitTestCase {

	/**
	 * Adaptive_Colors instance under test.
	 *
	 * @var Adaptive_Colors
	 */
	private Adaptive_Colors $adaptive;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->adaptive = new Adaptive_Colors();
	}

	/**
	 * Invoke a private instance method.
	 *
	 * @param string       $method Method name.
	 * @param array<mixed> $args   Arguments.
	 * @return mixed
	 */
	private function call_private( string $method, array $args = array() ) {
		$reflection = new ReflectionMethod( Adaptive_Colors::class, $method );
		return $reflection->invokeArgs( $this->adaptive, $args );
	}

	/**
	 * Legacy attributes still inject background + text styles.
	 */
	public function test_inject_adaptive_styles_supports_legacy_attributes(): void {
		$html = '<div class="wp-block-group">Content</div>';

		$result = $this->adaptive->inject_adaptive_styles(
			$html,
			array(
				'attrs' => array(
					'adaptiveBackground' => array(
						'light' => '#ffffff',
						'dark'  => '#000000',
					),
					'adaptiveText'       => array(
						'light' => '#111111',
						'dark'  => '#eeeeee',
					),
				),
			)
		);

		$this->assertStringContainsString( 'background:light-dark(#ffffff, #000000)', $result );
		$this->assertStringContainsString( 'color:light-dark(#111111, #eeeeee)', $result );
		$this->assertStringContainsString( 'aa-has-adaptive-bg', $result );
		$this->assertStringContainsString( 'aa-has-adaptive-color', $result );
	}

	/**
	 * Channel map injects CSS vars + marker classes for descendant channels.
	 */
	public function test_inject_adaptive_styles_supports_channel_map(): void {
		$html = '<p>Hello</p>';

		$result = $this->adaptive->inject_adaptive_styles(
			$html,
			array(
				'attrs' => array(
					'adaptiveColors' => array(
						'link'      => array(
							'light' => 'blue',
							'dark'  => 'cyan',
						),
						'linkHover' => array(
							'light' => 'navy',
							'dark'  => 'aqua',
						),
						'border'    => array(
							'light' => '#ccc',
							'dark'  => '#333',
						),
					),
				),
			)
		);

		$this->assertStringContainsString( '--aa-adaptive-link:light-dark(blue, cyan)', $result );
		$this->assertStringContainsString( '--aa-adaptive-link-hover:light-dark(navy, aqua)', $result );
		$this->assertStringContainsString( 'border-color:light-dark(#ccc, #333)', $result );
		$this->assertStringContainsString( 'aa-has-adaptive-link', $result );
		$this->assertStringContainsString( 'aa-has-adaptive-border', $result );
		// link + linkHover share one marker class (not aa-has-adaptive-link-hover).
		$this->assertStringNotContainsString( 'aa-has-adaptive-link-hover', $result );
	}

	/**
	 * Preset CSS restores light-dark() from theme.json pairs.
	 */
	public function test_build_adaptive_preset_css_uses_light_dark(): void {
		$css = $this->call_private(
			'build_adaptive_preset_css',
			array(
				array(
					array(
						'slug'  => 'surface',
						'name'  => 'Surface',
						'light' => 'oklch(87% 0 0)',
						'dark'  => 'oklch(20.5% 0 0)',
					),
				),
			)
		);

		$this->assertStringContainsString(
			'--wp--preset--color--surface:light-dark(oklch(87% 0 0),oklch(20.5% 0 0))',
			$css
		);
		$this->assertStringStartsWith( ':root{', $css );
	}

	/**
	 * Preset CSS merge is idempotent across repeated injects.
	 */
	public function test_merge_adaptive_preset_css_is_idempotent(): void {
		$pairs = array(
			array(
				'slug'  => 'surface',
				'name'  => 'Surface',
				'light' => '#fff',
				'dark'  => '#000',
			),
		);

		$once  = $this->call_private(
			'merge_adaptive_preset_css',
			array( 'body{color:red}', $pairs )
		);
		$twice = $this->call_private(
			'merge_adaptive_preset_css',
			array( $once, $pairs )
		);

		$this->assertSame( 1, substr_count( $twice, '--wp--preset--color--surface:' ) );
		$this->assertStringContainsString( 'body{color:red}', $twice );
	}

	/**
	 * Reject unsafe tokens in preset CSS builder.
	 */
	public function test_sanitize_css_color_token_rejects_unsafe_values(): void {
		$this->assertSame(
			'',
			$this->call_private( 'sanitize_css_color_token', array( 'url(https://evil.test)' ) )
		);
		$this->assertSame(
			'oklch(50% 0 0)',
			$this->call_private( 'sanitize_css_color_token', array( 'oklch(50% 0 0)' ) )
		);
	}

	/**
	 * Map values win over legacy when both are present.
	 */
	public function test_resolve_adaptive_colors_prefers_map_over_legacy(): void {
		$resolved = $this->call_private(
			'resolve_adaptive_colors',
			array(
				array(
					'adaptiveText'   => array(
						'light' => '#000',
						'dark'  => '#fff',
					),
					'adaptiveColors' => array(
						'text' => array(
							'light' => '#111',
							'dark'  => '#eee',
						),
					),
				),
			)
		);

		$this->assertSame(
			array(
				'light' => '#111',
				'dark'  => '#eee',
			),
			$resolved['text']
		);
	}

	/**
	 * A preset block saved with Styles is replaced; the rest of the CSS stays after it.
	 */
	public function test_saved_preset_block_is_refreshed_from_the_theme(): void {
		$this->call_private( 'load_pairs' );
		$marker = '/*aa-adaptive-presets*/';
		$stale  = $marker . ':root{--wp--preset--color--foreground-muted:light-dark(red,blue)}' . $marker;

		$css = $this->refreshed_css( "body{margin:0}\n" . $stale );

		$this->assertStringNotContainsString( 'light-dark(red,blue)', $css );
		$this->assertStringContainsString( '--wp--preset--color--accent-on-raised:light-dark(', $css );
		$this->assertSame( 1, substr_count( $css, '--wp--preset--color--foreground-muted:' ) );
		$this->assertStringEndsWith( 'body{margin:0}', $css );
	}

	/**
	 * Saved CSS without a preset block would otherwise drop the theme's palette.
	 */
	public function test_saved_css_without_a_block_gains_one_ahead_of_it(): void {
		$this->call_private( 'load_pairs' );

		$css = $this->refreshed_css( 'body{margin:0}' );

		$this->assertStringStartsWith( '/*aa-adaptive-presets*/:root{', $css );
		$this->assertStringEndsWith( 'body{margin:0}', $css );
		$this->assertSame( '', $this->refreshed_css( '' ) );
	}

	/**
	 * The Site Editor previews the saved record, so its copy is refreshed too.
	 */
	public function test_editor_loads_a_current_preset_block(): void {
		$this->call_private( 'load_pairs' );
		$this->adaptive->init();
		$marker = '/*aa-adaptive-presets*/';
		$stale  = $marker . ':root{--wp--preset--color--foreground-muted:light-dark(red,blue)}' . $marker;

		$css = $this->editor_css( $stale . "\nbody{margin:0}" );
		$this->assertStringNotContainsString( 'light-dark(red,blue)', $css );
		$this->assertStringContainsString( '--wp--preset--color--foreground-muted:light-dark(', $css );
		$this->assertStringEndsWith( 'body{margin:0}', $css );

		// Hand-written CSS alone is shown as the admin wrote it.
		$this->assertSame( 'body{margin:0}', $this->editor_css( 'body{margin:0}' ) );
	}

	/**
	 * The CSS the editor receives for saved Global Styles.
	 *
	 * @param string $css Saved CSS.
	 */
	private function editor_css( string $css ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_global_styles',
				'post_status'  => 'publish',
				'post_content' => wp_slash(
					(string) wp_json_encode(
						array(
							'version'                     => 3,
							'isGlobalStylesUserThemeJSON' => true,
							'styles'                      => array( 'css' => $css ),
						)
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wp/v2/global-styles/' . $id );
		$request->set_param( 'context', 'edit' );
		$data = rest_get_server()->dispatch( $request )->get_data();

		return (string) ( $data['styles']['css'] ?? '' );
	}

	/**
	 * Run saved Global Styles CSS through the filter.
	 *
	 * @param string $css Saved CSS.
	 */
	private function refreshed_css( string $css ): string {
		$saved = new \WP_Theme_JSON_Data(
			array(
				'version' => 3,
				'styles'  => array( 'css' => $css ),
			),
			'custom'
		);

		return (string) ( $this->adaptive->refresh_saved_palette( $saved )->get_data()['styles']['css'] ?? '' );
	}
}
