<?php
/**
 * Architecture drift: duplicate symbols, shortcodes, path-case, WPCode overlap (when WP loads).
 */
function hw_infra_run_drift(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    $theme = HwInfra_Bootstrap::themeDir();
    $php_dir = $theme . DIRECTORY_SEPARATOR . 'PHP';

    $functions = [];
    $classes = [];
    $shortcodes = [];
    $path_case_hits = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $rel = str_replace($theme . DIRECTORY_SEPARATOR, '', $path);
        $src = (string) file_get_contents($path);

        if (preg_match_all('/function\s+([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)\s*\(/', $src, $m)) {
            foreach ($m[1] as $name) {
                $functions[$name][] = $rel;
            }
        }
        if (preg_match_all('/class\s+([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)\b/', $src, $m)) {
            foreach ($m[1] as $name) {
                $classes[$name][] = $rel;
            }
        }
        if (preg_match_all('/add_shortcode\s*\(\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) {
            foreach ($m[1] as $tag) {
                $shortcodes[$tag][] = $rel;
            }
        }
        if (preg_match('/DIRECTORY_SEPARATOR\s*\.\s*[\'"]css[\'"]|DIRECTORY_SEPARATOR\s*\.\s*[\'"]js[\'"]|[\'"]\/css\/|[\'"]\/js\//', $src)) {
            $path_case_hits[] = $rel;
        }
        // Ignore resolved uppercase-first asset helpers that only mention lowercase as fallback docs.
    }

    $dup_fns = 0;
    foreach ($functions as $name => $files) {
        $uniq = array_values(array_unique($files));
        // Ignore intentional duplicates between .php and .wpcode-snippet.php copies of the same module.
        $non_snippet = array_values(array_filter($uniq, static fn($f) => !str_contains($f, '.wpcode-snippet.')));
        if (count($non_snippet) > 1) {
            $dup_fns++;
            $report->addFinding(
                HwInfra_Status::WARNING,
                'ARCHITECTURE DRIFT DETECTED',
                "function {$name} in: " . implode(', ', $non_snippet)
            );
        }
    }
    $report->addCheck('duplicate_functions', $dup_fns > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS, "{$dup_fns} multi-file symbols");

    $dup_sc = 0;
    foreach ($shortcodes as $tag => $files) {
        $uniq = array_values(array_unique(array_filter($files, static fn($f) => !str_contains($f, '.wpcode-snippet.'))));
        if (count($uniq) > 1) {
            $dup_sc++;
            $report->addFinding(HwInfra_Status::WARNING, 'Duplicate shortcode registration', "{$tag}: " . implode(', ', $uniq));
        }
    }
    $report->addCheck('duplicate_shortcodes', $dup_sc > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS, "{$dup_sc} tags");

    $case_count = count(array_unique($path_case_hits));
    $report->addCheck(
        'path_case',
        $case_count > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        $case_count > 0 ? 'lowercase css/js path literals remain in: ' . implode(', ', array_slice(array_unique($path_case_hits), 0, 5)) : 'no lowercase css/js literals in theme PHP'
    );

    // WPCode overlap (optional)
    if (!HwInfra_Bootstrap::loadWordPress()) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::SKIP, 'requires WordPress');
        return $report;
    }

    $markers = [
        'hw_table_name' => 'HearthWriteCoreSystems.php',
        'hw_icon' => 'HearthWriteIconsPack.php',
        'hw_story_hero_shortcode' => 'HearthWriteStoryHeroShortcode.php',
        'hw_ajax_track_chapter_open' => 'HearthWriteTracking1.php',
        'hw_calculate_story_metrics' => 'HearthWriteMetricsEngine.php',
    ];
    $posts = get_posts([
        'post_type' => 'wpcode',
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => 200,
        'orderby' => 'ID',
        'order' => 'ASC',
    ]);
    if (!is_array($posts) || !$posts) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::PASS, 'no wpcode posts found (or CPT absent)');
        return $report;
    }

    $overlaps_active = 0;
    $overlaps_draft = 0;
    foreach ($posts as $p) {
        $active = ($p->post_status === 'publish');
        $content = (string) $p->post_content;
        // Thin require_once of theme path is OK.
        $is_thin_require = (bool) preg_match('/require(_once)?\s*\(?\s*[\'"].*kadence-child.*PHP/i', $content)
            && !preg_match('/function\s+hw_table_name\s*\(/', $content)
            && !preg_match('/function\s+hw_icon\s*\(/', $content);
        if ($is_thin_require) {
            continue;
        }
        foreach ($markers as $symbol => $theme_file) {
            if (preg_match('/function\s+' . preg_quote($symbol, '/') . '\s*\(/', $content)) {
                if ($active) {
                    $overlaps_active++;
                } else {
                    $overlaps_draft++;
                }
                $sev = $active ? HwInfra_Status::FAIL : HwInfra_Status::WARNING;
                $report->addFinding(
                    $sev,
                    'ARCHITECTURE DRIFT DETECTED',
                    "Feature/symbol {$symbol}: WPCode #{$p->ID} ({$p->post_title}, {$p->post_status}) AND theme PHP/{$theme_file}. Action: Review source of truth. NO AUTOMATIC MODIFICATION PERFORMED."
                );
            }
        }
    }
    if ($overlaps_active > 0) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::FAIL, "{$overlaps_active} active pasted duplicate(s)");
    } elseif ($overlaps_draft > 0) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::WARNING, "{$overlaps_draft} draft pasted duplicate(s) — deactivate/delete when ready");
    } else {
        $report->addCheck('wpcode_overlap', HwInfra_Status::PASS, 'no pasted duplicates detected');
    }

    $flag = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP;
    $report->addCheck(
        'child_loader_flag',
        $flag ? HwInfra_Status::PASS : HwInfra_Status::WARNING,
        $flag ? 'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true' : 'flag false — prefer true after WPCode deactivation (see docs/backend-platform.md)'
    );

    return $report;
}
