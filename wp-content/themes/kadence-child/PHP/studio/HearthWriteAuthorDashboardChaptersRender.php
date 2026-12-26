<?php
/**
 * Chapter studio panel markup — studio layout aligned to chapter editor reference.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_chapters_status_label')) {
    function hw_ad_chapters_status_label($status) {
        $status = sanitize_key((string) $status);
        if ($status === 'publish') {
            return __('Live', 'default');
        }
        if ($status === 'future') {
            return __('Scheduled', 'default');
        }
        return __('Draft', 'default');
    }
}

if (!function_exists('hw_author_dashboard_render_chapters')) {
    function hw_author_dashboard_render_chapters($user_id) {
        $user_id = (int) $user_id;
        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only story selection query param; ownership checked below.
        $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        if ($story_id > 0 && !in_array($story_id, $story_ids, true) && !current_user_can('edit_post', $story_id)) {
            $story_id = 0;
        }

        $chapters = $story_id > 0 && function_exists('hw_ad_chapter_list_for_story')
            ? hw_ad_chapter_list_for_story($story_id)
            : [];
        $health = $story_id > 0 && function_exists('hw_publish_gate_story')
            ? hw_publish_gate_story($story_id)
            : null;

        $manage_url = $story_id > 0 && function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('manage', ['story_id' => $story_id])
            : '';
        $stories_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('stories')
            : home_url('/studio/?hw_dashboard=stories');

        $published = 0;
        $drafts = 0;
        $scheduled = 0;
        foreach ($chapters as $ch) {
            $st = (string) ($ch['status'] ?? '');
            if ($st === 'publish') {
                $published++;
            } elseif ($st === 'future') {
                $scheduled++;
            } else {
                $drafts++;
            }
        }
        $health_ok = is_array($health) && empty($health['blockers']) && empty($health['warnings']);

        ob_start();
        ?>
        <section class="hw-ad-chapters" data-hw-ad-chapters data-story-id="<?php echo esc_attr((string) $story_id); ?>">
            <header class="hw-ad-chapters__header">
                <div class="hw-ad-chapters__header-copy">
                    <h1><?php esc_html_e('Chapters', 'default'); ?></h1>
                    <p class="hw-ad-chapters__lede"><?php esc_html_e('Create, schedule, and reorder chapters for this story.', 'default'); ?></p>
                    <?php if ($story_id > 0) : ?>
                        <p class="hw-ad-chapters__story-label" data-hw-ad-chapters-crumb>
                            <strong><?php echo esc_html(get_the_title($story_id)); ?></strong>
                            <span aria-hidden="true">·</span>
                            <?php if ($manage_url !== '') : ?>
                                <a href="<?php echo esc_url($manage_url); ?>"><?php esc_html_e('Manage story', 'default'); ?></a>
                                <span aria-hidden="true">·</span>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('Back to Stories', 'default'); ?></a>
                        </p>
                    <?php endif; ?>
                </div>
                <?php if ($story_id > 0) : ?>
                    <ul class="hw-ad-chapters__pulse" aria-label="<?php esc_attr_e('Chapter counts', 'default'); ?>" data-hw-ad-chapters-pulse>
                        <li>
                            <strong data-hw-ad-pulse="total"><?php echo esc_html(number_format_i18n(count($chapters))); ?></strong>
                            <span><?php esc_html_e('Total', 'default'); ?></span>
                        </li>
                        <li class="hw-ad-chapters__pulse-item--live">
                            <strong data-hw-ad-pulse="live"><?php echo esc_html(number_format_i18n($published)); ?></strong>
                            <span><?php esc_html_e('Live', 'default'); ?></span>
                        </li>
                        <li class="hw-ad-chapters__pulse-item--scheduled">
                            <strong data-hw-ad-pulse="scheduled"><?php echo esc_html(number_format_i18n($scheduled)); ?></strong>
                            <span><?php esc_html_e('Scheduled', 'default'); ?></span>
                        </li>
                        <li class="hw-ad-chapters__pulse-item--drafts">
                            <strong data-hw-ad-pulse="drafts"><?php echo esc_html(number_format_i18n($drafts)); ?></strong>
                            <span><?php esc_html_e('Drafts', 'default'); ?></span>
                        </li>
                    </ul>
                <?php endif; ?>
            </header>

            <?php
            if ($story_id > 0 && function_exists('hw_story_trust_ownership_banner') && function_exists('hw_story_is_import') && hw_story_is_import($story_id)) {
                echo hw_story_trust_ownership_banner($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>

            <?php if ($health) : ?>
                <div class="hw-ad-chapters__health<?php echo $health_ok ? ' is-ready' : ' is-attention'; ?>" role="status">
                    <div class="hw-ad-chapters__health-copy">
                        <strong><?php esc_html_e('Publishing checklist', 'default'); ?></strong>
                        <?php if (!empty($health['blockers'])) : ?>
                            <ul><?php foreach ($health['blockers'] as $b) : ?><li><?php echo esc_html($b); ?></li><?php endforeach; ?></ul>
                        <?php elseif (!empty($health['warnings'])) : ?>
                            <ul><?php foreach ($health['warnings'] as $w) : ?><li><?php echo esc_html($w); ?></li><?php endforeach; ?></ul>
                        <?php else : ?>
                            <p><?php esc_html_e('Story looks ready to promote.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php
            if ($story_id > 0 && function_exists('hw_author_dashboard_support_field_html')) {
                echo '<div class="hw-ad-chapters__support">';
                echo hw_author_dashboard_support_field_html($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo '</div>';
            }
            ?>

            <?php if ($story_id <= 0) : ?>
                <div class="hw-ad-chapters__empty">
                    <p><?php esc_html_e('Open a story from your library to manage and schedule its chapters.', 'default'); ?></p>
                    <p>
                        <a class="hw-ad-chapters__back" href="<?php echo esc_url($stories_url); ?>">
                            <?php esc_html_e('Go to Stories', 'default'); ?>
                        </a>
                    </p>
                </div>
            <?php else : ?>
                <div class="hw-ad-chapters__layout">
                    <aside class="hw-ad-chapters__rail">
                        <div class="hw-ad-chapters__rail-head">
                            <h2><?php esc_html_e('Story structure', 'default'); ?></h2>
                            <div class="hw-ad-chapters__rail-actions">
                                <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--ghost" data-hw-ad-volume-new>
                                    <?php esc_html_e('+ Volume', 'default'); ?>
                                </button>
                                <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--ghost" data-hw-ad-chapter-import-open>
                                    <?php esc_html_e('Import', 'default'); ?>
                                </button>
                                <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--primary" data-hw-ad-chapter-new>
                                    <?php esc_html_e('+ Chapter', 'default'); ?>
                                </button>
                            </div>
                        </div>
                        <div class="hw-ad-chapters__rail-tools">
                            <label class="hw-ad-chapters__search">
                                <span class="screen-reader-text"><?php esc_html_e('Search chapters', 'default'); ?></span>
                                <input type="search" data-hw-ad-chapter-search placeholder="<?php esc_attr_e('Search chapters', 'default'); ?>" autocomplete="off" />
                            </label>
                        </div>
                        <div class="hw-ad-chapters__structure" data-hw-ad-structure-rail>
                            <ol class="hw-ad-chapters__list hw-ad-chapters__list--flat" data-hw-ad-chapter-list>
                                <?php if (!$chapters) : ?>
                                    <li class="hw-ad-chapters__list-empty"><?php esc_html_e('No chapters yet — create or import your first.', 'default'); ?></li>
                                <?php endif; ?>
                                <?php foreach ($chapters as $ch) :
                                    $st = (string) ($ch['status'] ?? 'draft');
                                    $created = !empty($ch['created']) ? (string) $ch['created'] : '';
                                    ?>
                                    <li class="hw-ad-chapters__item" data-id="<?php echo esc_attr((string) $ch['id']); ?>" data-volume-id="<?php echo esc_attr((string) ($ch['volume_id'] ?? 0)); ?>" data-arc-id="<?php echo esc_attr((string) ($ch['arc_id'] ?? 0)); ?>" draggable="true">
                                        <span class="hw-ad-chapters__drag" aria-hidden="true" title="<?php esc_attr_e('Drag to reorder', 'default'); ?>">⋮⋮</span>
                                        <span class="hw-ad-chapters__num">CH <?php echo esc_html((string) ($ch['chapter_number'] ?? '')); ?></span>
                                        <button type="button" class="hw-ad-chapters__pick" data-hw-ad-chapter-pick="<?php echo esc_attr((string) $ch['id']); ?>">
                                            <span class="hw-ad-chapters__pick-title"><?php echo esc_html($ch['title']); ?></span>
                                            <span class="hw-ad-chapters__pick-meta">
                                                <em class="hw-ad-chapters__pick-status hw-ad-chapters__pick-status--<?php echo esc_attr(sanitize_key($st)); ?>"><?php echo esc_html(hw_ad_chapters_status_label($st)); ?></em>
                                                <?php if ($created !== '') : ?>
                                                    <span class="hw-ad-chapters__pick-date"><?php echo esc_html(sprintf(__('Created %s', 'default'), $created)); ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </button>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                        <p class="hw-ad-chapters__rail-note"><?php esc_html_e('Drag chapters to reorder · drop on an arc to assign', 'default'); ?></p>
                        <button type="button" class="hw-ad-chapters__reorder" data-hw-ad-chapter-reorder hidden><?php esc_html_e('Save list order', 'default'); ?></button>
                    </aside>

                    <div class="hw-ad-chapters__main-col">
                    <form class="hw-ad-chapters__form" data-hw-ad-chapter-form>
                        <div class="hw-ad-chapters__form-head">
                            <div class="hw-ad-chapters__form-current">
                                <p class="hw-ad-chapters__current-label" data-hw-ad-chapter-current>
                                    <?php esc_html_e('Current: New chapter', 'default'); ?>
                                </p>
                                <p class="hw-ad-chapters__order-hint" data-hw-ad-chapter-order-hint>
                                    <?php esc_html_e('Chapter number follows list order — drag to renumber.', 'default'); ?>
                                </p>
                            </div>
                            <div class="hw-ad-chapters__form-toolbar">
                                <div class="hw-ad-chapters__status-pills" role="group" aria-label="<?php esc_attr_e('Chapter status', 'default'); ?>">
                                    <button type="button" class="hw-ad-chapters__pill is-active" data-hw-ad-status-pill="draft"><?php esc_html_e('Draft', 'default'); ?></button>
                                    <button type="button" class="hw-ad-chapters__pill" data-hw-ad-status-pill="publish"><?php esc_html_e('Live', 'default'); ?></button>
                                    <button type="button" class="hw-ad-chapters__pill" data-hw-ad-status-pill="future"><?php esc_html_e('Schedule', 'default'); ?></button>
                                </div>
                                <div class="hw-ad-chapters__schedule-panel" data-hw-ad-schedule-panel hidden>
                                    <label class="hw-ad-chapters__schedule-field">
                                        <span><?php esc_html_e('Date', 'default'); ?></span>
                                        <input type="date" data-hw-ad-chapter-date />
                                    </label>
                                    <label class="hw-ad-chapters__schedule-field">
                                        <span><?php esc_html_e('Time', 'default'); ?></span>
                                        <input type="time" data-hw-ad-chapter-time />
                                    </label>
                                </div>
                                <input type="hidden" name="status" value="draft" data-hw-ad-chapter-status />
                                <input type="hidden" name="schedule" value="" data-hw-ad-chapter-schedule />
                                <button type="submit" class="hw-ad-chapters__btn hw-ad-chapters__btn--primary" data-hw-ad-chapter-publish>
                                    <?php esc_html_e('Publish Changes', 'default'); ?>
                                </button>
                                <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-chapter-draft>
                                    <?php esc_html_e('Save Draft', 'default'); ?>
                                </button>
                                <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--icon" data-hw-ad-chapter-delete aria-label="<?php esc_attr_e('Trash chapter', 'default'); ?>" title="<?php esc_attr_e('Trash', 'default'); ?>">
                                    ⌫
                                </button>
                            </div>
                        </div>

                        <input type="hidden" name="chapter_id" value="0" data-hw-ad-chapter-id />
                        <input type="hidden" name="chapter_number" value="" data-hw-ad-chapter-number />

                        <div class="hw-ad-chapters__title-row">
                            <span class="hw-ad-chapters__ch-badge" data-hw-ad-chapter-current-num aria-live="polite">CH —</span>
                            <label class="hw-ad-chapters__field hw-ad-chapters__field--title">
                                <span><?php esc_html_e('Title', 'default'); ?></span>
                                <input type="text" name="title" data-hw-ad-chapter-title required placeholder="<?php esc_attr_e('Chapter title', 'default'); ?>" />
                            </label>
                        </div>

                        <div class="hw-ad-chapters__structure-fields">
                            <label class="hw-ad-chapters__field">
                                <span><?php esc_html_e('Volume', 'default'); ?></span>
                                <select data-hw-ad-chapter-volume>
                                    <option value="0"><?php esc_html_e('Uncollected', 'default'); ?></option>
                                </select>
                            </label>
                            <label class="hw-ad-chapters__field">
                                <span><?php esc_html_e('Arc', 'default'); ?></span>
                                <select data-hw-ad-chapter-arc disabled>
                                    <option value="0"><?php esc_html_e('No arc', 'default'); ?></option>
                                </select>
                            </label>
                        </div>

                        <div class="hw-ad-chapters__body-wrap">
                            <div class="hw-ad-chapters__body-meta">
                                <span><?php esc_html_e('Body', 'default'); ?></span>
                                <span class="hw-ad-chapters__wordcount" data-hw-ad-chapter-words>0 words</span>
                            </div>
                            <textarea name="content" rows="16" data-hw-ad-chapter-content placeholder="<?php esc_attr_e('Write the chapter…', 'default'); ?>"></textarea>
                        </div>

                        <div class="hw-ad-chapters__actions">
                            <button type="submit" class="hw-ad-chapters__btn hw-ad-chapters__btn--primary"><?php esc_html_e('Save chapter', 'default'); ?></button>
                            <button type="button" class="hw-ad-chapters__btn" data-hw-ad-chapter-new><?php esc_html_e('New chapter', 'default'); ?></button>
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--danger" data-hw-ad-chapter-delete><?php esc_html_e('Trash', 'default'); ?></button>
                        </div>
                        <p class="hw-ad-chapters__msg" data-hw-ad-chapter-msg hidden></p>
                    </form>
                    <?php if (function_exists('hw_creator_ui_chapter_tools_panel')) { echo hw_creator_ui_chapter_tools_panel((int) $story_id, (int) $user_id); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
                    </div>
                </div>

                <div class="hw-ad-chapters__import" data-hw-ad-chapter-import hidden>
                    <div class="hw-ad-chapters__import-dialog" role="dialog" aria-modal="true" aria-labelledby="hw-ad-chapter-import-title">
                        <header class="hw-ad-chapters__import-head">
                            <h2 id="hw-ad-chapter-import-title"><?php esc_html_e('Import chapters', 'default'); ?></h2>
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-chapter-import-close><?php esc_html_e('Close', 'default'); ?></button>
                        </header>
                        <p class="hw-ad-chapters__import-copy">
                            <?php esc_html_e('Paste story text, upload a file, or paste a story URL (Royal Road, AO3, Wattpad, and other certified adapters). Detected chapters are added as drafts.', 'default'); ?>
                        </p>
                        <ul class="hw-ad-chapters__import-tips">
                            <li><?php esc_html_e('Title: a heading like “Chapter 1”, “Chapter 1: The Storm”, or “# Title”.', 'default'); ?></li>
                            <li><?php esc_html_e('Body: everything after that heading until the next chapter heading.', 'default'); ?></li>
                            <li><?php esc_html_e('URL: dedicated adapters for major platforms; Patreon needs export/paste; unknown sites are best-effort.', 'default'); ?></li>
                        </ul>
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Paste text', 'default'); ?></span>
                            <textarea rows="10" data-hw-ad-chapter-import-paste placeholder="<?php esc_attr_e("Chapter 1: The Beginning\n\nOnce upon a time…\n\n***\n\nChapter 2: The Road\n\nThree days later…", 'default'); ?>"></textarea>
                        </label>
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Or upload a file', 'default'); ?></span>
                            <input type="file" accept=".docx,.epub,.odt,.rtf,.html,.htm,.txt,.md,text/plain" data-hw-ad-chapter-import-file />
                        </label>
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Or import from URL', 'default'); ?></span>
                            <input type="url" data-hw-ad-chapter-import-url placeholder="https://www.royalroad.com/fiction/…" />
                        </label>
                        <p class="hw-ad-chapters__import-progress" data-hw-ad-chapter-import-progress hidden></p>
                        <div class="hw-ad-chapters__import-preview" data-hw-ad-chapter-import-preview hidden>
                            <p data-hw-ad-chapter-import-summary></p>
                            <ul data-hw-ad-chapter-import-list></ul>
                        </div>
                        <div class="hw-ad-chapters__import-actions">
                            <button type="button" class="hw-ad-chapters__btn" data-hw-ad-chapter-import-parse><?php esc_html_e('Detect chapters', 'default'); ?></button>
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--primary" data-hw-ad-chapter-import-commit disabled><?php esc_html_e('Add as drafts', 'default'); ?></button>
                        </div>
                        <p class="hw-ad-chapters__msg" data-hw-ad-chapter-import-msg hidden></p>
                    </div>
                </div>

                <div class="hw-ad-chapters__structure-modal" data-hw-ad-structure-modal hidden>
                    <div class="hw-ad-chapters__import-dialog" role="dialog" aria-modal="true" aria-labelledby="hw-ad-structure-modal-title">
                        <header class="hw-ad-chapters__import-head">
                            <h2 id="hw-ad-structure-modal-title" data-hw-ad-structure-modal-title><?php esc_html_e('Edit structure', 'default'); ?></h2>
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-structure-modal-close><?php esc_html_e('Close', 'default'); ?></button>
                        </header>
                        <input type="hidden" data-hw-ad-structure-kind value="" />
                        <input type="hidden" data-hw-ad-structure-id value="0" />
                        <input type="hidden" data-hw-ad-structure-volume-id value="0" />
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Title', 'default'); ?></span>
                            <input type="text" data-hw-ad-structure-title required />
                        </label>
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Number', 'default'); ?></span>
                            <input type="number" min="1" step="1" data-hw-ad-structure-number value="1" />
                        </label>
                        <label class="hw-ad-chapters__field">
                            <span><?php esc_html_e('Description', 'default'); ?></span>
                            <textarea rows="3" data-hw-ad-structure-description placeholder="<?php esc_attr_e('Optional blurb for readers', 'default'); ?>"></textarea>
                        </label>
                        <div class="hw-ad-chapters__import-actions">
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--danger" data-hw-ad-structure-delete hidden><?php esc_html_e('Delete', 'default'); ?></button>
                            <button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--primary" data-hw-ad-structure-save><?php esc_html_e('Save', 'default'); ?></button>
                        </div>
                        <p class="hw-ad-chapters__msg" data-hw-ad-structure-msg hidden></p>
                    </div>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
