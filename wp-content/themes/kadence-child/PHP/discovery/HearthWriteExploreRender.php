<?php
/**
 * Explore PHP fallback HTML (filter chrome + grid).
 * Loaded only when React Explore is off (`?hw_ui=php` or HW_EXPLORE_REACT false).
 */
if (!defined('ABSPATH')) {
    exit;
}

function hw_explore_shortcode_php($atts = []) {
    hw_explore_enqueue_assets();
    $polish = hw_explore_polish_enabled();
    $lanes = hw_explore_suggested_lanes();
    ob_start(); ?>
    <div class="hw-explore-page hw-explore-outer hw-explore-page--simple" data-hw-explore data-hw-explore-mode="simple">
        <section class="hw-explore-shell">
            <header class="hw-explore-toolbar" aria-label="<?php echo esc_attr__('Search and discover', 'default'); ?>">
                <div class="hw-explore-toolbar__row">
                    <h1 class="hw-explore-title"><?php echo esc_html__('Explore', 'default'); ?></h1>
                    <div class="hw-explore-search-row">
                        <label class="hw-explore-keyword hw-explore-keyword--hero">
                            <span class="screen-reader-text"><?php echo esc_html__('Search stories', 'default'); ?></span>
                            <input type="search" class="hw-explore-keyword__input" data-hw-keyword placeholder="<?php echo esc_attr__('Search title, author, or trope…', 'default'); ?>" autocomplete="off" />
                        </label>
                        <button type="button" class="hw-explore-filters-btn" data-hw-open-filters aria-expanded="false" aria-controls="hw-explore-filters">
                            <?php echo esc_html__('Filters', 'default'); ?>
                            <span class="hw-explore-filters-btn__count" data-hw-filter-count hidden>0</span>
                        </button>
                        <button type="button" class="hw-explore-run-search" data-hw-run-search><?php echo esc_html__('Search', 'default'); ?></button>
                    </div>
                </div>
                <div class="hw-explore-suggest" data-hw-suggest-lanes>
                    <span class="screen-reader-text"><?php echo esc_html__('Suggested ranking lanes', 'default'); ?></span>
                    <div class="hw-explore-suggest__row" role="list">
                        <?php foreach ($lanes as $lane) :
                            $sort_key = sanitize_key((string) ($lane['sort'] ?? ''));
                            if ($sort_key === '') {
                                continue;
                            }
                            ?>
                            <button type="button" class="hw-explore-lane" role="listitem" data-hw-rank-lane="<?php echo esc_attr($sort_key); ?>">
                                <?php echo esc_html((string) ($lane['label'] ?? $sort_key)); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="hw-explore-suggest__meta">
                        <label class="hw-explore-top-sort">
                            <span class="hw-explore-top-sort__label"><?php echo esc_html__('Sort by', 'default'); ?></span>
                            <select class="hw-explore-select hw-explore-select--compact" data-hw-sort></select>
                        </label>
                        <label class="hw-explore-per-page">
                            <span class="hw-explore-per-page__label"><?php echo esc_html__('Per page', 'default'); ?></span>
                            <select class="hw-explore-select hw-explore-select--per-page" data-hw-per-page aria-label="<?php echo esc_attr__('Results per page', 'default'); ?>">
                                <option value="24" selected>24</option>
                                <option value="30">30</option>
                                <option value="36">36</option>
                                <option value="42">42</option>
                                <option value="48">48</option>
                            </select>
                        </label>
                    </div>
                </div>
            </header>
            <div class="hw-explore-layout">
                <main class="hw-explore-results-wrap">
                    <div class="hw-explore-chip-strip" aria-label="<?php echo esc_attr__('Active filters', 'default'); ?>">
                        <span class="hw-explore-chip-strip__lab"><?php echo esc_html__('Active', 'default'); ?></span>
                        <div class="hw-explore-active-chips" data-hw-active-chips></div>
                        <button type="button" class="hw-explore-edit-filters" data-hw-edit-filters hidden><?php echo esc_html__('Edit filters', 'default'); ?></button>
                        <button type="button" class="hw-explore-clear-all" data-hw-clear-all hidden><?php echo esc_html__('Clear all', 'default'); ?></button>
                    </div>
                    <div class="hw-explore-controls-bar">
                        <div class="hw-explore-count-line">
                            <strong data-hw-results-count>0</strong>
                            <span><?php echo esc_html__('results found', 'default'); ?></span>
                        </div>
                    </div>
                    <div class="hw-explore-loading" data-hw-loading hidden><?php echo esc_html__('Loading stories…', 'default'); ?></div>
                    <div class="hw-explore-results hw-home-card-grid" data-hw-results></div>
                    <div class="hw-explore-empty" data-hw-empty hidden>
                        <?php if ($polish) : ?>
                        <div class="hw-explore-empty__art" aria-hidden="true">
                            <svg viewBox="0 0 120 96" focusable="false" role="presentation">
                                <rect x="18" y="28" width="52" height="56" rx="4" fill="#8b1a1a" stroke="#d4a35a" stroke-width="1.2"/>
                                <rect x="22" y="32" width="44" height="6" rx="1" fill="#f6e3c9" opacity="0.85"/>
                                <rect x="50" y="36" width="38" height="48" rx="3" fill="#6b1414" stroke="#c4924a" stroke-width="1"/>
                                <path d="M8 84h104" stroke="#f97316" stroke-width="2" stroke-linecap="round" opacity="0.55"/>
                                <circle cx="96" cy="22" r="10" fill="#f97316" opacity="0.35"/>
                                <circle cx="96" cy="22" r="5" fill="#fde68a" opacity="0.7"/>
                            </svg>
                        </div>
                        <?php endif; ?>
                        <p><?php echo esc_html__('No stories match your filters', 'default'); ?></p>
                        <?php if ($polish) : ?>
                        <p class="hw-explore-empty__hint"><?php echo esc_html__('Try removing a tag or widening length.', 'default'); ?></p>
                        <?php endif; ?>
                        <button type="button" class="hw-home-btn hw-home-btn-small" data-hw-reset><?php echo esc_html__('Reset filters', 'default'); ?></button>
                    </div>
                    <nav class="hw-explore-pagination" data-hw-pagination aria-label="<?php echo esc_attr__('Results pages', 'default'); ?>" hidden></nav>
                </main>
            </div>
        </section>
        <div class="hw-explore-filters-modal" data-hw-filters-modal hidden>
            <div class="hw-explore-filters-modal__backdrop" data-hw-filters-backdrop></div>
            <div
                class="hw-explore-filters-modal__panel"
                id="hw-explore-filters"
                data-hw-filter-sidebar
                role="dialog"
                aria-modal="true"
                aria-labelledby="hw-explore-filters-title"
                aria-hidden="true"
            >
                <header class="hw-explore-filters-modal__head">
                    <div>
                        <h2 id="hw-explore-filters-title" class="hw-explore-filters-title"><?php echo esc_html__('Refine search', 'default'); ?></h2>
                        <p class="hw-explore-filters-subtitle"><?php echo esc_html__('Narrow by genre, tags, length, rating, and update pace.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-sidebar-head__actions">
                        <button type="button" class="hw-explore-reset-all" data-hw-reset><?php echo esc_html__('Reset all', 'default'); ?></button>
                        <button type="button" class="hw-explore-filters-close" data-hw-close-filters aria-label="<?php echo esc_attr__('Close filters', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-filters-modal__body hw-explore-sidebar-sections">
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/><circle cx="9" cy="7" r="2.1" fill="currentColor"/><circle cx="15" cy="12" r="2.1" fill="currentColor"/><circle cx="11" cy="17" r="2.1" fill="currentColor"/></svg></span><?php echo esc_html__('Basics', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-group">
                            <div class="hw-explore-filter-label"><?php echo esc_html__('Genre', 'default'); ?></div>
                            <button type="button" class="hw-explore-tags-open hw-explore-tags-open--genre" data-hw-open-genres><?php echo esc_html__('Select Genres', 'default'); ?></button>
                            <div class="hw-explore-tag-preview" data-hw-genre-preview></div>
                        </div>
                        <div class="hw-explore-story-category" data-hw-story-category></div>
                        <div data-hw-status-pills></div>
                        <div class="hw-explore-length">
                            <div class="hw-explore-filter-label"><?php echo esc_html__('Length', 'default'); ?></div>
                            <div class="hw-explore-length-btns" role="group" aria-label="<?php echo esc_attr__('Story length', 'default'); ?>">
                                <button type="button" class="hw-explore-pill hw-explore-pill--length is-active" data-hw-length="" aria-pressed="true"><?php echo esc_html__('Any', 'default'); ?></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="short" aria-pressed="false"><span class="hw-explore-len__t"><?php echo esc_html__('Short', 'default'); ?></span><span class="hw-explore-len__s">&lt;50k</span></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="medium" aria-pressed="false"><span class="hw-explore-len__t"><?php echo esc_html__('Medium', 'default'); ?></span><span class="hw-explore-len__s">50k–200k</span></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="long" aria-pressed="false"><span class="hw-explore-len__t"><?php echo esc_html__('Long', 'default'); ?></span><span class="hw-explore-len__s">200k+</span></button>
                            </div>
                            <p class="hw-explore-filter-preview" data-hw-length-preview><?php echo esc_html__('Any length', 'default'); ?></p>
                        </div>
                    </div>
                    <button type="button" class="hw-explore-advanced-toggle" data-hw-toggle-advanced aria-expanded="false"><?php echo esc_html__('Show advanced filters', 'default'); ?></button>
                    <div class="hw-explore-advanced-panel" data-hw-advanced-filters hidden>
                    <div class="hw-explore-filter-block hw-explore-filter-block--advanced">
                        <h3><span class="hw-explore-section-title"><?php echo esc_html__('Quality', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-label hw-explore-filter-label--split">
                            <span><?php echo esc_html__('Minimum Rating', 'default'); ?></span>
                            <span class="hw-explore-inline-edit" data-hw-rating-edit contenteditable="true" spellcheck="false">Any</span>
                        </div>
                        <div class="hw-explore-rating-row">
                            <div class="hw-explore-stars" data-hw-stars-display aria-hidden="true">
                                <span class="hw-explore-stars__track">★★★★★</span>
                                <span class="hw-explore-stars__fill" data-hw-stars-fill>★★★★★</span>
                            </div>
                            <div class="hw-explore-slider">
                            <input type="range" class="hw-explore-range hw-explore-range--rating" min="0" max="5" step="0.1" value="0" data-hw-rating-slider>
                            </div>
                        </div>
                    </div>
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M12 8v4l2.8 2.2"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M18.6 6.7l1.9-1.9"/></svg></span><?php echo esc_html__('Update Frequency', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-label hw-explore-filter-label--split">
                            <span><?php echo esc_html__('Minimum Updates / Week', 'default'); ?></span>
                            <span class="hw-explore-inline-edit" data-hw-updates-edit contenteditable="true" spellcheck="false">Any</span>
                        </div>
                        <div class="hw-explore-upd-row">
                            <div class="hw-explore-slider hw-explore-slider--wide">
                            <input type="range" class="hw-explore-range hw-explore-range--updates" min="0" max="14" step="1" value="0" data-hw-updates-slider aria-valuemin="0" aria-valuemax="14">
                            </div>
                        </div>
                        <div data-hw-mechanic-wrap hidden></div>
                    </div>
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M3 12.8V5.8A2.8 2.8 0 0 1 5.8 3h7l8.2 8.2a2.4 2.4 0 0 1 0 3.4l-6.4 6.4a2.4 2.4 0 0 1-3.4 0z"/><circle cx="8.2" cy="8.2" r="1.3" fill="currentColor"/></svg></span><?php echo esc_html__('Tags', 'default'); ?></span></h3>
                        <button type="button" class="hw-explore-tags-open" data-hw-open-tags><?php echo esc_html__('Open Tag Filters', 'default'); ?></button>
                        <div class="hw-explore-tag-preview" data-hw-tag-preview></div>
                    </div>
                    </div>
                </div>
                <footer class="hw-explore-filters-modal__foot hw-explore-sidebar-cta">
                    <button type="button" class="hw-home-btn hw-explore-search-btn" data-hw-search-stories><?php echo esc_html__('Apply filters', 'default'); ?></button>
                    <p class="hw-explore-sidebar-foot" aria-live="polite">
                        <strong data-hw-results-count-sidebar>0</strong>
                        <span><?php echo esc_html__('results match', 'default'); ?></span>
                    </p>
                </footer>
            </div>
        </div>
        <div class="hw-explore-tags-modal" data-hw-tags-modal hidden>
            <div class="hw-explore-tags-modal__backdrop" data-hw-close-tags></div>
            <div class="hw-explore-tags-modal__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Tag Filters', 'default'); ?>">
                <header class="hw-explore-tags-modal__head">
                    <div>
                        <h3><?php echo esc_html__('Tag Filters', 'default'); ?></h3>
                        <p class="hw-explore-tags-subtitle"><?php echo esc_html__('Browse and select tags to find stories that match your taste.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-tags-modal__head-actions">
                        <div class="hw-explore-match-toggle" role="group" aria-label="<?php echo esc_attr__('Tag match mode', 'default'); ?>" title="<?php echo esc_attr__('OR = match at least one selected item. AND = match all selected items.', 'default'); ?>">
                            <button type="button" class="is-active" data-hw-tag-match="any"><?php echo esc_html__('OR', 'default'); ?></button>
                            <button type="button" data-hw-tag-match="all"><?php echo esc_html__('AND', 'default'); ?></button>
                        </div>
                        <input type="search" class="hw-explore-tags-search" data-hw-tags-search placeholder="<?php echo esc_attr__('Search tags…', 'default'); ?>">
                        <button type="button" class="hw-explore-tags-btn" data-hw-clear-tags><?php echo esc_html__('Clear all', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-modal__close" data-hw-close-tags aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-tags-modal__body hw-explore-tags-modal__body--split">
                    <aside class="hw-explore-tags-nav">
                        <div class="hw-explore-tags-nav-head">
                            <strong data-hw-tags-count>0</strong>
                            <span><?php echo esc_html__('Tags Selected', 'default'); ?></span>
                        </div>
                        <p class="hw-explore-tags-nav-help"><?php echo esc_html__('Choose categories, then select tags on the right.', 'default'); ?></p>
                        <button type="button" class="hw-explore-tags-nav-item is-active" data-hw-tags-jump="all"><?php echo esc_html__('All Tags', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="trope"><?php echo esc_html__('Tropes', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="setting"><?php echo esc_html__('Setting', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="protagonist"><?php echo esc_html__('Protagonist', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="theme"><?php echo esc_html__('Themes', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="tone"><?php echo esc_html__('Tone / Mood', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="narrative_style"><?php echo esc_html__('Narrative Style', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="content_flag"><?php echo esc_html__('Content Flags', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="mechanic"><?php echo esc_html__('Story Systems', 'default'); ?></button>
                    </aside>
                    <div class="hw-explore-tags-main">
                        <section class="hw-explore-tags-section" data-hw-tags-section="trope"><h4><?php echo esc_html__('Tropes', 'default'); ?></h4><div data-hw-filter-group="trope"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="setting"><h4><?php echo esc_html__('Setting', 'default'); ?></h4><div data-hw-filter-group="setting"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="protagonist"><h4><?php echo esc_html__('Protagonist', 'default'); ?></h4><div data-hw-filter-group="protagonist"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="theme"><h4><?php echo esc_html__('Themes', 'default'); ?></h4><div data-hw-filter-group="theme"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="tone"><h4><?php echo esc_html__('Tone / Mood', 'default'); ?></h4><div data-hw-filter-group="tone"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="narrative_style"><h4><?php echo esc_html__('Narrative Style', 'default'); ?></h4><div data-hw-filter-group="narrative_style"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="content_flag"><h4><?php echo esc_html__('Content Flags', 'default'); ?></h4><div data-hw-filter-group="content_flag"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="mechanic"><h4><?php echo esc_html__('Story Systems', 'default'); ?></h4><div data-hw-filter-group="mechanic"></div></section>
                    </div>
                </div>
                <footer class="hw-explore-tags-modal__foot">
                    <div class="hw-explore-tags-selected" data-hw-tags-selected></div>
                    <div class="hw-explore-tags-footer-actions">
                        <button type="button" class="hw-explore-tags-btn" data-hw-close-tags><?php echo esc_html__('Cancel', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-btn hw-explore-tags-btn--primary" data-hw-apply-tags><?php echo esc_html__('Apply Tags', 'default'); ?></button>
                    </div>
                </footer>
            </div>
        </div>
        <div class="hw-explore-tags-modal hw-explore-tags-modal--genre" data-hw-genres-modal hidden>
            <div class="hw-explore-tags-modal__backdrop" data-hw-close-genres></div>
            <div class="hw-explore-tags-modal__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Select Genres', 'default'); ?>">
                <header class="hw-explore-tags-modal__head">
                    <div>
                        <h3><?php echo esc_html__('Select Genres', 'default'); ?></h3>
                        <p class="hw-explore-tags-subtitle"><?php echo esc_html__('Pick one or more genres to shape your explore feed.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-tags-modal__head-actions">
                        <div class="hw-explore-match-toggle" role="group" aria-label="<?php echo esc_attr__('Genre match mode', 'default'); ?>" title="<?php echo esc_attr__('OR = match at least one selected item. AND = match all selected items.', 'default'); ?>">
                            <button type="button" class="is-active" data-hw-genre-match="any"><?php echo esc_html__('OR', 'default'); ?></button>
                            <button type="button" data-hw-genre-match="all"><?php echo esc_html__('AND', 'default'); ?></button>
                        </div>
                        <input type="search" class="hw-explore-tags-search" data-hw-genres-search placeholder="<?php echo esc_attr__('Search genres…', 'default'); ?>">
                        <button type="button" class="hw-explore-tags-btn" data-hw-clear-genres><?php echo esc_html__('Clear all', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-modal__close" data-hw-close-genres aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-tags-modal__body">
                    <details open><summary><?php echo esc_html__('Genres', 'default'); ?></summary><div data-hw-filter-group="genre"></div></details>
                </div>
                <footer class="hw-explore-tags-modal__foot">
                    <div class="hw-explore-tags-selected" data-hw-genres-selected></div>
                    <button type="button" class="hw-explore-tags-btn hw-explore-tags-btn--primary" data-hw-apply-genres><?php echo esc_html__('Apply Genres', 'default'); ?></button>
                </footer>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
