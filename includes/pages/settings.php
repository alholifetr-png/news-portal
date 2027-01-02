<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings.php
 *  Description : صفحة إعدادات الموقع
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
require_once APP_ROOT . '/includes/demo.php';
require_once APP_ROOT . '/includes/upload.php';
$user = require_panel(PANEL);
if ($user['role'] !== 'admin') {
    deny();
}

$socialFields = [
    'x'         => 'إكس (تويتر)',
    'instagram' => 'إنستغرام',
    'youtube'   => 'يوتيوب',
    'facebook'  => 'فيسبوك',
    'telegram'  => 'تيليجرام',
    'whatsapp'  => 'واتساب (قناة)',
    'tiktok'    => 'تيك توك',
    'snapchat'  => 'سناب شات',
    'linkedin'  => 'لينكدإن',
];

$adSlots = [
    'ad_header'      => 'إعلان أعلى الموقع (Header)',
    'ad_home_mid'    => 'إعلان منتصف الرئيسية',
    'ad_article_top' => 'إعلان أعلى المقال',
    'ad_article_mid' => 'إعلان وسط المقال (بعد الفقرة الثانية)',
    'ad_sidebar'     => 'إعلان الشريط الجانبي (Sidebar)',
];

$settingsTabs = settings_tabs();
$tab = is_post() ? post_str('active_tab', get_str('tab', 'general')) : get_str('tab', 'general');
if (!isset($settingsTabs[$tab])) {
    $tab = 'general';
}
$tabUrl = panel_url('settings.php') . ($tab === 'general' ? '' : '?tab=' . rawurlencode($tab));
$stHide = fn(string $g): string => $g === $tab ? '' : ' hidden';

$action = panel_post_action();
if ($action === 'save') {
    $logoErrors = [];
    $r2Errors = [];
    $r2Want = isset($_POST['r2_enabled']);

    settings_begin_batch();
    try {
        $text = ['site_name' => 120, 'site_tagline' => 160, 'site_description' => 300, 'footer_about' => 400, 'header_menu' => 2000, 'footer_menu' => 2000, 'footer_text' => 200, 'contact_email' => 160];
        foreach ($text as $k => $max) {
            set_setting($k, mb_substr(post_str($k), 0, $max));
        }
        $siteUrl = rtrim(post_str('site_url'), '/');
        set_setting('site_url', preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $siteUrl) ? $siteUrl : '');

        $pCol = post_str('primary_color', '#006838');
        $aCol = post_str('accent_color', '#c8a24a');
        set_setting('primary_color', preg_match('/^#[0-9a-fA-F]{6}$/', $pCol) ? $pCol : '#006838');
        set_setting('accent_color', preg_match('/^#[0-9a-fA-F]{6}$/', $aCol) ? $aCol : '#c8a24a');
        foreach (['videos', 'audios'] as $mod) {
            set_setting('module_' . $mod, isset($_POST['module_' . $mod]) ? '1' : '0');
        }
        apply_preset(post_str('apply_preset')); // بعد الألوان حتى تسري ألوان النوع المختار

        /* ---------- الشعار (رفع مباشر أو رابط/مسار) + الشعار البديل للخلفية الداكنة ---------- */
        foreach (['site_logo' => 'logo_file', 'site_logo_dark' => 'logo_dark_file'] as $lk => $fk) {
            $val = ltrim(post_str($lk), '/');
            if (isset($_POST['remove_' . $lk])) {
                $val = '';
            }
            if (!preg_match('~^https?://~i', $val) && !($val === '' || (strpos($val, '..') === false && preg_match('~^(r2:)?[A-Za-z0-9_.\-/]+\.(png|jpe?g|webp|svg|gif)$~i', $val)))) {
                $val = '';
            }
            $f = $_FILES[$fk] ?? null;
            if (is_array($f) && (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $up = save_uploaded_image($f);
                    if (!empty($up['thumb'])) {
                        delete_upload((string)$up['thumb']);
                    }
                    $p = (string)$up['path'];
                    $val = is_r2_path($p) ? $p : 'uploads/' . ltrim($p, '/');
                } catch (Throwable $ex) {
                    $logoErrors[] = ($lk === 'site_logo' ? 'الشعار' : 'الشعار البديل') . ': ' . $ex->getMessage();
                }
            }
            set_setting($lk, mb_substr($val, 0, 255));
        }
        foreach (logo_choices() as $ck => $allowed) {
            $cv = post_str($ck, $allowed[0]);
            set_setting($ck, in_array($cv, $allowed, true) ? $cv : $allowed[0]);
        }

        foreach (array_keys($socialFields) as $s) {
            $v = post_str('social_' . $s);
            set_setting('social_' . $s, preg_match('~^https?://~i', $v) ? mb_substr($v, 0, 250) : '');
        }
        set_setting('per_page', (string)min(48, max(6, post_int('per_page', 12))));
        set_setting('max_image_mb', (string)min(30, max(1, post_int('max_image_mb', 8))));
        set_setting('max_video_mb', (string)min(2000, max(5, post_int('max_video_mb', 200))));
        set_setting('max_audio_mb', (string)min(500, max(1, post_int('max_audio_mb', 50))));
        set_setting('ticker_enabled', isset($_POST['ticker_enabled']) ? '1' : '0');

        /* ---------- فحص الوسائط ومكافحة الفيروسات ---------- */
        set_setting('av_deep_scan', isset($_POST['av_deep_scan']) ? '1' : '0');
        set_setting('av_clamav_enabled', isset($_POST['av_clamav_enabled']) ? '1' : '0');
        set_setting('av_fail_closed', isset($_POST['av_fail_closed']) ? '1' : '0');
        $avSock = trim(post_str('av_clamav_socket', '/var/run/clamav/clamd.ctl'));
        if ($avSock === '' || strpos($avSock, '..') !== false || !preg_match('~^(?:unix://|tcp://)?[A-Za-z0-9_.\-/:]{3,180}$~', $avSock)) {
            $avSock = '/var/run/clamav/clamd.ctl';
        }
        set_setting('av_clamav_socket', $avSock);

        $lm = post_str('login_mode', 'password');
        set_setting('login_mode', in_array($lm, ['otp_2fa', 'totp_2fa'], true) ? $lm : 'password');
        $mf = post_str('mail_from');
        set_setting('mail_from', filter_var($mf, FILTER_VALIDATE_EMAIL) ? $mf : '');
        set_setting('smtp_host', mb_substr(post_str('smtp_host'), 0, 150));
        set_setting('smtp_port', (string)min(65535, max(1, post_int('smtp_port', 587))));
        set_setting('smtp_user', mb_substr(post_str('smtp_user'), 0, 150));
        if (isset($_POST['smtp_pass']) && (string)$_POST['smtp_pass'] !== '') {
            set_setting('smtp_pass', (string)$_POST['smtp_pass']);
        } elseif (post_str('smtp_host') === '') {
            set_setting('smtp_pass', '');
        }

        /* ---------- الوضع الليلي ---------- */
        set_setting('night_mode_site', isset($_POST['night_mode_site']) ? '1' : '0');
        set_setting('night_mode_panel', isset($_POST['night_mode_panel']) ? '1' : '0');

        /* ---------- مخصّص الصفحة الرئيسية ---------- */
        if (isset($_POST['hs_present'])) {
            foreach (['videos', 'photos', 'audios', 'tags'] as $block) {
                set_setting('home_block_' . $block, isset($_POST['home_block_' . $block]) ? '1' : '0');
            }
            $rows = [];
            $tplKeys = array_keys(home_templates());
            foreach (array_filter(all_categories(), fn($c) => empty($c['link_url'])) as $c) {
                $cid = (int)$c['id'];
                $t = (string)($_POST['hs_tpl'][$cid] ?? 'split');
                $rows[] = ['c' => $cid, 't' => in_array($t, $tplKeys, true) ? $t : 'split', 's' => isset($_POST['hs_show'][$cid]) ? 1 : 0, 'o' => (int)($_POST['hs_order'][$cid] ?? 99)];
            }
            usort($rows, fn($a, $b) => $a['o'] <=> $b['o']);
            set_setting('home_sections', json_encode(array_map(fn($r) => ['c' => $r['c'], 't' => $r['t'], 's' => $r['s']], $rows), JSON_UNESCAPED_UNICODE));
            set_setting('home_show_authors', isset($_POST['home_show_authors']) ? '1' : '0');
            set_setting('home_show_opinion', isset($_POST['home_show_opinion']) ? '1' : '0');
            set_setting('home_opinion_cat', (string)max(0, (int)($_POST['home_opinion_cat'] ?? 0)));
            set_setting('nav_more_after', (string)max(0, min(30, (int)post_str('nav_more_after', '7'))));
            $ts = (string)($_POST['ticker_style'] ?? 'scroll');
            set_setting('ticker_style', in_array($ts, ['scroll', 'rotate', 'off'], true) ? $ts : 'scroll');
            set_setting('live_search', isset($_POST['live_search']) ? '1' : '0');
        }

        set_setting('newsletter_enabled', isset($_POST['newsletter_enabled']) ? '1' : '0');
        set_setting('newsletter_intro', mb_substr(post_str('newsletter_intro'), 0, 200));
        set_setting('newsletter_batch', (string)max(5, min(100, (int)post_str('newsletter_batch', '40'))));
        set_setting('breaking_alerts', isset($_POST['breaking_alerts']) ? '1' : '0');
        set_setting('breaking_poll', (string)max(30, min(600, (int)post_str('breaking_poll', '60'))));

        /* ---------- الذكاء الاصطناعي والتبديل التلقائي ---------- */
        set_setting('ai_enabled', isset($_POST['ai_enabled']) ? '1' : '0');
        $aiProv = post_str('ai_provider');
        set_setting('ai_provider', isset(AI_PROVIDERS[$aiProv]) ? $aiProv : 'gemini');
        foreach (['ai_gemini_key', 'ai_groq_key', 'ai_openai_key', 'ai_api_key'] as $kName) {
            $kNew = trim((string)($_POST[$kName] ?? ''));
            if (isset($_POST[$kName . '_remove'])) {
                set_setting($kName, '');
            } elseif ($kNew !== '') {
                $parts = array_values(array_filter(preg_split('/[\s,،]+/u', $kNew) ?: [], fn($x) => $x !== ''));
                $validKeys = [];
                $badKey = false;
                foreach ($parts as $kp) {
                    if (preg_match('/^[A-Za-z0-9_.\-]{20,300}$/', $kp)) {
                        $validKeys[] = $kp;
                    } else {
                        $badKey = true;
                        break;
                    }
                }
                if (!$badKey && $validKeys !== []) {
                    set_setting($kName, implode(', ', array_unique($validKeys)));
                } else {
                    flash('error', 'صيغة مفتاح API غير صحيحة؛ لم يُحفظ.');
                }
            }
        }
        $mGem = post_str('ai_model_gemini');
        set_setting('ai_model_gemini', isset(AI_MODELS_BY_PROVIDER['gemini'][$mGem]) ? $mGem : 'gemini-3.8-flash');
        $mG = post_str('ai_model_groq');
        set_setting('ai_model_groq', isset(AI_MODELS_BY_PROVIDER['groq'][$mG]) ? $mG : 'openai/gpt-oss-120b');
        $mO = post_str('ai_model_openai');
        set_setting('ai_model_openai', isset(AI_MODELS_BY_PROVIDER['openai'][$mO]) ? $mO : 'gpt-6-luna');
        $mA = post_str('ai_model');
        set_setting('ai_model', isset(AI_MODELS_BY_PROVIDER['anthropic'][$mA]) ? $mA : 'claude-haiku-5-5');

        set_setting('ai_failover_enabled', isset($_POST['ai_failover_enabled']) ? '1' : '0');
        set_setting('ai_failover_providers', isset($_POST['ai_failover_providers']) ? '1' : '0');
        $rawOrder = array_values(array_filter(array_map('trim', explode(',', post_str('ai_fallback_order'))), fn($p) => isset(AI_PROVIDERS[$p])));
        foreach (array_keys(AI_PROVIDERS) as $ap) {
            if (!in_array($ap, $rawOrder, true)) {
                $rawOrder[] = $ap;
            }
        }
        set_setting('ai_fallback_order', implode(',', $rawOrder));
        set_setting('ai_cooldown_sec', (string)min(3600, max(30, post_int('ai_cooldown_sec', 180))));
        foreach (array_keys(AI_PROVIDERS) as $ap) {
            $cmRaw = post_str('ai_custom_models_' . $ap);
            $cmParts = preg_split('/[\r\n,،]+/u', $cmRaw) ?: [];
            $cmValid = [];
            foreach ($cmParts as $cm) {
                $cm = trim($cm);
                if ($cm !== '' && preg_match('/^[A-Za-z0-9._:\/\-]{2,120}$/', $cm) && !in_array($cm, $cmValid, true)) {
                    $cmValid[] = $cm;
                }
            }
            set_setting('ai_custom_models_' . $ap, implode(', ', array_slice($cmValid, 0, 12)));
        }

        set_setting('ai_reader_summary', isset($_POST['ai_reader_summary']) ? '1' : '0');
        set_setting('ai_reader_translate', isset($_POST['ai_reader_translate']) ? '1' : '0');
        $aiLangs = array_values(array_filter((array)($_POST['ai_langs'] ?? []), fn($c) => is_string($c) && isset(ai_languages()[$c])));
        set_setting('ai_langs', implode(',', $aiLangs ?: ['en']));
        set_setting('ai_daily_limit', (string)min(100000, max(10, post_int('ai_daily_limit', 300))));
        set_setting('ai_ip_limit', (string)min(200, max(3, post_int('ai_ip_limit', 12))));

        set_setting('tts_enabled', isset($_POST['tts_enabled']) ? '1' : '0');
        set_setting('members_register', isset($_POST['members_register']) ? '1' : '0');
        set_setting('members_verify_email', isset($_POST['members_verify_email']) ? '1' : '0');
        foreach (['comments_news', 'comments_media', 'comments_video', 'comments_audio'] as $ck) {
            set_setting($ck, isset($_POST[$ck]) ? '1' : '0');
        }
        set_setting('google_login', isset($_POST['google_login']) ? '1' : '0');
        set_setting('google_client_id', mb_substr(post_str('google_client_id'), 0, 200));
        if (post_str('google_client_secret') !== '') {
            set_setting('google_client_secret', mb_substr(post_str('google_client_secret'), 0, 200));
        }
        $cm = post_str('comments_moderation', 'all');
        set_setting('comments_moderation', in_array($cm, ['off', 'new', 'all'], true) ? $cm : 'all');

        $osId = post_str('onesignal_app_id');
        set_setting('onesignal_app_id', preg_match('/^[0-9a-f\-]{36}$/i', $osId) ? $osId : '');

        set_setting('ads_enabled', isset($_POST['ads_enabled']) ? '1' : '0');
        foreach (array_keys($adSlots) as $ak) {
            set_setting($ak, trim((string)($_POST[$ak] ?? '')));
            set_setting($ak . '_on', isset($_POST[$ak . '_on']) ? '1' : '0');
            foreach (['_from', '_to'] as $edge) {
                $d = post_str($ak . $edge);
                set_setting($ak . $edge, preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '');
            }
        }

        // ads.txt: يُكتب ملفاً في جذر الموقع، ولا نلمس ملفاً أُنشئ يدوياً ما دام الحقل فارغاً
        $adsTxt = trim(str_replace("\r", '', (string)($_POST['ads_txt'] ?? '')));
        $hadAdsTxt = (string)setting('ads_txt', '') !== '';
        set_setting('ads_txt', mb_substr($adsTxt, 0, 20000));
        if ($adsTxt !== '') {
            if (@file_put_contents(APP_ROOT . '/ads.txt', mb_substr($adsTxt, 0, 20000) . "\n", LOCK_EX) === false) {
                flash('error', 'تعذّرت كتابة ads.txt. تحقق من صلاحيات مجلد الموقع.');
            }
        } elseif ($hadAdsTxt) {
            @unlink(APP_ROOT . '/ads.txt');
        }

        /* ---------- Cloudflare R2 (اختياري) ---------- */
        $r2Media = isset($_POST['r2_media']);
        $r2Backup = isset($_POST['r2_backup']);
        $acct = strtolower(post_str('r2_account_id'));
        $acct = preg_match('/^[0-9a-f]{32}$/', $acct) ? $acct : '';
        $ak = post_str('r2_access_key');
        $ak = preg_match('/^[A-Za-z0-9_\-]{16,128}$/', $ak) ? $ak : '';
        $skNew = post_str('r2_secret_key');
        $skNew = preg_match('~^[A-Za-z0-9_\-/+=]{16,200}$~', $skNew) ? $skNew : '';
        $bucketRe = '/^[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]$/';
        $b1 = post_str('r2_bucket');
        $b1 = preg_match($bucketRe, $b1) ? $b1 : '';
        $b2 = post_str('r2_backup_bucket');
        $b2 = preg_match($bucketRe, $b2) ? $b2 : '';
        $pub = rtrim(post_str('r2_public_url'), '/');
        $pub = preg_match('~^https://[^\s/?#]+(/[^\s?#]*)?$~i', $pub) ? $pub : '';
        $pre = trim(str_replace('\\', '/', post_str('r2_prefix')), '/ ');
        $pre = ($pre !== '' && preg_match('~^[A-Za-z0-9._\-/]{1,60}$~', $pre) && strpos($pre, '..') === false) ? $pre : '';
        $juri = post_str('r2_jurisdiction');
        $keep = (string)min(365, max(1, post_int('r2_backup_keep', 7)));
        $every = (string)min(90, max(1, post_int('r2_backup_interval', 1)));

        set_setting('r2_account_id', $acct);
        set_setting('r2_access_key', $ak);
        if ($skNew !== '') {
            set_setting('r2_secret_key', $skNew);
        }
        set_setting('r2_jurisdiction', in_array($juri, ['eu', 'fedramp'], true) ? $juri : '');
        set_setting('r2_bucket', $b1);
        set_setting('r2_public_url', $pub);
        set_setting('r2_prefix', $pre);
        set_setting('r2_backup_bucket', $b2);
        set_setting('r2_backup_keep', $keep);
        set_setting('r2_backup_interval', $every);
        set_setting('r2_media', $r2Media ? '1' : '0');
        set_setting('r2_backup', $r2Backup ? '1' : '0');
        set_setting('r2_delete_local', isset($_POST['r2_delete_local']) ? '1' : '0');
        set_setting('r2_backup_delete_local', isset($_POST['r2_backup_delete_local']) ? '1' : '0');

        if ($r2Want) {
            $haveSecret = $skNew !== '' || trim((string)setting('r2_secret_key', '')) !== '';
            if ($acct === '' || $ak === '' || !$haveSecret) {
                $r2Errors[] = 'أكمل Account ID و Access Key ID و Secret Access Key بصيغة صحيحة.';
            }
            if (!$r2Media && !$r2Backup) {
                $r2Errors[] = 'اختر ما تريد ربطه: الصور والفيديو و/أو النسخ الاحتياطي.';
            }
            if ($r2Media && ($b1 === '' || $pub === '')) {
                $r2Errors[] = 'لرفع الوسائط أدخل اسم الحاوية (Bucket) صحيحاً ورابطها العام بصيغة https://.';
            }
            if ($r2Backup && $b2 === '') {
                $r2Errors[] = 'للنسخ الاحتياطي أدخل اسم حاوية صحيحاً (يُفضّل أن تكون خاصة).';
            }
            if ($r2Media && $r2Backup && $b1 !== '' && $b1 === $b2) {
                $r2Errors[] = 'حاوية النسخ الاحتياطي يجب أن تكون منفصلة عن حاوية الوسائط العامة، لأن النسخ تحوي بيانات الموقع الحساسة.';
            }
        }
        set_setting('r2_enabled', ($r2Want && !$r2Errors) ? '1' : '0');
    } finally {
        settings_end_batch();
    }

    if (ai_enabled() && !is_dir(ai_dir())) {
        @mkdir(ai_dir(), 0755, true);
    }
    ai_health_reset();
    log_activity('settings.update', 'settings', null, 'تحديث إعدادات الموقع');
    cache_flush();
    flash('success', 'تم حفظ الإعدادات.');
    foreach ($logoErrors as $le) {
        flash('error', $le);
    }
    if ($r2Errors) {
        flash('error', 'لم يُفعَّل ربط Cloudflare R2: ' . implode(' ', $r2Errors));
    } elseif ($r2Want) {
        flash('success', 'تم حفظ إعدادات Cloudflare R2. استخدم زر «اختبار الاتصال» للتحقق من الربط.');
    }
    redirect($tabUrl);
}
if ($action === 'test_clamav') {
    if (function_exists('media_clamav_ping')) {
        $ping = media_clamav_ping();
        flash(!empty($ping['ok']) ? 'success' : 'error', (string)($ping['msg'] ?? 'تعذّر فحص ClamAV.'));
    } else {
        flash('error', 'وحدة فحص الفيروسات غير محمّلة.');
    }
    redirect($tabUrl . '#av-scanner');
}
if ($action === 'ai_test') {
    if (!ai_has_any_key()) {
        flash('error', 'احفظ مفتاح API واحداً على الأقل أولاً ثم اختبر الاتصال.');
    } else {
        try {
            $r = ai_call_detailed('أجب بكلمة واحدة فقط.', 'قل: جاهز', 24);
            $provName = ai_provider_label($r['provider']);
            $note = $r['failover'] ? ' (تم التحويل التلقائي من المزوّد الأساسي!)' : '';
            flash('success', 'نجح الاتصال بـ ' . $provName . ' (' . $r['model'] . ') خلال ' . $r['ms'] . ' مللي ثانية' . $note . ' — الرد: ' . mb_substr($r['text'], 0, 40));
        } catch (RuntimeException $ex) {
            flash('error', 'فشل الاختبار: ' . $ex->getMessage());
        }
    }
    redirect($tabUrl . '#ai');
}
if ($action === 'ai_test_all') {
    $results = ai_test_all_providers();
    if (!$results) {
        flash('error', 'لا توجد مفاتيح API محفوظة لأي مزوّد.');
    } else {
        foreach ($results as $tr) {
            $name = ai_provider_label((string)$tr['provider']) . ' (' . $tr['model'] . ')';
            if (!empty($tr['ok'])) {
                flash('success', $name . ': متصل ✓ (' . (int)$tr['ms'] . ' مللي ثانية)');
            } else {
                flash('error', $name . ': فشل — ' . (string)$tr['error']);
            }
        }
    }
    redirect($tabUrl . '#ai');
}
if ($action === 'ai_reset_health') {
    ai_health_reset();
    flash('success', 'تم تصفير حالة التهدئة لجميع النماذج والمزودين.');
    redirect($tabUrl . '#ai');
}
if ($action === 'r2_test') {
    foreach (r2_test() as [$t, $m]) {
        flash($t, $m);
    }
    redirect($tabUrl . '#r2');
}
if ($action === 'r2_regen_key') {
    r2_cron_key(true);
    flash('success', 'تم إنشاء مفتاح كرون جديد (المفتاح القديم لم يعد يعمل).');
    redirect($tabUrl . '#r2');
}
if ($action === 'r2_migrate') {
    $res = r2_migrate_batch(['t' => post_int('t'), 'last' => post_int('last')]);
    $res['pending'] = r2_pending_count();
    if ($res['moved'] > 0) {
        log_activity('media.migrate', 'media', null, 'نقل ' . $res['moved'] . ' ملف إلى R2');
    }
    json_out(['ok' => $res['error'] === '' || $res['moved'] > 0] + $res);
}
if ($action === 'test_email') {
    $ok = send_site_email((string)$user['email'], 'اختبار إرسال البريد - ' . setting('site_name'), "مرحباً {$user['name']},\n\nهذه رسالة تجريبية للتأكد من عمل إرسال رموز الدخول بنجاح.\n");
    flash($ok ? 'success' : 'error', $ok ? 'أُرسلت رسالة تجريبية إلى بريدك (' . $user['email'] . ').' : 'فشل إرسال البريد. تأكد من إعدادات SMTP أو خدمة البريد في السيرفر.');
    redirect($tabUrl);
}
if ($action === 'flush_cache') {
    cache_flush();
    flash('success', 'تم تفريغ ذاكرة التخزين المؤقت (الكاش) بنجاح.');
    redirect($tabUrl);
}
if ($action === 'prune_logs') {
    $n = db_delete('activity_log', 'created_at < ?', [date('Y-m-d H:i:s', strtotime('-90 days'))]);
    flash('success', "تم حذف {$n} سجل نشاط أقدم من 90 يوماً.");
    redirect($tabUrl);
}
if ($action === 'backup_db') {
    log_activity('db.backup', 'settings', null, 'تنزيل نسخة احتياطية من قاعدة البيانات');
    $name = 'backup_' . date('Y-m-d_Hi');
    if (db_driver() === 'sqlite') {
        $p = cfg('db', [])['sqlite_path'] ?? '';
        if ($p && is_file($p)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $name . '.sqlite"');
            readfile($p);
            exit;
        }
    } else {
        $pdo = db();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.sql"');
        echo "-- Newsroom SQL Backup (" . date('c') . ")\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
            $tblEsc = str_replace('`', '``', (string)$tbl);
            $cr = $pdo->query("SHOW CREATE TABLE `{$tblEsc}`")->fetch(PDO::FETCH_NUM);
            echo "DROP TABLE IF EXISTS `{$tblEsc}`;\n" . $cr[1] . ";\n\n";
            $st = $pdo->query("SELECT * FROM `{$tblEsc}`");
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
                $colsEsc = array_map(fn($c) => str_replace('`', '``', (string)$c), array_keys($row));
                echo "INSERT INTO `{$tblEsc}` (`" . implode('`,`', $colsEsc) . "`) VALUES (" . implode(',', $vals) . ");\n";
            }
            echo "\n";
        }
        echo "SET FOREIGN_KEY_CHECKS=1;\n";
        exit;
    }
}
if ($action === 'delete_demo') {
    $n = delete_demo_content();
    log_activity('demo.delete', 'settings', null, 'حذف المحتوى التجريبي');
    flash('success', $n ? 'تم حذف المحتوى التجريبي.' : 'لا يوجد محتوى تجريبي لحذفه.');
    redirect($tabUrl);
}

$hasDemo = trim((string)setting('demo_ids', '')) !== '';
$S = fn(string $k) => (string)setting($k, '');
panel_begin('إعدادات الموقع — ' . $settingsTabs[$tab][0], 'settings');
?>
<div class="set-layout">
<aside class="set-side">
  <div class="input-ic set-search"><?= icon('search', 17) ?><input type="search" id="set-q" placeholder="ابحث في الإعدادات..." aria-label="ابحث في الإعدادات" autocomplete="off"></div>
  <nav class="stabs" aria-label="أقسام الإعدادات" id="settings-stabs" data-base="<?= e(panel_url('settings.php')) ?>">
  <?php
  $setGroups = ['الموقع' => ['general', 'appearance', 'home'], 'التواصل' => ['social', 'newsletter', 'alerts'], 'الأعضاء والأمان' => ['members'], 'الخدمات' => ['ai', 'storage', 'ads'], 'النظام' => ['maintenance']];
  $known = array_merge(...array_values($setGroups));
  $extra = array_values(array_diff(array_keys($settingsTabs), $known));
  if ($extra) { $setGroups['أخرى'] = $extra; }
  foreach ($setGroups as $gl => $keys): ?>
    <div class="stab-group"><?= e($gl) ?></div>
    <?php foreach ($keys as $tk): if (!isset($settingsTabs[$tk])) { continue; } [$tl, $ti] = $settingsTabs[$tk]; ?>
      <button type="button" class="stab<?= $tk === $tab ? ' is-active' : '' ?>" data-stab-btn="<?= e($tk) ?>"><?= icon($ti, 16) ?><span><?= e($tl) ?></span></button>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </nav>
</aside>
<div class="set-main">
<p class="muted-center" id="set-none" hidden>لا توجد إعدادات مطابقة.</p>
<form method="post" class="settings" id="settings-form" autocomplete="off" enctype="multipart/form-data" data-dirty="0" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <input type="hidden" name="active_tab" id="active-tab" value="<?= e($tab) ?>">

  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>الهوية والعناوين</h3></div>
    <div class="form-grid">
      <div><label class="lbl">اسم الموقع</label><input class="in" name="site_name" value="<?= e($S('site_name')) ?>" maxlength="120"></div>
      <div><label class="lbl">الشعار النصي (تحت الاسم)</label><input class="in" name="site_tagline" value="<?= e($S('site_tagline')) ?>" maxlength="160"></div>
      <div class="span-2"><label class="lbl">وصف الموقع (لمحركات البحث)</label><textarea class="in" name="site_description" rows="2" maxlength="300"><?= e($S('site_description')) ?></textarea></div>
      <div class="span-2"><label class="lbl">رابط الموقع الكامل <small>(مهم لروابط المشاركة وRSS والسايت ماب — مثال https://example.com — بدون مسار المجلد الفرعي؛ يُضاف تلقائياً)</small></label><input class="in" dir="ltr" name="site_url" value="<?= e($S('site_url')) ?>" placeholder="https://example.com"></div>
    </div>
  </section>

  <section class="panel-card" id="logo" data-stab="appearance"<?= $stHide('appearance') ?>>
    <div class="card-head"><h3>الألوان والشعار وترويسة الموقع</h3></div>

    <div class="lp" id="lp" data-htheme="<?= e(logo_opt('header_theme')) ?>" data-hlayout="<?= e(logo_opt('header_layout')) ?>" data-logo="<?= e(logo_opt('logo_display')) ?>" data-night="0" aria-label="معاينة حية للهيدر">
      <div class="lp-bar">
        <span class="lp-brand">
          <span class="lp-crest" id="lp-crest"></span>
          <span class="lp-text" id="lp-text"><strong id="lp-name"><?= e($S('site_name')) ?></strong><small id="lp-tag"><?= e($S('site_tagline')) ?></small></span>
        </span>
        <span class="lp-search"><i></i><b></b></span>
      </div>
      <div class="lp-nav"><span>الرئيسية</span><span>محليات</span><span>اقتصاد</span><span>رياضة</span></div>
    </div>
    <template id="lp-default-crest"><?= brand_crest_svg(54) ?></template>
    <div class="lp-modes" role="group" aria-label="وضع المعاينة">
      <span class="lp-modes-t">معاينة قبل الحفظ:</span>
      <button class="btn btn-ghost is-on" type="button" data-lp-mode="day"><?= icon('sun', 15) ?> الوضع النهاري</button>
      <button class="btn btn-ghost" type="button" data-lp-mode="night"><?= icon('moon', 15) ?> الوضع الليلي</button>
      <input type="checkbox" id="lp-night" hidden>
    </div>

    <div class="form-grid">
      <div class="span-2">
        <label class="lbl">تهيئة حسب نوع الموقع (تغيّر الألوان وتضيف التصنيفات الناقصة)</label>
        <select class="in" name="apply_preset"><option value="">— بلا تغيير —</option>
          <?php foreach (site_presets() as $pk => $pv): ?><option value="<?= e($pk) ?>"><?= e($pv['label']) ?></option><?php endforeach; ?>
        </select>
        <?php foreach (['videos' => 'قسم الفيديو', 'audios' => 'قسم الصوتيات'] as $mk => $ml): ?>
          <label class="chk"><input type="checkbox" name="module_<?= $mk ?>" value="1" <?= module_on($mk) ? 'checked' : '' ?>><span><?= e($ml) ?></span></label>
        <?php endforeach; ?>
      </div>
      <div>
        <label class="lbl">اللون الأساسي</label>
        <input class="in in-color" type="color" name="primary_color" value="<?= e($S('primary_color') ?: '#006838') ?>">
      </div>
      <div>
        <label class="lbl">لون التمييز (الذهبي)</label>
        <input class="in in-color" type="color" name="accent_color" value="<?= e($S('accent_color') ?: '#c8a24a') ?>">
      </div>

      <div class="chk-col"><label class="chk"><input type="checkbox" name="night_mode_site" value="1" <?= night_mode_enabled('site') ? 'checked' : '' ?>><span><strong>الوضع الليلي في الموقع العام</strong> <small>(عند الإيقاف يختفي زر التبديل ويُعرض الموقع بالوضع النهاري للجميع)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="night_mode_panel" value="1" <?= night_mode_enabled('panel') ? 'checked' : '' ?>><span><strong>الوضع الليلي في لوحة التحكم</strong> <small>(عند الإيقاف تُعرض لوحات الإدارة بالوضع النهاري فقط)</small></span></label></div>

      <div class="span-2 logo-field" data-logo-field="site_logo">
        <label class="lbl">الشعار <small>(PNG / WEBP / JPG / GIF — تُحفظ الشفافية، ويُرفع إلى R2 تلقائياً إن كان مفعّلاً)</small></label>
        <div class="logo-row">
          <input class="in" type="file" name="logo_file" accept="image/png,image/webp,image/jpeg,image/gif" data-logo-file>
          <?php if ($S('site_logo') !== ''): ?><label class="chk chk-inline"><input type="checkbox" name="remove_site_logo" value="1" data-logo-remove><span>إزالة الشعار</span></label><?php endif; ?>
        </div>
        <input class="in" dir="ltr" name="site_logo" value="<?= e($S('site_logo')) ?>" placeholder="أو رابط/مسار: https://example.com/logo.png أو uploads/images/logo.png" data-logo-url>
        <p class="hint">اتركه فارغاً لاستخدام الشعار الافتراضي.</p>
        <p class="hint logo-spec"><strong>المقاس المناسب:</strong> شعار أفقي عريض <bdi dir="ltr">600×180px</bdi> (نسبة 3:1) · شعار مربّع/أيقوني <bdi dir="ltr">256×256px</bdi> · الحد الأدنى للارتفاع <bdi dir="ltr">160px</bdi> ليبقى واضحاً على الشاشات عالية الدقة (يُعرض بارتفاع 42–78px). الأفضل PNG أو WEBP بخلفية شفافة، وبحجم أقل من 1MB. استخدم هنا النسخة <strong>الداكنة/الملوّنة</strong> المناسبة للخلفية الفاتحة.</p>
        <div class="logo-actions"><span class="logo-dim" data-logo-dim></span><button class="btn btn-gold" type="button" data-lp-go="day"><?= icon('eye', 15) ?> مشاهدة في الوضع النهاري</button></div>
      </div>

      <div class="span-2 logo-field" data-logo-field="site_logo_dark">
        <label class="lbl">شعار بديل للخلفية الداكنة <small>(اختياري — نسخة فاتحة/بيضاء من الشعار تُعرض تلقائياً على الهيدر الداكن والذيل ولوحة التحكم والوضع الليلي)</small></label>
        <div class="logo-row">
          <input class="in" type="file" name="logo_dark_file" accept="image/png,image/webp,image/jpeg,image/gif" data-logo-file>
          <?php if ($S('site_logo_dark') !== ''): ?><label class="chk chk-inline"><input type="checkbox" name="remove_site_logo_dark" value="1" data-logo-remove><span>إزالة الشعار البديل</span></label><?php endif; ?>
        </div>
        <input class="in" dir="ltr" name="site_logo_dark" value="<?= e($S('site_logo_dark')) ?>" placeholder="https://example.com/logo-light.png" data-logo-url>
        <p class="hint logo-spec"><strong>المقاس المناسب:</strong> نفس مقاس الشعار الأساسي تماماً (مثلاً <bdi dir="ltr">600×180px</bdi>) حتى لا يتغيّر الحجم عند التبديل. استخدم نسخة <strong>بيضاء أو فاتحة</strong> بخلفية شفافة تظهر بوضوح على الأخضر والداكن.</p>
        <div class="logo-actions"><span class="logo-dim" data-logo-dim></span><button class="btn btn-gold" type="button" data-lp-go="night"><?= icon('eye', 15) ?> مشاهدة في الوضع الليلي</button></div>
      </div>

      <div>
        <label class="lbl">طريقة عرض الشعار <small>(logo_display)</small></label>
        <select class="in" name="logo_display" data-lp="logo">
          <?php foreach (['both' => 'الشعار + اسم الموقع والوصف', 'logo' => 'الشعار فقط (للشعارات العريضة التي تضم الاسم)', 'text' => 'النص فقط'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_display') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint">في «الشعار فقط» يبقى اسم الموقع مقروءاً للقارئات الشاشة ومحركات البحث.</p>
      </div>
      <div>
        <label class="lbl">حجم الشعار <small>(logo_size)</small></label>
        <select class="in" name="logo_size" data-lp="size">
          <?php foreach (['sm' => 'صغير (42px)', 'md' => 'متوسط (54px)', 'lg' => 'كبير (66px)', 'xl' => 'كبير جداً (78px)'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_size') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint">يتدرّج الحجم تلقائياً على الجوال.</p>
      </div>
      <div>
        <label class="lbl">وضوح خلفية الشعار <small>(logo_backdrop)</small></label>
        <select class="in" name="logo_backdrop" data-lp="backdrop">
          <?php foreach (['none' => 'شفاف', 'card' => 'بطاقة بيضاء ناعمة (للشعارات الداكنة والملوّنة)', 'glass' => 'إطار زجاجي بلمسة ذهبية'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_backdrop') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">نمط خلفية الهيدر <small>(header_theme)</small></label>
        <select class="in" name="header_theme" data-lp="theme">
          <?php foreach (['green' => 'الهوية الخضراء', 'light' => 'خلفية فاتحة/بيضاء (تتحول تلقائياً في الوضع الليلي)', 'dark' => 'داكن أنيق'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('header_theme') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">تخطيط الهيدر <small>(header_layout)</small></label>
        <select class="in" name="header_layout" data-lp="layout">
          <?php foreach (['row' => 'أفقي (الشعار يميناً والبحث يساراً)', 'center' => 'صحفي متوسّط (الشعار متوسّط وبارز في الأعلى)'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('header_layout') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p class="hint">لتعديلات أعمق أنشئ الملف <code dir="ltr">assets/css/custom.css</code> وسيُحمّل تلقائياً بعد باقي الأنماط ولا يُمس عند التحديثات.</p>
  </section>

  <section class="panel-card" data-stab="social"<?= $stHide('social') ?>>
    <div class="card-head"><h3>حسابات التواصل الاجتماعي (تظهر في التذييل والشريط العلوي)</h3></div>
    <div class="form-grid">
      <?php foreach ($socialFields as $k => $l): ?>
        <div><label class="lbl"><?= e($l) ?></label><input class="in" dir="ltr" name="social_<?= e($k) ?>" value="<?= e($S('social_' . $k)) ?>" placeholder="https://"></div>
      <?php endforeach; ?>
      <div><label class="lbl">البريد العام للتواصل</label><input class="in" dir="ltr" type="email" name="contact_email" value="<?= e($S('contact_email')) ?>" placeholder="info@example.com"></div>
    </div>
    <p class="hint">اترك أي حقل فارغاً لإخفاء أيقونته من الموقع.</p>
  </section>

  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>التذييل والإشعارات</h3></div>
    <div class="form-grid">
      <div class="span-2"><label class="lbl">نبذة التذييل</label><textarea class="in" name="footer_about" rows="2" maxlength="400"><?= e($S('footer_about')) ?></textarea></div>
      <?php foreach (['header_menu' => 'روابط إضافية في الهيدر', 'footer_menu' => 'روابط إضافية في التذييل'] as $mk => $ml): ?>
        <div class="span-2"><label class="lbl"><?= e($ml) ?></label><textarea class="in" name="<?= e($mk) ?>" rows="3" maxlength="2000" placeholder="العنوان | https://example.com"><?= e($S($mk)) ?></textarea></div>
      <?php endforeach; ?>
      <div><label class="lbl">نص الحقوق</label><input class="in" name="footer_text" value="<?= e($S('footer_text')) ?>" maxlength="200" placeholder="اتركه فارغاً للنص الافتراضي"></div>
      <div><label class="lbl">معرّف OneSignal للإشعارات الفورية <small>(اختياري)</small></label><input class="in" dir="ltr" name="onesignal_app_id" value="<?= e($S('onesignal_app_id')) ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"></div>
    </div>
  </section>

  <section class="panel-card" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>التحقق بخطوتين وإعدادات البريد (SMTP)</h3></div>
    <div class="form-grid">
      <div>
        <label class="lbl">طريقة تسجيل دخول الفريق (المدير/المحرر/المراسل)</label>
        <select class="in" name="login_mode">
          <option value="password" <?= login_mode() === 'password' ? 'selected' : '' ?>>كلمة المرور فقط (مع TOTP اختياري إن فعّله المستخدم)</option>
          <option value="otp_2fa" <?= login_mode() === 'otp_2fa' ? 'selected' : '' ?>>كلمة المرور + رمز على البريد (اختبر البريد أولاً!)</option>
          <option value="totp_2fa" <?= login_mode() === 'totp_2fa' ? 'selected' : '' ?>>كلمة المرور + تطبيق المصادقة (TOTP) لمن فعّله — مُوصى به</option>
        </select>
      </div>
      <div><label class="lbl">بريد المرسل (From) <small>(اتركه فارغاً للتلقائي)</small></label><input class="in" dir="ltr" type="email" name="mail_from" value="<?= e($S('mail_from')) ?>" placeholder="no-reply@example.com"></div>
      <div><label class="lbl">خادم SMTP <small>(اتركه فارغاً لاستخدام بريد السيرفر الافتراضي)</small></label><input class="in" dir="ltr" name="smtp_host" value="<?= e($S('smtp_host')) ?>" placeholder="smtp.gmail.com"></div>
      <div><label class="lbl">منفذ SMTP <small>(587 لـ TLS أو 465 لـ SSL)</small></label><input class="in" dir="ltr" type="number" name="smtp_port" value="<?= e($S('smtp_port') ?: '587') ?>"></div>
      <div><label class="lbl">مستخدم SMTP</label><input class="in" dir="ltr" name="smtp_user" value="<?= e($S('smtp_user')) ?>" autocomplete="off"></div>
      <div><label class="lbl">كلمة مرور SMTP <?= $S('smtp_pass') !== '' ? '<small>(محفوظة — اتركها فارغة للإبقاء عليها)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="smtp_pass" autocomplete="new-password"></div>
    </div>
  </section>

  <section class="panel-card" id="av-scanner" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>فحص الصور والفيديو والصوتيات من الفيروسات والبرامج الخبيثة</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="av_deep_scan" value="1" <?= $S('av_deep_scan') !== '0' ? 'checked' : '' ?>><span><strong>الفحص العميق التلقائي للمحتوى (موصى به دائماً)</strong> <small>(يتحقق من البصمة الثنائية الفعلية للحاوية ويمسح كامل الملف لاكتشاف حقن PHP/JS وملفات Polyglot والتنفيذية)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="av_clamav_enabled" value="1" <?= $S('av_clamav_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل محرك مكافحة الفيروسات ClamAV</strong> <small>(يفحص كل صورة وفيديو وملف صوتي عبر clamd أو clamscan قبل حفظه)</small></span></label></div>
      <div><label class="lbl">مقبس clamd أو عنوان TCP <small>(مثال: <code dir="ltr">/var/run/clamav/clamd.ctl</code> أو <code dir="ltr">127.0.0.1:3310</code>)</small></label><input class="in" dir="ltr" name="av_clamav_socket" value="<?= e($S('av_clamav_socket') ?: '/var/run/clamav/clamd.ctl') ?>" placeholder="/var/run/clamav/clamd.ctl"></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="av_fail_closed" value="1" <?= $S('av_fail_closed') === '1' ? 'checked' : '' ?>><span><strong>منع الرفع عند تعذر الوصول إلى ClamAV</strong> <small>(عند التعطيل يستمر الفحص العميق المدمج فقط إن تعطل clamd)</small></span></label></div>
    </div>
    <div class="btn-row" style="margin-top:12px">
      <button class="btn btn-soft" type="submit" form="av-test-form"><?= icon('shield', 17) ?> اختبار اتصال ClamAV الآن</button>
    </div>
  </section>

  <section class="panel-card" id="homecfg" data-stab="home"<?= $stHide('home') ?>>
    <div class="card-head"><h3>أقسام التصنيفات في الرئيسية</h3></div>
    <input type="hidden" name="hs_present" value="1">
    <div class="chk-col" style="margin-bottom:12px">
      <?php foreach (['videos' => 'الفيديو', 'photos' => 'مكتبة الصور', 'audios' => 'الصوتيات', 'tags' => 'الوسوم الشائعة'] as $bk => $bl): ?>
        <label class="chk"><input type="checkbox" name="home_block_<?= $bk ?>" value="1" <?= $S('home_block_' . $bk) !== '0' ? 'checked' : '' ?>><span>إظهار <?= e($bl) ?></span></label>
      <?php endforeach; ?>
    </div>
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

  <section class="panel-card" id="newsletter" data-stab="newsletter"<?= $stHide('newsletter') ?>>
    <div class="card-head"><h3>النشرة البريدية</h3><a class="btn btn-soft" href="<?= e(panel_url('subscribers.php')) ?>">إدارة المشتركين وإرسال الحملات</a></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="newsletter_enabled" value="1" <?= $S('newsletter_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل النشرة البريدية</strong> <small>(نموذج اشتراك في التذييل، مع تأكيد بالبريد وإلغاء بنقرة)</small></span></label></div>
      <div class="span-2"><label class="lbl">نص دعوة الاشتراك</label><input class="in" name="newsletter_intro" maxlength="200" value="<?= e($S('newsletter_intro')) ?>"></div>
      <div><label class="lbl">عدد الرسائل في الدفعة الواحدة</label><input class="in" type="number" min="5" max="100" name="newsletter_batch" value="<?= e($S('newsletter_batch')) ?>"></div>
    </div>
    <p class="hint">يحتاج الإرسال إلى بريد يعمل: اضبط SMTP من قسم «الأعضاء والبريد والأمان» ثم جرّب «إرسال رسالة تجريبية» من قسم الصيانة قبل أول حملة.</p>
  </section>

  <section class="panel-card" id="alerts" data-stab="alerts"<?= $stHide('alerts') ?>>
    <div class="card-head"><h3>تنبيهات الأخبار العاجلة</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="breaking_alerts" value="1" <?= $S('breaking_alerts') !== '0' ? 'checked' : '' ?>><span><strong>تنبيه الزوار بالخبر العاجل الجديد</strong> <small>(شريط منبثق أثناء تصفحهم، مع إشعار المتصفح إن وافقوا)</small></span></label></div>
      <div><label class="lbl">فاصل التحقق (ثانية)</label><input class="in" type="number" min="30" max="600" name="breaking_poll" value="<?= e($S('breaking_poll')) ?>"></div>
    </div>
    <p class="hint">يظهر التنبيه للزوار الذين يفتحون الموقع فقط (لا يصل لمن أغلق المتصفح)، ويُعتمد فيه آخر خبر منشور ومعلَّم «عاجل» خلال 6 ساعات. فاصل أقل = حمل أكثر على السيرفر.</p>
  </section>

  <section class="panel-card" id="ai" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>الذكاء الاصطناعي — التبديل التلقائي وتلخيص الأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="ai_enabled" value="1" <?= $S('ai_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل ميزات الذكاء الاصطناعي</strong> <small>(زرّا «لخّص» و«ترجم» للقراء وللمحررين + إضافة المدير الذكي)</small></span></label></div>
      <div class="span-2">
        <label class="lbl">المزوّد الأساسي المفضّل</label>
        <select class="in" name="ai_provider" id="ai-provider">
          <?php foreach (AI_PROVIDERS as $pk => $pl): ?><option value="<?= e($pk) ?>" <?= ai_provider() === $pk ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?>
        </select>
      </div>

      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_failover_enabled" value="1" <?= $S('ai_failover_enabled') !== '0' ? 'checked' : '' ?>><span><strong>التبديل التلقائي بين نماذج المزوّد نفسه</strong> <small>(عند امتلاء الحصة أو تعطل النموذج الأساسي ينتقل للنماذج البديلة)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_failover_providers" value="1" <?= $S('ai_failover_providers') !== '0' ? 'checked' : '' ?>><span><strong>الانتقال التلقائي لمزوّد آخر</strong> <small>(إن تعطل المزوّد الأساسي تماماً ينتقل تلقائياً لمزوّد آخر مضبوط)</small></span></label></div>

      <div>
        <label class="lbl">أولوية ترتيب المزودين الاحتياطيين</label>
        <?php $ordCur = $S('ai_fallback_order') ?: 'gemini,groq,openai,anthropic'; ?>
        <select class="in" name="ai_fallback_order">
          <?php foreach ([
            'gemini,groq,openai,anthropic' => 'المجاني السريع أولاً (Gemini ← Groq ← OpenAI ← Anthropic)',
            'groq,gemini,openai,anthropic' => 'السرعة القصوى أولاً (Groq ← Gemini ← OpenAI ← Anthropic)',
            'openai,anthropic,gemini,groq' => 'المدفوع أولاً (OpenAI ← Anthropic ← Gemini ← Groq)',
            'anthropic,openai,gemini,groq' => 'Claude أولاً (Anthropic ← OpenAI ← Gemini ← Groq)',
          ] as $ok => $ol): ?>
            <option value="<?= e($ok) ?>" <?= $ordCur === $ok ? 'selected' : '' ?>><?= e($ol) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">مدة تهدئة النموذج المتعطل (ثانية) <small>(30 إلى 3600)</small></label>
        <input class="in" type="number" min="30" max="3600" name="ai_cooldown_sec" value="<?= e($S('ai_cooldown_sec') ?: '180') ?>">
      </div>
    </div>

    <div style="display:grid;gap:14px;margin-top:16px">
      <?php foreach ([
        'gemini'    => ['ai_gemini_key', 'ai_model_gemini', 'Google Gemini', 'aistudio.google.com/apikey', 'AIza...'],
        'groq'      => ['ai_groq_key', 'ai_model_groq', 'Groq', 'console.groq.com/keys', 'gsk_...'],
        'openai'    => ['ai_openai_key', 'ai_model_openai', 'OpenAI (GPT)', 'platform.openai.com/api-keys', 'sk-...'],
        'anthropic' => ['ai_api_key', 'ai_model', 'Claude (Anthropic)', 'console.anthropic.com', 'sk-ant-...'],
      ] as $pv => [$kName, $mName, $pTitle, $kHelp, $kPh]):
        $savedKeys = ai_api_keys($pv);
        $isPrim = ai_provider() === $pv;
      ?>
      <div class="panel-card" data-ai-card="<?= e($pv) ?>" style="margin:0;padding:16px;border:1.5px solid <?= $isPrim ? 'var(--g-500)' : 'var(--line-strong)' ?>">
        <div class="card-head" style="margin-bottom:10px">
          <h4 style="margin:0"><?= e($pTitle) ?></h4>
          <span class="badge <?= $isPrim ? 'b-green' : ($savedKeys ? 'b-blue' : 'b-gray') ?>" data-ai-badge="<?= e($pv) ?>"><?= $isPrim ? 'المزوّد الأساسي' : ($savedKeys ? 'احتياطي جاهز (' . count($savedKeys) . ' مفتاح)' : 'احتياطي غير مضبوط') ?></span>
        </div>
        <div class="form-grid">
          <div>
            <label class="lbl">مفتاح API <?= $savedKeys ? '<small>(محفوظ ' . count($savedKeys) . ' مفتاح، ينتهي الأول بـ <bdi dir="ltr">…' . e(substr($savedKeys[0], -4)) . '</bdi>)</small>' : '<small>(من <bdi dir="ltr">' . e($kHelp) . '</bdi>)</small>' ?></label>
            <input class="in" dir="ltr" type="password" name="<?= e($kName) ?>" autocomplete="new-password" placeholder="<?= e($kPh) ?> (يمكن وضع أكثر من مفتاح بفاصلة)">
            <?php if ($savedKeys): ?><label class="chk chk-inline"><input type="checkbox" name="<?= e($kName) ?>_remove" value="1"><span>حذف مفاتيح <?= e($pTitle) ?></span></label><?php endif; ?>
          </div>
          <div>
            <label class="lbl">النموذج الأساسي لهذا المزوّد</label>
            <select class="in" name="<?= e($mName) ?>">
              <?php foreach (AI_MODELS_BY_PROVIDER[$pv] as $mk => $ml): ?><option value="<?= e($mk) ?>" <?= ai_model($pv) === $mk ? 'selected' : '' ?>><?= e($ml) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="span-2">
            <label class="lbl">نماذج احتياطية إضافية <small>(اختياري — أسماء نماذج إضافية مفصولة بفاصلة تُجرَّب قبل الانتقال للمزوّد التالي)</small></label>
            <input class="in" dir="ltr" name="ai_custom_models_<?= e($pv) ?>" value="<?= e($S('ai_custom_models_' . $pv)) ?>" placeholder="مثال: model-1, model-2">
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="form-grid" style="margin-top:16px">
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_reader_summary" value="1" <?= $S('ai_reader_summary') !== '0' ? 'checked' : '' ?>><span>زر «لخّص» في صفحة الخبر للقراء</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_reader_translate" value="1" <?= $S('ai_reader_translate') !== '0' ? 'checked' : '' ?>><span>زر «ترجم» في صفحة الخبر للقراء</span></label></div>
      <div class="span-2">
        <label class="lbl">لغات الترجمة المتاحة</label>
        <div class="lang-checks">
          <?php $enLangs = ai_enabled_langs(); foreach (ai_languages() as $lc => $lv): ?>
            <label class="chk chk-inline"><input type="checkbox" name="ai_langs[]" value="<?= e($lc) ?>" <?= isset($enLangs[$lc]) ? 'checked' : '' ?>><span><?= e($lv[0]) ?> <small dir="ltr">(<?= e($lv[1]) ?>)</small></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div><label class="lbl">حد الطلبات لكل زائر في الساعة <small>(النتائج المخزَّنة لا تُحتسب)</small></label><input class="in" type="number" min="3" max="200" name="ai_ip_limit" value="<?= e($S('ai_ip_limit') ?: '12') ?>"></div>
      <div><label class="lbl">الحد اليومي الإجمالي لاستدعاءات الخدمة <small>(حماية من تجاوز التكلفة)</small></label><input class="in" type="number" min="10" max="100000" name="ai_daily_limit" value="<?= e($S('ai_daily_limit') ?: '300') ?>"></div>
    </div>
    <p class="hint"><strong>نصيحة للاستمرارية الكاملة:</strong> أضف مفتاح Google Gemini مع مفتاح Groq (وكلاهما مجاني)، ليقوم النظام تلقائياً بتبديل النموذج أو المزوّد فوراً إذا تعطل أحدهما أو انتهت حصته.</p>
    <div class="btn-row">
      <button class="btn btn-gold" type="submit" form="ai-test-form"><?= icon('sparkles', 17) ?> اختبار الاتصال التلقائي (بعد الحفظ)</button>
      <button class="btn btn-soft" type="submit" form="ai-test-all-form"><?= icon('activity', 17) ?> اختبار جميع المزودين المفعّلين</button>
      <button class="btn btn-ghost" type="submit" form="ai-reset-health-form"><?= icon('history', 17) ?> تصفير حالة التهدئة</button>
    </div>
  </section>

  <section class="panel-card" id="reader" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>القارئ الصوتي للأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="tts_enabled" value="1" <?= $S('tts_enabled') === '1' ? 'checked' : '' ?>><span><strong>إظهار زر «استمع للخبر» في صفحة الخبر</strong> <small>(يقرأ الخبر بصوت المتصفح؛ جودة الصوت العربي تعتمد على جهاز الزائر)</small></span></label></div>
    </div>
  </section>

  <section class="panel-card" id="members" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>الأعضاء والتعليقات</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_register" value="1" <?= $S('members_register') === '1' ? 'checked' : '' ?>><span><strong>السماح بتسجيل الأعضاء الجدد بالبريد الإلكتروني</strong> <small>(صفحة register.php)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_verify_email" value="1" <?= $S('members_verify_email') === '1' ? 'checked' : '' ?>><span><strong>اشتراط تأكيد البريد قبل الدخول</strong> <small>(يتطلب ضبط «رابط الموقع» أعلاه وعمل البريد — اختبره بزر «إرسال رسالة تجريبية»)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_news" value="1" <?= $S('comments_news') === '1' ? 'checked' : '' ?>><span>التعليقات على الأخبار</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_media" value="1" <?= $S('comments_media') === '1' ? 'checked' : '' ?>><span>التعليقات على الصور</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_video" value="1" <?= $S('comments_video') === '1' ? 'checked' : '' ?>><span>التعليقات على الفيديو</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_audio" value="1" <?= $S('comments_audio') === '1' ? 'checked' : '' ?>><span>التعليقات على الصوتيات</span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="google_login" value="1" <?= $S('google_login') === '1' ? 'checked' : '' ?>><span><strong>التسجيل وتسجيل الدخول بحساب جوجل</strong> <small>(يتطلب ضبط «رابط الموقع» وبيانات OAuth أدناه)</small></span></label></div>
      <div><label class="lbl">Google Client ID</label><input class="in" name="google_client_id" dir="ltr" value="<?= e($S('google_client_id')) ?>" placeholder="xxxx.apps.googleusercontent.com" autocomplete="off"></div>
      <div><label class="lbl">Google Client Secret</label><input class="in" name="google_client_secret" type="password" dir="ltr" value="" placeholder="<?= $S('google_client_secret') !== '' ? '•••••• (محفوظ — اتركه فارغاً للإبقاء عليه)' : '' ?>" autocomplete="new-password"></div>
      <div class="span-2"><p class="hint" style="margin:0">من Google Cloud Console ← APIs &amp; Services ← Credentials ← OAuth client ID (Web application)، وأضف في «Authorized redirect URIs» العنوان: <code dir="ltr"><?= e(google_redirect_uri() ?? '(اضبط «رابط الموقع» أولاً)') ?></code></p></div>
      <div class="span-2">
        <label class="lbl">موافقة المشرفين على التعليقات والردود</label>
        <select class="in" name="comments_moderation">
          <?php foreach (['all' => 'كل التعليقات والردود تحتاج موافقة المشرف قبل ظهورها', 'new' => 'تعليق العضو الأول فقط يحتاج موافقة (بعد قبوله تُنشر تعليقاته مباشرة)', 'off' => 'النشر الفوري بلا موافقة (يمكن حذف أي تعليق لاحقاً)'] as $mk => $ml): ?>
            <option value="<?= e($mk) ?>" <?= comment_moderation_mode() === $mk ? 'selected' : '' ?>><?= e($ml) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p class="hint">تعليقات المدير والمحرر تُنشر دائماً مباشرة. تراجع التعليقات من «التعليقات» في القائمة الجانبية (يظهر عدد المعلّق منها).</p>
  </section>

  <section class="panel-card" data-stab="ads"<?= $stHide('ads') ?>>
    <div class="card-head"><h3>المساحات الإعلانية</h3></div>
    <label class="chk" style="margin-bottom:16px"><input type="checkbox" name="ads_enabled" value="1" <?= $S('ads_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل نظام الإعلانات العام في الموقع</strong></span></label>
    <?php if ($S('ads_enabled') !== '1' && array_filter(array_map(fn($k) => trim($S($k)), array_keys($adSlots)))): ?>
      <div class="flash flash-warn" style="margin-bottom:14px"><?= icon('alert', 18) ?><span><strong>الإعلانات لن تظهر للزوار</strong> لأن «تفعيل نظام الإعلانات العام» مطفأ رغم وجود أكواد محفوظة. فعّله ثم احفظ.</span></div>
    <?php endif; ?>
    <div class="form-grid">
      <?php foreach ($adSlots as $ak => $al): ?>
        <div<?= $ak === 'ad_sidebar' ? ' class="span-2"' : '' ?>>
          <label class="chk" style="margin:6px 0 8px"><input type="checkbox" name="<?= e($ak) ?>_on" value="1" <?= $S($ak . '_on') === '1' ? 'checked' : '' ?>><span><strong><?= e($al) ?></strong></span></label>
          <?php if (trim($S($ak)) !== ''): ?><small class="hint" style="display:block;margin:0 0 6px"><?= ($S('ads_enabled') === '1' && $S($ak . '_on') === '1') ? '✓ فعّالة وتظهر في الموقع' : '✗ لا تظهر الآن: ' . ($S('ads_enabled') !== '1' ? 'النظام العام مطفأ' : 'مفتاح هذه الخانة مطفأ') ?></small><?php endif; ?>
          <textarea class="in" dir="ltr" name="<?= e($ak) ?>" rows="2" placeholder="أدخل كود HTML / AdSense الخاص بـ <?= e($al) ?>"><?= e($S($ak)) ?></textarea>
          <small class="hint">من <input type="date" class="in" name="<?= e($ak) ?>_from" value="<?= e($S($ak . '_from')) ?>"> إلى <input type="date" class="in" name="<?= e($ak) ?>_to" value="<?= e($S($ak . '_to')) ?>"></small>
        </div>
      <?php endforeach; ?>
      <?php if ((int)$S('schema_version') >= 21): ?>
        <div class="span-2"><strong>نقرات آخر 30 يوماً:</strong>
          <?php foreach (db_all('SELECT slot, SUM(clicks) AS c FROM ad_clicks WHERE stat_date >= ? GROUP BY slot', [date('Y-m-d', strtotime('-30 day'))]) as $ac): ?>
            <span><?= e($adSlots['ad_' . $ac['slot']] ?? $ac['slot']) ?>: <?= (int)$ac['c'] ?> ·</span>
          <?php endforeach; ?>
          <small class="hint">تُعدّ نقرات الروابط المباشرة فقط، لا إعلانات iframe مثل AdSense.</small></div>
      <?php endif; ?>
      <div class="span-2">
        <strong>ملف ads.txt</strong>
        <textarea class="in" dir="ltr" name="ads_txt" rows="4"><?= e($S('ads_txt')) ?></textarea>
      </div>
    </div>
  </section>

  <section class="panel-card" id="r2" data-stab="storage"<?= $stHide('storage') ?>>
    <div class="card-head"><h3>التخزين السحابي — Cloudflare R2 <small style="font-weight:400">(اختياري)</small></h3></div>
    <p class="hint" style="margin-bottom:12px">عند التفعيل تُرفع الصور والفيديو الجديدة إلى Cloudflare R2 بدلاً من سيرفر الموقع، وتُحفظ النسخ الاحتياطية الكاملة هناك أيضاً. اتركه معطّلاً وسيعمل الموقع بالتخزين المحلي كما هو.</p>
    <?php if (is_array(cfg('r2')) && cfg('r2')): ?>
      <div class="flash flash-warn" style="margin-bottom:12px"><?= icon('alert', 18) ?><span>يوجد مفتاح <code dir="ltr">'r2'</code> في <code dir="ltr">includes/config.php</code> وهو يتغلّب على القيم المحفوظة هنا.</span></div>
    <?php endif; ?>
    <label class="chk" style="margin-bottom:14px"><input type="checkbox" name="r2_enabled" id="r2_enabled" value="1" <?= $S('r2_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل الربط مع Cloudflare R2</strong></span></label>

    <div id="r2_body">
      <div class="form-grid">
        <div><label class="lbl">Account ID <small>(من صفحة R2 في Cloudflare)</small></label><input class="in" dir="ltr" name="r2_account_id" value="<?= e($S('r2_account_id')) ?>" maxlength="32" placeholder="32 خانة (أرقام وحروف a-f)" autocomplete="off"></div>
        <div><label class="lbl">المنطقة (Jurisdiction)</label>
          <select class="in" name="r2_jurisdiction">
            <?php foreach (['' => 'الافتراضية', 'eu' => 'الاتحاد الأوروبي (EU)', 'fedramp' => 'FedRAMP'] as $jk => $jl): ?>
              <option value="<?= e($jk) ?>" <?= $S('r2_jurisdiction') === $jk ? 'selected' : '' ?>><?= e($jl) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div><label class="lbl">Access Key ID</label><input class="in" dir="ltr" name="r2_access_key" value="<?= e($S('r2_access_key')) ?>" autocomplete="off"></div>
        <div><label class="lbl">Secret Access Key <?= $S('r2_secret_key') !== '' ? '<small>(محفوظ — اتركه فارغاً للإبقاء عليه)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="r2_secret_key" value="" autocomplete="new-password" placeholder="<?= $S('r2_secret_key') !== '' ? '••••••••••••••••' : '' ?>"></div>
      </div>

      <h4 style="margin:22px 0 8px">رفع الصور والفيديو</h4>
      <div class="form-grid">
        <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="r2_media" value="1" <?= ($S('r2_media') === '' || $S('r2_media') === '1') ? 'checked' : '' ?>><span><strong>حفظ الصور والفيديو المرفوعة الجديدة على R2</strong> <small>(الملفات الحالية تبقى تعمل، ويمكنك نقلها من الأسفل)</small></span></label></div>
        <div><label class="lbl">اسم الحاوية (Bucket)</label><input class="in" dir="ltr" name="r2_bucket" value="<?= e($S('r2_bucket')) ?>" placeholder="news-media" autocomplete="off"></div>
        <div><label class="lbl">الرابط العام للحاوية <small>(نطاق مخصص مثل https://media.example.com)</small></label><input class="in" dir="ltr" name="r2_public_url" value="<?= e($S('r2_public_url')) ?>" placeholder="https://media.example.com" autocomplete="off"></div>
        <div><label class="lbl">مجلد داخل الحاوية <small>(اختياري — لا تغيّره بعد الاستخدام)</small></label><input class="in" dir="ltr" name="r2_prefix" value="<?= e($S('r2_prefix')) ?>" placeholder="مثال: mysite" autocomplete="off"></div>
        <div class="chk-col"><label class="chk"><input type="checkbox" name="r2_delete_local" value="1" <?= $S('r2_delete_local') === '1' ? 'checked' : '' ?>><span>حذف النسخة المحلية بعد نجاح الرفع <small>(يوفّر مساحة السيرفر)</small></span></label></div>
      </div>

      <h4 style="margin:22px 0 8px">النسخ الاحتياطي</h4>
      <div class="form-grid">
        <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="r2_backup" value="1" <?= $S('r2_backup') === '1' ? 'checked' : '' ?>><span><strong>رفع كل نسخة احتياطية (ملفات النظام + قاعدة البيانات) إلى R2</strong> <small>(تشمل النسخ التي تؤخذ قبل التحديثات والنسخ التلقائية)</small></span></label></div>
        <div><label class="lbl">حاوية النسخ الاحتياطي <small>(خاصة — بدون Public access، ومنفصلة عن حاوية الوسائط)</small></label><input class="in" dir="ltr" name="r2_backup_bucket" value="<?= e($S('r2_backup_bucket')) ?>" placeholder="news-backups" autocomplete="off"></div>
        <div><label class="lbl">عدد النسخ المحفوظة على R2</label><input class="in" type="number" min="1" max="365" name="r2_backup_keep" value="<?= e($S('r2_backup_keep') ?: '7') ?>"></div>
        <div><label class="lbl">النسخ التلقائي كل <small>(يعمل عند ضبط الكرون أدناه)</small></label>
          <select class="in" name="r2_backup_interval">
            <?php foreach ([1 => 'يوم', 2 => 'يومين', 3 => '3 أيام', 7 => 'أسبوع', 14 => 'أسبوعين', 30 => 'شهر'] as $dk => $dl): ?>
              <option value="<?= (int)$dk ?>" <?= (int)($S('r2_backup_interval') ?: 1) === $dk ? 'selected' : '' ?>><?= e($dl) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="chk-col"><label class="chk"><input type="checkbox" name="r2_backup_delete_local" value="1" <?= $S('r2_backup_delete_local') === '1' ? 'checked' : '' ?>><span>حذف النسخة المحلية بعد رفعها <small>(النسخة المحلية تُبقى حتى ينجح التحديث)</small></span></label></div>
      </div>
    </div>

    <details style="margin-top:16px">
      <summary class="hint" style="cursor:pointer">كيف أجهّز Cloudflare R2؟</summary>
      <ol class="hint" style="line-height:2;margin:10px 0 0;padding-inline-start:20px">
        <li>من لوحة Cloudflare ← <b>R2</b> ← <b>Create bucket</b> لحاوية الوسائط (مثال: <span dir="ltr">news-media</span>).</li>
        <li>داخل الحاوية ← <b>Settings ← Custom Domains</b> وأضف نطاقاً فرعياً (مثل <span dir="ltr">media.example.com</span>)، وضعه في «الرابط العام» أعلاه. (للتجربة فقط يمكن تفعيل <span dir="ltr">r2.dev</span>.)</li>
        <li>أنشئ حاوية ثانية للنسخ الاحتياطي <b>ولا تفعّل لها أي وصول عام</b>.</li>
        <li>R2 ← <b>Manage API Tokens ← Create API token</b> بصلاحية <b>Object Read &amp; Write</b> على الحاويتين، ثم انسخ <b>Access Key ID</b> و<b>Secret Access Key</b> (يظهر السر مرة واحدة).</li>
        <li>معرّف الحساب <b>Account ID</b> يظهر في يمين صفحة R2.</li>
        <li>احفظ الإعدادات؛ ثم استخدم زر «اختبار الاتصال».</li>
      </ol>
    </details>
  </section>

  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>العرض والرفع</h3></div>
    <div class="form-grid">
      <div><label class="lbl">عدد الأخبار في الصفحة</label><input class="in" type="number" min="6" max="48" name="per_page" value="<?= e($S('per_page')) ?>"></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ticker_enabled" value="1" <?= $S('ticker_enabled') === '1' ? 'checked' : '' ?>><span>إظهار شريط الأخبار العاجلة</span></label></div>
      <div><label class="lbl">أقصى حجم للصورة (م.ب)</label><input class="in" type="number" min="1" max="30" name="max_image_mb" value="<?= e($S('max_image_mb')) ?>"></div>
      <div><label class="lbl">أقصى حجم للفيديو (م.ب)</label><input class="in" type="number" min="5" max="2000" name="max_video_mb" value="<?= e($S('max_video_mb')) ?>"></div>
      <div><label class="lbl">أقصى حجم للملف الصوتي (م.ب)</label><input class="in" type="number" min="1" max="500" name="max_audio_mb" value="<?= e($S('max_audio_mb')) ?>"></div>
    </div>
    <p class="hint">السيرفر الحالي: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?> ، post_max_size = <?= e((string)ini_get('post_max_size')) ?>.</p>
  </section>

  <div class="settings-save-bar" id="settings-save-bar" hidden>
    <span class="ssb-msg">لديك تعديلات غير محفوظة</span>
    <button class="btn btn-primary" type="submit" form="settings-form"><?= icon('check', 18) ?> حفظ الإعدادات</button>
  </div>
  <div class="btn-row settings-save-fallback" style="margin-bottom:22px"><button class="btn btn-primary" type="submit" form="settings-form"><?= icon('check', 18) ?> حفظ الإعدادات</button></div>
</form>

<script>
(function(){
  var s=document.getElementById('ai-provider');
  if(!s)return;
  function syncCards(){
    var prim=s.value;
    document.querySelectorAll('[data-ai-card]').forEach(function(c){
      var p=c.getAttribute('data-ai-card');
      var isP=p===prim;
      c.style.borderColor=isP?'var(--g-500)':'var(--line-strong)';
      var b=c.querySelector('[data-ai-badge]');
      if(b&&isP){b.className='badge b-green';b.textContent='المزوّد الأساسي';}
    });
  }
  s.addEventListener('change',syncCards);
  syncCards();
})();
</script>
<form id="av-test-form" method="post" hidden><?= csrf_field() ?><input type="hidden" name="action" value="test_clamav"><input type="hidden" name="active_tab" value="members"></form>
<form id="ai-test-form" method="post" hidden><?= csrf_field() ?><input type="hidden" name="action" value="ai_test"></form>
<form id="ai-test-all-form" method="post" hidden><?= csrf_field() ?><input type="hidden" name="action" value="ai_test_all"></form>
<form id="ai-reset-health-form" method="post" hidden><?= csrf_field() ?><input type="hidden" name="action" value="ai_reset_health"></form>
<script>
(function(){
  var lp=document.getElementById('lp'); if(!lp)return;
  var form=lp.closest('form'), crest=document.getElementById('lp-crest');
  var tpl=document.getElementById('lp-default-crest');
  var HM={sm:42,md:54,lg:66,xl:78};
  var base=<?= json_encode(rtrim(url(''), '/'), JSON_UNESCAPED_SLASHES) ?>;
  var blobs={};
  function src(field){
    var box=form.querySelector('[data-logo-field="'+field+'"]');
    if(!box)return '';
    if(box.querySelector('[data-logo-remove]:checked'))return '';
    var f=box.querySelector('[data-logo-file]');
    if(f&&f.files&&f.files[0]){ if(blobs[field]&&blobs[field].f!==f.files[0]){URL.revokeObjectURL(blobs[field].u);blobs[field]=null;} if(!blobs[field])blobs[field]={f:f.files[0],u:URL.createObjectURL(f.files[0])}; return blobs[field].u; }
    var v=(box.querySelector('[data-logo-url]').value||'').trim();
    if(!v)return '';
    if(/^https?:\/\//i.test(v))return v;
    if(/^r2:/i.test(v))return '';
    return base+'/'+v.replace(/^\/+/,'');
  }
  function val(n){var e=form.querySelector('[data-lp="'+n+'"]');return e?e.value:'';}
  function render(){
    var theme=val('theme'), night=document.getElementById('lp-night').checked, bd=val('backdrop'), size=val('size');
    var h=HM[size]||54;
    lp.dataset.htheme=theme; lp.dataset.hlayout=val('layout'); lp.dataset.logo=val('logo'); lp.dataset.night=night?'1':'0';
    var dark=theme!=='light'||night;
    var main=src('site_logo'), alt=src('site_logo_dark');
    var use=(bd==='card')?(main||alt):(dark&&alt?alt:(main||alt));
    crest.className='lp-crest'+(bd!=='none'?' bd-'+bd:'');
    crest.style.setProperty('--logo-h',h+'px');
    crest.innerHTML='';
    if(val('logo')==='text'){crest.hidden=true;return;}
    crest.hidden=false;
    if(use){var im=document.createElement('img');im.src=use;im.alt='';crest.appendChild(im);}
    else if(tpl){crest.appendChild(tpl.content.cloneNode(true));}
    var nm=form.querySelector('[name="site_name"]'),tg=form.querySelector('[name="site_tagline"]');
    document.getElementById('lp-name').textContent=nm?nm.value:'';
    document.getElementById('lp-tag').textContent=tg?tg.value:'';
  }
  form.addEventListener('input',render); form.addEventListener('change',render);
  var night=document.getElementById('lp-night');
  function mode(m){
    night.checked=(m==='night');
    form.querySelectorAll('[data-lp-mode]').forEach(function(b){b.classList.toggle('is-on',b.dataset.lpMode===m);});
    render();
  }
  form.querySelectorAll('[data-lp-mode]').forEach(function(b){b.addEventListener('click',function(){mode(b.dataset.lpMode);});});
  form.querySelectorAll('[data-lp-go]').forEach(function(b){b.addEventListener('click',function(){
    mode(b.dataset.lpGo);
    lp.scrollIntoView({behavior:'smooth',block:'center'});
    lp.classList.add('lp-flash'); setTimeout(function(){lp.classList.remove('lp-flash');},1400);
  });});
  form.querySelectorAll('[data-logo-field]').forEach(function(box){
    var out=box.querySelector('[data-logo-dim]');
    function dim(){
      var u=src(box.dataset.logoField); out.textContent=''; out.className='logo-dim';
      if(!u)return;
      var im=new Image();
      im.onload=function(){
        var w=im.naturalWidth,h=im.naturalHeight,ok=h>=160||w>=160;
        out.textContent='المقاس الحالي: \u2066'+w+'×'+h+'px\u2069'+(ok?'':' — صغير؛ قد يظهر غير حاد');
        out.className='logo-dim'+(ok?'':' is-warn');
      };
      im.src=u;
    }
    box.addEventListener('change',dim); box.addEventListener('input',dim); dim();
  });
  render();
})();
</script>

<script>
/* ضمان موثوقية تبديل التبويبات وحفظ الإعدادات دون أي تعارض */
(function(){
  var form=document.getElementById('settings-form');
  var nav=document.getElementById('settings-stabs');
  var activeIn=document.getElementById('active-tab');
  var bar=document.getElementById('settings-save-bar');
  if(!form)return;
  function showTab(k){
    if(!k)return;
    if(activeIn)activeIn.value=k;
    if(nav){
      nav.querySelectorAll('[data-stab-btn]').forEach(function(b){
        b.classList.toggle('is-active',b.getAttribute('data-stab-btn')===k);
      });
    }
    document.querySelectorAll('section[data-stab]').forEach(function(s){
      s.hidden=(s.getAttribute('data-stab')!==k);
    });
  }
  if(nav){
    nav.addEventListener('click',function(e){
      var b=e.target&&e.target.closest?e.target.closest('[data-stab-btn]'):null;
      if(!b)return;
      var k=b.getAttribute('data-stab-btn');
      setTimeout(function(){showTab(k);},0);
    });
  }
  function markDirty(){
    form.setAttribute('data-dirty','1');
    if(bar){bar.hidden=false;bar.classList.add('is-on');}
    document.body.classList.add('settings-dirty');
  }
  form.addEventListener('input',markDirty);
  form.addEventListener('change',markDirty);
  form.addEventListener('submit',function(){
    var curBtn=nav?nav.querySelector('.stab.is-active'):null;
    if(curBtn&&activeIn){activeIn.value=curBtn.getAttribute('data-stab-btn')||activeIn.value;}
    setTimeout(function(){
      document.querySelectorAll('button[form="settings-form"]').forEach(function(btn){
        btn.disabled=false;btn.classList.remove('is-busy');
      });
    },8000);
  });
})();
</script>

<?php if (r2_has_credentials()): ?>
<section class="panel-card" id="r2tools" data-stab="storage"<?= $stHide('storage') ?>>
  <div class="card-head"><h3>أدوات Cloudflare R2</h3><span class="badge <?= r2_media_on() || r2_backup_on() ? 'b-green' : '' ?>"><?= r2_media_on() || r2_backup_on() ? 'مفعّل' : 'غير مفعّل' ?></span></div>
  <?php
    $r2Err = json_decode((string)setting('r2_last_error', ''), true);
    $r2Bk = r2_backup_status();
    $r2Pending = r2_media_on() ? r2_pending_count() : 0;
  ?>
  <?php if (is_array($r2Err) && !empty($r2Err['msg'])): ?>
    <div class="flash flash-warn" style="margin-bottom:12px"><?= icon('alert', 18) ?><span>آخر خطأ رفع إلى R2 (<?= e(time_ago((string)($r2Err['at'] ?? ''))) ?>) — بقي الملف على السيرفر: <?= e((string)$r2Err['msg']) ?></span></div>
  <?php endif; ?>
  <?php if ($r2Bk): ?>
    <p class="hint" style="margin-bottom:12px">آخر نسخة احتياطية: <span dir="ltr"><?= e((string)($r2Bk['name'] ?? '')) ?></span> — <?= !empty($r2Bk['ok']) ? '<b style="color:var(--g-600)">وصلت R2</b>' : '<b style="color:var(--amber)">فشل الرفع: ' . e((string)($r2Bk['error'] ?? '')) . '</b>' ?> (<?= e(time_ago((string)($r2Bk['at'] ?? ''))) ?>)</p>
  <?php endif; ?>
  <div class="btn-row">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_test"><button class="btn btn-gold" type="submit">اختبار الاتصال</button></form>
    <?php if (r2_backup_on()): ?><a class="btn btn-ghost" href="<?= e(panel_url('updates.php')) ?>"><?= icon('archive', 17) ?> النسخ الاحتياطية على R2</a><?php endif; ?>
    <?php if (r2_media_on()): ?>
      <button class="btn btn-soft" type="button" id="r2-migrate" data-csrf="<?= e(csrf_token()) ?>" <?= $r2Pending ? '' : 'disabled' ?>><?= icon('upload', 17) ?> نقل الملفات الحالية إلى R2 (<span id="r2-pending"><?= (int)$r2Pending ?></span>)</button>
    <?php endif; ?>
  </div>
  <p class="hint" id="r2-migrate-out" style="margin-top:12px" aria-live="polite"></p>
  <?php if (r2_media_on()): ?><p class="hint">النقل ينسخ الصور والفيديو الموجودة على السيرفر إلى R2 ويحوّل روابطها، ويمكن إيقافه واستكماله لاحقاً. تبقى النسخ المحلية في مكانها (قد تكون الأخبار القديمة تشير إليها)، ويمكنك حذفها يدوياً من <code dir="ltr">uploads/</code> بعد التأكد.</p><?php endif; ?>

  <?php if (r2_backup_on()): ?>
    <?php $ck = r2_cron_key(); ?>
    <details style="margin-top:14px">
      <summary class="hint" style="cursor:pointer">النسخ الاحتياطي التلقائي (Cron)</summary>
      <p class="hint" style="margin:10px 0 6px">أضف مهمة كرون في الاستضافة (مرة كل ساعة تكفي؛ لا تُؤخذ نسخة إلا عند حلول الموعد المضبوط أعلاه):</p>
      <p><code dir="ltr" style="display:block;word-break:break-all">0 * * * * php <?= e(APP_ROOT) ?>/api/cron_backup.php</code></p>
      <p class="hint" style="margin:8px 0 6px">أو عبر رابط (للاستضافات التي لا تدعم CLI):</p>
      <p><code dir="ltr" style="display:block;word-break:break-all"><?= e(abs_url(url('api/cron_backup.php')) . '?key=' . $ck) ?></code></p>
      <form method="post" class="inline" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="r2_regen_key"><button class="btn btn-ghost" type="submit" data-confirm="سيتوقف الرابط الحالي عن العمل. متابعة؟">إنشاء مفتاح جديد</button></form>
    </details>
  <?php endif; ?>
</section>
<script>
(function () {
  var btn = document.getElementById('r2-migrate');
  if (!btn) return;
  var out = document.getElementById('r2-migrate-out'), pend = document.getElementById('r2-pending');
  btn.addEventListener('click', async function () {
    if (!confirm('سيتم نسخ الصور والفيديو الموجودة على السيرفر إلى R2. قد يستغرق ذلك وقتاً حسب الحجم، أبقِ هذه الصفحة مفتوحة. متابعة؟')) return;
    btn.disabled = true;
    var cur = { t: 0, last: 0 }, moved = 0, missing = 0, errors = 0, lastErr = '';
    try {
      for (;;) {
        var fd = new FormData();
        fd.append('_csrf', btn.getAttribute('data-csrf'));
        fd.append('action', 'r2_migrate');
        fd.append('t', cur.t);
        fd.append('last', cur.last);
        var r = await fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
        var j = await r.json();
        moved += j.moved || 0; missing += j.missing || 0; errors += j.errors || 0;
        if (j.error) lastErr = j.error;
        if (pend && typeof j.pending === 'number') pend.textContent = j.pending;
        out.textContent = 'تم نقل ' + moved + ' ملف' + (missing ? ' · ملفات غير موجودة محلياً: ' + missing : '') + (errors ? ' · أخطاء: ' + errors : '') + ' …';
        if (j.done) break;
        cur = j.cursor || cur;
      }
      out.textContent = 'اكتمل: نُقل ' + moved + ' ملف' + (missing ? '، وتعذّر إيجاد ' + missing + ' ملف على السيرفر' : '') + (errors ? '، وفشل ' + errors + ' (' + lastErr + ')' : '') + '.';
    } catch (e) {
      out.textContent = 'توقف النقل (قد تكون الجلسة انتهت). حدّث الصفحة وأعد المحاولة — يستكمل من حيث توقف.';
    }
    btn.disabled = false;
  });
})();
</script>
<?php endif; ?>
<script>
(function () {
  var cb = document.getElementById('r2_enabled'), body = document.getElementById('r2_body');
  if (!cb || !body) return;
  function sync() { body.style.opacity = cb.checked ? '1' : '.45'; }
  cb.addEventListener('change', sync); sync();
})();
</script>

<section class="panel-card" data-stab="maintenance"<?= $stHide('maintenance') ?>>
  <div class="card-head"><h3>الصيانة والنسخ الاحتياطي واختبار الخدمات</h3></div>
  <p class="hint" style="margin-bottom:14px">روابط خرائط الموقع لمحركات البحث: <code dir="ltr"><?= e(abs_url(url('sitemap.php'))) ?></code> و <code dir="ltr"><?= e(abs_url(url('sitemap.php?type=news'))) ?></code></p>
  <div class="btn-row">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="test_email"><button class="btn btn-gold" type="submit">إرسال رسالة تجريبية لبريدي</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="flush_cache"><button class="btn btn-soft" type="submit">تفريغ الكاش الآن</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="backup_db"><button class="btn btn-ghost" type="submit"><?= icon('download', 17) ?> تنزيل نسخة احتياطية (SQL)</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="prune_logs"><button class="btn btn-warn" type="submit" data-confirm="حذف سجلات النشاط الأقدم من 90 يوماً؟">تنظيف السجلات القديمة</button></form>
  </div>
</section>

<?php if ($hasDemo): ?>
<section class="panel-card danger-zone" data-stab="maintenance"<?= $stHide('maintenance') ?>>
  <div class="card-head"><h3>المحتوى التجريبي</h3></div>
  <p>أُضيف محتوى تجريبي أثناء التثبيت (أخبار وصور وألبومات). احذفه قبل الإطلاق الفعلي للموقع.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_demo">
    <button class="btn btn-danger" type="submit" data-confirm="سيتم حذف الأخبار والصور والألبومات التجريبية فقط. متابعة؟"><?= icon('trash', 17) ?> حذف المحتوى التجريبي</button></form>
</section>
<?php endif; ?>
</div>
</div>
<?php panel_end(); ?>