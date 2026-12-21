<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\DatabaseConfig;
use genescu\components\Env;
use genescu\components\exceptions\EnvironmentException;
use genescu\components\exceptions\InvalidConfigurationException;
use PHPUnit\Framework\TestCase;

/**
 * Settings are given to the code under test through $_ENV, the store Env reads first and
 * writes; the process environment is only read (PATH stands for a real server setting).
 */
final class EnvTest extends TestCase
{
    private const KEYS = ['SALES_TEST_PLAIN', 'SALES_TEST_QUOTED', 'SALES_TEST_SINGLE', 'SALES_TEST_EMPTY', 'PATH',
        'DB_DRIVER', 'DB_SQLITE_PATH', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_PORT'];

    private string $file;

    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            if (\array_key_exists($key, $_ENV)) {
                $this->saved[$key] = $_ENV[$key];
            }

            unset($_ENV[$key]);
        }

        $this->file = (string) tempnam(sys_get_temp_dir(), 'env');
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }

        foreach (self::KEYS as $key) {
            unset($_ENV[$key]);
        }

        foreach ($this->saved as $key => $value) {
            $_ENV[$key] = $value;
        }
    }

    public function testLoadReadsPlainAndQuotedValuesAndSkipsComments(): void
    {
        file_put_contents($this->file, "# comment\nSALES_TEST_PLAIN=abc\nexport SALES_TEST_QUOTED=\"a b=c\"\nSALES_TEST_SINGLE='x'\n\nSALES_TEST_EMPTY=\n");
        Env::load($this->file);

        self::assertSame('abc', Env::get('SALES_TEST_PLAIN'));
        self::assertSame('a b=c', Env::get('SALES_TEST_QUOTED'));
        self::assertSame('x', Env::get('SALES_TEST_SINGLE'));
        self::assertSame('', Env::get('SALES_TEST_EMPTY'));
    }

    public function testRealEnvironmentWinsOverFile(): void
    {
        $real = getenv('PATH');
        self::assertIsString($real, 'PATH is set in every test environment.');

        file_put_contents($this->file, "PATH=from-file\n");
        Env::load($this->file);

        self::assertSame($real, Env::get('PATH'));
    }

    public function testEarlierValueWinsOverFile(): void
    {
        $_ENV['SALES_TEST_PLAIN'] = 'set-before';
        file_put_contents($this->file, "SALES_TEST_PLAIN=from-file\n");
        Env::load($this->file);

        self::assertSame('set-before', Env::get('SALES_TEST_PLAIN'));
    }

    public function testMissingFileIsIgnored(): void
    {
        Env::load($this->file.'.does-not-exist');
        self::assertNull(Env::get('SALES_TEST_PLAIN'));
        self::assertSame('fallback', Env::get('SALES_TEST_PLAIN', 'fallback'));
    }

    public function testLineWithoutSeparatorIsRejected(): void
    {
        file_put_contents($this->file, "SALES_TEST_PLAIN=1\nNOT A SETTING\n");
        $this->expectException(EnvironmentException::class);
        $this->expectExceptionMessage('Invalid line 2 in ');
        Env::load($this->file);
    }

    public function testInvalidKeyIsRejected(): void
    {
        file_put_contents($this->file, "1BAD=x\n");
        $this->expectException(EnvironmentException::class);
        $this->expectExceptionMessage('Invalid key on line 1 in ');
        Env::load($this->file);
    }

    public function testRequiredNamesTheKeyButNoValue(): void
    {
        $_ENV['SALES_TEST_EMPTY'] = '';
        $this->expectException(EnvironmentException::class);
        $this->expectExceptionMessage('Missing setting SALES_TEST_EMPTY.');
        Env::required('SALES_TEST_EMPTY');
    }

    public function testRequiredReturnsTheValue(): void
    {
        $_ENV['SALES_TEST_PLAIN'] = 'value';
        self::assertSame('value', Env::required('SALES_TEST_PLAIN'));
    }

    public function testMysqlConfigFromEnvironmentNeedsAllSettings(): void
    {
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_NAME'] = 'crm_bookshop';
        // DB_USER missing
        $this->expectException(EnvironmentException::class);
        $this->expectExceptionMessage('DB_USER');
        DatabaseConfig::fromEnvironment('/project');
    }

    public function testMysqlConfigFromEnvironment(): void
    {
        $_ENV['DB_HOST'] = 'db.example';
        $_ENV['DB_PORT'] = '3307';
        $_ENV['DB_NAME'] = 'crm_bookshop';
        $_ENV['DB_USER'] = 'sales';
        $_ENV['DB_PASS'] = 'not-a-real-password';

        $config = DatabaseConfig::fromEnvironment('/project');

        self::assertSame('mysql', $config->driver); // the default driver
        self::assertSame('db.example', $config->host);
        self::assertSame(3307, $config->port);
        self::assertSame('crm_bookshop', $config->database);
        self::assertSame('sales', $config->username);
        self::assertSame('not-a-real-password', $config->password);
        self::assertSame('***', $config->__debugInfo()['password']);
        self::assertStringNotContainsString('not-a-real-password', (string) json_encode($config->__debugInfo()));
    }

    public function testMysqlDefaultsPortAndEmptyPassword(): void
    {
        $_ENV['DB_DRIVER'] = '';
        $_ENV['DB_HOST'] = 'db.example';
        $_ENV['DB_PORT'] = '';
        $_ENV['DB_NAME'] = 'crm_bookshop';
        $_ENV['DB_USER'] = 'sales';

        $config = DatabaseConfig::fromEnvironment('/project');

        self::assertSame('mysql', $config->driver);
        self::assertSame(3306, $config->port);
        self::assertSame('', $config->password);
        self::assertSame('', $config->__debugInfo()['password']);
    }

    public function testNonNumericPortIsRejected(): void
    {
        $_ENV['DB_PORT'] = '33o6';
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('DB_PORT must be a number.');
        DatabaseConfig::fromEnvironment('/project');
    }

    public function testSqliteConfigResolvesRelativePath(): void
    {
        $_ENV['DB_DRIVER'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = 'var/sales.sqlite';

        self::assertSame('/project/var/sales.sqlite', DatabaseConfig::fromEnvironment('/project/')->database);
    }

    public function testSqliteConfigKeepsAbsoluteAndMemoryPaths(): void
    {
        $_ENV['DB_DRIVER'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = '/data/sales.sqlite';
        self::assertSame('/data/sales.sqlite', DatabaseConfig::fromEnvironment('/project')->database);

        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        self::assertSame(':memory:', DatabaseConfig::fromEnvironment('/project')->database);
    }

    public function testInvalidDatabaseNameIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new DatabaseConfig('mysql', 'shop`; DROP DATABASE x; --', 'host', 3306, 'user', '');
    }

    public function testUnknownDriverIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new DatabaseConfig('postgres', 'shop');
    }

    public function testEmptySqlitePathIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        DatabaseConfig::sqlite('');
    }
}
