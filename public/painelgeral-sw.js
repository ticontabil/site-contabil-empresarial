// Service worker do Painel Geral: deixa instalar no celular e mostra os avisos com o app fechado.
// Nada do painel fica guardado no aparelho (são dados da equipe, com senha); sem internet, mostra só uma tela dizendo isso.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (e) => e.waitUntil(self.clients.claim()));
const FORA = `<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Painel Geral</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;box-sizing:border-box;text-align:center;background:#E9EDF2;color:#3D4450;font:16px/1.5 system-ui,sans-serif}h1{font-size:22px;margin:0 0 6px}p{margin:0 0 20px}button{border:0;border-radius:14px;padding:14px 24px;font:600 16px system-ui;color:#fff;background:#FB5D02}@media(prefers-color-scheme:dark){body{background:#23272E;color:#E6E9EE}}</style><div><h1>Sem internet</h1><p>O painel abre assim que a conexão voltar.</p><button onclick="location.reload()">Tentar de novo</button></div>`;
self.addEventListener("fetch", (e) => {
  if (e.request.mode === "navigate") e.respondWith(fetch(e.request).catch(() => new Response(FORA, { status: 503, headers: { "Content-Type": "text/html; charset=utf-8" } })));
});
self.addEventListener("push", (e) => {
  let d = {}; try { d = e.data ? e.data.json() : {}; } catch (_) {}
  e.waitUntil(self.registration.showNotification(d.titulo || "Painel Geral", { body: d.corpo || "", icon: "/aa/icone-192.png", tag: d.tag || undefined, data: { url: d.url || "/" } }));
});
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const alvo = new URL((e.notification.data && e.notification.data.url) || "/", self.location.origin); if (alvo.origin !== self.location.origin) return;
  e.waitUntil((async () => {
    for (const c of await self.clients.matchAll({ type: "window", includeUncontrolled: true })) { const u = new URL(c.url); if (u.pathname === "/") { c.postMessage({ abrir: alvo.hash }); return c.focus(); } }
    return self.clients.openWindow(alvo.href);
  })());
});
