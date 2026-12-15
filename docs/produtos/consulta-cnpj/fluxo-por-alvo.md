---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [produtos, consulta-cnpj, ux, piloto]
---

# Consulta pelo alvo — duas etapas: Alvos e Fontes

## Motivo escrito, consulta feita: um clique só (15/12/2026)

Pedido do Felipe: depois de escrever o motivo na janela e confirmar, ele ainda tinha de clicar em
"Consultar agora" na tela (lote 1567, "consultar de novo" do 1566: motivo digitado às 22:20:46,
execução só às 22:20:48, depois do segundo clique). Causa: o "Consultar agora" com dado pendente
vira "Preencher dados" e abre a janela do alvo; o "Concluir" dela só fechava. Só a chegada por
atalho (matrícula, telefone, placa) seguia sozinha.

- [x] Janela aberta pelo botão de consultar: o último botão dela diz "Consultar agora" e a faixa
  mostra "Tudo preenchido. Total R$ X." (o rodapé com o total fica atrás da janela). O clique segue
  pelo mesmo caminho do botão da tela, depois da cotação nova: Pix da primeira consulta, confirmação
  de valor alto, cartório e volume continuam valendo (`motivosConfirmacao`).
- [x] Voltar às fontes, X, Esc e clique fora desistem. Janela aberta por outro caminho (lápis da
  seleção, revisão, fila automática dos dados) continua com "Concluir".
- [x] Tela mexida entre o clique e a cotação (versão `seqCalcularCusto` diferente) cancela o envio: o
  botão volta a esperar o clique.
- Fora daqui de propósito: a janela de consulta específica (telefone, placa, matrícula) tem
  "Conferir valor" e depois "Solicitar por R$ X", que é a confirmação de preço (lotes 1569 e 1570).

Log: 15/12/2026, `tests/Frontend/consulta-consultar-apos-dados.test.mjs` (1440 claro, 390 escuro:
um clique, Voltar, valor alto) falha no código anterior e passa no novo; `consulta-cnd-ufs` ajustado
ao clique único. Prova headless também na tela real do lote 1567, com cotação e execução simuladas.

Log 15/12/2026 (segunda entrega): motivo por atalho, sem digitar. Contador e atalhos são a peça global do campo de motivo
([design system](../../plataforma/design-system/README.md)); o contador próprio da janela e os "Comece por" saíram.

## Fontes ao lado do alvo e Selecionados enxuto: 23/11/2026

Pedido do Felipe: na etapa Fontes, bater o olho em QUEM será consultado e, ao lado, QUAIS consultas.

- [x] **Faixa `#cfa-alvo-fontes`** no cartão do alvo (`fontes.blade.php`), entre o nome e o Editar:
  até 4 marcas de 28px + "+N", "N fontes" e os nomes curtos (sem o parêntese do órgão), em linha
  única com reticências. No celular desce para linha própria sob o nome. Sem fonte, mostra
  "Nenhuma fonte escolhida" desabilitado. O clique abre o painel de selecionados colado na faixa
  (sem espaço até a barra, cai na posição de sempre, sobre a barra).
- [x] **Painel Selecionados** (`#cfa-lista`): marca de 32px, nome em até 2 linhas, "R$ X por alvo".
  Saíram a numeração "01 ·" e o "tipo compatível com 1 de 1 alvos"; a compatibilidade só aparece,
  em âmbar, quando a fonte não vale para todos os alvos. Editar e Remover viraram ícones com
  `aria-label` (as classes `.cfa-editar`/`.cfa-remover` continuam, o JS e os testes as procuram).
- [x] A marca é **cópia da `.fonte-opt-logo` do card**, reduzida por `scale` (`logoDaFonte` em
  `consulta-fontes.js`), para não duplicar a regra de brasão/placa de sigla no JS.
- [x] Validado headless em 1440 e 390 px, claro e escuro, com 3 e 6 fontes e 1 e 2 alvos.
  `consulta-categorias` e `consulta-barra-sidebar` (Playwright) verdes; `consulta-cnd-ufs` (asserção
  do Remover ajustada) passa em 1440/390 e falha em 320 px porque o clique do teste cai no chip
  "Mapa" do card da CND Estadual; `consulta-categorias-revisao` falha em 320 px na etapa Alvos
  (`#ca-campo`). As duas falhas de 320 px estão fora do trecho alterado.

## Card de fonte no desenho da vitrine de APIs — 12/11/2026

Pedido do Felipe, com print de referência: cards iguais aos de uma vitrine de APIs.

- [x] **Layout único no blade** (`partials/_catalogo-fontes.blade.php`), nos dois fluxos. A remontagem
  por JS do fluxo por alvo (`consulta-fontes.js`, que criava `.fonte-opt-principal/-decisao/-apoio`
  e o botão "Selecionar") saiu, com as regras de CSS dela (logo 32px etc.).
- [x] **Topo:** logo de 56px à esquerda. À direita, o estado ("Ativa", "Pausada", "Requer depósito",
  "Em manutenção", "Em breve", "Sob consulta"; o motivo vai no tooltip) e, quando for o caso, o
  selo **Fornecedor externo**. Marcado, o estado vira a pílula "Selecionada ✕". `ESTADO_LABEL` não
  mudou (landing e PDFs seguem com "Disponível"); só o card troca a palavra.
- [x] **Corpo:** categoria em caixa alta, nome (2 linhas) com **tooltip** e descrição prévia
  (2 linhas). O tooltip do nome leva a descrição inteira, documentos aceitos, classificação
  ordinária/extraordinária, **observações por peso** (antes eram o chip único + "+N" da face) e o
  selo da Receita.
- [x] **Rodapé:** o preço de sempre (riscado, "na cota", desconto) à esquerda e a **origem** à
  direita: Base própria · Integração direta · Fornecedor externo (`App\Support\Consultas\OrigemExecucao`).
  O selo do topo e o rodapé usam o mesmo texto. Se o card for estreito, a origem desce para uma
  segunda linha, alinhada à direita.
- [x] **Origem lida da fonte que RODA:** um caminho direto ativo (`CAMINHOS_DIRETOS`, com `pronta()`,
  ou `protocoloPronto()` em certidão de duas etapas) vence a revenda registrada. Quando o direto
  depende do alvo (UF, município, TRT) ou não cobre todo documento, o card mostra "Fornecedor
  externo", e o tooltip diz que é só em parte dos casos. `rpa_onr` conta como integração direta:
  fatura emolumento, mas não há terceiro entre nós e o ONR. Em 12/11: 191 diretas, 69 externas e
  2 de base própria entre os 262 cards.
- [x] **Cobertura clicável** (lista de municípios/TRFs, mapa de UFs) virou ícone ao lado do estado:
  44px no toque, 28px no mouse.
- [x] Testes: `OrigemExecucaoTest` (8 casos + render) e `ChipUnicoVitrineTest` (agora confere a
  ordem das observações no tooltip). Validado em Chromium nos temas claro e escuro, em 1440 e
  390 px, com o card selecionado e o tooltip aberto.

## Revisão: consultas primeiro, e o X que piscava no F5 — 04/11/2026

- [x] **Bug do "X que pisca".** A regra `.fonte-opt .fonte-opt-selecionada { display:none }`
  morava num `<style>` DEPOIS da grade, com 3,4 MB de cards entre o primeiro `.fonte-opt-selecionada`
  e ela: a cada F5 todo card pintava a pílula "Selecionada ✕" até o parser chegar na folha. O bloco
  subiu para o topo de `_catalogo-fontes.blade.php` (regra antes do markup, conferido por offset no
  HTML renderizado: 66303 < 66315). CSS idêntico, nenhuma regra alterada.
- [x] **Fontes primeiro na revisão.** `Revisar consultas e conferir cobrança` abre agora por
  **As consultas escolhidas** — uma linha por fonte com nome, preço/alvo, selo "pesquisa, não
  certidão" e "roda em N de M alvos" quando a cobertura é parcial. O aviso de pesquisa processual
  migrou para esse cartão (é sobre as consultas). O detalhamento por alvo virou **Alvo a alvo**,
  logo abaixo, sem mudança de conteúdo.
- [x] **Fecho informativo.** O `<summary>` ganhou `#cfa-revisao-resumo`: "· N consultas · N alvos ·
  R$ X", escrito por `atualizarSumarioRevisao` a partir do MESMO total do cartão Resumo (local
  enquanto a cotação não volta, do servidor depois). Sem `display:flex` no summary — apaga o
  triângulo no Chrome.

Log: 04/11/2026 — validado headless em 1440/390 px, claro e escuro, com a seleção restaurada pós-F5
(1 alvo PJ e 2 alvos PF+PJ): fontes, cobertura parcial em âmbar, "Alvo a alvo" e resumo do fecho
conferidos nos quatro recortes. Sem chamada paga.

## Propostas para o bloco Selecionados — 18/10/2026

- [x] Usuário pediu imagens para simplificar a relação de alvos. Três propostas isoladas em `assets-privados/selecionados-propostas-20261018/`: `01.html` cartão compacto, `02.html` barra inferior expansível e `03.html` faixa integrada. Imagens por largura/tema e comparação no mesmo diretório.
- [x] Nome completo de HIDRATOP e CNPJ fornecidos pelo usuário usados na referência; demais nomes são demonstrativos. Removidos ordinal e contagem redundante; preservados remoção/limpar, limite50 e Escolher fontes. Desfazer vira aviso apenas após remover. Texto de preço da busca nominal pertence ao modal, sem competir com a seleção.
- [ ] Escolher alternativa e implementar o bloco na etapa Alvos. Propostas não alteram produção.

Log: 18/10/2026 —18 combinações de desenho em1440/390/320px claro/escuro, remoção/desfazer/alternância e ausência de overflow conferidos no Chromium; protótipos de HTML/CSS, sem execução externa.

## Acompanhamento multi-UF em cards — 18/10/2026

- [x] Regra final após revisão: painel auxiliar do topo removido; rede central e ficha são a apresentação vigente. Cadastro repetido dos lotes históricos aparece uma vez por alvo. Seleção com CND Estadual não injeta cadastro/etapa cadastral; fonte cadastral explicitamente selecionada continua válida. Demais seleções preservam seu contrato.25 testes focados/166 asserções; duas falhas antigas de disponibilidade do catálogo confirmadas em contraprova sem as alterações destes métodos.
- [x] Regressão observada no lote991: os cards auxiliares anteriores não consolidavam a rede central nem a ficha de resultado. `RedeOficialPresenter` agora lê todos os lotes do mesmo dono/grupo e distingue cada CND por UF; resposta parcial aponta para o lote/resultado original, autorizado individualmente. Marcas estaduais e institucionais locais preservadas. Estado agregado mantém polling até terminar todo o conjunto; resultado agrupa blocos por alvo sem sobrescrever a chave persistida da CND. Demais fontes permanecem no escopo original.

Log: 18/10/2026 — Página991 conferida por leitura local: AC/AL/ES em uma ficha.24 testes PHP/151 asserções e4 cenários Chromium1440/390px claro/escuro, sem consulta externa. Componentes com navegação lateral isolada na fixture; evidências em `assets-privados/rede-multiuf-20261018/`.

- [x] Cada UF selecionada recebe um card de processamento com marca, nome, estado e acesso ao resultado. Um estado indisponível continua visível sem link/cobrança; lote de outras fontes aparece separado. Origem da informação é o conjunto real de lotes do dono, ligado pelo grupo em `resultado_resumo`.
- [x] `CndEstadualMultiUfPresenter` alimenta render inicial e a consulta local `status?cnd_multiuf=1`. Polling próprio continua enquanto qualquer UF estiver em fila/processamento, inclusive após finalizar o lote aberto. Intervalo3s, sem fornecedor/cobrança; preserva foco, cancela respostas atrasadas/saída SPA, retoma ao voltar e trata indisponibilidade de conexão.
- [x] 16 casos PHP/78 asserções aprovados no banco exclusivo; inclui isolamento do endpoint, estados independentes, conclusão parcial e card indisponível. Seis cenários Chromium em 1440/390/320 px, claro/escuro, com Blade real e rede interceptada: estados independentes, falha/recuperação, encerramento e reinicialização aprovados. Capturas em `assets-privados/cnd-multiuf-cards-20261018/`, sem homologação fiscal.

Log: 18/10/2026 — Cards solicitados durante a revisão dos exemplos de Selecionados. Gabriel avisado por WhatsApp (conversa48/mensagem756, entrega confirmada), conforme autorização expressa, sem reenvio.

## Propostas de CND Estadual em várias UFs — 18/10/2026

- [x] Desenhadas três alternativas de preenchimento em modal: grade de UFs, estados por região e lista com busca. Usuário aprovou a grade e pediu marcas de cada UF; implementação concluída com o acervo institucional existente.
- Protótipos privados: `assets-privados/cnd-ufs-propostas-20261018/01-modal.html`, `02-modal.html`, `03-modal.html`; capturas no mesmo diretório. Dados e valores demonstrativos, sem chamadas externas ou execução real. Preço/cota por UF são proposta de apresentação, ainda dependem da regra comercial e do motor.
- Validação Chromium dos protótipos isolados em 1440/390/320 px, claro/escuro: seleção, busca, revisão, retorno, fechamento e foco. Revisão visual em desktop/celular; não equivale à integração com Blade nem à homologação das 27 origens.

Log: 18/10/2026 — Propostas solicitadas para escolher UFs dentro do fluxo padrão de consulta; arquivos privados isolados, sem alteração da interface em produção.

### Implementação aprovada

- [x] Na consulta avulsa por alvo, CND Estadual exige escolha explícita de uma/várias UFs no modal padrão. Brasões locais, nomes e siglas vêm de `MarcaCnd` e `Uf`; dados persistem no rascunho da visita. Revisão lista valor/cota e indisponibilidade por UF, com confirmação antes do débito. Monitoramento e entradas legadas conservam o contrato anterior de UF única.
- [x] `dados_pf[].cnd_estadual_ufs` valida lista não vazia, até27 UFs reais, normalizadas e deduplicadas. Escopo exclusivo da CND: as outras fontes continuam com a UF própria do alvo. `CndEstadualMultiUf` usa matriz/resolver existentes, incluindo caminho próprio de MG, janela e credenciais; UF indisponível não roda/não cobra.
- [x] Um lote por UF e outro das demais fontes, quando existirem; evita sobrescrever a mesma chave de CND no resultado do alvo. Todos ficam relacionados por `resultado_resumo.cnd_multiuf`, preservado no fechamento. Navegação do resultado filtra os lotes pela conta autenticada e mostra as UFs excluídas.
- [x] Cotação usa um único pool de franquia; execução trava a conta e confere total/saldo/cap agregados, depois chama o executor compartilhado por grupo na mesma transação de banco/fila database. Reenvio do mesmo `tab_id` recupera o conjunto. Falha posterior desfaz débitos, reservas, lotes e jobs da transação. Kit original é mantido no recorte das demais fontes; gratuidade não ganha um cap novo a cada UF.
- [x]14 testes novos/60 asserções: valor confirmado, saldo, dois alvos, duplicatas, UF inválida/indisponível, isolamento de conta, idempotência, cota, kit, fechamento e rollback real da fila database.30 regressões de marcas, MG, escopo sobre a Receita e modais aprovadas. Três falhas antigas de preço/rota de cartório foram repetidas com o controller do HEAD sem regravar a working tree.

Log: 18/10/2026 — Grade de UFs com marcas implementada; evidências integradas em `assets-privados/cnd-ufs-integrada-20261018/`. Chromium1440/390/320px claro/escuro, teclado e alternância. Dados sintéticos/rede interceptada; não homologa emissão nas27 origens, sem chamada paga.

## Edição permanente dos parâmetros — 18/10/2026

- [x] “Editar” permanece antes de “Remover” para cada fonte em “Selecionados”, na barra de preço. A revisão por alvo oferece “Editar dados”, sem depender de pendências.
- [x] O mesmo formulário é movido ao modal; nenhum clone de campos ou segundo payload. Seletor de alvo preserva valores individuais, com tipos compatíveis ao entrar por uma fonte. Fechar reconstrói a revisão e devolve foco à origem; retorno à lista aguarda a propagação do clique para não fechar imediatamente pelo detector de clique fora.
- [x] Alterações passam pelo construtor/cotação existentes; editar ou fechar nunca executa. Campos de identidade preservam os fluxos próprios de seleção/correção do cadastro.

Log: 18/10/2026 — Edição após preenchimento validada com ano2024/2025 em dois alvos, alterado para2023/2022 sem mexer no outro; acessos pela seleção e revisão, desktop/celular claro/escuro.

Verificação final:12 cenários de edição/CND e10 regressões de barras/sidebar, todos aprovados; sintaxe JS/Pint aprovados. Capturas em `assets-privados/cnd-ufs-integrada-20261018/`; `queue:restart` gracioso e quatro workers ativos conferidos em produção. Sem chamada externa/consulta paga; revisão headless, sem aparelho físico.

## Plano aprovado — consultas específicas em modal (17/10/2026)

**Pedido vigente:** CPF pelo nome, Telefone ou celular, Veículo · placa e Imóvel · matrícula devem ser resolvidos em modal, com dados, cotação e confirmação, seguindo direto ao processamento/resultado. Não exibir a etapa Fontes nesses atalhos. Pessoa ou empresa conserva Alvos → Fontes para montar consultas combinadas. Implementado em 17/10/2026 conforme registro abaixo; sem execução paga autorizada para testes.

### 1. Experiência comum aos quatro atalhos

- Abrir o modal pelo cartão correspondente da etapa Alvos; manter o desenho da opção 5 e os gates de acesso atuais. Conta sem acesso recebe explicação e destino de liberação; não abre uma consulta executável.
- Modal com título do serviço, explicação curta, campos próprios, associação ao alvo quando necessária, finalidade quando exigida, preço/condições e ação final. Mostrar somente campos aplicáveis ao serviço, com labels persistentes e erros junto ao campo.
- Fluxo: **dados → cotação → revisão/confirmar → processamento → resultado**. Dados e cotação podem ocupar o mesmo modal; não criar um wizard genérico com passos vazios. Nenhum POST de execução ao abrir, digitar, selecionar sugestão, trocar serviço ou fechar.
- Cotação autoritativa do servidor: cota, gratuidade, saldo, acordos, taxas/emolumentos, indisponibilidade e requisitos atuais. Nunca usar preço do card ou valor antigo como autorização. Trocar entrada, alvo ou serviço invalida a cotação anterior; descartar respostas assíncronas antigas.
- Ação final clara: “Consultar por R$ X”, “Solicitar por R$ X” ou equivalente para cota/gratuidade conforme a resposta real. Quando o serviço tem orçamento/depósito/etapas assistidas, representar o compromisso e o próximo estado reais; não prometer preço definitivo ou entrega imediata se o contrato não oferece isso.
- Loading, campo inválido, nada encontrado, dados incompletos, falha de cotação, saldo insuficiente, indisponibilidade e sucesso são estados explícitos. Permitir corrigir/repetir cotação sem perder os dados. Prevenir duplo envio no cliente e reutilizar/verificar a deduplicação do servidor, inclusive timeout com resposta incerta.
- Fechar antes de confirmar não executa. Preservar o rascunho durante a visita conforme as regras atuais; dados pessoais/finalidade não ganham persistência durável por conveniência. Após aceite, fechar não cancela um pedido já criado nem autoriza recriá-lo.
- Reusar fila, lote, SSE e resultado existentes para os serviços que já têm esse contrato. Não carregar a tela Fontes escondida para disparar seus eventos nem criar um segundo motor/caminho de cobrança.

### 2. CPF pelo nome

- Reaproveitar o modal nominal existente em `alvos.blade.php` / `consulta-alvos.js`, os endpoints `descobrir-nome` e `guardar-cpf`, seus tokens, finalidade, preço e proteção contra repetição. Não construir um segundo modal para a mesma descoberta.
- Nome completo e somente os complementos realmente aceitos/exigidos pelo serviço. Confirmar o preço antes de executar a descoberta.
- Mostrar processamento da descoberta e seus candidatos no fluxo apropriado do próprio modal. **Não presumir que essa busca já cria um ConsultaLote**: verificar o contrato atual; não inventar lote apenas para imitar os outros atalhos.
- Resultado com homônimos exige seleção explícita; não selecionar automaticamente o primeiro CPF nem disparar consulta investigativa adicional. Preservar cadastro do candidato e dados validados no perfil. “Consultar esta pessoa” pode encaminhar ao fluxo combinado com CPF preenchido, como ação posterior opcional.

### 3. Telefone ou celular e Veículo · placa

**Ajuste vigente solicitado em 17/10/2026 durante a implementação:** telefone não pede associação. O titular retornado com CPF/CNPJ válido e nome vira Cliente automaticamente e recebe o vínculo do resultado; quem já é Cliente é reaproveitado. As regras de escolha de associação abaixo valem para **placa/matrícula**, não para telefone. [Contrato do cadastro e fechamento](titular-automatico.md#telefone-avulso-titular-vira-cliente--17102026).

- Telefone usa o serviço atual `titular_telefone`; veículo usa `confirmacao_veicular`. Verificar os contratos no catálogo/provedor antes de mudar campos. Mostrar o nome e alcance reais: confirmação veicular não deve virar promessa de dossiê completo ou propriedade comprovada.
- Máscaras, normalização e validações compartilhadas de `CamposConsulta`; telefone com tratamento atual de DDD/DDI, placas antigas e Mercosul. Preservar permissões de fontes sensíveis, finalidade e exigências reais do servidor.
- Para placa, definir explicitamente o alvo de associação, reutilizando o contrato existente. Sem alvo escolhido, usar a empresa própria e informar isso no modal, sem sugerir titularidade do veículo.
- Se houver vários alvos selecionados na carteira, não multiplicar silenciosamente uma consulta específica por todos. Placa/matrícula pedem associação a um alvo no modal e mostram no resumo. Telefone ignora a carteira e cadastra o titular retornado. Seleção histórica de placa/matrícula pode sugerir o alvo anterior, revalidado e editável.
- Confirmar, enviar pelo executor existente e navegar diretamente para o processamento/resultado retornado. Preservar as seleções da carteira para quando o usuário voltar.

### 4. Imóvel · matrícula

**Ordem solicitada pelo usuário:** escolher o serviço ANTES da matrícula; depois permitir digitar ou selecionar uma matrícula existente na conta.

1. Escolha explícita, sem serviço pré-confirmado: **Visualização da matrícula** (`registradores_matricula`) ou **Certidão de inteiro teor** (`registradores_certidao`). Explicar em uma linha a diferença entre visualização e certidão. Trocar a opção preserva a identificação do imóvel e exige nova cotação.
   - **Todas as consultas do imóvel (Felipe, 09/12/2026):** abaixo dos rádios, links agrupados para o resto: *Mais pela
     matrícula* (certidões por tipo, monitor registral), *Encontrar imóveis de uma pessoa* (pesquisa prévia por estado com
     `?fonte=pesquisa_previa_bens`, Brasil inteiro, qualificada), *Registrar um título* (protocolo eletrônico) e *Prefeitura e
     bombeiros* (IPTU, situação fiscal e AVCB, direto às fontes com a empresa própria como alvo). Cada link usa a trava
     `habilitadaPara` da sua tela; somem quando um rádio é escolhido. Título da janela: "Consultas do imóvel". Teste: `AtalhoImovelTest`.
   - **Certidão de cadeia dominial · Beta** (`registradores_cadeia_dominial`, desde 26/11/2026, só com o portão da cadeia ligado e a rota no cache): 3º serviço do mesmo modal, com a mesma matrícula/UF/município/cartório (lista de cartórios do inteiro teor) e a finalidade declarada ao cartório. **Não passa pela cotação/executor**: o botão vira "Pedir orçamento ao cartório" e envia o pedido R$ 0 a `POST /app/consultas/cadeia-dominial` (JSON), que leva à tela de aprovação do orçamento. Sem associação a alvo: o pedido fica na empresa própria, como na tela da cadeia. Contrato: `docs/provedores/onr/cadeia-dominial.md`.
2. Após escolher, revelar campo “Número da matrícula ou CNM”, conforme formatos suportados, e lista inicial limitada das matrículas disponíveis na conta. A lista aparece mesmo sem termo; digitar filtra os itens. Manter sempre a alternativa “Informar outra matrícula”.
3. Dois blocos: **Já consultadas** (parâmetros efetivamente usados nas consultas de matrícula) e **Encontradas em consultas** (bens com matrícula encontrados no acervo autorizado). “Existentes” não significa uma busca em todas as contas nem acesso remoto a cartórios.
4. Cada linha apresenta matrícula/CNM, cartório, município/UF, origem do item e, quando disponíveis, data e alvo associado. Dados desconhecidos aparecem como pendência, sem preencher cartório por suposição. Número igual em cartórios diferentes são opções distintas.
5. Selecionar preenche somente dados conhecidos; completar UF, município e cartório pelos seletores/catálogos existentes, com suas dependências e validações. Alterar município/UF invalida cartório incompatível. Escolher serviço não pode ser sobrescrito pela fonte da consulta histórica (ex.: selecionar histórico de visualização depois de escolher inteiro teor continua inteiro teor).
6. Distinguir **Selecionar esta matrícula para novo pedido** de **Abrir documento/resultado existente**. Abrir não cobra nem reconsulta e só aparece quando há recurso acessível. Documento ausente, excluído ou ainda em emissão tem estado próprio; não prometer download só porque existe histórico. Preservar rotas privadas e autorização do comprovante.
7. Rever imóvel, serviço, associação, finalidade/requisitos, valor e condições; confirmar uma única vez e seguir ao processamento/pedido assistido/resultado que o motor retornar. Depósito, emissão assíncrona, pendências e prazos de cartório mantêm o comportamento contratual atual.

### 5. Lista de matrículas — contrato de dados e autorização

- Hoje `HistoricoPorIdentificador::buscar()` / `encontrados()` exigem termo classificado, usam igualdade normalizada e limitam os resultados. **Não oferecem a listagem inicial vazia nem a busca incremental solicitada.** Criar uma operação de leitura específica ou uma extensão explicitamente tipada para matrícula, sem alterar silenciosamente a semântica dos outros identificadores.
- Reutilizar consultas/normalizadores existentes, com escopo efetivo de dono da conta, permissões do ator, vínculos e retenção do histórico/bens. Auditar ambos os caminhos: não presumir que um filtro de `user_id` isolado resolve contas compartilhadas.
- Retornar páginas limitadas (sugestão: 10 itens por bloco), ordenadas por recência, com “Carregar mais”. Busca com debounce, cancelamento/descarte de respostas antigas e limite de tamanho do termo. Número/CNM normalizado; se aceitar prefixo, deixar isso explícito e priorizar igualdade exata. Nunca carregar todo o acervo no HTML.
- Identidade combina matrícula/CNM e identificação do cartório/localidade. Não deduplicar registros incompletos ou homônimos por número sozinho. Quando a identidade completa coincidir nos dois blocos, preferir Já consultadas e preservar indicação de procedência; não perder vínculo útil com o alvo.
- Resposta fornece IDs/referências autorizadas, identificação, origem, data, campos de preenchimento e ações disponíveis. Servidor revalida qualquer referência recebida para preenchimento, abertura e execução; não confiar nos dados editáveis do navegador como prova de ownership.
- `bens_encontrados` não equivale a documento adquirido nem prova de titularidade. Não incluir silenciosamente nós de grafo, PDFs enviados ou outros acervos sem contrato de identificação existente. Conferir schema/model antes de ampliar fontes locais.
- Consultar a lista é leitura local, sem fornecedor pago. Paginação e filtros não podem gerar descoberta externa, emissão, solver ou orçamento pago sem o consentimento que o contrato exigir.

### 6. Organização técnica e arquivos para começar

- Seguir orientação/verificação de `AGENTS.md` e `docs/README.md`. Ler este documento, `historico-por-identificador.md`, design system, schema e entradas dos provedores/origens envolvidos; para ONR começar pelo README e contratos de visualização/inteiro teor. Verificar rotas no container e conferir artefatos antes de implementar.
- UI: `resources/views/autenticado/consulta/alvos.blade.php`, partials nominais existentes, `public/js/consulta-alvos.js`, `public/js/campos-consulta.js`, CSS de Alvos/categorias e suporte de modal do sistema.
- Reuso de execução: em `public/js/consulta-fontes.js`, mapear construtor de payload, cotação, `seguirAtalho`, `atalhoPendente`, confirmações e envio; no controller, verificar endpoints de custo/execução e destinos retornados. Extrair apenas a lógica compartilhada necessária para um módulo reutilizável, mantendo seletores de UI separados.
- Backend nominal/histórico: `ConsultaAlvosController`, `HistoricoPorIdentificador`, `ConsultaResultado`, `BemEncontrado`, escopo de conta/retencão e autorização de comprovantes. Lista nova é leitura; não exige tabela nova. Nenhuma migration nova.
- Reaproveitar serviços atuais do servidor para montar e validar pedido. Se houver necessidade real de endpoint adaptador, ele recebe serviço de uma allowlist e delega ao mesmo domínio; não duplicar cálculo, débito, estorno ou política de fornecedor.
- Implementar abertura/restauração/cleanup SPA sem listeners duplicados. Modal acessível com título, foco inicial apropriado, contenção e retorno de foco, Escape antes do envio, rolagem interna e CTA visível. Inter e tokens de tema; no celular campos ≥16 px e áreas de toque ≥44 px.

### 7. Sequência de implementação e aceite

- [x] Mapear contratos atuais e proteger cotação/execução com testes; retorno nominal permanece distinto de lote.
- [x] Listagem/busca local de matrículas com autorização, retenção, paginação, identidade e estados de documento; contas compartilhadas e acesso indevido testados.
- [x] Modal de telefone/placa com confirmação e destino direto no executor existente.
- [x] Matrícula: escolha de serviço → lista/busca/manual → preenchimento → cotação/condições → confirmação → destino; abertura gratuita separada.
- [x] Reusar o modal nominal, sem duplicação: homônimos, tokens, finalidade, preço e proteção contra repetição preservados e verificados.
- [x] Pessoa ou empresa mantém Alvos → Fontes; deep links antigos e demais modos do catálogo conservados.
- [x] Cotação invalidada ao editar, escolha de serviço preservada, duplo clique e envio incerto protegidos, associação explícita para vários alvos e gates independentes da UI.
- [x] Acervo vazio/prefixo/CNM, cartórios distintos, incompletos, repetição entre blocos, conta/membro/ator, retenção e estados de documento cobertos sem chamada paga.
- [x] Chromium com Blade/JS reais em 1440/1024/390/320 px claro/escuro, foco, Escape/retorno, rolagem, seleção, cotação/erros e recuperação; limites abaixo.
- [x] README, contrato do histórico, checklist e uma linha do backlog atualizados; capturas privadas e limites registrados. Contratos e ledgers de provedor sem mudança.

Log: 17/10/2026 — Plano solicitado para implementação dos quatro atalhos em modal, com matrícula existente/descoberta após escolha do serviço, confirmação e passagem direta ao processamento; trabalho ainda pendente.

## Lista de matrículas em cartões — 17/10/2026

- [x] Usuário aprovou a **opção 2: Cartões expansíveis**, com ajuste posterior para dar mais destaque à digitação de matrícula nova. Referência privada: `assets-privados/matriculas-propostas-20261017/02-cartoes-expansiveis.png`.
- [x] **Simplificação posterior solicitada pelo usuário:** removidos os botões Informar nova matrícula/Usar matrícula da conta e a busca duplicada. Após escolher visualização/inteiro teor, o campo único **Número da matrícula ou CNM** aparece destacado, com foco imediato; digitar filtra pelo início do número/CNM o acervo abaixo. O preenchimento permanece acessível quando a lista está vazia ou falha. A lista é recolhível sem esconder o campo.
- [x] **Formulário compacto:** acervo começa fechado, com chevron SVG sem preenchimento em lugar do triângulo nativo. Acesso em faixa azul suave, ícone de documento, título “Matrículas da conta”, apoio “Já consultadas ou encontradas” e ação “Ver lista”/“Ocultar”, com respiro ampliado e adaptação ao celular. Campo de 50 px e orientação explícita para preencher UF/município/cartório; resultados da busca não expandem o acervo nem aumentam o modal ao digitar. Abrir por clique/Enter continua disponível. Capturas em `assets-privados/matricula-formulario-20261017/` e `assets-privados/matricula-lista-acesso-20261017/`; regressão Chromium 1440/1024/390/320 px claro/escuro confere UF visível, altura estável, ícone e teclado.
- [x] Cartões mostram identidade, cartório/localidade e situação. Expansão independente da seleção apresenta associação/data/origem e ações de abertura existentes. Referência encontrada não oferece documento ausente, e emissão/exclusão mantêm seu estado. Sem seleção automática ou inferência de propriedade. Todos os valores vêm do endpoint local existente.
- [x] Filtros Todas/Já consultadas/Encontradas e paginação conservam a identidade por referência; carregar mais não duplica o mesmo registro. Busca e filtro que removem a opção selecionada limpam a seleção. Radios suportam setas/espaço sem reconstruir os elementos focados. Escolher serviço mantém a identificação e invalida a cotação anterior.
- [x] Selecionar/expandir/buscar/paginar/abrir não executa nem cota. Cartão preenche o mesmo campo e os dados conhecidos, sem etapa Continuar; completar UF/município/cartório e associação precede Conferir valor. Editar o número depois de selecionar limpa as sugestões do cartório anterior. A paginação usa o termo original da lista, mesmo após o preenchimento por cartão. Abertura do documento com `preview=1` permanece local e gratuita; o pedido novo segue o mesmo token, confirmação e executor.
- [x] Verificação em `tests/Frontend/consulta-especifica.test.mjs`: 1440/1024/390/320 px, claro/escuro, com Blade/shell/scripts reais e dados sintéticos. Cobre destaque da nova entrada, foco, cartões/radios, filtros, paginação/deduplicação, busca vazia, falha da lista, documento gratuito em outra aba, referência incompleta e cotação de matrícula digitada, além das regressões de telefone/placa/nome/envio incerto. Sintaxe JS e teste compartilhado de máscaras aprovados.

Revisão visual: contraste, bordas, foco, alternância de tema, rolagem e rodapé em desktop/celular; capturas em `assets-privados/matriculas-cartoes-20261017/`. Transporte interceptado, sem consulta paga, mudança no provedor/cobrança ou homologação com conta real. CSS/JS públicos e Blade dispensam build Vite.

Simplificação: `tests/Frontend/consulta-especifica.test.mjs` verifica campo único destacado/focado, ausência dos dois botões e da busca duplicada, digitação, seleção, filtros, paginação, abertura gratuita, dependências e cotação em 1440/1024/390/320 px claro/escuro. Capturas em `assets-privados/matricula-simples-20261017/`; renderização real com dados sintéticos e transporte interceptado, sem chamadas pagas.

Log: 17/10/2026 — Opção 2 implementada, incorporando o pedido de destaque para matrícula nova; lista e formulário separados sem mudar o motor de consultas.

Log: 17/10/2026 — Removida a escolha prévia nova/existente a pedido do usuário: campo único acima dos cartões, preenchimento direto e confirmação de valor preservada.

Log: 17/10/2026 — Formulário compacto em primeiro plano, sugestões recolhidas ao iniciar e seta de traço; tamanho estável ao digitar e revisão visual nos dois temas, sem gasto.

## Implementação dos modais — 17/10/2026

- [x] Modais, acervo paginado, confirmação de preço e recuperação integrados; telefone sem associação prévia, com titular salvo como Cliente. Backend e visual verificados sem gasto.

- `consulta-especifica.js`, `consulta-especifica.css` e `_modal-especifica.blade.php` implementam os três atalhos na etapa Alvos, sem carregar Fontes. Modal nativo contém foco/Escape, corpo rolável e ação persistente; seleção de matrícula destaca/expande o cartão e preenche o campo único e dados conhecidos; a cotação posiciona a revisão na área visível. Identidade/finalidade ficam em memória durante a visita, sem novo rascunho durável de dados pessoais. O modal nominal existente já atendia ao contrato; foi preservado e testado com dois homônimos sem escolha automática.
- `ConsultaEspecificaController` limita a uma fonte permitida/um alvo autorizado. Telefone não aceita escolha de associação: usa referência provisória interna e, no fechamento, `ConcluirTelefoneDireto` salva o titular como Cliente com a ficha retornada e associa o resultado ao documento dele. Cota via `ConsultaController::precoCartorio` (quando aplicável, incluindo caixa/prazo) e `calcularCustoFontes`; executa via `executarFontes` e `ExecutarLoteAvulsoService`. O motor recusa total diferente do confirmado **antes de debitar/reservar/criar lote**, inclusive quando muda a cota. Não há novo algoritmo de preço/débito/estorno nem tabela/migration.
- Token opaco de cotação preso a conta/ator, payload guardado no servidor e prazo de 10 minutos. Confirmação usa lock e grava envio antes de chamar o motor. Reenvio recupera resposta/lote pelo mesmo `tab_id`; estado incerto bloqueia outro débito. Durante envio, campos/fechar ficam desabilitados. Na aba, só o token opaco pendente é persistido para recuperar após reload; não se guarda o payload pessoal no navegador. Falha sem lote e sem resultado conciliável exige verificação operacional, sem reexecução automática.
- `MatriculasDaConta` fornece a lista local paginada, identidade/procedência, estados do arquivo e links privados. [Contrato detalhado](historico-por-identificador.md#lista-de-matrículas-nos-modais--17102026). Abrir documento/resultado é GET e não chama o executor. Município/UF invalidam seletores dependentes, e grafia do município do histórico é reconciliada com o catálogo atual. Escolher visualização/inteiro teor nunca depende da fonte histórica.
- **131 testes/573 asserções aprovados**: `ConsultaEspecificaTest` (15), `ConsultaPorAlvoTest`, `ConsultaAlvosTourEChipsTest`, `HistoricoPorIdentificadorTest`, `EncontradoEmConsultasTest`, `TelefoneDiretoClienteTest` (11), `TitularAutomaticoTest` e `GuardarTitularDescobertoTest`, no banco exclusivo `oficialdata_test_especificas_20261017`. Transporte externo impedido/fake. Testes dos serviços reais provam que preço divergente não debita/reserva/cria lote e que a mudança do vínculo telefônico ocorre depois do estorno da referência provisória.
- `tests/Frontend/consulta-especifica.test.mjs`: Blade/shell/JS reais, conta sintética e rede interceptada, nas quatro larguras × dois temas. Conferidos máscara, associação única/múltipla, erro/repetição de cotação, invalidação de preço, dupla confirmação, serviço histórico preservado, paginação, dependências do cartório, Escape/foco e recuperação do mesmo token após perda de resposta. Capturas revisadas em `assets-privados/consulta-especifica-20261017/`. Não é sessão autenticada de produção nem homologação paga; nenhum pedido foi enviado a provedor.
- Regressão visual `consulta-categorias.test.mjs` também aprovada nas quatro larguras × dois temas: carteira, teclado, limpar/desfazer, F5, Alvos → Fontes, categorias, três abas, kits/planos, cotação, SPA e Monitoramento. Telefone sem seletor de associação, confirmação com cadastro automático, alternância de tema, foco contido, resposta atrasada descartada e recuperação após 429 conferidos no teste específico. Cache de rotas atualizado e workers reciclados para carregar o novo fechamento.
- Ampliação `LoteReservaFranquiaTest`: 6 falhas nas expectativas de cota/preço/reserva em nove casos, **reproduzidas sem o guard novo**, carregando a versão anterior do serviço em memória por bootstrap temporário de teste, sem regravar a árvore. Nenhum caso fornece `total_confirmado`; 3 passam e as mesmas 6 falham nas duas versões. Essa suíte não está verde neste estado compartilhado; regras comerciais não foram alteradas para acomodá-la. As cinco suítes principais acima passaram. Pint dos sete arquivos PHP verificados aprovado.

Log: 17/10/2026 — Modais e acervo local entregues com cotação/execução compartilhadas, abertura gratuita e proteção contra preço alterado/envio incerto; validação e limites descritos acima, sem gasto.

## Plano de implementação — opção 5, Catálogo por categorias (17/10/2026)

**Decisão do usuário:** “até que gostei dessa 5, só precisa deixar o campo para inserir o texto na etapa 1 um pouco maior e destacado”. Implementar as duas etapas seguindo a opção 5, com esse ajuste no campo principal. Implementado em 17/10/2026, com validação descrita abaixo. O resultado Mesa Editorial permanece fora deste escopo.

### Referências visuais e ponto de partida

- Pasta absoluta: `/var/www/html/assets-privados/propostas-redesign-consultas-20261017/`.
- Comparação: `imagens/05-catalogo-por-categorias__00-comparacao__desktop__claro.png`.
- Capturas individuais: `imagens/05-catalogo-por-categorias__{10-etapa-1-alvos,20-etapa-2-fontes}__{desktop,celular}__{claro,escuro}.png` (expandir as alternativas).
- Protótipos: `prototipos/05-catalogo-etapa-1.html`, `prototipos/05-catalogo-etapa-2.html` e `prototipos/styles.css`; fonte local e conceitos em `arquivos/`.
- Os PNGs retratam o protótipo ANTES do aumento solicitado. Abrir as imagens e os HTMLs antes de editar. Dados, preços, cotas e fontes ilustrativos não são conteúdo de produção. Os diálogos demonstrativos dos HTMLs não implementam os fluxos reais.
- Conferido no disco em 17/10: existem `alvos.blade.php`, `fontes.blade.php`, `_catalogo-fontes.blade.php`, `_topo-consulta-alvo.blade.php`, `consulta-alvos.css`, `consulta-alvos.js`, `consulta-fontes.js` e `ConsultaPorAlvoTest.php`. `routes/web.php` declara `/consultas` e `/app/consultas`; confirmar também com `artisan route:list` no container ao iniciar a implementação. Esta preparação não executou validação de runtime.

### Etapa 1 — Alvos

1. Reproduzir a composição da opção 5: título central no desktop, opções de entrada em cartões horizontais, busca principal abaixo, informação de plano, carteira em cartões por pessoa/empresa e barra inferior de seleção/avanço. No celular, adotar a organização responsiva da referência, com leitura e controles confortáveis.
2. **Ajuste pedido:** tornar o campo principal de CPF/CNPJ/nome (`#ca-campo`, dentro de `#ca-busca-principal`) o elemento de entrada mais evidente. Como ponto inicial de implementação, usar altura de 60–64 px no desktop e pelo menos 56 px no celular; texto de 18 px desktop e 16 px mobile, padding lateral de 18–20 px e largura de aproximadamente 1000 px no desktop, limitada a 100% do espaço disponível. Estes números são proposta técnica, não medidas exigidas pelo usuário; ajustar após comparação visual.
3. Destacar o campo com superfície própria, borda azul perceptível e foco com anel visível, usando os tokens dos dois temas. O destaque deve existir mesmo sem foco, sem parecer erro. Manter label persistente, ícone, sugestões e área de resultado legíveis; não confundir o campo principal com o filtro secundário da carteira. Evitar transformar o ajuste em um banner alto que empurre toda a carteira para baixo.
4. Manter Buscar ou adicionar / Colar lista próximos e acima da entrada. O modo de lista conserva textarea e validações; matrícula, telefone e placa mantêm os campos e comportamentos próprios. Aplicar hierarquia consistente ao trocar o modo sem mudar a semântica de input para textarea.
5. Carteira continua mostrando cada alvo com nome, documento, localização e motivo individual quando disponíveis. “Pedem atenção” permanece um segmento com pessoas/empresas reais, mesmo que apresentado em cartões; não substituir por cards agregados de contagem. Seleção, remoção, Ver selecionados, Desfazer e Escolher fontes seguem funcionais.

### Etapa 2 — Fontes

1. Reproduzir os alvos no topo, informação de plano, navegação por assunto à esquerda no desktop, busca e alternância Todas as fontes / Kits prontos / Meus planos, grade de fontes e barra inferior com total e ação. No celular, categorias em faixa acessível e cards em coluna, como na proposta.
2. Usar categorias, fontes, disponibilidade, compatibilidade e opções reais já fornecidas pelo catálogo. Não fixar o recorte de seis fontes do desenho, inventar categorias comerciais ou unir/remover fontes. Busca, seleção, detalhes, coberturas, kits e planos salvos devem preservar o contrato existente.
3. Preservar a classificação Ordinária/Extraordinária e o rótulo “Incluso” implementados em 17/10, mesmo onde o mockup usa “Dentro da cota”. Cotas, preços, emolumentos, dados pendentes e confirmações vêm do servidor. Resumo e valor não podem ficar ocultos ou sobrepostos pela barra.

### Integração e invariantes

- Começar por `AGENTS.md`, `docs/README.md` e `docs/plataforma/design-system/README.md`; inspecionar diffs atuais. A árvore é compartilhada e de produção: editar por trecho e preservar trabalho de outras sessões.
- Pontos principais: `resources/views/autenticado/consulta/alvos.blade.php`, `public/css/consulta-alvos.css`, `public/js/consulta-alvos.js`, `resources/views/autenticado/consulta/fontes.blade.php`, suas partials de catálogo/topo e `public/js/consulta-fontes.js`. Localizar os estilos reais de Fontes antes de editar; CSS do protótipo é referência, não stylesheet global a copiar integralmente.
- Preservar IDs, eventos, `data-*`, inicialização/restauração SPA e contratos de modais. A partial de catálogo também atende outros fluxos: limitar o novo layout ao fluxo por alvo e verificar que Contratar monitoramento continua íntegro.
- Preservar máscaras, autocomplete/teclado, limite de alvos, colagem/deduplicação, descoberta nominal com finalidade/preço, criação na carteira, gates de telefone/placa, matrícula e seu tipo de serviço, rascunhos e passagem dos parâmetros entre etapas. Nenhuma consulta paga deve acontecer por abrir tela, trocar categoria ou selecionar card.
- Preservar shell real, sidebar/topbar, destinos existentes e “Suas consultas”; a navegação ilustrada no mockup não autoriza refazer o shell. Manter a tela de resultado e PDFs fora desta refatoração.
- Inter, corpo 16 px e apoio mínimo 14 px; badges com background hex inline. Não criar migrations nem alterar cobrança, provedores ou catálogo para adaptar o desenho.

### Sequência e aceite

- [x] Conferir referências, rotas em runtime, seletores e dependências atuais; registrar qualquer divergência relevante antes de adaptar a estrutura.
- [x] Implementar composição da etapa 1 e campo maior/destacado; conservar todos os modos e estados.
- [x] Implementar composição da etapa 2 e navegação por categorias, integrada ao catálogo real.
- [x] Verificar seleção → avanço → retorno → atualização da página, com rascunhos, remoção/desfazer, dados complementares, cotação e confirmação preservados.
- [x] Rodar testes pertinentes, começando por `tests/Feature/Consulta/ConsultaPorAlvoTest.php` no container de testes; incluir regressões existentes de coberturas/campos e dos comportamentos alterados. Não executar fixtures contra banco de produção nem consultas pagas para validar layout.
- [x] Revisar no navegador em 1440, 1024, 390 e 320 px, claro e escuro: campo principal perceptivelmente maior que na referência, contraste, estados vazio/preenchido/carregando/erro/desabilitado, foco/hover, teclado, sugestões, modais, alternância de tema, nomes longos, listas grandes, barra inferior e ausência de overflow. Confirmar que a alternância de tema e navegação SPA preservam o estado.
- [x] Gerar capturas comparáveis das duas etapas em `assets-privados/`, com nomes iniciados por `05-`; comparar com a referência e relatar limitações de validação. HTML sintético sozinho não comprova integração com Blade/JS reais.
- [x] Atualizar este plano, README da feature e linha do backlog no mesmo commit dos próprios hunks. Implementação e evidências registradas nesta entrega.

Log: 17/10/2026 — Opção 5 escolhida como direção para Alvos/Fontes; pedido de campo principal maior e destacado registrado com referências preservadas e roteiro para o próximo agente.

### Implementação e verificação — 17/10/2026

- Alvos segue a composição aprovada: título central, cinco tipos de entrada em cartões, campo destacado de 64 px no desktop/60 px no celular (input de 60/56 px), carteira em cartões e selecionados pela barra inferior. No celular, Pessoa ou empresa ocupa a primeira linha e os demais tipos ficam em duas colunas. Nome e motivo permanecem individuais; remoção do último alvo conserva Desfazer.
- Fontes usa as categorias reais à esquerda acima de 1000 px, faixa rolável abaixo disso e grade de três/duas/uma colunas. Todas as fontes, Kits prontos e Meus planos compartilham a seleção; salvar abre Meus planos e atualiza a contagem. Seu conjunto, condição do plano/cotas do componente compartilhado e valor autoritativo continuam visíveis. Incluso permanece no preço do card; Ordinária/Extraordinária mora no tooltip do nome desde 12/11/2026.
- Estilos próprios em `public/css/consulta-catalogo-categorias.css`, limitados ao fluxo por alvo; menu de categorias em `_catalogo-categorias.blade.php` e faixa de plano em `_plano-consulta-alvo.blade.php`. Monitoramento conserva os filtros recolhidos e as duas abas anteriores. CSS/JS públicos e Blade dispensam build Vite.
- `artisan route:list --path=consultas` confirmou as rotas. Em banco exclusivo `oficialdata_test_categorias_20261017`, **72 testes principais de Alvos/tour/handoff aprovados**. Ampliação para catálogo, monitoramento e cobertura: **135 de 139 testes aprovados**. Quatro falhas fora dos trechos alterados: cobrança com saldo de teste insuficiente (`ContratarNaConsultaTest`), expectativa R$ 1,00 versus R$ 4,90 (`AvisoCoberturaAntesDaCompraTest`), expectativa de accordion fiscal na sidebar e resposta BCB Positiva versus Negativa (`ConsultaAvulsaFontesTest`). Não se alteraram preços, sidebar ou conectores para acomodar essas expectativas. A flag `CONSULTA_ALVO_PUBLICO=false` foi fixada apenas na configuração temporária dos testes legados.
- `tests/Frontend/consulta-categorias.test.mjs` usa **Blade, shell, catálogo e scripts reais**, conta sintética e transporte interceptado: 1440/1024/390/320 px, claro/escuro, sem overflow ou erro JS. Seleção por teclado, Pedem atenção por alvo, limpar/desfazer, F5, ida/retorno, restauração SPA, categorias, três abas, salvar plano, cotação com falha/retry, confirmação de R$ 60 e Monitoramento verificados sem enviar execução. Revisão adicional mobile de sugestões, matrícula, bloqueio de telefone e modal nominal. Quatro testes de máscaras/datas e Pint da fixture aprovados.
- Capturas comparáveis: `/var/www/html/assets-privados/consulta-categorias-20261017/05-{alvos,fontes}-{1440,1024,390,320}-{light,dark}.png`. Comparação visual com a proposta confirmou a hierarquia, o campo ampliado e os temas. Limite: revisão com dados sintéticos e rede interceptada; não é homologação de provedores nem execução paga em conta real.

Log: 17/10/2026 — Opção 5 implementada nas duas etapas; campo ampliado, carteira em cartões, categorias responsivas, plano/cotas reais, planos salvos e rascunhos verificados. Evidências e falhas da ampliação registradas acima.

### Revisão de densidade e barras — 17/10/2026

- [x] Topo de Alvos com margens menores e tipos de entrada de no mínimo 44 px, horizontais dentro dos cartões; campo conserva input de 60 px desktop/56 px celular. Placeholder curto “Digite CPF, CNPJ ou nome”; explicações continuam abaixo. Em 390 px, o topo do input passou de **759,5 para 604,5 px** (155 px acima); desktop 1440 px, de 581,5 para 487,5 px.
- [x] Busca de Fontes ocupa a linha inteira no celular; filtros e contagem ficam abaixo. Em 390 px, largura de **223,9 para 362 px**. Nome completo, descrição e preço/seleção vêm antes da faixa de categoria, classificação, disponibilidade, documentos e restrições; preservados os nós reais de checkbox, tooltips e botões de cobertura. Arranjo progressivo restrito ao fluxo por alvo.
- [x] Título acompanha a categoria e número de fontes correspondentes aos filtros, antes da paginação. Apoio distingue total do catálogo na categoria de fontes compatíveis com os alvos; contagens das categorias respeitam também busca/esfera. Nenhum total foi fixado no frontend.
- [x] Aviso discreto descreve os tipos de **alvos**, com número real de fontes exclusivas que não se aplicam. “Adicionar pessoa/empresa” retorna à etapa Alvos, conservando a seleção de fontes. Compatibilidade, disponibilidade, preços, cota e filtros operacionais continuam com as regras anteriores.
- [x] Removida a síntese duplicada “Seu conjunto” na lateral; salvar plano permanece disponível. Barra concentra total e quantidades. Revisão completa por alvo e informações de cobrança começam recolhidas em expansão própria; “Ver detalhes do valor” abre essa expansão. Confirmação e dados obrigatórios conservados.
- [x] `consulta-barra.js` mede a altura efetiva do rodapé com `ResizeObserver`, reserva espaço de rolagem e reposiciona foco encoberto. Funciona nas duas etapas e limpa observadores ao sair por SPA. “Ver selecionados” dimensionado pelo espaço real acima da barra, com rolagem interna, Tab/Shift+Tab, Escape e retorno do foco.
- Validação: **72 testes principais/317 asserções**, quatro testes de máscaras/datas e sintaxe JS aprovados. Regressão Chromium existente verifica carteira, teclado, limpar/desfazer, matrícula, bloqueios, planos, cotação/falha/retry, confirmação, F5, SPA e Monitoramento. `tests/Frontend/consulta-categorias-revisao.test.mjs` confere os oito ajustes em 1440/1024/390/320 px nos dois temas, incluindo capturas de viewport no início, meio e fim da rolagem, cartão inteiro acima da barra, expansão, painel de selecionados e seleção mista. Captura completa isoladamente não foi usada como prova de sobreposição.
- Evidências comparáveis de antes/depois em 1440 e 390 px, claro/escuro: `/var/www/html/assets-privados/consulta-ajustes-20261017/{antes,depois}/`. Capturas adicionais em 1024/320 px. Renderização real de Blade/shell/catálogo/JS com conta e alvos sintéticos, transporte interceptado e chamadas externas bloqueadas; **não é sessão autenticada ao vivo nem smoke de provedores**. Sem consulta paga, build Vite ou mudança de regra comercial.

Log: 17/10/2026 — Oito ajustes de densidade, categorias, contagens, resumos e barras implementados; comparação antes/depois e navegação por teclado documentadas acima.

### Correção das abas e topo mobile de Fontes — 17/10/2026

- [x] Contêiner `.ca-modos` sem arredondamento nem recorte de overflow: o canto do botão “Buscar ou adicionar” e seu foco ficam inteiros. Os botões mantêm borda própria e toque mínimo de 44 px.
- [x] Relação de alvos em `<details>` nativo, recolhida inicialmente até 640 px e aberta no desktop. Contagem permanece no cabeçalho; Ver alvos/Ocultar e Editar alvos sempre acessíveis. Expandir permite ler nomes/documentos e remover alvos. Título, plano, categorias e abas mobile usam menos espaço; busca precede o aviso de compatibilidade. Em 390 px, topo do campo de **1073,8 para 673,8 px**, com as mesmas duas empresas e viewport de 844 px.
- [x] Separador “·” entre categoria e Ordinária/Extraordinária. Barra usa **Selecionados (N)** e **Detalhes do valor**, sem quebra nos links em 320 px; comportamentos anteriores preservados.
- Chromium em 1440/390/320 px, claro/escuro, com renderização Blade/shell/catálogo/JS reais e transporte interceptado: abas, foco, troca de modo, expansão por Enter, contagem, edição, ausência de overflow, seleção, separador e links em uma linha. Evidências em `/var/www/html/assets-privados/consulta-topo-20261017/depois/`; comparação anterior em `../consulta-ajustes-20261017/depois/`. Dados sintéticos, sem sessão autenticada de produção ou execução paga. CSS/JS servidos diretamente; sem build Vite.

Log: 17/10/2026 — Recorte esquerdo das abas corrigido e três polimentos adicionais aplicados ao topo, selos e barra de Fontes.

Entrada da consulta avulsa: **alvo primeiro, consultas depois**, aberta a todos desde
2026-09-30. `/app/consultas` sem parâmetros encaminha para `/consultas`;
o catálogo é a segunda etapa. O escopo de piloto abaixo registra a implementação inicial.

- [x] Topo vigente (11/10/2026): trilha Alvos/Fontes à esquerda e um único botão “Suas consultas” à direita, abrindo `/app/consulta/historico` via SPA. O grupo Saldo/Histórico/Monitoramento foi substituído nas duas etapas. Texto permanece visível no celular, fonte de 14 px e área de toque de 44 px; saldo e monitoramento seguem nos destinos próprios do app.

## Por que (medido em 2026-09-25, lotes de tela, sem o user 1 e sem o admin 562)

| Medida | Valor |
|---|---|
| Lotes com 1 alvo | 78 de 96 (81%) |
| Lotes com 1 fonte | 36 de 79 (46%) |
| Execuções `nao_aplicavel` | 42 de 780 (5%), 19 lotes, 6 contas |
| …delas por dado ou cobertura do ALVO | 36 (município/UF ausente, data de abertura, cidade fora do provedor, RG) |

Com o alvo conhecido antes, a etapa 2 filtra o catálogo e pede o dado que falta no cartão, em vez
de o cliente descobrir no resultado. A seleção fica em rascunho na aba por até 24 horas de inatividade; isso não mede abandono
na etapa 2, que segue sem instrumentação.

## Escopo desta entrega (piloto F1)

- Rota `GET /app/consultas` sem `fluxo=alvos` (até 25/11/2026 era `GET /consultas`, que hoje redireciona
  com a query), gate `App\Support\ConsultaPorAlvo::liberada()`:
  `config('consulta_alvo.publico')` (`CONSULTA_ALVO_PUBLICO`, default `false`) **ou** ator admin.
  Mesmo desenho de `App\Support\BuscaBens` — lê o **ator**, nunca o dono da conta.
  Quem não passa é redirecionado para `/app/consultas`.
- [x] Descoberta nominal na etapa 1: `POST /app/consultas/alvos/descobrir-nome` usa o motor já existente de descoberta com namespace `consultas`; resposta guardada por 24 h. `POST /app/consultas/alvos/guardar-cpf` aceita somente token preso à conta/ator e CPF retornado, usa nome/finalidade do servidor e o cadastro compartilhado como Cliente; nascimento validado pelo helper civil e persistido no perfil PF. Na entrada da etapa Fontes, identidade durável segue no `data-prefill` por referência ou documento; o JavaScript preserva `dadosPf` recebido, evitando pedir novamente nascimento/filiação já conhecidos. Fechar/reabrir o modal conserva os candidatos na página; reenvio da mesma solicitação não cobra de novo.
- Tela da etapa 1: campo único (CNPJ/CPF/nome), colar lista, carteira (**pedem atenção** ·
  clientes · participantes · grupos) e a **Relação de alvos**.
- **"Pedem atenção" é segmento da carteira, não painel de cards.** Cada alvo aparece com o motivo
  escrito embaixo do nome ("CNDT saiu positiva em 02/09/2026", "CND Federal vence em 3 dias"),
  do mais urgente ao nunca consultado. A primeira versão eram 3 cards com número e "Adicionar os
  N": o usuário punha na relação quem não via, por um motivo que não sabia. Não voltar aos cards.
  Apontamento traz também o que "positiva" quer dizer naquela certidão
  (`AtalhosCarteira::significadoPositiva`) e "Ver o resultado" (lote, em aba nova para não perder
  a relação). Nos segmentos Clientes/Participantes o selo de risco vem com `alerta_motivo_curto`
  escrito embaixo do nome — no celular não existe hover.
- **Handoff**: "Escolher fontes" leva para `/app/consultas?fluxo=alvos&alvo=cliente:1,participante:2`
  (máx. 50 refs, ownership conferido). O parâmetro mantém o modo por alvo
  apenas para atores liberados no piloto. Desde 2026-09-27 são duas etapas: Alvos → Fontes. Dados complementares, finalidade e preço ficam na própria página de fontes; a carteira não precisa ser selecionada novamente. Cobrança, motor e lote seguem o
  caminho de hoje — o piloto não cria endpoint que cobra.
- Endpoints novos, **somente leitura e sem custo**: `GET /app/consultas/alvos/atalhos` e
  `POST /app/consultas/alvos/previa` (ficha pública grátis, `FichaCadastralPublica`).
- Reaproveitados sem alteração: `nova.alvo.resolver`, `nova.alvo.resolver-lote`,
  `nova.participantes`, `nova.clientes`, `nova.participantes.grupo`.

Fora do escopo: filtro territorial do catálogo por `aplicavelPara()`, relatório
na etapa 2 e planilha `.xlsx` (sem aba enquanto não estiver disponível).

## Virada

1. ~~Piloto: só admin (flag desligada).~~
2. ✅ **Aberto em 2026-09-30:** `CONSULTA_ALVO_PUBLICO=true` no `.env` + `config:cache` + `queue:restart`.
   **As entradas seguem a MESMA flag** (`ConsultaPorAlvo::entrada()`): item "Consulta" da sidebar e
   "Nova consulta" do Ctrl+K levam a `/consultas`; o Ctrl+K ganha "Catálogo de consultas"
   (`/app/consultas`, que também nomeia a etapa de fontes na trilha do topo). **Voltar = `false` +
   `config:cache`** — sidebar e Ctrl+K voltam sozinhos para `/app/consultas`, sem deploy.
3. ✅ **2026-09-30:** `/app/consultas` SEM parâmetro redireciona para `/consultas` (mesma
   flag; `fontesIndex`). Saíram `nova.blade.php` e `ConsultaController::index` (legado sem rota).
4. ✅ **2026-09-30 — Fase A:** toda entrada na tela antiga (inclusive os ~15 atalhos com
   `?clientes=`/`?documento=`/`?fonte=`) é traduzida para o fluxo novo num ponto só. Fase B (tirar
   o código do modo antigo, depois de migrar o Contratar monitoramento) pendente. Detalhe:
   [virada da tela antiga](virada-tela-antiga.md).

## Desenho

Protótipo aprovado em 2026-09-25 (artifact "Consulta · etapa Alvos"). Relação de alvos no
idioma do DANFE (canhoto com picote, numeração 01, 02…), prévia da
ficha ao digitar um CNPJ completo. Desde o redesign de 2026-10-17, a relação fica recolhida em
desktop e celular e abre por **Ver selecionados**. A barra navy oferece Escolher fontes quando
há alvos selecionados ou uma entrada direta (matrícula/telefone/placa) associada à empresa
própria; sem ambos, fica oculta. Desfazer continua acessível após remover o último alvo.
A barra usa `position: sticky`, dentro do conteúdo, para respeitar o rail da sidebar.

## Onde está no código

- `app/Support/ConsultaPorAlvo.php` — gate do piloto (flag ou ator admin).
- `config/consulta_alvo.php` — `publico` (`CONSULTA_ALVO_PUBLICO`).
- `app/Http/Controllers/Dashboard/ConsultaAlvosController.php` — tela, atalhos e prévia.
- `app/Services/Consultas/AtalhosCarteira.php` — "quem pede atenção" (vencendo, com apontamento,
  clientes ativos nunca consultados). `atencao` é a lista que a tela mostra: um item por alvo, com
  os motivos (fonte + data), ordenada por urgência. `nomes`: nome e documento de cada ref. Fonte de
  `FonteSemVeredito` fica de fora — "Positiva" nela é "encontrei" (parcela do SIGEF, marca do INPI).
- `resources/views/autenticado/consulta/alvos.blade.php` — tela da etapa 1.
- `public/js/consulta-alvos.js` e `public/css/consulta-alvos.css` — comportamento e estilo próprios
  (sem classe Tailwind nova, sem build).
- `tests/Feature/Consulta/ConsultaPorAlvoTest.php` — gate, atalhos, prévia, tela e o handoff para
  `/app/consultas?alvo=…` (alvo de outra conta é descartado).

## Roteiro de validação (admin)

Feito à mão, logado com a conta admin em produção. Os passos 7 e 8 executam consulta de verdade
(o 8 cobra saldo): só rodar com o dono da conta de acordo.

1. Abrir `/consultas`. O segmento "Pedem atenção" mostra a contagem real; aberto, cada
   linha diz qual certidão vence ou saiu positiva, e quando.
2. Digitar um CNPJ que já está na carteira. A prévia mostra "Já está na sua carteira". Adicionar:
   ele entra na relação como 01.
3. Digitar um CNPJ que não está na carteira. A prévia traz a ficha da Receita. Adicionar: ele vira
   **cliente sozinho**, com razão social e endereço da Receita, e entra na relação (desde 2026-10-06).
   CPF fora da carteira ainda abre "Como guardar", porque pede a finalidade (LGPD).
4. Colar uma lista com CNPJs fora da carteira: eles são guardados como cliente sozinhos, em lotes de
   20 em série ("Guardando… N de M"), e a lista é reconferida. Depois, colar 5 documentos, sendo 1
   repetido e 1 com dígito verificador errado. As contagens batem:
   aparece "1 repetido, contado uma vez" (contado na tela, porque o servidor descarta a repetição
   sem avisar) e "1 inválido", com o motivo na lista abaixo. "Adicionar N" põe só os válidos na
   relação e, se sobrou alguém fora dela, os números são recontados na hora.
5. Marcar 1 grupo da carteira. A relação mostra "Grupo · N".
6. Clicar em "Escolher fontes". A página vai para `/app/consultas?fluxo=alvos&alvo=…` e abre
   na etapa 2 (Fontes). O resumo tem orientação inicial e passa a listar a seleção ao escolher uma fonte; dados complementares são preenchidos pelo botão principal em um modal; o rodapé confirma o preço antes de liberar Consultar agora. Não há escolha de frequência. Voltar para Alvos conserva a seleção e as
   fontes escolhidas; atualizar a etapa Alvos restaura a relação. Remover/limpar oferece Desfazer.
7. Escolher só `cadastro` (R$ 0) e executar. O lote sai igual a um lote do fluxo atual: em
   `consulta_lotes`, `origem` nulo e `creditos_cobrados = 0`.
8. Repetir os passos 6 e 7 com uma fonte paga barata em 1 alvo. Conferir `creditos_cobrados` do
   lote e o saldo da conta.
9. Entrar com uma conta que não é admin e abrir `/consultas`: deve voltar para
   `/app/consultas`.

## Log

- 2026-12-09: ícone em cada item da janela "Consultas do imóvel" (Felipe), placa na cor de ação do tema, decorativo (`aria-hidden`). Conferido no Chrome sem tela, 1366 e 390 px, claro e escuro.
- 2026-12-09: atalho do imóvel com todas as consultas do imóvel (links agrupados, mesma trava de cada tela) e as seis telas do registro de imóveis no Ctrl+K. Conferido no Chrome sem tela em 1366 e 390 px, claro e escuro.
- 2026-11-26: **Etapa de alvos em `/app/consultas`** (pedido do Felipe). `fontesIndex` desenha a tela quando a tradução de `destinoNoFluxoPorAlvo` já é a própria URL (`ehEstaUrl`); alvo na carteira ou query a limpar redireciona uma vez. `/consultas` e `/app/consultas/alvos` dão 301 para `/app/consultas` com a query; `ConsultaPorAlvo::entrada()` é sempre `/app/consultas`. A etapa 2 segue em `/app/consultas?fluxo=alvos&alvo=…`. Tour reconhece as duas URLs. Testes: `ConsultaPorAlvoTest` (301 com parâmetros, sem laço) e `ConsultaAlvosTourEChipsTest`.
- 2026-10-15 — Abas Buscar ou adicionar / Colar lista sobem para entre o título e o campo (estavam abaixo do painel que trocam), como controle segmentado; no celular, duas metades iguais. Revisado no Chrome headless em 1440/390 px, claro/escuro, nos dois modos. Contador discreto “N de 50 selecionados” à direita sob o campo (`#ca-limite`), em tom de aviso acima do limite; conferido com 0, 3 e 52 alvos.

- 2026-10-14 — Desempenho Alvos → Fontes: prefill e contagem de roadmap reutilizam `gruposFontes`, sem reconstruir o catálogo do comprador; os seis painéis de cobertura saíram do HTML inicial e são servidos por `GET /app/consultas/cobertura/{painel}` (autenticado, allowlist, sem consulta externa). `consulta-coberturas.js` deduplica cliques, permite retry e descarta respostas após sair da página; nova montagem SPA limpa painéis do snapshot. Amostra AJAX no servidor: 462 → 302 queries, HTML 3.407.663 → 3.067.426 bytes, ~1,3 s → ~0,7 s (tempo local, sem rede/browser). Suíte principal: 46 testes/202 asserções; sete casos adicionais de endpoint/login aprovados. Sem chamada paga.

  Chromium com Blade e dados sintéticos em 1440/390 px, claro/escuro: catálogo sem requisição antecipada de cobertura, seis painéis, clique duplo sem duplicar requisição, reabertura, alternância de tema, retorno pelo histórico SPA e retry após 503 aprovados, sem erro JS. Evidências em `assets-privados/consultas-desempenho-20261014/`; teste permanente em `tests/Frontend/consulta-coberturas.test.mjs`.

- 2026-10-14 — Barra inferior de Alvos habilitada também no desktop e visibilidade ligada à contagem de alvos. Blade real/dados sintéticos revisados no Chromium em 1440/900/390/320 px, claro/escuro; seleção/remoção, limpar/desfazer, rascunho, avanço, hover/foco e troca de tema aprovados, sem overflow ou chamada externa.

- 2026-10-11 — Substituído o grupo Saldo/Histórico/Monitoramento por “Suas consultas” no topo compartilhado e retirada a leitura de saldo sem uso em Alvos. Blade/layout real com dados sintéticos revisados em Chromium nos dois temas, 1440/390/320 px, incluindo contraste/hover/foco/alternância; topo sem overflow. Preview do layout compartilhado mantém overflow em 320 px mesmo ocultando o topo. Teste de renderização HTTP e Pint aprovados, sem consultas externas.

- 2026-10-08 — Consulta por nome inteiramente no modal da etapa Alvos: finalidade e preço antes da busca, escolha explícita do homônimo, criação como Cliente e nascimento persistido para as fontes seguintes. A tela só avança por Escolher fontes após salvar; nenhum lote/fonte é pré-selecionado pela descoberta.

- 2026-09-25 — Piloto F1 no ar só para admin: gate, rota, atalhos, prévia e tela da etapa 1. Validação manual pendente (roteiro acima).
- 2026-09-25 — Ajustes da revisão final: roteiro corrigido (passos 4 e 6), nomes nos atalhos, contagem de grupo, clientes inativos fora dos atalhos.
- 2026-09-25 — Sugestões enquanto digita: a partir de 2 letras ou 4 dígitos o campo lista os alvos da carteira (trecho do documento casa em qualquer posição), com destaque, ↑/↓, Enter e Esc. CPF completo procura na carteira antes de oferecer guardar.
- 2026-09-25 — Atalhos viram o segmento "Pedem atenção" da carteira, alvo a alvo com o motivo escrito (feedback: os cards marcavam gente sem dizer o que tinha). Fonte sem veredito (SIGEF, INPI…) deixou de contar como apontamento.
- 2026-09-25 — Alerta explicado: apontamento diz o que a certidão positiva significa e linka o resultado; selo de risco da carteira ganha o motivo por escrito (feedback: no celular não orientava).
- 2026-09-25 — "Risco Não Conclusivo" virou "Consulta incompleta" em todo o sistema, com a frase do que falta consultar sob o nome (cinza, não vermelho). Regra real é CND Federal + mais 1 certidão; textos que diziam "+2" corrigidos.


## Refinamento da interface (2026-09-25)

- [x] Busca principal e Colar lista, sem aba de planilha futura; selecionados com contagem e resumo em uma linha.
- [x] Filtros por motivo em Pedem atenção: apontamentos, vencimentos e nunca consultados.
- [x] Rascunho em `sessionStorage`, separado por dono da conta e ator (e pela aba), com expiração de 24 h de inatividade. Não inclui finalidade nem campos complementares sensíveis; execução confirmada limpa o rascunho.
- [x] Trilha contínua do piloto; fluxo tradicional preservado. Remover a última fonte no piloto preserva os alvos.
- [x] Revisão reúne os painéis internos 2/3 sem alterar payload ou cobrança. Executar mantém os gates de dados, finalidade e fonte sem alvo compatível.

- 2026-09-25 — Busca e selecionados simplificados, filtros de atenção, rascunho/desfazer e continuidade Alvos → Consultas → Revisão implementados. Suíte do piloto: 26 testes / 83 assertions.

Validação final: Chromium com dados sintéticos em 1440, 390 e 320 px (temas claro/escuro
na seleção), sem overflow horizontal na seleção nem erros de JavaScript; restauração da
relação e das fontes, Desfazer, filtros, passagem à revisão e remoção da última fonte sem
perder os alvos conferidos. Screenshots em `assets-privados/consulta-alvos-ux/`.
Suítes `ConsultaPorAlvoTest` + `ConsultaAvulsaFontesTest`: 66 aprovados / 1 falha no teste
`catalogo nao tem mais promessa` (totalRoadmap esperado 0, atual 3), reproduzida também com
o controller do HEAD anterior às mudanças. Nenhuma execução paga na validação visual.

- 2026-09-25 — No celular, apoio abaixo da identificação limitado a duas linhas, com Ver detalhes/Ocultar detalhes para o conteúdo completo; nome preservado e expansão por toque/teclado sem selecionar a linha.

## Etapa 2 — seleção de fontes (2026-09-26)

- [x] Cabeçalho próprio no piloto, resumo dos alvos e ação Alterar alvos preservando o rascunho.
- [x] Catálogo com busca, categorias e kits existentes, acompanhado da relação de fontes selecionadas: remoção individual, preço por alvo (com “A partir de” no repasse) e compatibilidade por tipo de documento.
- [x] Resumo com orientação desde o estado vazio, em coluna estável no desktop e depois do catálogo até 1100 px. A primeira seleção abre a lista no desktop; no celular ela permanece recolhível. Execução pelo botão Consultar agora após confirmação do preço.

- [x] Confirmação **condicional** antes de cobrar (2026-09-29). O total confirmado no rodapé já é a confirmação do caso comum; o modal `#cfa-confirmar-modal` só abre quando errar custa caro: fonte de repasse (`FontePrecoDinamico` — taxa de cartório sem estorno, lista matrícula/cartório/município de cada alvo), total ≥ `consulta_alvo.confirmacao.valor_minimo` (R$ 50), total ≥ `fracao_saldo` do saldo (50%) ou ≥ `execucoes_minimas` consultas somadas pela matriz (20). Limites por env `CONSULTA_ALVO_CONFIRMAR_*`; a regra mora em `motivosConfirmacao()` de `public/js/consulta-fontes.js`. É UX, não trava de cobrança — preço e saldo seguem decididos no `/executar`.

A etapa usa `/app/consultas?fluxo=alvos&alvo=…`, o mesmo gate administrativo e o mesmo motor do catálogo. A compatibilidade apresentada é por CPF/CNPJ; não promete cobertura territorial. Dados complementares, cobertura definitiva e preço final aparecem na própria etapa de fontes. Estilos em `public/css/consulta-fontes-alvos.css`, restritos ao piloto.

- 2026-09-26 — Etapa de fontes do piloto ganhou contexto dos alvos e relação responsiva de fontes, com remoção individual e preços; suíte ConsultaPorAlvoTest aprovada (26 testes, 85 assertions).

Validação da etapa 2: preview com dados sintéticos no Chromium em 1440, 390 e 320 px, sem erros de JavaScript ou overflow horizontal. Seleção, remoção preservando alvos e passagem à revisão verificadas; corrigida margem negativa de 1 px da barra do piloto. Nenhuma consulta paga executada.

- 2026-09-26 — Botão de avanço padronizado como “Escolher fontes” no desktop e celular; no celular estava “Continuar”, embora já abrisse a mesma etapa.

- 2026-09-26 — Topo da etapa de fontes simplificado: título apenas acessível e trilha compacta com números 1/2/3, mantendo navegação e indicação da etapa atual.

- 2026-09-26 — Relação de fontes só aparece após a primeira seleção, recolhida em uma linha; removido o cabeçalho SUA CONSULTA. Ver lista abre os itens e a remoção da última fonte oculta o bloco.

- 2026-09-26 — Rodapé do catálogo segue a barra compacta da etapa de alvos: contagem, apoio e Revisar consulta. Sem preço zerado/aviso antes de selecionar; retorno pela trilha/Alterar alvos e Salvar como plano dentro da relação expandida.

- 2026-09-26 — Trilha harmonizada com Alvos: pílulas, números de 24 px, cores claro/escuro e rótulo apenas na etapa atual no celular; todos os rótulos no desktop.

- 2026-09-26 — Rodapé da seleção de fontes oculto até a primeira escolha e ao remover a última; retorno aos alvos agora é botão com seta e texto “Voltar e escolher alvos”.

- 2026-09-27 — Cabeçalho móvel reduzido a “Fontes · N”, Selecionar todas e “N em desenvolvimento”. Seleção mantém largura da grade e resumo móvel depois do catálogo para não deslocar os cards; removida elevação no hover do piloto.

Validação de 2026-09-27: renderização do piloto e gate (2 testes, 6 assertions); Chromium com dados sintéticos em 1440, 390 e 320 px confirmou posição X/Y, largura e altura do card idênticas antes/depois do clique, sem erros de JavaScript.

## Fluxo atual — duas etapas (2026-09-27)

- [x] **Alvos → Fontes**, sem etapa de revisão ou frequência no piloto. O botão principal alterna entre **Preencher dados** e **Consultar agora**. Pendências abrem um modal por alvo, com campos exigidos e finalidade quando necessária; a ficha extensa não aparece no final do catálogo. O modal nunca abre automaticamente ao marcar uma fonte.
- [x] **Consultar agora** no rodapé: bloqueado enquanto o preço atual está pendente, estimado, com falha, sem saldo ou com requisito obrigatório faltando. A resposta da cotação confere o total; falha oferece tentativa explícita, sem usar o preço local como autorização. Respostas antigas são descartadas e o envio em andamento bloqueia novo clique.
- [x] O piloto envia `fluxo=alvos` e `frequencia=uma_vez`; o servidor recusa periodicidade nesse modo antes de criar lote/debitar. Querystring com frequência não pré-marca repetição no piloto.
- [x] Monitoramento começa em `/app/monitoramento/contratar`, acessível pelo painel e por **Monitorar esta seleção** no resultado. Reutiliza o motor e o catálogo existentes, com frequência mensal inicial e seus gates; o fluxo tradicional de `/app/consultas` permanece compatível durante o piloto.

Arquitetura: o painel interno `data-etapa-painel=2` fica oculto no piloto; seus campos são apresentados no modal. O painel 3 mantém a conferência do valor depois do catálogo, sem etapa navegável. Há um único botão `fontes-executar`, movido para o rodapé apenas no piloto. A cotação autoritativa continua em `calcularCustoFontes`; a execução continua em `executarFontes`.

- 2026-09-27 — Piloto reduzido a duas etapas, execução avulsa com preço confirmado e requisitos na própria página; contratação de recorrência ganhou entrada própria em Monitoramento. As descrições de três etapas no Log anterior são históricas.

Validação das duas etapas: 46 testes / 203 assertions nas suítes do piloto, contratação e link do resultado. Smoke Chromium com dados sintéticos em 390, 320 e 1440 px: dados obrigatórios no modal, valor confirmado, falha com tentativa explícita, saldo insuficiente e duplo clique verificados sem execução paga.

Também verificados: cotação atrasada descartada, remoção da última fonte preservando alvos e ocultando rodapé, cache de rotas atualizado e `/app/monitoramento/contratar` confirmado no controller compartilhado.

- 2026-09-27 — Pendências no lugar do botão Consultar agora: modal explícito, sem ficha cadastral nem campos pessoais opcionais; fechar preserva os valores na página. Finalidade incluída e preço confirmado continua obrigatório para executar.

- 2026-09-27 — Modal compacto: Motivo da consulta como campo obrigatório, contagem do que falta e confirmação persistente; explicação LGPD recolhida. Removido subtítulo de progresso redundante.

- 2026-09-27 — Modal de requisitos: largura de 720 px, campos com altura mínima de 48 px e fonte de 16 px; instrução objetiva e máscaras também nos campos PF (antes declaradas, mas não aplicadas pelo formulário). Datas usam controle nativo e validação civil; opções fechadas mantêm selects.

- 2026-09-27 — Modal compacto com ações sempre visíveis: exceção local ao estilo de rolagem externa dos modais, corpo rolável limitado a 92dvh, menos espaços e sem título intermediário/aviso redundante.

- 2026-09-28 — Desktop (>1000 px): área útil de até 1440 px, lateral de 280–320 px e gap de 24 px nas duas etapas; grade de fontes adaptável à largura disponível e sem reserva de lateral vazia. Relação de alvos limita a lista à altura da janela, preservando ação; barra de fontes alinhada ao conteúdo, botão de 48 px. CSS restrito ao piloto. Smoke Chromium com HTML sintético em 1024/1280/1440/1920 px sem overflow; comparação geométrica em 390/1000 px confirmou mobile intacto.

### Estabilidade e leitura da etapa de fontes (2026-09-28)

- [x] Corrigida a regressão da harmonização desktop: `.cfa-sem-fontes` eliminava a coluna lateral e a primeira seleção estreitava/reorganizava o catálogo. O resumo agora ocupa a mesma coluna desde o estado vazio.
- [x] Introdução curta, orientação inicial no resumo, lista aberta na primeira seleção desktop e nomes/preços com espaço próprio, acima de Remover. Até 1100 px o resumo fica abaixo do catálogo; a grade usa `auto-fill` no desktop para não alargar os cards quando a busca retorna poucas fontes.

- 2026-09-28 — Etapa 2 refinada com coluna de seleção estável e hierarquia de leitura; suíte do piloto aprovada (28 testes, 102 assertions). Chromium com dados sintéticos em 320, 390, 1024, 1280, 1440 e 1920 px: posição e largura do card preservadas ao selecionar, largura preservada ao remover, sem overflow horizontal ou erros de JavaScript. Nenhuma chamada paga.

- [x] 2026-09-28 — Barra de Consultar agora mais fina: fundo navy contrastante, cantos de 18 px e botão claro arredondado; valor, detalhes e botão na mesma linha no desktop. No celular, botão com área de toque de 44 px e detalhes abaixo do valor; avisos e tentativa de cotação continuam visíveis.

- 2026-09-28 — Revisão visual da barra a pedido do usuário: navy e cantos mais arredondados, preservando a altura compacta e contraste nos dois temas.

- [x] 2026-09-28 — Orientação de rolagem do modal agora diz “↓ Role para ver mais”.

- [x] 2026-09-28 — Avisos de impedimento na barra compacta em 14 px/peso normal, com espaçamento proporcional e quebra de texto, preservando a mensagem completa da fonte.

## Entradas por matrícula, telefone e placa (2026-09-28)

- [x] 2026-10-08 — Após digitar a matrícula, Escolher fontes, Enter ou a trilha Fontes abre a escolha “Cotar visualização” / “Cotar inteiro teor”, sem seleção automática. Fechar/Escape preserva o número e não avança. Só o serviço escolhido segue como `registradores_matricula` ou `registradores_certidao` no handoff; disponibilidade, dados do cartório, cotação e confirmação continuam na etapa seguinte. Preview Chromium sintético nos dois temas em 1440/390/320 px, sem consultas externas.

- [x] Atalhos visíveis na etapa Alvos para Pessoa ou empresa, Imóvel · matrícula, Telefone ou celular e Veículo · placa, com campo e orientação próprios.
- A busca se associa a uma única pessoa/empresa, sem presumir titularidade. **Sem ninguém selecionado (2026-09-30), vai direto associada à empresa própria da conta** (`data-empresa-propria`, resolvido no servidor): digitar a matrícula/telefone/placa já libera Escolher fontes, e Enter no campo avança. O motor ainda não representa imóvel/telefone/veículo como alvo independente de CPF/CNPJ.
- Dado validado segue via `sessionStorage` por até cinco minutos, restrito à aba/conta/ator e à referência resolvida pelo servidor, consumido na etapa Fontes; não entra na URL nem no rascunho de 24 horas. A fonte correspondente é selecionada respeitando disponibilidade. Cartório/localização, finalidade e preço continuam no fluxo existente.
- 2026-09-28 — Entradas guiadas implementadas; fontes indisponíveis exibem aviso e não são selecionadas. Nenhuma chamada paga na validação.

Validação: suíte `ConsultaPorAlvoTest` aprovada (28 testes, 102 assertions), sintaxe dos dois scripts aprovada e 12 cenários de passagem do dado em Node (três fontes × válido, expirado, referência diferente e campo incorreto). Validação visual no navegador não realizada nesta sessão.

- [x] 2026-09-28 — Máscaras JS durante digitação/colagem: CPF/CNPJ progressivos no campo misto, telefone com DDD e DDI opcional, placa antiga/Mercosul e matrícula/CNM alfanumérica. Texto livre permanece livre. Reutiliza `CamposConsulta`, preserva cursor e normaliza telefone para dígitos ao avançar. Testes frontend de formatação/idempotência e cursor aprovados; sintaxe JS verificada.

- [x] 2026-09-28 — Matrícula, telefone e placa ocupam o mesmo espaço da busca CPF/CNPJ ao trocar o tipo. Associação fica em uma seção recolhida; carteira permanece disponível. Abas Buscar/Colar lista aparecem apenas no modo Pessoa ou empresa. Trocar tipos preserva os valores digitados na página e aplica o foco ao campo correspondente.

- 2026-09-29 — Confirmação condicional no Consultar agora do piloto (cartório, total alto, fatia do saldo, lote grande); sem modal no caso comum. ConsultaPorAlvoTest: 30 testes, 109 assertions (banco `phpunit-api.xml`, o padrão estava disputado).
- 2026-09-29 — F5 na etapa de fontes não apaga mais os dados complementares de imóvel/lugar/registro público (matrícula, cartório, município, UF, NIRE, CNO, CAR…): lista fechada `CAMPOS_RASCUNHO` em `sessionStorage` (`:dados`, 24 h), gravada em `pagehide`/`visibilitychange`/saída SPA e limpa ao consultar. Dado da pessoa (mãe, nascimento, RG, título, telefone, e-mail, placa) e finalidade continuam fora do rascunho.
- 2026-09-30 — Catálogo no eixo da tela: a coluna lateral de 320 px saiu e a área útil caiu de 1440 para 1216 px (bloco centrado, 4 colunas de fonte). A relação das fontes escolhidas virou painel sobre a barra, aberto por "Ver lista (N)" (`#cfa-ver-selecao`), com posição medida na barra, Esc/clique fora/"Ocultar" fechando. Estado vazio do resumo removido. Playwright com HTML real em 1920/1440/390 px: catálogo centrado na área útil, sem rolagem horizontal, sem erro de JS. ConsultaPorAlvoTest: 30 testes, 109 assertions.
- 2026-09-30 — Topo comum às duas etapas (`partials/_topo-consulta-alvo`): trilha 1 Alvos · 2 Fontes à esquerda, Saldo · Histórico · Monitoramento à direita, na mesma linha e na mesma largura (1216 px, a etapa de alvos saiu de 1440). A de alvos ganhou saldo e trilha (o "2" aciona o mesmo Escolher fontes); a de fontes ganhou Monitoramento. Card marcado troca o estado por "Selecionada ✕" (hover/teclado: "Remover" em vermelho; no toque fica "Selecionada ✕"): desmarcar só era descoberto pela lista. Linha Receita + documentos quebra em vez de vazar sobre o logo (medido: antes 1 de 31 cards sobrepostos com card de 243 px; depois 0 de 31 de 1024 a 1920 px). Vale também para o fluxo tradicional e o monitoramento (partial compartilhado). ConsultaPorAlvoTest: 30 testes, 109 assertions.

## Tour guiado e chips trancados (2026-09-30)

- [x] Tour guiado das duas etapas, para a virada: abre sozinho na 1ª visita do ator e pelo `?` da topbar ([tour guiado](../../plataforma/tour-guiado.md)).
- [x] Chips **Telefone** e **Placa** visíveis para todos, trancados (cadeado, `aria-disabled`, aviso com link do suporte) para a conta sem `titular_telefone` / `confirmacao_veicular` liberadas (`FonteSensivel`). Imóvel segue aberto (o depósito do RI Digital continua cobrado na etapa de fontes). É UX: catálogo e `/executar` seguem recusando.

- 2026-09-30 — Tour guiado (10 passos) e chips de telefone/placa trancados por conta; 36 testes do piloto verdes.
- 2026-09-30 — Entrada direta: matrícula, telefone e placa sem alvo selecionado seguem para Fontes associados à empresa própria; Enter no campo avança. ConsultaPorAlvoTest + tour: 54 testes, 213 assertions.
- 2026-09-30 — Virada: fluxo por alvo aberto a todos; sidebar e Ctrl+K apontam para ele pela própria flag. `app-test` fixa `CONSULTA_ALVO_PUBLICO=false` no compose (vale na próxima recriação). Roteiro de validação com consulta paga (passos 7 e 8) ainda não executado.

- 2026-09-30 — CPF fora da carteira ganhou **Buscar nome pelo CPF** no formulário "ainda não está na sua carteira" da etapa Alvos (faltava; só o modal da tela antiga tinha). Reaproveita `nova.alvo.prefill` (grátis: nome já conhecido na conta preenche sozinho) e `nova.alvo.descobrir-cpf` (pago, `/cpf3`, só por clique). O botão só aparece quando o servidor oferece (`investigativa_cpf` disponível para a conta) e traz o preço do plano; exige a finalidade do próprio formulário. Limite conhecido: o `preconsulta_token` não atravessa para a etapa 2 (outra aba lógica), então marcar `investigativa_cpf` lá cobra de novo — nascimento e filiação chegam de graça pelo perfil PF gravado.

- 2026-10-01 — Carteira, sugestões e relação preservam CPF/CNPJ em uma linha; largura máxima desktop ampliada para 1360px, mantendo a coluna de seleção e o layout mobile.

- 2026-10-02 — **Tirar alvo sem voltar à etapa Alvos.** O topo "Alvos desta consulta" deixou de ser uma linha de nomes cortada em três e virou um chip por alvo: nome, CPF/CNPJ, selo **Sua empresa** (`prefill.alvos[].propria`, de `clientes.is_empresa_propria`) e **×**. Caso real: a empresa própria, cadastrada com o nome do escritório e o CPF da dona, entrou como alvo e ela não se reconhecia nem conseguia tirá-la. O × do chip e o do card chamam `removerAlvo()`: guarda o estado para o "Desfazer", chama `sincronizar()` (preço, pendências; consulta que fica sem alvo compatível abre o `#modal-sem-alvo`, nunca é desmarcada sozinha) e alinha o rascunho da etapa 1 e o `?alvo=` da URL, senão o alvo voltava no F5. Teste: `ConsultaPorAlvoTest` ("o handoff marca a empresa propria…").
- 2026-10-02 — **UF da prévia com preço + spinner no botão.** Com a Pesquisa Prévia marcada, o campo UF do alvo pergunta "Em qual estado procurar imóveis?" e cada estado da lista mostra o preço (`data-precos-previa-uf`, de `PesquisaPreviaBensFonte::precosPorUf` no tier do comprador; UF sem emolumento medido aparece como "prévia indisponível"). Enquanto o `calcular-custo` responde, o botão mostra spinner + "Calculando o valor…" em vez de ficar cinza parado. Teste em `ConsultaPorAlvoTest`.
- 2026-10-02 — **Atalho direto (matrícula, telefone, placa) sem a tela de fontes.** Chegada com `entradaInicial` liga `atalhoPendente`; `seguirAtalho()` roda a cada `atualizarAcaoPiloto`: falta dado → abre a janela de dados (uma vez); completo e cotado → abre `#cfa-confirmar-modal` com a linha "o que vai ser consultado" + total + saldo depois + avisos de sempre. Só o **Confirmar** envia. Saldo insuficiente, erro de cotação, bloqueio ou Voltar → tela normal com o motivo. Decisão do Felipe: confirmação sempre, mesmo abaixo de R$ 50. Teste em `ConsultaPorAlvoTest`.
- 2026-10-06 — **CNPJ fora da carteira vira cliente sozinho** (pedido do Felipe: a tela pedia "adicionar à carteira" documento a documento, na busca e na lista colada). `App\Actions\Consultas\GuardarCnpjsNaCarteira` + `POST /app/consultas/alvos/carteira` (`throttle:60,1`): ficha pública da Receita (`FichaCadastralPublica::respostasDeMuitas`, minhareceita com cache de 12 h), teto do plano pelo `firstOrCreateClienteComCap`, ficha aplicada pelo `AtualizarFichaCadastralService`. Lotes de 20 por chamada, o front manda em série com progresso. Sem ficha não cria (`indisponivel`/`inexistente`, nunca cliente anônimo); no teto volta `limite`; quem já está na carteira volta como está. CPF continua no formulário (finalidade, LGPD). Validado com a Receita real em transação desfeita (5 documentos, 0,4 s). Testes: `tests/Feature/Consulta/GuardarCnpjsNaCarteiraTest.php` (10).
- 2026-10-06 — **"Você já consultou" na etapa Alvos**: matrícula, telefone, e-mail ou placa já pesquisados aparecem na busca, com "Ver resultado" e "Consultar de novo" (atalho com confirmação). Desenho e estado: [`historico-por-identificador.md`](historico-por-identificador.md).
- 2026-11-12 — **Card no desenho da vitrine de APIs:** logo de 56px, estado e selo de fornecedor externo no topo; categoria, nome com tooltip e descrição; preço e origem do dado (base própria, integração direta ou fornecedor externo, via `OrigemExecucao`) no rodapé. Observações foram para o tooltip do nome, e a remontagem JS do fluxo saiu.
