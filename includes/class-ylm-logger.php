<?php
if (!defined('ABSPATH')) exit;

class LUCAFX_YLM_Logger {
    public static function log(string $level, string $context, string $message, $data = null): void {
        global $wpdb;
        $table = $wpdb->prefix . 'lucafx_ylm_logs';
        $wpdb->insert($table, [
            'level' => sanitize_key($level),
            'context' => sanitize_text_field($context),
            'message' => wp_strip_all_tags($message),
            'data_json' => $data === null ? null : wp_json_encode($data),
            'created_at' => current_time('mysql'),
        ]);
    }
}
