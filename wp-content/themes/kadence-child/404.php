<?php
/**
 * 404 template (clay). Paint: CSS/HearthWriteLaunchPages.css (body.hw-notfound-page).
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();

$explore_url = function_exists('hw_get_page_url_by_path') ? (string) hw_get_page_url_by_path('explore', '/explore/') : home_url('/explore/');
?>
<div id="primary" class="content-area">
    <div class="content-container site-container">
        <main id="main" class="site-main" role="main">
            <section class="hw-notfound" aria-labelledby="hw-notfound-title">
                <div class="hw-notfound__slab">
                    <p class="hw-notfound__code" aria-hidden="true">404</p>
                    <h1 class="hw-notfound__title" id="hw-notfound-title"><?php esc_html_e('Page not found', 'default'); ?></h1>
                    <p class="hw-notfound__lead"><?php esc_html_e('That address doesn’t lead anywhere on HearthWrite. It may have moved, or the link may be incomplete.', 'default'); ?></p>
                    <div class="hw-notfound__actions">
                        <a class="cbtn pri" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Back to Home', 'default'); ?></a>
                        <a class="cbtn" href="<?php echo esc_url($explore_url); ?>"><?php esc_html_e('Explore stories', 'default'); ?></a>
                    </div>
                </div>
            </section>
        </main>
    </div>
</div>
<?php
get_footer();
