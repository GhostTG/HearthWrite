<?php
$html = file_get_contents('http://localhost/WordPressWebsite/story/vivaria-first-fiction/');
if (preg_match('/class="hw-cover"[^>]+src="([^"]+)"/', $html, $m)) {
    echo $m[1] . "\n";
} else {
    echo "not found\n";
}
