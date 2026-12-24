import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { runInNewContext } from "node:vm";

// Exercise the actual portal lifecycle with deterministic browser transport/events.
const source = readFileSync(new URL("./portal.js", import.meta.url), "utf8");
const lifecycle = source.slice(
  source.indexOf("function closeRealtimeSocket()"),
  source.indexOf("async function session()"),
);
function fixture() {
  let now = 0,
    id = 0;
  const timers = new Map(),
    sockets = [],
    status = { textContent: "" };
  class FakeSocket {
    static OPEN = 1;
    constructor(url) {
      assert.equal(url, "wss://192.168.1.4:5445/lan/events");
      this.readyState = 0;
      sockets.push(this);
    }
    close() {
      this.readyState = 3;
      this.onclose?.({ code: 1000 });
    }
    open() {
      this.readyState = 1;
      this.onopen?.();
    }
    heartbeat() {
      this.onmessage?.({ data: JSON.stringify({ type: "transport.alive" }) });
    }
  }
  const window = new EventTarget(),
    document = new EventTarget(),
    navigator = { onLine: true };
  document.visibilityState = "visible";
  const context = {
    window,
    document,
    navigator,
    location: { host: "192.168.1.4:5445" },
    WebSocket: FakeSocket,
    Date: { now: () => now },
    $: () => status,
    setTimeout: (fn, ms) => {
      const key = ++id;
      timers.set(key, { fn, at: now + ms });
      return key;
    },
    clearTimeout: (key) => timers.delete(key),
  };
  runInNewContext(
    "let socket=null,delay=1000,reconnectTimer=null,socketTimer=null,realtimeEnabled=false,realtimeHalted=false,lastHeartbeat=0;" +
      lifecycle +
      ";globalThis.controls={start:realtime,stop:stopRealtime};",
    context,
  );
  const tick = (ms) => {
    const end = now + ms;
    while (true) {
      const next = [...timers].sort((a, b) => a[1].at - b[1].at)[0];
      if (!next || next[1].at > end) break;
      now = next[1].at;
      timers.delete(next[0]);
      next[1].fn();
    }
    now = end;
  };
  return { ...context, sockets, status, timers, tick };
}
test("a mobile CONNECTING socket times out and a stale close cannot create another retry", () => {
  const f = fixture();
  f.controls.start();
  const old = f.sockets[0],
    staleClose = old.onclose;
  f.tick(15000);
  assert.equal(old.readyState, 3);
  assert.equal(f.timers.size, 1);
  f.tick(2000);
  assert.equal(f.sockets.length, 2);
  staleClose({ code: 1006 });
  assert.equal(f.timers.size, 1);
  f.sockets[1].open();
  f.sockets[1].heartbeat();
  assert.equal(f.status.textContent, "En línea · conexión verificada");
});
test("offline/online and returning to the foreground reconnect immediately without reloading", () => {
  const f = fixture();
  f.controls.start();
  f.sockets[0].open();
  f.sockets[0].heartbeat();
  f.navigator.onLine = false;
  f.window.dispatchEvent(new Event("offline"));
  assert.equal(f.timers.size, 0);
  f.tick(60000);
  assert.equal(f.sockets.length, 1);
  f.navigator.onLine = true;
  f.window.dispatchEvent(new Event("online"));
  assert.equal(f.sockets.length, 2);
  f.document.dispatchEvent(new Event("visibilitychange"));
  assert.equal(f.sockets.length, 3);
  f.sockets[2].open();
  f.sockets[2].heartbeat();
  assert.equal(f.status.textContent, "En línea · conexión verificada");
});
test("missing server heartbeats restart a black-holed connection instead of claiming it is online", () => {
  const f = fixture();
  f.controls.start();
  f.sockets[0].open();
  f.sockets[0].heartbeat();
  f.tick(25000);
  assert.equal(f.status.textContent, "Conexión perdida · reintentando");
  assert.equal(f.sockets[0].readyState, 3);
  f.tick(2000);
  assert.equal(f.sockets.length, 2);
});
test("revocation and logout cancel every retry and online events do not reactivate access", () => {
  const f = fixture();
  f.controls.start();
  f.sockets[0].open();
  f.sockets[0].onclose({ code: 4003 });
  f.window.dispatchEvent(new Event("online"));
  f.document.dispatchEvent(new Event("visibilitychange"));
  f.tick(60000);
  assert.equal(f.sockets.length, 1);
  assert.equal(f.timers.size, 0);
  assert.equal(f.status.textContent, "Vinculación o sesión no disponible");
  f.controls.start();
  assert.equal(f.sockets.length, 2);
  f.controls.stop();
  f.window.dispatchEvent(new Event("online"));
  f.tick(60000);
  assert.equal(f.sockets.length, 2);
  assert.equal(f.timers.size, 0);
});
