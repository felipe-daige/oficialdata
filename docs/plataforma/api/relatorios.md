---
status: em-andamento
atualizado: 2027-01-01
owner: Felipe
tags: [plataforma, api, relatorios, ficha-do-imovel]
---

# Relatórios pela API

Os relatórios prontos (R2 "Posso comprar?", R2 "Pronto para anunciar", Kit da escritura e R3 "Busca de bens") para
parceiro. Nasceu para a Ficha do Imóvel, que passa a ter banco e servidor próprios e só fala com a
OficialData por aqui. Código: `RelatoriosApiController`, `RelatoriosApi`, `config/api.php` (`relatorios`).

## Quem entra

Fora do catálogo de APIs: só conta listada em `API_RELATORIOS_CONTAS` (ids de `accounts`), com a API
liberada e token `consultas:todas`. Outra conta recebe `403`. Listas vazias = fechado.

- `API_RELATORIOS_ISENTAS`: contas que não pagam nada, nem o cartório (Felipe, 03/12/2026, só para a
  Ficha do Imóvel). O cartório sai do caixa da OficialData no ONR.
- `API_RELATORIOS_ISENTAS_TETO_DIA` (padrão 500): reais de cartório por dia de São Paulo, por conta
  isenta. Sem débito não há saldo que limite um token vazado; este é o limite. Pedido que falhou conta.
- `API_RELATORIOS_MARCA_FICHA`: contas que podem pedir PDFs de relatórios e consultas avulsas de pessoa com `marca: ficha`.

## Leilões de São Paulo

`GET /v1/leiloes/sao-paulo` usa o mesmo acesso dos documentos da Ficha. A conta precisa estar em `API_RELATORIOS_CONTAS` e `API_RELATORIOS_ISENTAS`, com API liberada e token `consultas:todas`. A leitura é gratuita e dispensa referência de pedido. A rota fica fora do catálogo e do sitemap.

HTTP 200 com `header.billable=false`, `header.price=0` e `data_count` igual ao número de anúncios abertos. Neste endpoint `data` é o objeto do mapa. Antes da primeira publicação a resposta tem este conteúdo em `data`.

```json
{"cidade":"São Paulo","uf":"SP","atualizado_em":null,"fontes":[],"leiloes":[]}
```

- `atualizado_em` é a publicação mais recente em UTC. Cada item de `fontes` traz `chave` (`mega`, `zuk`, `biasi`, `frazao`, `globo`, `grupolance`, `web`, `judiciais` ou `dlance`), `nome`, `total` ainda aberto e `atualizado_em` da própria fonte.
- Cada item de `leiloes` traz `id` (fonte e código separados por hífen), `fonte`, `leiloeiro`, `url`, `titulo`, `tipo`, `modalidade`, `endereco`, `logradouro`, `numero`, `complemento`, `bairro`, `cep`, `lat`, `lon`, `posicao` (`lote` ou `quadra`), `area` em m², `area_tipo` (`privativa`, `total` ou `terreno`), `datas`, `avaliacao`, `ocupacao`, `alertas`, `fotos` e `referencia`. Campos indisponíveis vêm como `null`. `fotos` é uma lista de até 10 endereços no servidor do leiloeiro, vazia sem foto e ausente em carga anterior a 02/01/2027.
- `datas` mantém apenas praças vigentes ou futuras, com `ordem`, `data` ISO 8601 com fuso e `valor` em reais. Um anúncio sai da lista ao vencer a última praça.
- `alertas` admite `parte_ideal`, `nua_propriedade`, `usufruto`, `direitos`, `so_condominos` e `limite_renda`. A [referência pelo ITBI](../../produtos/leiloes.md) é nula ou contém `nivel` (`predio`, `predio_area_estimada` ou `rua`), `valor_m2`, `valor`, `minimo`, `maximo` em reais, `vendas` (quantidade), `meses` (período das vendas, 12 ou 24) e `dados_ate` (AAAA-MM-DD).

## Crédito Completo para a Ficha

- [x] 30/12/2026 | Liberação administrativa e explícita por ID em `API_RELATORIOS_CREDITO_COMPLETO_CONTAS` (`api.relatorios.credito_completo_contas`). A porta privada de documentos continua exigindo conta parceira isenta e token habilitado. A lista específica começa vazia. Os preços da Serasa e da Quod vêm da tabela avulsa provisória.
- CPF e CNPJ usam `POST /v1/orcamento/documento/credito-completo` e `POST /v1/documentos/credito-completo`. Envie `documento` e `nome`, com `nascimento` se a fonte exigir. No pedido, envie também `referencia` idempotente e `finalidade`. `GET /v1/documentos/{protocolo}` usa o envelope dos documentos do parceiro. Com `status: pronto`, leia `data[0].resultado.credito` e baixe o PDF em `data[0].documento_url`. `data[0].devolvido` soma o rateio das fontes sem resposta.
- Em locação e compra, os POSTs de orçamento e pedido aceitam `credito_completo: true`. O orçamento acrescenta a linha numérica `credito_completo` ao mesmo objeto que já traz `total`. Compra aplica a opção aos vendedores informados. Locação aplica a opção ao inquilino.

Campos exatos de `resultado.credito`, com valores monetários em reais e listas vazias quando não houver itens.

| Campo | Tipo e conteúdo |
|---|---|
| `tipo` | String `completo` |
| `total`, `quantidade`, `parcial`, `nada` | Número do total detalhado sem repetir, inteiro com o número de dívidas deduplicadas, booleano para detalhamento ou valor insuficiente, booleano de ausência de apontamentos nas bases consultadas com resposta conclusiva |
| `bases[]` | `{chave, nome, consultada, respondeu, data, quantidade, score}`, na ordem `boavista`, `serasa`, `quod`. `data` é string ou nulo, `quantidade` é inteiro ou nulo. `score` é nulo ou `{valor: inteiro, faixa: string|null, motivo: string|null, escala: {minimo: inteiro, maximo: inteiro}|null}` |
| `dividas[]` | `{credor: string|null, valor: número|null, data: string|null, bases: string[]}`, com data em `DD/MM/AAAA` |
| `credores[]` | `{credor: string|null, quantidade: inteiro, valor: número|null, ultima_data: string|null, bases: string[]}` |
| `protestos` | Nulo ou `{quantidade: inteiro, valor: número|null, fonte: "protestos"|"serasa"}` |
| `consulta_protestos` | Nulo ou `{data: string|null, respondeu: booleano}`, estado da consulta própria de protestos, inclusive quando o resumo veio da Serasa |

## Fila e requisições por conta

- [x] Os documentos e relatórios da API usam `api.relatorios.fila` (`API_RELATORIOS_FILA`, padrão `parceiro`).
  O `worker-parceiro` tem duas réplicas. A sonda `api:sonda-fila` avisa aos 10 minutos do job disponível
  mais antigo (`api.relatorios.sonda_idade_maxima_minutos`). Ao renomear a fila, ajuste também o comando do worker.
- O [CIB](../../provedores/receita-federal/cib.md) em fila aguarda até 20 s na primeira passagem. Sem resposta, preserva o pedido e libera o worker. A próxima tentativa ocorre após 30 s.
- A origem fica em `documento_parceiro` ou em `composicao.referencia_parceiro`, replicada como indicador
  `resultado_resumo.relatorio_parceiro` nos lotes de relatório. Ela acompanha as etapas, a leitura, as
  retomadas do ONR, o reteste de pendências e a expansão de páginas. O relatório da tela continua na
  `default` mesmo na mesma conta. A busca processual nacional segue na `api-busca`.
- `API_RATE_LIMIT_CONTAS="12:600,40:300"` define requisições por minuto por ID de conta.
  A conta 12 do exemplo pode fazer até 600 no conjunto de tokens, com o mesmo limite em cada token.
  Fora do mapa valem os limites gerais de 60 por token e 120 por conta. A restrição de origens continua independente.

## Teto de cartório

- [x] A conta isenta pode continuar orçando e pedindo ao atingir o teto. O pedido mantém o protocolo e o status habitual. Os GETs `/v1/documentos/{protocolo}` e `/v1/relatorios/{id}` retornam `espera: "cartorio"` durante a espera e `null` nos demais casos. O preço máximo autorizado continua obrigatório onde já era exigido.
- `TetoCartorioParceiro` soma emolumentos de relatórios e documentos liberados no dia de São Paulo sob a mesma trava por conta. A aprovação da cadeia entra na liberação do pagamento. A pesquisa nacional espera pela soma das UFs. O relatório espera inteiro. Itens gratuitos seguem sem consumir teto.
- `espera_teto` fica no resumo do lote, também na correlação de pedidos ONR e na composição de relatórios. Os dados para retomar consultas ficam cifrados e saem na liberação. Não há devolução por tempo de fila.
- `php artisan parceiro:retomar-teto` roda a cada cinco minutos (no minuto 4 de cada cinco, fora do :00 cheio do agendador) sem sobreposição, por ordem de chegada. Um pedido maior que o teto pode sair sozinho como primeiro do dia seguinte, com aviso ao administrador.
- `php artisan parceiro:liberar-teto 200` acrescenta R$ 200 ao teto das contas isentas até a meia-noite de São Paulo e roda a retomada imediatamente. A chave é `api:teto-extra:{Y-m-d}`.
- E-mail e Telegram avisam por conta ao atingir 80% e na primeira espera do dia. Depois de duas horas de espera há no máximo um lembrete por hora.

## Rotas

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/andamentos` | [Andamentos em lote](#andamentos-em-lote) de até 200 relatórios e documentos | não |
| `GET /v1/relatorios/saude` | Saúde das fontes dos relatórios e documentos do parceiro | não |
| `GET /v1/relatorios/opcoes` | cidades com IPTU, preço por estado da busca de bens e `escritura_ufs` (mapa do kit da escritura) | não |
| `POST /v1/orcamento/relatorio-imovel` · `relatorio-bens` · `relatorio-inquilino` | `nosso`, `emolumento`, `total`, `desconto_sobre`, `piso`, `liberado`, `motivo` | não |
| `POST /v1/relatorios/relatorio-imovel` · `relatorio-bens` · `relatorio-inquilino` | abre o relatório, `202` com o protocolo | sim, menos a conta isenta |
| `GET /v1/relatorios/{protocolo}` | status, etapa, motivo, `devolvido`, `devolvido_cartorio`, `em_conferencia`, `documento_url` e, pronto, `resultado` (`semaforo`, `gatilhos[]{cor,texto}`, `termometro{faixa,contagens}`, `iptu_negativa`, `paginas`; no Posso comprar? e nos modos rurais também `pessoas[]` e `processos_onus[]`, ver abaixo; no rural, `mapa`, `papeis`, `perguntas` e `antes_de_assinar`; no kit da escritura, `documentos[]` sem `semaforo`; no inquilino também `rotulo`, `fiador{cor,rotulo,gatilhos[]}` e `garantia`); no inquilino, `fiador_em_conferencia` (a matrícula do fiador ficou em conferência no cartório e o PDF saiu sem ela) e `fiador_documento_tardio` (ela chegou depois, e fica no pedido) | não |
| `GET /v1/relatorios/{protocolo}/documento` | o PDF arquivado | não |
| `POST /v1/relatorios/{protocolo}/marca` | relatório da Ficha pronto (`marca: ficha`): o PDF de novo com `marca_cliente` (nome, contato, logo em base64), montado do que já está guardado (`RelatorioComMarca`, sem consulta); o pedido e o PDF entregue não mudam; só para as contas de `api.relatorios.marca_ficha` (16/12/2026) | não |

Imóvel: `modo` (`compra`, `anunciar`, `escritura`, `vigia`, `regular`, `terra`, `arrendar`, `garantia`), `imovel{matricula,cartorio,municipio,uf}`,
`vendedores[]{documento,nome,nascimento?,uf?}`, `iptu_prefeitura?`, `iptu_inscricao?`. `uf` do vendedor é o
domicílio dele. Em `modo=terra`, informe também `car` no formato UF-IBGE7-HASH32, com
`nirf` opcional de oito dígitos e `ccir{codigo_imovel,uf_sede,municipio_sede}` opcional.
Veja [o contrato do modo terra](#posso-comprar-esta-terra-25122026) e [as entradas de arrendamento e garantia](#arrendamento-e-garantia-rural).
Bens: `documento`, `nome`, `finalidade`, `ufs[]`.
Inquilino (R4, "Posso alugar?"): `documento`, `nome?`, `uf`, `aluguel`, `aceite` (só no pedido), `finalidade?`
(padrão `relatorios.inquilino.finalidade_padrao`) e `fiador?{documento,nome,nascimento?,imovel{matricula,cartorio,municipio,uf}}`.
Com fiador, `emolumento` é o da matrícula do imóvel dele e `nosso` já soma os R$ 39 do fiador; no `resultado`,
`semaforo` e `gatilhos` continuam os do inquilino. No pedido, também `referencia`, `emolumento_max` (recusa se o
cartório subiu depois que o cliente pagou) e, se liberada, `marca`. Com `marca: ficha`, também
`marca_cliente{nome, contato?, logo?}` (logo PNG, JPG ou WebP em base64): a marca da imobiliária do plano da Ficha,
refeita em PNG de até 600×200 e guardada por conteúdo em `relatorios/marcas/` (`MarcaCliente`). Sozinha, ou com
arquivo que não é imagem, dá `422`.

O desconto do plano do parceiro vale só sobre `desconto_sobre` e nunca abaixo de `piso`: preço ao cliente =
`max(desconto_sobre × (1 − desconto), piso) + (nosso − desconto_sobre) + emolumento`.

Erros: `402` sem saldo, `403` conta fora da lista, `404` protocolo de outra conta ou sem PDF, `422`
dado inválido ou venda travada.

## Andamentos em lote

`POST /v1/andamentos` usa a autorização dos relatórios e consome uma requisição. As listas são opcionais. Envie até 200 IDs inteiros positivos no total, incluindo repetições. Acima disso a API responde `422`. Exemplo de corpo com dados de teste.

```json
{"relatorios":[1,2,3],"documentos":[1,2]}
```

Trecho `data[0]` da resposta sem cobrança.

```json
{
  "relatorios": {
    "1": {"status":"fila","atualizado_em":"2026-12-23T20:15:52+00:00","espera":null},
    "2": {"status":"fila","atualizado_em":"2026-12-23T20:15:52+00:00","espera":null},
    "3": {"status":"fila","atualizado_em":"2026-12-23T20:15:52+00:00","espera":null}
  },
  "documentos": {
    "2": {"status":"falhou","atualizado_em":"2026-12-23T20:15:52+00:00","espera":null},
    "1": {"status":"processando","atualizado_em":"2026-12-23T20:15:52+00:00","espera":null}
  }
}
```

Cada mapa contém somente protocolos da API da própria conta. IDs ausentes, da tela ou de outras contas são omitidos. Mapa vazio sai como `{}`.
O status segue a leitura individual. `espera` vale `cartorio` quando há `espera_teto` e `null` nos demais casos.
`atualizado_em` usa o maior horário de atualização entre o pedido, os lotes e suas peças, inclusive as UFs da pesquisa nacional. Compare os três campos para decidir quando buscar o GET detalhado.
A leitura agrupa os registros por tabela e não chama provedores. Quando o PDF de pessoa ainda precisa de montagem local, o lote enfileira essa montagem e mostra `processando` até o arquivo ficar pronto. O GET individual pode concluir a montagem na própria chamada.

## Saúde das fontes

`GET /v1/relatorios/saude` usa a mesma lista de contas e o mesmo Bearer `consultas:todas` dos relatórios.
Retorna `401` sem token ou `403` para conta ou escopo sem acesso. A resposta tem `header.billable: false`,
`header.price: 0.0`, `data_count: 1` e `data` como objeto, conforme este contrato. O snapshot tem cache interno
de 60 segundos. A leitura usa configuração e registros locais, sem abrir lote, emitir documento, chamar origem ou robô.

O painel da Ficha espera até três segundos pela API e guarda a última leitura boa. Em 20/12,
com o servidor sob carga, uma leitura sem cache levou 10,69 s. A etapa de estados da vitrine
sozinha executou 58 consultas em outra medição. Para evitar esse trabalho, a API pede ao catálogo
só a disponibilidade e o motivo das fontes dos produtos do parceiro. Usa o mesmo cálculo da
vitrine para pausas, manutenção, liberação por conta e janela comercial. Dispensa os preços,
cotas, logotipos e o autor da última edição. As fontes técnicas fora da vitrine e os dados das
últimas 24 horas continuam fazendo parte da resposta.

| Campo | Conteúdo |
|---|---|
| `data.gerado_em` | Data e hora da leitura em ISO 8601 UTC |
| `data.produtos[]` | `chave`, `status`, `fora_para` (lista de `PF`/`PJ` para quem o produto não sai), lista de chaves `fontes`, subconjunto `essenciais` e `essenciais_por_pessoa` (`{PF: [...], PJ: [...]}`) |
| `data.produtos[].fontes_cobertas` | Chaves de fontes indisponíveis que uma alternativa operacional cobre nessa composição. Lista vazia quando nenhuma se aplica. |
| `data.fontes[]` | `chave`, `nome`, `status`, `mensagem`, `desde` em UTC e `previsao` como data `AAAA-MM-DD`. Mensagem, detecção e previsão podem ser nulas. Inclui `ultimas_24h` e `tempo_mediano_s`. |

Para uma fonte `operacional` sob controle automático que ainda guarda uma mensagem de incidente,
a resposta mantém `mensagem`, `desde` e `previsao` com valor `null`. Uma nota publicada manualmente
e os dados de incidentes em curso continuam visíveis. Sem mensagem residual, a API conserva as
datas existentes. A regra vale apenas para a resposta do parceiro. O histórico, os estados das
fontes e dos produtos e as métricas permanecem intactos.

A chave do produto é `relatorio-imovel:{modo}`, `relatorio-bens`, `relatorio-inquilino`, `documento:{doc}`
ou `documento:certidao:{chave}` para certidões por tipo. `fontes` reúne as dependências da composição
para PF, PJ e todas as UFs atendidas, incluindo candidatas de reserva e fontes temporariamente indisponíveis.
O diagnóstico usa as chaves comerciais da OficialData.

Para exibir os problemas de um produto, retire de sua lista de alertas as chaves em `fontes_cobertas` antes de limitar a quantidade exibida. A lista geral continua mostrando a situação de cada origem. Quando o mesmo item reúne mais de um produto da API, aplique o filtro separadamente antes de reunir as fontes. Leituras antigas podem omitir o campo. Nesse caso, considere a lista vazia.

O status de cada fonte vem de `StatusIntegracoesService`, a mesma leitura de `/app/status`: `operacional`,
`degradado`, `fora` ou `manutencao`. No produto, fonte essencial `fora` ou `manutencao` para PF e para PJ dá status `fora`; se ela só vale para um tipo (a CND federal do vendedor PJ no kit da escritura, o cadastro do CNPJ na busca de bens), o produto fica `degradado` e `fora_para` diz o tipo.
Qualquer outra dependência com falha degrada o produto, salvo quando uma reserva operacional cobre a consulta.
Se a consulta nacional de protestos com datas ficar indisponível, R1 e R4 ficam degradados e
a consulta avulsa de protestos fica fora. O parceiro não recebe a antiga chave paulista.
Em `documento:processos` a fonte própria `fora` não degrada o produto quando o PDPJ de
reserva assume o tribunal e o grau dela (16/12/2026, TRF1 2º grau). Vale a regra da composição: com outra fonte própria de
pé no mesmo grau a reserva não entra, e aí degrada. No TJPB de primeiro grau a cobertura
também vale durante a degradação do PJe, desde que a combinada dos dois graus esteja operacional,
elegível e com sonda recente aprovada. Os relatórios não fazem essa troca. Fonte essencial já em `degradado`
também degrada o produto. As dependências essenciais seguem as travas de emissão e devolução do pedido.
A certidão cível exigida no Kit e a busca estadual do Vigia dependem da UF. Elas ficam na lista de fontes.
Para CNPJ, a CND Federal é obrigatória no Kit e o cadastro na Receita é obrigatório na busca de bens. Para o inquilino, a composição inclui
o fiador opcional e a lista de essenciais fica vazia.

Fonte que só conta liberada usa (`FonteSensivel`) aparece com o estado real dela: falta de liberação não é defeito
(18/12/2026; até então a API, que não tem usuário logado, a dava como `manutencao`). Nas consultas de localizar pessoa
todas as fontes são essenciais, porque o preço é fechado: as duas bases juntas ficam `fora` se uma delas cair.

`ultimas_24h` traz `total`, `ok` e `falhas` de `fonte_chamadas`, com os mesmos critérios de
`TemposFontesService`: exclui tentativas não aplicáveis, e `retry`, `fatal` e `excecao` contam como falha.
`tempo_mediano_s` mede as chamadas respondidas nesse intervalo, em segundos. A mediana fica nula sem
amostra respondida. Sem volume na janela as contagens são zero. Se a leitura das métricas passar de 200 ms,
os dois campos chegam nulos e o status continua disponível.

## Regras que não podem cair

- **`referencia` é a idempotência**, gravada em `composicao.referencia_parceiro`: repetir devolve o mesmo
  relatório, em qualquer status e sem prazo. Ela também substitui a guarda de pedido aberto por imóvel:
  os clientes do parceiro usam a mesma conta, e a guarda antiga daria a um o relatório do outro.
- **Todo estorno de relatório passa por `RelatorioPedidoService::devolver`**, que não credita conta
  isenta. `preco_cobrado` e o que voltou continuam registrados: o parceiro devolve ao cliente dele por
  `devolvido`. `devolvido_cartorio` é a parte dele que é cartório (reembolso comprovado do cartório no
  imóvel, matrícula do fiador não entregue até o emolumento dela, ou o emolumento inteiro no estorno
  total): o parceiro que deu desconto devolve essa parte inteira e só o resto na proporção do desconto
  (`RelatorioPedido::devolvidoCartorio`).
- A marca entra na mesma transação que abre o pedido, antes de o job sair. `composicao.marca_cliente` guarda nome,
  contato e o caminho da logo; o PDF desenha a logo no topo, "Conferido pela" a Ficha e o contato no fim.
- Travas de sempre (caixa do ONR, duplicata, liberação) valem para todos e aparecem no orçamento.
- **Fiador:** portão `relatorios.inquilino.fiador.liberado_para`. Com `admin`, só admin e a conta isenta
  (a Ficha) pedem com fiador; as outras recebem `422` "O relatório com fiador ainda não está à venda.".
  O PDF do R4 com `marca` leva a marca e o número da Ficha, e o fiador em conferência fala do e-mail do
  pedido em vez de saldo.

## Kit da escritura (07/12/2026)

`modo=escritura` no relatório do imóvel: a pasta de documentos para levar ao tabelião, sem análise de
risco. R$ 99 (`relatorios.imovel.precos.escritura`) + R$ 29 por vendedor extra (até 4) + o emolumento da
certidão de inteiro teor, cotado pela `registradores_certidao`. O ônus fica fora mesmo liberado no catálogo
enquanto `relatorios.imovel.escritura.onus` estiver `false`: falta devolver o emolumento do ônus por ato.
Composição única em `ComposicaoImovel` (`vendedorEscritura`, `imovelEscritura`, `mapaEscritura`).

- **`escritura_ufs`** em `opcoes`: por UF, `acesa`, `vem[]` e `nao_vem_agora[]` (rótulos prontos para a
  tela). UF acesa é a que tem inteiro teor, a certidão cível do TJ, Justiça Federal, CNDT e protestos
  disponíveis hoje; acende sozinha quando a cobertura chega. É de onde a Ficha desenha o mapa.
  `acesa` só é verdadeira se a cível do TJ sair com nome, CPF e nascimento do vendedor (`DADOS_VENDEDOR_KIT`).
- **UF que pede mais dados (31/12/2026):** `acesa_com_dados` acende também SP, AL, BA, ES, GO e RS, e `pede` diz
  o que falta: `obrigatorios[]` (todos) e `alternativos[]` (grupos em que basta um, RG ou CIN). Campos em
  `vendedores[]`: `nome_mae`, `genero` (`M` ou `F`), `rg`, `cin_expedicao` (AAAA-MM-DD), `orgao_expedidor`, `uf_rg`,
  `nacionalidade` (por extenso, como "Brasileira"), `estado_civil` (`ComposicaoImovel::ESTADOS_CIVIS_KIT`) e
  `municipio` (cidade onde mora, na UF de `uf`, só a BA). Com a fonte cível do TJPA liberada, o PA pede
  `nome_mae`, `estado_civil`, `nacionalidade` (somente "Brasileira" ou "Brasileiro") e `uf_nascimento`
  (sigla da UF onde nasceu, independente de `uf`). GO, RS e PA exigem também `nascimento`. Falta de dado de vendedor CPF: `422` antes de
  cobrar, com o nome do campo. Dado da UF do domicílio é opcional: sem ele, a cível de lá sai "Não incluída". Quem a
  matrícula mostrou não tem esses dados: a cível dele nessas UFs também sai "Não incluída", com onde pedir. Pasta
  pronta, esses campos são apagados do pedido e do contexto dos lotes. Quem integra e só lê `acesa` continua sem vender essas UFs.
  Além da cível de `relatorios.tj`, o Kit soma as de
  `relatorios.imovel.escritura.civel` (MT com as duas do SEC, 20/12/2026; DF com a do NUCER, acesa
  desde a prova da PF em 22/12/2026; ES com as de 1ª e 2ª instância).
- UF apagada: `422` "Ainda não emitimos o kit da escritura neste estado.". Vendedor CNPJ, enquanto a CND
  federal não estiver disponível: `422` "Vendedor empresa ainda não entra no kit da escritura.".
- Duplicata e caixa do ONR são as da certidão de inteiro teor (`motivoVendaBloqueada` da
  `registradores_certidao`), no orçamento e no pedido.
- Pronto: `resultado.documentos[]` com `chave`, `documento`, `orgao`, `pessoa`, `emissao`, `resultado`,
  `emitida` e `orientacao` (onde pedir o que não saiu); certidão de quem a matrícula mostrou (outro dono,
  cônjuge; 14/12/2026) traz também `vinculo` ("50% do imóvel", "cônjuge de X"). O kit devolve ainda
  `resultado.pessoas[]` e `resultado.processos_onus[]` (formato abaixo, do Posso comprar?). O caminho do arquivo no disco nunca sai.
  `emitida` só é verdadeiro com o PDF na pasta: certidão que respondeu mas cujo arquivo sumiu sai "Não
  emitida" e o bloco dela é compensado (`composicao.sem_pdf`). Sem o inteiro teor na pasta (arquivo ou
  cópia sem o requerente) não sai kit: o job tenta de novo e, na falha definitiva, devolve tudo.
  A leitura da matrícula no kit não é cobrada, então leitura que falha não gera devolução.
- Prazo: o inteiro teor leva horas úteis; enquanto está em emissão o kit espera, até 72 h
  (`relatorios.imovel.escritura.timeout_documento_horas`). Depois, como no R2: cartório pago fica em
  conferência (`em_conferencia`); recusa sem pagamento falha e devolve tudo.

## Vigia até a escritura (08/12/2026)

`modo=vigia` no relatório do imóvel: acompanha o vendedor até a data da escritura. R$ 49
(`relatorios.imovel.precos.vigia`) + R$ 19 por vendedor extra (`vigia_vendedor_extra`, até 4) + a matrícula
cotada duas vezes (início e véspera), só o cartório. Desenho: `ComposicaoImovel::vendedorVigia`,
`AgendaVigia`, `VigiaImovel`, `MontarRelatorioVigia`.

- Pedido: `escritura_em` (AAAA-MM-DD, obrigatório no vigia; de hoje + 3 a hoje + 60 dias em São Paulo,
  senão `422` "A data da escritura precisa estar entre ...") e `aviso.telefone` opcional (WhatsApp do
  número da OficialData; inválido vira nulo). UF apagada: `422` "Ainda não vigiamos imóveis neste estado.".
  `vigia_ufs` em `opcoes`: por UF, `acesa` (matrícula, processos do TJ por documento e protestos). Desde
  22/12/2026 as 27 UFs acendem: o Vigia soma ao mapa compartilhado com R1 a R4 um mapa próprio de processos
  do TJ e da Justiça Federal (`relatorios.imovel.vigia`), e o formato da resposta não muda.
- Início: matrícula lida pela IA e a primeira consulta do vendedor (processos do TJ da UF do imóvel e da
  Justiça Federal da região, protestos) viram a base; o pedido fica `status: vigiando`, etapa `vigia`.
- Rodada semanal (`relatorios:vigiar`, de hora em hora): processo (número CNJ) ou protesto que não estava
  em nenhuma consulta anterior vira aviso, com WhatsApp na hora quando há telefone. Fonte que não responde
  sai em `nao_conferidas`, nunca como "nada novo", e a rodada repete no dia seguinte (até 2 vezes). Rodada
  a menos de 3 dias da véspera é pulada. Desde 14/12/2026 a rodada relê também o processo de cada ônus
  judicial da matrícula: movimentação nova ou arquivamento vira aviso (tipos `processo_onus_andou` e
  `processo_onus_arquivado`); sem resposta do tribunal, nada muda e a rodada não repete.
- Pessoas da matrícula (14/12/2026, decisão do Felipe): o outro dono e o cônjuge que a leitura acha (até 3,
  sem custo; o vendedor digitado a mais segue R$ 19) entram **no começo e na véspera**, não toda semana;
  processo ou protesto novo deles na véspera vira aviso com o vínculo ("JOAO PRADO, cônjuge de MARIA DA
  SILVA"). O relatório final lista quem foi acompanhado, quem ficou de fora e os processos dos ônus.
- Véspera (último dia útil antes da escritura, 7h de São Paulo): rodada final e matrícula de novo,
  comparada pelos atos (ato novo vira aviso). O cartório recusa a mesma matrícula por 7 dias
  (`consultas.registradores.janela_bloqueio_dias`): sem essa folga a matrícula da véspera não é pedida nem
  cobrada. Bloqueada por outro pedido vigente, não entregue sem pagamento, ou mais barata no dia: o
  emolumento (ou a diferença) volta, com motivo `cartorio_reembolso_vigia_*` (sai em `devolvido_cartorio`).
- `GET /v1/relatorios/{protocolo}` traz `vigia` em todo status: `escritura_em`, `vespera_em`,
  `proxima_rodada`, `matricula_vespera`, `matricula_vespera_situacao`, `encerrado_em`,
  `rodadas[]{data, situacao, nao_conferidas}` e `alertas[]{id, tipo, vendedor, texto, data}`, sem CPF/CNPJ.
  Pronto: o PDF final (linha do tempo, avisos, matrícula juntada sem o requerente).
- Suporte: `php artisan relatorios:vigia {pedido} --cancelar` (antes da véspera: devolve a matrícula da
  véspera e entrega o PDF do que houve) e `--escritura=AAAA-MM-DD` (até 60 dias do início).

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
| `POST /v1/documentos/{protocolo}/marca` | consulta de pessoa já entregue com `marca: ficha`: o laudo de novo, com `marca_cliente` (nome, contato, logo em base64); guardado por marca, o PDF entregue não muda; só para as contas de `api.relatorios.marca_ficha` (16/12/2026) | não |

`{doc}`: `pesquisa-previa` (`documento`, `nome`, `uf`, `finalidade`), `matricula` e `inteiro-teor`
(`imovel{matricula,cartorio,municipio,uf}`, `solicitante{documento,nome}`), e `certidao-iptu`
(`imovel{prefeitura,inscricao}`, `proprietario{documento,nome?}`; `prefeitura` é um `valor` de `cidades_iptu`
em `GET /v1/relatorios/opcoes`), e `cib` (`imovel{cib}` ou `imovel{municipio,uf,inscricao}`,
`solicitante?{documento?,nome?}`), e `mapa-propriedade` (`imovel{car}`, `solicitante?{documento?,nome?}`), e `ccir`
(`imovel{codigo,uf,municipio}`, `titular{documento,nome?,natureza?}`).

- **Certidão de IPTU (07/12/2026):** é da prefeitura (`cnd_imovel_municipal`), não do cartório. Preço fechado de
  R$ 7,90 (`api.relatorios.preco_certidao_iptu`, Felipe), `emolumento` 0, sem desconto de plano
  (`desconto_sobre` 0). O proprietário é a pessoa do lote porque algumas prefeituras do Tributos Web só acham o
  imóvel pelo par inscrição + CPF ou CNPJ do dono. Vende quando a fonte está aberta e a inscrição serve para a
  cidade (`aplicavelPara`). Falhou, ou fechou sem o PDF da prefeitura: `devolvido = preco`, nunca em conferência
  (a prefeitura não cobra; o nosso custo é o captcha, até R$ 0,04). O PDF baixa como veio da prefeitura.

- **CIB do imóvel (22/12/2026):** o Cadastro Imobiliário Brasileiro (CIB), da Receita (`cib_imovel`, atendente no rpa-1,
  `docs/provedores/receita-federal/cib.md`), não do cartório. Preço fechado de R$ 4,90
  (`api.relatorios.preco_cib`), `emolumento` 0, sem desconto de plano. Entra pelo CIB ou por cidade, UF e
  inscrição do IPTU (exata, nunca prefixo); sem nenhum dos dois, 422 "Informe o CIB ou a cidade, a UF e a
  inscrição do IPTU.". Só no CIB o solicitante é opcional também no pedido.
  Sem documento válido, o lote usa o CPF ou CNPJ do titular da conta e, na falta dos dois, o
  `API_CIB_DOCUMENTO_PADRAO` (padrão `63112970000107`). A Receita recebe apenas os dados do imóvel.
  - `pronto` tanto com cadastro quanto sem CIB na origem: o comprovante é nosso, em ficha, e sai nos dois.
    `resultado` traz `encontrado: true` com `cib`, `situacao`, `inscricao_imobiliaria`, `municipio`, `uf`,
    `ibge`, `endereco`, `cep`, `tipo_imovel`, `tipologia`, `ano_construcao`, as áreas (`null` = não informada),
    `origem_dados`, `aviso_dono` e `consultado_em`; ou `encontrado: false` com `mensagem` e `aviso_dono`.
  - Fora do ar (atendente parado, sessão ou freio): `falhou`, `devolvido = preco`, nunca em conferência, motivo
    "A Receita não respondeu à consulta do CIB.". Nunca vira "sem CIB".
  - O CIB não mostra o dono: `aviso_dono` vem sempre, para a tela do parceiro repetir.
  - A matriz aceita o OU dos campos pelo `advocacia.requisitos_alvo_alternativos`.
  - A [prova de 22/12](../../provedores/receita-federal/smokes.md) liberou o CIB.
    Enquanto aguarda o atendente, o documento segue `processando` por até 30 min, ou 10 min de parada.
    O [contrato do CIB](../../provedores/receita-federal/cib.md) explica a retomada e a devolução.

- **Mapa da propriedade rural (24/12/2026):** o CAR cruzado com as bases públicas (`mapa_propriedade`,
  `docs/provedores/geo-publico/README.md`): embargos e autos do Ibama e do ICMBio, SIGEF, crédito rural do Sicor,
  áreas protegidas, terras indígenas, assentamentos, quilombolas, desmatamento, supressão e outros CARs. Sem
  cartório e sem custo de origem: preço fechado de R$ 4,90 (`api.relatorios.preco_mapa_propriedade`, o da tela),
  que o parceiro cobra do cliente dele; o lote abre a R$ 0, como todo documento da conta isenta (a Ficha não
  paga a OficialData). CAR fora do formato `UF-0000000-código` dá 422 "Confira o número do CAR...". O
  solicitante é opcional como no CIB, com a mesma ordem de documento; a UF do lote é a do CAR.
  - `pronto` com o PDF nosso (comprovante em ficha, um bloco por tema). `resultado` traz `car`, `uf`,
    `municipio` (nome do SICAR ou da cópia do Ibama, grafia do IBGE; nulo em mapa anterior a 25/12/2026),
    `area_ha`, `parcial`, `resumo[]` (`{tema, texto}`: "nenhum", "sim (...)" ou "não consultado: ..."),
    `consultado_em` e, desde 25/12/2026, o que a tela do parceiro desenha:
    - `contorno`: anel externo do CAR, `[lon, lat]` com 5 casas (o polígono já vem simplificado a 500 pontos);
    - `manchas[]`: anéis do desmatamento PRODES de 2009 em diante (marco de 22/07/2008), até 40; vêm inteiros, o
      parceiro recorta pelo contorno;
    - `resolucao_ha`: menor área que a estimativa mede;
    - `temas{chave}`: os de `ConsultaMapaRural::TEMAS`, com `total`, `faltantes[]`, `area_estimativa_ha`,
      `percentual_estimativa`, `abaixo_resolucao`, os extras do tema (`recortes` e `anos` do PRODES; `valor_total`,
      `a_vencer`, `glebas_sem_detalhe`, `operacoes_sem_detalhe` do crédito) e `itens[]` (até 50, as feições sem a
      geometria). A ordem das chaves não é garantida;
    - `pessoas`: `total`, `faltantes[]` e `lista[]` (até 20, CPF mascarado), ou nulo;
    - em `temas.sigef.itens[]`, `cartorio` (desde 25/12/2026): `{cns, nome, cidade, uf, cartorio}` do CNS da parcela pelo
      Justiça Aberta da CNJ, com o número do cartório do nosso catálogo (nulo quando a cidade tem vários e o nome não diz),
      pronto para o pedido de matrícula; nulo quando a CNJ não respondeu ou o CNS não é de registro de imóveis.
  - Indeterminado (um tema fora do ar e nada achado) fecha sem PDF: `falhou`, `devolvido = preco`, nunca em
    conferência, motivo "Os órgãos públicos não responderam ao mapa da propriedade." quando a fonte não deu um.

- **CCIR do Incra (25/12/2026):** o Certificado de Cadastro de Imóvel Rural pela tela pública do SNCR, por robô
  próprio (`sncr_ccir`, caminho direto `sncr_ccir_direta`, `docs/provedores/incra/ccir.md`). Sem cartório e sem custo
  de origem: preço fechado de R$ 4,90 (`api.relatorios.preco_ccir`); o lote abre a R$ 0. Entra pelo código do imóvel
  no SNCR (13 números; fora disso, 422 "Confira o código do imóvel no Incra..."), UF e município da sede, e o
  titular declarante, que é a pessoa do lote e que o Incra confere contra o cadastro. Titular PJ: `natureza` é a da
  Receita ("Sociedade Anônima Fechada"); sem ela, sai do cadastro público do CNPJ. Titular PF não precisa.
  - `pronto` com o PDF oficial do Incra. `resultado` traz `encontrado: true`, `codigo_imovel`, `numero_ccir`,
    `numero_autenticidade`, `denominacao_imovel`, `municipio_sede`, `uf`, `localizacao_imovel`,
    `classificacao_fundiaria`, as áreas em ha, `modulo_fiscal_ha`, `numero_modulos_fiscais`, `exercicio`,
    `situacao_ccir`, `situacao_pagamento`, `taxa_valor_total`, `cib_vinculado`, `car_vinculado`, `matriculas[]`
    {`local` ("MS/SONORA"), `cns`, `matricula`, `data_registro`, `area_ha`, `cartorio`} (`cartorio` como no mapa:
    `cns`, `nome`, `cidade`, `uf` e o número; o CNS do Incra vem sem o zero e é completado; nulo sem resposta da CNJ) e `titulares[]` {`nome`, `condicao`, `percentual`}
    (o documento do co-titular fica só no PDF).
  - Recusa do Incra ("dados divergentes", imóvel inativo) ou robô parado: `falhou`, `devolvido = preco`, nunca em
    conferência, com o recado do Incra no `motivo`. Orçamento com o robô parado: `liberado: false`.

- **Quanto vale (01/01/2027):** `quanto-vale` (`imovel{cep,numero,area}`, `solicitante?{documento?,nome?}`), preço de
  apartamento pelas vendas do ITBI no mesmo prédio ([regra e medição](../../produtos/quanto-vale.md)). Sem cartório e
  sem custo de origem: R$ 4,90 (`api.relatorios.preco_quanto_vale`), lote a R$ 0. O orçamento traz também `predio`
  {`logradouro`, `numero`, `bairro`, `cidade`, `uf`, `vendas`, `area_minima`, `area_maxima`, `area_rotulo`} ou nulo, e
  `liberado: false` com o motivo quando faltam vendas.
  - `pronto` com PDF. `resultado` traz `encontrado: true`, `predio`, `area`, `valor`, `minimo`, `maximo`, `valor_m2`,
    `vendas[]` {`data`, `area`, `valor`, `valor_m2`}, `valor_rotulo`, `orgao`, `origem` e `dados_ate`.

- **Preço = o do Gratuito na tela da OficialData** (Felipe, 03/12/2026): `PrecoOnr::detalhar` com `user_id` 0,
  nunca pelo plano da conta parceira. Taxa 29,90 (prévia e matrícula) ou 39,90 (inteiro teor), mais o cartório.
  Desde 20/12/2026 a emissão própria da matrícula e do inteiro teor retorna `execucao = 0` e `nosso = taxa`.
  A execução da revenda permanece nas condições antigas já aceitas. `desconto_sobre` = taxa; `piso` = `api.onr_taxas`.
- O lote é o do relatório sem o relatório (`LoteRelatorio::abrirLote`): `origem = parceiro`, sem débito e
  com preço de venda zero, então o estorno por fonte também é zero. `tab_id = doc-{referencia}` é a
  idempotência; `resultado_resumo.documento_parceiro` guarda referência e preço e sobrevive ao fechamento.
- O [teto de cartório](#teto-de-cartório) é compartilhado entre documentos e relatórios.
- `falhou` sem prova de que o cartório cobrou: `devolvido = preco`. Com sinal de cobrança (custo de
  provedor, número de pedido, protocolo de documento), `em_conferencia = true` e `devolvido = 0`.
- O comprovante da prévia é impresso depois do fechamento: entregue sem arquivo ainda é `processando`.

### Cadeia dominial: "quem foi dono antes" (F3, 03/12/2026)

Sem preço antes do pedido: o cartório orça em até 3 dias úteis e o orçamento vale 2 dias (`OrcamentoCadeiaDominial`).

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/documentos/cadeia` | pede o orçamento: `imovel{matricula,cartorio,municipio,uf}`, `finalidade` (1 a 3), `solicitante`, `referencia`; `202` com `protocolo` | não |
| `GET /v1/documentos/{protocolo}` | mais três status: `aguardando_orcamento`, `orcado` (com `orcamento{taxa, execucao, emolumento, total, desconto_sobre, piso, versao, vence_em}`) e `cancelado` (venceu ou o cartório encerrou, nada cobrado) | não |
| `POST /v1/documentos/{protocolo}/aprovar` | `versao`, `emolumento_max`; aprova sem débito e segue para o pagamento ao cartório | não (conta isenta) |

- Preço do Gratuito: taxa 59,90 + execução 0,48 + o emolumento orçado; `piso` 29,90 (`api.onr_taxas`).
- O parceiro só aprova depois que o cliente dele pagou. O teto do dia vale na aprovação.
- Aprovado e não pago ao cartório (o robô provou que não clicou): `falhou` com tudo de volta. Falha depois do
  pagamento ao cartório: `falhou` em conferência. A quitação (`btnConcluir`) nunca foi medida: o primeiro pedido é a medição.

### Certidões por tipo do RI Digital (F2, 03/12/2026)

As certidões por tipo (ônus, propriedade, vintenária e as demais de `CertidoesRiTipo`, só as abertas) têm a
cotação **assíncrona**: o robô cota o cartório escolhido em segundos e o preço vale 60 minutos.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/certidao/{chave}` | abre a cotação, `202` com `cotacao` | não |
| `GET /v1/orcamento/certidao/cotacoes/{id}` | `status` (`cotando`, `cotada`, `vencida`, `falhou`, `confirmada`) e, cotada, o preço no formato da F1, `versao`, `prazo` | não |
| `POST /v1/documentos/certidao/{chave}` | confirma: `referencia`, `emolumento_max`, `cotacao` opcional; `202` com `protocolo`, ou sem protocolo e `status: cotando` | não (conta isenta) |

Corpo: `uf`, `municipio`, `cartorio`, `pedido_por`, `campos{}` (os do par em `CertidoesRiTipo`), `finalidade`
(1 a 5, padrão 2) e `solicitante{documento,nome}`, exigido no pedido se a cotação nasceu sem ele.

- Preço do Gratuito: taxa 39,90 (`registradores_certidao`) + cartório, sem execução, como a tela. `piso` 19,90.
- **O pedido acha a cotação pela referência**; sem ela, adota a `cotacao` informada se é da conta, cotada, dentro
  da validade, sem referência e com os mesmos dados (`CertidaoRiTipoPedido::mesmosDados`). Senão cota de novo e
  responde `cotando`: o parceiro repete o mesmo pedido até sair o protocolo. Vencida ou sem resposta é refeita;
  a que falhou (cartório que orça depois, que não oferece a certidão) é recusa `422`.
- A confirmação do parceiro (`confirmarParceiro`) não debita: lote `parceiro` a R$ 0 com `documento_parceiro`,
  `doc = certidao`. Sem a deduplicação da tela: pedidos iguais são de clientes diferentes do parceiro.
- Situação: enviando ou em emissão = `processando` (com o prazo do cartório); entregue com comprovante =
  `pronto`; estornada sem ato = `falhou` com tudo de volta; falha depois do protocolo = `falhou` em conferência.

### Pesquisa qualificada (F4, 04/12/2026)

A mesma cotação assíncrona da F2, para os cartórios de uma cidade: o robô cota em segundos e o preço vale 60 minutos.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/pesquisa-qualificada` | abre a cotação, `202` com `cotacao` | não |
| `GET /v1/orcamento/certidao/cotacoes/{id}` | a mesma leitura da F2, com `cartorios[]` (`numero`, `nome`, `total`) cotados | não |
| `POST /v1/documentos/pesquisa-qualificada` | confirma: `referencia`, `emolumento_max`, `cotacao` opcional; `202` com `protocolo`, ou sem protocolo e `status: cotando` | não (conta isenta) |

Corpo: `documento` (CPF ou CNPJ da pessoa pesquisada), `nome` opcional, `uf`, `municipio` e `cartorios[]` (ordinais
do rol da cidade, até 30).

- Preço do Gratuito: taxa 29,90 (`pesquisa_previa_bens`) + os cartórios, sem execução, como a tela. `piso` 9,90.
  Acima de R$ 150 por pedido a cotação falha ("escolha menos cartórios").
- Pedido, referência, cotação mostrada (`PesquisaQualificada::mesmosDados`) e confirmação sem débito como a F2,
  com `doc = qualificada`. Pedidos iguais de clientes diferentes não se juntam.
- Situação: enviando e aguardando os cartórios = `processando` ("Os cartórios respondem em até 5 dias úteis.");
  estornada sem ato = `falhou` com tudo de volta; falha depois do protocolo = `falhou` em conferência.
- 🔴 **A resposta dos cartórios ainda não é lida pelo sistema** (nem na tela da OficialData): o pedido protocolado
  fica `processando`. Felipe, 04/12/2026: vende-se já e a entrega se decide no primeiro pedido real.

### e-Protocolo (09/12/2026)

O título em PDF sobe antes em `POST /v1/anexos` (o mesmo da API pública; o token `consultas:todas` do parceiro serve) e
volta o código `anexo`. A prenotação é cotada no robô como as certidões por tipo.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/protocolo-eletronico` | abre a cotação, `202` com `cotacao` | não |
| `GET /v1/orcamento/certidao/cotacoes/{id}` | a mesma leitura da F2 (prenotação no `emolumento`) | não |
| `POST /v1/documentos/protocolo-eletronico` | confirma: `referencia`, `emolumento_max`, `cotacao` opcional | não (conta isenta) |

Corpo: `uf` (`EProtocolo::UFS`), `municipio`, `cartorio`, `servico` (`1` registro, `2` exame e cálculo), `tipo_documento`,
`data_titulo` (dd/mm/aaaa), `livro` e `folhas` opcionais, `titulo` (o código do anexo), `outorgantes[]` e `outorgados[]`
(`documento`, `nome`), `tabeliao` na escritura pública, `solicitante` no pedido.

- Preço do Gratuito: taxa da cadeia dominial, 59,90 (`EProtocolo::TAXA_DE`), + a prenotação, sem execução.
- Acompanhamento: envio = `processando`; prenotado = `protocolado` com `protocolo_cartorio` (`protocolo_onr`, `situacao`:
  `andamento`, `exigencia`, `pagamento`, `devolvido`; `status_cartorio`); `concluido` no registro ou no cancelamento
  (`situacao` `registrado` ou `cancelado`). Não enviado = `falhou` com tudo de volta, sem crédito na conta parceira.
- Responder exigência e pagar as custas do registro seguem fora da API: quem fala com o cliente é a equipe.

### Monitor registral (09/12/2026)

A mesma cotação assíncrona das certidões por tipo, para uma matrícula: o robô cota o período (30 dias) e o preço vale 60
minutos. Não há arquivo: o acompanhamento diz quando o monitor está ativo e por que terminou.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/monitor-registral` | abre a cotação, `202` com `cotacao` | não |
| `GET /v1/orcamento/certidao/cotacoes/{id}` | a mesma leitura da F2; `prazo` = o período ("de 09/12/2026 a 08/01/2027") | não |
| `POST /v1/documentos/monitor-registral` | confirma: `referencia`, `emolumento_max`, `cotacao` opcional; `202` com `protocolo`, ou sem protocolo e `status: cotando` | não (conta isenta) |

Corpo: `uf` (só os estados do mapa do monitor, `MonitorRegistral::UFS`), `municipio`, `cartorio` (ordinal do rol) e
`matricula` (só números); `solicitante` (`documento`, `nome`) pode vir só no pedido.

- Preço do Gratuito: taxa do inteiro teor, 39,90 (`MonitorRegistral::TAXA_DE`), + o cartório, sem execução. `piso` 19,90.
- Acompanhamento: envio = `processando`; protocolo no ONR = `monitorando`, com `monitor` (`protocolo_onr`, `inicio`,
  `termino`); fim = `concluido`, com `monitor.encerramento` `ocorrencia` (o cartório registrou um ato novo) ou `prazo`.
  Não enviado ao cartório = `falhou` com tudo de volta, sem crédito na conta parceira (`estornarSemAto` de parceiro).

### Pesquisa prévia no Brasil inteiro (09/12/2026)

A prévia de um estado em vários estados num pedido, com a taxa uma vez. Preço na hora, como a prévia de um estado.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/pesquisa-nacional` | preço do Gratuito: `taxa` 29,90 uma vez + o cartório de cada estado (`emolumento` = soma), `estados[]` (`uf`, `valor`), `liberado` | não |
| `POST /v1/documentos/pesquisa-nacional` | abre o protocolo: `referencia` (até 28), `emolumento_max` (a soma); `202` com `protocolo` | não (conta isenta) |

Corpo: `documento`, `nome` opcional, `finalidade` e `ufs[]` (só estados com valor em `rpa.onr.cobertura_por_uf`). Fechada
junto com a pesquisa nacional da tela (`PesquisaNacional::habilitadaPara`).

- O protocolo é um lote a R$ 0 que junta um lote de prévia por estado, cada um aberto pela mesma porta da prévia de um
  estado (`DocumentosApi::abrirEstados`, referência `{referencia}-{UF}`). O teto do dia conta o cartório nos estados, não no
  protocolo (`TetoCartorioParceiro` ignora o lote com `documento_parceiro.nacional`).
- Situação: `processando` até o último estado; `pronto` quando algum saiu, com um PDF só (`pdfunite`, guardado em
  `comprovantes/{user}/nacional-{id}.pdf`) e `devolvido` = o cartório dos estados que não saíram; `falhou` quando nenhum
  saiu (tudo de volta, a taxa junto). Estado em conferência não volta. `devolvido_cartorio` diz quanto do devolvido é
  cartório, que o parceiro devolve inteiro (sem a proporção do desconto do plano).

### Consultas avulsas de pessoa (11/12/2026)

**Reconsulta de processos (17/12/2026).** No orçamento, envie `reconsultar` com a referência original da mesma conta e do mesmo CPF/CNPJ. O servidor cruza as falhas do lote fechado com as fontes nacionais disponíveis para esse alvo. O orçamento devolve `fontes` e soma as parcelas originais de cada chave. No pedido, envie a mesma referência em `reconsultar`, a lista em `fontes`, o `preco_cotado` e uma nova `referencia`. A lista só restringe a seleção. Sem chaves elegíveis, a resposta é 422. O lote antigo permanece intacto.

Doze consultas de pessoa previstas para venda avulsa pela Ficha conforme a disponibilidade, pela mesma rota dos documentos. Código:
`DocumentosPessoaApi` (chaves, preço, situação) e `ComposicaoImovel::saiComNomeENascimento`.

| `{doc}` | Fontes, por tipo de pessoa e estado | Entrega |
|---|---|---|
| `certidao-trabalhista` | `cndt` | a certidão |
| `certidao-civel-tj` | a cível do TJ do estado (`ComposicaoEssencial::certidoesTj`) | a certidão (o PDF do lote se o estado tiver mais de uma) |
| `certidao-justica-federal` | `certidao_trf` | certidão unificada nacional do CJF, mesmo com UF informada |
| `protestos` | só `protestos` (com datas, R$ 1,80 de custo medido); sem ela no ar, não vende | o PDF do lote |
| `empresas-socio` | `participacao_societaria`, CPF e CNPJ, R$ 2,90 | vínculos da base mensal da Receita, sem os demais sócios |
| `dividas` | PGFN e Cadin Nacional em `relatorios.composicao.dividas`, por tipo | PDF por fonte, separado da certidão fiscal |
| `sancoes` | CEIS, CNEP, improbidade, OFAC, ONU e, para PJ, trabalho escravo em `relatorios.composicao.sancoes` | PDF por fonte com correspondências a conferir |
| `score-negativacoes` | `credito_score_pf` ou `credito_score_pj`, R$ 9,90 (29/12/2026) | score e cada dívida negativada, com quem informou, data e valor; exige `finalidade` |
| `renda-estimada` | `renda_presumida`, só CPF, R$ 2,99 (29/12/2026) | renda estimada, renda da família, classe e profissão; exige `finalidade` |
| `endereco-recente` | só `cadastro_quod`, PF e PJ, R$ 9,90 (18/12/2026) | o endereço mais recente com a data em que a base o viu, em laudo; exige `finalidade` |
| `contatos-enderecos` | só `investigativa_cpf`, PF, R$ 19,90 (18/12/2026) | endereços sem data, telefones e e-mails, em laudo; exige `finalidade` e conta liberada |
| `endereco-completo` | `cadastro_quod` + `investigativa_cpf`, PF, R$ 24,90 fechado (18/12/2026) | as duas juntas, com a data da Quod; exige `finalidade` e conta liberada |
| `cpf-pelo-nome` | só `busca_cpf_por_nome`, R$ 9,90 (18/12/2026) | as pessoas que a base tem com aquele nome, em laudo; corpo sem `documento`; exige `finalidade` e conta liberada |
| `ambiental` | `ambiental_documento` (embargos e autos do Ibama e do ICMBio, bases abertas, caminho nosso) + `ibama_debitos` quando a revenda voltar; sem estado (25/12/2026) | o PDF do lote |
| `trabalho-escravo` | `sit_trabalho_escravo` (lista do MTE, base própria); sem estado (25/12/2026) | o PDF do lote |
| `terras-sigef` | `sigef_parcelas` (parcelas certificadas no SIGEF em nome do CPF ou CNPJ, robô próprio); sem estado (25/12/2026) | o PDF do lote |
| `debitos-federais` | `cnd_federal` (fora desde 02/12/2026: nasce indisponível) | a certidão |
| `processos` | a busca nacional: as fontes de `EspecificacaoBuscaProcessualNacional::fontesPara` (sem estado; `uf` opcional e ignorado), R$ 4,90 fechado (`api.consultas_pessoa.preco_fixo`) rateado entre as fontes em partes iguais (o centavo que sobra vai de um em um). Inclui a Justiça do Trabalho (CEAT por região, `FonteForaDoCatalogo`) desde 15/12/2026; em `pessoas[]` toda fonte sai no tema `processos` | o PDF do lote |

Em `documento:processos`, as reservas de [segundo grau do TRF1](../../provedores/trf1/README.md)
e [dos dois graus do TJPB](../../provedores/tjpb/fontes.md) identificam o PDPJ do CNJ em `resultado.pessoas[].fontes[].rotulo` e `resultado.pessoas[].processos[].tribunal`.
O cartão exibe até 30 processos por fonte. O campo `status_texto` avisa se a consulta ficou parcial
ou se a lista exibe menos processos que o total confirmado. O laudo com a marca da Ficha também
registra a origem e as limitações da cobertura.

| Rota | O que faz | Cobra |
|---|---|---|
| `POST /v1/orcamento/documento/{doc}` | preço do Gratuito somado nas fontes (`total`), `emolumento` 0, `piso` = custo das fontes, `liberado` e `motivo` | não |
| `POST /v1/documentos/{doc}` | abre o lote: `referencia` (até 32), `emolumento_max` (opcional, ignorado), `preco_cotado` (opcional: o `total` do orçamento); `202` com `protocolo` | não (conta isenta) |

Corpo: `documento`, `nome` (3 a 200), `uf` (das 27) e `nascimento` (`AAAA-MM-DD`, opcional).
A UF é opcional para `certidao-justica-federal`, `processos`, `protestos`, `dividas`, `sancoes`, `empresas-socio`, `score-negativacoes`, `renda-estimada` e as quatro de localizar pessoa no orçamento e no pedido. A Ficha a omite.
Em Dívidas, a base local da PGFN pode usar uma UF enviada por um parceiro para desempatar homônimos com CPF parcial.
Sem desempate, a fonte pode devolver resultado ambíguo. Só entra fonte no ar, que
aceita o tipo e, no CPF, que emite com nome e nascimento (o que a Ficha pergunta). `liberado: false` com
`Esta consulta não está disponível para este CPF ou CNPJ neste estado.` quando não sobra fonte, e com
`Informe a data de nascimento.` quando a fonte do CPF exige e o corpo não trouxe; o pedido recusa (`422`) pelos mesmos
motivos. Documento inválido é `422` (`Confira o CPF ou CNPJ.`).

- Lote a R$ 0 na conta parceira, alvo com `birthdate` do corpo, `documento_parceiro.pessoa = true` e o preço por fonte
  (`preco.por_chave`). Mesma idempotência por `referencia` e o mesmo lock dos documentos.
- Situação: `processando` até o lote fechar; `pronto` quando alguma fonte entregou, com `devolvido` = o preço das que não
  entregaram; `falhou` quando nenhuma entregou (tudo de volta). Não entregou = o que o motor devolveria na tela: sem
  bloco ou não consultada (`LeitorResultados::situacao`), no livro de erros (`_fontes_erro`), `CertidaoPedido` do lote em
  `falhou` (prazo vencido, recusa da origem como a do CJF), bloco `INDISPONIVEL` ou `AUTORIZACAO_PENDENTE`. Sem
  cartório, nunca `em_conferencia`.
- `preco_cotado`: fonte que saiu do ar entre o orçamento e o pedido não entra no lote, e a diferença para o total cotado
  volta no `devolvido` (`preco.sem_fonte`); `preco` passa a ser o cotado.
- Arquivo: a certidão da origem quando a consulta é certidão e só uma fonte respondeu; senão o PDF do lote
  (`ConsultaReportService::gerarPdf`), gerado na primeira leitura em `comprovantes/{user}/consulta-pessoa-{id}.pdf`, com
  a marca em "Responsável pela emissão" no lugar da conta parceira. Arquivo da origem em outro formato cai no PDF do lote.
  O pedido aceita `marca: ficha` para contas em `API_RELATORIOS_MARCA_FICHA` (outra conta recebe `422`). Nessas
  consultas, o PDF do lote mostra a marca da Ficha do Imóvel e o número do pedido da referência enviada pela Ficha,
  sem a capa e o score da OficialData. O QR aponta para a conferência da API emissora. O PDF da origem é entregue
  como recebido. Pedidos sem `marca` usam a marca da OficialData.
  A geração e a gravação do PDF contam como uma tentativa. Leituras concorrentes aguardam a tentativa em curso.
  Depois de três tentativas malsucedidas, a consulta encerra em `falhou` com devolução integral.
- Pronto, `resultado.pessoas[]` traz a pessoa (`papel: pessoa`, nome e documento do pedido) e cada fonte do lote no
  formato do Posso comprar? (`fontes[]` com `tema`, `processos[]`, `protestos[]`), para a página Pessoas da Ficha
  (15/12/2026). Fora do `pronto`, `resultado` é `null`.
- O nascimento vai no alvo do lote (`birthdate`) e fica em `consulta_resultados` da conta parceira, como no kit da
  escritura; a retenção da Ficha não alcança esse lado.
- **`endereco-recente`** (18/12/2026, `App\Services\Relatorios\EnderecoRecentePessoa`): dado pessoal de bureau. O pedido exige
  `finalidade` (10 a 500 letras), gravada em `consulta_lotes.sensivel_finalidade`; sem ela, `422`
  `Escreva o motivo da consulta.` `resultado.endereco` traz:
  - `situacao`: `achou`, `sem_data` (tem endereço, sem data), `sem_endereco` ou `sem_cadastro`. Sem cadastro é resposta e cobra; fonte
    fora do ar devolve tudo.
  - `principal` (`rua`, `complemento`, `bairro`, `cidade`, `cep`, `visto_em`): o de `visto_em` mais novo. Não é "o atual".
  - `outros`: vistos até 90 dias antes do principal, sem repetir; `total` conta os endereços da base; `antigo` diz que a data
    passou de 12 meses; `telefones` traz até 5, com a data.
  - `nome_confere` (`true`, `false` ou `null`): compara com o nome do pedido. O nome que a base traz nunca sai na resposta.
  - `falecido`: a base indica titular falecido.
  - `emails`, `bases` (`quod`, `localizacao`) e `faltou` (a base que não respondeu) vêm nas três de endereço.
- **`empresas-socio`** (18/12/2026). Nome e documento bastam. Preço fechado em `api.consultas_pessoa.preco_fixo` (`API_PESSOA_PRECO_EMPRESAS_SOCIO`, padrão R$ 2,90), sem desconto. A falta de vínculo é cobrada. Falha da fonte após o pedido devolve o total. Em `resultado.pessoas`, a pessoa fica com `consultada=false` e sem linhas de risco.
- **`score-negativacoes`** e **`renda-estimada`** (29/12/2026, `App\Services\Api\CreditoPessoa`): dado pessoal de bureau, sem estado e com `finalidade` obrigatória no pedido. O resultado sai em `resultado.credito` (`tipo` = `score` ou `renda`). "Não tem" (`situacao=nada`) é resposta e se cobra; resposta sem conclusão devolve o total. A pessoa vem com `consultada=false`, sem linha de risco. Protesto não é prometido aqui: tem consulta própria.
  - `resultado.empresas` contém `situacao` (`achou` ou `nada`), `competencia` (mês da base), `confianca` (`INDICIO` para CPF parcial e nome, `EXATO` para CNPJ), `ativas` e `encerradas`.
  - Cada item traz `cnpj`, `razao_social`, `situacao`, `qualificacao`, `entrada`, `saida_detectada_em`, `municipio` e `uf`. Dados ausentes são nulos. Até oito empresas detalhadas nas duas listas juntas. Saída indica o mês em que o vínculo sumiu da base. O laudo usa apenas esses campos, inclusive na versão com marca do cliente.
- **`contatos-enderecos`, `endereco-completo` e `cpf-pelo-nome`** (18/12/2026, `DocumentosPessoaApi::COM_LIBERACAO`):
  - 🔴 só para a conta parceira liberada nas chaves da base de localização (`FonteSensivel`, ficha do usuário no admin).
    Sem a liberação, `opcoes` publica `null`, o orçamento volta `liberado: false` e o pedido é `422`. Não vende pela metade:
    se falta a liberação ou uma das bases está fora do ar, a consulta inteira some.
  - 🔴 **parente nunca sai**, nem no JSON, nem no laudo. Telefone marcado pela base como referencial (de terceiro) também não.
  - A base de localização não data o endereço: `situacao` vem `sem_data` e `principal` nulo. Na completa, o principal é o da
    Quod e `bases` diz em quantas bases ele apareceu.
  - Na completa, uma base que não responde devolve a parte dela (R$ 8,27 da Quod, R$ 16,63 da localização).
  - `cpf-pelo-nome` devolve `resultado.candidatos`: `situacao` (`achou`, `nada`), `total_base` e `lista[]` (`nome`, `cpf`,
    `nascimento`, `sexo`). Nome igual não é a mesma pessoa: a API não escolhe nenhuma. O pedido com `documento` é `422`.
  - O único PDF é o laudo. O comprovante da fonte traz parentes, então nunca segue como anexo; se o laudo não se monta, a
    consulta falha e devolve tudo.
  Endereço não é assunto de risco: em `pessoas[]` a pessoa vem com `consultada: false` e sem `fontes`.
- `GET /v1/relatorios/opcoes` publica `consultas_pessoa`: `{doc: {UF: {PF: preço|null, PJ: preço|null}}}`. `null` = não
  vende ali; a Ficha esconde a consulta que não tem preço em lugar nenhum.

### Matrícula e inteiro teor com a leitura inclusa (15/12/2026)

`POST /v1/documentos/matricula` e `/v1/documentos/inteiro-teor` aceitam `leitura: true` (opcional; nos outros documentos
não tem efeito). O preço não muda e nada é debitado pela leitura: origem `documento` em `matricula_leituras`, custo da IA
no ledger de provedores (`leitura_matricula_api`). O documento nunca espera por ela: fica `pronto` na hora e a leitura é
pedida no primeiro `GET` depois disso, uma vez só. `leitura` no `GET /v1/documentos/{protocolo}`:

- `null`: não foi pedida (ou o documento ainda não saiu);
- `{estado: lendo}`: em andamento, costuma levar de 15 a 75 s;
- `{estado: indisponivel}`: documento ilegível, longo demais ou falha nossa. O PDF vale; não se pede de novo;
- `{estado: concluida, imovel, donos[], onus_vigentes[], onus_cancelados[], transmissoes, donos_anteriores[], atos[], alertas[], ressalva}`.
  `atos[]` (16/12/2026): a história na ordem do cartório, cada um com `ato`, `data`, `tipo` (`transmissao`, `onus` ou `baixa`), `titulo`,
  `valor`, `de[]` e `para[]` (nomes), `credor`, `vigente`, `baixa_ato`, `baixa_em` e `trecho`, o texto copiado do documento, com CPF e CNPJ
  trocados por "(CPF)" e "(CNPJ)" e no máximo 420 caracteres. `imovel` traz também `cartorio`, `descricao` e `area`. `donos[]` traz `conjuge{nome,documento}` quando a matrícula mostra.
  `donos_anteriores[]` (15/12/2026) traz `{nome, documento, ate, ato}`, uma vez por pessoa, com a última saída.

A Ficha pede sempre (`MotorApi::corpo`) e acompanha o pedido pronto por até 30 minutos (`MINUTOS_LEITURA`).

**PDF do cliente ("Já tenho a matrícula", 15/12/2026):** `POST /v1/documentos/leitura-matricula` com `anexo` (código de
`POST /v1/anexos`) e `referencia`. O mesmo PDF devolve o mesmo protocolo (o hash é a trava). `GET
/v1/documentos/leitura-matricula/{protocolo}` no formato dos documentos: `processando` lendo, `pronto` com `leitura` e
`documento_url` (o PDF enviado), `falhou` com `devolvido` = `preco` quando ilegível. Sem cartório e sem débito; só para a
conta parceira dos documentos. **Prazo (15/12/2026):** o original de `/v1/anexos` é apagado 30 dias depois do envio (a
não ser que um pedido em andamento o cite); a cópia lida e a leitura, 6 meses depois, e o protocolo passa a responder
`expirado`, sem `leitura` nem `documento_url`. O mesmo PDF enviado de novo é lido outra vez no mesmo protocolo
(`anexos:apagar-vencidos`, todo dia às 03:50, `PrazoArquivosEnviados`).

### Posso alugar?: pessoas e processos do imóvel do fiador (14/12/2026)

`resultado.fiador.pessoas[]` e `resultado.fiador.processos_onus[]`, no mesmo formato do Posso comprar?
(abaixo), quando o relatório foi montado a partir de 14/12/2026 e a leitura da matrícula do fiador saiu.
Em `pessoas[]` vêm o cônjuge do fiador (papel `conjuge`) e os outros donos (`co_dono`); o próprio fiador
fica no parecer. Os gatilhos do fiador dizem quando o cônjuge precisa assinar a fiança.

Desde 15/12/2026, `resultado.pessoas[]` do Posso alugar? traz o inquilino (`papel: inquilino`) e o fiador
(`papel: fiador`), no formato do Posso comprar? (abaixo), com as fontes de cada um. Relatório pronto antes disso
não traz a chave.

### Posso comprar?: pessoas e processos achados na matrícula (14/12/2026)

Em `modo=compra`, `modo=anunciar` e `modo=escritura` (14/12/2026; o vigia tem bloco próprio), com o relatório pronto e montado depois da mudança (antes disso as chaves não vêm):

- `resultado.pessoas[]`: `documento`, `nome`, `tipo_pessoa`, `papel` (`vendedor`, `co_dono`, `conjuge`,
  `dono_anterior`), `origem` (`informado` ou `matricula`), `vinculo` (ex.: `50% do imóvel`,
  `cônjuge de MARIA DA SILVA`), `consultada`, `motivo` (quem ficou de fora: `sem_documento`,
  `acima_do_limite`, `separacao_de_bens`), `fontes[]{chave,rotulo,grupo,tema,situacao,status_texto,detalhe}`,
  `processos[]{tribunal,numero,classe,distribuicao}` e `protestos[]{cartorio,cidade,uf,data,valor}` (até 30 títulos).
  `tema` é o da ficha da pessoa: `processos`, `protestos`, `dividas`, `certidoes`, `sancoes` ou `null` (identificação,
  crédito e o resto); vem também em relatório gravado antes de 15/12/2026, que não traz `protestos[]`. Co-dono e cônjuge em comunhão entram no preço, até 3
  pessoas a mais somando os vendedores informados.
- `resultado.processos_onus[]`: o processo de cada penhora, arresto, sequestro, indisponibilidade ou ação
  averbada, lido uma vez pelo número: `numero` (20 dígitos), `tribunal` (código CNJ, ex.: `8.12`),
  `consultado`, `motivo` (`numero_antigo`, `tribunal_nao_atendido`, `acima_do_limite`, `sem_resposta`),
  `classe`, `situacao` (`em_andamento`, `suspenso`, `arquivado`, lida da movimentação mais recente: o
  tribunal não informa), `valor`, `partes[]`, `ultima_movimentacao{data,texto}`, `ato`, `tipo_onus`,
  `credor`. Até 5 por pedido.

### Posso comprar esta terra? (25/12/2026)

O modo `terra` usa as rotas de orçamento, pedido e acompanhamento de relatório do imóvel. A conta precisa
também estar em `relatorios.terra.contas`, configurada com `RELATORIO_TERRA_CONTAS`. A lista vazia fecha o modo. Uma conta fora dela
recebe 422 com o motivo “modo indisponível”. Vale a referência idempotente do pedido.

O preço é o de `compra` mais `relatorios.terra.adicional` (`RELATORIO_TERRA_ADICIONAL`, padrão R$ 0), somado depois do desconto. A isenção
da conta continua valendo.

O resultado conserva os campos da compra, incluindo `pessoas[]` e `processos_onus[]`. Também devolve:

- `mapa` com o formato de `mapa-propriedade` na API de documentos, incluindo contorno, manchas, temas, pessoas
  e o cartório de cada parcela SIGEF quando identificado pelo CNS. Vem nulo quando o cruzamento do CAR
  está indisponível.
- `papeis{ccir,cafir}` com `{situacao,texto,informado}`. As situações são `nao_informado`, `sem_resposta` ou `localizado`. O texto do CCIR
  traz a situação do certificado e do pagamento. O do CAFIR traz o veredito da fonte própria para o ITR.
- `perguntas[]` com `dono`, `onus`, `ambiental`, `garantias`, `papeis`, `vendedor`, `divisa`, nessa ordem. Cada item traz `{chave,pergunta,cor,resposta,significa,fazer,fonte,trecho}`.
  A cor pode ser verde, amarelo, vermelho ou cinza. Cinza indica dado ausente ou sem confirmação.
- `antes_de_assinar[]` com um item por gatilho amarelo ou vermelho, em ordem de gravidade.

O semáforo reúne os gatilhos de `compra` e os riscos próprios do modo rural. A cor final segue a
maior gravidade. Perguntas em cinza nos temas `dono`, `onus`, `ambiental`, `garantias` e `vendedor`
também geram um gatilho amarelo e um item em `antes_de_assinar[]` com a frase “Não deu para confirmar:” seguida da pergunta.
Papéis opcionais ausentes e divisa sem cartório identificado ficam em cinza na pergunta.

O PDF arquivado inclui o mapa e a seção A terra. A régua do semáforo e as fontes consultadas estão na
[documentação do produto](../../produtos/relatorios/terra-comprar.md).

### Arrendamento e garantia rural

Os modos `arrendar` (Posso arrendar?) e `garantia` (A garantia rural está limpa?) usam o orçamento e o pedido de
`relatorio-imovel` e o acompanhamento pelo protocolo. Em ambos, envie `imovel{matricula,cartorio,municipio,uf}`,
`car` (UF-IBGE7-HASH32) e `proprietarios[]{documento,nome,nascimento?,uf?}` no formato dos vendedores da compra.
O opcional `ccir{codigo,uf,municipio}` contém os 13 dígitos do imóvel no Incra e a UF e município da sede.
O titular da consulta é o primeiro proprietário da lista. O pedido segue a regra da referência idempotente.

A liberação é por conta em `RELATORIO_ARRENDAR_CONTAS` ou `RELATORIO_GARANTIA_CONTAS`, respectivamente.
As listas vazias fecham os modos. Uma conta habilitada na API de relatórios e fora da lista do modo recebe
`422` com o motivo “modo indisponível”. O preço é o de `compra` mais `RELATORIO_ARRENDAR_ADICIONAL` ou
`RELATORIO_GARANTIA_ADICIONAL` (padrão R$ 0), após desconto. A isenção da conta segue a mesma regra.

O resultado inclui `perguntas[]`, `antes_de_assinar[]`, `mapa` e `papeis.ccir`. As perguntas usam
`{chave,pergunta,cor,resposta,significa,fazer,fonte,trecho}`. O mapa fica nulo se a consulta não localizou
o CAR. O papel do CCIR pode vir `nao_informado`, `sem_resposta`, `recusado` ou `localizado`.

| Modo | Perguntas em ordem |
|---|---|
| `arrendar` | `dono` (direito de arrendar), `bloqueio` (embargo ou área protegida), `car` (situação do CAR), `onus` (penhora ou bloqueio), `processos` (risco à posse), `divisa` (sobreposição ou disputa) |
| `garantia` | `dono` (proprietário na matrícula), `onus` (hipoteca, alienação fiduciária ou cédula), `outra_cpr` (CPR em aberto), `impedimentos` (restrições pesquisadas), `indisponibilidade` (indisponibilidade ou penhora), `ccir` (emissão e quitação) |

O semáforo combina os gatilhos da compra e os do modo rural, na ordem de gravidade. Uma pergunta essencial
sem confirmação fica cinza e acrescenta um gatilho amarelo. O CCIR ausente na entrada e as lacunas que
dependem de fonte da AppConsultaAI ainda não registrada ficam em cinza sem acrescentar gatilho. No modo
`garantia`, outras matrículas identificadas no CCIR também entram em `antes_de_assinar[]`.

A integração futura vai normalizar vínculos para `{status_consulta,vinculos:[{documento,tipo}]}` e CPR para
`{status_consulta,cedulas:[{numero?,situacao,imovel?:{car?,matricula?,cartorio?,uf?,municipio?}}]}`. Esses
formatos são internos e cobertos por fontes simuladas. A confirmação do contrato do provedor fica no smoke.
Veja [Posso arrendar?](../../produtos/relatorios/arrendar.md) e
[A garantia rural está limpa?](../../produtos/relatorios/garantia-rural.md).

### Andamento e campos do resultado (16/12/2026)

Para o parceiro mostrar a tela dele sem abrir o PDF. Tudo opcional: relatório montado antes desta data não traz as chaves novas.

- `andamento` no `GET` de relatório e de documento, só enquanto está aberto (`AndamentoApi`). Relatório: `totais`, `etapas[]`, `ufs` e
  `consultas[]{nome,sigla,uf,etapa,grupo,tema,estado,achou,em,pessoa,papel}`, com `estado` em `fila`, `agora`, `feita` ou `falhou`. Consulta de
  pessoa: `tribunais[]{sigla,grau,esfera,ufs,estado,n}`, com `estado` em `fila`, `agora`, `nada`, `achou`, `conferir` ou `falhou`. Pesquisa no Brasil
  inteiro: `ufs`. Documento do cartório: `cartorio{pedido_em,aceito_em,numero}`. Sem número de lote nem dado da origem.
- `resultado.laudo` (imóvel, `compra` e `anunciar`): a primeira página do PDF em campos: `sinal`, `perguntas[]`, `pontos[]`, `lista[]`, `imovel`
  (`LaudoImovel::tela`, os mesmos textos e cores).
- `resultado.conta` (inquilino): `aluguel`, e de cada pessoa `renda`, `renda_texto`, `cobre` (vezes o aluguel), `score`, `score_faixa`, `despejos`; do fiador
  também `outorga`, `conjuge_nome` e `outros_donos[]`.
- `resultado.bens[]` e `resultado.fontes[]` (bens), `resultado.bens[]` e `resultado.ufs` (pesquisa prévia, um estado ou o Brasil), `resultado.tribunais[]`
  (consulta de pessoa) e `resultado.situacao` com `resultado.detalhe` (certidão de IPTU). `vinculo` vem nulo quando a fonte não disse.
- `pessoas[].processos[]` ganhou `valor` e `uf`.
- `fontes[].detalhe` (29/12/2026, `LeitorResultados::detalhe`): o que a fonte disse além do veredito, ou `null`. Só vêm as chaves que a
  origem informou: `codigo` (o que se digita para conferir), `numero`, `emissao` e `validade` (`AAAA-MM-DD`), `valor` (número, PGFN e
  Cadin), `total` de registros, `incompleto: true` (uma das bases não respondeu, pode haver mais) e até 100 `itens[]` (eram 20 até 30/12/2026) com `nome`, `tipo`,
  `orgao`, `uf`, `numero`, `matricula`, `situacao`, `data`, `fim`, `valor`, `area_ha`, `fundamento` (CEIS e CNEP), `lista` e `programa` (OFAC e ONU),
  `ano` ou `trabalhadores` (trabalho escravo). `valor`, `total` e `itens[]` só com `situacao: positiva`.
  Nome ou documento de terceiro não sai aqui (detentor da parcela do SIGEF, nome escrito na lista de sanção): fica no PDF.
  Relatório gravado antes traz `detalhe: null`.

## Log

- 2027-01-01: mapa de leilões da capital paulista para a Ficha, com datas filtradas a cada leitura.

- 2026-12-31: Kit do PA passa a pedir UF de nascimento e nacionalidade brasileira para CPF quando a cível do TJPA estiver liberada.

- 2026-12-31: Kit da escritura com os dados a mais do vendedor (SP, AL, BA, ES, GO e RS): `acesa_com_dados` e `pede` em `escritura_ufs`.
- 2026-12-31: `opcoes` lê as fontes no ar uma vez para montar `consultas_pessoa`, e não a cada documento, estado e tipo (972 vezes). Medido em produção, só leitura: o mapa foi de 197 s para 1,3 s, com a mesma saída.

- 2026-12-29: `fontes[].detalhe` e `resultado.detalhe` do IPTU: código, validade, valor da dívida, sanções, embargos e parcelas. No mesmo conserto, `ambiental` passa a ter veredito: saía sempre `indeterminada`, com embargo ou sem, porque a fonte não mandava a contagem.
- [x] 25/12/2026 — Rural por pessoa nas consultas avulsas: `ambiental`, `trabalho-escravo` e `terras-sigef`, nacionais e só caminho nosso. No "Posso comprar esta terra?", a certidão do ITR passa a sair pelo produto `nirf_imovel` (o `CaminhoDiretoResolver` escolhe o robô próprio quando liberado), e não mais pela chave do robô, fechado.
- 25/12/2026 | Arrendamento e garantia rural ganham orçamento, pedido, perguntas próprias e PDF. As portas de ambos começam fechadas.
- 25/12/2026 | Relatório rural Posso comprar esta terra? com acesso por conta, mapa, papéis, perguntas e PDF.
- 25/12/2026 | Mapa: cada parcela do SIGEF leva o cartório do CNS (nome, cidade, UF e número), pela CNJ.
- 25/12/2026 | Mapa: `uf`, `municipio`, `contorno`, `manchas`, `temas` e `pessoas` no resultado, para a tela da Ficha.
- 25/12/2026 | `ccir` nos documentos (CCIR do Incra por robô próprio, R$ 4,90), titular PF ou PJ.
- 24/12/2026 | `mapa-propriedade` nos documentos (mapa da propriedade rural pelo CAR, R$ 4,90), fonte já aberta.
- 23/12/2026 | Fila própria para a emissão e as retomadas, CIB com solicitante opcional e limite configurável por conta.
- 23/12/2026 | Teto diário com espera, retomada e avisos operacionais.

- 2026-12-22: `cib` nos documentos (CIB do imóvel, R$ 4,90), fechado até a prova real.
- [x] 21/12/2026 — Protestos de cartório usam somente a nacional com datas. A cobertura por tribunal e grau continua em `fontes_cobertas`.
- [x] 23/12/2026 | Andamentos em lote com status, atualização das peças e espera por protocolo.

- [x] 20/12/2026 — A saúde da Ficha omite avisos encerrados nas fontes operacionais em controle automático.
- [x] 20/12/2026 — A leitura de saúde da Ficha usa os estados das dependências sem montar os cards da vitrine. Preço, autenticação, validade e formato da resposta seguem iguais.
- [x] 20/12/2026 — A consulta da Paraíba pelo PDPJ reúne os dois graus em uma busca e mantém o preço fechado da Ficha. A saúde do produto acompanha a mesma condição de cobertura.
- 20/12/2026 — A saúde informa `fontes_cobertas` por produto. A reserva do TRF1 na consulta nacional e a reserva de protestos dos relatórios só contam onde participam da composição.
- 18/12/2026: novas consultas `contatos-enderecos`, `endereco-completo` e `cpf-pelo-nome`, só para conta liberada; preço de localizar pessoa passa a R$ 19,90, R$ 9,90 e R$ 24,90.
- 18/12/2026: nova consulta avulsa `endereco-recente`, só com a Quod, com `finalidade` obrigatória no pedido.
- 29/12/2026: consultas avulsas `score-negativacoes` e `renda-estimada` (capacidade financeira) para a Ficha.

- 17/12/2026 — UF opcional para as avulsas nacionais de Protestos, Dívidas e Sanções.

- 17/12/2026 — Incluídas `dividas` e `sancoes` em opções, orçamento, pedido, PDF e retorno da pessoa. O total soma as fontes elegíveis do catálogo e a devolução segue o valor de cada uma.

- [x] 20/12/2026 — O resultado e o PDF da consulta nacional identificam o segundo grau do TRF1 pelo PDPJ e avisam quando a relação fica parcial.

- 2026-12-16: `andamento` no GET aberto e os campos das telas de resultado (`laudo`, `conta`, `bens`, `fontes`, `tribunais`, `atos[]` com trecho sem documento).

- 2026-12-15: com `marca: ficha`, as seis consultas de pessoa saem em **laudo** (`LaudoPessoaPdf`, textos em `LaudoPessoa`, view
  `reports.relatorio.pessoa`) com o original do órgão atrás, inteiro e sem marca, num PDF só. Sem a marca nada muda (a
  certidão única segue sozinha). Original que o `pdfunite` não lê: sai ele sozinho (`original_so`). `marca_cliente` (nome,
  contato, logo) vale aqui como nos relatórios, só junto de `marca: ficha`. Em `processos`: 8 cartões explicados, até 200 em
  lista, CEAT com processo anexada até 40 páginas. O lado da pessoa só sai com rótulo da primeira instância; recurso e
  embargos dizem "não informado".
- 2026-12-15: `processos` passou a consultar a Justiça do Trabalho. O filtro de `DocumentosPessoaApi` só aceitava fonte do
  catálogo da tela e cortava as 30 CEATs por região, que a página da Ficha já prometia (70 de 100 fontes no CPF). No mesmo
  conserto, processo achado no PDPJ, em PJe de vários estados e na CEAT aparece em `pessoas[]` (antes ia para "outros"), e
  o rateio do preço fechado não pesa na última fonte. Medido em 8 buscas reais: CEAT de R$ 0,39 a R$ 0,49 por busca e
  cerca de 8 min. Nenhum pedido real da Ficha até aqui.
- 2026-12-15: prazo dos PDFs enviados pelo cliente: original em 30 dias, leitura em 6 meses (`expirado`).
- 2026-12-15: `POST /v1/documentos/leitura-matricula`: leitura do PDF que o parceiro enviou em `/v1/anexos` ("Já tenho a matrícula" da Ficha).
- 2026-12-15: `leitura: true` na matrícula e no inteiro teor: leitura por IA inclusa, sem débito, em `leitura` no GET do documento.
- 2026-12-15: consulta avulsa de pessoa pronta devolve `resultado.pessoas[]` com a pessoa e as fontes.
- 2026-12-15: Posso alugar? devolve `resultado.pessoas[]` com o inquilino e o fiador.
- 2026-12-15: `pessoas[].fontes[].tema` (processos, protestos, dividas, certidoes, sancoes ou null) e `pessoas[].protestos[]` (cartório, cidade, UF, data, valor), para a página Pessoas da Ficha.
- 2026-12-14: Pronto para anunciar (`modo=anunciar`) consulta o outro dono e o cônjuge (processos do TJ) e devolve `pessoas[]` e `processos_onus[]`.

- 2026-12-14: vigia acompanha o outro dono e o cônjuge no começo e na véspera e relê o processo de cada ônus toda semana (avisos `processo_onus_andou`, `processo_onus_arquivado`).

- 2026-12-14: kit da escritura (`modo=escritura`) devolve `pessoas[]` e `processos_onus[]`; `documentos[]` de achado traz `vinculo`.

- 2026-12-14: `resultado.fiador.pessoas[]` e `resultado.fiador.processos_onus[]` no inquilino com fiador; separação obrigatória de bens passa a consultar o cônjuge (só a convencional dispensa).

- 2026-12-14: Posso comprar? consulta o co-dono e o cônjuge que a leitura acha na matrícula e lê o processo de cada ônus judicial; `resultado.pessoas[]` e `resultado.processos_onus[]` no `GET /v1/relatorios/{protocolo}`. O R$ 29 por vendedor extra saiu do `modo=compra` (o kit segue cobrando).
- 14/12/2026. Contrato de saúde dos relatórios e documentos do parceiro em `GET /v1/relatorios/saude`.

- 2026-12-13: `processos` virou a busca nacional (Felipe): mesmas fontes da `busca-processual-nacional`, sem estado, R$ 4,90 fechado rateado por fonte (a que falha volta), lote em fatias encadeadas na fila `api.busca_nacional.fila` (`LoteRelatorio::abrirLote(fatiado: true)`, `cadeia_fatias` dá ao lote a janela da busca nacional no `DesfechoLoteResolver`). `opcoes` publica `consultas_pessoa_tribunais` (contagem PF/PJ e uma linha por estado e tribunal, de `CoberturaBuscaNacional`). Medido em 20 buscas nacionais (30 dias): mediana 25 min, 90% até 36 min, máximo 84.
- 2026-12-13: protestos da consulta de pessoa só com datas (Felipe): preço único que já paga a consulta com datas; o resumo não entra nem de reserva.
- 2026-12-13: marca da Ficha restrita às contas autorizadas, com conferência do PDF pelo emissor e uma tentativa de gravação por vez.

- 2026-12-13: consultas de pessoa: certidão em duas etapas que falhou, autorização pendente e fonte no livro de erros contam como não entregues (devolvem); `preco_cotado` devolve a fonte que saiu do ar antes do pedido; PDF do lote com 3 tentativas; arquivo da origem só se for PDF; `emolumento_max` opcional. Revisão final da entrega 2.
- 2026-12-11: consultas avulsas de pessoa (`certidao-trabalhista`, `certidao-civel-tj`, `certidao-justica-federal`, `protestos`, `debitos-federais`, `processos`) em `/v1/orcamento/documento/{doc}` e `/v1/documentos/{doc}`, preço do Gratuito somado, devolução por fonte e `consultas_pessoa` em `opcoes`. Nenhum pedido real ainda.

- 2026-12-09: e-Protocolo para parceiro isento (`/v1/orcamento/documento/protocolo-eletronico`, `/v1/documentos/protocolo-eletronico`), título por `/v1/anexos`, status `protocolado` e `concluido` com `protocolo_cartorio`; estorno de parceiro não credita saldo.
- 2026-12-09: monitor registral para parceiro isento (`/v1/orcamento/documento/monitor-registral`, `/v1/documentos/monitor-registral`), status `monitorando` e `concluido` com o bloco `monitor`; estorno de parceiro não credita saldo.
- 2026-12-09: pesquisa prévia no Brasil inteiro para parceiro isento (`/v1/orcamento/documento/pesquisa-nacional`, `/v1/documentos/pesquisa-nacional`), um protocolo que junta um lote de prévia por estado e um PDF só; `devolvido_cartorio` no acompanhamento dos documentos.
- 2026-12-08: vigia até a escritura (`modo=vigia`, `escritura_em`, `aviso.telefone`, `vigia_ufs`, bloco `vigia` no status). Portão da Ficha `FICHA_VIGIA=admin`; nenhum pedido real ainda.
- 2026-12-07: kit da escritura (`modo=escritura`, `vendedores[].uf`, `escritura_ufs` em `opcoes`,
  `resultado.documentos`). Nenhum pedido real ainda: o primeiro pago é do Felipe.
- 2026-12-07: `certidao-iptu` nos documentos, para a Ficha vender a certidão de IPTU avulsa a R$ 7,90.

- 2026-12-07: `devolvido_cartorio` no status. A Ficha aplicava o desconto do plano também ao cartório
  devolvido: o assinante com 20% de desconto recebia 80% do emolumento que pagou inteiro.
- 2026-12-06: `relatorio-inquilino` (R4 com fiador opcional) para a conta isenta da Ficha, que passa pelo
  portão do fiador antes do público. Nenhum pedido real pela API ainda.
- 2026-12-04: pesquisa qualificada para parceiro isento (cotação assíncrona, confirmação sem débito; resposta dos
  cartórios sem leitura ainda). Nenhum pedido real.

- 2026-12-03: cadeia dominial para parceiro isento (orçamento do cartório, aprovação sem débito). Nenhum pedido real.
- 2026-12-03: certidões por tipo para parceiro isento (cotação assíncrona, confirmação sem débito). Nenhum pedido real.
- 2026-12-03: documentos do ONR para parceiro isento (pesquisa prévia, matrícula, inteiro teor). Nenhum
  pedido real ainda.

- 2026-12-03: aberta só para a conta 161 (Ficha do Imóvel, isenta). Orçamento e `opcoes` provados em
  produção, R$ 0. Nenhum pedido real pela API ainda.
- 2026-12-03: API criada, fechada (listas vazias). Nenhum pedido real pela API ainda.
