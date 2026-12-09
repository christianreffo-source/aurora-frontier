'use strict';
/* Aurora Frontier - server di presenza in tempo reale (WebSocket).
   Non salva nulla su disco: tiene in memoria solo chi è connesso e dove si trova.
   Account, mercato e salvataggi restano sul sito (PHP). */
const http = require('http');
const crypto = require('crypto');
const { WebSocketServer } = require('ws');

const PORT = parseInt(process.env.PORT || '8080', 10);
const SECRET = process.env.WS_SECRET || '';
const ORIGINS = (process.env.ALLOWED_ORIGINS || '').split(',').map(s => s.trim()).filter(Boolean);
const MAX_CLIENTS = parseInt(process.env.MAX_CLIENTS || '120', 10);
const ROOM_MAX = parseInt(process.env.ROOM_MAX || '24', 10);
const TICK_MS = 125;

if (SECRET.length < 16) { console.error('WS_SECRET mancante o troppo corto (min 16 caratteri).'); process.exit(1); }

/* ---------- token firmato dal PHP: base64url(json).hmac_sha256_hex ---------- */
function verifyToken(tok) {
  if (typeof tok !== 'string' || tok.length > 400) return null;
  const i = tok.lastIndexOf('.');
  if (i < 1) return null;
  const body = tok.slice(0, i), sig = tok.slice(i + 1);
  const exp = crypto.createHmac('sha256', SECRET).update(body).digest('hex');
  if (sig.length !== exp.length || !crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(exp))) return null;
  let j; try { j = JSON.parse(Buffer.from(body.replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8')); } catch (e) { return null; }
  if (!j || typeof j.u !== 'string' || !/^[a-z0-9_]{3,20}$/.test(j.u) || typeof j.exp !== 'number' || j.exp < Date.now() / 1000) return null;
  return j.u;
}

/* ---------- stato ---------- */
const clients = new Map();      // id -> client
const byUser = new Map();       // username -> client
const rooms = new Map();        // sysId -> Set(client)
let nextId = 1;

const num = (v, lim) => typeof v === 'number' && isFinite(v) && Math.abs(v) <= lim;
const vec = (a, n, lim) => Array.isArray(a) && a.length === n && a.every(x => num(x, lim));
const r1 = x => Math.round(x * 10) / 10;
const r3 = x => Math.round(x * 1000) / 1000;

function send(c, o) { if (c.ws.readyState === 1) c.ws.send(JSON.stringify(o)); }
function roomOf(c) { return c.sys ? rooms.get(c.sys) : null; }
function leaveRoom(c) {
  const r = roomOf(c);
  if (r) { r.delete(c); if (!r.size) rooms.delete(c.sys); else for (const o of r) send(o, { t: 'leave', id: c.id }); }
  c.sys = null; c.st = null;
}
function joinRoom(c, sys, d, a) {
  if (c.sys === sys) { c.d = d; c.a = a; return; }
  leaveRoom(c);
  let r = rooms.get(sys);
  if (!r) { r = new Set(); rooms.set(sys, r); }
  if (r.size >= ROOM_MAX) { send(c, { t: 'full' }); return; }
  c.sys = sys; c.d = d; c.a = a; c.st = null;
  send(c, { t: 'peers', list: [...r].map(o => ({ id: o.id, u: o.u, d: o.d, a: o.a })) });
  for (const o of r) send(o, { t: 'join', id: c.id, u: c.u, d, a });
  r.add(c);
}
function drop(c) {
  leaveRoom(c);
  clients.delete(c.id);
  if (byUser.get(c.u) === c) byUser.delete(c.u);
}

/* ---------- HTTP (salute) ---------- */
const server = http.createServer((req, res) => {
  if (req.url === '/healthz' || req.url === '/') {
    res.writeHead(200, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
    res.end(JSON.stringify({ ok: true, online: clients.size, rooms: rooms.size }));
  } else { res.writeHead(404); res.end(); }
});

const wss = new WebSocketServer({
  server, maxPayload: 1024,
  verifyClient: (info, cb) => {
    if (clients.size >= MAX_CLIENTS) return cb(false, 503, 'Server pieno');
    if (ORIGINS.length && !ORIGINS.includes(info.origin)) return cb(false, 403, 'Origine non consentita');
    cb(true);
  }
});

wss.on('connection', ws => {
  const c = { ws, id: 0, u: null, sys: null, d: 0, a: 0, st: null, tok: 40, tokT: Date.now(), alive: true, helloT: setTimeout(() => ws.close(4000, 'hello'), 8000) };
  ws.on('pong', () => { c.alive = true; });
  ws.on('error', () => {});
  ws.on('close', () => { clearTimeout(c.helloT); if (c.id) drop(c); });
  ws.on('message', raw => {
    // limite di frequenza (bucket: 40 messaggi, +40/s)
    const now = Date.now();
    c.tok = Math.min(40, c.tok + (now - c.tokT) / 25); c.tokT = now;
    if (--c.tok < 0) return;
    let m; try { m = JSON.parse(raw.toString()); } catch (e) { return; }
    if (!m || typeof m.t !== 'string') return;

    if (!c.id) {
      if (m.t !== 'hello') return;
      const u = verifyToken(m.token);
      if (!u) { ws.close(4001, 'token'); return; }
      clearTimeout(c.helloT);
      const old = byUser.get(u);
      if (old) { old.ws.close(4002, 'altro dispositivo'); drop(old); }
      c.id = nextId++; c.u = u; clients.set(c.id, c); byUser.set(u, c);
      send(c, { t: 'welcome', id: c.id, u, online: clients.size });
      return;
    }
    switch (m.t) {
      case 'sys':
        if (typeof m.s === 'string' && /^-?\d{1,4},-?\d{1,4}$/.test(m.s)) joinRoom(c, m.s, (m.d | 0) % 10, (m.a | 0) % 12);
        break;
      case 'pos':
        if (c.sys && vec(m.p, 3, 1e6) && vec(m.q, 4, 2) && num(m.s, 5000))
          c.st = [r1(m.p[0]), r1(m.p[1]), r1(m.p[2]), r3(m.q[0]), r3(m.q[1]), r3(m.q[2]), r3(m.q[3]), Math.round(m.s), m.b ? 1 : 0];
        break;
      case 'fx': {
        const r = roomOf(c);
        if (r && (m.k === 'p' || m.k === 't') && vec(m.p, 3, 1e6) && vec(m.d, 3, 2))
          for (const o of r) if (o !== c) send(o, { t: 'fx', id: c.id, k: m.k, p: m.p.map(r1), d: m.d.map(r3) });
        break;
      }
      case 'ping': send(c, { t: 'pong' }); break;
    }
  });
});

/* aggiornamenti verso i client: 8 volte al secondo, solo per le stanze con almeno 2 piloti */
setInterval(() => {
  for (const r of rooms.values()) {
    if (r.size < 2) continue;
    const all = [];
    for (const c of r) if (c.st) all.push([c.id, ...c.st]);
    if (!all.length) continue;
    for (const c of r) {
      const a = all.filter(e => e[0] !== c.id);
      if (a.length) send(c, { t: 'st', a });
    }
  }
}, TICK_MS);

/* keepalive: tiene aperte le connessioni e chiude quelle morte */
setInterval(() => {
  for (const c of clients.values()) {
    if (!c.alive) { c.ws.terminate(); continue; }
    c.alive = false; try { c.ws.ping(); } catch (e) {}
  }
}, 25000);

server.listen(PORT, () => console.log(`Aurora Frontier WS in ascolto sulla porta ${PORT}`));
