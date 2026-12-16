<?php
/**
 * Full-page reader onboarding markup (Welcome to HearthWrite).
 *
 * @see docs/social-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

$hw_reader_onboarding_data = __DIR__ . '/HearthWriteReaderOnboardingData.php';
if (is_readable($hw_reader_onboarding_data)) {
    require_once $hw_reader_onboarding_data;
}

if (!function_exists('hw_reader_onboarding_render')) {
    /**
     * @param int $user_id
     * @param int $step
     * @return string
     */
    function hw_reader_onboarding_render(int $user_id, int $step): string {
        $step = max(1, min(4, $step));
        $tiles = hw_reader_onboarding_genre_tiles();
        if (!$tiles) {
            return '';
        }
        $saved = function_exists('hw_profile_reader_genre_prefs') ? hw_profile_reader_genre_prefs($user_id) : [];
        $selected = [];
        foreach ($tiles as $tile) {
            if (in_array($tile['slug'], $saved, true)) {
                $selected[] = $tile['slug'];
            }
        }
        $selected_count = count($selected);
        $story_ids = hw_reader_onboarding_story_ids($user_id, $selected);
        $stories = hw_reader_onboarding_story_rows($user_id, $story_ids);
        $writers = hw_reader_onboarding_writers($user_id, $story_ids);
        $tags = hw_reader_onboarding_tags();
        $reader_key = 'user_' . $user_id;
        $shelf_counts = hw_reader_onboarding_shelf_counts($reader_key);
        $shelf_labels = [
            'want_to_read' => __('Want to Read', 'default'),
            'currently_reading' => __('Reading', 'default'),
            'completed' => __('Finished', 'default'),
            'on_hold' => __('On hold', 'default'),
        ];
        $following = function_exists('hw_social_follow_list') ? hw_social_follow_list($user_id, 'following', 1, 8) : [];
        if (!is_array($following)) {
            $following = [];
        }
        $content = function_exists('hw_account_content_prefs_get')
            ? hw_account_content_prefs_get($user_id)
            : ['show_mature' => true, 'show_explicit' => false, 'blur_mature_covers' => true];
        if (empty($content['show_mature'])) {
            $mature = 'hide';
        } elseif (!empty($content['blur_mature_covers'])) {
            $mature = 'blur';
        } else {
            $mature = 'show';
        }
        $profile_url = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($user_id) : home_url('/profile/');
        $skip_url = add_query_arg('hw_genre_onboard', 'skip', $profile_url);
        $library_url = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('library', '/library/') : home_url('/library/');
        $explore_url = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('explore', '/explore/') : home_url('/explore/');
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');
        $following_shown = 0;
        foreach ($writers as $writer) {
            if (!empty($writer['following'])) {
                $following_shown++;
            }
        }
        $matched_ids = [];
        if ($selected) {
            foreach ($stories as $row) {
                if (array_intersect($row['genres'], $selected)) {
                    $matched_ids[$row['id']] = true;
                }
            }
        }
        $library_cards = [];
        foreach ($stories as $row) {
            if ($row['status'] === '') {
                $library_cards[] = $row;
            }
            if (count($library_cards) >= 3) {
                break;
            }
        }
        if (count($library_cards) < 3) {
            foreach ($stories as $row) {
                $known = false;
                foreach ($library_cards as $card) {
                    if ($card['id'] === $row['id']) {
                        $known = true;
                        break;
                    }
                }
                if ($known) {
                    continue;
                }
                $library_cards[] = $row;
                if (count($library_cards) >= 3) {
                    break;
                }
            }
        }
        $step_labels = [
            1 => __('Genres', 'default'),
            2 => __('Writers', 'default'),
            3 => __('Tags', 'default'),
            4 => __('Library', 'default'),
        ];
        $status_labels = $shelf_labels + ['dropped' => __('Dropped', 'default')];
        ob_start();
        ?>
        <main class="lib md md-m2 md-onb" id="onb-reader-<?php echo esc_attr((string) $step); ?>">
            <div
                class="hw-write hw-reader-onb"
                data-hw-reader-onboard
                data-step="<?php echo esc_attr((string) $step); ?>"
                data-nonce="<?php echo esc_attr($nonce); ?>"
                data-ajax="<?php echo esc_url($ajax); ?>"
                data-hw-genre-max="3"
                data-explicit="<?php echo !empty($content['show_explicit']) ? '1' : '0'; ?>"
                data-label-follow="<?php echo esc_attr__('Follow', 'default'); ?>"
                data-label-following="<?php echo esc_attr__('Following', 'default'); ?>"
                data-label-add="<?php echo esc_attr__('Add', 'default'); ?>"
                data-label-added="<?php echo esc_attr__('Added', 'default'); ?>"
            >
                <div class="lib-top">
                    <h1 class="lib-h1" id="hw-reader-onboard-title"><?php esc_html_e('Welcome to HearthWrite', 'default'); ?></h1>
                    <div class="lib-top-r">
                        <a class="cbtn" href="<?php echo esc_url($skip_url); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
                    </div>
                </div>
                <nav class="lib-slab m2o-steps" data-hw-reader-onboard-steps aria-label="<?php esc_attr_e('Reader onboarding steps', 'default'); ?>">
                    <ol>
                        <?php foreach ($step_labels as $index => $label) :
                            $is_active = $index === $step;
                            $is_done = $index < $step;
                            $state = $is_active ? ' on' : ($is_done ? ' done' : '');
                            ?>
                            <li class="m2o-st<?php echo esc_attr($state); ?>" data-hw-reader-step-target="<?php echo esc_attr((string) $index); ?>"<?php echo $is_active ? ' aria-current="step"' : ''; ?>>
                                <button type="button">
                                    <span class="m2o-n" aria-hidden="true">
                                        <span class="m2o-num"><?php echo esc_html((string) $index); ?></span>
                                        <span class="m2o-done"><?php hw_reader_onboarding_icon('check'); ?></span>
                                    </span>
                                    <b><?php echo esc_html($label); ?></b>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <span class="clay-pill lib-total" data-hw-reader-step-count><?php
                        echo wp_kses(
                            sprintf(
                                /* translators: 1: current step number, 2: total steps. */
                                __('Step <b>%1$d</b> of %2$d', 'default'),
                                $step,
                                4
                            ),
                            ['b' => []]
                        );
                    ?></span>
                </nav>

                <div data-hw-reader-onboard-step="1"<?php echo $step === 1 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Pick three genres', 'default'); ?></h2>
                                <div class="cshr">
                                    <span class="clay-pill lib-count" data-hw-genre-count><?php
                                        echo esc_html(sprintf(
                                            /* translators: 1: selected genres, 2: maximum. */
                                            __('%1$d of %2$d selected', 'default'),
                                            $selected_count,
                                            3
                                        ));
                                    ?></span>
                                </div>
                            </header>
                            <div class="m2o-tiles" role="group" aria-label="<?php esc_attr_e('Favorite genres', 'default'); ?>">
                                <?php foreach ($tiles as $tile) :
                                    $on = in_array($tile['slug'], $selected, true);
                                    $locked = !$on && $selected_count >= 3;
                                    ?>
                                    <button
                                        type="button"
                                        class="m2o-tile<?php echo $on ? ' on' : ''; ?>"
                                        data-hw-genre-tile
                                        data-genre="<?php echo esc_attr($tile['slug']); ?>"
                                        aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"
                                        <?php echo $locked ? 'disabled' : ''; ?>
                                    >
                                        <span class="m2o-tile-ico" aria-hidden="true"><?php hw_reader_onboarding_icon($tile['icon'] !== '' ? $tile['icon'] : 'book'); ?></span>
                                        <b><?php echo esc_html($tile['name']); ?></b>
                                        <span class="m2o-tick" aria-hidden="true"><?php hw_reader_onboarding_icon('check'); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back <?php echo $step === 1 ? 'disabled' : ''; ?>><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <button type="button" class="cbtn pri" data-hw-save-genres <?php echo $selected_count < 1 ? 'disabled' : ''; ?>><?php hw_reader_onboarding_icon('arrow-right'); ?><?php esc_html_e('Continue', 'default'); ?></button>
                            </div>
                        </section>
                        <aside class="lib-slab m2o-fill">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Your Explore will open with', 'default'); ?></h2></header>
                            <?php if ($stories) : ?>
                            <div class="m2o-covs md-scroll">
                                <?php foreach ($stories as $row) :
                                    $visible = !$selected || isset($matched_ids[$row['id']]);
                                    ?>
                                    <span class="ccv" data-hw-explore-cover data-genres="<?php echo esc_attr(implode(' ', $row['genres'])); ?>"<?php echo $visible ? '' : ' hidden'; ?>>
                                        <?php if ($row['cover'] !== '') : ?>
                                            <img src="<?php echo esc_url($row['cover']); ?>" alt="">
                                        <?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no published stories to preview yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </aside>
                    </div>
                </div>

                <div data-hw-reader-onboard-step="2"<?php echo $step === 2 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Follow writers', 'default'); ?></h2>
                                <div class="cshr">
                                    <span class="clay-pill lib-count" data-hw-writer-following><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: writers followed in this list. */
                                            __('%d following', 'default'),
                                            $following_shown
                                        ));
                                    ?></span>
                                </div>
                            </header>
                            <?php if ($writers) : ?>
                            <div class="md-well m2o-wl">
                                <?php foreach ($writers as $writer) : ?>
                                    <div class="m2o-wr" data-hw-writer="<?php echo esc_attr((string) $writer['id']); ?>">
                                        <span class="md-ini" aria-hidden="true">
                                            <?php if ($writer['avatar'] !== '') : ?>
                                                <img src="<?php echo esc_url($writer['avatar']); ?>" alt="">
                                            <?php else : ?>
                                                <?php echo esc_html($writer['initials']); ?>
                                            <?php endif; ?>
                                        </span>
                                        <div>
                                            <b><?php echo esc_html($writer['name']); ?></b>
                                            <span><?php
                                                echo esc_html(sprintf(
                                                    /* translators: %s: follower count. */
                                                    __('%s followers', 'default'),
                                                    number_format_i18n($writer['followers'])
                                                ));
                                            ?></span>
                                        </div>
                                        <span class="ccv th"><?php if ($writer['cover'] !== '') : ?><img src="<?php echo esc_url($writer['cover']); ?>" alt=""><?php endif; ?></span>
                                        <button
                                            type="button"
                                            class="cbtn sm<?php echo $writer['following'] ? ' is-active' : ''; ?>"
                                            data-hw-reader-follow
                                            data-user-id="<?php echo esc_attr((string) $writer['id']); ?>"
                                            data-name="<?php echo esc_attr($writer['name']); ?>"
                                            data-initials="<?php echo esc_attr($writer['initials']); ?>"
                                            aria-pressed="<?php echo $writer['following'] ? 'true' : 'false'; ?>"
                                        ><?php echo esc_html($writer['following'] ? __('Following', 'default') : __('Follow', 'default')); ?></button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no writers to follow yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <button type="button" class="cbtn pri" data-hw-reader-step-next><?php hw_reader_onboarding_icon('arrow-right'); ?><?php esc_html_e('Continue', 'default'); ?></button>
                            </div>
                        </section>
                    </div>
                </div>

                <div data-hw-reader-onboard-step="3"<?php echo $step === 3 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Tags on Explore', 'default'); ?></h2>
                            </header>
                            <?php if ($tags['total'] > 0) : ?>
                            <div class="m2o-tbar">
                                <label class="md-search">
                                    <?php hw_reader_onboarding_icon('search'); ?>
                                    <input type="search" data-hw-tag-search placeholder="<?php echo esc_attr(sprintf(
                                        /* translators: %d: number of tags in the catalog. */
                                        __('Search %d tags — tropes, settings, tone…', 'default'),
                                        $tags['total']
                                    )); ?>" aria-label="<?php echo esc_attr(sprintf(
                                        /* translators: %d: number of tags in the catalog. */
                                        __('Search %d tags — tropes, settings, tone…', 'default'),
                                        $tags['total']
                                    )); ?>">
                                </label>
                                <div class="md-scroll m2o-segw">
                                    <div class="lib-seg" role="group" aria-label="<?php esc_attr_e('Tag category', 'default'); ?>">
                                        <button type="button" class="on" data-hw-tag-filter="all" aria-pressed="true"><?php esc_html_e('All', 'default'); ?></button>
                                        <?php foreach ($tags['groups'] as $group) : ?>
                                            <button type="button" data-hw-tag-filter="<?php echo esc_attr($group['slug']); ?>" aria-pressed="false"><?php echo esc_html($group['pill']); ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="m2o-tgs">
                                <?php foreach ($tags['groups'] as $group) : ?>
                                    <section class="m2o-tg" data-hw-tag-group="<?php echo esc_attr($group['slug']); ?>">
                                        <header>
                                            <h3><?php echo esc_html($group['label']); ?></h3>
                                        </header>
                                        <div class="m2o-tgc">
                                            <?php foreach ($group['tags'] as $index => $tag) :
                                                $extra = $index >= 12;
                                                $tag_url = add_query_arg($group['slug'], $tag['slug'], $explore_url);
                                                ?>
                                                <a
                                                    class="m2-tag"
                                                    href="<?php echo esc_url($tag_url); ?>"
                                                    data-hw-tag-name
                                                    data-name="<?php echo esc_attr($tag['name']); ?>"
                                                    <?php echo $extra ? 'data-hw-tag-extra="1" hidden' : ''; ?>
                                                ><?php echo esc_html($tag['name']); ?></a>
                                            <?php endforeach; ?>
                                            <?php if (count($group['tags']) > 12) : ?>
                                                <button type="button" class="m2-tag" data-hw-tag-more="<?php echo esc_attr($group['slug']); ?>"><?php
                                                    echo esc_html(sprintf(
                                                        /* translators: %d: tags still hidden in this group. */
                                                        __('+ %d more', 'default'),
                                                        count($group['tags']) - 12
                                                    ));
                                                ?></button>
                                            <?php endif; ?>
                                        </div>
                                    </section>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no tags in the catalog yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <button type="button" class="cbtn pri" data-hw-reader-step-next><?php hw_reader_onboarding_icon('arrow-right'); ?><?php esc_html_e('Continue', 'default'); ?></button>
                            </div>
                        </section>
                        <aside class="lib-slab">
                            <?php if ($tags['hidden']) : ?>
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Hidden tags', 'default'); ?></h2>
                                <div class="cshr"><span class="clay-pill lib-count" aria-label="<?php esc_attr_e('Content flags', 'default'); ?>"><?php echo esc_html((string) count($tags['hidden'])); ?></span></div>
                            </header>
                            <div class="md-well m2o-imp">
                                <div class="m2o-tgc">
                                    <?php foreach ($tags['hidden'] as $tag) : ?>
                                        <span class="m2-tag"><?php echo esc_html($tag['name']); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="m2o-pf solo">
                                <span><?php esc_html_e('Mature stories', 'default'); ?></span>
                                <div class="lib-seg" role="group" aria-label="<?php esc_attr_e('Mature stories', 'default'); ?>" data-hw-mature>
                                    <?php
                                    $mature_opts = [
                                        'hide' => __('Hide', 'default'),
                                        'blur' => __('Blur', 'default'),
                                        'show' => __('Show', 'default'),
                                    ];
                                    foreach ($mature_opts as $key => $label) :
                                        $on = $mature === $key;
                                        ?>
                                        <button type="button" class="<?php echo $on ? 'on' : ''; ?>" data-hw-mature-choice="<?php echo esc_attr($key); ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php
                            $preview = array_slice($stories, 0, 3);
                            if ($preview) :
                                ?>
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Explore preview', 'default'); ?></h2></header>
                            <div class="md-well m2o-match">
                                <?php foreach ($preview as $row) : ?>
                                    <div class="m2o-mr">
                                        <span class="ccv th"><?php if ($row['cover'] !== '') : ?><img src="<?php echo esc_url($row['cover']); ?>" alt=""><?php endif; ?></span>
                                        <div>
                                            <b><?php echo esc_html($row['title']); ?></b>
                                            <?php if ($row['tags']) : ?>
                                                <span><?php echo esc_html(implode(' · ', array_slice($row['tags'], 0, 2))); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </aside>
                    </div>
                </div>

                <div data-hw-reader-onboard-step="4"<?php echo $step === 4 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Your Library is ready', 'default'); ?></h2>
                            </header>
                            <?php if ($library_cards) : ?>
                            <div class="m2o-sgs">
                                <?php foreach ($library_cards as $row) :
                                    $held = $row['status'] !== '' && $row['status'] !== 'none';
                                    $add_label = $held
                                        ? (string) ($status_labels[$row['status']] ?? __('Added', 'default'))
                                        : __('Add', 'default');
                                    if ($row['status'] === 'want_to_read') {
                                        $add_label = __('Added', 'default');
                                    }
                                    ?>
                                    <article class="md-well m2o-sg">
                                        <span class="ccv"><?php if ($row['cover'] !== '') : ?><img src="<?php echo esc_url($row['cover']); ?>" alt=""><?php endif; ?></span>
                                        <h3><?php echo esc_html($row['title']); ?></h3>
                                        <?php if ($row['genre'] !== '') : ?>
                                            <div class="md-meta"><span><?php echo esc_html($row['genre']); ?></span></div>
                                        <?php endif; ?>
                                        <button
                                            type="button"
                                            class="cbtn sm m2-block"
                                            data-hw-reader-add
                                            data-story-id="<?php echo esc_attr((string) $row['id']); ?>"
                                            <?php echo $held ? 'disabled' : ''; ?>
                                        ><?php hw_reader_onboarding_icon('plus'); ?><span data-hw-add-label><?php echo esc_html($add_label); ?></span></button>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no stories to add yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <a class="cbtn pri" href="<?php echo esc_url($library_url); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
                            </div>
                        </section>
                        <aside class="lib-slab">
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Your shelves', 'default'); ?></h2>
                                <div class="cshr"><span class="clay-pill lib-count" aria-label="<?php echo esc_attr(sprintf(
                                    /* translators: %d: shelf count. */
                                    __('%d shelves', 'default'),
                                    count($shelf_labels)
                                )); ?>"><?php echo esc_html((string) count($shelf_labels)); ?></span></div>
                            </header>
                            <div class="md-well m2o-cks">
                                <?php foreach ($shelf_labels as $key => $label) :
                                    $count = (int) ($shelf_counts[$key] ?? 0);
                                    ?>
                                    <div class="m2o-ck"><span><?php echo esc_html($label); ?></span><b data-hw-shelf-count="<?php echo esc_attr($key); ?>"><?php echo esc_html((string) $count); ?></b></div>
                                <?php endforeach; ?>
                            </div>
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Following', 'default'); ?></h2>
                                <div class="cshr"><span class="clay-pill lib-count" data-hw-following-count><?php
                                    $follow_rows = 0;
                                    foreach ($following as $card) {
                                        if (is_array($card) && (int) ($card['id'] ?? 0) > 0 && trim((string) ($card['name'] ?? '')) !== '') {
                                            $follow_rows++;
                                        }
                                    }
                                    echo esc_html((string) $follow_rows);
                                ?></span></div>
                            </header>
                            <div class="md-well m2o-cks" data-hw-following-list>
                                <?php foreach ($following as $card) :
                                    if (!is_array($card)) {
                                        continue;
                                    }
                                    $fid = (int) ($card['id'] ?? 0);
                                    $fname = trim((string) ($card['name'] ?? ''));
                                    if ($fid <= 0 || $fname === '') {
                                        continue;
                                    }
                                    ?>
                                    <div class="m2o-ck" data-hw-following-user="<?php echo esc_attr((string) $fid); ?>">
                                        <span class="md-ini sm" aria-hidden="true"><?php echo esc_html(hw_reader_onboarding_initials($fname)); ?></span>
                                        <span><?php echo esc_html($fname); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </aside>
                    </div>
                </div>
            </div>
        </main>
        <?php
        return (string) ob_get_clean();
    }
}
