<?php
/**
 * Account Settings — Progress, Streaks, Timezone, Quiet Mode, Leaderboard Opt-Out
 * and Weekly Prompt alert preferences.
 *
 * Required by HearthWriteSettings.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_settings_timezone_choices')) {
    /**
     * Curated list of common IANA timezones (plus the user's currently saved timezone if custom).
     *
     * @param string $current_tz
     * @return array<string, string>
     */
    function hw_settings_timezone_choices(string $current_tz = ''): array {
        $zones = [
            'UTC' => 'UTC (Coordinated Universal Time)',
            'America/New_York' => 'America / New York (Eastern)',
            'America/Chicago' => 'America / Chicago (Central)',
            'America/Denver' => 'America / Denver (Mountain)',
            'America/Los_Angeles' => 'America / Los Angeles (Pacific)',
            'America/Anchorage' => 'America / Anchorage (Alaska)',
            'Pacific/Honolulu' => 'Pacific / Honolulu (Hawaii)',
            'America/Toronto' => 'America / Toronto',
            'America/Sao_Paulo' => 'America / Sao Paulo',
            'Europe/London' => 'Europe / London',
            'Europe/Dublin' => 'Europe / Dublin',
            'Europe/Paris' => 'Europe / Paris (CET)',
            'Europe/Berlin' => 'Europe / Berlin (CET)',
            'Europe/Athens' => 'Europe / Athens (EET)',
            'Asia/Dubai' => 'Asia / Dubai',
            'Asia/Kolkata' => 'Asia / Kolkata (IST)',
            'Asia/Singapore' => 'Asia / Singapore',
            'Asia/Tokyo' => 'Asia / Tokyo (JST)',
            'Asia/Seoul' => 'Asia / Seoul (KST)',
            'Australia/Sydney' => 'Australia / Sydney (AEST)',
            'Pacific/Auckland' => 'Pacific / Auckland (NZST)',
        ];
        $current_tz = trim($current_tz);
        if ($current_tz !== '' && !isset($zones[$current_tz])) {
            try {
                new DateTimeZone($current_tz);
                $zones = [$current_tz => $current_tz] + $zones;
            } catch (Exception $e) {
                // Ignore invalid saved timezone.
            }
        }
        return $zones;
    }
}

if (!function_exists('hw_settings_render_progression_panel')) {
    /**
     * Render the "Progress & Streaks" settings panel (Timezone, Quiet Mode, Leaderboard Opt-Out).
     */
    function hw_settings_render_progression_panel(int $uid): void {
        $uid = absint($uid);
        $saved_tz = trim((string) get_user_meta($uid, 'hw_tz', true));
        if ($saved_tz === '' && function_exists('hw_gam_user_timezone')) {
            $saved_tz = hw_gam_user_timezone($uid)->getName();
        }
        if ($saved_tz === '') {
            $saved_tz = 'UTC';
        }
        $tz_changed_at = (int) get_user_meta($uid, 'hw_tz_changed_at', true);
        $tz_lockout = defined('HW_STREAK_TZ_LOCKOUT_SECONDS') ? (int) HW_STREAK_TZ_LOCKOUT_SECONDS : 604800;
        $tz_locked_until = ($tz_changed_at > 0 && (time() - $tz_changed_at) < $tz_lockout)
            ? ($tz_changed_at + $tz_lockout)
            : 0;
        $quiet_mode = (string) get_user_meta($uid, 'hw_rpg_quiet_mode', true) === '1';
        $lb_opt_out = (string) get_user_meta($uid, 'hw_leaderboard_opt_out', true) === '1';
        $zones = hw_settings_timezone_choices($saved_tz);
        ?>
        <section class="hw-settings__panel" id="progression" data-hw-settings-panel="progression" hidden>
            <div class="hw-settings__panel-head">
                <h2><?php esc_html_e('Progress & streaks', 'default'); ?></h2>
                <p>
                    <?php esc_html_e('Tune Wanderer & Emberwright streaks, Quiet Mode, and public leaderboard visibility.', 'default'); ?>
                    <?php
                    if (function_exists('hw_guidebook_learn_more_link')) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped internally
                        echo ' ' . hw_guidebook_learn_more_link('progression', __('How progression works', 'default'));
                    }
                    ?>
                </p>
            </div>

            <div class="hw-settings__stack">
                <div class="hw-settings__card">
                    <h3><?php esc_html_e('Streak timezone', 'default'); ?></h3>
                    <p class="hw-settings__hint">
                        <?php esc_html_e('Your daily reading/writing streak day rolls over at midnight in this timezone. Can be changed once every 7 days.', 'default'); ?>
                    </p>
                    <?php if ($tz_locked_until > 0) : ?>
                        <p class="hw-settings__hint">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: unlock date */
                                __('Next timezone change available on %s.', 'default'),
                                wp_date(get_option('date_format'), $tz_locked_until)
                            ));
                            ?>
                        </p>
                    <?php endif; ?>
                    <form data-hw-settings-timezone class="hw-settings__form">
                        <label class="hw-settings__label">
                            <span><?php esc_html_e('Timezone (IANA)', 'default'); ?></span>
                            <select name="timezone" data-hw-tz-select <?php disabled($tz_locked_until > 0); ?>>
                                <?php foreach ($zones as $tz_val => $tz_label) : ?>
                                    <option value="<?php echo esc_attr($tz_val); ?>" <?php selected($saved_tz, $tz_val); ?>><?php echo esc_html($tz_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="hw-settings__actions">
                            <button type="submit" class="hw-settings__btn hw-settings__btn--primary" <?php disabled($tz_locked_until > 0); ?>><?php esc_html_e('Save timezone', 'default'); ?></button>
                            <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-tz-detect <?php disabled($tz_locked_until > 0); ?>><?php esc_html_e('Use browser timezone', 'default'); ?></button>
                            <?php
                            if (function_exists('hw_settings_render_field_msg')) {
                                hw_settings_render_field_msg('timezone');
                            }
                            ?>
                        </div>
                    </form>
                </div>

                <div class="hw-settings__card">
                    <h3><?php esc_html_e('Quiet Mode & leaderboards', 'default'); ?></h3>
                    <p class="hw-settings__hint">
                        <?php esc_html_e('Prefer calm reading and writing without game numbers? Toggle Quiet Mode or opt out of public leaderboards anytime.', 'default'); ?>
                    </p>
                    <form data-hw-settings-progression class="hw-settings__form">
                        <label class="hw-settings__check">
                            <input type="checkbox" name="quiet_mode" value="1" <?php checked($quiet_mode); ?> />
                            <span><?php esc_html_e('Quiet Mode (hide XP, streaks, quests, and celebration toasts)', 'default'); ?></span>
                        </label>
                        <label class="hw-settings__check">
                            <input type="checkbox" name="leaderboard_opt_out" value="1" <?php checked($lb_opt_out); ?> />
                            <span><?php esc_html_e('Hide me from public leaderboards (Craft Studies, Solo Studio, Weekly Prompts)', 'default'); ?></span>
                        </label>
                        <div class="hw-settings__actions">
                            <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Save progression prefs', 'default'); ?></button>
                            <?php
                            if (function_exists('hw_settings_render_field_msg')) {
                                hw_settings_render_field_msg('progression');
                            }
                            ?>
                        </div>
                    </form>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('hw_settings_render_arena_alerts_card')) {
    /**
     * Render Weekly Prompt alerts opt-in card inside the Notifications settings panel.
     */
    function hw_settings_render_arena_alerts_card(int $uid): void {
        $uid = absint($uid);
        $alerts_on = (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) === '1';
        ?>
        <div class="hw-settings__card">
            <h3><?php esc_html_e('Weekly Prompt alerts', 'default'); ?></h3>
            <p class="hw-settings__hint"><?php esc_html_e('Get notified when a new Weekly Prompt opens and 24 hours before your saved draft deadline.', 'default'); ?></p>
            <form data-hw-settings-arena-alerts class="hw-settings__form">
                <label class="hw-settings__check">
                    <input type="checkbox" name="arena_prompt_alerts" value="1" <?php checked($alerts_on); ?> />
                    <span><?php esc_html_e('Notify me each week when a new Weekly Prompt goes live', 'default'); ?></span>
                </label>
                <div class="hw-settings__actions">
                    <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Save prompt alerts', 'default'); ?></button>
                    <?php
                    if (function_exists('hw_settings_render_field_msg')) {
                        hw_settings_render_field_msg('arena_alerts');
                    }
                    ?>
                </div>
            </form>
        </div>
        <?php
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_settings_save_progression_prefs', static function () {
        if (!function_exists('hw_settings_ajax_require_user')) {
            wp_send_json_error(['message' => __('Unavailable.', 'default')], 500);
        }
        $uid = hw_settings_ajax_require_user();
        $updated = [];

        if (array_key_exists('quiet_mode', $_POST)) {
            $qm = !empty($_POST['quiet_mode']) ? '1' : '0';
            update_user_meta($uid, 'hw_rpg_quiet_mode', $qm);
            $updated['quiet_mode'] = ($qm === '1');
        }
        if (array_key_exists('leaderboard_opt_out', $_POST)) {
            $lb = !empty($_POST['leaderboard_opt_out']) ? '1' : '0';
            update_user_meta($uid, 'hw_leaderboard_opt_out', $lb);
            $updated['leaderboard_opt_out'] = ($lb === '1');
        }
        if (array_key_exists('arena_prompt_alerts', $_POST)) {
            $aa = !empty($_POST['arena_prompt_alerts']) ? '1' : '0';
            update_user_meta($uid, 'hw_arena_prompt_alerts', $aa);
            $updated['arena_prompt_alerts'] = ($aa === '1');
        }

        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($uid, 'progression_prefs_save', $updated);
        }

        wp_send_json_success([
            'message' => __('Preferences saved.', 'default'),
            'prefs' => $updated,
        ]);
    });
}
