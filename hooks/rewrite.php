<?php
/**
 * 改稿（リライト）を保存時に記録する。
 *
 * 計算は functions/rewrite.php。ここではフックへの接続とメタの登録だけを行う。
 *
 * @package kyom
 */

/**
 * 公開済み投稿の保存後に改稿量を測る。
 *
 * wp_after_insert_post はリビジョン作成（post_updated）の後に走るので、
 * 基準リビジョンの探索に今回の保存分が混ざることはない（24時間以上前のものしか見ない）。
 */
add_action( 'wp_after_insert_post', function ( $post_id, $post, $update ) {
	if ( ! $update || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	kyom_rewrite_measure( $post, time() );
}, 10, 3 );

/**
 * 改稿メタを登録する（保護メタなので REST には出さない）。
 */
add_action( 'init', function () {
	$metas = [
		'_kyom_rewritten_at'  => [ 'string', __( 'Last rewritten time in GMT (Y-m-d H:i:s).', 'kyom' ) ],
		'_kyom_rewrite_chars' => [ 'integer', __( 'Number of characters changed by the last rewrite.', 'kyom' ) ],
		'_kyom_rewrite_age'   => [ 'integer', __( 'Days between publication and the last rewrite.', 'kyom' ) ],
	];
	foreach ( $metas as $key => list( $type, $description ) ) {
		register_post_meta( 'post', $key, [
			'type'        => $type,
			'description' => $description,
			'single'      => true,
		] );
	}
} );
