<?php
/**
 * Token-based PHP function body extraction.
 *
 * Regex cannot tell where a function ends, which matters for every static rule
 * that asks "does this function still call that helper?". Brace matching on the
 * token stream can. Shared by DriftCheck and the infra CLI tools so there is one
 * implementation.
 */
final class HwInfra_PhpFunctions {

    /**
     * Map every named function in a source string to its body.
     *
     * Closures and arrow functions are skipped: they have no name to key on.
     * Nested functions (the `if (!function_exists(...)) { function x(){} }`
     * pattern used throughout this codebase) are included.
     *
     * @param string $src
     * @return array<string,string> function name => body source, braces included
     */
    public static function extract(string $src): array {
        // Suppressed: malformed input emits a parse warning but still yields a
        // usable token stream, and a lint failure is a separate check's job.
        $tokens = @token_get_all($src);
        $count = count($tokens);
        $functions = [];

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                continue;
            }

            $name = null;
            $cursor = $i + 1;
            for (; $cursor < $count; $cursor++) {
                if (is_array($tokens[$cursor]) && $tokens[$cursor][0] === T_WHITESPACE) {
                    continue;
                }
                if ($tokens[$cursor] === '&') {
                    continue;
                }
                if (is_array($tokens[$cursor]) && $tokens[$cursor][0] === T_STRING) {
                    $name = $tokens[$cursor][1];
                }
                break;
            }
            if ($name === null) {
                continue;
            }

            $depth = 0;
            $started = false;
            $body = '';
            for ($k = $cursor; $k < $count; $k++) {
                $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                if ($text === '{') {
                    $depth++;
                    $started = true;
                } elseif ($text === '}') {
                    $depth--;
                    if ($started && $depth === 0) {
                        break;
                    }
                } elseif ($text === ';' && !$started) {
                    break; // Abstract method or interface signature.
                }
                if ($started) {
                    $body .= $text;
                }
            }

            if ($started) {
                $functions[$name] = $body;
            }
        }

        return $functions;
    }

    /**
     * Index every function defined under a directory.
     *
     * Later definitions of the same name do not overwrite earlier ones, so the
     * returned file is the first definition found. Frozen WPCode snapshots are
     * skipped: they are not runtime code.
     *
     * @param string $dir
     * @return array<string,array{file:string,body:string}>
     */
    public static function indexDirectory(string $dir): array {
        $index = [];
        if (!is_dir($dir)) {
            return $index;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains($path, '.wpcode-snippet.')) {
                continue;
            }
            $src = (string) file_get_contents($path);
            foreach (self::extract($src) as $name => $body) {
                if (!isset($index[$name])) {
                    $index[$name] = ['file' => basename($path), 'body' => $body];
                }
            }
        }

        return $index;
    }
}
