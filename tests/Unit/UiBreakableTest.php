<?php
/**
 * `diluxone_users_ui_breakable()`: a long IP or e-mail that may wrap only
 * at its separators (#288).
 *
 * The text is escaped first and a `<wbr>` goes after each separator (`.`,
 * `:`, `@`, `-`, `_`, `+`), and only there: no input can add markup, and a
 * run between two separators never has a place to break.
 */

namespace Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class UiBreakableTest extends TestCase {

	use ResetsWpStubs;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		require_once DILUXONE_USERS_DIR . 'includes/admin-ui.php';
		$this->assertTrue( function_exists( 'diluxone_users_ui_breakable' ), 'the helper is there' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_an_ipv6_address_may_break_after_each_colon_and_nowhere_else(): void {
		$this->assertSame(
			'2001:<wbr>db8:<wbr>85a3:<wbr>0:<wbr>0:<wbr>8a2e:<wbr>370:<wbr>7334',
			diluxone_users_ui_breakable( '2001:db8:85a3:0:0:8a2e:370:7334' )
		);
	}

	public function test_an_ipv4_address_may_break_after_each_dot(): void {
		$this->assertSame( '192.<wbr>0.<wbr>2.<wbr>44', diluxone_users_ui_breakable( '192.0.2.44' ) );
	}

	public function test_an_e_mail_may_break_after_every_separator(): void {
		$this->assertSame(
			'first_<wbr>name+<wbr>tag-<wbr>long@<wbr>mail.<wbr>example.<wbr>com',
			diluxone_users_ui_breakable( 'first_name+tag-long@mail.example.com' )
		);
	}

	public function test_text_with_no_separator_comes_back_as_it_was(): void {
		$this->assertSame( 'localhost', diluxone_users_ui_breakable( 'localhost' ) );
		$this->assertSame( '', diluxone_users_ui_breakable( '' ) );
	}

	public function test_markup_in_the_text_comes_out_escaped_and_only_wbr_is_added(): void {
		$out = diluxone_users_ui_breakable( '<script>alert("x")</script>&a@b' );

		$this->assertStringNotContainsString( '<script', $out );
		$this->assertStringNotContainsString( '"', $out );
		$this->assertStringContainsString( '&lt;script&gt;', $out );
		$this->assertStringContainsString( '&amp;', $out );
		$this->assertSame( '', preg_replace( '/<wbr>/', '', (string) preg_replace( '/[^<>]/', '', $out ) ), 'no tag but <wbr>' );
		$this->assertSame( 1, substr_count( $out, '<wbr>' ), 'one break, after the @' );
		$this->assertStringContainsString( '@<wbr>b', $out );
	}

	public function test_the_text_shown_is_the_same_text(): void {
		$text = 'someone.with-a_very+long@sub.domain.example.org';

		$this->assertSame( $text, str_replace( '<wbr>', '', diluxone_users_ui_breakable( $text ) ) );
	}
}
