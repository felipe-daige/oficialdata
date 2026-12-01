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
- Compra avulsa fácil (Pix ou cartão) e assinatura em pacote de pedidos. A taxa do cartório nunca
  entra no pacote. Conta criada pelo e-mail, sem senha na compra: proposta nossa no desenho que ele
  aprovou, não pedido dele.
- Área do cliente própria e simples, nunca o `/app` cheio da OficialData.
- Vigia até a escritura lança em modo reserva (processos e protestos do vendedor + matrícula no
  início e na véspera) se o monitor registral do ONR não puder ser contratado.
- Os robôs do ONR que faltam (pesquisa qualificada, certidão de ônus, monitor) são de outra frente.

## O que existe

- [x] Marca por host: `App\Support\Ficha\MarcaFicha` (lê `FICHA_URL`; vazio = desligada).
- [x] Páginas: início, `/produtos/{slug}` e `/certidoes` (`routes/ficha.php`,
  `SiteFichaController`, `resources/views/ficha/`, `public/css/ficha.css`).
- [x] `RestringeHostFicha`: no host da Ficha só responde a Ficha; `www.` vira 301. Todo erro
  (404, 405, 419, 429, 500, 503) sai com a cara da Ficha (`ErroFicha`, no `respond()` do
  `bootstrap/app.php`). Ícone próprio embutido na página.
- [x] `noindex` até `FICHA_INDEXAR=true`.
- [ ] Textos dos produtos para o Felipe aprovar. Prazo só com fonte: a duração do R2 e do R4 nunca
  foi medida.
- [ ] Compra avulsa, área do cliente, produtos compostos novos, pacote e lançamento (DNS, TLS,
  remetente de e-mail, robots e sitemap).

## Como ligar

🔴 **DNS por último.** Com `FICHA_URL` vazio o host não é reconhecido, e quem chegar por ele vê a
OficialData inteira, indexável. A ordem abaixo existe para isso.

1. `.env`: `FICHA_URL=https://fichadoimovel.com.br`, com `https://` (sem esquema, fica desligada).
2. `config:cache` (www-data) em app, worker e scheduler, e `route:cache`; `queue:restart` conferindo
   o PID. `Route::domain()` é resolvido no registro. Config ligada com cache de rotas antigo responde
   404 (`RestringeHostFicha`), não a OficialData.
3. Smoke dentro do contêiner com o cabeçalho `Host: fichadoimovel.com.br`: `/` é a Ficha e `/login`
   é 404.
4. Traefik: roteador e certificado para o domínio e para o `www`. O nginx não precisa de vhost
   (`server_name _`). Mudar label recria o contêiner: repetir os passos 2 e 3.
5. Só então o DNS apontando para a VPS.
6. No lançamento: `FICHA_INDEXAR=true` e de novo os passos 2 e 3.

🔴 **Nada de `asset()` nas views da Ficha.** O `.env` de produção tem
`ASSET_URL=https://oficialdata.com.br`: todo `asset()` aponta para o domínio da OficialData, e a
fonte pedida de outro domínio cai no bloqueio de CORS do navegador. As views usam
`MarcaFicha::url()`; o teste `SiteFichaTest` ("carrega CSS, fonte e tema do próprio host") pega a
regressão.

## Log

- 2026-12-01: site da Ficha (marca por host, seis produtos, certidões, 404 próprio), desligado em
  produção. Testes: `tests/Unit/Ficha`, `tests/Feature/Ficha`.
