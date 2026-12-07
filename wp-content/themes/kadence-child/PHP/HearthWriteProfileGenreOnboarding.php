<?php
/**
 * Reader genre onboarding: stored preferences, the force-preview escape hatch,
 * and the first-run genre picker modal.
 *
 * Split out of HearthWriteProfile.php.
 *
 * @see docs/module-split-plan-phase2.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_reader_genre_prefs')) {
    function hw_profile_reader_genre_prefs($user_id) {
        $raw = get_user_meta((int) $user_id, 'hw_reader_genre_prefs', true);
        return is_array($raw) ? array_values(array_filter(array_map('sanitize_key', $raw))) : [];
    }
}

if (!function_exists('hw_profile_genre_onboarding_force_preview')) {
    /**
     * Allow self-profile genre onboarding preview (?hw_genre_onboard=1) after prefs are saved.
     */
    function hw_profile_genre_onboarding_force_preview($user_id = 0) {
        if ((int) get_current_user_id() !== (int) $user_id || (int) $user_id <= 0) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable self-preview query argument.
        if (!isset($_GET['hw_genre_onboard'])) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable self-preview query argument.
        $flag = sanitize_key(wp_unslash((string) $_GET['hw_genre_onboard']));
        return $flag === '1' || $flag === 'preview';
    }
}

if (!function_exists('hw_profile_render_genre_onboarding')) {
    function hw_profile_render_genre_onboarding($user_id) {
        if ((int) get_current_user_id() !== (int) $user_id) {
            return '';
        }
        $saved = hw_profile_reader_genre_prefs($user_id);
        $force = hw_profile_genre_onboarding_force_preview($user_id);
        $has_saved = is_array($saved) && count($saved) > 0;
        $auto_open = !$has_saved || $force;
        $terms = function_exists('hw_homepage_genre_entry_tiles') ? hw_homepage_genre_entry_tiles(12) : [];
        if (!$terms && function_exists('hw_collections_genre_slugs_ordered')) {
            $explore = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('explore', '/explore/')
                : home_url('/explore/');
            foreach (hw_collections_genre_slugs_ordered() as $bucket) {
                $terms[] = [
                    'slug' => sanitize_key((string) $bucket),
                    'bucket' => sanitize_key((string) $bucket),
                    'name' => function_exists('hw_collections_genre_label')
                        ? hw_collections_genre_label($bucket)
                        : ucwords(str_replace('_', ' ', (string) $bucket)),
                    'url' => add_query_arg('genre', sanitize_key((string) $bucket), $explore),
                    'count' => 0,
                    'icon' => function_exists('hw_collections_genre_icon_name')
                        ? hw_collections_genre_icon_name($bucket)
                        : 'book',
                ];
            }
        }
        if (!$terms) {
            return '';
        }
        $writers = [];
        if (function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled() && function_exists('hw_social_profile_state')) {
            $story_ids = get_posts([
                'post_type' => 'story',
                'post_status' => 'publish',
                'numberposts' => 24,
                'orderby' => 'modified',
                'order' => 'DESC',
                'fields' => 'ids',
                'author__not_in' => [$user_id],
            ]);
            $seen = [];
            foreach ($story_ids as $story_id) {
                $writer_id = (int) get_post_field('post_author', $story_id);
                if ($writer_id <= 0 || isset($seen[$writer_id])) {
                    continue;
                }
                $seen[$writer_id] = true;
                $state = hw_social_profile_state($writer_id, $user_id);
                if (empty($state['visible']) || !empty($state['blocked_by_viewer']) || !empty($state['blocked_by_profile'])) {
                    continue;
                }
                $writer = get_userdata($writer_id);
                if ($writer) {
                    $writers[] = ['user' => $writer, 'state' => $state];
                }
                if (count($writers) >= 8) {
                    break;
                }
            }
        }
        $reader_key = 'user_' . absint($user_id);
        $shelves = function_exists('hw_library_shelf_groups') ? hw_library_shelf_groups($reader_key) : [];
        $explore_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('explore', '/explore/')
            : home_url('/explore/');
        $library_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('library', '/library/')
            : home_url('/library/');
        $nonce = wp_create_nonce('hw_story_nonce');
        $render_genre_tile = static function ($t, $decorative = false) use ($saved) {
            $bucket = sanitize_html_class((string) ($t['bucket'] ?? $t['slug'] ?? ''));
            $icon = (string) ($t['icon'] ?? 'book');
            $slug = (string) ($t['slug'] ?? '');
            $is_selected = $slug !== '' && is_array($saved) && in_array($slug, $saved, true);
            $icon_html = function_exists('hw_icon') ? hw_icon($icon, 'hw-profile-genre-onboard__hw-icon') : '';
            $dec_attr = $decorative ? ' data-hw-genre-decorative="1" aria-hidden="true" tabindex="-1"' : '';
            ?>
            <button
                type="button"
                class="hw-profile-genre-onboard__tile hw-profile-genre-onboard__tile--<?php echo esc_attr($bucket); ?><?php echo $is_selected ? ' is-selected' : ''; ?>"
                data-hw-genre-tile
                data-genre="<?php echo esc_attr($slug); ?>"
                aria-pressed="<?php echo $is_selected ? 'true' : 'false'; ?>"
                <?php echo $dec_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            >
                <span class="hw-profile-genre-onboard__icon" aria-hidden="true"><?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span class="hw-profile-genre-onboard__name"><?php echo esc_html((string) ($t['name'] ?? '')); ?></span>
                <span class="hw-profile-genre-onboard__check" aria-hidden="true"></span>
            </button>
            <?php
        };
        ob_start(); ?>
        <div
            class="hw-profile__genre-onboard-backdrop"
            data-hw-genre-onboard-backdrop
            <?php echo $auto_open ? '' : 'hidden'; ?>
        ></div>
        <aside
            id="hw-genre-onboard"
            class="hw-profile__genre-onboard-modal<?php echo $has_saved ? ' hw-profile-genre-onboard--preview' : ''; ?>"
            data-hw-genre-onboard-modal
            data-hw-genre-auto-open="<?php echo $auto_open ? '1' : '0'; ?>"
            role="dialog"
            aria-modal="true"
            aria-labelledby="hw-genre-onboard-title"
            <?php echo $auto_open ? '' : 'hidden'; ?>
        >
            <div class="hw-profile__genre-onboard-shell">
                <header class="hw-profile__genre-onboard-header">
                    <div>
                        <p class="hw-profile-genre-onboard__kicker"><?php esc_html_e('Reader onboarding', 'default'); ?></p>
                        <h2 class="hw-profile__genre-onboard-title" id="hw-genre-onboard-title"><?php esc_html_e('Welcome to HearthWrite', 'default'); ?></h2>
                        <?php if ($has_saved) : ?>
                            <p class="hw-profile-genre-onboard__preview-note"><?php esc_html_e('Update anytime — save to refresh personalization.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="cbtn hw-profile__btn hw-profile__btn--ghost" data-hw-genre-onboard-close><?php esc_html_e('Skip for now', 'default'); ?></button>
                </header>

                <nav class="hw-profile-genre-onboard__steps" data-hw-reader-onboard-steps aria-label="<?php esc_attr_e('Reader onboarding steps', 'default'); ?>">
                    <button type="button" data-hw-reader-step-target="1" aria-current="step"><?php esc_html_e('Genres', 'default'); ?></button>
                    <button type="button" data-hw-reader-step-target="2"><?php esc_html_e('Writers', 'default'); ?></button>
                    <button type="button" data-hw-reader-step-target="3"><?php esc_html_e('Tags', 'default'); ?></button>
                    <button type="button" data-hw-reader-step-target="4"><?php esc_html_e('Library', 'default'); ?></button>
                    <span data-hw-reader-step-count aria-live="polite"><?php esc_html_e('Step 1 of 4', 'default'); ?></span>
                </nav>

                <section
                    class="hw-profile-genre-onboard"
                    id="hw-genre-onboard-panel"
                    data-hw-profile-genres
                    data-hw-reader-onboard-step="1"
                    data-hw-profile-genre-marquee
                    data-nonce="<?php echo esc_attr($nonce); ?>"
                    data-hw-genre-max="3"
                >
                    <div class="hw-profile-genre-onboard__inner hw-profile-genre-onboard__inner--count">
                        <h3 class="hw-profile-genre-onboard__prompt"><?php esc_html_e('Pick three genres', 'default'); ?></h3>
                        <p class="hw-profile-genre-onboard__count" data-hw-genre-count aria-live="polite">
                            <?php echo esc_html(sprintf(__('%1$d of %2$d selected', 'default'), 0, 3)); ?>
                        </p>
                    </div>
                    <div class="hw-profile-genre-onboard__rail" aria-label="<?php echo esc_attr__('Favorite genres', 'default'); ?>">
                        <div class="hw-profile-genre-onboard__viewport">
                            <div class="hw-profile-genre-onboard__track" role="group">
                                <?php
                                foreach ($terms as $t) {
                                    $render_genre_tile($t, false);
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                    <div class="hw-profile-genre-onboard__inner">
                        <div class="hw-profile-genre-onboard__actions">
                            <button type="button" class="cbtn pri hw-profile__btn hw-profile-genre-onboard__save" data-hw-save-genres disabled><?php esc_html_e('Continue', 'default'); ?></button>
                            <p class="hw-profile-genre-onboard__hint" data-hw-genre-hint><?php esc_html_e('Select up to three shelves to begin.', 'default'); ?></p>
                        </div>
                    </div>
                </section>

                <section class="hw-profile-genre-onboard__page" data-hw-reader-onboard-step="2" hidden>
                    <h3><?php esc_html_e('Follow writers', 'default'); ?></h3>
                    <div class="hw-profile-genre-onboard__writers">
                        <?php foreach ($writers as $writer_row) :
                            $writer = $writer_row['user'];
                            $state = $writer_row['state'];
                            $counts = is_array($state['counts'] ?? null) ? $state['counts'] : [];
                            $writer_url = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($writer->ID) : get_author_posts_url($writer->ID);
                            ?>
                            <article class="hw-profile-genre-onboard__writer">
                                <?php echo get_avatar($writer->ID, 48, '', $writer->display_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <div><a href="<?php echo esc_url($writer_url); ?>"><?php echo esc_html($writer->display_name); ?></a><span><?php echo esc_html(number_format_i18n((int) ($counts['followers'] ?? 0))); ?> <?php esc_html_e('followers', 'default'); ?></span></div>
                                <div class="hw-social-actions" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $writer->ID); ?>">
                                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost hw-social-actions__follow<?php echo !empty($state['following']) ? ' is-active' : ''; ?>" data-hw-social-follow><?php echo !empty($state['following']) ? esc_html__('Following', 'default') : esc_html__('Follow', 'default'); ?></button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <?php if (!$writers) : ?>
                            <p><?php esc_html_e('Explore stories to discover their writers.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="hw-profile-genre-onboard__actions">
                        <button type="button" class="cbtn hw-profile__btn hw-profile__btn--ghost" data-hw-reader-step-back><?php esc_html_e('Back', 'default'); ?></button>
                        <button type="button" class="cbtn pri hw-profile__btn hw-profile__btn--primary" data-hw-reader-step-next><?php esc_html_e('Continue', 'default'); ?></button>
                    </div>
                </section>

                <section class="hw-profile-genre-onboard__page" data-hw-reader-onboard-step="3" hidden>
                    <h3><?php esc_html_e('Discover stories by tag', 'default'); ?></h3>
                    <p><?php esc_html_e('Browse Explore to find stories by the themes and tropes you enjoy.', 'default'); ?></p>
                    <a class="cbtn hw-profile__btn hw-profile__btn--ghost" href="<?php echo esc_url($explore_url); ?>"><?php esc_html_e('Browse Explore', 'default'); ?></a>
                    <div class="hw-profile-genre-onboard__actions">
                        <button type="button" class="cbtn hw-profile__btn hw-profile__btn--ghost" data-hw-reader-step-back><?php esc_html_e('Back', 'default'); ?></button>
                        <button type="button" class="cbtn pri hw-profile__btn hw-profile__btn--primary" data-hw-reader-step-next><?php esc_html_e('Continue', 'default'); ?></button>
                    </div>
                </section>

                <section class="hw-profile-genre-onboard__page" data-hw-reader-onboard-step="4" hidden>
                    <h3><?php esc_html_e('Your Library is ready', 'default'); ?></h3>
                    <ul class="hw-profile-genre-onboard__shelves">
                        <?php
                        foreach ([
                            'want_to_read' => __('Want to Read', 'default'),
                            'currently_reading' => __('Reading', 'default'),
                            'completed' => __('Finished', 'default'),
                            'on_hold' => __('On hold', 'default'),
                        ] as $shelf_key => $shelf_label) :
                            ?>
                            <li><span><?php echo esc_html($shelf_label); ?></span><strong><?php echo esc_html(number_format_i18n(count((array) ($shelves[$shelf_key] ?? [])))); ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="hw-profile-genre-onboard__actions">
                        <button type="button" class="cbtn hw-profile__btn hw-profile__btn--ghost" data-hw-reader-step-back><?php esc_html_e('Back', 'default'); ?></button>
                        <a class="cbtn pri hw-profile__btn hw-profile__btn--primary" href="<?php echo esc_url($library_url); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
                    </div>
                </section>
            </div>
        </aside>
        <script>
        (function(){
          var modal=document.querySelector('[data-hw-genre-onboard-modal]');
          var backdrop=document.querySelector('[data-hw-genre-onboard-backdrop]');
          var root=document.querySelector('[data-hw-profile-genres]');
          if(!modal||!root) return;
          if(backdrop) document.body.appendChild(backdrop);
          document.body.appendChild(modal);
          var btn=root.querySelector('[data-hw-save-genres]'); if(!btn) return;
          var track=root.querySelector('.hw-profile-genre-onboard__track');
          var tiles=[].slice.call(root.querySelectorAll('[data-hw-genre-tile]'));
          var countEl=root.querySelector('[data-hw-genre-count]');
          var hintEl=root.querySelector('[data-hw-genre-hint]');
          var max=parseInt(root.getAttribute('data-hw-genre-max')||'3',10)||3;
          var hoverPaused=false;
          function syncStep(step){
            step=Math.max(1,Math.min(4,parseInt(step||'1',10)||1));
            modal.querySelectorAll('[data-hw-reader-onboard-step]').forEach(function(panel){
              panel.hidden=parseInt(panel.getAttribute('data-hw-reader-onboard-step')||'0',10)!==step;
            });
            modal.querySelectorAll('[data-hw-reader-step-target]').forEach(function(target){
              if(parseInt(target.getAttribute('data-hw-reader-step-target')||'0',10)===step) target.setAttribute('aria-current','step');
              else target.removeAttribute('aria-current');
            });
            var count=modal.querySelector('[data-hw-reader-step-count]');
            if(count) count.textContent='Step '+step+' of 4';
          }
          function openModal(){
            modal.hidden=false;
            if(backdrop) backdrop.hidden=false;
            syncStep(1);
            document.documentElement.classList.add('hw-profile-genre-onboard-open');
            /* Hold the marquee still so the first tap lands on a chip. */
            hoverPaused=true;
            root.classList.add('is-paused');
            var focusEl=modal.querySelector('[data-hw-genre-tile]:not([data-hw-genre-decorative]), [data-hw-genre-onboard-close]');
            if(focusEl) focusEl.focus();
          }
          function closeModal(){
            modal.hidden=true;
            if(backdrop) backdrop.hidden=true;
            document.documentElement.classList.remove('hw-profile-genre-onboard-open');
          }
          document.querySelectorAll('[data-hw-genre-onboard-open]').forEach(function(el){
            el.addEventListener('click', openModal);
          });
          document.querySelectorAll('[data-hw-genre-onboard-close]').forEach(function(el){
            el.addEventListener('click', closeModal);
          });
          modal.querySelectorAll('[data-hw-reader-step-target]').forEach(function(target){
            target.addEventListener('click',function(){
              var requested=parseInt(target.getAttribute('data-hw-reader-step-target')||'1',10);
              if(requested===1 || requested===2 || requested===3 || requested===4) syncStep(requested);
            });
          });
          modal.querySelectorAll('[data-hw-reader-step-next]').forEach(function(target){
            target.addEventListener('click',function(){
              var current=modal.querySelector('[data-hw-reader-onboard-step]:not([hidden])');
              syncStep((parseInt(current && current.getAttribute('data-hw-reader-onboard-step')||'1',10)||1)+1);
            });
          });
          modal.querySelectorAll('[data-hw-reader-step-back]').forEach(function(target){
            target.addEventListener('click',function(){
              var current=modal.querySelector('[data-hw-reader-onboard-step]:not([hidden])');
              syncStep((parseInt(current && current.getAttribute('data-hw-reader-onboard-step')||'1',10)||1)-1);
            });
          });
          if(modal.getAttribute('data-hw-genre-auto-open')==='1'){ openModal(); }

          function primaryTiles(){ return tiles.filter(function(t){ return t.getAttribute('data-hw-genre-decorative')!=='1'; }); }
          function selected(){ return primaryTiles().filter(function(t){ return t.getAttribute('aria-pressed')==='true'; }); }
          function genreState(genre){
            var pick=selected().some(function(t){ return t.getAttribute('data-genre')===genre; });
            var n=selected().length;
            return { pick: pick, atMax: n>=max };
          }
          function sync(){
            var picks=selected();
            var n=picks.length;
            if(countEl) countEl.textContent=n+' of '+max+' selected';
            btn.disabled=n<1;
            tiles.forEach(function(t){
              var genre=t.getAttribute('data-genre')||'';
              var state=genreState(genre);
              var on=state.pick;
              t.setAttribute('aria-pressed', on?'true':'false');
              t.classList.toggle('is-selected', on);
              t.disabled=!on && state.atMax;
              t.setAttribute('aria-disabled', (!on && state.atMax) ? 'true' : 'false');
            });
            root.classList.toggle('has-selections', n>0);
            root.classList.toggle('is-paused', hoverPaused);
            if(hintEl){
              hintEl.textContent=n>=max ? 'Nice — save to personalize your shelves.' : (n>0 ? 'You can pick '+(max-n)+' more.' : 'Select up to three shelves to begin.');
            }
          }
          function toggleGenre(genre){
            var state=genreState(genre);
            var primary=primaryTiles().filter(function(t){ return t.getAttribute('data-genre')===genre; })[0];
            if(!primary) return;
            if(state.pick){ primary.setAttribute('aria-pressed','false'); }
            else if(!state.atMax){ primary.setAttribute('aria-pressed','true'); }
            sync();
          }
          tiles.forEach(function(t){
            t.addEventListener('click', function(){
              toggleGenre(t.getAttribute('data-genre')||'');
            });
          });
          sync();
          btn.addEventListener('click',function(){
            var genres=selected().map(function(t){ return t.getAttribute('data-genre')||''; }).filter(Boolean).slice(0,max);
            if(!genres.length){ return; }
            btn.disabled=true;
            var fd=new FormData(); fd.append('action','hw_save_reader_genres'); fd.append('nonce',root.getAttribute('data-nonce')||'');
            genres.forEach(function(g){ fd.append('genres[]', g); });
            fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,{method:'POST',credentials:'same-origin',body:fd})
              .then(function(r){return r.json();}).then(function(j){
                if(j&&j.success){
                  root.classList.add('is-saved');
                  modal.setAttribute('data-hw-genre-auto-open','0');
                  window.setTimeout(function(){ syncStep(2); root.classList.remove('is-saved'); btn.disabled=false; }, 220);
                } else { btn.disabled=false; }
              }).catch(function(){ btn.disabled=false; });
          });
          if(!track || !root.querySelector('[data-hw-genre-decorative]')){
            root.classList.add('is-static');
            return;
          }
          var reduce=window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
          if(reduce){ root.classList.add('is-static'); return; }
          var offset=0, speed=32, last=0;
          var rail=root.querySelector('.hw-profile-genre-onboard__rail') || root.querySelector('.hw-profile-genre-onboard__viewport');
          var drag={ active:false, pointerId:0, startX:0, startOffset:0, moved:false };
          function wrapOffset(){
            var half=track.scrollWidth/2;
            if(half<=0) return;
            while(offset>=half){ offset-=half; }
            while(offset<0){ offset+=half; }
          }
          function paint(){
            wrapOffset();
            track.style.transform='translate3d('+(-offset)+'px,0,0)';
          }
          function loop(ts){
            if(!last) last=ts;
            var dt=Math.min(0.05,(ts-last)/1000);
            last=ts;
            if(!root.classList.contains('is-paused') && !modal.hidden && !drag.active){
              offset+=speed*dt;
              paint();
            }
            window.requestAnimationFrame(loop);
          }
          root.addEventListener('mouseenter',function(){ if(drag.active) return; hoverPaused=true; root.classList.add('is-paused'); });
          root.addEventListener('mouseleave',function(){
            if(drag.active) return;
            hoverPaused=false;
            root.classList.remove('is-paused');
          });
          root.addEventListener('focusin',function(){ hoverPaused=true; root.classList.add('is-paused'); });
          root.addEventListener('focusout',function(e){
            if(!root.contains(e.relatedTarget)){
              hoverPaused=false;
              root.classList.remove('is-paused');
            }
          });
          if(rail){
            rail.addEventListener('wheel', function(e){
              if(modal.hidden) return;
              e.preventDefault();
              var delta = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
              offset += delta * 0.85;
              /* Brief speed nudge in the wheel direction after scrubbing */
              if(Math.abs(delta) > 2){
                speed = Math.max(18, Math.min(96, speed + (delta > 0 ? 6 : -6)));
              }
              paint();
            }, { passive: false });
            function endDrag(e){
              if(!drag.active || (e && e.pointerId !== drag.pointerId)) return;
              drag.active = false;
              root.classList.remove('is-dragging');
              if(!hoverPaused) root.classList.remove('is-paused');
              window.removeEventListener('pointermove', onPointerMove);
              window.removeEventListener('pointerup', onPointerUp);
              window.removeEventListener('pointercancel', onPointerUp);
            }
            function onPointerMove(e){
              if(!drag.active || e.pointerId !== drag.pointerId) return;
              var dx = e.clientX - drag.startX;
              /* Ignore click jitter. Sliding earlier shifts the chip off the cursor and cancels the click. */
              if(!drag.moved){
                if(Math.abs(dx) <= 8) return;
                drag.moved = true;
              }
              offset = drag.startOffset - dx;
              paint();
            }
            function onPointerUp(e){
              var wasDrag = drag.moved;
              endDrag(e);
              if(!e || e.type === 'pointercancel'){
                drag.moved = false;
                return;
              }
              /* Click is dispatched after pointerup. If it never comes, don't swallow the next tap. */
              if(wasDrag){
                window.setTimeout(function(){ drag.moved = false; }, 0);
              }
            }
            rail.addEventListener('pointerdown', function(e){
              if(drag.active) return;
              if(e.button !== 0 && e.pointerType === 'mouse') return;
              drag.active = true;
              drag.pointerId = e.pointerId;
              drag.startX = e.clientX;
              drag.startOffset = offset;
              drag.moved = false;
              root.classList.add('is-paused', 'is-dragging');
              /*
               * Do not setPointerCapture here. Capturing on pointerdown retargets the
               * subsequent click to the rail, so genre buttons never toggle.
               * Window listeners cover a drag that leaves the rail.
               */
              window.addEventListener('pointermove', onPointerMove);
              window.addEventListener('pointerup', onPointerUp);
              window.addEventListener('pointercancel', onPointerUp);
            });
            /* Prevent accidental tile toggle after a drag scrub */
            rail.addEventListener('click', function(e){
              if(drag.moved){
                e.preventDefault();
                e.stopPropagation();
                drag.moved = false;
              }
            }, true);
          }
          window.requestAnimationFrame(loop);
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}
