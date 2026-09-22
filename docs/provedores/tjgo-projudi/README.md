---
status: em-andamento
atualizado: 2026-09-22
owner: OficialData
tags: [provedor, tjgo, projudi, processos]
---

# TJGO — Projudi, consulta pública "Pública processual"

> 🟢 **NO AR desde 2026-09-22.** `PROJUDI_TJGO_HABILITADO=true`, mesmo preço da família
> Projudi/eproc (decisão do Felipe). Gaps abaixo continuam abertos — não são bloqueio de venda,
> são o que falta para a fonte ficar completa.

Contrato medido do IP de produção (residencial), 2026-09-22. Contraparte da [ficha
TJPR](../tjpr-scmpp/README.md) — mesmo software de origem (Projudi), instalação diferente: o TJGO
roda Projudi "de fábrica", não o fork SCMPP do TJPR, e nada do parser/provider de lá se reaproveita
além do contrato acima (`data[0].processos[]`).

## Achado (2026-09-22)

`docs/produtos/monitoramento-processos/mapa-sistemas-tribunais.md` classificava o TJGO como
"Projudi, o pior alvo": landing com formulário de LOGIN visível, e nenhum link de busca no HTML —
leitura de 2026-09-02. **Estava incompleta, não errada:** a landing (`projudi.tjgo.jus.br/`, 110 KB,
bate com a medição antiga) tem sim os três forms de login (`formLogin`, `LogOnCorporativo`,
`LoginCertificado`) — E, ao lado, um link solto `Pública processual` que não passa por nenhum:

```
<a href="./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24" title="Consultar Processos de 1º e 2º grau">
  Pública processual
</a>
```

Sem e-SAJ nem eproc no TJGO (DNS vazio em `esaj.`/`eproc*.tjgo.jus.br`) — este é o único caminho.

## Entrada

`GET https://projudi.tjgo.jus.br/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` — sem login,
200/35 KB. Devolve o formulário com os campos de busca e o widget do Turnstile.

🔴 **A busca é ÚNICA para 1º e 2º grau.** O próprio título do link diz "Consultar Processos de 1º
e 2º grau" — não é um parâmetro a mais, é o desenho: a relação devolvida não marca a instância por
linha, e o formulário não tem seletor de grau. Diferente do TJPR (duas fontes, um caderno cada),
o TJGO é UMA fonte só (`tjgo_projudi_processos`), `grausAtendidos() => [1, 2]`.

## Formulário (`name="Formulario"`, `action="BuscaProcesso"`, POST)

| Campo | Uso |
|---|---|
| `ProcessoNumero` | número do processo — **formato não confirmado** (só testado dígitos puros, sem sucesso; ver §Gaps) |
| `NomeParte` | busca por nome (aceita `PesquisarNomeExato=true/false`) |
| `CpfCnpjParte` | **campo provado** — busca por documento, com ou sem máscara |
| `Inquerito` | número de inquérito/TCO — não exercitado |
| `PaginaAtual`, `PaginaAnterior`, `TipoConsultaProcesso=24`, `BuscaPublica=1`, `ServletRedirect=null`, `QuantidadeRegistrosPagina` | estado do wizard — copiar os valores de hidden fields da página do formulário |
| `g-recaptcha-response` | **nome herdado do reCAPTCHA, mas o valor é o token do Turnstile** — não confundir com o `cf-turnstile-response` de outros tribunais |
| `imgSubmeter=Buscar` | nome do botão de submit, precisa ir no corpo |

## Captcha — Cloudflare Turnstile

Sitekey lido do HTML (`sitekey: "0x4AAAAAABeYdOewv6AT0dzB"`, campo JS, não `data-sitekey` de atributo)
— **ler da página em runtime**, nunca hardcode-first (a origem pode trocar sem aviso, mesma lição do
TJSP). Resolvido com `CapSolver::resolverTurnstile()` **pela saída residencial** — padrão seguro por
default (é o que o TJSP exige; o TJGO não foi medido sem proxy, e gastar um token só para descobrir
não compensa o R$ 0,03). Token vai no campo `g-recaptcha-response` do POST, não em cabeçalho.

## Resposta — relação (sucesso)

`<table id="Tabela" class="Tabela"><thead>Número|Partes|Distribuição|Selecionar</thead>
<tbody id="tabListaProcesso">`, uma `<tr class="TabelaLinha{1,2}">` por processo:

- **Número**: CNJ puro em `<td>`.
- **Partes**: `<div class='coluna15'><b>RÓTULO</b></div><div class='coluna80'>NOME</div>` repetido
  por polo. Rótulo lido da origem (`Polo Ativo`/`Polo Passivo` medidos) — o parser é agnóstico,
  mesma garantia do TJPR: nunca inventa polo.
- **Distribuição**: `d/m/Y H:i:s` — formato brasileiro, **não ISO** (diferente do TJPR). Convertido
  por regex própria, nunca `Carbon::parse` solto.
- **Selecionar**: botão com `onclick="AlterarValue('Id_Processo','<id>')"` — abre a FICHA por POST,
  não GET simples. Ficha **não implementada** (ver Gaps).

Sem coluna de classe/assunto na relação — moram na ficha.

## Paginação

`<div id="Paginacao">` com links `onclick="buscaPublica(N)"` por página (15 processos/página) e um
campo "Ir para página". `buscaPublica()` faz um novo **GET** reaproveitando
`$("#g-recaptcha-response").val()` do DOM. **Não medido** se esse valor sobrevive a um segundo uso
(token de captcha costuma ser single-use) — buscar página 2+ é gap aberto, não implementado.
`tem_mais_paginas` é honesto (conta os links `buscaPublica(N)`), mas o provider só busca a página 1.

## Resposta — nada consta

`var mensagemErro = 'Nenhum Processo foi localizado.';` — string JS exata, é o único marcador
confiável (a página não muda de título nem de shape de outro jeito visível).

## Gaps (2026-09-22)

1. **Busca por número (`ProcessoNumero`) não confirmada.** Testada com dígitos puros
   (`preg_replace('/\D/', '', ...)`, mesmo padrão do CPF/CNPJ) e devolveu nem relação nem "nada
   consta" — resposta que o provider trata como `retry`, sem cobrar de novo. Pode precisar do
   número COM máscara (o campo tem `DigitarNumeroProcesso.js`, sugerindo auto-formatação). Não
   remedido: gastar mais um Turnstile só para adivinhar formato não valia o custo nesta rodada.
2. **Ficha não implementada.** `foro`, `vara`, `juiz`, `classe`, `assunto` e a trilha de
   movimentações moram atrás de `Id_Processo` (POST, não GET com `href`) — como no TJPR e no
   eproc, completar é passo à parte.
3. **Página 2+ não implementada** — ver §Paginação.
4. **Sem canário/breaker.** O TJPR tem `consulta:canario-projudi` (hourly) religando/desligando a
   fonte pela saúde do pool residencial. O TJGO não tem — `pronta()` cai only quando a residencial
   inteira está desligada, sem sensor de taxa de recusa do PRÓPRIO Turnstile do TJGO.

## Como consumir

`ProjudiTjgoProvider` (`app/Services/Consultas/Providers/ProjudiTjgoProvider.php`) +
`ProjudiTjgoResultadoParser` (`app/Services/Consultas/Projudi/`) + fonte única
`TjgoProjudiProcessosFonte` (`tjgo_projudi_processos`, CNJ `8.09`). Smoke:
`php artisan projudi:smoke-tjgo <documento|--processo=|--nome=>` — não cobra, não persiste, gasta
um Turnstile real.

Config: `consultas.providers.projudi_tjgo` (`PROJUDI_TJGO_HABILITADO=true` desde 2026-09-22).
Preço: `advocacia.precos_por_plano.tjgo_projudi_processos`, mesma escada da família Projudi/eproc.
Pendência: canário próprio (gap 4) — hoje a fonte só sai do ar se a residencial inteira cair, sem
sensor de taxa de recusa do Turnstile do TJGO especificamente.
