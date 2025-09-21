<?php
/**
 * Plugin Name: Simple Ebook Reader
 * Description: Hiyerarşik "Ebook" içerik tipi + kısa kod ile bölüm bazlı okuma, TOC, sayfalama ve ilerleme çubuğu.
 * Version:     1.0.0
 * Author:      You
 */

if ( ! defined('ABSPATH') ) exit;

/* 1) EBOOK içerik tipi (hiyerarşik — üst: kitap, alt: bölümler) */
add_action('init', function () {
  register_post_type('ebook', [
    'label' => 'Ebook',
    'labels' => [
      'name' => 'Ebookler',
      'singular_name' => 'Ebook',
      'add_new_item' => 'Yeni Ebook',
      'edit_item' => 'Ebook’u Düzenle',
      'add_new' => 'Yeni Ekle',
      'parent_item_colon' => 'Üst (Kitap):',
    ],
    'public' => true,
    'hierarchical' => true, // bölümler child olarak
    'has_archive' => true,
    'menu_icon' => 'dashicons-book-alt',
    'supports' => ['title','editor','thumbnail','excerpt','page-attributes'],
    'rewrite' => ['slug' => 'ebook'],
    'show_in_rest' => true
  ]);
});

/* 2) Yardımcı: belirli ebook’un bölümlerini sırayla çek */
function ser_get_chapters($ebook_id){
  $children = get_children([
    'post_parent' => $ebook_id,
    'post_type'   => 'ebook',
    'orderby'     => 'menu_order',
    'order'       => 'ASC'
  ]);
  return array_values($children ?: []);
}

/* 3) [ebook_reader id="EBOOK_ID"] kısa kodu */
add_shortcode('ebook_reader', function ($atts) {
  $a = shortcode_atts(['id' => 0], $atts);
  $ebook_id = intval($a['id']);
  if (!$ebook_id) return '<em>Ebook ID eksik.</em>';

  $ebook = get_post($ebook_id);
  if (!$ebook || $ebook->post_type !== 'ebook' || $ebook->post_parent != 0)
    return '<em>Geçerli bir üst ebook bulunamadı.</em>';

  $chapters = ser_get_chapters($ebook_id);
  $chapter_ids = array_map(fn($p)=>$p->ID, $chapters);
  $total = max(1, count($chapters));

  // aktif bölüm (sorgu param: ?chapter=ID) — yoksa ilk bölüm
  $current_id = isset($_GET['chapter']) ? intval($_GET['chapter']) : ($total ? $chapters[0]->ID : $ebook_id);
  if ($total && !in_array($current_id, $chapter_ids)) $current_id = $chapters[0]->ID;

  // sıralı indeks
  $index = $total ? array_search($current_id, $chapter_ids) : 0;
  $progress = $total ? intval((($index+1)/$total)*100) : 100;

  ob_start();
  ?>
  <style>
    .ser-wrap{max-width:960px;margin:0 auto;padding:1rem}
    .ser-grid{display:grid;grid-template-columns:260px 1fr;gap:24px}
    .ser-toc{border:1px solid #e5e7eb;border-radius:12px;padding:12px;position:sticky;top:16px;max-height:80vh;overflow:auto;background:#fff}
    .ser-toc h4{margin:.25rem 0 .5rem 0}
    .ser-toc a{display:block;padding:8px 10px;border-radius:8px;text-decoration:none}
    .ser-toc a.active{font-weight:600;background:#f3f4f6}
    .ser-progress{height:8px;background:#f3f4f6;border-radius:999px;overflow:hidden;margin:8px 0 16px}
    .ser-progress>span{display:block;height:100%;width:<?php echo $progress; ?>%;background:#3b82f6}
    .ser-nav{display:flex;justify-content:space-between;gap:10px;margin-top:24px}
    .ser-nav a{display:inline-block;padding:10px 14px;border:1px solid #e5e7eb;border-radius:10px;text-decoration:none}
    .ser-title{margin:0 0 6px 0}
    @media(max-width:900px){.ser-grid{grid-template-columns:1fr}}
  </style>

  <div class="ser-wrap">
    <h2 class="ser-title"><?php echo esc_html(get_the_title($ebook)); ?></h2>
    <div class="ser-progress"><span aria-hidden="true"></span></div>
    <small><?php echo $total ? ($index+1).' / '.$total.' • %'.$progress : 'Tek sayfa'; ?></small>

    <div class="ser-grid">
      <aside class="ser-toc">
        <h4>İçindekiler</h4>
        <?php if(!$total): ?>
          <p>Bu kitapta bölüm yok. İçeriği üst yazıdan düzenleyin.</p>
        <?php else: foreach($chapters as $ch): 
          $url = add_query_arg('chapter', $ch->ID, get_permalink($ebook_id)); ?>
          <a href="<?php echo esc_url($url); ?>" class="<?php echo $ch->ID===$current_id?'active':''; ?>">
            <?php echo intval($ch->menu_order)+1; ?>. <?php echo esc_html(get_the_title($ch)); ?>
          </a>
        <?php endforeach; endif; ?>
      </aside>

      <main>
        <?php
          $post_to_render = $total ? get_post($current_id) : $ebook;
          echo apply_filters('the_content', $post_to_render->post_content);

          if ($total){
            $prev_id = $index>0 ? $chapter_ids[$index-1] : 0;
            $next_id = $index<$total-1 ? $chapter_ids[$index+1] : 0;
            $prev_url = $prev_id ? add_query_arg('chapter',$prev_id,get_permalink($ebook_id)) : '';
            $next_url = $next_id ? add_query_arg('chapter',$next_id,get_permalink($ebook_id)) : '';
            echo '<div class="ser-nav">';
            echo $prev_id ? '<a href="'.esc_url($prev_url).'">← Önceki</a>' : '<span></span>';
            echo $next_id ? '<a href="'.esc_url($next_url).'">Sonraki →</a>' : '<span></span>';
            echo '</div>';
          }
        ?>
      </main>
    </div>
  </div>
  <?php
  return ob_get_clean();
});

/* 4) Yönetici için pratik: listelerde sütun — Bölüm Sırası */
add_filter('manage_edit-ebook_columns', function($cols){
  $cols['menu_order'] = 'Sıra';
  return $cols;
});
add_action('manage_ebook_posts_custom_column', function($col,$id){
  if($col==='menu_order') echo intval(get_post($id)->menu_order);
},10,2);
