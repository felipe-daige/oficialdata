---
status: em-andamento
atualizado: 2026-10-14
owner: Felipe
tags: [produtos, relatorios, bens, execucao, advocacia, design]
---

# R3 — Relatório de busca de bens (design para execução)

> Índice: [`README.md`](README.md). Irmão do [R1](r1-pessoa-empresa.md), que já está construído e é a
> base de código deste. Escrito em 2026-10-07 com as fontes conferidas no catálogo de produção.
> **Quem executa: leia o §12 antes de abrir qualquer arquivo.**

## Liberação comercial — 13/10/2026

- [x] Acesso liberado para clientes autenticados por configuração de produção; preços, saldo, fontes disponíveis e isolamento por conta preservados.

Log: 13/10/2026 — Lançamento autorizado e ativado; validação e evidências no [README](README.md). Referências a “só admin” nas etapas anteriores descrevem o lançamento restrito, superado por esta atualização.

## Revisão de legibilidade — 13/10/2026

- [x] Metodologia e limites gerais passam à tela do resultado (`_metodologia.blade.php`), com conteúdo por produto. PDF conserva as lacunas da consulta e evidências.
- [x] Blocos curtos permanecem juntos quando cabem numa página; tabelas extensas continuam paginadas. Badges alinhados e crédito com destaque verde somente para negativa confirmada. Ônus usam rótulos capitalizados e coluna ampliada.

Log: 13/10/2026 — Correções solicitadas pelo usuário aplicadas transversalmente; testes, revisão visual e evidências no README do produto.

## PDF — revisão de 13/10/2026

### Simplificação vigente — após revisão do usuário

- [x] 13/10/2026: nome da fonte e badge da empresa usam alinhamento vertical comum e intervalo explícito; conferência visual no PDF claro de três páginas, sem alteração web ou chamadas externas.

- [x] Usuário aprovou a estrutura objetiva; rótulos visíveis passam a “Cartórios”/“Pesquisa em cartórios”, sem mencionar ONR no corpo editorial. Integração e fontes permanecem iguais.

- [x] Totais apresentados uma vez nos indicadores; removidos tabela duplicada, segunda lista de pendências, seção genérica “Registros encontrados” e avisos repetidos. Estados continuam explícitos na cobertura.
- [x] Foto ao lado do endereço, sem corte da atribuição Google. Matrícula e referência ocupam a mesma linha; vínculos conhecidos preservados, ausência não repete “Não informado” em todas as linhas.
- [x] Fonte/resultado das empresas ficam junto da ficha, sem repetir toda a empresa na cobertura. Ressalva comum curta ao fim; histórico, documentos e dados disponíveis preservados.

Validação: 26 testes R3/145 asserções e 11 testes de anexo de sócio aprovados. Prévia com Google passou de 5 para **3 páginas**, revista em raster; matrículas, referência, endereço, imagem e empresa conferidos. Casos vazio, 50 matrículas, QSA de 20 sócios e originais renderizados, com extração textual verificando integridade. Nenhuma nova chamada externa. PDF claro, sem mudança de interface web; não houve revisão de navegador light/dark. Entrega: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/bens-pdf-editorial-20261013/busca-de-bens-enxuta.pdf`.

Log: 13/10/2026 — Corte de redundâncias e composição compacta após o usuário considerar a versão anterior excessiva.

### Ajuste de endereços e indicadores

- [x] Identidade navy/dourado; três números grandes com badges: matrículas ONR, endereços da base própria privada e empresas pesquisadas. Fonte não consultada/sem resposta exibe traço, sem inventar zero conclusivo. Cobertura também usa badges.
- [x] As frases “empresa vinculada pesquisada / Bens das empresas não são bens diretos do consultado” e “Contagens de registros; propriedade e disponibilidade para penhora não confirmadas” foram retiradas. Ressalvas ficam na cobertura.
- [x] **Base própria privada = endereços** de `investigativa_cpf`, obtidos na identificação do próprio pedido PF. `MontarRelatorioBens` reaproveita e deduplica esse bloco, sem nova consulta, sem contatos/familiares e sem gerar matrícula. Não cria consulta CPF para CNPJ. Anexo de sócio conserva a minimização vigente e não inclui esses endereços.
- [x] **ONR = matrículas**, somente nos lotes das UFs escolhidas; contratação e gates preservados. Histórico já persistido em `composicao.base_propria` continua separado sob “Acervo de consultas anteriores”; esse acervo de `bens_encontrados` não é a base privada de endereços.
- [x] `LocalizacaoBensPdf` usa `ImagensLocalizacaoComprovante`: uma resolução por endereço único na geração, antes das duas passadas de paginação. Satélite/fachada disponíveis, data da fachada e atribuição Google preservadas; teto de consumo e precisão seguem o serviço existente. Falha omite fotos e conserva o endereço. Município, descrição e cartório nunca são usados como endereço por inferência.
- [x] Projeção histórica permite só os campos públicos estruturados do endereço, sem carregar notas/identificadores privados entre contas.

Smoke visual de 13/10/2026: uma localização pública do MASP, sem relação com pessoa/empresa real da amostra. Google entregou satélite embutido com atribuição; fachada não disponível nessa execução. Nenhuma chamada ONR ou base privada. Custo/contagem seguem `ConsumoMapasService`; não foi verificada cobrança final do Google. Re-render reutiliza a mesma imagem, sem chamada adicional. Gerador: modo `enderecos-google` é explicitamente online; `enderecos <png>` é offline.

Validação desta revisão: **52 testes/273 asserções e Pint aprovados**. Evidências: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/bens-pdf-editorial-20261013/busca-de-bens-enderecos.pdf`, `resumo-com-indicadores.png` e `endereco-com-google.png`. Paginação final: amostra com Google em 5 páginas, vazio em 1, 50 matrículas em 8 e originais anexados em 7; todos os registros e originais preservados. Teste de deduplicação de mapas, fallback sem imagem, whitelist e integração de endereços privados do pedido; prévia PDF clara revisada em raster. Não houve alteração de interface web nesta revisão, portanto não houve revisão de navegador desktop/celular em light/dark. PDFs mantêm tema claro.


- [x] Direção visual: design editorial OficialData, navy e dourado discretos, Inter e três blocos: resultado, registros e cobertura/conferência. Sem capa separada, termômetro visível ou leitura narrativa repetida. Corpo 11 pt, tabelas 10 pt, apoio 9 pt.
- [x] Resultado na primeira página, registros separados entre consultado/empresas/histórico e pendências explícitas. Sem registros, sem resposta, não consultado e sem conclusão continuam distintos. Grupos sem dados não criam seções vazias.
- [x] Matrículas agrupadas por procedência; cabeçalhos repetidos e links individuais curtos. Dados cadastrais e QSA disponíveis preservados; empresa identificada também nas fichas de seus bens. CNPJ alfanumérico preservado.
- [x] Limites reunidos ao final, cartórios contratados explicitados, aviso histórico curto junto ao dado e regra completa na cobertura. Autenticidade compacta com QR; paginação desde 1, incluindo totais/índice dos originais anexados.

Validação: 49 testes/257 asserções aprovados na versão final; Pint aprovado. Sete amostras fictícias renderizadas: principal (8 → 4 páginas), 50 matrículas + histórico (8), vazio (1), histórico (2), cadastro/QSA de 20 sócios (7), originais anexados (7) e sócio PF (1). Extração textual verificou todos os registros, sócios, quatro estados e índice dos anexos. Revisão raster; PDFs claros, sem alteração de interface web (não houve revisão de navegador desktop/celular claro/escuro). Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/bens-pdf-editorial-20261013/`; gerador `tests/Frontend/fixtures/bens-pdf.php`. Sem chamadas externas nem substituição de PDFs já arquivados.

Log: 13/10/2026 — Redesign editorial: resultado primeiro, cortes de texto repetido e seções vazias, autenticação compacta; leitura/termômetro persistidos continuam disponíveis ao motor, mas não ocupam seções no PDF.

## 1. Objetivo

Responder **"este devedor tem o que penhorar, e onde?"** num PDF único, pedido em `/app/relatorios`,
com preço fechado antes do pagamento e entrega em minutos.

**Público:** ⚖️ advogado em fase de execução ou cobrança (primeiro na ordem de comunicação), depois
credor e imobiliária.

**Sucesso:** o cliente digita o CPF/CNPJ, marca as UFs onde quer a pesquisa de imóveis, vê o preço,
paga e baixa um PDF com o patrimônio localizado por tipo, as empresas do devedor e a origem de cada
dado, mais os próximos passos (o que pedir ao juízo: matrícula, penhora online, ofícios).

## 2. Versão e preço

Uma versão só (**Bens**). Mesmo pedido do R1 (`relatorio_pedidos.tipo = 'bens'`).

| Item | Preço Gratuito | Observação |
|---|---|---|
| Base | **R$ 49,00** | alvo + até 5 empresas em que ele é sócio |
| Empresa extra | **R$ 9,90** cada | acima de 5, até 20 |
| Pesquisa de imóveis por UF | **preço da fonte por UF** | emolumento do registro de imóveis + taxa de R$15 por UF (regra padrão vigente), de `PesquisaPreviaBensFonte::precosPorUf()` — SP R$ 7,62 de emolumento, RJ R$ 122,39 (16×). Zero UF é permitido |
| **Busca nacional** (opção) | **soma das 26 UFs com preço** | botão "Todos os estados" marca as 26 UFs vendáveis; MA fica fora (a origem devolve emolumento 0,00 = desconhecido). Medido em 2026-10-07: emolumentos R$ 880,13; o total atual é recalculado com a taxa fixa vigente por UF. A tela mostra o total antes de pagar |
| Base própria de imóveis | **incluso** | acervo OficialData (§4.2), custo zero |

- Planos pagos: o **mesmo desconto percentual** do R1 (`margem_avulsa`) só sobre a **base e as empresas
  extras**. A pesquisa de imóveis segue o preço da própria fonte: emolumento + R$15 por UF, sem desconto automático por plano; condições negociadas explícitas preservadas.
- Piso: base/extras nunca abaixo do custo estimado; na escada vigente, piso com impostos de `EscadaPlanos::comImpostos`. Emolumentos e taxas por UF são somados depois do desconto.
- **Não consome cota.** Cobrança única no pedido, como o R1.
- 🔴 **Exige o 1º depósito** (`App\Support\Consultas\ExigeDeposito`) quando há UF marcada:
  `pesquisa_previa_bens` está em `advocacia.fontes_exigem_deposito`, e o emolumento é dinheiro de
  cartório pago pela nossa conta PJ. O R1 não passa por esse gate porque abre os lotes em modo
  `OFERTA`; o R3 tem de checar **no `store` do controller, antes de cobrar** — recusa com a mensagem
  `ExigeDeposito::MOTIVO`.
- Liberado só ao admin (`relatorios.liberado_para`), como o R1. Para os demais, card "Em breve".

## 3. Decisões (2026-10-07)

1. **Mesma tela, mesmo pedido, mesmo job do R1.** Terceiro card em `/app/relatorios` ("Busca de
   bens"); nada de tela nova nem tabela nova.
2. **Imóveis por UF marcada, ou busca nacional.** Cada UF é um pedido pago na origem, então a busca
   nacional é a soma das UFs (26 com preço), mostrada antes do pagamento. **Desde 11/10, cartório
   começa marcado**, com UF conhecida sugerida. Sem UF conhecida, o usuário escolhe estados ou
   desmarca “Incluir pesquisa em cartório”, em “Opções da pesquisa” recolhida. “Todos os estados”
   inclui as 26. “Desmarcar todos os estados” limpa a seleção e desmarca cartório. Desmarcar limpa os estados e envia lista vazia explícita, respeitada mesmo com
   sede conhecida: sem pedido ao ONR nem emolumentos/taxas; o preço base permanece. Regra comum,
   sem isenção exclusiva de admin; gate atual de acesso ao R3 preservado.
3. **A rede entra no relatório**: as empresas em que o alvo é sócio (`participacao_societaria`) são
   consultadas nas bases de bens sem emolumento (SPU, SIGEF, INPI). É o que acha o bem "blindado" na
   holding. Imóvel por registro de imóveis da empresa fica fora (custo por UF × empresa).
4. **Sem semáforo de risco.** O R3 não julga o alvo: mede **patrimônio localizado**. O motor mantém o termômetro por regra (§6); o PDF mostra registros e pendências diretamente.
5. **Veículos não entram** (a única busca por CPF/CNPJ, `historico_veicular`, está desligada; `confirmacao_veicular` exige a
   placa). Entra quando a Consultei for plugada, como no Completo do R1. O PDF diz isso na metodologia.
6. **Valores a receber (BCB) só para CPF**: a fonte exige data de nascimento, que sai da identificação
   do R1 (base privada → Receita). Sem data confirmada, a fonte fica "não consultada", sem travar o
   pedido em `aguardando_dados` (diferente do R1: aqui a identificação PF não é o produto).
7. **Base própria de imóveis entra sempre, de graça, e nunca se passa por cartório** (Felipe,
   2026-10-07). É o acervo `bens_encontrados` de TODAS as contas: imóveis que qualquer pesquisa
   anterior já ligou a este CPF/CNPJ (em 2026-10-07: 736 imóveis matriculados vindos da pesquisa
   prévia, 66 da União, 14 rurais). Serve para achar onde procurar e para mostrar o que já se sabe sem
   pagar emolumento de novo. 🔴 **Só a certidão do cartório tem fé pública.** O PDF separa as camadas
   com selo próprio (§7) e diz, em toda página que tiver dado da base própria, que ela não substitui a
   certidão de matrícula.

## 4. Conteúdo

### 4.1 Identificação (etapa 1) — igual ao R1

Reusar a etapa de identificação do `GerarRelatorioJob` sem mudança: CNPJ por `cadastro`; CPF por
`investigativa_cpf` + `participacao_societaria` → `cadastro_pf`. Mesma falha com estorno total para
CNPJ inexistente. **Diferença:** CPF sem data confirmável **não** vai para `aguardando_dados` no R3 —
segue sem `bcb_valores_receber` (decisão 6).

### 4.2 Patrimônio do alvo (etapa 2)

**Acervo histórico (local, R$ 0; distinto da base privada de endereços):** `bens_encontrados` onde `alvo_documento = documento`,
de qualquer conta, menos os gravados pelo próprio pedido. Entra com tipo, UF, município, cartório e
matrícula quando houver, a **fonte original** (pesquisa prévia, SPU, SIGEF, INPI, BCB), e a data em
que foi vista (`consultado_em`). 🔴 Nunca expõe de qual conta, cliente ou lote veio — só o bem e
quando ele foi visto. UFs onde a base própria já tem imóvel aparecem destacadas no formulário
("já visto aqui em dd/mm/aaaa") para o cliente decidir se paga a pesquisa daquela UF.


| Grupo | Fonte (chave) | CPF | CNPJ | Observação |
|---|---|---|---|---|
| Imóveis por UF | `pesquisa_previa_bens` | ✓ | ✓ | um lote por UF marcada (`uf` no alvo); `FonteNaoIdempotente` — sem retry automático; `FonteEsperaCurta` (~1 min) |
| Imóveis da União | `spu_dados_imoveis`, `spu_certidao_imoveis` | ✓ | ✓ | |
| Imóveis rurais | `sigef_parcelas` | ✓ | ✓ | paginada (10/página, teto da origem 5) — expandir até o teto como no R1 |
| Marcas | `inpi_marcas_titular` | ✓ | ✓ | |
| Valores a receber | `bcb_valores_receber` | ✓ | — | exige `birthdate` (decisão 6) |
| Participações | `participacao_societaria` | ✓ | ✓ | já roda na identificação do CPF; para CNPJ entra aqui (empresas em que o CNPJ é sócio) |
| Sócio em SP | `jucesp_nire_socio` | ✓ | ✓ | complementa a base RFB nas juntas de SP |
| Concorrência de credores | `pgfn_devedores` | ✓ | ✓ | base própria, grátis — quem mais está cobrando |

### 4.3 Detalhe das parcelas rurais (etapa 3, condicional)

Para cada parcela devolvida pelo `sigef_parcelas` (até 10), rodar `sigef_detalhes_parcela` com
`parcela_codigo` no alvo. Sem parcela, a etapa não existe.

### 4.4 Empresas do alvo (etapa 3, em paralelo com 4.3)

Das participações **ativas** (situação cadastral ativa), as `N` de maior capital social
(`N` = 5 + empresas extras compradas). A tela apresenta o limite total de 5 a 20 empresas em
“Pesquisar mais empresas”, recolhido por padrão; a opção inicial mantém até 5 incluídas. O seletor
envia somente a quantidade adicional no mesmo contrato `empresas_extras`, sem alterar preços.
Seleção ampliada fica explícita no resumo e no orçamento, e o seletor reabre ao restaurar o rascunho. Desde 12/10, o bloco usa diagrama alvo → empresas vinculadas com contagem dinâmica.
Configuração prioriza mapa e ações de seleção; resumo de compra permanece visível ao lado no desktop.
Nacional/acervo, fé pública, compensação, fontes previstas e guarda estão recolhidos em
“Fontes, cobertura e condições”, com os custos preservados junto ao CTA.


Para cada uma, um lote com alvo = a empresa (Participante
INVESTIGADO criado por `AlvoRelatorio::resolver`) e as fontes `spu_dados_imoveis`, `sigef_parcelas`,
`inpi_marcas_titular`. Sem `pesquisa_previa_bens` (decisão 3).

## 5. Arquitetura — o que muda no código do R1

Nada de tabela nova: `relatorio_pedidos.tipo` já existe (`'essencial'` hoje) e recebe `'bens'`.
Opções do pedido (UFs de imóvel, empresas extras) vão em `composicao.opcoes`.

| Peça | Mudança |
|---|---|
| `config/relatorios.php` | bloco `bens`: `precos.base` 99.00, `precos.empresa_extra` 9.90, `empresas_inclusas` 5, `empresas_max` 20, `sigef_detalhes_max` 10, listas de fontes do §4 |
| `ComposicaoBens` (novo, `app/Services/Relatorios/`) | gêmeo do `ComposicaoEssencial`: `patrimonio(tipo, ufsImoveis)`, `empresas()`, `detalhesSigef()`, `indisponiveis()`; mesmo filtro por `chavesDisponiveis()` |
| `RelatorioPedidoService` | `precificar()` ganha o tipo: para `bens`, base + empresas extras (com desconto do plano) + `precosPorUf` das UFs marcadas (sem desconto). `abrir()` checa `ExigeDeposito` quando há UF. O resto (guarda de estado, débito único, estorno total) não muda |
| `GerarRelatorioJob` | etapas por tipo: `essencial` = as quatro de hoje; `bens` = identificação → patrimônio → aprofundamento (4.3 + 4.4) → montagem. Extrair as etapas por tipo para métodos/classe de estratégia em vez de `if` espalhado |
| `LoteRelatorio` | sem mudança (já serve qualquer alvo e qualquer lista; `expandir` serve para o SIGEF) |
| `LeitorResultados` | grupos novos: `imoveis`, `imoveis_uniao`, `rural`, `marcas`, `valores`, `participacoes` |
| `TermometroBens` (novo) | regra do §6, pura e testável, no lugar do `Semaforo` |
| `MontarRelatorioBens` (novo) + `resources/views/reports/relatorio/bens.blade.php` | PDF do §7, mesmo `PdfReport`, conferência `rel` |
| `LeituraRelatorio` | aceita um `instrucao` por tipo (texto do R3 fala de penhorabilidade, não de risco). Fallback por regra próprio |
| `RelatoriosController` + view | terceiro card; formulário com UFs de imóvel (preço por UF ao lado de cada uma), botão "Todos os estados" com o total, destaque das UFs onde a base própria já viu imóvel, e campo "empresas extras"; `orcamento` devolve o detalhamento |
| `BaseProprioBens` (novo, `app/Services/Relatorios/`) | lê `bens_encontrados` por `alvo_documento` de todas as contas; devolve bens sem identificar conta/cliente/lote. 🔴 Hoje só há índice `(user_id, alvo_documento)`: adicionar índice em `alvo_documento` **editando** a migration de `bens_encontrados` + `CREATE INDEX` manual em prod (sem migration nova) e registrar em `docs/plataforma/schema.md` |
| Espera da etapa | a pesquisa prévia é **serial por conta ONR**; aguarda todos os pedidos e páginas extras até retorno ou falha terminal. Desde 14/10/2026 não avança por timeout proporcional às UFs |

## 6. Termômetro patrimonial (regra, sem IA)

| Faixa | Gatilho (qualquer um) |
|---|---|
| **Bens localizados** | imóvel na pesquisa por UF (registro de imóveis); imóvel da União; parcela rural; valores a receber > 0; marca registrada; empresa do alvo com bem localizado |
| **Indícios** | nenhum bem pelas fontes oficiais desta consulta, mas imóvel na **base própria**; ou participação ativa em empresa com capital social ≥ R$ 100 mil, ou sócio em empresa ativa em SP pela JUCESP |
| **Nada localizado** | nenhum dos dois, e todas as fontes responderam |
| **Inconclusivo** | nenhum dos dois, e alguma fonte de bem não respondeu |

O PDF lista registros por tipo e titular da pesquisa; o termômetro permanece no motor. Base privada nunca entra na faixa.

## 7. PDF

Estado vigente: revisão editorial acima. `ParecerPdf` com `comCapa=false`, margens A4 desde a primeira página, Inter 11/10/9 pt, três blocos e conferência `rel`.

1. **Resultado da busca:** identidade, emissão, registros do consultado/empresas, histórico adicional e lacunas. Sem negativa presumida a partir de lista vazia.
2. **Registros encontrados:** matrículas agrupadas, demais bens, empresas vinculadas, participações sem pesquisa e histórico separado; cadastro e QSA disponíveis preservados. O bloco é omitido quando não há detalhes.
3. **Cobertura e conferência:** estados das fontes do consultado e empresas, UFs contratadas, finalidade, estornos/paginação, limites essenciais e autenticação por QR. Anexos originais mantêm índice e páginas.

Origem e data acompanham cada grupo/ficha; pesquisa prévia e base própria não comprovam titularidade. Links de visualização/certidão são compras à parte. Sem textos genéricos de providências judiciais nem uma seção inteira para fonte vazia.

## 8. Falhas e estorno

Iguais ao R1 (§5.3 dele), mais:

| Situação | Resultado |
|---|---|
| `pesquisa_previa_bens` falha numa UF | a UF sai "não respondeu"; **sem estorno parcial automático** (emolumento pode ter sido cobrado na origem; reconciliação é do motor). Termômetro no máximo "Inconclusivo" se nada mais achou |
| Empresa da rede sem resposta | listada como não consultada; não muda o termômetro |
| Saldo sem 1º depósito com UF marcada | recusa no `store`, antes de cobrar |
| Pesquisa de uma UF não chegou a ser paga na origem | **estorno do preço daquela UF** (regra específica da pesquisa registral, separada da compensação por blocos do serviço). A prova é do motor: `pesquisa_previa_pedidos` guarda `saldo_antes`/`saldo_depois`. Na busca nacional são até R$ 1.100 em jogo — reter dinheiro de UF não pesquisada seria cobrança sem entrega. Pesquisa paga na origem sem resposta legível: sem estorno, UF "não respondeu" |
| Saldo da conta ONR insuficiente para as UFs marcadas | checar antes de cobrar (o RPA expõe o saldo); faltando, recusar o pedido com mensagem de indisponibilidade temporária, sem cobrar |

## 9. Testes (mínimo)

- `ComposicaoBens`: CPF × CNPJ (BCB só CPF), UF sem preço fica fora, fonte indisponível listada.
- Precificação: base 99; 7 empresas = 99 + 2 × 9,90; UF somada pelo `precosPorUf`; desconto do plano
  só na base e nas empresas; piso no custo.
- `ExigeDeposito`: conta sem depósito com UF marcada recebe 422 e não é cobrada; sem UF, passa.
- Job: etapa de patrimônio abre um lote por UF de imóvel; detalhes do SIGEF só com parcela; empresas
  ordenadas por capital, limitadas a N, só ativas; CPF sem data segue sem BCB e sem `aguardando_dados`.
- `TermometroBens`: cada gatilho; base privada ignorada; base própria só leva a "Indícios"; inconclusivo × nada localizado.
- `BaseProprioBens`: acha bem de outra conta pelo documento; não devolve `user_id`, `cliente_id`, `participante_id` nem `consulta_lote_id`; ignora o que o próprio pedido gravou.
- Busca nacional: marca as 26 UFs com preço, MA fora; total do orçamento = soma de `precosPorUf`.
- Estorno por UF: pesquisa não paga na origem devolve o preço da UF uma vez; paga e sem resposta não devolve.
- PDF: selo de camada em todo bem; frase de fé pública presente quando há base própria.
- PDF: bytes > 1 KB, seções presentes, "registro não prova propriedade" presente.
- Tela: não-admin vê o card "Em breve" e 403 no POST; admin vê UFs com preço.

## 10. Smoke e validação

- **Smoke real** (conta admin, cobra de verdade): um CPF ou CNPJ de devedor público conhecido, com
  **1 UF barata (SP)**. Antes, medir e anotar a duração real de cada fonte (regra do projeto:
  parametrizar tempo exibido e timeout pelo medido). Registrar o pedido e o resultado no §13.
- Validação visual da tela em claro/escuro, desktop e celular (screenshot headless como no R1 — ver
  §12).

## 11. Fora de escopo

- Veículos (aguarda Consultei), aeronaves e embarcações.
- Pesquisa de imóveis por UF nas empresas da rede.
- Veículos por `historico_veicular` (Direct Data, R$ 1,80 de custo): a fonte existe mas está `pronta() = false`. Se for religada, entra como "Fonte de descoberta" com selo próprio — decisão à parte.
- Matrícula e inteiro teor automáticos (isso é o R2; aqui só o link para comprar).
- Dossiê investigativo do canvas: **não tocar** (`DossiePedidoService`, `LeituraAssistida`, canvas).
- Landing pública e API `/v1`.

## 12. Para quem executa (contexto que custou caro descobrir no R1)

- Ler o **§14 do R1** antes: decisões de construção, o smoke e o que o motor faz por baixo.
- Código do R1: `config/relatorios.php`, `app/Models/RelatorioPedido.php`,
  `app/Services/Relatorios/*`, `app/Jobs/Relatorios/GerarRelatorioJob.php`,
  `app/Http/Controllers/Dashboard/RelatoriosController.php`, `resources/views/autenticado/relatorios/`,
  `resources/views/reports/relatorio/`, testes em `tests/Feature/Relatorios/`.
- 🔴 A **tela `/app/relatorios` foi redesenhada por outra sessão** e estava com alterações não
  commitadas em 2026-10-07 (view, `public/css/relatorios.css`, `RelatoriosController`). Reler fresco
  antes de editar e **commitar só os próprios hunks** (índice temporário — memória
  `feedback_commit_parcial_indice_temporario`).
- Testes: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Relatorios/'`.
  Mockar `aceitaTipo` do catálogo (o tipo aceito depende do provider ligado no ambiente — ver
  `GerarRelatorioJobTest`). Helpers Pest são globais: prefixar (`relBens…`) e usar `function_exists`.
- Depois de mexer em job/config: `config:cache` (como `www-data`) em app, worker-1..3 e scheduler,
  `route:cache` no app se houver rota nova, e **`docker restart` dos três workers** (conferir PID com
  `docker top`). Sem isso o worker roda o código antigo.
- Sem migration nova (regra do projeto e desnecessária aqui).
- Screenshot headless: playwright em `/var/www/html/video-demo/node_modules/playwright-core` +
  chromium em `~/.cache/ms-playwright/chromium-1243/`. Sessão de admin temporária criada por tinker
  (gravar `login_web_*` numa sessão `database` e cifrar o cookie `oficialdata-session`) — **apagar a
  linha de `sessions` no fim**.
- A expansão de páginas roda na fila `expansao`, a última dos workers: no R1 a etapa de processos
  chegou a 28 dos 30 min do teto. Medir o SIGEF antes de fixar o teto da etapa do R3.
- Ao terminar: status deste arquivo, 1 linha no Log, linha no `docs/backlog.md`, card do R3 no
  `README.md` do diretório.

## 13. Em aberto (não bloqueia)

- [x] Base aprovada em R$49 em10/10/2026; até5 empresas incluídas, sem pesquisa paga obrigatória. Empresas extras permanecem R$9,90 cada.
- Empresa extra: R$ 9,90 é o mesmo da UF extra do R1; revisar depois do smoke.
- Monitoramento de bens como adicional (avisar quando surgir imóvel novo).
- 🔴 **Reuso entre contas da base própria** (decisão 7): o dado é registro público sobre o alvo e não revela
  quem consultou, mas é reaproveitamento de resultado pago por outra conta. Conferir com o jurídico
  (termos de uso e LGPD, finalidade) antes de liberar para não-admin.

## Log

- [x] 2026-10-10 — Base reduzida de R$99 para R$49; orçamento discrimina relatório, emolumentos e taxas de pesquisa por UF. Desconto da escada aplicado só à base/extras, com piso de custo e impostos; contratos legados preservados. Testes de SP/RJ, zero/duas UFs, descontos e custo alto, regressão e revisão visual claro/escuro desktop/celular.

- [x] 2026-10-08 — Documentos oficiais originais anexados ao final pelo mesmo mecanismo do Essencial, com índice e total de páginas; coleta de todos os lotes, deduplicação por arquivo e exclusão de sintéticos/documentos removidos. Orientação de vínculo imprime a URL OficialData; logo do cabeçalho centralizada.

- 2026-10-07 — spec escrita para execução em outro terminal, fontes conferidas no catálogo de produção.
- 2026-10-07 — incluídas busca nacional (26 UFs, total antes de pagar, estorno por UF não pesquisada) e base própria de imóveis (`bens_encontrados` de todas as contas), com camadas de origem e a regra de que só a certidão do cartório tem fé pública.

## 14. Plano de implementação — writing-plans (2026-10-07)

**Goal:** entregar Bens no pedido, job e tela existentes, exclusivo do admin.
**Architecture:** identificação compartilhada do R1; estratégia `ExecutarRelatorioBens`
para patrimônio e aprofundamento; composição, preço, acervo sanitizado e montagem próprios.
**Tech Stack:** Laravel 12, PostgreSQL, fila database, Blade, PdfReport/Dompdf, Playwright.
**Spec:** este arquivo, §§1–12; execução nativa nesta sessão, autorizada sem aprovação intermediária.

### Restrições globais

- Mesmo pedido/job/tela, `tipo = bens`, sem dossiê investigativo ou migration nova.
- 26 UFs vendáveis, MA fora, preço antes de cobrar; certidão é a única prova com fé pública.
- Nenhum identificador de conta, cliente, participante ou lote no acervo compartilhado.
- Testes no container; revisão claro/escuro desktop/celular; commit só dos próprios hunks.

### Foco de revisão

- Zero UFs deve permanecer zero depois da identificação e custar apenas base/extras.
- Dois pedidos de tipos diferentes para o mesmo documento não podem se confundir.
- Saldo ONR desconhecido não autoriza débito; saldo deve cobrir a soma dos emolumentos.
- Falha paga/ambígua não recebe estorno por UF; falha comprovadamente não paga recebe uma vez.
- Dados manuais e campos privados em detalhes nunca atravessam contas no acervo.

### Task 1: composição, acervo, preço e gates

Arquivos: `ComposicaoBens.php`, `BaseProprioBens.php`, `PrecoRelatorioBens.php`,
`RelatorioPedidoService.php`, `config/relatorios.php`, migration existente de resultados,
`tests/Feature/Relatorios/RelatorioBensTest.php`.
Interfaces: `patrimonio(string,array):array`, `empresas():array`, `detalhesSigef():array`,
`indisponiveis():array`, `buscar(string,array):array`, `precificar(User,string,array,int):array`.
- [x] Testar CPF/PJ, 26 UFs, zero UFs, 7 empresas, desconto separado, acervo de outra conta e ausência de IDs.
- [x] Rodar Pest e observar falha antes da implementação.
- [x] Implementar filtro pelo catálogo, whitelist de campos, preço da fonte e gate depósito/saldo ONR.
- [x] Rodar Pest e Pint; registrar índice em schema e aplicar índice idempotente no banco existente.

### Task 2: execução por etapas e estorno

Arquivos: `ExecutarRelatorioBens.php`, `GerarRelatorioJob.php`, `LoteRelatorio.php`,
`RelatorioPedidoService.php`, teste do R3.
Interfaces: `executar(RelatorioPedido):void`, lotes a R$ 0, referência do ONR ao lote,
`estornarUf(RelatorioPedido,string):void` com lock de pedido e prova do ledger.
- [x] Testar CPF sem data, um lote por UF, empresas ativas ordenadas/limitadas, detalhes condicionais, estorno idempotente.
- [x] Implementar patrimônio, paginação SIGEF até teto da fonte, detalhes e empresas; espera de todos os retornos ativos, sem avanço por timeout.
- [x] Rodar regressão de Relatórios e Pint.

### Task 3: relatório e interface

Arquivos: `TermometroBens.php`, `MontarRelatorioBens.php`, `LeituraRelatorio.php`,
`reports/relatorio/bens.blade.php`, `RelatoriosController.php`, view de relatórios e CSS.
Interfaces: termômetro puro `avaliar(array,array,array,bool):array`; payload de PDF com origem por bem;
orcamento com preços por UF, total nacional e UFs do acervo; opções gravadas em composicao.
- [x] Testar os quatro estados, base própria só como indício, selos e PDF >1 KB, admin/403.
- [x] Implementar terceiro card e seleção Bens, UFs com preço e todos os estados, extras e total.
- [x] Validar Chromium claro/escuro desktop/celular e alternância de tema.

### Task 4: homologação e commit

- [x] Atualizar config em app/workers/scheduler e reciclar workers.
- [ ] Validação paga manual pelo usuário: conta admin, CPF e somente SP; não executar smoke pago pelo agente (orientação de 2026-10-07).
- [x] Registrar resultado/limitações na spec, README, ledger pago e uma linha no backlog.
- [x] Revisar diff contra snapshot inicial; commit via índice temporário sem absorver alterações anteriores.

**Decisões de execução:** zero UF explícito nunca recebe UF automática; empresas extras = 0–15;
acervo compartilhado inclui somente imóveis de fontes oficiais, excluindo associações manuais e
campos livres dos detalhes. Referência ONR é o lote exclusivo daquela UF, para reconciliar sem
misturar pedidos antigos. Falha ambígua segue pendente de reconciliação, nunca presumida gratuita.
O saldo ONR disponível usa `SaldoOnr` (portal menos reservas), sem revelar caixa ao cliente.


## 15. Estado construído e homologação (2026-10-07)

- [x] `tipo=bens` no pedido e no job R1, identificação compartilhada, exclusivo admin mesmo com R1 liberado para todos.
- [x] Base vigente R$ 49 (§2; era R$ 99 na entrega de 07/10), até 5 empresas, até 15 extras a R$ 9,90; desconto somente na base/extras, ONR pelo preço da fonte.
- [x] Busca nacional de 26 UFs, MA sem preço excluído, total antecipado e zero UF explícito preservado.
- [x] 2026-10-11 — Preferência final: cartório marcado por padrão, UF conhecida sugerida e opção discreta recolhida em “Opções da pesquisa”. Desmarcar remove os estados e envia `ufs: []`, sem emolumentos/taxas mesmo com sede conhecida. CPF sem UF exige escolher estado ou desmarcar antes de pagar. Orçamento discrimina relatório/empresas, emolumentos e taxas. 43 testes/230 asserções e Chromium CPF/CNPJ 1440/390/320 claro/escuro aprovados, sem chamadas pagas; evidências em `assets-privados/relatorios-cartorios-opcionais-20261011/`.
- [x] Acervo de imóveis oficiais de todas as contas com whitelist de campos, data/origem, exclusão de associações manuais e dados do próprio pedido.
- [x] Estratégia `ExecutarRelatorioBens`: um lote por UF, expansão SIGEF até teto da fonte, detalhes até 10 parcelas e empresas ativas por capital.
- [x] PDF próprio, termômetro por regra, leitura Gemini/fallback, origem em cada bem, avisos de fé pública, limitações e próximos passos.
- [x] Estorno idempotente por UF terminal comprovadamente não paga; reconciliação continua depois do PDF. Estorno total desconta devoluções parciais anteriores.
- [x] Índice por documento na migration existente e banco de produção; nenhum schema novo.
- [x] Chromium claro/escuro, desktop 1440 e celular 390: sem overflow, 26 selecionadas, MA fora, zero UFs e total consistente; screenshots em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/r3-homologacao/`.
- [ ] Validação paga manual CPF/SP pelo usuário; agente dispensado do smoke pago. Sem resultado real R3 nem medição de duração própria para declarar homologação integral.

**Smoke tentado:** conta admin Felipe (#1), CNPJ público Banco do Brasil
00.000.000/0001-91, só SP. Orçamento Comercial R$ 8,25 (base/fontes R$ 0,25 + SP
R$ 8,00; emolumento R$ 7,62). Leitura do portal: R$ 20,46; reserva anterior MG
R$ 44,90 (`pesquisa_previa_pedidos` #15, enfileirado em 2026-10-03); disponível
R$ -24,44. O pedido foi recusado **antes de criar `relatorio_pedidos` ou debitar**.
Nenhuma chamada paga do R3 foi feita. Reserva anterior preservada. Evidências
em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/r3-homologacao/smoke-real.log` e `onr-status.log`.

**Decisões adicionais verificadas no código:** BCB aceita CNPJ no catálogo atual, mas o
R3 o exclui explicitamente para cumprir o escopo PF desta spec. O SVR prova existência de
valores, não informa quantia: não inventamos valor >0. A lista normalizada da JUCESP não
confirma situação cadastral ativa; sem confirmação ela é vínculo histórico e não acende o
termômetro. Marcas ainda em exame são listadas, mas só registro vigente/concedido acende
“Bens localizados”. Recortes/paginação incompletos impedem “Nada localizado”.

**Timeout:** 30 min de base + 3 min por UF para patrimônio; aprofundamento 30 min.
Valores conservadores parametrizados, sujeitos à medição do smoke pendente. Referência
SIGEF existente: 9,4–15,2 s sem classificação, variável quando há captcha; contrato vivo
migrado por outra sessão para `docs/provedores/incra/sigef.md`. Não alegar que esse tempo
é a duração do R3 nacional. Config aplicada nos cinco containers e workers reciclados.

- 2026-10-07 — R3 construído sobre R1, exclusivo admin; testes e visual conferidos, tentativa SP recusada sem débito por saldo ONR reservado insuficiente; smoke pago permanece pendente.

**Validação final:** 103 testes de Relatórios/373 asserções e Pint aprovados; última revisão Chromium 1440/390 claro/escuro, sem erros e sem overflow. A falha transitória de revisão automática por limite de uso foi resolvida na retomada.

**Entrega para teste manual (2026-10-07):** por orientação expressa do usuário, nenhuma nova consulta paga será executada pelo agente. Em `/app/relatorios`, na conta admin, escolher **Busca de bens**, informar/selecionar o CPF, identificar o alvo, deixar somente **SP**, empresas extras **0**, informar finalidade, conferir o orçamento e clicar **Pagar e gerar relatório**. A identificação PF sem nascimento confirmado não bloqueia o R3. A pesquisa paga é prévia de bens, sem matrícula/inteiro teor automático. Acompanhar até o PDF e conferir origem de cada bem.

Rotas e worker conferidos em produção. A leitura gratuita atual do caixa ONR confirmou R$ 20,46 e reserva MG #15 de R$ 44,90: disponível R$ -24,44; SP exige R$ 7,62 de emolumento. É necessário recompor o saldo disponível ONR ou reconciliar o pedido anterior antes de gerar com SP. Não remover reserva nem contornar o gate para testar. O saldo pré-pago do usuário é verificado separadamente pelo orçamento.

- 2026-10-07 — Teste pago delegado ao usuário, CPF/SP; fluxo pronto, rotas e worker conferidos, bloqueio de caixa ONR vigente registrado.

**Correção operacional após orientação do usuário (2026-10-07):** o pedido MG #15 havia falhado com `SEM_SALDO`, mas mantinha estado local `enfileirado`. Sem protocolo, slug, cobrança, pagamento ou queda de saldo, foi encerrado sob lock em `falha`/`ABANDONADO_USUARIO`, preservando erro e registro, conforme autorização expressa. Reserva ONR agora R$ 0,00; pessoal R$ 20,46 disponíveis e `comporta(7.62)=true`. PJ OficialData R$ 76,92 conferidos separadamente; a pesquisa prévia continua na pessoal. O bloqueio de caixa descrito na entrega anterior está resolvido; CPF/SP pronto para teste manual, sem consulta paga R3 executada. Provas em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/r3-homologacao/saldos-contas.json` e ledger ONR.

- [x] 2026-10-08 — Legenda do mapa: verde = pesquisa de imóveis disponível com preço por UF; cinza = pesquisa indisponível. Contorno e sigla sublinhada indicam seleção. Disponibilidade não afirma que existem imóveis do alvo. Claro/escuro em 1440/390/320 px validados, incluindo troca Essencial/Busca de bens e seleção por teclado; nenhuma consulta paga.

- [x] 2026-10-08 — PDF no padrão do Essencial: capa navy com selo específico, Inter, seções numeradas, tabelas, documento formatado, conferência e paginação via ParecerPdf. Testes e revisão visual multipágina aprovados; novas gerações, sem modificar PDFs já arquivados.

- [x] 2026-10-08 — Fichas patrimoniais e empresas reorganizadas para leitura: matrícula em destaque, cartório sem repetição, campos separados, procedência discreta; empresas com CNPJ completo em linha própria, cadastro e fontes em tabelas e bens identificados na continuação. PDF #5 do usuário 1 atualizado sem novas consultas/cobranças; 17 testes e revisão visual aprovados.

- 2026-10-11 — Contrato atualizado para compensação por bloco prometido ausente, reserva única por PDF, reconciliação local e retenção aprovada; regras compartilhadas e evidências em [Relatórios](README.md#salvaguardas-em-implementação--11102026). Sem nova chamada paga. Decisão sobre reserva provisória de R$ 1 ainda pendente.

## 16. Aprofundamento opcional dos sócios — 11/10/2026

- [x] Em uma Busca de bens **PJ pronta**, “Aprofundar sócios” apresenta somente pessoas físicas do QSA já consultado da empresa alvo. Abrir o modal ou escolher um sócio não faz consulta externa nem cobrança. Gate admin do R3 preservado.
- [x] CPF integral publicado no QSA dispensa descoberta paga. Caso contrário, o usuário aprova a finalidade e o preço corrente de `busca_cpf_por_nome` antes da chamada; usa o contrato de `DescobrirAlvoRelatorio`. Respostas são filtradas pelo nome canônico exato e pela máscara publicada quando existe. Nenhum candidato é escolhido automaticamente, mesmo sendo único; sem CPF compatível, não há contratação. Nome/máscara continuam sendo indícios: o usuário deve conferir a identidade.
- [x] A seleção exige token válido por conta, ator, pedido de origem e sócio (24h), CPF presente nos candidatos e aceite de identidade. O nascimento apresentado é apenas sugestão para a confirmação cadastral; não confirma a Receita e não libera o BCB sozinho. Durante a geração do anexo, não se repete descoberta por nome. Nome retornado divergente interrompe antes do patrimônio, com estorno integral do anexo.
- [x] Após a identidade, novo orçamento usa a **Busca de bens PF vigente**, com desconto/piso/reserva atuais, zero UFs e zero extras. É um relatório integral da pessoa selecionada, não um adicional de preço inventado: a descoberta e o relatório têm pagamentos separados e explícitos. Valor reconferido antes de criar/debitar; uma repetição devolve o mesmo pedido sem cobrar de novo. Outra Busca de bens do CPF já em andamento impede vincular um pedido independente à empresa.
- [x] Geração reutiliza o pipeline R3: patrimônio do CPF, base própria histórica e até 5 empresas ativas vinculadas, com fontes nacionais previstas no R3; **sem nova pesquisa em cartórios** do sócio ou das empresas vinculadas. Contatos, familiares e comprovantes da pesquisa privada de identidade ficam fora do PDF. A disponibilidade de cada fonte segue o catálogo e sua execução própria/revenda; nenhum contrato, fonte ou cobertura foi alterado.
- [x] É um **novo `relatorio_pedidos.tipo=bens` PF**, marcado em `composicao.socio_anexo` (origem, empresa, sócio e declaração do ator), necessário para preço, fila, estorno e retenção independentes. Sem tabela/migration/tipo comercial novos. Despacho após commit evita consumo de pedido ainda não confirmado. Trava da conta compartilhada com o pedido Bens comum evita concorrência entre anexo e relatório independente. O PDF original da empresa não é regenerado nem recebe o patrimônio do sócio.
- [x] PDF identificado como “Anexo patrimonial do sócio”, referência ao CNPJ/pedido da empresa e ressalva de identidade declarada e de separação patrimonial. Histórico distingue “Anexo de sócio · Busca de bens”; modal permite acessar anexos existentes e acompanhar/baixar o pedido separado. Anexos já solicitados, inclusive falhos/expirados, continuam visíveis; repetir a contratação do mesmo CPF/empresa recupera o pedido existente.

Implementação: `AprofundamentoSocios`, `RelatorioSociosController`, `relatorios/_socios.blade.php`, `public/js/relatorios-socios.js`. Rotas do próprio pedido: `GET /app/relatorios/{id}/socios`, `POST .../socios/buscar`, `POST .../socios/orcamento` e `POST .../socios`, com os mesmos controles de conta, autenticação e limite de chamadas do produto.

Validação: regressão inicial de 247 testes/1.069 asserções; após o reaproveitamento do nascimento, 43 testes/192 asserções de sócios/job/R3 aprovados; trava compartilhada de Bens validada em 38 testes/178 asserções. Playwright: escolha de identidade única/múltipla, ausência de busca ao digitar, idempotência, invalidação ao trocar CPF, preço separado, teclado, scroll e retorno SPA em 1440/390/320 px claro/escuro, contraste ≥4,5:1 nos controles habilitados/desabilitados. Transições dos botões deste modal removidas para evitar texto branco sobre a superfície clara ao habilitar o pagamento. PDF sintético renderizado e revisado. Evidências em `assets-privados/relatorios-socios-20261011/`; nenhuma chamada paga nem smoke novo de origem.

Log: 11/10/2026 — Aprofundamento dos sócios entregue como contratação opcional por identidade conferida, com anexo patrimonial separado e fontes preservadas.
