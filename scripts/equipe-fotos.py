"""
Monta a pasta COMPARTILHADA de colaboradores: uma foto recortada por pessoa + a lista (colaboradores.json).
Todas as páginas do site que precisam de gente (onboard, mosaico, páginas futuras) leem daqui, em /equipe/,
em vez de cada uma ter a sua cópia das fotos.

    python -I -X utf8 scripts/equipe-fotos.py "C:/Users/User/Downloads/Fotos colaboradores"

Lê uma foto por pessoa das pastas de setor (ignora "Gestores"/"Gestoras" e "Dezembro - recortes", que repetem gente),
recorta no rosto (mesmas marcações do mosaico: scripts/onboard-mosaico-ajustes.json) e grava em public/equipe/:
  fotos/<nome-sem-acento>.webp (pequena), grandes/<o mesmo nome>.webp (para a TV)
  e colaboradores.json  [{ "nome", "setor", "foto", "cargo" }]
O cargo vem de cargos.csv, na própria pasta de fotos (Nome;Cargo, abre no Excel); sem cargo escrito, a página mostra só o setor.
Quem saiu da empresa: escreva SAIU no lugar do cargo (a foto pode continuar na pasta, a pessoa não entra na lista).
Essa pasta NÃO vai para o GitHub (o repositório é público): sobe à mão no servidor, em public_html/equipe/.
Entrou ou saiu alguém? Mude a pasta de fotos e rode de novo; suba a pasta inteira de novo.
"""
import sys, os, io, csv, glob, json, re, struct, unicodedata
from PIL import Image, ImageOps

Image.MAX_IMAGE_PIXELS = None
PASTA = sys.argv[1] if len(sys.argv) > 1 else "C:/Users/User/Downloads/Fotos colaboradores"
IGNORAR = {"Gestores", "Gestoras", "Dezembro - recortes"}
# quem está numa pasta mas é de outro setor (o nome do arquivo, em minúsculas → o setor certo)
SETOR_DE = {"hiago ronan": "Marketing", "yasmin": "Marketing", "yasmin adavia": "Marketing"}
# nome do arquivo → nome como o site escreve (para a gestora não aparecer duas vezes no seletor)
NOME_DE = {"michele": "Michelly", "ana julia": "Ana Júlia", "marcio": "Márcio", "sívila": "Sílvia"}
# foto a mais da mesma pessoa (pasta, nome do arquivo): fica só a outra
REPETIDA = {("Fiscal", "Silvia")}
SETORES = {"Contabil": "Contábil", "Pessoal": "Departamento Pessoal", "Ti": "TI", "Legalizacao": "Legalização", "Tributario": "Tributário"}
TW, TH = 360, 450                      # foto pequena (4:5): listas, seletor e "Com quem eu falo"
GW, GH = 900, 1080                     # foto grande (5:6, a moldura da tela do setor), no dobro do tamanho para a TV 4K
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


def abrir(caminho):
    """foto comum, ou .CR2 da câmera Canon (usa o JPG em tamanho cheio que vem dentro do arquivo)"""
    if not caminho.lower().endswith(".cr2"):
        return ImageOps.exif_transpose(Image.open(caminho)).convert("RGB")
    b = open(caminho, "rb").read()
    e = "<" if b[:2] == b"II" else ">"
    ini = struct.unpack(e + "I", b[4:8])[0]
    campos = {}
    for i in range(struct.unpack(e + "H", b[ini:ini + 2])[0]):
        p = ini + 2 + 12 * i
        tag, tipo = struct.unpack(e + "HH", b[p:p + 4])
        campos[tag] = struct.unpack(e + ("H" if tipo == 3 else "I"), b[p + 8:p + (10 if tipo == 3 else 12)])[0]
    im = Image.open(io.BytesIO(b[campos[0x111]:campos[0x111] + campos[0x117]])).convert("RGB")
    return im.rotate({3: 180, 6: 270, 8: 90}.get(campos.get(0x112), 0), expand=True)


def ler_cargos():
    f = os.path.join(PASTA, "cargos.csv")
    if not os.path.exists(f):
        return {}
    with open(f, encoding="utf-8-sig", newline="") as h:
        return {slug(l["Nome"]): " ".join((l["Cargo"] or "").split()) for l in csv.DictReader(h, delimiter=";") if l.get("Nome")}


def recorte(caminho, ajuste_nome, TW=TW, TH=TH):
    a = {**PADRAO, **AJUSTES.get(ajuste_nome, {})}
    im = abrir(caminho)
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
            if not f.lower().endswith((".jpg", ".jpeg", ".png", ".webp", ".cr2")):
                print("pulei (formato não suportado):", os.path.join(pasta, os.path.basename(f)))
                continue
            if (pasta, stem) in REPETIDA:
                continue
            nome = bonito(stem)
            setor = SETOR_DE.get(nome.lower(), SETORES.get(pasta, pasta))
            pessoas.append({"nome": NOME_DE.get(nome.lower(), nome), "setor": setor, "arquivo": f, "ajuste": stem})
    cargos = ler_cargos()
    sairam = [p["nome"] for p in pessoas if cargos.get(slug(p["nome"]), "").upper() == "SAIU"]
    pessoas = [p for p in pessoas if p["nome"] not in sairam]
    # dois com o mesmo nome (ex.: Pedro do Comercial e do Legalização): põe o setor entre parênteses para distinguir
    contagem = {}
    for p in pessoas:
        contagem[p["nome"].lower()] = contagem.get(p["nome"].lower(), 0) + 1
    for p in pessoas:
        if contagem[p["nome"].lower()] > 1:
            p["nome"] = f'{p["nome"]} ({p["setor"]})'
    for sub in ("fotos", "grandes"):
        os.makedirs(os.path.join(SAIDA, sub), exist_ok=True)
        for velho in glob.glob(os.path.join(SAIDA, sub, "*.webp")):
            os.remove(velho)
    lista, sem_cargo = [], []
    for p in sorted(pessoas, key=lambda p: (p["setor"], p["nome"])):
        foto = slug(p["nome"]) + ".webp"
        recorte(p["arquivo"], p["ajuste"]).save(os.path.join(SAIDA, "fotos", foto), quality=82, method=6)
        recorte(p["arquivo"], p["ajuste"], GW, GH).save(os.path.join(SAIDA, "grandes", foto), quality=80, method=6)
        cargo = cargos.get(slug(p["nome"]), "")
        if len(cargo) > 36:
            raise SystemExit(f"cargo comprido demais para a TV (máximo 36 letras): {p['nome']}: {cargo}")
        lista.append({"nome": p["nome"], "setor": p["setor"], "foto": foto, **({"cargo": cargo} if cargo else {})})
        if not cargo:
            sem_cargo.append(p["nome"])
    with open(os.path.join(SAIDA, "colaboradores.json"), "w", encoding="utf-8") as j:
        json.dump(lista, j, ensure_ascii=False, indent=1)
    print("sem cargo (aparece só o setor):", ", ".join(sem_cargo) or "ninguém")
    print("saíram (fora da lista):", ", ".join(sairam) or "ninguém")
    print("no cargos.csv, mas sem foto na pasta:", ", ".join(sorted(set(cargos) - {slug(p["nome"]) for p in pessoas} - {slug(n) for n in sairam})) or "ninguém")
    print(len(lista), "pessoas →", os.path.normpath(SAIDA))


if __name__ == "__main__":
    main()
