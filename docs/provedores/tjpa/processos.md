---
status: concluido
atualizado: 2026-11-15
owner: consultas
tags: [tjpa, processos, consulta-processual, rpa, f5-shape]
---

# TJPA — Consulta processual (Consulta Unificada de Processos)

No ar desde **15/11/2026**. Fonte `tjpa_processos_primeiro_grau`, provider `tjpa_processos`
({@see App\Services\Consultas\Providers\TjpaProcessosProvider}), nó dedicado **`rpa-tjpa`**
(`docker/rpa/src/tjpa/processos.js`, rota `POST /tjpa-processos/consultar`). Por número e por CPF/CNPJ.

É **outro sistema** do portal de certidão (`portal-certidao.tjpa.jus.br`, hCaptcha — ver
[certidoes.md](certidoes.md)). A consulta processual é a SPA Angular
`consulta-processual-unificada-prd.tjpa.jus.br`, API `consilium-rest` por trás.

## Por que não é HTTP puro — três camadas

1. **F5 TSPD/Shape** no carregamento: cookies `TSPD_*`/`TS*` minerados pelo JS da página num Chrome
   honesto. IP de datacenter nem carrega.
2. **reCAPTCHA v2 invisível** (sitekey `6LezF3AUAAAAANR5rVuLn7hbf5l1uMtO5LdA_su3`): trava só a UI
   inicial. **O XHR da consulta NÃO leva recaptcha.**
3. Header **`Token`** (`U2FsdGVkX1...` = `AES.encrypt("ConsultaProcessoPortal|"+TOTP+"|"+time+"|"+UUID)`,
   chaves no bundle, epoch sincronizado por `getServerTime`): anexado por um interceptor do Angular a
   **cada** chamada da `consilium-rest`. O servidor confia em **cookie TSPD + Token**, não no recaptcha.

## O truque que zera o custo de origem

O componente da rota `#/consulta/resultado`, no `ngOnInit`, lê o argumento de `sessionStorage`
(chave `ASDKSYAS654ASDQ`, objeto `{parametro, parametroFormatado, tipoParametro}`) e chama
`consultarPagina(1,10)` sozinho — ligando `capthaValido` e disparando a busca pelo serviço do
Angular, logo **com o Token**. O robô só grava o argumento e navega para o resultado; o JS da página
faz o resto, **sem adulterar nada**. Assim o reCAPTCHA é pulado de vez: **custo de origem R$ 0**
(só banda do proxy). 🔴 Injetar recaptcha/callback na mão foi o que fazia o F5 devolver
`Request Rejected` — não adulterar é o contrato.

## O muro: F5 Shape clampa o IP

Medido em 15/11/2026: **~1/3 dos IPs residenciais passam no primeiro hit; o resto leva
`Request Rejected`** (HTML do F5, status 200 no envelope). Não é o valor do documento — é reputação
de egresso por IP. IP que passa, passa a sessão (vimos `getServerTime` + `processobycnpj` ambos 200
no mesmo IP). ISP fixo é PIOR (passa 1 vez e queima). Por isso:

- Saída residencial **ROTATIVA** (IPRoyal, sessão nova por passagem = IP fresco).
- O nó faz **retry de IP até um 200 limpo** (`RPA_TJPA_MAX_TENTATIVAS`, default 6). `Request Rejected`
  é **retry**, nunca "nada consta", nunca cobra. Esgotado → `TJPA_F5_RECUSOU` → o provider devolve
  `retry`.

## Endpoints da `consilium-rest`

| Chamada | Devolve |
|---|---|
| `GET /processobycnj/{numero}` | ficha de um processo: `{numero, numeroFormatado, listaProcessos:[{...}]}` |
| `GET /processobycnpj/{cnpj}/{pag}/{tam}` | página da relação: `{pagina, qtdRegistrosPagina, qtdRegistrosTotal, listaResultado:[{listaProcessos:[{...}]}]}` |
| `GET /processobycpf/{cpf}/{pag}/{tam}` | idem, por CPF |

Campos do item de `listaProcessos`: `numeroFormatado` (CNJ), `cdDocProcesso`, `instancia`,
`comarca`, `vara`, `area`, `classe` (`"436 - ..."`, com código), `assunto` (idem), `dataDistribuicao`
(ms epoch), `valorCausaFormatado`, `magistrado`, `segredoJustica`, e **`partes[]`** inline
`{nome, tipo, cpfcnpj:null, polo}`. O `cpfcnpj` **nunca** vem no público — identidade confirmada pelo
próprio filtro da origem (como RR/BA). Na LISTA o `polo` vem `\u0000` e só o `tipo` textual
(`Promovente`/`Promovido`) é confiável; na FICHA o `polo` é `A`/`P` e o `tipo` é
`RECLAMANTE`/`RECLAMADO`/`ADVOGADO`. O provider classifica por tipo, com o polo de fallback.

## Escopo entregue

- **Por número** → `processobycnj`: ficha completa (partes, inclusive advogados). 1 chamada. Robusto.
- **Por documento** → `processobycnpj`/`processobycpf` **1ª página (10)** + `qtdRegistrosTotal`
  declarado. **Uma busca por IP** (o clamp aperta chamadas repetidas), então o resto da relação fica
  DECLARADO pelo total — relação parcial não é ausência. Paginação completa fica como follow-up
  (exigiria clicar `ngb-pagination` por página, com risco de clamp em acervos grandes).
- Movimentações: a `processobycnj` não as traz; follow-up.
- Varredura: só **PJ** por ora (CNPJ positivo provado); PF entra quando um CPF fechar o laço.

## Arquitetura do nó

Nó `rpa-tjpa` (compose, profile `rpa`), imagem `Dockerfile.tjpa` = a do `rpa-tjes` (Chrome honesto +
`node_modules`) com o `src/` inteiro por cima e **CMD `node src/servidor.js`** (o server completo; a
imagem do tjes roda `src/tjes/servidor.mjs`, que não tem as rotas gerais). SEM estado persistente
(sem login gov.br/certificado): recreate é indolor. Saída residencial por `RPA_TJPA_PROXY_*`
(mapeado de `RPA_PROXY_RESIDENCIAL_*`, TTL curto). Roteado por `RpaClient::baseUrlDe('/tjpa-processos/')`.

Ledger de provas: [smokes.md](smokes.md).
