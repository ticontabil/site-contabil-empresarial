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
    data: { url: d.url || "/calendario" },
  }));
});

// tocar na notificação abre o calendário no post (ou nos avisos); se já estiver aberto, usa a mesma janela
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  const alvo = new URL((e.notification.data && e.notification.data.url) || "/calendario", self.location.origin);
  if (alvo.origin !== self.location.origin || !alvo.pathname.startsWith("/calendario")) return;
  e.waitUntil((async () => {
    const janelas = await self.clients.matchAll({ type: "window", includeUncontrolled: true });
    for (const c of janelas) {
      if (new URL(c.url).pathname.startsWith("/calendario")) {
        c.postMessage({ abrir: alvo.pathname + alvo.search });
        return c.focus();
      }
    }
    return self.clients.openWindow(alvo.href);
  })());
});
