<?php
/**
 * C1 of #269: the box on Maintenance › Tools and the notice on Overview,
 * drawn on a site whose Nextend table has links, with the links and people
 * per provider and what will happen to them; and neither of the two on a
 * site with no table or an empty one.
 */

namespace Tests\Integration;

use Tests\Integration\Support\CoverAdminSupport;
use Tests\Integration\Support\NextendFixture;

class MigrateNextendScreenTest extends IntegrationTestCase {

	use CoverAdminSupport;

	protected function setUp(): void {
		parent::setUp();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	protected function tearDown(): void {
		NextendFixture::drop();
		$this->cover_admin_reset();
		parent::tearDown();
	}

	/** Two people on Google, one of them on LinkedIn too, one on Microsoft. */
	private function a_site_from_nextend(): void {
		$ada   = $this->make_user();
		$grace = $this->make_user();

		NextendFixture::create();
		NextendFixture::link( $ada, 'google', 'g-ada' );
		NextendFixture::link( $grace, 'google', 'g-grace' );
		NextendFixture::link( $ada, 'linkedin', 'li-ada' );
		NextendFixture::link( $grace, 'microsoft', 'ms-grace' );
	}

	private function tools(): string {
		return $this->draw( 'diluxone_users_screen_tools_boxes' );
	}

	private function overview(): string {
		return $this->draw( 'diluxone_users_nextend_home_notice' );
	}

	/** The row of one provider in the box's table, as text. */
	private function row( string $html, string $provider ): string {
		$this->assertSame( 1, preg_match( '#<tr data-provider="' . $provider . '">(.*?)</tr>#s', $html, $found ), $provider . ': a row' );

		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( '</td>', ' </td>', $found[1] ) ) ) );
	}

	public function test_the_box_and_the_notice_are_there_with_each_provider_s_links_and_people(): void {
		$this->a_site_from_nextend();
		$this->the_admin();

		$notice = $this->overview();
		$this->assertStringContainsString( 'data-diluxone-users-nextend-notice', $notice );
		$this->assertStringContainsString( esc_url( diluxone_users_nextend_tools_url() ), $notice, 'it links to the box' );

		$box = $this->tools();
		$this->assertStringContainsString( 'Move from Nextend Social Login', $box );
		$this->assertStringContainsString( 'Try it without changing anything', $box );
		$this->assertSame( 'Google 2 2 Work now', $this->row( $box, 'google' ) );
		$this->assertSame( 'LinkedIn 1 1 Work with Users+ Pro', $this->row( $box, 'linkedin' ) );
		$this->assertSame( 'Microsoft 1 1 Work from the first sign-in', $this->row( $box, 'microsoft' ) );
		$this->assertStringContainsString( 'name="credentials"', $box, 'the ticks are offered to whoever may use them' );
		$this->assertStringContainsString( 'name="settings"', $box );
	}

	public function test_a_provider_users_plus_does_not_know_is_kept(): void {
		NextendFixture::create();
		NextendFixture::link( $this->make_user(), 'paypal', 'pp-1' );
		$this->the_admin();

		$this->assertSame( 'paypal 1 1 Kept', $this->row( $this->tools(), 'paypal' ) );
	}

	public function test_a_dismissed_notice_stays_away_for_that_person_only(): void {
		$this->a_site_from_nextend();
		$admin = $this->the_admin();
		update_user_meta( $admin, 'diluxone_users_nextend_dismissed', 1 );

		$this->assertSame( '', $this->overview() );
		$this->assertStringContainsString( 'Move from Nextend Social Login', $this->tools(), 'the box stays' );

		$this->the_admin();
		$this->assertStringContainsString( 'data-diluxone-users-nextend-notice', $this->overview(), 'another administrator still sees it' );
	}

	public function test_dismissing_needs_the_nonce(): void {
		$this->a_site_from_nextend();
		$admin = $this->the_admin();

		$_REQUEST['_wpnonce'] = 'nope';
		$this->expectDie( 'diluxone_users_nextend_dismiss' );
		$this->assertSame( '', get_user_meta( $admin, 'diluxone_users_nextend_dismissed', true ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'diluxone_users_nextend_dismiss' );
		$this->expectRedirect( 'diluxone_users_nextend_dismiss' );
		$this->assertSame( '1', get_user_meta( $admin, 'diluxone_users_nextend_dismissed', true ) );
	}

	public function test_with_no_table_neither_is_drawn(): void {
		NextendFixture::drop_table();
		$this->the_admin();

		$this->assertSame( '', $this->overview() );
		$this->assertStringNotContainsString( 'Nextend', $this->tools() );
	}

	public function test_with_an_empty_table_neither_is_drawn(): void {
		NextendFixture::create();
		$this->the_admin();

		$this->assertSame( '', $this->overview() );
		$this->assertStringNotContainsString( 'Nextend', $this->tools() );
	}

	public function test_somebody_who_may_not_use_tools_sees_neither(): void {
		$this->a_site_from_nextend();
		wp_set_current_user( $this->make_user( 'editor' ) );

		$this->assertSame( '', $this->overview() );
		$this->assertSame( '', $this->draw( 'diluxone_users_nextend_box' ) );
	}

	public function test_on_a_network_a_site_administrator_is_not_offered_the_network_s_ticks(): void {
		$this->network_only( 'test_the_box_and_the_notice_are_there_with_each_provider_s_links_and_people' );
		$this->a_site_from_nextend();
		$this->site_admin();

		$box = $this->draw( 'diluxone_users_nextend_box' );
		$this->assertStringContainsString( 'Move from Nextend Social Login', $box );
		$this->assertStringNotContainsString( 'name="credentials"', $box );
		$this->assertStringNotContainsString( 'name="settings"', $box );
	}
}
