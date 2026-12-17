// Endereços das páginas públicas (subdomínios, 17/12/2026: toda página em nome.contabilempresarial.com.br).
// No site publicado (build) os links saem absolutos, já no subdomínio certo, sem passar por redirecionamento.
// No computador (npm run dev) continuam os caminhos de antes (/noticias, /vaga-x...), que o servidor local entende.
// O .htaccess faz o mesmo mapa do lado do servidor (endereços antigos → subdomínio, 301).

const NO_AR = import.meta.env.PROD;
const D = "contabilempresarial.com.br";

export const SITE = `https://${D}`;
export const HOST_NOTICIAS = `noticias.${D}`;
export const HOST_PRIVACIDADE = `privacidade.${D}`;
export const HOST_VAGAS = `vagas.${D}`;

/** Endereço publicado de cada página (para canonical, sitemap e e-mails): sempre absoluto. */
export const publicado = {
  inicio: `${SITE}/`,
  noticias: `https://${HOST_NOTICIAS}/`,
  noticia: (id: string) => `https://${HOST_NOTICIAS}/?id=${encodeURIComponent(id)}`,
  privacidade: `https://${HOST_PRIVACIDADE}/`,
  vagas: `https://${HOST_VAGAS}/`,
  vaga: (slug: string) => `https://${HOST_VAGAS}/${slug}`,
};

/** Link para usar na página: absoluto no ar, caminho no computador. */
export const link = {
  inicio: NO_AR ? publicado.inicio : "/",
  secao: (ancora: string) => (NO_AR ? `${SITE}/#${ancora}` : `/#${ancora}`),
  noticias: NO_AR ? publicado.noticias : "/noticias",
  noticia: (id: string) => (NO_AR ? publicado.noticia(id) : `/noticia?id=${encodeURIComponent(id)}`),
  privacidade: NO_AR ? publicado.privacidade : "/privacidade",
  vagas: NO_AR ? publicado.vagas : "/vagas-abertas",
  vaga: (slug: string) => (NO_AR ? publicado.vaga(slug) : `/vaga-${slug}`),
};

/**
 * Caminho "lógico" da página aberta, igual ao de antes da mudança (/noticias, /noticia?id=..., /vaga-x),
 * para a medição e o painel continuarem contando cada página pelo nome de sempre.
 */
export function caminhoLogico(u: URL): string {
  const h = u.hostname.toLowerCase();
  if (h === HOST_NOTICIAS) return u.searchParams.has("id") ? "/noticia" : u.pathname === "/" ? "/noticias" : u.pathname;
  if (h === HOST_PRIVACIDADE) return u.pathname === "/" ? "/privacidade" : u.pathname;
  if (h === HOST_VAGAS) return u.pathname === "/" ? "/vagas-abertas" : /^\/[a-z0-9-]+$/.test(u.pathname) ? "/vaga-" + u.pathname.slice(1) : u.pathname;
  return u.pathname;
}
