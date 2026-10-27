---
status: concluido
atualizado: 2026-10-27
owner: Felipe
tags: [produtos, monitoramento-processos, cnj, lote, pasta, rede-oficial, progresso]
---

## Componente compartilhado — 25/10/2026

- [x] A casca e o mapa agora vêm de `<x-processos.acompanhamento>` e `ProcessosAcompanhamento`, também usados por documento/parte, CNJ, OAB e vigilância. `processos-colagem.js` conserva o polling, textos, filtros, botão da pasta com ondas, devoluções, itens que não entraram e eventos persistidos; não mantém outro renderer de tribunais. [Contrato](../../plataforma/design-system/progresso-card.md#processos--rede-oficial-canônica-25102026).

Log 25/10/2026 — Colagem migrada para a casca canônica; UI dos dois temas e quatro larguras revisada, sem consultas reais.


# Colar vários números CNJ — tela própria de acompanhamento (estilo Rede Oficial)

> Pedido do Felipe em 2026-10-24: "como podemos melhorar a tela de processamento de Colar vários
> processos". Três caminhos desenhados em mockup (drawer com cartão de espera, tela própria estilo
> Rede Oficial, quadro por etapa); escolhido o **estilo Rede Oficial em tela própria**.
> Mockups (canvas privado do Felipe): https://claude.ai/artifact/9eZaUXSJKSnSV4JT9YaQVb —
> telas "Opção B · tela própria", "Opção B · concluído" e "Botão da pasta — padrão × contínuo".
> Spec-mãe (contrato, dinheiro, pasta): [colar-varios-cnj.md](colar-varios-cnj.md).

## Por quê

Depois de "Buscar e monitorar", o drawer mostra o andamento como uma lista corrida
`número — estado`, embaixo do formulário travado e dos quatro blocos do resumo
(`public/js/processos-lote-cnj.js`, `desenharProgresso`). Com 30–100 números:

- não há total nem ritmo: nada diz "12 de 34" nem quanto falta;
- as linhas vêm na ordem da colagem, então o que precisa de atenção fica misturado no meio;
- o tribunal de cada número, que a conferência já sabe, some depois de confirmar;
- navegar para outra tela encerra o acompanhamento (`spa:navegou` para o poll), e o poll desiste
  calado aos 40 minutos;
- **nada sobrevive**: voltar no dia seguinte não mostra o que aconteceu com aquela lista — quais
  entraram, quais ficaram de fora e por quê, quanto foi devolvido.

As Consultas já têm um acompanhamento à altura da espera (Rede Oficial, `/app/consulta/lote/{id}`).
O lote colado é a operação mais longa de Processos (10–30 min) e tem a pior espera.

## Decisões do Felipe (2026-10-24)

| Decisão | Detalhe |
|---|---|
| **Tela própria, estilo Rede Oficial** | Pasta no centro, um cartão por tribunal ao redor, conexões; lista de processos e linha do tempo abaixo. Rejeitados: o mesmo conteúdo dentro do drawer (opção A) e o quadro por etapa (opção C). |
| **Ao voltar depois: o mapa como terminou + um botão bem grande para a pasta** | A tela concluída não recolhe o mapa (diferente da Rede Oficial das Consultas): mostra o desfecho de cada tribunal e, no topo, "Abrir a pasta no acervo" em destaque. |
| **Botão com destaque contínuo** | Halo fixo + ondas saindo do botão **sem parar** enquanto a tela concluída estiver aberta. É **exceção registrada** à regra "laço que pede atenção" de [`movimento.md`](../../plataforma/design-system/movimento.md): vale só para este botão, nesta tela. |

## A tela

### Entrada e saída

1. O drawer continua sendo onde se cola, confere e confirma. Conferir e confirmar não mudam de
   contrato, exceto que a resposta do confirmar passa a trazer a URL desta tela.
2. Confirmar com sucesso fecha o drawer e navega (SPA) para a tela da colagem.
3. Sair da tela não interrompe nada: a busca roda nos jobs de sempre.
4. Voltar: a faixa de pastas do acervo (`acervo.blade.php`, `data-faixa-pastas`) ganha, na pasta
   que veio de uma colagem, um link para o acompanhamento da colagem mais recente dela. O drawer
   deixa de desenhar progresso e sempre abre vazio; a tela concluída também o abre ("Colar outra
   lista").

### Em andamento

- **Cabeçalho:** estado ("Consultando tribunais"), título no tom da Rede Oficial ("Tribunais
  conectados. Sua pasta toma forma."), frase dizendo que pode sair da tela, **tempo decorrido**
  desde a confirmação e, quando houver ritmo medido, "restam ~X min".
- **Mapa:** centro = a pasta, com o anel de borda proporcional a *concluídos ÷ total ativado*.
  Um cartão por tribunal da lista, com sigla, nome, "N de M" e estado (consultando / registrando /
  aguardando a vez / com atenção / pronto). Borda e conexão por estado: azul enquanto consulta,
  verde quando todos daquele tribunal terminaram, âmbar quando algum precisa de atenção, cinza na
  fila. Conexões de tribunal em consulta usam o tracejado contínuo que a Rede Oficial já tem
  aprovado.
- **Rodapé do mapa:** "12 de 34 processos concluídos · N movimentações registradas".
- **Processos da lista:** filtro Todos / Em busca / Prontos / Atenção / Na fila, com contagem.
  Ordem: em busca, atenção, prontos, fila; dentro do grupo, do último andamento mais recente para o
  mais antigo (sem andamento por último, empate na ordem colada). Cada linha: número, tribunal,
  estado ou etapa (Assinatura confirmada → Consultando o tribunal → Registrando movimentações), e
  nos prontos classe, partes (polos), quantidade de movimentações, "último andamento há X" e "Abrir".
- **O que já aconteceu:** linha do tempo com horário, só de fatos registrados (confirmação,
  desfecho de cada processo, devolução de valor, conclusão). Não inventar eventos que o sistema não
  grava.

### Concluída (inclusive ao voltar dias depois)

- Cabeçalho: "Busca concluída em <data> às <hora>", "N processos prontos na pasta", frase sobre os
  que não entraram, e a **duração** da busca no lugar do cronômetro.
- **Botão grande** "Abrir a pasta no acervo · N processos monitorados" (vai para
  `app.processos.acervo?pasta={id}&modo=pastas`, a mesma URL que o confirmar já devolve), ao lado
  de um botão menor "Colar outra lista".
- Mapa parado, com o desfecho de cada tribunal (verde = todos prontos; âmbar = algum ficou de fora,
  com o motivo resumido: "1 não localizado", "1 fora do ar").
- **Não entraram · N**, em destaque âmbar: número, tribunal, motivo e valor devolvido quando houve;
  botão "Copiar os números". Inclui os que falharam ao ativar, não localizados, tribunal fora do ar,
  pausados por saldo **e** os que ficaram fora da busca na conferência (erro de digitação, tribunal
  não atendido) — estes marcados "nada cobrado". Os que já estavam no acervo aparecem como
  informação, não como problema.
- **Prontos · N** (amostra + "Ver todos na pasta") e **O que aconteceu**.

### O botão (efeito)

| Momento | Efeito |
|---|---|
| Sempre, parado | Degradê azul, halo fixo de 4 px e sombra |
| Chegada (a busca termina com a tela aberta, ou a tela abre já concluída) | Surge subindo 6 px com escala de 0,98, depois um brilho passa uma vez |
| Contínuo | Ondas azuis saem do botão a cada ~2,4 s, sem parar |
| Mouse/foco | Azul clareia, sobe 2 px, sombra e halo crescem, seta anda 6 px, brilho passa |
| Clique | Afunda (escala 0,98) |
| Movimento reduzido | Nada se move: sobra só a troca de cor e o halo fixo |

Referência exata de CSS: artboard "Botão da pasta — padrão × contínuo" do canvas.

### Celular e tema

Seguir o padrão celular da Rede Oficial (dossiê/pasta primeiro, tribunais em uma coluna, conexões
pela esquerda, eventos na vertical, sem rolagem horizontal). Mais de 6 tribunais: a mesma
navegação "anteriores/próximos" do mapa da Rede Oficial. Claro e escuro com tokens `--ui-*`.

## Dados

- **Registro da colagem (novo):** nada hoje guarda a lista colada depois da resposta do confirmar —
  os itens fora da busca e as `falhas` só existem na memória do navegador, e uma pasta pode
  receber várias colagens (mesmo nome = mesma pasta, `ProcessoPasta::paraNome`). A tela é da
  **colagem**, não da pasta. Uma tabela nova, criada dentro de
  `database/migrations/2026_07_31_000003_create_processos_tables.php` (regra: nenhuma migration
  nova), com `CREATE` manual em prod e linha em `docs/plataforma/schema.md` no mesmo commit.
  Guarda, por confirmação bem-sucedida: conta dona, ator, pasta, momento da confirmação, o retrato
  dos itens da conferência (número, grupo, tribunal, motivo, preço), os processos ativados, as
  falhas, o valor cobrado e os pausados por saldo.
- **Andamento ao vivo:** o mesmo cache `ProgressoVarredura` (30 min) que o drawer lia, mas por um
  status próprio da tela (`/app/processos/listas/{id}/status`), que devolve o retrato inteiro já
  classificado — como o `/status` da Rede Oficial das Consultas. O `/app/processos/status` genérico
  não muda.
- **Desfecho que sobrevive:** `monitoramento_execucoes` (`tipo=processo`, `alvo_id`, `desfecho`,
  `valor_estornado`, `created_at`) — a primeira execução de cada processo depois da confirmação.
  Movimentações contadas em `processos`.
- **Religados sem leitura nova:** processo que já tinha linha de base (`semHistorico()` falso) não
  é consultado na confirmação — só ganha a próxima varredura agendada. Conta como **pronto na hora**,
  com a etiqueta "já tinha histórico · monitoramento religado"; esperar a execução dele deixaria a
  tela "em andamento" por dias. *(Decisão de quem desenhou.)*
- **Desfecho → grupo da tela** *(decisão de quem desenhou)*: `novidade` e `sem_novidade` = pronto;
  `nao_localizado` = atenção ("Não localizado", com o valor devolvido); `sem_resposta` = atenção
  ("Tribunal sem resposta · tentamos de novo na próxima verificação", ou, com
  `detalhes.tribunal_respondeu`, "Tribunal não abriu o processo · pode estar em outro sistema do
  tribunal"); `indisponivel` = atenção ("Tribunal fora do ar · tentamos de novo na próxima verificação");
  `nao_executada` = atenção ("Não verificado"). Antes de confiar nisso, conferir que a primeira
  leitura do lote colado (`VarrerLoteMonitoradoJob`) grava sua linha em `monitoramento_execucoes`.
- **Concluída** = todo processo ativado tem desfecho registrado, ou é religado sem leitura nova, ou
  ficou pausado por saldo, ou falhou ao ativar. **Duração** = última execução − confirmação.
- **Ritmo ("restam ~X")** só a partir de desfechos já medidos nesta colagem; sem medida, não
  aparece.

## Restrições

- Cobrança, estorno, jobs, conferir e confirmar **não mudam**. A tela só lê.
- Progresso honesto ([`progresso-card.md`](../../plataforma/design-system/progresso-card.md)):
  anel, barra e "N de M" só com fração real; nada avança sozinho.
- Nenhum outro laço pedindo atenção: sem bolinha pulsando (os mockups têm, e não valem). Exceções:
  o tracejado das conexões (aprovado na Rede Oficial) e as ondas do botão (decisão acima).
- A colagem pertence à conta, como a pasta: visível aos membros com acesso a Processos.
  Id de outra conta responde 404.
- SPA: rota em `/app/*`, timers e listeners em `window._cleanupFunctions`; rota nova exige
  `route:cache`. Design DANFE: cor por token inline, Inter, piso de 14 px.
- Validar no navegador claro e escuro, desktop e celular, antes de concluir.

## Fora do escopo

- Avisar quando a busca termina e a pessoa está em outra tela (sino, WhatsApp, e-mail) — não
  decidido; entra no backlog.
- Nova tentativa dos não localizados ou dos que ficaram fora do ar.
- Exportar o resultado (CSV).
- Planilha (fase 2 da spec-mãe).
- Levar lotes colados antigos (anteriores a esta entrega) para a tela: sem registro, não há o que
  mostrar.

## Seria fracasso mesmo funcionando

- Dizer "concluída" com processo ainda sem leitura, ou "pronto" sem movimentação registrada.
- Anel, barra ou "restam" andando sem dado real.
- Voltar no dia seguinte e não ver os números que ficaram de fora nem o motivo.
- Perder o acompanhamento ao navegar, como hoje.
- Ondas do botão ignorando o movimento reduzido.

## Deixado para quem constrói

Nome da tabela e colunas, rota (sugestão: `/app/processos/listas/{id}`), controller e presenter,
intervalo do poll, reaproveitar `public/css/rede-oficial.css` ou CSS próprio (o JS é próprio: a
Rede Oficial desenha fontes de um alvo; aqui são tribunais de uma lista), e como estimar o ritmo.

## Como ficou (24/10/2026)

- **Registro:** tabela `processo_colagens` + `App\Models\ProcessoColagem` (situações `buscando`,
  `religado`, `ja_monitorado`, `fora`, `falha`, `pausado_saldo`), gravada no fim de
  `LoteColadoCnj::confirmar()` por `registrarColagem()`; falha vira `processos.colagem.nao_registrada`
  no log e `colagem_id` nulo. Delta aplicado em prod em 24/10/2026.
- **Retrato:** `App\Services\Monitoramento\AcompanhamentoColagem::snapshot()` — também devolve o
  nome de cada tribunal (`TribunalCnj::descricao`) para o cartão do mapa.
- **Rotas:** `GET /app/processos/listas/{id}` (`app.processos.colagens.show`) e `/status`
  (`app.processos.colagens.status`), em `ProcessoColagensController`; view
  `autenticado/processos/colagem.blade.php`.
- **Front:** `public/js/processos-colagem.js` + `public/css/processos-colagem.css` sobre
  `rede-oficial.css`. No celular os cartões empilham e o traço some; marcadores da lista estáticos;
  nome do tribunal em até duas linhas no cartão.
- **Drawer:** confirmar navega para `acompanhamento_url` (sem ela, `pasta_url`); o código de
  progresso do drawer saiu. Volta pela pasta: "Ver a busca desta lista" no cabeçalho da pasta.
- **Testes:** `LoteColadoCnjTest` (+7, inclui confirmar → retrato → conclusão), `LoteColadoCnjHttpTest` (+1),
  `AcompanhamentoColagemTest` (19), `ColagemAcompanhamentoHttpTest` (12, inclui membro abrindo a página),
  `PastaAcervoTest` (+3), `tests/Frontend/processos-colagem.test.mjs` (15), `processos-lote-cnj.test.mjs`
  (progresso → navegação). Visual no Chromium:
  `colagem-acompanhamento-visual.test.mjs` (3 estados × 1440/390 × claro/escuro, contraste do botão,
  movimento reduzido) e `colar-varios-cnj-visual.test.mjs` (drawer navegando, link da pasta).
- **Decisões na entrega (revisão final):**
  - "Prontos · N (amostra + Ver todos na pasta)" virou o filtro **Prontos** da lista e o botão grande
    da pasta: um painel a mais repetiria a mesma linha.
  - A borda animada do cartão em consulta (`rede-card-flow`) é a mesma da Rede Oficial, já aprovada;
    não é laço novo.
  - "Não entraram" é um conjunto só (atenção + fora da busca) no cabeçalho, no painel e na conclusão.
  - O cartão do tribunal mantém "N de M" na fila e diz o motivo da atenção ("2 não localizados, 1
    fora do ar"). Lista só de já monitorados: título próprio, sem mapa.
  - `confirmada_em` é tirado no início do `confirmar()`; a linha do tempo corta o meio e guarda a
    confirmação (com o valor cobrado) e a conclusão; status com erro tenta de novo, 404 para.
- **Pendências pequenas — resolvidas em 24/10/2026:**
  - o status lê o andamento ao vivo numa leitura só do cache (`ProgressoVarredura::lerVarios`, via
    `Cache::many`; o cache de produção é `database`, eram N consultas por poll);
  - a nota do rodapé só promete "a busca continua" enquanto anda e só cita a pasta que ainda existe
    (gêmea Blade/JS, `data-colagem-nota`);
  - a linha do tempo mostra o dia ("22/10 14:32") quando o evento não é de hoje no fuso de São Paulo;
  - o `down()` da migration derruba `processo_colagens` antes de `processo_pastas` — antes ele
    QUEBRAVA na chave estrangeira; provado em banco descartável, nunca no de teste nem no de prod.
- **Não provado:** a ponta a ponta com uma lista real (confirmar cobra); a primeira colagem de um
  usuário é a prova. A suíte `tests/Feature/Monitoramento` tem 56 falhas que já existiam no commit
  anterior a esta entrega (mesmo conjunto, conferido em container isolado) — preço/franquia,
  renovação e textos de painel; nenhuma desta tela.

Log 24/10/2026 — Desenho aprovado (opção B, botão com ondas contínuas) e entregue em 6 tarefas; sem chamada paga.
Log 24/10/2026 — Logo do tribunal nos cartões do mapa e nas linhas da lista: o retrato traz `logos` (sigla → arquivo local, `App\Support\LogoTribunal`). Ver [colar-varios-cnj-conferencia.md](colar-varios-cnj-conferencia.md).
Log 26/10/2026 — Processos da lista do último andamento mais recente para o mais antigo, com "último andamento há X" na linha (mesma data da linha do acervo, `RecenciaMovimentacao`); a linha do tempo já era do mais novo para o mais antigo.
Log 27/10/2026 — "Fora do ar" ficou só para a fonte desligada: sem resposta diz "Tribunal sem resposta", e o tribunal que respondeu sem abrir o número diz "Tribunal não abriu o processo" (resumo do cartão: "N não aberto", "N sem resposta").
