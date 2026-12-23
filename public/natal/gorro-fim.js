// Tira o gorro de Natal da logo a partir de 26/12/2026 às 00:00 (horário de Brasília), em todas as páginas que usam o gorro.
// Quem usa o gorro carrega este arquivo no <head>. Depois do Natal, pode apagar este arquivo e as linhas que o chamam.
(function () {
  if (Date.now() < Date.parse("2026-12-26T00:00:00-03:00")) return;
  var e = document.createElement("style");
  e.textContent = "#sn-marca::before,.ct-logo::before,#marca::before,.natal::before{display:none!important}";
  document.head.appendChild(e);
})();
