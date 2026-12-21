<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\DatabaseConfig;
use genescu\components\Env;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EnvTest extends TestCase
{
    private const KEYS = ['SALES_TEST_PLAIN', 'SALES_TEST_QUOTED', 'SALES_TEST_EXISTING', 'SALES_TEST_EMPTY',
        'DB_DRIVER', 'DB_SQLITE_PATH', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_PORT'];

    private string $file;

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            $this->saved[$key] = getenv($key);
            $this->unset($key);
        }
        $this->file = (string) tempnam(sys_get_temp_dir(), 'env');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        foreach ($this->saved as $key => $value) {
            $this->unset($key);
            if ($value !== false) {
                putenv("$key=$value");
            }
        }
    }

    public function testLoadReadsPlainAndQuotedValuesAndSkipsComments(): void
    {
        file_put_contents($this->file, "# comment\nSALES_TEST_PLAIN=abc\nexport SALES_TEST_QUOTED=\"a b=c\"\n\nSALES_TEST_EMPTY=\n");
        Env::load($this->file);

        self::assertSame('abc', Env::get('SALES_TEST_PLAIN'));
        self::assertSame('a b=c', Env::get('SALES_TEST_QUOTED'));
        self::assertSame('', Env::get('SALES_TEST_EMPTY'));
    }

    public function testRealEnvironmentWinsOverFile(): void
    {
        putenv('SALES_TEST_EXISTING=from-env');
        file_put_contents($this->file, "SALES_TEST_EXISTING=from-file\n");
        Env::load($this->file);

        self::assertSame('from-env', Env::get('SALES_TEST_EXISTING'));
    }

    public function testMissingFileIsIgnored(): void
    {
        Env::load($this->file . '.does-not-exist');
        self::assertNull(Env::get('SALES_TEST_PLAIN'));
    }

    public function testInvalidLineIsRejected(): void
    {
        file_put_contents($this->file, "NOT A SETTING\n");
        $this->expectException(RuntimeException::class);
        Env::load($this->file);
    }

    public function testRequiredNamesTheKeyButNoValue(): void
    {
        putenv('SALES_TEST_EMPTY=');
        try {
            Env::required('SALES_TEST_EMPTY');
            self::fail('Expected an exception.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('SALES_TEST_EMPTY', $e->getMessage());
        }
    }

    public function testBool(): void
    {
        putenv('SALES_TEST_PLAIN=1');
        self::assertTrue(Env::bool('SALES_TEST_PLAIN'));
        putenv('SALES_TEST_PLAIN=0');
        self::assertFalse(Env::bool('SALES_TEST_PLAIN', true));
        self::assertTrue(Env::bool('SALES_TEST_EMPTY', true));
    }

    public function testMysqlConfigFromEnvironmentNeedsAllSettings(): void
    {
        putenv('DB_DRIVER=mysql');
        putenv('DB_HOST=127.0.0.1');
        putenv('DB_NAME=crm_bookshop');
        // DB_USER missing
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DB_USER');
        DatabaseConfig::fromEnvironment('/project');
    }

    public function testMysqlConfigFromEnvironment(): void
    {
        putenv('DB_DRIVER=mysql');
        putenv('DB_HOST=db.example');
        putenv('DB_PORT=3307');
        putenv('DB_NAME=crm_bookshop');
        putenv('DB_USER=sales');
        putenv('DB_PASS=not-a-real-password');

        $config = DatabaseConfig::fromEnvironment('/project');

        self::assertSame('mysql', $config->driver);
        self::assertSame('db.example', $config->host);
        self::assertSame(3307, $config->port);
        self::assertSame('crm_bookshop', $config->database);
        self::assertStringNotContainsString('not-a-real-password', print_r($config, true));
    }

    public function testSqliteConfigResolvesRelativePath(): void
    {
        putenv('DB_DRIVER=sqlite');
        putenv('DB_SQLITE_PATH=var/sales.sqlite');

        self::assertSame('/project/var/sales.sqlite', DatabaseConfig::fromEnvironment('/project')->database);
    }

    public function testInvalidDatabaseNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatabaseConfig('mysql', 'shop`; DROP DATABASE x; --', 'host', 3306, 'user', '');
    }

    private function unset(string $key): void
    {
        putenv($key);
        unset($_ENV[$key]);
    }
}
