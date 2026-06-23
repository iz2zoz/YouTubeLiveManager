<?php
/**
 * Plugin Name: YouTube Live Manager (by LucaFox)
 * Description: Gestione backend delle dirette YouTube: credenziali, default, chiavi streaming, dirette ricorrenti, stato live e transizioni test/live/stop.
 * Version: 0.2.8
 * Author: LucaFox
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) exit;

define('LUCAFX_YLM_VERSION', '0.2.8');
define('LUCAFX_YLM_FILE', __FILE__);
define('LUCAFX_YLM_PATH', plugin_dir_path(__FILE__));
define('LUCAFX_YLM_URL', plugin_dir_url(__FILE__));

define('LUCAFX_YLM_OPT_SETTINGS', 'lucafx_ylm_settings');
define('LUCAFX_YLM_OPT_TOKEN', 'lucafx_ylm_oauth_token');

require_once LUCAFX_YLM_PATH . 'includes/class-ylm-activator.php';
require_once LUCAFX_YLM_PATH . 'includes/class-ylm-logger.php';
require_once LUCAFX_YLM_PATH . 'includes/class-ylm-youtube-client.php';
require_once LUCAFX_YLM_PATH . 'includes/class-ylm-scheduler.php';
require_once LUCAFX_YLM_PATH . 'includes/class-ylm-admin.php';

register_activation_hook(__FILE__, ['LUCAFX_YLM_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['LUCAFX_YLM_Scheduler', 'deactivate']);

add_action('plugins_loaded', function () {
    if (get_option('lucafx_ylm_version') !== LUCAFX_YLM_VERSION) {
        LUCAFX_YLM_Activator::activate();
        update_option('lucafx_ylm_version', LUCAFX_YLM_VERSION, false);
    }
    LUCAFX_YLM_Scheduler::init();
    if (is_admin()) {
        LUCAFX_YLM_Admin::init();
    }
});
