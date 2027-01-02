<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\StreamHandler;
use GuzzleHttp\HandlerStack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Download limits have to apply to decompressed content, which requires real transfers. */
final class UrlHelperMaxSizeTest extends TestCase {

    private const MAX_SIZE = 100_000;

    private const ROUTER = <<<'PHP'
        <?php
        switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
            case '/redirect':
                header('Location: /gzip?size=10', true, 302);
                echo str_repeat('r', 50000);
                break;
            case '/gzip':
                header('Content-Encoding: gzip');
                echo gzencode(str_repeat('a', (int) $_GET['size']));
                break;
            case '/error':
                http_response_code(404);
                header('Content-Encoding: gzip');
                echo gzencode(str_repeat('a', (int) $_GET['size']));
                break;
        }
        PHP;

    private static string $router;
    private static string $base_url;

    /** @var resource */
    private static $server;

    private string|false $testing;

    public static function setUpBeforeClass(): void {
        self::$router = (string) tempnam(sys_get_temp_dir(), 'ttrss-router');
        file_put_contents(self::$router, self::ROUTER);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        self::$base_url = "http://$address";
        self::$server = proc_open([PHP_BINARY, '-S', $address, self::$router],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);

        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address", timeout: 1)) {
                fclose($connection);
                return;
            }
            usleep(50_000);
        }

        self::fail('The test server did not start.');
    }

    public static function tearDownAfterClass(): void {
        proc_terminate(self::$server);
        proc_close(self::$server);
        unlink(self::$router);
    }

    protected function setUp(): void {
        // permits fetching from loopback addresses
        $this->testing = getenv('IS_INTEGRATION_TESTING');
        putenv('IS_INTEGRATION_TESTING=true');
        UrlHelper::$client = null;
    }

    protected function tearDown(): void {
        putenv($this->testing === false ? 'IS_INTEGRATION_TESTING' : "IS_INTEGRATION_TESTING={$this->testing}");
        (new ReflectionProperty(UrlHelper::class, 'using_curl'))->setValue(null, null);
        UrlHelper::$client = null;
    }

    /** @return array<string, array{bool}> */
    public static function handlers(): array {
        return ['curl' => [true], 'stream' => [false]];
    }

    private function useHandler(bool $curl): void {
        (new ReflectionProperty(UrlHelper::class, 'using_curl'))->setValue(null, $curl);

        if (!$curl)
            UrlHelper::$client = new Client(['handler' => HandlerStack::create(new StreamHandler())]);
    }

    private function fetch(string $path): string|false {
        return UrlHelper::fetch(['url' => self::$base_url . $path, 'max_size' => self::MAX_SIZE]);
    }

    #[DataProvider('handlers')]
    public function test_content_within_the_limit_is_decompressed(bool $curl): void {
        $this->useHandler($curl);
        $this->assertSame(str_repeat('a', self::MAX_SIZE), $this->fetch('/gzip?size=' . self::MAX_SIZE));
    }

    #[DataProvider('handlers')]
    public function test_content_exceeding_the_limit_when_decompressed_is_refused(bool $curl): void {
        $this->useHandler($curl);

        foreach ([self::MAX_SIZE + 1, 20_000_000] as $size) {
            $this->assertFalse(is_string($this->fetch("/gzip?size=$size")));
            $this->assertSame('Download exceeded size limit', UrlHelper::$fetch_last_error);
        }
    }

    #[DataProvider('handlers')]
    public function test_error_content_is_limited(bool $curl): void {
        $this->useHandler($curl);
        $this->assertFalse(is_string($this->fetch('/error?size=20000000')));
        $this->assertSame('Download exceeded size limit', UrlHelper::$fetch_last_error);
    }

    #[DataProvider('handlers')]
    public function test_redirect_content_is_discarded(bool $curl): void {
        $this->useHandler($curl);
        $this->assertSame('aaaaaaaaaa', $this->fetch('/redirect'));
    }
}
