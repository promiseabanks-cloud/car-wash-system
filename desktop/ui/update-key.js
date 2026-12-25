document.getElementById('save').onclick = async () => {
  const err = document.getElementById('err'); err.textContent = '';
  try { await window.UpdateKey.save(document.getElementById('key').value); }
  catch (e) { err.textContent = e.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, ''); }
};
