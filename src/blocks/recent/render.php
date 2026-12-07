<?php
/**
 * Recent Posts block rendering
 *
 * @package kyom
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

$title         = $attributes['title'] ?? __( 'Recent Posts', 'kyom' );
$category      = $attributes['category'] ?? '';
$tag           = $attributes['tag'] ?? '';
$ignore_sticky = $attributes['ignoreStickyPosts'] ?? false;
$is_rewritten  = 'rewritten' === ( $attributes['orderBy'] ?? 'date' );

$args = [
	'post_type'           => 'post',
	'post_status'         => 'publish',
	'cat'                 => $category,
	'posts_per_page'      => 5,
	// スティッキーの先頭固定はカテゴリ/タグ未指定（is_home 扱い）のときだけ発動する。
	'ignore_sticky_posts' => (bool) $ignore_sticky,
];
// タグはスラッグ指定（ターム ID は DB 間でズレるため）。
if ( $tag ) {
	$args['tag'] = $tag;
}
// 改稿順: 保存時に記録した改稿メタ（hooks/rewrite.php）を閾値で絞り、改稿日時の新しい順に並べる。
if ( $is_rewritten ) {
	$args['ignore_sticky_posts'] = true;
	$args['meta_query']          = [
		'rewritten' => [
			'key'     => '_kyom_rewritten_at',
			'compare' => 'EXISTS',
		],
		[
			'key'     => '_kyom_rewrite_chars',
			'value'   => max( 0, (int) ( $attributes['minChars'] ?? 100 ) ),
			'compare' => '>=',
			'type'    => 'NUMERIC',
		],
		[
			'key'     => '_kyom_rewrite_age',
			'value'   => max( 0, (int) ( $attributes['minAgeDays'] ?? 90 ) ),
			'compare' => '>=',
			'type'    => 'NUMERIC',
		],
	];
	$args['orderby']             = [ 'rewritten' => 'DESC' ];
}

$query = new WP_Query( $args );

if ( ! $query->have_posts() ) {
	return sprintf( '<div class="uk-alert uk-alert-muted">%s</div>', esc_html__( 'No post found.', 'kyom' ) );
}
?>
<div class="recent-wide">
	<h2 class="recent-wide-title uk-text-center">
		<?php echo esc_html( $title ); ?>
	</h2>
	<div class="recent-wide-list uk-container">
		<div class="recent-wide-list-column">
			<?php $query->the_post(); ?>
			<div class="recent-wide-item-large">
				<?php get_template_part( 'template-parts/loop', 'recent-card' ); ?>
			</div>
		</div>
		<div class="recent-wide-list-column">
			<div class="recent-wide-grid">
			<?php
			$counter = 0;
			if ( $query->have_posts() ) :
				?>
				<?php
				while ( $query->have_posts() ) :
					$query->the_post();
					++$counter;
					?>
				<div class="recent-wide-item">
					<?php get_template_part( 'template-parts/loop', 'recent-card' ); ?>
				</div>
					<?php
					if ( 4 === $counter ) {
						break;
					}
					endwhile;
				?>
			<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	// 投稿ページへのボタンは新着順の一覧なので、改稿順のときは出さない。
	$page = $is_rewritten ? null : get_post( get_option( 'page_for_posts' ) );
	if ( $page ) :
		?>
		<div class="recent-wide-link uk-text-center uk-margin">
			<a href="<?php echo esc_url( get_permalink( $page ) ); ?>" class="uk-button uk-button-primary uk-button-large"><?php echo esc_html( get_the_title( $page ) ); ?></a>
		</div>
	<?php endif; ?>
</div>
<?php
wp_reset_postdata();
