<?php

namespace Bayfront\MultiCurl;

use Bayfront\MimeTypes\MimeType;
use CurlHandle;

class Client extends ClientParent
{

    private const DEFAULT_HANDLE = 'default';

    /**
     * Constructor
     *
     * @param string $base_url
     *
     */
    public function __construct(string $base_url = '')
    {

        parent::__construct($base_url);

        /*
         * Create handle for this client
         * Essentially mimicking Async create() method
         */

        /** @var CurlHandle $handle */
        $handle = curl_init();

        $this->handles[self::DEFAULT_HANDLE] = $handle;

        $this->current_handle = self::DEFAULT_HANDLE;

        $this->setDefaultOptions();

    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * Execute the given cURL session.
     *
     * @return void
     */
    private function execute(): void
    {

        $id = self::DEFAULT_HANDLE;

        $handle = $this->handles[self::DEFAULT_HANDLE];

        $this->curlPrepareHandle($id, $handle);

        // cURL response

        if (isset($this->requests[$id]['options'][CURLOPT_HEADER]) && true === $this->requests[$id]['options'][CURLOPT_HEADER]) { // If headers are part of the response

            $response = curl_exec($handle);

            $this->curlProcessResponse($id, $handle, $response);

        } else {

            $this->responses[$id]['body'] = curl_exec($handle);

        }

        $this->curlSetResponseInfo($id, $handle);

        $this->reset(); // Reset all request settings

    }

    private bool $has_closed = false;

    /**
     * Reset all settings and close the cURL handle.
     *
     * NOTE: This method is called in the class destructor.
     *
     * @return static
     */
    public function close(): self
    {

        if (false === $this->has_closed) {

            $this->reset(); // Reset all request settings

            // Reset all response settings

            $this->responses = [];

            /*
             * Remove the handle.
             * curl_close() has no effect as of PHP 8.0, and is deprecated as of PHP 8.5.
             * The handle is closed once it is no longer referenced.
             */

            $this->handles = [];

            $this->requests = [];

            $this->has_closed = true;

        }

        return $this;

    }

    /*
     * ############################################################
     * Request
     *
     * NOTE:
     * All these requests must be passed to the parent ClientClass
     * then are executed immediately
     * ############################################################
     */

    public function get(string $url, array $data = []): ClientParent
    {
        parent::get($url, $data);
        $this->execute();
        return $this;
    }

    public function connect(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::connect($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function delete(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::delete($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function head(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::head($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function options(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::options($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function patch(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::patch($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function post(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::post($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function put(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::put($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    public function trace(string $url, array $data = [], bool $json_encode = false): ClientParent
    {
        parent::trace($url, $data, $json_encode);
        $this->execute();
        return $this;
    }

    /**
     * Initiates file download in the browser.
     *
     * The file is streamed to the output as it is received,
     * so it is never held in memory in its entirety.
     *
     * @param string $url
     * @param int $memory_limit (Deprecated: no longer used, as the file is not held in memory)
     * @return void
     */
    public function download(string $url, int $memory_limit = 128): void
    {

        $id = self::DEFAULT_HANDLE;

        $url = $this->getRequestUrl($url);

        $this->setOptions([
            CURLOPT_URL => $url,
            CURLOPT_HTTPGET => true
        ]);

        $this->requests[$id]['url'] = $url;

        $handle = $this->handles[$id];

        $this->curlPrepareHandle($id, $handle);

        $headers_sent = false;

        $send_headers = function () use (&$headers_sent, $handle, $url, $id): void {

            if (true === $headers_sent) {
                return;
            }

            $headers_sent = true;

            if (headers_sent()) {
                return;
            }

            // Use the final URL, in case of redirects

            $effective_url = (string)curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);

            $filename = $this->getDownloadFilename($effective_url !== '' ? $effective_url : $url);

            $response_headers = array_change_key_case($this->responses[$id]['response_headers'] ?? []);

            $content_type = $response_headers['content-type'] ?? MimeType::fromFile($filename);

            header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
            header('Content-Type: ' . $content_type);

            /*
             * Only forward Content-Length when it is a valid number.
             * cURL does not decode the response (CURLOPT_ENCODING is not set),
             * so the bytes written match the upstream Content-Length.
             */

            if (isset($response_headers['content-length']) && ctype_digit($response_headers['content-length'])) {
                header('Content-Length: ' . $response_headers['content-length']);
            }

        };

        curl_setopt_array($handle, [
            CURLOPT_HEADER => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use ($id): int {

                if (str_starts_with($header, 'HTTP/')) { // New response (e.g. after a redirect)
                    $this->responses[$id]['response_headers'] = [];
                } else if (str_contains($header, ':')) {
                    $exp = explode(':', $header, 2);
                    $this->responses[$id]['response_headers'][trim($exp[0])] = trim($exp[1]);
                }

                return strlen($header);

            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use ($send_headers): int {

                $send_headers();

                echo $data;

                return strlen($data);

            }
        ]);

        curl_exec($handle);

        $send_headers(); // In case the response has no body

        // Remove callbacks to release their references to this object

        curl_setopt($handle, CURLOPT_HEADERFUNCTION, null);
        curl_setopt($handle, CURLOPT_WRITEFUNCTION, null);

        $this->curlSetResponseInfo($id, $handle);

        $this->reset(); // Reset all request settings

    }

    /**
     * Returns a safe filename for a download from the URL path.
     *
     * @param string $url
     * @return string
     */
    private function getDownloadFilename(string $url): string
    {

        $path = parse_url($url, PHP_URL_PATH);

        $filename = basename(rawurldecode(is_string($path) ? $path : ''));

        // Remove control characters, quotes, backslashes, path separators and semicolons

        $filename = preg_replace('/[\x00-\x1F\x7F"\\\\\/;]/u', '', $filename) ?? '';

        if ($filename === '' || $filename === '.' || $filename === '..') {
            return 'download';
        }

        return $filename;

    }

}
