<?php

namespace Bayfront\MultiCurl\Tests;

use Bayfront\MultiCurl\Client;
use Closure;

/**
 * A subclass written against v3.1.1, which overrides getHandle() without a return type.
 * This file fails to load if a native return type is added to getHandle().
 */
class ClientTestSubclass extends Client
{

    /**
     * @return \CurlHandle
     */
    public function getHandle()
    {
        return parent::getHandle();
    }

}

class ClientTest extends ServerTestCase
{

    private Client $client;

    protected function setUp(): void
    {
        $this->client = new Client(static::$base_url);
    }

    protected function tearDown(): void
    {
        $this->client->close();
    }

    public function testGet(): void
    {

        $this->client->get('echo', ['foo' => 'bar']);

        $echo = self::decode($this->client->getBody());

        $this->assertSame('GET', $echo['method']);
        $this->assertSame(['foo' => 'bar'], $echo['query']);
        $this->assertSame(200, $this->client->getStatusCode());
        $this->assertTrue($this->client->isOk());
        $this->assertTrue($this->client->isSuccessful());
        $this->assertFalse($this->client->isError());
        $this->assertSame('application/json', $this->client->getHeader('Content-Type'));

    }

    public function testGetBodyJsonDecode(): void
    {

        $this->client->get('echo');

        $body = $this->client->getBody(true);

        $this->assertIsArray($body);
        $this->assertSame('GET', $body['method']);

    }

    public function testPostJson(): void
    {

        $this->client->post('echo', ['foo' => 'bar'], true);

        $echo = self::decode($this->client->getBody());

        $this->assertSame('POST', $echo['method']);
        $this->assertSame('{"foo":"bar"}', $echo['body']);
        $this->assertSame('application/json', self::echoedHeader($echo, 'Content-Type'));

    }

    public function testRequestMethods(): void
    {

        foreach (['delete', 'options', 'patch', 'put'] as $method) {

            $this->client->$method('echo');

            $echo = self::decode($this->client->getBody());

            $this->assertSame(strtoupper($method), $echo['method']);

        }

    }

    public function testHeadRequestDoesNotWaitForBody(): void
    {

        $this->client->setOptions([
            CURLOPT_TIMEOUT => 5
        ]);

        $start = microtime(true);

        $this->client->head('echo');

        $this->assertLessThan(3, microtime(true) - $start);
        $this->assertFalse($this->client->isError());
        $this->assertSame(200, $this->client->getStatusCode());
        $this->assertSame('application/json', $this->client->getHeader('Content-Type'));

    }

    public function testInvalidJsonDataDoesNotThrow(): void
    {

        // Data which cannot be JSON encoded

        $this->client->post('echo', ['foo' => "\xB1\x31"], true);

        $this->assertSame(200, $this->client->getStatusCode());

    }

    public function testBodyDoesNotContainHeadersOnSubsequentRequests(): void
    {

        $this->client->get('echo');
        $this->client->get('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertSame('GET', $echo['method']);
        $this->assertSame('application/json', $this->client->getHeader('Content-Type'));

    }

    public function testRequestMethodIsNotReused(): void
    {

        $this->client->delete('echo');
        $this->client->get('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertSame('GET', $echo['method']);

        $this->client->head('echo');
        $this->client->get('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertSame('GET', $echo['method']);

    }

    public function testRequestDataIsNotReused(): void
    {

        $this->client->post('echo', ['foo' => 'bar']);
        $this->client->post('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertSame('POST', $echo['method']);
        $this->assertSame('', $echo['body']);

    }

    public function testHeadersAreNotReused(): void
    {

        $this->client->setToken('secret')->get('echo');

        $this->assertSame('Bearer secret', self::echoedHeader(self::decode($this->client->getBody()), 'Authorization'));

        $this->client->get('echo');

        $this->assertNull(self::echoedHeader(self::decode($this->client->getBody()), 'Authorization'));

    }

    public function testOptionsAreNotReused(): void
    {

        $this->client->setOptions([
            CURLOPT_USERAGENT => 'custom-agent'
        ])->get('echo');

        $first = self::decode($this->client->getBody());

        $this->assertSame('custom-agent', self::echoedHeader($first, 'User-Agent'));

        $this->client->get('echo');

        $second = self::decode($this->client->getBody());

        $this->assertStringStartsWith('multi-curl/', (string)self::echoedHeader($second, 'User-Agent'));

    }

    public function testResponseHeadersAreNotMerged(): void
    {

        $this->client->get('header/a');

        $this->assertSame('a', $this->client->getHeader('X-Header-A'));

        $this->client->get('header/b');

        $this->assertSame('b', $this->client->getHeader('X-Header-B'));
        $this->assertNull($this->client->getHeader('X-Header-A'));

    }

    public function testReset(): void
    {

        $this->client->setToken('secret')->reset()->get('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertNull(self::echoedHeader($echo, 'Authorization'));
        $this->assertSame('application/json', $this->client->getHeader('Content-Type'));

    }

    public function testFollowsRedirect(): void
    {

        $this->client->get('redirect');

        $this->assertSame(200, $this->client->getStatusCode());
        $this->assertTrue($this->client->isOk());

    }

    public function testStatusCodes(): void
    {

        $this->client->get('status/404');

        $this->assertSame(404, $this->client->getStatusCode());
        $this->assertTrue($this->client->isNotFound());
        $this->assertTrue($this->client->isClientError());
        $this->assertFalse($this->client->isError()); // Not a cURL error

    }

    public function testUnsupportedProtocol(): void
    {

        $client = new Client();

        $client->get('file:///etc/hosts');

        $this->assertTrue($client->isError());
        $this->assertSame(CURLE_UNSUPPORTED_PROTOCOL, $client->getErrorNumber());
        $this->assertNotSame('', $client->getErrorMessage());

    }

    public function testGetInfo(): void
    {

        $this->client->get('echo');

        $this->assertIsArray($this->client->getInfo());
        $this->assertSame(200, $this->client->getInfo(CURLINFO_HTTP_CODE));

    }

    public function testGetHandle(): void
    {
        $this->assertInstanceOf(\CurlHandle::class, $this->client->getHandle());
    }

    public function testSubclassOverridingGetHandle(): void
    {

        $client = new ClientTestSubclass(static::$base_url);

        $this->assertInstanceOf(\CurlHandle::class, $client->getHandle());

        $client->get('echo');

        $this->assertSame(200, $client->getStatusCode());

    }

    public function testClose(): void
    {

        $this->client->get('echo');

        $this->client->close();
        $this->client->close();

        $this->assertSame([], $this->client->getHeaders());
        $this->assertNull($this->client->getBody());

    }

    public function testDownload(): void
    {

        $this->expectOutputString('file-content');

        $this->client->download('files/report.txt?query=string');

        $this->assertSame(200, $this->client->getStatusCode());
        $headers = array_change_key_case($this->client->getHeaders());

        $this->assertStringStartsWith('text/plain', $headers['content-type'] ?? '');
        $this->assertSame('12', $headers['content-length'] ?? '');

    }

    public function testDownloadMemoryLimitIsNotChanged(): void
    {

        $memory_limit = ini_get('memory_limit');

        $this->expectOutputString('file-content');

        $this->client->download('files/report.txt', 64);

        $this->assertSame($memory_limit, ini_get('memory_limit'));

    }

    public function testRequestAfterDownload(): void
    {

        ob_start();
        $this->client->download('files/report.txt');
        ob_end_clean();

        $this->client->get('echo');

        $echo = self::decode($this->client->getBody());

        $this->assertSame('GET', $echo['method']);

    }

    public function testDownloadFilename(): void
    {

        // Call the private method without ReflectionMethod::setAccessible(), which is deprecated as of PHP 8.5

        $filename = Closure::bind(function (string $url): string {
            return $this->getDownloadFilename($url);
        }, $this->client, Client::class);

        $this->assertInstanceOf(Closure::class, $filename);

        $this->assertSame('report.txt', $filename('https://example.com/files/report.txt?query=string'));
        $this->assertSame('my report.txt', $filename('https://example.com/my%20report.txt'));
        $this->assertSame('evilname.txt', $filename('https://example.com/evil%22%3B%0D%0Aname.txt'));
        $this->assertSame('passwd', $filename('https://example.com/..%2F..%2Fetc%2Fpasswd'));
        $this->assertSame('download', $filename('https://example.com/'));
        $this->assertSame('download', $filename('https://example.com/..'));

    }

}
