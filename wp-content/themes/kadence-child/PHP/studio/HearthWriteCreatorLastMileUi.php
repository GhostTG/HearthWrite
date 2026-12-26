<?php
/**
 * Wave 3C UI Audit — Visible Clay UI panels for:
 * 1. Studio -> Promotions: Hearth Recs & Author Swaps (wired to HearthWriteStoryRecs.php)
 * 2. /settings/ & Story Follow Popover: Reader Digest Cadence
 * 3. Studio -> Community / Audience: Subscriber CSV Export & Announcement Composer
 * 4. Studio -> Chapters: KU / Retail Volume Stubbing + Interactive Chapter Atlas Map Embed
 * 5. Chapter Reader Pre/Post Notes: Interactive Atlas Map Card
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_creator_last_mile_enqueue_ui')) {
    function hw_creator_last_mile_enqueue_ui(): void {
        static $enqueued = false;
        if ($enqueued || !function_exists('wp_enqueue_style')) {
            return;
        }
        $enqueued = true;
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $min = (!defined('SCRIPT_DEBUG') || !SCRIPT_DEBUG);

        $css_rel = $min && is_readable($dir . '/CSS/HearthWriteCreatorLastMile.min.css')
            ? '/CSS/HearthWriteCreatorLastMile.min.css'
            : '/CSS/HearthWriteCreatorLastMile.css';
        if (is_readable($dir . $css_rel)) {
            wp_enqueue_style('hw-creator-last-mile', $uri . $css_rel, [], (string) filemtime($dir . $css_rel));
        }

        $js_rel = $min && is_readable($dir . '/JS/HearthWriteCreatorLastMile.min.js')
            ? '/JS/HearthWriteCreatorLastMile.min.js'
            : '/JS/HearthWriteCreatorLastMile.js';
        if (is_readable($dir . $js_rel)) {
            wp_enqueue_script('hw-creator-last-mile', $uri . $js_rel, [], (string) filemtime($dir . $js_rel), true);
            wp_localize_script('hw-creator-last-mile', 'HWCreatorLastMile', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_creator_last_mile'),
                'storyNonce' => wp_create_nonce('hw_story_nonce'),
            ]);
        }
    }
}

if (!function_exists('hw_creator_ui_hearth_recs_panel')) {
    /**
     * Studio -> Promotions: Hearth Recommendations & Author Swaps panel.
     *
     * @param array<string,mixed> $ctx
     */
    function hw_creator_ui_hearth_recs_panel(array $ctx): string {
        hw_creator_last_mile_enqueue_ui();
        $stories = is_array($ctx['published'] ?? null) ? $ctx['published'] : [];
        $uid = get_current_user_id();
        $first_story_id = 0;
        if (!empty($stories) && is_array($stories[0])) {
            $first_story_id = (int) ($stories[0]['id'] ?? 0);
        }
        $active_recs = ($first_story_id > 0 && function_exists('hw_story_recs_get_active'))
            ? hw_story_recs_get_active($first_story_id)
            : [];
        $incoming = ($uid > 0 && function_exists('hw_story_recs_get_incoming_swaps'))
            ? hw_story_recs_get_incoming_swaps($uid)
            : [];

        ob_start();
        ?>
        <section class="hw-clm-panel" data-hw-clm-recs>
            <div class="hw-clm-head">
                <div>
                    <h3 class="hw-clm-title"><?php esc_html_e('Hearth Recommendations & Author Swaps', 'default'); ?></h3>
                    <p class="hw-clm-sub"><?php esc_html_e('Feature up to 3 fellow HearthWrite stories on your story page or propose a 1-click mutual swap.', 'default'); ?></p>
                </div>
                <span class="hw-clm-pill"><?php echo esc_html(sprintf(__('%d / 3 active', 'default'), count($active_recs))); ?></span>
            </div>

            <?php if (!empty($incoming)) : ?>
                <ul class="hw-clm-list" aria-label="<?php esc_attr_e('Incoming swap requests', 'default'); ?>">
                    <?php foreach ($incoming as $sw) : ?>
                        <li class="hw-clm-row">
                            <div class="hw-clm-row__meta">
                                <strong><?php echo esc_html((string) ($sw['to_title'] ?? __('Story swap request', 'default'))); ?></strong>
                                <span><?php echo esc_html((string) ($sw['blurb'] ?? '')); ?></span>
                            </div>
                            <div class="hw-clm-actions">
                                <button type="button" class="cbtn pri" data-hw-clm-swap-decision="accept" data-rec-id="<?php echo esc_attr((string) (int) ($sw['id'] ?? 0)); ?>"><?php esc_html_e('Accept swap', 'default'); ?></button>
                                <button type="button" class="cbtn" data-hw-clm-swap-decision="decline" data-rec-id="<?php echo esc_attr((string) (int) ($sw['id'] ?? 0)); ?>"><?php esc_html_e('Decline', 'default'); ?></button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($active_recs)) : ?>
                <ul class="hw-clm-list" aria-label="<?php esc_attr_e('Active recommendations', 'default'); ?>">
                    <?php foreach ($active_recs as $rec) : ?>
                        <li class="hw-clm-row">
                            <div class="hw-clm-row__meta">
                                <strong><?php echo esc_html((string) ($rec['title'] ?? __('Recommended Story', 'default'))); ?></strong>
                                <span><?php echo esc_html(sprintf(__('%1$d clicks · %2$s', 'default'), (int) ($rec['clicks'] ?? 0), !empty($rec['is_mutual']) ? __('Mutual swap', 'default') : __('One-way rec', 'default'))); ?></span>
                            </div>
                            <button type="button" class="cbtn" data-hw-clm-rec-remove data-from-story="<?php echo esc_attr((string) $first_story_id); ?>" data-to-story="<?php echo esc_attr((string) (int) ($rec['to_story_id'] ?? 0)); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form class="hw-clm-grid" data-hw-clm-rec-form>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Your story', 'default'); ?></span>
                    <select name="from_story_id">
                        <?php foreach ($stories as $st) : ?>
                            <option value="<?php echo esc_attr((string) (int) ($st['id'] ?? 0)); ?>"><?php echo esc_html((string) ($st['title'] ?? __('Untitled Story', 'default'))); ?></option>
                        <?php endforeach; ?>
                        <?php if (empty($stories)) : ?>
                            <option value="0"><?php esc_html_e('Publish a story first', 'default'); ?></option>
                        <?php endif; ?>
                    </select>
                </label>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Recommended story ID', 'default'); ?></span>
                    <input type="number" name="to_story_id" min="1" step="1" placeholder="e.g. 42" required />
                </label>
                <label class="hw-clm-field hw-clm-field--full">
                    <span><?php esc_html_e('Short pitch for readers (optional, 160 chars)', 'default'); ?></span>
                    <input type="text" name="blurb" maxlength="160" placeholder="<?php esc_attr_e('Why your readers will love this story…', 'default'); ?>" />
                </label>
                <div class="hw-clm-field hw-clm-field--full">
                    <label class="hw-clm-toggle">
                        <input type="checkbox" name="request_mutual" value="1" />
                        <span><?php esc_html_e('Request a mutual author swap', 'default'); ?></span>
                    </label>
                </div>
                <div class="hw-clm-field hw-clm-field--full hw-clm-actions">
                    <button type="submit" class="cbtn pri"><?php esc_html_e('Save recommendation', 'default'); ?></button>
                </div>
                <p class="hw-clm-msg hw-clm-field--full" data-hw-clm-msg hidden></p>
            </form>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_creator_ui_reader_digest_card')) {
    /**
     * /settings/#notifications: Reader chapter email digest cadence selector.
     */
    function hw_creator_ui_reader_digest_card(): string {
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $cadence = $uid > 0 ? (string) get_user_meta($uid, 'hw_reader_digest_cadence', true) : 'weekly';
        if (!in_array($cadence, ['off', 'instant', 'daily', 'weekly'], true)) {
            $cadence = 'weekly';
        }
        ob_start();
        ?>
        <div class="hw-clm-panel" data-hw-clm-digest-root>
            <div class="hw-clm-head">
                <div>
                    <h3 class="hw-clm-title"><?php esc_html_e('Chapter Update Digests', 'default'); ?></h3>
                    <p class="hw-clm-sub"><?php esc_html_e('Choose how often followed story updates bundle into your email digest.', 'default'); ?></p>
                </div>
            </div>
            <label class="hw-clm-field">
                <span><?php esc_html_e('Digest cadence', 'default'); ?></span>
                <select data-hw-clm-digest-select aria-label="<?php esc_attr_e('Digest cadence', 'default'); ?>">
                    <option value="off" <?php selected($cadence, 'off'); ?>><?php esc_html_e('Off — in-app inbox only', 'default'); ?></option>
                    <option value="instant" <?php selected($cadence, 'instant'); ?>><?php esc_html_e('Instant — each new chapter', 'default'); ?></option>
                    <option value="daily" <?php selected($cadence, 'daily'); ?>><?php esc_html_e('Daily digest', 'default'); ?></option>
                    <option value="weekly" <?php selected($cadence, 'weekly'); ?>><?php esc_html_e('Weekly digest', 'default'); ?></option>
                </select>
            </label>
            <p class="hw-clm-msg" data-hw-clm-msg hidden></p>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_creator_ui_follow_digest_popover')) {
    /**
     * Story Page Hero: compact Follow Digest cadence popover beside the Follow button.
     */
    function hw_creator_ui_follow_digest_popover(int $story_id, bool $is_following): string {
        if (!is_user_logged_in() || $story_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $cadence = (string) get_user_meta($uid, 'hw_reader_digest_cadence', true);
        if (!in_array($cadence, ['off', 'instant', 'daily', 'weekly'], true)) {
            $cadence = 'weekly';
        }
        ob_start();
        ?>
        <details class="hw-follow-digest" data-hw-clm-digest-root data-story-id="<?php echo esc_attr((string) $story_id); ?>">
            <summary class="hw-follow-digest__btn" aria-label="<?php esc_attr_e('Chapter digest cadence', 'default'); ?>">
                <span><?php echo esc_html($is_following ? __('Digest', 'default') : __('Updates', 'default')); ?></span>
            </summary>
            <div class="hw-follow-digest__menu">
                <strong><?php esc_html_e('Chapter email digest', 'default'); ?></strong>
                <select data-hw-clm-digest-select aria-label="<?php esc_attr_e('Digest cadence', 'default'); ?>">
                    <option value="off" <?php selected($cadence, 'off'); ?>><?php esc_html_e('Off (in-app only)', 'default'); ?></option>
                    <option value="instant" <?php selected($cadence, 'instant'); ?>><?php esc_html_e('Instant', 'default'); ?></option>
                    <option value="daily" <?php selected($cadence, 'daily'); ?>><?php esc_html_e('Daily digest', 'default'); ?></option>
                    <option value="weekly" <?php selected($cadence, 'weekly'); ?>><?php esc_html_e('Weekly digest', 'default'); ?></option>
                </select>
                <p class="hw-clm-msg" data-hw-clm-msg hidden></p>
            </div>
        </details>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_creator_ui_audience_mail_panel')) {
    /**
     * Studio -> Community / Audience: Subscriber CSV Export + Author Announcement Composer.
     */
    function hw_creator_ui_audience_mail_panel(int $user_id): string {
        hw_creator_last_mile_enqueue_ui();
        $dispatch_on = function_exists('hw_creator_email_dispatch_enabled') && hw_creator_email_dispatch_enabled();
        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        ob_start();
        ?>
        <section class="hw-clm-panel" data-hw-clm-audience-mail>
            <div class="hw-clm-head">
                <div>
                    <h3 class="hw-clm-title"><?php esc_html_e('Subscriber Mailing List & Announcements', 'default'); ?></h3>
                    <p class="hw-clm-sub"><?php esc_html_e('Export opted-in followers as CSV anytime or send a direct launch announcement to your readers.', 'default'); ?></p>
                </div>
                <span class="hw-clm-pill">
                    <?php echo esc_html($dispatch_on ? __('Email dispatch live', 'default') : __('Email dispatch paused (site flag OFF)', 'default')); ?>
                </span>
            </div>

            <div class="hw-clm-actions" style="margin-top:0;margin-bottom:16px;">
                <button type="button" class="cbtn" data-hw-clm-export-csv><?php esc_html_e('Export Subscribers (.csv)', 'default'); ?></button>
            </div>

            <form class="hw-clm-grid" data-hw-clm-announce-form>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Story audience', 'default'); ?></span>
                    <select name="story_id">
                        <?php foreach ($story_ids as $sid) : ?>
                            <option value="<?php echo esc_attr((string) (int) $sid); ?>"><?php echo esc_html(get_the_title((int) $sid) ?: sprintf(__('Story #%d', 'default'), (int) $sid)); ?></option>
                        <?php endforeach; ?>
                        <?php if (empty($story_ids)) : ?>
                            <option value="0"><?php esc_html_e('All followers', 'default'); ?></option>
                        <?php endif; ?>
                    </select>
                </label>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Announcement subject', 'default'); ?></span>
                    <input type="text" name="subject" maxlength="160" placeholder="<?php esc_attr_e('Book 2 launches Friday!', 'default'); ?>" required />
                </label>
                <label class="hw-clm-field hw-clm-field--full">
                    <span><?php esc_html_e('Message to opted-in followers', 'default'); ?></span>
                    <textarea name="body" maxlength="4000" placeholder="<?php esc_attr_e('Share release dates, bonus chapters, or print editions…', 'default'); ?>" required></textarea>
                </label>
                <div class="hw-clm-field hw-clm-field--full hw-clm-actions">
                    <button type="submit" class="cbtn pri"><?php esc_html_e('Send announcement', 'default'); ?></button>
                </div>
                <p class="hw-clm-msg hw-clm-field--full" data-hw-clm-msg hidden></p>
            </form>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_creator_ui_chapter_tools_panel')) {
    /**
     * Studio -> Chapters: KU Stubbed Volume controls + Interactive Chapter Atlas Map Embed.
     */
    function hw_creator_ui_chapter_tools_panel(int $story_id, int $user_id): string {
        if ($story_id <= 0 || $user_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'future'],
            'meta_key' => 'story_id',
            'meta_value' => (string) $story_id,
            'numberposts' => 50,
            'orderby' => 'date',
            'order' => 'ASC',
        ]);
        ob_start();
        ?>
        <section class="hw-clm-panel" data-hw-clm-chapter-tools>
            <div class="hw-clm-head">
                <div>
                    <h3 class="hw-clm-title"><?php esc_html_e('KU Volume Stubbing & Chapter Atlas Embeds', 'default'); ?></h3>
                    <p class="hw-clm-sub"><?php esc_html_e('Mark published retail/Kindle Unlimited volumes as stubbed on your TOC, or attach a spoiler-safe Atlas map card to chapter notes.', 'default'); ?></p>
                </div>
            </div>

            <form class="hw-clm-grid" data-hw-clm-stub-form>
                <input type="hidden" name="story_id" value="<?php echo esc_attr((string) $story_id); ?>" />
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Volume number', 'default'); ?></span>
                    <input type="number" name="volume_id" min="1" step="1" value="1" required />
                </label>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Retail / Kindle Unlimited URL', 'default'); ?></span>
                    <input type="url" name="retail_url" placeholder="https://www.amazon.com/dp/…" />
                </label>
                <div class="hw-clm-field hw-clm-field--full">
                    <label class="hw-clm-toggle">
                        <input type="checkbox" name="stubbed" value="1" />
                        <span><?php esc_html_e('Mark volume as Stubbed (shows KU / Retail badge on Story TOC)', 'default'); ?></span>
                    </label>
                </div>
                <div class="hw-clm-field hw-clm-field--full hw-clm-actions">
                    <button type="submit" class="cbtn pri"><?php esc_html_e('Save volume stub', 'default'); ?></button>
                </div>
                <p class="hw-clm-msg hw-clm-field--full" data-hw-clm-msg hidden></p>
            </form>

            <hr style="margin:18px 0;border:0;border-top:1px solid var(--cline);" />

            <form class="hw-clm-grid" data-hw-clm-atlas-form>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Chapter', 'default'); ?></span>
                    <select name="chapter_id">
                        <?php foreach ($chapters as $ch) : ?>
                            <option value="<?php echo esc_attr((string) $ch->ID); ?>"><?php echo esc_html($ch->post_title ?: sprintf(__('Chapter #%d', 'default'), $ch->ID)); ?></option>
                        <?php endforeach; ?>
                        <?php if (empty($chapters)) : ?>
                            <option value="0"><?php esc_html_e('Create a chapter first', 'default'); ?></option>
                        <?php endif; ?>
                    </select>
                </label>
                <label class="hw-clm-field">
                    <span><?php esc_html_e('Atlas Map ID (0 to detach)', 'default'); ?></span>
                    <input type="number" name="map_id" min="0" step="1" value="0" />
                </label>
                <div class="hw-clm-field hw-clm-field--full">
                    <label class="hw-clm-toggle">
                        <input type="checkbox" name="spoiler_safe" value="1" checked />
                        <span><?php esc_html_e('Spoiler-safe mode (hide pins beyond this chapter)', 'default'); ?></span>
                    </label>
                </div>
                <div class="hw-clm-field hw-clm-field--full hw-clm-actions">
                    <button type="submit" class="cbtn"><?php esc_html_e('Attach Atlas map card', 'default'); ?></button>
                </div>
                <p class="hw-clm-msg hw-clm-field--full" data-hw-clm-msg hidden></p>
            </form>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_chapter_atlas_map_embed_html')) {
    /**
     * Render spoiler-safe Interactive Chapter Atlas Map card inside chapter pre/post notes.
     */
    function hw_chapter_atlas_map_embed_html(int $chapter_id): string {
        if ($chapter_id <= 0 || !function_exists('get_post_meta')) {
            return '';
        }
        $meta = get_post_meta($chapter_id, 'hw_chapter_atlas_map', true);
        if (!is_array($meta) || empty($meta['map_id'])) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $map_id = (int) $meta['map_id'];
        $safe = !empty($meta['spoiler_safe']);
        $story_id = (int) get_post_meta($chapter_id, 'story_id', true);
        $atlas_url = $story_id > 0 ? add_query_arg(['hw_atlas_map' => $map_id], get_permalink($story_id) ?: home_url('/')) : home_url('/');

        return '<aside class="hw-chapter-atlas-card" data-hw-chapter-atlas-card data-map-id="' . esc_attr((string) $map_id) . '" data-spoiler-safe="' . ($safe ? '1' : '0') . '">'
            . '<div class="hw-chapter-atlas-card__meta">'
            . '<span class="hw-chapter-atlas-card__eyebrow">' . esc_html($safe ? __('Spoiler-safe Reader Atlas', 'default') : __('Interactive Reader Atlas', 'default')) . '</span>'
            . '<strong class="hw-chapter-atlas-card__title">' . esc_html(sprintf(__('Explore Chapter Map #%d', 'default'), $map_id)) . '</strong>'
            . '</div>'
            . '<a class="cbtn" href="' . esc_url($atlas_url) . '">' . esc_html__('Open Atlas Map', 'default') . '</a>'
            . '</aside>';
    }
}
