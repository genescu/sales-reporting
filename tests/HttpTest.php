<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\Database;
use genescu\components\DatabaseConfig;
use genescu\components\managers\DatabaseManager;
use genescu\components\managers\SalesManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * End to end: the built-in PHP server serves public_html with a SQLite database
 * that holds the sample sales (DB_DRIVER/DB_SQLITE_PATH come from the environment).
 */
#[Group('http')]
final class HttpTest extends TestCase
{
    /** @var resource|null */
    private static $server;
    private static string $baseUrl = '';
    private static string $databaseFile = '';

    public static function setUpBeforeClass(): void
    {
        self::$databaseFile = (string) tempnam(sys_get_temp_dir(), 'sales-http');
        $database = new Database(DatabaseConfig::sqlite(self::$databaseFile));
        (new DatabaseManager($database))->createAll();
        (new SalesManager($database))->importSalesData(__DIR__.'/../src/imports/sales.json');

        $root = dirname(__DIR__);
        $env = ['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => self::$databaseFile,
            'PATH' => (string) getenv('PATH')];

        for ($attempt = 0; $attempt < 5 && self::$server === null; ++$attempt) {
            $port = random_int(20000, 29999);
            // The end-to-end test needs a real server process; nothing else in the project starts one.
            $process = proc_open( // @phpstan-ignore disallowed.function
                [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root.'/public_html'],
                [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
                $pipes,
                $root,
                $env
            );

            if (!is_resource($process)) {
                continue;
            }
            // A refused connection is the expected answer until the server listens: no warning for it.
            set_error_handler(static fn (): bool => true);

            for ($i = 0; $i < 50 && self::$server === null; ++$i) {
                $socket = fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);

                if ($socket !== false) {
                    fclose($socket);
                    self::$server = $process;
                    self::$baseUrl = 'http://127.0.0.1:'.$port;

                    break;
                }

                usleep(100_000);
            }

            restore_error_handler();

            if (self::$server === null) {
                proc_terminate($process);
            }
        }

        if (self::$server === null) {
            self::fail('Could not start the PHP built-in server.');
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }

        if (is_file(self::$databaseFile)) {
            unlink(self::$databaseFile);
        }
    }

    public function testIndexPageHasTheFormAndASecurityPolicy(): void
    {
        [$status, $headers, $body] = $this->get('/');

        self::assertSame(200, $status);
        self::assertStringContainsString('id="form-filter"', $body);
        self::assertStringNotContainsString('onclick=', $body);
        self::assertMatchesRegularExpression("/^content-security-policy: default-src 'self'/mi", $headers);
    }

    public function testHandlerReturnsFilteredSalesAsJson(): void
    {
        [$status, $headers, $body] = $this->get('/handler.php?customer=Erika&product=&price_min=&price_max=');

        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('#^content-type: application/json#mi', $headers);
        $rows = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            self::assertIsArray($row);
            self::assertIsString($row['customer_name'] ?? null);
            self::assertStringStartsWith('Erika', $row['customer_name']);
            self::assertNotNull($row['customer_id'] ?? null, 'customer_id must be filled');
        }
    }

    public function testHandlerEncodesAngleBracketsInJson(): void
    {
        (new Database(DatabaseConfig::sqlite(self::$databaseFile)))->insert('sale', [
            'sale_id' => 900, 'customer_name' => '<b>Tag</b>', 'customer_mail' => 'tag@example.com',
            'product_id' => 1, 'product_name' => 'Book', 'product_price' => '1.00', 'sale_date' => '2024-01-02 03:04:05',
        ]);

        [$status, , $body] = $this->get('/handler.php?customer='.rawurlencode('<b>'));

        self::assertSame(200, $status);
        self::assertStringNotContainsString('<', $body);
        self::assertStringContainsString('\\u003Cb\\u003ETag\\u003C\\/b\\u003E', $body);
        $rows = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        self::assertIsArray($rows[0] ?? null);
        self::assertSame('<b>Tag</b>', $rows[0]['customer_name'] ?? null);
    }

    public function testHandlerRejectsPost(): void
    {
        [$status] = $this->get('/handler.php', 'POST');

        self::assertSame(405, $status);
    }

    public function testHandlerIgnoresMalformedParameters(): void
    {
        [$status, , $body] = $this->get('/handler.php?customer[]=x&price_min=abc');

        self::assertSame(200, $status);
        self::assertSame('[]', $body);
    }

    /**
     * @return array{int, string, string}
     */
    private function get(string $path, string $method = 'GET'): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 5]]);
        $body = (string) file_get_contents(self::$baseUrl.$path, false, $context);
        $headers = implode("\n", $http_response_header);
        preg_match('#^HTTP/\S+ (\d{3})#', $headers, $match);

        return [(int) ($match[1] ?? 0), $headers, $body];
    }
}
