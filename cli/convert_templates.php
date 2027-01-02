<?php
/**
 * Rewrites the old {tag} and |modifier syntax in your own templates as normal Blade.
 *
 * Usage:  php cli/convert_templates.php templates/invoices/mytemplate custom
 *
 * Takes files and folders. Each changed file is kept as it was with ".old" added to its name.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc < 2) {
    exit("Usage: php cli/convert_templates.php <file or folder>...\n");
}

function si_convert_template(string $text): string
{
    // PHP code stays as it is.
    $php  = [];
    $text = preg_replace_callback('/(?<!@)@php(?!\w|\s*\().*?@endphp|<\?(?:php|=).*?(?:\?>|\z)/s', function (array $m) use (&$php): string {
        $php[] = $m[0];
        return "\0" . (count($php) - 1) . "\0";
    }, $text);

    // {tag name=value ...} becomes a helper call
    $text = preg_replace_callback(
        '/\{(merge_address|inv_itemised_cf|print_if_not_null|html_options|online_payment_link)\s+([^}]+)\}/',
        function (array $m): string {
            preg_match_all('/(\w+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|\([^)]*\)|\$[^}\s]+|\w+)/', $m[2], $found, PREG_SET_ORDER);
            $params = [];
            foreach ($found as [, $name, $value]) {
                $value = preg_match('/^[a-z_]\w*$/i', $value) ? "'$value'" : ($value === '""' ? "''" : $value);
                $params[] = "'$name' => $value";
            }
            return '{!! blade_' . $m[1] . '([' . implode(', ', $params) . ']) !!}';
        },
        $text
    );
    // These two never printed anything.
    $text = preg_replace(['/[ \t]*\{do_tr\s[^}]*\}\n?/', '/[ \t]*(?:\{showCustomFields\s[^}]*\}|@showCustomFields\((?:[^()]|\([^()]*\))*\))\n?/'], '', $text);

    // {section name=x loop=$list} ... $list[x].name ... {/section}
    preg_match_all('/\{section\s+name=(\w+)\s+(?:start=\d+\s+)?loop=(\S+?)(?:\s+step=\d+)?\s*\}/', $text, $sections, PREG_SET_ORDER);
    foreach ($sections as [$tag, $name, $list]) {
        $text = str_replace([$tag, "{$list}[{$name}]"], ["@foreach($list as \${$name})", "\$$name"], $text);
    }
    $text = str_replace('{/section}', '@endforeach', $text);

    // @foreach(from=$list key=k item=x)
    $text = preg_replace_callback('/@foreach\s*\(([^)]*(?:from|item)\s*=[^)]*)\)/', function (array $m): string {
        $get = fn (string $name): string => preg_match("/\\b$name\\s*=\\s*(\\S+)/", $m[1], $v) ? $v[1] : '';
        $key = $get('key') === '' ? '' : '$' . $get('key') . ' => ';
        return '@foreach(' . $get('from') . ' as ' . $key . '$' . $get('item') . ')';
    }, $text);

    // $invoice.customer.name becomes $invoice['customer']['name']
    $text = preg_replace_callback('/\$\w+(?:\.\$?\w+)+/', function (array $m): string {
        $parts = explode('.', $m[0]);
        return array_shift($parts) . implode('', array_map(fn (string $p): string => $p[0] === '$' || ctype_digit($p) ? "[$p]" : "['$p']", $parts));
    }, $text);

    // {$name} and {$name|modifier} become {{ $name }} and {{ $name | modifier }}
    $text = preg_replace('/(?<![{!])\{\s*(\$[^{}]+?)\s*\}(?![}!])/', '{{ $1 }}', $text);

    // {{ value | modifier:arguments }}
    $text = preg_replace_callback('/\{\{\s*([^|}]+?)\s*\|\s*(\w+)(?::([^}]*?))?\s*\}\}/', function (array $m): string {
        [, $value, $modifier] = $m;
        $arguments = array_map('trim', explode(':', $m[3] ?? ''));
        // ($name ?? '') needs no brackets of its own inside a call
        $inner = preg_match('/^\(((?:[^()]|\([^()]*\))*)\)$/', $value, $b) ? $b[1] : $value;
        return match ($modifier) {
            'urlsafe', 'outhtml', 'urlencode', 'nl2br', 'strip_tags' => "{!! $modifier($inner) !!}",
            'unescape' => "{!! outhtml($inner) !!}",
            'siLocal_number', 'siLocal_number_formatted' => "{!! siLocal::number($inner) !!}",
            'siLocal_number_clean', 'siLocal_number_trim', 'siLocal_date' => '{!! siLocal::' . substr($modifier, 8) . "($inner) !!}",
            'si_currency_display' => "{{ CurrencySignHelper::forDisplay($inner) }}",
            'count_characters' => "{{ strlen($inner) }}",
            'number_format' => "{!! number_format($inner, " . ($arguments[0] === '' ? '2' : $arguments[0]) . ') !!}',
            'truncate' => "{{ mb_strimwidth($inner, 0, " . ($arguments[0] === '' ? '80' : $arguments[0]) . ', ' . ($arguments[1] ?? "'...'") . ') }}',
            default => "{{ $value }}",
        };
    }, $text);

    // The same inside @if(...) and the like
    $text = preg_replace_callback('/(\$\w+(?:\[[^\]]*\])*)\s*\|\s*(urlsafe|outhtml|unescape|urlencode|nl2br|strip_tags|count_characters|si_currency_display|siLocal_(?:number(?:_clean|_trim|_formatted)?|date))\b/',
        fn (array $m): string => match ($m[2]) {
            'unescape' => 'outhtml',
            'count_characters' => 'strlen',
            'si_currency_display' => 'CurrencySignHelper::forDisplay',
            'siLocal_number_formatted' => 'siLocal::number',
            default => str_replace('siLocal_', 'siLocal::', $m[2]),
        } . "($m[1])", $text);

    // Blade does not see a directive that touches the word before it.
    $text = preg_replace('/(\w)@((?:end|else)?(?:if|foreach|for|while|unless|switch|isset|empty)|else|case|break|continue|php|endphp)\b/', '$1 @$2', $text);

    return preg_replace_callback('/\0(\d+)\0/', fn (array $m): string => $php[(int) $m[1]], $text);
}

foreach (array_slice($argv, 1) as $path) {
    $files = is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) : [$path];
    foreach ($files as $file) {
        $file = (string) $file;
        if (!str_ends_with($file, '.blade.php') || !is_file($file)) {
            continue;
        }
        $old = file_get_contents($file);
        $new = si_convert_template($old);
        if ($new !== $old) {
            copy($file, $file . '.old');
            file_put_contents($file, $new);
            echo "converted $file\n";
        }
    }
}
