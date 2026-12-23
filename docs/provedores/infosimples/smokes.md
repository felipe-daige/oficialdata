---
status: em-andamento
atualizado: 2026-12-22
owner: Claude
tags: [infosimples, provedor, smoke, pago, ledger]
---

# InfoSimples — ledger de smokes pagos

## 2026-12-01: `tribunal/tjsp/eproc-lista` não testado, conta sem saldo (R$ 0,00)

Controle USP `63025530000104`, parâmetro `cnpj`, uma chamada autorizada (teto R$ 0,30). Voltou `603`,
`billable: false`, `price: 0.0`: "A conta está sem saldo. Adicione saldo para conseguir usar a API.". O
contrato do slug continua sem prova. Última chamada com sucesso da conta em 25/11/2026 08:30 (São Paulo);
nenhuma outra entre 26/11 e 01/12, então nenhum cliente recebeu esta recusa. Página pública do slug
(parâmetros `cpf`, `cnpj`, `nome_parte`, `oab`; 100 primeiros processos) ainda por conferir se a origem
é o eproc ou o e-SAJ.

> **Append-only.** Toda chamada paga de descoberta entra aqui com data, escopo, resultado e custo.
> Contrato: [`README.md`](README.md). Catálogo de slugs: [`catalogo.md`](catalogo.md).
>
> **Antes de rodar um smoke:** salve a saída em arquivo (`comando > smoke.txt 2>&1`). Reler é
> grátis; repetir cobra outra chamada.
>
> **Total declarado até 2026-09-11: R$ 24,60** em 21 rodadas com custo registrado (soma da coluna
> Gasto). Não é o extrato — rodadas com `—` e chamadas não billable não entram.


Só respostas com `header.billable=true` entram. A conciliação definitiva é o extrato da InfoSimples.

| Data | Escopo | Chamadas / resultado | Gasto |
|---|---|---|---|
| 2026-07-23/24 | Fontes PF nativas (21 fontes) | params confirmados; `612` tratado como Negativa onde cabe | — |
| 2026-07-27 | Verticais SP, 1ª rodada (13 endpoints billable) | CCM `200`; MTE `620`; SIT `612`; CADIN `612`; MP-SP `612`; PGE-SP dívida `612`; PGE-SP CNDT `620`; CARF `612`; CADE `200` (6 processos); CVM `612`; SEEU `612`; OFAC `200` (4); ONU `200` (2); ICIJ `200` (1). `pref/sp/divida-ativa` e COMPROT: `600`/`615` **não billable** | R$ 2,96 |
| 2026-07-27 | Rodada positiva dirigida | CVM `200` e CARF `200` por número público; SIT `200` por CNPJ do cadastro do MTE; MP-SP 3×`612`; CADIN 3×`612` | R$ 1,92 |
| 2026-07-27 | CCM CNPJ | `200`, ficha completa, PDF arquivado | R$ 0,20 |
| 2026-07-28 | TJSP 1º e 2º grau | 6 chamadas, `200` com relação preenchida nos dois; **2 foram re-execuções evitáveis** | R$ 1,20 |
| 2026-07-28 | TJSP PF (CPF de teste) | `612` — não provava não-indexação; provado depois pelo lote 271 (`200`, 4 processos) | R$ 0,20 |
| 2026-07-29 | `cgu/cnc-tipo1` | 1 chamada, CNPJ próprio do dono da conta: `200`, 5 bases "Nada Consta", certidão emitida com PDF e validade de 30 dias. **`header.price` real = R$ 0,24** (o exemplo do painel dizia `0.00002`) | R$ 0,24 |
| 2026-07-29 | `cgu/cnc-tipo2` | 2 chamadas (dois CPFs autorizados): ambas `200`, 3 bases (CGU-PAD, ePAD, Banco de Sanções) "Nada Consta", PDF e validade de 30 dias. Mesmo preço da tipo1 | R$ 0,48 |
| 2026-07-31 | `tjsp/pedido-civel` + `tjsc/pedido-certidao` (F5) | 2 chamadas, **`620` billable nas duas** = autorização de 1ª vez pendente no GOV.BR, com a URL do portal em `errors[]`. ⚠️ **`620` é porta de ACESSO e NÃO valida valor de param** — descarta só o `606` (presença, validada antes da chamada); **`607` segue em aberto** (suspeitos: `municipio`, `uf`, `pais`). Alvo: CNPJ da empresa própria do dono — a etapa 1 protocola pedido REAL no tribunal. ⚠️ **Diagnóstico superado em 2026-08-02** — ver linha abaixo | R$ 0,52 |
| 2026-08-02 | `tjsc/pedido-certidao` + `tjsp/pedido-civel` — **reteste do `620`** | Mesmo alvo (`63112970000107`, `--com-cadastro`). **TJSC `200`** (`numero_pedido: 7253495`, `tipo_certidao`, `cpf_cnpj` só a RAIZ `63112970`, `site_receipt` `.html`) ⇒ credencial GOV.BR de sistema **funciona**, `607` descartado, params fechados. **TJSP `620` de DUPLICIDADE**, não de autorização: "Já existe(m) pedido(s)… Aguarde o processamento do pedido atual" ⇒ o pedido de 07-31 seguia pendente 2 dias depois, e `obter-cert-1grau` está INDISPONÍVEL na origem. 🔴 **Os dois pedidos ficaram ÓRFÃOS** (smoke não grava `certidao_pedidos`) | R$ 0,52 |
| 2026-08-02 | `tjms/pedido-cert` — 4 tentativas | **4× `615` seguidos**, `billable: false`, R$ 0,00. Params corretos (`comarca: "Dourados"`, `modelo: "WEB - Ação Cível"`, alvo MS/Dourados) — é a origem fora, não a chamada. O `200` de 2026-07-22 segue valendo como prova de contrato | R$ 0,00 |
| 2026-07-31 | `tjsp/primeiro-grau` — **paginação e movimentações** (monitoramento processual) | 9 chamadas no alvo `02558157000162` (Vivo, 40 páginas): págs. 1, 2, 40, repetição de 1 e 2 ~40 min depois, págs. 3-5, e 1 por `processo`. Corpus congelado em `tests/Fixtures/Consultas/`. Achados no bloco abaixo | R$ 1,80 |
| 2026-08-15 | **SIGEF: cadeia descoberta → detalhe** (`incra/sigef/parcelas` + `incra/sigef/detalhes-parcela`) | Alvo rural REAL do acervo (RIO CORRENTE AGRICOLA S/A, `14972350000124`). Parcelas: `200`, **94 parcelas**, 10 na pág. 1 de 10. Detalhe por UUID: `200`, cartório+município+UF+matrícula+situação. Ver conclusões abaixo | R$ 0,60 |
| 2026-08-15 | `inpi/marcas-titular` (alvo com acervo grande) | Petrobras `33000167000101`: `200`, **1.022 marcas**, 20 na pág. 1 de 52. Provou o caminho POSITIVO do `PatrimonioService` (o negativo já tinha dado de produção) | R$ 0,20 |
| 2026-08-21 | `registradores/matric/lista` — reconciliação do lote #354 | `200` em 2,07 s. **A lista vem ANINHADA em `data[0].pedidos[]`**, ao lado de `informacoes_conta` (que traz `normalizado_creditos: 152.26` — saldo do portal pelo mesmo preço do `info-conta`). Só 2 pedidos na conta, ambos de 11/08 em Taquaritinga-SP: **o pedido do lote #354 (Dourados/MS, 21/08) NÃO foi protocolado** — o `605` de timeout não gastou emolumento e o estorno de R$ 43,00 estava certo. Forma do item: `protocolo`, `data` (d/m/Y), `matricula`, `cartorio` (rótulo `01º - TAQUARITINGA - SP`), `valor_total` + `normalizado_valor_total`. **Não cobre `certid/*`** (reconfirmado). | R$ 0,20 |

| 2026-09-08 | **Lista Padrão Antecessor(es) SP** — 4 fontes para fechar um checklist de due diligence de cliente | `certidao_trf_criminal` (`tipo=2`): `615` **não billable**, depois `200` R$ 0,24 — certidão CRIMINAL emitida na hora, natureza conferida ABRINDO o PDF. `sefaz_sp_cadin`: `612` R$ 0,20, nada consta com comprovante. `jucesp_simplificada`: `200` R$ 0,28, PDF com 31 filiais e 49 participantes — e derrubou a 1ª implementação, que herdava o `mapearFicha()` e entregava sem capital/objeto/autenticidade. `jucesp_documentos`: **`606` billable R$ 0,28 desperdiçado** por chamar com CNPJ (a origem exige NIRE), depois `200` R$ 0,28 com 1.826 atos — e a chave é `resultados`, não `documentos`; um 3º `200` (R$ 0,28) validou o normalizer corrigido **e** rendeu o `registro` para o próximo. `jucesp_documento`: **outro `606` billable R$ 0,28** — o param é `registro`, NÃO `protocolo` —, depois `200` R$ 0,28 com o ato em PDF de 9 páginas (uma imagem por página, produtor `e2doc`: é escaneado, sem texto). 🔴 **R$ 0,56 dos R$ 2,12 foram os dois `606` de descoberta de nome de param** — é o preço de catálogo que localiza slug mas não publica contrato. **PF da criminal federal fechada no mesmo dia** (CPF do dono da conta, `200` R$ 0,24, certidão 4255613/2026): 5 regiões responderam, todas "NÃO CONSTAM", zero ocorrência de "CÍVEIS" no PDF | R$ 2,36 |
| 2026-09-10 | `tribunal/trt12/ceat` — **reentrega do lote #622 depois do fix do `607`** | 1 chamada, `200` R$ 0,24, **CEAT do TRT12 emitida** (código de verificação `31.926.003.113`, "NÃO CONSTAM ações trabalhistas", CPF `007.648.599-43`). Rodada por `consultas:backfill-fonte ceat_trt --lote=622`, custo ZERO para o cliente — ele já havia sido estornado quando a mesma chamada, com `nome` junto do `cpf`, voltou `607` billable às 13:34 do mesmo dia. **Prova o contrato do TRT12: documento SOZINHO.** Shape é da **família PJe**, por duas evidências independentes do negativo — comprovante `.html` na origem (o arquivador converte para PDF) e ausência de `processos_encontrados_cpf_cnpj` (`processos_cnpj_quantidade` saiu `null`, não `0`). ⚠️ O ramo POSITIVO do TRT12 segue sem rodar | R$ 0,24 |
| 2026-09-11 | **CEAT: os 19 TRTs que faltavam, um por vez** (`consulta:smoke-fonte ceat_trt --user=1`, CNPJ da empresa própria `63112970000107`, ledger `provedor_custos.origem = smoke`) | **25 chamadas faturadas** (12×`200` R$ 2,84 · 12×`607` R$ 2,84 · 1×`606` R$ 0,20). **1ª passada** com os params de sempre (documento + nome + `cpf_solicitante`): `200` no TRT1 · **`607` "Apenas um dos parâmetros" em 12** (4, 6, 7, 8, 9, 10, 13, 14, 16, 17, 19, 20) · **`606` no TRT18**, que chama o solicitante de `cpf_requerente` e exige `nome_requerente` · sem cobrança: 3 (`615`), 5 e 15 (`600`), 11 e 21 (`605`). **2ª passada** com o documento sozinho nos 12: **`200` em 10** (4, 6, 7, 8, 9, 10, 13, 14, 17, 19) · 16 e 20 `605` · TRT18 `609` com os params novos (passou da validação, a origem não respondeu) · **TRT11 `200` com documento + nome** — aceita os dois · 3, 5, 15 e 21 de novo sem resposta, sem cobrança. 🔴 **Os `607` da 1ª passada NÃO provam origem de pé**: são validação de parâmetro do provedor. Quem provou que TRT7 (CE), TRT8 (PA/AP) e TRT11 (AM/RR), pausados desde 2026-07-29, voltaram foi o `200`. 🔴 **Achou mais formatos de resposta do que o normalizador lia** — TRT1, TRT7, TRT10 e TRT17 perdiam código, emissão ou validade (fixtures em `tests/Fixtures/Consultas/ceat/`) | R$ 5,88 |

| 2026-09-09 | **CEAT digital — PF** (`tribunal/trt2/ceat-digital`) | CPF do dono da conta, `200` billable **R$ 0,24**: certidão **NEGATIVA 193.576.842.641** emitida na hora, `nada_consta: true`, `grupos_processos` vazio, comprovante `.html`. 🔴 **A origem não só aceitou o param — ela tratou como PF**: a mensagem diz *"ajuizadas em face da pessoa física identificada pelos dados fornecidos"*, contra *"pessoa jurídica"* na do CNPJ. O recount da fonte preservou o zero (o guard `> 0` existe para isso: zerar aqui viraria nada-consta legítimo em "0 processos" inventado). Liberou PF nos DOIS interruptores | R$ 0,24 |
| 2026-09-09 | **CEAT digital do TRT2** (`tribunal/trt2/ceat-digital`) — acervo ELETRÔNICO, fecha A64/A130 do Anexo III | Itaú Unibanco Holding `60872504000123`, alvo escolhido por ser certo POSITIVO (a negativa não exercita o agrupamento). `200` billable, **76 ações em 57 varas**, comprovante `.html`. Derrubou **3** declarações do doc: (1) 💰 **`price: "0.24"`, não os R$ 0,04 do painel** — mesmo padrão do `tjsp/obter-cert-1grau` na linha abaixo, o painel lista uma cifra e a chamada cobra outra; (2) 📐 o agrupamento vem em **`grupos_processos` na RAIZ**, não em `processos_encontrados_cpf_cnpj.lista_processos` — ou seja, é o shape PJe que a mãe já lia, e o código de adaptação que eu tinha escrito nunca disparou; (3) 🔴 **`total_processos` conta VARAS**: a origem mandou `57` em DOIS campos sobre **76 números distintos**. Aceitar o número dela poria "57 processos" ao lado de uma tabela com 76 e subdeclararia risco trabalhista. A fonte reconta pelo que a certidão lista, deduplicando ação redistribuída | R$ 0,24 |

| 2026-09-08 | `tjsp/obter-cert-1grau` — a etapa 2 voltou? | 1 chamada com `numero_pedido` inexistente (protocola NADA): **`608`** *"Não existe pedido com esse número"* = erro de NEGÓCIO ⇒ a origem VOLTOU (estava `615` desde 2026-08-01). ⚠️ preço real **R$ 0,24**, não os R$ 0,04 do painel. Destrava o `instancia=2` (2º grau cível), que é o único produto que a família antiga tem e a nova não | R$ 0,24 |

| 2026-09-10 | **TJSP criminal em PJ** (`pedido-certidao` `modelo=6` + `cnpj`) — A115 do Anexo III | Etapa 1 com o CNPJ da nossa própria empresa (`63112970000107`), para o ato jurídico no tribunal sair em nome próprio. `200` billable **R$ 0,24** → pedido **100242980**, `CertidaoPedido #25` registrado (sem `--registrar-pedido` o protocolo ficaria órfão e o retry viraria `620`). 🟢 **Derruba a declaração `aceitaPessoa() = ['PF']` das duas fontes criminais**, que era PRESUNÇÃO nossa e nunca medição: a origem ecoou `pessoa: "Jurídica"`, `modelo: "CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS"` e `razao_social`, com `birthdate`/`genero`/`nome_mae`/`nome_pai`/`naturalidade` **todos nulos** — as exigências que fizeram alguém concluir "modelo 6 é PF-only" são do ramo PF, não do modelo. Params idênticos em forma aos do `modelo=4`, que já vendia em PJ. ⏳ **A etapa 2 ainda não confirmou**: `200` na etapa 1 é aceite do PEDIDO, não emissão — a vitrine só abre para PJ quando o PDF sair e disser "AÇÕES CRIMINAIS" | R$ 0,24 |
| 2026-09-10 | **TJSP execução criminal em PJ** (`pedido-certidao` `modelo=7` + `cnpj`) — A117 do Anexo III | Mesmo alvo e mesmo desenho da linha acima. `200` billable **R$ 0,24** → pedido **100243044**, `CertidaoPedido #26`. Origem ecoou `pessoa: "Jurídica"` e `modelo: "CERTIDÃO DE EXECUÇÃO CRIMINAL"`, PF tudo nulo. 🔴 **Confirma que a abertura é da FAMÍLIA, não de um modelo**: o `modelo=7` exige `nome_mae` igual ao 6 e mesmo assim aceita CNPJ sem nenhum campo de PF — ou seja, as exigências pendem do ramo PF do formulário, nunca do modelo, e foi essa leitura invertida que produziu os dois `['PF']`. ⏳ Etapa 2 pendente | R$ 0,24 |
| 2026-09-10 | **TJSP criminal em PJ — ETAPA 2, as duas** (`obter-certidao`) | Colhidas pelo sweep na PRIMEIRA conferência, R$ 0,20 cada. `modelo=6` → certidão **4557964**; `modelo=7` → certidão **4558014**. 🟢 **PDF ABERTO e conferido nos dois** (a etapa 2 não devolve `tipo_certidao` — foi assim que o TJMG entregou cível por criminal): *"pesquisando os registros de distribuições de **AÇÕES CRIMINAIS**"* e *"…de **EXECUÇÕES CRIMINAIS**"*, ambas *"verificou NADA CONSTAR contra F. D. D. SERVICOS LTDA, CNPJ: 63.112.970/0001-07"*, com fé pública e "Esta certidão é sem custas". Fecha A115/A117 e abriu a venda em PJ | R$ 0,40 |
| 2026-09-08 | **TJSP 2º grau cível** (`pedido-civel` `instancia=2` → `obter-cert-1grau`) | Ponta a ponta com o CNPJ do dono (`63112970000107`, gov.br nível **Prata**): etapa 1 `200` R$ 0,28 → pedido **2488753**, comprovante dizendo *"Tipo de Certidão: Tribunal de Justiça (Segundo Grau) - Cível"*; etapa 2 `200` R$ 0,24 **na mesma hora** (não esperou os 120 min do backoff), com `instancia`, `tipo_certidao` e a frase *"...2ª Instância ... NÃO CONSTA processo em andamento"*. 🔴 **`nada_consta` veio STRING VAZIA numa certidão NEGATIVA** — o mapeamento acertava por acidente (`'' === false` é falso) e gravava `nada_consta: false` ao lado de status `Negativa`. 🔴 **E o pior só apareceu na 3ª chamada: `var_dump` mostrou `nada_consta => bool(false)` — a flag MENTE nesta origem.** O `(string)` do dump anterior escondia isso (`(string) false` é `''`). Com a flag como veredito, o sweep gravou **Positiva** numa certidão que diz NÃO CONSTA: acusaria um alvo limpo. Corrigido invertendo a precedência — **o TEXTO da certidão decide, a flag é secundária**, e `false` sozinho vira INDETERMINADO. Mesma família de erro do `mte_certidao_debitos` e do `tce_sp_apenados`, com o agravante de que aqui a flag não é omissa, é errada. Inclui a 4ª chamada de conferência e a colheita do sweep que adotou o pedido órfão | R$ 1,24 |
| 2026-09-13 | `bcb/valores-receber` PF — o 1º positivo (lote 628) veio sem comprovante | 1 chamada, mesmo CPF e nascimento do lote: `200`, `possui_valores_receber: true`, **`site_receipt: null` e `site_receipts: []`**. O recibo só existe no `612` (lotes 536/621 têm PDF). Virou comprovante nosso para o positivo | R$ 0,20 |

Teto autorizado da rodada SP: R$ 10,00 — **R$ 5,08 consumidos**, saldo R$ 4,92.
(A rodada de monitoramento processual, R$ 1,80, foi autorizada à parte.)

### `tribunal/tjsp/primeiro-grau` — paginação instável e janela de movimentações

Medido em 2026-07-31 com 9 chamadas pagas. Vale para qualquer consumidor da fonte, não só o
monitoramento — spec do produto em [`../../produtos/monitoramento-processos/`](../../produtos/monitoramento-processos/README.md).

**1. `ultimas_movimentacoes` tem teto fixo de 5.** Em 70 processos distintos, todos vieram com 5.
Cada item é `{data: "dd/mm/yyyy", movimento: "texto"}` e o texto carrega o **teor do ato**
(`Teor do ato: ...` em 29 dos 350 registros) e a **data futura de publicação**
(`Data da Publicação: dd/mm/aaaa` em 38). Datas em `dd/mm/yyyy` ⇒ `DataBr::parse`.

**2. Consultar por `processo` NÃO amplia a janela.** O param filtra corretamente (devolve 1
processo, `paginas: 1`, mesmo preço R$ 0,20) mas **ainda só 5 movimentações**. Não existe consulta
profunda nesse endpoint — quem precisa de histórico completo tem de acumular por varredura própria.
O param foi plumbado em `TjspProcessosFonteBase::params()` (`chaveParamProcesso()`; o 2º grau usa
`numero_processo`).

**3. A relação não é ordenada por movimentação.** É ordenada por `distribuicao` ascendente. A
página 1 continha o processo que se movimentou naquele mesmo dia **e** 15 parados havia 10 meses.
Ler só a página 1 para detectar mudança produz falso negativo.

**4. A paginação é INSTÁVEL — rows empatadas embaralham entre requisições.** No alvo medido, 32 de
50 registros compartilham exatamente `24/09/2025 às 01:39 - Direcionada` (redistribuição em massa).
Efeitos medidos:

- **duplicata entre páginas adjacentes:** pág. 1 ∩ pág. 2 = 5 processos; pág. 2 ∩ pág. 3 = 3.
  Não-adjacentes não se cruzam;
- **cobertura de um bloco contíguo:** págs. 1-5 = 125 slots ⇒ **117 processos distintos, 6% de
  perda**. Duplicata é inofensiva (dedup por número); a omissão equivalente é **silenciosa**;
- **o prefixo de chave única é estável, o bloco empatado não:** repetindo a pág. 1 depois de ~40
  min, as 7 primeiras posições vieram idênticas e as 5 substituições ocorreram **todas** dentro do
  bloco `24/09/2025 às 01:39`. A pág. 2 manteve o conjunto e trocou a ordem.

**Consequência para qualquer feature que enumere acervo:** `paginas × 25` é teto, não contagem;
uma varredura isolada **não** enumera tudo; a fonte de verdade é a **união acumulada** de números
distintos entre varreduras, que só cresce. Nunca excluir processo por ausência numa varredura.

**Como não desperdiçar:** salvar a saída completa do smoke em arquivo antes de ler. Re-executar a
mesma chamada para ler outro trecho da resposta é dinheiro jogado fora — aconteceu duas vezes no
TJSP.

**Pendências operacionais dos smokes:**

## Pendências levantadas pelos smokes

1. Autorizar manualmente no GOV.BR o **MTE** e a **PGE-SP** para o login configurado (autorizações
   independentes) antes de repetir smoke de cada certidão.
2. OFAC/ONU/ICIJ foram liberadas sem inferir `min_score`: todo resultado é hipótese que exige
   revisão humana. Antes de uso decisório, definir limiar e política de homônimos.
3. Concluir DPIA/RIPD, acesso e retenção antes de qualquer liberação do **SEEU**.
4. Criar inputs próprios antes de usar dívida ativa municipal (placa/SQL), COMPROT (período) ou
   CADE (processo/documento) — não adaptar esses endpoints ao formulário CPF/CNPJ.
5. Não retentar COMPROT enquanto o provedor não retirar a pausa. No CADIN, encaminhar ao suporte o
   alvo que repete `600`.
6. `consulta:smoke-fonte` ainda **não** aceita placa/SQL/processo/período e **não arquiva
   comprovantes** — não repetir chamada paga só para recuperar URL de recibo.
7. Validar o fallback de arquivamento **HTML** observado no comprovante da CVM.

---


## 2026-08-15 — SIGEF, o que a chamada real ensinou

Custou **R$ 0,60** (2 chamadas) e derrubou quatro suposições. Preço real medido: **`header.price`
= R$ 0,30** nas duas — acima da faixa R$ 0,20–0,26 que os docs vinham repetindo.

1. ✅ **`codigo_parcela` (UUID) existe mesmo** — `dca4a53a-236c-439e-aaa6-d2bb66a5e179`. A cadeia
   `parcelas → detalhes-parcela → matric/pedido` está provada, não inferida.

2. 🔴 **A `matricula` da DESCOBERTA vem suja: `"4528 (1 de 12)"`.** No detalhe vem limpa (`"4528"`).
   Quem alimentar `registradores/matric/pedido` com o valor da descoberta manda um número que a
   validação recusa — ou, pior, que o cartório não reconhece. **A matrícula utilizável é a do
   detalhe.** Isso sozinho justifica o endpoint de detalhe, além do município/UF.

3. 🔴 **`registro_situacao = "Não confirmado"` na PRIMEIRA parcela real testada.**
   `situacao_parcela` = *"Certificada - Sem Confirmação de Registro em Cartório"*. Ou seja: o caso
   que o guard foi escrito para pegar não é raro — apareceu de cara. Vender a matrícula sem essa
   ressalva faria o cliente gastar emolumento (R$ 31+) num documento que pode não corresponder à
   parcela.

4. 🔴 **Detentor vem MASCARADO**: `nome: "XXXXXXRRENTE AGRICOXXXXXX"`,
   `cpf_cnpj: "**.*72.350/0001**"`. Mesma família do CNPJ mascarado do clearance
   ([[project-clearance-cnpj-mascarado]]). Não é lixo de parsing — é máscara da origem. A tela não
   pode exibir esse nome como se fosse a razão social; quem identifica o alvo é o documento
   consultado, não o campo `detentor`.

5. A parcela de um alvo de **MS** está em **MT (Itiquira)** — a fonte é nacional de fato, e o
   município do imóvel não segue a sede do detentor. Não presumir UF do alvo.

Confirmou também as 3 correções do mesmo dia em `SigefParcelasFonte`: `total_registros` = **94**
(antes reportaria 10, o tamanho do corte), `tem_mais_paginas: true` com `total_paginas: 10`, e
`nome` preenchendo a descrição (`"Fazenda Rio Corrente - GLEBA A"`).

## 2026-09-05 — CND Federal: o que a revenda entrega quando o robô não entrega

**Motivo:** os lotes #568/#569 (2026-09-04) tiveram a `cnd_federal` em `retry` — o nó de RPA amd64
ficou inalcançável. Pergunta do Felipe: *"consulta na InfoSimples, vê se sai algo"* — ou seja, o
robô falhou por acaso, ou aqueles alvos não têm certidão emitível?

**Instrumento:** `consulta:smoke-fonte cnd_federal --cpf=… --birthdate=… --force --dump=…`
(`FonteRegistry` direto, sem passar pelo `CaminhoDiretoResolver` — vai à revenda de propósito).

| Alvo | CPF | code | Desfecho | Gasto |
|---|---|---|---|---|
| Alison Woiand (lote #568) | `086.744.419-39` | `611` | INDETERMINADO — "informações insuficientes para emitir pela Internet" | R$ 0,30 |
| Leandro Mussi (lote #569) | `158.206.068-17` | `200` | **Positiva com efeitos de negativa** (REGULAR), certidão `8237.580D.3235.3E80`, validade 20/02/2027 | R$ 0,30 |

**Total: R$ 0,60.** Nada cobrado do cliente, nada persistido.

### Achados

- 🔴 **A revenda NÃO é um caminho melhor — é o mesmo caminho.** No alvo do #568 ela devolve o
  mesmo `611` que o robô traduz como `SemDireitoCertidao`: a Receita não emite pela internet para
  aquele CPF, por caminho nenhum. O `INDETERMINADO` que o cliente viu na tela estava CERTO, e o
  estorno também.
- ⚠️ **Mas no #569 sairia certidão.** Ali o robô falhou por infraestrutura (nó amd64 mudo), não por
  recusa da origem — e, **sem fallback** (decisão de 2026-09-04), o cliente ficou sem um documento
  que existe e é obtível por R$ 0,30. É o preço concreto da independência do provedor: **1 em 2**
  nesta amostra. Amostra pequena; serve para dimensionar, não para reverter a decisão.
- ⚠️ **PF exige `birthdate`** — sem ele a fonte nem sai (`aplicavelPara` barra antes, sem cobrar).
  A data mora no `_alvo_contexto` do resultado persistido.
- ⚠️ `611` é **billable**: a origem cobra para dizer que não consegue emitir.

## 2026-08-31 (3ª rodada) — CAR provado, ONR mapa quebrado na origem, e o CAR veio do MapBiomas

**Onde achei número de CAR real, de graça:** a plataforma pública do **MapBiomas Alerta** publica o
laudo de cada alerta com o CAR sobreposto **na própria URL**
(`/alerta/612986/car/MG-3103405-4266D811310B4471B6F18330051D1255`). SICAR, `registrorural.com.br` e
`dadosabertos.ibama.gov.br` responderam 403/500 a IP de datacenter — a URL do laudo não.

| # | Slug | CAR | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `car/imovel` | MG-3103405-4266D…1255 | **200** | Araçuaí/MG · 684,5179 ha · Imóvel Rural · **Ativo** · 15 vértices | 0,20 |
| 2 | `car/demonstrativo` | idem | **200** | + APP, reserva legal, uso restrito, solo, `condicao_cadastro: Aguardando análise`, retificação 27/12/2022 | 0,24 |
| 3 | `onr/mapa-registro-imoveis` | idem | **600** | *"Unexpected error"* — **`price: null`, NÃO faturado** | 0,00 |
| 4 | `onr/mapa-registro-imoveis` | PA-1505486-E86A…CE47 | **600** | mesmo erro com outro CAR | 0,00 |

**Total: R$ 0,44.**

✅ **`car_imovel` e `car_demonstrativo` deixaram de ser "vendendo sem prova"** — as duas já estavam
liberadas desde antes desta sessão e nunca tinham visto um `200`.

🔴 **`onr/mapa-registro-imoveis` está QUEBRADA na origem, não nos params.** `600` com `price: null`
em dois CARs diferentes e de UFs diferentes: param inválido devolveria `606`/`607` faturado, e a
automação sequer chegou a rodar. Fica FORA da vitrine — e o motivo agora está medido, não suposto.

🔴 **Continua sem caminho: `cafir_imovel` e `nirf_imovel`** — entram por **CIB/NIRF**, que é dado da
Receita e não aparece em nenhuma das respostas que já compramos (nem no CCIR, nem no demonstrativo
do CAR). `cafir_imovel` segue **vendendo sem prova**; `nirf_imovel` segue fora da vitrine.

**Cadeia acesa em produção:** consulta real `sigef_detalhes_parcela` (lote 476, user 1, R$ 0,40)
gravou `codigo_imovel: 0000357789400` no bem *Fazenda Rio Corrente - GLEBA A*. A oferta **CCIR**
agora aparece no dossiê e no canvas com prefill `codigo_imovel` + `uf_sede=MT` — e sem município,
como projetado.

## 2026-08-31 (2ª rodada) — Valor de Referência de SP provado com SQL achado em edital público

**Objetivo:** liberar `pref_sp_valor_referencia`, que exigia o `sql` (11 dígitos) e nunca tinha um
número real para provar. O SQL não vem de fonte nossa: é dado do IMÓVEL, e quem o tem é o dono.

**Onde achei sem gastar:** edital de leilão eletrônico publicado (imóvel na cidade de São Paulo,
11º RI). Editais de praça imprimem "Contribuinte: 000.000.0000-0" — que é o SQL com máscara.

| # | Slug | `sql` | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `pref/sp/sao-paulo/valor-ref` | 16315800067 | **612** | *"Número de cadastro inexistente em 31/08/2026. Favor informar o número de cadastro do imóvel existente à época da transação"* — SQL do mesmo edital, mas extinto/renumerado | 0,20 |
| 2 | `pref/sp/sao-paulo/valor-ref` | 16315801111 | **200** | R ELOI EPPINGER 314 ap 04 · **R$ 231.313,00** | 0,20 |

**Total: R$ 0,40.** Mais 1 consulta real (lote 474, user 1, R$ 0,40 do saldo) para o histórico.

⚠️ **`612` aqui não é "imóvel sem valor": é SQL que não existe NA DATA.** A origem consulta o
cadastro vigente em `data_consulta`, e imóvel desmembrado/unificado some do cadastro antigo. A
mensagem da origem já orienta o caminho (informar o SQL vigente à época) e viaja inteira para a
tela.

🔴 **Defeito NOSSO corrigido junto:** o card mostrava endereço e nada mais — `valor_referencia` e
`sql` não tinham linha no `ResultadoDetalhePresenter`. O valor **É** a consulta. Mesma família do
defeito do CCIR, na mesma sessão.

### O que continua fechado, e por quê

`onr_mapa_registro` (CAR) e `nirf_imovel` (NIRF/CIB) precisam de identificador do IMÓVEL que
nenhuma fonte nossa descobre, e a busca pública falhou: `registrorural.com.br` devolve **403** e o
`dadosabertos.ibama.gov.br` bloqueia IP de datacenter. O CCIR provado nesta sessão **não** traz CAR
nem NIRF — só o código SNCR. O número virá do cliente (recibo do SICAR, carnê do ITR) ou de uma
rodada com proxy BR. ⚠️ Note que `car_imovel`, `car_demonstrativo` e `cafir_imovel` **já estão
liberadas e vendendo sem smoke** — dívida anterior a esta sessão, que este parágrafo registra.

## 2026-08-31 — SNCR/CCIR provado: 12 chamadas, R$ 3,40, e a natureza jurídica que ninguém documentou

**Objetivo:** liberar `sncr_ccir`, que estava no catálogo desde sempre exigindo
`codigo_imovel` + `uf_sede` + `municipio_sede` e **sem nenhuma porta de entrada** — o código do
imóvel no SNCR não é o `codigo_parcela` do SIGEF nem a matrícula, e ninguém o digita de cabeça.

**Encadeamento provado:** `sigef_parcelas` → `sigef_detalhes_parcela` (publica
`area_georreferenciada.codigo_imovel`) → `sncr_ccir`.

| # | Slug | Alvo | code | Resultado | R$ |
|---|---|---|---|---|---|
| 1 | `incra/sigef/detalhes-parcela` | Rio Corrente, GLEBA A | 200 | `codigo_imovel` **0000357789400**, Itiquira/MT | 0,30 |
| 2 | `sncr/ccir` | idem, só `cnpj_titular` | **606** | *"O campo 'natureza_juridica' é obrigatório para pesquisa usando o parâmetro 'cnpj'"* | 0,26 |
| 3 | `sncr/ccir` | `natureza_juridica: Pessoa Jurídica` | **612** | *"A 'natureza_juridica' informada ('PESSOA JURIDICA') não está disponível no site"* | 0,26 |
| 4 | `sncr/ccir` | `natureza_juridica: Sociedade Anônima Fechada` | **620** | *"O CCIR não poderá ser emitido. Imóvel não está ativo."* — params ACEITOS | 0,26 |
| 5 | `incra/sigef/detalhes-parcela` | Rio Corrente, GLEBA B | 200 | MESMO `codigo_imovel`: as 12 glebas são um imóvel só | 0,30 |
| 6 | `incra/sigef/parcelas` | INPASA | 612 | sem parcelas certificadas | 0,30 |
| 7 | `incra/sigef/parcelas` | IACO Agrícola | 200 | 11 parcelas | 0,30 |
| 8 | `incra/sigef/detalhes-parcela` | IACO, Fazenda Ribeirão | 200 | `codigo_imovel` 9090500010748, Costa Rica/MS | 0,30 |
| 9 | `sncr/ccir` | IACO | **608** | *"Dados informados divergentes com o cadastro"* | 0,26 |
| 10 | `incra/sigef/parcelas` | Rio Corrente, `pagina=3` | 200 | 20 parcelas, **11 matrículas diferentes** — outras fazendas do mesmo titular | 0,30 |
| 11 | `incra/sigef/detalhes-parcela` | Fazenda Esperança | 200 | `codigo_imovel` 9080700001756, Sonora/MS | 0,30 |
| 12 | `sncr/ccir` | Fazenda Esperança | **200** | CCIR inteiro: Fazenda Sonora Estancia, 15.979,5893 ha, Grande Propriedade Produtiva, **Quitado**, 28 matrículas, PDF | 0,26 |

**Total: R$ 3,40.** Mais 1 consulta REAL (lote 459, user 1, R$ 0,40 debitados do saldo dele) para
deixar o resultado no histórico — mesma resposta, agora com comprovante e trilha.

### 🔴 `natureza_juridica` é a natureza jurídica da RECEITA, não "PF ou PJ"

O param é o `<select id="selectNaturezaJuridica">` do SNCR, e ele tem **96 opções** — a tabela de
natureza jurídica da RFB ("Sociedade Anônima Fechada", "Empresário (Individual)", "Cooperativa"…).
A doc pública da InfoSimples lista o param e **não diz nada disso**; o valor tem de bater com o
termo do site, e termo errado é `612` FATURADO.

Como se descobriu **sem gastar mais**: o `site_receipt` do erro é o HTML da própria página de
origem. Baixá-lo é grátis, e as 96 `<option>` estão lá. Fica a receita: **em `606`/`612` de param
recusado, leia o `site_receipt` antes de tentar outro valor.**

Consequências no código (`SncrCcirFonte`):
- PJ → a natureza vem do alvo (`ProcessarConsultaJob` já injeta `natureza_juridica` depois do
  `cadastro` gratuito), com o código numérico aparado ("2054 - X" → "X"). Sem ela, `aplicavelPara()`
  recusa: PJ sem natureza é `606` pago;
- PF → `Produtor Rural (Pessoa Física)`, a **única** opção de pessoa física do select (não existe
  "Pessoa Física" solta). Derivado, nunca perguntado.

### O que o `200` ensinou sobre a resposta

- **A resposta é um PDF lido por extrator, e ele derrama a página inteira em alguns campos**:
  `nacionalidade` veio com "BRASILEIRA" + 900 caracteres de rodapé legal;
  `numero_autenticidade` com o número certo + "COMPLEMENTAR - PÁG.: 2 / 2…". Cada campo derramado
  é recortado pelo que deveria conter; o que não casa vira `null`.
- **As matrículas vêm em COLUNAS PARALELAS** (`matricula_transcricao`, `uf_municipio_cartorio`,
  `cns_oficio`, `data_registro`, `registro`, `livro_ficha`, `area`), cada uma uma string de valores
  separados por espaço. Zipadas viram a tabela de registros do imóvel (28 linhas neste alvo).
  🔴 Só zipa com **contagens iguais** — alinhar colunas de tamanhos diferentes casaria a matrícula
  de um registro com a área de outro.
- `area_certificada = 0,0000` em imóvel de 15 mil ha **não é falha de leitura**: é o INCRA dizendo
  que nada ali tem georreferenciamento certificado.
- **`municipio_sede` é o do IMÓVEL, não o do cartório.** O `608` do item 9 é exatamente essa
  divergência. Por isso a oferta do dossiê/canvas manda `codigo_imovel` + `uf_sede` e **deixa o
  município em branco**, com ressalva.

### Defeito NOSSO que só a chamada real expôs

O card do cliente saiu com **duas linhas** ("Status da consulta" e "Consultado em") sobre uma
consulta que trouxe 15.979 ha, classificação fundiária e 28 matrículas: o normalizador aninhava
tudo em `dados.imovel.*` e o `ResultadoDetalhePresenter` lê `dados.<campo>` escalar. Achatado, mais
lista própria para as matrículas. É o mesmo defeito de [[project-fonte-dado-sem-veredito]] — e ele
volta toda vez que uma fonte nova inventa um shape só dela.

## 2026-08-30 — TJSP, a família `pedido-certidao`: 5 certidões provadas e 3 mentiras do painel

**~R$ 2,92** — 8 chamadas de etapa 1 (`header.price` medido: **R$ 0,24** cada, não R$ 0,20) e
5 de etapa 2 (R$ 0,20 de tabela). Alvos: `63112970000107` (empresa própria, PJ) e `08403652178`
(PF do dono). Saídas em `assets-privados/smokes/2026-08-30-tjsp-distribuicao/`.

**Resultado: a família inteira FUNCIONA.** Os 5 pedidos protocolaram e a etapa 2 baixou o PDF **na
primeira conferência** — certidões `4276280` (falências) · `4276284` (cível) · `4276313` (execução
penal) · `4276314` (inventários) · `4276315` (criminal), todas NEGATIVAS, com fé pública e código de
autenticação. O contraste com a família velha é o ponto: `obter-cert-1grau` cobra o pedido e nunca
entrega; esta entregou 5 de 5 em minutos, e **sem GOV.BR nem A1**.

### 🔴 Três exigências que o painel declara como opcionais — e são obrigatórias, `606` BILLABLE

Cada uma custou uma chamada para descobrir. O painel lista `rg`/`cin` como "PF, opcional" e amarra
`genero`/`nome_mae` ao modelo 6. A origem diz outra coisa:

| Erro medido | O que o painel dizia | Regra real |
|---|---|---|
| *"O parâmetro 'rg' não pode ser vazio caso o parâmetro 'cpf' seja preenchido."* | `rg`/`cin` opcionais | **`rg` OU `cin` em toda PF** |
| *"O parâmetro 'genero' não pode ser vazio caso 'modelo' seja 1, 2, 4 ou 5 para PF."* | `genero` só no modelo 6 | **`genero` em toda PF** — a mensagem disparou no modelo **7**, que ela nem lista (e cita o `5`, que o painel dá como inexistente) |
| *"O parâmetro 'nome_mae' não pode ser vazio caso 'modelo' seja 6 ou 7."* | `nome_mae` só no modelo 6 | **`nome_mae` nos modelos 6 E 7** |

Consequência de produto: `TjspDistribuicaoFonteBase::faltandoPf()` barra o alvo incompleto **antes**
da chamada — sem isso, todo cliente PF sem RG no cadastro pagaria R$ 2,00 por uma recusa. E o que o
cadastro tiver de `nome_mae`/`birthdate` vai junto em qualquer modelo: descobrir a próxima exigência
custa R$ 0,24 por tentativa.

### 🟢 O que o PDF ensinou (e o payload não diz)

- **`certidao_tjsp_civel` (modelo 4) CONTÉM os modelos 1 e 2.** O documento declara pesquisar
  *"AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES, FALÊNCIAS, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E
  EXTRAJUDICIAIS, EXECUÇÕES FISCAIS E JUIZADOS ESPECIAIS CÍVEIS"*. As específicas só valem à parte
  quando o destinatário as exige pelo nome — o chip da vitrine passou a dizer isso, senão o
  comprador leva três e paga R$ 6,00 pelo alcance de uma.
- **A natureza bate com o `modelo` nos 5.** Conferido abrindo cada PDF, que é a única forma: a
  etapa 2 **não devolve `tipo_certidao`**. Falências → "PEDIDOS DE FALÊNCIA, CONCORDATAS…";
  inventários → "INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS"; execução penal → "EXECUÇÕES CRIMINAIS";
  criminal → "AÇÕES CRIMINAIS".
- **`normalized_pedido_data` NÃO é ISO** — veio `30/08/2026`, igual ao `pedido_data`. Quem confiar
  no nome do campo manda BR na etapa 2 e leva `607`.
- **O eco do e-mail chama-se `email`**, não `email_envio` (o nome do param de entrada).
- **"Esta certidão é sem custas"** — o TJSP não cobra emolumento. Todo o preço é da automação.
- A certidão de falências avisa: *"Necessário complementar com a certidão Comarcas e Turmas
  Recursais (Primeiro Grau) Cível"* — é a que a família velha emitia, e é o argumento para não
  aposentar a busca processual do TJSP junto com ela.

### 🔴 Dois defeitos NOSSOS que só uma chamada real expõe

1. **`CertidaoPedidoService` montava o alvo da etapa 2 como `['cnpj' => $documento]`, cravado.**
   Todo pedido de PESSOA FÍSICA mandava o CPF no param `cnpj` → *"O parâmetro 'cnpj' é inválido"*,
   com o pedido já protocolado e pago. Ficou dormente enquanto só havia fontes PJ de 2 etapas
   (TJMS, TJRJ, TRF3, ONR). Corrigido na fonte única: o tipo sai do documento (11 dígitos = CPF).
2. **O worker de longa duração não conhecia as fontes novas** e falhou 4 pedidos com "Fonte de 2
   etapas indisponível". `queue:restart` resolveu — é o aviso do `CLAUDE.md`, e vale para todo
   deploy de fonte nova.

---

## 2026-09-10 — 4 processuais fechadas: quais dá para abrir (R$ 0,48)

**Motivo:** auditoria do acervo (`processos`) achou 10 fontes processuais que rodam/rodariam sem
implementar `FonteProcessual` — ou seja, cobram e o processo não entra no acervo. Das 5 judiciais,
4 estavam em manutenção e o docblock delas manda o smoke pago decidir. Alvo: CNPJ do INSS
(29.979.036/0001-40), litigante federal massivo — melhor aposta de resultado positivo.

| slug | code | billable | price | o que ensinou |
|---|---|---|---|---|
| `cnj/seeu/processos` | **200** | sim | **0.24** | **7 processos.** Chave do número é `numero_processo`. Campos: `partes[]` (`{nome, valor}`), `data_distribuicao` (dd/mm/aaaa), `classe_processual`. 🔴 Os 7 vieram de **três tribunais** (`4.01`, `4.03`, `4.04`) na MESMA resposta |
| `tribunal/trf2/processo-eproc` | 612 | **sim** | **0.24** | Contrato OK, params `{cnpj}` bastam. Alvo negativo → forma do registro **não** medida |
| `tribunal/trf5/processo` | 615 | não | 0.0 | Origem fora do ar. Inconclusivo, sem cobrança |
| `tribunal/tse/pje` | **603** | não | 0.0 | *"Consulta não habilitada para a sua conta"* — slug restrito |

**Preço real das duas billable: R$ 0,24** (o painel dizia "0.24" como exemplo histórico; agora está
medido). Gasto total do lote: **R$ 0,48**.

### O que se decidiu com isso

- **SEEU implementado** (`FonteProcessual` + `ProcessosDeRelacaoSimples`), com
  `tribunaisAtendidos() = []`. É índice NACIONAL, não porta de tribunal: declarar `4.01/4.03/4.04`
  faria o `TribunalRouter` elegê-lo para monitorar um processo do TRF1, e ele só enxerga execução
  penal. Lista vazia alimenta o acervo sem entrar no roteamento. Ver
  [`docs/produtos/monitoramento-processos/expansao-tribunais.md`](../../produtos/monitoramento-processos/expansao-tribunais.md).
- **`tribunal/tse/pje` NÃO será pedido à InfoSimples** — vedado por decisão permanente
  ([[feedback-construir-nunca-pedir-liberacao]]). Ou nasce nativo, ou sai da vitrine. **Pendente.**
- `trf2`/`trf5` seguem fechadas, esperando um alvo com processo de verdade (trf2) e a origem voltar
  (trf5).

### ⚠️ A allowlist de teste está VAZIA em produção

Os 4 smokes avisaram: *"Allowlist VAZIA: qualquer documento passa. Configure
`CONSULTAS_INFOSIMPLES_TESTE_CNPJS` para proteger o saldo."* O gasto foi intencional aqui, mas a
proteção contra smoke em documento errado não existe hoje.

## 2026-09-10 — `certidao_tjsp` religada: o par `instancia=1` provado, e a certidão diz por que existe

**R$ 0,52** — `tribunal/tjsp/pedido-civel` R$ 0,28 (`200`) + `tribunal/tjsp/obter-cert-1grau`
R$ 0,24 (`200`). Alvo: nosso próprio CNPJ `63112970000107` (F. D. D. SERVICOS LTDA, MS/DOURADOS).
Pedido **2502822** → **certidão 2502822 NEGATIVA**, PDF baixado e conferido. `CertidaoPedido #27`
criado com `--registrar-pedido`, então o protocolo **não ficou órfão** no tribunal.

O smoke existia para responder uma pergunta: o par ainda funciona desde que a etapa 2 voltou do
`615`? Funciona — e o documento entregou três coisas que o payload não diz.

### 🔥 A origem NOMEIA a certidão, e o nome fecha o diagnóstico

`data[0].tipo_certidao` = **`"Comarcas e Turmas Recursais (Primeiro Grau) - Cível"`** — palavra por
palavra o nome que o TJSP dá à certidão do **eproc** de 1º grau. E o corpo do PDF confirma:
*"pesquisando os registros de distribuições de AÇÕES CÍVEIS EM GERAL **no sistema eproc**"*.

Isto encerra a dúvida que manteve a fonte fora da vitrine por 6 semanas: `instancia=1` **não** é
duplicata do modelo 4 da família `pedido-certidao` (que é SAJ). São sistemas diferentes, e o
`tipo_certidao` da própria origem diz qual é qual.

### 🔥 O PDF IMPRIME a obrigação de complementar

> *"Necessário complementar com a certidão de distribuição Cível em Geral – SAJ SGC."*

O tribunal escreve isso **dentro do documento que vende**. Não é leitura nossa de uma página de
portal: é o rodapé da certidão. Quem compra só uma das duas leva meia resposta, e o papel avisa.
Virou texto do card (`advocacia.catalogo.certidao_tjsp.especificidades`).

### 🔴 A eproc de 1º grau aponta o RÉU, não o autor — e a de 2º grau aponta os dois

> 1º grau (2502822): *"Esta certidão **não aponta** ordinariamente os processos em que a pessoa cujo
> nome pesquisado **figura como autor(a)**."*
> 2º grau (2488753): *"aponta ordinariamente os processos em que a pessoa cujo nome pesquisado figure
> **no polo ativo ou passivo**."*

Diferença material entre dois produtos que a tela mostra lado a lado. Sem dizê-la, venderíamos como
"nada consta" um silêncio que a origem nunca prometeu preencher. Virou a especificidade
*"Aponta o réu, não o autor"*.

### O que mais o par confirmou

- **`instancia` é ecoado como texto, não como número**: entra `"1"` e volta
  `"Comarcas e Turmas Recursais (Primeiro Grau) - Cível"`. Não dá para conferir a instância pedida
  comparando com o que entrou — só o `tipo_certidao` por extenso, ou o PDF.
- **`uf` entra sigla e volta por extenso**: mandou `MS`, ecoou `MATO GROSSO DO SUL`.
- **`cnpj` volta só a RAIZ** (`63112970`), como no 2º grau. A certidão é por NOME, e ela mesma diz
  que não confere o par nome↔CNPJ.
- **Emissão imediata**: pedido às 07:33, certidão emitida às 07:33 (mesmo minuto), `estado=baixada`
  na primeira conferência. O 2º grau levou 32 s. "Nada consta" sai na hora, como o TJSP anuncia.
- **O nome do titular da credencial sai impresso** — *"Solicitado por: FELIPE DEVECCHI DAIGE - CPF
  ***.036.521-** Prata"* —, consequência da credencial de SISTEMA
  ([[project-consultas-govbr-credencial]]). Some quando houver custódia de A1 por usuário.
- **Autenticidade conferível por 90 dias** em `certidoes.tjsp.jus.br/download`.

## 2026-09-10 · `certidao_tjsp_criminal_eproc` (A52/A118) — R$ 0,52, **linha fechada**

| Etapa | Slug | `code` | Custo | Resultado |
|---|---|---|---|---|
| 1 | `tribunal/tjsp/pedido-criminal` | `200` | **R$ 0,28** | `numero_pedido` **2515707** |
| 2 | `tribunal/tjsp/obter-cert-1grau` | `200` | **R$ 0,24** | certidão **2515707**, NADA CONSTAR, PDF arquivado |

Alvo: `63112970000107` (a nossa própria empresa), PJ, `--com-cadastro`. Ledger `provedor_custos`
#978/#979. `CertidaoPedido #29`, `estado=baixada` na **primeira** conferência — o pedido **não**
ficou órfão (`--registrar-pedido --user=1`).

### O que este smoke provou — e ele existia para provar UMA coisa

🔴 **A pergunta era "esta certidão responde pelo eproc ou repete o SAJ?", e só o PDF responde.** O
payload não diz o sistema em lugar nenhum. O documento diz, em letras:

> *"CERTIFICAMOS que, pesquisando os registros de distribuições de AÇÕES CRIMINAIS **no sistema
> eproc**, verificamos NADA CONSTAR em nome de: F. D. D. SERVICOS LTDA"*
>
> *"**Necessário complementar com a Certidão de Distribuição de Ações Criminais SAJ SGC.**"*

Logo **não é duplicata** da `certidao_tjsp_criminal` (`modelo=6`, SAJ) — é a outra metade do 1º grau
criminal, e o tribunal manda somar as duas, exatamente como no par cível. **A52/A118 FECHADAS.** O
ramo alternativo previsto (repetir o SAJ ⇒ **apagar** a fonte) foi descartado por medição.

### O que mais ele confirmou

- ✅ **`obter-cert-1grau` serve o pedido CRIMINAL.** Era a inferência mais cara da classe — o slug se
  chama "1º grau", não "cível", e já servia o `pedido-civel` nas duas instâncias. Ele é o download do
  **portal**, não do produto.
- 🔴 **O `pedido-criminal` custa R$ 0,28, não os R$ 0,26 do `pedido-civel`.** A simetria teria escrito
  R$ 0,46 em `custo_provedor_ciclo` contra R$ 0,52 reais — e o piso do Corporativo (R$ 0,40) já fica
  abaixo dos dois. **Custo de fonte nova se mede, não se herda da irmã.**
- ✅ **`tipo_certidao` ecoa `"Comarcas e Turmas Recursais (Primeiro Grau) - Criminal"`** — o rótulo da
  família do eproc com a natureza trocada. É o indício mais forte disponível ANTES de abrir o PDF,
  mas continua sendo indício: ele nomeia a INSTÂNCIA, não o sistema.
- ✅ **Não é gated por UF, e agora está medido:** o alvo tem sede em **DOURADOS/MS** e a certidão saiu
  cobrindo *"todas as Comarcas/Foros Regionais e Distritais do Estado de São Paulo"*.
- ⚠️ **Identifica a PJ por NOME + RAIZ do CNPJ** (*"Raiz do CNPJ: 63.112.970"*), nunca pelo número
  completo — mesmo comportamento do cível.
- ⚠️ **O documento declara que NÃO vale para fins eleitorais**, em caixa alta. Virou especificidade
  do card.
- ✅ **Emissão imediata**: pedido às 20:58, certidão emitida às 20:58, `baixada` na 1ª conferência.
- ✅ **Derrubou um alarme falso de graça:** a máscara *"CPF ***.036.521-**"* impressa pela credencial
  de sistema **bate** com `084.036.521-78` — esconde os 3 primeiros dígitos e os 2 do verificador. O
  [`anexo-antecessores-sp.md`](../../verticais/imobiliaria/anexo-antecessores-sp.md#eproc) registrava
  isso como divergência não resolvida e pedia reabrir o PDF da 2488753; não precisa.

## 2026-09-23 · `sintegra/unificada` com `uf=MG` — `606` BILLABLE R$ 0,23

Alvo `09162318000143` (MARBOI, Betim/MG), chamada direta para achar a IE. Resposta `606`: *"Um dos
pares de parâmetros deve ser informado para login no gov.br: 'login_cpf'/'login_senha' OU
'pkcs12_cert'/'pkcs12_pass'."* — **em MG o SINTEGRA exige credencial GOV.BR**, igual à
`sefaz/mg/certidao-debitos` (lote 432). Sem credencial, não chamar: é R$ 0,23 sem dado.
Repetido nos lotes 734/735 pela tela. **Fechado no mesmo dia:** `consultas.sintegra.ufs_govbr`
(`MG`) faz a `SintegraFonte` mandar a credencial de sistema, e sem ela MG fica INDISPONÍVEL.
⚠️ Com a credencial, o próximo esperado é `620` de autorização pendente até o titular do login
autorizar o portal da SEFAZ-MG (ver entrada abaixo).

## 2026-09-23 · `sintegra/unificada` MG com gov.br de sistema — `620` BILLABLE R$ 0,23

Lote 740, alvo `06981180000116` (CEMIG, BH/MG), já com `login_cpf`/`login_senha`. O `606` fechou, e
veio `620`: *"É necessário autorizar a primeira vez manualmente o gov.br para ter acesso ao serviço
que você solicitou (https://dfe-portal.svrs.rs.gov.br/NFE/CCC - faça login com gov.br no serviço
disponível nesta página)"*. 🔴 **O portal do SINTEGRA-MG é o CCC da SVRS, NÃO o
`cdt.fazenda.mg.gov.br` da CND Estadual** — autorizar um não libera o outro.

**Fechado no mesmo dia:** o titular do login de sistema autorizou o CCC com o gov.br dele e o lote
741 (mesmo alvo) deu `200` R$ 0,23 — Habilitado, IE `623221360087`, PDF arquivado. A exigência é da
ORIGEM: a InfoSimples só executa a automação logando com a NOSSA credencial, não tem login próprio.
🔴 O SINTEGRA-MG depende do gov.br PESSOAL do titular — trocar a senha ou revogar a autorização no
CCC derruba a UF de volta para `620` faturado.

## 2026-09-23 · `sintegra/unificada` — varredura de 9 UFs sem credencial (lote 742)

Um CNPJ por UF, só `cnpj`+`uf`. **Nenhuma pediu gov.br** — MG segue sendo a única.
`200`: MA, MT, PR, RN, RS. `612` (sem IE, billable): DF, GO, SC. `608` "não possui inscrição
cadastrada" (billable R$ 0,15): AP — é o nada-consta do Amapá, não param errado. Já provadas antes
com `200`: SP, RJ, MS. | R$ 1,57

## 2026-09-23 · `sefaz/mg/certidao-debitos` com gov.br de sistema — `620` BILLABLE R$ 0,23

Alvo `09162318000143` (MARBOI), tentado porque o caminho direto (`cnd_estadual_direta_mg`) devolve
`403 Erro de permissão` para esse CNPJ. **A autorização manual de 2026-08-28 nunca foi feita:** o
`620` segue pedindo *"realizar um acesso manual no portal da SEFAZ/MG (https://cdt.fazenda.mg.gov.br)
e autorizar o acesso ao sistema com este login GOV.BR"*. Não repetir antes do titular do login
autorizar. O portal público antigo (`www2.fazenda.mg.gov.br/sol/ctrl/SOL/CDT/SERVICO_829`) responde
`Ação inválida` — morreu.

## 2026-09-24 · `tribunal/trt15/ceat` POSITIVA — `200` BILLABLE R$ 0,19

Alvo `19919062000120` (J.A. FAGUNDES ILUMINACAO), params `cnpj` + `nome` + `cpf_solicitante`, para
ver o shape de uma positiva do TRT15 (nunca medida — a tabela de 2026-09-11 só tinha negativas).
**A resposta NÃO traz os processos:** só `certidao_codigo`, `conseguiu_emitir_certidao_negativa:
false`, `emissao_data`, `validade_data`, `mensagem` ("…foram encontrados os seguintes processos:"),
`nome` e `site_receipt`. A relação (número CNJ + classe, agrupada por vara) existe apenas no PDF da
certidão. Desde então `CeatTrtFonte::completarComComprovante()` lê os números do comprovante
arquivado. Lote 763, conta 595.

## 2026-09-25 · `registradores/matric/lista` — `200` BILLABLE R$ 0,15

Conferência do lote #773 (matrícula 98244, 1º RI de Campo Grande/MS), cujo `matric/pedido` voltou
com corpo sem JSON (`code 0`, `billable: null`) depois de ~98 s. Pelo `consulta:reconciliar-cartorio
--lote=773`: lista respondeu `200` e **nenhum protocolo casou** — nenhum emolumento saiu, o estorno
de R$ 22,40 ao cliente estava correto. Preço cobrado pela lista foi R$ 0,15 (não os R$ 0,20 do doc).

## 2026-09-30 · `registradores/info-conta` — conta PJ por e-mail/senha — `608` ×2, BILLABLE R$ 0,15 cada

Primeiro teste da conta PJ da OficialData no RI Digital com **e-mail e senha** (chaves
`CONSULTAS_REGISTRADORES_PJ_LOGIN/_SENHA` no `.env`, ainda não lidas pelo código). Params `email` +
`senha`, montados à mão no tinker (não pelo `CredencialRegistradores`, que ainda aponta para a conta
pessoal). Sem emolumento, sem protocolo.

- `tipo_login` omitido (`saec`): `608` — *"Não foi possível realizar o login. Caso os dados informados
  estejam corretos…"* (mensagem genérica).
- `tipo_login=corporativo`: `608` — *"Seu usuário ou senha estão incorretos."* A mensagem mudou, então o
  pedido chegou à checagem de credencial da área corporativa e foi recusado ali.

🔴 **Causa real: senha errada por UM caractere.** A senha termina em ponto; o ponto foi lido como
fim de frase na mensagem e gravado sem ele. Com a senha certa, 3ª chamada (`tipo_login` omitido =
`saec`): **`200`**, R$ 0,15, `creditos: "R$ 100,00"`, `ecpf: "F."`. Ou seja: **conta PJ entra por
e-mail+senha no `saec`**, e o `corporativo` NÃO é o dela (lá o `608` dizia "usuário ou senha
incorretos" também por causa da senha — o teste não separa as duas coisas, mas o `saec` basta).
A mensagem genérica do `saec` era a mesma de senha errada; não inferir "fluxo travado" dela.
Total R$ 0,45.

### 2026-09-30 · mesma conta PJ, agora por certificado A1 — `604`, NÃO faturado

Com o e-CNPJ `63.112.970/0001-07` (`/var/www/segredos/ri-digital-ecnpj.pfx`, validado local e grátis
por `consulta:validar-certificado-ridigital`, vence em 24/08/2027) em `pkcs12_cert` (base64 cru) +
`pkcs12_pass`, `tipo_login` omitido: `604` · `billable: false` · *"Não foi possível decriptar os
parâmetros. Reveja sua integração."* É o mesmo muro da §4.3 do README (2026-08-28): a InfoSimples
exige a cifra própria dela, e o contrato não está na doc pública (conferido de novo em
`infosimples.com/consultas/receita-federal-cte`). **Consequência para a virada da conta ONR:** o
caminho por certificado de `CredencialRegistradores` (base64 cru) recebe `604` em toda chamada. A
§2.6 de `docs/provedores/onr/onr-ridigital.md` não pode ser executada como está até alguém colar o
esquema de cifra do painel. Custo R$ 0,00.

## 2026-09-30 · `incra/sigef/parcelas` nada consta — `612` BILLABLE R$ 0,25

CPF fictício válido `52998224725`, credencial gov.br da conta. Resposta `nao_encontrado` com
`site_receipts[0]` em **HTML de 33 KB** (página "Consulta de Parcelas · Resultados: 0" do SIGEF,
`<base href="https://sigef.incra.gov.br/consultar/parcelas/">`). Chamada feita só para capturar esse
recibo: ele puxa `/static/dsgov/dist/dsgov.min.css` (design system gov.br), que leva o dompdf acima
de 256 MB — erro fatal que matou o worker nos lotes 756 e 807 e fez o SIGEF ser pago 9× e 3×. Sem a
folha `dsgov`: 1,9 s e 18 MB. Correção em `consultas.comprovantes.css_bloqueado`.

## 2026-10-07 — saldos das duas contas e abandono MG #15

A pedido do usuário, leitura de saldo apenas, sem pesquisa, matrícula, certidão ou emolumento. Conta pessoal (`principal`, RPA pesquisa prévia): R$ 20,46. Conta PJ OficialData (`registradores/info-conta`, matrícula/certidão): R$ 76,92, code 200. InfoSimples: duas chamadas billable de R$ 0,20 cada (R$ 0,40 total); primeira code 606 por omissão de `email` na seleção manual de parâmetros, corrigida usando o trait canônico `CredencialRegistradores`. Não representa homologação R3. Evidência sem segredo: `assets-privados/r3-homologacao/saldos-contas.json`.

Pedido local MG #15 estava `enfileirado` com erro `SEM_SALDO`, sem protocolo, slug, cobrança, pagamento ou queda de saldo; não havia job de pesquisa na fila. Usuário autorizou abandonar. Transição sob lock para `falha`, erro `ABANDONADO_USUARIO` com erro anterior preservado; linha mantida para auditoria. Reserva caiu de R$ 44,90 para R$ 0,00. Disponível pessoal R$ 20,46; `comporta(7.62)` = true para SP. Nenhuma credencial ou conta foi trocada.

## 2026-10-08 — `registradores/certid/download` devolve o RECIBO do cartório com `200` — 2× R$ 0,20

Pedido `P26100250427D` (1º RI de Dourados/MS, inteiro teor da matrícula 19097, pedido #85), via
`consulta:probe-registradores-certid-download`. As duas chamadas: `code 200`, `billable: true`,
`price 0.2`, `data[0]` só com `informacoes_conta` (saldo da conta PJ no portal: R$ 19,35) e
`site_receipt`. O PDF do `site_receipt`: 1 página, iText 5.5.12, criado 08/10 11:37 pelo sistema
do cartório — "Pedido de Certidão" nº 97.246 com código/senha de acompanhamento, **sem** o link do
validador do ONR. Não é a certidão: o motor tinha tomado esse `200` por entrega. Regra e correção em
[registradores-certid.md](registradores-certid.md). Total: R$ 0,40, nenhum emolumento.

Mesmo dia, 14:39–14:40: o cartório já marcava o pedido `FINALIZADO` (certidão emitida, NF enviada
13:15). Uma conferência adiantada pelo motor (`P26100250427D`) e um probe com o protocolo externo do
cartório (`S26100270024D`): ambos `200`, R$ 0,20 cada, `site_receipt` com o mesmo recibo de 1 página
(611.465 bytes, criado 11:37:21). +R$ 0,40.

17h32: download MANUAL no portal (conta PJ, sem custo) mostrou 2 anexos no pedido — recibo
(`_52444573`, 1 pág.) e certidão (`_52444574`, 2 pág., validador `86X33-P6XAX-ADGT5-VLF95`, criada
11h37:19). O `certid/download` só devolve o primeiro. Entregue ao cliente por
`certidoes:entregar-manual 85` às 17h33 (cartão, e-mail, WhatsApp com `delivery_ack`).



### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/r3-homologacao` → `assets-privados/tecnico/referencias/r3-homologacao`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/2026-08-30-tjsp-distribuicao` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/2026-08-30-tjsp-distribuicao`.
- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.


## 2026-10-18 · CND-SP / Hidratop — `615`, API pausada, sem cobrança

Teste único expressamente autorizado pelo usuário, às 17h33 BRT (domingo), CNPJ
`97551165000193`, slug `sefaz/sp/certidao-debitos`. Chamada direta pelo provider com throttle,
sem gate local de horário, sem alteração global e sem débito de cliente. Retorno `615`,
`data_count=0`, `header.billable=false`, `header.price="0.0"`: API temporariamente pausada;
provedor aponta instabilidade como motivo provável. Nenhuma certidão; não demonstra que a
causa foi o horário. Custo R$ 0,00, sem retry/solver. Cadastro da Hidratop é MS; alvo dirigido
a SP exclusivamente para testar esse serviço. [Ledger da origem](../sefaz-sp/smokes.md)
registra escopo, evidência privada e limites após migração oficial ao SIDEB em 14/10.

## 2026-10-19 — PE: diagnóstico histórico e configuração, sem novo smoke pago

Releitura do resultado do lote 1014: `cnd_estadual`, `606/fatal`, `billable=true`, mensagem exigindo login/senha ou A1. Trata-se da chamada já feita em18/10SP, não nova despesa. Produção antes: lista MG e parâmetros PE somente cnpj/uf; depois: MG/PE e chaves login_cpf/login_senha presentes. Valores secretos não registrados. A1 inativo; login configurado. Aplicabilidade local verdadeira não comprova emissão. 102 testes/237 asserções aprovados no banco isolado; custo novo R$0, nenhuma reconsulta/cobrança/estorno.

## 19/12/2026 — Teste local de pausa

A chave `CONSULTAS_PROVEDOR_INFOSIMPLES_ATIVO=false` bloqueia também o uso direto de `InfoSimplesProvider::consultar`. A habilitação preexistente `CONSULTAS_INFOSIMPLES_ATIVO` continua controlando a prontidão das fontes que a usam. Validação em `PausaProvedorTest` com HTTP simulado. Sem chamada externa, custo ou nova homologação.

## 21/12/2026 — Diagnóstico pelos registros locais

De 01 a 17/12 os logs da aplicação registraram 50 respostas `603` com mensagem explícita de conta sem saldo, inclusive em CND Federal, Cadastro PF e FGTS. O código isolado também pode ter outras causas. A última ocorrência encontrada foi em 17/12. O saldo calculado pela aplicação parte de uma anotação de 18/10 e não confirma o saldo atual no painel do fornecedor.

Em 21/12 a pausa geral da InfoSimples estava ativa. Valor de Referência SP e Certidão de Imóveis da SPU dependem desse caminho, sem falha própria recente comprovada. Cadastro PF e CND Federal têm incidentes automáticos para revalidar. FGTS tem também uma manutenção manual. Nenhuma trava ou saldo foi alterado.

A [retirada paulista](../cenprot/smokes.md) independe dessa pausa. O teste com HTTP simulado confirmou que o endereço antigo é recusado antes do envio mesmo com o provedor habilitado. Nenhuma emissão ou chamada faturável. Custo R$ 0,00.

## 22/12/2026 | Verificação local do comprovante

Os comprovantes próprios de consulta usam `pdf.comprovante.index`. Em `BcbValoresReceberComprovanteTest`, a resposta simulada mantém o desfecho mesmo com exceção forçada no gerador. Teste com dados fictícios, sem acesso ao provedor, execução de robô ou cobrança. O contrato externo permanece igual.
