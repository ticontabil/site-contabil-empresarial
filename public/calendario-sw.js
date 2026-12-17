// Service worker do /calendario: deixa o navegador oferecer "instalar o aplicativo" e mostra as notificações no celular.
// Não guarda nada em cache de propósito: o calendário tem dados da equipe e exige senha, então sempre vem da internet.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (e) => e.waitUntil(self.clients.claim()));
self.addEventListener("fetch", () => {});

// aviso que o servidor mandou (Hiago aprovou, Yasmin enviou para aprovar…)
self.addEventListener("push", (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (_) { d = { corpo: e.data ? e.data.text() : "" }; }
  e.waitUntil(self.registration.showNotification(d.titulo || "Calendário de posts", {
    body: d.corpo || "",
    icon: "/site-novo-icone-192.png",
    tag: d.tag || undefined,
    renotify: !!d.tag,
    data: { url: d.url || "/" },
  }));
});

// tocar na notificação abre o calendário no post (ou nos avisos); se já estiver aberto, usa a mesma janela
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const alvo = new URL((e.notification.data && e.notification.data.url) || "/", self.location.origin);
  // o aviso traz o endereço do calendário (calendario.contabilempresarial.com.br); de outro endereço, abre em janela nova
  if (alvo.origin !== self.location.origin) {
    if (alvo.hostname === "calendario.contabilempresarial.com.br") e.waitUntil(self.clients.openWindow(alvo.href));
    return;
  }
  e.waitUntil((async () => {
    const janelas = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
    for (const c of janelas) {
      const u = new URL(c.url);
      // só a janela do calendário (o painel também abre neste endereço, em aba ou dentro da aba Métricas)
      if (c.frameType !== "nested" && u.origin === self.location.origin && (u.pathname === "/" || u.pathname.startsWith("/calendario"))) {
        c.postMessage({ abrir: alvo.pathname + alvo.search });
        return c.focus();
      }
    }
    return self.clients.openWindow(alvo.href);
  })());
});
