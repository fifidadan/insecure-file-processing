<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');

$uploadDir = __DIR__ . '/uploads';
$files = [];

if (is_dir($uploadDir)) {
    $entries = scandir($uploadDir);
    if ($entries !== false) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            if (is_file($uploadDir . '/' . $entry)) {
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
  <title>Image Upload Lab (Vulnerable — CWE-434)</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main>
    <h1>Image Upload Lab</h1>
    <p class="hint">Vulnerable baseline (CWE-434). Upload a JPEG, PNG, or GIF image.</p>

    <form action="/upload.php" method="post" enctype="multipart/form-data">
      <label for="file">Image file</label>
      <input id="file" name="file" type="file" accept="image/jpeg,image/png,image/gif" required aria-describedby="limit">
      <p id="limit" class="hint">Allowed MIME types: image/jpeg, image/png, image/gif. Maximum size: 2 MiB.</p>
      <button type="submit">Upload image</button>
    </form>

    <h2>Uploaded files</h2>
    <?php if ($files === []): ?>
      <p class="hint">No files uploaded yet.</p>
    <?php else: ?>
      <ul class="file-list">
        <?php foreach ($files as $name): ?>
          <li>
            <a href="/uploads/<?= rawurlencode($name) ?>"><?= escapeHtml($name) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </main>
</body>
</html>
