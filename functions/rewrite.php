<?php
/**
 * 改稿（リライト）の記録まわりの関数。
 *
 * 保存のたびに「24時間以上前の最新リビジョン」と今の内容を比べ、変わった文字数をメタに記録する。
 * 同じ日に何度保存しても比較の基準は書き直す前に固定されるので、変更量が積み上がる。
 * 並べ替え・絞り込みは kyom/recent ブロック（orderBy=rewritten）が担う。
 *
 * @package kyom
 */

use Fumikito\Kyom\Service\RewriteScorer;

/**
 * これ未満の変更は改稿として記録しない（誤字修正で過去の改稿記録を上書きしないため）。
 */
const KYOM_REWRITE_FLOOR = 30;

/**
 * 改稿の比較基準とする「書き直す前」の区切り（秒）。
 */
const KYOM_REWRITE_SESSION_GAP = DAY_IN_SECONDS;

/**
 * 改稿の比較基準となるリビジョンを返す。
 *
 * @param int $post_id 投稿ID。
 * @param int $now     基準時刻（UNIXタイム）。
 * @return WP_Post|null
 */
function kyom_rewrite_baseline( $post_id, $now ) {
	$revisions = wp_get_post_revisions( $post_id, [
		'orderby' => 'date ID',
		'order'   => 'DESC',
	] );
	foreach ( $revisions as $revision ) {
		if ( wp_is_post_autosave( $revision ) ) {
			continue;
		}
		if ( strtotime( $revision->post_modified_gmt . ' UTC' ) <= $now - KYOM_REWRITE_SESSION_GAP ) {
			return $revision;
		}
	}
	return null;
}

/**
 * 改稿記録を書き込む（または消す）。
 *
 * @param WP_Post $post     投稿。
 * @param WP_Post $baseline 比較基準のリビジョン。
 * @param int     $chars    変わった文字数。
 * @param int     $now      改稿時刻（UNIXタイム）。
 * @return bool 記録したら true。
 */
function kyom_rewrite_record( WP_Post $post, WP_Post $baseline, $chars, $now ) {
	if ( $chars < KYOM_REWRITE_FLOOR ) {
		// この編集セッション内で一度記録したが、差し戻して下限を割った場合は記録を消す。
		// 同じ基準リビジョンから作った記録のときだけ（別の基準なら過去の改稿なので残す）。
		if ( (int) get_post_meta( $post->ID, '_kyom_rewrite_baseline', true ) === (int) $baseline->ID ) {
			kyom_rewrite_clear( $post->ID );
		}
		return false;
	}
	$published = strtotime( $post->post_date_gmt . ' UTC' );
	update_post_meta( $post->ID, '_kyom_rewritten_at', gmdate( 'Y-m-d H:i:s', $now ) );
	update_post_meta( $post->ID, '_kyom_rewrite_chars', (int) $chars );
	update_post_meta( $post->ID, '_kyom_rewrite_age', max( 0, (int) floor( ( $now - $published ) / DAY_IN_SECONDS ) ) );
	update_post_meta( $post->ID, '_kyom_rewrite_baseline', (int) $baseline->ID );
	return true;
}

/**
 * 改稿記録を消す。
 *
 * @param int $post_id 投稿ID。
 * @return void
 */
function kyom_rewrite_clear( $post_id ) {
	foreach ( [ '_kyom_rewritten_at', '_kyom_rewrite_chars', '_kyom_rewrite_age', '_kyom_rewrite_baseline' ] as $key ) {
		delete_post_meta( $post_id, $key );
	}
}

/**
 * 投稿の現在の内容を基準リビジョンと比べ、改稿量を記録する。
 *
 * @param WP_Post $post 投稿。
 * @param int     $now  基準時刻（UNIXタイム）。
 * @return int|null 変わった文字数。基準がなければ null。
 */
function kyom_rewrite_measure( WP_Post $post, $now ) {
	$baseline = kyom_rewrite_baseline( $post->ID, $now );
	if ( ! $baseline ) {
		return null;
	}
	$chars = RewriteScorer::score( $baseline->post_title, $baseline->post_content, $post->post_title, $post->post_content );
	kyom_rewrite_record( $post, $baseline, $chars, $now );
	return $chars;
}

/**
 * リビジョン履歴をさかのぼり、最後の改稿を探す（過去分の埋め戻し用）。
 *
 * リビジョンを24時間以上の空白で「編集セッション」に区切り、新しいセッションから順に
 * 「直前のセッションの最終版 → このセッションの最終版」の差分を測る。下限を超えた最初のものが最新の改稿。
 *
 * @param WP_Post $post 投稿。
 * @return array{at:int, chars:int, baseline:WP_Post}|null
 */
function kyom_rewrite_find_last( WP_Post $post ) {
	$revisions = wp_get_post_revisions( $post->ID, [
		'orderby' => 'date ID',
		'order'   => 'ASC',
	] );
	$revisions = array_values( array_filter( $revisions, function ( $revision ) {
		return ! wp_is_post_autosave( $revision );
	} ) );
	// 各セッションの最終版を集める。
	$sessions = [];
	foreach ( $revisions as $revision ) {
		$time = strtotime( $revision->post_modified_gmt . ' UTC' );
		$last = end( $sessions );
		if ( $last && $time - $last['time'] < KYOM_REWRITE_SESSION_GAP ) {
			$sessions[ count( $sessions ) - 1 ]['time']     = $time;
			$sessions[ count( $sessions ) - 1 ]['revision'] = $revision;
		} else {
			$sessions[] = [
				'start'    => $time,
				'time'     => $time,
				'revision' => $revision,
			];
		}
	}
	$published = strtotime( $post->post_date_gmt . ' UTC' );
	for ( $i = count( $sessions ) - 1; $i > 0; $i-- ) {
		if ( $sessions[ $i ]['start'] <= $published ) {
			// 公開前から続くセッション以前は改稿ではない（公開前の版は比較元にだけ使う）。
			break;
		}
		$before = $sessions[ $i - 1 ]['revision'];
		$after  = $sessions[ $i ]['revision'];
		$chars  = RewriteScorer::score( $before->post_title, $before->post_content, $after->post_title, $after->post_content );
		if ( $chars >= KYOM_REWRITE_FLOOR ) {
			return [
				'at'       => $sessions[ $i ]['time'],
				'chars'    => $chars,
				'baseline' => $before,
			];
		}
	}
	return null;
}
