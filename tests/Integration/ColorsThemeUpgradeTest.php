<?php
/**
 * #255 C4: a site that had Users+ Pro's "From your theme" keeps it.
 *
 * The answer was Pro's, stored as `diluxone_users_pro_colors_theme` (on the
 * hub, on a network). Once the free plugin has a setting of its own for it,
 * a site that stored Pro's answer takes it over once, before anything is
 * painted, and nothing changes on its front end.
 */

namespace Tests\Integration;

class ColorsThemeUpgradeTest extends IntegrationTestCase {

	private const PRO = 'diluxone_users_pro_colors_theme';
	private const KEY = 'diluxone_users_colors_theme';

	protected function setUp(): void {
		parent::setUp();

		diluxone_users_delete_option( self::KEY );
		$this->pro( null );
	}

	protected function tearDown(): void {
		$this->pro( null );
		diluxone_users_delete_option( self::KEY );

		parent::tearDown();
	}

	/** Users+ Pro's stored answer, where Pro kept it: the hub. Null takes it away. */
	private function pro( ?int $value ): void {
		diluxone_users_on_hub(
			static function () use ( $value ): void {
				if ( null === $value ) {
					delete_option( self::PRO );
				} else {
					update_option( self::PRO, $value );
				}
			}
		);
	}

	/** What Pro stored, read back without touching it. */
	private function pro_stored() {
		return diluxone_users_on_hub( static fn() => get_option( self::PRO, null ) );
	}

	public function test_it_runs_on_init_before_anything_is_painted(): void {
		$this->assertSame( 1, has_action( 'init', 'diluxone_users_colors_theme_carry_over' ) );
	}

	public function test_pro_on_carries_over_and_the_tokens_are_the_themes(): void {
		$this->hook(
			'diluxone_users_theme_palette',
			static fn(): array => array(
				'primary' => array(
					'name'  => 'Primary',
					'color' => '#ff0000',
				),
			)
		);
		$this->pro( 1 );
		$this->assertNull( diluxone_users_raw_get( self::KEY, null ), 'the free key never written' );

		diluxone_users_colors_theme_carry_over();

		$this->assertSame( 1, (int) diluxone_users_raw_get( self::KEY, null ), 'stored' );
		$this->assertTrue( diluxone_users_colors_from_theme() );
		$this->assertStringContainsString( '--diluxone-users-accent:#ff0000;', diluxone_users_theme_colors_css(), 'the theme’s tokens, as with Pro' );
		$this->assertSame( '1', (string) $this->pro_stored(), 'Pro’s option is only read' );
	}

	public function test_pro_off_carries_over_as_the_plugins_own(): void {
		$this->pro( 0 );

		diluxone_users_colors_theme_carry_over();

		$this->assertNotNull( diluxone_users_raw_get( self::KEY, null ), 'stored' );
		$this->assertSame( 0, (int) diluxone_users_raw_get( self::KEY, null ) );
		$this->assertFalse( diluxone_users_colors_from_theme() );
		$this->assertSame( '', diluxone_users_theme_colors_css() );
	}

	public function test_a_written_free_key_is_never_overwritten(): void {
		diluxone_users_update_option( self::KEY, 0 );
		$this->pro( 1 );

		diluxone_users_colors_theme_carry_over();

		$this->assertSame( 0, (int) diluxone_users_raw_get( self::KEY, null ) );
		$this->assertFalse( diluxone_users_colors_from_theme() );

		diluxone_users_update_option( self::KEY, 1 );
		$this->pro( 0 );

		diluxone_users_colors_theme_carry_over();

		$this->assertSame( 1, (int) diluxone_users_raw_get( self::KEY, null ) );
	}

	public function test_no_pro_option_leaves_the_default(): void {
		diluxone_users_colors_theme_carry_over();

		$this->assertNull( diluxone_users_raw_get( self::KEY, null ), 'nothing written' );
		$this->assertTrue( diluxone_users_colors_from_theme(), 'the new install’s default, the theme’s' );
	}
}
