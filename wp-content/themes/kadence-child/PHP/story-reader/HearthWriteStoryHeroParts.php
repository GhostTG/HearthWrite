<?php
/**
 * Secondary tab panels and inline polish script for HearthWriteStoryHeroRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_hero_trust_badges_html')) {
    /**
     * Render restrained Clay AI-disclosure tag and (when earned) the
     * "Human Verified" badge for the Story Hero meta row.
     */
    function hw_story_hero_trust_badges_html(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $disclosure = function_exists('hw_story_get_ai_disclosure')
            ? hw_story_get_ai_disclosure($story_id)
            : (sanitize_key((string) get_post_meta($story_id, 'hw_story_ai_disclosure', true)) ?: 'human_written');
        $disclosure_label = function_exists('hw_story_ai_disclosure_label')
            ? hw_story_ai_disclosure_label($disclosure)
            : ($disclosure === 'ai_generated'
                ? __('AI-Generated', 'default')
                : ($disclosure === 'ai_assisted_editing'
                    ? __('AI-Assisted Editing', 'default')
                    : __('Human Written', 'default')));

        $human_verified = function_exists('hw_story_is_human_verified')
            ? hw_story_is_human_verified($story_id)
            : ($disclosure === 'human_written' && (string) get_post_meta($story_id, 'hw_story_human_verified', true) === '1');

        $out = '<span class="hw-story-status hw-story-ai-disclosure hw-story-ai-disclosure--' . esc_attr($disclosure) . '" data-hw-ai-disclosure="' . esc_attr($disclosure) . '">'
            . esc_html($disclosure_label)
            . '</span>';

        if ($human_verified) {
            $shield_svg = '<svg class="hw-story-status__icon" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                . '<path d="M8 1.5l5 2v4.3c0 3.2-2.1 5.6-5 6.7-2.9-1.1-5-3.5-5-6.7V3.5l5-2z"/>'
                . '<path d="M5.6 8.2l1.6 1.6 3.3-3.4"/>'
                . '</svg>';
            $out .= '<span class="hw-story-status hw-story-human-verified" data-hw-human-verified="1">'
                . $shield_svg
                . esc_html__('Human Verified', 'default')
                . '</span>';
        }

        return $out;
    }
}

if (!function_exists('hw_story_hero_render_secondary_tabs_and_script')) {
    /**
     * @param int                 $story_id
     * @param array<string,mixed> $clay_m
     * @param bool                $hw_has_lore_map
     * @param int                 $chapter_count
     * @return void
     */
    function hw_story_hero_render_secondary_tabs_and_script(
        int $story_id,
        array $clay_m,
        bool $hw_has_lore_map,
        int $chapter_count
    ): void {
        ?>
        <!-- REVIEWS -->
        <section class="hw-tab-panel" data-panel="reviews">
            <?php echo hw_story_clay_reviews_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- ABOUT -->
        <section class="hw-tab-panel is-active" data-panel="overview">
            <?php echo hw_story_clay_about_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- STATS -->
        <section class="hw-tab-panel" data-panel="stats">
            <?php echo hw_story_clay_stats_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- ART -->
        <?php if (function_exists('hw_story_art_tab_enabled') ? hw_story_art_tab_enabled() : apply_filters('hw_story_art_tab_enabled', true)) : ?>
        <section class="hw-tab-panel" data-panel="art">
            <?php
            if (function_exists('hw_story_art_render_tab')) {
                echo hw_story_art_render_tab((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
        </section>
        <?php endif; ?>

        <!-- LORE (Optional: only rendered when author enables a reader-visible map) -->
        <?php if ($hw_has_lore_map) :
            $hw_atlas_progress = function_exists('hw_reader_atlas_story_progress')
                ? hw_reader_atlas_story_progress((int) $story_id)
                : ['max_published' => (int) $chapter_count, 'reader_progress' => 0];
            if (function_exists('hw_frontend_enqueue_island') && !wp_script_is('hw-island-reader-atlas', 'enqueued')) {
                hw_frontend_enqueue_island('reader-atlas');
            }
            ?>
        <section class="hw-tab-panel" data-panel="lore">
            <section
                class="hw-reader-atlas-section"
                data-hw-island="reader-atlas"
                data-story-id="<?php echo esc_attr((string) (int) $story_id); ?>"
                data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
                data-max-published="<?php echo esc_attr((string) (int) $hw_atlas_progress['max_published']); ?>"
                data-reader-progress="<?php echo esc_attr((string) (int) $hw_atlas_progress['reader_progress']); ?>"
            ></section>
        </section>
        <?php endif; ?>

        <!-- COMMUNITY -->
        <section class="hw-tab-panel" data-panel="community">

            <div class="hw-community-host">
                <?php
                if (function_exists('hw_story_clay_community_panel')) {
                    echo hw_story_clay_community_panel((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } else {
                    echo '<h2 class="hw-story-panel__title">' . esc_html__('Community', 'default') . '</h2>';
                    echo '<p class="hw-empty">' . esc_html__('Community discussion will appear here.', 'default') . '</p>';
                }
                ?>
            </div>

        </section>

    </div><!-- .hw-tab-panels -->
    </div><!-- .hw-story-stage -->

    <?php echo hw_story_clay_related_html($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

</section>

<script id="hw-inline-polish-v2-script">
<?php echo <<<'HWINLINE_POLISH_SCRIPT'
document.addEventListener("DOMContentLoaded",function(){
  const root=document.querySelector("[data-hw-story-root]"); if(!root) return;
  function pulse(el,msg){ if(!el) return; el.classList.remove("hw-action-pulse-inline"); void el.offsetWidth; el.classList.add("hw-action-pulse-inline"); setTimeout(()=>el.classList.remove("hw-action-pulse-inline"),220); if(msg){ const old=el.parentElement&&el.parentElement.querySelector(".hw-inline-feedback"); if(old) old.remove(); const n=document.createElement("span"); n.className="hw-inline-feedback"; n.textContent=msg; el.insertAdjacentElement("afterend",n); setTimeout(()=>n.remove(),1200);} }
  root.addEventListener("click",function(e){
    const btn=e.target.closest("[data-hw-action]"); if(!btn) return;
    const a=btn.dataset.hwAction;
    if(["set-reader-status","toggle-interaction","toggle-chapter-like","vote-review","toggle-custom-list-story"].includes(a)){ setTimeout(()=>pulse(btn),60); }
  });
});
HWINLINE_POLISH_SCRIPT;
?>
</script>
        <?php
    }
}
