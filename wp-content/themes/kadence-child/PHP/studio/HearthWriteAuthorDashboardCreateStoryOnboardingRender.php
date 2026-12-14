<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cs_render_create_story_onboarding')) {
    /**
     * Step 3 — story draft method chooser. Start fresh is the identity form.
     *
     * @return string
     */
    function hw_cs_render_create_story_onboarding(int $user_id): string {
        $user_id = absint($user_id);
        $onboarding_context = hw_cs_onboarding_draft_context_args(hw_cs_request_onboarding_context());
        $draft_context = $onboarding_context ? 'onboarding' : '';
        $strict = $draft_context !== 'onboarding';
        $context_raw = function_exists('hw_cs_resolve_fresh_workflow_context')
            ? hw_cs_resolve_fresh_workflow_context($user_id)
            : ['story_id' => 0, 'draft' => []];
        $context = is_array($context_raw) ? $context_raw : ['story_id' => 0, 'draft' => []];
        $draft = is_array($context['draft'] ?? null) ? $context['draft'] : [];
        $story_id = absint($context['story_id'] ?? 0);
        $genres_raw = function_exists('hw_cs_get_genre_terms') ? hw_cs_get_genre_terms() : [];
        $genres = is_array($genres_raw) ? $genres_raw : [];
        $tags_raw = function_exists('hw_cs_get_story_tags_grouped') ? hw_cs_get_story_tags_grouped() : [];
        $tags_grouped = is_array($tags_raw) ? $tags_raw : [];
        $primary = 0;
        $selected_tags = [];
        if ($story_id > 0 && taxonomy_exists('genre')) {
            $current = wp_get_object_terms($story_id, 'genre', ['fields' => 'ids']);
            if (!is_wp_error($current) && $current) {
                $ids = array_map('absint', (array) $current);
                $primary = (int) ($ids[0] ?? 0);
            }
        }
        if ($story_id > 0 && taxonomy_exists('story_tag')) {
            $tag_ids = wp_get_object_terms($story_id, 'story_tag', ['fields' => 'ids']);
            if (!is_wp_error($tag_ids) && $tag_ids) {
                $selected_tags = array_map('absint', (array) $tag_ids);
            }
        }
        $title = trim((string) ($draft['title'] ?? ''));
        $synopsis = trim((string) ($draft['synopsis'] ?? ''));
        $subtitle = trim((string) ($draft['subtitle'] ?? ''));
        $rating = sanitize_key((string) ($draft['content_rating'] ?? ''));
        $has_cover = $story_id > 0 && function_exists('hw_story_has_cover') && hw_story_has_cover($story_id);
        $chapter_count = $story_id > 0 && function_exists('hw_story_live_chapter_count')
            ? hw_story_live_chapter_count($story_id, 1)
            : 0;
        $tag_count = count($selected_tags);
        $tag_terms = [];
        foreach ($tags_grouped as $group) {
            if (!is_array($group)) {
                continue;
            }
            foreach ((array) ($group['terms'] ?? []) as $term) {
                if (is_array($term) && !empty($term['id'])) {
                    $tag_terms[] = $term;
                }
            }
        }
        $import_url = hw_author_dashboard_create_story_url(array_merge(
            ['hw_cs_flow' => 'import', 'hw_cs_step' => 'setup'],
            $onboarding_context
        ));
        $paste_url = add_query_arg('hw_cs_method', 'paste', $import_url);
        $url_url = add_query_arg('hw_cs_method', 'url', $import_url);
        $back_url = function_exists('hw_get_page_url_by_path')
            ? add_query_arg('hw_onboard_step', '2', hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/'))
            : add_query_arg('hw_onboard_step', '2', home_url('/creator-onboarding/'));
        $skip_url = hw_author_dashboard_panel_url('overview');
        $warnings = (array) ($draft['content_warnings'] ?? []);
        $saved_label = '';
        if ($story_id > 0) {
            $saved_label = get_post_modified_time(get_option('date_format') . ' ' . get_option('time_format'), false, $story_id);
            $saved_label = is_string($saved_label) ? $saved_label : '';
        }

        ob_start();
        ?>
        <div
            class="hw-write hw-create-story"
            data-hw-create-story
            data-hw-cs-flow="fresh"
            data-hw-new-story-wizard
            data-hw-cs-wizard-step="identity"
            data-hw-new-story-id="<?php echo esc_attr((string) $story_id); ?>"
            data-hw-cs-context="<?php echo esc_attr($draft_context); ?>"
            data-hw-cs-onboarding-nonce="<?php echo esc_attr($onboarding_context['onboarding_nonce'] ?? ''); ?>"
            data-hw-new-story-warnings="<?php echo esc_attr((string) wp_json_encode($warnings)); ?>"
        >
            <?php echo hw_cs_clay_top($skip_url, hw_cs_page_title(!$strict)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo hw_cs_render_onboarding_stepper('story-draft', $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="m2o-cols side">
                <section class="lib-slab m2o-main">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Your story draft', 'default'); ?></h2>
                        <div class="cshr"><span class="clay-pill lib-count"><?php esc_html_e('Private draft', 'default'); ?></span></div>
                    </header>
                    <div class="m2o-meth">
                        <div class="m2o-meth-set" role="radiogroup" aria-label="<?php esc_attr_e('How would you like to begin?', 'default'); ?>">
                        <button type="button" class="m2o-mc on" role="radio" aria-checked="true">
                            <span class="jc-si"><?php echo hw_cs_clay_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <b><?php esc_html_e('Start fresh', 'default'); ?></b>
                            <span><?php esc_html_e('Write in the HearthWrite editor', 'default'); ?></span>
                        </button>
                        </div>
                        <a class="m2o-mc" href="<?php echo esc_url($import_url); ?>">
                            <span class="jc-si"><?php echo hw_cs_clay_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <b><?php esc_html_e('Upload file', 'default'); ?></b>
                            <span><?php esc_html_e('DOCX, EPUB, TXT or MD · up to 20MB', 'default'); ?></span>
                        </a>
                        <a class="m2o-mc" href="<?php echo esc_url($paste_url); ?>">
                            <span class="jc-si"><?php echo hw_cs_clay_icon('paste'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <b><?php esc_html_e('Paste text', 'default'); ?></b>
                            <span><?php esc_html_e('Copy & paste your story text', 'default'); ?></span>
                        </a>
                        <a class="m2o-mc" href="<?php echo esc_url($url_url); ?>">
                            <span class="jc-si"><?php echo hw_cs_clay_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <b><?php esc_html_e('Import from URL', 'default'); ?></b>
                            <span><?php esc_html_e('Certified serial sites', 'default'); ?></span>
                        </a>
                    </div>
                    <div class="m2o-form">
                        <label class="m2-field wide" for="hw-new-story-title">
                            <span class="e-lbl"><span><?php esc_html_e('Story title', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></span><em class="m2o-cnt" data-hw-new-story-counter="title">0 / 120</em></span>
                            <input id="hw-new-story-title" class="e-in" type="text" maxlength="120" value="<?php echo esc_attr($title); ?>" data-hw-new-story-title>
                            <span class="m2o-field-meta"><span data-hw-new-story-error="title" hidden></span></span>
                        </label>
                        <label class="m2-field wide" for="hw-new-story-synopsis">
                            <span class="e-lbl"><span><?php esc_html_e('Description', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></span><em class="m2o-cnt" data-hw-new-story-counter="synopsis">0 / 2,000</em></span>
                            <textarea id="hw-new-story-synopsis" class="e-in e-ta m2o-desc" rows="4" maxlength="2000" data-hw-new-story-synopsis><?php echo esc_textarea($synopsis); ?></textarea>
                            <span class="m2o-field-meta"><span data-hw-new-story-error="synopsis" hidden></span></span>
                        </label>
                        <?php if ($strict) : ?>
                            <label class="m2-field wide" for="hw-new-story-subtitle">
                                <span class="e-lbl"><?php esc_html_e('Subtitle / hook', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></span>
                                <input id="hw-new-story-subtitle" class="e-in" type="text" maxlength="160" value="<?php echo esc_attr($subtitle); ?>" data-hw-new-story-subtitle>
                                <span class="m2o-field-meta"><span data-hw-new-story-error="subtitle" hidden></span></span>
                            </label>
                            <label class="m2-field wide" for="hw-new-story-rating">
                                <span class="e-lbl"><?php esc_html_e('Content rating', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></span>
                                <select id="hw-new-story-rating" class="e-in" data-hw-new-story-rating>
                                    <option value=""><?php esc_html_e('Select rating', 'default'); ?></option>
                                    <?php foreach (['everyone' => __('Everyone', 'default'), 'teen' => __('Teen (13+)', 'default'), 'mature' => __('Mature (17+)', 'default'), 'explicit' => __('Explicit / Adult', 'default')] as $value => $label) : ?>
                                        <option value="<?php echo esc_attr($value); ?>"<?php selected($rating, $value); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="m2o-field-meta"><span data-hw-new-story-error="content_rating" hidden></span></span>
                            </label>
                        <?php endif; ?>
                        <?php if ($genres) : ?>
                            <div class="wide" data-hw-new-story-genre>
                                <label class="e-lbl" id="hw-cs-primary-genre-label" for="hw-new-story-primary-genre-input"><?php esc_html_e('Primary genre', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></label>
                                <div class="m2o-tgc" role="group" aria-labelledby="hw-cs-primary-genre-label" data-hw-new-story-primary-genres>
                                    <?php foreach ($genres as $genre) :
                                        if (!is_array($genre)) {
                                            continue;
                                        }
                                        $gid = (int) ($genre['id'] ?? 0);
                                        $gname = (string) ($genre['name'] ?? '');
                                        if ($gid <= 0 || $gname === '') {
                                            continue;
                                        }
                                        $genre_slug = sanitize_title($gname);
                                        $genre_slug = ['sci-fi' => 'scifi', 'science-fiction' => 'scifi'][$genre_slug] ?? str_replace('-', '', $genre_slug);
                                        $icon = hw_cs_clay_icon('genre-' . $genre_slug);
                                        ?>
                                        <button type="button" class="m2-tag<?php echo $gid === $primary ? ' on is-active' : ''; ?>" aria-pressed="<?php echo $gid === $primary ? 'true' : 'false'; ?>" data-hw-new-story-primary-genre="<?php echo esc_attr((string) $gid); ?>">
                                            <?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <?php echo esc_html($gname); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <span data-hw-new-story-error="primary_genre" hidden></span>
                                <input id="hw-new-story-primary-genre-input" type="hidden" value="<?php echo esc_attr((string) $primary); ?>" data-hw-new-story-primary-genre-input>
                            </div>
                        <?php endif; ?>
                        <?php if ($tag_terms) : ?>
                            <div class="wide">
                                <span class="e-lbl"><span><?php esc_html_e('Tags', 'default'); ?> <i class="m2o-rec"><?php esc_html_e('Recommended', 'default'); ?></i></span><em class="m2o-cnt" data-hw-new-story-tag-count><?php echo esc_html(sprintf(__('%1$d of %2$d', 'default'), $tag_count, count($tag_terms))); ?></em></span>
                                <div class="md-well m2o-pick">
                                    <div class="m2o-tgc is-tags">
                                        <?php foreach ($tag_terms as $term) :
                                            $tid = (int) $term['id'];
                                            $on = in_array($tid, $selected_tags, true);
                                            ?>
                                            <button type="button" class="m2-tag<?php echo $on ? ' on is-active' : ''; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" data-hw-new-story-tag="<?php echo esc_attr((string) $tid); ?>"><?php echo esc_html((string) $term['name']); ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="hw-write-sr" hidden>
                        <?php if (!$strict) : ?>
                            <input type="text" value="<?php echo esc_attr($subtitle); ?>" data-hw-new-story-subtitle>
                            <select data-hw-new-story-rating><option value="<?php echo esc_attr($rating); ?>" selected></option></select>
                        <?php endif; ?>
                        <select data-hw-new-story-language>
                            <option value="<?php echo esc_attr((string) ($draft['language'] ?? 'english')); ?>" selected></option>
                        </select>
                        <input type="hidden" value="<?php echo esc_attr((string) ($draft['story_status'] ?? 'draft')); ?>" data-hw-new-story-status-input>
                        <input type="text" value="<?php echo esc_attr((string) ($draft['original_language'] ?? '')); ?>" data-hw-new-story-original-language>
                        <input type="text" value="<?php echo esc_attr((string) ($draft['alternate_title'] ?? '')); ?>" data-hw-new-story-alternate-title>
                        <input type="text" data-hw-new-story-warning-input>
                        <div data-hw-new-story-warning-list></div>
                    </div>
                    <div class="m2o-bar">
                        <a class="cbtn" href="<?php echo esc_url($back_url); ?>"><?php echo hw_cs_clay_icon('arrow-left'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="cbtn pri" data-hw-new-story-save-draft><?php echo hw_cs_clay_icon('arrow-right'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Save draft', 'default'); ?></button>
                    </div>
                </section>
                <aside class="lib-slab">
                    <header class="csh"><h2 class="cst"><?php esc_html_e('Saved as draft', 'default'); ?></h2></header>
                    <div class="md-well m2o-cks">
                        <?php
                        $checks = [
                            ['key' => 'title', 'label' => __('Title', 'default'), 'done' => $title !== '', 'value' => $title !== '' ? __('Done', 'default') : __('Needed', 'default')],
                            ['key' => 'synopsis', 'label' => __('Description', 'default'), 'done' => $synopsis !== '', 'value' => $synopsis !== '' ? __('Done', 'default') : __('Needed', 'default')],
                        ];
                        if ($genres) {
                            $checks[] = ['key' => 'primary_genre', 'label' => __('Primary genre', 'default'), 'done' => $primary > 0, 'value' => $primary > 0 ? __('Done', 'default') : __('Needed', 'default')];
                        }
                        if ($tag_terms) {
                            $checks[] = ['key' => 'tags', 'label' => __('Tags', 'default'), 'done' => $tag_count > 0, 'value' => (string) $tag_count];
                        }
                        $hook_ready = $subtitle !== '' && $rating !== '';
                        $checks[] = ['key' => 'hook_rating', 'label' => __('Hook & rating', 'default'), 'done' => $hook_ready, 'value' => $hook_ready ? __('Done', 'default') : __('To publish', 'default')];
                        if ($story_id > 0) {
                            $later = $has_cover && $chapter_count > 0;
                            $later_value = $later ? __('Done', 'default') : __('Later', 'default');
                            $checks[] = ['key' => 'cover_chapters', 'label' => __('Cover & chapters', 'default'), 'done' => $later, 'value' => $later_value];
                        }
                        foreach ($checks as $check) :
                            ?>
                            <div class="m2o-ck<?php echo empty($check['done']) ? ' todo' : ''; ?>" data-hw-cs-saved="<?php echo esc_attr((string) $check['key']); ?>">
                                <span class="is-done-icon"><?php echo hw_cs_clay_icon('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="is-todo-icon"><?php echo hw_cs_clay_icon('clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span><?php echo esc_html((string) $check['label']); ?></span>
                                <b data-hw-cs-saved-value><?php echo esc_html((string) $check['value']); ?></b>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($saved_label !== '') : ?>
                        <div class="m2o-auto"><span class="clay-pill lib-total" data-hw-new-story-autosave><?php echo esc_html(sprintf(__('Saved %s', 'default'), $saved_label)); ?></span></div>
                    <?php else : ?>
                        <div class="m2o-auto" hidden><span class="clay-pill lib-total" data-hw-new-story-autosave></span></div>
                    <?php endif; ?>
                </aside>
            </div>
            <div class="hw-cs-toast" data-hw-cs-toast hidden></div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
