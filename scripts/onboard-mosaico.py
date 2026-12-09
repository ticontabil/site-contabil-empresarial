"""
Monta o mosaico da equipe da tela 2 do /onboard a partir da pasta de fotos dos colaboradores.

    python -I -X utf8 scripts/onboard-mosaico.py "C:/Users/User/Downloads/Fotos colaboradores"

Lê uma foto por pessoa das pastas de setor (ignora "Gestoras" e "Dezembro - recortes", que repetem gente),
recorta cada uma no rosto e cola lado a lado. Gera public/onboard-equipe/mosaico.webp, que NÃO vai para o
GitHub (o repositório é público): sobe à mão no servidor, em public_html/onboard-equipe/.
Entrou ou saiu alguém? Mude a pasta e rode de novo.
"""
import sys, os, glob, json
from PIL import Image, ImageOps

Image.MAX_IMAGE_PIXELS = None
PASTA = sys.argv[1] if len(sys.argv) > 1 else "C:/Users/User/Downloads/Fotos colaboradores"
IGNORAR = {"Gestoras", "Dezembro - recortes"}
COLUNAS, LINHAS = 20, 3
TW, TH = 192, 240                      # cada quadro, em pixels (o dobro do tamanho na tela, para a TV 4K)
SAIDA = os.path.join(os.path.dirname(__file__), "..", "public", "onboard-equipe")

# onde está o rosto (x, y em fração da foto) e quanto da largura o quadro pega, só para as fotos fora do padrão
AJUSTES = json.load(open(os.path.join(os.path.dirname(__file__), "onboard-mosaico-ajustes.json"), encoding="utf-8")) \
    if os.path.exists(os.path.join(os.path.dirname(__file__), "onboard-mosaico-ajustes.json")) else {}
PADRAO = {"x": 0.5, "y": 0.3, "largura": 0.62}


def pessoas():
    fotos = []
    for setor in sorted(os.listdir(PASTA)):
        if setor in IGNORAR or not os.path.isdir(os.path.join(PASTA, setor)):
            continue
        for f in sorted(glob.glob(os.path.join(PASTA, setor, "*"))):
            if f.lower().endswith((".jpg", ".jpeg", ".png", ".webp")):
                fotos.append((setor, f))
    # mistura os setores para o mosaico não ficar em blocos
    por_setor = {}
    for s, f in fotos:
        por_setor.setdefault(s, []).append(f)
    filas, ordem = list(por_setor.values()), []
    while any(filas):
        for fila in filas:
            if fila:
                ordem.append(fila.pop(0))
    return ordem


def quadro(caminho):
    nome = os.path.splitext(os.path.basename(caminho))[0]
    a = {**PADRAO, **AJUSTES.get(nome, {})}
    im = ImageOps.exif_transpose(Image.open(caminho)).convert("RGB")
    W, H = im.size
    w = a["largura"] * W
    h = w * TH / TW
    x0 = min(max(a["x"] * W - w / 2, 0), W - w)
    y0 = min(max(a["y"] * H - h * 0.38, 0), H - h)
    return im.crop((round(x0), round(y0), round(x0 + w), round(y0 + h))).resize((TW, TH), Image.LANCZOS)


def main():
    fotos = pessoas()
    vagas = COLUNAS * LINHAS
    if len(fotos) > vagas:
        sys.exit(f"{len(fotos)} fotos para {vagas} quadros: aumente COLUNAS ou LINHAS")
    tela = Image.new("RGB", (COLUNAS * TW, LINHAS * TH), (11, 11, 11))
    # logo da Contábil toda branca, para os quadros laranja
    logo = Image.open(os.path.join(os.path.dirname(__file__), "..", "public", "logo-negative-hd.webp")).convert("RGBA")
    logo = Image.merge("RGBA", (*[Image.new("L", logo.size, 255)] * 3, logo.getchannel("A")))
    # quadros que sobram viram laranja com a marca, espalhados no meio do mosaico
    sobra = vagas - len(fotos)
    marcas = set([COLUNAS + 6, 2 * COLUNAS + 14, 13, COLUNAS + 17][:sobra])
    it = iter(fotos)
    for n in range(vagas):
        x, y = (n % COLUNAS) * TW, (n // COLUNAS) * TH
        if n in marcas:
            q = Image.new("RGB", (TW, TH), (252, 92, 0))
            l = logo.copy(); l.thumbnail((TW * 0.8, TW * 0.8))
            q.paste(l, ((TW - l.width) // 2, (TH - l.height) // 2), l)
        else:
            q = quadro(next(it))
        tela.paste(q, (x, y))
    os.makedirs(SAIDA, exist_ok=True)
    tela.save(os.path.join(SAIDA, "mosaico.webp"), quality=82, method=6)
    print(len(fotos), "pessoas,", sobra, "quadros da marca →", os.path.normpath(os.path.join(SAIDA, "mosaico.webp")))


if __name__ == "__main__":
    main()
