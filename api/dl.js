// Seedha download: saare parts jodkar ek hi file bhejta hai
const crypto = require('crypto');
const DB_URL = 'https://apks-5c4b8-default-rtdb.firebaseio.com';
const DB_SECRET = 'ytyw8IlhJAYW0bbVnIaiP234p41yRRi0qNEyncXq';
const APP_KEY = 'DDyHBxFR17hBdl48NRQWir2R2OOXXmXHbNIYd2Pu';
const CH = 4000000;

function open(box) {
  const b = Buffer.from(box, 'base64');
  const d = crypto.createDecipheriv('aes-256-gcm', crypto.createHash('sha256').update(APP_KEY).digest(), b.subarray(0, 12));
  d.setAuthTag(b.subarray(12, 28));
  return Buffer.concat([d.update(b.subarray(28)), d.final()]).toString();
}

module.exports = async (req, res) => {
  const fail = (code, msg) => { res.statusCode = code; res.end(msg); };
  try {
    const id = String(req.query.id || '').replace(/[^a-f0-9]/g, '');
    const raw = id && await (await fetch(`${DB_URL}/untele/f:${id}.json?auth=${DB_SECRET}`)).json();
    if (typeof raw !== 'string') return fail(404, 'Link galat hai');
    const f = JSON.parse(raw);
    const ranged = f.parts.length === Math.ceil(f.size / CH);
    let start = 0, end = f.size - 1;
    const m = ranged && /^bytes=(\d+)-(\d*)$/.exec(req.headers.range || '');
    if (m) {
      start = Number(m[1]);
      if (m[2]) end = Math.min(end, Number(m[2]));
      if (start > end) return fail(416, 'Range galat');
    }
    const part = async i => {
      const [box, fid] = f.parts[i].includes('~') ? f.parts[i].split('~') : [f.bot, f.parts[i]];
      const token = open(box);
      for (let t = 0; ; t++) {
        try {
          const info = await (await fetch(`https://api.telegram.org/bot${token}/getFile?file_id=${encodeURIComponent(fid)}`)).json();
          const r = info.ok && await fetch(`https://api.telegram.org/file/bot${token}/${info.result.file_path}`);
          if (r && r.ok) return Buffer.from(await r.arrayBuffer());
        } catch (e) {}
        if (t > 3) throw Error('part');
        await new Promise(ok => setTimeout(ok, 2000 * (t + 1)));
      }
    };
    const first = ranged ? Math.floor(start / CH) : 0;
    const last = ranged ? Math.floor(end / CH) : f.parts.length - 1;
    let buf = await part(first);
    res.statusCode = m ? 206 : 200;
    res.setHeader('Content-Type', 'application/octet-stream');
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Content-Disposition', `attachment; filename*=UTF-8''${encodeURIComponent(f.name)}`);
    if (ranged) {
      res.setHeader('Accept-Ranges', 'bytes');
      res.setHeader('Content-Length', end - start + 1);
      if (m) res.setHeader('Content-Range', `bytes ${start}-${end}/${f.size}`);
    }
    for (let i = first; i <= last; i++) {
      if (i > first) buf = await part(i);
      const out = ranged ? buf.subarray(Math.max(0, start - i * CH), end - i * CH + 1) : buf;
      if (res.destroyed) return;
      if (!res.write(out)) await new Promise(ok => { const go = () => { res.off('drain', go); res.off('close', go); ok(); }; res.on('drain', go); res.on('close', go); });
    }
    res.end();
  } catch (e) {
    if (res.headersSent) res.destroy(); else fail(502, 'Download fail hua, dobara try karo');
  }
};
