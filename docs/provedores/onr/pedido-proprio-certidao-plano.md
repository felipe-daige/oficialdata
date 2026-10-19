---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [provedor, onr, ridigital, rpa, certidao, plano, f4]
---

# Pedido próprio da certidão de inteiro teor (F4) — plano

## Resultado do primeiro teste real — 19/10/2026

- [x] Felipe emitiu o pedido107/lote API989 em18/10 às02:48 BRT. Protocolo `P26100527194D`,
  matrícula28651/Lages1º RI. PDF validado/arquivado em19/10 às09:20:58 BRT, estado baixada,
  blocos comercial/direto SUCESSO. Emolumento único R$34,37, sem revenda no ledger do lote.
- [x] Controllers reais de resultado/download revalidados por leitura, sem rede/credencial em
  claro: HTTP/code200, URL de documento e application/pdf. PDF2.747.510 bytes e validador no ledger.
- [x] Emissão liberada em19/10 para José e demais contas habilitadas à API, sem restrição de
  administrador nem limite total do piloto (`somente_admin=false`, `limite_pedidos=-1`).
  Token atual do José permitido; liberação manual geral da API, saldo e limites de uso preservados.

Log19/10 — App/quatro workers/scheduler recacheados e workers reciclados;84 testes/887 asserções,
incluindo PDF para usuário comum nos dois canais e dois pedidos distintos. Nenhuma emissão paga
adicional. O modo administrativo/limite1 descrito abaixo é o histórico da preparação do piloto.

O roteiro abaixo preserva a preparação do teste, concluído nessa emissão específica. Tempo
observado30h32m49s corridos após protocolo, incluindo domingo; não é hora exata de emissão
nem SLA para outros cartórios. [Memória e prova](README.md#inteiro-teor-próprio-e2e-real-entregue--19102026).

## Contrato vigente da retomada — 17/10/2026

As etapas abaixo preservam o plano de 13/10. A revisão com Astra em 17/10 substitui estas decisões:

- **Sem fallback:** ligado o cutover, emissão e conferência ficam próprias. Limite cheio recusa
  antes do ato; não usa a revenda. Limite transacional global, padrão vigente `-1` (sem teto
  total); o piloto usou1. Intenção confirmada/ambígua conta; `recusado_sem_ato` não conta.
- **Recuperação forte:** `POST /onr/certidao/estado {chave_idempotencia}` lê o disco sem browser,
  login ou ato pago. `AUSENTE`/`AMBIGUO` nunca provam ausência de débito. `PROTOCOLADO` só é adotado
  com mesma chave, imóvel (incluindo CNM16), finalidade, CNS e cotação, e sem outro dono local.
  `/do-dia` é apenas diagnóstico; CNS/dia não identificam matrícula, mesmo com candidato único.
- **Ato:** intenção antes do envio; protocolo de cada resposta gravado antes de HTML ou segundo
  POST. Entre escolha do crédito e conclusão, reconferir imóvel, tipo e valor. A reserva exata
  do imóvel não caduca; liberação para recompra exige revisão humana. Não há limite CNS/dia.
- **Persistência:** `certidao_reconciliar_em` e contador em `correlacao` alimentam o sweep
  `certidoes:verificar-pedidos`, inclusive sem protocolo. Claim no banco impede conferências
  duplicadas; contabilidade/registro interrompidos são retomados sem outro pedido pago.
- **Financeiro:** débito não medido é previsão `provedor_custos.status=estimado` e
  `certidao_financeiro_revisar=true`, com evidência da cotação. Não declarar débito comprovado.
  Ledger append-only; conciliação posterior é humana, sem impedir entrega do PDF já pago.
- **Prova:** PDF do mesmo protocolo, SHA-256 obrigatório e código do validador conferido pelo
  motor. Recibo não entrega. Intenção própria mantém conferente mesmo após desligar gates.
- **Dois canais:** formulário autenticado e API atravessam o mesmo `ProcessarConsultaJob`,
  `CertidaoOnrPedidoService` e nó. Desde19/10, contas habilitadas podem emitir sem serem admin.
  O interruptor `CONSULTAS_REGISTRADORES_CERTIDAO_SOMENTE_ADMIN=true` continua disponível para
  operação vigiada, mas está desligado; replay e acompanhamento existentes permanecem disponíveis.

Felipe determinou que ele fará **uma única emissão pela API**, depois da preparação. Não emitir
pedido de validação paralelo nem comprar captcha/consulta para descobrir matrícula. A referência
pública vigente **28651 (1º RI Lages/SC, R$34,37)** e as cotações gratuitas ficam no README/ledger.
O ciclo automatizado simulado não homologa o segundo clique real, disponibilidade universal,
prazo de cada cartório ou emissão 24/7.

Runbook histórico do primeiro piloto (concluído; não reaplicar o limite1 na operação aberta):
testar os dois canais no banco exclusivo `oficialdata_test_inteiro_teor`;
publicar somente imagem ONR de código commitado, com nó/fila ociosos; ligar portões do robô e
Laravel com limite 1; recachear app/workers/scheduler e reciclar workers; provar preparo e estado
por leitura gratuita. Felipe envia POST uma vez e acompanha GET do mesmo protocolo. Para parar,
fechar os dois portões; intenções e protocolos existentes continuam legíveis e acompanhados.

Piloto publicado em `rpa-20261017-onr-zc-amd64` (build de `ac12744e`, 224 testes Node). Em 17/10
às 19:03 BRT, preparo gratuito da matrícula 96442 confirmou R$34,65, CNS107920, crédito disponível
e saldo R$175,64; zero intenções próprias. Gates verdadeiros, limite1 e somente administrador em
app/workers/scheduler. API segue restrita a administrador; abrir ao José depende da prova real.
Às 19:08 BRT o preparo gratuito de **28651, 1º RI Lages/SC** confirmou a nova mínima R$34,37,
CNS104885, mesmo saldo e zero intenções. Esse substitui Jaraguá do Sul como alvo vigente.

## Primeiro teste pela API — revisado em 18/10/2026

Documentação dos campos e respostas: [Inteiro Teor](https://api.oficialdata.com.br/docs/certidao-inteiro-teor).
Autenticação e ciclo da API: [guia](https://api.oficialdata.com.br/guia).
Na área autenticada, [documentação da conta](https://api.oficialdata.com.br/catalogo/certidao-inteiro-teor)
e [tokens](https://api.oficialdata.com.br/tokens). Desde19/10 a execução aceita conta comum habilitada;
token atual `consultas:todas` ou legado `consultas:certidao-inteiro-teor`. Não compartilhar o token no chat.

Conferência somente leitura em18/10: rotas presentes, protocolo próprio ligado, somente admin,
limite1 e zero intenções próprias contabilizadas. Isso não substitui a validação da sessão/ato real;
saldo e preparo gratuito citados acima foram medidos em17/10. A homologação real até o PDF permanece pendente.

Para a emissão **pelo Felipe**, usar seu token administrativo em `https://api.oficialdata.com.br`:

0. `GET /v1/token` com `Authorization: Bearer <seu token>` confirma acesso/escopos sem cobrança.
   Verificar `data[0].escopos` com `consultas:certidao-inteiro-teor`.
1. `POST /v1/orcamento/certidao-inteiro-teor`, sem cobrança, com os campos abaixo. Conferir o
   `data[0].disponivel = true` e `data[0].preco.total` da própria conta, que pode incluir
   cota/acordo/taxa; R$34,37 é o emolumento confirmado em17/10, não o preço final garantido.
   Se indisponível ou com erro, conferir `motivo`/`errors` antes de passar à emissão.
2. `POST /v1/consultas/certidao-inteiro-teor` **uma vez**, com o mesmo JSON e os cabeçalhos
   `Authorization: Bearer <seu token>` e `Content-Type: application/json`. Desde18/10,
   não precisa enviar `Idempotency-Key`: **cada POST sem header inicia uma nova consulta,
   mesmo com dados iguais**. Não há reaproveitamento automático por24 h. Se a resposta se perder,
   conferir [chamadas da conta](https://api.oficialdata.com.br/chamadas) antes de reenviar;
   não executar retry automático nem outro pedido no ONR/revenda. Se a integração optou por enviar
   o identificador opcional, preservar a mesma chave e os mesmos dados para recuperar o aceite.
3. Do `202`, usar `data[0].protocolo` em `GET /v1/consultas/{protocolo}`; aguardar o intervalo
   informado em `data[0].intervalo_consulta_segundos` (recomendação atual10 s). Estados
   `processando`/`em_emissao` continuam em202; não repetir POST para acompanhar.
   O prazo cotado é 4 horas **úteis**, não uma garantia de entrega 24/7.
   A conferência própria no portal ocorre a cada30 segundos corridos, inclusive fim de semana,
   sem e-mail; o GET apenas lê nosso estado. Fila e tempo do portal podem somar espera.
4. `GET /v1/consultas/{protocolo}/documento` com o mesmo Bearer entrega o PDF arquivado quando
   disponível; antes disso responde202. Validar assinatura/código e o mesmo protocolo nessa emissão.
5. No GET final, guardar `data[0].medicao_entrega`: `pdf_validado_em`,
   `segundos_desde_inicio_pedido`, `segundos_desde_protocolo_confirmado`,
   `ultima_conferencia_sem_pdf_em` (quando houver) e `intervalo_conferencia_segundos = 30`.
   A medição é de recepção/validação pelo robô; não é a hora exata de emissão. Protocolo legado
   sem timestamp confirmado conserva a duração desde protocolo como `null`.

```json
{
  "cpf_cnpj": "<CPF/CNPJ do próprio consulente>",
  "imovel_matricula": "28651",
  "imovel_cartorio": 1,
  "imovel_municipio": "LAGES",
  "imovel_uf": "SC",
  "imovel_finalidade": 2
}
```

O `cpf_cnpj` é o documento válido do **consulente**, não precisa ser o titular do imóvel. Substituir
o marcador antes do envio. Se usar CPF ainda não cadastrado, acrescentar `finalidade` com ao menos
10 caracteres (motivo da consulta). `imovel_finalidade = 2` é a declaração sobre o imóvel,
separada dessa justificativa. Guardar o protocolo e conferir a conclusão/PDF antes de encerrar o teste.

Log18/10/2026 — Roteiro e memória conferidos com o contrato vigente: POST novo consulta novamente,
GET acompanha; removida instrução antiga de replay automático por corpo. Sem emissão paga nesta revisão.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** o pedido da certidão de inteiro teor passa a sair pelo NOSSO robô no RI Digital (nó `rpa-onr`, conta PJ), entregue **desligado** e ligado em **modo vigiado**: no máximo N pedidos próprios (padrão 1), alerta à equipe a cada tentativa, desligamento sem deploy.

**Architecture:** o robô ganha `POST /onr/certidao/preparar` (gratuito: anda o assistente até a confirmação e devolve valor, saldo e CNS) e `POST /onr/certidao/pedido` (o ato pago: intenção durável em disco antes do 1º clique pago, nunca repetido). O Laravel ganha `CertidaoOnrPedidoService` (intenção em `certidao_pedidos` antes do HTTP, cotação conferida, protocolo antes de qualquer efeito), a direta `registradores_certidao_direta` passa a protocolar quando `protocoloPronto()` e o limite vigiado deixam, e a reconciliação de pedido ambíguo lê a listagem própria. A conferência (F1) não muda.

**Tech Stack:** Node 20 + puppeteer-core no `rpa-onr` (fetch + DOMParser na página, testes `node:test` no build); PHP 8.3 / Laravel 12 (Pest no `oficialdata-app-test-1`, banco `oficialdata_test_ridigital`).

**Spec:** [`robos-matricula-certidao.md`](robos-matricula-certidao.md) — §1 (sem fallback automático), §3.1 (regras do ato pago), §4.3 (idempotência e reconciliação), §8 (F4).

## Global Constraints

- R$ 0 até o primeiro pedido real de cliente: testes com fakes; medição só até a confirmação, nunca o botão que paga.
- Portões desligados por padrão: `RPA_ONR_CERTIDAO_PERMITIR_PEDIDO=false` (robô) e `CONSULTAS_REGISTRADORES_CERTIDAO_DIRETA_PROTOCOLO=false` (Laravel).
- Limite vigiado: `CONSULTAS_REGISTRADORES_CERTIDAO_LIMITE_PEDIDOS=1` (pedidos próprios abertos no total; acima dele a emissão volta para a revenda ANTES de qualquer ato — não é fallback de falha).
- Sem fallback automático depois de falha (spec §1): ato ambíguo nunca é repetido, nem pela InfoSimples; só a listagem decide.
- Teto por pedido: o `RPA_ONR_TETO_EMOLUMENTO` de sempre (150).
- Contrato de venda inalterado: mesma chave `registradores_certidao`, preço, card, API e webhook.
- Rotas do RI fora do disjuntor da pesquisa prévia (`RpaClient::ROTAS_ONR_FORA_DO_DISJUNTOR`); rota de leitura nunca loga.
- Publicar o `rpa-onr` só de código commitado (`git archive HEAD:docker/rpa-onr`), letra de imagem em sequência; working tree é produção (commit só dos próprios trechos).

## Review Focus

1. **Clique pago repetido** (retry, HTTP perdido, worker morto no meio): a intenção em disco e em `certidao_pedidos` existe ANTES do 1º POST que pode debitar; mesma chave → `JA_EXISTE`/`AMBIGUO`, nunca outro ato.
2. **Pedido do mesmo dia na serventia** (inclusive um que a revenda fez): a listagem do dia com o CNS da serventia bloqueia (`JA_EXISTE_NA_ORIGEM`); quem decide adotar é o Laravel.
3. **Cotação divergente** (preço da confirmação ≠ preço cotado ao cliente): recusa antes do ato, sem cobrar.
4. **Limite vigiado mudando a rota de um pedido já começado**: `aplicavelPara()` é pegajoso por escopo — pedido com intenção continua na direta mesmo com o limite cheio.
5. **Tela que mudou** (passo inesperado, opção ausente, mais de um item no carrinho): `LAYOUT_DESCONHECIDO` antes do ato; depois do ato, `AMBIGUO` e reconciliação.

---

## O assistente de pedido — medido em 2026-10-13 (R$ 0)

Medição pela rota `POST /onr/certidao/medir-pedido` (imagens `onr-o` a `onr-s`), conta PJ, só até a
confirmação. Telas redigidas em `storage/app/private/rpa/ridigital/{espiar,medir-pedido}/`.

- **Entrada:** `CertidaoDigital/Default.aspx` ("+ Novo Pedido") carrega o assistente num iframe
  (`#framePage` → `CertidaoDigital/Formulario.aspx`). Postbacks WebForms completos (sem UpdatePanel), um
  `form1`. Cada GET do `Formulario.aspx` recomeça do passo 1 e o carrinho não acumula entre visitas
  (2 medições seguidas até a confirmação: 1 item cada).
- **1 · Estado:** `Estado:txtEstado` = `"<id>|<nome>"` + `Estado:btnClick`. Ids do mapa: AC 1, AL 2,
  **AM 3, AP 4** (ordem diferente da VM), BA 5, CE 6, DF 7, ES 8, GO 9, MA 10, MG 11, MS 12, MT 13,
  PA 14, PB 15, PE 16, PI 17, PR 18, RJ 19, RN 20, RO 21, RR 22, RS 23, SC 24, SE 25, SP 26, TO 27.
- **2 · Condições:** `Contrato:ckbConcordar=on` + `Contrato:btnGoNext`.
- **3 · Cartório:** postback `__EVENTTARGET=Cartorio$ddlCidade` com `Cartorio:ddlCidade=<id>` (Dourados
  1581, Jaraguá do Sul 1091) → `Cartorio:ddlCartorio` ("01º - DOURADOS" 2392, "02º - DOURADOS" 11415,
  "01º - JARAGUÁ DO SUL" 1897) → `Cartorio:btnGoNext`. Pular o postback da cidade não passa.
- **4 · Solicitação:** postback `TipoCertidao$ddlPedidoPor` com `TipoCertidao:ddlTipoCertidao=3`
  ("Matrícula - Inteiro Teor") e `TipoCertidao:ddlPedidoPor=4` ("Nº de Matrícula/CNM"; 9 = Endereço) →
  `TipoCertidao:btnGoNext` → tela das matrículas: `PorMatriculaComComplemento:hdnIDCartorio` = **CNS da
  serventia** (`062661` no 1º RI de Dourados); números em `hdnTags` (vírgula; até 7 dígitos, ou CNM de
  16 começando pelo CNS) → `PorMatriculaComComplemento:btnGoNext`. Prazo exibido: "4 horas úteis".
- **5 · Confirmação:** grade `Confirmacao_gdvConfirmacao` com 1 linha por certidão (Nº, "01º -
  DOURADOS - MS", "Matrícula - Inteiro Teor", "Nº de Matrícula/CNM: 19097", "4 Hora(s) útel(eis)",
  "R$ 57,57") e o Total; `Confirmacao:ddlTipoFinalidade` (1 jurídico-econômica · 2 investigação sobre
  o imóvel · 3 processos · 4 titular de direito real · 5 não declarar); "Créditos: R$ 38,01" no
  cabeçalho. Botões: `Confirmacao:btnAdicionarNovaCertidao`, `Confirmacao:btnCancelarPedido` e
  `Confirmacao:btnConcluirPedido` (**`type=button`, `disabled` vindo do servidor**). Formas de pagamento
  por postback: `Confirmacao$BtnPix`, `$btnBoletoBancario`, `$btnCartaoCreditoSipe` e — **só quando os
  créditos cobrem o total** (medido em Jaraguá do Sul, R$ 34,65 contra R$ 38,01) —
  `Confirmacao$btnSaldoCreditos`. Script da página: `redirecionarSaldoInsuficiente()`.
- **Não medido (exigiria gastar):** o que `btnSaldoCreditos` devolve e como o "Concluir Pedido" envia
  depois dele; a tela 6 (Protocolo). O robô trata o par como o ato pago: intenção durável antes do
  primeiro dos dois, nunca repetido, e o protocolo `P\d{11}D` lido da resposta ou, sem ele, só pela
  listagem do dia.
- **Preço:** a confirmação traz o emolumento real (Dourados R$ 57,57 = o do #85; Jaraguá R$ 34,65,
  contra R$ 33,82 na tabela de 25/09) — é ele que se confere contra a cotação.

---

### Task 1: robô — preparar e protocolar no assistente

**Files:**
- Create: `docker/rpa-onr/src/onr/ridigital/certidao-formulario.js`
- Test: `docker/rpa-onr/testes/ridigital-certidao-formulario.test.js`

**Interfaces:**
- Produces: `UFS_CERTIDAO` (mapa UF → id do mapa); `lerConfirmacaoCertidao(texto, html)` (puro: itens,
  total, créditos, finalidades, botões e formas de pagamento da tela 5);
  `validarConfirmacaoCertidao(tela, alvo)` → `{ saldo, emolumento, cns, credito_disponivel }` ou
  `FalhaRpa(FORMA_INESPERADA, 'LAYOUT_DESCONHECIDO: …')`; `finalidadeCertidao(alvo)` (1→1, 2→2, 3→4,
  padrão 2); `prepararFormularioCertidao(page, alvo)` → `{ saldo, emolumento, cns, credito_disponivel,
  finalidades, url, tela }` (R$ 0); `protocolarFormularioCertidao(page, alvo, tela)` → `string|null`
  (protocolo `P\d{11}D` ou `null`; os dois POSTs pagos).

- [ ] Testes puros sobre HTML no formato medido: 1 item e total iguais; 2 itens → recusa; cartório,
  tipo, matrícula ou total divergentes → recusa; créditos ilegíveis → recusa; `btnSaldoCreditos`
  ausente → `credito_disponivel: false`; finalidade fora da lista → recusa; `UFS_CERTIDAO.AM === 3`.
- [ ] Implementar a cadeia de POSTs (estado → condições → cidade → cartório → tipo/pedido por →
  matrículas → confirmação) com uma exigência por passo (controle esperado presente, opção única por
  nome normalizado/ordinal), sem eval e sem clique.
- [ ] `protocolarFormularioCertidao`: exige tela de confirmação reconferida; POST de
  `Confirmacao$btnSaldoCreditos` com a finalidade; exige "Concluir Pedido" habilitado e total igual;
  envia (submit por nome, ou o `__doPostBack` do `onclick` quando houver); lê `P\d{11}D` da resposta.

### Task 2: robô — o ato pago, a listagem do dia e as rotas

**Files:**
- Create: `docker/rpa-onr/src/onr/ridigital/certidao-ato.js`, `certidao-estado.js`, `certidao-dia.js`,
  `certidao-pedido.js`
- Modify: `docker/rpa-onr/src/servidor.js` (rotas), `docker-compose.yml` (env do portão)
- Test: `docker/rpa-onr/testes/ridigital-certidao-pedido.test.js`

**Interfaces:**
- Produces: `executarAtoCertidao(alvo, d)` → estados `PROTOCOLADO {protocolo, saldo_antes,
  saldo_depois, emolumento_debitado}` · `JA_EXISTE` · `JA_EXISTE_NA_ORIGEM {protocolos}` · `AMBIGUO` ·
  `SEM_SALDO` · `COTACAO_DIVERGENTE` · `TETO_EXCEDIDO` · `CREDITO_INDISPONIVEL` · `PEDIDO_INVALIDO` ·
  `CHAVE_DIVERGENTE` · `PROTOCOLO_DESLIGADO`; `estadoPedidosCertidao(raiz)` (intenção por chave + reserva
  por imóvel **do dia**); `pedidosDoDia(tabelas, { cns, dia })` → protocolos da serventia no dia;
  `pedirCertidao(page, alvo)`; `pedidoCertidaoPermitido()`.
- Rotas: `POST /onr/certidao/preparar` (leitura, abandonável) e `POST /onr/certidao/pedido` (portão,
  não abandonável, `emFila`).

- [ ] Testes com fakes (nenhum emolumento): portão desligado; chave inválida; mesma chave com e sem
  protocolo; serventia com pedido do dia; cotação divergente; teto; sem saldo; crédito indisponível;
  reserva perdida para outra chave; exceção no clique → `AMBIGUO` com intenção gravada e reconciliação
  por listagem que acha 1 protocolo novo; protocolo gravado antes da leitura de saldo.
- [ ] `pedidosDoDia` sobre a fixture da listagem real (`ridigital-certidao-listagem.json`): CNS no 3º
  bloco do Número Registral, dia no 1º.
- [ ] Rotas + `RPA_ONR_CERTIDAO_PERMITIR_PEDIDO: ${RPA_ONR_CERTIDAO_PERMITIR_PEDIDO:-false}` no compose.

### Task 3: Laravel — serviço do pedido, direta, motor e reconciliação

**Files:**
- Create: `app/Services/Consultas/Cartorio/CertidaoOnrPedidoService.php`,
  `app/Services/Consultas/Cartorio/ReconciliacaoCertidaoOnr.php`, `app/Jobs/AcompanharCertidaoOnrJob.php`
- Modify: `config/consultas.php`, `app/Services/Rpa/RpaClient.php`,
  `app/Services/Consultas/Providers/RpaRiDigitalCertidaoProvider.php`,
  `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoDiretaFonte.php`,
  `app/Services/Consultas/CertidaoPedidoService.php`
- Test: `tests/Feature/Advocacia/RiDigitalPedidoCertidaoTest.php`

**Interfaces:**
- Consumes: as rotas da Task 2 (`riCertidaoPreparar(array)`, `riCertidaoPedido(array)`).
- Produces: `CertidaoOnrPedidoService::pedir(array $params): RespostaProvider`, `::confirmar()`,
  `::ativar()`, `::escopoDe(array $params): ?string`, `::pedidosProprios(): int`; direta com
  `protocoloPronto()` (liberação + `protocolo.certidao`), `aplicavelPara()` (limite pegajoso por escopo),
  `slug() = 'ri/certidao/pedir'`, `params()`, `reconciliarPedido()`; motor adota `_pedido_certidao_id`.

- [ ] Testes (Http::fake, sem chamada real): portões; intenção antes do HTTP; cotação/saldo/crédito
  recusados antes do ato; `PROTOCOLADO` → protocolo gravado, custo no ledger, registro do cartório;
  `AMBIGUO` → nunca pede de novo e agenda o acompanhamento; limite vigiado (1º pedido na direta, 2º na
  revenda, retry do 1º continua na direta); alerta à equipe a cada tentativa; reconciliação por CNS+dia
  adota só protocolo único e sem dono.

### Task 4: publicar desligado, documentar e entregar o "como ligar"

**Files:**
- Modify: `docker-compose.yml` (imagem), `docs/provedores/onr/robos-matricula-certidao.md` (§3.1 e
  §8), `docs/provedores/onr/README.md`, `docs/provedores/onr/smokes.md`, `docs/backlog.md`

- [ ] Imagem nova só do HEAD, testes do build verdes, fila livre, `up -d --no-deps rpa-onr`, saúde.
- [ ] Conferir em produção: `/onr/certidao/pedido` responde `PROTOCOLO_DESLIGADO`; `protocoloPronto()`
  falso; `/onr/certidao/preparar` gratuito devolve valor e saldo de um alvo real (R$ 0).
- [ ] Runbook "ligar / acompanhar / desligar" no README do ONR.

## Ligar, acompanhar e desligar (modo vigiado)

1. **Pré-requisito:** créditos na conta ONR acima do emolumento (em 13/10/2026: R$ 38,01; Dourados
   pede R$ 57,57). Sem isso nem a revenda consegue pedir.
2. **Ligar:** `RPA_ONR_CERTIDAO_PERMITIR_PEDIDO=true` (recriar só o `rpa-onr`, fila livre) e
   `CONSULTAS_REGISTRADORES_CERTIDAO_DIRETA_PROTOCOLO=true` (`config:cache` em app/worker/scheduler +
   `queue:restart` + conferir PID). `..._LIMITE_PEDIDOS=1` deixa só UM pedido sair pelo robô.
3. **Acompanhar:** alerta à equipe na tentativa; card do lote; `certidao_pedidos` com
   `correlacao.certidao_escopo`; disco do nó em `/estado/onr/certidao/pedidos/`.
4. **Desligar:** qualquer um dos dois portões em `false`. O limite cheio já devolve os pedidos novos à
   revenda sozinho.

## Log

- 2026-10-13 — Plano escrito sobre a medição do assistente (R$ 0, imagens `onr-o`..`onr-s`).
- 2026-10-13 — Tasks 1–4 entregues DESLIGADAS: robô `onr-w` (preparo real em Dourados e Jaraguá, listagem do dia real; 165 testes no build), Laravel com 15 testes novos (mutação da intenção durável fica vermelha). Correções achadas no preparo real: cidade repetida no topo da lista (conta por valor) e postback do tipo antes do "pedido por". Estado `cert_protocolando` (a coluna tem 20 caracteres).
