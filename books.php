<?php
defined('ABSPATH') || exit;

add_action('init', function () {
    register_taxonomy('bunko_book', 'bunko_chapter', [
        'labels'=>['name'=>'本のタイトル','singular_name'=>'本のタイトル','menu_name'=>'本のタイトル',
            'add_new_item'=>'本を追加','edit_item'=>'本を編集','search_items'=>'本を検索'],
        'public'=>false,'show_ui'=>true,'show_in_menu'=>true,'query_var'=>false,
        'rewrite'=>false,'hierarchical'=>false,'meta_box_cb'=>false,'show_in_quick_edit'=>false,
    ]);
}, 11);

// Only the numbered chapters of the bundled manuscript belong to the first book.
function bunko_assign_original() {
    $meta = get_option('bunko_library_v1');
    if (!$meta || get_option('bunko_first_book')) return;
    $term = term_exists($meta['title'], 'bunko_book');
    if (!$term) $term = wp_insert_term($meta['title'],'bunko_book',['slug'=>'mymem-volume-one']);
    if (is_wp_error($term)) return;
    $id = (int)$term['term_id'];
    $posts = get_posts(['post_type'=>'bunko_chapter','post_status'=>'any','numberposts'=>-1,
        'meta_key'=>'_bunko_number','fields'=>'ids']);
    foreach ($posts as $post_id) {
        $terms = wp_get_object_terms($post_id,'bunko_book',['fields'=>'ids']);
        if (is_wp_error($terms)) return;
        if (!$terms && is_wp_error(wp_set_object_terms($post_id,[$id],'bunko_book'))) return;
    }
    add_option('bunko_first_book',$id);
}
add_action('admin_init', function () {
    if (current_user_can('manage_options')) bunko_assign_original();
});
function bunko_term($id) {
    $terms = get_the_terms($id,'bunko_book');
    return is_array($terms) ? $terms[0] : null;
}
add_action('add_meta_boxes_bunko_chapter', function () {
    add_meta_box('bunko_group','本と掲載順',function ($post) {
        $term = bunko_term($post->ID);
        $selected = $term ? $term->term_id : 0;
        if (!$selected && $post->post_status === 'auto-draft') $selected = bunko_filter_id();
        wp_nonce_field('bunko_group','bunko_group_nonce');
        echo '<label for="bunko_title_id">本のタイトル</label>';
        wp_dropdown_categories(['taxonomy'=>'bunko_book','hide_empty'=>false,'orderby'=>'name',
            'name'=>'bunko_title_id','selected'=>$selected,'class'=>'widefat',
            'show_option_none'=>'未分類','option_none_value'=>0]);
        echo '<p><a href="'.esc_url(admin_url('edit-tags.php?taxonomy=bunko_book&post_type=bunko_chapter')).'" target="_blank">本のタイトルを管理</a></p>';
        echo '<label for="bunko_order">掲載順</label> <input type="number" min="1" max="2147483647" class="small-text" id="bunko_order" name="bunko_order" value="'.($post->menu_order ?: '').'">';
        echo '<p>空欄で本の末尾に追加。同じ番号は登録順に並びます。</p>';
    }, 'bunko_chapter','side','high');
});
function bunko_group_edit() {
    return isset($_POST['bunko_group_nonce'],$_POST['bunko_title_id'],$_POST['bunko_order'])
        && wp_verify_nonce($_POST['bunko_group_nonce'],'bunko_group')
        && current_user_can('edit_posts') && !wp_doing_ajax();
}
add_filter('wp_insert_post_data', function ($data) {
    if ($data['post_type'] !== 'bunko_chapter' || !bunko_group_edit()) return $data;
    $id = absint($_POST['bunko_title_id']);
    $order = absint($_POST['bunko_order']);
    if (!$order) {
        $args = ['post_type'=>'bunko_chapter','post_status'=>'any','numberposts'=>1,'orderby'=>'menu_order','order'=>'DESC',
            'tax_query'=>[['taxonomy'=>'bunko_book','terms'=>[$id],'operator'=>$id ? 'IN' : 'NOT EXISTS']]];
        $last = get_posts($args);
        $order = ($last[0]->menu_order ?? 0) + 1;
    }
    $data['menu_order'] = min(2147483647,$order);
    return $data;
});
add_action('save_post_bunko_chapter',function ($id) {
    if (!bunko_group_edit() || !current_user_can('edit_post',$id)) return;
    $book = absint($_POST['bunko_title_id']);
    wp_set_object_terms($id,$book ? [$book] : [],'bunko_book');
});
function bunko_filter_id() {
    return isset($_GET['book_id']) && is_scalar($_GET['book_id']) ? absint($_GET['book_id']) : 0;
}
add_action('restrict_manage_posts',function ($type) {
    if ($type !== 'bunko_chapter') return;
    wp_dropdown_categories(['taxonomy'=>'bunko_book','name'=>'book_id','hide_empty'=>false,
        'show_option_all'=>'すべての本','selected'=>bunko_filter_id(),'orderby'=>'name']);
});
add_filter('manage_bunko_chapter_posts_columns',function ($columns) {
    $out = [];
    foreach ($columns as $key=>$label) {
        if ($key==='title') $out += ['bunko_name'=>'本のタイトル','bunko_seq'=>'掲載順'];
        $out[$key]=$label;
    }
    return $out;
});
add_action('manage_bunko_chapter_posts_custom_column',function ($key,$id) {
    if ($key==='bunko_seq') {
        $chapter = get_post($id);
        $url = $chapter->post_status === 'publish' && $chapter->post_password === ''
            ? bunko_url(bunko_reader_number($id)) : '';
        printf('<span data-bunko-reader="%s">%d</span>',esc_url($url),$chapter->menu_order);
    }
    if ($key!=='bunko_name') return;
    $term = bunko_term($id);
    if (!$term) {echo '未分類'; return;}
    echo '<a href="'.esc_url(admin_url('edit.php?post_type=bunko_chapter&book_id='.$term->term_id)).'">'.esc_html($term->name).'</a>';
},10,2);
add_action('admin_head-edit.php',function () {
    if (get_current_screen()->post_type==='bunko_chapter')
        echo '<style>.column-bunko_seq{width:6em}.column-bunko_name{width:24%}</style>';
});
add_action('pre_get_posts',function ($query) {
    if (!is_admin() || !$query->is_main_query() || $query->get('post_type')!=='bunko_chapter') return;
    if (bunko_filter_id()) $query->set('tax_query',[['taxonomy'=>'bunko_book','terms'=>[bunko_filter_id()]]]);
    if (empty($_GET['orderby'])) $query->set('bunko_group_sort',true);
});
// Group before pagination so book boundaries and story order survive page changes.
add_filter('posts_clauses',function ($sql,$query) {
    if (!$query->get('bunko_group_sort')) return $sql;
    global $wpdb;
    $sql['join'] .= " LEFT JOIN (SELECT r.object_id, MIN(t.name) AS book_name
        FROM {$wpdb->term_relationships} r
        JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=r.term_taxonomy_id
        JOIN {$wpdb->terms} t ON t.term_id=tt.term_id
        WHERE tt.taxonomy='bunko_book' GROUP BY r.object_id) AS bunko_titles
        ON bunko_titles.object_id={$wpdb->posts}.ID ";
    $sql['orderby']="bunko_titles.book_name IS NULL, bunko_titles.book_name ASC, {$wpdb->posts}.menu_order ASC, {$wpdb->posts}.ID ASC";
    return $sql;
},10,2);

// WordPress uses the same edit URL for both the title and the edit action.
// Change only the title, including rows replaced after a Quick Edit.
add_action('admin_footer-edit.php', function () {
    if (get_current_screen()->post_type !== 'bunko_chapter') return;
    ?>
    <script>
    (() => {
        const list = document.querySelector('#the-list');
        if (!list) return;
        function linkChapter(row) {
            const url = row.querySelector('[data-bunko-reader]')?.dataset.bunkoReader;
            const title = row.querySelector('.column-title strong a.row-title');
            if (!url || !title) return;
            title.href = url;
            title.target = '_blank';
            title.rel = 'noopener noreferrer';
            title.title = '読者画面を新しいタブで開く';
            title.setAttribute('aria-label', title.textContent.trim() + '（読者画面を新しいタブで開く）');
        }
        list.querySelectorAll('tr').forEach(linkChapter);
        new MutationObserver(changes => {
            for (const change of changes) {
                for (const node of change.addedNodes) {
                    if (node.nodeName === 'TR') linkChapter(node);
                }
            }
        }).observe(list, {childList:true});
    })();
    </script>
    <?php
});
