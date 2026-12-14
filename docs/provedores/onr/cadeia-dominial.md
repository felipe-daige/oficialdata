---
status: em-andamento
atualizado: 2026-12-10
owner: OficialData
tags: [provedor, onr, ridigital, rpa, certidao, cadeia-dominial, api, desenho]
---

# Certidão de cadeia dominial (tipo 18) — desenho

Opção A aprovada em 23/11/2026; documento aprovado e abertura a todos, com selo BETA, em 24/11/2026. Prova real até o orçamento:
[smokes.md § 2026-11-13](smokes.md) (pedido `P26110644881D`, Taquaritinga, matrícula 1000,
orçado em **R$ 153,96**, deixado vencer sem pagar — custo da prova R$ 0).

## Por quê

Felipe pediu a cadeia dominial nos moldes dos endpoints da ONR (demanda de cliente não medida). O RI Digital emite como certidão oficial, mas **sem preço tabelado**: o
cartório orça depois do pedido. O fluxo já está provado de ponta a ponta até o orçamento; falta
um cliente querer pagar. Objetivo: quando o primeiro pedido chegar, pela tela ou pela API, ele
correr até o PDF sem ninguém mexer à mão.

## Objetivos

- Card "Certidão de Cadeia Dominial" no catálogo de consultas (tela) e API
  `certidao-cadeia-dominial` (`/v1`), aberta a todos os elegíveis, com selo **beta** no catálogo e na API (decisão de 24/11/2026).
- Ciclo completo: orçamento grátis de disponibilidade → pedido R$ 0 → orçamento do cartório lido
  pelo robô → aprovação do cliente → débito → quitação no RI Digital → PDF entregue.
- Nenhum centavo sai sem o "sim" do cliente com o valor na frente dele.

## Não objetivos

- Teto pré-autorizado / pagamento automático (opção B). Fica para quando um integrador pedir.
- Pedido por **transcrição** (`pedido por = 5`). Só matrícula/CNM (`pedido por = 4`) nesta fase.
- Cadeia "montada" por nós (leitura IA + certidão por elo). Caminho B adiado.
- Preço tabelado ou estimado antes do pedido. Não existe; não inventar.

## Anti-objetivos (falha mesmo funcionando)

- Robô pagar sem aprovação do cliente, ou pagar valor diferente do aprovado.
- Cobrar o cliente e não quitar no RI Digital (ou o contrário) sem ficar rastro para conciliação.
- Pedido repetido por timeout: o cartório recusa a duplicata e a origem fatura.
- Aprovação expirar em silêncio: o cliente precisa ser avisado do orçamento e do prazo.

## Fatos medidos (não reabrir)

| Fato | Fonte |
|---|---|
| Tipo 18 só existe em alguns cartórios (Taquaritinga sim; Dourados/MS, Jaraguá do Sul/SC não) | smokes 13/11 |
| Confirmação do pedido mostra R$ 0,00 e o aviso "necessita que o cartório informe custas" | smokes 13/11 |
| Concluir o pedido não debita créditos (R$ 124,31 antes e depois) | smokes 18/11 |
| Cartório orça em "24 h úteis" (levou 19/11 + 21/11 + manhã de 23/11; 20/11 feriado) | smokes 23/11 |
| Status na listagem: `Informar valor dos emolumentos` → `Aguardando Pagamento` | smokes 23/11 |
| Prazo para pagar: "até 3 (três) dias" a partir do orçamento; sem pagar, cancela | mensagem ONR 23/11 |
| O valor **não** aparece em listagem, detalhe, `DetalhesSolicitacao.aspx`, mensagens nem e-mail | smokes 23/11 |
| `Gerar Pagamento` (`Grid$_ctlN$bt_gerarPagamento`) abre `lstSolicitacoes.aspx?digital=1&idcpcustas={IDPedido}` ("Meu Carrinho"), coluna Valor, e **não debita** | smokes 23/11 |
| Carrinho tem só `btnConcluir`. **O que ele faz NUNCA foi medido** (debita créditos? PIX?) | — |

## Abordagens consideradas

| | Como | Escolhida? |
|---|---|---|
| A | Aprovação do cliente depois do orçamento; débito e quitação só no "sim" | **Sim** |
| B | Teto pré-autorizado; reserva o teto, paga sozinho se couber, devolve a diferença | Não agora |
| C | A como padrão, B opcional | Não agora |

A foi escolhida porque não há cliente ainda (B é complexidade sem demanda), porque a quitação
nunca foi medida (um "sim" humano no primeiro caso é mais seguro que débito automático) e porque
desistir não custa nada a ninguém (o pedido vence sozinho, sem estorno).

## Máquina de estados

Reutiliza `certidao_pedidos` (precedente: `App\Services\Consultas\Tjgo\OrcamentoCertidao`, que já
usa `orcamento` / `aguarda_aprovacao` / `cancelado` fora do sweep). **Sem migration**: orçamento
versionado em `correlacao`, contexto e preço em `alvo_contexto`.

```
          POST pedido (R$ 0)
                 │
                 ▼
   ┌── orcamento ──────────┐   robô lê status a cada N min
   │  (aguardando cartório)│   "Informar valor dos emolumentos"
   └──────────┬────────────┘
              │ status "Aguardando Pagamento" → robô abre Gerar Pagamento, lê Valor, NÃO conclui
              ▼
   ┌── aguarda_aprovacao ──┐   avisa cliente (tela, WhatsApp, webhook API)
   │  valor + versão + prazo│
   └───┬──────────┬────────┘
       │aprovar    │ prazo vence / cancelar / cartório cancela
       ▼           ▼
  débito único   cancelado (R$ 0)
       │
       ▼
  quitação no RI Digital (ato pago, AutorizacaoAtoPago do lote)
       │ ok                         │ tela inesperada / valor ≠ aprovado
       ▼                            ▼
  solicitada → processando →    antes do clique: estorno + alerta
  baixada (PDF, motor existente) depois do clique: conferência humana, sem estorno automático
```

- `orcamento` e `aguarda_aprovacao` ficam **fora** do sweep de emissão; quem os move é um
  comando próprio de conferência do orçamento (scheduler), não o `certidoes:verificar-pedidos`.
- Depois da quitação o pedido entra na trilha EXISTENTE do inteiro teor (`solicitada` → sweep →
  PDF com SHA-256 e código do validador → `baixada`), mudando só o tipo esperado na validação.

## Passo a passo

### 1. Orçamento de disponibilidade (grátis)

`POST /v1/orcamento/certidao-cadeia-dominial` e o preview da tela. Anda o formulário até a
escolha do tipo (via `riCertidaoMedirPedido`, que recusa qualquer botão pago) e responde se o
cartório oferece o tipo 18 para "Nº de Matrícula/CNM". Indisponível → recusa antes do pedido, R$ 0.
Preço na resposta: `null` com `preco_sob_orcamento: true` e a nossa taxa conhecida à parte.

### 2. Pedido (R$ 0 de origem, R$ 0 ao cliente)

Robô parametrizado (`certidao-formulario.js` hoje fixa tipo 3 / pedido 4 e valida "MATRICULA -
INTEIRO TEOR"): aceitar `tipo` (3 ou 18) e validar a confirmação de cada um. Para o 18 a
conferência é a do script avulso de 18/11 (1 item, cartório certo, `MATRÍCULA/CNM: <n>`,
`R$ 0,00`, aviso de custas). Mesma disciplina do inteiro teor: intenção gravada antes do envio,
protocolo gravado antes de qualquer segundo POST, recuperação por `certidao/estado` sem novo ato.

O pedido é R$ 0, mas exige `AutorizacaoAtoPago` (valor máximo 0), para só sair com lote real do
usuário. Plano: [cadeia-dominial-plano.md](cadeia-dominial-plano.md). Lote fica em estado "aguardando orçamento"; API
responde `202` com `status_consulta: AGUARDANDO_ORCAMENTO`.

### 3. Leitura do orçamento

Comando agendado (sugestão: a cada 15 min no expediente, 1 h fora) que, para cada pedido em
`orcamento`, lê a listagem (`riEspiar('certidao')`). Ao ver `Aguardando Pagamento`, abre o
carrinho por `Gerar Pagamento` **uma vez**, lê a linha do protocolo `S…` (Qtd, Número, Valor) e
grava em `correlacao`: valor, versão (UUID), `orcado_em` (hora da mensagem ONR "realizou a
informação do valor"), `vence_em` = `orcado_em` + 3 dias corridos **menos 1 dia de folga**.
Rota nova no robô (`/onr/certidao/carrinho`): lista fechada com o único evento
`bt_gerarPagamento` da linha do pedido; nunca `btnConcluir`. A regex de `medir-pedido` não serve
(ela recusa `pagament`, logo recusaria o próprio botão). "Não debita" foi medido UMA vez: conferir
créditos antes e depois e parar se mudarem.

Status `Cancelado`/outro desconhecido → pedido `cancelado`, aviso, R$ 0.

### 4. Aprovação

Preço ao cliente = emolumento orçado + taxa PRÓPRIA da cadeia (`PrecoOnr::CADEIA`, desde 26/11/2026;
antes era a do inteiro teor), sem gastar cota. Cortesia nunca cobre emolumento
(`AcordoComercial::regra()`).

| Quem | Taxa | Execução (R$ 0,48) |
|---|---|---|
| Gratuito, tela e API | R$ 59,90 | soma |
| Essencial | R$ 14,90 | nossa |
| Profissional | R$ 9,90 | nossa |
| Escritório em diante, Integrador | R$ 7,90 | nossa |
| Plano sem degrau (investigativo) | tela: 59,90 com o desconto do plano, piso R$ 29,90; API: R$ 29,90 (`api.onr_taxas`) | soma |

1,5× a taxa do inteiro teor (Felipe, 26/11/2026): emolumento 2 a 4× maior, pago com nossos créditos
ONR antes do PDF, e operação mais longa. Varejo medido no mesmo dia: Certidão Expressa R$ 370 a R$ 398
fixo pela vintenária; o orçamento real de Taquaritinga (R$ 153,96) sai a R$ 214,34 no Gratuito.
A cadeia fica FORA de `PrecoOnr::FONTES` (cotação e frases das três não mudam); quem lê as quatro
usa `PrecoOnr::FONTES_COM_TAXA` (vitrine da API, Clara).

- Tela: card do pedido mostra valor, prazo e botões Aprovar / Cancelar.
- API: `GET /v1/consultas/{protocolo}` traz `orcamento: {emolumento, taxa, total, versao,
  vence_em}`; `POST /v1/consultas/{protocolo}/aprovar` com `{versao}`; `.../cancelar`.
- Aviso: WhatsApp (padrão de imagem + linhas com rótulo, sem emoji), e-mail, e webhook da conta
  quando `origem = api` (corpo só com protocolo e onde buscar, como hoje).
- Aprovar = lock transacional, versão vigente, prazo, saldo/cota conferidos, **débito único**
  ligado a lote e resultado (modelo `OrcamentoCertidao::aprovar`). Sem saldo → `402`/aviso, nada
  muda. Lembrete automático 24 h antes do vencimento.

### 5. Quitação (ato pago)

Job na fila `rpa` grava `AutorizacaoAtoPago` do lote (o "sim" do cliente é o pedido de usuário
que a regra crítica exige) e chama a rota nova `/onr/certidao/quitar {chave, protocolo, valor}`.
O robô: reabre o carrinho, confere **protocolo, quantidade 1 e valor == aprovado**, aciona
`btnConcluir` e captura a tela seguinte inteira (evidência redigida). Caminhos:

| Tela depois do Concluir | Ação |
|---|---|
| Débito em créditos, créditos caíram exatamente o valor | segue para `solicitada` |
| Recusa ANTES do clique (valor diferente, créditos insuficientes, carrinho com outro item) | não clica; estorno integral; alerta |
| Depois do clique, sem débito comprovado (PIX, boleto, erro, timeout) | **ambíguo**: sem segundo clique e **sem estorno automático**; fica em conferência humana, alerta ao Felipe. Ausência de resposta não prova ausência de débito (contrato do inteiro teor) |

Créditos insuficientes: checar ANTES do Concluir (créditos na tela ≥ valor); faltando, não
clicar, estornar e alertar ("comprar créditos"). 🔴 O primeiro pedido real é a medição do
`btnConcluir`: a tela capturada vai para o smokes.md e ajusta a tabela acima.

### 6. Emissão e entrega

Motor existente do inteiro teor: conferência a cada 30 s, PDF do mesmo protocolo, SHA-256,
código do validador, arquivo próprio, `documento_url` que não expira, webhook de conclusão
(`CertidaoPedidoService::concluir`). Prazo de emissão: 5 dias úteis (o que a tela do tipo 18
declara), não as 4 h do inteiro teor.

## Peças a criar ou mexer

| Peça | O quê |
|---|---|
| `RegistradoresCadeiaDominialFonte` | fonte nova, chave `registradores_cadeia_dominial`, `FonteDuasEtapas` + contexto, `pronta()` atrás de gate próprio |
| `EspecificacaoRegistradoresCadeiaDominial` | spec API `certidao-cadeia-dominial`, `integravel()` atrás do mesmo gate |
| `CatalogoApisProprias` | 1 linha |
| `OrcamentoCadeiaDominial` (ou generalizar `OrcamentoCertidao`) | estados, versão, aprovar, cancelar, expirar |
| Comando `onr:conferir-orcamentos` + scheduler | passo 3 e expiração |
| Job de quitação (fila `rpa`) | passo 5 |
| Rotas `/v1/consultas/{protocolo}/aprovar` e `/cancelar` | + `route:cache` |
| Tela: card no catálogo, pedido com bloco de orçamento | light/dark, desktop/celular |
| `docker/rpa-onr` | tipo parametrizado, `/onr/certidao/carrinho` (leitura), `/onr/certidao/quitar` (pago, exige autorização) |
| `config/consultas.php` | gate `CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO` (default false), intervalos |
| Docs | este arquivo, README ONR, catálogo, `docs/plataforma/api/`, `schema.md` (estados novos em `certidao_pedidos`) |

## Restrições

- 🔴 Nenhum robô gasta emolumento sem pedido de usuário ou ok do Felipe. Testes nunca chamam o
  robô real (camadas do `app-test`). Prova ponta a ponta paga só no primeiro pedido de cliente.
- O código do `rpa-onr` vem da imagem: entra no ar só com rebuild/publicação da imagem, com nó e
  fila ociosos e sessão ONR preservada (volume `/estado`). Nunca `docker cp` para caminho montado.
- Sessão ONR é única por conta: leitura de orçamento e quitação passam pela mesma fila serial do
  nó, nunca em paralelo com outro ato.
- Nenhum agente commita. Alterações ficam na working tree.

## Deixado ao construtor

- Generalizar `OrcamentoCertidao` ou criar classe irmã — escolher pela menor mexida no TJGO.
- Intervalo exato do sweep de orçamento e texto final das mensagens (seguir padrões existentes).
- Nome dos campos de `correlacao`, desde que versão, valor, `orcado_em` e `vence_em` existam.

## Log

- 23/11/2026 — opção A aprovada pelo Felipe; documento aprovado em 24/11 (todos, selo beta).
  Correções na releitura: ambíguo não estorna, allowlist do carrinho, motivação não medida.
  Decisões minhas: exige primeiro depósito como as demais do RI Digital (`ExigeDeposito`);
  `vence_em` com 1 dia de folga antes do cancelamento da ONR; só matrícula/CNM nesta fase.
- 24/11/2026 — implementado, portões FECHADOS e nada pago. Robô: `cadeia-pedido.js`, `cadeia-carrinho.js`,
  `cadeia-quitar.js` e rotas `/onr/cadeia/{preparar,pedido,carrinho,quitar}` (gate `RPA_ONR_CADEIA_PERMITIR`),
  ainda NÃO publicados na imagem. Laravel: `RegistradoresCadeiaDominialFonte` (estende a direta do inteiro
  teor para herdar a conferência), `OrcamentoCadeiaDominial` (estado novo `quitando`), `CadeiaDominialRobo`,
  jobs `AndarCadeiaDominialJob`/`QuitarCadeiaDominialJob`, `onr:conferir-orcamentos` (15 min), API beta
  `certidao-cadeia-dominial` (orçamento, pedido, `/aprovar`, `/cancelar`), tela `/app/consultas/cadeia-dominial`
  e card com selo Beta. Gate Laravel: `CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO`.
  Ajustes ao desenho: créditos ONR curtos devolvem (desde 10/12/2026 esperam a recarga até o prazo, ver Log); outro `NAO_PRONTO` (sessão, listagem) reagenda a cada
  15 min até `vence_em`; timeout HTTP, exceção ou job morto na quitação = conferência humana; orçamento da
  API não chama robô (disponibilidade se prova no pedido R$ 0). 🔴 A tela depois de `btnConcluir` segue
  NÃO medida: o primeiro pagamento real provavelmente cai em conferência humana (`hFormaPagtoEscolhida=False`).
- 24/11/2026 — revisão independente: corrigido (1) reserva atômica `quitar_em_voo` por pedido (3 workers na
  fila `rpa` permitiam estornar num job e pagar noutro), débito para pedido já encerrado vira alerta URGENTE e
  `quitacao_orfa`, conferência humana trava o estorno automático; (2) o nó confere de novo autorização e
  abandono DENTRO da fila, e sessão que não restaura é `NAO_PRONTO`; (3) card e aviso só usam a rota da tela
  se ela estiver no cache. 🔴 Ordem para ligar: `.env` com os dois portões → `config:cache` (app, workers,
  scheduler, worker-api) → `route:cache` → `queue:restart` e conferir PID novo (`docker top`) → publicar o
  robô com `RPA_ONR_CADEIA_PERMITIR=true`.
- 24/11/2026 19:30 — NO AR, a pedido do Felipe ("publica, só não paga nada"). Robô `rpa-20261124-onr-a-amd64`
  (254 testes no build; sessão PJ sobreviveu ao recreate), `.env` com `CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO=true`
  e `RPA_ONR_CADEIA_PERMITIR=true`, `config:cache` em 11 contêineres, `route:cache` (8 rotas), 9 workers com PID novo.
  Provas R$ 0: `POST /v1/consultas/certidao-cadeia-dominial` sem token = 401; preparar Taquaritinga 1º RI =
  SUCESSO (CNS 120055, prazo 5 dias úteis); Dourados 1º RI = `TIPO_INDISPONIVEL`; card BETA "Solicitar orçamento".
  🔴 Quitação real NÃO homologada: o primeiro cliente que aprovar é a medição da tela pós-`btnConcluir`, e créditos
  ONR (R$ 124,31 em 23/11) precisam cobrir o orçamento.
- 26/11/2026 — Pedido também pelo modal "Consultar matrícula" (chip Imóvel · matrícula, etapa de alvos), como
  3º serviço ao lado da visualização e do inteiro teor, a pedido do Felipe. Mesmo `solicitar`, agora respondendo
  JSON (`redirect_url` da tela de aprovação) quando o pedido vem por AJAX; municípios/cartórios do inteiro teor.
  Sem custo novo e sem robô nos testes. Fluxo do modal: `docs/produtos/consulta-cnpj/fluxo-por-alvo.md` §4.
- 26/11/2026 — Taxa própria (Felipe, depois de pesquisa de concorrência): 59,90 no Gratuito, 14,90/9,90/7,90
  nos degraus, 7,90 no Integrador, piso da API 29,90 (era a do inteiro teor, 39,90). Chave
  `registradores_cadeia_dominial` em `planos.onr.taxas`, `taxas_por_degrau`, `integradores.integrador.taxas`
  e `api.onr_taxas`. Vitrine da API passa a mostrar avulso/Integrador da cadeia; a Clara deixa de quebrar
  (`FaixaPrecoApi` lançava LogicException para o provider do RI Digital). Guia PDF da API lê a taxa nova.
- 30/11/2026 — A chave não estava na `ResultadoDetalhePresenter::ORDEM`: a tela própria manda o cliente para
  "Ver acompanhamento e documento" (detalhe do lote), e lá o pedido e o PDF não apareciam. Corrigido com a mesma
  regra do inteiro teor (fonte de dado, sem veredito; "Ver certidão (PDF)"). Teste: `CadeiaDominialTelaTest`
  (entregue e em emissão), conferido falhando com o código anterior. Nenhum pedido, robô ou débito no teste.
- 30/11/2026 — O PDF da cadeia passa pela cópia sem o requerente na tela e na API (`DocumentoSemRequerente`), como a
  matrícula e o inteiro teor (decisão do Felipe: sempre tirar). Mesmos limites de lá: remove só a linha textual
  `SOLICITADO POR:`; sem ela os bytes saem intactos e a assinatura vale. Não há PDF real de cadeia para medir.
- 10/12/2026 — Primeiro pedido real: #181 (Luan, conta 166, tela, 06/12; 1º RI de Limeira/SP, matrícula 12433,
  protocolo `P26120219149D`). Quatro defeitos achados antes do orçamento, corrigidos no mesmo PR:
  (1) **carrinho cego**: a listagem `lstPedidos.aspx` reabre com o último filtro da sessão (o inteiro teor filtra
  pelo próprio protocolo) e é paginada; desde 08/12 03:45 cada leitura deu "0 linhas" (126 vezes, só no log).
  `abrirCarrinho` agora filtra pelo protocolo (`filtrarPorNumero`, exportado de `listagem.js`) e confere o campo
  `txtNumero` antes de ler; filtro que não pega é `LAYOUT_DESCONHECIDO`. Leitura sem o pedido 4 vezes seguidas
  avisa o admin (`AVISO_CARRINHO_DESCONHECIDO`). (2) **lote em erro**: o lote nascia `processando` e a expiração
  de 20 min o fechava como `erro` (`lote_expirado`); agora nasce `concluido`, como o do monitor registral, e o
  estado é do pedido. (3) **invisível na trilha do admin**: sem `_fontes_meta`, a cadeia não tinha linha em
  `/app/admin/consultas`; agora tem, com status `em_orcamento`/`cancelado`, rótulo do pedido no cabeçalho e o
  detalhe (protocolo, orçamento, prazo, aprovação, pagamento) em `TrilhaCadeiaDominial`. (4) **aviso ao cliente**
  separava a taxa do emolumento; agora dá só o total, "já com o emolumento do cartório" (regra de 08/12).
  Mudanças de regra: créditos ONR curtos na quitação **não devolvem mais na hora**: o pedido espera a recarga até
  `vence_em` (fila, não recusa), com um alerta URGENTE ao admin; orçamento lido com atraso ganha ao menos 24 h
  para aprovar, nunca além de 3 dias do orçamento menos 2 h (`OrcamentoCadeiaDominial::vencimento`).
  🔴 Segue valendo: a tela depois de `btnConcluir` nunca foi medida; o 1º pagamento real deve cair em
  conferência humana. Robô na imagem só depois do merge e da release nova do `rpa-onr`.

