<?php
/**
 * Wave 2A — Studio Tier Builder & Chapter Advance Gate Controls.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_studio_memberships_panel_html')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_studio_memberships_panel_html(array $ctx): string {
        $uid = get_current_user_id();
        $tiers = function_exists('hw_author_membership_get_tiers') ? hw_author_membership_get_tiers($uid) : [];
        if ($tiers === []) {
            $tiers = [[
                'slug' => 'supporter',
                'title' => __('Supporter', 'default'),
                'embers' => 500,
                'price_cents' => 500,
                'absorb_fee' => false,
                'perk' => '',
                'advance_access' => true,
            ]];
        }
        $stories = is_array($ctx['published'] ?? null) ? $ctx['published'] : [];

        ob_start();
        ?>
        <div class="hw-studio-grid" data-hw-studio-memberships>
            <?php echo hw_mono_open(__('Membership Tiers', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <form class="hw-mono-form" data-hw-tier-builder>
                    <div class="hw-tier-rows" data-hw-tier-rows>
                        <?php foreach ($tiers as $idx => $tier) : ?>
                            <div class="hw-tier-row" data-hw-tier-row>
                                <input type="hidden" name="slug" value="<?php echo esc_attr((string) ($tier['slug'] ?? ('tier_' . ($idx + 1)))); ?>">
                                <label class="hw-mono-field">
                                    <span><?php esc_html_e('Tier name', 'default'); ?></span>
                                    <input type="text" name="title" value="<?php echo esc_attr((string) ($tier['title'] ?? '')); ?>" maxlength="60" required>
                                </label>
                                <label class="hw-mono-field">
                                    <span><?php esc_html_e('Embers / month', 'default'); ?></span>
                                    <input type="number" name="embers" min="100" max="50000" step="50" value="<?php echo esc_attr((string) ($tier['embers'] ?? 500)); ?>" required>
                                </label>
                                <label class="hw-mono-field">
                                    <span><?php esc_html_e('Card price (cents)', 'default'); ?></span>
                                    <input type="number" name="price_cents" min="100" max="50000" step="50" value="<?php echo esc_attr((string) ($tier['price_cents'] ?? 500)); ?>" required>
                                </label>
                                <label class="hw-mono-field">
                                    <span><?php esc_html_e('Perk', 'default'); ?></span>
                                    <input type="text" name="perk" value="<?php echo esc_attr((string) ($tier['perk'] ?? '')); ?>" maxlength="160">
                                </label>
                                <label class="hw-mono-check">
                                    <input type="checkbox" name="advance_access" value="1" <?php checked(!empty($tier['advance_access'])); ?>>
                                    <span><?php esc_html_e('Includes advance chapters', 'default'); ?></span>
                                </label>
                                <label class="hw-mono-check">
                                    <input type="checkbox" name="absorb_fee" value="1" <?php checked(!empty($tier['absorb_fee'])); ?>>
                                    <span><?php esc_html_e('Absorb card processing fee', 'default'); ?></span>
                                </label>
                                <button type="button" class="cbtn sm" data-hw-tier-remove><?php esc_html_e('Remove', 'default'); ?></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="hw-tier-actions">
                        <button type="button" class="cbtn sm" data-hw-tier-add><?php esc_html_e('Add tier', 'default'); ?></button>
                        <button type="submit" class="cbtn pri"><?php esc_html_e('Save tiers', 'default'); ?></button>
                    </div>
                    <p class="hw-mono-msg" data-hw-tier-msg hidden></p>
                </form>
            <?php echo hw_mono_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

            <?php echo hw_mono_open(__('Chapter Advance Gates', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($stories === []) : ?>
                    <p class="hw-studio-empty"><?php esc_html_e('Publish a story to configure advance chapters.', 'default'); ?></p>
                <?php else : ?>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Story', 'default'); ?></span>
                        <select data-hw-gate-story>
                            <option value=""><?php esc_html_e('Select a story', 'default'); ?></option>
                            <?php foreach ($stories as $story) : ?>
                                <?php if (!is_array($story)) { continue; } ?>
                                <option value="<?php echo esc_attr((string) ($story['id'] ?? 0)); ?>">
                                    <?php echo esc_html((string) ($story['title'] ?? '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="hw-gate-chapters" data-hw-gate-chapters></div>
                    <p class="hw-mono-msg" data-hw-gate-msg hidden></p>
                <?php endif; ?>
            <?php echo hw_mono_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <?php
        return (string) ob_get_clean()
            . (function_exists('hw_studio_ad_revshare_card_html') ? hw_studio_ad_revshare_card_html($uid) : '')
            . (function_exists('hw_studio_author_cosmetic_slot_html') ? hw_studio_author_cosmetic_slot_html($ctx) : '')
            . (function_exists('hw_studio_arc_downloads_card_html') ? hw_studio_arc_downloads_card_html($ctx) : '');
    }
}
