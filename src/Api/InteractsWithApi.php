<?php

namespace Bayfront\MultiCurl\Api;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\MultiCurl\Async;
use Bayfront\MultiCurl\Exceptions\ClientException;
use Bayfront\MultiCurl\Exceptions\ApiException;

trait InteractsWithApi
{

    private string $base_url = '';

    /**
     * Set base URL.
     *
     * @param string $base_url
     * @return $this
     */
    public function setBaseUrl(string $base_url): static
    {
        $this->base_url = $base_url;
        return $this;
    }

    /**
     * Get base URL.
     *
     * @return string
     */
    public function getBaseUrl(): string
    {
        return $this->base_url;
    }

    private array $authentication_headers = [];

    /**
     * Set authentication headers.
     *
     * @param array $headers
     * @return $this
     */
    public function setAuthenticationHeaders(array $headers): static
    {
        $this->authentication_headers = array_merge($this->authentication_headers, $headers);
        return $this;
    }

    /**
     * Get authentication headers.
     *
     * @return array
     */
    public function getAuthenticationHeaders(): array
    {
        return $this->authentication_headers;
    }

    /**
     * Remove authentication headers.
     *
     * @param array $header_keys (Array of keys to remove. If empty, all authentication headers are removed.)
     * @return $this
     */
    public function forgetAuthenticationHeaders(array $header_keys = []): static
    {

        if (empty($header_keys)) {
            $this->authentication_headers = [];
        } else {
            Arr::forget($this->authentication_headers, $header_keys);
        }

        return $this;

    }

    public const string METHOD_CONNECT = 'CONNECT';
    public const string  METHOD_DELETE = 'DELETE';
    public const string  METHOD_GET = 'GET';
    public const string  METHOD_HEAD = 'HEAD';
    public const string  METHOD_OPTIONS = 'OPTIONS';
    public const string  METHOD_PATCH = 'PATCH';
    public const string  METHOD_POST = 'POST';
    public const string  METHOD_PUT = 'PUT';
    public const string  METHOD_TRACE = 'TRACE';

    private array $headers = [];

    /**
     * Set headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @param array $headers
     * @return $this
     */
    public function setHeaders(string $method, array $headers): static
    {
        $this->headers[$method] = array_merge(Arr::get($this->headers, $method, []), $headers);
        return $this;
    }

    /**
     * Remove headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @param array $header_keys (Array of keys to remove)
     * @return $this
     */
    public function forgetHeaders(string $method, array $header_keys): static
    {
        if (isset($this->headers[$method])) {
            Arr::forget($this->headers[$method], $header_keys);
        }

        return $this;
    }

    /**
     * Get headers for every request.
     *
     * @param string $method (Valid METHOD_* constant)
     * @return array
     */
    public function getHeaders(string $method): array
    {
        return Arr::get($this->headers, $method, []);
    }

    private ?Async $async = null;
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

        if (in_array($apiRequest->getId(), $this->request_ids, true)) {
            throw new ApiException('Unable to add request (' . $apiRequest->getId() . '): Duplicate request ID');
        }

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

        try {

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
            } else if ($request_method === self::METHOD_TRACE) {
                $this->async->trace($apiRequest->getPath(), $apiRequest->getData(), true);
            }

        } catch (ClientException $e) {
            throw new ApiException('Unable to add request (' . $apiRequest->getId() . '): ' . $e->getMessage(), 0, $e);
        }

        $this->request_ids[] = $apiRequest->getId();

        return $this;

    }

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

        try {
            $this->async->execute();
        } catch (ClientException $e) {
            $this->async->close();
            $this->async = null;
            $this->request_ids = [];
            throw new ApiException('Unable to execute: ' . $e->getMessage(), 0, $e);
        }

        foreach ($this->request_ids as $id) {

            try {
                $this->async->use($id);
            } catch (ClientException) {
                throw new ApiException('Unable to execute: Invalid ID(s)');
            }

            $this->responses[$id] = [
                'status' => $this->async->getStatusCode(),
                'headers' => $this->async->getHeaders(),
                'body' => $this->decodeBody($this->async->getBody())
            ];

        }

        // Reset
        $this->async->close();
        $this->async = null;
        $this->request_ids = [];

        return $this;

    }

    /**
     * Decode a JSON response body.
     *
     * Returns null if the body is not a JSON object or array.
     *
     * @param mixed $body
     * @return array|null
     */
    private function decodeBody(mixed $body): ?array
    {

        if (!is_string($body) || $body === '') {
            return null;
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : null;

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

        return new ApiResponse(Arr::get($this->responses[$id], 'status', 0), Arr::get($this->responses[$id], 'headers', []), Arr::get($this->responses[$id], 'body'));

    }

}