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

if (!function_exists('hw_reader_onboarding_brand_mark')) {
    /**
     * Authentic HearthWrite brand mark matching GlobalNav (HearthWriteGlobalNavHelpers.php).
     */
    function hw_reader_onboarding_brand_mark(): string {
        return '<svg class="m2o-brand-mark" viewBox="0 0 24 24" width="26" height="26" aria-hidden="true">'
            . '<defs>'
            . '<linearGradient id="hw-onb-brand-mark" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0%" stop-color="var(--clink)"/>'
            . '<stop offset="100%" stop-color="var(--cbtn)"/>'
            . '</linearGradient>'
            . '</defs>'
            . '<path fill="url(#hw-onb-brand-mark)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/>'
            . '<path fill="none" stroke="url(#hw-onb-brand-mark)" stroke-width="1.6" stroke-linecap="round" d="M4 21.5h16"/>'
            . '</svg>';
    }
}

if (!function_exists('hw_reader_onboarding_book_html')) {
    /**
     * Tactile 2:3 HearthWrite book jacket with subtle spine crease,
     * authentic corner genre pack icon badge, and clean cloth-bound fallback.
     *
     * @param array<string,mixed> $row
     */
    function hw_reader_onboarding_book_html(array $row, string $extra_class = '', bool $show_badge = true): string {
        $cover = trim((string) ($row['cover'] ?? ''));
        $title = trim((string) ($row['title'] ?? ''));
        $genre = trim((string) ($row['genre'] ?? ''));
        $genre_slug = trim((string) ($row['genre_slug'] ?? ''));
        $genre_icon = trim((string) ($row['genre_icon'] ?? ''));
        $dye = max(1, min(6, (int) ($row['dye'] ?? 1)));
        $classes = trim('ccv m2o-book ' . ($cover === '' ? 'is-cloth ' : '') . $extra_class);
        $html = '<span class="' . esc_attr($classes) . '" data-dye="' . esc_attr((string) $dye) . '">';
        $html .= '<span class="m2o-book-face">';
        if ($cover !== '') {
            $html .= '<img src="' . esc_url($cover) . '" alt="" loading="lazy">';
        } else {
            $mono = hw_reader_onboarding_initials($title);
            $cloth_ico = ($genre_icon !== '' || $genre_slug !== '')
                ? hw_reader_onboarding_genre_icon_html($genre_icon, $genre_slug, 16)
                : '';
            $html .= '<span class="m2o-book-cloth">';
            $html .= '<span class="m2o-book-cloth-rule" aria-hidden="true"></span>';
            $html .= '<span class="m2o-book-cloth-mono" aria-hidden="true">' . esc_html($mono) . '</span>';
            if ($cloth_ico !== '') {
                $html .= '<span class="m2o-book-cloth-ico" aria-hidden="true">' . $cloth_ico . '</span>';
            }
            $html .= '<span class="m2o-book-cloth-title">' . esc_html($title) . '</span>';
            if ($genre !== '') {
                $html .= '<span class="m2o-book-cloth-genre">' . esc_html($genre) . '</span>';
            }
            $html .= '</span>';
        }
        $html .= '<span class="m2o-book-crease" aria-hidden="true"></span>';
        if ($show_badge && ($genre_icon !== '' || $genre_slug !== '')) {
            $badge_ico = hw_reader_onboarding_genre_icon_html($genre_icon, $genre_slug, 15);
            if ($badge_ico !== '') {
                $html .= '<span class="m2o-book-badge" aria-hidden="true">' . $badge_ico . '</span>';
            }
        }
        $html .= '</span>';
        $html .= '</span>';
        return $html;
    }
}

if (!function_exists('hw_reader_onboarding_render')) {
    /**
     * @param int $user_id
     * @param int $step
     * @return string
     */
    function hw_reader_onboarding_render(int $user_id, int $step): string {
        $v2_halls = function_exists('hw_reader_onboarding_communities_v2_enabled') && hw_reader_onboarding_communities_v2_enabled();
        $total_steps = $v2_halls ? 5 : 4;
        $step = max(1, min($total_steps, $step));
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
        $shelf_labels = ['want_to_read' => __('Want to Read', 'default'), 'currently_reading' => __('Reading', 'default'), 'completed' => __('Finished', 'default'), 'on_hold' => __('On hold', 'default')];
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
        $guidebook_url = function_exists('hw_guidebook_home_url') ? hw_guidebook_home_url(['hw_gb_aud' => 'reader']) : home_url('/guidebook/?hw_gb_aud=reader');
        $reader_learn = static function (string $slug, string $label): string {
            if (function_exists('hw_guidebook_learn_more_link')) {
                return hw_guidebook_learn_more_link($slug, $label);
            }
            $url = home_url('/guidebook/topic/' . sanitize_title($slug) . '/');
            return '<a class="hw-gb-link" href="' . esc_url($url) . '" data-hw-help-drawer="1" data-hw-guide-slug="' . esc_attr(sanitize_title($slug)) . '">' . esc_html($label) . '</a>';
        };
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');
        $following_shown = 0;
        foreach ($writers as $writer) {
            if (!empty($writer['following'])) {
                $following_shown++;
            }
        }
        $matched_stories = [];
        foreach ($stories as $row) {
            if (!$selected || array_intersect($row['genres'], $selected)) {
                $matched_stories[] = $row;
            }
        }
        $visible_story_count = count($matched_stories);
        $initial_spotlight = $matched_stories[0] ?? ($stories[0] ?? null);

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
        $step_labels = [1 => __('Genres', 'default'), 2 => __('Writers', 'default'), 3 => __('Tags', 'default'), 4 => __('Library', 'default')];
        $step_subtitles = [
            1 => __('Choose up to three worlds to shape your home shelf and recommendations.', 'default'),
            2 => __('Follow storytellers whose serials catch your eye to keep up with new chapters.', 'default'),
            3 => __('Browse how stories are tagged across HearthWrite and set your reading comfort.', 'default'),
            4 => __('Add your first stories to Want to Read, then head straight into your Library.', 'default'),
        ];
        if ($v2_halls) {
            $step_labels[5] = __('Join a hall', 'default');
            $step_subtitles[5] = __('Meet fellow readers and writers in halls matched to your genres.', 'default');
        }
        $mature_notes = [
            'hide' => __('Mature-rated stories stay out of your shelves and Explore.', 'default'),
            'blur' => __('Mature stories appear with blurred covers until you open them.', 'default'),
            'show' => __('Mature stories and covers display across shelves and Explore.', 'default'),
        ];
        $status_labels = $shelf_labels + ['dropped' => __('Dropped', 'default')];
        $shelf_candidates = array_slice($stories, 0, 16);
        $shelf_visible_cap = 8;
        $shelf_shown = 0;
        $shelf_top = [];
        $shelf_bottom = [];
        $shelf_overflow = [];
        foreach ($shelf_candidates as $row) {
            $matches = !$selected || (bool) array_intersect($row['genres'], $selected);
            if ($matches && $shelf_shown < $shelf_visible_cap) {
                if ($shelf_shown < 4) {
                    $shelf_top[] = ['row' => $row, 'visible' => true];
                } else {
                    $shelf_bottom[] = ['row' => $row, 'visible' => true];
                }
                $shelf_shown++;
            } else {
                $shelf_overflow[] = ['row' => $row, 'visible' => false];
            }
        }
        $follow_rows = 0;
        foreach ($following as $card) {
            if (is_array($card) && (int) ($card['id'] ?? 0) > 0 && trim((string) ($card['name'] ?? '')) !== '') {
                $follow_rows++;
            }
        }
        $total_shelved = array_sum($shelf_counts);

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
                data-label-add="<?php echo esc_attr__('Add to shelf', 'default'); ?>"
                data-label-added="<?php echo esc_attr__('On your shelf', 'default'); ?>"
                data-step-sub-1="<?php echo esc_attr($step_subtitles[1]); ?>"
                data-step-sub-2="<?php echo esc_attr($step_subtitles[2]); ?>"
                data-step-sub-3="<?php echo esc_attr($step_subtitles[3]); ?>"
                data-step-sub-4="<?php echo esc_attr($step_subtitles[4]); ?>"<?php echo $v2_halls ? ' data-step-sub-5="' . esc_attr($step_subtitles[5]) . '"' : ''; ?>
                data-mature-note-hide="<?php echo esc_attr($mature_notes['hide']); ?>"
                data-mature-note-blur="<?php echo esc_attr($mature_notes['blur']); ?>"
                data-mature-note-show="<?php echo esc_attr($mature_notes['show']); ?>"
            >
                <header class="lib-slab m2o-head">
                    <div class="m2o-head-top">
                        <div class="m2o-head-title">
                            <div class="m2o-head-brand">
                                <?php echo hw_reader_onboarding_brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <h1 class="lib-h1" id="hw-reader-onboard-title"><?php esc_html_e('Welcome to HearthWrite', 'default'); ?></h1>
                            </div>
                            <p class="m2o-head-sub" data-hw-step-subtitle><?php echo esc_html($step_subtitles[$step]); ?></p>
                        </div>
                        <div class="lib-top-r m2o-head-actions">
                            <a class="cbtn sm" href="<?php echo esc_url($guidebook_url); ?>"><?php esc_html_e('Reader Guidebook', 'default'); ?></a>
                            <a class="cbtn sm m2o-skip" href="<?php echo esc_url($skip_url); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
                        </div>
                    </div>
                    <nav class="m2o-steps m2o-steps--rail" data-hw-reader-onboard-steps aria-label="<?php esc_attr_e('Reader onboarding steps', 'default'); ?>">
                        <div class="m2o-rail-track" aria-hidden="true">
                            <span class="m2o-rail-fill" data-hw-reader-progress style="width: <?php echo esc_attr((string) (int) round(($step / $total_steps) * 100)); ?>%"></span>
                        </div>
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
                                    $total_steps
                                ),
                                ['b' => []]
                            );
                        ?></span>
                    </nav>
                </header>

                <div class="m2o-stage" data-hw-reader-onboard-step="1"<?php echo $step === 1 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side m2o-cols--showcase">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Pick up to three genres', 'default'); ?></h2>
                                <div class="cshr">
                                    <span class="clay-pill lib-count m2o-count-pill" data-hw-genre-count><?php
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
                                        data-genre-name="<?php echo esc_attr($tile['name']); ?>"
                                        aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"
                                        <?php echo $locked ? 'disabled' : ''; ?>
                                    >
                                        <span class="m2o-tile-ico" aria-hidden="true"><?php echo hw_reader_onboarding_genre_icon_html($tile['icon'], $tile['slug'], 26); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                        <span class="m2o-tile-text">
                                            <b><?php echo esc_html($tile['name']); ?></b>
                                            <small><?php echo esc_html($tile['tagline']); ?></small>
                                        </span>
                                        <span class="m2o-tick" aria-hidden="true"><?php hw_reader_onboarding_icon('check'); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back <?php echo $step === 1 ? 'disabled' : ''; ?>><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <button type="button" class="cbtn pri" data-hw-save-genres <?php echo $selected_count < 1 ? 'disabled' : ''; ?>><?php esc_html_e('Continue to Writers', 'default'); ?><?php hw_reader_onboarding_icon('arrow-right'); ?></button>
                            </div>
                            <div class="md-well hw-gb-help-strip" role="note" aria-label="<?php esc_attr_e('Reader guides', 'default'); ?>">
                                <span class="hw-gb-help-strip__label"><?php esc_html_e('New here?', 'default'); ?></span>
                                <span class="hw-gb-help-strip__links">
                                    <?php echo $reader_learn('getting-started', __('Getting Started', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span aria-hidden="true">·</span>
                                    <?php echo $reader_learn('finding-stories', __('Finding Stories', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
                            </div>
                        </section>
                        <aside class="lib-slab m2o-fill m2o-shelf-panel">
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Your First Shelf', 'default'); ?></h2>
                                <div class="cshr">
                                    <span class="clay-pill lib-count" data-hw-shelf-match-count><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: number of preview stories matching selected genres. */
                                            __('%d stories', 'default'),
                                            $visible_story_count
                                        ));
                                    ?></span>
                                </div>
                            </header>
                            <?php if ($stories) : ?>
                            <div class="m2o-bookcase" data-hw-shelf-bookcase aria-label="<?php esc_attr_e('Preview of stories matching your genres', 'default'); ?>">
                                <div class="m2o-shelf-tier" data-hw-shelf-tier="1">
                                    <div class="m2o-shelf-row" data-hw-shelf-row="1">
                                        <?php foreach ($shelf_top as $idx => $entry) :
                                            $row = $entry['row'];
                                            $is_spot = $initial_spotlight && $row['id'] === $initial_spotlight['id'];
                                            ?>
                                            <button
                                                type="button"
                                                class="m2o-shelf-slot<?php echo $is_spot ? ' is-spot' : ''; ?>"
                                                data-hw-explore-cover
                                                data-genres="<?php echo esc_attr(implode(' ', $row['genres'])); ?>"
                                                data-story-title="<?php echo esc_attr($row['title']); ?>"
                                                data-story-author="<?php echo esc_attr($row['author']); ?>"
                                                data-story-genre="<?php echo esc_attr($row['genre']); ?>"
                                                data-story-excerpt="<?php echo esc_attr($row['excerpt']); ?>"
                                                title="<?php echo esc_attr($row['title']); ?>"
                                                aria-label="<?php echo esc_attr($row['title']); ?>"
                                            >
                                                <?php echo hw_reader_onboarding_book_html($row, 'm2o-book--shelf', true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="m2o-plank" aria-hidden="true"></div>
                                </div>
                                <div class="m2o-shelf-tier" data-hw-shelf-tier="2"<?php echo $shelf_bottom ? '' : ' hidden'; ?>>
                                    <div class="m2o-shelf-row" data-hw-shelf-row="2">
                                        <?php foreach ($shelf_bottom as $entry) :
                                            $row = $entry['row'];
                                            ?>
                                            <button
                                                type="button"
                                                class="m2o-shelf-slot"
                                                data-hw-explore-cover
                                                data-genres="<?php echo esc_attr(implode(' ', $row['genres'])); ?>"
                                                data-story-title="<?php echo esc_attr($row['title']); ?>"
                                                data-story-author="<?php echo esc_attr($row['author']); ?>"
                                                data-story-genre="<?php echo esc_attr($row['genre']); ?>"
                                                data-story-excerpt="<?php echo esc_attr($row['excerpt']); ?>"
                                                title="<?php echo esc_attr($row['title']); ?>"
                                                aria-label="<?php echo esc_attr($row['title']); ?>"
                                            >
                                                <?php echo hw_reader_onboarding_book_html($row, 'm2o-book--shelf', true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="m2o-plank" aria-hidden="true"></div>
                                </div>
                                <div class="m2o-shelf-pool" data-hw-shelf-pool hidden>
                                    <?php foreach ($shelf_overflow as $entry) :
                                        $row = $entry['row'];
                                        ?>
                                        <button
                                            type="button"
                                            class="m2o-shelf-slot"
                                            data-hw-explore-cover
                                            data-genres="<?php echo esc_attr(implode(' ', $row['genres'])); ?>"
                                            data-story-title="<?php echo esc_attr($row['title']); ?>"
                                            data-story-author="<?php echo esc_attr($row['author']); ?>"
                                            data-story-genre="<?php echo esc_attr($row['genre']); ?>"
                                            data-story-excerpt="<?php echo esc_attr($row['excerpt']); ?>"
                                            title="<?php echo esc_attr($row['title']); ?>"
                                            aria-label="<?php echo esc_attr($row['title']); ?>"
                                            hidden
                                        >
                                            <?php echo hw_reader_onboarding_book_html($row, 'm2o-book--shelf', true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <p class="m2o-shelf-empty" data-hw-shelf-empty hidden><?php esc_html_e('More stories in these genres are waiting on Explore — continue to meet writers and browse tags.', 'default'); ?></p>
                            </div>
                            <?php if ($initial_spotlight) : ?>
                            <div class="md-well m2o-shelf-peek" data-hw-shelf-peek aria-live="polite">
                                <div class="m2o-shelf-peek-top">
                                    <strong data-hw-peek-title><?php echo esc_html($initial_spotlight['title']); ?></strong>
                                    <?php if ($initial_spotlight['genre'] !== '') : ?>
                                        <span class="m2o-genre-chip" data-hw-peek-genre><?php echo esc_html($initial_spotlight['genre']); ?></span>
                                    <?php else : ?>
                                        <span class="m2o-genre-chip" data-hw-peek-genre hidden></span>
                                    <?php endif; ?>
                                </div>
                                <p class="m2o-shelf-peek-meta" data-hw-peek-author<?php echo $initial_spotlight['author'] === '' ? ' hidden' : ''; ?>><?php
                                    if ($initial_spotlight['author'] !== '') {
                                        echo esc_html(sprintf(__('by %s', 'default'), $initial_spotlight['author']));
                                    }
                                ?></p>
                                <p class="m2o-shelf-peek-excerpt" data-hw-peek-excerpt<?php echo $initial_spotlight['excerpt'] === '' ? ' hidden' : ''; ?>><?php echo esc_html($initial_spotlight['excerpt']); ?></p>
                            </div>
                            <?php endif; ?>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no published stories to preview yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </aside>
                    </div>
                </div>

                <div class="m2o-stage" data-hw-reader-onboard-step="2"<?php echo $step === 2 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Follow a few writers', 'default'); ?></h2>
                                <div class="cshr">
                                    <span class="clay-pill lib-count m2o-count-pill" data-hw-writer-following><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: writers followed in this list. */
                                            __('%d following', 'default'),
                                            $following_shown
                                        ));
                                    ?></span>
                                </div>
                            </header>
                            <?php if ($writers) : ?>
                            <div class="m2o-writer-grid">
                                <?php foreach ($writers as $writer) :
                                    $is_following = !empty($writer['following']);
                                    $writer_book = [
                                        'title' => $writer['featured_title'] ?? '',
                                        'genre' => $writer['featured_genre'] ?? '',
                                        'genre_slug' => $writer['featured_genre_slug'] ?? '',
                                        'genre_icon' => $writer['featured_genre_icon'] ?? '',
                                        'cover' => $writer['cover'] ?? '',
                                        'dye' => $writer['dye'] ?? 1,
                                    ];
                                    ?>
                                    <article class="md-well m2o-writer-card<?php echo $is_following ? ' is-followed' : ''; ?>" data-hw-writer="<?php echo esc_attr((string) $writer['id']); ?>">
                                        <div class="m2o-writer-mini-book">
                                            <?php echo hw_reader_onboarding_book_html($writer_book, 'm2o-book--mini', false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        </div>
                                        <div class="m2o-writer-info">
                                            <div class="m2o-writer-head">
                                                <span class="md-ini m2o-writer-avi" aria-hidden="true">
                                                    <?php if ($writer['avatar'] !== '') : ?>
                                                        <img src="<?php echo esc_url($writer['avatar']); ?>" alt="">
                                                    <?php else : ?>
                                                        <?php echo esc_html($writer['initials']); ?>
                                                    <?php endif; ?>
                                                </span>
                                                <div class="m2o-writer-id">
                                                    <b><?php echo esc_html($writer['name']); ?></b>
                                                    <span class="m2o-writer-meta"><?php
                                                        echo esc_html(sprintf(
                                                            /* translators: %s: follower count. */
                                                            __('%s followers', 'default'),
                                                            number_format_i18n($writer['followers'])
                                                        ));
                                                    ?></span>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="cbtn sm<?php echo $is_following ? ' is-active' : ''; ?>"
                                                    data-hw-reader-follow
                                                    data-user-id="<?php echo esc_attr((string) $writer['id']); ?>"
                                                    data-name="<?php echo esc_attr($writer['name']); ?>"
                                                    data-initials="<?php echo esc_attr($writer['initials']); ?>"
                                                    aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>"
                                                ><?php echo esc_html($is_following ? __('Following', 'default') : __('Follow', 'default')); ?></button>
                                            </div>
                                            <div class="m2o-writer-work-copy">
                                                <?php if (!empty($writer['featured_title'])) : ?>
                                                    <div class="m2o-writer-serial">
                                                        <strong class="m2o-writer-work-title"><?php echo esc_html($writer['featured_title']); ?></strong>
                                                        <?php if (!empty($writer['featured_genre'])) : ?>
                                                            <span class="m2o-genre-chip m2o-genre-chip--ico">
                                                                <?php echo hw_reader_onboarding_genre_icon_html((string) ($writer['featured_genre_icon'] ?? ''), (string) ($writer['featured_genre_slug'] ?? ''), 13); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                                <span><?php echo esc_html($writer['featured_genre']); ?></span>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($writer['bio'])) : ?>
                                                    <p class="m2o-writer-bio"><?php echo esc_html($writer['bio']); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no writers to follow yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <div class="m2o-bar">
                                <button type="button" class="cbtn" data-hw-reader-step-back><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <button type="button" class="cbtn pri" data-hw-reader-step-next><?php esc_html_e('Continue to Tags', 'default'); ?><?php hw_reader_onboarding_icon('arrow-right'); ?></button>
                            </div>
                            <div class="md-well hw-gb-help-strip" role="note" aria-label="<?php esc_attr_e('Explore and content filter guides', 'default'); ?>">
                                <span class="hw-gb-help-strip__label"><?php esc_html_e('How tags & filters work:', 'default'); ?></span>
                                <span class="hw-gb-help-strip__links">
                                    <?php echo $reader_learn('using-explore', __('Using Explore', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span aria-hidden="true">·</span>
                                    <?php echo $reader_learn('privacy-and-content-prefs', __('Content Filters', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
                            </div>
                        </section>
                    </div>
                </div>

                <div class="m2o-stage" data-hw-reader-onboard-step="3"<?php echo $step === 3 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side m2o-cols--tags">
                        <section class="lib-slab m2o-main">
                            <header class="csh">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Explore the tag catalog', 'default'); ?></h2>
                                <?php if ($tags['total'] > 0) : ?>
                                <div class="cshr">
                                    <span class="clay-pill lib-count"><?php
                                        echo esc_html(sprintf(
                                            /* translators: %d: total tags in catalog. */
                                            __('%d tags', 'default'),
                                            $tags['total']
                                        ));
                                    ?></span>
                                </div>
                                <?php endif; ?>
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
                                            <span class="m2o-tg-count"><?php echo esc_html((string) count($group['tags'])); ?></span>
                                        </header>
                                        <div class="m2o-tgc">
                                            <?php foreach ($group['tags'] as $index => $tag) :
                                                $extra = $index >= 10;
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
                                            <?php if (count($group['tags']) > 10) : ?>
                                                <button type="button" class="m2-tag m2o-tag-more" data-hw-tag-more="<?php echo esc_attr($group['slug']); ?>"><?php
                                                    echo esc_html(sprintf(
                                                        /* translators: %d: tags still hidden in this group. */
                                                        __('+ %d more', 'default'),
                                                        count($group['tags']) - 10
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
                                <button type="button" class="cbtn pri" data-hw-reader-step-next><?php esc_html_e('Continue to Library', 'default'); ?><?php hw_reader_onboarding_icon('arrow-right'); ?></button>
                            </div>
                            <div class="md-well hw-gb-help-strip" role="note" aria-label="<?php esc_attr_e('Explore and content filter guides', 'default'); ?>">
                                <span class="hw-gb-help-strip__label"><?php esc_html_e('How tags & filters work:', 'default'); ?></span>
                                <span class="hw-gb-help-strip__links">
                                    <?php echo $reader_learn('using-explore', __('Using Explore', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span aria-hidden="true">·</span>
                                    <?php echo $reader_learn('privacy-and-content-prefs', __('Content Filters', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
                            </div>
                        </section>
                        <aside class="lib-slab m2o-atmo-aside">
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Content comfort', 'default'); ?></h2>
                            </header>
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
                            <p class="m2o-comfort-note" data-hw-mature-note><?php echo esc_html($mature_notes[$mature]); ?></p>
                            <?php if ($tags['hidden']) : ?>
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Content flags', 'default'); ?></h2>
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
                            <?php
                            $preview = array_slice($stories, 0, 3);
                            if ($preview) :
                                ?>
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Explore preview', 'default'); ?></h2>
                            </header>
                            <div class="md-well m2o-match">
                                <?php foreach ($preview as $row) : ?>
                                    <div class="m2o-mr" data-hw-preview-story data-tags="<?php echo esc_attr(strtolower(implode(' ', array_merge($row['tags'], [$row['genre'], $row['title']])))); ?>">
                                        <?php echo hw_reader_onboarding_book_html($row, 'm2o-book--tiny', false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <div class="m2o-mr-copy">
                                            <b><?php echo esc_html($row['title']); ?></b>
                                            <?php if ($row['excerpt'] !== '') : ?>
                                                <p class="m2o-mr-excerpt"><?php echo esc_html($row['excerpt']); ?></p>
                                            <?php endif; ?>
                                            <?php if ($row['tags']) : ?>
                                                <span class="m2o-mr-tags"><?php echo esc_html(implode(' · ', array_slice($row['tags'], 0, 3))); ?></span>
                                            <?php elseif ($row['genre'] !== '') : ?>
                                                <span class="m2o-mr-tags"><?php echo esc_html($row['genre']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </aside>
                    </div>
                </div>

                <div class="m2o-stage" data-hw-reader-onboard-step="4"<?php echo $step === 4 ? '' : ' hidden'; ?>>
                    <div class="m2o-cols side m2o-cols--library">
                        <section class="lib-slab m2o-main">
                            <header class="csh m2o-csh-library">
                                <h2 class="cst" tabindex="-1"><?php esc_html_e('Place your first stories on the shelf', 'default'); ?></h2>
                                <div class="cshr m2o-summary-pills">
                                    <span class="clay-pill m2o-summary-pill">
                                        <b data-hw-summary-genres><?php echo esc_html((string) $selected_count); ?></b>
                                        <?php esc_html_e('genres', 'default'); ?>
                                    </span>
                                    <span class="clay-pill m2o-summary-pill">
                                        <b data-hw-summary-following><?php echo esc_html((string) $follow_rows); ?></b>
                                        <?php esc_html_e('following', 'default'); ?>
                                    </span>
                                    <span class="clay-pill m2o-summary-pill">
                                        <b data-hw-summary-shelved><?php echo esc_html((string) $total_shelved); ?></b>
                                        <?php esc_html_e('shelved', 'default'); ?>
                                    </span>
                                </div>
                            </header>
                            <?php if ($library_cards) : ?>
                            <div class="m2o-sgs">
                                <?php foreach ($library_cards as $row) :
                                    $held = $row['status'] !== '' && $row['status'] !== 'none';
                                    $add_label = $held
                                        ? (string) ($status_labels[$row['status']] ?? __('On your shelf', 'default'))
                                        : __('Add to shelf', 'default');
                                    if ($row['status'] === 'want_to_read') {
                                        $add_label = __('On your shelf', 'default');
                                    }
                                    ?>
                                    <article class="md-well m2o-sg<?php echo $held ? ' is-shelved' : ''; ?>">
                                        <div class="m2o-sg-stage">
                                            <?php echo hw_reader_onboarding_book_html($row, 'm2o-book--hero', true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <div class="m2o-plank m2o-plank--card" aria-hidden="true"></div>
                                        </div>
                                        <div class="m2o-sg-copy">
                                            <?php if ($row['genre'] !== '') : ?>
                                                <span class="m2o-genre-chip m2o-genre-chip--ico">
                                                    <?php echo hw_reader_onboarding_genre_icon_html($row['genre_icon'], $row['genre_slug'], 13); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    <span><?php echo esc_html($row['genre']); ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <h3><?php echo esc_html($row['title']); ?></h3>
                                            <?php if ($row['author'] !== '') : ?>
                                                <div class="md-meta"><span><?php echo esc_html(sprintf(__('by %s', 'default'), $row['author'])); ?></span></div>
                                            <?php endif; ?>
                                            <?php if ($row['excerpt'] !== '') : ?>
                                                <p class="m2o-sg-excerpt"><?php echo esc_html($row['excerpt']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <button
                                            type="button"
                                            class="cbtn sm m2-block<?php echo $held ? ' is-active' : ''; ?>"
                                            data-hw-reader-add
                                            data-story-id="<?php echo esc_attr((string) $row['id']); ?>"
                                            <?php echo $held ? 'disabled' : ''; ?>
                                        ><?php hw_reader_onboarding_icon($held ? 'check' : 'plus'); ?><span data-hw-add-label><?php echo esc_html($add_label); ?></span></button>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <?php else : ?>
                            <p class="m2o-empty"><?php esc_html_e('There are no stories to add yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <div class="m2o-bar m2o-bar--finale">
                                <button type="button" class="cbtn" data-hw-reader-step-back><?php hw_reader_onboarding_icon('arrow-left'); ?><?php esc_html_e('Back', 'default'); ?></button>
                                <div class="m2o-finale-cta-group">
                                    <a class="cbtn" href="<?php echo esc_url($explore_url); ?>"><?php esc_html_e('Browse Explore', 'default'); ?></a>
                                    <a class="cbtn pri" href="<?php echo esc_url($library_url); ?>"><?php esc_html_e('Enter Your Library', 'default'); ?><?php hw_reader_onboarding_icon('arrow-right'); ?></a>
                                </div>
                            </div>
                            <div class="md-well hw-gb-help-strip" role="note" aria-label="<?php esc_attr_e('Library guides', 'default'); ?>">
                                <span class="hw-gb-help-strip__label"><?php esc_html_e('Make the most of your shelf:', 'default'); ?></span>
                                <span class="hw-gb-help-strip__links">
                                    <?php echo $reader_learn('continue-reading-and-library', __('Your Library Guide', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span aria-hidden="true">·</span>
                                    <?php echo $reader_learn('reading-a-story', __('Reading a Story', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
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
                                    <div class="m2o-ck<?php echo $count > 0 ? ' has-items' : ''; ?>"><span><?php echo esc_html($label); ?></span><b data-hw-shelf-count="<?php echo esc_attr($key); ?>"><?php echo esc_html((string) $count); ?></b></div>
                                <?php endforeach; ?>
                            </div>
                            <header class="csh">
                                <h2 class="cst"><?php esc_html_e('Following', 'default'); ?></h2>
                                <div class="cshr"><span class="clay-pill lib-count" data-hw-following-count><?php echo esc_html((string) $follow_rows); ?></span></div>
                            </header>
                            <div class="md-well m2o-cks" data-hw-following-list>
                                <p class="m2o-ck-empty" data-hw-following-empty<?php echo $follow_rows > 0 ? ' hidden' : ''; ?>><?php esc_html_e('Writers you follow appear here.', 'default'); ?></p>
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
                <?php echo ($v2_halls && function_exists('hw_reader_onboarding_step5_html')) ? hw_reader_onboarding_step5_html($user_id, $step, $library_url, $explore_url, $skip_url, $ajax, $nonce) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        </main>
        <?php
        return (string) ob_get_clean();
    }
}
