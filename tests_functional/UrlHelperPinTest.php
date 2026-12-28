<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/** The connection has to go to the addresses that were checked. */
final class UrlHelperPinTest extends TestCase {

    private const DISALLOWED_HOST = 'host could not be resolved or resolves to a disallowed IP address';

    private string|false $testing;
    private string|false $proxy;

    /** @var array<int, array<string, mixed>> options of each hop */
    private array $hops = [];

    protected function setUp(): void {
        $this->testing = getenv('IS_INTEGRATION_TESTING');
        putenv('IS_INTEGRATION_TESTING');
        $this->proxy = getenv('https_proxy');
        putenv('https_proxy');
        (new ReflectionProperty(UrlHelper::class, 'using_curl'))->setValue(null, true);
        UrlHelper::$client = null;
        UrlHelper::$resolved = [];
        $this->seed('a.test', '93.184.216.34');
    }

    protected function tearDown(): void {
        if ($this->testing !== false)
            putenv("IS_INTEGRATION_TESTING={$this->testing}");

        putenv($this->proxy === false ? 'https_proxy' : "https_proxy={$this->proxy}");
        (new ReflectionProperty(UrlHelper::class, 'using_curl'))->setValue(null, null);
        UrlHelper::$client = null;
        UrlHelper::$resolved = [];
    }

    private function seed(string $host, string ...$ips): void {
        UrlHelper::$resolved[$host] = [time() + 60, $ips, $ips];
    }

    private function client(Response ...$responses): Client {
        $this->hops = [];
        $stack = HandlerStack::create(new MockHandler(array_map(
            fn($response) => function (RequestInterface $request, array $options) use ($response) {
                $this->hops[] = $options['curl'] ?? [];
                return $response;
            }, $responses)));
        $stack->push(UrlHelper::pin_middleware());

        return new Client(['handler' => $stack]);
    }

    private function assertRefused(string $url, string $reason): void {
        $client = $this->client(new Response(200));

        try {
            $client->request('GET', $url);
            $this->fail("not refused: $url");
        } catch (RequestException $e) {
            $this->assertSame("URL failed extended validation: $reason.", $e->getMessage(), $url);
        }
        $this->assertSame([], $this->hops);
    }

    public function test_every_hop_gets_its_own_addresses(): void {
        $this->seed('b.test', '1.1.1.1', '2606:4700::1111');
        $this->client(new Response(302, ['Location' => 'https://b.test/']), new Response(200))->request('GET', 'http://a.test/');

        $this->assertSame(['a.test:80:93.184.216.34'], $this->hops[0][CURLOPT_RESOLVE]);
        $this->assertSame(['b.test:443:1.1.1.1,2606:4700::1111'], $this->hops[1][CURLOPT_RESOLVE]);
    }

    public function test_trailing_dot_stays_in_the_key(): void {
        $this->client(new Response(200))->request('GET', 'https://a.test./');
        $this->assertSame(['a.test.:443:93.184.216.34'], $this->hops[0][CURLOPT_RESOLVE]);
    }

    public function test_refused_targets(): void {
        $this->seed('mixed.test', '8.8.8.8', '127.0.0.1');
        $this->seed('meta.test', '169.254.169.254');
        // refused because of the name, not because it cannot be resolved
        $this->seed('-a.test', '93.184.216.34');
        $this->seed('+a.test', '93.184.216.34');

        foreach (['http://mixed.test/', 'http://meta.test/', 'http://127.0.0.1/', 'http://[::1]/', 'http://x.localhost/', 'http://0/'] as $url)
            $this->assertRefused($url, self::DISALLOWED_HOST);

        foreach (['http://-a.test/', 'http://+a.test/'] as $url)
            $this->assertRefused($url, 'host name starts with - or +');

        $this->assertRefused('http://a.test:8080/', 'port is not 80 or 443');
    }

    public function test_redirect_to_a_refused_target(): void {
        $this->seed('meta.test', '169.254.169.254');
        UrlHelper::$client = $this->client(new Response(302, ['Location' => 'http://meta.test/']), new Response(200));

        $this->assertFalse(UrlHelper::resolve_redirects('http://a.test/', 5));
        $this->assertCount(1, $this->hops);
    }

    public function test_address_literals_are_not_pinned(): void {
        $this->client(new Response(200))->request('GET', 'http://10.0.0.1/');
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, $this->hops[0]);
    }

    public function test_connected_address_is_checked_only_without_a_proxy(): void {
        if (!defined('CURLOPT_PREREQFUNCTION'))
            $this->markTestSkipped('needs PHP 8.4');

        $this->client(new Response(200))->request('GET', 'http://a.test/');
        $this->assertArrayHasKey(CURLOPT_PREREQFUNCTION, $this->hops[0]);

        putenv('https_proxy=http://proxy.test:3128');
        $this->client(new Response(200))->request('GET', 'http://a.test/');
        $this->assertArrayNotHasKey(CURLOPT_PREREQFUNCTION, $this->hops[0]);
        $this->assertArrayHasKey(CURLOPT_RESOLVE, $this->hops[0]);
    }

    public function test_hosts_file_wins_over_public_dns(): void {
        $this->assertSame(['172.17.0.3'], UrlHelper::addresses_to_connect(['93.184.216.34', '2606:4700::1111'], ['172.17.0.3']));
        $this->assertSame(['1.1.1.1', '2606:4700::1111'], UrlHelper::addresses_to_connect(['1.1.1.1', '2606:4700::1111'], ['1.1.1.1']));
        $this->assertSame(['2606:4700::1111'], UrlHelper::addresses_to_connect(['2606:4700::1111'], []));
        $this->assertSame(['10.0.0.5'], UrlHelper::addresses_to_connect([], ['10.0.0.5']));
    }

    public function test_check_connected_address(): void {
        if (!defined('CURLOPT_PREREQFUNCTION'))
            $this->markTestSkipped('needs PHP 8.4');

        foreach (['127.0.0.1', '::1', '::ffff:127.0.0.1', '169.254.169.254', 'fe80::1', 'garbage'] as $ip)
            $this->assertSame(CURL_PREREQFUNC_ABORT, UrlHelper::check_connected_address(null, $ip, '', 80), $ip);

        $this->assertSame(CURL_PREREQFUNC_OK, UrlHelper::check_connected_address(null, '1.1.1.1', '', 443));
        $this->assertSame(CURL_PREREQFUNC_OK, UrlHelper::check_connected_address(null, '10.0.0.1', '', 80));
        $this->assertSame(CURL_PREREQFUNC_ABORT, UrlHelper::check_connected_address(null, '10.0.0.1', '', 8080));
    }

    public function test_without_curl_the_target_is_still_checked(): void {
        (new ReflectionProperty(UrlHelper::class, 'using_curl'))->setValue(null, false);
        $this->client(new Response(200))->request('GET', 'http://a.test/');
        $this->assertSame([], $this->hops[0]);
        $this->assertRefused('http://127.0.0.1/', self::DISALLOWED_HOST);
    }
}
