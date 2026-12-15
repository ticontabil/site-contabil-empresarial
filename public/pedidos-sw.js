// Service worker do /pedidos: só mostra o aviso no aparelho de quem pediu (OS iniciada, pergunta, entrega, recusa).
// Não guarda nada em cache: o andamento sempre vem da internet.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (e) => e.waitUntil(self.clients.claim()));

self.addEventListener("push", (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (_) { d = { corpo: e.data ? e.data.text() : "" }; }
  e.waitUntil(self.registration.showNotification(d.titulo || "Pedidos ao Marketing", {
    body: d.corpo || "",
    icon: "/site-novo-icone-192.png",
    tag: d.tag || undefined,
    renotify: !!d.tag,
    data: { url: d.url || "/pedidos" },
  }));
});

// tocar no aviso abre o pedido; se a página já estiver aberta, usa a mesma janela
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const alvo = new URL((e.notification.data && e.notification.data.url) || "/pedidos", self.location.origin);
  if (alvo.origin !== self.location.origin || !alvo.pathname.startsWith("/pedidos")) return;
  e.waitUntil((async () => {
    const janelas = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
    for (const c of janelas) {
      if (new URL(c.url).pathname.startsWith("/pedidos")) { await c.navigate(alvo.href).catch(() => {}); return c.focus(); }
    }
    return self.clients.openWindow(alvo.href);
  })());
});
