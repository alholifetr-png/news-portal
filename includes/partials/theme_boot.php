<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/partials/theme_boot.php
 *  Description : تهيئة الوضع الليلي قبل الرسم
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)
$__nmOn = !function_exists('night_mode_enabled') || night_mode_enabled((string)($themeScope ?? 'site'));
if (!$__nmOn): // الوضع الليلي موقوف من لوحة التحكم: نفرض النهاري ونخفي زر التبديل ?>
<script>document.documentElement.removeAttribute('data-theme');</script>
<style>[data-theme-toggle]{display:none!important}</style>
<?php return; endif; ?>
<script>
(function(){
  try{if(localStorage.getItem('newsroom_theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}
  document.addEventListener('click',function(ev){
    var b=ev.target&&ev.target.closest?ev.target.closest('[data-theme-toggle]'):null;
    if(!b)return;
    var d=document.documentElement.getAttribute('data-theme')!=='dark';
    if(d)document.documentElement.setAttribute('data-theme','dark');else document.documentElement.removeAttribute('data-theme');
    b.setAttribute('aria-pressed',d?'true':'false');
    try{localStorage.setItem('newsroom_theme',d?'dark':'light');}catch(e){}
  });
  document.addEventListener('DOMContentLoaded',function(){
    var d=document.documentElement.getAttribute('data-theme')==='dark';
    document.querySelectorAll('[data-theme-toggle]').forEach(function(b){b.setAttribute('aria-pressed',d?'true':'false');});
  });
})();
</script>
