<?php
defined('ABSPATH') || exit;

add_action('init', function () {
    register_post_type('bunko_chapter', [
        'label'=>'文庫原稿', 'labels'=>['singular_name'=>'文庫原稿','edit_item'=>'文庫原稿を編集'],
        'public'=>false, 'show_ui'=>true, 'show_in_rest'=>false,
        'menu_icon'=>'dashicons-book-alt', 'supports'=>['title','editor','excerpt','revisions'],
        'delete_with_user'=>false,
    ]);
});
require_once __DIR__.'/books.php';
add_filter('wp_editor_settings', function ($settings, $id) {
    if ($id === 'content' && get_post_type() === 'bunko_chapter') {
        $settings['tinymce'] = false;
        $settings['quicktags'] = false;
        $settings['media_buttons'] = false;
    }
    return $settings;
}, 10, 2);
add_action('edit_form_after_title', function ($post) {
    if ($post->post_type !== 'bunko_chapter') return;
    echo '<p>題名は「第一話 忘れていた火」、抜粋は部の見出しです。空行で段落を区切ります。ルビは ｜水野《みずの》、引用は行頭に &gt; を付けます。</p>';
});
function bunko_encode($paragraphs) {
    return implode("\n\n", array_map(function ($p) {
        return strtr($p, ["\u{E000}"=>'> ', "\u{E001}"=>'', "\u{E002}"=>'~~~']);
    }, $paragraphs));
}
function bunko_decode($text) {
    $parts = preg_split('/\n[ \t]*\n+/', str_replace("\r", '', $text), -1, PREG_SPLIT_NO_EMPTY);
    return array_map(function ($p) {
        if (substr($p,0,3)==='~~~') return "\u{E002}".substr($p,3);
        if (substr($p,0,2)==='> ') return "\u{E000}".substr($p,2);
        if (substr($p,0,3)==='・') return "\u{E001}".$p;
        return $p;
    }, $parts);
}
// Reader URLs are stable even when the book or display order changes.
function bunko_reader_number($id) {
    return (int)get_post_meta($id,'_bunko_number',true) ?: 75 + (int)$id;
}
function bunko_book() {
    static $book;
    if (isset($book)) return $book;
    $meta = get_option('bunko_library_v1');
    if (!$meta) return $book = require __DIR__.'/story.php';
    $book = $meta;
    $book['episodes'] = [];
    $rows = get_posts(['post_type'=>'bunko_chapter','post_status'=>'publish','numberposts'=>-1,
        'orderby'=>['menu_order'=>'ASC','ID'=>'ASC'],'has_password'=>false]);
    $first = (int)get_option('bunko_first_book');
    $active = $first;
    $groups = [];
    $book['titles'] = [];
    foreach ($rows as $row) {
        $num = bunko_reader_number($row->ID);
        $titles = explode(' ', $row->post_title, 2);
        $term = bunko_term($row->ID);
        $group = $term ? (int)$term->term_id : 0;
        if ($num === bunko_episode()) $active = $group;
        if (!isset($book['titles'][$group])) {
            $book['titles'][$group] = ['name'=>$term ? $term->name : ($first ? '未分類' : $meta['title']), 'chapters'=>[]];
        }
        $chapter = ['part'=>$row->post_excerpt,'title'=>$titles[0],'subtitle'=>$titles[1] ?? ''];
        $book['titles'][$group]['chapters'][$num-1] = $chapter;
        $groups[$group][$num-1] = $chapter + ['writing'=>bunko_writing_mode($row->ID), 'paragraphs'=>bunko_decode($row->post_content)];
    }
    if (!isset($groups[$active]) && $groups) $active = array_key_first($groups);
    $book['episodes'] = $groups[$active] ?? [];
    $book['title'] = $book['titles'][$active]['name'] ?? $meta['title'];
    $book['active'] = $active;
    uasort($book['titles'], function ($a,$b) {return strnatcasecmp($a['name'],$b['name']);});
    return $book;
}
function bunko_import() {
    if (get_option('bunko_library_v1')) return;
    $source = require __DIR__.'/story.php';
    foreach ($source['episodes'] as $i=>$chapter) {
        $slug = 'mymem-volume-one-'.($i+1);
        $post = get_page_by_path($slug, OBJECT, ['bunko_chapter']);
        $content = bunko_encode($chapter['paragraphs']);
        if (!$post) {
            $id = wp_insert_post(wp_slash([
                'post_type'=>'bunko_chapter','post_status'=>'publish','post_name'=>$slug,
                'post_title'=>bunko_label($chapter),'post_excerpt'=>$chapter['part'],
                'post_content'=>$content,'menu_order'=>$i+1,'comment_status'=>'closed','ping_status'=>'closed',
                'meta_input'=>['_bunko_number'=>$i+1],
            ]),true);
            if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()));
            $post = get_post($id);
        }
        if ($post->post_content !== $content || $post->post_title !== bunko_label($chapter)
            || $post->post_excerpt !== $chapter['part'] || $post->post_status !== 'publish'
            || (int)get_post_meta($post->ID,'_bunko_number',true) !== $i+1
            || bunko_decode($content) !== $chapter['paragraphs']) {
            wp_die('原稿照合エラー '.intval($i+1));
        }
    }
    add_option('bunko_library_v1', ['title'=>$source['title'],'author'=>$source['author']], '', false);
}
add_action('admin_menu', function () {
    if (get_option('bunko_library_v1')) return;
    add_submenu_page('edit.php?post_type=bunko_chapter','初回取り込み','初回取り込み','manage_options','bunko-import',function () {
        echo '<div class="wrap"><h1>文庫原稿</h1><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('bunko_import');
        echo '<input type="hidden" name="action" value="bunko_import">';
        submit_button('収録作品の全75節を取り込む');
        echo '</form></div>';
    });
});
add_action('admin_post_bunko_import', function () {
    if (!current_user_can('manage_options') || !current_user_can('publish_posts')) wp_die('権限がありません');
    check_admin_referer('bunko_import');
    if (!add_option('bunko_import_lock',time(),'',false)) wp_die('取り込み中です');
    register_shutdown_function(function () { delete_option('bunko_import_lock'); });
    bunko_import();
    bunko_assign_original();
    wp_safe_redirect(admin_url('edit.php?post_type=bunko_chapter'));
    exit;
});
