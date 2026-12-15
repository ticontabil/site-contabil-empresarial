// Service worker do /calendario: só existe para o navegador oferecer "instalar o aplicativo".
// Não guarda nada em cache de propósito: o calendário tem dados da equipe e exige senha, então sempre vem da internet.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (e) => e.waitUntil(self.clients.claim()));
self.addEventListener("fetch", () => {});
