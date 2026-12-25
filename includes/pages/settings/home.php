<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/home.php
 *  Description : إعدادات: الصفحة الرئيسية
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="homecfg" data-stab="home"<?= $stHide('home') ?>>
    <div class="card-head"><h3>أقسام التصنيفات في الرئيسية</h3></div>
    <input type="hidden" name="hs_present" value="1">
    <p class="hint" style="margin-bottom:12px">اختر التصنيفات التي تظهر في الرئيسية، وقالب عرض كل قسم، وترتيبه (الرقم الأصغر يظهر أولاً). إن لم تحفظ أي تخصيص فسيُعرض أول 6 تصنيفات بقوالب متنوعة تلقائياً.</p>
    <?php
      $hcfg = json_decode((string)setting('home_sections', ''), true);
      $hmap = [];
      if (is_array($hcfg)) { foreach ($hcfg as $i => $r) { $hmap[(int)$r['c']] = ['t' => $r['t'], 's' => (int)$r['s'], 'o' => $i + 1]; } }
      $hcats = array_values(array_filter(all_categories(), fn($c) => empty($c['link_url'])));
      $hrot = ['split', 'grid', 'featured', 'list', 'split', 'compact'];
      usort($hcats, fn($a, $b) => ($hmap[(int)$a['id']]['o'] ?? 999 + (int)$a['sort_order']) <=> ($hmap[(int)$b['id']]['o'] ?? 999 + (int)$b['sort_order']));
    ?>
    <div class="table-wrap"><table class="table" id="hs-table">
      <thead><tr><th class="hs-handle-th"></th><th>إظهار</th><th>التصنيف</th><th>القالب</th></tr></thead>
      <tbody id="hs-tbody">
      <?php foreach ($hcats as $hi => $hc): $hid = (int)$hc['id'];
        $hs = $hmap ? ($hmap[$hid]['s'] ?? 0) : ($hi < 6 ? 1 : 0);
        $ht = $hmap[$hid]['t'] ?? $hrot[$hi % count($hrot)];
        $ho = $hmap[$hid]['o'] ?? ($hi + 1); ?>
        <tr draggable="true" data-hs-row>
          <td class="hs-handle" title="اسحب لإعادة الترتيب">⠿</td>
          <td><input type="checkbox" name="hs_show[<?= $hid ?>]" value="1" <?= $hs ? 'checked' : '' ?> aria-label="إظهار <?= e($hc['name']) ?>"></td>
          <td><strong><?= e($hc['name']) ?></strong><input type="hidden" name="hs_order[<?= $hid ?>]" value="<?= (int)$ho ?>" data-hs-order></td>
          <td><select class="in" name="hs_tpl[<?= $hid ?>]"><?php foreach (home_templates() as $tk => $tl): ?><option value="<?= e($tk) ?>" <?= $ht === $tk ? 'selected' : '' ?>><?= e($tl) ?></option><?php endforeach; ?></select></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="hint">اسحب الصفوف بمقبض ⠿ لإعادة ترتيب الأقسام. يُحفظ الترتيب مع باقي الإعدادات.</p>
  </section>

  <section class="panel-card" data-stab="home"<?= $stHide('home') ?>>
    <div class="card-head"><h3>الكتّاب والآراء والتنقل والبحث</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="home_show_authors" value="1" <?= $S('home_show_authors') !== '0' ? 'checked' : '' ?>><span><strong>شريط كتّاب الموقع</strong> <small>(أكثر الكتّاب نشراً، يظهر عند وجود كاتبين فأكثر)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="home_show_opinion" value="1" <?= $S('home_show_opinion') !== '0' ? 'checked' : '' ?>><span><strong>قسم الآراء والمقالات</strong></span></label></div>
      <div><label class="lbl">تصنيف الآراء والمقالات</label>
        <select class="in" name="home_opinion_cat"><option value="0">— بلا (القسم مخفي) —</option><?php foreach ($hcats as $hc): ?><option value="<?= (int)$hc['id'] ?>" <?= (int)$S('home_opinion_cat') === (int)$hc['id'] ? 'selected' : '' ?>><?= e($hc['name']) ?></option><?php endforeach; ?></select></div>
      <div><label class="lbl">عدد التصنيفات الظاهرة في القائمة قبل «المزيد»</label><input class="in" type="number" min="0" max="30" name="nav_more_after" value="<?= e($S('nav_more_after')) ?>"><small class="hint">0 = إظهار الكل بلا قائمة «المزيد».</small></div>
      <div><label class="lbl">شريط الأخبار العاجلة</label>
        <select class="in" name="ticker_style"><?php foreach (['scroll' => 'متحرك (شريط متدفق)', 'rotate' => 'متبدّل (خبر واحد بأسهم)', 'off' => 'مخفي'] as $tk => $tl): ?><option value="<?= $tk ?>" <?= $S('ticker_style') === $tk ? 'selected' : '' ?>><?= e($tl) ?></option><?php endforeach; ?></select>
        <small class="hint">يظهر الشريط فقط إذا كان «الشريط العاجل» مفعّلاً في الإعدادات العامة.</small></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="live_search" value="1" <?= $S('live_search') !== '0' ? 'checked' : '' ?>><span><strong>البحث الفوري</strong> <small>(نتائج منسدلة أثناء الكتابة في ترويسة الموقع)</small></span></label></div>
    </div>
  </section>
