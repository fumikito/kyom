<?php
/**
 * WordPress テストライブラリを使わない純粋ユニットテスト用の bootstrap。
 *
 * WordPress 本体のファイル（Text_Diff など）が必要なテストは KYOM_WP_INCLUDES で wp-includes の場所を渡す。
 * 未指定なら、このテーマが置かれている WordPress（wp-content/themes/kyom から3階層上）を探す。
 *
 * @package Kyom
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! getenv( 'KYOM_WP_INCLUDES' ) ) {
	$kyom_wp_includes = dirname( __DIR__, 5 ) . '/wp-includes';
	if ( is_dir( $kyom_wp_includes ) ) {
		putenv( 'KYOM_WP_INCLUDES=' . $kyom_wp_includes );
	}
}
