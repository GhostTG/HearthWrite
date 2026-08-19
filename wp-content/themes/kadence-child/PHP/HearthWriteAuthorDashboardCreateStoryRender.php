<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cs_onboarding_steps')) {
    /**
     * Top-level create-story journey steps (entry + future phases).
     *
     * @return array<int, array{slug:string,label:string}>
     */
    function hw_cs_onboarding_steps() {
        return [
            ['slug' => 'choose', 'label' => __('Choose Method', 'default')],
            ['slug' => 'setup', 'label' => __('Story Setup', 'default')],
            ['slug' => 'content', 'label' => __('Content', 'default')],
            ['slug' => 'publishing', 'label' => __('Publishing', 'default')],
            ['slug' => 'review', 'label' => __('Review', 'default')],
        ];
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

if (!function_exists('hw_cs_render_wizard_stepper')) {
    /**
     * @param string $active_slug
     */
    function hw_cs_render_wizard_stepper($active_slug = 'identity') {
        $steps = hw_cs_wizard_steps();
        $active_index = 0;
        foreach ($steps as $idx => $step) {
            if ($step['slug'] === $active_slug) {
                $active_index = $idx;
                break;
            }
        }
        ob_start();
        ?>
        <nav class="hw-new-story-stepper" aria-label="<?php esc_attr_e('Create new story progress', 'default'); ?>">
            <ol class="hw-new-story-stepper__list">
                <?php foreach ($steps as $idx => $step) :
                    $is_active = $idx === $active_index;
                    $is_complete = $idx < $active_index;
                    ?>
                    <li class="hw-new-story-stepper__item<?php echo $is_active ? ' is-active' : ''; ?><?php echo $is_complete ? ' is-complete' : ''; ?>">
                        <span class="hw-new-story-stepper__circle" <?php echo $is_active ? 'aria-current="step"' : ''; ?>><?php echo esc_html((string) ($idx + 1)); ?></span>
                        <span class="hw-new-story-stepper__copy">
                            <span class="hw-new-story-stepper__label"><?php echo esc_html((string) $step['label']); ?></span>
                            <span class="hw-new-story-stepper__description"><?php echo esc_html((string) $step['description']); ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </nav>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_onboarding_stepper')) {
    /**
     * @param string $active_slug
     */
    function hw_cs_render_onboarding_stepper($active_slug = 'choose') {
        $steps = hw_cs_onboarding_steps();
        ob_start();
        ?>
        <nav class="hw-cs-onboard-steps" aria-label="<?php esc_attr_e('Story creation progress', 'default'); ?>">
            <ol>
                <?php
                $active_index = 0;
                foreach ($steps as $idx => $inner_step) {
                    if ($inner_step['slug'] === $active_slug) {
                        $active_index = $idx;
                        break;
                    }
                }
                foreach ($steps as $i => $step) :
                    $is_active = ($i === $active_index);
                    $is_complete = ($i < $active_index);
                    ?>
                    <li class="hw-cs-onboard-steps__item<?php echo $is_active ? ' is-active' : ''; ?><?php echo $is_complete ? ' is-complete' : ''; ?>">
                        <span class="hw-cs-onboard-steps__num" aria-hidden="true"><?php echo esc_html((string) ($i + 1)); ?></span>
                        <span class="hw-cs-onboard-steps__label"><?php echo esc_html((string) $step['label']); ?></span>
                    </li>
                    <?php if ($i < count($steps) - 1) : ?>
                        <li class="hw-cs-onboard-steps__divider" aria-hidden="true"></li>
                    <?php endif; ?>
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
        $fresh_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => 'setup']);
        $import_url = hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import', 'hw_cs_step' => 'setup']);
        $drafts_url = hw_author_dashboard_panel_url('stories');
        $close_url = hw_author_dashboard_panel_url('overview');

        $import_platforms = [
            __('Royal Road', 'default'),
            __('Scribble Hub', 'default'),
            __('Wattpad', 'default'),
            __('AO3', 'default'),
            __('WordPress', 'default'),
            __('.docx', 'default'),
            __('.txt', 'default'),
            __('.md', 'default'),
        ];

        ob_start();
        ?>
        <div class="hw-create-story hw-create-story--onboarding" data-hw-cs-onboarding>
            <header class="hw-cs-onboard-header">
                <div class="hw-cs-onboard-header__copy">
                    <h1><?php esc_html_e('Create a Story', 'default'); ?></h1>
                    <p><?php esc_html_e('Begin your journey. Share your world with readers.', 'default'); ?></p>
                </div>
                <div class="hw-cs-onboard-header__actions">
                    <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($drafts_url); ?>">
                        <?php esc_html_e('Save Drafts', 'default'); ?>
                    </a>
                    <a class="hw-cs-btn hw-cs-btn--icon" href="<?php echo esc_url($close_url); ?>" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                        <span aria-hidden="true">×</span>
                    </a>
                </div>
            </header>

            <?php echo hw_cs_render_onboarding_stepper('choose'); // phpcs:ignore ?>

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
                            <p><?php esc_html_e('Import your story from another platform and bring it to a new audience.', 'default'); ?></p>
                            <ul>
                                <li><?php esc_html_e('Import from supported platforms', 'default'); ?></li>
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
        $drafts_url = hw_author_dashboard_panel_url('stories');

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
                        <a class="hw-cs-btn hw-cs-btn--icon" href="<?php echo esc_url($close_url); ?>" aria-label="<?php esc_attr_e('Close', 'default'); ?>"><span aria-hidden="true">×</span></a>
                    </div>
                </header>
                <?php echo hw_cs_render_onboarding_stepper('setup'); // phpcs:ignore ?>
                <div class="hw-cs-workflow-toolbar">
                    <a class="hw-cs-btn hw-cs-btn--ghost" href="<?php echo esc_url($entry_url); ?>"><?php esc_html_e('← Change method', 'default'); ?></a>
                </div>
                <?php echo hw_cs_render_import_workflow($user_id, $tags_grouped); // phpcs:ignore ?>
            <?php endif; ?>

            <dialog class="hw-cs-modal" data-hw-cs-tag-modal>
                <form method="dialog" class="hw-cs-modal__inner">
                    <button type="button" class="hw-cs-modal__close" data-hw-cs-tag-modal-close>×</button>
                    <h3 data-hw-cs-tag-modal-title><?php esc_html_e('Select Tags', 'default'); ?></h3>
                    <input type="search" placeholder="<?php esc_attr_e('Search tags...', 'default'); ?>" data-hw-cs-tag-modal-search />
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
        unset($genres, $statuses, $tags_grouped);
        $user_id = absint($user_id);
        $draft = function_exists('hw_cs_get_identity_wizard_state')
            ? hw_cs_get_identity_wizard_state($user_id)
            : [];
        $close_url = hw_author_dashboard_panel_url('overview');
        ob_start();
        ?>
        <div class="hw-create-story-page hw-new-story-wizard" data-hw-new-story-wizard data-hw-new-story-warnings="<?php echo esc_attr((string) wp_json_encode((array) ($draft['content_warnings'] ?? []))); ?>">
            <header class="hw-new-story-wizard__header">
                <div class="hw-new-story-wizard__header-copy">
                    <h2 class="hw-new-story-wizard__title"><?php esc_html_e('Create New Story', 'default'); ?></h2>
                    <span class="hw-new-story-wizard__autosave" data-hw-new-story-autosave><?php esc_html_e('Auto-saved', 'default'); ?></span>
                </div>
                <div class="hw-new-story-wizard__header-actions">
                    <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--ghost" data-hw-new-story-save-draft><?php esc_html_e('Save Draft', 'default'); ?></button>
                    <button type="button" class="hw-new-story-wizard__btn hw-new-story-wizard__btn--primary" data-hw-new-story-next><?php esc_html_e('Next Step', 'default'); ?></button>
                    <a href="<?php echo esc_url($close_url); ?>" class="hw-new-story-wizard__close" aria-label="<?php esc_attr_e('Close', 'default'); ?>">×</a>
                </div>
            </header>

            <?php echo hw_cs_render_wizard_stepper('identity'); // phpcs:ignore ?>

            <div class="hw-new-story-wizard__layout">
                <section class="hw-new-story-form-card" aria-labelledby="hw-new-story-identity-title">
                    <header class="hw-new-story-form-card__head">
                        <h3 id="hw-new-story-identity-title"><span class="hw-new-story-form-card__title-icon" aria-hidden="true">✦</span><?php esc_html_e('Story Identity', 'default'); ?></h3>
                        <p><?php esc_html_e('Define the core identity of your story.', 'default'); ?></p>
                    </header>

                    <div class="hw-new-story-form-grid">
                        <div class="hw-new-story-field hw-new-story-field--title">
                            <label for="hw-new-story-title"><?php esc_html_e('Story Title', 'default'); ?> <span class="hw-new-story-required">*</span></label>
                            <input id="hw-new-story-title" class="hw-new-story-input" type="text" maxlength="120" placeholder="<?php esc_attr_e('Enter your story title', 'default'); ?>" value="<?php echo esc_attr((string) ($draft['title'] ?? '')); ?>" data-hw-new-story-title />
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="title" hidden></span><small data-hw-new-story-counter="title">0 / 120</small></div>
                        </div>

                        <div class="hw-new-story-field hw-new-story-field--subtitle">
                            <label for="hw-new-story-subtitle"><?php esc_html_e('Subtitle / Hook', 'default'); ?></label>
                            <input id="hw-new-story-subtitle" class="hw-new-story-input" type="text" maxlength="160" placeholder="<?php esc_attr_e('A short line that captures the promise of your story', 'default'); ?>" value="<?php echo esc_attr((string) ($draft['subtitle'] ?? '')); ?>" data-hw-new-story-subtitle />
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="subtitle" hidden></span><small data-hw-new-story-counter="subtitle">0 / 160</small></div>
                        </div>

                        <div class="hw-new-story-field hw-new-story-field--pitch">
                            <label for="hw-new-story-pitch"><?php esc_html_e('Elevator Pitch', 'default'); ?> <span class="hw-new-story-required">*</span></label>
                            <textarea id="hw-new-story-pitch" class="hw-new-story-textarea" rows="4" maxlength="320" placeholder="<?php esc_attr_e('In one or two sentences, what makes this story compelling?', 'default'); ?>" data-hw-new-story-pitch><?php echo esc_textarea((string) ($draft['pitch'] ?? '')); ?></textarea>
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="pitch" hidden></span><small data-hw-new-story-counter="pitch">0 / 320</small></div>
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
                            <label for="hw-new-story-synopsis"><?php esc_html_e('Full Synopsis', 'default'); ?> <span class="hw-new-story-required">*</span></label>
                            <textarea id="hw-new-story-synopsis" class="hw-new-story-textarea" rows="8" maxlength="4000" placeholder="<?php esc_attr_e('Share a complete synopsis of your story. This remains editable before publishing.', 'default'); ?>" data-hw-new-story-synopsis><?php echo esc_textarea((string) ($draft['synopsis'] ?? '')); ?></textarea>
                            <div class="hw-new-story-field__meta"><span data-hw-new-story-error="synopsis" hidden></span><small data-hw-new-story-counter="synopsis">0 / 4000</small></div>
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
                            <label for="hw-new-story-rating"><?php esc_html_e('Content Rating', 'default'); ?> <span class="hw-new-story-required">*</span></label>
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
                        <li><?php esc_html_e('A clear elevator pitch', 'default'); ?></li>
                        <li><?php esc_html_e('A complete synopsis', 'default'); ?></li>
                        <li><?php esc_html_e('Appropriate content rating', 'default'); ?></li>
                        <li><?php esc_html_e('Important content warnings', 'default'); ?></li>
                    </ul>
                    <div class="hw-new-story-help-panel__tips">
                        <h4><?php esc_html_e('Writing Tips', 'default'); ?></h4>
                        <p><?php esc_html_e('A strong identity helps your story get discovered and sets the right expectations for your readers.', 'default'); ?></p>
                    </div>
                    <p class="hw-new-story-help-panel__note"><?php esc_html_e('Cover and live preview will appear later in Step 3: Branding.', 'default'); ?></p>
                </aside>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_cs_render_import_workflow')) {
    function hw_cs_render_import_workflow($user_id, array $tags_grouped) {
        unset($user_id, $tags_grouped);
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
                    <button type="button" class="hw-import__method-card" data-hw-import-method="file">
                        <span class="hw-import__method-icon" aria-hidden="true">&#128196;</span>
                        <strong><?php esc_html_e('Upload File', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('DOCX, EPUB, TXT, or MD', 'default'); ?></span>
                    </button>
                    <button type="button" class="hw-import__method-card" data-hw-import-method="paste">
                        <span class="hw-import__method-icon" aria-hidden="true">&#128203;</span>
                        <strong><?php esc_html_e('Paste Text', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('Copy & paste your story text', 'default'); ?></span>
                    </button>
                    <button type="button" class="hw-import__method-card hw-import__method-card--disabled" data-hw-import-method="url" disabled>
                        <span class="hw-import__method-icon" aria-hidden="true">&#128279;</span>
                        <strong><?php esc_html_e('Import from URL', 'default'); ?></strong>
                        <span class="hw-import__method-desc"><?php esc_html_e('Coming soon', 'default'); ?></span>
                    </button>
                </div>

                <!-- File upload panel -->
                <div class="hw-import__panel" data-hw-import-panel="file" hidden>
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

                <!-- URL panel (placeholder) -->
                <div class="hw-import__panel hw-import__panel--url-notice" data-hw-import-panel="url" hidden>
                    <div class="hw-import__url-notice">
                        <strong><?php esc_html_e('URL importing is not yet available.', 'default'); ?></strong>
                        <p><?php esc_html_e('Platform-specific importers (Royal Road, Scribble Hub, etc.) are planned for a future update. In the meantime, please export your story from the source platform and upload the file using the Upload File method.', 'default'); ?></p>
                    </div>
                </div>

                <div class="hw-import__error" data-hw-import-error hidden role="alert"></div>

                <div class="hw-import__cancel-bar">
                    <a href="<?php echo esc_url(hw_author_dashboard_create_story_url()); ?>" class="hw-cs-btn hw-cs-btn--ghost"><?php esc_html_e('Cancel', 'default'); ?></a>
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
                            <span><?php esc_html_e('Extracting chapters', 'default'); ?></span>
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

                <!-- Warnings -->
                <div class="hw-import__warnings" data-hw-import-warnings hidden>
                    <strong class="hw-import__warnings-title"><?php esc_html_e('Heads Up', 'default'); ?></strong>
                    <ul data-hw-import-warnings-list></ul>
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
                </div>

                <!-- Editable metadata -->
                <fieldset class="hw-import__fieldset">
                    <legend><?php esc_html_e('Story Details', 'default'); ?></legend>
                    <div class="hw-import__field">
                        <label for="hwImportTitle"><?php esc_html_e('Title', 'default'); ?></label>
                        <input type="text" id="hwImportTitle" data-hw-import-title maxlength="120" />
                    </div>
                    <div class="hw-import__field">
                        <label for="hwImportDescription"><?php esc_html_e('Description / Synopsis', 'default'); ?></label>
                        <textarea id="hwImportDescription" data-hw-import-description rows="4" maxlength="2000"></textarea>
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
                        <?php esc_html_e('I confirm that I am the author of this work, or I have the rights to publish it on HearthWrite.', 'default'); ?>
                    </label>
                    <span class="hw-import__error-inline" data-hw-import-error-ownership hidden></span>
                </div>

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
                    <h2 class="hw-import__title"><?php esc_html_e('Story Draft Created', 'default'); ?></h2>
                    <p data-hw-import-complete-msg></p>
                    <div class="hw-import__complete-actions">
                        <a class="hw-cs-btn hw-cs-btn--primary" data-hw-import-complete-link href="#"><?php esc_html_e('Go to My Stories', 'default'); ?></a>
                        <a href="<?php echo esc_url(hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import'])); ?>" class="hw-cs-btn hw-cs-btn--ghost"><?php esc_html_e('Import Another', 'default'); ?></a>
                    </div>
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
        if ($flow === 'fresh' || $flow === 'import') {
            return hw_cs_render_create_story_workflow($user_id, $flow);
        }
        return hw_cs_render_create_story_onboarding($user_id);
    }
}
