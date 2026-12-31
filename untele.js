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
  const sent = new Array(n).fill(0);
  const show = () => onPercent(Math.floor(sent.reduce((a, b) => a + b, 0) / n * 99));
  let next = 0, workers = 2, failed = false;
  const one = async i => {
    const blob = file.slice(i * CH, (i + 1) * CH), name = n > 1 ? `${file.name}.part${i + 1}` : file.name;
    for (let t = 0; ; t++) {
      const fd = new FormData();
      fd.append('file', blob, name); fd.append('name', name); fd.append('i', i);
      try {
        const d = await send('?do=chunk', fd, p => { sent[i] = p * 0.9; show(); });
        parts[i] = { id: d.id, size: d.size };
        if (d.bots > 1) workers = 3;
        sent[i] = 1; show();
        return;
      } catch (e) {
        if (failed || t > (e.retry ? 30 : 5)) throw e;
        await new Promise(r => setTimeout(r, (e.retry || 3) * 1000));
      }
    }
  };
  const work = async () => {
    try { while (!failed && next < n) await one(next++); }
    catch (e) { failed = true; throw e; }
  };
  await one(next++); // pehla tukda: bot ki ginti pata chalti hai
  await Promise.all(Array.from({ length: workers }, work));
  const done = await send('?do=finish', JSON.stringify({ name: file.name, parts }));
  onPercent(100);
  return done; // done.link
}
