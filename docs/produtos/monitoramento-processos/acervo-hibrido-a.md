---
status: concluido
atualizado: 2026-10-27
owner: OficialData
tags: [produtos, monitoramento-processos, acervo, redesign]
---

# Acervo híbrido A — especificação para implementação

## Decisão aprovada e objetivo

O usuário aprovou o **Híbrido A — Carteira lateral + etapas na página** após comparar
cinco propostas e três híbridos. Pediu esta spec para outro agente executar.
Implementação realizada em 15–16/10/2026. Resultados e limites da validação estão na seção
de entrega abaixo; as instruções seguintes preservam o contrato aprovado.

Repaginar `/app/processos/acervo`: navegar pelas partes na coluna esquerda, ler os
processos na área principal e iniciar a vigilância de uma parte em três etapas nessa
mesma área. O cadastro principal não usa modal nem drawer.

Referência visual aprovada (arquivo original):
`/root/.codex/generated_images/01a141a6-4265-70b3-839e-84c9be1192a6/exec-ad6b9963-707a-4f6c-a39c-c4d41a0dac53.png`.
Copiar para `assets-privados/acervo-hibrido-a-20261015/referencia-aprovada.png` antes da
implementação para preservar a referência no workspace. Nunca colocar PNG em `docs/`.
A preparação encontrou `Permission denied`. Na implementação, a referência foi copiada com
permissão de execução para o caminho privado acima; original e cópia foram preservados.

O desenho orienta composição, hierarquia e fluxo. Seus nomes, contagens, datas,
tribunais, graus e frequências são ilustrativos, não contratos. Preservar sidebar,
topbar, logotipo e abas reais; não reproduzir duplicações do menu geradas na imagem.

## Leitura e verificação obrigatórias

Começar por `docs/README.md`, `AGENTS.md`, `CLAUDE.md` e o README desta feature.
Ler `acervo-por-cliente.md`, `docs/plataforma/design-system/README.md`,
`docs/plataforma/spa.md`, `docs/plataforma/identidade/README.md` e
`docs/verticais/advocacia/feats/vigilancia-da-parte.md`.
Para cobertura, partir de `docs/provedores/tribunais/estados.md` e das fichas
dos tribunais pertinentes. Não criar uma segunda lista de cobertura nesta spec.

Na preparação, o socket Docker recusou acesso. Na implementação, as rotas de processos e
vigilância foram revalidadas por `artisan route:list` com permissão de execução. O cache de
rotas foi recompilado para disponibilizar os endpoints da revisão. Testes usam banco isolado,
providers falsos/rede bloqueada; nenhuma chamada judicial paga foi realizada.

## Base existente e pontos de intervenção

| Artefato existente | Responsabilidade e orientação |
|---|---|
| `resources/views/autenticado/processos/acervo.blade.php` | Entrada, filtros globais, modos agrupado/lista e barra de seleção; reorganizar composição |
| `resources/views/autenticado/processos/_grupos-clientes.blade.php` | Navegação por grupos; reaproveitar identidade e carregamento |
| `resources/views/autenticado/processos/_grupo-resultados.blade.php` | Conteúdo da parte e paginação |
| `resources/views/autenticado/processos/_grupo-paginacao.blade.php` | Navegação entre páginas da parte |
| `resources/views/autenticado/processos/_linha-processo.blade.php` | Apresentação de processo; verificar consumidores antes de alterar |
| `resources/views/autenticado/processos/vigilancia.blade.php` | Contratação atual em modal, seleção, preços, lote, progresso e gestão |
| `public/js/processos.js` | Interações compartilhadas; isolar inicialização e teardown do novo acervo |
| `app/Http/Controllers/Dashboard/ProcessosController.php` | `acervo`, `grupo`, filtros, recortes e ações existentes |
| `app/Services/Monitoramento/AcervoAgrupado.php` | Agrupamento e totais; preservar otimizações recentes |
| `app/Http/Controllers/Dashboard/VigilanciaController.php` | Contratação, status, cadência e cancelamento |
| `app/Services/Monitoramento/VigilanciaPartes.php` | Autoridade de contratação/cobertura/preços por destino |
| `app/Services/Monitoramento/FranquiaPartes.php` | Inclusão semanal e disponibilidade da conta |

O acervo já tem apresentação por cliente, painel carregado sob demanda e filtros
locais lembrados. Isto é refatoração dessa base, não criação de outro acervo.
O README registra otimizações de consultas em 15/10; não reintroduzir N+1 de
plano, acordo, cota ou contagem ao renderizar cada cliente/processo.

## Contratos que devem continuar válidos

- Acervo inclui processos monitorados e não monitorados. Estar no acervo não
  significa ter vigilância ativa nem acompanhamento de movimentações.
- **Monitorar parte** significa procurar novos processos nos destinos contratados.
  **Monitorar processo** acompanha movimentações de um CNJ conhecido. A ativação
  de vigilância não deve contratar automaticamente movimentos dos encontrados.
- Mostrar perto da revisão: “Acompanhar movimentações é uma contratação separada.”
- Cliente e participante são identidades diferentes. Usar “Clientes e partes” na
  carteira; preservar a chave tipada, a pasta e o vínculo existente.
- Descoberta por CPF/CNPJ avulsa, OAB e cadastro por CNJ conservam seus caminhos.
  Não transformar busca avulsa em assinatura nem remover suas ações do acervo.
- Nenhuma mudança em preços, fontes, cobertura, gates, trial, acordos ou cota.
  A disponibilidade vem do domínio atual, nunca da imagem nem apenas de `pronta()`.
- Sem migrations novas, consultas pagas de teste, mudanças em provedores ou marcação
  automática de novidades como lidas ao selecionar uma parte.

## Layout do acervo

### Desktop

- Shell atual e aba Acervo ativa. Sem título nem subtítulo (27/10/2026). O topo é uma caixa
  única com um botão (“Adicionar processos”); “Monitorar parte” fica no grupo da carteira e na
  aba Vigilância. Evitar grandes cards de métricas.
- Coluna de carteira de aproximadamente 240–280 px, ajustada à largura útil:
  busca de clientes/partes, “Todas as partes”, nome completo, documento e contagens.
  Item selecionado com fundo e borda perceptíveis em ambos os temas.
- Área principal flexível: em “Todas as partes”, resumo agrupado paginado; ao
  selecionar uma parte, identidade, ações e lista paginada dos processos dela.
- Abrir sem seleção usa “Todas as partes”; link explícito com `alvo` abre a parte
  pedida. Não selecionar silenciosamente a primeira parte nem carregar todos os grupos.
- Manter alternativa “Por processo” com lista global. Busca global e busca na
  parte devem informar seu escopo. Preservar filtros de tribunal, grau, área,
  situação e ordenação quando aplicáveis, inclusive os menos frequentes em “Filtros”.
- Cartões destacam classe, CNJ copiável, partes e última movimentação/data.
  Pasta, foro/vara, distribuição e valor ficam em “Dados do acervo”. Preservar
  avisos de pausa, migração, lacuna, sigilo e movimentos travados.
- Manter abrir processo, relatório, seleção individual/em lote, vínculo de parte,
  prévia e confirmação do monitoramento, paginação e expansão paga quando disponíveis.
- Não criar painéis com altura fixa arbitrária. Se houver rolagem própria no desktop,
  o rodapé, foco e controles continuam alcançáveis; no celular usar fluxo da página.

### Celular e tablet

- Coluna de partes vira seletor/busca acessível acima do conteúdo, com opção
  “Todas as partes”; não comprimir duas colunas em 320/390 px.
- Cadastro ocupa a área principal inteira. Mostrar etapa atual e progresso compacto.
- Cartões em uma coluna, nomes com quebra, controles de toque >=44 px; CTAs e
  rodapé não cobrem campos, mensagens nem teclado. Nenhum scroll horizontal da página.
- Em tablet, recolher a carteira quando a largura restante prejudicar a leitura.

## Novo cadastro inline

Máquina de estados: `acervo → parte → cobertura → revisao → enviando → resultado`.
Erros de validação permanecem na etapa correspondente. Um único formulário de etapa
visível por vez; voltar preserva dados. Etapas concluídas podem ser reabertas.
O stepper não permite pular validações. A carteira permanece visível no desktop.

### 1. Parte

- Título “Quem você quer monitorar?”. Buscar por nome/CPF/CNPJ na base autorizada,
  com distinção cliente/participante, documento formatado e confirmação da identidade.
- CTA iniciado em parte selecionada chega preenchido, mas permite “Alterar”.
- Contratação atual recebe IDs cadastrados, não documento livre. Reutilizar os
  mecanismos de identificação/cadastro existentes; conferir nome, vínculo, finalidade
  de PF e demais exigências do fluxo atual antes de avançar. Não fabricar cadastro.
- Busca externa que gere custo só pode acontecer após orçamento e aceite próprios;
  digitar documento não contrata nem dispara consulta judicial.
- Nesta entrada, uma parte por cadastro; contratação em lote existente em Vigilância
  permanece disponível. “Escolher cobertura” avança com identidade válida.

### 2. Cobertura e frequência

- Título “Onde acompanhar esta parte?”. Identidade resumida e ação de alteração.
- Destinos vêm do domínio de vigilância, compatíveis com o documento e gates.
  Mostrar tribunal e grau explicitamente; a unidade é combinação parte × destino.
- Busca na lista de destinos, seleção e estado “já contratado”. Excluir duplicatas
  da nova contratação e do novo custo, sem cancelar assinaturas existentes.
- Frequências e padrão vêm do serviço, sem cravar opções ou preço da imagem.
- Exibir vagas semanais disponíveis/limite da conta e regra aplicável. Não prometer
  diária gratuita, cobertura nacional ou inclusão ilimitada.
- Avançar exige ao menos uma combinação nova válida. Se todas já estiverem ativas,
  mostrar isso e oferecer gestão das existentes. CTA “Revisar monitoramento”.

### 3. Revisão e ativação

- Identidade, destinos/graus, frequência, combinações novas/já ativas, unidades
  incluídas, valor recorrente, eventual débito inicial e saldo conforme serviço real.
- O preço deve ser efetivo, validado pelo servidor. Valores ausentes/indeterminados
  impedem ativação; nunca tratar erro de orçamento como custo zero.
- Se faltar endpoint de prévia, criar leitura sem efeitos colaterais reutilizando
  o domínio de preço/cota, sem reservar vaga, assinar ou chamar tribunal. Não reutilizar
  o orçamento de consulta avulsa como se fosse preço de vigilância.
- Mudança de parte, cobertura, frequência, cota ou preço invalida a revisão anterior.
  Revalidar no submit; mudança material exige nova revisão antes de cobrar.
- CTA “Ativar monitoramento”; aceite explícito inclusive quando incluído no plano.
  Aplicar política real de saldo insuficiente/pausa, sem inventar bloqueio ou gratuidade.

### Envio, resultado e retomada

Contrato existente em `POST /app/vigilancia/lote` (`app.vigilancia.assinar-lote`):
`alvos: ["cliente:ID" | "participante:ID"]`,
`destinos: ["segmento|grau"]`, `frequencia_dias: inteiro permitido`.
A rota valida limites; o serviço verifica autorização, cobertura e contratação.
O executor deve inspecionar o retorno completo do serviço antes de montar o presenter.

- Desabilitar envio duplo e manter proteção servidor contra assinatura duplicada.
  Em timeout, reconciliar estado antes de oferecer reenvio: não cobrar novamente às cegas.
- Resultado separa criadas, já existentes e recusadas com motivos, inclusive sucesso
  parcial. Não fechar/recarregar silenciosamente quando houver combinações recusadas.
- A linha de base é assíncrona. Reutilizar chave devolvida pelo servidor e
  `GET /app/vigilancia/status`; não gerar chave arbitrária nem refazer busca ao renderizar.
- Diferenciar “Monitoramento ativado” de “Busca inicial concluída”, mostrar andamento,
  ausência de resultados, falhas e forma de retornar ao acervo/gestão de vigilância.
- Preservar gestão em `/app/vigilancia`, inclusive lote, cancelamento e troca de
  cadência; mudança de frequência não é cancelar e reassinar.

## Navegação, isolamento e implementação

- Preferir componentes/presenters compartilhados para dados de contratação;
  extrair lógica do Blade de vigilância quando necessário, sem duplicar regras no JS.
- CSS do módulo com escopo próprio e tokens do design system. Inter, texto principal
  16 px, apoio >=14 px, badges com cor hexadecimal inline, claro/escuro coerentes.
- Preservar `?modo=lista`, `?alvo=...`, filtros e páginas existentes. O legado `?lote=`
  continua redirecionando para a busca. Manter paginação de partes distinta da de processos.
- Definir estado do cadastro na URL/history sem expor CPF/CNPJ; back/forward e F5
  recuperam contexto seguro, revalidam permissão/preço e nunca reenviam POST.
- Rascunho, se persistido, fica por conta/usuário em sessão; limpar ao concluir/sair
  da conta. Não persistir consentimento ou autorização de cobrança como dado reutilizável.
- Trocar parte durante rascunho pede decisão de descartar/continuar; durante envio,
  não iniciar contratação concorrente pelo mesmo formulário.
- AbortController/versão de requisição impedem resposta antiga sobrescrever parte
  nova. Desmontar listeners, polling e requests ao sair via SPA; reentrada sem duplicação.
- Autorizações no servidor em cada leitura e mutação, preservando o escopo atual
  de usuário/conta. Cota compartilhada não autoriza ampliar acesso aos dados de membros.
- Esqueleto/carregamento, vazio do acervo, filtro sem resultados, falha com tentar
  novamente, 401/419 e 422 devem ter estados explícitos e acessíveis.

## Sequência de execução e aceite

- [x] Revalidar artefatos, rotas via container e contratos, registrar diff inicial.
- [x] Preservar referência aprovada em assets privados e montar composição do acervo.
- [x] Entregar carteira, recorte, busca, filtros, cartões, paginação e ações existentes.
- [x] Extrair dados compartilhados de vigilância e implementar três etapas inline.
- [x] Integrar revisão autoritativa, confirmação, sucesso parcial e progresso inicial.
- [x] Testar estado SPA, isolamento, dados concorrentes e proteção contra reenvio.
- [x] Validar no navegador 1440/1024/390/320 px, claro/escuro, inclusive troca de tema,
  contraste, hover/foco/desabilitado, teclado, nomes longos, erro, vazio e sucesso parcial.
- [x] Conferir ausência de regressão de queries/performance e ações compartilhadas.
- [x] Atualizar README, esta spec, contrato do acervo e uma linha no backlog com provas.

Testes existentes a considerar: `tests/Feature/Monitoramento/AcervoPorClienteTest.php`,
`PartesEVigilanciaTest.php`, `VigilanciaProgressoTest.php`, `ConfirmacaoMonitoramentoTest.php`
(no mesmo diretório), além de regressões de processos/SPA afetadas.
Adicionar testes de comportamento para transições, orçamento obsoleto, duplicidade,
isolamento e falhas parciais; não testes que apenas reproduzam classes CSS.

Executar Pest/Pint no container de testes e build quando assets exigirem. Fixtures
em banco isolado e rede externa bloqueada; nunca testar contratação na conta real.
Guardar capturas em `assets-privados/`, identificar limitações: build não substitui
revisão visual, e mock de rede não homologa fonte judicial.

Working tree compartilhada e de produção: editar por hunks, reler antes de gravar,
nunca restore/reset/stash global nem regravar arquivo a partir do HEAD. Commitar
somente mudanças próprias com documentação correspondente, sem capturar trabalho alheio.

## Log

- 2026-10-27 — Topo virou caixa única (CNJ, CPF/CNPJ, OAB, lista e PROAD) e a pasta aberta
  virou chip da fileira de pastas. O CTA “Monitorar parte” saiu do topo.

- 2026-10-27 — Removidos título “Meu acervo”, subtítulo e os links “Painel do monitoramento”
  (a aba Processos já leva lá) e “Consulta administrativa TJGO”; o topo ficou só com as ações.

- 2026-10-16 — Carteira lateral, resumo paginado e cadastro inline conectados ao domínio vigente;
  prévia por token, revalidação de cota/preço, recibo de envio e acompanhamento inicial. Provas abaixo.

- 2026-10-15 — Híbrido A aprovado; spec preparada para outro agente, com implementação
  pendente e contratos locais conferidos. Docker indisponível nesta preparação.

## Entrega e validação — 16/10/2026

O acervo abre em “Todas as partes”, com resumo da página de grupos e carteira à esquerda.
O seletor substitui a carteira abaixo de 1100 px; a busca da carteira declara seu escopo na
página atual. A lista e a paginação dos processos continuam em `/app/processos/grupo`, sob
demanda. `?alvo=` mantém a carteira e abre a parte explicitamente; `?modo=lista` preserva a
alternativa por processo, inclusive no recorte de uma parte. Filtros e páginas globais/locais,
seleção em lote, vínculo, relatórios e expansão paga permanecem nos caminhos existentes.

O cadastro usa os IDs tipados do cadastro autorizado do próprio usuário. O fluxo atual de
vigilância não cria cadastro nem exige uma finalidade adicional para PF; esta implementação
preserva esse contrato. Sem identidade cadastrada, oferece o caminho de cadastro existente.
Destinos compatíveis, frequências, inclusão semanal e preços vêm do serviço, com a distinção
de vigilância da parte e acompanhamento das movimentações explicitada antes do aceite.

Artefatos novos: `_acervo-cadastro.blade.php`, `public/css/acervo-hibrido.css`,
`public/js/acervo-hibrido.js` e `app/Services/Monitoramento/PreviaVigilancia.php`.
O inicializador foi registrado no SPA; grupos usam o card compartilhado em leitura por
classe/CNJ, com os metadados em “Dados do acervo”. Nenhuma migration ou provedor alterado.

### Revisão e ativação

| Endpoint | Contrato |
|---|---|
| `GET /app/vigilancia/opcoes-acervo` | Cadastro do próprio usuário, destinos, cadências, cota compartilhada e assinaturas existentes. `?alvo=tipo:ID` filtra compatibilidade; alvo alheio devolve 404 |
| `POST /app/vigilancia/previa-acervo` | Uma parte em `alvos`, destinos únicos e frequência; retorna linhas novas/existentes/recusadas, inclusão, mensalidade nova, primeiro ciclo, saldo e token de 15 minutos; sem reservar cota, assinar ou consultar tribunal |
| `POST /app/vigilancia/lote` | O acervo acrescenta `previa_token` e `aceite=true`. Sob trava de conta e usuário, compara nova prévia com a aceita; mudança devolve 409 antes de contratar. O fluxo legado de lote mantém o contrato anterior |
| `GET /app/vigilancia/recibo-acervo?token=UUID` | Resultado confirmado por até 24 horas, isolado por usuário; 202 quando ainda não confirmado. Repetir a confirmação do mesmo token retorna o recibo, sem nova assinatura/job |
| `GET /app/vigilancia/status?tab=...` | Mesma chave devolvida pelo serviço; aguarda a fila inicial e distingue ativação do resultado da busca |

A ativação reaproveita `assinarEmLote`, incluindo recusas parciais; o job sai após commit.
O rascunho em sessão é por usuário e não guarda aceite. Retomadas revalidam cadastro,
cobertura e preço; envio incerto conserva somente o token necessário à reconciliação e não
libera outro POST às cegas. Requisições têm timeout, versão e cancelamento ao desmontar a
view; reconstruir etapas pelo histórico não cria novas entradas intermediárias.

### Evidências

- Pest: **35 testes / 319 asserções aprovados** em `AcervoHibridoTest`, `LeituraProcessosTest`,
  `VigilanciaProgressoTest` e `ConfirmacaoMonitoramentoTest`. Inclui prévia sem assinatura/job,
  isolamento, aceite inclusive gratuito, preço/cadência alterados, assinatura concorrente,
  vaga semanal consumida após revisão, recibo/reenvio e limite de queries no render.
- Suíte ampliada `AcervoPorClienteTest` + `PartesEVigilanciaTest`: **108 aprovados / 12 falhas**,
  **488 asserções**. As 12 divergências são expectativas antigas de texto do painel/vigilância,
  preço da expansão e escadas de preço. Contraprova com controllers/serviço anteriores carregados
  via bootstrap em `/tmp`, sem reverter a working tree: mesmas 12 falhas, mais a expectativa
  nova da carteira no recorte por parte (**107 aprovados / 13 falhas**, 486 asserções).
  A expectativa de recorte foi atualizada para o comportamento aprovado; preços não foram
  alterados para satisfazer expectativas legadas.
- Chromium: `node tests/Frontend/acervo-hibrido.test.mjs`, com fixture PHP em transação revertida
  no `oficialdata_test` e todas as requisições interceptadas. 1440/1024/390/320 px, claro/escuro,
  contraste revisado nas capturas, tema, toque, hover/foco/teclado, vazio, erro de prévia,
  sessão expirada, 422, aceite, sucesso parcial, progresso, F5 e reconciliação, reentrada SPA
  e Voltar/Avançar sem perder a etapa nem reutilizar aceite.
- Pint nos PHP da tarefa e `npm run build` aprovados. Evidências, referência e relatórios em
  `assets-privados/acervo-hibrido-a-20261015/` (`validacao.json` e capturas por largura/tema).

**Limites:** a revisão usa fixtures e rede interceptada; não homologa disponibilidade nem
tempo de resposta judicial. As 12 expectativas legadas permanecem registradas nos relatórios
`regressoes-legadas.txt` e `contraprova-classes-anteriores.txt` do diretório privado.
