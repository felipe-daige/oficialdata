---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [identidade, investigacao, pessoas]
---

# Pessoas no OficialData

**Decisão de produto de 19/12.** Cada CPF ou CNPJ válido que aparece numa ficha ganha uma única entrada na conta. Cada aparição conserva sua origem. O [piloto administrativo](../../produtos/investigacao/README.md) implementa o primeiro recorte. A conversão completa das dependências antigas segue pendente.

## Cobertura do piloto e destino das relações

O perfil é independente de caso. A abertura registra os documentos completos diretamente relacionados e preserva o caminho de origem. A nota e as validações de contato pertencem à pessoa naquela conta, separadas do painel dos casos.

A lista recolhe alvos de consultas bem-sucedidas em páginas, além de parentes e titulares identificados pelos extratores suportados. Ao abrir o caso, o quadro incorpora as pessoas identificadas na rede local. A primeira ocorrência registrada pelo piloto pode ser posterior à consulta original. As seções seguintes descrevem o produto alvo.

| Entidades | Regra e limites |
|---|---|
| Conta, caso e PF/PJ | Documento válido completo identifica a pessoa na conta. Raiz e descoberta são papéis no caso. Nome, máscara e documento parcial não autorizam fusão. CNPJ alfanumérico ainda tem expansão limitada na rede antiga. |
| Família e sociedade | Preservar direção, qualificação e fonte. Distinguir sócio, ex-sócio, administrador e parentesco sugerido. A cobertura depende do extrator. |
| Telefone, e-mail e endereço | O mesmo nó de contato em pessoas distintas gera uma pista pela regra `contato_comum_v1`. Guardar eventos de apoio, inclusive de outros quadros da conta. Revisar normalização de complemento e unidade antes de ampliar a cobertura. |
| Processos e partes | Vincular por documento quando disponível. Nome igual não identifica a parte. Preservar papel, assunto, CNJ e valor quando retornados. Ser autor não comprova crédito. |
| Bens e direitos | Ainda falta estruturar matrícula, imóvel urbano, rural ou da União, veículo, marca, crédito, posto e participação societária. Separar indício, propriedade, usufruto e sucessão registral com evidência datada. |
| Consultas e certidões | Conservar o resultado de origem. Ausência de registro, falha e consulta não realizada são estados diferentes. A emissão continua no fluxo existente. |
| Revisões e alertas | Arestas de fonte, cruzamentos e vínculos manuais têm naturezas distintas. Layout, marcas e notas usam revisão por caso. Auditoria individual de edições e alertas automáticos de mudança ficam para a próxima etapa. |

O cruzamento considera a última rede materializada de cada caso. Reabrir atualiza as pistas. Uma leitura truncada não encerra relações ausentes. Excluir fisicamente o caso remove seus registros dependentes por cascata. A ficha e as origens independentes continuam disponíveis. Antes da migração geral, definir retenção para exclusões e reconciliar as 34 chaves legadas.

## Dados do documento guardados na pessoa

Decisão do Felipe de 31/12/2026: RG, dígito, órgão, UF e expedição do RG, expedição da CIN, filiação, gênero, estado civil, nacionalidade, UF de nascimento e título ficam na pessoa para ninguém redigitar. `IdentificacaoDaPessoa` grava em `pessoas.identificacao`, cifrado e por conta. `priv_cpf_cadastro` é comum a todas as contas e não recebe RG.

- O digitado entra ao preencher a ficha do alvo ou ao executar a consulta. O mais novo vence, vazio preserva.
- `cadastro_pf` e `investigativa_cpf` preenchem só lacunas, em grupo separado. Servem ao preenchimento da próxima consulta.
- `GET` da ficha no Estúdio devolve `dados.informados` só com o digitado. Dado de fonte sensível aparece pela própria consulta.
- Pedidos do Kit da escritura pela API continuam apagando esses dados ao fim: quem os guarda é a conta na Ficha do Imóvel.
- Antes de publicar: `database/sql/pessoa_identificacao.sql`.

## O que o investigador vê

Ao buscar um documento completo, **Abrir ficha** encontra ou cria a pessoa em uma ação. O usuário pode começar sem criar um caso. A busca parcial apenas filtra. Nenhuma tela pede para escolher cliente, participante ou empresa própria.

Em **Pessoas**, uma busca por nome, parte do documento, caso ou fonte encontra a mesma ficha. Filtros por PF/PJ e por modo de descoberta. Ordenação inicial pela última ocorrência, paginação estável por data e ID. Exemplo fictício com documentos mascarados apenas para exibição.

| Pessoa ou empresa | Documento | Como apareceu | Última ocorrência |
|---|---|---|---|
| Marina Teles Andrade | CPF •••.122.333-•• | Busca direta · +2 origens | Hoje |
| Campos Logística | CNPJ ••.•••.•••/0001-•• | Telefone em comum com Marina · +1 origem | Ontem |

**Clique no nome** abre a ficha já conhecida, sem nova cobrança. **Clique na origem** mostra a data, o caso, a ficha de partida, a consulta, o papel e o link para o resultado específico. Voltar mantém filtro, página e posição. Uma pessoa pode ter sido descoberta e depois consultada diretamente. Os filtros consideram ambas as ocorrências.

Exemplo de navegação em Campos Logística

1. A consulta de Marina trouxe um telefone. Outro resultado autorizado associou o número ao CNPJ completo de Campos. A ficha de Campos entrou na lista e o quadro mostrou **Telefone em comum** como pista. Só o telefone jamais identifica a empresa.
2. Uma pesquisa posterior encontrou o mesmo CNPJ como parte de um processo em outro caso. A lista manteve uma linha e acrescentou a segunda origem.
3. No quadro, **Neste caso** limita as ligações ao caso aberto. **Ver outras origens** mostra as demais ocorrências acessíveis. Remover um cartão do quadro preserva a descoberta. O usuário pode abrir a ficha sem adicionar todos os seus vínculos ao canvas.

## O que gravar

Usar o padrão de pessoa e ocorrências de `PessoasFicha::recolher` da Ficha do Imóvel. Manter os bancos lógicos dos produtos separados, inclusive permissões e prazos de retenção.

| Estrutura proposta | Responsabilidade e restrições |
|---|---|
| `pessoas` | ID estável, `user_id` da conta responsável, documento normalizado como texto de até 14 posições, tipo PF/PJ, nome preferido e datas. Único por `(user_id, documento)`. |
| `pessoa_origens` | Conta, pessoa encontrada, pessoa de partida opcional, investigação opcional, tipo e ID do registro de origem, chave comercial, provedor efetivo quando conhecido, papel, nome observado, data do fato, data de captura e autor da ação quando conhecido. Referenciar o resultado original sem replicar seu conteúdo. |
| `investigacao_pessoa` | Conta, investigação, pessoa, papel e visibilidade no quadro. Único por conta, investigação e pessoa. Todos os papéis observados ficam nas origens. Um caso pode começar com telefone, placa, e-mail ou nome e ainda não ter pessoa identificada. |
| `investigacoes.alvo_pessoa_id` | Opcional para o alvo principal. Preservar a semente e o histórico quando surgir um documento. |
| Mapa temporário da conversão | Conta, tabela antiga e ID antigo apontam para a pessoa convertida ou para uma pendência com motivo. Dois IDs antigos podem apontar para a mesma pessoa. |

- A conta vem de `AccountContext` ou da conta persistida no evento da fila. O membro que fez a ação é o autor. Validar conta nas relações com chaves compostas e na abertura de cada origem. Filtrar permissões antes de contar, ordenar ou sugerir nomes. Uma origem restrita não pode vazar por uma contagem, apelido ou data.
- Uma mesma ocorrência tem chave única por conta, pessoa e identificador determinístico do evento. Compor o identificador com tipo e ID do registro, caso, pessoa de partida, papel e identificador estável do item. Representar ausências explicitamente. Não usar horário de reprocessamento nem posição da linha. Outra consulta tem outro ID. Uma busca direta usa ID de ação reutilizado no retry.
- A relação é uma afirmação da fonte. Guardar o grau de confirmação separadamente da identificação. Um CPF válido de possível parente cria ficha com vínculo pendente. CPF mascarado, nome igual ou contato compartilhado ficam como pistas sem fusão automática.
- Nome revisado tem precedência. Preservar nomes divergentes nas respectivas origens. Aplicar expiração e exclusão também aos índices de busca e vínculos derivados. Recalcular a visibilidade quando sair a última origem autorizada.

## Quando associar

1. Ao salvar uma busca direta ou resultado, extrair documentos dos campos estruturados que alimentam a ficha. Mapear alvo, sócios, parentes, partes, titulares de bens e demais pessoas citadas. Cobrir consultas avulsas, lotes e retornos assíncronos. Ignorar identificadores operacionais, credenciais e texto livre.
2. Validar com `Documento::normalizar` e `Documento::valido`. Preservar zeros e letras do CNPJ. Revisar usos de `digitos` em `AlvosDoCadastro`. Cada estabelecimento mantém seu CNPJ completo.
3. Em transação, inserir ou recuperar a pessoa pela chave única, registrar a ocorrência e associar o caso quando houver. Em fila, garantir reprocessamento a partir do registro já salvo. Reabrir a tela não grava eventos. Incluir uma pessoa não dispara consulta paga.
4. Lista, ficha, drawer e canvas leem a mesma identidade. Centralizar a leitura hoje distribuída entre `AlvosDoCadastro`, `FichaPessoa` e `InvestigacaoController`. Uma nova fonte só entra na extração depois de testar quais campos representam pessoas.

## Conversão do banco

Em 19/12 o schema PostgreSQL de teste apresentou **34 FKs em 23 tabelas**. A medição conta restrições e não cobre colunas sem FK, JSON, jobs ou links antigos.

| Hoje | Tabelas | Destino |
|---|---|---|
| Ambas as referências, 22 FKs | alertas, bens_encontrados, certidao_pedidos, certidoes, consulta_resultados, monitoramento_assinaturas, monitoramento_consultas, participante_scores, processos, vigilancias_parte, whatsapp_conversas | Verificar o papel de cada coluna. Converter o alvo para pessoa. Quando as duas referências representam pessoas distintas, preservar ambos os papéis. |
| Só clientes, 10 FKs | calculos_atualizacao, calculos_custo_processo, certificados_digitais, consulta_lotes, investigacoes, participantes, priv_cpf_cadastro, priv_cpf_operacoes, priv_cpf_relacionamentos, priv_docs | Separar titularidade da conta, alvo e contexto. Lote pertence à conta. Credenciais e dados privados mantêm seu isolamento. A FK de participantes sai com a tabela antiga. |
| Só participantes, 2 FKs | consulta_lote_participantes, participantes_grupos_pivot | Migrar alvos do lote e grupos para associações por pessoa, sem duplicar valores cobrados. |

### Ordem de entrega

- [x] Conferir a diferença entre módulos contábeis e consultas independentes, medir dependências e definir a unidade da ficha.
- [ ] **1. Preparar banco.** Editar as migrations existentes de clientes (`2025_10_28_204423`), participantes (`2026_01_14_000001`), lotes (`2026_01_29_000001`), resultados e investigações (`2026_01_30_100000`). Respeitar a ordem de criação das FKs. Atualizar `schema.md` junto e preparar delta SQL idempotente para bases existentes antes de ativar leitores. Não criar migrations novas.
- [ ] **2. Reconstruir o histórico.** Por conta e em lotes retomáveis, simular primeiro. Incluir cadastros reais, consultas, casos e relações autorizadas. Não promover automaticamente a empresa artificial de login nem registros exclusivamente contábeis. Preservar os originais. Marcar origem desconhecida quando faltar evidência. Conciliar documentos inválidos, divergências de conta e conflitos de IDs antes de trocar as leituras.
- [ ] **3. Capturar novas ocorrências e comparar.** Ativar gravação a partir dos eventos, repetir o histórico incremental e comparar resultados por conta com os leitores atuais. Validar que nenhuma ficha exige criar um cliente fictício. Registrar contagens sem documentos em logs.
- [ ] **4. Virar a experiência.** Liberar Pessoas, ficha e canvas juntos por conta. Migrar processos, certificados, alertas, grupos, lotes e integrações. Redirecionar links antigos pelo mapa com autorização. Desligar `EnsureEmpresaPropriaExists`, a criação em `ParteDoProcesso` e os fluxos de promoção e rebaixamento quando não houver consumidores dependentes.
- [ ] **5. Retirar o legado.** Conferir jobs antigos, exportações, APIs, SQL e todas as FKs. Só após reconciliação, backup e teste de restauração, retirar os três gatilhos de `database/sql/identidade_cliente_participante.sql`, o serviço de exclusividade e as estruturas substituídas. Até essa etapa manter o mapa e os dados antigos. Para reverter, suspender a virada e reconciliar eventos novos antes de restaurar leitores antigos.

### Critérios de aceite

- Um CPF em três resultados de dois casos produz uma pessoa, três origens navegáveis e dois vínculos de caso. Repetir os jobs ou abrir a ficha mantém as contagens.
- Duas gravações simultâneas do mesmo CNPJ alfanumérico formatado e sem máscara convergem. Duas contas distintas permanecem isoladas. Um membro sem acesso ao segundo caso só vê as origens permitidas.
- Nenhuma baixa de saldo ao descobrir pessoas. Histórico de cobrança, documentos emitidos, notas, links e processos permanecem conciliados. Toda linha anterior tem destino ou pendência explícita. Nenhuma referência órfã na virada.

## Limite do produto e disponibilidade

SPED, importação e busca de XML de NF-e/CT-e e gestão contábil ficam fora. Os módulos já foram retirados em 10/12. Receita, PGFN e certidões continuam independentes. Histórico arquivado não é alvo de exclusão.

Na leitura do catálogo geral em 19/12 não apareceram chaves de busca de XML. Das 70 opções cujo provedor declarado era InfoSimples, 45 estavam disponíveis, 12 indisponíveis e 13 em manutenção. Simular `consultas.infosimples_ativo = false` em memória deixou 8 disponíveis. A medição não prova venda, execução, saldo ou cobertura.

**Antes de cobrar**, resolver o caminho efetivo para o alvo com `CaminhoDiretoResolver`. Enquanto a revenda estiver sem saldo, bloquear execução pela InfoSimples inclusive em fallback, filas, repetição e segunda etapa. Preservar caminhos independentes aptos. Conferir a proteção no próprio transporte HTTP, pois `InfoSimplesProvider::consultar` não verifica a chave geral na entrada. Testar com HTTP simulado e verificar zero requisições ao provedor bloqueado. Nenhuma mudança operacional foi aplicada neste levantamento.
