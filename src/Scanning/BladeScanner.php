<?php

namespace Amrcs92\PermissionManifest\Scanning;

use Illuminate\Filesystem\Filesystem;

/**
 * Finds permission names in @can, @cannot, @canany, @elsecan and
 *
 * @elsecannot. Only string literals count; a check that passes a model is
 * a policy check and is ignored; any other argument is reported as skipped.
 */
class BladeScanner
{
    private const string DIRECTIVE = '/(?<![\w@])@(canany|cannot|can|elsecannot|elsecan)[ \t]*\(/';

    public function __construct(private readonly Filesystem $files) {}

    /**
     * @param  list<string>  $paths  view directories
     */
    public function scan(array $paths): BladeScanResult
    {
        $usages = [];
        $skipped = [];

        foreach ($this->bladeFiles($paths) as $path) {
            $contents = $this->files->get($path);

            preg_match_all(self::DIRECTIVE, $contents, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

            foreach ($matches as $match) {
                $start = $match[0][1] + strlen($match[0][0]);
                $location = $path.':'.(substr_count($contents, "\n", 0, $match[0][1]) + 1);
                $names = $this->names($match[1][0], $this->arguments($contents, $start));

                if ($names === false) {
                    continue;
                }

                if ($names === null) {
                    $skipped[] = $location;

                    continue;
                }

                foreach ($names as $name) {
                    $usages[] = new Usage($name, $location);
                }
            }
        }

        return new BladeScanResult($usages, $skipped);
    }

    /**
     * @param  list<string>  $paths
     * @return list<string> sorted, with forward slashes
     */
    private function bladeFiles(array $paths): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (! $this->files->isDirectory($path)) {
                continue;
            }

            foreach ($this->files->allFiles($path) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $files[] = str_replace('\\', '/', $file->getPathname());
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The names a directive checks: false for a policy check (it passes a
     * model), null when a name is not a string literal.
     *
     * @return list<string>|false|null
     */
    private function names(string $directive, ?string $arguments): array|false|null
    {
        if ($arguments === null) {
            return null;
        }

        $parts = $this->split($arguments);

        if (count($parts) > 1) {
            return false;
        }

        $first = $parts[0] ?? '';

        if ($directive === 'canany' || str_starts_with($first, '[')) {
            return $this->stringList($first);
        }

        $name = $this->string($first);

        return $name === null ? null : [$name];
    }

    /**
     * The text between the "(" at $start - 1 and its matching ")".
     */
    private function arguments(string $contents, int $start): ?string
    {
        $depth = 1;
        $quote = null;

        for ($i = $start, $length = strlen($contents); $i < $length; $i++) {
            $char = $contents[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
            } elseif ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')' || $char === ']') {
                if (--$depth === 0) {
                    return substr($contents, $start, $i - $start);
                }
            }
        }

        return null;
    }

    /**
     * Splits on commas that are not inside quotes, brackets or parentheses.
     *
     * @return list<string> trimmed parts
     */
    private function split(string $arguments): array
    {
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';

        for ($i = 0, $length = strlen($arguments); $i < $length; $i++) {
            $char = $arguments[$i];

            if ($quote !== null) {
                $current .= $char;

                if ($char === '\\' && $i + 1 < $length) {
                    $current .= $arguments[++$i];
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === ',' && $depth === 0) {
                $parts[] = trim($current);
                $current = '';

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
            } elseif (in_array($char, ['(', '['], true)) {
                $depth++;
            } elseif (in_array($char, [')', ']'], true)) {
                $depth--;
            }

            $current .= $char;
        }

        if (trim($current) !== '' || $parts !== []) {
            $parts[] = trim($current);
        }

        return $parts;
    }

    /**
     * The value of a PHP string literal, or null when it is anything else.
     */
    private function string(string $code): ?string
    {
        if (preg_match("/^'((?:[^'\\\\]|\\\\.)*)'$/s", $code, $m)) {
            return strtr($m[1], ["\\'" => "'", '\\\\' => '\\']);
        }

        // Double quotes: allowed only without interpolation.
        if (preg_match('/^"((?:[^"\\\\$]|\\\\.)*)"$/s', $code, $m)) {
            return stripcslashes($m[1]);
        }

        return null;
    }

    /**
     * @return list<string>|null null unless every item is a string literal
     */
    private function stringList(string $code): ?array
    {
        if (! preg_match('/^\[(.*)\]$/s', $code, $m)) {
            return null;
        }

        $names = [];

        foreach ($this->split($m[1]) as $item) {
            if ($item === '') {
                continue;
            }

            if (($name = $this->string($item)) === null) {
                return null;
            }

            $names[] = $name;
        }

        return $names;
    }
}
