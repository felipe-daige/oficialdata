---
status: em-andamento
atualizado: 2026-08-21
owner: OficialData
tags: [rpa, api, contrato, comercial, manifesto, doc-automatica, versionamento]
---

# Contrato comercial de uma fonte — o que todo RPA declara para ser vendável

> 🟢 **1º PILOTO NO AR (2026-09-01): a fonte `cndt`.** `FonteComercial` (interface),
> `App\Services\Consultas\Manifesto\{ManifestoFonte,ManifestoCodigo}` e o DTO versionado
> `App\Services\Consultas\Dto\CndtResultadoV1` existem e são exercitados por teste. `CndtFonte`
> implementa `manifesto()`. Ver [`cndt-tst.md`](../../provedores/tst/cndt-tst.md) §6.5. O restante das 93 fontes segue
> por retrofit — esta spec continua sendo o alvo.
>
> Complementa o [`playbook-rpa-novo.md`](playbook-rpa-novo.md) §Fase 9 — lá está *quando* fazer,
> aqui está *o que exatamente* declarar.

## Por que existe

Medição de 2026-08-21, no código:

| Fato | Consequência |
|---|---|
| **83 das 93 fontes são InfoSimples revendida** | Commodity com intermediário. Cliente compara e vai direto |
| **10 fontes + os RPAs são próprios** | É o que tem margem, e o único que vale doc de produto |
| `Fonte::normalizar(array $raw): array` | Array cru, sem tipo, sem schema. **Nenhuma ferramenta de doc gera nada disso** |
| `PesquisaPreviaResultado` é DTO tipado `readonly` | A camada RPA já está certa. A fronteira `Fonte` é que perde |
| `config('consultas.codigos')` tem os 22 códigos 6xx | O catálogo de erro já existe e já é o da InfoSimples |
| 19 marker interfaces em `Contracts/` | A taxonomia de borda já existe — e **não é publicada** |

O gap não é de capacidade. É que a capacidade não está **declarada** num lugar de onde a doc, o
OpenAPI, o preço e o SLA saiam sozinhos.

## As três leis

### 1. O DTO tipado é o contrato. O array é uma view.

Hoje `normalizar()` devolve `array` e o DTO some. Inverter: a fonte devolve **DTO tipado**, e o
bloco de `resultado_dados` vira projeção derivada dele para a tela.

O padrão certo já existe em `app/Services/Rpa/Dto/PesquisaPreviaResultado.php`, inclusive com a
disciplina que nenhuma doc de concorrente tem:

> 🔴 Campo não raspado é `null`, **NUNCA** `0`. Um `vlTaxaIss` ausente que vire `0.00` fecha a conta
> do cliente errada e ninguém percebe até o fechamento do mês.

Enquanto a saída for `array`, doc automática é impossível e o cliente de API integra contra um
shape que ninguém prometeu.

### 2. Versão no contrato desde o primeiro pedido

O ONR chama o método oficial deles de `ConsultaPesquisaPrevia_v4`. Eles versionam **porque vendem**.

Fonte nova nasce `…ResultadoV1`. Custa zero agora. Sem isso, o dia em que o primeiro cliente
integrar é o dia em que nenhum campo pode mais mudar.

**Regra de quebra:** campo novo opcional é *minor*, e não muda a versão. Remover campo, renomear
campo ou mudar tipo é **`V2` nova, com a `V1` viva em paralelo por prazo declarado.**

### 3. Borda é declarada, não descoberta

Cada marker interface de `app/Services/Consultas/Contracts/` nasceu de um incidente com valor em
reais. Elas já são o diferencial — falta publicá-las.

## O manifesto

Uma declaração por fonte. Dela sai página de doc, OpenAPI, catálogo da vitrine, tabela de erros e
SLA. Nada duplicado, nada que possa divergir do código em silêncio.

```php
interface FonteComercial extends Fonte
{
    public function manifesto(): ManifestoFonte;
}

final class ManifestoFonte
{
    public function __construct(
        /** Chave canônica, igual à de `Fonte::chave()`. */
        public readonly string $chave,
        /** Versão DESTE contrato de saída: 'v1'. Nunca implícita. */
        public readonly string $versao,
        /** Nome que o cliente lê: 'Pesquisa Prévia de Bens'. */
        public readonly string $nomePublico,
        /** Órgão de origem: 'ONR — Operador Nacional do Registro'. */
        public readonly string $orgao,
        /** Uma frase: o que esta fonte responde. */
        public readonly string $descricao,
        /** Cobertura real e MEDIDA: ['SP','RJ',…] ou ['BR']. Nunca copiada da origem. */
        public readonly array $jurisdicao,
        /** ::class do DTO de ENTRADA — vira a seção "parâmetros" da doc. */
        public readonly string $entradaDto,
        /** ::class do DTO de SAÍDA — vira a seção "campos de resposta" e o schema do OpenAPI. */
        public readonly string $saidaDto,
        /** Códigos 6xx que ESTA fonte pode devolver, com o significado NELA. */
        public readonly array $codigos,
        /** Marcadores de borda implementados — viram cláusula de comportamento. */
        public readonly array $marcadores,
        /** Latência MEDIDA em produção, não estimada. Null até o primeiro pedido real. */
        public readonly ?int $latenciaP50Segundos,
        public readonly ?int $latenciaP95Segundos,
        /** Caminho do par request/response real gravado: é fixture de teste E exemplo da doc. */
        public readonly string $exemplo,
    ) {}
}
```

Preço **não** entra aqui: já existe em `precoPara()` / `precoReferencia()`, e fonte de emolumento é
`FontePrecoDinamico` — número fixo no manifesto seria uma segunda verdade.

### Cada campo vira o quê

| Campo | Vira |
|---|---|
| `nomePublico`, `orgao`, `descricao` | cabeçalho da página |
| `jurisdicao` | mapa de cobertura, e o filtro de aplicabilidade da vitrine |
| `entradaDto` | tabela de parâmetros + validação + schema de request |
| `saidaDto` | tabela de campos de resposta + schema de response |
| `codigos` | tabela de erros **desta** fonte, com estorno declarado |
| `marcadores` | seção "comportamento": assíncrono, expediente, idempotência, estorno |
| `latencia*` | "tempo médio" e o `timeout` sugerido ao cliente |
| `exemplo` | bloco de exemplo da doc **e** fixture do teste |
| `versao` | seção de compatibilidade |

🔴 **Exemplo e fixture são o MESMO arquivo.** Se forem dois, divergem, e a doc passa a mentir sem
quebrar teste nenhum.

## O envelope de saída

Compatível com a InfoSimples, campo a campo — não por admiração, por migração: cliente que já
integra lá troca base URL e token, e nada mais.

```json
{
  "code": 200,
  "code_message": "…",
  "header": { "billable": true, "price": 22.95, "api_version": "v1" },
  "data_count": 1,
  "data": [ { } ],
  "site_receipts": [ "…" ],
  "errors": []
}
```

Como hoje, **HTTP é sempre 200 e o resultado real está em `code`** — ver
`app/Services/Consultas/Providers/InfoSimplesProvider.php:52`. Um cliente que já trata isso continua
tratando igual.

### Síncrona, com orçamento de tempo

A InfoSimples resolve origem lenta com um `timeout` **declarado pelo cliente na chamada**, teto de
600 s, e devolve `605` quando estoura (`InfoSimplesProvider.php:36-45`). Não é conexão pendurada às
cegas: é contrato de tempo.

Os ~60 s da Pesquisa Prévia cabem nisso com folga — dos quais **85 % é a origem pensando** e
intocável (medido, [`playbook-rpa-novo.md`](playbook-rpa-novo.md) §Fase 5).

Fonte que **não** cabe nesse teto é a que implementa `FonteEsperaCurta` ou
`FonteEntregaEmHorasUteis`, e aí o contrato é outro: `202` + protocolo, com previsão de entrega.
A escolha não é de estilo — é o marcador que a fonte declara.

## Catálogo de códigos

Já existe em `config('consultas.codigos')`. O que falta é publicá-lo **com a regra de dinheiro
junto** — é isso que a InfoSimples não faz.

| Classe | Códigos | Significa | Estorna? | Retenta? |
|---|---|---|---|---|
| `sucesso` | 200 | entregou | — | — |
| `nao_encontrado` | 612 | a origem respondeu: nada consta | não | não |
| `indeterminado` | 611 | a origem não conseguiu emitir pela internet. **Não é irregularidade** | não | não |
| `erro_participante` | 608, 619, 620 | a origem recusou os DADOS do pedido | **não** | sim |
| `retry` | 600, 605, 609, 610, 613, 614, 615, 618 | instabilidade | sim | sim |
| `fatal` | 601, 602, 603, 604, 606, 607, 617, 621, 622 | defeito de integração | sim | não |

🔴 **`erro_participante` é a única classe que não estorna** — a origem respondeu, recusando. Por
isso pré-condição faltando **nossa** tem de ser `fatal`, nunca `erro_participante`: senão é defeito
nosso cobrado do cliente ([`playbook-rpa-novo.md`](playbook-rpa-novo.md) §6.3).

**Permanentes:** 602 e 603 não se curam por sonda (slug fora do catálogo, serviço não habilitado na
conta). Abrem o breaker e viram falha conclusiva na hora, sem entrar na escada de backoff.

Fonte que reinterpreta um código declara `FonteComDiagnostico` — o `620` do gov.br é "autorize o
serviço uma vez" e o `620` da Receita é "não tenho dados sobre este imóvel". Mesmo número, consertos
diferentes, e o texto global mandava o cliente resolver o que não tinha solução **depois de pagar**.

## Marcadores de borda e o que cada um promete ao cliente

| Marcador | Cláusula publicada |
|---|---|
| `FonteEsperaCurta` | aceita na hora, responde em minutos de relógio. `202` + protocolo; a origem atende de madrugada |
| `FonteDuasEtapas` | etapa 1 protocola, etapa 2 confere dias úteis depois. Devolve protocolo |
| `FonteEntregaEmHorasUteis` | prazo em hora **útil**, não de relógio. Previsão publicada pela origem |
| `FonteEntregaEmail` | etapa 2 chega por e-mail; não há endpoint de polling |
| `FonteNaoIdempotente` | 🔴 **repetir gasta dinheiro na origem.** `tries = 1`, sem retry automático. Exige `idempotency_key` |
| `FontePrecoDinamico` | preço depende do alvo. Cliente **tem** de orçar antes (BH R$ 9,79 · SP R$ 22,95 · RJ R$ 52,18) |
| `FonteVendaBloqueada` | a origem recusaria este pedido agora. Recusa **antes** de cobrar, e diz quando libera |
| `FonteBloqueioReembolsavel` | bloqueio da origem que não entregou nada: **estorna**, apesar de `billable: true` |
| `FonteProvedorComFila` | custo sai do nosso saldo pré-pago. Sem caixa, o pedido **represa**, não falha |
| `FontePaginada` | resposta em páginas; página além da 1ª é chamada cobrada, sob demanda |
| `FonteCodigoNoPdf` | o documento carrega código de autenticidade, e ele vem no payload |
| `FonteComDiagnostico` | esta fonte reinterpreta códigos da origem |
| `FonteContextoPedido` | a etapa 2 não identifica o objeto sozinha; o contexto viaja do pedido |
| `FonteProcessual` | consulta processos e extrai movimentações |

🔴 **Marcador não declarado é promessa quebrada.** `FonteNaoIdempotente` existe porque um `605`
volta com `billable: false`, o motor classificou como reteste seguro, e um `matric/pedido`
protocolaria um SEGUNDO ato pagando o emolumento duas vezes. Numa API pública o mesmo defeito
acontece com o retry do **cliente**, que você não controla.

## O teto que morde quando vender

Invariante 3 da camada RPA: **mutex por conta**. Uma conta na origem, corridas serializadas,
~72 s por pedido ponta a ponta.

**≈ 50 pedidos/hora. Teto duro, por origem.**

Está certo para o estágio de hoje. Mas dez clientes de API chamando junto entram numa fila só, e
descobrir isso com cliente pagando é o pior momento. As duas saídas, ambas a decidir **antes** de
vender:

1. **Pool de contas por origem** — mais contas, mutex por conta, roteamento por disponibilidade.
2. **Fila com prazo declarado no contrato** — "entrega em até X", e o X é honesto sobre o teto.

Toda fonte nova declara sua capacidade medida. Sem isso o SLA é chute.

## Checklist — fonte pronta para vender

- [ ] DTO de saída **tipado, `readonly`, versionado** (`…ResultadoV1`)
- [ ] `null` para campo não lido — **nunca** `0` nem string vazia
- [ ] `normalizar()` derivado do DTO, não o contrário
- [ ] `manifesto()` completo, sem campo inventado
- [ ] `jurisdicao` **medida**, não copiada da origem
- [ ] Códigos mapeados no catálogo 6xx, com estorno declarado por classe
- [ ] Marcadores de borda declarados (não implícitos no código)
- [ ] Latência p50/p95 medida no primeiro lote real
- [ ] Capacidade/hora declarada, e o mutex documentado
- [ ] Exemplo real gravado — **o mesmo arquivo** serve de fixture e de doc
- [ ] Exercitado por `ProcessarConsultaJob::dispatchSync`, não só pelo provider
- [ ] Página de doc gerada do manifesto, conferida contra o exemplo

## Decisões

| Data | Decisão | Por quê |
|---|---|---|
| 2026-08-21 | Envelope **compatível com InfoSimples** | 83 das 93 fontes já são deles; cliente migra trocando base URL |
| 2026-08-21 | Doc **gerada do manifesto**, não anotada à mão | Anotação diverge do código com o tempo; foi o motivo de descartar L5-Swagger |
| 2026-08-21 | Spec escrita **antes** do RPA nº 2 | Retrofitar 93 fontes é o trabalho caro; RPA novo nascer certo é barato |

## Log

- **2026-09-01** — 1º piloto: a fonte `cndt` (RPA TST). `FonteComercial` + `ManifestoFonte`/
  `ManifestoCodigo` + `CndtResultadoV1` (`readonly`, versionado, `null` nunca `0`) + `CndtConsultaV1`
  (entrada). `CndtFonte::manifesto()` completo; `normalizar()`/`mapearSucesso()` passam a derivar do
  DTO no ramo `rpa_cndt` (a projeção `projetarBloco()` é idêntica ao mapeamento antigo — zero
  regressão). Escopo do piloto: só o ramo próprio (o fallback InfoSimples da `cndt` antecede o
  contrato); marcadores textuais (sem `FonteCodigoNoPdf` ainda); `manifesto.codigos` **documenta** o
  mapa para o catálogo 6xx sem renumerar o provider. Detalhe: [`cndt-tst.md`](../../provedores/tst/cndt-tst.md) §6.5.
- **2026-08-21** — Doc criado. Gap medido no código: `normalizar(): array` impede doc automática;
  19 marcadores de borda existem e não são publicados; catálogo 6xx já implementado e não publicado.
  Nada implementado ainda.
