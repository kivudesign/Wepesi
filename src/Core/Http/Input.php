<?php

namespace Wepesi\Core\Http;
/**
 *
 */
class Input
{
    /**
     * check if the submission form is a port action
     * @param $type
     * @return bool
     */
    public static function exists($type = "POST"): bool
    {
        switch ($type) {
            case "POST":
                return !empty($_POST) || self::put() || !empty($_FILES);
            default:
                return false;
        }
    }

    /**
     * Raw request body, read once per request.
     * @var string|null
     */
    private static ?string $raw_body = null;

    /**
     * Read the raw request body only once, `php://input` may not be re-readable.
     * @return string
     */
    private static function rawBody(): string
    {
        if (self::$raw_body === null) {
            $content = file_get_contents('php://input');
            self::$raw_body = is_string($content) ? $content : '';
        }
        return self::$raw_body;
    }

    /**
     * extract data submitted as json, urlencoded or multipart form-data on POST, PUT or PATCH method
     * @return array
     */
    private static function put(): array
    {
        $file_input = self::rawBody();
        if (trim($file_input) === '') {
            return [];
        }
        // JSON must be checked first: parse_str() accepts any string and would
        // turn `{"name":"x"}` into a single meaningless key.
        $json = json_decode($file_input, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
            return $json;
        }
        $content_type = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        if (str_contains($content_type, 'multipart/form-data')) {
            return self::extractFromFormData($file_input);
        }
        parse_str($file_input, $form_input);
        return $form_input;
    }

    /**
     * Extract text fields from a multipart/form-data body (PHP only does it for POST).
     * File parts are ignored. Field names like `tags[]` or `user[name]` keep their array shape.
     * @param string $file_input raw request body
     * @return array
     */
    private static function extractFromFormData(string $file_input): array
    {
        $content_type = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (!preg_match('/boundary=(?:"([^"]+)"|([^;\s]+))/i', $content_type, $boundary_match)) {
            return [];
        }
        $boundary = $boundary_match[1] !== '' ? $boundary_match[1] : $boundary_match[2];

        $pairs = [];
        foreach (explode('--' . $boundary, $file_input) as $part) {
            $part = ltrim($part, "\r\n");
            if ($part === '' || str_starts_with($part, '--')) {
                continue;
            }
            $sections = explode("\r\n\r\n", $part, 2);
            if (count($sections) !== 2) {
                continue;
            }
            [$raw_headers, $value] = $sections;
            if (!preg_match('/name="([^"]*)"/i', $raw_headers, $name_match)
                || preg_match('/filename="/i', $raw_headers)) {
                continue;
            }
            if (str_ends_with($value, "\r\n")) {
                $value = substr($value, 0, -2);
            }
            $pairs[] = urlencode($name_match[1]) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $form_input);
        return $form_input;
    }

    /**
     * Access data information from $_GET action of url request
     * @param $item
     * @return mixed|null
     */
    static function get($item)
    {
        return $_GET[$item] ?? null;
    }

    /**
     * Access HEADER data information from header
     * Extract header data information
     * @param $item
     * @return mixed|null
     */
    public static function header($item)
    {
        $headers = getallheaders();
        if (isset($headers[$item])) {
            return $headers[$item];
        }
        return null;
    }

    /**
     * Lists params submitted via POST, PATCH or PUT action event
     * @return array
     */
    public static function body(): ?array
    {
        if (!empty($_POST)) {
            return $_POST;
        }
        $body = self::put();
        return !empty($body) ? $body : null;
    }

    /**
     * Access data information from POST or PUT action event
     * @param $item
     * @return mixed|string|null
     */
    public static function post($item){
        $self_put = self::put();
        if (isset($_POST[$item])) {
            return $_POST[$item];
        } else if (isset($self_put[$item])) {
            return $self_put[$item];
        }
        return null;
    }

    /**
     * Access data information from file upload event
     * @param string $item
     * @return mixed|null
     */
    public static function file(string $item) {
        return $_FILES[$item] ?? null;
    }
}
