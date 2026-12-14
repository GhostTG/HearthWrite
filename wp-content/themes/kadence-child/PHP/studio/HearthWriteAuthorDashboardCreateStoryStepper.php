<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cs_onboarding_steps')) {
    /**
     * @return array<int, array{slug:string,label:string}>
     */
    function hw_cs_onboarding_steps(): array {
        return [
            ['slug' => 'creator', 'label' => __('Creator', 'default')],
            ['slug' => 'profile', 'label' => __('Profile', 'default')],
            ['slug' => 'story-draft', 'label' => __('Story draft', 'default')],
            ['slug' => 'draft-ready', 'label' => __('Draft ready', 'default')],
        ];
    }
}

if (!function_exists('hw_cs_clay_icon')) {
    /**
     * @return string
     */
    function hw_cs_clay_icon(string $name): string {
        if (function_exists('hw_icon')) {
            return hw_icon($name);
        }
        if (function_exists('hw_author_dashboard_icon')) {
            return hw_author_dashboard_icon($name);
        }
        return '';
    }
}

if (!function_exists('hw_cs_page_title')) {
    /**
     * Onboarding keeps the creator title. Write from Studio is a new story.
     *
     * @return string
     */
    function hw_cs_page_title(bool $onboarding): string {
        return $onboarding
            ? __('Become a creator', 'default')
            : __('Create a story', 'default');
    }
}

if (!function_exists('hw_cs_clay_top')) {
    /**
     * Page title row. Skip for now lives here only.
     *
     * @return string
     */
    function hw_cs_clay_top(string $skip_url, string $title = ''): string {
        if ($title === '') {
            $title = hw_cs_page_title(true);
        }
        ob_start();
        ?>
        <div class="lib-top">
            <h1 class="lib-h1"><?php echo esc_html($title); ?></h1>
            <div class="lib-top-r">
                <a class="cbtn" href="<?php echo esc_url($skip_url); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_cs_onboarding_step_url')) {
    /**
     * URL for a clay stepper pill. Story draft keeps the saved story id.
     */
    function hw_cs_onboarding_step_url(string $slug, int $story_id = 0): string {
        $onboarding = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
            : home_url('/creator-onboarding/');
        if ($slug === 'creator') {
            return $onboarding;
        }
        if ($slug === 'profile') {
            return add_query_arg('hw_onboard_step', '2', $onboarding);
        }
        $args = [];
        if ($story_id > 0) {
            $args['story_id'] = $story_id;
        }
        if ($slug === 'draft-ready') {
            $args['hw_cs_flow'] = 'fresh';
            $args['hw_cs_step'] = 'review-launch';
        }
        return function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url($args)
            : add_query_arg($args, home_url('/studio/'));
    }
}

if (!function_exists('hw_cs_render_onboarding_stepper')) {
    /**
     * Clay stepper pills. Completed pills link back to that step.
     *
     * @return string
     */
    function hw_cs_render_onboarding_stepper(string $active_slug = 'story-draft', int $story_id = 0): string {
        $steps = hw_cs_onboarding_steps();
        $active_index = 0;
        foreach ($steps as $idx => $inner_step) {
            if ($inner_step['slug'] === $active_slug) {
                $active_index = $idx;
                break;
            }
        }
        $story_id = absint($story_id);
        ob_start();
        ?>
        <nav class="lib-slab m2o-steps" data-hw-onboarding-stepper data-step="<?php echo esc_attr($active_slug); ?>" aria-label="<?php esc_attr_e('Author onboarding progress', 'default'); ?>">
            <ol>
                <?php foreach ($steps as $i => $step) :
                    $is_active = ($i === $active_index);
                    $is_complete = ($i < $active_index);
                    $state = $is_active ? ' on is-active' : ($is_complete ? ' done is-complete' : '');
                    $slug = (string) $step['slug'];
                    $href = $is_complete ? hw_cs_onboarding_step_url($slug, $story_id) : '';
                    ?>
                    <li class="m2o-st<?php echo esc_attr($state); ?>"<?php echo $is_active ? ' aria-current="step"' : ''; ?>>
                        <?php if ($href !== '') : ?>
                            <a href="<?php echo esc_url($href); ?>">
                        <?php endif; ?>
                        <span class="m2o-n" aria-hidden="true">
                            <?php
                            if ($is_complete) {
                                echo hw_cs_clay_icon('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } else {
                                echo esc_html((string) ($i + 1));
                            }
                            ?>
                        </span>
                        <b><?php echo esc_html((string) $step['label']); ?></b>
                        <?php if ($href !== '') : ?>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
            <span class="clay-pill lib-total" data-hw-cs-step-count><?php
                echo wp_kses(
                    sprintf(
                        /* translators: 1: current step number, 2: total steps. */
                        __('Step <b>%1$d</b> of %2$d', 'default'),
                        $active_index + 1,
                        count($steps)
                    ),
                    ['b' => []]
                );
            ?></span>
        </nav>
        <?php
        return (string) ob_get_clean();
    }
}
