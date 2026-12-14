const form = document.querySelector('#zip-form');
const archive = document.querySelector('#archive');
const submitButton = form.querySelector('button');
const status = document.querySelector('#status');
const files = document.querySelector('#files');

form.addEventListener('submit', async event => {
  event.preventDefault();
  const file = archive.files[0];
  if (!file) return;

  submitButton.disabled = true;
  status.textContent = 'Checking archive…';
  files.replaceChildren();
  files.hidden = true;

  try {
    const response = await fetch('/extract', {
      method: 'POST',
      headers: { 'Content-Type': 'application/zip' },
      body: file
    });
    const result = await response.json();
    if (!response.ok) {
      status.textContent = result.error;
      return;
    }

    status.textContent = result.files.length + ' file(s) extracted into ' + result.folder + '.';
    for (const name of result.files) {
      const item = document.createElement('li');
      item.textContent = name;
      files.append(item);
    }
    files.hidden = result.files.length === 0;
  } catch {
    status.textContent = 'Could not get a response from the lab.';
  } finally {
    submitButton.disabled = false;
  }
});
