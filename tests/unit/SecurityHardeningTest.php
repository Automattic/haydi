<?php
/**
 * Regression tests for small security hardening rules that have no other
 * natural home: strict replaceAll parsing, list_options secret redaction, and
 * uncacheable Haydi REST responses.
 */

use PHPUnit\Framework\TestCase;
use Brain\Monkey;

class SecurityHardeningTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	// -----------------------------------------------------------------------
	// replaceAll must mean the same thing to the approval card and the server
	// -----------------------------------------------------------------------

	/** @dataProvider replace_all_values */
	public function test_replace_all_matches_the_approval_card_rule( mixed $value, bool $expected ): void {
		$this->assertSame( $expected, haydi_is_replace_all( $value ) );
	}

	public static function replace_all_values(): array {
		return array(
			'bool true'     => array( true, true ),
			'int 1'         => array( 1, true ),
			'string 1'      => array( '1', true ),
			'string true'   => array( 'true', true ),
			'bool false'    => array( false, false ),
			'null'          => array( null, false ),
			'string yes'    => array( 'yes', false ),
			'string on'     => array( 'on', false ),
			'string TRUE'   => array( 'TRUE', false ),
			'string True'   => array( 'True', false ),
			'string false'  => array( 'false', false ),
			'int 2'         => array( 2, false ),
			'array'         => array( array( true ), false ),
		);
	}

	// -----------------------------------------------------------------------
	// list_options withholds values that look like credentials
	// -----------------------------------------------------------------------

	/** @dataProvider sensitive_option_names */
	public function test_sensitive_option_names_are_redacted( string $name ): void {
		$this->assertTrue( Haydi_Content_Tool::is_sensitive_option( $name ) );
	}

	public static function sensitive_option_names(): array {
		return array_map(
			static fn( $n ) => array( $n ),
			array(
				'connectors_ai_anthropic_api_key',
				'jetpack_private_options',
				'auth_key',
				'logged_in_salt',
				'nonce_key',
				'wp_mail_smtp_password',
				'stripe_secret',
				'mailchimp_apikey',
				'some_plugin_oauth_token',
				'recovery_keys',
				'license_key',
			)
		);
	}

	/** @dataProvider ordinary_option_names */
	public function test_ordinary_option_names_are_not_redacted( string $name ): void {
		$this->assertFalse( Haydi_Content_Tool::is_sensitive_option( $name ) );
	}

	public static function ordinary_option_names(): array {
		return array_map(
			static fn( $n ) => array( $n ),
			array( 'siteurl', 'blogname', 'active_plugins', 'template', 'permalink_structure', 'haydi_max_tokens' )
		);
	}

	// -----------------------------------------------------------------------
	// Haydi REST responses are never cacheable
	// -----------------------------------------------------------------------

	private function rest_api(): Haydi_Rest_Api {
		return ( new \ReflectionClass( Haydi_Rest_Api::class ) )->newInstanceWithoutConstructor();
	}

	public function test_haydi_rest_responses_get_no_store_headers(): void {
		$request = new WP_REST_Request();
		$request->set_route( '/haydi/v1/files/read' );
		$response = new WP_REST_Response( array( 'content' => 'secret' ) );

		$this->rest_api()->add_no_store_headers( $response, null, $request );

		$headers = $response->get_headers();
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'Authorization', $headers['Vary'] );
	}

	public function test_other_rest_namespaces_are_left_alone(): void {
		$request = new WP_REST_Request();
		$request->set_route( '/wp/v2/posts' );
		$response = new WP_REST_Response( array() );

		$this->rest_api()->add_no_store_headers( $response, null, $request );

		$this->assertSame( array(), $response->get_headers() );
	}
}
