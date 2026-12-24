<?php
/**
 * WP-CLI's table printer, for the stand-in of Support/CoverSignInCli.php: it
 * records the rows a command prints as a table, so a test can read them.
 */

namespace WP_CLI\Utils;

// phpcs:disable Generic.Files.OneObjectStructurePerFile

if ( ! function_exists( __NAMESPACE__ . '\format_items' ) ) {
	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string>|string        $fields
	 */
	function format_items( string $format, array $items, $fields ): void {
		\WP_CLI::$lines[] = array( $format, (string) wp_json_encode( $items ) );
	}
}
