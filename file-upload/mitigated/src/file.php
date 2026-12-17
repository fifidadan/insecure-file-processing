<?php
declare(strict_types=1);

const UPLOAD_STORAGE_DIR = '/var/www/uploads';
const STORED_NAME_PATTERN = '/\A[a-f0-9]{32}\.(jpg|png|gif)\z/';
const EXT_TO_MIME = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
];

function respondTextError(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo $message . "\n";
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    respondTextError(405, 'Method not allowed.');
}

$name = $_GET['name'] ?? null;
if (!is_string($name) || preg_match(STORED_NAME_PATTERN, $name, $matches) !== 1) {
    respondTextError(400, 'Invalid file identifier.');
}

$path = UPLOAD_STORAGE_DIR . '/' . $name;
if (!is_file($path) || !is_readable($path)) {
    respondTextError(404, 'File not found.');
}

$size = filesize($path);
if ($size === false) {
    respondTextError(500, 'Could not read file metadata.');
}

$mimeType = EXT_TO_MIME[$matches[1]];

http_response_code(200);
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . (string)$size);
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header(sprintf('Content-Disposition: inline; filename="%s"', $name));
header('Cache-Control: private, max-age=3600');

if ($method === 'GET') {
    readfile($path);
}
