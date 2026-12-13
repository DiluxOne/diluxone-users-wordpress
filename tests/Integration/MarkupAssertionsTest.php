<?php
/**
 * The markup assertions pass on a rewrite and fail on a loss.
 *
 * `wp_kses()` on WordPress 7.2 writes what it keeps another way than 7.1
 * did: attributes in alphabetical order, `&#038;` as `&#38;`, single quotes
 * as double. Those are the same markup, and an assertion through
 * `MarkupAssertions` passes on both. A removed element, a removed attribute
 * or a changed value is not the same markup, and it fails.
 */

namespace Tests\Integration;

use PHPUnit\Framework\AssertionFailedError;
use Tests\Integration\Support\MarkupAssertions;

class MarkupAssertionsTest extends IntegrationTestCase {

	use MarkupAssertions;

	private const KEPT = '<input type="range" id="f_own" name="f_own" value="7" data-step="2"><a href="https://example.test/?a=1&amp;b=2" class="x">go</a>';

	/** @return array<string, array{0: string}> The same markup, written another way. */
	public static function rewrites(): array {
		return array(
			'attributes reordered'         => array( '<input data-step="2" id="f_own" name="f_own" type="range" value="7"><a class="x" href="https://example.test/?a=1&amp;b=2">go</a>' ),
			'single quotes for double'     => array( "<input type='range' id='f_own' name='f_own' value='7' data-step='2'><a href='https://example.test/?a=1&amp;b=2' class='x'>go</a>" ),
			'&#038; for &amp;'             => array( '<input type="range" id="f_own" name="f_own" value="7" data-step="2"><a href="https://example.test/?a=1&#038;b=2" class="x">go</a>' ),
			'&#38;, reordered, as 7.2 has' => array( '<input data-step="2" id="f_own" name="f_own" type="range" value="7"><a class="x" href="https://example.test/?a=1&#38;b=2">go</a>' ),
			'spaces around a value'        => array( '<input type="range" id=" f_own" name="f_own " value="7" data-step="2"><a href="https://example.test/?a=1&amp;b=2" class="x">go</a>' ),
		);
	}

	/**
	 * @dataProvider rewrites
	 */
	public function test_a_rewrite_is_the_same_markup( string $rewritten ): void {
		$this->assertSameMarkup( self::KEPT, $rewritten );
		$this->assertMarkupContains( '<a href="https://example.test/?a=1&amp;b=2" class="x">go</a>', '<p>' . $rewritten . '</p>' );
		$this->assertHasElement( $rewritten, 'input', array( 'type' => 'range', 'id' => 'f_own', 'name' => 'f_own', 'value' => '7', 'data-step' => '2' ) );
		$this->assertHasElement( $rewritten, 'a', array( 'href' => 'https://example.test/?a=1&b=2' ), 'go' );
	}

	public function test_boolean_attributes_written_either_way_are_the_same(): void {
		$this->assertSameMarkup( "<input type=\"radio\" name=\"n\" value=\"v\" checked='checked'>", '<input checked name="n" type="radio" value="v">' );
		$this->assertHasElement( '<option selected="selected" value="AR">Argentina</option>', 'option', array( 'value' => 'AR', 'selected' => true ), 'Argentina' );
	}

	public function test_what_is_there_and_what_is_not(): void {
		$this->assertNoElement( '<button type="button">x</button>alert(1)', 'script' );
		$this->assertNoHandler( '<button type="button">x</button>' );
		$this->assertMarkupNotContains( '<b>x</b>', '<p><i>x</i></p>' );
		$this->assertSameMarkupAsOneOf( array( '<p>a</p>alert(1)', '<p>a</p>' ), '<p>a</p>' );
	}

	/** @return array<string, array{0: string}> Not the same markup: something was taken out or changed. */
	public static function losses(): array {
		return array(
			'an element removed'   => array( '<input type="range" id="f_own" name="f_own" value="7" data-step="2">' ),
			'an attribute removed' => array( '<input type="range" id="f_own" name="f_own" value="7"><a href="https://example.test/?a=1&amp;b=2" class="x">go</a>' ),
			'a value changed'      => array( '<input type="range" id="f_own" name="f_own" value="8" data-step="2"><a href="https://example.test/?a=1&amp;b=2" class="x">go</a>' ),
			'an attribute added'   => array( '<input type="range" id="f_own" name="f_own" value="7" data-step="2" onclick="x()"><a href="https://example.test/?a=1&amp;b=2" class="x">go</a>' ),
		);
	}

	/**
	 * @dataProvider losses
	 */
	public function test_a_loss_is_not_the_same_markup( string $lost ): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertSameMarkup( self::KEPT, $lost );
	}

	/**
	 * @dataProvider losses
	 */
	public function test_a_loss_is_not_contained( string $lost ): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertMarkupContains( self::KEPT, '<div>' . $lost . '</div>' );
	}

	public function test_an_element_whose_attribute_was_removed_is_not_found(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertHasElement( '<input type="range" id="f_own" name="f_own" value="7">', 'input', array( 'id' => 'f_own', 'data-step' => '2' ) );
	}

	public function test_an_element_whose_value_changed_is_not_found(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertHasElement( '<input type="range" id="f_own" name="f_own" value="8">', 'input', array( 'id' => 'f_own', 'value' => '7' ) );
	}

	public function test_an_element_removed_is_not_found(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertHasElement( '<p>go</p>', 'a', array(), 'go' );
	}

	public function test_an_element_whose_text_changed_is_not_found(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertHasElement( '<a href="#">stay</a>', 'a', array( 'href' => '#' ), 'go' );
	}

	public function test_a_script_left_in_fails(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertNoElement( "<button type='button'>x</button><SCRIPT>alert(1)</SCRIPT>", 'script' );
	}

	public function test_a_handler_left_in_fails_however_it_is_quoted(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertNoHandler( "<b onMouseOver='alert(9)'>x</b>" );
	}

	public function test_a_checked_box_is_found_whatever_the_order(): void {
		$this->expectException( AssertionFailedError::class );

		// Written the 7.2 way, `checked` first: a regex looking for it after
		// the name would find nothing and pass; this does not.
		$this->assertNoElement( '<input checked="checked" name="x" type="checkbox">', 'input', array( 'name' => 'x', 'checked' => true ) );
	}

	public function test_the_script_text_must_be_one_of_the_two(): void {
		$this->expectException( AssertionFailedError::class );

		$this->assertSameMarkupAsOneOf( array( '<p>a</p>alert(1)', '<p>a</p>' ), '<p>b</p>' );
	}
}
