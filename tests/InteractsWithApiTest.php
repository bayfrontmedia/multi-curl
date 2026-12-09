<?php

namespace Bayfront\MultiCurl\Tests;

use Bayfront\MultiCurl\Api\ApiRequest;
use Bayfront\MultiCurl\Api\InteractsWithApi;
use Bayfront\MultiCurl\Exceptions\ApiException;

class InteractsWithApiTestModel
{
    use InteractsWithApi;
}

/**
 * A class written against v3.1.1, which defines its own methods.
 * The trait must not add methods which conflict with methods the class already has.
 */
class InteractsWithApiTestOwnMethods
{

    use InteractsWithApi;

    public function decodeBody(string $json): object
    {
        return (object)['decoded' => $json];
    }

}

class InteractsWithApiTest extends ServerTestCase
{

    private InteractsWithApiTestModel $api;

    protected function setUp(): void
    {

        $this->api = new InteractsWithApiTestModel();

        // Base URL and headers are shared by all instances of the class

        $this->api->setBaseUrl(static::$base_url)
            ->forgetAuthenticationHeaders()
            ->forgetHeaders($this->api::METHOD_GET, ['Accept', 'X-Custom'])
            ->forgetHeaders($this->api::METHOD_POST, ['Accept']);

    }

    public function testRequests(): void
    {

        $this->api
            ->setHeaders($this->api::METHOD_GET, ['Accept' => 'application/json'])
            ->setAuthenticationHeaders(['X-Api-Key' => 'secret']);

        $this->api
            ->addRequest(new ApiRequest('public', 'get', '/echo', ['foo' => 'bar']))
            ->addRequest(new ApiRequest('private', $this->api::METHOD_POST, '/echo', ['foo' => 'bar'], [], true))
            ->execute();

        $public = $this->api->getResponse('public');

        $this->assertSame(200, $public->getStatus());
        $this->assertSame('application/json', $public->getHeaders()['Content-Type']);

        $body = $public->getBody();

        $this->assertIsArray($body);
        $this->assertSame('GET', $body['method']);
        $this->assertSame(['foo' => 'bar'], $body['query']);
        $this->assertSame('application/json', self::echoedHeader($body, 'Accept'));
        $this->assertNull(self::echoedHeader($body, 'X-Api-Key'));

        $private = $this->api->getResponse('private')->getBody();

        $this->assertIsArray($private);
        $this->assertSame('POST', $private['method']);
        $this->assertSame('{"foo":"bar"}', $private['body']);
        $this->assertSame('secret', self::echoedHeader($private, 'X-Api-Key'));

    }

    public function testRequestHeadersOverrideHeaders(): void
    {

        $this->api->setHeaders($this->api::METHOD_GET, ['X-Custom' => 'global']);

        $this->api
            ->addRequest(new ApiRequest('request', 'GET', 'echo', [], ['X-Custom' => 'request']))
            ->execute();

        $body = $this->api->getResponse('request')->getBody();

        $this->assertIsArray($body);
        $this->assertSame('request', self::echoedHeader($body, 'X-Custom'));

    }

    public function testScalarJsonBodyIsNull(): void
    {

        $this->api->addRequest(new ApiRequest('scalar', 'GET', 'scalar'))->execute();

        $response = $this->api->getResponse('scalar');

        $this->assertSame(200, $response->getStatus());
        $this->assertNull($response->getBody());

    }

    public function testEmptyBodyIsNull(): void
    {

        $this->api->addRequest(new ApiRequest('head', 'HEAD', 'echo'))->execute();

        $this->assertNull($this->api->getResponse('head')->getBody());

    }

    public function testInvalidMethodThrowsException(): void
    {
        $this->expectException(ApiException::class);
        $this->api->addRequest(new ApiRequest('invalid', 'INVALID', 'echo'));
    }

    public function testInvalidMethodDoesNotAddRequest(): void
    {

        try {
            $this->api->addRequest(new ApiRequest('invalid', 'INVALID', 'echo'));
        } catch (ApiException) {
            // Expected
        }

        $this->api->addRequest(new ApiRequest('valid', 'GET', 'echo'))->execute();

        $this->assertSame(200, $this->api->getResponse('valid')->getStatus());

        $this->expectException(ApiException::class);
        $this->api->getResponse('invalid');

    }

    public function testGetResponseInvalidIdThrowsException(): void
    {
        $this->expectException(ApiException::class);
        $this->api->getResponse('invalid');
    }

    public function testClassMethodsDoNotConflictWithTrait(): void
    {

        $api = new InteractsWithApiTestOwnMethods();

        $api->setBaseUrl(static::$base_url)
            ->addRequest(new ApiRequest('request', 'GET', 'echo'))
            ->execute();

        $body = $api->getResponse('request')->getBody();

        $this->assertIsArray($body);
        $this->assertSame('GET', $body['method']);

    }

    public function testTraitOnlyHasPublicMethods(): void
    {

        /*
         * Methods of the class using the trait take precedence over the trait's own methods.
         * Non-public methods added to the trait could be silently replaced by the class, so none should exist.
         */

        $methods = (new \ReflectionClass(InteractsWithApi::class))->getMethods(\ReflectionMethod::IS_PRIVATE | \ReflectionMethod::IS_PROTECTED);

        $this->assertSame([], array_map(fn(\ReflectionMethod $method): string => $method->getName(), $methods));

    }

    public function testExecuteWithoutRequests(): void
    {
        $this->assertSame($this->api, $this->api->execute());
    }

    public function testHeaders(): void
    {

        $this->api->setHeaders($this->api::METHOD_GET, ['Accept' => 'application/json', 'X-Custom' => 'custom']);

        $this->assertSame(['Accept' => 'application/json', 'X-Custom' => 'custom'], $this->api->getHeaders($this->api::METHOD_GET));

        $this->api->forgetHeaders($this->api::METHOD_GET, ['X-Custom']);

        $this->assertSame(['Accept' => 'application/json'], $this->api->getHeaders($this->api::METHOD_GET));
        $this->assertSame([], $this->api->getHeaders($this->api::METHOD_PUT));

    }

    public function testForgetHeadersForMethodWithoutHeaders(): void
    {

        $this->api->forgetHeaders($this->api::METHOD_TRACE, ['Accept']);

        $this->assertSame([], $this->api->getHeaders($this->api::METHOD_TRACE));

    }

    public function testForgetAuthenticationHeaders(): void
    {

        $this->api->setAuthenticationHeaders(['X-Api-Key' => 'secret', 'X-Other' => 'other']);

        $this->api->forgetAuthenticationHeaders(['X-Other']);

        $this->assertSame(['X-Api-Key' => 'secret'], $this->api->getAuthenticationHeaders());

        $this->api->forgetAuthenticationHeaders();

        $this->assertSame([], $this->api->getAuthenticationHeaders());

    }

}
