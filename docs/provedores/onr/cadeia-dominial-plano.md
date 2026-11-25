---
status: em-andamento
atualizado: 2026-11-24
owner: OficialData
tags: [provedor, onr, ridigital, cadeia-dominial, plano]
---

# Cadeia dominial — plano de implementação

> **Para agentes:** usar superpowers:executing-plans (ou subagent-driven-development), tarefa a tarefa.

**Objetivo:** card e API beta, abertos a todos, do pedido sem custo até o PDF, com aprovação do valor.

**Arquitetura:** pedido fora do carrinho genérico (molde TJGO), com lote a R$ 0 criado no pedido (o id é
o protocolo da API). Máquina em `certidao_pedidos`. O robô ganha pedido, carrinho e quitação separados;
depois da quitação, entra a conferência existente do inteiro teor.

**Stack:** Laravel 12, Pest, Node (`docker/rpa-onr`). **Spec:** [cadeia-dominial.md](cadeia-dominial.md)

## Restrições globais

- Nenhuma migration. Nenhum commit, add ou push. Editar por trecho, relendo o arquivo.
- Nenhuma chamada paga e nenhum `btnConcluir` do carrinho nos testes. Robô sempre fake/fixture.
- Chave `registradores_cadeia_dominial`; slug `certidao-cadeia-dominial`; tipo `18`; pedido por `4`.
- Taxa: `PrecoOnr::detalhar('registradores_certidao', emolumento, …)`. Não gasta cota.
- Texto ao cliente sem emoji e sem travessão. Selo `EspecificacaoApi::BETA` na API e "Beta" no card.
- Testes: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest -c phpunit-api.xml <arquivo>'`;
  robô: `node --test docker/rpa-onr/testes/<arquivo>`. PASS = saída 0, sem falha.
- Muda a spec: o pedido R$ 0 TAMBÉM exige `AutorizacaoAtoPago` (rota `cadeia-pedido`, máximo 0).

## Foco de revisão (teste na tarefa indicada)

1. Duplo clique/duas abas em Aprovar: um débito, uma quitação (T4).
2. Timeout depois de `btnConcluir`: ambíguo, sem repetir e sem estorno (T3, T5).
3. Valor do carrinho mudou após o aprovado: não clica, estorna (T3, T5).
4. Carrinho com outro item da mesma conta ONR: não clica (T3).
5. Aprovação depois do prazo ou por outra conta: recusa sem débito (T4).

## Tarefas

### T1 — Robô: pedido tipo 18
**Arquivos:** `docker/rpa-onr/src/onr/ridigital/certidao-formulario.js`, novo `cadeia-pedido.js`,
`servidor.js`, novo `testes/ridigital-cadeia-pedido.test.js`.
**Produz:** `validarConfirmacaoCadeia(tela, alvo)`; `prepararCadeia(page, alvo)`; `pedirCadeia(page, alvo)`;
rotas `POST /onr/cadeia/preparar` e `/onr/cadeia/pedido`; gate `RPA_ONR_CADEIA_PERMITIR` (default false).
- [x] Teste: fixture redigida da confirmação de 18/11 → `{emolumento: 0}`; 2 itens, outra matrícula,
  outro tipo, valor > 0 ou sem aviso de custas → `LAYOUT_DESCONHECIDO`; tipo 3 segue igual.
- [x] Teste: tipo 18 ausente na lista → `TIPO_INDISPONIVEL` sem POST de pedido; sem autorização →
  `NAO_AUTORIZADO`; mesma chave duas vezes → um POST; timeout → `AMBIGUO`, com a intenção em disco.
- [x] Rodar (FAIL), implementar com `tipo` parametrizado (default 3) e `executarAtoCertidao`/estado em
  pasta própria `/estado/onr/cadeia/pedidos`, rodar (PASS) e a suíte `docker/rpa-onr/testes` inteira.

### T2 — Robô: leitura do carrinho
**Arquivos:** novo `cadeia-carrinho.js`, `servidor.js`, `testes/ridigital-cadeia-carrinho.test.js`.
**Produz:** `lerCarrinho(html) -> {pedido, itens:[{protocolo,qtd,numero,valor}]}`;
`POST /onr/cadeia/carrinho {protocolo} -> {estado: 'ORCADO'|'AGUARDANDO_CARTORIO'|'CANCELADO'|'DESCONHECIDO', valor?, orcado_em?, creditos_antes?, creditos_depois?}`.
- [x] Teste com a evidência de 23/11 redigida: `S26110671774D`, qtd 1, número 1000, valor 153.96.
- [x] Teste: único evento postado é `Grid$_ctlN$bt_gerarPagamento` da linha do protocolo; 0 ou 2 linhas
  → nada postado; créditos diferentes antes/depois → `DESCONHECIDO`; `btnConcluir` nunca no corpo.
- [x] FAIL → implementar → PASS.

### T3 — Robô: quitação
**Arquivos:** novo `cadeia-quitar.js`, `servidor.js`, `testes/ridigital-cadeia-quitar.test.js`.
**Produz:** `POST /onr/cadeia/quitar {chave, protocolo, valor} -> {estado: 'QUITADO'|'RECUSADO_SEM_ATO'|'AMBIGUO'|'NAO_AUTORIZADO', motivo?, creditos_antes?, creditos_depois?}`.
- [x] Testes: valor ≠ carrinho, outro item, créditos < valor → `RECUSADO_SEM_ATO`, zero cliques;
  créditos caem exatamente o valor → `QUITADO`; PIX/boleto/timeout/queda diferente → `AMBIGUO`;
  repetir a chave após `AMBIGUO` → devolve o estado gravado, zero cliques.
- [x] FAIL → implementar (intenção em disco antes do clique; rota de autorização `cadeia-quitar`) → PASS.

### T4 — Laravel: fonte, preço e máquina
**Arquivos:** novos `app/Services/Consultas/Fontes/Advocacia/RegistradoresCadeiaDominialFonte.php`
(estende `RegistradoresCertidaoFonte`; `aplicavelPara()` false, como a assistida do TJGO) e
`app/Services/Consultas/Cartorio/OrcamentoCadeiaDominial.php`; `RpaClient`, `AppServiceProvider`,
`config/{consultas,advocacia,orgaos,certidoes,api,planos}.php` (cada mapa que cita `registradores_certidao`;
em `planos` e na cota, NÃO incluir); teste `tests/Feature/Advocacia/OrcamentoCadeiaDominialTest.php`.
**Produz:** `solicitar(User, array $alvo, ?string $origem): CertidaoPedido`;
`registrarOrcamento(CertidaoPedido, float $emolumento, CarbonInterface $orcadoEm): void`;
`aprovar(CertidaoPedido, User, string $versao): CertidaoPedido`; `cancelar(CertidaoPedido, User): void`;
`expirar(CertidaoPedido): void`; `RpaClient::riCadeia{Preparar,Pedido,Carrinho,Quitar}(array): array`.
- [x] Testes: solicitar cria lote com `creditos_cobrados = 0`, sem débito; reenvio devolve o aberto;
  sem 1º depósito recusa; `registrarOrcamento(153.96, t)` → `aguarda_aprovacao`, `vence_em = t + 2 dias`.
- [x] Testes: aprovar duas vezes = 1 débito; versão velha, vencido, outra conta, saldo curto ou saldo
  só de cortesia (`ParcelaSemCortesia`) = nenhum débito; cancelar após aprovar = recusa.
- [x] FAIL → implementar (locks como `OrcamentoCertidao`; não mexer no TJGO) → PASS.

### T5 — Laravel: conferência, quitação e entrega
**Arquivos:** novos `app/Console/Commands/ConferirOrcamentosCadeiaCommand.php`
(`onr:conferir-orcamentos`, a cada 15 min), `app/Jobs/QuitarCadeiaDominialJob.php` (fila `rpa`,
`tries = 1`); scheduler; `CertidaoPedidoService` (linha 396); `CaminhoDiretoResolver`;
`tests/Feature/Advocacia/QuitarCadeiaDominialTest.php`.
- [x] Testes: `ORCADO` grava valor e avisa uma vez; lembrete único 24 h antes do prazo; vencido → expira;
  o carrinho não é reaberto para pedido já orçado.
- [x] Testes: `QUITADO` → `solicitada`, `ProvedorCusto` `ridigital` com o emolumento e conferência
  agendada; `RECUSADO_SEM_ATO` → um estorno integral; `AMBIGUO`/exceção HTTP → sem estorno,
  `correlacao.cadeia_conferencia_humana = true`, aviso ao admin, job não repete.
- [x] Teste: PDF validado pela chave nova → `baixada`, webhook disparado uma vez.
- [x] FAIL → implementar → PASS; rodar também `CertidaoInteiroTeorMotorTest` e `VigiaCaixaOnrTest`.

### T6 — API beta
**Arquivos:** novo `EspecificacaoRegistradoresCadeiaDominial.php`, 1 linha em `CatalogoApisProprias`,
novo `Api/V1/CadeiaDominialController.php` (`orcar`, `pedir`, `aprovar`, `cancelar`),
`routes/api_publica.php` (fora do laço genérico, como a busca nacional), `ConsultaProtocoloController`,
`tests/Feature/Api/CadeiaDominialApiTest.php`.
- [x] Testes: `estado() === BETA`, conta comum habilitada recebe 202 com price 0; sem escopo 403;
  orçamento devolve `preco_sob_orcamento: true`, `total: null`; GET mostra `AGUARDANDO_ORCAMENTO`,
  depois `orcamento{emolumento,taxa,total,versao,vence_em}`; aprovar 200; sem saldo 402;
  protocolo de outra conta 404; POST aprovar repetido não debita; sem `Idempotency-Key` na doc.
- [x] FAIL → implementar → PASS; rodar `ConsultaApiTest` e `PrecoVitrineApiTest`.

### T7 — Tela e avisos
**Arquivos:** novo `Dashboard/CadeiaDominialController.php`, `routes/web.php`
(`/app/consultas/cadeia-dominial`, POST `/{pedido}/aprovar` e `/cancelar`), view
`autenticado/consulta/cadeia-dominial.blade.php`, `_catalogo-fontes.blade.php`,
`CatalogoFontesAvulsas`, notificação e-mail + WhatsApp, `tests/Feature/Consulta/CadeiaDominialTelaTest.php`.
- [x] Testes: card com "Beta", "Sob consulta" e CTA "Solicitar orçamento"; a tela mostra valor, taxa,
  total e prazo; membro sem permissão não aprova; aprovar por CSRF/conta correta.
- [x] FAIL → implementar → PASS → `npm run build` → revisão headless claro/escuro, desktop/celular.

### T8 — Publicação
- [x] Docs: README ONR, catálogo operacional, `origens.md`, `docs/plataforma/api/`, `schema.md`, `smokes.md`.
- [x] Mostrar ao Felipe os textos de WhatsApp/e-mail e pedir ok para rebuild/recreate do `rpa-onr`.
- [x] Com nó e fila ociosos: publicar imagem; conferir que a sessão `/estado` sobreviveu (`riEspiar`).
- [x] `config:cache` em app/workers/scheduler, `route:cache`, reciclar workers e conferir PID.
- [x] Prova R$ 0: `curl` sem token = 401; `preparar` Taquaritinga = disponível, Dourados = indisponível.
- [x] Ligar `RPA_ONR_CADEIA_PERMITIR` e `CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO`.
  A quitação real continua NÃO homologada até o primeiro cliente; registrar assim.
