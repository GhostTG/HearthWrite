<?php
/**
 * Split module from HearthWriteTracking1.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_get_reader_opened_chapter_ids')) {
    /**
     * @return mixed
     * @param mixed $reader_key
     * @param mixed $story_id
     */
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
     * @param mixed $reader_key
     * @param mixed $story_id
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
    /**
     * @return mixed
     * @param mixed $chapter_id
     * @param mixed $reader_key
     * @param mixed $session_id
     * @param mixed $story_id
     * @param mixed $ts
     */
    function hw_tracking_record_chapter_open($chapter_id, $story_id, $reader_key, $session_id = '', $ts = 0) {
        $chapter_id = absint($chapter_id);
        $story_id = absint($story_id);
        $reader_key = sanitize_text_field((string) $reader_key);
        $ts = $ts ? (int) $ts : hw_tracking_now();
        $now = hw_tracking_t2m($ts);

        $is_owner = function_exists('hw_tracking_reader_is_story_owner')
            && hw_tracking_reader_is_story_owner($story_id, $reader_key);

        $pid = hw_tracking_ensure_progress_interaction($story_id);
        if ($pid) {
            $prev = hw_tracking_m2t(get_post_meta($pid, 'last_read_at', true));
            update_post_meta($pid, 'last_read_chapter_id', $chapter_id);
            update_post_meta($pid, 'last_read_at', $now);
            if (!$is_owner) {
                hw_tracking_session($pid, $story_id, $reader_key, $session_id, $chapter_id, 0, $ts);
                hw_tracking_return($story_id, $pid, $reader_key, $prev, $ts);
            }
        }

        $row = hw_tracking_state_row($story_id, $chapter_id, $reader_key);
        hw_tracking_state_upsert($story_id, $chapter_id, $reader_key, [
            'opened_at' => !empty($row['opened_at']) ? $row['opened_at'] : $now,
            'last_opened_at' => $now,
            'last_read_at' => $now,
        ]);

        // Reader progress above this line is unconditional. Below it, story
        // owners and quarantined readers are withheld from public counters.
        $scored = !function_exists('hw_discovery_ingest_current_allowed')
            || hw_discovery_ingest_current_allowed($story_id, 'chapter_open');

        if ($is_owner) {
            return [
                'pid' => $pid,
                'opens' => (int) get_post_meta($chapter_id, 'hw_chapter_open_count', true),
                'unique' => [
                    'chapter_unique' => (int) get_post_meta($chapter_id, 'hw_chapter_unique_reader_count', true),
                    'story_unique' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
                ],
                'order' => hw_tracking_chapter_order($chapter_id, $story_id),
            ];
        }

        $opens = (int) get_post_meta($chapter_id, 'hw_chapter_open_count', true);
        if ($scored) {
            $opens++;
            update_post_meta($chapter_id, 'hw_chapter_open_count', $opens);
        }
        $unique = hw_tracking_unique($story_id, $chapter_id, $reader_key, $ts);
        $order = hw_tracking_chapter_order($chapter_id, $story_id);
        hw_tracking_retention($story_id, $reader_key, $order, $ts);
        hw_tracking_recent($story_id, $reader_key, 'open', $ts, true);
        if (function_exists('hw_tracking_mark_story_dirty')) {
            hw_tracking_mark_story_dirty($story_id);
        }
        if ($reader_key !== '') {
            delete_transient('hw_lib_weekly_' . md5($reader_key));
        }
        do_action('hw_tracking_chapter_opened', $story_id, $chapter_id, $reader_key);

        return [
            'pid' => $pid,
            'opens' => $opens,
            'unique' => $unique,
            'order' => $order,
        ];
    }
}

/**
 * @return void
 */
function hw_ajax_track_chapter_open(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW chapter open] received: story_id=%d chapter_id=%d user_id=%d',$posted_story_id,$chapter_id,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW chapter open] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter open] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $result=function_exists('hw_tracking_record_chapter_open')?hw_tracking_record_chapter_open($chapter_id,$story_id,$rk,$sid,$ts):[]; $pid=(int)($result['pid']??0); $opens=(int)($result['opens']??0); $unique=is_array($result['unique']??null)?$result['unique']:['chapter_unique'=>0,'story_unique'=>0]; $order=(int)($result['order']??0); if(!$pid){ hw_tracking_debug_log(sprintf('[HW chapter open] note: progress interaction unavailable for story_id=%d',$story_id)); } hw_tracking_debug_log(sprintf('[HW chapter open] saved: interaction_id=%d story_id=%d chapter_id=%d open_count=%d',$pid,$story_id,$chapter_id,$opens)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'open_count'=>$opens,'chapter_unique_reader_count'=>$unique['chapter_unique'],'story_unique_reader_count'=>$unique['story_unique'],'chapter_order'=>$order]); }
add_action('wp_ajax_hw_track_chapter_open','hw_ajax_track_chapter_open'); add_action('wp_ajax_nopriv_hw_track_chapter_open','hw_ajax_track_chapter_open');

/**
 * @return void
 */
function hw_ajax_track_scroll_milestone(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $mil=isset($_POST['milestone'])?absint($_POST['milestone']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW scroll milestone] received: story_id=%d chapter_id=%d milestone=%d user_id=%d',$posted_story_id,$chapter_id,$mil,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } if(!in_array($mil,[25,50,75,90],true)){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: invalid milestone=%d chapter_id=%d',$mil,$chapter_id)); wp_send_json_error(['message'=>'Invalid milestone.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $is_owner=function_exists('hw_tracking_reader_is_story_owner')&&hw_tracking_reader_is_story_owner($story_id,$rk); if($is_owner){ wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'milestone'=>$mil,'counted'=>false,'completed'=>false,'excluded'=>'owner']); return; } $pid=hw_tracking_ensure_progress_interaction($story_id); if(!$pid){ hw_tracking_debug_log(sprintf('[HW scroll milestone] early-exit: no progress interaction for story_id=%d chapter_id=%d',$story_id,$chapter_id)); wp_send_json_error(['message'=>'Could not load reader progress.']); } $counted=hw_tracking_milestone($story_id,$chapter_id,$pid,$rk,$mil,$ts); $completed=false; if($mil>=90) $completed=hw_tracking_complete($story_id,$chapter_id,$pid,$rk,$ts); hw_tracking_session($pid,$story_id,$rk,$sid,0,0,$ts); if(function_exists('hw_tracking_mark_story_dirty')) hw_tracking_mark_story_dirty($story_id); hw_tracking_debug_log(sprintf('[HW scroll milestone] saved: interaction_id=%d story_id=%d chapter_id=%d milestone=%d counted=%d completed=%d',$pid,$story_id,$chapter_id,$mil,$counted?1:0,$completed?1:0)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'milestone'=>$mil,'counted'=>(bool)$counted,'completed'=>(bool)$completed]); }
add_action('wp_ajax_hw_track_scroll_milestone','hw_ajax_track_scroll_milestone'); add_action('wp_ajax_nopriv_hw_track_scroll_milestone','hw_ajax_track_scroll_milestone');

/**
 * @return void
 */
function hw_ajax_complete_chapter(){ check_ajax_referer('hw_story_nonce','nonce'); $chapter_id=isset($_POST['chapter_id'])?absint($_POST['chapter_id']):0; $posted_story_id=isset($_POST['story_id'])?absint($_POST['story_id']):0; $user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0; hw_tracking_debug_log(sprintf('[HW chapter complete] received: story_id=%d chapter_id=%d user_id=%d',$posted_story_id,$chapter_id,$user_id)); if(!$chapter_id||get_post_type($chapter_id)!=='chapter'){ hw_tracking_debug_log(sprintf('[HW chapter complete] early-exit: invalid chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'Invalid chapter.']); } $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter complete] early-exit: missing story_id for chapter_id=%d',$chapter_id)); wp_send_json_error(['message'=>'No story connected to this chapter.']); } $rk=hw_tracking_reader_key(); $sid=isset($_POST['session_id'])?sanitize_text_field(wp_unslash((string)$_POST['session_id'])):''; $ts=hw_tracking_now(); $is_owner=function_exists('hw_tracking_reader_is_story_owner')&&hw_tracking_reader_is_story_owner($story_id,$rk); if($is_owner){ wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'completed'=>false,'counted_now'=>false,'excluded'=>'owner']); return; } $pid=hw_tracking_ensure_progress_interaction($story_id); $new=false; if($pid){ hw_tracking_milestone($story_id,$chapter_id,$pid,$rk,90,$ts); $new=hw_tracking_complete($story_id,$chapter_id,$pid,$rk,$ts); hw_tracking_session($pid,$story_id,$rk,$sid,0,0,$ts); } else { hw_tracking_debug_log(sprintf('[HW chapter complete] note: no progress interaction for story_id=%d', $story_id)); } if(function_exists('hw_tracking_mark_story_dirty')) hw_tracking_mark_story_dirty($story_id); hw_tracking_debug_log(sprintf('[HW chapter complete] saved: interaction_id=%d story_id=%d chapter_id=%d counted_now=%d',$pid?$pid:0,$story_id,$chapter_id,$new?1:0)); wp_send_json_success(['chapter_id'=>$chapter_id,'story_id'=>$story_id,'completed'=>true,'counted_now'=>(bool)$new]); }
add_action('wp_ajax_hw_complete_chapter','hw_ajax_complete_chapter'); add_action('wp_ajax_nopriv_hw_complete_chapter','hw_ajax_complete_chapter');

/**
 * @return void
 */
function hw_ajax_track_chapter_time() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    $posted_story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $seconds = isset($_POST['seconds']) ? absint($_POST['seconds']) : 0;
    $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    hw_tracking_debug_log(sprintf('[HW chapter time] received: story_id=%d chapter_id=%d seconds=%d user_id=%d', $posted_story_id, $chapter_id, $seconds, $user_id));

    if (!$chapter_id || get_post_type($chapter_id) !== 'chapter') {
        hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: invalid chapter_id=%d', $chapter_id));
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }
    if ($seconds <= 0 || $seconds > 300) {
        hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: invalid seconds=%d chapter_id=%d', $seconds, $chapter_id));
        wp_send_json_error(['message' => 'Invalid time amount.']);
    }
    $story_id = hw_chapter_get_story_id($chapter_id);
    if (!$story_id) {
        hw_tracking_debug_log(sprintf('[HW chapter time] early-exit: missing story_id for chapter_id=%d', $chapter_id));
        wp_send_json_error(['message' => 'No story connected to this chapter.']);
    }

    $rk = hw_tracking_reader_key();
    $sid = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash((string) $_POST['session_id'])) : '';
    $ts = hw_tracking_now();

    $scored = !function_exists('hw_discovery_ingest_current_allowed')
        || hw_discovery_ingest_current_allowed($story_id, 'chapter_time');

    if (function_exists('hw_tracking_reader_is_story_owner') && hw_tracking_reader_is_story_owner($story_id, $rk)) {
        wp_send_json_success(['chapter_id' => $chapter_id, 'story_id' => $story_id, 'seconds_added' => 0, 'excluded' => 'owner']);
        return;
    }

    $pid = hw_tracking_ensure_progress_interaction($story_id);
    $parse_mysql_ts = static function (string $mysql): int {
        $mysql = trim($mysql);
        if ($mysql === '') {
            return 0;
        }
        $utc = strtotime($mysql . ' UTC');
        if (!$utc) {
            return 0;
        }
        $offset = (int) get_option('gmt_offset', 0) * (defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600);
        return (int) $utc - $offset;
    };

    $last_ping_ts = 0;
    if ($pid) {
        $last_ping_ts = (int) get_post_meta($pid, 'last_time_ping_ts', true);
        if ($last_ping_ts <= 0) {
            $last_ping_ts = $parse_mysql_ts((string) get_post_meta($pid, 'last_time_ping_at', true));
        }
        if ($last_ping_ts <= 0) {
            $last_ping_ts = $parse_mysql_ts((string) get_post_meta($pid, 'last_read_at', true));
        }
    }
    if ($last_ping_ts <= 0 && function_exists('hw_tracking_state_row')) {
        $st_row = hw_tracking_state_row($story_id, $chapter_id, $rk);
        if (is_array($st_row)) {
            $last_ping_ts = $parse_mysql_ts((string) ($st_row['last_opened_at'] ?? ($st_row['opened_at'] ?? '')));
        }
    }
    $tp_key = 'hw_tp_' . substr(md5($rk . ':' . $chapter_id), 0, 20);
    if ($last_ping_ts <= 0 && function_exists('get_transient')) {
        $last_ping_ts = (int) get_transient($tp_key);
    }

    $clamped = function_exists('hw_tracking_clamp_ping_seconds')
        ? hw_tracking_clamp_ping_seconds($seconds, $last_ping_ts, $ts, 10, 300)
        : $seconds;

    if ($pid) {
        update_post_meta($pid, 'last_time_ping_ts', $ts);
        update_post_meta($pid, 'last_time_ping_at', hw_tracking_t2m($ts));
    }
    if (function_exists('set_transient')) {
        set_transient($tp_key, $ts, defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600);
    }

    if ($clamped <= 0) {
        wp_send_json_success(['chapter_id' => $chapter_id, 'story_id' => $story_id, 'seconds_added' => 0, 'clamped' => true]);
        return;
    }

    if ($pid) {
        $rt = (int) get_post_meta($pid, 'total_time_spent_seconds', true);
        update_post_meta($pid, 'total_time_spent_seconds', $rt + $clamped);
        hw_tracking_eng_touch_time($pid, $chapter_id, $clamped);
        if ($scored) {
            hw_tracking_session($pid, $story_id, $rk, $sid, 0, $clamped, $ts);
        }
    } else {
        hw_tracking_debug_log(sprintf('[HW chapter time] note: no progress interaction for story_id=%d', $story_id));
    }

    if ($scored) {
        $ct = (int) get_post_meta($chapter_id, 'hw_total_time_spent_seconds', true);
        update_post_meta($chapter_id, 'hw_total_time_spent_seconds', $ct + $clamped);
        $st = (int) get_post_meta($story_id, 'hw_total_time_spent_seconds', true);
        update_post_meta($story_id, 'hw_total_time_spent_seconds', $st + $clamped);
        if (function_exists('hw_tracking_mark_story_dirty')) {
            hw_tracking_mark_story_dirty($story_id);
        }
    }

    hw_tracking_debug_log(sprintf('[HW chapter time] saved: interaction_id=%d story_id=%d chapter_id=%d seconds_added=%d', $pid ? $pid : 0, $story_id, $chapter_id, $clamped));
    wp_send_json_success(['chapter_id' => $chapter_id, 'story_id' => $story_id, 'seconds_added' => $clamped]);
}
add_action('wp_ajax_hw_track_chapter_time','hw_ajax_track_chapter_time'); add_action('wp_ajax_nopriv_hw_track_chapter_time','hw_ajax_track_chapter_time');

/**
 * @return void
 */
function hw_enqueue_chapter_tracking_script(){ if(is_admin()) return; $chapter_id=(int)get_queried_object_id(); if($chapter_id<=0) return; if(get_post_type($chapter_id)!=='chapter') return; $story_id=hw_chapter_get_story_id($chapter_id); if(!$story_id){ hw_tracking_debug_log(sprintf('[HW chapter tracking] bootstrap skipped: missing story_id for chapter_id=%d',$chapter_id)); return; } $chapter_words=function_exists('hw_chapter_word_count')?hw_chapter_word_count($chapter_id):str_word_count(wp_strip_all_tags((string)get_post_field('post_content',$chapter_id))); $estimated_seconds=max(15,(int)ceil(($chapter_words/225)*60)); $auto_complete_delay_seconds=max(10,(int)floor($estimated_seconds*0.7)); hw_tracking_debug_log(sprintf('[HW chapter tracking] bootstrap ok: chapter_id=%d story_id=%d',$chapter_id,(int)$story_id)); $ver=HW_CHAPTER_TRACKING_VERSION.'.'.(string)@filemtime(__FILE__); wp_register_script('hw-chapter-tracking',false,[],$ver,true); wp_enqueue_script('hw-chapter-tracking'); wp_localize_script('hw-chapter-tracking','HearthwriteChapter',['ajaxUrl'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hw_story_nonce'),'chapterId'=>$chapter_id,'storyId'=>$story_id,'chapterWordCount'=>$chapter_words,'autoCompleteDelaySeconds'=>$auto_complete_delay_seconds]);
$js=<<<'JS'
(function(){
  if(typeof HearthwriteChapter==='undefined') return;
  window.HW_CHAPTER_TRACKING_BOOTSTRAPPED = true;
  window.hw_ajax = window.HearthwriteChapter || window.hw_ajax || {};
  var SESSION_TIMEOUT_MS=30*60*1000, FLUSH_INTERVAL_SEC=45, storageKey='hw_story_session_'+String(HearthwriteChapter.storyId||'0');
  var milestoneSent={25:false,50:false,75:false,90:false}, pendingSeconds=0, flushInFlight=false, completionSent=false, activeReadSeconds=0;
  var cachedSession=null, lastSavedAt=0, scrollActive=false, started=false;
  function now(){ return Date.now(); }
  function makeId(){ return 'hw_'+now().toString(36)+'_'+Math.random().toString(36).slice(2,10); }
  function persistSession(s){ lastSavedAt=now(); try{ localStorage.setItem(storageKey,JSON.stringify(s)); }catch(e){} }
  function getSession(){
    var t=now();
    if(cachedSession&&cachedSession.id&&(t-Number(cachedSession.last_activity||0))<=SESSION_TIMEOUT_MS){ cachedSession.last_activity=t; HearthwriteChapter.sessionId=cachedSession.id; return cachedSession; }
    try{ var raw=localStorage.getItem(storageKey); var s=raw?JSON.parse(raw):null; if(!s||!s.id||!s.last_activity||(t-Number(s.last_activity))>SESSION_TIMEOUT_MS){ s={id:makeId(),session_start:t,last_activity:t,chapters_opened_this_session:{},seconds_spent_this_session:0}; } s.last_activity=t; cachedSession=s; persistSession(s); HearthwriteChapter.sessionId=s.id; return s; }catch(e){ cachedSession={id:makeId(),session_start:t,last_activity:t,chapters_opened_this_session:{},seconds_spent_this_session:0}; HearthwriteChapter.sessionId=cachedSession.id; return cachedSession; }
  }
  function touch(opened,sec,forceSave,chapterOverride){
    var s=getSession();
    var cid=chapterOverride!=null?chapterOverride:HearthwriteChapter.chapterId;
    if(opened&&cid) s.chapters_opened_this_session[String(cid)]=1;
    if(sec>0) s.seconds_spent_this_session=Number(s.seconds_spent_this_session||0)+Number(sec||0);
    s.last_activity=now();
    if(opened||sec>0||forceSave||(s.last_activity-lastSavedAt)>=30000) persistSession(s);
    HearthwriteChapter.sessionId=s.id;
    return s;
  }
  function buildBody(action,data,s,chapterOverride,storyOverride){
    var body=new FormData();
    var cid=chapterOverride!=null?chapterOverride:HearthwriteChapter.chapterId;
    var sid=storyOverride!=null?storyOverride:HearthwriteChapter.storyId;
    body.append('action',action); body.append('nonce',HearthwriteChapter.nonce); body.append('chapter_id',cid); body.append('story_id',sid); body.append('session_id',s.id);
    Object.keys(data||{}).forEach(function(k){ if(typeof body.set==='function') body.set(k,data[k]); else body.append(k,data[k]); });
    return body;
  }
  function post(action,data,useBeacon,chapterOverride,storyOverride){
    var isOpen=action==='hw_track_chapter_open';
    var secVal=action==='hw_track_chapter_time'&&data&&data.seconds?Number(data.seconds):0;
    var s=touch(isOpen,secVal,!!useBeacon||isOpen,chapterOverride), body=buildBody(action,data,s,chapterOverride,storyOverride);
    if(useBeacon&&typeof navigator!=='undefined'&&typeof navigator.sendBeacon==='function'){
      try{ if(navigator.sendBeacon(HearthwriteChapter.ajaxUrl,body)) return Promise.resolve(null); }catch(e){}
    }
    return fetch(HearthwriteChapter.ajaxUrl,{method:'POST',credentials:'same-origin',body:body,keepalive:true}).then(function(r){ return r.json(); }).catch(function(){ return null; });
  }
  var initialSession=getSession();
  HearthwriteChapter.sessionId=initialSession.id;
  HearthwriteChapter.getSession=getSession;
  HearthwriteChapter.getSessionId=function(){ return getSession().id; };
  HearthwriteChapter.touchSession=function(chapterId,opened,sec,forceSave){ return touch(!!opened,Number(sec||0),!!forceSave,chapterId); };
  HearthwriteChapter.postTracking=function(action,chapterId,storyId,data,useBeacon){ return post(action,data,!!useBeacon,chapterId,storyId); };
  function hasReaderStream(){
    return !!(typeof document!=='undefined'&&document.querySelector&&document.querySelector('[data-hw-reader-stream]'));
  }
  function flushTime(force){
    if(pendingSeconds<=0) return;
    if(!force&&(flushInFlight||document.hidden)) return;
    flushInFlight=true;
    var send=pendingSeconds; pendingSeconds=0;
    var s=touch(false,0,!!force);
    post('hw_track_chapter_time',{seconds:send,session_id:s.id},!!force).finally(function(){ flushInFlight=false; });
  }
  function scrollHeight(){ var d=document.documentElement; return Math.max(0,(d.scrollHeight||0)-window.innerHeight); }
  function hasMeaningfulScroll(){ return scrollHeight()>80; }
  function progress(){ var d=document.documentElement, top=window.scrollY||d.scrollTop||0, h=scrollHeight(); if(h<=0) return 0; return top/h; }
  function ensureComplete(){ if(completionSent) return; completionSent=true; var s=touch(false,0,false); post('hw_complete_chapter',{session_id:s.id},false); }
  var ticking=false;
  function onScroll(){ if(ticking) return; ticking=true; requestAnimationFrame(function(){ checkMilestones(); ticking=false; }); }
  function checkMilestones(){
    if(document.hidden) return;
    var p=progress();
    [25,50,75,90].forEach(function(m){
      if(milestoneSent[m]||p<(m/100)) return;
      milestoneSent[m]=true;
      if(m===90) completionSent=true;
      var s=touch(false,0,false);
      post('hw_track_scroll_milestone',{milestone:m,session_id:s.id},false);
    });
    if(milestoneSent[90]&&scrollActive){ scrollActive=false; window.removeEventListener('scroll',onScroll); }
  }
  function start(){
    if(started) return;
    started=true;
    if(hasReaderStream()){
      HearthwriteChapter.streamCoordinated=true;
      return;
    }
    HearthwriteChapter.streamCoordinated=false;
    scrollActive=true;
    window.addEventListener('scroll',onScroll,{passive:true});
    setInterval(function(){
      if(document.hidden||!document.hasFocus()) return;
      pendingSeconds+=5; activeReadSeconds+=5; touch(false,0,false);
      if(!hasMeaningfulScroll()&&!completionSent){
        var delay=Math.max(10,Number(HearthwriteChapter.autoCompleteDelaySeconds||20));
        if(activeReadSeconds>=delay) ensureComplete();
      }
      if(pendingSeconds>=FLUSH_INTERVAL_SEC) flushTime(false);
    },5000);
    document.addEventListener('visibilitychange',function(){ if(document.hidden) flushTime(true); });
    window.addEventListener('pagehide',function(){ flushTime(true); });
    var s=touch(true,0,true);
    post('hw_track_chapter_open',{session_id:s.id},false);
    checkMilestones();
  }
  if(document.prerendering){
    document.addEventListener('prerenderingchange',start,{once:true});
  } else if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',start,{once:true});
  } else {
    start();
  }
})();
JS;
wp_add_inline_script('hw-chapter-tracking',$js); }
add_action('wp_enqueue_scripts','hw_enqueue_chapter_tracking_script');

if(!function_exists('hw_tracking_debug_metrics_shortcode')){
    /**
     * @param array<string, mixed>|string $atts
     * @return string
     */
    function hw_tracking_debug_metrics_shortcode($atts=[]){ if(!is_user_logged_in()||!current_user_can('manage_options')) return ''; $atts=shortcode_atts(['id'=>0],$atts); $story_id=absint($atts['id']); if(!$story_id){ $current=get_the_ID(); if($current&&get_post_type($current)==='story') $story_id=$current; elseif($current&&get_post_type($current)==='chapter') $story_id=hw_chapter_get_story_id($current); }
 if(!$story_id||get_post_type($story_id)!=='story') return '<div class="hw-tracking-debug">Invalid story id.</div>';
 $keys=['hw_story_unique_reader_count','hw_story_scroll_25_count','hw_story_scroll_50_count','hw_story_scroll_75_count','hw_story_scroll_90_count','hw_retention_chapter_1_count','hw_retention_chapter_2_count','hw_retention_chapter_3_count','hw_retention_chapter_5_count','hw_retention_chapter_10_count','hw_retention_chapter_2_rate','hw_retention_chapter_3_rate','hw_retention_chapter_5_rate','hw_retention_chapter_10_rate','hw_total_sessions','hw_total_session_seconds','hw_total_session_chapters_opened','hw_avg_chapters_per_session','hw_avg_session_seconds','hw_return_24h_count','hw_return_3d_count','hw_return_7d_count','hw_return_24h_rate','hw_return_3d_rate','hw_return_7d_rate','hw_story_bounce_count','hw_story_bounce_rate','hw_follow_conversion_rate','hw_review_conversion_rate','hw_story_completion_rate','hw_hidden_gem_base_score','hw_bingeability_base_score','hw_momentum_base_score','hw_unique_reader_confidence','hw_recent_activity_confidence','hw_bingeability_score','hw_hidden_gem_score','hw_momentum_score'];
 ob_start(); echo '<div class="hw-tracking-debug" style="background:#111;color:#eee;padding:12px;border:1px solid #333;border-radius:8px">'; echo '<strong>Hearthwrite Tracking Debug (Story #'.esc_html((string)$story_id).')</strong>'; echo '<table style="width:100%;margin-top:10px;border-collapse:collapse">'; foreach($keys as $k){ $v=get_post_meta($story_id,$k,true); if(!is_scalar($v)) $v=''; echo '<tr><td style="padding:6px 8px;border-top:1px solid #2a2a2a;vertical-align:top"><code>'.esc_html($k).'</code></td><td style="padding:6px 8px;border-top:1px solid #2a2a2a;text-align:right">'.esc_html((string)$v).'</td></tr>'; } echo '</table></div>'; return (string) ob_get_clean(); } }
add_shortcode('hw_story_tracking_debug','hw_tracking_debug_metrics_shortcode');

// Recount / self-reader cleanup live in a sibling module to keep this file under the buildup line cap.
$hw_tracking_cleanup = __DIR__ . '/HearthWriteTrackingCleanup.php';
if (is_readable($hw_tracking_cleanup)) {
    require_once $hw_tracking_cleanup;
}

