<?php
/**
 * Assertions on what markup means, not on the bytes that spell it.
 *
 * `wp_kses()` rewrites what it keeps, and how changes between versions of
 * WordPress: 7.2 puts the attributes in alphabetical order, writes `&#038;`
 * as `&#38;`, `checked='checked'` as `checked="checked"`, and drops the text
 * of a `<script>` it removes. A test that compares strings fails on those
 * though nothing was lost. These parse both sides the way a browser would,
 * put every element's attributes in one order and trim their values, so a
 * rewrite passes and a removed element, a removed attribute or a changed
 * value still fails.
 */

namespace Tests\Integration\Support;

trait MarkupAssertions {

	/**
	 * The fragment parsed, inside a root element of its own.
	 *
	 * @return array{0: \DOMDocument, 1: \DOMElement}
	 */
	protected static function markup_root( string $html ): array {
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><div id="du-markup-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$root = null;

		foreach ( $dom->childNodes as $node ) {
			if ( $node instanceof \DOMElement && 'du-markup-root' === $node->getAttribute( 'id' ) ) {
				$root = $node;
				break;
			}
		}

		if ( null === $root ) {
			throw new \RuntimeException( 'The markup could not be parsed.' );
		}

		foreach ( iterator_to_array( $root->getElementsByTagName( '*' ) ) as $element ) {
			if ( ! $element instanceof \DOMElement ) {
				continue;
			}

			$attributes = array();

			foreach ( iterator_to_array( $element->attributes ?? array() ) as $attribute ) {
				$attributes[ strtolower( $attribute->name ) ] = trim( (string) $attribute->value );
			}

			foreach ( array_keys( $attributes ) as $name ) {
				$element->removeAttribute( $name );
			}

			ksort( $attributes, SORT_STRING );

			foreach ( $attributes as $name => $value ) {
				$element->setAttribute( $name, $value );
			}
		}

		return array( $dom, $root );
	}

	/** The fragment written back one way: attributes in alphabetical order, values trimmed, quoting and entities as libxml writes them. */
	protected static function canonical_markup( string $html ): string {
		list( $dom, $root ) = self::markup_root( $html );

		$out = '';

		foreach ( $root->childNodes as $node ) {
			$out .= (string) $dom->saveHTML( $node );
		}

		return $out;
	}

	/** The two are the same markup. */
	public function assertSameMarkup( string $expected, string $actual, string $message = '' ): void {
		$this->assertSame( self::canonical_markup( $expected ), self::canonical_markup( $actual ), $message );
	}

	/**
	 * The markup is one of these. For what versions of WordPress differ on
	 * and both are safe: the text of a removed `<script>`, kept as inert text
	 * up to 7.1 and dropped from 7.2.
	 *
	 * @param string[] $expected
	 */
	public function assertSameMarkupAsOneOf( array $expected, string $actual, string $message = '' ): void {
		$this->assertContains( self::canonical_markup( $actual ), array_map( static fn( string $html ): string => self::canonical_markup( $html ), $expected ), $message );
	}

	/** The fragment, whole, is part of the markup. */
	public function assertMarkupContains( string $fragment, string $html, string $message = '' ): void {
		$this->assertStringContainsString( self::canonical_markup( $fragment ), self::canonical_markup( $html ), $message );
	}

	/** The fragment, whole, is not part of the markup. */
	public function assertMarkupNotContains( string $fragment, string $html, string $message = '' ): void {
		$this->assertStringNotContainsString( self::canonical_markup( $fragment ), self::canonical_markup( $html ), $message );
	}

	/**
	 * The elements named `$tag` carrying each of these attributes with exactly
	 * this value (`true`: present, whatever its value), and this text when
	 * one is given (trimmed, its spaces collapsed).
	 *
	 * @param array<string, string|true> $attributes
	 * @return \DOMElement[]
	 */
	protected static function markup_elements( string $html, string $tag, array $attributes = array(), ?string $text = null ): array {
		list( , $root ) = self::markup_root( $html );

		$found = array();

		foreach ( iterator_to_array( $root->getElementsByTagName( strtolower( $tag ) ) ) as $element ) {
			if ( ! $element instanceof \DOMElement ) {
				continue;
			}

			foreach ( $attributes as $name => $value ) {
				$name = strtolower( $name );

				if ( ! $element->hasAttribute( $name ) ) {
					continue 2;
				}

				if ( true !== $value && trim( (string) $value ) !== $element->getAttribute( $name ) ) {
					continue 2;
				}
			}

			if ( null !== $text && self::markup_text( $text ) !== self::markup_text( $element->textContent ) ) {
				continue;
			}

			$found[] = $element;
		}

		return $found;
	}

	/** Text as it reads: trimmed, every run of white space one space. */
	protected static function markup_text( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * There is an element named `$tag` with each of these attributes and
	 * exactly their values (and this text, when given).
	 *
	 * @param array<string, string|true> $attributes
	 */
	public function assertHasElement( string $html, string $tag, array $attributes = array(), ?string $text = null, string $message = '' ): \DOMElement {
		$found = self::markup_elements( $html, $tag, $attributes, $text );

		$what = '<' . $tag;

		foreach ( $attributes as $name => $value ) {
			$what .= ' ' . $name . ( true === $value ? '' : '="' . $value . '"' );
		}

		$what .= '>' . ( null === $text ? '' : $text );

		$this->assertNotEmpty( $found, ( '' === $message ? '' : $message . "\n" ) . 'No element ' . $what . ' in ' . substr( self::canonical_markup( $html ), 0, 2000 ) );

		return $found[0];
	}

	/**
	 * There is no element named `$tag` with these attributes (any, with none
	 * given).
	 *
	 * @param array<string, string|true> $attributes
	 */
	public function assertNoElement( string $html, string $tag, array $attributes = array(), string $message = '' ): void {
		$this->assertSame( array(), array_map( static fn( \DOMElement $element ): string => (string) $element->ownerDocument?->saveHTML( $element ), self::markup_elements( $html, $tag, $attributes ) ), '' === $message ? 'An element <' . $tag . '> is there' : $message );
	}

	/** No element carries an attribute whose name starts with `on`: no handler. */
	public function assertNoHandler( string $html, string $message = '' ): void {
		list( , $root ) = self::markup_root( $html );

		$handlers = array();

		foreach ( iterator_to_array( $root->getElementsByTagName( '*' ) ) as $element ) {
			if ( $element instanceof \DOMElement ) {
				foreach ( iterator_to_array( $element->attributes ?? array() ) as $attribute ) {
					if ( 0 === strpos( strtolower( $attribute->name ), 'on' ) ) {
						$handlers[] = $element->tagName . ' ' . $attribute->name;
					}
				}
			}
		}

		$this->assertSame( array(), $handlers, '' === $message ? 'A handler is there' : $message );
	}
}
