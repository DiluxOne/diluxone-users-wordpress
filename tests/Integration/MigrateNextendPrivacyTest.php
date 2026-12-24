<?php
/**
 * C13 of #269: the links kept from Nextend Social Login are personal data.
 * WordPress's export of an account holds each one's provider and identifier,
 * and its erasure takes them away.
 */

namespace Tests\Integration;

class MigrateNextendPrivacyTest extends IntegrationTestCase {

	/** @return array<int, array<string, mixed>> The account's export, by group. */
	private function export( int $user ): array {
		$export = diluxone_users_privacy_export( (string) get_userdata( $user )->user_email );

		return array_column( $export['data'], null, 'group_id' );
	}

	public function test_the_export_holds_the_provider_and_the_identifier_and_the_erasure_removes_them(): void {
		$user = $this->make_user();
		update_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', 'graph-id-privacy' );
		update_user_meta( $user, 'diluxone_users_sso_legacy_paypal', 'paypal-id-privacy' );

		$groups = $this->export( $user );

		$this->assertArrayHasKey( 'diluxone-users-legacy', $groups );
		$this->assertEqualsCanonicalizing(
			array(
				array(
					'name'  => 'Microsoft',
					'value' => 'graph-id-privacy',
				),
				array(
					'name'  => 'paypal',
					'value' => 'paypal-id-privacy',
				),
			),
			$groups['diluxone-users-legacy']['data']
		);
		$this->assertArrayNotHasKey( 'diluxone-users-other', $groups, 'explained, so not listed again as data nobody explained' );

		$erased = diluxone_users_privacy_erase( (string) get_userdata( $user )->user_email );

		$this->assertTrue( $erased['items_removed'] );
		$this->assertSame( '', get_user_meta( $user, 'diluxone_users_sso_legacy_microsoft', true ) );
		$this->assertSame( '', get_user_meta( $user, 'diluxone_users_sso_legacy_paypal', true ) );
		$this->assertArrayNotHasKey( 'diluxone-users-legacy', $this->export( $user ) );
	}

	public function test_an_account_with_no_legacy_link_has_no_such_group(): void {
		$this->assertArrayNotHasKey( 'diluxone-users-legacy', $this->export( $this->make_user() ) );
	}
}
