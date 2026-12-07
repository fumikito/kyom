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
 * 優先度はコアのリビジョン保存（wp_save_post_revision_on_insert, 9）より前の 8。
 * リビジョン保持数の上限があると、コアは今回のリビジョンを作るときに古い版を消すので、その前に基準を読む。
 * 基準は24時間以上前の版しか見ないので、今回の保存分のリビジョンがまだ無くても結果は変わらない。
 *
 * 次の保存は対象外にする。
 * - 下書きなどからの初回公開（公開前の編集は改稿ではない）
 * - タイトルも本文も変わらない保存（カテゴリー変更などで改稿日時が進まないように）
 */
add_action( 'wp_after_insert_post', function ( $post_id, $post, $update, $post_before ) {
	if ( ! $update || ! $post_before || 'post' !== $post->post_type ) {
		return;
	}
	if ( 'publish' !== $post->post_status || 'publish' !== $post_before->post_status ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( $post_before->post_title === $post->post_title && $post_before->post_content === $post->post_content ) {
		return;
	}
	kyom_rewrite_measure( $post, time() );
}, 8, 4 );

/**
 * 改稿メタを登録する（保護メタなので REST には出さない）。
 */
add_action( 'init', function () {
	$metas = [
		'_kyom_rewritten_at'     => [ 'string', __( 'Last rewritten time in GMT (Y-m-d H:i:s).', 'kyom' ) ],
		'_kyom_rewrite_chars'    => [ 'integer', __( 'Number of characters changed by the last rewrite.', 'kyom' ) ],
		'_kyom_rewrite_age'      => [ 'integer', __( 'Days between publication and the last rewrite.', 'kyom' ) ],
		'_kyom_rewrite_baseline' => [ 'integer', __( 'Revision ID the last rewrite was measured against.', 'kyom' ) ],
	];
	foreach ( $metas as $key => list( $type, $description ) ) {
		register_post_meta( 'post', $key, [
			'type'        => $type,
			'description' => $description,
			'single'      => true,
		] );
	}
} );
