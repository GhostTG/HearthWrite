<?php
$p = 'c:/xampp/htdocs/WordPressWebsite/wp-content/themes/kadence-child/PHP/HearthWriteLibrary.php';
$t = file_get_contents($p);

// 1) Generic cover detection — reject stock book icons again
$t = preg_replace(
    '/function hw_library_cover_is_generic\(\$url\) \{.*?return false;\s*\}\s*\}/s',
    'function hw_library_cover_is_generic($url) {
        $url = strtolower((string) $url);
        if ($url === \'\') {
            return true;
        }
        $needles = [
            \'generic-book-placeholder\',
            \'generic-book\',
            \'book-placeholder\',
            \'via.placeholder.com\',
            \'placehold.co\',
            \'placekitten.com\',
            \'picsum.photos\',
        ];
        foreach ($needles as $needle) {
            if (strpos($url, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}',
    $t,
    1,
    $c1
);
echo "generic fn: $c1\n";

// 2) Cover face renderer — no stock zoom; richer typographic face
$oldFace = <<<'PHP'
        $w = $size === 'lg' ? 320 : ($size === 'sm' ? 128 : 200);
        $h = (int) round($w * 1.5);
        $stock = $has_cover && (bool) preg_match('/generic-book|book-placeholder|placeholder-icon/i', $cover);
        ob_start();
        if ($has_cover) {
            printf(
                '<img class="%4$s" src="%1$s" alt="" loading="lazy" width="%2$d" height="%3$d" />',
                esc_url($cover),
                $w,
                $h,
                $stock ? 'hw-lib-cover-img is-stock' : 'hw-lib-cover-img'
            );
        } else {
            ?>
            <span class="hw-lib-cover-face" aria-hidden="true">
                <span class="hw-lib-cover-face__glow"></span>
                <span class="hw-lib-cover-face__initials"><?php echo esc_html($initials); ?></span>
                <span class="hw-lib-cover-face__title"><?php echo esc_html(wp_html_excerpt($title, 42, '…')); ?></span>
                <?php if ($author !== '') : ?>
                    <span class="hw-lib-cover-face__author"><?php echo esc_html($author); ?></span>
                <?php endif; ?>
            </span>
            <?php
        }
        return (string) ob_get_clean();
PHP;

$newFace = <<<'PHP'
        $w = $size === 'lg' ? 220 : ($size === 'sm' ? 140 : 168);
        $h = (int) round($w * 1.5);
        $tone = 18 + (abs(crc32(strtolower($title))) % 12);
        ob_start();
        if ($has_cover) {
            printf(
                '<img class="hw-lib-cover-img" src="%1$s" alt="" loading="lazy" width="%2$d" height="%3$d" />',
                esc_url($cover),
                $w,
                $h
            );
        } else {
            ?>
            <span class="hw-lib-cover-face hw-lib-cover-face--<?php echo esc_attr($size); ?>" style="--hw-lib-face-hue:<?php echo esc_attr((string) $tone); ?>" aria-hidden="true">
                <span class="hw-lib-cover-face__wash"></span>
                <span class="hw-lib-cover-face__spine"></span>
                <span class="hw-lib-cover-face__initials"><?php echo esc_html($initials); ?></span>
                <span class="hw-lib-cover-face__title"><?php echo esc_html(wp_html_excerpt($title, 36, '…')); ?></span>
                <?php if ($author !== '') : ?>
                    <span class="hw-lib-cover-face__author"><?php echo esc_html($author); ?></span>
                <?php endif; ?>
            </span>
            <?php
        }
        return (string) ob_get_clean();
PHP;

if (strpos($t, $oldFace) === false) {
    // try alternate stock class string
    $oldFace2 = str_replace('placeholder-icon', 'placeholder-icon', $oldFace);
    if (strpos($t, 'is-stock') !== false) {
        echo "has is-stock, trying flexible replace\n";
        $t = preg_replace(
            '/\$w = \$size === \'lg\' \? 320.*?return \(string\) ob_get_clean\(\);/s',
            ltrim($newFace),
            $t,
            1,
            $c2
        );
        echo "face flex: $c2\n";
    } else {
        echo "FACE BLOCK NOT FOUND\n";
        if (preg_match('/\$w = \$size === \'lg\' \? \d+/', $t, $m)) echo "found w: {$m[0]}\n";
    }
} else {
    $t = str_replace($oldFace, $newFace, $t);
    echo "face exact: 1\n";
}

// 3) Side continue card — portrait mockup structure
$oldSide = <<<'PHP'
        <article class="hw-lib-continue-side">
            <a class="hw-lib-continue-side__cover frame-ring" href="<?php echo esc_url($href); ?>">
                <?php echo hw_library_render_cover_face($book, 'sm'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="hw-lib-continue-side__chip"><?php esc_html_e('Reading', 'default'); ?></span>
            </a>
            <div class="hw-lib-continue-side__body">
                <h3 class="hw-lib-continue-side__title"><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a></h3>
                <?php if ($chapter !== '') : ?>
                    <p class="hw-lib-continue-side__chapter"><?php echo esc_html($chapter); ?></p>
                <?php endif; ?>
                <?php if ($pct > 0) : ?>
                    <div class="hw-lib-progress hw-lib-progress--compact" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $pct); ?>">
                        <span class="hw-lib-progress__track"><span class="hw-lib-progress__fill" style="width:<?php echo esc_attr((string) $pct); ?>%"></span></span>
                        <span class="hw-lib-progress__label"><?php echo esc_html($pct . '%'); ?></span>
                    </div>
                <?php endif; ?>
                <a class="hw-lib-btn hw-lib-btn--quiet" href="<?php echo esc_url($href); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
            </div>
        </article>
PHP;

$newSide = <<<'PHP'
        <article class="hw-lib-continue-side">
            <a class="hw-lib-continue-side__cover frame-ring" href="<?php echo esc_url($href); ?>">
                <?php echo hw_library_render_cover_face($book, 'sm'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="hw-lib-continue-side__chip"><?php esc_html_e('In progress', 'default'); ?></span>
            </a>
            <div class="hw-lib-continue-side__body">
                <h3 class="hw-lib-continue-side__title"><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a></h3>
                <?php if ($author !== '') : ?>
                    <p class="hw-lib-continue-side__author"><?php echo esc_html($author); ?></p>
                <?php endif; ?>
                <?php if ($chapter !== '') : ?>
                    <p class="hw-lib-continue-side__chapter"><?php echo esc_html($chapter); ?></p>
                <?php endif; ?>
                <?php if ($pct > 0) : ?>
                    <div class="hw-lib-progress hw-lib-progress--compact" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $pct); ?>">
                        <span class="hw-lib-progress__track"><span class="hw-lib-progress__fill" style="width:<?php echo esc_attr((string) $pct); ?>%"></span></span>
                        <span class="hw-lib-progress__label"><?php echo esc_html($pct . '%'); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($when !== '') : ?>
                    <p class="hw-lib-continue-side__when"><?php echo esc_html($when); ?></p>
                <?php endif; ?>
                <a class="hw-lib-btn hw-lib-btn--quiet" href="<?php echo esc_url($href); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
            </div>
        </article>
PHP;

// Ensure side function has $author and $when
$t = preg_replace(
    '/function hw_library_render_continue_side\(array \$book\) \{\s*\$title = \(string\) \(\$book\[\'title\'\] \?\? __\(\'Story\', \'default\'\)\);\s*\$href =/s',
    "function hw_library_render_continue_side(array \$book) {\n        \$title = (string) (\$book['title'] ?? __('Story', 'default'));\n        \$author = (string) (\$book['author'] ?? '');\n        \$href =",
    $t,
    1,
    $cAuthor
);
echo "author inject: $cAuthor\n";

if (strpos($t, "\$when = (string) (\$book['last_read_label'] ?? '');") === false
    || substr_count($t, "\$when = (string) (\$book['last_read_label'] ?? '');") < 2) {
    $t = preg_replace(
        '/(function hw_library_render_continue_side\(array \$book\) \{.*?\$chapter = \(string\) \(\$book\[\'chapter_label\'\] \?\? \'\'\);)/s',
        "$1\n        \$when = (string) (\$book['last_read_label'] ?? '');",
        $t,
        1,
        $cWhen
    );
    echo "when inject: $cWhen\n";
}

if (strpos($t, $oldSide) !== false) {
    $t = str_replace($oldSide, $newSide, $t);
    echo "side exact: 1\n";
} else {
    // softer: just chip text + author/when blocks if missing
    $t = preg_replace(
        '/(hw-lib-continue-side__chip\">)<\?php esc_html_e\(\'Reading\'/',
        '$1<?php esc_html_e(\'In progress\'',
        $t,
        1,
        $cChip
    );
    echo "chip: $cChip\n";
    if (strpos($t, 'hw-lib-continue-side__author') === false) {
        $t = str_replace(
            '<h3 class="hw-lib-continue-side__title"><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a></h3>
                <?php if ($chapter !== \'\') : ?>',
            '<h3 class="hw-lib-continue-side__title"><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a></h3>
                <?php if ($author !== \'\') : ?>
                    <p class="hw-lib-continue-side__author"><?php echo esc_html($author); ?></p>
                <?php endif; ?>
                <?php if ($chapter !== \'\') : ?>',
            $t
        );
        echo "author markup added\n";
    }
}

file_put_contents($p, $t);
passthru('php -l ' . escapeshellarg($p));
