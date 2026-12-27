<?php
/**
 * Plugin Name: ICOS – رزرو آنلاین نوبت
 * Description: نوبت‌دهی شمسی کلینیک، برنامه هفتگی، مدیریت رزروها و اتصال اختیاری به پرتال.
 * Version: 3.0.0-rc1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: icos-booking
 *
 * استفاده: کد کوتاه [icos_reservation] را در هر برگه بگذارید.
 * جزئیات: فایل readme.txt
 */
if (!defined('ABSPATH')) exit;

const ICOS_BK_VERSION = '3.0.0-rc1';
const ICOS_BK_OPTION = 'icos_booking_opts';
const ICOS_BK_SERVICES = ['surgery' => 'جراحی چاقی', 'therapy' => 'جراحی درمانی (فتق، کیسه صفرا)', 'ampoule' => 'آمپول لاغری', 'nutrition' => 'تغذیه', 'beauty' => 'زیبایی'];

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/calendar.php';
require_once __DIR__ . '/includes/reservations.php';
require_once __DIR__ . '/includes/deposit.php';
require_once __DIR__ . '/includes/frontend.php';
if (is_admin()) {
    require_once __DIR__ . '/includes/admin.php';
    require_once __DIR__ . '/includes/pay-admin.php';
}
