---
status: em-andamento
atualizado: 2026-12-21
owner: Felipe
tags: [produtos, relatorios, inquilino, locacao, credito, imobiliaria, design]
---

# R4 — Relatório do inquilino (design para execução)

> Índice: [`README.md`](README.md). Irmão do [R1](r1-pessoa-empresa.md) e do
> [R3](r3-busca-de-bens.md), e roda no **mesmo motor** (pedido pago uma vez, job por etapas, lotes a
> R$ 0, PDF). **Depende** das fontes de crédito da Sollos estarem no ar:
> [`../../provedores/sollos/credito-avulsas.md`](../../provedores/sollos/credito-avulsas.md). Se
> alguma não entrou (smoke reprovado), o R4 sai sem ela e o PDF diz isso.
> **Quem executa: leia o §11 antes de abrir qualquer arquivo.**

## Liberação comercial — 13/10/2026

- [x] Acesso liberado para clientes autenticados por configuração de produção; preços, saldo, fontes disponíveis e isolamento por conta preservados.

Log: 13/10/2026 — Lançamento autorizado e ativado; validação e evidências no [README](README.md). Referências a “só admin” nas etapas anteriores descrevem o lançamento restrito, superado por esta atualização.

## Revisão de legibilidade — 13/10/2026

- [x] Metodologia e limites gerais passam à tela do resultado (`_metodologia.blade.php`), com conteúdo por produto. PDF conserva as lacunas da consulta e evidências.
- [x] Blocos curtos permanecem juntos quando cabem numa página; tabelas extensas continuam paginadas. Badges alinhados e crédito com destaque verde somente para negativa confirmada. Ônus usam rótulos capitalizados e coluna ampliada.

Log: 13/10/2026 — Correções solicitadas pelo usuário aplicadas transversalmente; testes, revisão visual e evidências no README do produto.

## Fiador opcional — 06/12/2026

Produto "Posso alugar?". Na tela da OficialData (PR A) e pela API `relatorio-inquilino`
([contrato](../../plataforma/api/relatorios.md)), que a Ficha do Imóvel usa sem custo (conta isenta). Admin e a
conta isenta passam pelo portão do fiador antes do público.

- **Preço:** R$ 39 a mais no Gratuito (`relatorios.inquilino.precos.fiador`), com o desconto do plano e
  piso no custo das fontes do fiador, **mais o emolumento** da matrícula do imóvel dele, cotado antes
  de pagar e mostrado à parte ("Cartório do fiador"). O emolumento não leva desconto nem cortesia. A
  leitura da matrícula por IA está dentro dos R$ 39.
- **Portão:** `relatorios.inquilino.fiador.liberado_para` (`admin` padrão, ou `todos`;
  env `RELATORIOS_INQUILINO_FIADOR_LIBERADO_PARA`). Fechado, o bloco some da tela e o pedido com
  fiador é recusado sem cobrar: "O relatório com fiador ainda não está à venda."
- **Entrada:** CPF/CNPJ (não pode ser o inquilino), nome, nascimento opcional, e o imóvel do fiador:
  matrícula, número do cartório, município e UF. `FiadorLocacao::normalizar` grava em
  `composicao.opcoes.fiador` com o emolumento cobrado. Mesmo bloqueio da matrícula avulsa
  (primeiro depósito, cotação, duplicata da conta PJ) e recusa sem cobrar quando a matrícula está
  fora do catálogo (pausa ou breaker): "A matrícula do cartório está fora do ar agora.
- **Execução** (`ExecutarFiadorLocacao`): abre a visualização da matrícula (lotes
  `fiador_matricula`) e as consultas da pessoa (lotes `fiador`), fora das `ETAPAS`, então nada do
  fiador entra nos dados do inquilino. A pessoa do fiador leva a identificação (Quod), que o preço
  já cobrava. Estados em `composicao.fiador`:
  `documento → leitura → pronto | sem_matricula | conferencia`. A montagem espera o fiador até
  `relatorios.inquilino.fiador.timeout_documento_min` (60 min) e segue sem ele depois disso.
- **Estornos:** matrícula não entregue e sem prova de pagamento devolve emolumento + leitura;
  matrícula que nunca saiu daqui (excluída na abertura do lote ou carimbada fora do ar) conta como
  não paga. Pagamento incerto fica **em conferência**, sem devolver; leitura que falha devolve só
  a leitura. A leitura devolvida segue o desconto do plano (R$ 14,90 × nosso ÷ bruto). Falha total
  devolve tudo, menos o emolumento que pode ter sido pago.
- **Saída da conferência:** `relatorios:reconciliar-cartorio` (a cada 5 min, só evidência local)
  cobre o R4. Fiador em conferência num R4 entregue: não pagamento comprovado devolve matrícula e
  leitura; matrícula que chega depois fica para baixar no pedido ("Baixar matrícula do cartório") e
  devolve a leitura, que não foi feita. R4 que falhou com o emolumento em conferência segue a regra
  do R2. Reembolso manual comprovado (`registrarReembolso`) ainda é só do R2.
- **Parecer do fiador** (`ParecerFiador`, regra, sem IA): vermelho quando ele não consta como dono,
  com penhora, indisponibilidade ou impenhorabilidade em vigor, óbito do titular, venda depois de
  constrição ou pessoa vermelha; amarelo com hipoteca/alienação fiduciária, usufruto, fiador casado
  (o cônjuge precisa assinar a fiança), outro dono (só a parte do fiador responde pela dívida; ele não
  assina a fiança), leitura não concluída, matrícula ausente ou pessoa amarela; ônus sem regra própria (ação averbada, servidão, cláusulas, "outro") é amarelo. O fiador
  é conferido na matrícula pelo nome que a base dá ao CPF/CNPJ dele, nunca só pelo digitado, e a
  situação cadastral da base entra no parecer da pessoa. A pessoa do fiador passa pelo mesmo `ParecerLocacao` do inquilino, com os textos no
  papel de fiador.
- **Sugestão de garantia** (`SugestaoGarantia`): uma frase pela combinação dos dois pareceres.
  🔴 Nunca manda somar garantias: duas no mesmo contrato são nulas (Lei 8.245/91, art. 37, parágrafo único).
  Copy entrou com o merge do PR A (06/12/2026).
- **Aviso do cônjuge** (`ParecerFiador::AVISO_CONJUGE`, Felipe 06/12/2026): fiador PF leva no PDF a
  linha fixa da autorização do cônjuge (CC art. 1.647, III) quando a matrícula não diz o estado civil
  dele. Não muda a cor do parecer; PJ não leva.
- **Pessoas da matrícula (14/12/2026):** a leitura v2 traz a qualificação do fiador. Casado fora da
  separação convencional (a obrigatória também exige): gatilho amarelo "O fiador é casado com X: o
  cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ)" e linha
  "Assinatura do cônjuge" no PDF, no lugar do aviso fixo. O cônjuge (comunhão ou obrigatória) e os outros
  donos, até 3, são consultados com o pacote do vendedor do R2 (lotes `fiador_pessoas`), e o semáforo do
  R1 deles vira ressalva amarela, nunca vermelha. O processo de cada ônus judicial é lido pelo número
  (`fiador.processos_onus`, teto de 20 min); penhora de processo arquivado segue vermelha e pede a baixa.
  Incluído no preço (R$ 39); o custo estimado soma o pior caso. `achados.fiador.pessoas[]` e
  `achados.fiador.processos_onus[]` no formato do R2. Desenho: `docs/superpowers/specs/2026-12-14-pessoas-fiador-design.md` (local).
- **PDF:** seção "Fiador" com imóvel, donos, outros donos, assinatura do cônjuge, ônus, "Cônjuge e
  outros donos", "Processos dos ônus" e a pessoa em forma curta,
  caixa "Sugestão de garantia" sob o parecer, matrícula anexa ao fim **sem o requerente**. Sem
  telefone, e-mail, endereço ou profissão do fiador. `achados.fiador` e `achados.garantia` só
  existem com fiador; o `semaforo` do pedido continua o do inquilino.
- **Tela:** bloco "Fiador (opcional)" recolhido no formulário do inquilino; mexer no fiador refaz o
  orçamento e trava o pagamento até o preço novo voltar. Evidências claro/escuro, 1440 e 390 px em
  `assets-privados/r4-fiador-20261205/` (local).

## PDF editorial — 13/10/2026

- [x] Abertura compacta navy/dourado com resultado e indicadores próprios, sem capa separada; numeração desde 1. Detalhes, fontes e fluxo de anexos preservados.
- [x] Moeda e número permanecem juntos. Milhares exatos podem abreviar nos indicadores; valores com reais/centavos e detalhes permanecem completos. Faixas da origem não viram valores exatos.

Log: 13/10/2026 — Design aprovado implementado; revisão raster das amostras completas, regressões finais 139 testes/589 asserções e Pint aprovados. Evidências e gerador no README. PDFs claros, sem alteração web. Esta atualização substitui a descrição anterior de capa separada.

## 1. Objetivo

Responder **"posso alugar para este CPF/CNPJ, e com que garantia?"** num PDF único, pedido em
`/app/relatorios`, com preço fechado e entrega em minutos.

**Público:** 🏢 imobiliária e administradora de locação (segunda na ordem de comunicação), e o
proprietário que aluga direto. Também serve ao advogado na ação de despejo.

**Sucesso:** a imobiliária digita o documento do pretendente, a UF do imóvel e o **valor do aluguel**,
declara a finalidade, paga e baixa um PDF com um **parecer de locação** (aprovar / aprovar com
garantia / alto risco), o score, as restrições, a renda presumida contra o aluguel e o histórico de
despejo e cobrança.

## 2. Versão e preço

Uma versão. `relatorio_pedidos.tipo = 'inquilino'`.

| Alvo | Preço Gratuito | Custo estimado | Inclui |
|---|---:|---:|---|
| **CPF** | **R$ 29,00** | Consultar a composição atual de CPF em `ComposicaoInquilino` | 1 UF (a do imóvel) |
| **CNPJ** (locação comercial) | **R$ 39,00** | Consultar a composição atual de CNPJ em `ComposicaoInquilino` | 1 UF |
| UF extra | R$ 9,90 | — | TJ de outra UF (onde o pretendente morou/operou) |

- Planos pagos: mesmo desconto percentual do R1 (`margem_avulsa`), piso no custo.
- Não consome cota. Cobrança única no pedido; estorno total só se a identificação falhar.
- Liberado só ao admin no lançamento (`relatorios.liberado_para`), card "Em breve" para os demais.
- Exige o **1º depósito** da conta (as fontes de crédito e protesto exigem — `ExigeDeposito`).

## 3. Decisões

1. **Bureau de crédito pesa no parecer.** Diferente da regra do R1 ("base privada nunca acende o
   semáforo", pensada para a Skynet, sem contrato), aqui score, negativação e CCF vêm de bureau
   licenciado, com contrato, e são exatamente o que o mercado usa para aprovar inquilino. Eles
   **acendem** o parecer. A Skynet não entra no R4.
2. **Identificação pelo cadastro licenciado**, não pela Skynet: `cadastro_quod` dá nome, nascimento e
   endereços; a Receita (`cadastro_pf`) confirma com a data. Sem Quod no ar, cai no fluxo do R1.
3. **Valor do aluguel é obrigatório** no formulário: é ele que transforma renda presumida em
   capacidade de pagamento (renda ÷ aluguel).
4. **Despejo é o achado mais grave.** Processos de despejo, cobrança de aluguéis ou ação de locação
   contra o pretendente — em qualquer grau — levam a "alto risco".
5. **Finalidade pré-preenchida** ("Análise cadastral e de crédito para locação de imóvel"), editável,
   e um aceite obrigatório: "Declaro que o pretendente autorizou esta análise para fins de locação".
   Base legal: proteção do crédito e procedimentos preliminares de contrato (LGPD art. 7º, X e V).
6. **Protesto como no R1.** A única consulta de cartório é a nacional com datas. Na indisponibilidade, o relatório indica a lacuna. Resultados antigos continuam legíveis.

## 4. Conteúdo

### 4.1 Identificação (etapa 1)

| | CPF | CNPJ |
|---|---|---|
| Fontes | `cadastro_quod` → `cadastro_pf` (com o nascimento do Quod) | `cadastro` (RFB, grátis) + `cadastro_quod` |
| Entrega | nome oficial, situação do CPF, nascimento, óbito | razão social, situação, abertura, capital, QSA |

CPF sem data confirmável: mesmo fluxo `aguardando_dados` do R1, menos no pedido de parceiro pela API
(`composicao.referencia_parceiro`): ele não tem tela para responder, então segue sem a data confirmada.
CPF/CNPJ inexistente: estorno total.

### 4.2 Crédito e restrições (etapa 2)

| Grupo | CPF | CNPJ |
|---|---|---|
| Score | `credito_score_pf` | `credito_score_pj` |
| Cheque sem fundo | `cheque_sem_fundo` | `cheque_sem_fundo` |
| Renda | `renda_presumida` | — |
| Restrições dos sócios | — | `restricoes_socios_pj` |
| Protestos | `protestos` (COM data, direto desde 11/11/2026) | idem |
| Dívida ativa | `cadin_nacional`, `pgfn_devedores` | idem |

### 4.3 Judicial (etapa 2, em paralelo; processos na etapa 3)

- Certidão **cível** do TJ de cada UF marcada (mapa `relatorios.tj` do R1; criminal fica de fora —
  não é o que se pergunta numa locação, e é dado sensível sem necessidade).
- Processos do TJ das UFs marcadas **sempre** (não só quando a certidão sai positiva, como no R1):
  despejo é o achado central e a certidão cível não diz a classe do processo. Teto de 20 páginas
  por tribunal, como no R1.
- **Detector de locação:** processo cuja `classe` ou `assunto` contenha "despejo", "locação",
  "aluguel", "renovatória" ou "consignação em pagamento de aluguel" — e em que o pretendente é
  **réu/requerido** quando a origem informar o polo. Lista própria no PDF.
- Trabalhista (`cndt`) só para CNPJ (passivo trabalhista de quem vai ocupar imóvel comercial).

## 5. Parecer de locação (regra, sem IA)

| Parecer | Gatilho (qualquer um) |
|---|---|
| 🔴 **Alto risco** | processo de despejo/cobrança de aluguel como réu; CCF positivo; negativação ativa somando ≥ 1 aluguel; score na faixa de alto risco da origem; CPF/CNPJ irregular ou óbito; falência |
| 🟡 **Aprovar com garantia** | renda presumida < 3× o aluguel; score na faixa intermediária; protesto (qualquer); dívida ativa (CADIN/PGFN); negativação abaixo de 1 aluguel; outro processo cível como réu; fonte que não respondeu |
| 🟢 **Aprovar** | nada acima, todas as fontes de crédito responderam e renda ≥ 3× o aluguel |

- O PDF lista os gatilhos. **Faixas de score (decidido 2026-10-08):** o #49 devolve texto às vezes
  (`REGULAR`), o #88 só o número (escala 0–1000). O texto da origem prevalece — `Baixo` = alto risco;
  `Regular`/`Médio` = intermediária; outro texto = ok. Sem texto, o número: ≤ 300 alto risco, ≤ 500
  intermediária (`relatorios.inquilino.score`).
- "3× o aluguel" fica em config (`relatorios.inquilino.renda_minima_multiplo`, padrão 3).
- Sugestão de garantia no amarelo, como texto fixo: fiador, seguro-fiança ou caução — nunca
  recomendar recusar por causa de dado não oficial sozinho.

### 5.1 Decisões de construção (2026-10-08)

- **CCF e restrições dos sócios fora do ar** (`cheque_sem_fundo`, `restricoes_socios_pj` — erro 500 da
  Sollos; Felipe decidiu deixar fora): saem da composição pelo `chavesDisponiveis()`, o PDF diz "não
  consultada — fonte fora do ar" e elas **não** acendem o amarelo (regra do R1 para fonte
  indisponível no pedido). Voltando ao catálogo, entram sozinhas.
- **Score é obrigatório para o verde:** sem resposta, `INDETERMINADO` ou não consultado = amarelo.
- **Polo não informado:** ação de locação sem polo legível = amarelo ("verificar polo"), nunca
  vermelho; como autor = ignorada. Rótulos lidos da origem (`Reqdo`, `Apelado`, `Executado`...).
- **Falência para CNPJ:** a certidão de falência do TJ entra no lote do CNPJ (o gatilho do §5
  precisa de fonte). Criminal continua fora.
- **Renda:** CPF sem renda estimada na base = amarelo ("peça comprovante"); CNPJ não depende de
  renda para o verde. Negativação sem valor informado = amarelo.
- **Identificação:** `cadastro_quod` lido como a base privada do R1 (nome, nascimento, UF do
  endereço) e conferido no `cadastro_pf`; sem Quod no ar, volta ao fluxo do R1.
- **Gate próprio** `relatorios.inquilino.liberado_para` (abrir o R1 a todos não abre o R4).

## 6. PDF

Padrão `PdfReport` (DejaVu, 11 pt, hash, conferência `rel`):

1. Capa: parecer com cor, gatilhos, nome/documento, **aluguel pretendido** e UF do imóvel.
2. Capacidade de pagamento: renda presumida, faixa econômica, renda ÷ aluguel, com a ressalva
   "estimativa de bureau, não comprovação de renda — peça holerite/extrato".
3. Crédito: score (com "estimativa da origem"), negativações (credor, valor, data), CCF.
4. Protestos (com datas quando houver) e dívida ativa.
5. **Histórico de locação na Justiça** (despejos e cobranças) e demais processos cíveis.
6. Identificação (e sócios, se CNPJ).
7. Fontes que não responderam; metodologia; selo de cada dado (bureau / base agregada / tribunal /
   Receita) e a frase: "informação de bureau de crédito não substitui a consulta formal ao órgão de
   proteção ao crédito; ausência de registro é ausência na base consultada".
8. Leitura escrita (IA com trava de números, fallback por regra), como no R1.

## 7. Tela

Card **"Inquilino"** em `/app/relatorios`, ao lado do Essencial e da Busca de bens, no mesmo estilo
enxuto dos cards atuais. Formulário: documento, nome (opcional), **UF do imóvel** (pré-marcada pela
UF do documento quando houver), **valor do aluguel (R$)**, finalidade pré-preenchida, aceite de
autorização do pretendente, preço com desconto do plano. Acompanhamento e histórico iguais.

## 8. Arquitetura — o que muda no código

Seguir o caminho que o **R3** abriu para tipos novos (ler o código atual: `ComposicaoBens`,
`PrecoRelatorioBens`, `ExecutarRelatorioBens`, `MontarRelatorioBens`, `TermometroBens` e os ramos
`tipo === 'bens'` do `GerarRelatorioJob`). Peças do R4:

| Peça | Papel |
|---|---|
| `config/relatorios.php` → bloco `inquilino` | preços (§2), `renda_minima_multiplo`, palavras do detector de locação, composição PF/PJ (§4) |
| `ComposicaoInquilino` | fontes por etapa e tipo de pessoa, filtradas por `chavesDisponiveis()` |
| `PrecoRelatorioInquilino` | §2, mesma regra de desconto/piso do R1 |
| `ParecerLocacao` | regra do §5, pura e testável |
| `DetectorLocacao` | acha despejo/cobrança de aluguel nos registros processuais |
| `MontarRelatorioInquilino` + `resources/views/reports/relatorio/inquilino.blade.php` | PDF do §6 |
| `RelatoriosController` + view | card, campos `aluguel` e aceite, validação |
| `relatorio_pedidos` | **sem coluna nova**: aluguel e aceite em `composicao.opcoes` |

🔴 **Terceiro tipo no mesmo job:** se os `if ($pedido->tipo === ...)` do `GerarRelatorioJob`
estiverem se multiplicando, extrair um contrato por tipo (composição, preço, montagem) e um mapa
`tipo => classes` — sem mudar o comportamento do R1 e do R3 (os testes deles têm de continuar
verdes).

## 9. Testes (mínimo)

- `ParecerLocacao`: cada gatilho; renda ≥ 3× com tudo limpo = verde; fonte de crédito sem resposta
  = amarelo; CCF = vermelho.
- `DetectorLocacao`: "Despejo por Falta de Pagamento" como réu = achado; como autor não; classe
  alheia não.
- Composição PF × PJ; preço com/sem desconto e UF extra.
- Feature: formulário exige aluguel e aceite; não-admin vê "Em breve" e 403 no POST; débito único;
  PDF > 1 KB com parecer, renda ÷ aluguel e seção de locação; dados de bureau sem dados pessoais
  além do necessário (nada de telefone/e-mail do pretendente no PDF).

## 10. Smoke e validação

- Smoke real (conta admin): CPF do `users.id = 1`, UF MS, aluguel R$ 2.500 — conferir o parecer e a
  conta renda ÷ aluguel. Medir a duração de cada etapa e registrar.
- Validação visual da tela (claro/escuro, desktop/celular).

## 11. Para quem executa

- Ler antes: R1 §14, R3 (e o código que ele deixou), `docs/provedores/sollos/README.md` §7 e
  `credito-avulsas.md` (formatos medidos das fontes de crédito).
- **Pré-requisito:** as fontes de crédito no ar. Se não estiverem, parar e avisar o Felipe.
- Working tree = produção: `config:cache` (www-data) em app, worker-1..3 e scheduler; `docker
  restart` dos três workers conferindo PID; `route:cache` se houver rota nova.
- A tela `/app/relatorios` e os arquivos do R1/R3 têm alterações não commitadas de outras sessões:
  reler fresco, editar por substituição pontual. **Não commitar sem o Felipe pedir.**
- Ao terminar: status desta spec + 1 linha no Log, `README.md` do diretório, `docs/backlog.md`.

## 12. Fora de escopo

- Monitoramento do inquilino durante o contrato (adicional futuro: avisar negativação/despejo novo).
- SCR Bacen (exige autorização formal do titular — decisão pendente).
- Landing pública.

## 13. Estado da implementação (2026-10-08)

- [x] `tipo = inquilino` no mesmo pedido/job/tela, **só admin** (`RELATORIOS_INQUILINO_LIBERADO_PARA=admin`).
- [x] Composição PF/PJ filtrada pelo catálogo; preço 29/39 + 9,90 por UF, desconto/piso do R1; 1º depósito antes de cobrar.
- [x] `ParecerLocacao` e `DetectorLocacao` por regra; PDF próprio sem telefone, e-mail, endereço ou profissão.
- [x] Card e formulário (aluguel, aceite, UF do imóvel, finalidade pré-preenchida); claro/escuro em 1440 e 390 px sem overflow nem erro de console.
- [x] Job reorganizado: mapa `tipo => estratégia` (`bens`, `inquilino`); R1 segue nas etapas do job.
- [ ] Liberar para não-admin.
- [ ] CCF e restrições dos sócios — dependem da Sollos (§5.1).

**Peças:** `config/relatorios.php` (`inquilino`) · `App\Services\Relatorios\{ComposicaoInquilino, PrecoRelatorioInquilino,
ParecerLocacao, DetectorLocacao, ExecutarRelatorioInquilino, MontarRelatorioInquilino}` ·
`reports/relatorio/inquilino.blade.php` · `RelatorioPedido::{TIPOS, rotulosEtapas()}` · testes em
`tests/Feature/Relatorios/RelatorioInquilinoTest.php`.

**Smoke real (pedido #4, 2026-10-08):** CPF do user 1, UF MS, aluguel R$ 2.500, conta admin (Comercial):
cobrado **R$ 4,53** (custo + margem do plano). Parecer **Aprovar com garantia**: score 371 "Regular"
(faixa intermediária) e renda não estimada pela base (o #83 é vazio para este CPF — renda ÷ aluguel
não calculável). Sem negativação, protesto, CADIN ou PGFN; nenhum processo de locação no TJMS. CCF
listada como não consultada. PDF de 6 páginas, leitura pela IA. Duração medida por lote:
Quod 2 s → Receita (`cadastro_pf`) 6 s → crédito/protesto/dívida 47 s → processos TJMS (4 fontes) 32 s;
**~2 min 24 s** do pedido ao PDF, com as esperas de 15 s do job. Custo de provedor estimado R$ 2,31
(Sollos R$ 2,07 + Receita R$ 0,24).

**Pós-deploy:** `config:cache` em app, worker-1..3 e scheduler; workers reiniciados com PID novo. R1
remontado no worker novo (pedidos 1–3, sem chamada); R3 conferido ao vivo pelo pedido #5 (de outra sessão,
pronto depois do restart). Suíte de Relatórios: 145 testes / 588 asserções.

## Log

- 15/12/2026: inquilino de alto risco com fiador recebia "some seguro-fiança ou caução à fiança", o que a Lei do Inquilinato proíbe. A frase passa a mandar comparar e ficar com a garantia mais forte.
- 2026-12-14: fiador lê a qualificação na matrícula (cônjuge precisa assinar a fiança, Súmula 332 do STJ), consulta o cônjuge e os outros donos e lê o processo da penhora; outro dono deixa de "precisar assinar"; API `resultado.fiador.pessoas[]` e `processos_onus[]`.

- 2026-12-06 — API `relatorio-inquilino` com fiador; PDF do R4 com a marca e o número da Ficha.
- 2026-12-06: "Posso alugar?" na Ficha do Imóvel pela API (portão `FICHA_POSSO_ALUGAR`); pedido de parceiro sem a data de nascimento confirmada segue em vez de esperar.
- 2026-12-06 — aviso fixo da autorização do cônjuge no PDF do fiador PF.
- 2026-10-07 — spec escrita para execução, depois das fontes de crédito da Sollos.
- 2026-12-06 — fiador opcional na tela (PR A, só admin): matrícula + leitura, parecer próprio, sugestão de garantia e matrícula anexa; ver "Fiador opcional".

- [x] 2026-10-08 — PDF no padrão do Essencial: capa navy com selo específico, Inter, seções numeradas, tabelas, documento formatado, conferência e paginação via ParecerPdf. Testes e revisão visual multipágina aprovados; novas gerações, sem modificar PDFs já arquivados.
- 2026-10-08 — R4 construído (só admin): composição, preço, parecer, detector, PDF e tela; smoke real #4 (MS, R$ 2.500) = Aprovar com garantia em ~2,4 min; decisões no §5.1.

- 2026-10-11 — Orçamento reserva páginas pagas conforme limites da fonte/relatório, bloqueia fonte sem custo definido e aplica desconto da escada com piso de fontes e impostos; contratos anteriores preservados. Aviso de cobertura/data e limites do score antes de pagar. Política de compensação por bloco ausente foi aprovada e implementada; medição e reserva operacional estão discriminadas, com tarifa de infraestrutura ainda desconhecida. Contrato vigente em [Relatórios](README.md).

- 2026-10-11 — Contrato atualizado para compensação por bloco prometido ausente, reserva única por PDF, reconciliação local e retenção aprovada; regras compartilhadas e evidências em [Relatórios](README.md#salvaguardas-em-implementação--11102026). Sem nova chamada paga. Decisão sobre reserva provisória de R$ 1 ainda pendente.
