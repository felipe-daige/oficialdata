---
status: concluido
atualizado: 2026-10-18
owner: OficialData
tags: [produtos, cadastros, perfil-cliente-participante, hierarquia]
---

# Perfil: a resposta antes da prova (manchete + gavetas)

> **18/10/2026:** as medições abaixo registram a entrega de setembro. Cliente e participante agora usam o [perfil executivo aprovado](README.md#perfil-executivo-e-todas-as-consultas--18102026), com visão geral e consultas em telas próprias; apenas Minha empresa conserva `_fluxo-cnpj` como composição da ficha. A regra de distinguir nunca consultado de ausência de pendência continua valendo.

Vale para as TRÊS telas que compartilham `resources/views/autenticado/perfis/_fluxo-cnpj.blade.php`:
`/app/cliente/{id}`, `/app/participante/{id}` e `/app/minha-empresa`.

## O que estava errado, medido

Perfil do cliente HIDRATOP (241 participantes), dado de produção:

| | antes | depois |
|---|---|---|
| desktop 1440 | **9.698px** | **2.131px** |
| celular 390 | **13.546px** | **3.293px** |
| palavras | 1.866 | 309 |
| altura média do bloco | 578px | 128px |

Participante (MERCADOLIBRE): 3.420px → 1.550px no desktop, 2.660px no celular.

Sete cartões brancos com o mesmo cabeçalho cinza e o mesmo peso visual. A frase que o leitor
foi buscar — "esta empresa tem 3 pendências" — não existia em lugar nenhum: ele a montava
rolando 9.700px e comparando blocos quase iguais.

## As três mudanças

1. **Manchete** (`perfis/_manchete.blade.php`) — número grande no topo: pendências, score,
   idade da consulta, e até três pendências nomeadas (o resto vira `+N`).
2. **Gavetas** — cada bloco abre sob demanda. Certidões e alertas nascem abertos (são a prova
   do número da manchete); os outros, fechados. Nada foi removido: fechado é diferente de
   ausente, e o conteúdo continua inteiro no HTML.
3. **Ações descem** — `x-proximos-passos` (Editar, Exportar, Excluir) foi para o rodapé. Quem
   abre o perfil para saber de pendência via primeiro uma fileira de botões de cadastro.

Nenhum controller mudou: a manchete lê só chaves que `$perfilCnpj` já trazia nas três telas
(`alertas`, `score_total`, `score_classificacao`, `ultima_consulta`, `fontes_consulta`).
Nenhuma consulta a mais ao banco.

## 🔴 O que a manchete NÃO pode dizer

Guardado por `tests/Feature/Perfis/PerfilMancheteTest.php`:

- **Nunca consultado ≠ 0 pendências.** Sem consulta não há pendência conhecida *nem* ausência
  dela. Escrever "0 pendências" transforma ausência de consulta em atestado de regularidade, e
  o cliente deixa de comprar a consulta porque a tela já respondeu — errado. Nesse estado a
  única ação oferecida é Consultar.
- **Nunca "empresa regular".** Sem pendência, a frase nomeia o ALCANCE: "nas fontes
  consultadas". O que não foi consultado não é resposta.
- **A idade da consulta é manchete, não rodapé.** Uma CND de 47 dias atrás não vale como prova
  hoje. `consultado hoje` / `ontem` / `há N dias` — nunca "há 0 dias".

## O mecanismo do colapso

`x-cockpit.secao` ganhou as props `retratil` e `aberto`. Sem `retratil` ele renderiza como
sempre — são dezenas de consumidores fora do perfil.

🔴 O toggle é o **mesmo contrato** do `x-card-retratil`, não um segundo vocabulário: rótulo com
verbo explícito (`Ver detalhes` / `Ocultar detalhes`), rótulo **sempre visível** (nunca
`hidden sm:inline` — ação importante só no ícone é proibida pelo DS), e a seta
`.detalhe-chevron` girando 90° para dizer o estado. `risk-score.js` e o detalhe do lote
procuram essa classe. `tests/Feature/DesignSystem/CockpitSecaoRetratilTest.php` guarda o
contrato dos dois lados; `CardRetratilTest` continua verde.

## A armadilha: bloco que não usava o wrapper

Quatro blocos do perfil **não** eram `x-cockpit.secao` — eram `<div>` com cabeçalho próprio:
notas fiscais, histórico de consultas e o consolidado fiscal. Colapsar só os que usavam o
wrapper deixava a tela metade fechada e metade aberta, que é pior que não mexer.

O pior deles: **Consolidado Fiscal, 3.242px dos 5.309px** que a tela ainda media depois da
primeira rodada — sozinho, 61% do que sobrava. Só apareceu porque a medição foi refeita e
perguntou *qual bloco continua alto*, em vez de aceitar "melhorou".

Os três foram ENVOLVIDOS, nunca reescritos: `id="notas-fiscais-card"`,
`id="historico-consultas-perfil"` e `id="consolidado-fiscal-section"` continuam por dentro,
porque a paginação por AJAX e as âncoras de link procuram esses ids.

## Como medir de novo

Renderizar pelo kernel HTTP (`Request::create` + `Kernel::handle`, autenticado por
`Auth::login`) e medir com `tools/cdp.js` — 390px real só sai por
`Emulation.setDeviceMetricsOverride`; o headless com `--window-size` clampa em 500px.

🔴 Rodar o artisan com `-u www-data`. Renderizar Blade como root planta `.php` de root no
volume compartilhado, e a próxima edição do `.blade` derruba a tela em produção.

Teste verde não prova que a gaveta abre: o toggle é `onclick` inline e só o navegador executa.
Conferido clicando de verdade — corpo 0px → 579px, `aria-expanded` false → true, rótulo e seta
acompanhando, e voltando ao fechar.
