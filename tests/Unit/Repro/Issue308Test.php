<?php
/**
 * Issue #308: two translator comments are not read by WP-CLI 3.0.1.
 *
 * WP-CLI 3.0.1 attaches a `translators:` comment only when it sits right
 * before the gettext call it explains. A comment placed before a ternary's
 * `?` or `:` is lost, and `wp i18n make-pot` warns that the string with a
 * placeholder has no translators comment. The unit sandbox has no WP-CLI, so
 * the rule is checked on the source, token by token.
 */

namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;

class Issue308Test extends TestCase {

	/** Directories of the repository that are not the plugin's source. */
	private const SKIP = array( 'tests', 'vendor', 'node_modules', 'build', '.git', '.dx-central', '.dx-io', 'dist' );

	/**
	 * The plugin's PHP files, relative to its root.
	 *
	 * @return list<string>
	 */
	private static function files(): array {
		$root  = rtrim( DILUXONE_USERS_DIR, '/' ) . '/';
		$files = array();
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
				static function ( \SplFileInfo $file ) use ( $root ): bool {
					if ( $file->isDir() ) {
						$relative = substr( $file->getPathname(), strlen( $root ) );
						return ! in_array( explode( '/', $relative )[0], self::SKIP, true );
					}
					return 'php' === $file->getExtension();
				}
			)
		);
		foreach ( $it as $file ) {
			$files[] = substr( $file->getPathname(), strlen( $root ) );
		}
		sort( $files );
		return $files;
	}

	/**
	 * Every `translators:` comment of a file, with the code token that follows it.
	 *
	 * @return list<array{line: int, next: string, after: string}>
	 */
	private static function comments( string $relative ): array {
		$tokens = token_get_all( (string) file_get_contents( DILUXONE_USERS_DIR . $relative ) );
		$found  = array();
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( false === stripos( $token[1], 'translators:' ) ) {
				continue;
			}
			$code = array();
			for ( $j = $i + 1; $j < $count && count( $code ) < 3; $j++ ) {
				$next = $tokens[ $j ];
				if ( is_array( $next ) && in_array( $next[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					continue;
				}
				$code[] = is_array( $next ) ? $next[1] : $next;
			}
			$found[] = array(
				'line'  => (int) $token[2],
				'next'  => $code[0] ?? '',
				'after' => $code[2] ?? '',
			);
		}
		return $found;
	}

	public function test_no_translators_comment_precedes_a_ternary_branch(): void {
		$wrong = array();
		foreach ( self::files() as $file ) {
			foreach ( self::comments( $file ) as $comment ) {
				if ( in_array( $comment['next'], array( '?', ':' ), true ) ) {
					$wrong[] = $file . ':' . $comment['line'];
				}
			}
		}
		$this->assertSame( array(), $wrong, 'A translators comment before a ternary branch is lost by WP-CLI 3.0.1; move it right before the gettext call.' );
	}

	/**
	 * The two strings that warned, each with the start of its source text.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function strings(): array {
		return array(
			'Site %d'                    => array( 'includes/log.php', "'Site %d'" ),
			'the social sign-in with %s' => array( 'includes/auth-wp-login.php', "'The social network did not confirm your email, so we sent a link to %s." ),
		);
	}

	/**
	 * @dataProvider strings
	 */
	public function test_the_translators_comment_sits_right_before_the_call_that_carries_the_string( string $file, string $start ): void {
		$calls = array();
		foreach ( self::comments( $file ) as $comment ) {
			if ( str_starts_with( $comment['after'], $start ) ) {
				$calls[] = $comment['next'];
			}
		}
		$this->assertSame( array( '__' ), $calls, 'The translators comment of ' . $start . ' must come right before its __() call.' );
	}
}
