"""
Monta o mosaico da equipe da tela de boas-vindas do onboard, com as fotos já recortadas da pasta compartilhada
public/equipe/ (a mesma lista do seletor: quem saiu fica de fora e ninguém repete). Rode antes o equipe-fotos.py:

    python -I -X utf8 scripts/equipe-fotos.py "C:/Users/User/Downloads/Fotos colaboradores"
    python -I -X utf8 scripts/onboard-mosaico.py

Gera public/onboard-equipe/mosaico.webp, que NÃO vai para o GitHub (o repositório é público): sobe à mão no
servidor, em public_html/onboard-equipe/. O /onboard e o /onboard-teste usam o mesmo arquivo.
O lugar do rosto em cada foto se acerta em onboard-mosaico-ajustes.json (lido pelo equipe-fotos.py).
"""
import sys, os, json
from PIL import Image

PUBLICA = os.path.join(os.path.dirname(__file__), "..", "public")
EQUIPE = os.path.join(PUBLICA, "equipe")
SAIDA = os.path.join(PUBLICA, "onboard-equipe")
COLUNAS, LINHAS = 8, 8                 # em pé: ocupa a altura toda da tela, do lado esquerdo
TW, TH = 216, 270                      # cada quadro, em pixels (o dobro do tamanho na tela, para a TV 4K)


def pessoas():
    """mistura os setores, uma pessoa de cada por vez, para o mosaico não ficar em blocos"""
    por_setor = {}
    for p in json.load(open(os.path.join(EQUIPE, "colaboradores.json"), encoding="utf-8")):
        por_setor.setdefault(p["setor"], []).append(p["foto"])
    filas, ordem = list(por_setor.values()), []
    while any(filas):
        for fila in filas:
            if fila:
                ordem.append(fila.pop(0))
    return ordem


def main():
    fotos = pessoas()
    vagas = COLUNAS * LINHAS
    if len(fotos) > vagas:
        sys.exit(f"{len(fotos)} fotos para {vagas} quadros: aumente COLUNAS ou LINHAS")
    # fundo transparente: os quadros que sobram ficam vazios na última coluna, que some no degradê
    tela = Image.new("RGBA", (COLUNAS * TW, LINHAS * TH), (0, 0, 0, 0))
    vazios = {r * COLUNAS + COLUNAS - 1 for r in range(min(vagas - len(fotos), LINHAS))}
    livres = [n for n in range(vagas) if n not in vazios]
    for n, foto in zip(livres, fotos):
        im = Image.open(os.path.join(EQUIPE, "fotos", foto)).convert("RGB").resize((TW, TH), Image.LANCZOS)
        tela.paste(im, ((n % COLUNAS) * TW, (n // COLUNAS) * TH))
    os.makedirs(SAIDA, exist_ok=True)
    destino = os.path.join(SAIDA, "mosaico.webp")
    tela.save(destino, quality=80, method=6)
    print(len(fotos), "pessoas →", os.path.normpath(destino), os.path.getsize(destino) // 1024, "KB")


if __name__ == "__main__":
    main()
