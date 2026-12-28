// UNTELE uploader: website aur API dono isko use karte hain
const UNTELE_URL = new URL(document.currentScript.src).origin + '/api/v1';
async function untele(file, key, onPercent = () => {}) {
  const CH = 4000000, n = Math.ceil(file.size / CH), parts = [];
  if (!file.size || n > 537) throw Error('File khali ho ya 2 GB se badi nahi honi chahiye');
  const send = (query, body, progress) => new Promise((ok, no) => {
    const x = new XMLHttpRequest();
    x.open('POST', UNTELE_URL + query);
    x.setRequestHeader('X-API-Key', key);
    if (progress) x.upload.onprogress = e => progress(e.loaded / e.total);
    x.onload = () => {
      let d; try { d = JSON.parse(x.responseText); } catch { d = { error: 'Server error' }; }
      d.ok ? ok(d) : no(Object.assign(Error(d.error), { retry: d.retry }));
    };
    x.onerror = () => no(Error('Internet check karo'));
    x.send(body);
  });
  for (let i = 0; i < n; i++) {
    const blob = file.slice(i * CH, (i + 1) * CH), name = n > 1 ? `${file.name}.part${i + 1}` : file.name;
    for (let t = 0; ; t++) {
      const fd = new FormData();
      fd.append('file', blob, name); fd.append('name', name);
      try {
        const d = await send('?do=chunk', fd, p => onPercent(Math.floor((i + p * 0.9) / n * 100)));
        parts.push({ id: d.id, size: d.size });
        break;
      } catch (e) {
        if (t > (e.retry ? 30 : 5)) throw e;
        await new Promise(r => setTimeout(r, (e.retry || 3) * 1000));
      }
    }
    onPercent(Math.floor((i + 1) / n * 99));
  }
  const done = await send('?do=finish', JSON.stringify({ name: file.name, parts }));
  onPercent(100);
  return done; // done.link
}
