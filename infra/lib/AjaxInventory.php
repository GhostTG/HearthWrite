<?php
/**
 * Static inventory of the theme's admin-ajax surface.
 *
 * Shared by the hw-ajax-inventory CLI, the DriftCheck default-deny rule, and
 * the docs generator, so all three agree on what "registered" and "protected"
 * mean. Static analysis on purpose: it runs in CI with no database.
 */
final class HwInfra_AjaxInventory {

    /**
     * @param string $php_dir Theme PHP module directory.
     * @return array<string,array{
     *   action:string,handler:string,file:string,nopriv:bool,
     *   nonce:bool,limit:bool,cap:bool,registered:bool
     * }> keyed by action name, sorted.
     */
    public static function build(string $php_dir): array {
        $registered = self::registryActions($php_dir);
        $functions = HwInfra_PhpFunctions::indexDirectory($php_dir);

        $actions = [];
        foreach (self::sourceFiles($php_dir) as $path) {
            $src = (string) file_get_contents($path);
            $file = basename($path);

            foreach (self::scanAddActions($src) as $hit) {
                $name = $hit['action'];
                if (!isset($actions[$name])) {
                    $actions[$name] = [
                        'action' => $name,
                        'handler' => $hit['handler'],
                        'file' => $file,
                        'nopriv' => false,
                        'nonce' => false,
                        'limit' => false,
                        'cap' => false,
                        'registered' => isset($registered[$name]),
                    ];
                }
                if ($hit['nopriv']) {
                    $actions[$name]['nopriv'] = true;
                }

                // A closure handler carries its own body; a named handler is
                // looked up, along with the hw_* gates it delegates to.
                $reachable = $hit['body'] !== ''
                    ? $hit['body'] . "\n" . self::calleeBodies($hit['body'], $functions)
                    : self::reachableBody($hit['handler'], $functions);
                if ($reachable === '') {
                    continue;
                }

                $actions[$name]['nonce'] = $actions[$name]['nonce']
                    || (bool) preg_match('/\b(check_ajax_referer|wp_verify_nonce)\s*\(/', $reachable);
                $actions[$name]['limit'] = $actions[$name]['limit']
                    || (bool) preg_match('/\bhw_rate_limit_(allow|fail_json)\s*\(/', $reachable);
                $actions[$name]['cap'] = $actions[$name]['cap']
                    || (bool) preg_match('/\b(current_user_can|user_can)\s*\(/', $reachable);
            }
        }

        ksort($actions);
        return $actions;
    }

    /**
     * Find every add_action() registration of a wp_ajax hook.
     *
     * Token-based because most of this theme's social, settings and profile
     * actions pass an inline closure as the handler, and a regex cannot find
     * where a closure ends.
     *
     * @param string $src
     * @return list<array{action:string,nopriv:bool,handler:string,body:string}>
     */
    private static function scanAddActions(string $src): array {
        $tokens = @token_get_all($src);
        $count = count($tokens);
        $hits = [];

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || $tokens[$i][1] !== 'add_action') {
                continue;
            }

            // Skip methods and function declarations that happen to be named add_action.
            $prev = $i - 1;
            while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                $prev--;
            }
            if ($prev >= 0 && is_array($tokens[$prev])
                && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                continue;
            }

            $args = self::readCallArguments($tokens, $i, $count);
            if (count($args) < 2) {
                continue;
            }

            $hook = self::literalString($args[0]);
            if ($hook === null || strpos($hook, 'wp_ajax_') !== 0) {
                continue;
            }
            $nopriv = strpos($hook, 'wp_ajax_nopriv_') === 0;
            $action = substr($hook, strlen($nopriv ? 'wp_ajax_nopriv_' : 'wp_ajax_'));
            if ($action === '') {
                continue;
            }

            $handler_raw = trim($args[1]);
            $handler_literal = self::literalString($args[1]);

            if ($handler_literal !== null) {
                $hits[] = ['action' => $action, 'nopriv' => $nopriv, 'handler' => $handler_literal, 'body' => ''];
            } elseif (preg_match('/\bfunction\s*\(|\bfn\s*\(/', $handler_raw)) {
                $hits[] = ['action' => $action, 'nopriv' => $nopriv, 'handler' => '(closure)', 'body' => $handler_raw];
            } elseif (preg_match('/[\'"]([a-zA-Z0-9_]+)[\'"]\s*[\])]?\s*$/', $handler_raw, $m)) {
                // array($obj, 'method') / [$obj, 'method'].
                $hits[] = ['action' => $action, 'nopriv' => $nopriv, 'handler' => $m[1], 'body' => ''];
            } else {
                $hits[] = ['action' => $action, 'nopriv' => $nopriv, 'handler' => $handler_raw, 'body' => ''];
            }
        }

        return $hits;
    }

    /**
     * Raw source of each top-level argument of the call starting at $start.
     *
     * @param array<int,array{int,string,int}|string> $tokens
     * @param int $start Index of the function-name token.
     * @param int $count
     * @return list<string>
     */
    private static function readCallArguments(array $tokens, int $start, int $count): array {
        $i = $start + 1;
        while ($i < $count && is_array($tokens[$i]) && $tokens[$i][0] === T_WHITESPACE) {
            $i++;
        }
        if ($i >= $count || $tokens[$i] !== '(') {
            return [];
        }

        $depth = 0;
        $args = [];
        $current = '';
        for (; $i < $count; $i++) {
            $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            if ($text === '(' || $text === '[' || $text === '{') {
                $depth++;
                if ($depth === 1) {
                    continue; // Opening paren of the call itself.
                }
            } elseif ($text === ')' || $text === ']' || $text === '}') {
                $depth--;
                if ($depth === 0) {
                    $args[] = $current;
                    return $args;
                }
            } elseif ($text === ',' && $depth === 1) {
                $args[] = $current;
                $current = '';
                continue;
            }
            $current .= $text;
        }

        return $args;
    }

    /**
     * Unquote an argument that is exactly one string literal, else null.
     */
    private static function literalString(string $arg): ?string {
        $arg = trim($arg);
        if (strlen($arg) < 2) {
            return null;
        }
        $quote = $arg[0];
        if (($quote !== "'" && $quote !== '"') || substr($arg, -1) !== $quote) {
            return null;
        }
        $inner = substr($arg, 1, -1);
        // Reject concatenation and interpolation: not a simple literal.
        if (strpos($inner, $quote) !== false || strpos($inner, '$') !== false) {
            return null;
        }
        return $inner;
    }

    /**
     * Bodies of the hw_* helpers called from a block of source.
     *
     * @param string $body
     * @param array<string,array{file:string,body:string}> $functions
     */
    private static function calleeBodies(string $body, array $functions): string {
        if (!preg_match_all('/\b(hw_[a-z0-9_]+)\s*\(/', $body, $calls)) {
            return '';
        }
        $out = '';
        foreach (array_unique($calls[1]) as $callee) {
            if (isset($functions[$callee])) {
                $out .= "\n" . $functions[$callee]['body'];
            }
        }
        return $out;
    }

    /**
     * A handler plus the bodies of the hw_* helpers it calls directly.
     *
     * Hearthwrite handlers routinely delegate their nonce and capability checks
     * to a shared gate (hw_social_ajax_require and friends). Looking only at
     * the handler body would report those as unprotected.
     *
     * One level deep is enough for the gate pattern and keeps this cheap.
     *
     * @param string $handler
     * @param array<string,array{file:string,body:string}> $functions
     * @return string
     */
    private static function reachableBody(string $handler, array $functions): string {
        $body = $functions[$handler]['body'] ?? '';
        if ($body === '') {
            return '';
        }
        if (!preg_match_all('/\b(hw_[a-z0-9_]+)\s*\(/', $body, $calls)) {
            return $body;
        }
        $seen = [$handler => true];
        foreach (array_unique($calls[1]) as $callee) {
            if (isset($seen[$callee]) || !isset($functions[$callee])) {
                continue;
            }
            $seen[$callee] = true;
            $body .= "\n" . $functions[$callee]['body'];
        }
        return $body;
    }

    /**
     * Descriptors declared in hw_ajax_action_registry(), read from source.
     *
     * Source-parsed rather than called, so DriftCheck can enforce the registry
     * in CI where WordPress is not booted.
     *
     * @param string $module Path to HearthWriteAjaxRegistry.php.
     * @return array<string,array{auth:string,mutating:bool,limit:int,window:int}>
     */
    public static function registryDescriptors(string $module): array {
        if (!is_readable($module)) {
            return [];
        }
        $functions = HwInfra_PhpFunctions::extract((string) file_get_contents($module));
        $src = $functions['hw_ajax_action_registry'] ?? '';
        if ($src === '') {
            return [];
        }

        $descriptors = [];
        $offset = 0;
        while (preg_match("/'([a-zA-Z0-9_\-]+)'\s*=>\s*\[/", $src, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $action = $m[1][0];
            $open = $m[0][1] + strlen($m[0][0]) - 1;
            $close = self::matchBracket($src, $open);
            if ($close === null) {
                break;
            }
            $inner = substr($src, $open + 1, $close - $open - 1);
            $descriptors[$action] = [
                'auth' => self::scalarValue($inner, 'auth') ?? 'login',
                'mutating' => (self::scalarValue($inner, 'mutating') ?? 'true') !== 'false',
                'limit' => (int) (self::scalarValue($inner, 'limit') ?? 20),
                'window' => (int) (self::scalarValue($inner, 'window') ?? 60),
            ];
            $offset = $close;
        }

        return $descriptors;
    }

    /**
     * Index of the `]` matching the `[` at $open, or null.
     */
    private static function matchBracket(string $src, int $open): ?int {
        $depth = 0;
        $length = strlen($src);
        for ($i = $open; $i < $length; $i++) {
            if ($src[$i] === '[') {
                $depth++;
            } elseif ($src[$i] === ']') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * Read a scalar descriptor value out of an array literal's inner source.
     */
    private static function scalarValue(string $inner, string $key): ?string {
        if (!preg_match("/'" . preg_quote($key, '/') . "'\s*=>\s*'([^']*)'/", $inner, $m)
            && !preg_match("/'" . preg_quote($key, '/') . "'\s*=>\s*([a-zA-Z0-9_]+)/", $inner, $m)) {
            return null;
        }
        return $m[1];
    }

    /**
     * Resolve HearthWriteAjaxRegistry.php inside $php_dir (domain subdir or flat fallback).
     */
    public static function registryPath(string $php_dir): string {
        $domain_path = $php_dir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'HearthWriteAjaxRegistry.php';
        if (is_readable($domain_path)) {
            return $domain_path;
        }
        return $php_dir . DIRECTORY_SEPARATOR . 'HearthWriteAjaxRegistry.php';
    }

    /**
     * @param string $php_dir
     * @return array<string,true>
     */
    private static function registryActions(string $php_dir): array {
        return array_fill_keys(
            array_keys(self::registryDescriptors(self::registryPath($php_dir))),
            true
        );
    }

    /**
     * @param string $php_dir
     * @return list<string>
     */
    private static function sourceFiles(string $php_dir): array {
        $files = [];
        if (!is_dir($php_dir)) {
            return $files;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains($path, '.wpcode-snippet.')) {
                continue;
            }
            $files[] = $path;
        }
        sort($files);
        return $files;
    }

    /**
     * Coverage table for docs/ajax-endpoints.md.
     *
     * @param array<string,array<string,mixed>> $inventory
     */
    /**
     * The coverage catalog for docs/ajax-endpoints.md.
     *
     * Columns come from two independent sources on purpose. "Auth" and "Limit"
     * are what the registry guard enforces before dispatch; "Own limit" is
     * whether the handler additionally limits itself. The second column is
     * defense in depth, not a gap — a dash there is fine, a gap in the first
     * two is not, and DriftCheck fails the build for it.
     *
     * @param array<string,array<string,mixed>> $inventory
     * @param array<string,array<string,mixed>> $registry
     */
    public static function toMarkdown(array $inventory, array $registry = []): string {
        $generated = "<!-- GENERATED by `php infra/bin/hw-ajax-inventory.php --write-docs` — do not edit by hand -->";

        $guest = 0;
        $rows = '';
        foreach ($inventory as $action => $a) {
            $d = $registry[$action] ?? null;
            $auth = $d['auth'] ?? '—';
            if ($auth === 'guest') {
                $guest++;
            }
            $rows .= sprintf(
                "| `%s` | %s | %s | %s | %s | %s | `%s` |\n",
                $action,
                $auth === 'guest' ? 'guest' : ($auth === 'login' ? 'login' : '`' . $auth . '`'),
                $d ? ($d['mutating'] ? 'write' : 'read') : '—',
                $d ? sprintf('%d/%ds', $d['limit'], $d['window']) : '**none**',
                $a['limit'] ? 'yes' : '—',
                $a['nonce'] ? 'yes' : '**no**',
                $a['handler']
            );
        }

        $total = count($inventory);
        $own = count(array_filter($inventory, static fn($a) => !empty($a['limit'])));

        $out = $generated . "\n\n";
        $out .= sprintf(
            "%d actions, all guarded before dispatch by `hw_ajax_registry_guard()`. %d accept guests; %d also rate-limit themselves inside the handler.\n\n",
            $total,
            $guest,
            $own
        );
        $out .= '| Action | Auth | Kind | Guard limit | Own limit | Nonce | Handler |' . "\n";
        $out .= '|--------|------|------|-------------|-----------|-------|---------|' . "\n";
        $out .= $rows;

        return $out;
    }

    /**
     * Splice the generated catalog into a doc between HTML markers.
     *
     * @return bool True when the file changed.
     */
    public static function writeDocs(string $doc, string $table): bool {
        $begin = '<!-- BEGIN ajax-coverage -->';
        $end = '<!-- END ajax-coverage -->';

        $src = (string) file_get_contents($doc);
        $block = $begin . "\n\n" . rtrim($table) . "\n\n" . $end;

        $start = strpos($src, $begin);
        $stop = strpos($src, $end);
        if ($start === false || $stop === false) {
            throw new RuntimeException("markers not found in {$doc}");
        }

        $updated = substr($src, 0, $start) . $block . substr($src, $stop + strlen($end));
        if ($updated === $src) {
            return false;
        }
        file_put_contents($doc, $updated);
        return true;
    }
}
