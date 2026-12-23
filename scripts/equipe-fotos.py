"""
Monta a pasta COMPARTILHADA de colaboradores: uma foto recortada por pessoa + a lista (colaboradores.json).
Todas as páginas do site que precisam de gente (onboard, mosaico, páginas futuras) leem daqui, em /equipe/,
em vez de cada uma ter a sua cópia das fotos.

    python -I -X utf8 scripts/equipe-fotos.py "C:/Users/User/Downloads/Fotos colaboradores"

Lê uma foto por pessoa das pastas de setor (ignora "Gestores"/"Gestoras" e "Dezembro - recortes", que repetem gente),
recorta no rosto (mesmas marcações do mosaico: scripts/onboard-mosaico-ajustes.json) e grava em public/equipe/:
  fotos/<nome-sem-acento>.webp   e   colaboradores.json  [{ "nome", "setor", "foto" }]
Essa pasta NÃO vai para o GitHub (o repositório é público): sobe à mão no servidor, em public_html/equipe/.
Entrou ou saiu alguém? Mude a pasta de fotos e rode de novo; suba a pasta inteira de novo.
"""
import sys, os, glob, json, re, unicodedata
from PIL import Image, ImageOps

Image.MAX_IMAGE_PIXELS = None
PASTA = sys.argv[1] if len(sys.argv) > 1 else "C:/Users/User/Downloads/Fotos colaboradores"
IGNORAR = {"Gestores", "Gestoras", "Dezembro - recortes"}
# pessoas que não atendem cliente nos setores da lista (são do Marketing): ficam de fora da pasta /equipe/
FORA = {"hiago ronan", "yasmin", "yasmin adavia"}
SETORES = {"Contabil": "Contábil", "Pessoal": "Departamento Pessoal", "Ti": "TI", "Legalizacao": "Legalização", "Tributario": "Tributário"}
TW, TH = 360, 450                      # tamanho de cada foto (4:5), bom para telas de até ~180 px de largura, com folga para a TV
SAIDA = os.path.join(os.path.dirname(__file__), "..", "public", "equipe")
ROSTO_NA_FOTO = 0.34                   # todo rosto ocupa a mesma altura na foto
OLHAR_Y = 0.42                         # e fica no mesmo lugar: centro na horizontal, um pouco acima do meio
PADRAO = {"x": 0.5, "y": 0.32, "rosto": 0.22}
_aj = os.path.join(os.path.dirname(__file__), "onboard-mosaico-ajustes.json")
AJUSTES = json.load(open(_aj, encoding="utf-8")) if os.path.exists(_aj) else {}


def slug(texto):
    s = unicodedata.normalize("NFKD", texto).encode("ascii", "ignore").decode().lower()
    return re.sub(r"[^a-z0-9]+", "-", s).strip("-")


def bonito(nome):
    nome = " ".join(nome.split())
    return nome.title() if nome.isupper() else nome


def recorte(caminho, ajuste_nome):
    a = {**PADRAO, **AJUSTES.get(ajuste_nome, {})}
    im = ImageOps.exif_transpose(Image.open(caminho)).convert("RGB")
    W, H = im.size
    h = a["rosto"] * H / ROSTO_NA_FOTO
    w = h * TW / TH
    if w > W:
        w, h = W, W * TH / TW
    if h > H:
        h, w = H, H * TW / TH
    x0 = min(max(a["x"] * W - w / 2, 0), W - w)
    y0 = min(max(a["y"] * H - h * OLHAR_Y, 0), H - h)
    return im.crop((round(x0), round(y0), round(x0 + w), round(y0 + h))).resize((TW, TH), Image.LANCZOS)


def main():
    pessoas = []
    for pasta in sorted(os.listdir(PASTA)):
        caminho_setor = os.path.join(PASTA, pasta)
        if pasta in IGNORAR or not os.path.isdir(caminho_setor):
            continue
        for f in sorted(glob.glob(os.path.join(caminho_setor, "*"))):
            stem = os.path.splitext(os.path.basename(f))[0]
            if not f.lower().endswith((".jpg", ".jpeg", ".png", ".webp")):
                print("pulei (formato não suportado):", os.path.join(pasta, os.path.basename(f)))
                continue
            if bonito(stem).lower() in FORA:
                continue
            pessoas.append({"nome": bonito(stem), "setor": SETORES.get(pasta, pasta), "arquivo": f, "ajuste": stem})
    # dois com o mesmo nome (ex.: Pedro do Comercial e do Legalização): põe o setor entre parênteses para distinguir
    contagem = {}
    for p in pessoas:
        contagem[p["nome"].lower()] = contagem.get(p["nome"].lower(), 0) + 1
    for p in pessoas:
        if contagem[p["nome"].lower()] > 1:
            p["nome"] = f'{p["nome"]} ({p["setor"]})'
    os.makedirs(os.path.join(SAIDA, "fotos"), exist_ok=True)
    for velho in glob.glob(os.path.join(SAIDA, "fotos", "*.webp")):
        os.remove(velho)
    lista = []
    for p in sorted(pessoas, key=lambda p: (p["setor"], p["nome"])):
        foto = slug(p["nome"]) + ".webp"
        recorte(p["arquivo"], p["ajuste"]).save(os.path.join(SAIDA, "fotos", foto), quality=82, method=6)
        lista.append({"nome": p["nome"], "setor": p["setor"], "foto": foto})
    with open(os.path.join(SAIDA, "colaboradores.json"), "w", encoding="utf-8") as j:
        json.dump(lista, j, ensure_ascii=False, indent=1)
    print(len(lista), "pessoas →", os.path.normpath(SAIDA))


if __name__ == "__main__":
    main()
