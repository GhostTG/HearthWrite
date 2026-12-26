<?php
/**
 * Secondary tab panels and inline polish script for HearthWriteStoryHeroRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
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
  const list=root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
  const filter=root.querySelector("[data-hw-review-filter]");
  const sort=root.querySelector("[data-hw-review-sort]");
  function applyReviewControls(){
    if(!list) return;
    const cards=[...list.querySelectorAll(".hw-review-card")];
    const fv=filter?filter.value:"all"; const sv=sort?sort.value:"helpful";
    cards.forEach(c=>{const score=Number(c.dataset.reviewScore||0);const written=c.dataset.reviewWritten==="1"; let vis=true; if(fv==="written") vis=written; if(fv==="positive") vis=score>=4; c.hidden=!vis;});
    const visible=cards.filter(c=>!c.hidden);
    visible.sort((a,b)=>{if(sv==="recent") return Number(b.dataset.reviewDate||0)-Number(a.dataset.reviewDate||0); if(sv==="rating") return Number(b.dataset.reviewScore||0)-Number(a.dataset.reviewScore||0); return Number(b.dataset.reviewHelpful||0)-Number(a.dataset.reviewHelpful||0);});
    visible.forEach(c=>list.appendChild(c));
  }
  if(filter) filter.addEventListener("change",applyReviewControls);
  if(sort) sort.addEventListener("change",applyReviewControls);
  applyReviewControls();
});
HWINLINE_POLISH_SCRIPT;
?>
</script>
        <?php
    }
}
