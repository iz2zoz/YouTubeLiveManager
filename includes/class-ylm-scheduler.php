<?php
if (!defined('ABSPATH')) exit;

class LUCAFX_YLM_Scheduler {
    public static function init(): void {
        add_filter('cron_schedules', [__CLASS__, 'cron_schedules']);
        add_action('lucafx_ylm_cron_tick', [__CLASS__, 'run']);
    }
    public static function cron_schedules(array $schedules): array {
        $schedules['lucafx_ylm_5min'] = ['interval' => 300, 'display' => 'Ogni 5 minuti - YouTube Live Manager'];
        return $schedules;
    }
    public static function activate(): void {
        if (!wp_next_scheduled('lucafx_ylm_cron_tick')) wp_schedule_event(time()+60, 'lucafx_ylm_5min', 'lucafx_ylm_cron_tick');
    }
    public static function deactivate(): void {
        wp_clear_scheduled_hook('lucafx_ylm_cron_tick');
    }
    public static function run(): void {
        try { self::create_due_broadcasts(); } catch (Throwable $e) { LUCAFX_YLM_Logger::log('error','scheduler',$e->getMessage()); }
    }
    public static function create_due_broadcasts(): void {
        global $wpdb;
        $rules_table = $wpdb->prefix.'lucafx_ylm_recurring_rules';
        $rules = $wpdb->get_results("SELECT * FROM $rules_table WHERE enabled=1", ARRAY_A) ?: [];
        foreach ($rules as $rule) self::maybe_create_for_rule($rule);
    }
    public static function maybe_create_for_rule(array $rule, bool $force_next = false): ?int {
        global $wpdb;
        $settings = LUCAFX_YLM_YouTube_Client::settings();
        $tz = new DateTimeZone($settings['timezone'] ?: 'Europe/Rome');
        $now = new DateTime('now', $tz);
        $event = self::next_event_datetime($rule, $now, $force_next);
        if (!$event) return null;
        $create = clone $event;
        $create->modify('-'.(int)$rule['create_days_before'].' days');
        [$hh,$mm] = array_pad(explode(':', $rule['create_time']), 2, 0);
        $create->setTime((int)$hh, (int)$mm, 0);
        if (!$force_next && $now < $create) return null;

        $broadcasts = $wpdb->prefix.'lucafx_ylm_broadcasts';
        $slot = $event->format('Y-m-d H:i:s');
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $broadcasts WHERE rule_id=%d AND scheduled_start_time=%s", (int)$rule['id'], $slot));
        if ($exists) return (int)$exists;

        $stream = self::get_stream((int)$rule['stream_key_id']);
        if (!$stream || empty($stream['youtube_stream_id'])) throw new Exception('Chiave streaming non valida per la regola: '.$rule['name']);
        $title = self::render_template($rule['title_template'] ?: $settings['title_template'], $event, $rule);
        $desc = self::render_template($rule['description_template'] ?: $settings['description_template'], $event, $rule);
        $broadcast = LUCAFX_YLM_YouTube_Client::create_broadcast([
            'title'=>$title,
            'description'=>$desc,
            'scheduled_start_time'=>$slot,
            'privacy_status'=>$rule['privacy_status'] ?: $settings['privacy_status'],
            'enable_auto_start'=>isset($rule['enable_auto_start']) ? (string)$rule['enable_auto_start'] : $settings['enable_auto_start'],
            'enable_auto_stop'=>isset($rule['enable_auto_stop']) ? (string)$rule['enable_auto_stop'] : $settings['enable_auto_stop'],
            'enable_dvr'=>isset($rule['enable_dvr']) ? (string)$rule['enable_dvr'] : $settings['enable_dvr'],
        ]);
        $bid = $broadcast['id'] ?? '';
        if (!$bid) throw new Exception('YouTube non ha restituito un broadcast ID.');
        $playlist_id = $rule['playlist_id'] ?: ($settings['playlist_id'] ?? '');
        $thumb_id = (int)($rule['thumbnail_attachment_id'] ?: ($settings['thumbnail_attachment_id'] ?? 0));
        LUCAFX_YLM_YouTube_Client::bind_broadcast($bid, $stream['youtube_stream_id']);
        if ($playlist_id) { try { LUCAFX_YLM_YouTube_Client::add_to_playlist($bid, $playlist_id); } catch (Throwable $e) { LUCAFX_YLM_Logger::log('warning','playlist','Aggiunta playlist fallita',['broadcast'=>$bid,'error'=>$e->getMessage()]); } }
        if ($thumb_id) { try { LUCAFX_YLM_YouTube_Client::set_thumbnail($bid, $thumb_id); } catch (Throwable $e) { LUCAFX_YLM_Logger::log('warning','thumbnail','Upload miniatura fallito',['broadcast'=>$bid,'error'=>$e->getMessage()]); } }
        $watch = 'https://www.youtube.com/watch?v='.$bid;
        $embed = 'https://www.youtube.com/embed/'.$bid;
        $wpdb->insert($broadcasts, [
            'rule_id'=>(int)$rule['id'], 'youtube_broadcast_id'=>$bid, 'youtube_stream_id'=>$stream['youtube_stream_id'],
            'stream_key_id'=>(int)$rule['stream_key_id'], 'title'=>$title, 'description'=>$desc,
            'scheduled_start_time'=>$slot, 'privacy_status'=>$rule['privacy_status'] ?: $settings['privacy_status'],
            'enable_auto_start'=>(int)($rule['enable_auto_start'] ?? 0), 'enable_auto_stop'=>(int)($rule['enable_auto_stop'] ?? 0),
            'enable_dvr'=>(int)($rule['enable_dvr'] ?? 1), 'set_unlisted_after'=>(int)($rule['set_unlisted_after'] ?? 0),
            'playlist_id'=>$playlist_id, 'thumbnail_attachment_id'=>$thumb_id, 'thumbnail_url'=>$thumb_id ? wp_get_attachment_image_url($thumb_id,'medium') : '',
            'lifecycle_status'=>$broadcast['status']['lifeCycleStatus'] ?? null,
            'watch_url'=>$watch, 'embed_url'=>$embed, 'created_by_rule'=>1,
            'last_api_json'=>wp_json_encode($broadcast), 'created_at'=>current_time('mysql'), 'updated_at'=>current_time('mysql')
        ]);
        $id = (int)$wpdb->insert_id;
        LUCAFX_YLM_Logger::log('info','scheduler','Diretta ricorrente creata', ['rule'=>$rule['name'],'broadcast'=>$bid,'slot'=>$slot]);
        return $id;
    }
    private static function get_stream(int $id): ?array {
        global $wpdb; $t=$wpdb->prefix.'lucafx_ylm_stream_keys';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id), ARRAY_A) ?: null;
    }
    public static function next_event_datetime(array $rule, DateTime $from, bool $force_next=false): ?DateTime {
        $config = json_decode($rule['recurrence_config'] ?: '{}', true) ?: [];
        [$hh,$mm] = array_pad(explode(':', $rule['event_time'] ?: '08:00'), 2, 0);
        $type = $rule['recurrence_type'];
        for ($i=0; $i<370; $i++) {
            $d = clone $from; $d->setTime((int)$hh,(int)$mm,0); $d->modify("+$i days");
            if (!$force_next && $d < $from) continue;
            if ($type === 'daily') return $d;
            if ($type === 'weekly') {
                $days = $config['weekdays'] ?? ['mon'];
                $map = ['mon'=>1,'tue'=>2,'wed'=>3,'thu'=>4,'fri'=>5,'sat'=>6,'sun'=>7];
                if (in_array((int)$d->format('N'), array_map(fn($x)=>$map[$x]??0, $days), true)) return $d;
            }
            if ($type === 'monthly') {
                $dom = max(1, min(31, (int)($config['day_of_month'] ?? 1)));
                if ((int)$d->format('j') === $dom) return $d;
            }
        }
        return null;
    }
    public static function render_template(string $template, DateTime $event, array $rule=[]): string {
        $giorni = ['Monday'=>'lunedì','Tuesday'=>'martedì','Wednesday'=>'mercoledì','Thursday'=>'giovedì','Friday'=>'venerdì','Saturday'=>'sabato','Sunday'=>'domenica'];
        return strtr($template, [
            '{data}' => $event->format('d/m/Y'),
            '{ora}' => $event->format('H:i'),
            '{giorno_settimana}' => $giorni[$event->format('l')] ?? $event->format('l'),
            '{mese}' => $event->format('m'),
            '{anno}' => $event->format('Y'),
            '{nome_regola}' => $rule['name'] ?? '',
        ]);
    }
}
