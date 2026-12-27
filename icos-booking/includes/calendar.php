<?php
defined('ABSPATH') || exit;

function icos_now() { return new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran')); }
function icos_digits($s) {
    return str_replace(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),array_merge(range(0,9),range(0,9)),(string)$s);
}
function icos_fa($s) {
    return str_replace(range(0,9),preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY),(string)$s);
}
// The current Persian calendar cycle (1210 to 1634 SH). Count leap years
// from the observed 1404 equinox, independent of host timezone and locale.
function icos_newyear($y) {
    $base = new DateTimeImmutable('2025-03-21', new DateTimeZone('UTC'));
    $offset = 365*($y-1404) + intdiv(8*$y+21,33) - intdiv(8*1404+21,33);
    return $base->modify(sprintf('%+d days',$offset));
}
function icos_jdate($iso) {
    $dt = new DateTimeImmutable($iso, new DateTimeZone('UTC'));
    $y = (int)$dt->format('Y')-621;
    if ($dt < icos_newyear($y)) --$y;
    $n = (int)icos_newyear($y)->diff($dt)->days;
    return sprintf('%04d/%02d/%02d',$y,$n<186?1+intdiv($n,31):7+intdiv($n-186,30),1+($n<186?$n%31:($n-186)%30));
}
function icos_parse_day($str) {
    if (!preg_match('~^(1[34][0-9]{2})[/-]([0-9]{1,2})[/-]([0-9]{1,2})$~D',trim(icos_digits($str)),$m)) return '';
    $n = 30*($m[2]-1)+min(6,$m[2]-1)+$m[3]-1;
    $iso=icos_newyear((int)$m[1])->modify(sprintf('%+d days',$n))->format('Y-m-d');
    return icos_jdate($iso) === sprintf('%04d/%02d/%02d',$m[1],$m[2],$m[3]) ? $iso : '';
}
function icos_holiday($jalali) {
    $annual=['01/01','01/02','01/03','01/04','01/12','01/13','03/14','03/15','11/22','12/29'];
    $extra=[
        1405=>['01/25','03/06','03/14','04/03','04/04','05/13','05/21','05/22','05/30','06/08','08/22','10/02','10/16','11/04','12/09','12/19','12/20'],
        1406=>['01/14','02/27','03/04','03/24','03/25','05/03','05/11','05/12','05/20','05/29','08/11','09/21','10/05','10/23','11/28','12/08','12/09']
    ];
    $md=substr($jalali,5);
    return in_array($md,$annual,true) || in_array($md,$extra[(int)substr($jalali,0,4)]??[],true);
}
function icos_week() { return [6=>'شنبه',0=>'یکشنبه',1=>'دوشنبه',2=>'سه‌شنبه',3=>'چهارشنبه',4=>'پنجشنبه',5=>'جمعه']; }
function icos_schedule() {
    $defaults=['ready'=>0,'mode'=>'local','step'=>30,'holidays'=>1,'off'=>[],'week'=>[]];
    foreach (icos_week() as $i=>$name) $defaults['week'][$i]=['on'=>$i!==5,'from'=>'09:00','to'=>'17:00'];
    return array_replace($defaults,(array)get_option('icos_schedule_v2',[]));
}
function icos_minutes($time) {
    if (!is_string($time) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D',$time,$m)) return -1;
    return 60*$m[1]+$m[2];
}
function icos_schedule_input($input) {
    $new=['ready'=>1,'mode'=>($input['mode']??'')==='portal'?'portal':'local','holidays'=>!empty($input['holidays']),'step'=>(int)($input['step']??0),'off'=>[]];
    if (!in_array($new['step'],[10,15,20,30,45,60,90,120],true)) return false;
    foreach (icos_week() as $i=>$name) {
        $row=$input['week'][$i]??[];
        $a=$row['from']??''; $b=$row['to']??'';
        $start=icos_minutes($a); $end=icos_minutes($b);
        if ($start<0 || $end<=$start || (!empty($row['on']) && $new['mode']==='local' && $end-$start<$new['step'])) return false;
        $new['week'][$i]=['on'=>!empty($row['on']),'from'=>$a,'to'=>$b];
    }
    if (!is_string($input['off']??'')) return false;
    foreach (preg_split('/[\s,،;]+/u',trim($input['off']??''),-1,PREG_SPLIT_NO_EMPTY) as $raw) {
        $day=icos_parse_day($raw);
        if (!$day) return false;
        $new['off'][$day]=$day;
    }
    ksort($new['off']);
    return $new;
}
function icos_calendar($opts,$plan,$now) {
    $out=[];
    for ($i=0;$i<$opts['days_ahead'];$i++) {
        $d=$now->modify("+$i days"); $iso=$d->format('Y-m-d');
        $w=$plan['week'][(int)$d->format('w')]; $j=icos_jdate($iso);
        $closed=isset($plan['off'][$iso]) || !$w['on'] || ($plan['holidays'] && icos_holiday($j));
        $out[$iso]=['date'=>$iso,'jalali'=>$j,'closed'=>$closed,'times'=>[]];
        if ($closed) continue;
        $end=icos_minutes($w['to']);
        for ($t=icos_minutes($w['from']);$t+$plan['step']<=$end;$t+=max(10,$plan['step'])) {
            $time=sprintf('%02d:%02d',intdiv($t,60),$t%60);
            if ($i || $time>$now->format('H:i')) $out[$iso]['times'][]=$time;
        }
    }
    return $out;
}
