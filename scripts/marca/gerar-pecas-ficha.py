#!/usr/bin/env python3
"""Exporta as peças da marca da Ficha em PNG (banner de compartilhamento, Instagram) via Chromium headless.

Uso: python3 -I scripts/marca/gerar-pecas-ficha.py <saida-do-gerar-logo> public/css/fonts/Manrope-latin.woff2 <dir-saida>
Precisa do chromium no PATH. O banner de compartilhamento vai para public/images/ficha/compartilhar.png.
Reproduz os quadros do canvas (Banner, FichaCard, InstaPost, InstaStory) em HTML puro.
"""
import os
import subprocess
import sys

logo_dir, fonte, saida = sys.argv[1:4]
os.makedirs(saida, exist_ok=True)
html_dir = os.path.join(saida, '_html')
os.makedirs(html_dir, exist_ok=True)

ler = lambda n: open(os.path.join(logo_dir, n), encoding='utf-8').read()
LOGO_ESCURO = ler('ficha-logo-escuro.svg')
SIMBOLO = ler('ficha-simbolo-limao.svg')
SLOGAN = 'Antes da chave, a ficha.'
SLOGAN_QUEBRA = 'Antes da chave,<br>a ficha.'
# A chamada do início (MarcaFicha::CHAMADA, 09/12/2026) é a da prévia de link; "puxe a ficha" em limão.
CHAMADA = 'Antes de captar, vender ou alugar, <span style="color:#E2EC6E">puxe a ficha</span>.'
GRADE = ("background-color:#092518;background-image:linear-gradient(rgba(250,253,250,.04) 1px,transparent 1px),"
         "linear-gradient(90deg,rgba(250,253,250,.04) 1px,transparent 1px);")


def svg_tam(svg, estilo):
    return svg.replace('<svg ', f'<svg style="{estilo}" ', 1)


CHECK = ('<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0E5F36" stroke-width="2" stroke-linecap="round" '
         'stroke-linejoin="round" style="flex:none"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>')
ALERTA = ('<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#8F5000" stroke-width="2" stroke-linecap="round" '
          'stroke-linejoin="round" style="flex:none"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/>'
          '<path d="M12 9v4"/><path d="M12 17h.01"/></svg>')


def linha(icone, titulo, texto, selo, fundo, cor):
    return (f'<div style="display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-top:1px solid #DADFDB;font-size:16px;line-height:1.4">'
            f'{icone}<span style="flex:1;min-width:0;color:#5E6963"><strong style="display:block;color:#1C2A22">{titulo}</strong>{texto}</span>'
            f'<em style="flex:none;padding:2px 8px;border-radius:6px;background:{fundo};color:{cor};font-size:14px;font-style:normal;font-weight:700">{selo}</em></div>')


FICHA = f'''<div style="position:relative;width:560px;height:600px;box-sizing:border-box;padding:0 12px 16px 0;color:#1C2A22">
<div style="position:absolute;top:26px;right:0;bottom:0;left:16px;border-radius:10px;background:#DDE6E0;transform:rotate(2.2deg)"></div>
<div style="position:relative;overflow:hidden;border-radius:10px;background:#fff;box-shadow:0 30px 70px rgba(0,0,0,.4)">
<div style="display:flex;justify-content:space-between;gap:16px;padding:13px 22px;border-bottom:1px solid #DADFDB;background:#F1F4F1;font-size:15px;color:#5E6963"><strong style="color:#10422E">Ficha do Imóvel</strong><span>Exemplo ilustrativo</span></div>
<div style="display:flex;flex-direction:column;gap:16px;padding:24px 26px 26px">
<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px">
<div style="min-width:0"><p style="margin:0;font-size:30px;font-weight:800;line-height:1.2;letter-spacing:-.015em;color:#10422E">Posso comprar?</p>
<p style="margin:4px 0 0;font-size:15px;line-height:1.45;color:#5E6963">Matrícula 48.213 · 4º RI de São Paulo</p></div>
<p style="flex:none;margin:6px 4px 0 0;padding:6px 14px;border:4px double #8F5000;border-radius:8px;color:#8F5000;font-size:13px;font-weight:700;line-height:1.35;text-align:center;white-space:nowrap;transform:rotate(-7deg)"><strong style="display:block;font-size:22px;font-weight:800;letter-spacing:.04em;text-transform:uppercase">Atenção</strong>03/12/2026</p>
</div>
<div>
{linha(CHECK, 'Matrícula', 'Sem penhora, hipoteca ou indisponibilidade', 'Sem ônus', '#DAF3E1', '#0E5F36')}
{linha(ALERTA, 'Vendedor', '1 protesto, de março de 2025', '1 protesto', '#FBEDD1', '#8F5000')}
{linha(CHECK, 'Processos', 'Nenhum contra o vendedor no TJSP e no TRF3', 'Nada consta', '#DAF3E1', '#0E5F36')}
{linha(CHECK, 'IPTU', 'Sem débito na prefeitura', 'Em dia', '#DAF3E1', '#0E5F36')}
</div>
<p style="margin:0;padding:14px 16px;border-radius:8px;background:#FBEDD1;font-size:15px;line-height:1.5;color:#3E2A0C"><strong style="display:block;color:#8F5000">O que fazer antes do sinal</strong>Peça ao vendedor o comprovante de quitação do protesto, ou desconte o valor no preço.</p>
</div></div></div>'''


def pagina(w, h, corpo, fundo='transparent'):
    return f'''<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>
@font-face{{font-family:"Manrope";src:url("file://{fonte}") format("woff2");font-weight:400 800}}
html,body{{margin:0;background:{fundo}}}*{{font-family:Manrope,sans-serif}}
</style></head><body><div style="position:relative;width:{w}px;height:{h}px;overflow:hidden">{corpo}</div></body></html>'''


def ficha_em(left, top, escala, giro):
    w, h = round(560 * escala), round(600 * escala)
    return (f'<div style="position:absolute;left:{left}px;top:{top}px;width:{w}px;height:{h}px;transform:rotate({giro}deg)">'
            f'<div style="width:560px;height:600px;transform:scale({escala});transform-origin:0 0">{FICHA}</div></div>')


pecas = {}

pecas['compartilhar.png'] = (1200, 630, f'''<div style="position:absolute;inset:0;{GRADE}background-size:48px 48px;color:#FAFDFA">
<div style="position:absolute;top:64px;bottom:60px;left:76px;width:560px;display:flex;flex-direction:column;justify-content:space-between">
{svg_tam(LOGO_ESCURO, 'display:block;width:266px;height:64px')}
<div style="display:flex;flex-direction:column;gap:22px">
<p style="margin:0;font-size:56px;font-weight:800;line-height:1.05;letter-spacing:-.03em">{CHAMADA}</p>
<p style="margin:0;max-width:500px;font-size:23px;font-weight:600;line-height:1.4;color:#B8C9BD">Matrícula e quem assina, conferidos num PDF com sinal verde, amarelo ou vermelho.</p>
</div>
<p style="margin:0;font-size:24px;font-weight:800;color:#E2EC6E">fichadoimovel.com.br</p>
</div>{ficha_em(676, 58, 0.86, -2.5)}</div>''')

pecas['instagram-post.png'] = (1080, 1350, f'''<div style="position:absolute;inset:0;{GRADE}background-size:64px 64px;color:#FAFDFA">
<div style="position:absolute;top:96px;left:96px;right:96px;display:flex;flex-direction:column;gap:64px">
{svg_tam(LOGO_ESCURO, 'display:block;width:299px;height:72px')}
<div style="display:flex;flex-direction:column;gap:30px">
<p style="margin:0;max-width:860px;font-size:104px;font-weight:800;line-height:1;letter-spacing:-.035em">{SLOGAN_QUEBRA}</p>
<p style="margin:0;font-size:34px;font-weight:800;color:#E2EC6E">fichadoimovel.com.br</p></div></div>
{ficha_em(210, 640, 1.4, -3)}</div>''')

pecas['instagram-story.png'] = (1080, 1920, f'''<div style="position:absolute;inset:0;{GRADE}background-size:64px 64px;color:#FAFDFA">
<div style="position:absolute;top:260px;left:96px;right:96px;display:flex;flex-direction:column;gap:80px">
{svg_tam(LOGO_ESCURO, 'display:block;width:332px;height:80px')}
<div style="display:flex;flex-direction:column;gap:34px">
<p style="margin:0;font-size:116px;font-weight:800;line-height:1;letter-spacing:-.035em">{SLOGAN_QUEBRA}</p>
<p style="margin:0;font-size:40px;font-weight:800;color:#E2EC6E">fichadoimovel.com.br</p></div></div>
{ficha_em(134, 940, 1.45, -3)}</div>''')

# Foto de perfil: quadrado cheio (o Instagram recorta o círculo), sem os cantos arredondados do símbolo.
pecas['instagram-perfil.png'] = (1080, 1080, svg_tam(SIMBOLO.replace('rx="11"', 'rx="0"'), 'display:block;width:1080px;height:1080px'))

ICONES = {
    'comprar': '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    'alugar': '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="#E2EC6E"/>',
    'vender': '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="#E2EC6E"/>',
    'certidoes': '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M16 13H8"/><path d="M16 17H8"/>',
}
for nome, icone in ICONES.items():
    pecas[f'instagram-destaque-{nome}.png'] = (1080, 1920, f'''<div style="position:absolute;inset:0;background:#092518;display:flex;align-items:center;justify-content:center">
<svg width="420" height="420" viewBox="0 0 24 24" fill="none" stroke="#E2EC6E" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{icone}</svg></div>''')

for nome, (w, h, corpo) in pecas.items():
    arq_html = os.path.join(html_dir, nome.replace('.png', '.html'))
    open(arq_html, 'w', encoding='utf-8').write(pagina(w, h, corpo))
    destino = os.path.join(saida, nome)
    subprocess.run(['chromium', '--headless=new', '--no-sandbox', '--disable-gpu', '--hide-scrollbars',
                    '--force-device-scale-factor=1', '--default-background-color=00000000',
                    f'--screenshot={destino}', f'--window-size={w},{h}', f'file://{arq_html}'],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=90)
    print(nome, os.path.getsize(destino))
