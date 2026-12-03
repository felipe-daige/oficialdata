---
status: em-andamento
atualizado: 2026-12-03
owner: Felipe
tags: [plataforma, api, relatorios, ficha-do-imovel]
---

# Relatórios pela API

Os relatórios prontos (R2 "Posso comprar?", R2 "Pronto para anunciar" e R3 "Busca de bens") para
parceiro. Nasceu para a Ficha do Imóvel, que passa a ter banco e servidor próprios e só fala com a
OficialData por aqui. Código: `RelatoriosApiController`, `RelatoriosApi`, `config/api.php` (`relatorios`).

## Quem entra

Fora do catálogo de APIs: só conta listada em `API_RELATORIOS_CONTAS` (ids de `accounts`), com a API
liberada e token `consultas:todas`. Outra conta recebe `403`. Listas vazias = fechado.

- `API_RELATORIOS_ISENTAS`: contas que não pagam nada, nem o cartório (Felipe, 03/12/2026, só para a
  Ficha do Imóvel). O cartório sai do caixa da OficialData no ONR.
- `API_RELATORIOS_ISENTAS_TETO_DIA` (padrão 500): reais de cartório por dia de São Paulo, por conta
  isenta. Sem débito não há saldo que limite um token vazado; este é o limite. Pedido que falhou conta.
- `API_RELATORIOS_MARCA_FICHA`: contas que podem pedir o PDF com `marca: ficha`.

## Rotas

| Rota | O que faz | Cobra |
|---|---|---|
| `GET /v1/relatorios/opcoes` | cidades com IPTU e preço por estado da busca de bens | não |
| `POST /v1/orcamento/relatorio-imovel` · `relatorio-bens` | `nosso`, `emolumento`, `total`, `desconto_sobre`, `piso`, `liberado`, `motivo` | não |
| `POST /v1/relatorios/relatorio-imovel` · `relatorio-bens` | abre o relatório, `202` com o protocolo | sim, menos a conta isenta |
| `GET /v1/relatorios/{protocolo}` | status, etapa, motivo, `devolvido`, `em_conferencia`, `documento_url` e, pronto, `resultado` (`semaforo`, `gatilhos[]{cor,texto}`, `termometro{faixa,contagens}`, `iptu_negativa`, `paginas`) | não |
| `GET /v1/relatorios/{protocolo}/documento` | o PDF arquivado | não |

Imóvel: `modo` (`compra` ou `anunciar`), `imovel{matricula,cartorio,municipio,uf}`,
`vendedores[]{documento,nome,nascimento?}`, `iptu_prefeitura?`, `iptu_inscricao?`.
Bens: `documento`, `nome`, `finalidade`, `ufs[]`. No pedido, também `referencia`, `emolumento_max` (recusa se o
cartório subiu depois que o cliente pagou) e, se liberada, `marca`.

O desconto do plano do parceiro vale só sobre `desconto_sobre` e nunca abaixo de `piso`: preço ao cliente =
`max(desconto_sobre × (1 − desconto), piso) + (nosso − desconto_sobre) + emolumento`.

Erros: `402` sem saldo, `403` conta fora da lista, `404` protocolo de outra conta ou sem PDF, `422`
dado inválido, venda travada ou teto do dia.

## Regras que não podem cair

- **`referencia` é a idempotência**, gravada em `composicao.referencia_parceiro`: repetir devolve o mesmo
  relatório, em qualquer status e sem prazo. Ela também substitui a guarda de pedido aberto por imóvel:
  os clientes do parceiro usam a mesma conta, e a guarda antiga daria a um o relatório do outro.
- **Todo estorno de relatório passa por `RelatorioPedidoService::devolver`**, que não credita conta
  isenta. `preco_cobrado` e o que voltou continuam registrados: o parceiro devolve ao cliente dele por
  `devolvido`.
- A marca entra na mesma transação que abre o pedido, antes de o job sair.
- Travas de sempre (caixa do ONR, duplicata, liberação) valem para todos e aparecem no orçamento.

## Documentos do ONR (03/12/2026)

Pesquisa prévia, matrícula e inteiro teor avulsos, para a Ficha do Imóvel vender na loja dela. Código:
`DocumentosApiController`, `DocumentosApi`. **Só conta listada E isenta** (`API_RELATORIOS_CONTAS` e
`API_RELATORIOS_ISENTAS`): do lado de cá não há débito, então conta que paga recebe `403`.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/{doc}` | `taxa`, `execucao`, `nosso`, `emolumento`, `total`, `desconto_sobre`, `piso`, `liberado`, `motivo` | não |
| `POST /v1/documentos/{doc}` | abre o lote a R$ 0, `202` com o protocolo; `referencia` (até 32) e `emolumento_max` obrigatórios | não |
| `GET /v1/documentos/{protocolo}` | `status` (`processando`, `pronto`, `falhou`), `motivo`, `devolvido`, `preco`, `em_conferencia`, `prazo`, `documento_url` | não |
| `GET /v1/documentos/{protocolo}/arquivo` | o documento arquivado; matrícula e certidão sem o requerente | não |

`{doc}`: `pesquisa-previa` (`documento`, `nome`, `uf`, `finalidade`), `matricula` e `inteiro-teor`
(`imovel{matricula,cartorio,municipio,uf}`, `solicitante{documento,nome}`).

- **Preço = o do Gratuito na tela da OficialData** (Felipe, 03/12/2026): `PrecoOnr::detalhar` com `user_id` 0,
  nunca pelo plano da conta parceira. Taxa 29,90 (prévia e matrícula) ou 39,90 (inteiro teor), execução
  0,48 na matrícula e no inteiro teor, mais o cartório. `desconto_sobre` = taxa; `piso` = `api.onr_taxas`.
- O lote é o do relatório sem o relatório (`LoteRelatorio::abrirLote`): `origem = parceiro`, sem débito e
  com preço de venda zero, então o estorno por fonte também é zero. `tab_id = doc-{referencia}` é a
  idempotência; `resultado_resumo.documento_parceiro` guarda referência e preço e sobrevive ao fechamento.
- O teto do dia é um só para relatórios e documentos (`CartorioIsentoHoje`), com o mesmo lock.
- `falhou` sem prova de que o cartório cobrou: `devolvido = preco`. Com sinal de cobrança (custo de
  provedor, número de pedido, protocolo de documento), `em_conferencia = true` e `devolvido = 0`.
- O comprovante da prévia é impresso depois do fechamento: entregue sem arquivo ainda é `processando`.

## Log

- 2026-12-03: documentos do ONR para parceiro isento (pesquisa prévia, matrícula, inteiro teor). Nenhum
  pedido real ainda.

- 2026-12-03: aberta só para a conta 161 (Ficha do Imóvel, isenta). Orçamento e `opcoes` provados em
  produção, R$ 0. Nenhum pedido real pela API ainda.
- 2026-12-03: API criada, fechada (listas vazias). Nenhum pedido real pela API ainda.
