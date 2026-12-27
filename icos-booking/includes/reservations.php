<?php
defined('ABSPATH') || exit;
function icos_table() { global $wpdb; return $wpdb->prefix.'icos_reservations'; }
function icos_install() {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=icos_table(); $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        reference varchar(20) NOT NULL,
        slot_key varchar(20) DEFAULT NULL,
        patient_key varchar(64) DEFAULT NULL,
        visit_day date NOT NULL,
        visit_time varchar(5) NOT NULL,
        service varchar(32) NOT NULL,
        patient varchar(190) NOT NULL,
        mobile varchar(14) NOT NULL,
        note text NOT NULL,
        consent text NOT NULL,
        state varchar(20) NOT NULL,
        remote_state varchar(20) NOT NULL,
        created_at datetime NOT NULL,
        amount_irr bigint(20) unsigned NOT NULL DEFAULT 0,
        authority varchar(64) DEFAULT NULL,
        paid_ref varchar(32) DEFAULT NULL,
        paid_at bigint(20) unsigned NOT NULL DEFAULT 0,
        hold_until bigint(20) unsigned NOT NULL DEFAULT 0,
        check_at bigint(20) unsigned NOT NULL DEFAULT 0,
        merchant_hash varchar(64) NOT NULL DEFAULT '',
        UNIQUE KEY authority (authority),
        UNIQUE KEY paid_ref (paid_ref),
        KEY cleanup (state,hold_until),
        PRIMARY KEY  (id),
        UNIQUE KEY reference (reference),
        UNIQUE KEY slot_key (slot_key),
        UNIQUE KEY patient_key (patient_key),
        KEY visit (visit_day,visit_time),
        KEY state (state)
    ) $charset;");
    dbDelta("CREATE TABLE {$wpdb->prefix}icos_codes (
        token varchar(64) NOT NULL,
        digest varchar(64) NOT NULL DEFAULT '',
        expires bigint(20) unsigned NOT NULL,
        tries int unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (token),
        KEY expires (expires)
    ) $charset;");
    if ($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}icos_codes") !== null &&
        $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE amount_irr>=0 AND check_at>=0 AND hold_until>=0 AND paid_at>=0 AND merchant_hash IS NOT NULL") !== null) update_option('icos_schema','3.0',false);
}
register_activation_hook(dirname(__DIR__).'/icos-booking.php','icos_install');
add_action('init',function(){ if (get_option('icos_schema')!=='3.0') icos_install(); });

function icos_abort($status,$code) {
    wp_send_json_error(['reason'=>$code],$status);
}
function icos_post($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : '';
}
// Only verified mobile numbers may receive booking details. A signed HttpOnly
// receipt cookie allows the same browser to see its active booking on return.
function icos_active_booking($phone) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.icos_table()." WHERE mobile=%s AND CONCAT(visit_day,' ',visit_time)>%s AND state IN ('confirmed','pending','starting','paying','verifying','reviewpay') ORDER BY (state='confirmed') DESC,id DESC LIMIT 1",$phone,icos_now()->format('Y-m-d H:i')));
}
function icos_receipt_cookie($row) {
    if (!$row || !in_array($row->state,['confirmed','pending'],true)) return;
    $value=$row->reference.'.'.icos_pay_digest('receipt|'.$row->reference);
    setcookie('icos_active_booking',$value,['expires'=>time()+30*DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
}
function icos_receipt_data($row) {
    return ['reference'=>$row->reference,'state'=>$row->state,'day'=>$row->visit_day,'jalali'=>icos_jdate($row->visit_day),'time'=>$row->visit_time,'amount'=>(int)$row->amount_irr,'paid'=>(bool)$row->paid_ref,'existing'=>true];
}
function icos_existing_api() {
    global $wpdb;
    nocache_headers();
    $cookie=$_COOKIE['icos_active_booking']??'';
    if (!is_string($cookie)||!preg_match('/^(IC-[A-Z0-9]{10})\.([a-f0-9]{64})$/D',$cookie,$m)||!hash_equals(icos_pay_digest('receipt|'.$m[1]),$m[2])) wp_send_json_success(['existing'=>false]);
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.icos_table()." WHERE reference=%s AND state IN ('confirmed','pending') AND CONCAT(visit_day,' ',visit_time)>%s",$m[1],icos_now()->format('Y-m-d H:i')));
    wp_send_json_success($row?icos_receipt_data($row):['existing'=>false]);
}
add_action('wp_ajax_icos_existing','icos_existing_api');
add_action('wp_ajax_nopriv_icos_existing','icos_existing_api');
function icos_portal_call($payload=null) {
    $method=$payload===null?'GET':'POST';
    $args=['method'=>$method,'timeout'=>12,'redirection'=>0,'headers'=>['Accept'=>'application/json','Origin'=>rtrim(home_url('/'),'/')]];
    if ($payload!==null) {
        $args['headers']['Content-Type']='application/json';
        $args['body']=wp_json_encode($payload);
    }
    $url='https://portal.doctoriranmanesh.com/api/patient/'.($payload===null?'site-slots':'site-book');
    $res=wp_safe_remote_request($url,$args);
    if (is_wp_error($res)) return [0,null];
    return [(int)wp_remote_retrieve_response_code($res),json_decode(wp_remote_retrieve_body($res),true)];
}
function icos_availability($service,$opts,$plan) {
    global $wpdb;
    $now=icos_now(); $calendar=icos_calendar($opts,$plan,$now);
    $wire=[];
    if ($plan['mode']==='portal') {
        if (empty($opts['portal_url'])) icos_abort(503,'portal');
        list($status,$body)=icos_portal_call();
        if ($status!==200 || !is_array($body['items']??null)) icos_abort(503,'portal');
        foreach ($calendar as &$row) $row['times']=[];
        unset($row);
        foreach ($body['items'] as $x) {
            if (($x['service']??null)!==$service) continue;
            $day=$x['day']??null; $t=$x['time']??null;
            if (!is_string($day) || !isset($calendar[$day]) || $calendar[$day]['closed'] || !is_string($t)) continue;
            if (!preg_match('/^(\d{1,2}:\d\d)(?::00)?$/D',$t,$matches)) continue;
            $clock=str_pad($matches[1],5,'0',STR_PAD_LEFT);
            $w=$plan['week'][(int)(new DateTimeImmutable($day))->format('w')];
            if (icos_minutes($clock)<0 || $clock<$w['from'] || $clock>=$w['to'] || "$day $clock"<=$now->format('Y-m-d H:i')) continue;
            $wire[$day.' '.$clock]=$t;
            $calendar[$day]['times'][]=$clock;
        }
    }
    $table=icos_table();
    $busy=$wpdb->get_col($wpdb->prepare("SELECT slot_key FROM $table WHERE visit_day BETWEEN %s AND %s AND slot_key IS NOT NULL",array_key_first($calendar),array_key_last($calendar)));
    if ($wpdb->last_error) icos_abort(503,'storage');
    $busy=array_flip($busy);
    $cutoff=icos_pay_config()['active']?$now->modify('+10 minutes')->format('Y-m-d H:i'):'';
    foreach ($calendar as $day=>&$row) {
        $row['times']=array_values(array_unique(array_filter($row['times'],function($t)use($day,$busy,$cutoff){return $day.' '.$t>$cutoff && !isset($busy[$day.' '.$t]);})));
        sort($row['times']);
    }
    unset($row);
    return [$calendar,$wire];
}
function icos_api() {
    global $wpdb;
    nocache_headers();
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') icos_abort(405,'method');
    $otp=icos_post('action')==='icos_send_code';
    $save=$otp || icos_post('action')==='icos_save';
    $c=icos_pay_config();
    $pay=!empty($c['active']);
    $sms=icos_sms_config();
    $verify=$pay || !empty($sms['enabled']);
    if ($otp && !$verify) icos_abort(403,'expired');
    if ($verify && !icos_sms_ready($c)) icos_abort(503,'config');
    if (get_option('icos_schema')!=='3.0'||($pay && !icos_pay_valid($c))) icos_abort(503,'config');
    $opts=icos_bk_opts(); $plan=icos_schedule();
    if (!$plan['ready'] || $opts['closed'] || !$opts['services']) icos_abort(403,'closed');
    $service=icos_post('service');
    if (!in_array($service,$opts['services'],true)) icos_abort(422,'service');
    // Invalidate stale forms when staff change scheduling, consent or data destination.
    $nonce_action='icos_book_'.$service.'_'.md5(wp_json_encode([$plan,$pay,$verify,$sms['provider'],$sms['digits'],$c['amount'],$opts['terms_enabled'],$opts['terms_text'],$opts['note_enabled']]));
    if ($save) {
        if (!wp_verify_nonce(icos_post('ticket'),$nonce_action)) icos_abort(403,'expired');
        $name=sanitize_text_field(icos_post('patient'));
        $phone=preg_replace('/[\s()\-‌‎‏]/u','',icos_digits(icos_post('mobile')));
        $phone=preg_replace('/^(?:\+98|0098|98)(?=9[0-9]{9}$)/','0',$phone);
        $note=$opts['note_enabled']?sanitize_textarea_field(icos_post('note')):'';
        $day=icos_post('day'); $clock=icos_post('clock');
        if (icos_post('website')!=='' || !preg_match('/^.{2,60}$/uD',$name) || !preg_match('/\p{L}/u',$name) ||
            !preg_match('/^09[0-9]{9}$/D',$phone) || !preg_match('/^.{0,200}$/usD',$note) ||
            ($opts['terms_enabled'] && icos_post('accept')!=='1')) icos_abort(422,'fields');
        $limit='icos_quota_'.substr(wp_hash(($_SERVER['REMOTE_ADDR']??'').gmdate('YmdHi')),0,24);
        $count=(int)get_transient($limit);
        if ($count>=8) icos_abort(429,'rate');
        set_transient($limit,$count+1,90);
    }
    list($calendar,$wire)=icos_availability($service,$opts,$plan);
    if (!$save) wp_send_json_success(['days'=>array_values($calendar),'ticket'=>wp_create_nonce($nonce_action),'amount'=>$pay?(int)$c['amount']:0,'otp_required'=>$verify,'otp_digits'=>$sms['digits'],'otp_cooldown'=>$sms['cooldown'],'mode'=>$plan['mode']]);
    if (!isset($calendar[$day]) || !in_array($clock,$calendar[$day]['times'],true) ||
        "$day $clock"<=icos_now()->format('Y-m-d H:i')) icos_abort(409,'taken');
    if (icos_sms_config()!==$sms || icos_pay_config()!==$c || icos_schedule()!==$plan || icos_bk_opts()!==$opts) icos_abort(403,'expired');
    if ($pay) {
        if ((string)$c['amount']!==icos_post('amount')) icos_abort(403,'expired');
        if ($day.' '.$clock<=icos_now()->modify('+10 minutes')->format('Y-m-d H:i')) icos_abort(409,'taken');
    }
    if ($verify) {
        $binding=implode('|',[$phone,$service,$day,$clock,$c['amount'],icos_post('ticket')]);
        if ($otp) icos_send_code($c,$phone,$binding);
        icos_check_code($phone,$binding);
    }
    // Serialize by mobile across services and dates. The existing unique slot
    // and patient keys still protect against concurrent requests on different mobiles.
    $lock='icos:'.substr(hash('sha256',$wpdb->prefix.'|'.$phone),0,58);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$lock))!==1) icos_abort(503,'storage');
    $existing=icos_active_booking($phone);
    if ($wpdb->last_error) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        icos_abort(503,'storage');
    }
    if ($existing) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        if (!$verify) icos_abort(409,'duplicate');
        if (in_array($existing->state,['confirmed','pending'],true)) {
            icos_receipt_cookie($existing);
            wp_send_json_success(icos_receipt_data($existing));
        }
        icos_abort(409,'payment_pending');
    }
    $remote=$plan['mode']==='portal';
    $slot=$day.' '.$clock; $key=$day.'|'.$service.'|'.$phone;
    $ref='IC-'.strtoupper(wp_generate_password(10,false,false));
    $table=icos_table();
    $prev=$wpdb->suppress_errors(true);
    // Both unique keys are claimed with one insert. Cancelled rows retain no keys.
    $ok=$wpdb->insert($table,[
        'reference'=>$ref,'slot_key'=>$slot,'patient_key'=>$key,'visit_day'=>$day,'visit_time'=>$clock,
        'service'=>$service,'patient'=>$name,'mobile'=>$phone,'note'=>$note,
        'consent'=>$opts['terms_enabled']?$opts['terms_text']:'','state'=>$pay?'starting':($remote ? 'pending' : 'confirmed'),
        'amount_irr'=>$pay?(int)$c['amount']:0,'merchant_hash'=>$pay?hash('sha256',$c['merchant']):'',
        'hold_until'=>$pay?time()+600:0,
        'remote_state'=>$remote?'sending':'local','created_at'=>icos_now()->format('Y-m-d H:i:s')
    ]);
    $id=(int)$wpdb->insert_id;
    $wpdb->suppress_errors($prev);
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
    if (!$ok) {
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE patient_key=%s",$key))) icos_abort(409,'duplicate');
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE slot_key=%s",$slot))) icos_abort(409,'taken');
        icos_abort(503,'storage');
    }
    if ($pay) icos_pay_start($id,$ref,$c);
    $sync='local';
    if ($remote) {
        list($status,$data)=icos_portal_call(['name'=>$name,'phone'=>$phone,'note'=>$note,'website'=>'','service'=>$service,'day'=>$day,'time'=>$wire[$slot]]);
        $success=in_array($status,[200,201],true) && is_array($data) && empty($data['error']) && empty($data['errors'])
            && ($data['ok']??null)!==false && ($data['success']??null)!==false
            && (($data['ok']??null)===true || ($data['success']??null)===true)
            && in_array($data['status']??'ok',['ok','success','created','booked','confirmed','reserved'],true);
        $sync=$success?'synced':'review';
        $change=['remote_state'=>$sync];
        if ($status===409) $change=['remote_state'=>'conflict','state'=>'cancelled','slot_key'=>null,'patient_key'=>null];
        $updated=$wpdb->update($table,$change,['id'=>$id,'remote_state'=>'sending']);
        if ($updated && $status===409) icos_abort(409,'taken');
        if (!$updated) $sync='review';
    }
    // Payment integrations can attach a separate deposit to this booking ID.
    if (!$remote) do_action('icos_local_booking_confirmed', $id, $ref);
    if ($verify) icos_receipt_cookie((object)['reference'=>$ref,'state'=>$remote?'pending':'confirmed']);
    wp_send_json_success(['reference'=>$ref,'sync'=>$sync,'state'=>$remote?'pending':'confirmed']);
}
foreach (['icos_slots','icos_save','icos_send_code'] as $action) {
    add_action('wp_ajax_'.$action,'icos_api');
    add_action('wp_ajax_nopriv_'.$action,'icos_api');
}
