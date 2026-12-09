<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\MultiCurl\Api;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\MultiCurl\Async;
use Bayfront\MultiCurl\Exceptions\ClientException;
use Bayfront\MultiCurl\Exceptions\ApiException;

trait InteractsWithApi
{

    private static string $base_url = '';

    /**
     * Set base URL.
     *
     * @param string $base_url
     * @return $this
     */
    public function setBaseUrl(string $base_url): static
    {
        self::$base_url = $base_url;
        return $this;
    }

    /**
     * Get base URL.
     *
     * @return string
     */
    public function getBaseUrl(): string
    {
        return self::$base_url;
    }

    /** @var array<string, string> */
    private static array $authentication_headers = [];

    /**
     * Set authentication headers.
     *
     * @param array<string, string> $headers
     * @return $this
     */
    public function setAuthenticationHeaders(array $headers): static
    {
        self::$authentication_headers = array_merge(self::$authentication_headers, $headers);
        return $this;
    }

    /**
     * Get authentication headers.
     *
     * @return array<string, string>
     */
    public function getAuthenticationHeaders(): array
    {
        return self::$authentication_headers;
    }

    /**
     * Remove authentication headers.
     *
     * @param array<string> $header_keys (Array of keys to remove. If empty, all authentication headers are removed.)
     * @return $this
     */
    public function forgetAuthenticationHeaders(array $header_keys = []): static
    {

        if (empty($header_keys)) {
            self::$authentication_headers = [];
        } else {

            foreach ($header_keys as $key) {
                unset(self::$authentication_headers[$key]);
            }

        }

        return $this;

    }

    public const METHOD_CONNECT = 'CONNECT';
    public const  METHOD_DELETE = 'DELETE';
    public const  METHOD_GET = 'GET';
    public const  METHOD_HEAD = 'HEAD';
    public const  METHOD_OPTIONS = 'OPTIONS';
    public const  METHOD_PATCH = 'PATCH';
    public const  METHOD_POST = 'POST';
    public const  METHOD_PUT = 'PUT';
    public const  METHOD_TRACE = 'TRACE';

    /** @var array<string, array<string, string>> */
    private static array $headers = [];

    /**
     * Set headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @param array<string, string> $headers
     * @return $this
     */
    public function setHeaders(string $method, array $headers): static
    {
        self::$headers[$method] = array_merge($this->getHeaders($method), $headers);
        return $this;
    }

    /**
     * Remove headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @param array<string> $header_keys (Array of keys to remove)
     * @return $this
     */
    public function forgetHeaders(string $method, array $header_keys): static
    {

        foreach ($header_keys as $key) {
            unset(self::$headers[$method][$key]);
        }

        return $this;

    }

    /**
     * Get headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @return array<string, string>
     */
    public function getHeaders(string $method): array
    {

        $headers = Arr::get(self::$headers, $method, []);

        if (!is_array($headers)) {
            return [];
        }

        /** @var array<string, string> $headers */
        return $headers;

    }

    private ?Async $async = null;

    /** @var array<string> */
    private array $request_ids = [];

    /**
     * Add API request.
     *
     * @param ApiRequest $apiRequest
     * @return $this
     * @throws ApiException
     */
    public function addRequest(ApiRequest $apiRequest): static
    {

        // Validate the request method before creating the handle

        if (!in_array($apiRequest->getMethod(), [
            self::METHOD_CONNECT,
            self::METHOD_DELETE,
            self::METHOD_GET,
            self::METHOD_HEAD,
            self::METHOD_OPTIONS,
            self::METHOD_PATCH,
            self::METHOD_POST,
            self::METHOD_PUT,
            self::METHOD_TRACE
        ], true)) {
            throw new ApiException('Unable to add request (' . $apiRequest->getId() . '): Invalid request method (' . $apiRequest->getMethod() . ')');
        }

        if ($this->async === null) {
            $this->responses = []; // Reset
            $this->async = new Async($this->getBaseUrl());
        }

        $this->async->create([$apiRequest->getId()]);

        try {
            $this->async->use($apiRequest->getId());
        } catch (ClientException) {
            throw new ApiException('Unable to add request (' . $apiRequest->getId() . '): Invalid request ID');
        }

        if ($apiRequest->requiresAuthentication()) {
            $this->async->setHeaders($this->getAuthenticationHeaders());
        }

        $request_method = $apiRequest->getMethod();

        $this->async->setHeaders($this->getHeaders($request_method));

        $this->async->setHeaders($apiRequest->getHeaders()); // Request headers override global headers

        if ($request_method === self::METHOD_CONNECT) {
            $this->async->connect($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_DELETE) {
            $this->async->delete($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_GET) {
            $this->async->get($apiRequest->getPath(), $apiRequest->getData());
        } else if ($request_method === self::METHOD_HEAD) {
            $this->async->head($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_OPTIONS) {
            $this->async->options($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_PATCH) {
            $this->async->patch($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_POST) {
            $this->async->post($apiRequest->getPath(), $apiRequest->getData(), true);
        } else if ($request_method === self::METHOD_PUT) {
            $this->async->put($apiRequest->getPath(), $apiRequest->getData(), true);
        } else { // METHOD_TRACE (request method is validated above)
            $this->async->trace($apiRequest->getPath(), $apiRequest->getData(), true);
        }

        $this->request_ids[] = $apiRequest->getId();

        return $this;

    }

    /** @var array<string, array{status: int, headers: array<string, string>, body: array<mixed>|null}> */
    private array $responses = [];

    /**
     * Execute the added requests.
     *
     * This method must be called after all requests are added, and before getResponse.
     *
     * @return $this
     * @throws ApiException
     */
    public function execute(): static
    {

        if (!$this->async instanceof Async) {
            return $this;
        }

        $this->async->execute();

        foreach ($this->request_ids as $id) {

            try {
                $this->async->use($id);
            } catch (ClientException) {
                throw new ApiException('Unable to execute: Invalid ID(s)');
            }

            /*
             * Decode the JSON body.
             * The body is null if it is empty or is not a JSON object or array.
             *
             * This is done here rather than in a separate method,
             * so the trait does not add a method which could conflict with the class using it.
             */

            $body = $this->async->getBody();

            $body = is_string($body) && $body !== '' ? json_decode($body, true) : null;

            $this->responses[$id] = [
                'status' => $this->async->getStatusCode(),
                'headers' => $this->async->getHeaders(),
                'body' => is_array($body) ? $body : null
            ];

        }

        // Reset
        $this->async->close();
        $this->async = null;
        $this->request_ids = [];

        return $this;

    }

    /**
     * Get API response.
     *
     * @param string $id : Unique request ID
     * @return ApiResponse
     * @throws ApiException
     */
    public function getResponse(string $id): ApiResponse
    {

        if (!isset($this->responses[$id])) {
            throw new ApiException('Unable to get response (' . $id . '): Invalid ID');
        }

        return new ApiResponse($this->responses[$id]['status'], $this->responses[$id]['headers'], $this->responses[$id]['body']);

    }

}