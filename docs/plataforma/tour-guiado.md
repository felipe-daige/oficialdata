---
status: em-andamento
atualizado: 2026-11-26
owner: OficialData
tags: [plataforma, ux, onboarding, topbar]
---

# Tour guiado

Holofote sobre a tela real, com passos de **ler** e passos de **fazer**. Primeiro tour: a consulta
pelo alvo (`/consultas` → `/app/consultas?fluxo=alvos`), feito para a virada do fluxo
antigo para o novo ([fluxo por alvo](../produtos/consulta-cnpj/fluxo-por-alvo.md)).

## Regras

- **Abre sozinho na 1ª visita de CADA TELA do tour** e fica disponível sempre pelo `?` da topbar.
  Conta como visto ao ABRIR a parte daquela tela. "Visto" é por tela (`consulta-alvos`,
  `consulta-alvos:fontes`): quem fechou na etapa 1, ou saiu para outra tela no meio (o tour
  encerra), ainda recebe a parte da etapa 2 ao chegar nela pela 1ª vez. Registro em
  `users.dashboard_prefs['tours'][<chave>]` — jsonb já existente, sem migration. É do ator, nunca
  do dono: colaborador novo vê o tour mesmo que o dono já tenha visto.
- **Passo `fazer` só em ação segura:** nada que crie cadastro ou cobre. O tour nunca clica em
  "Consultar agora"; o passo "Adicionar CNPJ novo → Como guardar" é só texto. Todo `fazer` tem
  "Próximo passo" (segue sem fazer), exceto o que É a navegação para a outra tela (`semPular`).
- **Avanço do `fazer` por ESTADO, não por evento:** `feito()` é checado a cada 300 ms (sugestão
  visível, item novo na relação, fonte marcada). Não depende dos eventos internos da tela.
- **Atravessa telas:** o passo atual fica em `sessionStorage` (`tour-guiado:ativo`) e é retomado no
  `spa:navegou`. Chegou numa tela do tour fora da ordem → segue do primeiro passo daquela tela;
  saiu para tela fora do tour → encerra.
- O tour apresenta Colar lista e as outras formas de consultar, mas pratica somente o caminho
  principal de pessoa/empresa pela carteira existente; não abre os modais nem cria cadastros.

## Roteiro atualizado — 18/10/2026

- [x] 12 passos: 7 em Alvos e 5 em Fontes. Abas de entrada, busca, sugestão, barra de
  selecionados, carteira em cartões, identidade recolhível, categorias/abas do catálogo,
  seleção de fonte, total e confirmação. Os destaques usam controles visíveis, incluindo a
  barra flutuante de desktop e celular; a lista de fontes recolhida não é mais a âncora do preço.
- [x] Texto diferencia seleção, cadastro e execução; o tutorial termina sem clicar em Consultar
  agora. Letras de pelo menos 14 px e controles de fechar/avançar com área mínima de 44 px.
- [x] Chegada pendente do SPA revalida a rota antes de abrir o tour para evitar balão de uma tela
  abandonada. Chaves de visto preservadas; reabertura pelo `?` continua disponível.

Validação: `tests/Frontend/tour-consultas.test.mjs`, HTML Blade e scripts reais, conta sintética,
banco isolado e transporte interceptado. Fluxo completo, navegação SPA, reabertura e Esc em
1440/390/320 px, claro/escuro; balões dentro da tela, sem overflow horizontal, erros JS ou
execução de consulta. Capturas em `/tmp/tutorial-consultas-validacao/`. Navegador headless;
sem aparelho físico ou chamada paga.

## O botão `?`

Continua no mesmo lugar da topbar. Em tela **com** tour, `tour-guiado.js` tira o selo "breve" e
responde ao clique (listener em fase de CAPTURA, que para a propagação); em tela **sem** tour nada
muda e o `topbar.js` segue abrindo `#modal-tour-breve`. Por isso o `topbar.js` não sabe do tour.

## Onde está no código

- `public/js/tour-guiado.js` — motor + roteiro do tour `consulta-alvos` (no layout, não na view:
  script de view morre na troca de tela do SPA).
- `public/css/tour-guiado.css` — holofote/balão; `z-index` 80; celular = balão de largura cheia no pé ou no alto, do lado oposto ao alvo; o alto fica logo abaixo da faixa do topo, MEDIDA a cada tique (`--tg-topo`).
- `app/Support/ToursGuiados.php` — chaves aceitas (`CHAVES`) e "já viu". Tour novo = chave aqui
  **e** `TourGuiado.registrar()` no JS.
- `POST /app/tour/{chave}/visto` → `TourGuiadoController` (404 para chave desconhecida).
- `resources/views/autenticado/layouts/app.blade.php` — `window.toursVistos` + includes.
- Testes: `tests/Feature/Consulta/ConsultaAlvosTourEChipsTest.php` (banco próprio:
  `-c tests/phpunit-tour.xml` → `oficialdata_test_tour`).

## Log

- 2026-11-26: `consulta-alvos` reconhece a etapa de alvos em `/app/consultas` sem `fluxo=alvos` (pela presença de `#consulta-alvos`), além do `/consultas` antigo.
- 2026-10-18 — Roteiro e âncoras adaptados ao catálogo por categorias, carteira em cartões e barras de seleção; 12 passos conferidos em seis combinações de largura/tema com Blade real e rede interceptada.
- 2026-09-30 — Motor e tour da consulta pelo alvo (10 passos: 6 em Alvos, 4 em Fontes). Smoke em
  Chromium com harness sintético (1440 e 390 px): fluxo completo com navegação SPA, reabertura pelo
  `?` na etapa de fontes, Esc, sem erro de JS. Falta conferência na tela real logada.
- 2026-09-30 — "Visto" por tela: a etapa 2 abre sozinha na 1ª chegada mesmo com o tour da etapa 1 fechado (no teste do Felipe ela só apareceu pelo `?`). Contador por tela ("Fontes · passo 1 de 4"); "Pular este passo" virou "Próximo passo". Conferido com o HTML REAL das duas telas no Chromium (banco de teste).
- 2026-09-30 — Celular: balão fixo no pé cobria a lista de sugestões, a carteira e a barra "Escolher fontes". Agora o alvo rola para logo abaixo da topbar e o balão vai para o lado OPOSTO ao alvo (pé ou alto, reavaliado a cada tique); balão compacto abaixo de 640 px. Conferido a 390×844 com o HTML real das duas telas: 10 passos, nenhum balão sobre o alvo, sem rolagem horizontal.
- 2026-10-15 — Busca virou destaque no topo (título, abas Buscar/Colar acima do campo, contador "N de 50 selecionados" sob ele). A faixa do topo do celular passou de 68 para ~121 px (duas linhas), e o tour usava 68 fixo: o campo rolava para baixo dela e o balão do alto a cobria. Altura agora medida (`topoCelular()`). Passo da relação virou "Seus selecionados" e, no celular sem ninguém escolhido, aponta o contador sob o campo (antes ficava sem alvo). Conferido no HTML real em headless: 1440, 1024, 390 e 360 px, claro e escuro, sem rolagem horizontal.
