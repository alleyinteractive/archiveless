<?php

use Mantle\Testing\Concerns\Refresh_Database;
use Mantle\Testkit\Test_Case;

class StatusCapabilityTest extends Test_Case {
	use Refresh_Database;

	protected function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	protected function tearDown(): void {
		$_POST = [];
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	public function test_rest_create_requires_publish_capability(): void {
		$this->act_as( 'contributor' );
		$post = get_post( $this->rest_save( '/wp/v2/posts' ) );

		$this->assertSame( 'pending', $post->post_status );
		$this->assertSame( '0000-00-00 00:00:00', $post->post_date_gmt );
		$this->assertSame( '', $post->post_name );

		$this->act_as( 'author' );
		$this->assertSame( 'archiveless', get_post_status( $this->rest_save( '/wp/v2/posts' ) ) );
	}

	public function test_rest_update_requires_publish_capability(): void {
		$post_id = $this->create_post( $this->act_as( 'contributor' ), 'draft' );
		$this->rest_save( "/wp/v2/posts/{$post_id}" );
		$this->assertSame( 'pending', get_post_status( $post_id ) );

		$post_id = $this->create_post( $this->act_as( 'author' ), 'draft' );
		$this->rest_save( "/wp/v2/posts/{$post_id}" );
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );
	}

	public function test_classic_editor_requires_publish_capability(): void {
		$post_id = $this->create_post( $this->act_as( 'contributor' ), 'draft' );
		$this->classic_save( $post_id );
		$this->assertSame( 'pending', get_post_status( $post_id ) );

		$post_id = $this->create_post( $this->act_as( 'author' ), 'draft' );
		$this->classic_save( $post_id );
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );
	}

	public function test_meta_switch_to_publish_requires_publish_capability(): void {
		$post_id = $this->create_post( $this->act_as( 'contributor' ), 'archiveless' );
		update_post_meta( $post_id, 'archiveless', '0' );
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );

		$this->act_as( 'editor' );
		update_post_meta( $post_id, 'archiveless', '1' );
		update_post_meta( $post_id, 'archiveless', '0' );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
	}

	public function test_already_public_post_is_not_unpublished(): void {
		$author_id = $this->act_as( 'contributor' );

		$post_id = $this->create_post( $author_id, 'archiveless' );
		wp_update_post(
			[
				'ID'         => $post_id,
				'post_title' => 'Updated',
			]
		);
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );

		$post_id = $this->create_post( $author_id, 'publish' );
		update_post_meta( $post_id, 'archiveless', '1' );
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );
	}

	public function test_status_can_be_set_without_a_current_user(): void {
		wp_set_current_user( 0 );

		$post_id = wp_insert_post(
			[
				'post_title'  => 'Example',
				'post_status' => 'archiveless',
			]
		);
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );

		$post_id = $this->create_post( 0, 'draft' );
		wp_update_post(
			[
				'ID'          => $post_id,
				'post_status' => 'archiveless',
			]
		);
		$this->assertSame( 'archiveless', get_post_status( $post_id ) );
	}

	private function act_as( string $role ): int {
		$user_id = static::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	private function create_post( int $author_id, string $status ): int {
		$current_user_id = get_current_user_id();
		wp_set_current_user( 0 );

		$post_id = static::factory()->post->create(
			[
				'post_author' => $author_id,
				'post_status' => $status,
			]
		);

		wp_set_current_user( $current_user_id );

		return $post_id;
	}

	private function rest_save( string $route ): int {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params(
			[
				'title'  => 'Example',
				'status' => 'archiveless',
			]
		);

		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error() );

		return $response->get_data()['id'];
	}

	private function classic_save( int $post_id ): void {
		$_POST = [
			'post_ID'     => $post_id,
			'post_type'   => 'post',
			'post_title'  => 'Example',
			'content'     => 'Example',
			'post_status' => 'archiveless',
		];

		edit_post();
	}
}
