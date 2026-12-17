<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

const UPLOAD_STORAGE_DIR = '/var/www/uploads';
const STORED_NAME_PATTERN = '/\A[a-f0-9]{32}\.(jpg|png|gif)\z/';

$files = [];

if (is_dir(UPLOAD_STORAGE_DIR)) {
    $entries = scandir(UPLOAD_STORAGE_DIR);
    if ($entries !== false) {
        foreach ($entries as $entry) {
            if (preg_match(STORED_NAME_PATTERN, $entry) === 1 && is_file(UPLOAD_STORAGE_DIR . '/' . $entry)) {
                $files[] = $entry;
            }
        }
        sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    }
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Image Upload Service (Mitigated — CWE-434)</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main>
    <h1>Image Upload Service</h1>
    <p class="hint">Mitigated version (CWE-434). Server-side validation, randomized names, and non-executable storage outside DocumentRoot.</p>

    <form action="/upload.php" method="post" enctype="multipart/form-data">
      <label for="file">Image file</label>
      <input id="file" name="file" type="file" accept="image/jpeg,image/png,image/gif" required aria-describedby="limit">
      <p id="limit" class="hint">Allowed formats: JPEG, PNG, GIF (verified by file content). Maximum size: 2 MiB.</p>
      <button type="submit">Upload image</button>
    </form>

    <h2>Uploaded files</h2>
    <?php if ($files === []): ?>
      <p class="hint">No files uploaded yet.</p>
    <?php else: ?>
      <ul class="file-list">
        <?php foreach ($files as $name): ?>
          <li>
            <a href="/file.php?name=<?= rawurlencode($name) ?>"><?= escapeHtml($name) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </main>
</body>
</html>
