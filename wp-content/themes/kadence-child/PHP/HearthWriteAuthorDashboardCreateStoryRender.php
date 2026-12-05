<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardCreateStoryStepper.php';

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

if (!function_exists('hw_cs_render_wizard_stepper')) {
    /**
     * @param string $active_slug
     * @param int    $story_id
     * @param array<int, array{key?:string,step?:string}> $gaps
     */
    function hw_cs_render_wizard_stepper($active_slug = 'identity', $story_id = 0, array $gaps = []) {
        $steps = hw_cs_wizard_steps();
        $active_slug = hw_cs_normalize_wizard_step($active_slug);
        $active_index = hw_cs_wizard_step_index($active_slug);
        $story_id = absint($story_id);
        $count = max(1, count($steps));
        // Incomplete marks are applied in JS only after a blocked finish attempt.
        unset($gaps);
        ob_start();
        ?>
        <nav class="hw-new-story-stepper" aria-label="<?php esc_attr_e('Create new story progress', 'default'); ?>" style="--hw-ns-step-count: <?php echo esc_attr((string) $count); ?>;">
            <ol class="hw-new-story-stepper__list">
                <?php foreach ($steps as $idx => $step) :
                    $slug = (string) $step['slug'];
                    $is_active = $idx === $active_index;
                    $is_complete = $idx < $active_index;
                    $state = $is_active ? 'active' : ($is_complete ? 'complete' : 'upcoming');
                    $step_url = hw_author_dashboard_create_story_url([
                        'hw_cs_flow' => 'fresh',
                        'hw_cs_step' => $slug,
                        'story_id' => $story_id,
                    ]);
                    ?>
                    <li class="hw-new-story-stepper__item is-<?php echo esc_attr($state); ?><?php echo $is_active ? ' is-active' : ''; ?><?php echo $is_complete ? ' is-complete' : ''; ?>" data-hw-cs-step-item="<?php echo esc_attr($slug); ?>">
                        <a
                            class="hw-new-story-stepper__link"
                            href="<?php echo esc_url($step_url); ?>"
                            data-hw-cs-step-link="<?php echo esc_attr($slug); ?>"
                            <?php echo $is_active ? 'aria-current="step"' : ''; ?>
                        >
                            <span class="hw-new-story-stepper__rail" aria-hidden="true"></span>
                            <span class="hw-new-story-stepper__circle">
                                <?php if ($is_complete) : ?>
                                    <span class="hw-new-story-stepper__check" aria-hidden="true">✓</span>
                                <?php else : ?>
                                    <?php echo esc_html((string) ($idx + 1)); ?>
                                <?php endif; ?>
                            </span>
                            <span class="hw-new-story-stepper__copy">
                                <span class="hw-new-story-stepper__label"><?php echo esc_html((string) $step['label']); ?></span>
                                <span class="hw-new-story-stepper__description"><?php echo esc_html((string) $step['description']); ?></span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        </nav>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_create_story_onboarding')) {
    function hw_cs_render_create_story_onboarding($user_id) {
        $user_id = absint($user_id);
        $entry_url = hw_author_dashboard_create_story_url();
        $fresh_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => 'setup', 'hw_cs_new' => '1']);
        $import_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import', 'hw_cs_step' => 'setup']);
        $drafts_url = function_exists('hw_author_dashboard_stories_drafts_url')
            ? hw_author_dashboard_stories_drafts_url()
            : hw_author_dashboard_panel_url('stories', ['hw_stories_status' => 'draft']);
        $close_url = hw_author_dashboard_panel_url('overview');

        $import_platforms = array_merge(
            function_exists('hw_import_certified_platform_labels') ? hw_import_certified_platform_labels() : [
                __('Royal Road', 'default'),
                __('Scribble Hub', 'default'),
            ],
            [
                __('Patreon (export/paste)', 'default'),
                __('WordPress', 'default'),
                __('.docx', 'default'),
                __('.txt', 'default'),
                __('.md', 'default'),
            ]
        );

        ob_start();
        ?>
        <div class="hw-create-story hw-create-story--onboarding" data-hw-cs-onboarding>
            <header class="hw-cs-onboard-header">
                <div class="hw-cs-onboard-header__copy">
                    <h1><?php esc_html_e('Create a Story', 'default'); ?></h1>
                    <p>
                        <?php esc_html_e('Begin your journey. Share your world with readers.', 'default'); ?>
                        <?php if (function_exists('hw_guidebook_learn_more_link')) : ?>
                            <?php echo hw_guidebook_learn_more_link('creating-a-story', __('Guidebook: creating a story', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="hw-cs-onboard-header__actions">
                    <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($drafts_url); ?>">
                        <?php esc_html_e('Save Drafts', 'default'); ?>
                    </a>
                    <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($close_url); ?>">
                        <?php esc_html_e('Skip for now', 'default'); ?>
                    </a>
                </div>
            </header>

            <?php echo hw_cs_render_onboarding_stepper('story-draft'); // phpcs:ignore ?>

            <section class="hw-cs-onboard-stage" aria-labelledby="hw-cs-onboard-heading">
                <header class="hw-cs-onboard-stage__intro">
                    <h2 id="hw-cs-onboard-heading"><?php esc_html_e('How would you like to begin?', 'default'); ?></h2>
                    <p><?php esc_html_e('Choose the option that best fits your story. You can always adjust later.', 'default'); ?></p>
                </header>

                <div class="hw-cs-onboard-cards">
                    <article class="hw-cs-onboard-card hw-cs-onboard-card--fresh" data-hw-cs-onboard-card="fresh">
                        <div class="hw-cs-onboard-card__art hw-cs-onboard-card__art--fresh" aria-hidden="true"></div>
                        <div class="hw-cs-onboard-card__body">
                            <h3><?php esc_html_e('Start Fresh', 'default'); ?></h3>
                            <p><?php esc_html_e('Create a brand new story from scratch and build your world chapter by chapter.', 'default'); ?></p>
                            <ul>
                                <li><?php esc_html_e('Write directly in the Hearthwrite editor', 'default'); ?></li>
                                <li><?php esc_html_e('Complete creative freedom', 'default'); ?></li>
                                <li><?php esc_html_e('Full control over structure and format', 'default'); ?></li>
                                <li><?php esc_html_e('Perfect for original works', 'default'); ?></li>
                            </ul>
                            <a class="hw-cs-btn hw-cs-btn--primary" href="<?php echo esc_url($fresh_url); ?>">
                                <?php esc_html_e('Start Writing', 'default'); ?>
                            </a>
                        </div>
                    </article>

                    <article class="hw-cs-onboard-card hw-cs-onboard-card--import is-featured" data-hw-cs-onboard-card="import">
                        <div class="hw-cs-onboard-card__badge"><?php esc_html_e('Recommended', 'default'); ?></div>
                        <div class="hw-cs-onboard-card__art hw-cs-onboard-card__art--import" aria-hidden="true"></div>
                        <div class="hw-cs-onboard-card__body">
                            <h3><?php esc_html_e('Import Existing Story', 'default'); ?></h3>
                            <p><?php esc_html_e('Certified URL import from major serial platforms — ownership verification protects fair discovery for everyone (usually a few minutes, not a rejection).', 'default'); ?></p>
                            <ul>
                                <li><?php esc_html_e('Import from supported platforms', 'default'); ?></li>
                                <li><?php esc_html_e('Verify ownership before public discovery unlocks', 'default'); ?></li>
                                <li><?php esc_html_e('Detect chapters and metadata automatically', 'default'); ?></li>
                                <li><?php esc_html_e('Preview and edit before publishing', 'default'); ?></li>
                                <li><?php esc_html_e('Preserve formatting and structure', 'default'); ?></li>
                            </ul>
                            <div class="hw-cs-onboard-platforms" aria-label="<?php esc_attr_e('Supported import sources', 'default'); ?>">
                                <?php foreach ($import_platforms as $platform) : ?>
                                    <span><?php echo esc_html($platform); ?></span>
                                <?php endforeach; ?>
                            </div>
                            <a class="hw-cs-btn hw-cs-btn--primary" href="<?php echo esc_url($import_url); ?>">
                                <?php esc_html_e('Import Story', 'default'); ?>
                            </a>
                        </div>
                    </article>

                    <article class="hw-cs-onboard-card hw-cs-onboard-card--drafts" data-hw-cs-onboard-card="drafts">
                        <div class="hw-cs-onboard-card__art hw-cs-onboard-card__art--drafts" aria-hidden="true"></div>
                        <div class="hw-cs-onboard-card__body">
                            <h3><?php esc_html_e('Continue Draft', 'default'); ?></h3>
                            <p><?php esc_html_e('Return to a previously saved draft and continue where you left off.', 'default'); ?></p>
                            <ul>
                                <li><?php esc_html_e('Pick up where you left off', 'default'); ?></li>
                                <li><?php esc_html_e('Autosaved progress', 'default'); ?></li>
                                <li><?php esc_html_e('Edit before publishing', 'default'); ?></li>
                                <li><?php esc_html_e('Continue unpublished imports', 'default'); ?></li>
                            </ul>
                            <a class="hw-cs-btn hw-cs-btn--secondary" href="<?php echo esc_url($drafts_url); ?>">
                                <?php esc_html_e('View Drafts', 'default'); ?>
                            </a>
                        </div>
                    </article>
                </div>
            </section>
        </div>
        <?php
        return ob_get_clean();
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
        $entry_url = hw_author_dashboard_create_story_url();
        $close_url = hw_author_dashboard_panel_url('overview');
        $drafts_url = function_exists('hw_author_dashboard_stories_drafts_url')
            ? hw_author_dashboard_stories_drafts_url()
            : hw_author_dashboard_panel_url('stories', ['hw_stories_status' => 'draft']);

        ob_start();
        ?>
        <div class="hw-create-story hw-create-story--workflow" data-hw-create-story data-hw-cs-flow="<?php echo esc_attr($flow); ?>" data-hw-cs-tags-grouped="<?php echo esc_attr((string) wp_json_encode($tags_grouped)); ?>">
            <?php if ($flow === 'fresh') : ?>
                <?php echo hw_cs_render_fresh_workflow($user_id, $genres, $statuses, $tags_grouped); // phpcs:ignore ?>
            <?php else : ?>
                <header class="hw-cs-onboard-header">
                    <div class="hw-cs-onboard-header__copy">
                        <h1><?php esc_html_e('Create a Story', 'default'); ?></h1>
                        <p><?php esc_html_e('Import your existing work into Hearthwrite.', 'default'); ?></p>
                    </div>
                    <div class="hw-cs-onboard-header__actions">
                        <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($drafts_url); ?>"><?php esc_html_e('Save Drafts', 'default'); ?></a>
                        <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($close_url); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
                    </div>
                </header>
                <?php echo hw_cs_render_onboarding_stepper('story-draft'); // phpcs:ignore ?>
                <div class="hw-cs-workflow-toolbar">
                    <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($entry_url); ?>"><?php esc_html_e('← Change method', 'default'); ?></a>
                </div>
                <?php echo hw_cs_render_import_workflow($user_id, $tags_grouped); // phpcs:ignore ?>
            <?php endif; ?>

            <dialog class="hw-cs-modal" data-hw-cs-tag-modal>
                <form method="dialog" class="hw-cs-modal__inner">
                    <button type="button" class="hw-cs-modal__close" data-hw-cs-tag-modal-close>×</button>
                    <h3 data-hw-cs-tag-modal-title><?php esc_html_e('Select Tags', 'default'); ?></h3>
                    <input type="search" class="hw-new-story-input" placeholder="<?php esc_attr_e('Search tags...', 'default'); ?>" data-hw-cs-tag-modal-search />
                    <div class="hw-cs-modal-tag-grid" data-hw-cs-tag-modal-grid></div>
                    <div class="hw-cs-modal-selected" data-hw-cs-tag-modal-selected></div>
                    <div class="hw-cs-modal__actions">
                        <button type="button" class="hw-cs-btn hw-cs-btn--ghost" data-hw-cs-tag-modal-close><?php esc_html_e('Cancel', 'default'); ?></button>
                        <button type="button" class="hw-cs-btn hw-cs-btn--primary" data-hw-cs-tag-modal-confirm><?php esc_html_e('Confirm Tags', 'default'); ?></button>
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
        $step = hw_cs_normalize_wizard_step(isset($_GET['hw_cs_step']) ? wp_unslash((string) $_GET['hw_cs_step']) : 'identity');
        $context = function_exists('hw_cs_resolve_fresh_workflow_context')
            ? hw_cs_resolve_fresh_workflow_context($user_id)
            : ['story_id' => 0, 'draft' => []];
        $draft = (array) ($context['draft'] ?? []);
        $story_id = absint($context['story_id'] ?? 0);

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
        $prev_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => $prev_slug, 'story_id' => $story_id]);
        $next_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => $next_slug, 'story_id' => $story_id]);
        $manage_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('manage', ['story_id' => $story_id])
            : $stories_url;
        $chapters_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : $stories_url;

        ob_start();
        ?>
        <div
            class="hw-create-story-page hw-new-story-wizard"
            data-hw-new-story-wizard
            data-hw-cs-wizard-step="<?php echo esc_attr($step); ?>"
            data-hw-new-story-id="<?php echo esc_attr((string) $story_id); ?>"
            data-hw-cs-wizard-complete="<?php echo $wizard_complete ? '1' : '0'; ?>"
            data-hw-cs-wizard-gaps="<?php echo esc_attr((string) wp_json_encode($gaps)); ?>"
            data-hw-new-story-warnings="<?php echo esc_attr((string) wp_json_encode((array) ($draft['content_warnings'] ?? []))); ?>"
        >
            <header class="hw-new-story-wizard__header">
                <div class="hw-new-story-wizard__header-copy">
                    <h2 class="hw-new-story-wizard__title"><?php echo $story_id > 0 ? esc_html__('Edit Story', 'default') : esc_html__('Create New Story', 'default'); ?></h2>
                    <span class="hw-new-story-wizard__autosave" data-hw-new-story-autosave><?php echo $step === 'identity' ? esc_html__('Auto-saved', 'default') : esc_html__('Progress saved', 'default'); ?></span>
                </div>
                <div class="hw-new-story-wizard__header-actions">
                    <?php if ($step === 'identity') : ?>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" data-hw-new-story-save-draft><?php esc_html_e('Save Progress', 'default'); ?></button>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-new-story-next><?php esc_html_e('Next Step', 'default'); ?></button>
                    <?php elseif ($step === 'genre-discovery') : ?>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-new-story-genre-next><?php esc_html_e('Continue', 'default'); ?></button>
                    <?php elseif ($step === 'branding') : ?>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-cs-branding-next><?php esc_html_e('Continue', 'default'); ?></button>
                    <?php elseif ($step === 'review-launch') : ?>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <?php if ($wizard_complete && $story_id > 0) : ?>
                            <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" href="<?php echo esc_url($manage_url); ?>" data-hw-cs-finish><?php esc_html_e('Open Story Hub', 'default'); ?></a>
                        <?php else : ?>
                            <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-cs-finish-blocked aria-controls="hw-cs-finish-gaps"><?php esc_html_e('Open Story Hub', 'default'); ?></button>
                        <?php endif; ?>
                    <?php else : ?>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($prev_url); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" href="<?php echo esc_url($next_url); ?>" data-hw-cs-step-continue><?php esc_html_e('Continue', 'default'); ?></a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url($close_url); ?>" class="hw-new-story-wizard__close"><?php esc_html_e('Skip for now', 'default'); ?></a>
                </div>
            </header>

            <?php echo hw_cs_render_onboarding_stepper($step === 'review-launch' ? 'draft-ready' : 'story-draft'); // phpcs:ignore ?>
            <?php echo hw_cs_render_wizard_stepper($step, $story_id, $gaps); // phpcs:ignore ?>

            <?php
            if ($step === 'identity') {
                echo hw_cs_render_identity_step_body($draft, $gaps); // phpcs:ignore
            } elseif ($step === 'genre-discovery') {
                echo hw_cs_render_genre_discovery_step($story_id, $genres, $tags_grouped, $gaps); // phpcs:ignore
            } else {
                echo hw_cs_render_wizard_later_step($step, $story_id, $stories_url, $chapters_url, $manage_url, $next_url, $gaps); // phpcs:ignore
            }
            ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_identity_step_body')) {
    /**
     * @param array<string,mixed> $draft
     * @param array<int, array{key?:string}> $gaps
     */
    function hw_cs_render_identity_step_body(array $draft, array $gaps = []) {
        unset($gaps);
        ob_start();
        ?>
            <div class="hw-new-story-wizard__layout">
                <section class="hw-new-story-form-card" aria-labelledby="hw-new-story-identity-title">
                    <header class="hw-new-story-form-card__head">
                        <h3 id="hw-new-story-identity-title"><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Story Identity', 'default'); ?></h3>
                        <p><?php esc_html_e('Define the core identity of your story. You can preview later steps anytime — finishing is gated on Review & Launch.', 'default'); ?></p>
                    </header>

                    <div class="hw-new-story-form-grid">
                        <div class="hw-new-story-field hw-new-story-field--title">
                            <label for="hw-new-story-title"><?php esc_html_e('Story Title', 'default'); ?> <span class="hw-new-story-required">*</span></label>
                            <input id="hw-new-story-title" class="hw-new-story-input" type="text" maxlength="120" placeholder="<?php esc_attr_e('Enter your story title', 'default'); ?>" value="<?php echo esc_attr((string) ($draft['title'] ?? '')); ?>" data-hw-new-story-title />
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="title" hidden></span><small data-hw-new-story-counter="title">0 / 120</small></div>
                        </div>

                        <div class="hw-new-story-field hw-new-story-field--subtitle">
                            <label for="hw-new-story-subtitle"><?php esc_html_e('Subtitle / Hook', 'default'); ?> <span class="hw-new-story-required"><?php esc_html_e('Needed before publishing', 'default'); ?></span></label>
                            <input id="hw-new-story-subtitle" class="hw-new-story-input" type="text" maxlength="160" placeholder="<?php esc_attr_e('A short line that captures the promise of your story', 'default'); ?>" value="<?php echo esc_attr((string) ($draft['subtitle'] ?? '')); ?>" data-hw-new-story-subtitle />
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="subtitle" hidden></span><small data-hw-new-story-counter="subtitle">0 / 160</small></div>
                        </div>

                        <div class="hw-new-story-field hw-new-story-field--language">
                            <label for="hw-new-story-language"><?php esc_html_e('Language', 'default'); ?></label>
                            <div class="hw-new-story-select-wrap">
                                <select id="hw-new-story-language" class="hw-new-story-select" data-hw-new-story-language>
                                    <option value="english"<?php selected((string) ($draft['language'] ?? 'english'), 'english'); ?>><?php esc_html_e('English', 'default'); ?></option>
                                    <option value="spanish"<?php selected((string) ($draft['language'] ?? ''), 'spanish'); ?>><?php esc_html_e('Spanish', 'default'); ?></option>
                                    <option value="french"<?php selected((string) ($draft['language'] ?? ''), 'french'); ?>><?php esc_html_e('French', 'default'); ?></option>
                                    <option value="german"<?php selected((string) ($draft['language'] ?? ''), 'german'); ?>><?php esc_html_e('German', 'default'); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="hw-new-story-field hw-new-story-field--synopsis">
                            <label for="hw-new-story-synopsis"><?php esc_html_e('Description', 'default'); ?> <span class="hw-new-story-required">*</span></label>
                            <textarea id="hw-new-story-synopsis" class="hw-new-story-textarea" rows="8" maxlength="2000" placeholder="<?php esc_attr_e('Describe your story for readers.', 'default'); ?>" data-hw-new-story-synopsis><?php echo esc_textarea((string) ($draft['synopsis'] ?? '')); ?></textarea>
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="synopsis" hidden></span><small data-hw-new-story-counter="synopsis">0 / 2000</small></div>
                        </div>

                        <section class="hw-new-story-field hw-new-story-field--status">
                            <h4 class="hw-new-story-field__legend"><?php esc_html_e('Story Status', 'default'); ?></h4>
                            <div class="hw-new-story-status-grid">
                                <button type="button" class="hw-new-story-status-card<?php echo (($draft['story_status'] ?? 'draft') === 'draft') ? ' is-active' : ''; ?>" data-hw-new-story-status="draft">
                                    <strong><?php esc_html_e('Draft', 'default'); ?></strong>
                                    <span><?php esc_html_e('Work in progress', 'default'); ?></span>
                                </button>
                                <button type="button" class="hw-new-story-status-card<?php echo (($draft['story_status'] ?? '') === 'ongoing') ? ' is-active' : ''; ?>" data-hw-new-story-status="ongoing">
                                    <strong><?php esc_html_e('Ongoing', 'default'); ?></strong>
                                    <span><?php esc_html_e('Publishing chapters', 'default'); ?></span>
                                </button>
                                <button type="button" class="hw-new-story-status-card<?php echo (($draft['story_status'] ?? '') === 'completed') ? ' is-active' : ''; ?>" data-hw-new-story-status="completed">
                                    <strong><?php esc_html_e('Completed', 'default'); ?></strong>
                                    <span><?php esc_html_e('Story is finished', 'default'); ?></span>
                                </button>
                            </div>
                            <input type="hidden" value="<?php echo esc_attr((string) ($draft['story_status'] ?? 'draft')); ?>" data-hw-new-story-status-input />
                        </section>

                        <div class="hw-new-story-field hw-new-story-field--rating">
                            <label for="hw-new-story-rating"><?php esc_html_e('Content Rating', 'default'); ?> <span class="hw-new-story-required"><?php esc_html_e('Needed before publishing', 'default'); ?></span></label>
                            <div class="hw-new-story-select-wrap">
                                <select id="hw-new-story-rating" class="hw-new-story-select" data-hw-new-story-rating>
                                    <option value=""><?php esc_html_e('Select rating', 'default'); ?></option>
                                    <option value="everyone"<?php selected((string) ($draft['content_rating'] ?? ''), 'everyone'); ?>><?php esc_html_e('Everyone', 'default'); ?></option>
                                    <option value="teen"<?php selected((string) ($draft['content_rating'] ?? ''), 'teen'); ?>><?php esc_html_e('Teen (13+)', 'default'); ?></option>
                                    <option value="mature"<?php selected((string) ($draft['content_rating'] ?? ''), 'mature'); ?>><?php esc_html_e('Mature (17+)', 'default'); ?></option>
                                    <option value="explicit"<?php selected((string) ($draft['content_rating'] ?? ''), 'explicit'); ?>><?php esc_html_e('Explicit / Adult', 'default'); ?></option>
                                </select>
                            </div>
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="content_rating" hidden></span></div>
                        </div>

                        <section class="hw-new-story-field hw-new-story-field--warnings">
                            <h4 class="hw-new-story-field__legend"><?php esc_html_e('Content Warnings', 'default'); ?></h4>
                            <div class="hw-new-story-warning-presets">
                                <?php
                                $warning_presets = ['Violence', 'Blood', 'Strong Language', 'Gore', 'Abuse', 'Trauma', 'Sexual Content', 'Substance Use'];
                                $selected = (array) ($draft['content_warnings'] ?? []);
                                foreach ($warning_presets as $preset) :
                                    $is_selected = in_array($preset, $selected, true);
                                    ?>
                                    <button type="button" class="hw-new-story-warning-chip<?php echo $is_selected ? ' is-active' : ''; ?>" data-hw-new-story-warning-preset="<?php echo esc_attr($preset); ?>"><?php echo esc_html($preset); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div class="hw-new-story-warning-add">
                                <input type="text" class="hw-new-story-input" placeholder="<?php esc_attr_e('Add custom warning', 'default'); ?>" data-hw-new-story-warning-input />
                                <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" data-hw-new-story-warning-add><?php esc_html_e('+ Add', 'default'); ?></button>
                            </div>
                            <div class="hw-new-story-warning-list" data-hw-new-story-warning-list></div>
                        </section>
                    </div>

                    <section class="hw-new-story-field hw-new-story-advanced">
                        <button type="button" class="hw-new-story-advanced__toggle" aria-expanded="false" aria-controls="hw-new-story-advanced-panel" data-hw-new-story-advanced-toggle>
                            <span class="hw-new-story-advanced__icon" aria-hidden="true">◇</span>
                            <span class="hw-new-story-advanced__copy">
                                <strong><?php esc_html_e('Advanced Options', 'default'); ?></strong>
                                <small><?php esc_html_e('Optional metadata and alternate naming details', 'default'); ?></small>
                            </span>
                            <span class="hw-new-story-advanced__chevron" aria-hidden="true">⌄</span>
                        </button>
                        <div id="hw-new-story-advanced-panel" class="hw-new-story-advanced__panel" hidden>
                            <div class="hw-new-story-field-grid">
                                <div class="hw-new-story-field">
                                    <label for="hw-new-story-original-language"><?php esc_html_e('Original Language', 'default'); ?></label>
                                    <input id="hw-new-story-original-language" class="hw-new-story-input" type="text" value="<?php echo esc_attr((string) ($draft['original_language'] ?? '')); ?>" data-hw-new-story-original-language />
                                </div>
                                <div class="hw-new-story-field">
                                    <label for="hw-new-story-alt-title"><?php esc_html_e('Alternate Title', 'default'); ?></label>
                                    <input id="hw-new-story-alt-title" class="hw-new-story-input" type="text" value="<?php echo esc_attr((string) ($draft['alternate_title'] ?? '')); ?>" data-hw-new-story-alternate-title />
                                </div>
                            </div>
                        </div>
                    </section>

                    <div class="hw-new-story-form-card__actions">
                        <p class="hw-new-story-form-card__privacy"><?php esc_html_e('Your story remains private until you publish. You can change any of these details later.', 'default'); ?></p>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-new-story-next><?php esc_html_e('Next Step', 'default'); ?></button>
                    </div>
                </section>

                <aside class="hw-new-story-help-panel">
                    <h3><?php esc_html_e('What’s in this step?', 'default'); ?></h3>
                    <p><?php esc_html_e('Identity details help readers understand your story before they commit to reading.', 'default'); ?></p>
                    <ul>
                        <li><?php esc_html_e('A compelling title and hook', 'default'); ?></li>
                        <li><?php esc_html_e('A description up to 2,000 characters', 'default'); ?></li>
                        <li><?php esc_html_e('A primary genre', 'default'); ?></li>
                        <li><?php esc_html_e('Subtitle / hook and content rating before publishing', 'default'); ?></li>
                        <li><?php esc_html_e('Appropriate content rating', 'default'); ?></li>
                        <li><?php esc_html_e('Important content warnings', 'default'); ?></li>
                    </ul>
                    <div class="hw-new-story-help-panel__tips">
                        <h4><?php esc_html_e('Writing Tips', 'default'); ?></h4>
                        <p><?php esc_html_e('A strong identity helps your story get discovered and sets the right expectations for your readers.', 'default'); ?></p>
                    </div>
                    <p class="hw-new-story-help-panel__note"><?php esc_html_e('Next: Genre & Discovery — how readers find your story.', 'default'); ?></p>
                </aside>
            </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_genre_discovery_step')) {
    /**
     * @param int   $story_id
     * @param array $genres
     * @param array $tags_grouped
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
        <div class="hw-new-story-wizard__layout" data-hw-new-story-genre>
            <section class="hw-new-story-form-card" aria-labelledby="hw-new-story-genre-title">
                <header class="hw-new-story-form-card__head">
                    <h3 id="hw-new-story-genre-title"><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Genre & Discovery', 'default'); ?></h3>
                    <p><?php esc_html_e('Help readers find your story with a clear primary genre and useful tags.', 'default'); ?></p>
                </header>

                <div class="hw-new-story-field">
                    <h4 class="hw-new-story-field__legend"><?php esc_html_e('Primary Genre', 'default'); ?> <span class="hw-new-story-required">*</span></h4>
                    <p class="hw-new-story-field__hint"><?php esc_html_e('Choose one genre that best represents the story.', 'default'); ?></p>
                    <div class="hw-new-story-genre-grid" data-hw-new-story-primary-genres>
                        <?php if (empty($genres)) : ?>
                            <p class="hw-new-story-empty"><?php esc_html_e('No genres are available yet. You can continue and set genres later from Stories.', 'default'); ?></p>
                        <?php else : ?>
                            <?php foreach ($genres as $genre) : ?>
                                <button type="button" class="hw-new-story-chip<?php echo ((int) $genre['id'] === $primary) ? ' is-active' : ''; ?>" data-hw-new-story-primary-genre="<?php echo esc_attr((string) (int) $genre['id']); ?>">
                                    <?php echo esc_html((string) $genre['name']); ?>
                                </button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="hw-new-story-field__meta"><span data-hw-new-story-error="primary_genre" hidden></span></div>
                    <input type="hidden" value="<?php echo esc_attr((string) $primary); ?>" data-hw-new-story-primary-genre-input />
                </div>

                <div class="hw-new-story-field">
                    <h4 class="hw-new-story-field__legend"><?php esc_html_e('Secondary Genres', 'default'); ?></h4>
                    <p class="hw-new-story-field__hint"><?php esc_html_e('Optional — up to 3 additional genres.', 'default'); ?></p>
                    <div class="hw-new-story-genre-grid" data-hw-new-story-secondary-genres>
                        <?php foreach ($genres as $genre) : ?>
                            <button type="button" class="hw-new-story-chip hw-new-story-chip--soft<?php echo in_array((int) $genre['id'], $secondary, true) ? ' is-active' : ''; ?>" data-hw-new-story-secondary-genre="<?php echo esc_attr((string) (int) $genre['id']); ?>">
                                <?php echo esc_html((string) $genre['name']); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="hw-new-story-field__meta"><span data-hw-new-story-error="secondary_genres" hidden></span></div>
                </div>

                <?php foreach ($tags_grouped as $cat_slug => $group) :
                    $terms = (array) ($group['terms'] ?? []);
                    if (!$terms) {
                        continue;
                    }
                    ?>
                    <div class="hw-new-story-field" data-hw-new-story-tag-group="<?php echo esc_attr((string) $cat_slug); ?>">
                        <h4 class="hw-new-story-field__legend">
                            <?php echo esc_html((string) ($group['name'] ?? $cat_slug)); ?>
                            <?php if (!empty($group['required'])) : ?><span class="hw-new-story-optional"><?php esc_html_e('(recommended)', 'default'); ?></span><?php endif; ?>
                        </h4>
                        <div class="hw-new-story-tag-grid">
                            <?php foreach ($terms as $term) : ?>
                                <button type="button" class="hw-new-story-chip hw-new-story-chip--tag<?php echo in_array((int) $term['id'], $selected_tags, true) ? ' is-active' : ''; ?>" data-hw-new-story-tag="<?php echo esc_attr((string) (int) $term['id']); ?>">
                                    <?php echo esc_html((string) $term['name']); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="hw-new-story-form-card__actions">
                    <p class="hw-new-story-form-card__privacy"><?php esc_html_e('You can refine genres and tags anytime from the Stories panel.', 'default'); ?></p>
                    <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-new-story-genre-next><?php esc_html_e('Save & Continue', 'default'); ?></button>
                </div>
            </section>

            <aside class="hw-new-story-help-panel">
                <h3><?php esc_html_e('What’s in this step?', 'default'); ?></h3>
                <p><?php esc_html_e('Discovery metadata decides where your story appears in Explore and Collections.', 'default'); ?></p>
                <ul>
                    <li><?php esc_html_e('One clear primary genre', 'default'); ?></li>
                    <li><?php esc_html_e('Optional secondary genres', 'default'); ?></li>
                    <li><?php esc_html_e('Tags that match tone and tropes', 'default'); ?></li>
                </ul>
                <div class="hw-new-story-help-panel__tips">
                    <h4><?php esc_html_e('Tip', 'default'); ?></h4>
                    <p><?php esc_html_e('Pick the genre readers would search first — not every genre that appears in a single chapter.', 'default'); ?></p>
                </div>
            </aside>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_wizard_later_step')) {
    /**
     * Branding + remaining wizard steps (completable).
     *
     * @param string $step
     * @param int    $story_id
     * @param string $stories_url
     * @param string $chapters_url
     * @param string $manage_url
     * @param string $next_url
     * @param array<int, array{key?:string,label?:string,step?:string,message?:string}> $gaps
     */
    function hw_cs_render_wizard_later_step($step, $story_id, $stories_url, $chapters_url = '', $manage_url = '', $next_url = '', array $gaps = []) {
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

        $cover_url = '';
        if ($story_id > 0) {
            $thumb = get_the_post_thumbnail_url($story_id, 'medium');
            $cover_url = $thumb ? (string) $thumb : '';
        }
        $support = $story_id > 0 && function_exists('hw_story_support_url') ? hw_story_support_url($story_id) : '';
        $comments_on = $story_id > 0 ? ((string) get_post_meta($story_id, 'hw_story_comments_enabled', true) !== '0') : true;
        $ratings_on = $story_id > 0 ? ((string) get_post_meta($story_id, 'hw_story_ratings_enabled', true) !== '0') : true;
        $title = $story_id > 0 ? get_the_title($story_id) : '';
        $has_cover = $cover_url !== '';
        $wizard_complete = empty($gaps);

        ob_start();
        if ($step === 'branding') :
            ?>
            <div class="hw-new-story-wizard__layout" data-hw-cs-branding>
                <section class="hw-new-story-form-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Cover & Branding', 'default'); ?></h3>
                        <p><?php esc_html_e('Upload a cover image. JPG, PNG, or WebP — up to 5MB.', 'default'); ?></p>
                    </header>
                    <div class="hw-cs-cover-drop hw-new-story-form-card__body" data-hw-cs-cover-drop>
                        <input type="file" accept="image/jpeg,image/png,image/webp" data-hw-cs-cover-file hidden />
                        <div class="hw-cs-cover-preview__face">
                            <img data-hw-cs-cover-img src="<?php echo esc_url($cover_url); ?>" alt="" <?php echo $has_cover ? '' : 'hidden'; ?> />
                            <span class="hw-cs-cover-preview__placeholder" data-hw-cs-cover-placeholder <?php echo $has_cover ? 'hidden' : ''; ?>>
                                <?php esc_html_e('No cover yet', 'default'); ?>
                            </span>
                        </div>
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" data-hw-cs-cover-choose>
                            <?php echo $has_cover ? esc_html__('Replace cover', 'default') : esc_html__('Choose cover', 'default'); ?>
                        </button>
                        <p class="hw-new-story-help-panel__note" data-hw-cs-branding-status><?php esc_html_e('Cover is optional but strongly recommended for discovery.', 'default'); ?></p>
                    </div>
                </section>
            </div>
            <?php
        elseif ($step === 'chapters') :
            ?>
            <div class="hw-new-story-wizard__layout hw-new-story-wizard__layout--single">
                <section class="hw-new-story-form-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Chapters', 'default'); ?></h3>
                        <p><?php esc_html_e('Write and reorder chapters in the Chapter Manager. You can return here anytime.', 'default'); ?></p>
                    </header>
                    <div class="hw-new-story-form-card__actions hw-new-story-form-card__actions--ready">
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" href="<?php echo esc_url($chapters_url); ?>"><?php esc_html_e('Open Chapter Manager', 'default'); ?></a>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Continue without chapters', 'default'); ?></a>
                    </div>
                </section>
            </div>
            <?php
        elseif ($step === 'reader-experience') :
            ?>
            <div class="hw-new-story-wizard__layout hw-new-story-wizard__layout--single" data-hw-cs-reader-exp>
                <section class="hw-new-story-form-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Reader Experience', 'default'); ?></h3>
                        <p><?php esc_html_e('Choose how readers can interact with your story.', 'default'); ?></p>
                    </header>
                    <label class="hw-new-story-check">
                        <input type="checkbox" data-hw-cs-opt-comments <?php checked($comments_on); ?> />
                        <?php esc_html_e('Allow chapter discussion', 'default'); ?>
                    </label>
                    <label class="hw-new-story-check">
                        <input type="checkbox" data-hw-cs-opt-ratings <?php checked($ratings_on); ?> />
                        <?php esc_html_e('Allow ratings & reviews', 'default'); ?>
                    </label>
                    <div class="hw-new-story-form-card__actions">
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-cs-reader-save><?php esc_html_e('Save & Continue', 'default'); ?></button>
                    </div>
                </section>
            </div>
            <?php
        elseif ($step === 'monetization') :
            ?>
            <div class="hw-new-story-wizard__layout hw-new-story-wizard__layout--single" data-hw-cs-monetization>
                <section class="hw-new-story-form-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Monetization', 'default'); ?></h3>
                        <p><?php esc_html_e('Optional external support link (Ko-fi, Patreon, etc.). HearthWrite does not process payments.', 'default'); ?></p>
                    </header>
                    <label class="hw-new-story-field">
                        <span><?php esc_html_e('Support URL', 'default'); ?></span>
                        <input type="url" class="hw-new-story-input" data-hw-cs-support-url value="<?php echo esc_attr($support); ?>" placeholder="https://" />
                    </label>
                    <div class="hw-new-story-form-card__actions">
                        <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-cs-monetization-save><?php esc_html_e('Save & Continue', 'default'); ?></button>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Skip', 'default'); ?></a>
                    </div>
                </section>
            </div>
            <?php
        elseif ($step === 'publishing') :
            ?>
            <div class="hw-new-story-wizard__layout hw-new-story-wizard__layout--single">
                <section class="hw-new-story-form-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Publishing', 'default'); ?></h3>
                        <p><?php esc_html_e('Your story stays a private draft until you publish a chapter or change visibility in the Story Hub.', 'default'); ?></p>
                    </header>
                    <ul class="hw-new-story-ready-list">
                        <li><?php esc_html_e('Draft stories are invisible to readers.', 'default'); ?></li>
                        <li><?php esc_html_e('Publish individual chapters when they are ready.', 'default'); ?></li>
                        <li><?php esc_html_e('You can keep editing details after launch.', 'default'); ?></li>
                    </ul>
                    <div class="hw-new-story-form-card__actions hw-new-story-form-card__actions--ready">
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" href="<?php echo esc_url($next_url); ?>"><?php esc_html_e('Continue to Review', 'default'); ?></a>
                    </div>
                </section>
            </div>
            <?php
        else : // review-launch
            $gap_x_svg = '<svg class="hw-new-story-gaps-list__x" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3.05 2.15 8 7.1l4.95-4.95 1.05 1.05L9.05 8.15l4.95 4.95-1.05 1.05L8 9.2l-4.95 4.95-1.05-1.05 4.95-4.95-4.95-4.95z"/></svg>';
            ?>
            <div class="hw-new-story-wizard__layout hw-new-story-wizard__layout--single">
                <section class="hw-new-story-form-card hw-new-story-ready-card">
                    <header class="hw-new-story-form-card__head">
                        <h3><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Your draft is ready', 'default'); ?></h3>
                        <p><?php echo esc_html($title !== '' ? $title : __('Your story draft', 'default')); ?></p>
                    </header>
                    <?php if ($wizard_complete) : ?>
                        <div class="hw-new-story-gaps-banner is-ready" role="status">
                            <strong><?php esc_html_e('All required setup is complete.', 'default'); ?></strong>
                            <p><?php esc_html_e('You can open the Story Hub to write chapters and publish when ready.', 'default'); ?></p>
                        </div>
                    <?php else : ?>
                        <div class="hw-new-story-gaps-banner is-blocking" id="hw-cs-finish-gaps" data-hw-cs-gaps-banner hidden>
                            <strong><?php esc_html_e('Finish these required items before opening the Story Hub', 'default'); ?></strong>
                            <ul class="hw-new-story-gaps-list">
                                <?php foreach ($gaps as $gap) :
                                    $fix_url = hw_author_dashboard_create_story_url([
                                        'hw_cs_flow' => 'fresh',
                                        'hw_cs_step' => (string) ($gap['step'] ?? 'identity'),
                                        'story_id' => $story_id,
                                    ]);
                                    $label = (string) ($gap['label'] ?? $gap['message'] ?? '');
                                    ?>
                                    <li class="hw-new-story-gaps-list__item" data-hw-cs-gap-step="<?php echo esc_attr((string) ($gap['step'] ?? '')); ?>">
                                        <span class="hw-new-story-gaps-list__icon"><?php echo $gap_x_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                        <a class="hw-new-story-gaps-list__link" href="<?php echo esc_url($fix_url); ?>"><?php echo esc_html($label); ?></a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <ul class="hw-new-story-ready-list">
                        <li class="is-ready"><?php esc_html_e('Title and description', 'default'); ?></li>
                        <li class="is-ready"><?php esc_html_e('Primary genre and tags', 'default'); ?></li>
                        <li class="is-optional"><?php esc_html_e('Subtitle / hook and content rating — needed before publishing', 'default'); ?></li>
                        <li class="<?php echo $has_cover ? 'is-ready' : 'is-optional'; ?>">
                            <?php echo $has_cover ? esc_html__('Cover — ready', 'default') : esc_html__('Cover — recommended', 'default'); ?>
                        </li>
                        <li class="is-optional"><?php esc_html_e('Content warnings — if any', 'default'); ?></li>
                        <li class="is-optional"><?php esc_html_e('Chapters — write when you are ready', 'default'); ?></li>
                    </ul>
                    <div class="hw-new-story-form-card__actions hw-new-story-form-card__actions--ready">
                        <?php if ($wizard_complete && $story_id > 0) : ?>
                            <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" href="<?php echo esc_url($manage_url); ?>" data-hw-cs-finish><?php esc_html_e('Open Story Manager', 'default'); ?></a>
                            <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($chapters_url); ?>" data-hw-cs-finish><?php esc_html_e('Writing Studio', 'default'); ?></a>
                        <?php else : ?>
                            <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-cs-finish-blocked aria-controls="hw-cs-finish-gaps"><?php esc_html_e('Open Story Manager', 'default'); ?></button>
                            <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" data-hw-cs-finish-blocked aria-controls="hw-cs-finish-gaps"><?php esc_html_e('Writing Studio', 'default'); ?></button>
                        <?php endif; ?>
                        <a class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('My Stories', 'default'); ?></a>
                    </div>
                </section>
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
        ob_start();
        ?>
        <div class="hw-cs-workflow-stage hw-import" data-hw-import-root>

            <!-- ═══ Step 1: Source Selection ═══ -->
            <section class="hw-import__step" data-hw-import-step="source">
                <header class="hw-import__header">
                    <h2 class="hw-import__title"><?php esc_html_e('Import Your Story', 'default'); ?></h2>
                    <p class="hw-import__subtitle"><?php esc_html_e('Upload a file or paste your text. HearthWrite will analyze your work and create a private draft for review — nothing is published until you say so.', 'default'); ?></p>
                </header>

                <div class="hw-import__methods">
                    <button type="button" class="hw-import__method-card is-selected" data-hw-import-method="file">
                        <span class="hw-import__method-icon" aria-hidden="true">&#128196;</span>
                        <strong><?php esc_html_e('Upload File', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('DOCX, EPUB, TXT, or MD', 'default'); ?></span>
                    </button>
                    <button type="button" class="hw-import__method-card" data-hw-import-method="paste">
                        <span class="hw-import__method-icon" aria-hidden="true">&#128203;</span>
                        <strong><?php esc_html_e('Paste Text', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('Copy & paste your story text', 'default'); ?></span>
                    </button>
                    <button type="button" class="hw-import__method-card" data-hw-import-method="url">
                        <span class="hw-import__method-icon" aria-hidden="true">&#128279;</span>
                        <strong><?php esc_html_e('Import from URL', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('RR, AO3, Wattpad, Inkitt, Tapas, FFN, WebNovel, SB/SV…', 'default'); ?></span>
                    </button>
                </div>

                <!-- File upload panel -->
                <div class="hw-import__panel" data-hw-import-panel="file">
                    <div class="hw-import__dropzone" data-hw-import-dropzone>
                        <input type="file" accept=".docx,.epub,.txt,.md" data-hw-import-file-input hidden />
                        <div class="hw-import__dropzone-content">
                            <span class="hw-import__dropzone-icon" aria-hidden="true">&#128228;</span>
                            <p><strong><?php esc_html_e('Drag & drop your file here', 'default'); ?></strong></p>
                            <p class="hw-import__dropzone-hint"><?php esc_html_e('or', 'default'); ?></p>
                            <button type="button" class="hw-cs-btn hw-cs-btn--secondary" data-hw-import-file-choose><?php esc_html_e('Choose File', 'default'); ?></button>
                            <p class="hw-import__dropzone-formats"><?php esc_html_e('Supports DOCX, EPUB, TXT, MD — up to 20MB', 'default'); ?></p>
                        </div>
                        <div class="hw-import__dropzone-selected" data-hw-import-file-selected hidden>
                            <span data-hw-import-file-name></span>
                            <button type="button" class="hw-import__file-remove" data-hw-import-file-remove aria-label="<?php esc_attr_e('Remove file', 'default'); ?>">&times;</button>
                        </div>
                    </div>
                    <button type="button" class="hw-cs-btn hw-cs-btn--primary hw-import__upload-btn" data-hw-import-upload-start disabled>
                        <?php esc_html_e('Analyze & Import', 'default'); ?>
                    </button>
                </div>

                <!-- Paste panel -->
                <div class="hw-import__panel" data-hw-import-panel="paste" hidden>
                    <label class="hw-import__paste-label" for="hwImportPasteArea"><?php esc_html_e('Paste your story text below', 'default'); ?></label>
                    <textarea id="hwImportPasteArea" class="hw-import__paste-textarea" rows="14" data-hw-import-paste-input placeholder="<?php esc_attr_e('Paste your full story text here. HearthWrite will detect chapters automatically using headings like "Chapter 1", "# Title", etc.', 'default'); ?>"></textarea>
                    <p class="hw-import__paste-hint" data-hw-import-paste-count><?php esc_html_e('0 characters', 'default'); ?></p>
                    <button type="button" class="hw-cs-btn hw-cs-btn--primary hw-import__upload-btn" data-hw-import-paste-start disabled>
                        <?php esc_html_e('Analyze & Import', 'default'); ?>
                    </button>
                </div>

                <!-- URL panel -->
                <div class="hw-import__panel" data-hw-import-panel="url" hidden>
                    <label class="hw-import__paste-label" for="hwImportUrlInput"><?php esc_html_e('Story or series URL', 'default'); ?></label>
                    <input type="url" id="hwImportUrlInput" class="hw-import__url-input" data-hw-import-url-input placeholder="https://www.royalroad.com/fiction/…" />
                    <p class="hw-import__paste-hint"><?php esc_html_e('Certified adapters for major serial sites (RR, SH, AO3, Wattpad, and more). Patreon is export/paste. Unknown sites use best-effort — always review chapters. Truncated “Read more” pages are flagged.', 'default'); ?></p>
                    <div class="hw-import__url-progress" data-hw-import-url-progress hidden>
                        <p data-hw-import-url-progress-label><?php esc_html_e('Fetching chapter bodies…', 'default'); ?></p>
                        <div class="hw-import__progress-bar"><div class="hw-import__progress-fill" data-hw-import-url-progress-fill style="width:0%"></div></div>
                    </div>
                    <button type="button" class="hw-cs-btn hw-cs-btn--primary hw-import__upload-btn" data-hw-import-url-start disabled>
                        <?php esc_html_e('Analyze & Import', 'default'); ?>
                    </button>
                </div>

                <div class="hw-import__error" data-hw-import-error hidden role="alert"></div>

                <div class="hw-import__cancel-bar">
                    <a href="<?php echo esc_url(hw_author_dashboard_create_story_url()); ?>" class="hw-cs-btn hw-cs-btn--ghost"><?php esc_html_e('Skip for now', 'default'); ?></a>
                </div>
            </section>

            <!-- ═══ Step 2: Processing ═══ -->
            <section class="hw-import__step" data-hw-import-step="processing" hidden>
                <header class="hw-import__header">
                    <h2 class="hw-import__title"><?php esc_html_e('Importing Your Story...', 'default'); ?></h2>
                </header>
                <div class="hw-import__progress-card">
                    <div class="hw-import__progress-stages">
                        <div class="hw-import__progress-stage" data-hw-import-stage="upload">
                            <span class="hw-import__stage-icon" aria-hidden="true"></span>
                            <span><?php esc_html_e('Uploading file', 'default'); ?></span>
                        </div>
                        <div class="hw-import__progress-stage" data-hw-import-stage="analyze">
                            <span class="hw-import__stage-icon" aria-hidden="true"></span>
                            <span><?php esc_html_e('Analyzing document', 'default'); ?></span>
                        </div>
                        <div class="hw-import__progress-stage" data-hw-import-stage="extract-meta">
                            <span class="hw-import__stage-icon" aria-hidden="true"></span>
                            <span><?php esc_html_e('Extracting metadata', 'default'); ?></span>
                        </div>
                        <div class="hw-import__progress-stage" data-hw-import-stage="extract-chapters">
                            <span class="hw-import__stage-icon" aria-hidden="true"></span>
                            <span data-hw-import-stage-extract-label><?php esc_html_e('Extracting chapters', 'default'); ?></span>
                        </div>
                        <div class="hw-import__progress-stage" data-hw-import-stage="prepare">
                            <span class="hw-import__stage-icon" aria-hidden="true"></span>
                            <span><?php esc_html_e('Preparing review', 'default'); ?></span>
                        </div>
                    </div>
                    <div class="hw-import__progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        <div class="hw-import__progress-fill" data-hw-import-progress-fill></div>
                    </div>
                </div>
            </section>

            <!-- ═══ Step 3: Review ═══ -->
            <section class="hw-import__step" data-hw-import-step="review" hidden>
                <header class="hw-import__header">
                    <h2 class="hw-import__title"><?php esc_html_e('Import Complete — Review Your Story', 'default'); ?></h2>
                    <p class="hw-import__subtitle"><?php esc_html_e('Review the imported content below. Edit titles, reorder chapters, or exclude any you don\'t need. Nothing is published until you continue through the normal HearthWrite publishing workflow.', 'default'); ?></p>
                </header>

                <div class="hw-import__body-fetch" data-hw-import-body-fetch hidden>
                    <p data-hw-import-body-fetch-label><?php esc_html_e('Downloading chapter text…', 'default'); ?></p>
                    <div class="hw-import__progress-bar"><div class="hw-import__progress-fill" data-hw-import-body-fetch-fill style="width:0%"></div></div>
                    <button type="button" class="hw-cs-btn hw-cs-btn--ghost hw-cs-btn--sm" data-hw-import-body-fetch-skip hidden><?php esc_html_e('Continue with titles only', 'default'); ?></button>
                </div>

                <!-- Warnings -->
                <div class="hw-import__warnings" data-hw-import-warnings hidden>
                    <strong class="hw-import__warnings-title"><?php esc_html_e('Heads Up', 'default'); ?></strong>
                    <ul data-hw-import-warnings-list></ul>
                </div>

                <div class="hw-import__review-banner" data-hw-import-review-banner hidden role="status">
                    <strong data-hw-import-review-banner-title><?php esc_html_e('Chapters need review', 'default'); ?></strong>
                    <p data-hw-import-review-banner-body></p>
                </div>

                <div class="hw-import__empty-banner" data-hw-import-empty-banner hidden role="alert">
                    <strong><?php esc_html_e('Empty chapters blocked', 'default'); ?></strong>
                    <p data-hw-import-empty-banner-body><?php esc_html_e('One or more checked chapters have 0 words. Uncheck them or wait for bodies to finish downloading before creating a draft.', 'default'); ?></p>
                </div>

                <!-- Duplicate notice -->
                <div class="hw-import__duplicate" data-hw-import-duplicate hidden>
                    <strong><?php esc_html_e('Possible duplicate', 'default'); ?></strong>
                    <p data-hw-import-duplicate-msg></p>
                    <button type="button" class="hw-cs-btn hw-cs-btn--ghost hw-cs-btn--sm" data-hw-import-duplicate-dismiss><?php esc_html_e('Continue anyway', 'default'); ?></button>
                </div>

                <!-- Summary stats -->
                <div class="hw-import__summary">
                    <div class="hw-import__stat">
                        <span class="hw-import__stat-value" data-hw-import-stat="chapters">0</span>
                        <span class="hw-import__stat-label"><?php esc_html_e('Chapters', 'default'); ?></span>
                    </div>
                    <div class="hw-import__stat">
                        <span class="hw-import__stat-value" data-hw-import-stat="words">0</span>
                        <span class="hw-import__stat-label"><?php esc_html_e('Words', 'default'); ?></span>
                    </div>
                    <div class="hw-import__stat">
                        <span class="hw-import__stat-value" data-hw-import-stat="warnings">0</span>
                        <span class="hw-import__stat-label"><?php esc_html_e('Need Review', 'default'); ?></span>
                    </div>
                    <div class="hw-import__stat">
                        <span class="hw-import__stat-value" data-hw-import-stat="source">—</span>
                        <span class="hw-import__stat-label"><?php esc_html_e('Source', 'default'); ?></span>
                    </div>
                    <div class="hw-import__stat hw-import__stat--wide" data-hw-import-provenance hidden>
                        <span class="hw-import__stat-value" data-hw-import-stat="platform">—</span>
                        <span class="hw-import__stat-label"><?php esc_html_e('Platform', 'default'); ?></span>
                        <small data-hw-import-stat="quality"></small>
                        <a class="hw-import__provenance-link" data-hw-import-stat="source-url" href="#" target="_blank" rel="noopener noreferrer" hidden></a>
                    </div>
                </div>

                <!-- Editable metadata -->
                <fieldset class="hw-import__fieldset">
                    <legend><?php esc_html_e('Story Details', 'default'); ?></legend>
                    <div class="hw-import__field">
                        <label for="hwImportTitle"><?php esc_html_e('Title', 'default'); ?></label>
                        <input type="text" id="hwImportTitle" class="hw-import__input" data-hw-import-title maxlength="120" />
                    </div>
                    <div class="hw-import__field">
                        <label for="hwImportDescription"><?php esc_html_e('Description / Synopsis', 'default'); ?></label>
                        <textarea id="hwImportDescription" class="hw-import__textarea" data-hw-import-description rows="4" maxlength="2000"></textarea>
                    </div>
                    <div class="hw-import__field">
                        <label for="hwImportGenre"><?php esc_html_e('Primary genre', 'default'); ?></label>
                        <select id="hwImportGenre" class="hw-import__input" data-hw-import-primary-genre>
                            <option value=""><?php esc_html_e('Choose a genre', 'default'); ?></option>
                            <?php foreach ($genres as $genre) : ?>
                                <option value="<?php echo esc_attr((string) (int) $genre['id']); ?>"><?php echo esc_html((string) $genre['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </fieldset>

                <!-- Chapter list -->
                <fieldset class="hw-import__fieldset">
                    <legend><?php esc_html_e('Chapters', 'default'); ?></legend>
                    <div class="hw-import__chapter-list" data-hw-import-chapter-list role="list">
                        <!-- populated by JS -->
                    </div>
                </fieldset>

                <!-- Ownership -->
                <div class="hw-import__ownership">
                    <label class="hw-cs-check">
                        <input type="checkbox" data-hw-import-ownership />
                        <?php esc_html_e('I confirm that I am the author of this work, or I have the legal rights to publish it on HearthWrite.', 'default'); ?>
                    </label>
                    <div class="hw-import__ownership-status" data-hw-import-ownership-status>
                        <span class="hw-import__status-badge is-unverified" data-hw-import-status-badge><?php esc_html_e('Unverified', 'default'); ?></span>
                        <small data-hw-import-status-note><?php esc_html_e('Complete attestation, then verify ownership to improve publishing trust.', 'default'); ?></small>
                    </div>
                    <span class="hw-import__error-inline" data-hw-import-error-ownership hidden></span>
                </div>

                <!-- Verification -->
                <fieldset class="hw-import__fieldset hw-import__verification" data-hw-import-verification>
                    <legend><?php esc_html_e('Ownership Verification (Optional but Recommended)', 'default'); ?></legend>
                    <p class="hw-import__verification-copy"><?php esc_html_e('To verify ownership, choose a platform and place a temporary verification token on your profile or chapter page. Imports remain private either way.', 'default'); ?></p>
                    <div class="hw-import__verification-grid">
                        <label>
                            <span><?php esc_html_e('Platform', 'default'); ?></span>
                            <select data-hw-import-verify-platform>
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
                            <select class="hw-import__select" data-hw-import-verify-method>
                                <option value="profile_token"><?php esc_html_e('Profile token', 'default'); ?></option>
                                <option value="chapter_token"><?php esc_html_e('Chapter token', 'default'); ?></option>
                            </select>
                        </label>
                    </div>
                    <label>
                        <span data-hw-import-verify-url-label><?php esc_html_e('Profile URL', 'default'); ?></span>
                        <input type="url" class="hw-import__url-input" data-hw-import-verify-url placeholder="https://..." />
                    </label>
                    <div class="hw-import__verification-actions">
                        <button type="button" class="hw-cs-btn hw-cs-btn--secondary" data-hw-import-verify-start><?php esc_html_e('Start Verification', 'default'); ?></button>
                        <button type="button" class="hw-cs-btn hw-cs-btn--ghost" data-hw-import-verify-check disabled><?php esc_html_e('Check Verification', 'default'); ?></button>
                    </div>
                    <div class="hw-import__verification-token" data-hw-import-verify-token-wrap hidden>
                        <strong><?php esc_html_e('Verification token:', 'default'); ?></strong>
                        <code data-hw-import-verify-token></code>
                        <small data-hw-import-verify-token-help></small>
                    </div>
                    <span class="hw-import__error-inline" data-hw-import-error-verification hidden></span>
                </fieldset>

                <!-- Actions -->
                <div class="hw-import__actions">
                    <a href="<?php echo esc_url(hw_author_dashboard_create_story_url()); ?>" class="hw-cs-btn hw-cs-btn--ghost"><?php esc_html_e('Cancel Import', 'default'); ?></a>
                    <button type="button" class="hw-cs-btn hw-cs-btn--primary hw-import__commit-btn" data-hw-import-commit disabled>
                        <?php esc_html_e('Create HearthWrite Draft', 'default'); ?>
                    </button>
                </div>
                <p class="hw-import__privacy-note"><?php esc_html_e('Your imported story will remain a private draft. It will not appear in search, rankings, or public feeds until you publish it through the normal HearthWrite workflow.', 'default'); ?></p>
            </section>

            <!-- ═══ Step 4: Complete ═══ -->
            <section class="hw-import__step" data-hw-import-step="complete" hidden>
                <div class="hw-import__complete-card">
                    <span class="hw-import__complete-icon" aria-hidden="true">&#10003;</span>
                    <h2 class="hw-import__title"><?php esc_html_e('Your draft is ready', 'default'); ?></h2>
                    <p data-hw-import-complete-msg></p>
                    <p class="hw-import__complete-verify" data-hw-import-complete-verify hidden></p>
                    <ul class="hw-import__before-publish">
                        <li><?php esc_html_e('Add a subtitle / hook and content rating before publishing.', 'default'); ?></li>
                        <li><?php esc_html_e('Review the imported chapters and ownership status in Story Manager.', 'default'); ?></li>
                        <li><?php esc_html_e('Nothing is published until you choose to publish.', 'default'); ?></li>
                    </ul>
                    <div class="hw-import__complete-actions">
                        <a class="hw-cs-btn hw-cs-btn--primary" data-hw-import-complete-link href="#"><?php esc_html_e('Open Story Manager', 'default'); ?></a>
                        <a class="hw-cs-btn hw-cs-btn--secondary" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Writing Studio', 'default'); ?></a>
                        <a href="<?php echo esc_url(hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import'])); ?>" class="hw-cs-btn hw-cs-btn--ghost"><?php esc_html_e('Import Another', 'default'); ?></a>
                    </div>
                    <?php if (function_exists('hw_guidebook_learn_more_link')) : ?>
                        <?php echo hw_guidebook_learn_more_link('creating-a-story', __('Guidebook: creating a story', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </div>
            </section>

        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_create_story_panel')) {
    function hw_author_dashboard_render_create_story_panel($user_id) {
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
        if ($flow === 'fresh' || $flow === 'import') {
            return hw_cs_render_create_story_workflow($user_id, $flow);
        }
        return hw_cs_render_create_story_onboarding($user_id);
    }
}
