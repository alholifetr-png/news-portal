<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : saved.php
 *  Description : الأخبار المحفوظة للقراءة لاحقاً (من متصفح الزائر)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))), fn($x) => $x > 0))), 0, 50);
$items = [];
if ($ids) {
    $items = db_all(news_list_sql() . " WHERE n.status = 'published' AND n.published_at <= ? AND n.id IN (" . in_placeholders($ids) . ') ORDER BY n.published_at DESC', array_merge([now()], $ids));
}

$page_title = 'الأخبار المحفوظة';
$meta_desc = 'الأخبار التي حفظتها للقراءة لاحقاً.';
$meta_noindex = true;
$nav_active = 'saved';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <h1>الأخبار المحفوظة</h1>
    <p>محفوظة في متصفحك فقط على هذا الجهاز، ولا تُرسل إلى أي جهة.</p>
    <span class="count-pill" id="saved-count"><?= number_format(count($items)) ?> خبر</span>
  </div>
</div>
<div class="container page-pad">
  <div id="saved-list"<?= $items ? '' : ' hidden' ?>>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><div class="saved-item" data-saved-id="<?= (int)$n['id'] ?>"><?= news_card($n) ?><button type="button" class="saved-remove" data-saved-remove="<?= (int)$n['id'] ?>"><?= icon('bookmark', 15) ?> إزالة من المحفوظات</button></div><?php endforeach; ?></div>
  </div>
  <div id="saved-empty"<?= $items ? ' hidden' : '' ?>><?= empty_state('لم تحفظ أي خبر بعد. اضغط «حفظ» في أي خبر ليظهر هنا.') ?></div>
</div>
<div class="container">
  <section class="nr-history" id="nr-history" hidden>
    <div class="nr-history-head"><h2>قرأتها مؤخراً</h2><button type="button" id="nr-history-clear">مسح السجل</button></div>
    <ul id="nr-history-list"></ul>
  </section>
</div>
<script>
(function(){
  var K='newsroom_saved', ids=[];
  try{ids=JSON.parse(localStorage.getItem(K)||'[]').filter(function(x){return +x>0;}).slice(0,50);}catch(e){}
  var q=new URLSearchParams(location.search).get('ids')||'';
  var want=ids.join(',');
  if(want!==q){ if(want||q){ location.replace(location.pathname+(want?'?ids='+want:'')); } }
  document.querySelectorAll('[data-saved-remove]').forEach(function(b){
    b.addEventListener('click',function(){
      var id=+b.getAttribute('data-saved-remove');
      try{ids=ids.filter(function(x){return +x!==id;});localStorage.setItem(K,JSON.stringify(ids));}catch(e){}
      var el=b.closest('.saved-item'); if(el)el.remove();
      var left=document.querySelectorAll('.saved-item').length;
      document.getElementById('saved-count').textContent=left+' خبر';
      if(!left){document.getElementById('saved-list').hidden=true;document.getElementById('saved-empty').hidden=false;}
    });
  });
})();
</script>
<?php require ext_partial('front_footer.php'); ?>
