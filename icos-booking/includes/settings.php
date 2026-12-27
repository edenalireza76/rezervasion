<?php
if (!defined('ABSPATH')) exit;

function icos_bk_defaults() {
  return [
    'portal_url' => 'https://portal.doctoriranmanesh.com',
    'closed' => 0,
    'closed_message' => 'نوبت‌گیری آنلاین موقتاً بسته است. لطفاً با کلینیک تماس بگیرید.',
    'title' => 'رزرو آنلاین نوبت',
    'intro' => 'خدمت، روز و ساعت را انتخاب کنید. بعد از ثبت، پذیرش کلینیک برای تأیید نهایی با شما تماس می‌گیرد.',
    'step_service' => '۱. خدمت',
    'step_day' => '۲. روز',
    'step_time' => '۳. ساعت',
    'step_details' => '۴. مشخصات شما',
    'name_label' => 'نام و نام خانوادگی',
    'phone_label' => 'شمارهٔ موبایل',
    'note_enabled' => 1,
    'note_label' => 'توضیح (اختیاری)',
    'terms_enabled' => 0,
    'terms_text' => 'قوانین و شرایط رزرو را می‌پذیرم.',
    'button_text' => 'ثبت درخواست نوبت',
    'success_title' => 'درخواست شما ثبت شد',
    'success_text' => 'پذیرش کلینیک برای تأیید نهایی با شما تماس می‌گیرد.',
    'clinic_address' => 'شهرک غرب، بلوار دادمان، انتهای خیابان درختی، نبش کوچه پرتو، ساختمان پرتو، طبقه ۶، واحد ۱۴',
    'neshan_url' => '',
    'empty_text' => 'در حال حاضر نوبت خالی آنلاین نیست. لطفاً با کلینیک تماس بگیرید.',
    'days_ahead' => 21,
    'color' => '#1758ce',
    'services' => array_keys(ICOS_BK_SERVICES),
    'labels' => [],
  ];
}

// Accept only the clinic origin. No arbitrary path, credentials or query string.
function icos_bk_portal($value) {
    $origin = 'https://portal.doctoriranmanesh.com';
    if (!is_string($value)) return '';
    $value = strtolower(trim($value));
    return in_array($value, [$origin, $origin.'/', $origin.':443', $origin.':443/'], true) ? $origin : '';
}

function icos_bk_normalize($input, $saving = false) {
    $defaults = icos_bk_defaults();
    $input = is_array($input) ? $input : [];
    if (icos_schedule()['mode'] === 'local') {
        $direct = [
            'intro'=>'خدمت، روز و ساعت را انتخاب کنید. پس از ثبت نهایی، کد پیگیری می‌گیرید.',
            'button_text'=>'ثبت قطعی نوبت',
            'success_title'=>'نوبت شما قطعی شد',
            'success_text'=>'کد پیگیری را تا روز مراجعه نگه دارید.'
        ];
        foreach ($direct as $field => $text) {
            if (($input[$field] ?? '') === $defaults[$field]) unset($input[$field]);
            $defaults[$field] = $text;
        }
    }
    $out = $defaults;
    $multiline = ['intro','closed_message','success_text','empty_text','clinic_address'];
    foreach ($defaults as $key => $default) {
        if (!is_string($default) || in_array($key, ['portal_url','color','neshan_url'], true)) continue;
        $raw = $input[$key] ?? '';
        if (!is_string($raw)) continue;
        $clean = in_array($key, $multiline, true) ? sanitize_textarea_field($raw) : sanitize_text_field($raw);
        if (trim($clean) !== '') $out[$key] = $clean;
    }
    foreach (['closed','note_enabled','terms_enabled'] as $key) {
        if ($saving || array_key_exists($key, $input)) {
            $out[$key] = (int) in_array($input[$key] ?? 0, [1,'1',true,'on'], true);
        }
    }
    $days = $input['days_ahead'] ?? 21;
    if (is_int($days) || (is_string($days) && preg_match('/^[0-9]+$/D', $days))) {
        $out['days_ahead'] = max(1, min(21, (int) $days));
    }
    $color = $input['color'] ?? '';
    if (is_string($color) && sanitize_hex_color($color)) $out['color'] = $color;
    if ($saving || array_key_exists('services', $input)) {
        $enabled = is_array($input['services'] ?? null) ? $input['services'] : [];
        $out['services'] = [];
        foreach (array_keys(ICOS_BK_SERVICES) as $key) {
            if (in_array($key, $enabled, true)) $out['services'][] = $key;
        }
    }
    $labels = is_array($input['labels'] ?? null) ? $input['labels'] : [];
    foreach (ICOS_BK_SERVICES as $key => $default) {
        $label = is_string($labels[$key] ?? null) ? sanitize_text_field($labels[$key]) : '';
        if ($label !== '' && $label !== $default) $out['labels'][$key] = $label;
    }
    if (array_key_exists('portal_url', $input) || $saving) {
        $out['portal_url'] = icos_bk_portal($input['portal_url'] ?? '');
    }
    $map = is_string($input['neshan_url'] ?? null) ? esc_url_raw($input['neshan_url'], ['https']) : '';
    $host = strtolower((string)parse_url($map, PHP_URL_HOST));
    if ($host === 'neshan.org' || substr($host,-11) === '.neshan.org' || $host === 'nshn.ir' || substr($host,-8) === '.nshn.ir') $out['neshan_url']=$map;
    return $out;
}

function icos_bk_opts() {
    $stored = get_option(ICOS_BK_OPTION, []);
    if (!is_array($stored)) return icos_bk_normalize(['portal_url'=>'']);
    return icos_bk_normalize($stored);
}

function icos_bk_sanitize($input) {
    $out = icos_bk_normalize($input, true);
    if (!$out['portal_url']) {
        add_settings_error(ICOS_BK_OPTION, 'icos_portal', 'نشانی پرتال معتبر نیست. تنظیمات قبلی حفظ شد. فقط https://portal.doctoriranmanesh.com مجاز است.');
        return icos_bk_opts();
    }
    return $out;
}
