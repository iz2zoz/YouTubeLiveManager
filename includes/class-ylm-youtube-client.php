<?php
if (!defined('ABSPATH')) exit;

class LUCAFX_YLM_YouTube_Client {
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API_BASE = 'https://www.googleapis.com/youtube/v3/';
    private const UPLOAD_BASE = 'https://www.googleapis.com/upload/youtube/v3/';
    private const SCOPE = 'https://www.googleapis.com/auth/youtube';

    public static function settings(): array {
        return wp_parse_args(get_option(LUCAFX_YLM_OPT_SETTINGS, []), [
            'client_id' => '', 'client_secret' => '', 'timezone' => 'Europe/Rome',
            'privacy_status' => 'unlisted', 'category_id' => '22', 'made_for_kids' => '0',
            'enable_dvr' => '1', 'enable_embed' => '1', 'enable_chat' => '1',
            'enable_auto_start' => '0', 'enable_auto_stop' => '0', 'set_unlisted_after' => '0',
            'playlist_id' => '', 'thumbnail_attachment_id' => '0', 'thumbnail_url' => '',
            'title_template' => 'Diretta - {giorno_settimana} {data} ore {ora}', 'description_template' => '',
        ]);
    }

    public static function update_settings(array $new): void {
        update_option(LUCAFX_YLM_OPT_SETTINGS, array_merge(self::settings(), $new), false);
    }

    public static function redirect_uri(): string { return admin_url('admin-post.php?action=lucafx_ylm_oauth_callback'); }
    public static function token(): array { return get_option(LUCAFX_YLM_OPT_TOKEN, []); }
    public static function is_connected(): bool { $t=self::token(); return !empty($t['access_token']) || !empty($t['refresh_token']); }

    public static function auth_url(): string {
        $s = self::settings();
        return add_query_arg([
            'client_id'=>$s['client_id'], 'redirect_uri'=>self::redirect_uri(), 'response_type'=>'code',
            'scope'=>self::SCOPE, 'access_type'=>'offline', 'prompt'=>'consent',
            'state'=>wp_create_nonce('lucafx_ylm_oauth'),
        ], self::AUTH_URL);
    }

    public static function handle_oauth_callback(): void {
        if (!current_user_can('manage_options')) wp_die('Permessi insufficienti.');
        if (empty($_GET['state']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['state'])), 'lucafx_ylm_oauth')) wp_die('Nonce OAuth non valido.');
        if (empty($_GET['code'])) wp_die('Codice OAuth mancante.');
        $s = self::settings();
        $body = self::decode_response(wp_remote_post(self::TOKEN_URL, ['timeout'=>20,'body'=>[
            'code'=>sanitize_text_field(wp_unslash($_GET['code'])), 'client_id'=>$s['client_id'],
            'client_secret'=>$s['client_secret'], 'redirect_uri'=>self::redirect_uri(), 'grant_type'=>'authorization_code',
        ]]));
        if (empty($body['access_token'])) { LUCAFX_YLM_Logger::log('error','oauth','Token OAuth non ricevuto',$body); wp_die('Errore OAuth: token non ricevuto.'); }
        $body['created_at']=time(); update_option(LUCAFX_YLM_OPT_TOKEN, $body, false);
        LUCAFX_YLM_Logger::log('info','oauth','Account YouTube collegato.');
        wp_safe_redirect(admin_url('admin.php?page=lucafx-ylm-settings&connected=1')); exit;
    }

    public static function disconnect(): void { delete_option(LUCAFX_YLM_OPT_TOKEN); LUCAFX_YLM_Logger::log('info','oauth','Account YouTube scollegato.'); }

    private static function access_token(): string {
        $token=self::token(); if(empty($token)) throw new Exception('Account YouTube non collegato.');
        $expires=(int)($token['expires_in']??3600); $created=(int)($token['created_at']??0);
        if(!empty($token['access_token']) && time()<($created+$expires-120)) return $token['access_token'];
        if(empty($token['refresh_token'])) throw new Exception('Refresh token mancante. Ricollega l’account YouTube.');
        return self::refresh_token($token['refresh_token']);
    }

    private static function refresh_token(string $refresh): string {
        $s=self::settings();
        $body=self::decode_response(wp_remote_post(self::TOKEN_URL,['timeout'=>20,'body'=>[
            'client_id'=>$s['client_id'],'client_secret'=>$s['client_secret'],'refresh_token'=>$refresh,'grant_type'=>'refresh_token'
        ]]));
        if(empty($body['access_token'])) throw new Exception('Impossibile aggiornare il token OAuth.');
        $old=self::token(); $body['refresh_token']=$old['refresh_token']??$refresh; $body['created_at']=time();
        update_option(LUCAFX_YLM_OPT_TOKEN,$body,false); return $body['access_token'];
    }

    public static function api(string $method, string $endpoint, array $query=[], ?array $payload=null): array {
        $url=add_query_arg($query, self::API_BASE.ltrim($endpoint,'/'));
        $args=['method'=>strtoupper($method),'timeout'=>30,'headers'=>['Authorization'=>'Bearer '.self::access_token(),'Accept'=>'application/json']];
        if($payload!==null){ $args['headers']['Content-Type']='application/json'; $args['body']=wp_json_encode($payload); }
        $response=wp_remote_request($url,$args); $body=self::decode_response($response); $code=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);
        if($code<200||$code>=300){ LUCAFX_YLM_Logger::log('error','youtube_api','Errore API YouTube',['endpoint'=>$endpoint,'code'=>$code,'body'=>$body]); throw new Exception($body['error']['message']??'Errore API YouTube.'); }
        return $body;
    }

    private static function decode_response($response): array { if(is_wp_error($response)) return ['error'=>['message'=>$response->get_error_message()]]; $d=json_decode(wp_remote_retrieve_body($response),true); return is_array($d)?$d:[]; }

    public static function get_channel(): array { return self::api('GET','channels',['part'=>'snippet','mine'=>'true']); }
    public static function list_playlists(): array { return self::api('GET','playlists',['part'=>'snippet,contentDetails','mine'=>'true','maxResults'=>50]); }
    public static function list_streams(): array { return self::api('GET','liveStreams',['part'=>'snippet,cdn,status','mine'=>'true','maxResults'=>50]); }
    public static function list_broadcasts(string $status): array { return self::api('GET','liveBroadcasts',['part'=>'snippet,status,contentDetails','broadcastStatus'=>$status,'maxResults'=>50]); }

    public static function create_stream(string $name): array {
        return self::api('POST','liveStreams',['part'=>'snippet,cdn'],['snippet'=>['title'=>$name],'cdn'=>['ingestionType'=>'rtmp','resolution'=>'variable','frameRate'=>'variable']]);
    }
    public static function list_stream(string $youtube_stream_id): array { return self::api('GET','liveStreams',['part'=>'snippet,cdn,status','id'=>$youtube_stream_id]); }

    public static function create_broadcast(array $args): array {
        $s=self::settings();
        return self::api('POST','liveBroadcasts',['part'=>'snippet,status,contentDetails'],[
            'snippet'=>[
                'title'=>$args['title'], 'description'=>$args['description']??'',
                'scheduledStartTime'=>self::rfc3339($args['scheduled_start_time'],$s['timezone']),
                'categoryId'=>$args['category_id']??$s['category_id'],
            ],
            'status'=>[
                'privacyStatus'=>$args['privacy_status']??$s['privacy_status'],
                'selfDeclaredMadeForKids'=>(($args['made_for_kids']??$s['made_for_kids'])==='1'),
            ],
            'contentDetails'=>[
                'enableDvr'=>(($args['enable_dvr']??$s['enable_dvr'])==='1'),
                'enableEmbed'=>(($args['enable_embed']??$s['enable_embed'])==='1'),
                'enableAutoStart'=>(($args['enable_auto_start']??$s['enable_auto_start'])==='1'),
                'enableAutoStop'=>(($args['enable_auto_stop']??$s['enable_auto_stop'])==='1'),
                'monitorStream'=>['enableMonitorStream'=>true,'broadcastStreamDelayMs'=>0],
            ],
        ]);
    }

    public static function update_broadcast(array $current, array $args): array {
        $snippet=$current['snippet']??[]; $status=$current['status']??[]; $details=$current['contentDetails']??[];
        $snippet['title']=$args['title']??($snippet['title']??'Diretta');
        $snippet['description']=$args['description']??($snippet['description']??'');
        if(!empty($args['scheduled_start_time'])) $snippet['scheduledStartTime']=self::rfc3339($args['scheduled_start_time'], self::settings()['timezone']);
        if(!empty($args['category_id'])) $snippet['categoryId']=$args['category_id'];
        if(isset($args['privacy_status'])) $status['privacyStatus']=$args['privacy_status'];
        if(isset($args['made_for_kids'])) $status['selfDeclaredMadeForKids']=($args['made_for_kids']==='1');
        foreach(['enable_dvr'=>'enableDvr','enable_auto_start'=>'enableAutoStart','enable_auto_stop'=>'enableAutoStop','enable_embed'=>'enableEmbed'] as $k=>$yt){ if(isset($args[$k])) $details[$yt]=($args[$k]==='1'); }
        if(empty($details['monitorStream'])) $details['monitorStream']=['enableMonitorStream'=>true,'broadcastStreamDelayMs'=>0];
        return self::api('PUT','liveBroadcasts',['part'=>'snippet,status,contentDetails'],['id'=>$current['id'],'snippet'=>$snippet,'status'=>$status,'contentDetails'=>$details]);
    }

    public static function bind_broadcast(string $broadcast_id, string $stream_id): array { return self::api('POST','liveBroadcasts/bind',['part'=>'id,contentDetails','id'=>$broadcast_id,'streamId'=>$stream_id]); }
    public static function get_broadcast(string $broadcast_id): array { return self::api('GET','liveBroadcasts',['part'=>'snippet,status,contentDetails','id'=>$broadcast_id]); }
    public static function delete_broadcast(string $broadcast_id): array { return self::api('DELETE','liveBroadcasts',['id'=>$broadcast_id]); }
    public static function transition(string $broadcast_id, string $status): array { return self::api('POST','liveBroadcasts/transition',['part'=>'status','id'=>$broadcast_id,'broadcastStatus'=>$status]); }

    public static function set_video_privacy(string $video_id, string $privacy): array {
        return self::api('PUT','videos',['part'=>'id,status'],['id'=>$video_id,'status'=>['privacyStatus'=>$privacy]]);
    }

    public static function add_to_playlist(string $video_id, string $playlist_id): array {
        if(!$playlist_id) return [];
        return self::api('POST','playlistItems',['part'=>'snippet'],['snippet'=>['playlistId'=>$playlist_id,'resourceId'=>['kind'=>'youtube#video','videoId'=>$video_id]]]);
    }

    public static function set_thumbnail(string $video_id, int $attachment_id): array {
        if(!$attachment_id) return [];
        $file=get_attached_file($attachment_id); if(!$file || !file_exists($file)) throw new Exception('File miniatura non trovato nella libreria media.');
        $mime=get_post_mime_type($attachment_id) ?: 'image/jpeg'; $boundary='ylm_'.wp_generate_password(18,false,false);
        $body="--$boundary\r\n".'Content-Disposition: form-data; name="media"; filename="'.basename($file).'"' . "\r\n" . 'Content-Type: '.$mime."\r\n\r\n" . file_get_contents($file) . "\r\n--$boundary--\r\n";
        $url=add_query_arg(['videoId'=>$video_id], self::UPLOAD_BASE.'thumbnails/set');
        $response=wp_remote_post($url,['timeout'=>60,'headers'=>['Authorization'=>'Bearer '.self::access_token(),'Content-Type'=>'multipart/form-data; boundary='.$boundary,'Content-Length'=>strlen($body)],'body'=>$body]);
        $decoded=self::decode_response($response); $code=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);
        if($code<200||$code>=300){ LUCAFX_YLM_Logger::log('error','youtube_api','Errore upload miniatura',['code'=>$code,'body'=>$decoded]); throw new Exception($decoded['error']['message']??'Errore upload miniatura.'); }
        return $decoded;
    }

    public static function rfc3339(string $mysql_or_iso, string $tz): string { $dt=new DateTime($mysql_or_iso,new DateTimeZone($tz?:'Europe/Rome')); return $dt->format(DateTimeInterface::RFC3339); }
}
