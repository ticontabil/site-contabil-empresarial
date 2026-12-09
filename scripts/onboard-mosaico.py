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
COLUNAS, LINHAS = 8, 8                 # em pé: ocupa a altura toda da tela, do lado esquerdo
TW, TH = 216, 270                      # cada quadro, em pixels (o dobro do tamanho na tela, para a TV 4K)
SAIDA = os.path.join(os.path.dirname(__file__), "..", "public", "onboard-equipe")

# onde está o rosto de cada um (centro x, y e altura, em fração da foto), marcado à mão olhando as fotos.
# Foto nova sem marcação usa o PADRAO; para acertar, acrescente o nome do arquivo em onboard-mosaico-ajustes.json.
AJUSTES = json.load(open(os.path.join(os.path.dirname(__file__), "onboard-mosaico-ajustes.json"), encoding="utf-8"))     if os.path.exists(os.path.join(os.path.dirname(__file__), "onboard-mosaico-ajustes.json")) else {}
PADRAO = {"x": 0.5, "y": 0.32, "rosto": 0.22}
ROSTO_NO_QUADRO = 0.34                 # todo rosto ocupa a mesma altura no quadro
OLHAR_Y = 0.42                         # e fica no mesmo lugar: centro na horizontal, um pouco acima do meio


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
    h = a["rosto"] * H / ROSTO_NO_QUADRO
    w = h * TW / TH
    if w > W:                           # foto estreita demais para esse zoom: pega a largura toda
        w, h = W, W * TH / TW
    if h > H:
        h, w = H, H * TW / TH
    x0 = min(max(a["x"] * W - w / 2, 0), W - w)
    y0 = min(max(a["y"] * H - h * OLHAR_Y, 0), H - h)
    return im.crop((round(x0), round(y0), round(x0 + w), round(y0 + h))).resize((TW, TH), Image.LANCZOS)


def main():
    fotos = pessoas()
    vagas = COLUNAS * LINHAS
    if len(fotos) > vagas:
        sys.exit(f"{len(fotos)} fotos para {vagas} quadros: aumente COLUNAS ou LINHAS")
    # fundo transparente: os quadros que sobram ficam vazios na última coluna, que some no degradê
    tela = Image.new("RGBA", (COLUNAS * TW, LINHAS * TH), (0, 0, 0, 0))
    sobra = vagas - len(fotos)
    vazios = set([r * COLUNAS + COLUNAS - 1 for r in range(LINHAS)][:sobra])
    it = iter(fotos)
    for n in range(vagas):
        if n in vazios:
            continue
        tela.paste(quadro(next(it)), ((n % COLUNAS) * TW, (n // COLUNAS) * TH))
    os.makedirs(SAIDA, exist_ok=True)
    tela.save(os.path.join(SAIDA, "mosaico.webp"), quality=82, method=6)
    print(len(fotos), "pessoas,", sobra, "quadros vazios →", os.path.normpath(os.path.join(SAIDA, "mosaico.webp")))


if __name__ == "__main__":
    main()
