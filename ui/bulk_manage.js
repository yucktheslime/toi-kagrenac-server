'use strict';
(() => {
  // Remove broken portrait images, leaving the initials placeholder. No remote images.
  for (const portrait of document.querySelectorAll('img[data-npc-portrait]')) {
    portrait.addEventListener('error', () => portrait.remove(), {once:true});
    if (portrait.complete && !portrait.naturalWidth) portrait.remove();
  }
  const form = document.getElementById('bulk-form');
  if (!form) return;
  const boxes = [...form.querySelectorAll('.bulk-row')];
  const manual = form.querySelector('[name=selection_mode][value=manual]');
  const all = form.querySelector('[name=selection_mode][value=all]');
  const header = document.getElementById('select-header');
  const count = document.getElementById('selection-count');
  let anchor = null;
  function update() {
    const chosen = boxes.filter(x => x.checked).length;
    const matching = all.checked;
    count.textContent = matching ? `All ${form.dataset.matches} matching selected` : `${chosen} selected on this page`;
    header.checked = chosen === boxes.length;
    header.indeterminate = chosen > 0 && chosen < boxes.length;
    boxes.forEach(x => {
      x.closest('tr').classList.toggle('mca-selected',matching || x.checked);
      x.disabled = matching;
    });
    header.disabled = matching;
  }
  function setPage(value) {
    manual.checked = true;
    boxes.forEach(x => { x.checked = value; });
    anchor = null;
    update();
  }
  boxes.forEach((box,i) => box.addEventListener('click', event => {
    manual.checked = true;
    if (event.shiftKey && anchor !== null) {
      for(let j=Math.min(i,anchor);j<=Math.max(i,anchor);j++) boxes[j].checked = box.checked;
    }
    anchor = i;
    update();
  }));
  header.addEventListener('change',() => setPage(header.checked));
  document.getElementById('select-page').addEventListener('click',() => setPage(true));
  document.getElementById('clear-selection').addEventListener('click',() => setPage(false));
  form.querySelectorAll('[name=selection_mode]').forEach(x => x.addEventListener('change',update));
  // Do not hijack global Ctrl+A/Escape; shortcuts only work inside the table/selection bar and
  // never while an editable element (including a voice-name field) is focused.
  form.addEventListener('keydown',event => {
    if (!event.target.closest('.mca-record-table,.mca-selection-bar') ||
        event.target.matches('input:not([type=checkbox]):not([type=radio]),textarea,select')) return;
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'a') { event.preventDefault(); setPage(true); }
    if (event.key === 'Escape') { event.preventDefault(); setPage(false); }
  });
  update();
})();
