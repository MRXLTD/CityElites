// How much is typed below every field with a least (or a long one with a most), so nothing turns out too short at the end.
(() => {
  document.querySelectorAll('textarea[minlength], textarea[maxlength], input[type="text"][minlength], input:not([type])[minlength]').forEach((field) => {
    const min = Number(field.getAttribute('minlength')) || 0;
    const max = Number(field.getAttribute('maxlength')) || 0;
    if (!min && max > 5000) return;
    const note = document.createElement('div');
    note.className = 'form-text text-end m-0';
    note.setAttribute('aria-hidden', 'true');
    const count = () => {
      const typed = min ? field.value.trim().length : field.value.length;
      const full = max && field.value.length >= max * 0.9;
      note.textContent = full || !min ? `${field.value.length}/${max}` : `${typed >= min ? '✓ ' : ''}${typed}/${min}`;
    };
    field.addEventListener('input', count);
    count();
    (field.closest('.input-group') || field).insertAdjacentElement('afterend', note);
  });
})();
