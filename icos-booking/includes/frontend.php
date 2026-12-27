<?php
if (!defined('ABSPATH')) exit;

function icos_bk_assets($script = true) {
    $url = plugins_url('assets/', dirname(__DIR__) . '/icos-booking.php');
    wp_enqueue_style('icos-booking', $url . 'booking.css', [], ICOS_BK_VERSION . '-ux2');
    if ($script) wp_enqueue_script('icos-booking', $url . 'booking.js', [], ICOS_BK_VERSION . '-ux2', true);
}

// Keep this independent form usable without waiting for unrelated delayed scripts.
add_filter('rocket_delay_js_exclusions', function($list){ $list[]='/icos-booking/assets/booking.js'; return $list; });
add_filter('rocket_exclude_defer_js', function($list){ $list[]='/icos-booking/assets/booking.js'; return $list; });
add_filter('rocket_rucss_safelist', function($list){ $list[]='/icos-booking/assets/booking.css'; $list[]='(.*)iv-(.*)'; $list[]='(.*)icos-v2(.*)'; return $list; });
add_filter('perfmatters_delay_js_exclusions', function($list){ $list[]='/icos-booking/assets/booking.js'; return $list; });
add_action('init',function(){
    if (get_option('icos_ux_cache_revision')==='ux2') return;
    update_option('icos_ux_cache_revision','ux2',false);
    if (function_exists('rocket_clean_files')) rocket_clean_files([home_url('/book-an-appointment/'),home_url('/')]);
},99);

add_action('wp_enqueue_scripts', function () {
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) return;
    if (has_shortcode($post->post_content, 'icos_reservation') ||
        (defined('ELEMENTOR_VERSION') && strpos((string) get_post_meta($post->ID, '_elementor_data', true), '[icos_reservation') !== false)) {
        $o = icos_bk_opts();
        icos_bk_assets(!$o['closed'] && $o['services'] && icos_schedule()['ready']);
    }
});

function icos_bk_shortcode() {
  $o = icos_bk_opts();
  $open = !$o['closed'] && $o['services'] && icos_schedule()['ready'];
  icos_bk_assets($open);
  $start = '<div class="icos-bk icos-v2" dir="rtl" style="--icos-main:' . esc_attr($o['color']) . '"';
  $title = '<h3 class="icos-h1">' . esc_html($o['title']) . '</h3>';
  if (!$open) {
      $message = $o['closed'] ? $o['closed_message'] : (icos_schedule()['ready'] ? $o['empty_text'] : 'رزرو آنلاین در دسترس نیست. لطفاً با کلینیک تماس بگیرید.');
      return $start . '>' . $title . '<p class="icos-note">' . esc_html($message) . '</p></div>';
  }
  $services = [];
  foreach (ICOS_BK_SERVICES as $k => $v) if (in_array($k, $o['services'], true)) $services[$k] = $o['labels'][$k] ?? $v;
  $cfg = [
    'endpoint'=>admin_url('admin-ajax.php','relative'), 'accent'=>$o['color'], 'closed' => (bool) $o['closed'], 'services' => $services, 'daysAhead' => (int) $o['days_ahead'],
    'text' => [
      'title' => $o['title'], 'intro' => $o['intro'], 'closed' => $o['closed_message'], 'stepService' => $o['step_service'], 'stepDay' => $o['step_day'],
      'stepTime' => $o['step_time'], 'stepDetails' => $o['step_details'], 'name' => $o['name_label'], 'phone' => $o['phone_label'],
      'noteOn' => (bool) $o['note_enabled'], 'note' => $o['note_label'], 'termsOn' => (bool) $o['terms_enabled'], 'terms' => $o['terms_text'],
      'button' => $o['button_text'], 'successTitle' => $o['success_title'], 'success' => $o['success_text'], 'empty' => $o['empty_text'],
      'address'=>$o['clinic_address'], 'map'=>$o['neshan_url'],
    ],
  ];

  $json = wp_json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
  if (!$json) return '<p>نمایش فرم ممکن نشد. لطفاً با کلینیک تماس بگیرید.</p>';
  return $start . ' data-config="' . esc_attr($json) . '">' . $title .
      '<p class="icos-muted">در حال آماده‌سازی فرم رزرو…</p><noscript>برای رزرو آنلاین جاوااسکریپت را فعال کنید.</noscript></div>';
}
add_shortcode('icos_reservation', 'icos_bk_shortcode');
