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

if (!function_exists('hw_cs_render_onboarding_stepper')) {
    function hw_cs_render_onboarding_stepper(string $active_slug = 'story-draft'): string {
        $steps = hw_cs_onboarding_steps();
        ob_start();
        ?>
        <nav class="hw-cs-onboard-steps" data-hw-onboarding-stepper data-step="<?php echo esc_attr($active_slug); ?>" aria-label="<?php esc_attr_e('Author onboarding progress', 'default'); ?>">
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
                    <li class="hw-cs-onboard-steps__item<?php echo $is_active ? ' is-active' : ''; ?><?php echo $is_complete ? ' is-complete' : ''; ?>"<?php echo $is_active ? ' aria-current="step"' : ''; ?>>
                        <span class="hw-cs-onboard-steps__num" aria-hidden="true"><?php echo esc_html((string) ($i + 1)); ?></span>
                        <span class="hw-cs-onboard-steps__label"><?php echo esc_html((string) $step['label']); ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <span class="hw-cs-onboard-steps__count"><?php echo esc_html(sprintf(__('Step %1$d of %2$d', 'default'), $active_index + 1, count($steps))); ?></span>
        </nav>
        <?php
        return (string) ob_get_clean();
    }
}
