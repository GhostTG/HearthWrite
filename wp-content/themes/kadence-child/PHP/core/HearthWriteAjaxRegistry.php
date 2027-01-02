<?php
/**
 * Declarative registry for every admin-ajax action the theme registers, plus
 * the single pre-dispatch guard that enforces it.
 *
 * Why this exists: rate limiting used to depend on remembering to call
 * hw_rate_limit_fail_json() inside each handler. 42 of 140 actions did. The
 * other 98 included every reading-telemetry write, the whole social surface,
 * both checkout handlers, and the create-story wizard. Coverage by convention
 * does not survive 140 endpoints.
 *
 * Descriptor fields (all optional except where noted):
 *
 *   mutating  bool    Writes state. Default true. Reads are still limited, just
 *                     more loosely, because they are the DoS surface.
 *   auth      string  'guest' | 'login' | 'cap:<capability>'. Default 'login'.
 *   nonce     string  Nonce action the handler verifies. Documentation and the
 *                     Phase 3 REST bridge; the guard does not re-verify,
 *                     because all 140 handlers already do it inline and the
 *                     DriftCheck ajax_registry_coverage rule proves it.
 *   limit     int     Max requests per window. Required.
 *   window    int     Window in seconds. Default 60.
 *
 * The guard is an outer envelope. Handlers keep their own nonce checks,
 * capability checks and any tighter internal limits as defense in depth.
 *
 * Enforcement is structural, not conventional:
 *   - `hw-infra.php drift` fails if any wp_ajax_* action is missing here, or if
 *     a handler stops verifying a nonce.
 *   - tests/integration/AjaxRegistryTest.php asserts the guard actually blocks.
 *
 * @see docs/ajax-endpoints.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ajax_action_registry')) {
    /**
     * One descriptor per action, grouped by owning module.
     *
     * Memoized: the guard reads this on every admin-ajax request, and the table
     * is static. Call hw_ajax_registry_flush_cache() to force a re-read.
     *
     * @param bool $flush Discard the memo and rebuild.
     * @return array<string,array<string,mixed>>
     */
    function hw_ajax_action_registry($flush = false) {
        static $registry = null;
        if ($flush) {
            $registry = null;
            return [];
        }
        if ($registry !== null) {
            return $registry;
        }

        $registry = [
            /* Weekly Prompt — HearthWriteArenaAjax.php */
            'hw_arena_admin_mod' => ['auth' => 'cap:edit_others_posts', 'limit' => 30],
            'hw_arena_edit_submission' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_arena_nonce', 'limit' => 20, 'window' => 300],
            'hw_arena_expand_to_serial' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_arena_nonce', 'limit' => 5, 'window' => 300],
            'hw_arena_fragment' => ['mutating' => false, 'auth' => 'guest', 'limit' => 180],
            'hw_arena_leaderboard' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],
            'hw_arena_report' => ['limit' => 10, 'window' => 300],
            'hw_arena_save_draft' => ['limit' => 60],
            'hw_arena_submit' => ['limit' => 10, 'window' => 300],
            'hw_arena_toggle_prompt_alerts' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_arena_nonce', 'limit' => 30, 'window' => 60],
            'hw_arena_vote' => ['limit' => 60],
            'hw_arena_withdraw_submission' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_arena_nonce', 'limit' => 10, 'window' => 300],

            /* Author dashboard — analytics and audience */
            'hw_ad_audience_data' => ['mutating' => false, 'limit' => 60],

            /* Author dashboard — chapters, arcs, volumes */
            'hw_ad_arc_delete' => ['limit' => 20],
            'hw_ad_arc_save' => ['limit' => 30],
            'hw_ad_chapter_assign_structure' => ['limit' => 30],
            'hw_ad_chapter_delete' => ['limit' => 20],
            'hw_ad_chapter_discard_working_draft' => ['auth' => 'login', 'nonce' => 'hw_ad_chapters', 'limit' => 30],
            'hw_ad_chapter_duplicate' => ['nonce' => 'hw_ad_chapters', 'limit' => 20],
            'hw_ad_chapter_get' => ['mutating' => false, 'limit' => 120],
            'hw_ad_chapter_import_commit' => ['limit' => 10, 'window' => 300],
            'hw_ad_chapter_import_fetch_chunk' => ['limit' => 60],
            'hw_ad_chapter_import_parse' => ['limit' => 20],
            'hw_ad_chapter_list' => ['mutating' => false, 'limit' => 120],
            'hw_ad_chapter_publish_working_draft' => ['auth' => 'login', 'nonce' => 'hw_ad_chapters', 'limit' => 30],
            'hw_ad_chapter_release' => ['limit' => 30],
            'hw_ad_chapter_reorder' => ['limit' => 30],
            'hw_ad_chapter_save' => ['limit' => 60],
            'hw_ad_structure_list' => ['mutating' => false, 'limit' => 120],
            'hw_ad_volume_delete' => ['limit' => 20],
            'hw_ad_volume_save' => ['limit' => 30],

            /* Story Manager — planning workspace on Manage story */
            'hw_story_manager_bootstrap' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_details_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_media_upload' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_brief_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_entity_batch_save' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_entity_delete' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_entity_get' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 120],
            'hw_story_manager_entity_list' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 120],
            'hw_story_manager_entity_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],

            /* Reader Atlas — public spoiler-stripped story maps */
            'hw_reader_atlas_payload' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120],
            'hw_story_manager_index_category' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_link_set' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_link_unset' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_note_delete' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_note_get' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 120],
            'hw_story_manager_note_list' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 120],
            'hw_story_manager_note_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_preview' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_search' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_world_category' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_chapter_craft_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_chapter_goal_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_export_data' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_outline_meta' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_snapshot_delete' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_snapshot_list' => ['mutating' => false, 'nonce' => 'hw_story_manager', 'limit' => 120],
            'hw_story_manager_snapshot_save' => ['nonce' => 'hw_story_manager', 'limit' => 60],
            'hw_story_manager_guide_seen' => ['nonce' => 'hw_story_manager', 'limit' => 30],
            'hw_story_manager_atlas_pack_purchase' => ['nonce' => 'hw_story_manager', 'limit' => 15, 'window' => 300],

            /* Author dashboard — community moderation */
            'hw_ad_community_open_story_room' => ['limit' => 20],
            'hw_ad_community_report_resolve' => ['limit' => 30],

            /* Create-story wizard and import */
            'hw_ad_create_story_save_draft' => ['limit' => 60],
            'hw_cs_branding_next_step' => ['limit' => 60],
            'hw_cs_genre_next_step' => ['limit' => 60],
            // Autosave fires on a timer while the author types.
            'hw_cs_identity_autosave' => ['limit' => 120],
            'hw_cs_identity_next_step' => ['limit' => 60],
            'hw_cs_identity_save_draft' => ['limit' => 60],
            'hw_cs_monetization_save' => ['limit' => 30],
            'hw_cs_reader_experience_save' => ['limit' => 30],
            'hw_import_attest_rights' => ['limit' => 10, 'window' => 300],
            'hw_import_check_duplicate' => ['mutating' => false, 'limit' => 30],
            'hw_import_check_publish_gate' => ['mutating' => false, 'limit' => 30],
            'hw_import_check_verification' => ['mutating' => false, 'limit' => 30],
            'hw_import_commit_draft' => ['limit' => 5, 'window' => 300],
            'hw_import_fetch_url_chunk' => ['limit' => 60],
            'hw_import_metrics_summary' => ['mutating' => false, 'limit' => 60],
            'hw_import_parse_paste' => ['limit' => 20],
            'hw_import_parse_url' => ['limit' => 20],
            'hw_import_save_review' => ['limit' => 30],
            'hw_import_start_verification' => ['limit' => 10, 'window' => 300],
            'hw_import_upload_file' => ['limit' => 10, 'window' => 300],

            /* Job Board — peer callings and HearthCoin */
            'hw_calling_accept_peer' => ['limit' => 20],
            'hw_calling_cancel_peer' => ['limit' => 10, 'window' => 300],
            'hw_calling_claim' => ['limit' => 20],
            'hw_calling_claim_peer' => ['limit' => 10, 'window' => 300],
            'hw_calling_open_dispute' => ['limit' => 8, 'window' => 600],
            'hw_calling_post_peer' => ['limit' => 10, 'window' => 300],
            'hw_calling_reject_peer' => ['limit' => 20],
            'hw_calling_resolve_dispute' => ['limit' => 30],
            'hw_calling_submit_peer' => ['limit' => 10, 'window' => 300],
            'hw_hearthcoin_wallet' => ['mutating' => false, 'limit' => 60],

            /* Chapter discussion */
            'hw_get_chapter_comments' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],
            'hw_get_chapter_emoji_reactions' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],
            'hw_set_chapter_emoji_reaction' => ['auth' => 'guest', 'limit' => 60],
            'hw_submit_chapter_comment' => ['auth' => 'guest', 'limit' => 10, 'window' => 300],
            'hw_vote_chapter_comment' => ['auth' => 'guest', 'limit' => 60],
            'hw_delete_chapter_comment' => ['auth' => 'guest', 'limit' => 20],

            /* Legacy story-room communities */
            'hw_community_create_reply' => ['limit' => 20],
            'hw_community_create_topic' => ['limit' => 10, 'window' => 300],
            'hw_community_delete_reply' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 60],
            'hw_community_delete_topic' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 60],
            'hw_community_edit_reply' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
            'hw_community_edit_topic' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
            'hw_community_join' => ['auth' => 'guest', 'limit' => 30],
            'hw_community_list_members' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],
            'hw_community_moderate' => ['limit' => 30],
            'hw_community_react' => ['limit' => 60],
            'hw_community_report' => ['limit' => 10, 'window' => 300],
            'hw_moderation_report' => ['limit' => 8, 'window' => 300],
            'hw_moderation_resolve' => ['limit' => 60, 'window' => 60],
            'hw_moderation_resolve_bulk' => ['limit' => 30, 'window' => 60],
            'hw_moderation_submit_appeal' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 5, 'window' => 3600],
            'hw_moderation_resolve_appeal' => ['mutating' => true, 'auth' => 'cap:manage_options', 'nonce' => 'hw_moderation_admin', 'limit' => 60, 'window' => 60],
            'hw_community_vote' => ['limit' => 60],

            /* Reader interactions — guests participate, so these are the
               highest-volume abuse surface on the site. */
            'hw_create_custom_list' => ['auth' => 'guest', 'limit' => 20],
            'hw_delete_custom_list' => ['auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 300],
            'hw_get_custom_lists' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],
            'hw_get_story_reviews' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120],
            'hw_set_reader_status' => ['auth' => 'guest', 'limit' => 60, 'rest' => true],
            'hw_submit_review' => ['auth' => 'login', 'limit' => 10, 'window' => 300],
            'hw_toggle_chapter_like' => ['auth' => 'guest', 'limit' => 60],
            'hw_toggle_custom_list_story' => ['auth' => 'guest', 'limit' => 60],
            'hw_toggle_interaction' => ['auth' => 'guest', 'limit' => 60],
            'hw_track_story_view' => ['auth' => 'guest', 'limit' => 120],
            'hw_vote_review' => ['auth' => 'guest', 'limit' => 60],

            /* Embers / Wisps wallet */
            'hw_embers_dev_grant' => ['auth' => 'cap:manage_options', 'limit' => 10],
            'hw_embers_gift_hearth' => ['limit' => 10],
            'hw_embers_wallet' => ['mutating' => false, 'limit' => 60],
            'hw_wisps_lookup_user' => ['mutating' => false, 'limit' => 60],
            'hw_wisps_transfer' => ['limit' => 10, 'window' => 60],
            'hw_embers_transfer' => ['limit' => 10, 'window' => 60],

            /* Global nav search */
            'hw_nav_search_preview' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120],

            /* Direct messages */
            'hw_dm_mark_read' => ['limit' => 60],
            'hw_dm_messages' => ['mutating' => false, 'limit' => 120],
            'hw_dm_send' => ['limit' => 30],
            'hw_dm_start' => ['limit' => 20],
            'hw_dm_threads' => ['mutating' => false, 'limit' => 120],
            'hw_dm_unread_count' => ['mutating' => false, 'limit' => 120],

            /* Metrics — see hw_ajax_recalculate_story_metrics; the handler adds
               a per-story edit_post check that a capability string cannot express. */
            'hw_recalculate_story_metrics' => ['limit' => 10, 'window' => 300],

            /* Monetization */
            'hw_create_premium_checkout' => ['limit' => 10, 'window' => 300],
            'hw_create_embers_checkout' => ['limit' => 10, 'window' => 300],
            'hw_create_billing_portal' => ['limit' => 10, 'window' => 300],
            'hw_create_tip_checkout' => ['limit' => 10, 'window' => 300],
            'hw_save_support_url' => ['limit' => 20],
            'hw_connect_onboard' => ['limit' => 10, 'window' => 300],
            'hw_connect_status' => ['mutating' => false, 'limit' => 30],
            'hw_request_payout' => ['limit' => 5, 'window' => 300],
            'hw_wallet_ledger' => ['mutating' => false, 'limit' => 30],
            'hw_wallet_ledger_csv' => ['mutating' => false, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 10, 'window' => 300],
            'hw_refund_unspent_pack' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 5, 'window' => 300],
            'hw_cosmetics_shop' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 60],
            'hw_cosmetics_inventory' => ['mutating' => false, 'limit' => 60],
            'hw_cosmetics_purchase' => ['limit' => 20, 'window' => 60],
            'hw_cosmetics_gift' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 300],
            'hw_cosmetics_equip' => ['limit' => 60],
            'hw_cosmetics_equip_pack' => ['limit' => 60],
            'hw_cosmetics_unequip' => ['limit' => 60],
            'hw_cosmetics_showcase_set' => ['limit' => 20],
            'hw_cosmetics_toggle_part' => ['limit' => 60],
            'hw_cosmetics_set_tile_style' => ['limit' => 60],
            'hw_ad_campaign_create' => ['limit' => 10, 'window' => 300],
            'hw_ad_campaign_update' => ['limit' => 20],
            'hw_ad_campaign_topup' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],
            'hw_ad_campaign_contribute' => ['limit' => 10, 'window' => 300],

            /* Notifications */
            'hw_notifications_mark_read' => ['limit' => 60, 'rest' => true],
            'hw_notifications_save_prefs' => ['limit' => 20],

            /* Profile */
            'hw_profile_guestbook_delete' => ['limit' => 20],
            'hw_profile_guestbook_post' => ['limit' => 10, 'window' => 300],
            'hw_profile_remove_avatar' => ['limit' => 20],
            'hw_profile_remove_banner' => ['limit' => 20],
            'hw_profile_save' => ['limit' => 30],
            'hw_profile_save_featured' => ['limit' => 30],
            'hw_profile_set_display_mode' => ['limit' => 60],
            'hw_profile_upload_avatar' => ['limit' => 10, 'window' => 300],
            'hw_profile_upload_banner' => ['limit' => 10, 'window' => 300],
            'hw_save_reader_genres' => ['limit' => 30],

            /* Progression */
            'hw_progression_ack_unlocks' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_progression_claim_weekly_chest' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 60],
            'hw_progression_daily_visit' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30, 'window' => 60],
            'hw_progression_opt_in' => ['limit' => 10],
            'hw_streak_buy_freeze' => ['limit' => 10, 'window' => 300],
            'hw_streak_set_timezone' => ['limit' => 5, 'window' => 300],
            'hw_lds_submit_attempt' => ['limit' => 30, 'window' => 60],
            'hw_lds_sync_manuscript_proofs' => ['limit' => 10, 'window' => 300],
            'hw_lds_toggle_evidence_public' => ['limit' => 20, 'window' => 60],
            'hw_studio_activity_save' => ['limit' => 30, 'window' => 300],
            'hw_studio_activity_export' => ['limit' => 20, 'window' => 300],
            'hw_studio_activity_delete' => ['limit' => 30, 'window' => 300],

            /* Reader preferences */
            'hw_get_reader_prefs' => ['mutating' => false, 'limit' => 120],
            'hw_save_reader_prefs' => ['limit' => 60],

            /* Account settings — credential and destructive paths get the
               tightest windows on the site. */
            'hw_settings_cancel_delete' => ['limit' => 10, 'window' => 300],
            'hw_settings_change_password' => ['limit' => 5, 'window' => 900],
            'hw_settings_export_data' => ['limit' => 3, 'window' => 3600],
            'hw_settings_pause_account' => ['limit' => 5, 'window' => 300],
            'hw_settings_request_delete' => ['limit' => 5, 'window' => 300],
            'hw_settings_request_email_change' => ['limit' => 5, 'window' => 900],
            'hw_settings_resend_email_verify' => ['limit' => 5, 'window' => 900],
            'hw_settings_save_content_prefs' => ['limit' => 20],
            'hw_settings_save_privacy' => ['limit' => 20],
            'hw_settings_save_progression_prefs' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
            'hw_settings_unpause_account' => ['limit' => 5, 'window' => 300],

            /* Social — posts, communities, votes */
            'hw_social_appreciate' => ['limit' => 60],
            'hw_social_community_create' => ['limit' => 5, 'window' => 3600],
            'hw_social_community_event_save' => ['limit' => 20],
            'hw_social_community_event_set_status' => ['limit' => 30],
            'hw_social_community_invite' => ['limit' => 30],
            'hw_social_community_invite_respond' => ['limit' => 30],
            'hw_social_community_join' => ['limit' => 30],
            'hw_social_community_moderate_member' => ['limit' => 20],
            'hw_social_community_prompt_respond' => ['limit' => 30],
            'hw_social_community_prompt_save' => ['limit' => 20],
            'hw_social_community_prompt_set_status' => ['limit' => 30],
            'hw_social_community_set_caps' => ['limit' => 20],
            'hw_social_community_set_role' => ['limit' => 20],
            'hw_social_community_transfer' => ['limit' => 5, 'window' => 300],
            'hw_social_community_update' => ['limit' => 20],
            'hw_social_comment_delete' => ['limit' => 20],
            'hw_social_post_comment' => ['limit' => 20],
            'hw_social_post_create' => ['limit' => 10, 'window' => 300],
            'hw_social_post_delete' => ['limit' => 20],
            'hw_social_topic_follow' => ['limit' => 60],
            'hw_social_vote' => ['limit' => 60],

            /* Social graph — friends, follows, blocks */
            'hw_friend_list' => ['mutating' => false, 'limit' => 120],
            'hw_friend_remove' => ['limit' => 30],
            'hw_friend_request_cancel' => ['limit' => 30],
            'hw_friend_request_respond' => ['limit' => 30],
            'hw_friend_request_send' => ['limit' => 20],
            'hw_friend_requests_list' => ['mutating' => false, 'limit' => 120],
            'hw_social_follow_list' => ['mutating' => false, 'limit' => 120],
            'hw_social_follow_toggle' => ['limit' => 60],
            'hw_user_block_list' => ['mutating' => false, 'limit' => 120],
            'hw_user_block_toggle' => ['limit' => 30],

            /* Story trust */
            'hw_story_reverify_check' => ['mutating' => false, 'limit' => 60],
            'hw_story_reverify_start' => ['limit' => 10, 'window' => 300],
            'hw_story_trust_report' => ['auth' => 'guest', 'limit' => 10, 'window' => 300],
            'hw_story_trust_staff_lookup' => ['mutating' => false, 'auth' => 'cap:edit_others_posts', 'limit' => 60],

            /* Story art tab */
            'hw_story_art_mod' => ['limit' => 20],
            'hw_story_art_notify_pref' => ['limit' => 20],
            'hw_story_art_remove' => ['limit' => 20],
            'hw_story_art_review' => ['limit' => 30],
            'hw_story_art_submit' => ['limit' => 8, 'window' => 300],

            /* Suggestions board */
            'hw_suggestions_merge' => ['mutating' => true, 'auth' => 'cap:edit_others_posts', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
            'hw_suggestions_set_roadmap_status' => ['auth' => 'cap:edit_others_posts', 'limit' => 30],

            /* Chapter reading telemetry — fires on a timer while reading, so the
               ceilings are high enough not to truncate a genuine session. */
            'hw_complete_chapter' => ['auth' => 'guest', 'limit' => 60],
            'hw_track_chapter_open' => ['auth' => 'guest', 'limit' => 60],
            'hw_track_chapter_time' => ['auth' => 'guest', 'limit' => 120],
            'hw_track_scroll_milestone' => ['auth' => 'guest', 'limit' => 120],
            'hw_track_chapter_dropoff' => ['mutating' => true, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120, 'window' => 60],

            /* UI theme & cursor FX */
            'hw_ui_theme_save' => ['limit' => 30],
            'hw_ui_theme_parts_save' => ['limit' => 60],
            'hw_cursor_fx_save' => ['limit' => 30],
            'hw_cosmetics_loadout' => ['mutating' => false, 'limit' => 120],
            'hw_cosmetics_purchase_pack' => ['limit' => 15, 'window' => 300],
            'hw_dm_edit' => ['limit' => 30],
            'hw_dm_delete' => ['limit' => 30],

            /* Studio, cover builder, export & import sync */
            'hw_story_generate_typographic_cover' => ['nonce' => 'hw_story_manager', 'limit' => 12],
            'hw_story_manager_upload_image' => ['nonce' => 'hw_story_manager', 'limit' => 20],
            'hw_story_export_download' => ['mutating' => false, 'limit' => 20],
            'hw_reader_toggle_author_email_optin' => ['limit' => 30],
            'hw_author_export_optin_emails' => ['mutating' => false, 'limit' => 10, 'window' => 300],
            'hw_import_sync_new_chapters' => ['limit' => 10, 'window' => 300],

            /* Profile layout & stats */
            'hw_profile_save_layout' => ['limit' => 30],
            'hw_profile_save_selected_stats' => ['nonce' => 'hw_story_nonce', 'limit' => 30],

            /* Partner pages, self-serve affiliates & studio/calling helpers */
            'hw_affiliate_create_link' => ['auth' => 'login', 'nonce' => 'hw_affiliate_self_nonce', 'limit' => 10, 'window' => 300],
            'hw_affiliate_update_profile' => ['auth' => 'login', 'nonce' => 'hw_affiliate_self_nonce', 'limit' => 20, 'window' => 300],
            'hw_affiliate_connect_stripe' => ['auth' => 'login', 'nonce' => 'hw_affiliate_self_nonce', 'limit' => 10, 'window' => 300],
            'hw_affiliate_request_payout' => ['auth' => 'login', 'nonce' => 'hw_affiliate_self_nonce', 'limit' => 5, 'window' => 300],
            'hw_calling_story_sample' => ['mutating' => false, 'nonce' => 'hw_quest_board', 'limit' => 60],
            'hw_studio_story_excerpt' => ['mutating' => false, 'limit' => 60],

            /* Monetization: advance chapters, memberships & Stripe Elements checkout */
            'hw_chapter_set_advance_gate' => ['limit' => 30],
            'hw_unlock_advance_chapter' => ['limit' => 30],
            'hw_author_membership_save_tiers' => ['limit' => 20],
            'hw_arc_save_product' => ['limit' => 20],
            'hw_arc_purchase_embers' => ['limit' => 15],
            'hw_arc_download_epub' => ['limit' => 30],
            'hw_author_export_subscribers_csv' => ['auth' => 'login', 'nonce' => 'hw_author_dash_nonce', 'module' => 'HearthWriteCreatorLastMile.php'],
            'hw_chapter_set_atlas_map' => ['auth' => 'login', 'nonce' => 'hw_author_dash_nonce', 'module' => 'HearthWriteCreatorLastMile.php'],
            'hw_author_moderate_chapter_comment' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_author_pin_chapter_comment' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_author_mute_story_commenter' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_author_reply_review' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_author_dispute_review' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 10, 'window' => 300],
            'hw_author_cosmetic_submit' => ['limit' => 10],
            'hw_author_cosmetic_upload' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],
            'hw_author_cosmetic_manage' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 300],
            'hw_author_membership_story_chapters' => ['limit' => 20],
            'hw_author_membership_subscribe' => ['limit' => 15],
            'hw_checkout_create' => ['limit' => 10, 'window' => 300],
            'hw_checkout_confirm' => ['limit' => 15],

            /* Discovery recs, stubbed volumes & chapter digest */
            'hw_story_rec_search' => ['limit' => 60],
            'hw_story_rec_save' => ['limit' => 30],
            'hw_story_rec_remove' => ['limit' => 30],
            'hw_story_rec_respond_swap' => ['limit' => 30],
            'hw_story_volume_set_stub' => ['limit' => 20],
            'hw_save_chapter_digest_pref' => ['limit' => 30],
            'hw_author_announcement_publish' => ['limit' => 10, 'window' => 300],
            'hw_support_submit' => ['auth' => 'guest', 'nonce' => 'hw_support_nonce', 'limit' => 5, 'window' => 600],

            /* Wave 2: Beta Preview, Author Webhooks, Multi-Book Series & Collaborators */
            'hw_beta_link_create' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],
            'hw_beta_link_revoke' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_beta_link_list' => ['auth' => 'login', 'mutating' => false, 'nonce' => 'hw_story_nonce', 'limit' => 60],
            'hw_beta_note_submit' => ['auth' => 'guest', 'nonce' => 'hw_beta_note_nonce', 'limit' => 20],
            'hw_beta_note_resolve' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_author_webhook_save' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],
            'hw_author_webhook_delete' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_author_webhook_test' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 10, 'window' => 300],
            'hw_series_save' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_series_delete' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 10, 'window' => 300],
            'hw_series_assign_story' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_series_reorder' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_series_follow_toggle' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30],
            'hw_collab_invite' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],
            'hw_collab_respond' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_collab_remove' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20],
            'hw_collab_update_split' => ['auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 300],

            /* Wave 3: Author Shout-Out Swaps, Beta Circles/Redlines, Reader Codex/Recaps & Prompt Promote */
            'hw_shoutout_invite' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 3600],
            'hw_shoutout_respond' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30, 'window' => 3600],
            'hw_shoutout_end' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30, 'window' => 3600],
            'hw_shoutout_list' => ['mutating' => false, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_beta_circle_save' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30, 'window' => 3600],
            'hw_beta_circle_share' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 3600],
            'hw_beta_note_resolve_redline' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_beta_redline_list' => ['mutating' => false, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_reader_codex_payload' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120, 'window' => 60],
            'hw_arc_recap_save' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 30, 'window' => 3600],
            'hw_arena_promote_to_story' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_arena_nonce', 'limit' => 5, 'window' => 3600],

            /* Wave 4: Public Curated Shelves, Taste Neighbors & Early Readers */
            'hw_toggle_list_follow' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_public_shelves_for_story' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120, 'window' => 60],
            'hw_save_taste_neighbors_pref' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 3600],
            'hw_author_milestone_thank_you' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 5, 'window' => 3600],

            /* Wave 5A: Dark-Launched Communities v2 — Reading Clubs & Hearth Sprints */
            'hw_community_club_list' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120, 'window' => 60],
            'hw_community_club_save' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 3600],
            'hw_community_club_checkpoint_save' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 40, 'window' => 3600],
            'hw_community_sprint_list' => ['mutating' => false, 'auth' => 'guest', 'nonce' => 'hw_story_nonce', 'limit' => 120, 'window' => 60],
            'hw_community_sprint_start' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 3600],
            'hw_community_sprint_join' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
            'hw_community_sprint_log' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 60, 'window' => 60],
        ];

        /**
         * Extend or retune the AJAX registry.
         *
         * @param array<string,array<string,mixed>> $registry
         */
        $registry = (array) apply_filters('hw_ajax_action_registry', $registry);

        return $registry;
    }
}

if (!function_exists('hw_ajax_registry_flush_cache')) {
    /**
     * Drop the memoized registry so hw_ajax_action_registry() re-runs its filter.
     *
     * The registry is static in production, so the memo is never invalidated at
     * runtime. Tests need it, and so would any late-registering plugin that
     * hooks hw_ajax_action_registry after something has already read the table.
     */
    function hw_ajax_registry_flush_cache() {
        hw_ajax_action_registry(true);
    }
}

if (!function_exists('hw_ajax_descriptor')) {
    /**
     * Normalized descriptor for an action, or null when it is not ours.
     *
     * @param string $action
     * @return array{mutating:bool,auth:string,nonce:string,limit:int,window:int}|null
     */
    function hw_ajax_descriptor($action) {
        $action = (string) $action;
        $registry = hw_ajax_action_registry();
        if (!isset($registry[$action]) || !is_array($registry[$action])) {
            return null;
        }
        $descriptor = $registry[$action];
        return [
            'mutating' => !isset($descriptor['mutating']) || (bool) $descriptor['mutating'],
            'auth' => isset($descriptor['auth']) ? (string) $descriptor['auth'] : 'login',
            'nonce' => isset($descriptor['nonce']) ? (string) $descriptor['nonce'] : 'hw_story_nonce',
            'limit' => max(1, (int) ($descriptor['limit'] ?? 20)),
            'window' => max(1, (int) ($descriptor['window'] ?? 60)),
            'rest' => !empty($descriptor['rest']),
        ];
    }
}

if (!function_exists('hw_ajax_registry_guard')) {
    /**
     * Pre-dispatch auth and rate-limit enforcement.
     *
     * admin-ajax.php fires `admin_init` (line 45 in WP 7.0) well before it
     * dispatches `wp_ajax_{action}` (line 192), so this runs first for every
     * action without touching a single handler.
     *
     * Only registered actions are enforced. Unregistered actions pass through
     * untouched, because WordPress core, Pods and other plugins all use
     * admin-ajax and are not ours to police. Completeness for Hearthwrite's own
     * actions is guaranteed statically by the DriftCheck rule instead.
     */
    function hw_ajax_registry_guard() {
        if (!function_exists('wp_doing_ajax') || !wp_doing_ajax()) {
            return;
        }

        // Reading the action name is not a state change and precedes the
        // handler's own nonce verification by design.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['action'])) : '';
        if ($action === '') {
            return;
        }

        $descriptor = hw_ajax_descriptor($action);
        if ($descriptor === null) {
            return;
        }

        hw_ajax_registry_enforce_auth($action, $descriptor);
        hw_ajax_registry_enforce_limit($action, $descriptor);

        // Lazily load Clay story review tab handlers when requested via admin-ajax.php.
        if ($action === 'hw_get_story_reviews' && !function_exists('hw_ajax_get_story_reviews')) {
            $clay_tabs = dirname(__DIR__) . '/story-reader/HearthWriteStoryClayTabs.php';
            if (is_readable($clay_tabs)) {
                require_once $clay_tabs;
            }
        }

        // Lazily load Deep Analytics ingestion & conversion hooks on drop-off, completion, or follow AJAX.
        if (
            in_array($action, ['hw_track_chapter_dropoff', 'hw_complete_chapter', 'hw_track_scroll_milestone', 'hw_toggle_interaction', 'hw_set_reader_status'], true)
            && !function_exists('hw_analytics_deep_install')
        ) {
            $deep_analytics = dirname(__DIR__) . '/studio/HearthWriteAnalyticsDeepData.php';
            if (is_readable($deep_analytics)) {
                require_once $deep_analytics;
            }
        }

        // Lazily load Wave 3 Author Shout-Out Swap handlers.
        if (
            in_array($action, ['hw_shoutout_invite', 'hw_shoutout_respond', 'hw_shoutout_end', 'hw_shoutout_list'], true)
            && !function_exists('hw_shoutouts_install')
        ) {
            $shoutouts = dirname(__DIR__) . '/studio/HearthWriteShoutouts.php';
            if (is_readable($shoutouts)) {
                require_once $shoutouts;
            }
        }

        // Lazily load Wave 3 Beta Circles & Redlines handlers.
        if (
            in_array($action, ['hw_beta_circle_save', 'hw_beta_circle_share', 'hw_beta_note_resolve_redline', 'hw_beta_redline_list'], true)
            && !function_exists('hw_beta_circles_install')
        ) {
            $beta_circles = dirname(__DIR__) . '/studio/HearthWriteBetaCircles.php';
            if (is_readable($beta_circles)) {
                require_once $beta_circles;
            }
        }

        // Lazily load Wave 3 Reader Codex & Arc Recaps handlers.
        if (
            in_array($action, ['hw_reader_codex_payload', 'hw_arc_recap_save'], true)
            && !function_exists('hw_reader_codex_install')
        ) {
            $reader_codex = dirname(__DIR__) . '/story-reader/HearthWriteReaderCodex.php';
            if (is_readable($reader_codex)) {
                require_once $reader_codex;
            }
        }

        // Lazily load Wave 3 Prompt-to-Story promotion handler.
        if ($action === 'hw_arena_promote_to_story' && !function_exists('hw_ajax_arena_promote_to_story')) {
            $arena_ajax = dirname(__DIR__) . '/content/HearthWriteArenaAjax.php';
            if (is_readable($arena_ajax)) {
                require_once $arena_ajax;
            }
        }

        // Lazily load Wave 4A Public Curated Shelves & Taste Neighbors handlers.
        if (
            in_array($action, ['hw_toggle_list_follow', 'hw_public_shelves_for_story', 'hw_save_taste_neighbors_pref'], true)
            && !function_exists('hw_public_shelves_install')
        ) {
            $public_shelves = dirname(__DIR__) . '/core/HearthWritePublicShelves.php';
            if (is_readable($public_shelves)) {
                require_once $public_shelves;
            }
        }

        // Lazily load Wave 4B Early Readers milestone thank-you handler.
        if ($action === 'hw_author_milestone_thank_you' && !function_exists('hw_early_readers_install')) {
            $early_readers = dirname(__DIR__) . '/story-reader/HearthWriteEarlyReaders.php';
            if (is_readable($early_readers)) {
                require_once $early_readers;
            }
        }

        // Lazily load Wave 5A Communities v2 Reading Clubs handlers.
        if (
            in_array($action, ['hw_community_club_list', 'hw_community_club_save', 'hw_community_club_checkpoint_save'], true)
            && !function_exists('hw_social_reading_clubs_install')
        ) {
            $reading_clubs = dirname(__DIR__) . '/social/HearthWriteSocialReadingClubs.php';
            if (is_readable($reading_clubs)) {
                require_once $reading_clubs;
            }
        }

        // Lazily load Wave 5A Communities v2 Hearth Sprints handlers.
        if (
            in_array($action, ['hw_community_sprint_list', 'hw_community_sprint_start', 'hw_community_sprint_join', 'hw_community_sprint_log'], true)
            && !function_exists('hw_social_sprints_install')
        ) {
            $sprints = dirname(__DIR__) . '/social/HearthWriteSocialSprints.php';
            if (is_readable($sprints)) {
                require_once $sprints;
            }
        }
    }
}
add_action('admin_init', 'hw_ajax_registry_guard', 0);

if (!function_exists('hw_ajax_registry_enforce_auth')) {
    /**
     * @param string $action
     * @param array{mutating:bool,auth:string,nonce:string,limit:int,window:int} $descriptor
     */
    function hw_ajax_registry_enforce_auth($action, array $descriptor) {
        $auth = $descriptor['auth'];
        if ($auth === 'guest') {
            return;
        }

        if (!is_user_logged_in()) {
            wp_send_json_error([
                'code' => 'login_required',
                'message' => __('Please log in to continue.', 'default'),
            ], 401);
        }

        if (strpos($auth, 'cap:') === 0) {
            $capability = substr($auth, 4);
            if ($capability !== '' && !current_user_can($capability)) {
                wp_send_json_error([
                    'code' => 'forbidden',
                    'message' => __('You do not have permission to do that.', 'default'),
                ], 403);
            }
        }
    }
}

if (!function_exists('hw_ajax_registry_enforce_limit')) {
    /**
     * @param string $action
     * @param array{mutating:bool,auth:string,nonce:string,limit:int,window:int} $descriptor
     */
    function hw_ajax_registry_enforce_limit($action, array $descriptor) {
        if (!function_exists('hw_rate_limit_allow')) {
            return;
        }

        // Distinct bucket prefix so this envelope never shares a counter with a
        // handler's own tighter internal limit.
        $bucket = 'reg_' . $action;
        if (hw_rate_limit_allow($bucket, $descriptor['limit'], $descriptor['window'])) {
            return;
        }

        /**
         * An action was rejected by the registry rate limit.
         *
         * @param string $action
         * @param array<string,mixed> $descriptor
         */
        do_action('hw_ajax_rate_limited', $action, $descriptor);

        wp_send_json_error([
            'code' => 'rate_limited',
            'message' => __('Slow down; try again shortly.', 'default'),
            'retry_after' => $descriptor['window'],
        ], 429);
    }
}
