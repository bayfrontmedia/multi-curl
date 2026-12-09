<?php

namespace Bayfront\MultiCurl\Tests;

use Bayfront\MultiCurl\Async;
use Bayfront\MultiCurl\Exceptions\ClientException;

class AsyncTest extends ServerTestCase
{

    private Async $async;

    protected function setUp(): void
    {
        $this->async = new Async(static::$base_url);
    }

    protected function tearDown(): void
    {
        $this->async->close();
    }

    public function testExecute(): void
    {

        $this->async->create(['get', 'post', 'head']);

        $this->async
            ->use('get')->get('echo', ['foo' => 'bar'])
            ->use('post')->post('echo', ['foo' => 'bar'], true)
            ->use('head')->head('echo');

        $this->async->execute();

        $get = self::decode($this->async->use('get')->getBody());

        $this->assertSame('GET', $get['method']);
        $this->assertSame(['foo' => 'bar'], $get['query']);
        $this->assertSame(200, $this->async->getStatusCode());

        $post = self::decode($this->async->use('post')->getBody());

        $this->assertSame('POST', $post['method']);
        $this->assertSame('{"foo":"bar"}', $post['body']);

        $this->async->use('head');

        $this->assertFalse($this->async->isError());
        $this->assertSame(200, $this->async->getStatusCode());

    }

    public function testErrorsAreReportedPerRequest(): void
    {

        $async = new Async(); // No base URL, so absolute URLs can be used

        $async->create(['ok', 'refused']);

        $async
            ->use('ok')->get(static::$base_url . '/echo')
            ->use('refused')->get('http://127.0.0.1:1/'); // Nothing listens on port 1

        $async->execute();

        $async->use('ok');

        $this->assertFalse($async->isError());
        $this->assertSame(0, $async->getErrorNumber());
        $this->assertSame('', $async->getErrorMessage());
        $this->assertSame(200, $async->getStatusCode());

        $async->use('refused');

        $this->assertTrue($async->isError());
        $this->assertSame(CURLE_COULDNT_CONNECT, $async->getErrorNumber());
        $this->assertNotSame('', $async->getErrorMessage());

        // Errors are cleared by the next execution

        $async->use('refused')->get(static::$base_url . '/echo');
        $async->execute();

        $this->assertFalse($async->isError());
        $this->assertSame(0, $async->getErrorNumber());

        $async->close();

    }

    public function testExecuteWithoutHandles(): void
    {
        $this->assertSame($this->async, $this->async->execute());
    }

    public function testUseInvalidIdThrowsException(): void
    {
        $this->expectException(ClientException::class);
        $this->async->use('invalid');
    }

    public function testGetHandleThrowsExceptionAfterClose(): void
    {

        $this->async->create(['one']);
        $this->async->close();

        $this->expectException(ClientException::class);
        $this->async->getHandle();

    }

    public function testSettingsAreNotReusedOnSubsequentExecutions(): void
    {

        $this->async->create(['one']);

        $this->async->use('one')->setToken('secret')->delete('header/a');
        $this->async->execute();

        $this->assertSame('a', $this->async->getHeader('X-Header-A'));

        $this->async->use('one')->get('echo');
        $this->async->execute();

        $echo = self::decode($this->async->getBody());

        $this->assertSame('GET', $echo['method']);
        $this->assertNull(self::echoedHeader($echo, 'Authorization'));
        $this->assertNull($this->async->getHeader('X-Header-A'));
        $this->assertSame('application/json', $this->async->getHeader('Content-Type'));

    }

    public function testUnsupportedProtocol(): void
    {

        $async = new Async();

        $async->create(['file']);
        $async->use('file')->get('file:///etc/hosts');
        $async->execute();

        $this->assertTrue($async->isError());
        $this->assertSame(CURLE_UNSUPPORTED_PROTOCOL, $async->getErrorNumber());
        $this->assertNotSame('', $async->getErrorMessage());
        $this->assertSame(0, $async->getStatusCode());

        $async->close();

    }

}
