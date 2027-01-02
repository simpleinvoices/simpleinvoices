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

/** Upgrade a 2013 database under the strict rules current MySQL uses by default. */
function upgrade_test(callable $check): void
{
    $name = 'si_test_old';
    create_db('mariadb', $name);
    $root = connect('mariadb', $name);
    $mode = $root->query('SELECT @@GLOBAL.sql_mode')->fetchColumn();
    try {
        $root->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        $root->exec(file_get_contents(__DIR__ . '/2013.1.beta.8.sql'));
        $root = connect('mariadb', $name);
        for ($i = 0; $i <= 293; $i++) {
            $root->exec("INSERT INTO si_sql_patchmanager (sql_patch_ref, sql_patch, sql_release, sql_statement) VALUES ($i, 'old', '', '')");
        }
        $root->exec("SET GLOBAL sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        use_db('mariadb', $name);
        failed_query();

        // A patch that cannot work must stop the upgrade and stay pending.
        $root->exec('RENAME TABLE si_payment TO si_payment_away');
        exec('php cli/run_patches.php 2>&1', $out, $code);
        $last = (int) $root->query('SELECT MAX(sql_patch_ref) FROM si_sql_patchmanager')->fetchColumn();
        $check('upgrade stops at a failed patch', $code === 1 && $last === 300 ? null : "exit $code, last patch $last: " . substr(implode(' ', $out), -300));
        $root->exec('RENAME TABLE si_payment_away TO si_payment');
        failed_query();

        $out = [];
        exec('php cli/run_patches.php 2>&1', $out, $code);
        $check('upgrade from 2013.1.beta.8', $code === 0 ? page_error(200, implode("\n", $out)) : substr(implode(' ', $out), -400));
        $row = $root->query('SELECT denorm_invoice_total, denorm_amount_paid, denorm_currency_code FROM si_invoices ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM);
        $check('upgraded invoice has its total, payment and currency', [(float) $row[0], (float) $row[1], $row[2]] === [719.0, 4.0, 'USD'] ? null : json_encode($row));
        $done = $root->query('SELECT COUNT(*) FROM si_sql_patchmanager WHERE sql_patch_ref IN (360, 386, 388)')->fetchColumn();
        $settings = $root->query('SELECT COUNT(*) FROM si_global_config')->fetchColumn();
        $root->query('SELECT coinbase_api_secret, paymentsgateway_secure_key, paymentsgateway_webhook_key FROM si_biller');
        $check('upgrade adds the global settings and payment columns', (int) $done === 3 && $settings > 0 ? null : "$done of 3 patches, $settings settings");
    } catch (Throwable $e) {
        $check('upgrade from 2013.1.beta.8', $e->getMessage());
    } finally {
        connect('mariadb', 'mysql')->exec('SET GLOBAL sql_mode = ' . $root->quote($mode));
        drop_db('mariadb', $name);
    }
}

/** The current session's next request, for running it alongside others. */
function http_handle(string $query, array $post): CurlHandle
{
    $curl = http('module=options&view=help')[2];
    curl_setopt_array($curl, [
        CURLOPT_URL => "http://localhost/index.php?$query", CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post),
    ]);
    return $curl;
}

/** Small HTTP client that keeps the session cookie between requests. */
function http(string $query, ?array $post = null, bool $reset = false, array $headers = [], ?string $json = null): array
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
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    if ($post === null) {
        curl_setopt($curl, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $json === 'multipart' ? $post : ($json ?? http_build_query($post)));
    }
    $body = curl_exec($curl);
    return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body === false ? curl_error($curl) : $body, $curl];
}

/** The newest email in Mailpit that matches a search. */
function find_email(string $search): ?array
{
    $found = json_decode((string) @file_get_contents('http://localhost:8025/api/v1/search?query=' . urlencode($search)), true)['messages'][0] ?? null;
    return $found ? json_decode((string) @file_get_contents('http://localhost:8025/api/v1/message/' . $found['ID']), true) : null;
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

/** Sign in with a fresh session. Customers use their own login page. */
function log_in(string $email, string $password, string $customerOf = ''): array
{
    $customer = $customerOf !== '';
    $page = 'module=auth&view=' . ($customer ? 'customer_login&domain=' . urlencode($customerOf) : 'login');
    [, $body] = http($page, null, true);
    preg_match('/name="csrfprotectionbysr" value="([^"]+)"/', $body, $m);
    return http($page, [
        'action' => $customer ? 'customer_login' : 'login', 'csrfprotectionbysr' => $m[1] ?? '',
        'user' => $email, 'pass' => $password, 'portal_domain_id' => '1',
    ]);
}

/** Try known attacks. Each one must fail. */
function security_test(PDO $pdo, int $invoice, callable $check): void
{
    $count = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
    $refused = fn (string $body) => str_contains($body, 'not allowed') || str_contains($body, 'Access denied') || str_contains($body, 'Access Denied');
    $user = function (string $email, int $role, int $linked) use ($pdo): void {
        $pdo->prepare('INSERT INTO si_user (email, name, password, role_id, domain_id, enabled, user_id, auth_staff_email, auth_customer_key)
            VALUES (?, ?, ?, ?, 1, 1, ?, ?, ?)')->execute([
            $email, $email, password_hash('test', PASSWORD_BCRYPT), $role, $linked,
            $role === 5 ? null : $email, $role === 5 ? "1:$email" : null,
        ]);
    };
    [$customer, $biller] = $pdo->query("SELECT customer_id, biller_id FROM si_invoices WHERE id = $invoice")->fetch(PDO::FETCH_NUM);

    failed_query();
    http("module=customers&view=details&id=$customer&action=view", ['rp' => '5 OFFSET 0 INJECTED', 'page' => '1']);
    $check('security: SQL in the page size', failed_query());

    $before = $count('SELECT COUNT(*) FROM si_invoices');
    http("module=invoices&view=duplicate&id=$invoice", null, false, ['Sec-Fetch-Site: cross-site', 'Referer: https://evil.example/']);
    $check('security: link from another site', $count('SELECT COUNT(*) FROM si_invoices') === $before ? null : 'it duplicated an invoice');
    [$status, $body] = http("module=invoices&view=duplicate&id=$invoice", null, false, ['Sec-Fetch-Site: same-origin']);
    $check('duplicate an invoice', page_error($status, $body) ?? ($count('SELECT COUNT(*) FROM si_invoices') === $before + 1 ? null : 'no copy was made'));
    http('module=tax_rates&view=save', ['op' => 'insert_tax_rate', 'tax_description' => 'Forged', 'tax_percentage' => '5', 'type' => '%', 'tax_enabled' => '1'], false, ['Origin: https://evil.example']);
    $check('security: form from another site', $count("SELECT COUNT(*) FROM si_tax WHERE tax_description = 'Forged'") === 0 ? null : 'it was saved');
    http('module=tax_rates&view=save', ['op' => 'insert_tax_rate', 'tax_description' => 'Own site', 'tax_percentage' => '5', 'type' => '%', 'tax_enabled' => '1'], false, ['Origin: http://localhost']);
    $check('form from our own site still works', $count("SELECT COUNT(*) FROM si_tax WHERE tax_description = 'Own site'") === 1 ? null : 'it was blocked');

    $pdo->exec("UPDATE si_invoices SET custom_field1 = '<script>xss' WHERE id = $invoice");
    $bad = [];
    foreach (["quick_view&id=$invoice", "details&id=$invoice&action=view"] as $page) {
        [, $body] = http("module=invoices&view=$page");
        if (str_contains($body, '<script>xss') || !str_contains($body, '&lt;script&gt;xss')) {
            $bad[] = $page;
        }
    }
    $check('security: script in a custom field', $bad ? 'not escaped on ' . implode(', ', $bad) : null);

    // A customer may see their own invoices and nothing else.
    $user('customer@example.com', 5, (int) $customer);
    [, $body] = log_in('customer@example.com', 'test', (string) $pdo->query('SELECT name FROM si_user_domain WHERE id = 1')->fetchColumn());
    $check('customer can log in', str_contains($body, 'module=auth&view=logout') || str_contains($body, 'module=auth&amp;view=logout') ? null : 'login failed');
    [, $body] = http("module=invoices&view=quick_view&id=$invoice");
    $check('customer can open their invoice', page_error(200, $body) ?? ($refused($body) ? 'denied' : null));
    [$status, $body] = http("module=export&view=invoice&id=$invoice&format=pdf");
    $check('customer can download their PDF', str_starts_with($body, '%PDF') ? null : 'not a PDF');
    foreach (['customers&view=xml&action=view&id=' . $customer, 'payments&view=manage&action=ach', 'export&view=payment&action=invoice&id=1',
        'invoices&view=details&id=' . $invoice, 'invoices&view=email&id=' . $invoice, 'api&view=recur&id=' . $invoice, 'options&view=backup_database_ajax&op=view_json'] as $page) {
        [, $body] = http("module=$page");
        $check("security: customer opens $page", $refused($body) ? null : 'it was allowed');
    }
    $payments = $count('SELECT COUNT(*) FROM si_payment');
    http('module=payments&view=save&action=ach', ['process_payment' => '1', 'invoice_id' => $invoice, 'ac_amount' => '21', 'ac_notes' => '', 'ac_date' => date('Y-m-d'), 'ac_payment_type' => '1']);
    http('module=api&view=paymentsgateway_webhook&domain_id=1', [], false, ['Content-Type: application/json'], json_encode(['type' => 'transaction.sale', 'environment' => 'live',
        'transaction' => ['transaction_id' => 'forged1', 'order_number' => "1-$invoice", 'subtotal_amount' => 21, 'response' => ['response_code' => 'A01']]]));
    http('module=api&view=coinbase_webhook&domain_id=1', [], false, ['Content-Type: application/json'], json_encode(['eventType' => 'checkout.payment.success',
        'id' => 'forged2', 'metadata' => ['invoice_id' => $invoice, 'domain_id' => 1, 'amount' => '21']]));
    http('module=invoices&view=save', ['action' => 'edit', 'type' => '2', 'id' => $invoice, 'note' => 'forged']);
    $check('security: customer forges a payment', $count('SELECT COUNT(*) FROM si_payment') === $payments ? null : 'it was recorded');
    $check('security: customer edits an invoice', $count("SELECT COUNT(*) FROM si_invoices WHERE note = 'forged'") === 0 ? null : 'it was saved');

    // Signed in as staff, the webhook itself must refuse the forgery.
    $user('domain@example.com', 2, 0);
    log_in('domain@example.com', 'test');
    foreach (['coinbase' => ['eventType' => 'checkout.payment.success', 'id' => 'forged3', 'metadata' => ['invoice_id' => $invoice, 'domain_id' => 1, 'amount' => '21']],
        'adyen' => ['notificationItems' => [['NotificationRequestItem' => ['eventCode' => 'AUTHORISATION', 'success' => 'true', 'merchantReference' => "1|$biller|1", 'pspReference' => 'forged4', 'amount' => ['value' => 2100]]]]]] as $gateway => $event) {
        http("module=api&view={$gateway}_webhook&domain_id=1", [], false, ['Content-Type: application/json'], json_encode($event));
    }
    $check('security: unsigned payment webhooks', $count('SELECT COUNT(*) FROM si_payment') === $payments ? null : 'a payment was recorded');
    [, $body] = http('module=options&view=backup_database_ajax&op=view_json');
    $check('security: organisation admin reads the full backup', $refused($body) ? null : 'it was allowed');
    [, $body] = http('module=user&view=add');
    preg_match_all('/name="csrfprotectionbysr" value="([^"]+)"/', $body, $m);
    $m[1] = end($m[1]); // the menu has a form of its own first
    $add = fn (string $email, int $role) => http('module=user&view=save', ['op' => 'insert_user', 'csrfprotectionbysr' => $m[1] ?? '', 'email' => $email, 'name' => 'x', 'password_field' => 'test', 'role' => $role, 'enabled' => '1', 'user_id' => '0']);
    $add('root@example.com', 1);
    $check('security: organisation admin creates a full admin', $count("SELECT COUNT(*) FROM si_user WHERE email = 'root@example.com'") === 0 ? null : 'it was created');
    $add('staff@example.com', 3);
    $check('organisation admin can still add staff', $count("SELECT COUNT(*) FROM si_user WHERE email = 'staff@example.com'") === 1 ? null : 'it was blocked');

    // A biller may edit their own invoices only.
    $user('biller@example.com', 6, (int) $biller + 1000);
    log_in('biller@example.com', 'test');
    http('module=invoices&view=save', ['action' => 'edit', 'type' => '2', 'id' => $invoice, 'note' => 'forged', 'max_items' => '-1']);
    $check("security: biller edits another biller's invoice", $count("SELECT COUNT(*) FROM si_invoices WHERE note = 'forged'") === 0 ? null : 'it was saved');

    for ($i = 0; $i < 10; $i++) {
        log_in('staff@example.com', 'wrong');
    }
    [, $body] = log_in('staff@example.com', 'test');
    $check('security: password guessing is slowed down', str_contains($body, 'Too many failed logins') ? null : 'no limit');
    array_map('unlink', glob('tmp/cache/login_*.json'));

    foreach (['databases/json/essential_data.json', 'databases/sqlite/simple_invoices.sqlite', 'config/config.php', 'cli/run_patches.php', 'tmp/log/si.log', 'vendor/composer/installed.json', '.git/config', 'composer.lock'] as $file) {
        $curl = curl_init("http://localhost/$file");
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $check("security: download $file", $status === 403 ? null : "HTTP $status");
    }
    failed_query();
}

/**
 * Send payment notices the way processors do: with no login. They go to a second
 * organisation, because a page without a login falls back to the first one.
 */
function payment_notice_test(PDO $pdo, int $invoice, callable $check): void
{
    $copy = function (string $table, string $where, array $changes) use ($pdo): int {
        $row = $changes + $pdo->query("SELECT * FROM $table WHERE $where")->fetch(PDO::FETCH_ASSOC);
        unset($row['id']);
        $columns = array_keys($row);
        $pdo->prepare("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
        return (int) $pdo->query("SELECT MAX(id) FROM $table")->fetchColumn();
    };
    $inbox  = 'biller' . bin2hex(random_bytes(4)) . '@example.com';
    $domain = $copy('si_user_domain', 'id = 1', ['name' => 'second']);
    $biller = $copy('si_biller', 'id = (SELECT MIN(id) FROM si_biller)', [
        'domain_id' => $domain, 'email' => $inbox, 'stripe_secret_key' => 'sk_test_x', 'stripe_webhook_secret' => 'whsec_test',
        'coinbase_webhook_secret' => 'cbsecret', 'paymentsgateway_webhook_key' => 'fortekey', 'paymentsgateway_test_mode' => 1, 'authorizenet_signature_key' => 'ABCDEF0123456789', 'adyen_hmac_key' => 'abcdef0123456789',
    ]);
    $copy('si_system_defaults', "name = 'language' AND domain_id = 1", ['domain_id' => $domain, 'value' => 'de_DE']);
    $target = $copy('si_invoices', "id = $invoice", ['domain_id' => $domain, 'biller_id' => $biller, 'index_id' => 77]);
    $copy('si_invoice_items', "invoice_id = $invoice", ['domain_id' => $domain, 'invoice_id' => $target]);
    // Same invoice number under another preference: the notice must still find the right one.
    $pref = (int) $pdo->query("SELECT preference_id FROM si_invoices WHERE id = $target")->fetchColumn();
    $twin = $copy('si_invoices', "id = $target", ['preference_id' => $pref + 1]);

    $adyen = ['pspReference' => 'adyen1', 'originalReference' => '', 'merchantAccountCode' => 'M', 'merchantReference' => "$domain|$biller|77-$target",
        'amount' => ['value' => 100, 'currency' => 'USD'], 'eventCode' => 'AUTHORISATION', 'success' => 'true'];
    $signed = implode(':', ['adyen1', '', 'M', $adyen['merchantReference'], '100', 'USD', 'AUTHORISATION', 'true']);
    $adyenNotice = fn (string $sig) => json_encode(['notificationItems' => [['NotificationRequestItem' => $adyen + ['additionalData' => ['hmacSignature' => $sig]]]]]);
    $stripe = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_1', 'object' => 'checkout.session', 'amount_total' => 100, 'payment_intent' => 'stripe1', 'metadata' => ['invoice_id' => $target, 'domain_id' => $domain]]]]);
    $coinbase = json_encode(['eventType' => 'checkout.payment.success', 'id' => 'coinbase1', 'metadata' => ['invoice_id' => (string) $target, 'amount' => '1.00']]);
    $forte = json_encode(['type' => 'transaction.sale', 'environment' => 'sandbox', 'transaction' => ['transaction_id' => 'paymentsgateway1', 'order_number' => "77-$target",
        'subtotal_amount' => 1, 'authorization_amount' => 1.5, 'response' => ['response_code' => 'A01']]]);
    $authorize = json_encode(['eventType' => 'net.authorize.payment.authcapture.created', 'payload' => ['id' => 'authorize1', 'authAmount' => 1, 'invoiceNumber' => "77-$target"]]);
    $now = time();
    $coinbaseHeader = fn (string $json) => "X-Webhook-Signature: t=$now,h=content-type,v1=" . hash_hmac('sha256', "$now.content-type.application/json.$json", 'cbsecret');
    $forteUrl = "http://localhost/index.php?module=api&view=paymentsgateway_webhook&biller_id=$biller&domain_id=$domain";
    $forteHeader = "X-Forte-Utc-Time: 1\r\nX-Forte-Signature: ";

    // [body, genuine header, fake header, body of the fake]
    $notices = [
        'stripe'       => [$stripe, "Stripe-Signature: t=$now,v1=" . hash_hmac('sha256', "$now.$stripe", 'whsec_test'), "Stripe-Signature: t=$now,v1=" . str_repeat('0', 64), $stripe],
        'coinbase'     => [$coinbase, $coinbaseHeader($coinbase), "X-Webhook-Signature: t=$now,h=content-type,v1=00", $coinbase],
        'paymentsgateway' => [$forte, $forteHeader . hash_hmac('sha256', "$forteUrl|$forte|1", 'fortekey'), $forteHeader . '00', $forte],
        'authorizenet' => [$authorize, 'X-ANET-Signature: sha512=' . strtoupper(hash_hmac('sha512', $authorize, 'ABCDEF0123456789')), 'X-ANET-Signature: sha512=00', $authorize],
        'adyen'        => [$adyenNotice(base64_encode(hash_hmac('sha256', $signed, hex2bin('abcdef0123456789'), true))), 'X-Test: 1', 'X-Test: 1', $adyenNotice('fake')],
    ];
    $recorded = fn () => (int) $pdo->query('SELECT COUNT(*) FROM si_payment WHERE online_payment_id IS NOT NULL AND online_payment_id <> \'\'')->fetchColumn();
    failed_query();
    foreach ($notices as $gateway => [$body, $genuine, $fake, $fakeBody]) {
        $send = fn (string $json, string $header) => http("module=api&view={$gateway}_webhook&biller_id=$biller&domain_id=$domain", [], true, ['Content-Type: application/json', $header], $json);
        $start = $recorded();
        $send($fakeBody, $fake);
        $check("security: fake $gateway notice", $recorded() === $start ? null : 'a payment was recorded');
        [$status, $reply] = $send($body, $genuine);
        $right = (int) $pdo->query("SELECT COUNT(*) FROM si_payment WHERE online_payment_id LIKE '$gateway%' AND ac_inv_id = $target AND domain_id = $domain AND ac_amount = 1")->fetchColumn();
        $gateway === 'authorizenet' && $right = (int) $pdo->query("SELECT COUNT(*) FROM si_payment WHERE online_payment_id = 'authorize1' AND ac_inv_id = $target AND domain_id = $domain AND ac_amount = 1")->fetchColumn();
        $check("$gateway notice is recorded", page_error($status, $reply) ?? ($right === 1 ? null : 'not on the right invoice: ' . substr(strip_tags($reply), 0, 150)));
        $send($body, $genuine);
        $check("$gateway notice sent twice", $recorded() === $start + 1 ? null : 'counted ' . ($recorded() - $start) . ' times');
    }
    $paid = (float) $pdo->query("SELECT denorm_amount_paid FROM si_invoices WHERE id = $target")->fetchColumn();
    $check('invoice shows the payments', $paid === 5.0 ? null : "paid is $paid, expected 5");
    $mail = json_decode((string) @file_get_contents('http://localhost:8025/api/v1/search?query=' . urlencode("to:$inbox")), true);
    $check('biller is emailed about each payment', ($mail['messages_count'] ?? 0) === 5 ? null : ($mail['messages_count'] ?? 0) . ' emails, expected 5');
    $mail = find_email("to:$inbox");
    $check('payment notice in German', str_contains($mail['Subject'] ?? '', 'Zahlung eingegangen - Rechnung Nr. 77') && preg_match('/Rechnung: 77\s*\n\s*Betrag: 1\.00/', $mail['Text']) ? null : json_encode([$mail['Subject'] ?? null, $mail['Text'] ?? null]));
    // The same notice arriving several times at the same moment must still count once.
    $body  = str_replace('coinbase1', 'coinbase2', $coinbase);
    $multi = curl_multi_init();
    for ($i = 0; $i < 6; $i++) {
        $curl = curl_init("http://localhost/index.php?module=api&view=coinbase_webhook&biller_id=$biller&domain_id=$domain");
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', $coinbaseHeader($body)]]);
        curl_multi_add_handle($multi, $curl);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running);
    $times = (int) $pdo->query("SELECT COUNT(*) FROM si_payment WHERE online_payment_id = 'coinbase2'")->fetchColumn();
    $check('same notice six times at once', $times === 1 ? null : "counted $times times");
    [, $body] = http("module=api&view=mollie_webhook&biller_id=$biller&domain_id=$domain", ['id' => 'tr_fake'], true);
    $check('mollie notice page needs no login', str_contains($body, 'Mollie not configured') ? null : substr(strip_tags($body), 0, 150));
    [, $body] = http("module=api&view=paypal_webhook&biller_id=$biller&domain_id=$domain", [], true, ['Content-Type: application/json'], '{}');
    $check('paypal notice page needs no login', str_contains($body, 'name="pass"') ? 'it asked for a login' : null);
    foreach (['recur&id=' . $invoice, 'stripe_checkout&id=' . $invoice, 'paymentsgateway_checkout&id=' . $invoice] as $page) {
        [, $body] = http("module=api&view=$page", null, true);
        $check("security: api page $page still needs a login", str_contains($body, 'name="pass"') ? null : 'it opened');
    }
}

function logo_test(PDO $pdo, int $invoice, callable $check): void
{
    $biller = (int) $pdo->query("SELECT biller_id FROM si_invoices WHERE id = $invoice")->fetchColumn();
    $row = $pdo->query("SELECT * FROM si_biller WHERE id = $biller")->fetch(PDO::FETCH_ASSOC);
    $logo = fn () => (string) $pdo->query("SELECT logo FROM si_biller WHERE id = $biller")->fetchColumn();
    $upload = function (string $content) use ($row, $biller): array {
        $file = tempnam('/tmp', 'logo');
        file_put_contents($file, $content);
        $result = http("module=billers&view=save&id=$biller", array_map('strval', $row)
            + ['op' => 'edit_biller', 'save_biller' => '1', 'existing_logo' => '', 'logo_file' => new CURLFile($file, 'image/png', 'logo.png')], false, [], 'multipart');
        unlink($file);
        return $result;
    };

    [$status, $body] = $upload('<?php echo 1;');
    $check('logo that is not an image', page_error($status, $body) ?? ($logo() === (string) $row['logo'] && str_contains($body, 'not a PNG') ? null : 'no warning, or it was saved'));

    $image = imagecreatetruecolor(137, 41); // an unusual size, to find it in the PDF
    ob_start();
    imagepng($image);
    [$status, $body] = $upload(ob_get_clean());
    $file = 'templates/invoices/logos/' . basename($logo());
    $check('logo upload without S3', page_error($status, $body) ?? ($logo() !== (string) $row['logo'] && is_file($file) ? null : 'it was not saved: ' . substr(trim(strip_tags($body)), 0, 200)));
    [, $body] = http("module=export&view=invoice&id=$invoice&format=pdf");
    $check('logo in the PDF', preg_match('~/Width 137\s*/Height 41~', $body) ? null : 'the image is missing');
    if (preg_match('/^logo_1_[a-f0-9]{24}\.png$/', $logo())) {
        unlink($file);
    }
}

/** Totals, numbering, recurring invoices, lists and reports. */
function billing_test(PDO $pdo, int $invoice, callable $check): void
{
    require_once 'include/class/cron.php';
    require_once 'include/class/siLocal.php';
    $value = fn (string $sql) => $pdo->query($sql)->fetchColumn();
    $newest = fn () => (int) $value('SELECT MAX(id) FROM si_invoices');
    $totals = fn (int $id) => array_map(floatval(...), $pdo->query("SELECT denorm_invoice_total, denorm_amount_owing,
        (SELECT SUM(total) FROM si_invoice_items WHERE invoice_id = $id) FROM si_invoices WHERE id = $id")->fetch(PDO::FETCH_NUM));
    $right = fn (array $t) => $t[0] > 0 && $t[0] === $t[1] && $t[0] === $t[2];
    $first = $pdo->query("SELECT * FROM si_invoices WHERE id = $invoice")->fetch(PDO::FETCH_ASSOC);
    $customer = (int) $first['customer_id'];

    $numbers = array_map(fn ($n) => siLocal::number_clean($n), ['100', '140.500', '100.00', '0', '0.25']);
    $check('trailing zeros', $numbers === ['100', '140.5', '100', '0', '.25'] ? null : implode(', ', $numbers));

    $dates = [
        ['2026-01-31', '2026-02-28', 'month', 1, true], ['2026-01-31', '2026-03-28', 'month', 1, false],
        ['2026-01-31', '2026-03-31', 'month', 1, true], ['2026-01-15', '2026-02-15', 'month', 2, false],
        ['2024-02-29', '2027-02-28', 'year', 1, true], ['2024-01-01', '2026-09-28', 'week', 1, true],
        ['2024-01-01', '2026-09-29', 'week', 1, false], ['2024-01-01', '2026-09-28', 'day', 3, false],
    ];
    $bad = array_filter($dates, fn ($d) => cron::is_due(...array_slice($d, 0, 4)) !== $d[4]);
    $check('recurring dates', $bad ? json_encode(array_values($bad)) : null);

    $term = (int) $value('SELECT MAX(term_id) FROM si_payment_terms WHERE domain_id = 1');
    $pdo->exec("UPDATE si_invoices SET payment_term_id = $term WHERE id = $invoice");
    [$status, $body] = http("module=invoices&view=duplicate&id=$invoice");
    $copy = $newest();
    $due = $value("SELECT due_date FROM si_invoices WHERE id = $copy");
    $check('duplicate has its total and due date', page_error($status, $body) ?? ($copy > $invoice && $right($totals($copy)) && $due ? null : json_encode([$totals($copy), $due])));

    // A weekly schedule that is 1,001 days old, and one whose last day is today.
    $pdo->exec('DELETE FROM si_cron');
    $add = $pdo->prepare("INSERT INTO si_cron (domain_id, invoice_id, start_date, end_date, recurrence, recurrence_type, email_biller, email_customer) VALUES (1, $invoice, ?, ?, 1, ?, 0, 0)");
    $add->execute([date('Y-m-d', strtotime('-1001 days')), date('Y-m-d', strtotime('+1 year')), 'week']);
    $add->execute([date('Y-m-d'), date('Y-m-d'), 'day']);
    http('module=api&view=cron');
    [$status, $body] = http('module=api&view=cron');
    $made = $newest() - $copy;
    $check('old and last-day schedules run once', page_error($status, $body) ?? ($made === 2 ? null : "$made invoices, expected 2"));
    $check('recurring invoice has its total', $right($totals($newest())) ? null : json_encode($totals($newest())));
    $pdo->exec('DELETE FROM si_cron');

    // Separate logins, because requests that share a session wait for each other.
    $before = $newest();
    $multi = curl_multi_init();
    $form = ['action' => 'insert', 'type' => '2', 'biller_id' => $first['biller_id'], 'customer_id' => $customer,
        'preference_id' => $first['preference_id'], 'date' => date('Y-m-d'), 'note' => '', 'max_items' => '0', 'quantity0' => '1',
        'products0' => $value("SELECT product_id FROM si_invoice_items WHERE invoice_id = $invoice"), 'description0' => '', 'unit_price0' => '5',
        'customField1' => '', 'customField2' => '', 'customField3' => '', 'customField4' => ''];
    for ($i = 0; $i < 6; $i++) {
        log_in('demo@simpleinvoices.org', 'demo');
        curl_multi_add_handle($multi, $handles[] = http_handle('module=invoices&view=save', $form));
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running);
    $numbers = $pdo->query("SELECT index_id FROM si_invoices WHERE id > $before")->fetchAll(PDO::FETCH_COLUMN);
    $check('six invoices saved at once get their own numbers', count($numbers) === 6 && count(array_unique($numbers)) === 6 ? failed_query() : implode(', ', $numbers));

    log_in('demo@simpleinvoices.org', 'demo');
    for ($i = 0; $i < 20; $i++) {
        http("module=invoices&view=duplicate&id=$invoice");
    }
    $count = (int) $value('SELECT COUNT(*) FROM si_invoices');
    clear_data_cache();
    [$status, $body] = http('module=reports&view=report_invoice_profit', ['submit' => '1', 'filter_by_date' => 'yes', 'start_date' => '2000-01-01', 'end_date' => date('Y-m-d')]);
    $rows = substr_count($body, '<tr');
    $check('profit report lists more than 25 invoices', page_error($status, $body) ?? ($rows >= $count ? null : "$rows rows for $count invoices"));

    $fields = $pdo->query("SELECT * FROM si_customers WHERE id = $customer")->fetch(PDO::FETCH_ASSOC);
    [$status, $body] = http("module=customers&view=save&id=$customer", ['op' => 'edit_customer', 'save_customer' => '1', 'name' => 'Renamed Ltd'] + $fields);
    $name = $value("SELECT denorm_customer_name FROM si_invoices WHERE id = $invoice");
    $check('renamed customer on old invoices', page_error($status, $body) ?? ($name === 'Renamed Ltd' ? null : "it still says $name"));

    clear_data_cache();
    foreach (['invoices' => 'c.name', 'customers' => 'c.name'] as $module => $field) {
        [$status, $body] = http("module=$module&view=xml&qtype=$field&query=renamed");
        $check("search $module in lower case", page_error($status, $body) ?? (preg_match("/<row id='\d+'/", $body) ? null : 'nothing found'));
    }

    // A draft and a paid invoice
    $pdo->exec("UPDATE si_invoices SET denorm_preference_status = 0, denorm_amount_owing = 0 WHERE id = $copy");
    clear_data_cache();
    [$status, $body] = http('module=invoices&view=xml&having=paid&rp=100');
    $check('paid filter leaves out drafts', page_error($status, $body) ?? (str_contains($body, "<row id='$copy'") ? 'the draft is listed' : null));
    $pdo->exec("UPDATE si_invoices SET denorm_preference_status = 1 WHERE id = $copy");
    clear_data_cache();
    foreach (['amount', 'aging'] as $report) {
        [$status, $body] = http("module=reports&view=report_debtors_by_$report");
        $check("debtors by $report lists only debts", page_error($status, $body) ?? (str_contains($body, "id=$copy\"") || str_contains($body, "id=$copy&") ? 'a paid invoice is listed' : null));
    }

    [$status, $body] = http('module=payments&view=invoice_search_ajax&owing=1&q=renamed');
    $found = json_decode($body, true);
    $check('invoice search box', page_error($status, $body) ?? (is_int($found[0]['id'] ?? null) && (float) $found[0]['owing'] > 0 && !in_array($copy, array_column($found, 'id'), true) ? null : substr($body, 0, 200)));
    [$status, $body] = http('module=invoices&view=search', ['biller' => '', 'customer' => 'renamed']);
    $check('invoice search page', page_error($status, $body) ?? (str_contains($body, 'Renamed Ltd') ? null : 'nothing found'));
}

function smoke_test(string $db, bool $upgrade): int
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

    [$status, $body] = log_in('demo@simpleinvoices.org', 'demo');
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

    $subject .= ' empty';
    [$status, $body] = http("module=invoices&view=email&stage=2&id=$invoice", [
        'email_from' => 'from@example.com', 'email_to' => 'to@example.com', 'email_bcc' => '', 'email_subject' => $subject, 'email_notes' => '',
    ]);
    $mail = json_decode((string) @file_get_contents('http://localhost:8025/api/v1/search?query=' . urlencode("subject:\"$subject\"")), true);
    $check('email an invoice with no message', page_error($status, $body) ?? (($mail['messages_count'] ?? 0) === 1 ? null : 'it was not sent: ' . substr(trim(strip_tags($body)), -150)));

    // The default message follows the invoice's language, and the statement's follows the app's.
    $preference = (int) $pdo->query("SELECT preference_id FROM si_invoices WHERE id = $invoice")->fetchColumn();
    $was = $pdo->query("SELECT language FROM si_preferences WHERE pref_id = $preference AND domain_id = 1")->fetchColumn();
    $set = $pdo->prepare("UPDATE si_preferences SET language = ? WHERE pref_id = $preference AND domain_id = 1");
    $people = $pdo->query("SELECT biller_id, customer_id FROM si_invoices WHERE id = $invoice")->fetch(PDO::FETCH_ASSOC);
    $statement = 'module=statement&view=email&stage=2&format=pdf&filetype=pdf&filter_by_date=yes&start_date=2000-01-01&end_date=' . date('Y-m-d') . '&' . http_build_query($people);
    $emails = [
        'invoice in Greek'    => ["module=invoices&view=email&stage=2&id=$invoice", 'el_GR', 'Θα βρείτε συνημμένο το τιμολόγιό σας.'],
        'invoice in Japanese' => ["module=invoices&view=email&stage=2&id=$invoice", 'ja_JP', '請求書を添付いたしましたので、ご確認ください。'],
        'statement'           => [$statement, $was, 'Please find your statement attached.'],
    ];
    foreach ($emails as $label => [$page, $language, $expected]) {
        $set->execute([$language]);
        $subject = "DDEV test $db " . bin2hex(random_bytes(4));
        [$status, $body] = http($page, [
            'email_from' => 'from@example.com', 'email_to' => 'to@example.com', 'email_bcc' => '', 'email_subject' => "$subject é", 'email_notes' => '',
        ]);
        $mail = find_email("subject:\"$subject\"");
        $text = $mail ? trim($mail['Text']) : 'nothing arrived';
        $sent = str_contains($body, $label === 'statement' ? 'has been emailed' : '.pdf');
        $check("default message: $label", page_error($status, $body) ?? ($text === $expected && $mail['Subject'] === "$subject é" && $sent ? null : "got: $text / " . ($mail['Subject'] ?? '')));
    }
    $set->execute([$was]);

    // The form's subject, the recurring invoice and the stock email.
    $set->execute(['ja_JP']);
    [$status, $body] = http("module=invoices&view=email&stage=1&id=$invoice");
    $check('email form subject in Japanese', page_error($status, $body) ?? (preg_match('/name="email_subject"[^>]*value="[^"]+を添付いたします"/u', $body) ? null : 'it is not'));

    $tag = bin2hex(random_bytes(4));
    $pdo->exec("UPDATE si_customers SET email = 'cron$tag@example.com' WHERE id = {$people['customer_id']}");
    $pdo->exec("INSERT INTO si_cron (domain_id, invoice_id, start_date, end_date, recurrence, recurrence_type, email_biller, email_customer)
        VALUES (1, $invoice, '" . date('Y-m-d') . "', '" . date('Y-m-d', strtotime('+1 year')) . "', 1, 'day', 0, 1)");
    [$status, $body] = http('module=api&view=cron');
    $mail = find_email("to:cron$tag@example.com");
    $check('recurring invoice email in Japanese', page_error($status, $body) ?? (str_contains($mail['Subject'] ?? '', 'を添付いたします') && str_contains($mail['Text'], 'のPDFを添付いたします。') ? null : json_encode([$mail['Subject'] ?? null, $mail['Text'] ?? null, substr($body, 0, 300)], JSON_UNESCAPED_UNICODE)));
    $set->execute([$was]);

    $pdo->exec("UPDATE si_system_defaults SET value = 'de_DE' WHERE name = 'language' AND domain_id = 1");
    $pdo->exec("UPDATE si_products SET description = 'Stock $tag', reorder_level = 100000 WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM si_products WHERE domain_id = 1) p)");
    [$status, $body] = http('module=api&view=reorder');
    $mail = find_email("\"Stock $tag\"");
    $check('stock email in German', page_error($status, $body) ?? (($mail['Subject'] ?? '') === 'Simple Invoices: Meldebestand erreicht' && str_contains($mail['Text'], "Der Bestand des Produkts Stock $tag beträgt") ? null : json_encode([$mail['Subject'] ?? null, substr($body, 0, 300)])));
    $pdo->exec("UPDATE si_system_defaults SET value = 'en_US' WHERE name = 'language' AND domain_id = 1");

    // Every language needs its own copy of these, with the same placeholders as English.
    $strings = function (string $file): array {
        $LANG = [];
        include $file;
        return array_filter($LANG, fn ($key) => preg_match('/^email_(default_message|subject|payment|reorder)_|^email_(sent|failed|greeting|invoice_copy|closing)$/', $key), ARRAY_FILTER_USE_KEY);
    };
    $placeholders = function (string $text): array {
        preg_match_all('/%(?:\d\$)?s/', $text, $m);
        sort($m[0]);
        return $m[0];
    };
    $english = array_map($placeholders, $strings('lang/en_US/lang.php'));
    $wrong = [];
    foreach (glob('lang/*/lang.php') as $file) {
        // en_AU only holds what differs from en_US
        if (!str_contains($file, 'en_AU') && array_map($placeholders, $strings($file)) != $english) {
            $wrong[] = basename(dirname($file));
        }
    }
    $check('email text exists in every language', count($english) === 13 ? ($wrong ? implode(', ', $wrong) : null) : count($english) . ' strings, expected 13');

    logo_test($pdo, $invoice, $check);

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

    billing_test($pdo, $invoice, $check);
    security_test($pdo, $invoice, $check);
    payment_notice_test($pdo, $invoice, $check);
    if ($upgrade) {
        upgrade_test($check);
    }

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
            $summary[$db] = smoke_test($db, $db === 'mariadb');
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
