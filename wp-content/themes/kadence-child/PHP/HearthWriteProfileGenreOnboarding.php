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
                <span class="hw-profile-genre-onboard__sheen" aria-hidden="true"></span>
                <span class="hw-profile-genre-onboard__glow" aria-hidden="true"></span>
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
                        <h2 class="hw-profile__genre-onboard-title" id="hw-genre-onboard-title"><?php esc_html_e('Pick three genres you enjoy', 'default'); ?></h2>
                        <p class="hw-profile-genre-onboard__desc"><?php esc_html_e('We will personalize Explore and Continue Reading for you.', 'default'); ?></p>
                        <?php if ($has_saved) : ?>
                            <p class="hw-profile-genre-onboard__preview-note"><?php esc_html_e('Update anytime — save to refresh personalization.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-genre-onboard-close><?php esc_html_e('Close', 'default'); ?></button>
                </header>

                <section
                    class="hw-profile-genre-onboard"
                    id="hw-genre-onboard-panel"
                    data-hw-profile-genres
                    data-hw-profile-genre-marquee
                    data-nonce="<?php echo esc_attr($nonce); ?>"
                    data-hw-genre-max="3"
                >
                    <div class="hw-profile-genre-onboard__inner hw-profile-genre-onboard__inner--count">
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
                                foreach ($terms as $t) {
                                    $render_genre_tile($t, true);
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                    <div class="hw-profile-genre-onboard__inner">
                        <div class="hw-profile-genre-onboard__actions">
                            <button type="button" class="hw-profile__btn hw-profile-genre-onboard__save" data-hw-save-genres disabled><?php esc_html_e('Save preferences', 'default'); ?></button>
                            <p class="hw-profile-genre-onboard__hint" data-hw-genre-hint><?php esc_html_e('Select up to three shelves to begin.', 'default'); ?></p>
                        </div>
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
          var btn=root.querySelector('[data-hw-save-genres]'); if(!btn) return;
          var track=root.querySelector('.hw-profile-genre-onboard__track');
          var tiles=[].slice.call(root.querySelectorAll('[data-hw-genre-tile]'));
          var countEl=root.querySelector('[data-hw-genre-count]');
          var hintEl=root.querySelector('[data-hw-genre-hint]');
          var max=parseInt(root.getAttribute('data-hw-genre-max')||'3',10)||3;
          var hoverPaused=false;
          function openModal(){
            modal.hidden=false;
            if(backdrop) backdrop.hidden=false;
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
          if(backdrop) backdrop.addEventListener('click', closeModal);
          document.addEventListener('keydown', function(e){
            if(e.key==='Escape' && !modal.hidden){ closeModal(); }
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
                  window.setTimeout(function(){ closeModal(); root.classList.remove('is-saved'); btn.disabled=false; }, 220);
                } else { btn.disabled=false; }
              }).catch(function(){ btn.disabled=false; });
          });
          if(!track) return;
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
