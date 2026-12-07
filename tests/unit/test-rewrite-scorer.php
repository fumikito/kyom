<?php
/**
 * RewriteScorer のテスト。
 *
 * @package Kyom
 */

use Fumikito\Kyom\Service\RewriteScorer;
use PHPUnit\Framework\TestCase;

/**
 * 改稿量の測り方が「人間の感覚」と合っているかを確かめる。
 */
class RewriteScorerTest extends TestCase {

	const BODY = <<<'HTML'
<!-- wp:paragraph -->
<p>先日、電子書籍出版社から『ケヴィン・ケリー著作集１』が出ていたのでダウンロードしてみました。これはその雑感です。</p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2>見所</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>ケリーさんはわりと含蓄のある人です。技術系の話題を中心に記事を書いています。</p>
<!-- /wp:paragraph -->
HTML;

	public function test_identical_is_zero() {
		$this->assertSame( 0, RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', self::BODY ) );
	}

	public function test_markup_and_whitespace_only_is_zero() {
		$new = str_replace( [ '<p>', '</p>' ], [ '<p class="has-text-align-left">  ', "</p>\n\n" ], self::BODY );
		$this->assertSame( 0, RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', $new ) );
	}

	public function test_typo_counts_as_one_char() {
		$new = str_replace( '含蓄', '含畜', self::BODY );
		$this->assertSame( 1, RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', $new ) );
	}

	public function test_heading_rename_counts_heading_length() {
		$new   = str_replace( '<h2>見所</h2>', '<h2>ケヴィン・ケリー「千人の忠実なファン」とは</h2>', self::BODY );
		$score = RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', $new );
		// 「見所」(2) を残りの見出し文字に置き換え。おおむね新見出しの長さになる。
		$this->assertGreaterThanOrEqual( 18, $score );
		$this->assertLessThanOrEqual( mb_strlen( 'ケヴィン・ケリー「千人の忠実なファン」とは' ), $score );
	}

	public function test_added_paragraph_counts_its_length() {
		$added = '2026年の答え合わせとして、出版社を経営してみた実感を書いておきます。';
		$new   = self::BODY . "\n<!-- wp:paragraph -->\n<p>{$added}</p>\n<!-- /wp:paragraph -->";
		$this->assertSame( mb_strlen( $added ), RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', $new ) );
	}

	public function test_deleted_sentence_counts_its_length() {
		$removed = '技術系の話題を中心に記事を書いています。';
		$new     = str_replace( $removed, '', self::BODY );
		$this->assertSame( mb_strlen( $removed ), RewriteScorer::score( 'タイトル', self::BODY, 'タイトル', $new ) );
	}

	public function test_title_change_is_counted() {
		$score = RewriteScorer::score(
			'忠実なファンは1000人で足りるか',
			self::BODY,
			'忠実なファンは千人で足りるか',
			self::BODY
		);
		// 「1000」→「千」の置換。max(4,1)=4。
		$this->assertSame( 4, $score );
	}

	public function test_sentences_split_on_punctuation_and_strip_comments() {
		$units = RewriteScorer::sentences( self::BODY );
		$this->assertContains( 'これはその雑感です。', $units );
		$this->assertContains( '見所', $units );
		foreach ( $units as $unit ) {
			$this->assertStringNotContainsString( 'wp:', $unit );
		}
	}

	public function test_huge_change_is_bounded() {
		$old   = '<p>' . str_repeat( 'あ', 3000 ) . '</p>';
		$new   = '<p>' . str_repeat( 'い', 3000 ) . '</p>';
		$this->assertSame( 3000, RewriteScorer::score( '', $old, '', $new ) );
	}

	public function test_inline_markup_is_not_a_rewrite() {
		$long = str_repeat( 'あ', 2100 );
		$this->assertSame( 0, RewriteScorer::score( 'T', "<p>{$long}</p>", 'T', '<p><strong>あ</strong>' . mb_substr( $long, 1 ) . '</p>' ) );
		$new = str_replace( 'ケリーさん', '<a href="https://example.com">ケリーさん</a>', self::BODY );
		$this->assertSame( 0, RewriteScorer::score( 'T', self::BODY, 'T', $new ) );
	}

	public function test_block_boundaries_still_split() {
		$this->assertSame( [ '見所', '一行目', '二行目' ], RewriteScorer::sentences( '<h2>見所</h2><p>一行目<br>二行目</p>' ) );
	}
}
