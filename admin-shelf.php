<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    global $submenu;
    $parent = 'edit.php?post_type=bunko_chapter';
    foreach ($submenu[$parent] ?? [] as $index=>$item) {
        if ($item[2] === $parent) $submenu[$parent][$index][0] = '原稿一覧';
    }
    $hook = add_submenu_page($parent, '本棚', '本棚', 'edit_posts', 'bunko-shelf', 'bunko_admin_shelf', 0);
    if ($hook) add_action('load-'.$hook, function () {
        wp_enqueue_style('bunko-admin-shelf', get_theme_file_uri('admin-shelf.css'), [], '1.1.0');
    });
}, 20);

function bunko_admin_shelf() {
    $terms = get_terms(['taxonomy'=>'bunko_book','hide_empty'=>false,'orderby'=>'name']);
    if (is_wp_error($terms)) wp_die(esc_html($terms->get_error_message()));
    $list = admin_url('edit.php?post_type=bunko_chapter');
    $manage = admin_url('edit-tags.php?taxonomy=bunko_book&post_type=bunko_chapter');
    $can_manage = current_user_can(get_taxonomy('bunko_book')->cap->manage_terms);
    $original = (int)get_option('bunko_first_book');
    $meta = get_option('bunko_library_v1');
    ?>
    <div class="wrap bunko-shelf">
      <div class="shelf-heading">
        <h1>本棚 <small><?php echo count($terms); ?> 冊</small></h1>
        <div class="shelf-actions">
          <a class="button" href="<?php echo esc_url($list); ?>">すべての原稿</a>
          <?php if ($can_manage): ?><a class="button button-primary" href="<?php echo esc_url($manage.'#addtag'); ?>">＋ 本を追加</a><?php endif; ?>
        </div>
      </div>
      <?php if (!$meta && current_user_can('manage_options')): ?>
      <p><a href="<?php echo esc_url($list.'&page=bunko-import'); ?>">付属の作品を初回取り込み</a></p>
      <?php endif; ?>
      <?php if (count($terms)>1): ?>
      <input type="search" placeholder="書名で検索" aria-label="書名で検索" id="shelf-search">
      <?php endif; ?>
      <div class="shelf-grid">
      <?php foreach ($terms as $term):
          $id = (int)$term->term_id;
          $image = wp_get_attachment_image_url((int)get_term_meta($id,'bunko_cover_id',true), 'medium_large');
          $author = get_term_meta($id,'bunko_cover_author',true);
          if (!$author && $id === $original) $author = $meta['author'] ?? '';
          $edit = get_edit_term_link($id,'bunko_book','bunko_chapter');
          $url = add_query_arg('book_id', $id, $list);
          $name = $term->name;
          $short = wp_html_excerpt($name, 28, '…');
          $title = $name === 'mymemがある世界の物語' ? bunko_type('mymemがある').'<br>'.bunko_type('世界の物語') : bunko_type($short);
      ?>
        <article class="shelf-book" data-name="<?php echo esc_attr($name); ?>">
          <a class="shelf-main" href="<?php echo esc_url($url); ?>" aria-label="<?php echo esc_attr($name.'の原稿一覧'); ?>">
            <div class="shelf-spread" aria-hidden="true">
              <img src="<?php echo esc_url($image ?: get_theme_file_uri('moon.svg')); ?>" alt="">
              <div class="shelf-paper">
                <span class="shelf-imprint"><b>文</b> <?php echo esc_html(get_bloginfo('name')); ?></span>
                <span class="shelf-title<?php if ($short !== wp_html_excerpt($short,16)) echo ' long'; ?>"><?php echo $title; ?></span>
                <span class="shelf-by"><?php if ($author !== '') echo esc_html($author).'　著'; ?></span>
              </div>
            </div>
            <h2><?php echo esc_html($name); ?></h2>
          </a>
          <div class="shelf-meta">
            <span>公開中 <?php echo number_format_i18n($term->count); ?> 件</span>
            <?php if ($edit && current_user_can('edit_term',$id)): ?><a href="<?php echo esc_url($edit); ?>">表紙を編集</a><?php endif; ?>
            <?php if (current_user_can(get_post_type_object('bunko_chapter')->cap->create_posts)): ?>
            <a href="<?php echo esc_url(admin_url('post-new.php?post_type=bunko_chapter&book_id='.$id)); ?>">原稿を追加</a>
            <?php endif; ?>
            <a href="<?php echo esc_url($url); ?>">原稿一覧 <span aria-hidden="true">→</span></a>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if ($can_manage): ?>
        <a class="shelf-new" href="<?php echo esc_url($manage.'#addtag'); ?>">
          <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>新しい本を追加
        </a>
      <?php elseif (!$terms): ?><p>登録された本はありません。</p><?php endif; ?>
      </div>
      <p id="shelf-empty" hidden>一致する本がありません。</p>
    </div>
    <script>
    document.getElementById('shelf-search')?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        const cards = document.querySelectorAll('.bunko-shelf .shelf-book');
        cards.forEach(card => card.hidden = !card.dataset.name.toLowerCase().includes(q));
        document.getElementById('shelf-empty').hidden = Array.from(cards).some(card => !card.hidden);
    });
    </script>
    <?php
}

// Store the admin artwork on the book term, independent of individual chapters.
add_action('admin_enqueue_scripts', function ($hook) {
    if (!in_array($hook, ['term.php','edit-tags.php'], true) || get_current_screen()->taxonomy !== 'bunko_book') return;
    if (current_user_can('upload_files')) {
        wp_enqueue_media();
        wp_enqueue_style('bunko-admin-cover', get_theme_file_uri('admin-cover.css'), [], '1.1.0');
        wp_enqueue_script('bunko-admin-cover', get_theme_file_uri('admin-cover.js'), ['media-editor','wp-util'], '1.1.0', true);
    }
});
const BUNKO_COVER_WIDTH = 900;
const BUNKO_COVER_HEIGHT = 1000;

function bunko_shelf_fields($term = null) {
    $editing = $term instanceof WP_Term;
    $id = $editing ? $term->term_id : 0;
    $image = $id ? (int)get_term_meta($id,'bunko_cover_id',true) : 0;
    $author = $id ? get_term_meta($id,'bunko_cover_author',true) : '';
    $default_author = $id && $id === (int)get_option('bunko_first_book') ? (get_option('bunko_library_v1')['author'] ?? '') : '';
    if ($editing) echo '<tr class="form-field"><th scope="row">本棚の表紙</th><td>';
    else echo '<div class="form-field"><strong>本棚の表紙</strong>';
    wp_nonce_field('bunko_shelf_fields','bunko_shelf_nonce',false);
    ?>
    <p><label for="bunko-author">著者名</label>
    <input type="text" id="bunko-author" name="bunko_author" placeholder="<?php echo esc_attr($default_author); ?>" value="<?php echo esc_attr($author); ?>" maxlength="80"></p>
    <?php if (current_user_can('upload_files')): ?>
    <div id="bunko-art">
      <input type="hidden" id="bunko-cover-id" name="bunko_cover_id" value="<?php echo $image; ?>">
      <img id="bunko-preview" alt="" width="135" height="150"
        src="<?php echo esc_url(wp_get_attachment_image_url($image,'medium') ?: get_theme_file_uri('moon.svg')); ?>">
      <button type="button" class="button" id="bunko-pick">表紙画像を選択</button>
      <button type="button" class="button-link" id="bunko-reset" style="margin-left:8px" <?php if (!$image) echo 'hidden'; ?>>標準に戻す</button>
      <p class="description">表紙は幅 <?php echo BUNKO_COVER_WIDTH; ?> × 高さ <?php echo BUNKO_COVER_HEIGHT; ?> px（9:10）です。サイズの異なる画像は選択後に切り抜けます。</p>
      <p id="bunko-status" role="status"></p>
      <dialog id="bunko-crop" aria-labelledby="bunko-crop-title"
        data-width="<?php echo BUNKO_COVER_WIDTH; ?>" data-height="<?php echo BUNKO_COVER_HEIGHT; ?>"
        data-default="<?php echo esc_url(get_theme_file_uri('moon.svg')); ?>">
        <h2 id="bunko-crop-title">表紙を切り抜く</h2>
        <p><span id="bunko-source-size"></span> → <strong><?php echo BUNKO_COVER_WIDTH; ?> × <?php echo BUNKO_COVER_HEIGHT; ?> px</strong></p>
        <p>画像をドラッグするか、矢印キーで位置を調整できます。</p>
        <div id="bunko-viewport" tabindex="0" role="group" aria-label="表紙の切り抜き範囲">
          <img id="bunko-photo" draggable="false" alt="">
        </div>
        <div class="crop-row">
          <label for="bunko-zoom">拡大</label>
          <input type="range" id="bunko-zoom" min="100" max="400" value="100">
          <output id="bunko-percent" for="bunko-zoom">100%</output>
        </div>
        <p id="bunko-quality"></p>
        <p>元画像を残し、切り抜いた画像をメディアライブラリに追加します。</p>
        <p role="alert" id="bunko-error"></p>
        <div class="crop-row crop-buttons">
          <button type="button" class="button-link" id="bunko-center">初期位置</button>
          <button type="button" class="button" id="bunko-cancel">キャンセル</button>
          <button type="button" class="button button-primary" id="bunko-apply">切り抜いて使用</button>
        </div>
      </dialog>
    </div>
    <?php endif;
    echo $editing ? '</td></tr>' : '</div>';
}
add_action('bunko_book_edit_form_fields','bunko_shelf_fields');
add_action('bunko_book_add_form_fields','bunko_shelf_fields');
function bunko_save_shelf_fields($id) {
    if (!isset($_POST['bunko_shelf_nonce']) || !wp_verify_nonce($_POST['bunko_shelf_nonce'],'bunko_shelf_fields')
        || !current_user_can('edit_term',$id)) return;
    if (isset($_POST['bunko_author'])) {
        $author = sanitize_text_field(wp_unslash($_POST['bunko_author']));
        update_term_meta($id,'bunko_cover_author',wp_slash($author));
    }
    if (isset($_POST['bunko_cover_id']) && current_user_can('upload_files')) {
        $image = absint($_POST['bunko_cover_id']);
        if (!$image) delete_term_meta($id,'bunko_cover_id');
        elseif (wp_attachment_is_image($image) && current_user_can('read_post',$image)) {
            $meta = wp_get_attachment_metadata($image);
            if ((int)($meta['width'] ?? 0) === BUNKO_COVER_WIDTH && (int)($meta['height'] ?? 0) === BUNKO_COVER_HEIGHT) {
                update_term_meta($id,'bunko_cover_id',$image);
            }
        }
    }
}
add_action('created_bunko_book','bunko_save_shelf_fields');
add_action('edited_bunko_book','bunko_save_shelf_fields');
