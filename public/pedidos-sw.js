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
    data: { url: d.url || "/" },
  }));
});

// tocar no aviso abre o pedido; se a página já estiver aberta, usa a mesma janela
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const alvo = new URL((e.notification.data && e.notification.data.url) || "/", self.location.origin);
  // o aviso traz o endereço da página de pedidos (pedidos.contabilempresarial.com.br); de outro endereço, abre em janela nova
  if (alvo.origin !== self.location.origin) {
    if (alvo.hostname === "pedidos.contabilempresarial.com.br") e.waitUntil(self.clients.openWindow(alvo.href));
    return;
  }
  e.waitUntil((async () => {
    const janelas = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
    for (const c of janelas) {
      const u = new URL(c.url);
      if (c.frameType !== "nested" && u.origin === self.location.origin && (u.pathname === "/" || u.pathname.startsWith("/pedidos"))) { await c.navigate(alvo.href).catch(() => {}); return c.focus(); }
    }
    return self.clients.openWindow(alvo.href);
  })());
});
