document.querySelectorAll('[data-blog-editor]').forEach(form => {
  const blocks = form.querySelector('[data-blocks]');
  const refresh = () => [...blocks.children].forEach((block, i) => {
    block.querySelector('[data-number]').textContent = i + 1;
    block.querySelectorAll('[data-field]').forEach(field => { field.name = `sections[${i}][${field.dataset.field}]`; });
    block.querySelector('[data-move="up"]').disabled = i === 0;
    block.querySelector('[data-move="down"]').disabled = i === blocks.children.length - 1;
  });
  form.querySelector('[data-add-block]').addEventListener('click', () => {
    if (blocks.children.length >= 20) return;
    blocks.append(document.querySelector('#blog-section-template').content.cloneNode(true)); refresh();
    blocks.lastElementChild.querySelector('input').focus();
  });
  blocks.addEventListener('click', event => {
    const button = event.target.closest('button'); if (!button) return;
    const block = button.closest('[data-block]');
    if (button.hasAttribute('data-remove')) block.remove();
    else if (button.dataset.move === 'up' && block.previousElementSibling) blocks.insertBefore(block, block.previousElementSibling);
    else if (button.dataset.move === 'down' && block.nextElementSibling) blocks.insertBefore(block.nextElementSibling, block);
    refresh();
  }); refresh();
});
