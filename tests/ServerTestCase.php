<?php

namespace Bayfront\MultiCurl\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Starts a PHP built-in web server for the tests in the class.
 */
abstract class ServerTestCase extends TestCase
{

    /** @var resource|null */
    private static $process = null;

    protected static string $base_url = '';

    public static function setUpBeforeClass(): void
    {

        // Find an available port

        $socket = stream_socket_server('tcp://127.0.0.1:0', $error_code, $error_message);

        if ($socket === false) {
            throw new RuntimeException('Unable to find an available port: ' . $error_message);
        }

        $name = (string)stream_socket_get_name($socket, false);

        fclose($socket);

        $port = (int)substr($name, (int)strrpos($name, ':') + 1);

        $process = proc_open([
            PHP_BINARY,
            '-S',
            '127.0.0.1:' . $port,
            __DIR__ . '/server/router.php'
        ], [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w']
        ], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start web server');
        }

        self::$process = $process;

        static::$base_url = 'http://127.0.0.1:' . $port;

        // Wait for the server to accept connections

        for ($i = 0; $i < 100; $i++) {

            $connection = @fsockopen('127.0.0.1', $port);

            if ($connection !== false) {
                fclose($connection);
                return;
            }

            usleep(50000);

        }

        throw new RuntimeException('Web server did not start');

    }

    public static function tearDownAfterClass(): void
    {

        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }

        self::$process = null;

    }

    /**
     * Decode a JSON string to an array.
     *
     * @param mixed $json
     * @return array<mixed>
     */
    protected static function decode(mixed $json): array
    {

        self::assertIsString($json);

        $decoded = json_decode($json, true);

        self::assertIsArray($decoded);

        return $decoded;

    }

    /**
     * Get a request header from an /echo response, case-insensitively.
     *
     * @param array<mixed> $echo
     * @param string $header
     * @return string|null
     */
    protected static function echoedHeader(array $echo, string $header): ?string
    {

        $headers = $echo['headers'] ?? [];

        self::assertIsArray($headers);

        foreach ($headers as $k => $v) {

            if (strtolower((string)$k) === strtolower($header) && is_string($v)) {
                return $v;
            }

        }

        return null;

    }

}
