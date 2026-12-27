<?php
if (!defined('ABSPATH')) exit;

add_action('admin_init', function () {
  register_setting('icos_booking_group', ICOS_BK_OPTION, ['sanitize_callback' => 'icos_bk_sanitize']);
});

add_action('admin_menu', function () {
  add_menu_page('رزرو نوبت','رزرو نوبت','manage_options','icos-visits','icos_visits_page','dashicons-calendar-alt',26);
  add_submenu_page('icos-visits','نوبت‌ها','همه نوبت‌ها','manage_options','icos-visits','icos_visits_page');
  add_submenu_page('icos-visits','برنامه کاری','برنامه کاری','manage_options','icos-hours','icos_hours_page');
  add_submenu_page('icos-visits','پیامک و بیعانه','پیامک و بیعانه','manage_options','icos-pay','icos_pay_page');
  add_submenu_page('icos-visits','تنظیمات فرم','تنظیمات فرم','manage_options','icos-booking','icos_bk_settings_page');
});

add_filter('plugin_action_links_' . plugin_basename(dirname(__DIR__) . '/icos-booking.php'), function ($links) {
  array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=icos-booking')) . '">تنظیمات</a>');
  return $links;
});

function icos_bk_field_text($o, $key, $label, $textarea = false) {
  $name = ICOS_BK_OPTION . '[' . $key . ']';
  echo '<tr><th scope="row"><label for="icos-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
  if ($textarea) echo '<textarea id="icos-' . esc_attr($key) . '" name="' . esc_attr($name) . '" rows="3" class="large-text">' . esc_textarea($o[$key]) . '</textarea>';
  else echo '<input id="icos-' . esc_attr($key) . '" name="' . esc_attr($name) . '" type="text" class="regular-text" value="' . esc_attr($o[$key]) . '">';
  echo '</td></tr>';
}

function icos_bk_settings_page() {
  if (!current_user_can('manage_options')) return;
  $o = icos_bk_opts();
  $n = ICOS_BK_OPTION;
  if (!$o['portal_url']) echo '<div class="notice notice-error"><p>برای فعال شدن فرم، نشانی پرتال را اصلاح کنید.</p></div>';
  icos_dashboard('تنظیمات فرم','icos-booking');
  settings_errors(ICOS_BK_OPTION);
  echo '<div class="ib-panel">';
  echo '<p>کد کوتاه <code>[icos_reservation]</code> را در یک برگه بگذارید. در حالت محلی نوبت بلافاصله قطعی می‌شود. در حالت پرتال تأیید نهایی با پذیرش است.</p>';
  echo '<p>بازهٔ نمایش از امروز به وقت تهران محاسبه می‌شود. بعد از تغییر وضعیت رزرو، کش برگه را پاک کنید. برای توقف کامل رزرو لازم است پذیرش در پرتال هم بسته شود.</p>';
  echo '<form method="post" action="options.php">';
  settings_fields('icos_booking_group');

  echo '<h2>اتصال و وضعیت</h2><table class="form-table" role="presentation">';
  icos_bk_field_text($o, 'portal_url', 'نشانی پرتال (فقط https://portal.doctoriranmanesh.com)');
  echo '<tr><th scope="row">وضعیت</th><td><label><input type="checkbox" name="' . esc_attr($n) . '[closed]" value="1"' . checked($o['closed'], 1, false) . '> نوبت‌گیری آنلاین بسته باشد</label></td></tr>';
  icos_bk_field_text($o, 'closed_message', 'پیام زمان بسته بودن', true);
  echo '</table>';

  echo '<h2>خدمت‌ها</h2><table class="form-table" role="presentation"><tr><th scope="row">خدمت‌های قابل رزرو</th><td>';
  foreach (ICOS_BK_SERVICES as $k => $v) {
    $label = $o['labels'][$k] ?? '';
    echo '<p><label><input type="checkbox" name="' . esc_attr($n) . '[services][]" value="' . esc_attr($k) . '"' . checked(in_array($k, $o['services'], true), true, false) . '> ' . esc_html($v) . '</label> ';
    echo '— نام نمایشی: <input type="text" name="' . esc_attr($n) . '[labels][' . esc_attr($k) . ']" value="' . esc_attr($label) . '" placeholder="' . esc_attr($v) . '" class="regular-text"></p>';
  }
  echo '</td></tr>';
  echo '<tr><th scope="row"><label for="icos-days">چند روز آینده نمایش داده شود (۱ تا ۲۱)</label></th><td><input id="icos-days" type="number" min="1" max="21" name="' . esc_attr($n) . '[days_ahead]" value="' . esc_attr($o['days_ahead']) . '"></td></tr>';
  echo '</table>';

  echo '<h2>متن‌ها و مرحله‌ها</h2><table class="form-table" role="presentation">';
  icos_bk_field_text($o, 'title', 'عنوان');
  icos_bk_field_text($o, 'intro', 'توضیح بالای فرم', true);
  icos_bk_field_text($o, 'step_service', 'عنوان مرحلهٔ خدمت');
  icos_bk_field_text($o, 'step_day', 'عنوان مرحلهٔ روز');
  icos_bk_field_text($o, 'step_time', 'عنوان مرحلهٔ ساعت');
  icos_bk_field_text($o, 'step_details', 'عنوان مرحلهٔ مشخصات');
  icos_bk_field_text($o, 'name_label', 'برچسب نام');
  icos_bk_field_text($o, 'phone_label', 'برچسب موبایل');
  echo '<tr><th scope="row">فیلد توضیح</th><td><label><input type="checkbox" name="' . esc_attr($n) . '[note_enabled]" value="1"' . checked($o['note_enabled'], 1, false) . '> نمایش فیلد توضیح</label></td></tr>';
  icos_bk_field_text($o, 'note_label', 'برچسب توضیح');
  echo '<tr><th scope="row">پذیرش شرایط</th><td><label><input type="checkbox" name="' . esc_attr($n) . '[terms_enabled]" value="1"' . checked($o['terms_enabled'], 1, false) . '> تیک «پذیرش شرایط» اجباری باشد</label></td></tr>';
  icos_bk_field_text($o, 'terms_text', 'متن پذیرش شرایط');
  icos_bk_field_text($o, 'button_text', 'متن دکمهٔ ثبت');
  icos_bk_field_text($o, 'success_title', 'عنوان پیام موفقیت');
  icos_bk_field_text($o, 'success_text', 'متن پیام موفقیت', true);
  icos_bk_field_text($o, 'clinic_address', 'آدرس مطب در صفحه تأیید نوبت', true);
  icos_bk_field_text($o, 'neshan_url', 'لینک مستقیم نشان (https://neshan.org یا https://nshn.ir)');
  icos_bk_field_text($o, 'empty_text', 'متن زمانی که نوبت خالی نیست', true);
  echo '</table>';

  echo '<h2>ظاهر</h2><table class="form-table" role="presentation"><tr><th scope="row"><label for="icos-color">رنگ اصلی</label></th><td><input id="icos-color" type="color" name="' . esc_attr($n) . '[color]" value="' . esc_attr($o['color']) . '" class="regular-text" placeholder="#1f3a60"> <span class="description">کد رنگ، مثل #1f3a60</span></td></tr></table>';

  submit_button('ذخیرهٔ تنظیمات');
  echo '</form></div></div>';
}

add_action('admin_enqueue_scripts',function($hook){
    if (preg_match('/_page_icos-(visits|hours|booking|pay)$/D',$hook)) {
        wp_enqueue_style('icos-panel',plugins_url('assets/admin.css',dirname(__DIR__).'/icos-booking.php'),[],ICOS_BK_VERSION . '-font1');
        wp_enqueue_script('icos-panel',plugins_url('assets/admin.js',dirname(__DIR__).'/icos-booking.php'),[],ICOS_BK_VERSION,true);
    }
});
function icos_dashboard($heading,$page) {
    $plan=icos_schedule();
    $live=$plan['ready'] && !icos_bk_opts()['closed'] && icos_bk_opts()['services'];
    echo '<div class="wrap ib" dir="rtl"><header><div><span class="ib-brand">ICOS &nbsp; / &nbsp; مدیریت پذیرش</span><h1>'.esc_html($heading).'</h1></div><div class="ib-pill">'.esc_html(icos_fa(icos_jdate(icos_now()->format('Y-m-d')))).' &nbsp; • &nbsp; '.($live?'فعال':'غیرفعال').'</div></header><nav>';
    foreach (['icos-visits'=>'نوبت‌ها','icos-hours'=>'برنامه کاری','icos-booking'=>'تنظیمات فرم','icos-pay'=>'پیامک و بیعانه'] as $slug=>$label)
        echo '<a class="'.($slug===$page?'current':'').'" href="'.esc_url(admin_url('admin.php?page='.$slug)).'">'.$label.'</a>';
    echo '</nav>';
    if (!$plan['ready']) echo '<div class="ib-warn">نوبت‌دهی غیرفعال است. برای فعال‌سازی، روزها و ساعت‌ها را بررسی کنید و «ذخیره برنامه کاری» را بزنید.</div>';
    elseif (!$live) echo '<div class="ib-warn">در تنظیمات فرم، بسته بودن نوبت‌گیری و انتخاب خدمت‌ها را بررسی کنید.</div>';
    elseif (icos_pay_config()['active']) echo '<p>ثبت نهایی مشروط به تأیید موبایل و پرداخت بیعانه است.</p>';
    elseif ($plan['mode']==='local') echo '<p>ثبت قطعی در وردپرس فعال است. برای توقف، گزینه «نوبت‌گیری آنلاین بسته باشد» را در تنظیمات فرم انتخاب کنید.</p>';
    $messages=['saved'=>'برنامه کاری ذخیره شد. اگر از کش صفحه استفاده می‌کنید، آن را پاک کنید.','invalid'=>'ساعت یا تاریخ معتبر نیست. برنامه قبلی حفظ شد.','changed'=>'وضعیت نوبت به‌روز شد.','stale'=>'وضعیت تغییر نکرد. صفحه را تازه کنید و دوباره بررسی کنید.'];
    $flag=isset($_GET['ib']) && is_string($_GET['ib']) ? $_GET['ib'] : '';
    if (isset($messages[$flag])) echo '<p class="ib-warn">'.esc_html($messages[$flag]).'</p>';
}
function icos_admin_redirect($page,$flag) {
    wp_safe_redirect(add_query_arg(['page'=>$page,'ib'=>$flag],admin_url('admin.php')));
    exit;
}
add_action('admin_post_icos_hours',function(){
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    check_admin_referer('icos_hours');
    $plan=icos_schedule_input(wp_unslash($_POST));
    if (!$plan) icos_admin_redirect('icos-hours','invalid');
    update_option('icos_schedule_v2',$plan,false);
    icos_admin_redirect('icos-hours',icos_schedule()==$plan?'saved':'invalid');
});
function icos_hours_page() {
    if (!current_user_can('manage_options')) return;
    $p=icos_schedule();
    icos_dashboard('برنامه کاری','icos-hours'); ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('icos_hours'); ?><input type="hidden" name="action" value="icos_hours">
    <div class="ib-layout"><div class="ib-panel"><h2>ساعت پذیرش هفتگی</h2>
    <p>ساعت‌ها به وقت تهران هستند. برای تعطیلی هر هفته، کلید آن روز را خاموش کنید.</p>
    <?php foreach (icos_week() as $i=>$name): $row=$p['week'][$i]; ?>
    <div class="ib-day"><label><input type="checkbox" name="week[<?php echo $i ?>][on]" value="1" <?php checked($row['on']) ?>><?php echo $name ?></label>
    <?php foreach (['from'=>'شروع','to'=>'پایان'] as $key=>$caption): ?>
    <label><?php echo $caption ?> <input required name="week[<?php echo $i ?>][<?php echo $key ?>]" dir="ltr" type="time" value="<?php echo esc_attr($row[$key]) ?>"></label>
    <?php endforeach; ?></div><?php endforeach; ?>
    <p>تغییر برنامه روی نوبت‌های ثبت‌شده اثر ندارد. قبل از تعطیل کردن یک روز، نوبت‌های آن را بررسی کنید.</p>
    </div><div><div class="ib-panel"><h2>تعطیلی‌ها</h2>
    <label><input name="holidays" type="checkbox" value="1" <?php checked($p['holidays']) ?>> بستن تعطیلات رسمی</label>
    <p>مناسبت‌های متغیر ۱۴۰۵ و ۱۴۰۶ و تعطیلات ثابت شمسی لحاظ می‌شوند. تغییرات تقویم و سال‌های بعد را دستی بررسی کنید.</p>
    <p>برای تعطیلی موردی، روز را انتخاب کنید. روزهای قرمز فقط تعطیلی‌های دستی هستند.</p><label for="ib-off">تعطیلی موردی، هر تاریخ شمسی در یک خط</label>
    <textarea id="ib-off" name="off" rows="4" dir="ltr" placeholder="۱۴۰۵/۱۱/۰۶"><?php echo esc_textarea(icos_fa(implode("\n",array_map('icos_jdate',$p['off'])))) ?></textarea>
    <p>برای باز کردن مجدد تاریخ، آن خط را حذف و ذخیره کنید.</p>
    </div><div class="ib-panel"><h2>نحوه ثبت</h2>
    <select name="mode" aria-label="محل ثبت"><option value="local" <?php selected($p['mode'],'local') ?>>فقط وردپرس</option><option value="portal" <?php selected($p['mode'],'portal') ?>>وردپرس و پرتال ICOS</option></select>
    <p>در حالت پرتال، زمان‌ها از پرتال دریافت و به ساعات کاری محدود می‌شوند. مشخصات بیمار برای پرتال کلینیک هم ارسال می‌شود. در حالت محلی هیچ اطلاعاتی ارسال نمی‌شود.</p>
    <label>مدت نوبت محلی <select name="step"><?php foreach ([10,15,20,30,45,60,90,120] as $v) echo '<option value="'.$v.'" '.selected($v,$p['step'],false).'>'.icos_fa($v).' دقیقه</option>'; ?></select></label>
    <p>هر زمان شروع فقط یک ظرفیت دارد. هر شماره موبایل فقط یک نوبت فعال آینده می‌گیرد.</p>
    </div></div></div>
    <button class="button button-primary">ذخیره برنامه کاری</button></form></div>
    <?php
}
function icos_change_state($id,$target) {
    global $wpdb;
    if (!in_array($target,['confirmed','cancelled','done'],true)) return false;
    $table=icos_table();
    $where=$target==='confirmed'?"state='pending'":($target==='done'?"state='confirmed' AND CONCAT(visit_day,' ',visit_time)<='".esc_sql(icos_now()->format('Y-m-d H:i'))."'":"state IN ('pending','confirmed')");
    $clear=$target==='cancelled'?', slot_key=NULL, patient_key=NULL':'';
    $changed=$wpdb->query($wpdb->prepare("UPDATE $table SET state=%s $clear WHERE id=%d AND $where AND (remote_state<>'sending' OR created_at<%s)",$target,$id,icos_now()->modify('-3 minutes')->format('Y-m-d H:i:s')))===1;
    if ($changed) icos_sms_notify($id,$target);
    return $changed;
}
add_action('admin_post_icos_change',function(){
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    $id=absint(icos_post('visit'));
    check_admin_referer('icos_change_'.$id);
    icos_admin_redirect('icos-visits',icos_change_state($id,icos_post('target'))?'changed':'stale');
});
function icos_visits_page() {
    global $wpdb;
    if (!current_user_can('manage_options')) return;
    icos_pay_refresh_expired();
    $table=icos_table(); $o=icos_bk_opts();
    $states=icos_visit_states();
    $sync=['local'=>'محلی','sending'=>'در حال ارسال / پیگیری','review'=>'نیازمند پیگیری','synced'=>'ثبت در پرتال','conflict'=>'تداخل پرتال'];
    $read=function($k){ return isset($_GET[$k])&&is_string($_GET[$k]) ? sanitize_text_field(wp_unslash($_GET[$k])) : ''; };
    $q=$read('visit_q'); $d=$read('visit_date'); $state=$read('visit_state'); $page=max(1,(int)$read('paged'));
    $conditions=['1=1'];
    if ($d) $conditions[]=$wpdb->prepare('visit_day=%s',icos_parse_day($d)?:'0001-01-01');
    if (isset($states[$state])) $conditions[]=$wpdb->prepare('state=%s',$state);
    if ($q!=='') {
        $pattern='%'.$wpdb->esc_like(icos_digits($q)).'%';
        $conditions[]=$wpdb->prepare('(patient LIKE %s OR mobile LIKE %s OR reference LIKE %s)',$pattern,$pattern,$pattern);
    }
    $where=implode(' AND ',$conditions);
    $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where");
    $rows=$wpdb->get_results("SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT 20 OFFSET ".(int)(20*($page-1)));
    $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS all_n, SUM(CASE WHEN state='pending' THEN 1 ELSE 0 END) AS waiting, SUM(CASE WHEN visit_day=%s AND state<>'cancelled' THEN 1 ELSE 0 END) AS today, SUM(CASE WHEN remote_state IN ('sending','review') AND state='pending' THEN 1 ELSE 0 END) AS followup FROM $table",icos_now()->format('Y-m-d')),ARRAY_A);
    icos_dashboard('مدیریت نوبت‌ها','icos-visits');
    if ($wpdb->last_error) echo '<p class="ib-warn">دسترسی به جدول رزروها ممکن نیست.</p>';
    echo '<div class="ib-stats">';
    foreach (['today'=>'نوبت امروز','waiting'=>'منتظر تأیید','followup'=>'پیگیری پرتال','all_n'=>'کل نوبت‌ها'] as $k=>$label)
        echo '<div>'.$label.'<strong>'.icos_fa((int)($stats[$k]??0)).'</strong></div>';
    echo '</div><div class="ib-panel"><p><a class="button button-primary" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=icos_export'),'icos_export')).'">دریافت خروجی اکسل همه نوبت‌ها</a></p><form method="get" class="ib-filter"><input type="hidden" name="page" value="icos-visits"><input name="visit_q" aria-label="جستجو" placeholder="نام، موبایل یا کد پیگیری" value="'.esc_attr($q).'"><input dir="ltr" name="visit_date" aria-label="تاریخ شمسی" placeholder="۱۴۰۵/۱۰/۰۱" value="'.esc_attr($d).'"><select aria-label="وضعیت" name="visit_state"><option value="">همه وضعیت‌ها</option>';
    foreach ($states as $key=>$label) echo '<option value="'.$key.'" '.selected($key,$state,false).'>'.$label.'</option>';
    echo '</select><button class="button button-primary">جستجو</button><a href="'.esc_url(admin_url('admin.php?page=icos-visits')).'">پاک کردن</a></form>';
    if ($d && !icos_parse_day($d)) echo '<p>تاریخ را به شکل ۱۴۰۵/۱۰/۰۱ وارد کنید.</p>';
    if (!$rows) echo '<div class="ib-empty"><span class="dashicons dashicons-calendar-alt"></span><h2>نوبتی پیدا نشد</h2><p>برای نمایش فرم از <code>[icos_reservation]</code> استفاده کنید.</p></div>';
    foreach ($rows as $r) {
        echo '<details class="ib-visit"><summary><strong>'.esc_html($r->patient).'</strong><span>'.esc_html($o['labels'][$r->service]??ICOS_BK_SERVICES[$r->service]??'').'</span><bdi>'.esc_html(icos_fa(icos_jdate($r->visit_day).' · '.$r->visit_time)).'</bdi><span class="ib-'.$r->state.'">'.esc_html($states[$r->state]??'').'</span><small>'.esc_html($sync[$r->remote_state]??'').'</small></summary>';
        echo '<p>کد پیگیری <bdi>'.esc_html($r->reference).'</bdi> · موبایل <bdi>'.esc_html($r->mobile).'</bdi> · ثبت <bdi>'.esc_html(icos_fa(icos_jdate(substr($r->created_at,0,10)).' '.substr($r->created_at,11,5))).'</bdi></p>';
        if (!empty($r->amount_irr)) {
            echo '<p>بیعانه '.esc_html(icos_fa(icos_toman($r->amount_irr))).' تومان · '.($r->paid_ref?'پرداخت تأیید شد · شماره مرجع '.esc_html($r->paid_ref):'پرداخت تأیید نشده').'</p>';
            if ($r->paid_ref) echo '<p>لغو نوبت وجه را خودکار برنمی‌گرداند.</p>';
            if ($r->state==='reviewpay') {
                echo '<p>مهلت پرداخت تمام شده است. در صورت نامشخص بودن نتیجه، برای جلوگیری از تداخل، تا استعلام قطعی زمان آزاد نمی‌شود.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="icos_recheck"><input type="hidden" name="visit" value="'.(int)$r->id.'">';
                wp_nonce_field('icos_recheck_'.$r->id); echo '<button class="button">استعلام مجدد تراکنش</button></form>';
            }
        }
        if ($r->note) echo '<p>توضیح بیمار — '.esc_html($r->note).'</p>';
        if ($r->consent) echo '<p>شرط پذیرفته‌شده — '.esc_html($r->consent).'</p>';
        if ($r->remote_state!=='local') echo '<p>تغییر وضعیت در این صفحه فقط محلی است. پیش از تغییر، وضعیت را در پرتال نیز بررسی و هماهنگ کنید.</p>';
        if (in_array($r->state,['pending','confirmed'],true)) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="icos_change"><input type="hidden" name="visit" value="'.(int)$r->id.'">';
            wp_nonce_field('icos_change_'.$r->id);
            if ($r->state==='pending') echo '<button class="button button-primary" name="target" value="confirmed">تأیید نوبت</button> ';
            elseif ($r->visit_day.' '.$r->visit_time<=icos_now()->format('Y-m-d H:i')) echo '<button class="button" name="target" value="done">ثبت مراجعه</button> ';
            echo '<button class="button ib-cancel" name="target" value="cancelled">لغو و آزادسازی زمان</button></form>';
        }
        echo '</details>';
    }
    if ($total>20) echo wp_kses_post(paginate_links(['current'=>$page,'total'=>(int)ceil($total/20),'format'=>'?paged=%#%']));
    echo '</div></div>';
}
function icos_visit_states() {
    return ['starting'=>'اتصال به درگاه','paying'=>'مهلت پرداخت','verifying'=>'استعلام','reviewpay'=>'پایان مهلت / بررسی تراکنش','latepaid'=>'پرداخت پس از موعد','expired'=>'منقضی','failed'=>'خطای درگاه','pending'=>'در انتظار','confirmed'=>'تأییدشده','done'=>'مراجعه شد','cancelled'=>'لغوشده'];
}
add_action('admin_post_icos_recheck',function(){
    global $wpdb;
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    $id=absint(icos_post('visit')); check_admin_referer('icos_recheck_'.$id);
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.icos_table().' WHERE id=%d',$id));
    if ($row && $row->state==='reviewpay' && time()>=(int)$row->check_at) icos_pay_settle($row);
    icos_admin_redirect('icos-visits','changed');
});

// Inline strings prevent formula injection and preserve leading zeros in mobile/reference.
function icos_xlsx_row($index,$cells) {
    $xml='<row r="'.$index.'">';
    foreach($cells as $i=>$value) {
        $ref=chr(65+$i).$index;
        if (is_int($value)||is_float($value)) {$xml.='<c r="'.$ref.'"><v>'.$value.'</v></c>';continue;}
        $value=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',(string)$value);
        $xml.='<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value??'',ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';
    }
    return $xml.'</row>';
}
function icos_export_values($r,$o,$states) {
    return [$r->reference,$r->patient,$r->mobile,$o['labels'][$r->service]??ICOS_BK_SERVICES[$r->service]??$r->service,icos_jdate($r->visit_day),$r->visit_day,$r->visit_time,$states[$r->state]??$r->state,(float)$r->amount_irr/10,(int)$r->amount_irr,$r->paid_ref?'پرداخت تأییدشده':(!$r->amount_irr?'بدون بیعانه':(in_array($r->state,['expired','failed'],true)?'پرداخت نشده':'پرداخت تأیید نشده')),(string)$r->paid_ref,$r->paid_at?(new DateTimeImmutable('@'.$r->paid_at))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d H:i:s'):'',$r->created_at,$r->remote_state,$r->note];
}
add_action('admin_post_icos_export',function(){
    global $wpdb;
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    check_admin_referer('icos_export'); nocache_headers(); icos_pay_refresh_expired();
    $o=icos_bk_opts(); $states=icos_visit_states(); $table=icos_table();
    $head=['کد پیگیری','نام بیمار','شماره موبایل','خدمت','تاریخ شمسی','تاریخ میلادی','ساعت','وضعیت نوبت','بیعانه (تومان)','بیعانه (ریال)','وضعیت پرداخت','شماره مرجع پرداخت','زمان پرداخت (تهران)','زمان ثبت (تهران)','وضعیت پرتال','توضیحات'];
    $filename='icos-visits-'.icos_now()->format('Y-m-d');
    $xlsx=class_exists('ZipArchive'); $zipfile=$xlsx?tempnam(sys_get_temp_dir(),'icosx'):false;
    $sheet=$zipfile?tempnam(sys_get_temp_dir(),'icoss'):false;
    $fp=$sheet?fopen($sheet,'wb'):false;
    $zip=$xlsx?new ZipArchive():null;
    $xlsx=$fp && $zip->open($zipfile,ZipArchive::OVERWRITE)===true;
    if ($xlsx) {
        fwrite($fp,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="16" width="23" customWidth="1"/></cols><sheetData>');
    } else {
        if ($fp) fclose($fp);
        if ($sheet) @unlink($sheet); if ($zipfile) @unlink($zipfile);
        $fp=fopen('php://output','wb');
        header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="'.$filename.'.csv"'); fwrite($fp,"\xEF\xBB\xBF");
    }
    $index=1; $last=0;
    $write=function($data)use($xlsx,$fp,&$index){
        if($xlsx) fwrite($fp,icos_xlsx_row($index++,$data));
        else fputcsv($fp,array_map(function($v){return is_string($v)&&preg_match('/^(?:[\s\x00-\x1f]*[=+@-]|0[0-9])/u',$v)?"'".$v:$v;},$data));
    };
    $write($head);
    do {
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE id>%d ORDER BY id ASC LIMIT 500",$last));
        foreach((array)$rows as $r) {$write(icos_export_values($r,$o,$states));$last=(int)$r->id;}
    } while(count((array)$rows)===500 && (!$xlsx || $index<1048000));
    if (!$xlsx) {fclose($fp);exit;}
    fwrite($fp,'</sheetData><autoFilter ref="A1:P'.($index-1).'"/></worksheet>'); fclose($fp);
    $zip->addFile($sheet,'xl/worksheets/sheet1.xml');
    $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="نوبت‌ها" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $ok=$zip->close(); @unlink($sheet);
    if (!$ok) {@unlink($zipfile);wp_die('ساخت فایل اکسل ممکن نشد.');}
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$filename.'.xlsx"');header('Content-Length: '.filesize($zipfile));readfile($zipfile);@unlink($zipfile);exit;
});
