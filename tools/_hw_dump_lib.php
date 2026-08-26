<?php
$t = file_get_contents('c:/xampp/htdocs/WordPressWebsite/wp-content/themes/kadence-child/PHP/HearthWriteLibrary.php');
if (preg_match('/function hw_library_cover_is_generic.*?^\s*\}/ms', $t, $m)) {
    echo "GENERIC:\n{$m[0]}\n";
}
echo "\n---\n";
if (preg_match('/\$w = \$size === \'lg\'.*?return \(string\) ob_get_clean\(\);/s', $t, $m)) {
    echo "FACE:\n{$m[0]}\n";
}
echo "\n--- SIDE FN HEAD ---\n";
if (preg_match('/function hw_library_render_continue_side.*?ob_start\(\);/s', $t, $m)) {
    echo $m[0] . "\n";
}
