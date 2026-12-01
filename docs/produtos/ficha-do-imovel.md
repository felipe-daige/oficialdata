---
status: em-andamento
atualizado: 2026-12-01
owner: Felipe
tags: [produtos, imobiliaria, marca, ficha-do-imovel]
---

# Ficha do Imóvel

Marca própria só de imóveis, no mesmo app da OficialData, em outro domínio
(`fichadoimovel.com.br`). Motivo: foco de marketing. Quem chega querendo resolver um imóvel não se
perde no resto da OficialData. Rodapé: "Um produto OficialData". A Aivra não aparece.

## Decisões do Felipe (01/12/2026)

- Seis produtos e uma loja de certidões no lançamento; leilão ficou fora. Lista e textos:
  `App\Support\Ficha\ProdutosFicha`.
- Compra avulsa fácil (Pix ou cartão, conta criada pelo e-mail) e assinatura em pacote de pedidos.
  A taxa do cartório nunca entra no pacote.
- Área do cliente própria e simples, nunca o `/app` cheio da OficialData.
- Vigia até a escritura lança em modo reserva (processos e protestos do vendedor + matrícula no
  início e na véspera) se o monitor registral do ONR não puder ser contratado.
- Os robôs do ONR que faltam (pesquisa qualificada, certidão de ônus, monitor) são de outra frente.

## O que existe

- [x] Marca por host: `App\Support\Ficha\MarcaFicha` (lê `FICHA_URL`; vazio = desligada).
- [x] Páginas: início, `/produtos/{slug}` e `/certidoes` (`routes/ficha.php`,
  `SiteFichaController`, `resources/views/ficha/`, `public/css/ficha.css`).
- [x] `RestringeHostFicha`: no host da Ficha só responde a Ficha; `www.` vira 301; 404 com a cara
  da Ficha (renderizador em `bootstrap/app.php`).
- [x] `noindex` até `FICHA_INDEXAR=true`.
- [ ] Compra avulsa, área do cliente, produtos compostos novos, pacote e lançamento (DNS, TLS,
  remetente de e-mail, robots e sitemap).

## Como ligar

1. DNS do domínio apontando para a VPS, TLS e vhost (o Felipe configura depois de tudo pronto).
2. `.env`: `FICHA_URL=https://fichadoimovel.com.br` (sem Edit tool no `.env`, ver memória).
3. `config:cache` (www-data) em app, worker e scheduler, `route:cache`, e `queue:restart` com
   conferência de PID. `Route::domain()` é resolvido no registro: sem `route:cache` a Ficha não
   existe.
4. No lançamento: `FICHA_INDEXAR=true` e de novo o passo 3.

🔴 **Nada de `asset()` nas views da Ficha.** O `.env` de produção tem
`ASSET_URL=https://oficialdata.com.br`: todo `asset()` aponta para o domínio da OficialData, e a
fonte pedida de outro domínio cai no bloqueio de CORS do navegador. As views usam
`MarcaFicha::url()`; o teste `SiteFichaTest` ("carrega CSS, fonte e tema do próprio host") pega a
regressão.

## Log

- 2026-12-01: site da Ficha (marca por host, seis produtos, certidões, 404 próprio), desligado em
  produção. Testes: `tests/Unit/Ficha`, `tests/Feature/Ficha`.
