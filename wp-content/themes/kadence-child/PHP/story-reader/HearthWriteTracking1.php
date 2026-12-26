<?php
if (!defined('ABSPATH')) exit;
if (!defined('HW_CHAPTER_TRACKING_VERSION')) define('HW_CHAPTER_TRACKING_VERSION', '1.3.0');
if (!defined('HW_TRACKING_SESSION_TIMEOUT')) define('HW_TRACKING_SESSION_TIMEOUT', 1800);
if (!defined('HW_TRACKING_BOUNCE_DELAY')) define('HW_TRACKING_BOUNCE_DELAY', 60);
if (!defined('HW_TRACKING_DEBUG_INTERACTION_EVENTS')) define('HW_TRACKING_DEBUG_INTERACTION_EVENTS', false);
if (!defined('HW_TRACKING_DEBUG_REQUEST_LOGS')) define('HW_TRACKING_DEBUG_REQUEST_LOGS', false);

if (!function_exists('hw_score_to_stored')) {
  $hw_helpers_path = function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteHelpers.php')
    : dirname(__DIR__) . '/core/HearthWriteHelpers.php';
  if (is_readable($hw_helpers_path)) {
    require_once $hw_helpers_path;
  }
}

if(!function_exists('hw_tracking_table')){ function hw_tracking_table($suffix){ global $wpdb; return $wpdb->prefix.$suffix; } }

if (!function_exists('hw_tracking_table_exists')) {
  function hw_tracking_table_exists($suffix) {
    global $wpdb;
    static $cache = [];
    $table = hw_tracking_table($suffix);
    if (isset($cache[$table])) {
      return $cache[$table];
    }
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    $cache[$table] = is_string($found) && $found === $table;
    return $cache[$table];
  }
}
if(!function_exists('hw_tracking_install_tables')){
function hw_tracking_install_tables(){
  global $wpdb;
  $v=get_option('hw_tracking_storage_version');
  if($v===HW_CHAPTER_TRACKING_VERSION) return;
  require_once ABSPATH.'wp-admin/includes/upgrade.php';
  $c=$wpdb->get_charset_collate();
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_tracking_marks')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    reader_key VARCHAR(191) NOT NULL,
    mark_type VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_mark (mark_type,story_id,chapter_id,reader_key),
    KEY idx_story_mark (story_id,mark_type,created_at),
    KEY idx_chapter_mark (chapter_id,mark_type,created_at),
    KEY idx_story_reader (story_id,reader_key),
    KEY idx_reader_key (reader_key)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_tracking_state')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    chapter_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) NOT NULL,
    opened_at DATETIME NULL,
    last_opened_at DATETIME NULL,
    active_seconds INT NOT NULL DEFAULT 0,
    milestone_reached TINYINT NOT NULL DEFAULT 0,
    completed TINYINT(1) NOT NULL DEFAULT 0,
    bounce_counted TINYINT(1) NOT NULL DEFAULT 0,
    last_read_at DATETIME NULL,
    last_completed_at DATETIME NULL,
    return_24h TINYINT(1) NOT NULL DEFAULT 0,
    return_3d TINYINT(1) NOT NULL DEFAULT 0,
    return_7d TINYINT(1) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_state (story_id,chapter_id,reader_key),
    KEY idx_story_reader (story_id,reader_key),
    KEY idx_chapter_reader (chapter_id,reader_key),
    KEY idx_story_updated (story_id,updated_at),
    KEY idx_reader_completed (reader_key,completed)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_tracking_sessions')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    started_at DATETIME NOT NULL,
    last_activity_at DATETIME NOT NULL,
    chapters_opened INT NOT NULL DEFAULT 0,
    seconds_spent INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_session (story_id,reader_key,session_id),
    KEY idx_story_activity (story_id,last_activity_at),
    KEY idx_reader_activity (reader_key,last_activity_at)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_tracking_events')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    reader_key VARCHAR(191) NOT NULL,
    event_type VARCHAR(64) NOT NULL,
    event_value INT NOT NULL DEFAULT 0,
    session_id VARCHAR(128) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_story_event_time (story_id,event_type,created_at),
    KEY idx_chapter_event_time (chapter_id,event_type,created_at),
    KEY idx_story_reader_time (story_id,reader_key,created_at),
    KEY idx_reader_key (reader_key),
    KEY idx_story_event_time_reader (story_id,event_type,created_at,reader_key)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_tracking_reader_origins')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) NOT NULL,
    source_category VARCHAR(64) NOT NULL DEFAULT 'unknown',
    referrer_host VARCHAR(191) DEFAULT NULL,
    utm_source VARCHAR(64) DEFAULT NULL,
    utm_medium VARCHAR(64) DEFAULT NULL,
    internal_source VARCHAR(64) DEFAULT NULL,
    landing_page VARCHAR(255) DEFAULT NULL,
    first_seen_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_story_reader (story_id, reader_key),
    KEY idx_story_source (story_id, source_category),
    KEY idx_story_first_seen (story_id, first_seen_at)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_reader_geo_signals')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) DEFAULT NULL,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    country_code CHAR(2) NOT NULL,
    country_name VARCHAR(128) NOT NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    signal_count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_story_geo_reader (story_id, reader_key, user_id, country_code),
    KEY idx_story (story_id),
    KEY idx_country (country_code),
    KEY idx_user (user_id),
    KEY idx_reader (reader_key),
    KEY idx_last_seen (last_seen_at)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_reader_device_signals')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) DEFAULT NULL,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    device_type VARCHAR(32) NOT NULL DEFAULT 'unknown',
    platform_family VARCHAR(64) DEFAULT NULL,
    browser_family VARCHAR(64) DEFAULT NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    signal_count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_story_device_reader (story_id, reader_key, user_id, device_type),
    KEY idx_story (story_id),
    KEY idx_device_type (device_type),
    KEY idx_user (user_id),
    KEY idx_reader (reader_key),
    KEY idx_last_seen (last_seen_at)
  ) $c;");
  dbDelta("CREATE TABLE ".hw_tracking_table('hw_reader_source_signals')." (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    reader_key VARCHAR(191) DEFAULT NULL,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    source_category VARCHAR(64) NOT NULL DEFAULT 'unknown',
    referrer_host VARCHAR(255) DEFAULT NULL,
    utm_source VARCHAR(128) DEFAULT NULL,
    utm_medium VARCHAR(128) DEFAULT NULL,
    internal_source VARCHAR(128) DEFAULT NULL,
    landing_page TEXT DEFAULT NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    signal_count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_story_source_reader (story_id, reader_key, user_id, source_category),
    KEY idx_story (story_id),
    KEY idx_source_category (source_category),
    KEY idx_user (user_id),
    KEY idx_reader (reader_key),
    KEY idx_first_seen (first_seen_at)
  ) $c;");
  update_option('hw_tracking_storage_version',HW_CHAPTER_TRACKING_VERSION,false);
}
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_tracking_client_ip')) {
  function hw_tracking_client_ip() {
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) $candidates[] = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_CF_CONNECTING_IP']));
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
      $xff = explode(',', sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_X_FORWARDED_FOR'])));
      foreach ($xff as $ip) $candidates[] = trim($ip);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) $candidates[] = sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']));
    foreach ($candidates as $ip) {
      $ip = trim((string) $ip);
      if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return '';
  }
}

if (!function_exists('hw_resolve_country_from_ip')) {
  /**
   * Pluggable country resolver. Return ['country_code'=>'US','country_name'=>'United States'] or null.
   */
  function hw_resolve_country_from_ip($ip) {
    $ip = trim((string) $ip);
    if ($ip === '') return null;
    $resolved = apply_filters('hw_resolve_country_from_ip', null, $ip);
    if (!is_array($resolved)) return null;
    $code = strtoupper(sanitize_text_field((string) ($resolved['country_code'] ?? '')));
    $name = sanitize_text_field((string) ($resolved['country_name'] ?? ''));
    if ($code === '' || strlen($code) !== 2 || $name === '') return null;
    return ['country_code' => $code, 'country_name' => $name];
  }
}

if (!function_exists('hw_tracking_detect_device_signal')) {
  function hw_tracking_detect_device_signal($ua = '') {
    $ua_raw = $ua !== '' ? (string) $ua : (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '');
    $ua = strtolower($ua_raw);
    $device = 'unknown';
    if ($ua !== '') {
      if (strpos($ua, 'tablet') !== false || strpos($ua, 'ipad') !== false) $device = 'tablet';
      elseif (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false) $device = 'mobile';
      else $device = 'desktop';
    }
    $platform = 'Unknown';
    if (strpos($ua, 'windows') !== false) $platform = 'Windows';
    elseif (strpos($ua, 'android') !== false) $platform = 'Android';
    elseif (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false || strpos($ua, 'ios') !== false) $platform = 'iOS';
    elseif (strpos($ua, 'mac os') !== false || strpos($ua, 'macintosh') !== false) $platform = 'macOS';
    elseif (strpos($ua, 'linux') !== false) $platform = 'Linux';

    $browser = 'Unknown';
    if (strpos($ua, 'edg/') !== false) $browser = 'Edge';
    elseif (strpos($ua, 'chrome/') !== false) $browser = 'Chrome';
    elseif (strpos($ua, 'firefox/') !== false) $browser = 'Firefox';
    elseif (strpos($ua, 'safari/') !== false && strpos($ua, 'chrome/') === false) $browser = 'Safari';
    elseif (strpos($ua, 'opr/') !== false || strpos($ua, 'opera') !== false) $browser = 'Opera';

    return [
      'device_type' => $device,
      'platform_family' => $platform,
      'browser_family' => $browser,
    ];
  }
}

if (!function_exists('hw_tracking_classify_source')) {
    function hw_tracking_classify_source(array $context = []) {
        $utm_source = sanitize_key((string) ($context['utm_source'] ?? ''));
        $utm_medium = sanitize_key((string) ($context['utm_medium'] ?? ''));
        $internal_source = sanitize_key((string) ($context['internal_source'] ?? ''));
        if ($internal_source !== '') {
            if (strpos($internal_source, 'recommend') !== false) return 'recommendations';
            if (strpos($internal_source, 'discover') !== false || strpos($internal_source, 'internal') !== false) return 'internal';
        }
        if ($utm_source !== '') {
            if (strpos($utm_medium, 'social') !== false || in_array($utm_source, ['twitter', 'x', 'facebook', 'instagram', 'reddit', 'tiktok'], true)) {
                return 'social';
            }
            if (strpos($utm_medium, 'cpc') !== false || strpos($utm_medium, 'paid') !== false) {
                return 'external';
            }
            return 'external';
        }

        $referrer = (string) ($context['referrer'] ?? '');
        if ($referrer === '') {
            return 'direct';
        }

        $host = wp_parse_url($referrer, PHP_URL_HOST);
        $host = is_string($host) ? strtolower($host) : '';
        $site_host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $site_host = is_string($site_host) ? strtolower($site_host) : '';

        if ($host !== '' && $site_host !== '' && ($host === $site_host || substr($host, -(strlen($site_host) + 1)) === '.' . $site_host)) {
            return 'internal';
        }

        $search_hosts = ['google.', 'bing.', 'duckduckgo.', 'yahoo.', 'ecosia.', 'yandex.'];
        foreach ($search_hosts as $needle) {
            if ($host !== '' && strpos($host, $needle) !== false) {
                return 'search';
            }
        }

        $social_hosts = ['twitter.', 'x.com', 'facebook.', 'instagram.', 'reddit.', 'tiktok.', 't.co'];
        foreach ($social_hosts as $needle) {
            if ($host !== '' && strpos($host, $needle) !== false) {
                return 'social';
            }
        }

        if ($host !== '') {
            return 'external';
        }

        return 'unknown';
    }
}

if (!function_exists('hw_tracking_capture_reader_origin')) {
    function hw_tracking_capture_reader_origin($story_id, $reader_key, array $context = []) {
        global $wpdb;
        $story_id = absint($story_id);
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($story_id <= 0 || $reader_key === '') {
            return;
        }

        $table = hw_tracking_table('hw_tracking_reader_origins');
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE story_id = %d AND reader_key = %s LIMIT 1",
            $table,
            $story_id,
            $reader_key
        ));
        if ($exists > 0) {
            return;
        }

        $category = hw_tracking_classify_source($context);
        $wpdb->insert(
            $table,
            [
                'story_id' => $story_id,
                'reader_key' => $reader_key,
                'source_category' => sanitize_key($category),
                'referrer_host' => isset($context['referrer_host']) ? sanitize_text_field((string) $context['referrer_host']) : null,
                'utm_source' => isset($context['utm_source']) ? sanitize_text_field((string) $context['utm_source']) : null,
                'utm_medium' => isset($context['utm_medium']) ? sanitize_text_field((string) $context['utm_medium']) : null,
                'internal_source' => isset($context['internal_source']) ? sanitize_text_field((string) $context['internal_source']) : null,
                'landing_page' => isset($context['landing_page']) ? esc_url_raw((string) $context['landing_page']) : null,
                'first_seen_at' => hw_tracking_t2m(hw_tracking_now()),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
    }
}

if (!function_exists('hw_tracking_capture_reader_signals')) {
  /**
   * Capture privacy-safe geo/device/source signals on chapter open.
   */
  function hw_tracking_capture_reader_signals($story_id, $reader_key, array $context = []) {
    global $wpdb;
    $story_id = absint($story_id);
    $reader_key = sanitize_text_field((string) $reader_key);
    if ($story_id <= 0 || $reader_key === '') return;
    $user_id = (int) get_current_user_id();
    $user_sql = $user_id > 0 ? $user_id : null;
    $now = hw_tracking_t2m(hw_tracking_now());

    // Source category signal
    $src_table = hw_tracking_table('hw_reader_source_signals');
    $source_category = hw_tracking_classify_source($context);
    $referrer_host = isset($context['referrer_host']) ? sanitize_text_field((string) $context['referrer_host']) : '';
    $utm_source = isset($context['utm_source']) ? sanitize_text_field((string) $context['utm_source']) : '';
    $utm_medium = isset($context['utm_medium']) ? sanitize_text_field((string) $context['utm_medium']) : '';
    $internal_source = isset($context['internal_source']) ? sanitize_text_field((string) $context['internal_source']) : '';
    $landing_page = isset($context['landing_page']) ? esc_url_raw((string) $context['landing_page']) : '';
    $existing_source = (int) $wpdb->get_var($wpdb->prepare(
      "SELECT id FROM %i WHERE story_id = %d AND reader_key = %s AND source_category = %s LIMIT 1",
      $src_table,
      $story_id,
      $reader_key,
      sanitize_key($source_category)
    ));
    if ($existing_source > 0) {
      $wpdb->query($wpdb->prepare(
        "UPDATE %i SET last_seen_at = %s, signal_count = signal_count + 1 WHERE id = %d",
        $src_table,
        $now,
        $existing_source
      ));
    } else {
      $wpdb->insert($src_table, [
        'story_id' => $story_id,
        'reader_key' => $reader_key,
        'user_id' => $user_sql,
        'source_category' => sanitize_key($source_category),
        'referrer_host' => $referrer_host !== '' ? $referrer_host : null,
        'utm_source' => $utm_source !== '' ? $utm_source : null,
        'utm_medium' => $utm_medium !== '' ? $utm_medium : null,
        'internal_source' => $internal_source !== '' ? $internal_source : null,
        'landing_page' => $landing_page !== '' ? $landing_page : null,
        'first_seen_at' => $now,
        'last_seen_at' => $now,
        'signal_count' => 1,
      ], ['%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d']);
    }

    // Device signal
    $ua_header = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '';
    $device = hw_tracking_detect_device_signal($ua_header);
    $device_table = hw_tracking_table('hw_reader_device_signals');
    $existing_device = (int) $wpdb->get_var($wpdb->prepare(
      "SELECT id FROM %i WHERE story_id = %d AND reader_key = %s AND device_type = %s LIMIT 1",
      $device_table,
      $story_id,
      $reader_key,
      sanitize_key((string) ($device['device_type'] ?? 'unknown'))
    ));
    if ($existing_device > 0) {
      $wpdb->query($wpdb->prepare(
        "UPDATE %i SET last_seen_at = %s, signal_count = signal_count + 1 WHERE id = %d",
        $device_table,
        $now,
        $existing_device
      ));
    } else {
      $wpdb->insert($device_table, [
        'story_id' => $story_id,
        'reader_key' => $reader_key,
        'user_id' => $user_sql,
        'device_type' => sanitize_key((string) ($device['device_type'] ?? 'unknown')),
        'platform_family' => sanitize_text_field((string) ($device['platform_family'] ?? 'Unknown')),
        'browser_family' => sanitize_text_field((string) ($device['browser_family'] ?? 'Unknown')),
        'first_seen_at' => $now,
        'last_seen_at' => $now,
        'signal_count' => 1,
      ], ['%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d']);
    }

    // Country signal (if resolver available)
    $ip = hw_tracking_client_ip();
    $country = hw_resolve_country_from_ip($ip);
    if (is_array($country)) {
      $geo_table = hw_tracking_table('hw_reader_geo_signals');
      $code = strtoupper(sanitize_text_field((string) ($country['country_code'] ?? '')));
      $name = sanitize_text_field((string) ($country['country_name'] ?? ''));
      if (strlen($code) === 2 && $name !== '') {
        $existing_geo = (int) $wpdb->get_var($wpdb->prepare(
          "SELECT id FROM %i WHERE story_id = %d AND reader_key = %s AND country_code = %s LIMIT 1",
          $geo_table,
          $story_id,
          $reader_key,
          $code
        ));
        if ($existing_geo > 0) {
          $wpdb->query($wpdb->prepare(
            "UPDATE %i SET last_seen_at = %s, signal_count = signal_count + 1 WHERE id = %d",
            $geo_table,
            $now,
            $existing_geo
          ));
        } else {
          $wpdb->insert($geo_table, [
            'story_id' => $story_id,
            'reader_key' => $reader_key,
            'user_id' => $user_sql,
            'country_code' => $code,
            'country_name' => $name,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'signal_count' => 1,
          ], ['%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d']);
        }
      }
    }
  }
}

function hw_chapter_get_story_id($chapter_id){ if(!$chapter_id||get_post_type($chapter_id)!=='chapter') return 0; $story=get_post_meta($chapter_id,'story',true); if(is_array($story)) $story=reset($story); return absint($story); }
function hw_get_reader_progress_interaction($story_id){ if(!function_exists('hw_get_or_create_interaction')) return 0; return hw_get_or_create_interaction($story_id,'chapter_progress'); }
function hw_get_last_read_chapter_id($story_id){
    if(!function_exists('hw_find_interaction')) return 0;
    $rk=function_exists('hw_current_user_or_guest_key')?hw_current_user_or_guest_key():'';
    $id=hw_find_interaction($story_id,'chapter_progress',$rk);
    if($id){
        $last=absint(get_post_meta($id,'last_read_chapter_id',true));
        if($last>0) return $last;
    }
    if(function_exists('hw_get_reader_opened_chapter_ids')&&function_exists('hw_tracking_chapter_order')){
        $opened=hw_get_reader_opened_chapter_ids($story_id,$rk);
        if(!empty($opened)){
            usort($opened,function($a,$b) use ($story_id){
                return hw_tracking_chapter_order($b,$story_id)<=>hw_tracking_chapter_order($a,$story_id);
            });
            return (int)$opened[0];
        }
    }
    return 0;
}
function hw_get_continue_reading_url($story_id){ $cid=hw_get_last_read_chapter_id($story_id); if($cid&&get_post_status($cid)==='publish') return get_permalink($cid); $q=new WP_Query(['post_type'=>'chapter','post_status'=>'publish','posts_per_page'=>1,'orderby'=>'date','order'=>'ASC','meta_query'=>[['key'=>'story','value'=>$story_id,'compare'=>'=']]]); if(!empty($q->posts)) return get_permalink($q->posts[0]); return get_permalink($story_id); }

if(!function_exists('hw_tracking_reader_key')){ function hw_tracking_reader_key(){ if(function_exists('hw_current_user_or_guest_key')) return sanitize_text_field((string)hw_current_user_or_guest_key()); if(is_user_logged_in()) return 'user_'.get_current_user_id(); if(empty($_COOKIE['hw_guest_key'])){ $k='guest_'.wp_generate_uuid4(); setcookie('hw_guest_key',$k,time()+YEAR_IN_SECONDS,COOKIEPATH,COOKIE_DOMAIN); $_COOKIE['hw_guest_key']=$k; } return sanitize_text_field(wp_unslash((string)$_COOKIE['hw_guest_key'])); } }

if(!function_exists('hw_tracking_arr')){ function hw_tracking_arr($v){ return is_array($v)?$v:[]; } }
if(!function_exists('hw_tracking_now')){ function hw_tracking_now(){ return (int)current_time('timestamp'); } }
if(!function_exists('hw_tracking_m2t')){ function hw_tracking_m2t($m){ if(!$m||!is_string($m)) return 0; $t=strtotime($m); return $t?(int)$t:0; } }
if(!function_exists('hw_tracking_t2m')){ function hw_tracking_t2m($t){ return gmdate('Y-m-d H:i:s',(int)$t+((int)get_option('gmt_offset')*HOUR_IN_SECONDS)); } }
if(!function_exists('hw_tracking_rate')){ function hw_tracking_rate($n,$d){ $d=(float)$d; if($d<=0) return 0.0; return round(((float)$n)/$d,4); } }
if(!function_exists('hw_tracking_inc')){ function hw_tracking_inc($id,$k,$inc=1){ $n=max(0,((int)get_post_meta($id,$k,true))+(int)$inc); update_post_meta($id,$k,$n); return $n; } }
if(!function_exists('hw_tracking_debug_request_logs_enabled')){
function hw_tracking_debug_request_logs_enabled(){
  $enabled=(defined('HW_TRACKING_DEBUG_REQUEST_LOGS')&&HW_TRACKING_DEBUG_REQUEST_LOGS)?true:false;
  return (bool)apply_filters('hw_tracking_debug_request_logs',$enabled);
}
}
if(!function_exists('hw_tracking_debug_log')){
function hw_tracking_debug_log($message){ if(hw_tracking_debug_request_logs_enabled()) hw_log('debug','tracking',(string)$message); }
}
if(!function_exists('hw_tracking_mark')){
function hw_tracking_mark($id,$map_key,$key,$ts=0){
  global $wpdb;
  $id=(int)$id; $key=sanitize_text_field((string)$key); if($id<=0||$key==='') return false;
  $story_id=0; $chapter_id=0;
  if(get_post_type($id)==='story') $story_id=$id; elseif(get_post_type($id)==='chapter') $chapter_id=$id;
  $now=hw_tracking_t2m((int)($ts?:hw_tracking_now()));
  $type=sanitize_key((string)$map_key);
  $marks_tbl=hw_tracking_table('hw_tracking_marks');
  $res=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (story_id,chapter_id,reader_key,mark_type,created_at) VALUES (%d,%d,%s,%s,%s)",$marks_tbl,$story_id,$chapter_id,$key,$type,$now));
  return $res===1;
}
}

if(!function_exists('hw_tracking_chapter_order')){ function hw_tracking_chapter_order($chapter_id,$story_id=0){ $chapter_id=absint($chapter_id); if(!$chapter_id) return 0; $story_id=absint($story_id?:hw_chapter_get_story_id($chapter_id)); if(!$story_id) return 0; static $cache=[]; if(!isset($cache[$story_id])){ $cache[$story_id]=[]; $q=new WP_Query(['post_type'=>'chapter','post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids','orderby'=>'date','order'=>'ASC','meta_query'=>[['key'=>'story','value'=>$story_id,'compare'=>'=']]]); foreach(($q->posts?:[]) as $i=>$id) $cache[$story_id][(int)$id]=$i+1; } return isset($cache[$story_id][$chapter_id])?(int)$cache[$story_id][$chapter_id]:0; } }

if(!function_exists('hw_tracking_record_recent_story_event')){
function hw_tracking_record_recent_story_event($story_id,$event_type,$ts=0){
  $story_id=(int)$story_id; if(!$story_id||get_post_type($story_id)!=='story') return;
  $event_type=sanitize_key((string)$event_type); if($event_type==='') return;
  $allowed=apply_filters('hw_tracking_discovery_event_types',['follow','review']); if(!in_array($event_type,$allowed,true)) return;
  if(function_exists('hw_discovery_ingest_current_allowed')&&!hw_discovery_ingest_current_allowed($story_id,'recent_story_event')) return;
  global $wpdb;
  $when=hw_tracking_t2m((int)($ts?:hw_tracking_now()));
  $reader=hw_tracking_reader_key();
  $events_tbl=hw_tracking_table('hw_tracking_events');
  $wpdb->query($wpdb->prepare("INSERT INTO %i (story_id,chapter_id,reader_key,event_type,event_value,session_id,created_at) VALUES (%d,%d,%s,%s,%d,%s,%s)",$events_tbl,$story_id,0,$reader,$event_type,0,'',$when));
  $count_24h=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id=%d AND event_type=%s AND created_at >= DATE_SUB(%s, INTERVAL 1 DAY)",$events_tbl,$story_id,$event_type,$when));
  $count_3d=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id=%d AND event_type=%s AND created_at >= DATE_SUB(%s, INTERVAL 3 DAY)",$events_tbl,$story_id,$event_type,$when));
  $count_7d=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id=%d AND event_type=%s AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)",$events_tbl,$story_id,$event_type,$when));
  update_post_meta($story_id,'hw_recent_'.$event_type.'_count_24h',$count_24h);
  update_post_meta($story_id,'hw_recent_'.$event_type.'_count_3d',$count_3d);
  update_post_meta($story_id,'hw_recent_'.$event_type.'_count_7d',$count_7d);
}
}

if(!function_exists('hw_tracking_handle_interaction_event')){
function hw_tracking_handle_interaction_event($story_id,$event_type,$change='added',$interaction_id=0){
  $story_id=(int)$story_id; if(!$story_id||get_post_type($story_id)!=='story') return;
  $event_type=sanitize_key((string)$event_type); if($event_type==='') return;
  $change=sanitize_key((string)$change); // reserved for future branching by add/remove
  // This is the fan-out the quarantine used to leak through. The interaction row
  // is already written by the caller; only the score-facing derivation is gated.
  if(function_exists('hw_discovery_ingest_current_allowed')&&!hw_discovery_ingest_current_allowed($story_id,'interaction_event')) return;
  hw_tracking_record_recent_story_event($story_id,$event_type,hw_tracking_now());
  hw_tracking_recalc_discovery($story_id);
  if(function_exists('hw_metrics_after_interaction_change')) hw_metrics_after_interaction_change($story_id);
}
}
add_action('hw_interaction_event','hw_tracking_handle_interaction_event',10,4);

if(!function_exists('hw_tracking_debug_events_enabled')){
function hw_tracking_debug_events_enabled(){
  $enabled=(defined('HW_TRACKING_DEBUG_INTERACTION_EVENTS')&&HW_TRACKING_DEBUG_INTERACTION_EVENTS)?true:false;
  return (bool)apply_filters('hw_tracking_debug_interaction_events',$enabled);
}
}

if(!function_exists('hw_tracking_log_interaction_event')){
function hw_tracking_log_interaction_event($story_id,$event_type,$change='added',$interaction_id=0){
  if(!hw_tracking_debug_events_enabled()) return;
  $story_id=(int)$story_id; $interaction_id=(int)$interaction_id;
  $event_type=sanitize_key((string)$event_type); $change=sanitize_key((string)$change);
  $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0;
  hw_tracking_debug_log(sprintf('[HW interaction event] story_id=%d type=%s change=%s interaction_id=%d user_id=%d',$story_id,$event_type,$change,$interaction_id,$user_id));
}
}
add_action('hw_interaction_event','hw_tracking_log_interaction_event',99,4);

if(!function_exists('hw_tracking_percentile')){
function hw_tracking_percentile($values,$percentile){
  $vals=array_values(array_filter(array_map('floatval',(array)$values),function($v){ return $v>=0; }));
  if(empty($vals)) return 0.0;
  sort($vals,SORT_NUMERIC);
  $count=count($vals);
  if($count===1) return (float)$vals[0];
  $p=max(0,min(1,(float)$percentile));
  $rank=$p*($count-1);
  $low=(int)floor($rank); $high=(int)ceil($rank);
  if($low===$high) return (float)$vals[$low];
  $weight=$rank-$low;
  return (float)$vals[$low]+(((float)$vals[$high]-(float)$vals[$low])*$weight);
}
}

if(!function_exists('hw_tracking_recompute_discovery_benchmarks')){
function hw_tracking_recompute_discovery_benchmarks(){
  $q=new WP_Query(['post_type'=>'story','post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids','no_found_rows'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false]);
  $unique=[]; $recent=[];
  foreach(($q->posts?:[]) as $story_id){
    $story_id=(int)$story_id; if($story_id<=0) continue;
    $u=max(0,(int)get_post_meta($story_id,'hw_story_unique_reader_count',true));
    $r=max(0,(int)get_post_meta($story_id,'hw_recent_unique_reader_count_7d',true));
    if($u>0) $unique[]=$u;
    if($r>0) $recent[]=$r;
  }
  $puniq=static function($p) use ($unique){ return hw_tracking_percentile($unique,$p); };
  $precent=static function($p) use ($recent){ return hw_tracking_percentile($recent,$p); };
  $slice=[
    'unique_readers_p50'=>$puniq(0.50),
    'unique_readers_p60'=>$puniq(0.60),
    'unique_readers_p75'=>$puniq(0.75),
    'unique_readers_p90'=>$puniq(0.90),
    'unique_readers_p95'=>$puniq(0.95),
    'unique_readers_p99'=>$puniq(0.99),
    'unique_readers_max'=>empty($unique)?0.0:(float)max($unique),
    'recent_readers_p50'=>$precent(0.50),
    'recent_readers_p60'=>$precent(0.60),
    'recent_readers_p75'=>$precent(0.75),
    'recent_readers_p90'=>$precent(0.90),
    'recent_readers_p95'=>$precent(0.95),
    'recent_readers_p99'=>$precent(0.99),
    'recent_readers_max'=>empty($recent)?0.0:(float)max($recent),
    'generated_at'=>hw_tracking_now(),
  ];
  $prev=get_transient('hw_discovery_benchmarks');
  $bench=is_array($prev)?array_merge($prev,$slice):$slice;
  set_transient('hw_discovery_benchmarks',$bench,30*MINUTE_IN_SECONDS);
  return $bench;
}
}

if(!function_exists('hw_tracking_get_discovery_benchmarks')){
function hw_tracking_get_discovery_benchmarks(){
  $bench=get_transient('hw_discovery_benchmarks');
  if(!is_array($bench)) $bench=[];
  $out=[
    'unique_readers_p50'=>(float)($bench['unique_readers_p50']??0),
    'unique_readers_p60'=>(float)($bench['unique_readers_p60']??0),
    'unique_readers_p75'=>(float)($bench['unique_readers_p75']??0),
    'unique_readers_p90'=>(float)($bench['unique_readers_p90']??0),
    'unique_readers_p95'=>(float)($bench['unique_readers_p95']??0),
    'unique_readers_p99'=>(float)($bench['unique_readers_p99']??0),
    'unique_readers_max'=>(float)($bench['unique_readers_max']??0),
    'recent_readers_p50'=>(float)($bench['recent_readers_p50']??0),
    'recent_readers_p60'=>(float)($bench['recent_readers_p60']??0),
    'recent_readers_p75'=>(float)($bench['recent_readers_p75']??0),
    'recent_readers_p90'=>(float)($bench['recent_readers_p90']??0),
    'recent_readers_p95'=>(float)($bench['recent_readers_p95']??0),
    'recent_readers_p99'=>(float)($bench['recent_readers_p99']??0),
    'recent_readers_max'=>(float)($bench['recent_readers_max']??0),
  ];
  return array_merge($bench,$out);
}
}

if(!function_exists('hw_tracking_schedule_discovery_benchmark_refresh')){
function hw_tracking_schedule_discovery_benchmark_refresh(){
  if(!wp_next_scheduled('hw_tracking_refresh_discovery_benchmarks')){
    wp_schedule_event(time()+60,'hourly','hw_tracking_refresh_discovery_benchmarks');
  }
}
}
add_action('init','hw_tracking_schedule_discovery_benchmark_refresh');
add_action('hw_tracking_refresh_discovery_benchmarks','hw_tracking_recompute_discovery_benchmarks');

if(!function_exists('hw_tracking_manual_refresh_discovery_benchmarks')){
function hw_tracking_manual_refresh_discovery_benchmarks(){
  if(!current_user_can('manage_options')) wp_die('Forbidden');
  check_admin_referer('hw_refresh_discovery_benchmarks');
  hw_tracking_recompute_discovery_benchmarks();
  $redirect=wp_get_referer();
  if(!$redirect) $redirect=admin_url();
  wp_safe_redirect($redirect);
  exit;
}
}
add_action('admin_post_hw_refresh_discovery_benchmarks','hw_tracking_manual_refresh_discovery_benchmarks');

if(!function_exists('hw_tracking_recalc_discovery')){
function hw_tracking_recalc_discovery($story_id){
  if(!$story_id||get_post_type($story_id)!=='story') return;
  // Re-derivation is only skipped when the reader driving this request is
  // quarantined for this story: their event contributed nothing, so there is
  // nothing new to derive. Cron, WP-CLI and admin rebuilds have no current user
  // and always proceed.
  if(function_exists('hw_discovery_ingest_current_allowed')&&!hw_discovery_ingest_current_allowed($story_id,'recalc')) return;
  $bench=hw_tracking_get_discovery_benchmarks();
  $u=(int)get_post_meta($story_id,'hw_story_unique_reader_count',true);
  $f=(int)get_post_meta($story_id,'follow_count',true);
  $r=(int)get_post_meta($story_id,'rating_count',true);
  $c=(int)get_post_meta($story_id,'hw_story_completed_reader_count',true);
  $ret3=(float)get_post_meta($story_id,'hw_retention_chapter_3_rate',true);
  $fr=hw_tracking_rate($f,$u); $rr=hw_tracking_rate($r,$u); $cr=hw_tracking_rate($c,$u);
  update_post_meta($story_id,'hw_follow_conversion_rate',$fr);
  update_post_meta($story_id,'hw_review_conversion_rate',$rr);
  update_post_meta($story_id,'hw_story_completion_rate',$cr);
  $avg=(float)get_post_meta($story_id,'hw_avg_chapters_per_session',true);
  $b=((min(1,max(0,$avg/5))*0.45)+($cr*0.35)+(max(0,$ret3)*0.20))*100;
  $rw=(float)get_post_meta($story_id,'rating_weighted',true);

  // Site-relative p90 targets (log-normalized) so scores stay calibrated from beta to scale.
  $p90_u=function_exists('hw_ranking_site_metric_percentile_value')?(float)hw_ranking_site_metric_percentile_value('readers','p90'):0.0;
  $p90_o7=function_exists('hw_ranking_site_metric_percentile_value')?(float)hw_ranking_site_metric_percentile_value('recent_open_7d','p90'):0.0;
  $p90_u7=function_exists('hw_ranking_site_metric_percentile_value')?(float)hw_ranking_site_metric_percentile_value('recent_unique_7d','p90'):0.0;
  $u_cap=max(100.0,$p90_u>0?$p90_u:500.0);
  $o7_cap=max(40.0,$p90_o7>0?$p90_o7:200.0);
  $u7_cap=max(25.0,$p90_u7>0?$p90_u7:120.0);
  $log_norm=static function($val,$cap){
    return min(1.0,max(0.0,log(1.0+max(0.0,(float)$val))/log(1.0+max(1.0,(float)$cap))));
  };

  $underdog=1.0-$log_norm($u,$u_cap);
  $hidden=((min(1,max(0,$rw/5))*0.45)+(min(1,max(0,$ret3))*0.35)+($underdog*0.20))*100;

  $o7=(int)get_post_meta($story_id,'hw_recent_open_count_7d',true);
  $u7=(int)get_post_meta($story_id,'hw_recent_unique_reader_count_7d',true);
  $c7=(int)get_post_meta($story_id,'hw_recent_completion_count_7d',true);
  $f7=(int)get_post_meta($story_id,'hw_recent_follow_count_7d',true);
  $r7=(int)get_post_meta($story_id,'hw_recent_review_count_7d',true);

  // Bounded week-over-week acceleration multiplier (0.85x - 1.25x) rewards breakout growth over stagnant volume.
  $prev_u7=(int)get_post_meta($story_id,'hw_prev_unique_reader_count_7d',true);
  $vel_mult=1.0;
  if($u7>0 && $prev_u7>=0){
    $ratio=($u7+2.0)/($prev_u7+5.0);
    $vel_mult=max(0.85,min(1.25,0.85+(0.20*min(2.0,$ratio))));
  }
  $mom_base=((($log_norm($o7,$o7_cap))*0.28)+(($log_norm($u7,$u7_cap))*0.24)+(($log_norm($c7,max(20.0,$u7_cap*0.8)))*0.18)+(($log_norm($f7,max(10.0,$u7_cap*0.4)))*0.16)+(($log_norm($r7,max(5.0,$u7_cap*0.25)))*0.14))*100;
  $mom=min(100.0,$mom_base*$vel_mult);

  $p75_unique=(float)($bench['unique_readers_p75']??0);
  $p75_recent=(float)($bench['recent_readers_p75']??0);
  if(function_exists('hw_ranking_site_metric_percentile_value')){
    $ou=hw_ranking_site_metric_percentile_value('readers','p75');
    if($ou>0) $p75_unique=$ou;
    $or=hw_ranking_site_metric_percentile_value('recent_unique_7d','p75');
    if($or>0) $p75_recent=$or;
  }
  // Genre-relative confidence blend (60% primary genre p75 + 40% site p75) so niche genres compete fairly.
  $genre_terms=wp_get_object_terms($story_id,'genre',['fields'=>'ids']);
  if(is_array($genre_terms)&&!empty($genre_terms)){
    $gid=(int)$genre_terms[0];
    $gkey='hw_genre_p75_u_'.$gid;
    $gp75=get_transient($gkey);
    if($gp75===false){
      $g_ids=get_posts(['post_type'=>'story','post_status'=>'publish','posts_per_page'=>200,'fields'=>'ids','no_found_rows'=>true,'tax_query'=>[['taxonomy'=>'genre','field'=>'term_id','terms'=>$gid]]]);
      $g_vals=[];
      foreach((array)$g_ids as $gsid){
        $g_vals[]=(float)get_post_meta((int)$gsid,'hw_story_unique_reader_count',true);
      }
      $gp75=(!empty($g_vals)&&function_exists('hw_tracking_percentile'))?(float)hw_tracking_percentile($g_vals,0.75):0.0;
      set_transient($gkey,$gp75,30*MINUTE_IN_SECONDS);
    }
    if((float)$gp75>0&&$p75_unique>0){
      $p75_unique=(0.60*(float)$gp75)+(0.40*$p75_unique);
    }
  }
  $conf_unique=$p75_unique>0?min(1,max(0,$u/$p75_unique)):min(1,max(0,$u/($u+10)));
  $conf_recent=$p75_recent>0?min(1,max(0,$u7/$p75_recent)):min(1,max(0,$u7/($u7+10)));
  update_post_meta($story_id,'hw_hidden_gem_base_score',hw_score_to_stored($hidden));
  update_post_meta($story_id,'hw_bingeability_base_score',hw_score_to_stored($b));
  update_post_meta($story_id,'hw_momentum_base_score',hw_score_to_stored($mom));
  update_post_meta($story_id,'hw_unique_reader_confidence',round($conf_unique,4));
  update_post_meta($story_id,'hw_recent_activity_confidence',round($conf_recent,4));
  update_post_meta($story_id,'hw_hidden_gem_score',hw_score_to_stored($hidden*$conf_unique));
  update_post_meta($story_id,'hw_bingeability_score',hw_score_to_stored($b*$conf_unique));
  update_post_meta($story_id,'hw_momentum_score',hw_score_to_stored($mom*$conf_recent));

  $rec=(float)get_post_meta($story_id,'recommend_percent',true);
  $rc=max(0,(int)$r);
  $rw_cl=min(1,max(0,$rw/5));
  $rc_conf=min(1,max(0,$rc/12));
  $rec_n=min(1,max(0,$rec/100));
  $critical_raw=100*(0.55*$rw_cl*$rc_conf+0.45*$rec_n);
  update_post_meta($story_id,'hw_critical_score',hw_score_to_stored($critical_raw));

  // Rising = Momentum × newness gate (alias policy — not a competing parallel formula).
  $pub=(int)get_post_time('U',true,$story_id);
  $now_ts=(int)current_time('timestamp');
  $days_p=$pub>0?max(0,($now_ts-$pub)/DAY_IN_SECONDS):999;
  $age_f=max(0,1-min(1,$days_p/150));
  $mom_final=(float)get_post_meta($story_id,'hw_momentum_score',true);
  $rising_raw=$mom_final*$age_f;
  update_post_meta($story_id,'hw_rising_score',hw_score_to_stored($rising_raw));

  $fs=(float)get_post_meta($story_id,'hw_fan_strength_score',true);
  $fl=(float)get_post_meta($story_id,'hw_fan_loyalty_score',true);
  $ca=(float)get_post_meta($story_id,'hw_community_activity_score',true);
  $fc=(float)get_post_meta($story_id,'hw_fan_counter',true);
  $fa=(int)get_post_meta($story_id,'favorite_count',true);
  $ret7=(float)get_post_meta($story_id,'hw_return_7d_rate',true);
  $ff_n=min(1,max(0,($f+$fa)/max(1,log(1+max(1,$u)))));
  $fandom_raw=100*(0.17*min(1,$fs/100)+0.17*min(1,$fl/100)+0.15*min(1,$ca/100)+0.10*min(1,$fc/250)+0.12*$ff_n+0.12*$rec_n+0.09*min(1,max(0,$ret7))+0.08*min(1,max(0,$cr)));
  update_post_meta($story_id,'hw_fandom_score',hw_score_to_stored($fandom_raw));

  // True publish cadence over last 60 days (actual published chapter timestamps, immune to typo edits).
  $ch_ids=get_post_meta($story_id,'hw_story_chapter_ids',true);
  $recent_ch_ts=[];
  $latest_ch_ts=0;
  $cutoff_60d=$now_ts-(60*DAY_IN_SECONDS);
  if(is_array($ch_ids)&&!empty($ch_ids)){
    foreach(array_slice(array_reverse($ch_ids),0,24) as $cid){
      $cid=absint($cid);
      if($cid<=0||get_post_status($cid)!=='publish') continue;
      $cts=(int)get_post_time('U',true,$cid);
      if($cts>$latest_ch_ts) $latest_ch_ts=$cts;
      if($cts>=$cutoff_60d) $recent_ch_ts[]=$cts;
    }
  }
  $cadence_days=$latest_ch_ts>0?max(0,($now_ts-$latest_ch_ts)/DAY_IN_SECONDS):365;
  $rec_w=exp(-$cadence_days/28.0);
  $pub_60d_n=min(1.0,count($recent_ch_ts)/8.0);
  $reg_w=0.5;
  if(count($recent_ch_ts)>=3){
    sort($recent_ch_ts,SORT_NUMERIC);
    $gaps=[];
    for($gi=1;$gi<count($recent_ch_ts);$gi++){
      $gaps[]=max(0.25,($recent_ch_ts[$gi]-$recent_ch_ts[$gi-1])/DAY_IN_SECONDS);
    }
    $mean_g=array_sum($gaps)/count($gaps);
    $var_g=0.0;
    foreach($gaps as $g){ $var_g+=pow($g-$mean_g,2); }
    $cv=$mean_g>0?(sqrt($var_g/count($gaps))/$mean_g):1.0;
    $reg_w=max(0.0,min(1.0,1.0-min(1.0,$cv/1.5)));
  }
  $cons_raw=100.0*((0.45*$rec_w)+(0.35*$pub_60d_n)+(0.20*$reg_w));
  update_post_meta($story_id,'hw_consistency_score',hw_score_to_stored($cons_raw));

  $eng=0.38*min(1,max(0,$u7/100))+0.32*min(1,max(0,$mom_final/100))+0.30*min(1,max(0,$rc/5));
  $new_raw=100*$age_f*$eng;
  update_post_meta($story_id,'hw_new_noteworthy_score',hw_score_to_stored($new_raw));

  // Breakout This Week: true 7d acceleration lane capped below site p90 lifetime readers so legacy giants cannot camp.
  $breakout_raw=0.0;
  if($u7>=5 && $u<$u_cap){
    $growth_n=min(1.0,max(0.0,(($u7+1.0)/max(5.0,$prev_u7+3.0))/2.5));
    $breakout_raw=100.0*((0.60*$growth_n)+(0.40*$log_norm($u7,$u7_cap)));
  }
  update_post_meta($story_id,'hw_breakout_score',hw_score_to_stored($breakout_raw));
}
}


if(!function_exists('hw_tracking_recent')){
function hw_tracking_recent($story_id,$reader_key,$type,$ts){
  global $wpdb;
  $story_id=(int)$story_id; if($story_id<=0) return;
  if(function_exists('hw_discovery_ingest_current_allowed')&&!hw_discovery_ingest_current_allowed($story_id,'recent_event')) return;
  $reader_key=sanitize_text_field((string)$reader_key);
  $type=sanitize_key((string)$type);
  $when=hw_tracking_t2m((int)$ts);
  $events_tbl=hw_tracking_table('hw_tracking_events');
  if(in_array($type,['open','completion'],true)){
    $wpdb->query($wpdb->prepare("INSERT INTO %i (story_id,chapter_id,reader_key,event_type,event_value,session_id,created_at) VALUES (%d,%d,%s,%s,%d,%s,%s)",$events_tbl,$story_id,0,$reader_key,$type,0,'',$when));
    if($type==='open'&&function_exists('hw_tracking_capture_reader_origin')){
      $ref=isset($_SERVER['HTTP_REFERER'])?esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])):'';
      $ref_host=$ref?wp_parse_url($ref,PHP_URL_HOST):'';
      // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
      $signal_context = [
        'referrer'=>$ref,
        'referrer_host'=>is_string($ref_host)?$ref_host:'',
        'utm_source'=>isset($_GET['utm_source'])?sanitize_text_field(wp_unslash($_GET['utm_source'])):'',
        'utm_medium'=>isset($_GET['utm_medium'])?sanitize_text_field(wp_unslash($_GET['utm_medium'])):'',
        'internal_source'=>isset($_GET['internal_source'])?sanitize_text_field(wp_unslash($_GET['internal_source'])):'',
        'landing_page'=>isset($_SERVER['REQUEST_URI'])?home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))):'',
      ];
      // phpcs:enable WordPress.Security.NonceVerification.Recommended
      hw_tracking_capture_reader_origin($story_id,$reader_key,$signal_context);
      if (function_exists('hw_tracking_capture_reader_signals')) {
        hw_tracking_capture_reader_signals($story_id, $reader_key, $signal_context);
      }
    }
  }
  $open_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id=%d AND event_type='open' AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)",$events_tbl,$story_id,$when));
  $open_unique=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT reader_key) FROM %i WHERE story_id=%d AND event_type='open' AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)",$events_tbl,$story_id,$when));
  $prev_open_unique=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT reader_key) FROM %i WHERE story_id=%d AND event_type='open' AND created_at >= DATE_SUB(%s, INTERVAL 14 DAY) AND created_at < DATE_SUB(%s, INTERVAL 7 DAY)",$events_tbl,$story_id,$when,$when));
  $comp_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id=%d AND event_type='completion' AND created_at >= DATE_SUB(%s, INTERVAL 7 DAY)",$events_tbl,$story_id,$when));
  update_post_meta($story_id,'hw_recent_open_count_7d',$open_count);
  update_post_meta($story_id,'hw_recent_unique_reader_count_7d',$open_unique);
  update_post_meta($story_id,'hw_prev_unique_reader_count_7d',$prev_open_unique);
  update_post_meta($story_id,'hw_recent_completion_count_7d',$comp_count);
}
}

if(!function_exists('hw_tracking_session')){
function hw_tracking_session($progress_id,$story_id,$reader_key,$session_id='',$chapter_id=0,$seconds=0,$ts=0){
  global $wpdb;
  $ts=(int)($ts?:hw_tracking_now());
  $reader_key=sanitize_text_field((string)$reader_key);
  $incoming=preg_replace('/[^a-zA-Z0-9_\-]/','',sanitize_text_field((string)$session_id));
  $sid=$incoming?:sanitize_text_field((string)get_post_meta($progress_id,'hw_current_session_id',true));
  if($sid==='') $sid='srv_'.$ts.'_'.substr(md5($reader_key.$story_id),0,8);
  $now=hw_tracking_t2m($ts);
  $tbl=hw_tracking_table('hw_tracking_sessions');
  $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE story_id=%d AND reader_key=%s AND session_id=%s LIMIT 1",$tbl,(int)$story_id,$reader_key,$sid),ARRAY_A);
  $new=false;
  if(empty($row)){
    $new=true;
    $wpdb->query($wpdb->prepare("INSERT INTO %i (story_id,reader_key,session_id,started_at,last_activity_at,chapters_opened,seconds_spent) VALUES (%d,%s,%s,%s,%s,%d,%d)",$tbl,(int)$story_id,$reader_key,$sid,$now,$now,0,0));
    hw_tracking_inc($story_id,'hw_total_sessions',1);
    $row=['chapters_opened'=>0,'seconds_spent'=>0];
  }else{
    $last=hw_tracking_m2t((string)$row['last_activity_at']);
    if($last>0&&($ts-$last)>HW_TRACKING_SESSION_TIMEOUT){
      $sid='srv_'.$ts.'_'.substr(md5($reader_key.$story_id),0,8);
      $wpdb->query($wpdb->prepare("INSERT INTO %i (story_id,reader_key,session_id,started_at,last_activity_at,chapters_opened,seconds_spent) VALUES (%d,%s,%s,%s,%s,%d,%d)",$tbl,(int)$story_id,$reader_key,$sid,$now,$now,0,0));
      hw_tracking_inc($story_id,'hw_total_sessions',1);
      $new=true; $row=['chapters_opened'=>0,'seconds_spent'=>0];
    }
  }
  $chap_open=(int)($row['chapters_opened']??0);
  $sec=(int)($row['seconds_spent']??0);
  if($chapter_id>0){ $chap_open++; hw_tracking_inc($story_id,'hw_total_session_chapters_opened',1); }
  if($seconds>0){ $sec+=(int)$seconds; hw_tracking_inc($story_id,'hw_total_session_seconds',(int)$seconds); }
  $wpdb->query($wpdb->prepare("UPDATE %i SET last_activity_at=%s, chapters_opened=%d, seconds_spent=%d WHERE story_id=%d AND reader_key=%s AND session_id=%s",$tbl,$now,$chap_open,$sec,(int)$story_id,$reader_key,$sid));
  update_post_meta($progress_id,'hw_current_session_id',$sid);
  update_post_meta($progress_id,'hw_last_session_activity_at',$now);
  if($new) update_post_meta($progress_id,'hw_session_started_at',$now);
  $tot=(int)get_post_meta($story_id,'hw_total_sessions',true); $totsec=(int)get_post_meta($story_id,'hw_total_session_seconds',true); $totchap=(int)get_post_meta($story_id,'hw_total_session_chapters_opened',true); update_post_meta($story_id,'hw_avg_chapters_per_session',$tot>0?round($totchap/$tot,4):0); update_post_meta($story_id,'hw_avg_session_seconds',$tot>0?round($totsec/$tot,4):0);
}
}

if(!function_exists('hw_tracking_state_row')){
function hw_tracking_state_row($story_id,$chapter_id,$reader_key){
  global $wpdb; $tbl=hw_tracking_table('hw_tracking_state');
  return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE story_id=%d AND chapter_id=%d AND reader_key=%s LIMIT 1",$tbl,(int)$story_id,(int)$chapter_id,sanitize_text_field((string)$reader_key)),ARRAY_A);
}
}
if(!function_exists('hw_tracking_state_upsert')){
function hw_tracking_state_upsert($story_id,$chapter_id,$reader_key,$data=[]){
  global $wpdb; $tbl=hw_tracking_table('hw_tracking_state'); $reader_key=sanitize_text_field((string)$reader_key); $now=hw_tracking_t2m(hw_tracking_now());
  $row=hw_tracking_state_row($story_id,$chapter_id,$reader_key);
  if(empty($row)){
    $wpdb->query($wpdb->prepare("INSERT INTO %i (story_id,chapter_id,reader_key,opened_at,last_opened_at,active_seconds,milestone_reached,completed,bounce_counted,last_read_at,last_completed_at,return_24h,return_3d,return_7d,updated_at) VALUES (%d,%d,%s,%s,%s,%d,%d,%d,%d,%s,%s,%d,%d,%d,%s)",$tbl,(int)$story_id,(int)$chapter_id,$reader_key,$data['opened_at']??null,$data['last_opened_at']??null,(int)($data['active_seconds']??0),(int)($data['milestone_reached']??0),(int)($data['completed']??0),(int)($data['bounce_counted']??0),$data['last_read_at']??null,$data['last_completed_at']??null,(int)($data['return_24h']??0),(int)($data['return_3d']??0),(int)($data['return_7d']??0),$now));
    return;
  }
  $merged=array_merge($row,$data,['updated_at'=>$now]);
  $wpdb->query($wpdb->prepare("UPDATE %i SET opened_at=%s,last_opened_at=%s,active_seconds=%d,milestone_reached=%d,completed=%d,bounce_counted=%d,last_read_at=%s,last_completed_at=%s,return_24h=%d,return_3d=%d,return_7d=%d,updated_at=%s WHERE id=%d",$tbl,$merged['opened_at'],$merged['last_opened_at'],(int)$merged['active_seconds'],(int)$merged['milestone_reached'],(int)$merged['completed'],(int)$merged['bounce_counted'],$merged['last_read_at'],$merged['last_completed_at'],(int)$merged['return_24h'],(int)$merged['return_3d'],(int)$merged['return_7d'],$now,(int)$row['id']));
}
}
if(!function_exists('hw_tracking_eng_touch_open')){ function hw_tracking_eng_touch_open($pid,$cid,$ts){ $story_id=(int)get_post_meta($pid,'interaction_story',true); $rk=hw_tracking_reader_key(); $now=hw_tracking_t2m($ts); $row=hw_tracking_state_row($story_id,$cid,$rk); hw_tracking_state_upsert($story_id,$cid,$rk,['opened_at'=>!empty($row['opened_at'])?$row['opened_at']:$now,'last_opened_at'=>$now,'last_read_at'=>$now]); } }
if(!function_exists('hw_tracking_eng_touch_time')){ function hw_tracking_eng_touch_time($pid,$cid,$sec){ $story_id=(int)get_post_meta($pid,'interaction_story',true); $rk=hw_tracking_reader_key(); $row=hw_tracking_state_row($story_id,$cid,$rk); $active=(int)($row['active_seconds']??0)+(int)$sec; hw_tracking_state_upsert($story_id,$cid,$rk,['active_seconds'=>$active]); } }
if(!function_exists('hw_tracking_eng_milestone')){ function hw_tracking_eng_milestone($pid,$cid,$mil){ $story_id=(int)get_post_meta($pid,'interaction_story',true); $rk=hw_tracking_reader_key(); $row=hw_tracking_state_row($story_id,$cid,$rk); $cur=(int)($row['milestone_reached']??0); if($mil>$cur) hw_tracking_state_upsert($story_id,$cid,$rk,['milestone_reached'=>(int)$mil]); } }
if(!function_exists('hw_tracking_eng_complete')){ function hw_tracking_eng_complete($pid,$cid){ $story_id=(int)get_post_meta($pid,'interaction_story',true); $rk=hw_tracking_reader_key(); hw_tracking_state_upsert($story_id,$cid,$rk,['completed'=>1,'milestone_reached'=>90,'last_completed_at'=>hw_tracking_t2m(hw_tracking_now())]); } }
if(!function_exists('hw_tracking_refresh_bounce')){ function hw_tracking_refresh_bounce($story_id,$pid,$reader_key,$ts){ global $wpdb; $tbl=hw_tracking_table('hw_tracking_state'); $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE story_id=%d AND reader_key=%s",$tbl,(int)$story_id,sanitize_text_field((string)$reader_key)),ARRAY_A); foreach(($rows?:[]) as $row){ $opened=hw_tracking_m2t((string)$row['opened_at']); if((int)$row['bounce_counted']===1||$opened<=0) continue; if(($ts-$opened)<HW_TRACKING_BOUNCE_DELAY) continue; if((int)$row['active_seconds']>=10||(int)$row['milestone_reached']>=25||(int)$row['completed']===1) continue; $cid=(int)$row['chapter_id']; $ck=$reader_key.'::'.$cid; $ca=hw_tracking_mark($cid,'hw_chapter_bounce_reader_keys',$ck,$ts); if($ca) hw_tracking_inc($cid,'hw_chapter_bounce_count',1); $sa=hw_tracking_mark($story_id,'hw_story_bounce_reader_keys',$ck,$ts); if($sa) hw_tracking_inc($story_id,'hw_story_bounce_count',1); hw_tracking_state_upsert($story_id,$cid,$reader_key,['bounce_counted'=>1]); $cu=(int)get_post_meta($cid,'hw_chapter_unique_reader_count',true); $cb=(int)get_post_meta($cid,'hw_chapter_bounce_count',true); update_post_meta($cid,'hw_chapter_bounce_rate',hw_tracking_rate($cb,$cu)); } $su=(int)get_post_meta($story_id,'hw_story_unique_reader_count',true); $sb=(int)get_post_meta($story_id,'hw_story_bounce_count',true); update_post_meta($story_id,'hw_story_bounce_rate',hw_tracking_rate($sb,$su)); } }

// Marks are the reader's own ledger and are always written; only the public
// counters they feed are withheld while the reader is quarantined for this story.
// Story owners never write unique-reader marks (audit #37 / gamification §5.3).
if (!function_exists('hw_tracking_unique')) {
  function hw_tracking_unique($story_id, $chapter_id, $reader_key, $ts) {
    $story_id = absint($story_id);
    $chapter_id = absint($chapter_id);
    $reader_key = sanitize_text_field((string) $reader_key);
    if ($story_id > 0 && $reader_key !== '' && hw_tracking_reader_is_story_owner($story_id, $reader_key)) {
      return [
        'chapter_unique' => (int) get_post_meta($chapter_id, 'hw_chapter_unique_reader_count', true),
        'story_unique' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
      ];
    }
    $scored = !function_exists('hw_discovery_ingest_current_allowed') || hw_discovery_ingest_current_allowed($story_id, 'chapter_unique');
    $ca = hw_tracking_mark($chapter_id, 'hw_chapter_unique_reader_keys', $reader_key, $ts);
    if ($ca && $scored) {
      hw_tracking_inc($chapter_id, 'hw_chapter_unique_reader_count', 1);
    }
    $sa = hw_tracking_mark($story_id, 'hw_story_unique_reader_keys', $reader_key, $ts);
    if ($sa && $scored) {
      hw_tracking_inc($story_id, 'hw_story_unique_reader_count', 1);
    }
    return [
      'chapter_unique' => (int) get_post_meta($chapter_id, 'hw_chapter_unique_reader_count', true),
      'story_unique' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
    ];
  }
}

if(!function_exists('hw_tracking_retention')){ function hw_tracking_retention($story_id,$reader_key,$order,$ts){ if($order<=0) return; $scored=!function_exists('hw_discovery_ingest_current_allowed')||hw_discovery_ingest_current_allowed($story_id,'retention'); foreach([1,2,3,5,10] as $n){ if($order<$n) continue; $mk='hw_retention_chapter_'.$n.'_reader_keys'; $ck='hw_retention_chapter_'.$n.'_count'; $add=hw_tracking_mark($story_id,$mk,$reader_key,$ts); if($add&&$scored) hw_tracking_inc($story_id,$ck,1); } $base=(int)get_post_meta($story_id,'hw_retention_chapter_1_count',true); foreach([2,3,5,10] as $n){ $c=(int)get_post_meta($story_id,'hw_retention_chapter_'.$n.'_count',true); update_post_meta($story_id,'hw_retention_chapter_'.$n.'_rate',hw_tracking_rate($c,$base)); } } }

if(!function_exists('hw_tracking_return')){ function hw_tracking_return($story_id,$pid,$reader_key,$prev,$now){ $prev=(int)$prev; if($prev<=0||$now<=$prev) return; $scored=!function_exists('hw_discovery_ingest_current_allowed')||hw_discovery_ingest_current_allowed($story_id,'return'); $elapsed=$now-$prev; $wins=['24h'=>DAY_IN_SECONDS,'3d'=>3*DAY_IN_SECONDS,'7d'=>7*DAY_IN_SECONDS]; foreach($wins as $label=>$sec){ if($elapsed<$sec) continue; $mk='hw_return_'.$label.'_readers'; $ck='hw_return_'.$label.'_count'; $add=hw_tracking_mark($story_id,$mk,$reader_key,$now); if($add){ if($scored) hw_tracking_inc($story_id,$ck,1); hw_tracking_state_upsert($story_id,(int)get_post_meta($pid,'last_read_chapter_id',true),$reader_key,['return_'.$label=>1]); } } $u=(int)get_post_meta($story_id,'hw_story_unique_reader_count',true); foreach(['24h','3d','7d'] as $label){ $c=(int)get_post_meta($story_id,'hw_return_'.$label.'_count',true); update_post_meta($story_id,'hw_return_'.$label.'_rate',hw_tracking_rate($c,$u)); } } }

// The reader's completion state and the hw_tracking_chapter_completed event
// (progression XP, quests) are never gated; only the public counters are.
if(!function_exists('hw_tracking_complete')){ function hw_tracking_complete($story_id,$chapter_id,$pid,$reader_key,$ts){ $scored=!function_exists('hw_discovery_ingest_current_allowed')||hw_discovery_ingest_current_allowed($story_id,'chapter_complete'); update_post_meta($pid,'last_completed_chapter_id',$chapter_id); update_post_meta($pid,'last_completed_at',hw_tracking_t2m($ts)); $new=hw_tracking_mark($chapter_id,'hw_chapter_completed_reader_keys',$reader_key,$ts); if($new){ if($scored) hw_tracking_inc($chapter_id,'hw_chapter_completion_count',1); $add=hw_tracking_mark($story_id,'hw_story_completed_reader_keys',$reader_key,$ts); if($add&&$scored) hw_tracking_inc($story_id,'hw_story_completed_reader_count',1); hw_tracking_recent($story_id,$reader_key,'completion',$ts); } hw_tracking_eng_complete($pid,$chapter_id); do_action('hw_tracking_chapter_completed',(int)$story_id,(int)$chapter_id,(string)$reader_key,(bool)$new); return (bool)$new; } }

if(!function_exists('hw_tracking_milestone')){ function hw_tracking_milestone($story_id,$chapter_id,$pid,$reader_key,$mil,$ts){ if(!in_array((int)$mil,[25,50,75,90],true)) return false; $scored=!function_exists('hw_discovery_ingest_current_allowed')||hw_discovery_ingest_current_allowed($story_id,'chapter_milestone'); $added=hw_tracking_mark($chapter_id,'hw_chapter_milestone_'.$mil.'_reader_keys',$reader_key,$ts); if(!$added) return false; if($scored){ hw_tracking_inc($chapter_id,'hw_scroll_'.$mil.'_count',1); hw_tracking_inc($story_id,'hw_story_scroll_'.$mil.'_count',1); } hw_tracking_eng_milestone($pid,$chapter_id,$mil); return true; } }

if (!function_exists('hw_tracking_ensure_progress_interaction')) {
    function hw_tracking_ensure_progress_interaction($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_get_or_create_interaction')) {
            return 0;
        }
        return (int) hw_get_or_create_interaction($story_id, 'chapter_progress');
    }
}

if (!function_exists('hw_get_reader_opened_chapter_ids')) {
    function hw_get_reader_opened_chapter_ids($story_id, $reader_key = '') {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_tracking_table')) {
            return [];
        }
        if ($reader_key === '') {
            if (function_exists('hw_tracking_reader_key')) {
                $reader_key = hw_tracking_reader_key();
            } elseif (function_exists('hw_current_user_or_guest_key')) {
                $reader_key = hw_current_user_or_guest_key();
            }
        }
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return [];
        }
        $tbl = hw_tracking_table('hw_tracking_state');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id > 0 AND opened_at IS NOT NULL",
            $tbl,
            $story_id,
            $reader_key
        ));
        return array_values(array_filter(array_map('absint', (array) $ids)));
    }
}

if (!function_exists('hw_get_reader_completed_chapter_ids')) {
    /**
     * Chapter IDs the current reader has finished for a story.
     *
     * @return list<int>
     */
    function hw_get_reader_completed_chapter_ids($story_id, $reader_key = '') {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        if ($reader_key === '') {
            if (function_exists('hw_tracking_reader_key')) {
                $reader_key = hw_tracking_reader_key();
            } elseif (function_exists('hw_current_user_or_guest_key')) {
                $reader_key = hw_current_user_or_guest_key();
            }
        }
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return [];
        }

        $ids = [];
        if (function_exists('hw_tracking_table')) {
            $tbl = hw_tracking_table('hw_tracking_state');
            $from_state = $wpdb->get_col($wpdb->prepare(
                "SELECT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id > 0 AND completed = 1",
                $tbl,
                $story_id,
                $reader_key
            ));
            $ids = array_merge($ids, array_map('absint', (array) $from_state));
        }

        $marks = $wpdb->prefix . 'hw_tracking_marks';
        $from_marks = $wpdb->get_col($wpdb->prepare(
            "SELECT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND mark_type = %s AND chapter_id > 0",
            $marks,
            $story_id,
            $reader_key,
            'hw_chapter_completed_reader_keys'
        ));
        $ids = array_merge($ids, array_map('absint', (array) $from_marks));

        return array_values(array_unique(array_filter($ids)));
    }
}

if (!function_exists('hw_tracking_record_chapter_open')) {
    function hw_tracking_record_chapter_open($chapter_id, $story_id, $reader_key, $session_id = '', $ts = 0) {
        $chapter_id = absint($chapter_id);
        $story_id = absint($story_id);
        $reader_key = sanitize_text_field((string) $reader_key);
        $ts = $ts ? (int) $ts : hw_tracking_now();
        $now = hw_tracking_t2m($ts);

        $pid = hw_tracking_ensure_progress_interaction($story_id);
        if ($pid) {
            $prev = hw_tracking_m2t(get_post_meta($pid, 'last_read_at', true));
            update_post_meta($pid, 'last_read_chapter_id', $chapter_id);
            update_post_meta($pid, 'last_read_at', $now);
            hw_tracking_eng_touch_open($pid, $chapter_id, $ts);
            hw_tracking_session($pid, $story_id, $reader_key, $session_id, $chapter_id, 0, $ts);
            hw_tracking_return($story_id, $pid, $reader_key, $prev, $ts);
        }

        $row = hw_tracking_state_row($story_id, $chapter_id, $reader_key);
        hw_tracking_state_upsert($story_id, $chapter_id, $reader_key, [
            'opened_at' => !empty($row['opened_at']) ? $row['opened_at'] : $now,
            'last_opened_at' => $now,
            'last_read_at' => $now,
        ]);

        // Reader progress above this line is unconditional. Below it, the public
        // open count is withheld while this reader is quarantined for the story;
        // the helpers called after it gate their own counters the same way.
        $scored = !function_exists('hw_discovery_ingest_current_allowed')
            || hw_discovery_ingest_current_allowed($story_id, 'chapter_open');

        $opens = (int) get_post_meta($chapter_id, 'hw_chapter_open_count', true);
        if ($scored) {
            $opens++;
            update_post_meta($chapter_id, 'hw_chapter_open_count', $opens);
        }
        $unique = hw_tracking_unique($story_id, $chapter_id, $reader_key, $ts);
        $order = hw_tracking_chapter_order($chapter_id, $story_id);
        hw_tracking_retention($story_id, $reader_key, $order, $ts);
        hw_tracking_recent($story_id, $reader_key, 'open', $ts);
        if ($pid) {
            hw_tracking_refresh_bounce($story_id, $pid, $reader_key, $ts);
        }
        hw_tracking_recalc_discovery($story_id);

        return [
            'pid' => $pid,
            'opens' => $opens,
            'unique' => $unique,
            'order' => $order,
        ];
    }
}

function hw_ajax_track_chapter_open(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW chapter open] received: story_id=%d chapter_id=%d user_id=%d',$posted_story_id,$chapter_id,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW chapter open] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter open] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $result=function_exists('hw_tracking_record_chapter_open')?hw_tracking_record_chapter_open($chapter_id,$story_id,$rk,$sid,$ts):[]; $pid=(int)($result['pid']??0); $opens=(int)($result['opens']??0); $unique=is_array($result['unique']??null)?$result['unique']:['chapter_unique'=>0,'story_unique'=>0]; $order=(int)($result['order']??0); if(!$pid){ hw_tracking_debug_log(sprintf('[HW chapter open] note: progress interaction unavailable for story_id=%d',$story_id)); } hw_tracking_debug_log(sprintf('[HW chapter open] saved: interaction_id=%d story_id=%d chapter_id=%d open_count=%d',$pid,$story_id,$chapter_id,$opens)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'open_count'=>$opens,'chapter_unique_reader_count'=>$unique['chapter_unique'],'story_unique_reader_count'=>$unique['story_unique'],'chapter_order'=>$order]); }
add_action('wp_ajax_hw_track_chapter_open','hw_ajax_track_chapter_open'); add_action('wp_ajax_nopriv_hw_track_chapter_open','hw_ajax_track_chapter_open');

function hw_ajax_track_scroll_milestone(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $mil=isset($_POST['milestone'])?absint($_POST['milestone']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW scroll milestone] received: story_id=%d chapter_id=%d milestone=%d user_id=%d',$posted_story_id,$chapter_id,$mil,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } if(!in_array($mil,[25,50,75,90],true)){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: invalid milestone=%d chapter_id=%d',$mil,$chapter_id)); wp_send_json_error(['message'=>'Invalid milestone.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $pid=hw_tracking_ensure_progress_interaction($story_id); if(!$pid){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: no progress interaction for story_id=%d chapter_id=%d',$story_id,$chapter_id)); wp_send_json_error(['message'=>'Could not load reader progress.']); } $counted=hw_tracking_milestone($story_id,$chapter_id,$pid,$rk,$mil,$ts); $completed=false; if($mil>=90) $completed=hw_tracking_complete($story_id,$chapter_id,$pid,$rk,$ts); hw_tracking_session($pid,$story_id,$rk,$sid,0,0,$ts); hw_tracking_refresh_bounce($story_id,$pid,$rk,$ts); hw_tracking_recalc_discovery($story_id); hw_tracking_debug_log(sprintf('[HW scroll milestone] saved: interaction_id=%d story_id=%d chapter_id=%d milestone=%d counted=%d completed=%d',$pid,$story_id,$chapter_id,$mil,$counted?1:0,$completed?1:0)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'milestone'=>$mil,'counted'=>(bool)$counted,'completed'=>(bool)$completed]); }
add_action('wp_ajax_hw_track_scroll_milestone','hw_ajax_track_scroll_milestone'); add_action('wp_ajax_nopriv_hw_track_scroll_milestone','hw_ajax_track_scroll_milestone');

function hw_ajax_complete_chapter(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW chapter complete] received: story_id=%d chapter_id=%d user_id=%d',$posted_story_id,$chapter_id,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW chapter complete] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter complete] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $pid=hw_tracking_ensure_progress_interaction($story_id); $new=false; if($pid){ hw_tracking_milestone($story_id,$chapter_id,$pid,$rk,90,$ts); $new=hw_tracking_complete($story_id,$chapter_id,$pid,$rk,$ts); hw_tracking_session($pid,$story_id,$rk,$sid,0,0,$ts); hw_tracking_refresh_bounce($story_id,$pid,$rk,$ts); } else { hw_tracking_debug_log(sprintf('[HW chapter complete] note: no progress interaction for story_id=%d', $story_id)); } hw_tracking_recalc_discovery($story_id); hw_tracking_debug_log(sprintf('[HW chapter complete] saved: interaction_id=%d story_id=%d chapter_id=%d counted_now=%d',$pid?$pid:0,$story_id,$chapter_id,$new?1:0)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'completed'=>true,'counted_now'=>(bool)$new]); }
add_action('wp_ajax_hw_complete_chapter','hw_ajax_complete_chapter'); add_action('wp_ajax_nopriv_hw_complete_chapter','hw_ajax_complete_chapter');

function hw_ajax_track_chapter_time(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $seconds=isset($_POST['seconds'])?absint($_POST['seconds']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW chapter time] received: story_id=%d chapter_id=%d seconds=%d user_id=%d',$posted_story_id,$chapter_id,$seconds,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } if($seconds<=0||$seconds>300){ hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: invalid seconds=%d chapter_id=%d',$seconds,$chapter_id)); wp_send_json_error(['message'=>'Invalid time amount.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $pid=hw_tracking_ensure_progress_interaction($story_id); if($pid){ $rt=(int)get_post_meta($pid,'total_time_spent_seconds',true); update_post_meta($pid,'total_time_spent_seconds',$rt+$seconds); update_post_meta($pid,'last_time_ping_at',hw_tracking_t2m($ts)); hw_tracking_eng_touch_time($pid,$chapter_id,$seconds); hw_tracking_session($pid,$story_id,$rk,$sid,0,$seconds,$ts); hw_tracking_refresh_bounce($story_id,$pid,$rk,$ts); } else { hw_tracking_debug_log(sprintf('[HW chapter time] note: no progress interaction for story_id=%d', $story_id)); }
 $ct=(int)get_post_meta($chapter_id,'hw_total_time_spent_seconds',true); update_post_meta($chapter_id,'hw_total_time_spent_seconds',$ct+$seconds); $st=(int)get_post_meta($story_id,'hw_total_time_spent_seconds',true); update_post_meta($story_id,'hw_total_time_spent_seconds',$st+$seconds); hw_tracking_recalc_discovery($story_id); hw_tracking_debug_log(sprintf('[HW chapter time] saved: interaction_id=%d story_id=%d chapter_id=%d seconds_added=%d',$pid?$pid:0,$story_id,$chapter_id,$seconds)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'seconds_added'=>$seconds]); }
add_action('wp_ajax_hw_track_chapter_time','hw_ajax_track_chapter_time'); add_action('wp_ajax_nopriv_hw_track_chapter_time','hw_ajax_track_chapter_time');

function hw_enqueue_chapter_tracking_script(){ if(is_admin()) return; $chapter_id=(int)get_queried_object_id(); if($chapter_id<=0) return; if(get_post_type($chapter_id)!=='chapter') return; $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter tracking] bootstrap skipped: missing story_id for chapter_id=%d',$chapter_id)); return; } $chapter_words=str_word_count(wp_strip_all_tags((string)get_post_field('post_content',$chapter_id))); $estimated_seconds=max(15,(int)ceil(($chapter_words/225)*60)); $auto_complete_delay_seconds=max(10,(int)floor($estimated_seconds*0.7)); hw_tracking_debug_log(sprintf('[HW chapter tracking] bootstrap ok: chapter_id=%d story_id=%d',$chapter_id,(int)$story_id)); wp_register_script('hw-chapter-tracking','',[],HW_CHAPTER_TRACKING_VERSION,true); wp_enqueue_script('hw-chapter-tracking'); wp_localize_script('hw-chapter-tracking','HearthwriteChapter',['ajaxUrl'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hw_story_nonce'),'chapterId'=>$chapter_id,'storyId'=>$story_id,'chapterWordCount'=>$chapter_words,'autoCompleteDelaySeconds'=>$auto_complete_delay_seconds]);
$js=<<<'JS'
(function(){
  if(typeof HearthwriteChapter==='undefined') return;
  window.HW_CHAPTER_TRACKING_BOOTSTRAPPED = true;
  window.hw_ajax = window.HearthwriteChapter || window.hw_ajax || {};
  var SESSION_TIMEOUT_MS=30*60*1000, storageKey='hw_story_session_'+String(HearthwriteChapter.storyId||'0');
  var milestoneSent={25:false,50:false,75:false,90:false}, pendingSeconds=0, flushInFlight=false, completionSent=false, activeReadSeconds=0;
  function now(){ return Date.now(); }
  function makeId(){ return 'hw_'+now().toString(36)+'_'+Math.random().toString(36).slice(2,10); }
  function getSession(){ try{ var raw=localStorage.getItem(storageKey); var s=raw?JSON.parse(raw):null; if(!s||!s.id||!s.last_activity||(now()-Number(s.last_activity))>SESSION_TIMEOUT_MS){ s={id:makeId(),session_start:now(),last_activity:now(),chapters_opened_this_session:{},seconds_spent_this_session:0}; } s.last_activity=now(); localStorage.setItem(storageKey,JSON.stringify(s)); return s; }catch(e){ return {id:makeId(),session_start:now(),last_activity:now(),chapters_opened_this_session:{},seconds_spent_this_session:0}; } }
  function touch(opened,sec){ var s=getSession(); if(opened) s.chapters_opened_this_session[String(HearthwriteChapter.chapterId)]=1; if(sec>0) s.seconds_spent_this_session=Number(s.seconds_spent_this_session||0)+Number(sec||0); s.last_activity=now(); try{ localStorage.setItem(storageKey,JSON.stringify(s)); }catch(e){} return s; }
  function post(action,data){ var body=new FormData(), s=touch(false,0); body.append('action',action); body.append('nonce',HearthwriteChapter.nonce); body.append('chapter_id',HearthwriteChapter.chapterId); body.append('story_id',HearthwriteChapter.storyId); body.append('session_id',s.id); Object.keys(data||{}).forEach(function(k){ body.append(k,data[k]); }); return fetch(HearthwriteChapter.ajaxUrl,{method:'POST',credentials:'same-origin',body:body,keepalive:true}).then(function(r){ return r.json(); }).catch(function(){ return null; }); }
  function flushTime(){ if(flushInFlight||pendingSeconds<=0||document.hidden) return; flushInFlight=true; var send=pendingSeconds; pendingSeconds=0; var s=touch(false,send); post('hw_track_chapter_time',{seconds:send,session_id:s.id}).finally(function(){ flushInFlight=false; }); }
  function scrollHeight(){ var d=document.documentElement; return Math.max(0,(d.scrollHeight||0)-window.innerHeight); }
  function hasMeaningfulScroll(){ return scrollHeight()>80; }
  function progress(){ var d=document.documentElement, top=window.scrollY||d.scrollTop||0, h=scrollHeight(); if(h<=0) return 0; return top/h; }
  function ensureComplete(){ if(completionSent) return; completionSent=true; var s=touch(false,0); post('hw_complete_chapter',{session_id:s.id}); }
  function checkMilestones(){ if(document.hidden) return; var p=progress(); [25,50,75,90].forEach(function(m){ if(milestoneSent[m]||p<(m/100)) return; milestoneSent[m]=true; var s=touch(false,0); post('hw_track_scroll_milestone',{milestone:m,session_id:s.id}); if(m===90) ensureComplete(); }); }
  var ticking=false; window.addEventListener('scroll',function(){ if(ticking) return; ticking=true; requestAnimationFrame(function(){ checkMilestones(); ticking=false; }); },{passive:true});
  setInterval(function(){ if(document.hidden||!document.hasFocus()) return; pendingSeconds+=5; activeReadSeconds+=5; touch(false,0); if(!hasMeaningfulScroll()&&!completionSent){ var delay=Math.max(10,Number(HearthwriteChapter.autoCompleteDelaySeconds||20)); if(activeReadSeconds>=delay) ensureComplete(); } if(pendingSeconds>=15) flushTime(); },5000);
  document.addEventListener('visibilitychange',function(){ if(document.hidden) flushTime(); });
  window.addEventListener('beforeunload',function(){ flushTime(); });
  var s=touch(true,0); post('hw_track_chapter_open',{session_id:s.id}); checkMilestones();
})();
JS;
wp_add_inline_script('hw-chapter-tracking',$js); }
add_action('wp_enqueue_scripts','hw_enqueue_chapter_tracking_script');

if(!function_exists('hw_tracking_debug_metrics_shortcode')){ function hw_tracking_debug_metrics_shortcode($atts=[]){ if(!is_user_logged_in()||!current_user_can('manage_options')) return ''; $atts=shortcode_atts(['id'=>0],$atts); $story_id=absint($atts['id']); if(!$story_id){ $current=get_the_ID(); if($current&&get_post_type($current)==='story') $story_id=$current; elseif($current&&get_post_type($current)==='chapter') $story_id=hw_chapter_get_story_id($current); }
 if(!$story_id||get_post_type($story_id)!=='story') return '<div class="hw-tracking-debug">Invalid story id.</div>';
 $keys=['hw_story_unique_reader_count','hw_story_scroll_25_count','hw_story_scroll_50_count','hw_story_scroll_75_count','hw_story_scroll_90_count','hw_retention_chapter_1_count','hw_retention_chapter_2_count','hw_retention_chapter_3_count','hw_retention_chapter_5_count','hw_retention_chapter_10_count','hw_retention_chapter_2_rate','hw_retention_chapter_3_rate','hw_retention_chapter_5_rate','hw_retention_chapter_10_rate','hw_total_sessions','hw_total_session_seconds','hw_total_session_chapters_opened','hw_avg_chapters_per_session','hw_avg_session_seconds','hw_return_24h_count','hw_return_3d_count','hw_return_7d_count','hw_return_24h_rate','hw_return_3d_rate','hw_return_7d_rate','hw_story_bounce_count','hw_story_bounce_rate','hw_follow_conversion_rate','hw_review_conversion_rate','hw_story_completion_rate','hw_hidden_gem_base_score','hw_bingeability_base_score','hw_momentum_base_score','hw_unique_reader_confidence','hw_recent_activity_confidence','hw_bingeability_score','hw_hidden_gem_score','hw_momentum_score'];
 ob_start(); echo '<div class="hw-tracking-debug" style="background:#111;color:#eee;padding:12px;border:1px solid #333;border-radius:8px">'; echo '<strong>Hearthwrite Tracking Debug (Story #'.esc_html((string)$story_id).')</strong>'; echo '<table style="width:100%;margin-top:10px;border-collapse:collapse">'; foreach($keys as $k){ $v=get_post_meta($story_id,$k,true); if(!is_scalar($v)) $v=''; echo '<tr><td style="padding:6px 8px;border-top:1px solid #2a2a2a;vertical-align:top"><code>'.esc_html($k).'</code></td><td style="padding:6px 8px;border-top:1px solid #2a2a2a;text-align:right">'.esc_html((string)$v).'</td></tr>'; } echo '</table></div>'; return ob_get_clean(); } }
add_shortcode('hw_story_tracking_debug','hw_tracking_debug_metrics_shortcode');

// Recount / self-reader cleanup live in a sibling module to keep this file under the buildup line cap.
$hw_tracking_cleanup = __DIR__ . '/HearthWriteTrackingCleanup.php';
if (is_readable($hw_tracking_cleanup)) {
    require_once $hw_tracking_cleanup;
}
