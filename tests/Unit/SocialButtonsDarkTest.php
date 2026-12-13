<?php
/**
 * The Google and Microsoft buttons on a dark page: each brand's own dark
 * variant, read from the stylesheet.
 *
 * The page is dark when the measurer says so on <html>
 * (`data-diluxone-users-scheme="dark"`); the light variant, the other styles
 * and the other providers are left as they are.
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class SocialButtonsDarkTest extends TestCase {

	private const DARK = '[data-diluxone-users-scheme="dark"] .diluxone-users-socials--brand .diluxone-users-social--';

	/** The stylesheet without its comments, every run of white space one space. */
	private static function css(): string {
		$css = (string) file_get_contents( DILUXONE_USERS_DIR . 'assets/diluxone-users-social.css' );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		return (string) preg_replace( '/\s+/', ' ', $css );
	}

	/**
	 * The declarations of the rule whose selector list holds exactly this
	 * selector, by property.
	 *
	 * @return array<string, string>
	 */
	private static function rule( string $selector ): array {
		preg_match_all( '/([^{}]+)\{([^}]*)\}/', self::css(), $rules, PREG_SET_ORDER );

		foreach ( $rules as $rule ) {
			$selectors = array_map( 'trim', explode( ',', $rule[1] ) );

			if ( ! in_array( $selector, $selectors, true ) ) {
				continue;
			}

			$out = array();
			foreach ( array_filter( array_map( 'trim', explode( ';', $rule[2] ) ) ) as $declaration ) {
				[ $name, $value ] = array_map( 'trim', explode( ':', $declaration, 2 ) );
				$out[ strtolower( $name ) ] = strtolower( $value );
			}

			return $out;
		}

		self::fail( "No rule for {$selector}" );
	}

	public function test_c1_google_on_a_dark_page_is_googles_dark_button(): void {
		$rule = self::rule( self::DARK . 'google' );

		$this->assertSame( '#131314', $rule['background'] ?? '', 'the fill' );
		$this->assertSame( '#e3e3e3', $rule['color'] ?? '', 'the text' );
		$this->assertSame( '#8e918f', $rule['border-color'] ?? '', 'the stroke' );
		$this->assertSame( '1px', $rule['border-width'] ?? '', 'a 1px stroke' );
	}

	public function test_c1_microsoft_on_a_dark_page_is_microsofts_dark_button(): void {
		$rule = self::rule( self::DARK . 'microsoft' );

		$this->assertSame( '#2f2f2f', $rule['background'] ?? '', 'the fill' );
		$this->assertSame( '#ffffff', $rule['color'] ?? '', 'the text' );
		$this->assertSame( 'transparent', $rule['border-color'] ?? '', 'no stroke' );
	}

	public function test_c1_on_a_dark_page_the_hover_is_a_lighter_fill_of_the_same_variant(): void {
		$google    = self::rule( self::DARK . 'google:hover' );
		$microsoft = self::rule( self::DARK . 'microsoft:hover' );

		$this->assertSame( '#1e1f20', $google['background'] ?? '' );
		$this->assertSame( '#e3e3e3', $google['color'] ?? '' );
		$this->assertSame( '#3a3a3a', $microsoft['background'] ?? '' );
		$this->assertSame( '#ffffff', $microsoft['color'] ?? '' );
	}

	public function test_the_light_variant_stays_as_it_was(): void {
		$rule = self::rule( '.diluxone-users-socials--brand .diluxone-users-social--google' );

		$this->assertSame( '#fff', $rule['background'] ?? '' );
		$this->assertSame( '#dadce0', $rule['border-color'] ?? '' );
		$this->assertSame( '#3c4043', $rule['color'] ?? '' );
		$this->assertSame( $rule, self::rule( '.diluxone-users-socials--brand .diluxone-users-social--microsoft' ) );
	}

	public function test_dark_is_never_the_stylesheets_own_guess(): void {
		$this->assertStringNotContainsString( 'prefers-color-scheme', self::css() );
	}
}
