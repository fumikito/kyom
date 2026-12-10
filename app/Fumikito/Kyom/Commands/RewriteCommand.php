<?php

namespace Fumikito\Kyom\Commands;

use cli\Table;

/**
 * 改稿（リライト）記録の確認と埋め戻し。
 */
class RewriteCommand extends \WP_CLI_Command {

	/**
	 * リビジョン履歴から過去の改稿を探して記録する。
	 *
	 * ## OPTIONS
	 *
	 * [--post=<post_id>]
	 * : 対象を1記事に絞る。
	 *
	 * [--min-chars=<chars>]
	 * : 一覧に出す下限の文字数。記録の下限（30字）とは別で、表示の絞り込みだけに使う。
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--dry-run]
	 * : 記録せず、拾われる記事を表示するだけ。
	 *
	 * ## EXAMPLES
	 *
	 *     wp kyom-rewrite backfill --dry-run
	 *     wp kyom-rewrite backfill --post=1813
	 *
	 * @param array $args  Command arguments.
	 * @param array $assoc Command options.
	 * @return void
	 */
	public function backfill( $args, $assoc ) {
		$dry_run   = \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$min_chars = (int) ( $assoc['min-chars'] ?? 0 );
		$ids       = isset( $assoc['post'] ) ? [ (int) $assoc['post'] ] : get_posts( [
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );
		$table     = new Table();
		$table->setHeaders( [ 'ID', 'Title', 'Published', 'Rewritten', 'Age(days)', 'Chars' ] );
		$found = 0;
		$total = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$last = kyom_rewrite_find_last( $post );
			if ( ! $last ) {
				continue;
			}
			// 保存時に記録した改稿のほうが新しければ、古い候補で巻き戻さない。
			$recorded = get_post_meta( $post->ID, '_kyom_rewritten_at', true );
			if ( $recorded && strtotime( $recorded . ' UTC' ) >= $last['at'] ) {
				continue;
			}
			++$total;
			if ( ! $dry_run ) {
				kyom_rewrite_record( $post, $last['baseline'], $last['chars'], $last['at'] );
			}
			// --min-chars は一覧の絞り込みだけ。記録は下限（30字）以上すべて行う。
			if ( $last['chars'] < $min_chars ) {
				continue;
			}
			++$found;
			$age = (int) floor( ( $last['at'] - strtotime( $post->post_date_gmt . ' UTC' ) ) / DAY_IN_SECONDS );
			$table->addRow( [
				$post->ID,
				mb_strimwidth( get_the_title( $post ), 0, 40, '…' ),
				mysql2date( 'Y-m-d', $post->post_date ),
				get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $last['at'] ), 'Y-m-d' ),
				$age,
				$last['chars'],
			] );
		}
		$table->display();
		\WP_CLI::success( sprintf( '%d posts %s (%d listed).', $total, $dry_run ? 'would be recorded (dry run)' : 'recorded', $found ) );
	}

	/**
	 * 記録済みの改稿を新しい順に表示する。
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<limit>]
	 * : 件数。
	 * ---
	 * default: 20
	 * ---
	 *
	 * @param array $args  Command arguments.
	 * @param array $assoc Command options.
	 * @return void
	 */
	public function status( $args, $assoc ) {
		$query = new \WP_Query( [
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => (int) $assoc['limit'],
			'ignore_sticky_posts' => true,
			'meta_key'            => '_kyom_rewritten_at',
			'orderby'             => 'meta_value',
			'order'               => 'DESC',
		] );
		$table = new Table();
		$table->setHeaders( [ 'ID', 'Title', 'Rewritten(GMT)', 'Age(days)', 'Chars' ] );
		foreach ( $query->posts as $post ) {
			$table->addRow( [
				$post->ID,
				mb_strimwidth( get_the_title( $post ), 0, 40, '…' ),
				get_post_meta( $post->ID, '_kyom_rewritten_at', true ),
				get_post_meta( $post->ID, '_kyom_rewrite_age', true ),
				get_post_meta( $post->ID, '_kyom_rewrite_chars', true ),
			] );
		}
		$table->display();
	}
}
