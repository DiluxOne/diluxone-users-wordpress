<?php
/**
 * An address that may break only where it is joined.
 *
 * The report of open sessions shows IP addresses and e-mail addresses in
 * columns of their own, and a long IPv6 address or a long e-mail cut in the
 * middle of a group of digits or of a name reads as two things. CSS cannot
 * break such a string only at its separators, so
 * `diluxone_users_ui_breakable()` escapes the text and puts a `<wbr>` after
 * each one: `.`, `:`, `@`, `-`, `_` and `+`, and nowhere else.
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class UiBreakableTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once DILUXONE_USERS_DIR . 'includes/admin-ui.php';
	}

	/** The helper's answer, once it is there to be asked. */
	private static function breakable( string $text ): string {
		self::assertTrue( function_exists( 'diluxone_users_ui_breakable' ), 'diluxone_users_ui_breakable() exists' );

		return (string) call_user_func( 'diluxone_users_ui_breakable', $text );
	}

	public function test_a_break_after_each_separator_and_only_there(): void {
		$this->assertSame(
			'2001:<wbr>db8:<wbr>85a3:<wbr>:<wbr>8a2e:<wbr>370:<wbr>7334',
			self::breakable( '2001:db8:85a3::8a2e:370:7334' )
		);
		$this->assertSame(
			'first.<wbr>last+<wbr>tag_<wbr>x-<wbr>y@<wbr>example.<wbr>test',
			self::breakable( 'first.last+tag_x-y@example.test' )
		);
		$this->assertSame( '192.<wbr>0.<wbr>2.<wbr>44', self::breakable( '192.0.2.44' ) );
	}

	public function test_text_with_no_separator_is_only_escaped(): void {
		$this->assertSame( 'localhost', self::breakable( 'localhost' ) );
		$this->assertSame( '', self::breakable( '' ) );
	}

	public function test_what_the_text_carries_is_escaped_and_adds_no_markup(): void {
		$out = self::breakable( '<script>alert("x")</script>&\'' );

		$this->assertStringNotContainsString( '<script', $out );
		$this->assertStringContainsString( '&lt;script&gt;', $out );
		$this->assertStringContainsString( '&quot;', $out );
		$this->assertStringContainsString( '&amp;', $out );
		$this->assertStringContainsString( '&#039;', $out );

		// The only tags in what comes out are the breaks it puts there.
		$this->assertSame( 0, preg_match( '/<(?!wbr>)/', $out ) );
	}

	public function test_no_break_lands_inside_an_entity(): void {
		// `&` becomes `&amp;`, whose `;` is not a separator of the text.
		$this->assertSame( 'a&amp;b.<wbr>c', self::breakable( 'a&b.c' ) );
	}
}
