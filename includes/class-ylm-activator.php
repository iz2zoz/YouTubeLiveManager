<?php
if (!defined('ABSPATH')) exit;

class LUCAFX_YLM_Activator {
    public static function activate(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $prefix = $wpdb->prefix . 'lucafx_ylm_';

        $sql = [];
        $sql[] = "CREATE TABLE {$prefix}stream_keys (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            youtube_stream_id VARCHAR(190) DEFAULT NULL,
            stream_title VARCHAR(255) DEFAULT NULL,
            ingestion_address TEXT DEFAULT NULL,
            stream_name TEXT DEFAULT NULL,
            status VARCHAR(64) DEFAULT NULL,
            health_status VARCHAR(64) DEFAULT NULL,
            last_health_json LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY youtube_stream_id (youtube_stream_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$prefix}recurring_rules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            recurrence_type VARCHAR(32) NOT NULL DEFAULT 'weekly',
            recurrence_config LONGTEXT DEFAULT NULL,
            event_time VARCHAR(8) NOT NULL DEFAULT '08:00',
            create_days_before INT NOT NULL DEFAULT 7,
            create_time VARCHAR(8) NOT NULL DEFAULT '09:00',
            title_template TEXT DEFAULT NULL,
            description_template LONGTEXT DEFAULT NULL,
            privacy_status VARCHAR(32) NOT NULL DEFAULT 'unlisted',
            stream_key_id BIGINT UNSIGNED DEFAULT NULL,
            auto_test TINYINT(1) NOT NULL DEFAULT 0,
            auto_go_live TINYINT(1) NOT NULL DEFAULT 0,
            auto_stop TINYINT(1) NOT NULL DEFAULT 0,
            enable_auto_start TINYINT(1) NOT NULL DEFAULT 0,
            enable_auto_stop TINYINT(1) NOT NULL DEFAULT 0,
            enable_dvr TINYINT(1) NOT NULL DEFAULT 1,
            set_unlisted_after TINYINT(1) NOT NULL DEFAULT 0,
            playlist_id VARCHAR(190) DEFAULT NULL,
            thumbnail_attachment_id BIGINT UNSIGNED DEFAULT NULL,
            thumbnail_url TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY enabled (enabled),
            KEY stream_key_id (stream_key_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$prefix}broadcasts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            rule_id BIGINT UNSIGNED DEFAULT NULL,
            youtube_broadcast_id VARCHAR(190) NOT NULL,
            youtube_stream_id VARCHAR(190) DEFAULT NULL,
            stream_key_id BIGINT UNSIGNED DEFAULT NULL,
            title TEXT DEFAULT NULL,
            description LONGTEXT DEFAULT NULL,
            scheduled_start_time DATETIME NOT NULL,
            scheduled_end_time DATETIME DEFAULT NULL,
            privacy_status VARCHAR(32) DEFAULT NULL,
            lifecycle_status VARCHAR(64) DEFAULT NULL,
            stream_status VARCHAR(64) DEFAULT NULL,
            health_status VARCHAR(64) DEFAULT NULL,
            watch_url TEXT DEFAULT NULL,
            embed_url TEXT DEFAULT NULL,
            last_api_json LONGTEXT DEFAULT NULL,
            enable_auto_start TINYINT(1) NOT NULL DEFAULT 0,
            enable_auto_stop TINYINT(1) NOT NULL DEFAULT 0,
            enable_dvr TINYINT(1) NOT NULL DEFAULT 1,
            set_unlisted_after TINYINT(1) NOT NULL DEFAULT 0,
            playlist_id VARCHAR(190) DEFAULT NULL,
            thumbnail_attachment_id BIGINT UNSIGNED DEFAULT NULL,
            thumbnail_url TEXT DEFAULT NULL,
            created_by_rule TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY youtube_broadcast_id (youtube_broadcast_id),
            KEY scheduled_start_time (scheduled_start_time),
            KEY rule_slot (rule_id, scheduled_start_time)
        ) $charset;";

        $sql[] = "CREATE TABLE {$prefix}logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            level VARCHAR(16) NOT NULL DEFAULT 'info',
            context VARCHAR(100) DEFAULT NULL,
            message TEXT NOT NULL,
            data_json LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY level (level),
            KEY created_at (created_at)
        ) $charset;";

        foreach ($sql as $statement) dbDelta($statement);

        $defaults = [
            'timezone' => 'Europe/Rome',
            'privacy_status' => 'unlisted',
            'category_id' => '22',
            'made_for_kids' => '0',
            'enable_dvr' => '1',
            'enable_auto_start' => '0',
            'enable_auto_stop' => '0',
            'set_unlisted_after' => '0',
            'playlist_id' => '',
            'thumbnail_attachment_id' => '0',
            'thumbnail_url' => '',
            'enable_embed' => '1',
            'enable_chat' => '1',
            'title_template' => 'Diretta - {giorno_settimana} {data} ore {ora}',
            'description_template' => '',
            'client_id' => '',
            'client_secret' => '',
        ];
        if (!get_option(LUCAFX_YLM_OPT_SETTINGS)) add_option(LUCAFX_YLM_OPT_SETTINGS, $defaults, '', false);
        LUCAFX_YLM_Scheduler::activate();
    }
}
