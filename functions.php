<?php
defined('ABSPATH') || exit;

require_once __DIR__.'/writing.php';
require_once __DIR__.'/library.php';
require_once __DIR__.'/ruby.php';
if (is_admin()) require_once __DIR__.'/admin-shelf.php';
add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
    add_theme_support('responsive-embeds');
});
add_action('customize_register', function ($manager) {
    // The site icon also appears in the header, so refresh the preview when it changes.
    $site_icon = $manager->get_setting('site_icon');
    if ($site_icon) $site_icon->transport = 'refresh';

    $manager->add_setting('bunko_header_title', [
        'default'=>'', 'sanitize_callback'=>'sanitize_text_field',
    ]);
    $manager->add_control('bunko_header_title', [
        'section'=>'title_tagline', 'priority'=>70, 'type'=>'text',
        'label'=>'ヘッダーのタイトル（このテーマのみ）',
        'description'=>'空欄にすると、サイトのタイトルを表示します。',
    ]);
    $manager->add_setting('bunko_header_icon', [
        'default'=>0, 'sanitize_callback'=>'absint',
    ]);
    $manager->add_control(new WP_Customize_Media_Control($manager, 'bunko_header_icon', [
        'section'=>'title_tagline', 'priority'=>80, 'mime_type'=>'image',
        'label'=>'ヘッダーのアイコン（このテーマのみ）',
        'description'=>'未選択の場合はサイトアイコンを使い、どちらも未設定なら「文」の印を表示します。',
    ]));
});

function bunko_header_brand() {
    $title = trim((string)get_theme_mod('bunko_header_title', ''));
    if ($title === '') $title = get_bloginfo('name');
    $id = absint(get_theme_mod('bunko_header_icon', 0));
    $icon = $id ? wp_get_attachment_image_url($id, 'thumbnail') : '';
    if (!$icon) $icon = get_site_icon_url(64);
    ?>
    <a class="brand" href="<?php echo esc_url(home_url('/')); ?>">
        <?php if ($icon): ?>
            <img src="<?php echo esc_url($icon); ?>" width="32" height="32" alt="">
        <?php else: ?>
            <i aria-hidden="true">文</i>
        <?php endif; ?>
        <span><?php echo esc_html($title !== '' ? $title : 'ホーム'); ?></span>
    </a>
    <?php
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('mymem-bunko', get_stylesheet_uri(), [], '1.7.0');
    wp_enqueue_script('bunko-parser', get_theme_file_uri('text-parser.js'), [], '1.4', true);
    wp_enqueue_script('bunko-open', get_theme_file_uri('open.js'), ['bunko-parser'], '1.7.0', true);
    wp_enqueue_script('mymem-bunko', get_theme_file_uri('reader.js'), ['bunko-open'], '1.7.0', true);
});
function bunko_url($n) {
    return add_query_arg('bunko', $n, home_url('/'));
}
function bunko_type($s, $horizontal = false) {
    return bunko_prose(esc_html($s), $horizontal);
}
function bunko_prose($s, $horizontal = false) {
    $s = bunko_auto_ruby($s);
    $s = preg_replace('/｜([^｜《》\n]+)《([^《》\n]+)》/u', '<ruby>$1<rt>$2</rt></ruby>', $s);
    if ($horizontal) return $s;
    return preg_replace_callback('/<\/?(?:ruby|rt)>|&(?:#x?[0-9a-fA-F]+|[a-zA-Z0-9]+);|[0-9][.][0-9](?![0-9]|[.][0-9])|[0-9０-９]{1,3}(?:[,，][0-9０-９]{3})+(?![0-9０-９])|[0-9０-９]+|[a-zA-Z]+/u', function ($m) {
        $v = $m[0];
        if (preg_match('/^[0-9][.][0-9]$/', $v)) return '<span class="tcy">'.$v.'</span>';
        if ($v[0] === '&' || $v[0] === '<') return $v;
        if (ctype_alpha($v)) return '<span class="latin">'.$v.'</span>';
        if (preg_match('/[,，]/u', $v)) {
            return '<span class="grouped-number">'.str_replace([',', '，'], '', $v).'</span>';
        }
        $digits = preg_split('//u', $v, -1, PREG_SPLIT_NO_EMPTY);
        if (count($digits) === 4) {
            return '<span class="year"><span class="tcy">'.$digits[0].$digits[1].'</span><span class="tcy">'.$digits[2].$digits[3].'</span></span>';
        }
        if (count($digits) <= 2) return '<span class="tcy">'.$v.'</span>';
        return '<span class="latin">'.$v.'</span>';
    }, $s);
}
function bunko_label($e) {
    return trim($e['title'].' '.$e['subtitle']);
}
function bunko_episode() {
    return isset($_GET['bunko']) && is_string($_GET['bunko']) ? absint($_GET['bunko']) : 0;
}
add_filter('document_title_parts', function ($parts) {
    if (is_front_page() && !bunko_episode() && isset($_GET['shelf'])) {
        $parts['title'] = $_GET['shelf'] === 'pages' ? '固定ページ一覧' : '投稿一覧';
    }
    if (is_front_page() && bunko_episode()) {
        $book = bunko_book();
        if (isset($book['episodes'][bunko_episode()-1])) {
            $parts['title'] = bunko_label($book['episodes'][bunko_episode()-1]).' ｜ '.$book['title'];
        }
    }
    return $parts;
});

// Apply the manuscript's ruby syntax only to prose, leaving tags and code intact.
function bunko_post_ruby($html) {
    $horizontal = bunko_writing_mode(get_queried_object_id()) === 'horizontal';
    $pieces = wp_html_split($html);
    $skip = 0;
    foreach ($pieces as &$piece) {
        if (substr($piece, 0, 1) === '<') {
            if (preg_match('~^<(/?)(pre|code|script|style|textarea|ruby|svg|math)\b~i', $piece, $tag)) {
                $skip = max(0, $skip + ($tag[1] ? -1 : 1));
            }
        } elseif (!$skip) {
            $piece = bunko_prose($piece, $horizontal);
        }
    }
    return implode('', $pieces);
}
