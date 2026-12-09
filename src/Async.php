<?php

namespace Bayfront\MultiCurl;

use Bayfront\MultiCurl\Exceptions\ClientException;
use CurlHandle;
use CurlMultiHandle;

class Async extends ClientParent
{

    private CurlMultiHandle $mh;

    /**
     * Constructor
     *
     * @param string $base_url
     */
    public function __construct(string $base_url = '')
    {
        parent::__construct($base_url);
        $this->mh = curl_multi_init();
    }

    public function __destruct()
    {
        $this->close();
    }

    private bool $has_closed = false;

    /**
     * Reset all settings and close the cURL handles.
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
             * Remove the handles.
             * curl_close() has no effect as of PHP 8.0, and is deprecated as of PHP 8.5.
             * The handles are closed once they are no longer referenced.
             */

            $this->handles = [];

            $this->requests = [];

            curl_multi_close($this->mh);

            $this->has_closed = true;

        }

        return $this;

    }

    /**
     * Create cURL handles with identifiers.
     *
     * cURL handles must be created before they can be used.
     *
     * @param array<string> $ids
     * @return static
     */
    public function create(array $ids): self
    {

        foreach ($ids as $id) {

            /** @var CurlHandle $handle */
            $handle = curl_init();

            $this->handles[$id] = $handle;
            $this->current_handle = $id;
            $this->setDefaultOptions();

        }

        return $this;

    }

    /**
     * Sets current cURL handle.
     *
     * Once the cURL handle has been created using create(),
     * it can be used by specifying the ID of the handle you wish to use.
     *
     * @param string $id
     * @return static
     * @throws ClientException
     */
    public function use(string $id): self
    {

        if (!isset($this->handles[$id])) {
            throw new ClientException('Unable to use client: id does not exist');
        }

        $this->current_handle = $id;

        return $this;

    }

    /**
     * Execute the given cURL session.
     *
     * The response methods will only return results after the execute() method has been called.
     *
     * @return static
     */
    public function execute(): self
    {

        foreach ($this->handles as $id => $handle) {

            $this->curlPrepareHandle($id, $handle);
            curl_multi_add_handle($this->mh, $handle);

        }

        do {

            $status = curl_multi_exec($this->mh, $running);

            if ($status !== CURLM_OK || $running === 0) {
                break;
            }

            // Wait for activity on any connection

            if (curl_multi_select($this->mh, 1.0) === -1) {
                usleep(1000); // Avoid busy looping if select fails
            }

        } while (true);

        /*
         * Get the result of each completed transfer.
         * curl_errno() and curl_error() do not return errors for transfers made with a cURL multi handle.
         */

        $results = [];

        while (($info = curl_multi_info_read($this->mh)) !== false) {

            if ($info['msg'] === CURLMSG_DONE) {
                $results[spl_object_id($info['handle'])] = $info['result'];
            }

        }

        foreach ($this->handles as $id => $handle) {

            // cURL response

            if (isset($this->requests[$id]['options'][CURLOPT_HEADER]) && true === $this->requests[$id]['options'][CURLOPT_HEADER]) { // If headers are part of the response

                $response = curl_multi_getcontent($handle);

                $this->curlProcessResponse($id, $handle, $response);

            } else {

                $this->responses[$id]['body'] = curl_multi_getcontent($handle);

            }

            $this->curlSetResponseInfo($id, $handle);

            $result = $results[spl_object_id($handle)] ?? CURLE_OK;

            if ($result !== CURLE_OK) {
                $this->responses[$id]['error_number'] = $result;
                $this->responses[$id]['error'] = true;
                $this->responses[$id]['error_message'] = curl_strerror($result) ?? 'Unknown cURL error';
            }

            if ($status !== CURLM_OK && ($this->responses[$id]['error'] ?? false) === false) {

                /*
                 * The cURL multi handle returned an error before this request completed.
                 * Mark the request as an error rather than throwing an exception.
                 */

                $this->responses[$id]['error'] = true;
                $this->responses[$id]['error_message'] = curl_multi_strerror($status) ?? 'Unknown cURL multi error';

            }

            curl_multi_remove_handle($this->mh, $handle);

        }

        $this->reset(); // Reset all request settings

        return $this;

    }

}