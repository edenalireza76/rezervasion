<?php
defined('ABSPATH') || exit;

function icos_pay_config() {
    $c = (array)get_option('icos_pay_v3',[]) + ['active'=>0,'amount'=>0,'template'=>'','key'=>'','merchant'=>''];
    if (!$c['key']) $c['key'] = (string)get_option('gf_Ghasedaksms_ghasedak_username','');
    if (!$c['merchant']) $c['merchant'] = (string)(get_option('woocommerce_WC_ZPal_settings',[])['merchantcode']??'');
    return $c;
}
function icos_pay_valid($c) {
    return icos_sms_ready($c) && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',$c['merchant'])
        && preg_match('/^[1-9][0-9]{0,11}$/D',(string)$c['amount']) && is_ssl() && icos_schedule()['mode']==='local';
}
function icos_pay_post($url,$body,$extra=[]) {
    $r=wp_remote_post($url,['timeout'=>12,'redirection'=>0,'headers'=>$extra+['Content-Type'=>'application/json','Accept'=>'application/json'],'body'=>wp_json_encode($body)]);
    if (is_wp_error($r)) return [];
    $json=json_decode(wp_remote_retrieve_body($r),true);
    if (!is_array($json)) return [];
    if ((int)wp_remote_retrieve_response_code($r)!==200) return ['errors'=>$json['errors']??[]];
    return $json;
}
function icos_pay_digest($s) { return hash_hmac('sha256',$s,wp_salt('auth')); }
function icos_toman($rial) { $rial=(int)$rial; return number_format($rial/10,$rial%10?1:0); }
function icos_pay_limit($scope,$period,$max) {
    global $wpdb;
    $table=$wpdb->prefix.'icos_codes';
    $k=icos_pay_digest('limit|'.$scope);
    $now=time();
    $ok=$wpdb->query($wpdb->prepare("INSERT INTO $table (token,expires,tries) VALUES (%s,%d,1)
        ON DUPLICATE KEY UPDATE tries=IF(expires<=%d,1,LEAST(tries+1,10000)), expires=IF(expires<=%d,%d,expires)",
        $k,$now+$period,$now,$now,$now+$period));
    $n=(int)$wpdb->get_var($wpdb->prepare("SELECT tries FROM $table WHERE token=%s",$k));
    if ($ok===false || !$n || $n>$max) icos_abort(429,'rate');
}
function icos_send_code($c,$phone,$binding) {
    global $wpdb;
    $tab=$wpdb->prefix.'icos_codes';
    icos_pay_limit('ip|'.($_SERVER['REMOTE_ADDR']??''),3600,15);
    $o=icos_sms_config();
    icos_pay_limit('minute|'.$phone,$o['cooldown'],1);
    icos_pay_limit('hour|'.$phone,3600,$o['max_send']);
    icos_pay_limit('total',3600,150);
    $code=(string)random_int(10**($o['digits']-1),10**$o['digits']-1);
    $challenge=bin2hex(random_bytes(16));
    $k=icos_pay_digest('otp|'.$phone);
    $digest=icos_pay_digest($binding.'|'.$challenge.'|'.$code);
    $wpdb->query($wpdb->prepare("DELETE FROM $tab WHERE expires<=%d LIMIT 100",time()));
    if (!$wpdb->replace($tab,['token'=>$k,'digest'=>$digest,'expires'=>time()+$o['ttl'],'tries'=>0])) icos_abort(503,'storage');
    if ($o['provider']==='payamresan') {
        $ok=icos_pr_template($o,$phone,$o['template'],['p'.$o['param']=>$code],'otp');
    } else {
    $r=icos_pay_post('https://gateway.ghasedak.me/rest/api/v1/WebService/SendOtpWithParams',[
        'receptors'=>[['mobile'=>$phone,'clientReferenceId'=>substr($challenge,0,16)]],
        'templateName'=>$c['template'],'param1'=>$code,'isVoice'=>false,'sendDate'=>gmdate('c')
    ],['ApiKey'=>$c['key']]);
    $ok=($r['isSuccess']??$r['IsSuccess']??false)===true;
    icos_sms_log('otp',$ok,0,$ok?'accepted':'legacy_error','');
    }
    if (!$ok) {
        $wpdb->delete($tab,['token'=>$k,'digest'=>$digest]);
        icos_abort(503,'sms');
    }
    wp_send_json_success(['challenge'=>$challenge,'cooldown'=>$o['cooldown']]);
}
function icos_check_code($phone,$binding) {
    global $wpdb;
    $tab=$wpdb->prefix.'icos_codes';
    $key=icos_pay_digest('otp|'.$phone);
    $challenge=icos_post('challenge'); $code=icos_digits(icos_post('otp'));
    if (!preg_match('/^[0-9a-f]{32}$/D',$challenge)||!preg_match('/^[0-9]{'.icos_sms_config()['digits'].'}$/D',$code)) icos_abort(422,'otp');
    $digest=icos_pay_digest($binding.'|'.$challenge.'|'.$code);
    // One conditional write consumes the code or charges one failed attempt.
    $ok=$wpdb->query($wpdb->prepare("UPDATE $tab SET tries=tries+1,expires=IF(digest=%s,0,expires)
        WHERE token=%s AND expires>%d AND tries<%d",$digest,$key,time(),icos_sms_config()['max_tries']));
    if ($ok!==1 || $wpdb->query($wpdb->prepare("DELETE FROM $tab WHERE token=%s AND digest=%s AND expires=0",$key,$digest))!==1) icos_abort(422,'otp');
}
function icos_pay_release($id,$expected,$state='expired') {
    global $wpdb;
    return $wpdb->update(icos_table(),['state'=>$state,'patient_key'=>null,'slot_key'=>null],['id'=>$id,'state'=>$expected]);
}
function icos_pay_start($id,$ref,$c) {
    global $wpdb;
    $r=icos_pay_post('https://payment.zarinpal.com/pg/v4/payment/request.json',[
        'merchant_id'=>$c['merchant'],'amount'=>(int)$c['amount'],'currency'=>'IRR',
        'description'=>'پرداخت بیعانه '.$ref,
        'callback_url'=>admin_url('admin-post.php?action=icos_return','https')
    ]);
    $a=$r['data']['authority']??'';
    if ((int)($r['data']['code']??0)!==100 || !is_string($a) || !preg_match('/^[A-Za-z0-9]{20,64}$/D',$a)
        || !$wpdb->update(icos_table(),['authority'=>$a,'state'=>'paying'],['id'=>$id,'state'=>'starting'])) {
        icos_pay_release($id,'starting','failed');
        icos_abort(503,'gateway');
    }
    wp_send_json_success(['authority'=>$a]);
}
function icos_pay_settle($row) {
    global $wpdb;
    $t=icos_table(); $id=(int)$row->id;
    if (!in_array($row->state,['paying','reviewpay'],true)) return;
    if (!$wpdb->update($t,['state'=>'verifying','check_at'=>time()+90],['id'=>$id,'state'=>$row->state])) return;
    $m=icos_pay_config()['merchant'];
    $d=($m && hash_equals($row->merchant_hash,hash('sha256',$m)))?icos_pay_post('https://payment.zarinpal.com/pg/v4/payment/verify.json',
        ['merchant_id'=>$m,'amount'=>(int)$row->amount_irr,'authority'=>$row->authority]):[];
    $code=(int)($d['data']['code']??$d['errors']['code']??0);
    $ref=(string)($d['data']['ref_id']??'');
    if (in_array($code,[100,101],true) && preg_match('/^[1-9][0-9]{0,31}$/D',$ref)) {
        $state=$row->visit_day.' '.$row->visit_time>icos_now()->format('Y-m-d H:i')?'confirmed':'latepaid';
        if ($wpdb->update($t,['state'=>$state,'paid_ref'=>$ref,'paid_at'=>time()],['id'=>$id,'state'=>'verifying']) && $state==='confirmed')
            do_action('icos_local_booking_confirmed',$id,$row->reference);
    } elseif ($code===-51 && time()>=(int)$row->hold_until) {
        icos_pay_release($id,'verifying');
    } else {
        $wpdb->update($t,['state'=>time()>=(int)$row->hold_until?'reviewpay':'paying','check_at'=>time()+300],['id'=>$id,'state'=>'verifying']);
    }
}
function icos_pay_clean() {
    global $wpdb;
    $t=icos_table(); $now=time();
    $wpdb->query("UPDATE $t SET state='expired',slot_key=NULL,patient_key=NULL WHERE state='starting' AND hold_until<=$now");
    $wpdb->query("UPDATE $t SET state='reviewpay' WHERE state='verifying' AND check_at<=$now");
    $wpdb->query("UPDATE $t SET state='reviewpay' WHERE state='paying' AND hold_until<=$now");
    foreach ((array)$wpdb->get_results("SELECT * FROM $t WHERE state IN ('paying','reviewpay') AND hold_until<=$now AND check_at<=$now ORDER BY check_at,id LIMIT 4") as $row) icos_pay_settle($row);
    $wpdb->query("DELETE FROM {$wpdb->prefix}icos_codes WHERE expires<=$now LIMIT 500");
}
// Fast local status refresh; never release an uncertain payment without verification.
function icos_pay_refresh_expired() {
    global $wpdb;
    $t=icos_table(); $now=time();
    $wpdb->query("UPDATE $t SET state='expired',slot_key=NULL,patient_key=NULL WHERE state='starting' AND hold_until<=$now");
    $wpdb->query("UPDATE $t SET state='reviewpay' WHERE (state='paying' AND hold_until<=$now) OR (state='verifying' AND check_at<=$now)");
}
add_action('icos_pay_cleanup','icos_pay_clean');
add_action('init',function(){
    if (get_option('icos_schema')==='3.0' && !wp_next_scheduled('icos_pay_cleanup')) wp_schedule_event(time()+60,'icos_minute','icos_pay_cleanup');
},20);
add_filter('cron_schedules',function($s){$s['icos_minute']=['interval'=>60,'display'=>'ICOS 60s'];return $s;});
register_deactivation_hook(dirname(__DIR__).'/icos-booking.php',function(){wp_clear_scheduled_hook('icos_pay_cleanup');});
function icos_pay_return() {
    global $wpdb;
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    $a=$_GET['Authority']??'';
    if (!is_string($a)||!preg_match('/^[A-Za-z0-9]{20,64}$/D',$a)) wp_die('شناسه پرداخت معتبر نیست.');
    $sql=$wpdb->prepare('SELECT * FROM '.icos_table().' WHERE authority=%s',$a);
    $row=$wpdb->get_row($sql);
    if (!$row || !hash_equals($row->authority,$a)) wp_die('تراکنش پیدا نشد.');
    if (($_GET['Status']??'')==='OK' && time()>=(int)$row->check_at) icos_pay_settle($row);
    $row=$wpdb->get_row($sql);
    $msg='نوبت هنوز قطعی نشده است. اگر وجه کسر شده، دوباره پرداخت نکنید و با پذیرش تماس بگیرید.';
    $confirmed=$row && in_array($row->state,['confirmed','done'],true) && $row->paid_ref;
    if ($confirmed) {
        icos_receipt_cookie($row);
        $o=icos_bk_opts();
        $details=['تاریخ نوبت'=>icos_fa(icos_jdate($row->visit_day)),'ساعت نوبت'=>icos_fa($row->visit_time),'بیعانه پرداخت‌شده'=>icos_fa(icos_toman($row->amount_irr)).' تومان','کد پیگیری'=>$row->reference,'شماره مرجع پرداخت'=>$row->paid_ref];
        status_header(200); header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>نوبت شما قطعی شد</title><style>body{margin:0;background:#f1f5f9;color:#14243a;font:17px/1.9 Tahoma,Arial,sans-serif;padding:24px}main{max-width:570px;margin:3vh auto;background:white;border-radius:24px;padding:clamp(20px,5vw,36px);box-shadow:0 12px 40px #173a601a}h1{text-align:center;font-size:26px;margin:12px 0}p{margin:12px 0}.seal{width:66px;height:66px;background:#d9f6eb;color:#08765b;font-size:36px;border-radius:50%;margin:auto;text-align:center;line-height:66px}.data{background:#f5f8fc;border-radius:16px;padding:14px 18px;margin:20px 0}.line{display:flex;justify-content:space-between;gap:14px;align-items:center;padding:10px 0;border-bottom:1px solid #dfe7ef}.line:last-child{border:0}.line bdi{font-weight:bold;overflow-wrap:anywhere;text-align:left}.address{background:#edf5ff;border-radius:14px;padding:14px 18px}.btn{display:block;color:white;text-decoration:none;background:#1758ce;padding:12px;text-align:center;border-radius:12px;margin-top:14px;font-weight:bold}.back{text-align:center;display:block;margin-top:20px;color:#1758ce}@media(max-width:450px){body{padding:10px;font-size:15px}h1{font-size:23px}.line{gap:8px}}</style></head><body><main><div class="seal" aria-hidden="true">✓</div><h1>نوبت شما قطعی شد</h1><p style="text-align:center">لطفاً در تاریخ و ساعت تعیین‌شده در کلینیک حضور داشته باشید.</p><div class="data">';
        foreach($details as $label=>$value) echo '<div class="line"><span>'.esc_html($label).'</span><bdi>'.esc_html($value).'</bdi></div>';
        echo '</div><div class="address"><strong>آدرس مطب</strong><p>'.esc_html($o['clinic_address']).'</p>';
        if ($o['neshan_url']) echo '<a class="btn" href="'.esc_url($o['neshan_url']).'" target="_blank" rel="noopener noreferrer">مسیریابی با نشان</a>';
        echo '</div><a class="back" href="'.esc_url(home_url('/')).'">بازگشت به صفحه اصلی</a></main></body></html>'; exit;
    }
    elseif ($row && in_array($row->state,['expired','cancelled','failed'],true)) $msg='این نوبت فعال نیست. در صورت کسر مبلغ با پذیرش تماس بگیرید.';
    elseif (($_GET['Status']??'')==='NOK') $msg='پرداخت تکمیل نشد. نوبت قطعی نیست و پس از پایان مهلت و بررسی پرداخت آزاد می‌شود.';
    wp_die(esc_html($msg).' <br>کد پیگیری <bdi>'.esc_html($row->reference??'').'</bdi><p><a href="'.esc_url(home_url('/book-an-appointment/')).'">بازگشت به نوبت‌دهی</a></p>','نتیجه پرداخت',['response'=>200,'text_direction'=>'rtl']);
}
add_action('admin_post_icos_return','icos_pay_return');
add_action('admin_post_nopriv_icos_return','icos_pay_return');

// SMS settings are separate from existing payment credentials.
function icos_sms_config() {
    $o=(array)get_option('icos_sms_v1',[]);
    $o+=['provider'=>'ghasedak','enabled'=>0,'key'=>'','template'=>'','param'=>1,'digits'=>6,'ttl'=>120,'cooldown'=>60,'max_send'=>5,'max_tries'=>5,'sender'=>'','confirm_template'=>'','confirm_text'=>'','cancel_text'=>''];
    foreach (['param'=>[1,10],'digits'=>[5,8],'ttl'=>[60,600],'cooldown'=>[30,180],'max_send'=>[1,10],'max_tries'=>[1,5]] as $k=>$range) $o[$k]=max($range[0],min($range[1],(int)$o[$k]));
    return $o;
}
function icos_sms_ready($c) {
    $o=icos_sms_config();
    return $o['provider']==='payamresan'?(!empty($o['key'])&&!empty($o['template'])):(!empty($c['key'])&&!empty($c['template']));
}
function icos_sms_log($kind,$ok,$http,$error,$id) {
    $log=(array)get_option('icos_sms_log',[]);
    array_unshift($log,['time'=>gmdate('Y-m-d H:i:s'),'kind'=>$kind,'ok'=>(bool)$ok,'http'=>(int)$http,'error'=>substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)$error),0,40),'id'=>substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)$id),0,64)]);
    update_option('icos_sms_log',array_slice($log,0,30),false);
}
function icos_pr_request($o,$method,$payload,$kind) {
    // POST body only; never put the key, mobile or OTP in URLs or local logs.
    if (!$o['key'] || !in_array($method,['SendTokenSingle','Send'],true)) return false;
    $r=wp_safe_remote_post('https://www.payam-resan.com/uapi/v4/'.$method,[
        'timeout'=>12,'redirection'=>0,'sslverify'=>true,'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json','source-app'=>'ICOS Booking'],
        'body'=>wp_json_encode(['apiKey'=>$o['key']]+$payload)]);
    if (is_wp_error($r)) { icos_sms_log($kind,false,0,'transport',''); return false; }
    $http=(int)wp_remote_retrieve_response_code($r);
    $d=json_decode(wp_remote_retrieve_body($r),true);
    $d=is_array($d)?$d:[]; $result=$d['result']??[]; $id=is_array($result)&&isset($result[0])&&is_array($result[0])?($result[0]['id']??''):'';
    $ok=$http===200 && ($d['success']??false)===true && is_scalar($id) && (string)$id!=='';
    $error=$d['errorCode']??($ok?'accepted':'invalid_response'); icos_sms_log($kind,$ok,$http,is_scalar($error)?$error:'invalid_response',$ok?$id:'');
    return $ok;
}
function icos_pr_template($o,$phone,$template,$params,$kind) {
    if (!$template || !preg_match('/^09[0-9]{9}$/D',$phone)) return false;
    return icos_pr_request($o,'SendTokenSingle',['templateKey'=>$template,'destination'=>(int)('98'.substr($phone,1))]+$params,$kind);
}
function icos_sms_notify($id,$state) {
    global $wpdb;
    $o=icos_sms_config();
    $text=$state==='confirmed'?$o['confirm_text']:($state==='cancelled'?$o['cancel_text']:'');
    if ($o['provider']!=='payamresan'||!$o['key']) return;
    $row=$wpdb->get_row($wpdb->prepare('SELECT reference, mobile, visit_day, visit_time, state FROM '.icos_table().' WHERE id=%d',$id));
    if (!$row||$row->state!==$state||!preg_match('/^09[0-9]{9}$/D',$row->mobile)) return;
    if ($state==='confirmed' && $o['confirm_template']) {
        icos_pr_template($o,$row->mobile,$o['confirm_template'],['p1'=>icos_jdate($row->visit_day),'p2'=>$row->visit_time,'p3'=>$row->reference],'confirmed');
        return;
    }
    if (!$o['sender']||!$text) return;
    $text=strtr($text,['{reference}'=>$row->reference,'{date}'=>icos_jdate($row->visit_day),'{time}'=>$row->visit_time]);
    icos_pr_request($o,'Send',['sender'=>(int)$o['sender'],'text'=>$text,'recipients'=>[['destination'=>(int)('98'.substr($row->mobile,1))]]],$state);
}
add_action('icos_local_booking_confirmed',function($id){icos_sms_notify($id,'confirmed');},10,1);
