<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cs_render_create_story_onboarding')) {
    function hw_cs_render_create_story_onboarding($user_id) {
        $user_id = absint($user_id);
        $onboarding_context = hw_cs_onboarding_draft_context_args([
            'context' => isset($_GET['context']) ? sanitize_key(wp_unslash((string) $_GET['context'])) : '',
            'onboarding_nonce' => isset($_GET['onboarding_nonce']) ? sanitize_text_field(wp_unslash((string) $_GET['onboarding_nonce'])) : '',
        ]);
        $entry_url = hw_author_dashboard_create_story_url($onboarding_context);
        $fresh_url = hw_author_dashboard_create_story_url(array_merge(
            ['hw_cs_flow' => 'fresh', 'hw_cs_step' => 'setup', 'hw_cs_new' => '1'],
            $onboarding_context
        ));
        $import_url = hw_author_dashboard_create_story_url(array_merge(
            ['hw_cs_flow' => 'import', 'hw_cs_step' => 'setup'],
            $onboarding_context
        ));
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
