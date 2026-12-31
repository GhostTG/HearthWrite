<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardCreateStoryStepper.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardCreateStoryOnboardingRender.php';

if (!function_exists('hw_cs_hydrate_identity_from_story')) {
    /**
     * Prefer live story fields when editing an existing draft via ?story_id=.
     *
     * @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    function hw_cs_hydrate_identity_from_story(array $draft, $story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return $draft;
        }
        $post = get_post($story_id);
        if (!$post) {
            return $draft;
        }
        $draft['story_id'] = $story_id;
        $draft['title'] = (string) $post->post_title;
        $syn = (string) get_post_meta($story_id, 'hw_story_synopsis', true);
        $draft['synopsis'] = $syn !== '' ? $syn : (string) $post->post_content;
        $subtitle = (string) get_post_meta($story_id, 'hw_story_subtitle', true);
        if ($subtitle === '' && !empty($post->post_excerpt)) {
            // Legacy drafts may have stored the hook only as post_excerpt.
            $subtitle = (string) $post->post_excerpt;
        }
        $draft['subtitle'] = $subtitle;
        $draft['pitch'] = '';
        $draft['language'] = sanitize_key((string) get_post_meta($story_id, 'hw_story_language', true) ?: 'english');
        $draft['content_rating'] = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
        $ai_disc = sanitize_key((string) get_post_meta($story_id, 'hw_story_ai_disclosure', true));
        $draft['ai_disclosure'] = in_array($ai_disc, ['human_written', 'ai_assisted_editing', 'ai_generated'], true) ? $ai_disc : 'human_written';
        $draft['original_language'] = (string) get_post_meta($story_id, 'hw_story_original_language', true);
        $draft['alternate_title'] = (string) get_post_meta($story_id, 'hw_story_alternate_title', true);
        $warnings = get_post_meta($story_id, 'hw_story_content_warnings', true);
        $draft['content_warnings'] = is_array($warnings) ? $warnings : [];
        $status = (string) get_post_meta($story_id, 'story_status', true);
        if ($status === '') {
            $status = 'draft';
        }
        $draft['story_status'] = sanitize_key($status);
        return $draft;
    }
}

if (!function_exists('hw_cs_wizard_neighbor_slug')) {
    /**
     * @param string $slug
     * @param int    $delta -1|1
     */
    function hw_cs_wizard_neighbor_slug($slug, $delta = 1) {
        $slugs = array_column(hw_cs_wizard_steps(), 'slug');
        $idx = array_search(hw_cs_normalize_wizard_step($slug), $slugs, true);
        if ($idx === false) {
            return 'identity';
        }
        $next = (int) $idx + (int) $delta;
        if ($next < 0) {
            return $slugs[0];
        }
        if ($next >= count($slugs)) {
            return $slugs[count($slugs) - 1];
        }
        return $slugs[$next];
    }
}

if (!function_exists('hw_cs_wizard_steps')) {
    /**
     * @return array<int, array{slug:string,label:string,description:string}>
     */
    function hw_cs_wizard_steps() {
        return [
            ['slug' => 'identity', 'label' => __('Identity', 'default'), 'description' => __('Core story details', 'default')],
            ['slug' => 'genre-discovery', 'label' => __('Genre & Discovery', 'default'), 'description' => __('How readers find it', 'default')],
            ['slug' => 'branding', 'label' => __('Branding', 'default'), 'description' => __('Cover and visual style', 'default')],
            ['slug' => 'chapters', 'label' => __('Chapters', 'default'), 'description' => __('Structure and ordering', 'default')],
            ['slug' => 'reader-experience', 'label' => __('Reader Experience', 'default'), 'description' => __('Interaction settings', 'default')],
            ['slug' => 'monetization', 'label' => __('Monetization', 'default'), 'description' => __('Revenue controls', 'default')],
            ['slug' => 'publishing', 'label' => __('Publishing', 'default'), 'description' => __('Visibility and schedule', 'default')],
            ['slug' => 'review-launch', 'label' => __('Review & Launch', 'default'), 'description' => __('Final checks', 'default')],
        ];
    }
}

if (!function_exists('hw_cs_normalize_wizard_step')) {
    /**
     * @param string $step
     */
    function hw_cs_normalize_wizard_step($step = '') {
        $step = sanitize_key((string) $step);
        if ($step === '' || $step === 'setup') {
            return 'identity';
        }
        $valid = array_column(hw_cs_wizard_steps(), 'slug');
        return in_array($step, $valid, true) ? $step : 'identity';
    }
}

if (!function_exists('hw_cs_wizard_step_index')) {
    /**
     * @param string $slug
     */
    function hw_cs_wizard_step_index($slug) {
        $slug = hw_cs_normalize_wizard_step($slug);
        foreach (hw_cs_wizard_steps() as $idx => $step) {
            if ($step['slug'] === $slug) {
                return (int) $idx;
            }
        }
        return 0;
    }
}

if (!function_exists('hw_cs_render_create_story_workflow')) {
    /**
     * Post-entry workflow shell (fresh/import). Metadata phases load here, not on entry.
     */
    function hw_cs_render_create_story_workflow($user_id, $flow) {
        $user_id = absint($user_id);
        $flow = ($flow === 'import') ? 'import' : 'fresh';
        $tags_grouped = hw_cs_get_story_tags_grouped();
        $genres = hw_cs_get_genre_terms();
        $statuses = hw_cs_story_status_options();
        $onboarding_context = hw_cs_onboarding_draft_context_args(hw_cs_request_onboarding_context());
        $draft_context = $onboarding_context ? 'onboarding' : '';
        $entry_url = hw_author_dashboard_create_story_url($onboarding_context);
        $close_url = hw_author_dashboard_panel_url('overview');
        $drafts_url = function_exists('hw_author_dashboard_stories_drafts_url')
            ? hw_author_dashboard_stories_drafts_url()
            : hw_author_dashboard_panel_url('stories', ['hw_stories_status' => 'draft']);
        ob_start();
        ?>
        <div class="hw-create-story hw-create-story--workflow" data-hw-create-story data-hw-cs-flow="<?php echo esc_attr($flow); ?>" data-hw-cs-context="<?php echo esc_attr($draft_context); ?>" data-hw-cs-onboarding-nonce="<?php echo esc_attr($onboarding_context['onboarding_nonce'] ?? ''); ?>" data-hw-cs-tags-grouped="<?php echo esc_attr((string) wp_json_encode($tags_grouped)); ?>">
            <?php if ($flow === 'fresh') : ?>
                <?php echo hw_cs_render_fresh_workflow($user_id, $genres, $statuses, $tags_grouped); // phpcs:ignore ?>
            <?php else : ?>
                <div class="hw-write">
                    <?php echo hw_cs_clay_top($close_url, hw_cs_page_title($draft_context === 'onboarding')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php echo hw_cs_render_onboarding_stepper('story-draft'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php echo hw_cs_render_import_workflow($user_id, $tags_grouped); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            <?php endif; ?>

            <dialog class="hw-cs-modal" data-hw-cs-tag-modal>
                <form method="dialog" class="lib-slab">
                    <header class="csh">
                        <h2 class="cst" data-hw-cs-tag-modal-title><?php esc_html_e('Select Tags', 'default'); ?></h2>
                        <button type="button" class="cbtn" data-hw-cs-tag-modal-close><?php esc_html_e('Close', 'default'); ?></button>
                    </header>
                    <label class="m2-field wide">
                        <span class="screen-reader-text"><?php esc_html_e('Search tags', 'default'); ?></span>
                        <input type="search" class="e-in" placeholder="<?php esc_attr_e('Search tags...', 'default'); ?>" data-hw-cs-tag-modal-search />
                    </label>
                    <div class="m2o-tgc" data-hw-cs-tag-modal-grid></div>
                    <div class="m2o-tgc" data-hw-cs-tag-modal-selected></div>
                    <div class="m2o-bar">
                        <button type="button" class="cbtn" data-hw-cs-tag-modal-close><?php esc_html_e('Cancel', 'default'); ?></button>
                        <button type="button" class="cbtn pri" data-hw-cs-tag-modal-confirm><?php esc_html_e('Confirm Tags', 'default'); ?></button>
                    </div>
                </form>
            </dialog>

            <div class="hw-cs-toast" data-hw-cs-toast hidden></div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_fresh_workflow')) {
    function hw_cs_render_fresh_workflow($user_id, array $genres, array $statuses, array $tags_grouped) {
        unset($statuses);
        $user_id = absint($user_id);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only wizard step query param.
        $step = hw_cs_normalize_wizard_step(isset($_GET['hw_cs_step']) ? sanitize_key(wp_unslash((string) $_GET['hw_cs_step'])) : 'identity');
        $context = function_exists('hw_cs_resolve_fresh_workflow_context')
            ? hw_cs_resolve_fresh_workflow_context($user_id)
            : ['story_id' => 0, 'draft' => []];
        $draft = (array) ($context['draft'] ?? []);
        $story_id = absint($context['story_id'] ?? 0);
        $onboarding_context = hw_cs_onboarding_draft_context_args(hw_cs_request_onboarding_context());
        $draft_context = $onboarding_context ? 'onboarding' : '';

        // Previewing later steps soft-creates a private draft so navigation stays free.
        if ($step !== 'identity' && $story_id <= 0 && function_exists('hw_cs_identity_post_from_state')) {
            $seed = function_exists('hw_cs_sanitize_identity_payload')
                ? hw_cs_sanitize_identity_payload(array_merge($draft, ['story_id' => 0]), false)
                : ['data' => $draft];
            $created = hw_cs_identity_post_from_state($user_id, (array) ($seed['data'] ?? []), false);
            if (!empty($created['ok'])) {
                $story_id = absint($created['story_id'] ?? 0);
                if ($story_id > 0 && function_exists('hw_cs_hydrate_identity_from_story')) {
                    $draft = hw_cs_hydrate_identity_from_story($draft, $story_id);
                }
            }
        }

        $gaps = function_exists('hw_cs_wizard_completion_gaps')
            ? hw_cs_wizard_completion_gaps($story_id, $user_id)
            : [];
        $wizard_complete = empty($gaps);

        $close_url = hw_author_dashboard_panel_url('overview');
        $stories_url = hw_author_dashboard_panel_url('stories');
        $prev_slug = hw_cs_wizard_neighbor_slug($step, -1);
        $next_slug = hw_cs_wizard_neighbor_slug($step, 1);
        $flow_args = $onboarding_context;
        $prev_url = hw_author_dashboard_create_story_url(array_merge(['hw_cs_flow' => 'fresh', 'hw_cs_step' => $prev_slug, 'story_id' => $story_id], $flow_args));
        $next_url = hw_author_dashboard_create_story_url(array_merge(['hw_cs_flow' => 'fresh', 'hw_cs_step' => $next_slug, 'story_id' => $story_id], $flow_args));
        $manage_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('manage', ['story_id' => $story_id])
            : $stories_url;
        $chapters_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : $stories_url;

        ob_start();
        ?>
        <div
            class="hw-write hw-create-story-page"
            data-hw-new-story-wizard
            data-hw-cs-wizard-step="<?php echo esc_attr($step); ?>"
            data-hw-new-story-id="<?php echo esc_attr((string) $story_id); ?>"
            data-hw-cs-wizard-complete="<?php echo $wizard_complete ? '1' : '0'; ?>"
            data-hw-cs-wizard-gaps="<?php echo esc_attr((string) wp_json_encode($gaps)); ?>"
            data-hw-cs-context="<?php echo esc_attr($draft_context); ?>"
            data-hw-cs-onboarding-nonce="<?php echo esc_attr($onboarding_context['onboarding_nonce'] ?? ''); ?>"
            data-hw-new-story-warnings="<?php echo esc_attr((string) wp_json_encode((array) ($draft['content_warnings'] ?? []))); ?>"
        >
            <?php echo hw_cs_clay_top($close_url, hw_cs_page_title($draft_context === 'onboarding')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo hw_cs_render_onboarding_stepper($step === 'review-launch' ? 'draft-ready' : 'story-draft', $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <span class="hw-write-sr" data-hw-new-story-autosave></span>
            <?php if ($step !== 'review-launch') : ?>
            <div class="m2o-bar">
                    <?php if ($step === 'identity') : ?>
                        <button type="button" class="cbtn" data-hw-new-story-save-draft><?php esc_html_e('Save Progress', 'default'); ?></button>
                        <button type="button" class="cbtn pri" data-hw-new-story-next><?php esc_html_e('Next Step', 'default'); ?></button>
                    <?php elseif ($step === 'genre-discovery') : ?>
                        <a class="cbtn" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="cbtn pri" data-hw-new-story-genre-next><?php esc_html_e('Continue', 'default'); ?></button>
                    <?php elseif ($step === 'branding') : ?>
                        <a class="cbtn" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="cbtn pri" data-hw-cs-branding-next><?php esc_html_e('Continue', 'default'); ?></button>
                    <?php else : ?>
                        <a class="cbtn" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <a class="cbtn pri" href="<?php echo esc_url($next_url); ?>" data-hw-cs-step-continue><?php esc_html_e('Continue', 'default'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php
            if ($step === 'genre-discovery') {
                echo hw_cs_render_genre_discovery_step($story_id, $genres, $tags_grouped, $gaps); // phpcs:ignore
            } else {
                echo hw_cs_render_wizard_later_step($step, $story_id, $stories_url, $chapters_url, $manage_url, $next_url, $gaps, $draft); // phpcs:ignore
            }
            ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_genre_discovery_step')) {
    /**
     * @param int   $story_id
     * @param array<int, array<string, mixed>> $genres
     * @param array<string, array<string, mixed>> $tags_grouped
     * @param array<int, array{key?:string,message?:string}> $gaps
     */
    function hw_cs_render_genre_discovery_step($story_id, array $genres, array $tags_grouped, array $gaps = []) {
        $story_id = absint($story_id);
        unset($gaps);
        $primary = 0;
        $secondary = [];
        $selected_tags = [];
        if ($story_id > 0 && taxonomy_exists('genre')) {
            $current = wp_get_object_terms($story_id, 'genre', ['fields' => 'ids']);
            if (!is_wp_error($current) && $current) {
                $ids = array_map('absint', (array) $current);
                $primary = $ids[0] ?? 0;
                $secondary = array_slice($ids, 1, 3);
            }
        }
        if ($story_id > 0 && taxonomy_exists('story_tag')) {
            $tag_ids = wp_get_object_terms($story_id, 'story_tag', ['fields' => 'ids']);
            if (!is_wp_error($tag_ids) && $tag_ids) {
                $selected_tags = array_map('absint', (array) $tag_ids);
            }
        }
        ob_start();
        ?>
        <div class="m2o-cols" data-hw-new-story-genre>
            <section class="lib-slab m2o-main">
                <header class="csh"><h2 class="cst" id="hw-new-story-genre-title"><?php esc_html_e('Genre & Discovery', 'default'); ?></h2></header>
                <div class="m2o-form">
                    <div class="wide">
                        <label class="e-lbl" id="hw-cs-primary-genre-label" for="hw-new-story-primary-genre-input"><?php esc_html_e('Primary genre', 'default'); ?> <i class="m2o-req"><?php esc_html_e('Required', 'default'); ?></i></label>
                        <div class="m2o-tgc" role="group" aria-labelledby="hw-cs-primary-genre-label" data-hw-new-story-primary-genres>
                            <?php if (empty($genres)) : ?>
                                <p><?php esc_html_e('No genres are available yet. You can continue and set genres later from Stories.', 'default'); ?></p>
                            <?php else : ?>
                                <?php foreach ($genres as $genre) : ?>
                                    <?php $on = ((int) $genre['id'] === $primary); ?>
                                    <button type="button" class="m2-tag<?php echo $on ? ' on is-active' : ''; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" data-hw-new-story-primary-genre="<?php echo esc_attr((string) (int) $genre['id']); ?>"><?php echo esc_html((string) $genre['name']); ?></button>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <span data-hw-new-story-error="primary_genre" hidden></span>
                        <input id="hw-new-story-primary-genre-input" type="hidden" value="<?php echo esc_attr((string) $primary); ?>" data-hw-new-story-primary-genre-input />
                    </div>
                    <?php if ($genres) : ?>
                        <div class="wide">
                            <span class="e-lbl" id="hw-cs-secondary-genre-label"><?php esc_html_e('Secondary genres', 'default'); ?></span>
                            <div class="m2o-tgc" role="group" aria-labelledby="hw-cs-secondary-genre-label" data-hw-new-story-secondary-genres>
                                <?php foreach ($genres as $genre) : ?>
                                    <?php $on = in_array((int) $genre['id'], $secondary, true); ?>
                                    <button type="button" class="m2-tag<?php echo $on ? ' on is-active' : ''; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" data-hw-new-story-secondary-genre="<?php echo esc_attr((string) (int) $genre['id']); ?>"><?php echo esc_html((string) $genre['name']); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <span data-hw-new-story-error="secondary_genres" hidden></span>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($tags_grouped as $cat_slug => $group) :
                        $terms = (array) ($group['terms'] ?? []);
                        if (!$terms) {
                            continue;
                        }
                        ?>
                        <div class="wide" data-hw-new-story-tag-group="<?php echo esc_attr((string) $cat_slug); ?>">
                            <span class="e-lbl"><?php echo esc_html((string) ($group['name'] ?? $cat_slug)); ?></span>
                            <div class="m2o-tgc">
                                <?php foreach ($terms as $term) : ?>
                                    <?php $on = in_array((int) $term['id'], $selected_tags, true); ?>
                                    <button type="button" class="m2-tag<?php echo $on ? ' on is-active' : ''; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" data-hw-new-story-tag="<?php echo esc_attr((string) (int) $term['id']); ?>"><?php echo esc_html((string) $term['name']); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="m2o-bar">
                        <button type="button" class="cbtn pri" data-hw-new-story-genre-next><?php esc_html_e('Save & Continue', 'default'); ?></button>
                    </div>
                </div>
            </section>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_wizard_later_step')) {
    /**
     * Branding through draft ready. Markup uses the clay trays.
     *
     * @param string $step
     * @param int    $story_id
     * @param string $stories_url
     * @param string $chapters_url
     * @param string $manage_url
     * @param string $next_url
     * @param array<int, array{key?:string,label?:string,step?:string,message?:string}> $gaps
     * @param array<string, mixed> $draft
     */
    function hw_cs_render_wizard_later_step($step, $story_id, $stories_url, $chapters_url = '', $manage_url = '', $next_url = '', array $gaps = [], array $draft = []) {
        $step = hw_cs_normalize_wizard_step($step);
        $story_id = absint($story_id);
        if ($chapters_url === '') {
            $chapters_url = $stories_url;
        }
        if ($manage_url === '') {
            $manage_url = $stories_url;
        }
        if ($next_url === '') {
            $next_url = hw_author_dashboard_create_story_url([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => hw_cs_wizard_neighbor_slug($step, 1),
                'story_id' => $story_id,
            ]);
        }
        $has_cover = $story_id > 0 && function_exists('hw_story_has_cover') && hw_story_has_cover($story_id);
        $cover_url = '';
        if ($story_id > 0 && function_exists('hw_ad_get_story_cover_url')) {
            $cover_url = (string) hw_ad_get_story_cover_url($story_id);
        }
        if ($cover_url === '' && $story_id > 0) {
            $thumb = get_the_post_thumbnail_url($story_id, 'medium');
            $cover_url = is_string($thumb) ? $thumb : '';
        }
        if ($cover_url !== '') {
            $has_cover = true;
        }
        $support = $story_id > 0 && function_exists('hw_story_support_url') ? hw_story_support_url($story_id) : '';
        $comments_on = $story_id > 0 ? ((string) get_post_meta($story_id, 'hw_story_comments_enabled', true) !== '0') : true;
        $ratings_on = $story_id > 0 ? ((string) get_post_meta($story_id, 'hw_story_ratings_enabled', true) !== '0') : true;
        $title = $story_id > 0 ? get_the_title($story_id) : '';
        $wizard_complete = empty($gaps);

        ob_start();
        if ($step === 'branding') :
            ?>
            <section class="lib-slab m2o-main" data-hw-cs-branding>
                <header class="csh"><h2 class="cst"><?php esc_html_e('Cover & Branding', 'default'); ?></h2></header>
                <div class="md-well m2o-drop" data-hw-cs-cover-drop>
                    <input type="file" accept="image/jpeg,image/png,image/webp" data-hw-cs-cover-file hidden />
                    <img class="m2o-cover" data-hw-cs-cover-img src="<?php echo esc_url($cover_url); ?>" alt="" <?php echo $has_cover && $cover_url !== '' ? '' : 'hidden'; ?> />
                    <span data-hw-cs-cover-placeholder <?php echo $has_cover && $cover_url !== '' ? 'hidden' : ''; ?>><?php esc_html_e('No cover yet', 'default'); ?></span>
                    <button type="button" class="cbtn" data-hw-cs-cover-choose><?php echo $has_cover ? esc_html__('Replace cover', 'default') : esc_html__('Choose cover', 'default'); ?></button>
                </div>
            </section>
            <?php
        elseif ($step === 'chapters') :
            ?>
            <section class="lib-slab m2o-main">
                <header class="csh"><h2 class="cst"><?php esc_html_e('Chapters', 'default'); ?></h2></header>
                <p><?php esc_html_e('Write and reorder chapters in the Chapter Manager. You can return here anytime.', 'default'); ?></p>
                <div class="m2o-bar">
                    <a class="cbtn pri" href="<?php echo esc_url($chapters_url); ?>"><?php esc_html_e('Open Chapter Manager', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Continue without chapters', 'default'); ?></a>
                </div>
            </section>
            <?php
        elseif ($step === 'reader-experience') :
            ?>
            <section class="lib-slab m2o-main" data-hw-cs-reader-exp>
                <header class="csh"><h2 class="cst"><?php esc_html_e('Reader Experience', 'default'); ?></h2></header>
                <label class="m2o-ck"><input type="checkbox" data-hw-cs-opt-comments <?php checked($comments_on); ?> /><span><?php esc_html_e('Allow chapter discussion', 'default'); ?></span></label>
                <label class="m2o-ck"><input type="checkbox" data-hw-cs-opt-ratings <?php checked($ratings_on); ?> /><span><?php esc_html_e('Allow ratings & reviews', 'default'); ?></span></label>
                <div class="m2o-bar">
                    <button type="button" class="cbtn pri" data-hw-cs-reader-save><?php esc_html_e('Save & Continue', 'default'); ?></button>
                </div>
            </section>
            <?php
        elseif ($step === 'monetization') :
            ?>
            <section class="lib-slab m2o-main" data-hw-cs-monetization>
                <header class="csh"><h2 class="cst"><?php esc_html_e('Monetization', 'default'); ?></h2></header>
                <label class="m2-field wide">
                    <span class="e-lbl"><?php esc_html_e('Support URL', 'default'); ?></span>
                    <input type="url" class="e-in" data-hw-cs-support-url value="<?php echo esc_attr($support); ?>" placeholder="https://" />
                </label>
                <p><?php esc_html_e('Optional external support link. HearthWrite does not process payments.', 'default'); ?></p>
                <div class="m2o-bar">
                    <button type="button" class="cbtn pri" data-hw-cs-monetization-save><?php esc_html_e('Save & Continue', 'default'); ?></button>
                    <a class="cbtn" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
                </div>
            </section>
            <?php
        elseif ($step === 'publishing') :
            ?>
            <section class="lib-slab m2o-main">
                <header class="csh"><h2 class="cst"><?php esc_html_e('Publishing', 'default'); ?></h2></header>
                <div class="md-well m2o-cks">
                    <div class="m2o-ck"><span><?php esc_html_e('Draft stories are invisible to readers.', 'default'); ?></span></div>
                    <div class="m2o-ck"><span><?php esc_html_e('Publish individual chapters when they are ready.', 'default'); ?></span></div>
                    <div class="m2o-ck"><span><?php esc_html_e('You can keep editing details after launch.', 'default'); ?></span></div>
                </div>
                <div class="m2o-bar">
                    <a class="cbtn pri" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Continue to Review', 'default'); ?></a>
                </div>
            </section>
            <?php
        else :
            $synopsis = trim((string) ($draft['synopsis'] ?? ''));
            $live_chapters = ($story_id > 0 && function_exists('hw_story_live_chapter_count')) ? hw_story_live_chapter_count($story_id, 1) : 0;
            $flow_args = function_exists('hw_cs_onboarding_draft_context_args')
                ? hw_cs_onboarding_draft_context_args(hw_cs_request_onboarding_context())
                : [];
            $details_url = hw_author_dashboard_create_story_url(array_merge([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => 'identity',
                'story_id' => $story_id,
            ], $flow_args));
            $cover_step_url = $story_id > 0 ? hw_author_dashboard_create_story_url(array_merge([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => 'branding',
                'story_id' => $story_id,
            ], $flow_args)) : '';
            $import_url = hw_author_dashboard_create_story_url(array_merge([
                'hw_cs_flow' => 'import',
                'hw_cs_step' => 'setup',
            ], $flow_args));
            $studio_url = function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('overview')
                : $stories_url;
            $chapter_hint = $live_chapters > 0
                ? sprintf(_n('%s chapter', '%s chapters', $live_chapters, 'default'), number_format_i18n($live_chapters))
                : __('Write your first chapter', 'default');
            $checks = [];
            if ($story_id > 0) {
                $checks[] = ['key' => 'title', 'label' => __('Title', 'default'), 'done' => $title !== '', 'detail' => $title !== '' ? __('Done', 'default') : __('Needed', 'default')];
                $checks[] = ['key' => 'synopsis', 'label' => __('Description', 'default'), 'done' => $synopsis !== '', 'detail' => $synopsis !== '' ? __('Done', 'default') : __('Needed', 'default')];
                $checks[] = ['key' => 'cover', 'label' => __('Cover', 'default'), 'done' => $has_cover, 'detail' => $has_cover ? __('Done', 'default') : __('Later', 'default')];
                $checks[] = ['key' => 'chapters', 'label' => __('Chapters', 'default'), 'done' => $live_chapters > 0, 'detail' => $live_chapters > 0 ? (string) $live_chapters : __('Later', 'default')];
            }
            $shown = ['title' => true, 'synopsis' => true, 'description' => true, 'cover' => true, 'chapters' => true];
            foreach ($gaps as $gap) {
                $gap_key = (string) ($gap['key'] ?? '');
                if ($gap_key !== '' && isset($shown[$gap_key])) {
                    continue;
                }
                $gap_label = (string) ($gap['label'] ?? $gap['message'] ?? '');
                if ($gap_label === '') {
                    continue;
                }
                $checks[] = [
                    'key' => $gap_key,
                    'label' => $gap_label,
                    'done' => false,
                    'detail' => __('To publish', 'default'),
                ];
            }
            ?>
            <div class="m2o-cols side">
                <section class="lib-slab m2o-main">
                    <header class="csh"><h2 class="cst"><?php esc_html_e('Your draft is ready', 'default'); ?></h2></header>
                    <div class="md-well m2o-draft">
                        <?php if ($cover_url !== '') : ?>
                            <img class="m2o-cover" src="<?php echo esc_url($cover_url); ?>" alt="" />
                        <?php else : ?>
                            <div class="m2o-nocov"><span><?php esc_html_e('No cover', 'default'); ?></span></div>
                        <?php endif; ?>
                        <div class="m2o-dt">
                            <h3><?php echo esc_html($title !== '' ? $title : __('Untitled draft', 'default')); ?></h3>
                            <?php if ($synopsis !== '') : ?><p><?php echo esc_html(wp_trim_words($synopsis, 40)); ?></p><?php endif; ?>
                            <div class="m2o-dact">
                                <a class="cbtn" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Writing Studio', 'default'); ?></a>
                                <a class="cbtn" href="<?php echo esc_url($details_url); ?>"><?php esc_html_e('Edit details', 'default'); ?></a>
                                <?php if ($cover_step_url !== '') : ?>
                                    <a class="cbtn" href="<?php echo esc_url($cover_step_url); ?>"><?php esc_html_e('Upload cover', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="m2o-next">
                        <a class="md-well m2o-nx" href="<?php echo esc_url($chapters_url); ?>"><span class="jc-si"><?php echo hw_cs_clay_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php esc_html_e('Chapter Manager', 'default'); ?></b><span><?php echo esc_html($chapter_hint); ?></span></div></a>
                        <a class="md-well m2o-nx" href="<?php echo esc_url($import_url); ?>"><span class="jc-si"><?php echo hw_cs_clay_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php esc_html_e('Import chapters', 'default'); ?></b><span><?php esc_html_e('File, paste or URL', 'default'); ?></span></div></a>
                        <a class="md-well m2o-nx" href="<?php echo esc_url($stories_url); ?>"><span class="jc-si"><?php echo hw_cs_clay_icon('book'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div><b><?php esc_html_e('My Stories', 'default'); ?></b><span><?php esc_html_e('All drafts in Studio', 'default'); ?></span></div></a>
                    </div>
                    <div class="m2o-bar">
                        <a class="cbtn" href="<?php echo esc_url($details_url); ?>"><?php echo hw_cs_clay_icon('arrow-left'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Back', 'default'); ?></a>
                        <?php if ($wizard_complete && $story_id > 0) : ?>
                            <a class="cbtn pri" href="<?php echo esc_url($manage_url); ?>" data-hw-cs-finish><?php esc_html_e('Open Story Manager', 'default'); ?></a>
                        <?php else : ?>
                            <button type="button" class="cbtn pri" data-hw-cs-finish-blocked aria-controls="hw-cs-finish-gaps"><?php esc_html_e('Open Story Manager', 'default'); ?></button>
                        <?php endif; ?>
                    </div>
                    <div class="md-well m2o-cks" id="hw-cs-finish-gaps" data-hw-cs-gaps-banner hidden>
                        <?php foreach ($gaps as $gap) :
                            $gap_step = (string) ($gap['step'] ?? 'identity');
                            if ($gap_step === 'publishing') {
                                $gap_step = 'identity';
                            }
                            $fix_url = hw_author_dashboard_create_story_url(array_merge([
                                'hw_cs_flow' => 'fresh',
                                'hw_cs_step' => $gap_step,
                                'story_id' => $story_id,
                            ], $flow_args));
                            $label = (string) ($gap['label'] ?? $gap['message'] ?? '');
                            if ($label === '') {
                                continue;
                            }
                            ?>
                            <a class="m2o-ck" href="<?php echo esc_url($fix_url); ?>"><?php echo esc_html($label); ?></a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php if ($checks) : ?>
                <aside class="lib-slab">
                    <header class="csh"><h2 class="cst"><?php esc_html_e('Before you publish', 'default'); ?></h2></header>
                    <div class="md-well m2o-cks">
                        <?php foreach ($checks as $check) : ?>
                            <div class="m2o-ck<?php echo $check['done'] ? '' : ' todo'; ?>">
                                <span class="jc-si"><?php echo hw_cs_clay_icon($check['done'] ? 'check' : 'clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span><?php echo esc_html($check['label']); ?></span>
                                <b><?php echo esc_html($check['detail']); ?></b>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </aside>
                <?php endif; ?>
            </div>
            <?php
        endif;
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_import_workflow')) {
    function hw_cs_render_import_workflow($user_id, array $tags_grouped) {
        unset($user_id, $tags_grouped);
        $genres = function_exists('hw_cs_get_genre_terms') ? hw_cs_get_genre_terms() : [];
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only import method query param.
        $import_method = isset($_GET['hw_cs_method']) ? sanitize_key(wp_unslash((string) $_GET['hw_cs_method'])) : 'file';
        if (!in_array($import_method, ['file', 'paste', 'url'], true)) {
            $import_method = 'file';
        }
        if (function_exists('hw_import_ensure_parsers')) {
            hw_import_ensure_parsers();
        }
        $platforms_raw = function_exists('hw_import_certified_platform_labels') ? hw_import_certified_platform_labels() : [];
        $platforms = is_array($platforms_raw) ? $platforms_raw : [];
        $fresh_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url()
            : add_query_arg('hw_dashboard', 'create-story', $studio_url);
        $also = [
            ['label' => __('Paste text', 'default'), 'value' => __('Any length', 'default')],
        ];
        if (function_exists('hw_import_get_adapter') && hw_import_get_adapter('patreon')) {
            $also[] = ['label' => __('Patreon', 'default'), 'value' => __('Export / paste', 'default')];
        }
        if (function_exists('hw_import_get_adapter') && hw_import_get_adapter('wordpress')) {
            $also[] = ['label' => __('WordPress', 'default'), 'value' => __('Public posts', 'default')];
        }
        if (function_exists('hw_import_get_adapter') && hw_import_get_adapter('generic')) {
            $also[] = ['label' => __('Other public sites', 'default'), 'value' => __('Best effort', 'default')];
        }
        ob_start();
        ?>
        <div data-hw-import-root>

            <!-- ═══ Step 1: Source Selection ═══ -->
            <section data-hw-import-step="source">
                <div class="m2o-cols side">
                <section class="lib-slab m2o-main">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Your story draft', 'default'); ?></h2>
                    <div class="cshr"><span class="clay-pill lib-count"><?php esc_html_e('Private draft', 'default'); ?></span></div>
                </header>
                <div class="m2o-meth">
                    <a class="m2o-mc" href="<?php echo esc_url($fresh_url); ?>">
                        <span class="jc-si"><?php echo hw_cs_clay_icon('quill'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <b><?php esc_html_e('Start fresh', 'default'); ?></b>
                        <span><?php esc_html_e('Write in the HearthWrite editor', 'default'); ?></span>
                    </a>
                    <div class="m2o-meth-set" role="radiogroup" aria-label="<?php esc_attr_e('How would you like to begin?', 'default'); ?>">
                    <button type="button" class="m2o-mc<?php echo $import_method === 'file' ? ' on is-selected' : ''; ?>" data-hw-import-method="file" role="radio" aria-checked="<?php echo $import_method === 'file' ? 'true' : 'false'; ?>">
                        <span class="jc-si"><?php echo hw_cs_clay_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <b><?php esc_html_e('Upload file', 'default'); ?></b>
                        <span><?php esc_html_e('DOCX, EPUB, TXT or MD · up to 20MB', 'default'); ?></span>
                    </button>
                    <button type="button" class="m2o-mc<?php echo $import_method === 'paste' ? ' on is-selected' : ''; ?>" data-hw-import-method="paste" role="radio" aria-checked="<?php echo $import_method === 'paste' ? 'true' : 'false'; ?>">
                        <span class="jc-si"><?php echo hw_cs_clay_icon('paste'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <b><?php esc_html_e('Paste text', 'default'); ?></b>
                        <span><?php esc_html_e('Copy & paste your story text', 'default'); ?></span>
                    </button>
                    <button type="button" class="m2o-mc<?php echo $import_method === 'url' ? ' on is-selected' : ''; ?>" data-hw-import-method="url" role="radio" aria-checked="<?php echo $import_method === 'url' ? 'true' : 'false'; ?>">
                        <span class="jc-si"><?php echo hw_cs_clay_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <b><?php esc_html_e('Import from URL', 'default'); ?></b>
                        <span><?php esc_html_e('Certified serial sites', 'default'); ?></span>
                    </button>
                    </div>
                </div>

                <div data-hw-import-panel="file"<?php echo $import_method === 'paste' ? ' hidden' : ''; ?>>
                    <div class="m2o-impg">
                    <div class="md-well m2o-drop" data-hw-import-dropzone>
                        <input type="file" accept=".docx,.epub,.odt,.rtf,.html,.htm,.txt,.md" multiple data-hw-import-file-input hidden />
                        <div class="m2o-drop-prompt" data-hw-import-drop-prompt>
                        <span class="jc-si"><?php echo hw_cs_clay_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <b><?php esc_html_e('Drag & drop manuscript or chapter files here', 'default'); ?></b>
                        <div class="m2o-tgc c">
                            <span class="md-chip">DOCX</span>
                            <span class="md-chip">EPUB</span>
                            <span class="md-chip">ODT</span>
                            <span class="md-chip">RTF</span>
                            <span class="md-chip">HTML</span>
                            <span class="md-chip">TXT</span>
                            <span class="md-chip">MD</span>
                        </div>
                        <button type="button" class="cbtn pri" data-hw-import-file-choose><?php echo hw_cs_clay_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Choose file(s)', 'default'); ?></button>
                        </div>
                        <div class="m2o-fr" data-hw-import-file-selected hidden>
                            <span data-hw-import-file-name></span>
                            <button type="button" class="cbtn" data-hw-import-file-remove aria-label="<?php esc_attr_e('Remove file', 'default'); ?>"><?php echo hw_cs_clay_icon('close'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                        </div>
                    </div>
                    <div class="md-well m2o-file" data-hw-import-analyzed hidden>
                        <div class="m2o-fr">
                            <span class="jc-si"><?php echo hw_cs_clay_icon('book'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <div>
                                <b data-hw-import-analyzed-name></b>
                                <span data-hw-import-analyzed-meta></span>
                            </div>
                            <span class="clay-pill lib-total"><?php esc_html_e('Analyzed', 'default'); ?></span>
                        </div>
                        <div class="m2o-fstats">
                            <div class="jc-stat"><b data-hw-import-analyzed-chapters></b><span><?php esc_html_e('Chapters found', 'default'); ?></span></div>
                            <div class="jc-stat"><b data-hw-import-analyzed-words></b><span><?php esc_html_e('Words', 'default'); ?></span></div>
                            <div class="jc-stat"><b data-hw-import-analyzed-review></b><span><?php esc_html_e('Need review', 'default'); ?></span></div>
                        </div>
                        <div class="m2o-ext" data-hw-import-analyzed-rows></div>
                    </div>
                    </div>
                    <div class="m2o-bar">
                        <a class="cbtn" href="<?php echo esc_url($fresh_url); ?>"><?php echo hw_cs_clay_icon('arrow-left'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="cbtn pri" data-hw-import-upload-start disabled><?php echo hw_cs_clay_icon('arrow-right'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Review import', 'default'); ?></button>
                    </div>
                </div>

                <div data-hw-import-panel="paste"<?php echo $import_method === 'paste' ? '' : ' hidden'; ?>>
                    <label class="m2-field wide" for="hwImportPasteArea">
                        <span class="e-lbl"><?php esc_html_e('Paste text', 'default'); ?></span>
                        <textarea id="hwImportPasteArea" class="e-in e-ta" rows="8" data-hw-import-paste-input></textarea>
                    </label>
                    <p class="m2o-cnt" data-hw-import-paste-count><?php esc_html_e('0 characters', 'default'); ?></p>
                    <button type="button" class="cbtn pri" data-hw-import-paste-start disabled><?php esc_html_e('Review import', 'default'); ?></button>
                </div>
                <div class="hw-write-sr" data-hw-import-panel="url" hidden></div>
                <div class="hw-import__error" data-hw-import-error hidden role="alert"></div>
                </section>
                <aside class="lib-slab">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Import from URL', 'default'); ?></h2>
                        <?php if ($platforms) : ?><div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($platforms)); ?></span></div><?php endif; ?>
                    </header>
                    <div class="md-well m2o-imp">
                        <label class="m2-field">
                            <span class="screen-reader-text"><?php esc_html_e('Story or series URL', 'default'); ?></span>
                            <input type="url" id="hwImportUrlInput" class="e-in" data-hw-import-url-input placeholder="<?php esc_attr_e('Story or series URL', 'default'); ?>">
                        </label>
                        <?php if ($platforms) : ?>
                            <div class="m2o-tgc">
                                <?php foreach ($platforms as $platform) : ?>
                                    <?php if (!is_string($platform) && !is_int($platform)) { continue; } ?>
                                    <span class="md-chip"><?php echo esc_html((string) $platform); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div data-hw-import-url-progress hidden>
                            <p data-hw-import-url-progress-label><?php esc_html_e('Fetching chapter bodies…', 'default'); ?></p>
                            <div class="hw-import__progress-bar"><div class="hw-import__progress-fill" data-hw-import-url-progress-fill></div></div>
                        </div>
                        <button type="button" class="cbtn pri" data-hw-import-url-start disabled><?php esc_html_e('Review import', 'default'); ?></button>
                    </div>
                    <header class="csh"><h2 class="cst"><?php esc_html_e('Also supported', 'default'); ?></h2></header>
                    <div class="md-well m2o-cks">
                        <?php foreach ($also as $row) : ?>
                            <div class="m2o-ck"><span><?php echo esc_html((string) $row['label']); ?></span><b><?php echo esc_html((string) $row['value']); ?></b></div>
                        <?php endforeach; ?>
                    </div>
                </aside>
                </div>
            </section>

            <!-- ═══ Step 2: Processing ═══ -->
            <section class="lib-slab" data-hw-import-step="processing" hidden>
                <header class="csh"><h2 class="cst"><?php esc_html_e('Importing your story', 'default'); ?></h2></header>
                <div class="md-well m2o-cks">
                    <div class="m2o-ck" data-hw-import-stage="upload"><span><?php esc_html_e('Uploading file', 'default'); ?></span></div>
                    <div class="m2o-ck" data-hw-import-stage="analyze"><span><?php esc_html_e('Analyzing document', 'default'); ?></span></div>
                    <div class="m2o-ck" data-hw-import-stage="extract-meta"><span><?php esc_html_e('Extracting metadata', 'default'); ?></span></div>
                    <div class="m2o-ck" data-hw-import-stage="extract-chapters"><span data-hw-import-stage-extract-label><?php esc_html_e('Extracting chapters', 'default'); ?></span></div>
                    <div class="m2o-ck" data-hw-import-stage="prepare"><span><?php esc_html_e('Preparing review', 'default'); ?></span></div>
                </div>
                <div class="hw-import__progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                    <div class="hw-import__progress-fill" data-hw-import-progress-fill></div>
                </div>
            </section>

            <!-- ═══ Step 3: Review ═══ -->
            <section class="lib-slab" data-hw-import-step="review" hidden>
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Import Complete — Review Your Story', 'default'); ?></h2>
                    <p><?php esc_html_e('Review the imported content below. Edit titles, reorder chapters, or exclude any you don\'t need. Nothing is published until you continue through the normal HearthWrite publishing workflow.', 'default'); ?></p>
                </header>

                <div class="md-well" data-hw-import-body-fetch hidden>
                    <p data-hw-import-body-fetch-label><?php esc_html_e('Downloading chapter text…', 'default'); ?></p>
                    <div class="hw-import__progress-bar"><div class="hw-import__progress-fill" data-hw-import-body-fetch-fill></div></div>
                    <button type="button" class="cbtn" data-hw-import-body-fetch-skip hidden><?php esc_html_e('Continue with titles only', 'default'); ?></button>
                </div>

                <!-- Warnings -->
                <div class="md-well" data-hw-import-warnings hidden>
                    <strong><?php esc_html_e('Heads Up', 'default'); ?></strong>
                    <ul data-hw-import-warnings-list></ul>
                </div>

                <div class="md-well" data-hw-import-review-banner hidden role="status">
                    <strong data-hw-import-review-banner-title><?php esc_html_e('Chapters need review', 'default'); ?></strong>
                    <p data-hw-import-review-banner-body></p>
                </div>

                <div class="md-well" data-hw-import-empty-banner hidden role="alert">
                    <strong><?php esc_html_e('Empty chapters blocked', 'default'); ?></strong>
                    <p data-hw-import-empty-banner-body><?php esc_html_e('One or more checked chapters have 0 words. Uncheck them or wait for bodies to finish downloading before creating a draft.', 'default'); ?></p>
                </div>

                <!-- Duplicate notice -->
                <div class="md-well" data-hw-import-duplicate hidden>
                    <strong><?php esc_html_e('Possible duplicate', 'default'); ?></strong>
                    <p data-hw-import-duplicate-msg></p>
                    <button type="button" class="cbtn" data-hw-import-duplicate-dismiss><?php esc_html_e('Continue anyway', 'default'); ?></button>
                </div>

                <!-- Summary stats -->
                <div class="m2-sg2" data-hw-import-summary hidden>
                    <div class="md-well jc-stat">
                        <b class="hw-import__stat-value" data-hw-import-stat="chapters">0</b>
                        <span><?php esc_html_e('Chapters', 'default'); ?></span>
                    </div>
                    <div class="md-well jc-stat">
                        <b class="hw-import__stat-value" data-hw-import-stat="words">0</b>
                        <span><?php esc_html_e('Words', 'default'); ?></span>
                    </div>
                    <div class="md-well jc-stat">
                        <b class="hw-import__stat-value" data-hw-import-stat="warnings">0</b>
                        <span><?php esc_html_e('Need Review', 'default'); ?></span>
                    </div>
                    <div class="md-well jc-stat">
                        <b class="hw-import__stat-value" data-hw-import-stat="source">—</b>
                        <span><?php esc_html_e('Source', 'default'); ?></span>
                    </div>
                    <div class="md-well jc-stat wide" data-hw-import-provenance hidden>
                        <b class="hw-import__stat-value" data-hw-import-stat="platform">—</b>
                        <span><?php esc_html_e('Platform', 'default'); ?></span>
                        <small data-hw-import-stat="quality"></small>
                        <a data-hw-import-stat="source-url" href="#" target="_blank" rel="noopener noreferrer" hidden></a>
                    </div>
                </div>

                <!-- Editable metadata -->
                <fieldset class="m2o-form">
                    <legend><?php esc_html_e('Story Details', 'default'); ?></legend>
                    <div class="m2-field wide">
                        <label class="e-lbl" for="hwImportTitle"><?php esc_html_e('Title', 'default'); ?></label>
                        <input type="text" id="hwImportTitle" class="e-in" data-hw-import-title maxlength="120" />
                    </div>
                    <div class="m2-field wide">
                        <label class="e-lbl" for="hwImportDescription"><?php esc_html_e('Description / Synopsis', 'default'); ?></label>
                        <textarea id="hwImportDescription" class="e-in e-ta" data-hw-import-description rows="4" maxlength="2000"></textarea>
                    </div>
                    <?php if (empty(hw_cs_onboarding_draft_context_args(hw_cs_request_onboarding_context()))) : ?>
                        <div class="m2-field wide">
                            <label class="e-lbl" for="hwImportSubtitle"><?php esc_html_e('Subtitle / Hook', 'default'); ?></label>
                            <input id="hwImportSubtitle" class="e-in" type="text" maxlength="160" required data-hw-import-subtitle />
                        </div>
                        <div class="m2-field wide">
                            <label class="e-lbl" for="hwImportRating"><?php esc_html_e('Content Rating', 'default'); ?></label>
                            <select id="hwImportRating" class="e-in" required data-hw-import-rating>
                                <option value=""><?php esc_html_e('Choose a rating', 'default'); ?></option>
                                <option value="everyone"><?php esc_html_e('Everyone', 'default'); ?></option>
                                <option value="teen"><?php esc_html_e('Teen (13+)', 'default'); ?></option>
                                <option value="mature"><?php esc_html_e('Mature (17+)', 'default'); ?></option>
                                <option value="explicit"><?php esc_html_e('Explicit / Adult', 'default'); ?></option>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="m2-field wide">
                        <label class="e-lbl" for="hwImportGenre"><?php esc_html_e('Primary genre', 'default'); ?></label>
                        <select id="hwImportGenre" class="e-in" data-hw-import-primary-genre>
                            <option value=""><?php esc_html_e('Choose a genre', 'default'); ?></option>
                            <?php foreach ($genres as $genre) : ?>
                                <option value="<?php echo esc_attr((string) (int) $genre['id']); ?>"><?php echo esc_html((string) $genre['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="m2-field wide">
                        <label class="e-lbl" for="hwImportAiDisclosure"><?php esc_html_e('AI Disclosure', 'default'); ?></label>
                        <select id="hwImportAiDisclosure" class="e-in" name="ai_disclosure" data-hw-import-ai-disclosure>
                            <option value="human_written" selected><?php esc_html_e('Human Written', 'default'); ?></option>
                            <option value="ai_assisted_editing"><?php esc_html_e('AI-Assisted Editing', 'default'); ?></option>
                            <option value="ai_generated"><?php esc_html_e('AI-Generated', 'default'); ?></option>
                        </select>
                    </div>
                </fieldset>

                <!-- Chapter list -->
                <fieldset class="m2o-form">
                    <legend><?php esc_html_e('Chapters', 'default'); ?></legend>
                    <div class="m2o-tgc" data-hw-import-chapter-list role="list">
                        <!-- populated by JS -->
                    </div>
                </fieldset>

                <!-- Ownership -->
                <div class="md-well">
                    <label class="m2o-ck">
                        <input type="checkbox" data-hw-import-ownership />
                        <?php esc_html_e('I confirm that I am the author of this work, or I have the legal rights to publish it on HearthWrite.', 'default'); ?>
                    </label>
                    <div data-hw-import-ownership-status>
                        <span class="clay-pill" data-hw-import-status-badge><?php esc_html_e('Unverified', 'default'); ?></span>
                        <small data-hw-import-status-note><?php esc_html_e('Complete attestation, then verify ownership to improve publishing trust.', 'default'); ?></small>
                    </div>
                    <span class="hw-import__error" data-hw-import-error-ownership hidden></span>
                </div>

                <!-- Verification -->
                <fieldset class="m2o-form" data-hw-import-verification>
                    <legend><?php esc_html_e('Ownership Verification (Optional but Recommended)', 'default'); ?></legend>
                    <p><?php esc_html_e('To verify ownership, choose a platform and place a temporary verification token on your profile or chapter page. Imports remain private either way.', 'default'); ?></p>
                    <div class="m2o-form">
                        <label>
                            <span><?php esc_html_e('Platform', 'default'); ?></span>
                            <select class="e-in" data-hw-import-verify-platform>
                                <?php
                                $verify_labels = function_exists('hw_import_verification_platform_labels')
                                    ? hw_import_verification_platform_labels()
                                    : [
                                        'wordpress' => __('WordPress', 'default'),
                                        'royalroad' => __('Royal Road', 'default'),
                                        'scribblehub' => __('Scribble Hub', 'default'),
                                    ];
                                foreach ($verify_labels as $vid => $vlabel) :
                                    ?>
                                    <option value="<?php echo esc_attr($vid); ?>"><?php echo esc_html($vlabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>
                            <span><?php esc_html_e('Method', 'default'); ?></span>
                            <select class="e-in" data-hw-import-verify-method>
                                <option value="profile_token"><?php esc_html_e('Profile token', 'default'); ?></option>
                                <option value="chapter_token"><?php esc_html_e('Chapter token', 'default'); ?></option>
                            </select>
                        </label>
                    </div>
                    <label>
                        <span data-hw-import-verify-url-label><?php esc_html_e('Profile URL', 'default'); ?></span>
                        <input type="url" class="e-in" data-hw-import-verify-url placeholder="https://..." />
                    </label>
                    <div class="m2o-bar">
                        <button type="button" class="cbtn" data-hw-import-verify-start><?php esc_html_e('Start Verification', 'default'); ?></button>
                        <button type="button" class="cbtn" data-hw-import-verify-check disabled><?php esc_html_e('Check Verification', 'default'); ?></button>
                    </div>
                    <div class="md-well" data-hw-import-verify-token-wrap hidden>
                        <strong><?php esc_html_e('Verification token:', 'default'); ?></strong>
                        <code data-hw-import-verify-token></code>
                        <small data-hw-import-verify-token-help></small>
                    </div>
                    <span class="hw-import__error" data-hw-import-error-verification hidden></span>
                </fieldset>

                <!-- Actions -->
                <div class="m2o-bar">
                    <a href="<?php echo esc_url(hw_author_dashboard_create_story_url()); ?>" class="cbtn"><?php esc_html_e('Cancel Import', 'default'); ?></a>
                    <button type="button" class="cbtn pri" data-hw-import-commit disabled>
                        <?php esc_html_e('Create HearthWrite Draft', 'default'); ?>
                    </button>
                </div>
                <p><?php esc_html_e('Your imported story will remain a private draft. It will not appear in search, rankings, or public feeds until you publish it through the normal HearthWrite workflow.', 'default'); ?></p>
            </section>

            <!-- ═══ Step 4: Complete ═══ -->
            <section class="lib-slab" data-hw-import-step="complete" hidden>
                <header class="csh"><h2 class="cst"><?php esc_html_e('Your draft is ready', 'default'); ?></h2></header>
                <p data-hw-import-complete-msg></p>
                <p data-hw-import-complete-verify hidden></p>
                <div class="md-well m2o-cks">
                    <div class="m2o-ck"><span><?php esc_html_e('Add a subtitle / hook and content rating before publishing.', 'default'); ?></span></div>
                    <div class="m2o-ck"><span><?php esc_html_e('Review the imported chapters and ownership status in Story Manager.', 'default'); ?></span></div>
                    <div class="m2o-ck"><span><?php esc_html_e('Nothing is published until you choose to publish.', 'default'); ?></span></div>
                </div>
                <div class="m2o-bar">
                    <a class="cbtn pri" data-hw-import-complete-link href="#"><?php esc_html_e('Open Story Manager', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Writing Studio', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url(hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import'])); ?>"><?php esc_html_e('Import Another', 'default'); ?></a>
                </div>
            </section>

        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_create_story_panel')) {
    function hw_author_dashboard_render_create_story_panel($user_id) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only wizard navigation query params.
        $flow = isset($_GET['hw_cs_flow']) ? sanitize_key(wp_unslash((string) $_GET['hw_cs_flow'])) : '';
        if ($flow === 'fresh' && !empty($_GET['hw_cs_new'])) {
            if (function_exists('hw_cs_clear_identity_wizard_state')) {
                hw_cs_clear_identity_wizard_state($user_id);
            }
            $step = isset($_GET['hw_cs_step']) ? sanitize_key(wp_unslash((string) $_GET['hw_cs_step'])) : 'setup';
            wp_safe_redirect(hw_author_dashboard_create_story_url([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => $step,
            ]));
            exit;
        }
        if ($flow === 'fresh') {
            $step = isset($_GET['hw_cs_step']) ? sanitize_key(wp_unslash((string) $_GET['hw_cs_step'])) : 'setup';
            if (hw_cs_normalize_wizard_step($step) === 'identity') {
                return hw_cs_render_create_story_onboarding($user_id);
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($flow === 'fresh' || $flow === 'import') {
            return hw_cs_render_create_story_workflow($user_id, $flow);
        }
        return hw_cs_render_create_story_onboarding($user_id);
    }
}
