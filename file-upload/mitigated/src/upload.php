<?php
declare(strict_types=1);

const UPLOAD_STORAGE_DIR = '/var/www/uploads';
const MAX_IMAGE_DIMENSION = 8192;

const ALLOWED_EXTENSION_TO_MIME = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
];

const MIME_TO_CANONICAL_EXT = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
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

function renderResponse(int $statusCode, string $heading, string $message, ?string $storedFilename = null): never
{
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');

    $statusClass = $statusCode >= 200 && $statusCode < 300 ? 'status-ok' : 'status-error';
    $safeHeading = escapeHtml($heading);
    $safeMessage = escapeHtml($message);
    $fileLinkHtml = '';

    if ($storedFilename !== null) {
        $href = '/file.php?name=' . rawurlencode($storedFilename);
        $label = '/file.php?name=' . escapeHtml($storedFilename);
        $fileLinkHtml = sprintf('<p>Uploaded URL: <a href="%s">%s</a></p>', $href, $label);
    }

    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$safeHeading} — Image Upload Service</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main>
    <h1>Image Upload Service</h1>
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

$tmpPath = (string)($file['tmp_name'] ?? '');
if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    renderResponse(400, 'Bad request', 'Invalid uploaded file.');
}

$rawName = (string)($file['name'] ?? '');
if (str_contains($rawName, "\0")) {
    renderResponse(400, 'Bad request', 'Invalid filename.');
}

$baseName = basename(str_replace('\\', '/', $rawName));
if ($baseName === '' || trim($baseName) === '' || $baseName === '.' || $baseName === '..' || str_starts_with($baseName, '.')) {
    renderResponse(400, 'Bad request', 'Invalid filename.');
}

// Control 1: Strict extension allowlist (client Content-Type is ignored)
$clientExt = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
if (!array_key_exists($clientExt, ALLOWED_EXTENSION_TO_MIME)) {
    renderResponse(415, 'Unsupported media type', 'Only JPEG, PNG, and GIF image files are allowed.');
}

// Control 2: Server-side magic-byte MIME detection
$finfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMime = $finfo->file($tmpPath);
if (!is_string($detectedMime) || !array_key_exists($detectedMime, MIME_TO_CANONICAL_EXT)) {
    renderResponse(415, 'Unsupported media type', 'File content does not match a valid JPEG, PNG, or GIF image.');
}

// Control 3: Extension must agree with detected content type
if (ALLOWED_EXTENSION_TO_MIME[$clientExt] !== $detectedMime) {
    renderResponse(415, 'Unsupported media type', 'File extension does not match the detected image content.');
}

// Control 4: Structural image verification (dimensions + full GD decode)
$imageInfo = @getimagesize($tmpPath);
if (
    $imageInfo === false
    || (int)($imageInfo[0] ?? 0) <= 0
    || (int)($imageInfo[1] ?? 0) <= 0
    || (int)$imageInfo[0] > MAX_IMAGE_DIMENSION
    || (int)$imageInfo[1] > MAX_IMAGE_DIMENSION
    || ($imageInfo['mime'] ?? '') !== $detectedMime
) {
    renderResponse(415, 'Unsupported media type', 'Uploaded file failed server-side image validation.');
}

$decoded = match ($detectedMime) {
    'image/jpeg' => @imagecreatefromjpeg($tmpPath),
    'image/png' => @imagecreatefrompng($tmpPath),
    'image/gif' => @imagecreatefromgif($tmpPath),
    default => false,
};
if ($decoded === false) {
    renderResponse(415, 'Unsupported media type', 'Uploaded file failed server-side image validation.');
}
imagedestroy($decoded);

// Control 5: Randomized filename stored outside DocumentRoot
$canonicalExt = MIME_TO_CANONICAL_EXT[$detectedMime];
$storedFilename = bin2hex(random_bytes(16)) . '.' . $canonicalExt;
$destination = UPLOAD_STORAGE_DIR . '/' . $storedFilename;

if (!move_uploaded_file($tmpPath, $destination)) {
    renderResponse(500, 'Storage error', 'Could not save the uploaded file.');
}


@chmod($destination, 0640);

renderResponse(
    201,
    'File uploaded',
    sprintf('Verified and saved as "%s" (detected type: %s).', $storedFilename, $detectedMime),
    $storedFilename
);
