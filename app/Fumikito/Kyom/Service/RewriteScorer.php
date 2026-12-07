<?php

namespace Fumikito\Kyom\Service;

/**
 * 記事の「改稿量」を文字数で測る。
 *
 * 本文を文単位に分けて差分を取り、書き換えられた文だけ文字単位で差分を取り直す。
 * こうすると誤字1文字の修正は「1文字」と数えられ、文まるごと2つ分（旧文＋新文）には膨らまない。
 *
 * 差分エンジンは WordPress がリビジョン比較で使う Text_Diff。WordPress 本体に依存しないよう、
 * 文字列を受け取り整数を返すだけの純粋なクラスにしている（テスト容易性のため）。
 */
class RewriteScorer {

	/**
	 * これを超える文字数の組み合わせは文字単位の差分を取らず、長い方の文字数で近似する。
	 * Text_Diff の native エンジンは最悪 O(N*M) なので、巨大な段落の総入れ替えで保存が詰まらないための安全弁。
	 */
	const CHAR_DIFF_LIMIT = 4000000;

	/**
	 * 文の区切りとみなすブロック要素（正規表現の選択肢）。
	 */
	const BLOCK_TAGS = 'p|div|h[1-6]|li|ul|ol|dl|dt|dd|blockquote|pre|figure|figcaption|table|thead|tbody|tr|td|th|br|hr|section|article|aside|header|footer|details|summary|iframe|img|video|audio';

	/**
	 * 改稿量（変わった文字数）を返す。
	 *
	 * @param string $old_title   旧タイトル。
	 * @param string $old_content 旧本文（ブロックHTMLのままでよい）。
	 * @param string $new_title   新タイトル。
	 * @param string $new_content 新本文。
	 * @return int
	 */
	public static function score( $old_title, $old_content, $new_title, $new_content ) {
		$score  = self::diff_units( self::sentences( $old_content ), self::sentences( $new_content ) );
		$score += self::diff_units( self::sentences( $old_title ), self::sentences( $new_title ) );
		return $score;
	}

	/**
	 * 本文を正規化して文の配列にする。
	 *
	 * ブロックコメントを落とし、段落などブロック要素の境界・改行・句点（。！？!?）で区切る。
	 * 強調やリンクなどのインライン要素は区切りにせず取り除く（装飾だけの変更を改稿とみなさないため）。
	 * 空白の違いも改稿とみなさない。
	 *
	 * @param string $html 本文。
	 * @return string[]
	 */
	public static function sentences( $html ) {
		$text = preg_replace( '/<!--.*?-->/su', '', (string) $html );
		$text = preg_replace( '#</?(?:' . self::BLOCK_TAGS . ')\b[^>]*>#iu', "\n", $text );
		$text = preg_replace( '/<[^>]+>/u', '', $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// 句点の直後で改行を入れて、改行で割る。
		$text  = preg_replace( '/([。！？!?])/u', "$1\n", $text );
		$units = [];
		foreach ( preg_split( '/\R/u', $text ) as $line ) {
			$line = trim( preg_replace( '/[\s　]+/u', ' ', $line ) );
			if ( '' !== $line ) {
				$units[] = $line;
			}
		}
		return $units;
	}

	/**
	 * 文の配列同士の差分を文字数で返す。
	 *
	 * @param string[] $from 旧。
	 * @param string[] $to   新。
	 * @return int
	 */
	protected static function diff_units( array $from, array $to ) {
		if ( $from === $to ) {
			return 0;
		}
		$score = 0;
		foreach ( self::ops( $from, $to ) as $op ) {
			$orig  = $op->orig ? implode( '', $op->orig ) : '';
			$final = $op->final ? implode( '', $op->final ) : '';
			switch ( true ) {
				case $op instanceof \Text_Diff_Op_copy:
					break;
				case $op instanceof \Text_Diff_Op_change:
					$score += self::diff_chars( $orig, $final );
					break;
				default:
					// add / delete はまるごと数える。
					$score += mb_strlen( $orig . $final );
					break;
			}
		}
		return $score;
	}

	/**
	 * 書き換えられた文の塊を文字単位で比べる。
	 *
	 * add と delete は max を取る（1文字の置換を「削除1＋追加1＝2」と数えないため）。
	 *
	 * @param string $orig  旧。
	 * @param string $final 新。
	 * @return int
	 */
	protected static function diff_chars( $orig, $final ) {
		$a = mb_str_split( $orig );
		$b = mb_str_split( $final );
		if ( count( $a ) * count( $b ) > self::CHAR_DIFF_LIMIT ) {
			return max( count( $a ), count( $b ) );
		}
		$score = 0;
		foreach ( self::ops( $a, $b ) as $op ) {
			if ( $op instanceof \Text_Diff_Op_copy ) {
				continue;
			}
			$score += max( count( $op->orig ?: [] ), count( $op->final ?: [] ) );
		}
		return $score;
	}

	/**
	 * Text_Diff を呼ぶ。
	 *
	 * @param string[] $from 旧。
	 * @param string[] $to   新。
	 * @return \Text_Diff_Op[]
	 */
	protected static function ops( array $from, array $to ) {
		self::load_text_diff();
		$diff = new \Text_Diff( 'native', [ $from, $to ] );
		return $diff->getDiff();
	}

	/**
	 * WordPress 同梱の Text_Diff を読み込む。
	 *
	 * @return void
	 */
	protected static function load_text_diff() {
		if ( class_exists( 'Text_Diff', false ) ) {
			return;
		}
		if ( defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
			// コアのローダーを使う。Text_Diff だけ先に読むと、後で wp_text_diff() がレンダラーを読み損ねて落ちる。
			require_once ABSPATH . WPINC . '/wp-diff.php';
			return;
		}
		// ユニットテスト（WordPress なし）。エンジンは Text_Diff が自分で読み込む。
		require_once getenv( 'KYOM_WP_INCLUDES' ) . '/Text/Diff.php';
	}
}
