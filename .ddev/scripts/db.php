<?php
/**
 * Database helper behind `ddev use-db`, `ddev seed` and `ddev test-db`.
 * Development only: runs inside the DDEV web container.
 */

if (PHP_SAPI !== 'cli' || getenv('IS_DDEV_PROJECT') !== 'true') {
    exit("Run this through ddev.\n");
}
chdir(dirname(__DIR__, 2));

const CONFIG  = 'config/custom.config.php';
const BACKUP  = 'config/custom.config.php.pre-ddev.bak';
const ALIASES = [
    'mariadb' => 'mariadb', 'mysql' => 'mariadb',
    'postgres' => 'postgres', 'postgresql' => 'postgres', 'pgsql' => 'postgres',
    'sqlite' => 'sqlite',
];

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function db_settings(string $db, string $name): array
{
    return [
        'mariadb'  => ['pdo_mysql', 'db', '3306', 'db', 'db', $name],
        'postgres' => ['pdo_pgsql', 'postgres', '5432', 'db', 'db', $name],
        'sqlite'   => ['pdo_sqlite', '', '', '', '', $name],
    ][$db];
}

/** Change keys in the [production] section, leaving the rest of the file alone. */
function write_config(array $values): void
{
    $content = file_get_contents(CONFIG);
    $parts = preg_split('/^(?=\[(?!production\])[^\]]+\])/m', $content, 2);
    foreach ($values as $key => $value) {
        $line = sprintf('%-35s = %s', $key, $value);
        $pattern = '/^' . preg_quote($key, '/') . '[ \t]*=.*$/m';
        if (preg_match($pattern, $parts[0])) {
            $parts[0] = preg_replace_callback($pattern, fn () => $line, $parts[0], 1);
        } else {
            $parts[0] = rtrim($parts[0]) . "\n" . $line . "\n\n";
        }
    }
    file_put_contents(CONFIG, implode('', $parts));
}

function read_config(): array
{
    return parse_ini_file(CONFIG, true, INI_SCANNER_RAW)['production'] ?? [];
}

/** The app caches reports and lists without noting which database they came from. */
function clear_data_cache(): void
{
    foreach (glob('tmp/cache/{dashboard,invoices_xml,payments_xml,reports,reports/*}/*.{json,xml}', GLOB_BRACE) as $file) {
        unlink($file);
    }
}

function use_db(string $db, ?string $name = null): void
{
    clear_data_cache();
    $name ??= $db === 'sqlite' ? 'simple_invoices' : 'db';
    [$adapter, $host, $port, $user, $password, $dbname] = db_settings($db, $name);
    write_config([
        'database.adapter'         => $adapter,
        'database.params.host'     => '"' . $host . '"',
        'database.params.port'     => '"' . $port . '"',
        'database.params.username' => '"' . $user . '"',
        'database.params.password' => '"' . $password . '"',
        'database.params.dbname'   => '"' . $dbname . '"',
    ]);
}

function current_db(): string
{
    return ['pdo_mysql' => 'mariadb', 'pdo_pgsql' => 'postgres', 'pdo_sqlite' => 'sqlite'][read_config()['database.adapter'] ?? ''] ?? 'mariadb';
}

/** Does the config already point at one of the DDEV databases? */
function is_ddev_config(): bool
{
    $c = read_config();
    return ($c['email.host'] ?? '') === 'localhost:1025'
        && (($c['database.adapter'] ?? '') === 'pdo_sqlite' || in_array($c['database.params.host'] ?? '', ['db', 'postgres'], true));
}

function init_config(): void
{
    if (!is_file(CONFIG)) {
        copy('config/config.php', CONFIG);
    } elseif (is_ddev_config()) {
        return;
    } elseif (!is_file(BACKUP)) {
        copy(CONFIG, BACKUP);
        echo 'Saved your existing config to ' . BACKUP . "\n";
    }
    use_db('mariadb');
    write_config([
        // Mailpit. The port is part of the host because the app only applies
        // email.smtpport when SMTP authentication is on.
        'email.host'               => '"localhost:1025"',
        'email.smtp_auth'          => 'false',
        'email.secure'             => '',
        'email.use_local_sendmail' => 'false',
    ]);
    echo "Simple Invoices is using MariaDB. Change it with: ddev use-db postgres|sqlite\n";
}

function connect(string $db, string $name): PDO
{
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    return match ($db) {
        'mariadb'  => new PDO("mysql:host=db;dbname=$name;charset=utf8mb4", 'root', 'root', $options),
        'postgres' => new PDO("pgsql:host=postgres;dbname=$name", 'db', 'db', $options),
        'sqlite'   => new PDO("sqlite:databases/sqlite/$name.sqlite", null, null, $options),
    };
}

function drop_db(string $db, string $name): void
{
    if ($db === 'sqlite') {
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink("databases/sqlite/$name.sqlite$suffix");
        }
    } elseif ($db === 'postgres') {
        connect($db, 'postgres')->exec("DROP DATABASE IF EXISTS \"$name\" WITH (FORCE)");
    } else {
        connect($db, 'mysql')->exec("DROP DATABASE IF EXISTS `$name`");
    }
}

function create_db(string $db, string $name): void
{
    drop_db($db, $name);
    if ($db === 'postgres') {
        connect($db, 'postgres')->exec("CREATE DATABASE \"$name\"");
    } elseif ($db === 'mariadb') {
        $pdo = connect($db, 'mysql');
        $pdo->exec("CREATE DATABASE `$name`");
        $pdo->exec("GRANT ALL ON `$name`.* TO 'db'@'%'");
    }
}

/** Small HTTP client that keeps the session cookie between requests. */
function http(string $query, ?array $post = null, bool $reset = false): array
{
    static $curl = null;
    if ($reset || $curl === null) {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_COOKIEFILE, '');
    }
    curl_setopt_array($curl, [
        CURLOPT_URL            => 'http://localhost/index.php' . ($query === '' ? '' : '?' . $query),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 60,
    ]);
    if ($post === null) {
        curl_setopt($curl, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);
    return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body === false ? curl_error($curl) : $body];
}

/** Recreate a database, run the app's own installer, then add the sample records. */
function seed(string $db, string $name): void
{
    create_db($db, $name);
    clear_data_cache();
    http('module=install&view=index', [
        'op' => 'install_database', 'install_language' => 'en_US',
        'install_admin_email' => 'demo@simpleinvoices.org', 'install_admin_password' => 'demo',
    ], true);

    $pdo = connect($db, $name);
    if ((int) $pdo->query('SELECT COUNT(*) FROM si_user')->fetchColumn() === 0) {
        throw new RuntimeException("The app's installer did not finish. See tmp/log/php.log");
    }
    $sample = json_decode(file_get_contents('databases/json/sample_data.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($sample as $table => $rows) {
        foreach ($rows as $row) {
            unset($row['id']);
            $row['domain_id'] = 1;
            $columns = array_keys($row);
            $sql = "INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')';
            $pdo->prepare($sql)->execute($row);
        }
    }
}

/** Queries that failed since the last call. The app logs these instead of showing them. */
function failed_query(): ?string
{
    static $offset = null;
    $log = 'tmp/log/php.log';
    clearstatcache();
    $size = is_file($log) ? filesize($log) : 0;
    $new = $offset !== null && $size > $offset ? file_get_contents($log, false, null, $offset) : '';
    $offset = $size;
    return preg_match('/Database query failed: (.+?)(?=\n\[\d|\z)/s', $new, $m) ? substr(preg_replace('/\s+/', ' ', $m[1]), 0, 600) : null;
}

function page_error(int $status, string $body): ?string
{
    $query = failed_query();
    if ($query !== null) {
        return $query;
    }
    if ($status !== 200) {
        return "HTTP $status";
    }
    if (preg_match('/(SQLSTATE\[.{0,200}|Dude, what happened.{0,200}|(?:Fatal|Parse) error.{0,300}|Uncaught .{0,300}|Template Error.{0,100})/s', $body, $m)) {
        return trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
    }
    return null;
}

function smoke_test(string $db): int
{
    $failed = 0;
    $check = function (string $label, ?string $error) use (&$failed): void {
        if ($error !== null) {
            $failed++;
        }
        echo $error === null ? "  ok    $label\n" : "  FAIL  $label: $error\n";
    };

    $name = 'si_test';
    use_db($db, $name);
    failed_query();

    create_db($db, $name);
    [, $body] = http('module=install&view=index', ['op' => 'install_database'], true);
    $tables = connect($db, $name)->query($db === 'sqlite'
        ? "SELECT COUNT(*) FROM sqlite_master WHERE name = 'si_user'"
        : "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'si_user' AND table_schema IN ('$name', 'public')")->fetchColumn();
    $check('installer needs an admin login', (int) $tables === 0 ? null : 'it installed without one');
    try {
        seed($db, $name);
        $check('install and sample data', null);
    } catch (Throwable $e) {
        $check('install and sample data', $e->getMessage());
        return $failed;
    }

    exec('php cli/run_patches.php 2>&1', $out, $code);
    $out = implode("\n", $out);
    $check('run SQL patches', $code === 0 && str_contains($out, 'up to date') ? page_error(200, $out) : substr($out, -300));

    [, $body] = http('module=auth&view=login', null, true);
    preg_match('/name="csrfprotectionbysr" value="([^"]+)"/', $body, $m);
    [$status, $body] = http('module=auth&view=login', [
        'action' => 'login', 'csrfprotectionbysr' => $m[1] ?? '',
        'user' => 'demo@simpleinvoices.org', 'pass' => 'demo',
    ]);
    $check('log in', page_error($status, $body) ?? (str_contains($body, 'id="frmLogin"') ? 'still on the login page' : null));

    if (str_contains($body, 'id="frmLogin"')) {
        return $failed; // every other page would just show the login form
    }

    $pdo = connect($db, $name);
    $id = fn (string $table, string $key = 'id') => (int) $pdo->query("SELECT MIN($key) FROM $table WHERE domain_id = 1")->fetchColumn();
    $product = $id('si_products');
    [$status, $body] = http('module=invoices&view=save', [
        'action' => 'insert', 'type' => '2', 'biller_id' => $id('si_biller'), 'customer_id' => $id('si_customers'),
        'preference_id' => $id('si_preferences', 'pref_id'), 'date' => date('Y-m-d'), 'note' => 'DDEV test',
        'max_items' => '0', 'quantity0' => '2', 'products0' => $product, 'description0' => '', 'unit_price0' => '10.50',
        'customField1' => '', 'customField2' => '', 'customField3' => '', 'customField4' => '',
    ]);
    $invoice = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM si_invoices')->fetchColumn();
    $total = $pdo->query("SELECT SUM(gross_total) FROM si_invoice_items WHERE invoice_id = $invoice")->fetchColumn();
    $check('create invoice', page_error($status, $body) ?? ((float) $total === 21.0 ? null : 'expected a total of 21, got ' . var_export($total, true)));

    [$status, $body] = http('module=tax_rates&view=save', [
        'op' => 'insert_tax_rate', 'tax_description' => 'DDEV tax', 'tax_percentage' => '5', 'type' => '%', 'tax_enabled' => '1',
    ]);
    $saved = (int) $pdo->query("SELECT COUNT(*) FROM si_tax WHERE tax_description = 'DDEV tax'")->fetchColumn();
    $check('create tax rate', page_error($status, $body) ?? ($saved === 1 ? null : 'it was not saved'));

    // Dates outside the range must match nothing, even with SQL added to them.
    foreach (['statement&view=index', 'reports&view=report_invoice_profit'] as $page) {
        $rows = [];
        foreach ([date('Y-m-d'), '2000-01-02', "2000-01-02' OR '1'='1"] as $end) {
            clear_data_cache();
            [$status, $body] = http("module=$page", [
                'submit' => '1', 'filter_by_date' => 'yes', 'start_date' => '2000-01-01', 'end_date' => $end,
            ]);
            $rows[] = substr_count($body, '<tr');
        }
        $check("date filter: $page", page_error($status, $body)
            ?? ($rows[0] <= $rows[1] ? 'the invoice is missing (rows: ' . implode(', ', $rows) . ')' : ($rows[2] === $rows[1] ? null : 'SQL injection through the end date (rows: ' . implode(', ', $rows) . ')')));
    }

    $subject = "DDEV test $db " . bin2hex(random_bytes(4));
    [$status, $body] = http("module=invoices&view=email&stage=2&id=$invoice", [
        'email_from' => 'from@example.com', 'email_to' => 'to@example.com', 'email_bcc' => '',
        'email_subject' => $subject, 'email_notes' => 'Test',
    ]);
    $mail = (string) @file_get_contents('http://localhost:8025/api/v1/search?query=' . urlencode("subject:\"$subject\""));
    $found = json_decode($mail, true)['messages'][0]['Attachments'] ?? null;
    $check('email invoice to Mailpit', page_error($status, $body) ?? ($found === 1 ? null : 'no message with one attachment arrived'));

    $pages = [
        'module=index&view=index',
        "module=invoices&view=quick_view&id=$invoice",
        "module=invoices&view=details&id=$invoice&action=view",
        "module=export&view=invoice&id=$invoice&format=print",
    ];
    foreach (glob('modules/*/{manage,xml,add}.php', GLOB_BRACE) as $file) {
        $pages[] = 'module=' . basename(dirname($file)) . '&view=' . basename($file, '.php');
    }
    foreach (['date_between', 'money_owed', 'paid', 'draft', 'real'] as $having) {
        $pages[] = "module=invoices&view=xml&having=$having";
    }
    foreach (['invoices' => 'c.name', 'customers' => 'c.name', 'products' => 'description', 'billers' => 'name'] as $module => $field) {
        $pages[] = "module=$module&view=xml&query=a&qtype=$field";
    }
    foreach (['customers' => 'si_customers', 'products' => 'si_products', 'billers' => 'si_biller'] as $module => $table) {
        $pages[] = "module=$module&view=details&id=" . $id($table) . '&action=view';
    }
    $pages[] = 'module=statement&view=index';
    foreach (glob('modules/reports/*.php') as $file) {
        $pages[] = 'module=reports&view=' . basename($file, '.php');
    }
    foreach ($pages as $page) {
        [$status, $body] = http($page);
        $check($page, page_error($status, $body));
    }

    [$status, $body] = http("module=export&view=invoice&id=$invoice&format=pdf");
    $check('invoice PDF', page_error($status, $body) ?? (str_starts_with($body, '%PDF') ? null : 'not a PDF: ' . substr(trim(strip_tags($body)), 0, 150)));

    return $failed;
}

$command = $argv[1] ?? '';
$choice  = $argv[2] ?? '';

switch ($command) {
    case 'init':
        init_config();
        break;

    case 'use':
        init_config();
        if ($choice !== '') {
            $db = ALIASES[strtolower($choice)] ?? fail('Choose one of: mariadb, postgres, sqlite');
            use_db($db);
        }
        echo 'Current database: ' . current_db() . "\n";
        break;

    case 'seed':
        init_config();
        $db = current_db();
        if ($choice !== '--yes' && $choice !== '-y') {
            echo "This deletes everything in the $db dev database and loads sample data. Continue? [y/N] ";
            if (strtolower(trim((string) fgets(STDIN))) !== 'y') {
                fail('Cancelled.');
            }
        }
        seed($db, trim(read_config()['database.params.dbname'], '"'));
        echo "Loaded sample data into $db. Log in with demo@simpleinvoices.org / demo\n";
        break;

    case 'test':
        init_config();
        $dbs = $choice === '' ? ['mariadb', 'postgres', 'sqlite'] : [ALIASES[strtolower($choice)] ?? fail('Choose one of: mariadb, postgres, sqlite')];
        $original = file_get_contents(CONFIG);
        $restore = function () use ($original): void {
            file_put_contents(CONFIG, $original);
            clear_data_cache();
        };
        register_shutdown_function($restore);
        pcntl_async_signals(true);
        pcntl_signal(SIGINT, fn () => exit(130));
        pcntl_signal(SIGTERM, fn () => exit(143));
        write_config(['authentication.enabled' => 'true']);
        $summary = [];
        foreach ($dbs as $db) {
            echo "\n== $db\n";
            $summary[$db] = smoke_test($db);
            drop_db($db, 'si_test');
        }
        echo "\n";
        foreach ($summary as $db => $failed) {
            echo str_pad($db, 10) . ($failed === 0 ? 'passed' : "$failed failed") . "\n";
        }
        exit(array_sum($summary) === 0 ? 0 : 1);

    default:
        fail('Usage: db.php init|use|seed|test');
}
