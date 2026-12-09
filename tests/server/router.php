<?php

/*
 * Router for the PHP built-in web server used by the tests.
 */

$uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

$json = function (mixed $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
};

switch ($path) {

    case '/echo': // Returns details of the request

        $headers = function_exists('getallheaders') ? getallheaders() : [];

        $json([
            'method' => $method,
            'headers' => $headers,
            'query' => $_GET,
            'body' => file_get_contents('php://input')
        ]);

        break;

    case '/header/a':

        header('X-Header-A: a');
        $json(['header' => 'a']);

        break;

    case '/header/b':

        header('X-Header-B: b');
        $json(['header' => 'b']);

        break;

    case '/scalar': // Valid JSON which is not an object or array

        $json(123);

        break;

    case '/status/404':

        $json(['error' => 'Not found'], 404);

        break;

    case '/redirect':

        header('Location: /echo', true, 302);

        break;

    case '/files/report.txt':

        header('Content-Type: text/plain');
        header('Content-Length: ' . strlen('file-content'));
        echo 'file-content';

        break;

    default:

        $json(['error' => 'Unknown path'], 404);

}
