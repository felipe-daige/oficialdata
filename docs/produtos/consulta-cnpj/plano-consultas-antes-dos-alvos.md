---
status: pendente
atualizado: 2026-12-07
owner: OficialData
tags: [produtos, consulta-cnpj, ux, planejamento]
---

# Plano para escolher as consultas antes dos alvos

**Na consulta avulsa de `/app/consultas`, o primeiro passo será “Escolher consultas” e o segundo, “Escolher alvos”.** A faixa **Outras formas de consultar**, hoje acima do campo de CPF/CNPJ, vai inteira para o topo da seleção de fontes, antes da grade. A revisão com o valor confirmado pelo servidor encerra o segundo passo. Este documento é a proposta de implementação.

## O que a pessoa vai ver

1. **Escolher consultas.** Mostrar os cinco atalhos, a busca no catálogo, os kits e os planos salvos. A pessoa pode marcar fontes antes de informar qualquer documento. Cada card informa os tipos de alvo que aceita. O botão **Escolher alvos** fica disponível ao marcar a primeira fonte.
2. **Escolher alvos.** Mostrar as consultas escolhidas e a ação **Editar consultas**. Aqui ficam o campo de documento, a carteira, grupos, colagem de lista e matriz/filiais. Pedir os dados adicionais exigidos por cada combinação de fonte e alvo. Voltar para editar uma seleção preserva a outra.
3. **Revisar no fim de Alvos.** Exibir quem será consultado, por quais fontes, quantas execuções serão cobradas e o valor final. Manter o botão **Consultar agora** e as confirmações de valor já existentes.

Por exemplo, ao escolher uma fonte exclusiva de CNPJ e outra que aceita CPF e CNPJ, e depois adicionar uma empresa e uma pessoa, a revisão mostra duas consultas para a empresa e uma para a pessoa. Se for removida a empresa, a primeira fonte fica com zero alvos. A tela oferece adicionar uma empresa ou remover a fonte e pede nova cotação após a correção.

## Destino dos atalhos acima do documento

| Atalho atual | Comportamento proposto em Escolher consultas |
|---|---|
| **Pessoa ou empresa** | Ativar o catálogo comum e pôr o foco na busca de fontes. O CPF/CNPJ será informado em Alvos. |
| **Imóvel · matrícula** | Abrir o modal existente de imóvel a partir de Fontes. Preservar acervo, preenchimento de matrícula, escolha de serviço e cartório, cotação e confirmação. A cadeia dominial mantém seu pedido de orçamento próprio. |
| **CPF pelo nome** | Abrir a descoberta nominal existente. Preservar finalidade, confirmação do preço, idempotência e escolha entre homônimos. Após a pessoa confirmar o candidato, oferecer o CPF como alvo do rascunho. Preservar as fontes já marcadas. A descoberta paga é uma operação própria e ocorre uma única vez. |
| **Telefone ou celular** | Abrir o modal de titularidade, com a regra atual de associação à conta, finalidade, cotação e confirmação explícita. |
| **Veículo · placa** | Abrir o modal de confirmação veicular, com placa, associação aplicável, finalidade e revisão do valor. |

A faixa aparece uma única vez na consulta avulsa. **Buscar ou adicionar** e **Colar lista** continuam como modos de entrada em Alvos. Abrir ou fechar um atalho conserva o lote em montagem. Executar uma consulta específica confirma apenas o pedido daquele modal. Se a conta tiver restrição para nome, telefone ou placa, o atalho exibe o cadeado e o caminho de liberação atuais. Validar a permissão também nos endpoints.

## Pontos de acoplamento verificados

| Onde | Consequência para a inversão |
|---|---|
| `ConsultaController::fontesIndex` e `ConsultaAlvosController::index` | A entrada canônica hoje desenha Alvos para o fluxo habilitado. O ramo `?fluxo=alvos` espera um alvo válido e pode redirecionar. Precisamos aceitar uma entrada de catálogo vazia sem relaxar o escopo de conta das referências recebidas. |
| `public/js/consulta-fontes.js` | `sincronizar()` manda voltar a Alvos ao encontrar a relação vazia. A trilha, o rodapé, a compatibilidade e a restauração do rascunho também dependem do modo. Inverter só os rótulos criaria um retorno imediato ao campo de documento. |
| `alvos.blade.php`, `consulta-alvos.js` e `consulta-especifica.js` | Os atalhos dependem de permissões, URLs, empresa própria, modais e callbacks da seleção. O botão de descoberta dentro da busca por nome hoje simula clique no chip. Ao mover a faixa, chamar a mesma ação diretamente em ambas as entradas. |
| `fontes.blade.php`, `_catalogo-fontes.blade.php`, `_topo-consulta-alvo.blade.php` e `tour-guiado.js` | O catálogo e a navegação atendem também ao monitoramento. O tour associa textos e seletores à ordem atual. Tratar o modo de consulta avulsa explicitamente e atualizar navegação por teclado, foco e indicador de etapa. |

## Ordem de implementação

1. **Registrar a linha de base.** Na worktree, executar os testes abaixo antes de editar. Guardar para a mesma seleção os pares fonte/alvo, o corpo da cotação, o total, a aplicação da cota e o pedido de execução, com dados sintéticos e provedor simulado. Usar esses valores como comparação depois da mudança.
2. **Separar navegação e seleção.** Usar o catálogo existente para a nova entrada e o seletor atual para Alvos. Tornar explícitos no controlador e no JS os estados de escolha de fontes, edição de alvos e revisão. A revisão usa a composição e a cotação existentes, inclusive quando a pessoa volta para editar. O fluxo tradicional de três passos oferece referências de catálogo sem alvo. O seletor atual oferece carteira, colagem em lote e filiais. Reaproveitar ambos.
3. **Mover a faixa e suas dependências juntas.** Extrair a faixa e o modal nominal em parciais reutilizáveis, reaproveitar `_modal-especifica` e montar cada diálogo uma vez por tela. Disponibilizar na etapa Fontes os dados de permissão, oferta, associação e URLs que hoje vêm de Alvos. Para uma associação que precise de outra pessoa, permitir escolhê-la no fluxo do atalho. Conferir inicialização em acesso direto e via SPA, inclusive retorno de foco ao fechar. Manter o monitoramento no comportamento atual.
4. **Reconciliar a seleção após cada edição.** Antes de haver alvo, listar as fontes oferecidas à conta e os tipos aceitos. Com alvos, aplicar os critérios atuais de PF/PJ, cobertura, campos obrigatórios e finalidade. Explicar cobertura parcial por fonte. Quando nenhuma combinação atender, manter as escolhas visíveis e orientar a correção antes de executar. Respeitar os limites existentes de 80 fontes e 50 alvos.
5. **Preservar o rascunho e os atalhos externos.** Guardar as escolhas entre passos com o escopo existente de conta, ator e aba. Versionar a leitura do rascunho para que dados da ordem anterior sejam restaurados apenas se válidos. Manter a lista permitida de campos persistidos e as regras atuais de expiração e limpeza. Uma reconsulta explícita tem prioridade sobre outro rascunho. Conferir voltar/avançar, F5, duas abas, sessão expirada, troca de conta e remoção do último alvo.
6. **Cotar quando houver contexto suficiente.** Até lá, o card pode mostrar preço por alvo ou “a partir de”. Cada mudança relevante invalida a cotação anterior, inclusive alterações de fonte, alvo, UF ou cartório. Descartar respostas atrasadas e manter a execução bloqueada durante falha ou recálculo. Usar os endpoints atuais de cotação e execução com suas validações de saldo, cota, emolumentos e permissões. Preservar o token do pedido específico e o tratamento de resposta incerta.

### Entradas que já trazem parte do pedido

| Entrada | Resultado esperado |
|---|---|
| Nova consulta pela sidebar, por Ctrl+K ou por endereço antigo | Abrir Fontes. Resolver os aliases `/consultas`, `/app/consultas/alvos` e `/app/consulta/nova` sem ciclo de redirecionamento. |
| Link com fonte, kit ou plano salvo | Mostrar a seleção permitida para aquela conta. Avançar para Alvos conserva o conjunto escolhido. |
| Documento, cliente, participante, grupo ou pedido de filiais | Carregar apenas referências da conta. Conservar o documento ou a intenção de abrir filiais para o passo de Alvos, inclusive se houver cadastro a concluir. |
| Reconsulta do lote, reemissão ou link com fonte **e** alvo | Aproveitar os dados válidos e abrir a revisão ou o primeiro campo pendente, com opção de editar. Um link nunca confirma execução. |
| Matrícula trazida da entrada pública | Abrir o modal correto já preenchido na nova etapa, com UF, município e cartório conferíveis antes da confirmação. |
| Contratar monitoramento ou “Monitorar esta seleção” | Preservar a rota, a frequência, o preço por ciclo e a confirmação de contratação. |

## Testes e critérios para publicar

- **Entrada, limites e acesso.** Adaptar as expectativas de ordem em `ConsultaAlvosTourEChipsTest` e `ConsultaPorAlvoTest`. Cobrir catálogo sem alvo, permissões por ator/conta, fonte indisponível, lote misto, limites e tentativa de usar referência de outra conta. Reexecutar `OfertaCpfPeloNomeTest` e `LimiteFontesPorConsultaTest`.
- **Atalhos.** Em `consulta-especifica.test.mjs`, `ConsultaEspecificaTest` e `DescobrirNomeAlvoTest`, testar cada atalho a partir de Fontes, inclusive cadeado, cancelamento e retorno. Confirmar que a faixa saiu de Alvos. Verificar descoberta com dois homônimos, matrícula do acervo, placa e telefone, expiração da cotação e duplo clique. Abrir modal ou avançar etapa deve produzir zero execuções. Uma confirmação aceita deve produzir um único pedido.
- **Seleção e preço.** Comparar com a linha de base casos PF, PJ, misto, cota parcial, CND multi-UF, fonte com emolumento e saldo insuficiente. Reexecutar `PrecoPreviewIgualCobradoTest`, `CobrancaSemCotacaoTest`, `CotaNoPreviewTest` e `consulta-cota-incluida.test.mjs`. Simular mudança de seleção enquanto a cotação anterior está em voo. A revisão e o pedido devem corresponder à seleção mais recente.
- **Navegador.** Percorrer Fontes → Alvos → editar Fontes → revisar em desktop (1440 px) e celular (390 e 320 px), nos temas claro e escuro. Conferir posição e alcance dos cinco atalhos, rolagem, contraste, teclado, foco ao voltar, estado bloqueado, tour e alternância de tema. Testar acesso direto, SPA e F5 com fontes e alvos selecionados. Verificar monitoramento e reconsulta com as mesmas entradas usadas antes da mudança.
- **Execução dos testes.** Usar `scripts/agente/pest` na worktree para os casos PHP e as fixtures de `tests/Frontend` para o navegador, com transporte externo simulado. Registrar falhas preexistentes separadamente. Divergência de preço, perda de seleção, vazamento entre contas ou pedido duplicado impede a liberação.

## Liberação e reversão

Proponho liberar a sequência nova primeiro para administradores com uma chave específica da interface. A chave existente `consulta_alvo.publico` também governa acesso a outras rotas, inclusive as consultas específicas. Usá-la para reverter só a ordem afetaria esses recursos. Após validar os cenários acima, Felipe pode aprovar a abertura para as demais contas. Se houver regressão, voltar à ordem anterior pela chave da interface e conferir a entrada canônica, o monitoramento e os pedidos já confirmados. O teste de reversão faz parte da entrega.
