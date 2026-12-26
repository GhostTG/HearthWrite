<?php
/**
 * Split module from HearthWriteCosmeticsLoadout.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_render_loadout_panel')) {
    /**
     * Render the full Cosmetic Loadout & Slot Organizer panel.
     *
     * @param int $user_id
     * @return string
     */
    function hw_cosmetics_render_loadout_panel($user_id) {
        $snap = hw_cosmetics_loadout_snapshot($user_id);
        $user = $snap['user'];
        $pv = $snap['preview'];
        $room = $snap['room_theme'];
        $cursor = $snap['cursor_fx'];
        $pack_class = $snap['pack_id'] !== '' ? ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($snap['pack_id']) : '';

        ob_start();
        ?>
        <div class="m2c-loadout" data-hw-loadout-root>
            <section class="lib-slab m2c-stage" aria-label="<?php esc_attr_e('Applied Cosmetics Preview', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Applied Look', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill lib-count" data-hw-loadout-count><?php echo esc_html(sprintf(__('%d active', 'default'), (int) $snap['active_count'])); ?></span>
                        <a class="clay-pill section-link" href="<?php echo esc_url(home_url('/profile/')); ?>"><?php esc_html_e('View Profile', 'default'); ?></a>
                    </div>
                </header>

                <div class="m2c-stage__grid">
                    <div class="md-well m2c-stage__card m2c-stage__identity<?php echo esc_attr($pack_class); ?>" data-hw-stage-identity>
                        <div class="m2c-stage__banner" data-hw-stage-banner<?php echo $pv['banner_url'] !== '' ? '' : ' data-empty="1"'; ?>>
                            <?php if ($pv['banner_url'] !== '') : ?>
                                <img src="<?php echo esc_url($pv['banner_url']); ?>" alt="" loading="lazy" decoding="async" />
                            <?php else : ?>
                                <span class="m2c-stage__banner-empty"><?php esc_html_e('Default banner', 'default'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="m2c-stage__hero-row">
                            <span class="m2c-stage__av-wrap" data-hw-stage-av-lg>
                                <img class="hw-profile__avatar m2c-stage__av" src="<?php echo esc_url($user['avatar']); ?>" alt="" width="112" height="112" loading="lazy" decoding="async" />
                                <?php echo $pv['frame_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </span>
                            <div class="m2c-stage__id-meta">
                                <div class="m2c-stage__name" data-hw-stage-name>
                                    <?php if ($pv['username_effect'] !== '') : ?>
                                        <span class="hw-uname--<?php echo esc_attr(sanitize_html_class($pv['username_effect'])); ?>"><?php echo esc_html($user['name']); ?></span>
                                    <?php else : ?>
                                        <span><?php echo esc_html($user['name']); ?></span>
                                    <?php endif; ?>
                                    <?php echo $pv['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                                <div class="m2c-stage__comment" aria-label="<?php esc_attr_e('Comment preview', 'default'); ?>">
                                    <span class="m2c-stage__av-sm" data-hw-stage-av-sm>
                                        <img class="hw-profile__avatar" src="<?php echo esc_url($user['avatar']); ?>" alt="" width="34" height="34" loading="lazy" decoding="async" />
                                        <?php echo $pv['frame_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                    <div class="m2c-stage__comment-body">
                                        <span class="m2c-stage__comment-author" data-hw-stage-comment-name>
                                            <?php if ($pv['username_effect'] !== '') : ?>
                                                <span class="hw-uname--<?php echo esc_attr(sanitize_html_class($pv['username_effect'])); ?>"><?php echo esc_html($user['name']); ?></span>
                                            <?php else : ?>
                                                <span><?php echo esc_html($user['name']); ?></span>
                                            <?php endif; ?>
                                            <?php echo $pv['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        </span>
                                        <span class="m2c-stage__comment-line"><?php esc_html_e('Comment & community flair scale', 'default'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="md-well m2c-stage__card m2c-stage__room" data-hw-stage-room>
                        <div class="m2c-stage__card-head">
                            <h3><?php esc_html_e('Room & Theme', 'default'); ?></h3>
                            <span class="m2c-stage__room-name" data-hw-stage-room-label><?php echo esc_html($room['label']); ?></span>
                        </div>
                        <div class="m2c-stage__window" data-hw-stage-window>
                            <?php if ($room['window_url'] !== '') : ?>
                                <img src="<?php echo esc_url($room['window_url']); ?>" alt="" loading="lazy" decoding="async" />
                            <?php else : ?>
                                <span class="m2c-room-card__default" aria-hidden="true"></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="md-well m2c-stage__card m2c-stage__fx" data-hw-stage-fx>
                        <div class="m2c-stage__card-head">
                            <h3><?php esc_html_e('Reader & Cursor Activation', 'default'); ?></h3>
                            <span class="md-chip" data-hw-stage-cursor-label><?php echo esc_html($cursor['label']); ?></span>
                        </div>
                        <div class="m2c-stage__reader-card<?php echo !empty($pv['paper_key']) ? ' is-paper-' . esc_attr(sanitize_html_class((string) $pv['paper_key'])) : ''; ?>" data-hw-stage-divider>
                            <div class="m2c-stage__reader-meta">
                                <span class="m2c-part-chip is-on"><b><?php esc_html_e('Paper:', 'default'); ?></b><span><?php echo esc_html((string) ($pv['paper_name'] ?? __('Clay Parchment', 'default'))); ?></span></span>
                                <span class="m2c-part-chip<?php echo $pv['divider_url'] !== '' ? ' is-on' : ''; ?>"><b><?php esc_html_e('Divider:', 'default'); ?></b><span><?php echo esc_html((string) ($pv['divider_name'] ?? __('Default ornament', 'default'))); ?></span></span>
                            </div>
                            <p class="m2c-stage__reader-prose"><?php esc_html_e('The lantern glass held a quiet ring of ember light as she turned the last page of the ledger.', 'default'); ?></p>
                            <div class="m2c-stage__reader-orn">
                                <?php if ($pv['divider_url'] !== '') : ?>
                                    <img class="m2c-stage__divider-img" src="<?php echo esc_url($pv['divider_url']); ?>" alt="" loading="lazy" decoding="async" />
                                <?php else : ?>
                                    <span class="m2c-stage__divider-rule" aria-hidden="true"></span>
                                    <span class="m2c-stage__divider-default" aria-hidden="true">✦</span>
                                    <span class="m2c-stage__divider-rule" aria-hidden="true"></span>
                                <?php endif; ?>
                            </div>
                            <p class="m2c-stage__reader-prose is-muted"><?php esc_html_e('Outside, rain tapped along the walnut sill.', 'default'); ?></p>
                        </div>
                        <div class="m2c-stage__cursor-pad<?php echo ($cursor['scope'] ?? 'activities') !== 'off' ? ' is-active' : ''; ?>" data-hw-cursor-pad tabindex="0" role="button" aria-label="<?php esc_attr_e('Interactive cursor spark preview pad', 'default'); ?>">
                            <div class="m2c-stage__cursor-pad-top">
                                <span class="m2c-part-chip is-on"><b><?php esc_html_e('Cursor FX:', 'default'); ?></b><span data-hw-stage-typing-name><?php echo esc_html((string) ($pv['typing_name'] ?? __('Ember Sparks', 'default'))); ?></span></span>
                                <span class="m2c-part-chip<?php echo !empty($pv['action_key']) ? ' is-on' : ''; ?>"><b><?php esc_html_e('Action:', 'default'); ?></b><span data-hw-stage-action-name><?php echo esc_html((string) ($pv['action_name'] ?? __('Default', 'default'))); ?></span></span>
                            </div>
                            <div class="m2c-stage__cursor-pad-desc" data-hw-stage-cursor-desc><?php echo esc_html((string) ($cursor['description'] ?? '')); ?></div>
                            <div class="m2c-stage__cursor-sparks" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
                        </div>
                        <div class="m2c-stage__cursor-bar">
                            <div class="m2c-cursor-seg" role="radiogroup" aria-label="<?php esc_attr_e('Cursor spark activation', 'default'); ?>">
                                <?php foreach ($cursor['labels'] as $ckey => $clabel) : ?>
                                    <label class="m2c-cursor-opt">
                                        <input type="radio" name="hw_loadout_cursor_fx" value="<?php echo esc_attr($ckey); ?>" <?php checked($cursor['scope'], $ckey); ?> data-hw-loadout-cursor />
                                        <span><?php echo esc_html($clabel); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="cbtn sm m2c-spark-test" data-hw-spark-test><?php esc_html_e('Test sparks', 'default'); ?></button>
                        </div>
                    </div>
                </div>
            </section>

            <section class="lib-slab m2c-board" aria-label="<?php esc_attr_e('Cosmetic Slots', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Cosmetic Slots', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="m2c-legend">
                            <span class="m2c-badge-dot is-eq"></span><?php esc_html_e('Equipped', 'default'); ?>
                            <span class="m2c-badge-dot is-pack"></span><?php esc_html_e('From Bundle', 'default'); ?>
                            <span class="m2c-badge-dot is-ov"></span><?php esc_html_e('Overrides Bundle', 'default'); ?>
                        </span>
                    </div>
                </header>

                <div class="m2c-groups" data-hw-loadout-groups>
                    <?php echo hw_cosmetics_render_loadout_groups($snap); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </section>

            <div class="m2c-drawer" data-hw-slot-drawer hidden role="dialog" aria-modal="true" aria-labelledby="hw-slot-drawer-title">
                <div class="m2c-drawer__backdrop" data-hw-slot-drawer-close></div>
                <div class="m2c-drawer__sheet">
                    <header class="m2c-drawer__head">
                        <div>
                            <h2 id="hw-slot-drawer-title" class="m2c-drawer__title" data-hw-slot-drawer-title></h2>
                            <div class="m2c-drawer__meta" data-hw-slot-drawer-meta></div>
                        </div>
                        <button type="button" class="cbtn sm" data-hw-slot-drawer-close><?php esc_html_e('Done', 'default'); ?></button>
                    </header>
                    <div class="m2c-drawer__body" data-hw-slot-drawer-body></div>
                    <footer class="m2c-drawer__foot" data-hw-slot-drawer-foot></footer>
                </div>
            </div>
        </div>
        <script type="application/json" data-hw-loadout-json><?php echo wp_json_encode($snap); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_cosmetics_render_loadout_groups')) {
    /**
     * Render grouped slot cards from a loadout snapshot.
     *
     * @param array<string,mixed> $snap
     * @return string
     */
    function hw_cosmetics_render_loadout_groups(array $snap) {
        $avatar = (string) ($snap['user']['avatar'] ?? '');
        $uname = (string) ($snap['user']['name'] ?? 'Reader');
        ob_start();
        foreach (($snap['groups'] ?? []) as $grp) :
            ?>
            <div class="m2c-group" data-hw-slot-group="<?php echo esc_attr((string) $grp['group']); ?>">
                <h3 class="m2c-group__title"><?php echo esc_html((string) $grp['title']); ?></h3>
                <div class="m2c-slot-grid">
                    <?php foreach (($grp['slots'] ?? []) as $slot) :
                        $state = (string) ($slot['state'] ?? 'empty');
                        $skey = (string) ($slot['key'] ?? '');
                        $img = (string) ($slot['active_img'] ?? '');
                        $scale = !empty($slot['active_scale']) ? (float) $slot['active_scale'] : 1.72;
                        $sw = is_array($slot['active_swatch'] ?? null) ? $slot['active_swatch'] : [];
                        $part_key = (string) ($slot['part_key'] ?? '');
                        ?>
                        <article class="md-well m2c-slot is-<?php echo esc_attr(sanitize_html_class($state)); ?>"
                                 data-hw-slot-card="<?php echo esc_attr($skey); ?>">
                            <div class="m2c-slot__thumb">
                                <?php if (($skey === 'avatar_frame' || $skey === 'theme_pack') && $img !== '') : ?>
                                    <span class="m2c-slot__av-wrap">
                                        <img class="m2c-slot__av" src="<?php echo esc_url($avatar); ?>" alt="" width="44" height="44" loading="lazy" decoding="async" />
                                        <img class="m2c-slot__av-frame" src="<?php echo esc_url($img); ?>" alt="" style="--hw-frame-scale:<?php echo esc_attr(sprintf('%.2f', $scale)); ?>" loading="lazy" decoding="async" />
                                    </span>
                                <?php elseif ($skey === 'username_fx' && $state !== 'empty' && !empty($slot['active_key'])) : ?>
                                    <span class="m2c-slot__uname-sample hw-uname--<?php echo esc_attr(sanitize_html_class((string) $slot['active_key'])); ?>"><?php echo esc_html($uname); ?></span>
                                <?php elseif ($skey === 'badge' && $state !== 'empty' && $img === '' && function_exists('hw_cosmetics_badge_svg')) : ?>
                                    <span class="m2c-pv-badge__medallion is-slot" aria-hidden="true"><?php echo hw_cosmetics_badge_svg((string) ($slot['active_key'] ?? ''), 38); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <?php elseif ($skey === 'reader_divider' && $state !== 'empty' && $img === '') : ?>
                                    <span class="m2c-pv-divider is-slot" aria-hidden="true"><span class="m2c-pv-divider__line"></span><span class="m2c-pv-divider__glyph">✦</span><span class="m2c-pv-divider__line is-short"></span></span>
                                <?php elseif ($skey === 'reader_paper' && $state !== 'empty') : ?>
                                    <span class="m2c-pv-paper is-slot" aria-hidden="true"><span class="m2c-pv-paper__excerpt"><?php esc_html_e('Aa · Prose', 'default'); ?></span></span>
                                <?php elseif (($skey === 'typing_fx' || $skey === 'action_fx') && $state !== 'empty') : ?>
                                    <span class="m2c-pv-fx is-slot" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span></span>
                                <?php elseif ($img !== '') : ?>
                                    <img class="m2c-slot__img<?php echo ($skey === 'room_theme' || $part_key === 'window') ? ' is-cover' : ''; ?>" src="<?php echo esc_url($img); ?>" alt="" loading="lazy" decoding="async" />
                                <?php elseif ($slot['kind'] === 'theme_part' && !empty($sw['bg'])) : ?>
                                    <span class="m2c-slot__theme-swatch m2c-slot__theme-swatch--<?php echo esc_attr(sanitize_html_class($part_key)); ?>"
                                          style="--sw-bg:<?php echo esc_attr((string) $sw['bg']); ?>;--sw-ac:<?php echo esc_attr((string) ($sw['accent'] ?? $sw['bg'])); ?>;--sw-tx:<?php echo esc_attr((string) ($sw['text'] ?? $sw['bg'])); ?>;"
                                          aria-hidden="true"><i></i><i></i><i></i></span>
                                <?php elseif ($skey === 'room_theme') : ?>
                                    <span class="m2c-room-card__default" aria-hidden="true"></span>
                                <?php else : ?>
                                    <span class="m2c-slot__glyph is-empty" aria-hidden="true">○</span>
                                <?php endif; ?>
                            </div>
                            <div class="m2c-slot__body">
                                <div class="m2c-slot__head">
                                    <span class="m2c-slot__label"><?php echo esc_html((string) $slot['label']); ?></span>
                                    <span class="m2c-slot__pill is-<?php echo esc_attr(sanitize_html_class($state)); ?>"><?php echo esc_html((string) $slot['source_label']); ?></span>
                                </div>
                                <div class="m2c-slot__name"><?php echo esc_html((string) $slot['active_name']); ?></div>
                                <div class="m2c-slot__rule"><?php echo esc_html((string) $slot['rule']); ?></div>
                                <?php if (!empty($slot['conflict_note'])) : ?>
                                    <div class="m2c-slot__conflict"><?php echo esc_html((string) $slot['conflict_note']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="m2c-slot__foot">
                                <span class="m2c-slot__owned"><?php echo esc_html(sprintf(__('%d owned', 'default'), (int) ($slot['owned_count'] ?? 0))); ?></span>
                                <div class="m2c-slot__btns">
                                    <?php if (!empty($slot['can_unequip'])) : ?>
                                        <button type="button" class="cbtn sm" data-hw-slot-clear="<?php echo esc_attr((string) $slot['unequip_cat']); ?>"><?php echo $slot['kind'] === 'theme_part' ? esc_html__('Reset', 'default') : esc_html__('Clear', 'default'); ?></button>
                                    <?php endif; ?>
                                    <button type="button" class="cbtn sm<?php echo $state === 'empty' && (int) ($slot['owned_count'] ?? 0) > 0 ? ' pri' : ''; ?>" data-hw-slot-open="<?php echo esc_attr($skey); ?>">
                                        <?php echo $state === 'empty' ? esc_html__('Equip', 'default') : esc_html__('Swap', 'default'); ?>
                                    </button>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
        endforeach;
        return (string) ob_get_clean();
    }
}

