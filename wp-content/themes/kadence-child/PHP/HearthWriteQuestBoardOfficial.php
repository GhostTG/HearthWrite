<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_quest_board_render_official_tonight')) {
    /**
     * @param array<int, array<string, mixed>> $catalog
     * @param array<string, mixed> $maps
     */
    function hw_quest_board_render_official_tonight(array $catalog, array $maps, string $progress_url): string {
        ob_start();
        ?>
        <div class="hw-qb__tonight-head">
            <span class="hw-qb__tonight-flame" aria-hidden="true"><?php echo hw_quest_board_icon('fire', 'hw-qb__icon hw-qb__icon--tonight'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            <h2 id="hw-qb-tonight-heading" class="hw-qb__tonight-title"><?php echo esc_html__("Tonight's Official", 'default'); ?></h2>
        </div>
        <ul class="hw-qb__tonight-list">
            <?php
            $tonight = 0;
            foreach ($catalog as $row) {
                if (empty($row['official'])) {
                    continue;
                }
                if ($tonight >= 4) {
                    break;
                }
                $key = (string) ($row['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $tonight++;
                $done = isset($maps['verified_today'][$key]);
                $wisps = function_exists('hw_calling_reward_wisps') ? hw_calling_reward_wisps($row) : (int) ($row['wisps'] ?? 0);
                ?>
                <li class="hw-qb__tonight-item<?php echo $done ? ' is-done' : ''; ?>">
                    <div class="hw-qb__tonight-item-body">
                        <strong><?php echo esc_html((string) ($row['title'] ?? '')); ?></strong>
                        <span class="hw-qb__tonight-xp">+<?php echo esc_html((string) $wisps); ?> <?php echo esc_html__('Wisps', 'default'); ?></span>
                    </div>
                </li>
                <?php
            }
            if ($tonight === 0) :
                ?>
                <li class="hw-qb__tonight-item">
                    <div class="hw-qb__tonight-item-body">
                        <strong><?php echo esc_html__('No official jobs listed yet.', 'default'); ?></strong>
                    </div>
                </li>
            <?php endif; ?>
        </ul>
        <a class="hw-qb__tonight-link" href="<?php echo esc_url($progress_url); ?>"><?php echo esc_html__('All official →', 'default'); ?></a>
        <?php
        return (string) ob_get_clean();
    }
}
