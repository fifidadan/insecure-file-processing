<?php
declare(strict_types=1);

const ALLOWED_MIME_TYPES = [
    'image/jpeg',
    'image/png',
    'image/gif',
];

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function parseIniBytes(string $value): int
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return 0;
    }

    $unit = strtolower($trimmed[strlen($trimmed) - 1]);
    $number = (int)$trimmed;

    return match ($unit) {
        'g' => $number * 1024 * 1024 * 1024,
        'm' => $number * 1024 * 1024,
        'k' => $number * 1024,
        default => $number,
    };
}

function renderResponse(int $statusCode, string $heading, string $message, ?string $uploadedFilename = null): never
{
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');

    $statusClass = $statusCode >= 200 && $statusCode < 300 ? 'status-ok' : 'status-error';
    $safeHeading = escapeHtml($heading);
    $safeMessage = escapeHtml($message);
    $fileLinkHtml = '';

    if ($uploadedFilename !== null) {
        $href = '/uploads/' . rawurlencode($uploadedFilename);
        $label = '/uploads/' . escapeHtml($uploadedFilename);
        $fileLinkHtml = sprintf('<p>Uploaded URL: <a href="%s">%s</a></p>', $href, $label);
    }

    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$safeHeading} — Image Upload Lab</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main>
    <h1>Image Upload Lab</h1>
    <div class="status {$statusClass}" role="status">
      <h2>{$safeHeading}</h2>
      <p>{$safeMessage}</p>
      {$fileLinkHtml}
    </div>
    <a class="back-link" href="/">Back to upload form</a>
  </main>
</body>
</html>
HTML;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    renderResponse(405, 'Method not allowed', 'Send a POST multipart/form-data request to upload a file.');
}

$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
$postMaxBytes = parseIniBytes((string)ini_get('post_max_size'));
if (empty($_FILES) && empty($_POST) && $postMaxBytes > 0 && $contentLength > $postMaxBytes) {
    renderResponse(413, 'Payload too large', 'Uploaded payload exceeds the 2 MiB size limit.');
}

if (!isset($_FILES['file']) || !is_array($_FILES['file']) || !isset($_FILES['file']['error']) || !is_int($_FILES['file']['error'])) {
    renderResponse(400, 'Bad request', 'No file was provided in the "file" field.');
}

$file = $_FILES['file'];

if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
    renderResponse(413, 'Payload too large', 'Uploaded file exceeds the 2 MiB size limit.');
}

if ($file['error'] === UPLOAD_ERR_NO_FILE) {
    renderResponse(400, 'Bad request', 'No file was selected for upload.');
}

if ($file['error'] !== UPLOAD_ERR_OK) {
    renderResponse(400, 'Upload failed', sprintf('File upload failed (error code %d).', $file['error']));
}

// INTENTIONALLY VULNERABLE (CWE-434):
// Relies exclusively on the client-supplied Content-Type header ($_FILES['file']['type'])
// without validating the file extension, inspecting magic bytes, renaming the file,
// or isolating uploads outside the executable webroot.
$clientMimeType = (string)($file['type'] ?? '');
if (!in_array($clientMimeType, ALLOWED_MIME_TYPES, true)) {
    renderResponse(
        415,
        'Unsupported media type',
        sprintf(
            'Only %s uploads are allowed. Received Content-Type: %s',
            implode(', ', ALLOWED_MIME_TYPES),
            $clientMimeType !== '' ? $clientMimeType : '(empty)'
        )
    );
}

$rawName = (string)($file['name'] ?? '');
if (str_contains($rawName, "\0")) {
    renderResponse(400, 'Bad request', 'Invalid filename.');
}

$filename = basename(str_replace('\\', '/', $rawName));
if ($filename === '' || $filename === '.' || $filename === '..') {
    renderResponse(400, 'Bad request', 'Invalid filename.');
}

$uploadDir = __DIR__ . '/uploads';
$destination = $uploadDir . '/' . $filename;

if (!move_uploaded_file((string)$file['tmp_name'], $destination)) {
    renderResponse(500, 'Storage error', 'Could not save the uploaded file.');
}

renderResponse(
    201,
    'File uploaded',
    sprintf('Saved "%s" (Content-Type: %s).', $filename, $clientMimeType),
    $filename
);
