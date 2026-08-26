<?php
$t = file_get_contents('c:/xampp/htdocs/WordPressWebsite/wp-content/themes/kadence-child/PHP/HearthWriteLibrary.php');
if (preg_match('/function hw_library_cover_is_generic\(\$url\) \{.*?^\}$/ms', $t, $m)) {
    echo $m[0];
}
