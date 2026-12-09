<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\MultiCurl\Api;

class ApiResponse
{

    private int $status;
    /** @var array<string, string> */
    private array $headers;
    /** @var array<mixed>|null */
    private ?array $body;

    /**
     * @param int $status
     * @param array<string, string> $headers
     * @param array<mixed>|null $body
     */
    public function __construct(int $status, array $headers, ?array $body)
    {
        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
    }

    /**
     * Get response HTTP status code.
     *
     * @return int
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Get response headers.
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Get response body.
     *
     * @return array<mixed>|null
     */
    public function getBody(): ?array
    {
        return $this->body;
    }

}