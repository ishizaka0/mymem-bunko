<?php
defined('ABSPATH') || exit;
$book = bunko_book();
$chapters = $book['episodes'];
$numbers = array_map(function ($k) {return $k+1;}, array_keys($chapters));
$n = is_front_page() ? bunko_episode() : 0;
$episode = $chapters[$n-1] ?? null;
$at = array_search($n, $numbers, true);
$before = $numbers[$at-1] ?? null;
$after = $numbers[$at+1] ?? null;
$cover = is_front_page() && !$episode && !isset($_GET['shelf']);
$single = is_singular() && !is_front_page();
$reading = $episode || $single;
$writing = $single ? bunko_writing_mode(get_queried_object_id()) : ($episode['writing'] ?? 'vertical');
$horizontal = $writing === 'horizontal';
$shelf = add_query_arg('shelf', '1', home_url('/'));
$page_list = add_query_arg('shelf', 'pages', home_url('/'));
$show_pages = is_front_page() && ($_GET['shelf'] ?? '') === 'pages';
$list_url = $show_pages ? $page_list : $shelf;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class($reading ? 'reading' : 'library'); ?>>
<?php wp_body_open(); ?>
<header class="bar">
<?php bunko_header_brand(); ?>
<?php if ($episode): ?><span class="heading"><?php echo esc_html(bunko_label($episode)); ?></span><?php endif; ?>
<nav>
<button class="reader-tool" data-open="bookshelf" aria-label="青空文庫・ファイルを開く"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linejoin="round"><path d="M2 20V4h7l3 3h10v13ZM2 10h20"/></svg><span>青空文庫</span></button>
<span class="reading-actions">
<button class="reader-tool" id="mark" aria-pressed="false">しおり</button>
<button class="reader-tool" data-open="prefs" aria-label="読書設定">
<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linejoin="round">
<path d="M10 2h4l.6 2.6 2.2 1.3 2.6-.8 2 3.5-2 1.9v3l2 1.9-2 3.5-2.6-.8-2.2 1.3L14 22h-4l-.6-2.6-2.2-1.3-2.6.8-2-3.5 2-1.9v-3l-2-1.9 2-3.5 2.6.8 2.2-1.3Z"/>
<circle cx="12" cy="12" r="3.4"/>
</svg><span>読書設定</span>
</button>
</span><a class="post-list" href="<?php echo esc_url($shelf); ?>">投稿一覧</a>
<a class="post-list page-list" href="<?php echo esc_url($page_list); ?>">固定ページ<span>一覧</span></a>
<button data-open="toc">☰　目次</button>
</nav>
</header>
<?php if ($cover): ?>
<main class="cover">
<div class="scene" aria-hidden="true"></div>
<section class="titlepage">
<div class="kicker">MYMEM　／　創刊号</div>
<h1><?php echo bunko_type($book['title']); ?></h1>
<p class="by"><?php echo esc_html($book['author']); ?>　著</p>
<div class="actions"><a id="resume" class="primary" hidden>続きから読む</a>
<a class="primary" href="<?php echo esc_url(bunko_url($numbers[0] ?? 1).'#pos=0'); ?>">第一話から読む　←</a></div>
</section>
</main>
<?php elseif (!$reading): ?>
<main class="list">
<h1><?php echo is_404() ? 'ページが見つかりません' : (is_archive() ? get_the_archive_title() : ($show_pages ? '固定ページ一覧' : '投稿一覧')); ?></h1>
<?php
$args = ['posts_per_page'=>20,'paged'=>max(1,absint($_GET['pg'] ?? 1)),'post_status'=>'publish','ignore_sticky_posts'=>true];
if ($show_pages) {
    $args['post_type'] = 'page';
    $args['orderby'] = ['menu_order'=>'ASC','title'=>'ASC','ID'=>'ASC'];
}
$q = is_front_page() ? new WP_Query($args) : $wp_query;
if (!$q->have_posts() && is_front_page()) echo '<p>公開中の'.($show_pages ? '固定ページ' : '投稿').'はありません。</p>';
while ($q->have_posts()): $q->the_post(); ?>
<a href="<?php the_permalink(); ?>"><?php the_title(); ?><small><?php the_time('Y.m.d'); ?></small></a>
<?php endwhile;
if (is_front_page()) {
    echo paginate_links(['base'=>add_query_arg('pg','%#%',$list_url),'format'=>'','total'=>$q->max_num_pages,'current'=>$q->get('paged')]);
} else { the_posts_pagination(); }
wp_reset_postdata(); ?>
</main>
<?php endif; ?>
<?php
if ($single) the_post();
$prev = $episode ? ($before ? bunko_url($before) : home_url('/')) : $shelf;
$next = $episode ? ($after ? bunko_url($after) : home_url('/')) : $shelf;
if ($single && is_page()) {
    $prev = $next = $page_list;
} elseif ($single) {
    $older = get_previous_post(true);
    $newer = get_next_post(true);
    $prev = $older ? get_permalink($older) : $shelf;
    $next = $newer ? get_permalink($newer) : $shelf;
}
?>
<main <?php if (!$reading) echo 'hidden'; ?> id="paper" data-writing="<?php echo esc_attr($writing); ?>" tabindex="0" aria-label="<?php echo $horizontal ? '横書き本文' : '縦書き本文'; ?>" data-key="<?php echo esc_attr($episode ? 'chapter-'.$n : 'post-'.get_the_ID()); ?>">
<article lang="ja" data-source="<?php echo get_option('bunko_library_v1') ? 'database' : 'sample'; ?>">
<?php if ($episode): ?>
<h1><small><?php echo bunko_type($episode['part'], $horizontal); ?></small><?php echo bunko_type($episode['title'], $horizontal); ?>　<?php echo bunko_type($episode['subtitle'], $horizontal); ?></h1>
<?php foreach ($episode['paragraphs'] as $p):
$kind = substr($p,0,3);
if ($kind === "\u{E002}") {
    echo '<pre>'.esc_html(substr($p,strpos($p,"\n")+1)).'</pre>';
} else {
    $quote = $kind === "\u{E000}";
    if ($quote || $kind === "\u{E001}") $p = substr($p,3);
    echo $quote ? '<blockquote>' : '<p>';
    echo bunko_type($p, $horizontal);
    echo $quote ? '</blockquote>' : '</p>';
}
endforeach; ?>
<?php elseif ($single): ?>
<h1><?php echo bunko_type(get_the_title(), $horizontal); ?></h1>
<?php add_filter('the_content', 'bunko_post_ruby', 99);
the_content();
remove_filter('the_content', 'bunko_post_ruby', 99);
wp_link_pages(); ?>
<?php endif; ?>
</article>
</main>
<footer class="bar" <?php if (!$reading) echo 'hidden'; ?>>
<a id="next" href="<?php echo esc_url($next . ($episode && $after ? '#pos=0' : '')); ?>">← <span>次へ</span></a>
<input id="progress" type="range" dir="<?php echo $horizontal ? 'ltr' : 'rtl'; ?>" min="0" max="1000" value="0" aria-label="読書位置">
<output id="percent">0%</output>
<a id="prev" href="<?php echo esc_url($prev . ($episode && $before ? '#pos=1' : '')); ?>"><span>戻る</span> →</a>
</footer>
<dialog id="prefs">
<form method="dialog"><strong>読書設定</strong><button aria-label="閉じる">×</button></form>
<label id="mode-row" <?php if ($single) echo 'hidden'; ?>>章の移動<select id="mode"><option value="chapter">章ごとに読む</option><option value="flow">連続スクロール</option></select></label>
<p id="mode-note"></p>
<label>文字の大きさ<input id="size" type="range" min="15" max="30" value="19"></label>
<label>行間<input id="spacing" type="range" min="1.8" max="2.8" step=".1" value="2.2"></label>
<label>書体<select id="font"><option value="serif">明朝</option><option value="sans-serif">ゴシック</option></select></label>
<label>紙の色<select id="tone"><option value="paper">生成り</option><option value="white">白</option><option value="night">夜</option></select></label>
<button id="full">全画面切替</button>
<p id="reading-help">左矢印で先へ、右矢印で前へ。指で左右にスクロールできます。</p>
</dialog>
<?php require __DIR__.'/open.php'; ?>
<dialog id="toc" aria-labelledby="toc-title">
<form method="dialog"><strong id="toc-title">目次</strong><button aria-label="閉じる">×</button></form>
<?php foreach (['post'=>'投稿','page'=>'固定ページ'] as $type=>$label):
    $items = get_posts([
        'post_type'=>$type, 'post_status'=>'publish', 'numberposts'=>-1,
        'orderby'=>$type === 'page' ? ['menu_order'=>'ASC','title'=>'ASC','ID'=>'ASC'] : ['date'=>'DESC','ID'=>'DESC'],
        'suppress_filters'=>false,
    ]);
    $selected = $single && is_singular($type);
?>
<details<?php if ($selected) echo ' open'; ?>>
<summary>WordPress <?php echo esc_html($label); ?>一覧</summary>
<?php if (!$items): ?><p>公開中の<?php echo esc_html($label); ?>はありません。</p><?php endif; ?>
<?php foreach ($items as $item): ?>
<a href="<?php echo esc_url(get_permalink($item)); ?>"<?php if ($selected && $item->ID === get_queried_object_id()) echo ' aria-current="page"'; ?>><?php echo esc_html(get_the_title($item) ?: '（無題）'); ?></a>
<?php endforeach; ?>
</details>
<?php endforeach; ?>
<div id="marks"></div>
<?php
$volumes = $book['titles'] ?? [['name'=>$book['title'], 'chapters'=>$chapters]];
foreach ($volumes as $id=>$volume):
    $active_book = $id === ($book['active'] ?? 0);
?>
<details class="toc-book"<?php if ($active_book) echo ' data-active-book'; if ($active_book && $episode) echo ' open'; ?>>
<summary><?php echo esc_html($volume['name']); ?></summary>
<?php $part = '';
foreach ($volume['chapters'] as $i=>$item):
if ($part !== $item['part']): $part = $item['part']; ?>
<?php if ($part !== ''): ?><h3><?php echo esc_html($part); ?></h3><?php endif; ?>
<?php endif; ?>
<a data-chapter="chapter-<?php echo $i+1; ?>"<?php if ($n === $i+1) echo ' aria-current="page"'; ?> href="<?php echo esc_url(bunko_url($i+1)); ?>"><?php echo esc_html(bunko_label($item)); ?></a>
<?php endforeach; ?>
</details>
<?php endforeach; ?>
</dialog>
<?php if ($episode): ?>
<script type="application/json" id="bunko-text"><?php echo wp_json_encode(array_values($chapters), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<?php endif; ?>
<script type="application/json" id="bunko-ruby-rules"><?php echo wp_json_encode(bunko_ruby_rules(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
<?php wp_footer(); ?>
</body></html>
