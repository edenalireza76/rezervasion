<?php
defined('ABSPATH') || exit;
add_action('admin_post_icos_pay_settings',function(){
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    check_admin_referer('icos_pay_settings');
    $old=(array)get_option('icos_pay_v3',[]);
    $toman=str_replace([',','٬',' ' ,'٫'],['','','','.'],icos_digits(icos_post('amount_toman')));
    if ($toman!==''&&!preg_match('/^[0-9]{1,11}(?:\.[0-9])?$/D',$toman)) wp_die('مبلغ تومان معتبر نیست.','',['back_link'=>true]);
    $parts=explode('.',$toman);
    $c=['active'=>(int)(icos_post('active')==='1'),
        'amount'=>$toman===''?'':(string)((int)$parts[0]*10+(int)($parts[1]??0)),
        'template'=>sanitize_text_field(icos_post('template'))];
    foreach (['key','merchant'] as $field) {
        $c[$field]=icos_post('auto_'.$field)?'':(sanitize_text_field(icos_post($field))?:($old[$field]??''));
    }
    $resolved=$c;
    if (!$resolved['key']) $resolved['key']=get_option('gf_Ghasedaksms_ghasedak_username','');
    if (!$resolved['merchant']) $resolved['merchant']=get_option('woocommerce_WC_ZPal_settings',[])['merchantcode']??'';
    if (($c['amount']!==''&&!preg_match('/^[1-9][0-9]{0,11}$/D',$c['amount'])) ||
        ($c['active'] && (!icos_pay_valid($resolved)||get_option('icos_schema')!=='3.0'))) {
        wp_die('ذخیره انجام نشد. حالت محلی، HTTPS، مبلغ صحیح ریالی، قالب، کلید قاصدک و کد پذیرنده را بررسی کنید.','',['back_link'=>true]);
    }
    global $wpdb;
    if ($resolved['merchant']!==icos_pay_config()['merchant'] && $wpdb->get_var("SELECT COUNT(*) FROM ".icos_table()." WHERE state IN ('starting','paying','reviewpay','verifying')"))
        wp_die('پیش از تغییر پذیرنده، تراکنش‌های باز را تعیین تکلیف کنید.');
    update_option('icos_pay_v3',$c,false);
    wp_safe_redirect(admin_url('admin.php?page=icos-pay&saved=1')); exit;
});
function icos_pay_page(){
    if (!current_user_can('manage_options')) return;
    $raw=(array)get_option('icos_pay_v3',[]);
    $c=icos_pay_config();
    icos_dashboard('پیامک و بیعانه','icos-pay');
    if (isset($_GET['saved'])) echo '<p class="ib-warn">تنظیمات ذخیره شد. کش صفحه رزرو را پاک کنید.</p>'; ?>
    <form method="post" class="ib-panel" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('icos_pay_settings'); ?>
    <input type="hidden" name="action" value="icos_pay_settings">
    <h2>شرط ثبت نوبت</h2>
    <label><input type="checkbox" name="active" value="1" <?php checked($c['active'],1); ?>> تأیید موبایل و پرداخت بیعانه هر دو الزامی باشند</label>
    <p>با خاموش بودن این گزینه، روند قبلی رزرو ادامه دارد. اتصال مستقیم به درگاه واقعی است. فقط پس از آزمون در محیط جداگانه فعال کنید.</p>
    <p><label>مبلغ هر نوبت به تومان <input name="amount_toman" dir="ltr" inputmode="decimal" placeholder="مبلغ به تومان" value="<?php echo esc_attr($c['amount']?str_replace(',','',icos_toman($c['amount'])):''); ?>"></label></p>
    <p>مبلغ در رابط کاربری به تومان و برای درگاه به ریال محاسبه می‌شود. مهلت پرداخت ۱۰ دقیقه است.</p>
    <?php foreach (['key'=>'کلید API قاصدک','merchant'=>'کد پذیرنده زرین‌پال'] as $k=>$label) {
        $src=$k==='key'?'گرویتی قاصدک':'زرین‌پال ووکامرس'; ?>
        <hr><h2><?php echo esc_html($label); ?></h2>
        <p><?php echo esc_html(!$c[$k]?'پیدا نشد. مقدار را دستی وارد کنید.':(!empty($raw[$k])?'مقدار اختصاصی ذخیره شده است.':'مقدار در '.$src.' یافت شد.')); ?> اعتبار سرویس با ارسال واقعی بررسی نشده است.</p>
        <label>مقدار اختصاصی <input type="password" dir="ltr" name="<?php echo esc_attr($k); ?>" autocomplete="new-password" placeholder="برای حفظ مقدار خالی بگذارید"></label>
        <?php if (!empty($raw[$k])) { ?><p><label><input type="checkbox" name="auto_<?php echo esc_attr($k); ?>" value="1"> پاک کردن مقدار اختصاصی و استفاده از <?php echo esc_html($src); ?></label></p><?php } ?>
        <?php if ($k==='key') { ?><p><label>نام قالب تأییدشده قاصدک <input dir="ltr" name="template" value="<?php echo esc_attr($c['template']); ?>"></label></p>
        <p>نمونه متن قالب «کد تأیید نوبت کلینیک ایرانمنش %param1%» · اعتبار ۲ دقیقه · ارسال مجدد پس از ۶۰ ثانیه</p><?php } ?>
    <?php } ?>
    <p>نشانی بازگشت <bdi><?php echo esc_html(admin_url('admin-post.php?action=icos_return','https')); ?></bdi></p>
    <p>این پرداخت مستقل از سفارش‌های ووکامرس است. لغو نوبت به معنی استرداد خودکار نیست.</p>
    <button class="button button-primary">ذخیره تنظیمات پیامک و بیعانه</button></form><?php icos_sms_admin_panel(); ?></div>
<?php }

add_action('admin_post_icos_sms_settings',function(){
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    check_admin_referer('icos_sms_settings');
    $old=icos_sms_config();
    $o=$old;
    $o['provider']=icos_post('provider')==='payamresan'?'payamresan':'ghasedak';
    $o['enabled']=(int)(icos_post('enabled')==='1');
    $key=icos_post('pr_key'); if ($key!=='') $o['key']=sanitize_text_field($key);
    if (icos_post('clear_key')==='1') $o['key']='';
    $o['template']=sanitize_text_field(icos_post('pr_template'));
    $o['confirm_template']=sanitize_text_field(icos_post('confirm_template'));
    $o['sender']=icos_digits(icos_post('sender'));
    if ($o['sender']!==''&&!preg_match('/^[0-9]{3,15}$/D',$o['sender'])) wp_die('شماره فرستنده معتبر نیست.','',['back_link'=>true]);
    foreach (['param'=>[1,10],'digits'=>[5,8],'ttl'=>[60,600],'cooldown'=>[30,180],'max_send'=>[1,10],'max_tries'=>[1,5]] as $k=>$range) $o[$k]=max($range[0],min($range[1],(int)icos_post($k)));
    foreach (['confirm_text','cancel_text'] as $k) $o[$k]=sanitize_textarea_field(icos_post($k));
    $c=icos_pay_config();
    if (($c['active']||$o['enabled']) && ($o['provider']==='payamresan'?(!$o['key']||!$o['template']):(!$c['key']||!$c['template']))) wp_die('برای فعال کردن تأیید شماره، کلید و قالب سرویس انتخاب‌شده را تکمیل کنید.','',['back_link'=>true]);
    if ((($o['confirm_text']&&!$o['confirm_template'])||$o['cancel_text']) && (!$o['sender']||!$o['key'])) wp_die('برای پیامک متنی وضعیت نوبت، شماره فرستنده و کلید لازم است.','',['back_link'=>true]);
    if ($o['confirm_template']&&!$o['key']) wp_die('کلید API پیام‌رسان لازم است.','',['back_link'=>true]);
    update_option('icos_sms_v1',$o,false);
    wp_safe_redirect(admin_url('admin.php?page=icos-pay&sms_saved=1')); exit;
});
add_action('admin_post_icos_sms_test',function(){
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
    check_admin_referer('icos_sms_test');
    $o=icos_sms_config();$phone=icos_digits(icos_post('test_phone'));
    $confirm=icos_post('kind')==='confirm';
    if (!preg_match('/^09[0-9]{9}$/D',$phone)||!$o['key']||!($confirm?$o['confirm_template']:$o['template'])) wp_die('شماره و الگوی پیام‌رسان را تکمیل کنید.','',['back_link'=>true]);
    if (get_transient('icos_pr_admin_test')) wp_die('یک دقیقه بین تست‌ها فاصله بگذارید.','',['back_link'=>true]);
    set_transient('icos_pr_admin_test',1,60);
    $ok=$confirm?icos_pr_template($o,$phone,$o['confirm_template'],['p1'=>icos_jdate(icos_now()->format('Y-m-d')),'p2'=>'12:00','p3'=>'TEST'],'test_confirm'):icos_pr_template($o,$phone,$o['template'],['p'.$o['param']=>(string)random_int(10**($o['digits']-1),10**$o['digits']-1)],'test');
    wp_safe_redirect(admin_url('admin.php?page=icos-pay&sms_test='.($ok?'ok':'fail')));exit;
});
function icos_sms_admin_panel(){
    $o=icos_sms_config();
    if(isset($_GET['sms_saved'])) echo '<p class="ib-warn">تنظیمات پیامک ذخیره شد.</p>';
    if(isset($_GET['sms_test'])) echo '<p class="ib-warn">'.(($_GET['sms_test']==='ok')?'درخواست آزمایشی توسط سامانه پذیرفته شد؛ دریافت را روی تلفن بررسی کنید.':'ارسال آزمایشی ناموفق بود؛ گزارش را بررسی کنید.').'</p>';
    ?>
    <form class="ib-panel" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('icos_sms_settings'); ?><input type="hidden" name="action" value="icos_sms_settings">
      <h2>سرویس ارسال کد تأیید و پیامک پیام‌رسان</h2>
      <p>درگاه پرداخت مستقل از سرویس ارسال پیامک است. با فعال بودن بیعانه تأیید شماره همیشه الزامی خواهد بود.</p>
      <p><label>سرویس پیامک <select name="provider"><option value="ghasedak" <?php selected($o['provider'],'ghasedak'); ?>>قاصدک (فعلی)</option><option value="payamresan" <?php selected($o['provider'],'payamresan'); ?>>پیام‌رسان (API V4)</option></select></label></p>
      <p><label><input type="checkbox" name="enabled" value="1" <?php checked($o['enabled'],1); ?>> تأیید شماره برای رزروهای بدون بیعانه</label></p>
      <p><label>کلید API پیام‌رسان <input type="password" dir="ltr" name="pr_key" autocomplete="new-password" placeholder="<?php echo $o['key']?'کلید ذخیره شده؛ برای حفظ آن خالی بگذارید':'API Key'; ?>"></label></p>
      <p><label><input type="checkbox" name="clear_key" value="1"> حذف کلید ذخیره‌شده</label></p>
      <p><label>کلید الگوی تأییدشده (TemplateKey) <input name="pr_template" dir="ltr" value="<?php echo esc_attr($o['template']); ?>"></label></p>
      <p>سامانه پیام‌رسان خط ارسال OTP را تعیین می‌کند؛ شماره خط زیر فقط برای پیامک‌های وضعیت نوبت استفاده می‌شود.</p>
      <p><label>شماره خط ارسال‌کننده <input name="sender" dir="ltr" inputmode="numeric" value="<?php echo esc_attr($o['sender']); ?>"></label></p>
      <?php foreach (['param'=>['شماره متغیر الگو (P1 تا P10)',1,10],'digits'=>['تعداد ارقام کد',5,8],'ttl'=>['اعتبار کد (ثانیه)',60,600],'cooldown'=>['فاصله ارسال مجدد (ثانیه)',30,180],'max_send'=>['حداکثر ارسال در ساعت برای هر شماره',1,10],'max_tries'=>['حداکثر تلاش برای ورود کد',1,5]] as $k=>$v) { ?>
      <p><label><?php echo esc_html($v[0]); ?> <input type="number" dir="ltr" name="<?php echo esc_attr($k); ?>" min="<?php echo $v[1]; ?>" max="<?php echo $v[2]; ?>" value="<?php echo esc_attr($o[$k]); ?>"></label></p>
      <?php } ?>
      <h2>اطلاع‌رسانی وضعیت نوبت</h2>
      <p><label>نام الگوی تأیید نوبت <input name="confirm_template" dir="ltr" placeholder="RezConfirm" value="<?php echo esc_attr($o['confirm_template']); ?>"></label></p>
      <p>متغیرهای الگوی پیام‌رسان: P1 تاریخ شمسی، P2 ساعت، P3 کد پیگیری. الگو فقط پس از قطعی شدن نوبت ارسال می‌شود. با ثبت این الگو، برای تأیید نوبت نیازی به خط ارسال متنی نیست.</p>
      <p>خالی بودن هر متن، ارسال آن را غیرفعال می‌کند. متغیرهای مجاز: <bdi>{reference}, {date}, {time}</bdi>. اطلاعات پزشکی و شرح حال را وارد نکنید.</p>
      <p><label>متن تأیید نوبت<textarea name="confirm_text" rows="3"><?php echo esc_textarea($o['confirm_text']); ?></textarea></label></p>
      <p><label>متن لغو نوبت<textarea name="cancel_text" rows="3"><?php echo esc_textarea($o['cancel_text']); ?></textarea></label></p>
      <button class="button button-primary">ذخیره تنظیمات سرویس پیامک</button>
    </form>
    <form class="ib-panel" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('icos_sms_test'); ?><input type="hidden" name="action" value="icos_sms_test">
      <h2>تست ارسال پیام‌رسان</h2><p>ابتدا تنظیمات را ذخیره کنید. ارسال واقعی به شماره واردشده ممکن است از اعتبار پنل کم کند.</p>
      <p><label>شماره آزمایشی <input name="test_phone" dir="ltr" inputmode="numeric" required pattern="09[0-9]{9}" placeholder="09xxxxxxxxx"></label> <button name="kind" value="otp" class="button">ارسال کد آزمایشی</button> <button name="kind" value="confirm" class="button">تست الگوی تأیید نوبت</button></p>
    </form>
    <div class="ib-panel"><h2>گزارش آخرین درخواست‌ها (بدون شماره یا کد تأیید)</h2>
    <table class="widefat striped"><thead><tr><th>زمان UTC</th><th>نوع</th><th>نتیجه</th><th>HTTP</th><th>کد پاسخ</th><th>شناسه پیام</th></tr></thead><tbody>
    <?php foreach ((array)get_option('icos_sms_log',[]) as $r) { ?><tr><?php foreach (['time','kind','ok','http','error','id'] as $k) { ?><td><?php echo esc_html($k==='ok'?(!empty($r[$k])?'پذیرفته شد':'ناموفق'):($r[$k]??'')); ?></td><?php } ?></tr><?php } ?>
    </tbody></table><p>پذیرش درخواست به معنی تحویل قطعی پیامک نیست.</p></div>
    <?php
}
