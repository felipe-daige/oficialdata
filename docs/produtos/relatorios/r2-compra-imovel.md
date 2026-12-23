---
status: em-andamento
atualizado: 2026-12-22
owner: Felipe
tags: [produtos, relatorios, imovel, matricula, due-diligence]
---

# R2 — Relatório de compra de imóvel (spec para execução)

> Quem compra: advogado, imobiliária ou o próprio comprador antes de assinar o compromisso de
> compra e venda. Pergunta que responde: **"posso comprar este imóvel deste vendedor?"**
> Pré-requisito duro: [`../leitura-matricula.md`](../leitura-matricula.md) construída (serviço
> `App\Services\Cartorio\LeituraMatricula`). Se não estiver, parar e avisar o Felipe.

## Liberação comercial — 13/10/2026

- [x] Acesso liberado para clientes autenticados por configuração de produção; preços, saldo, fontes disponíveis e isolamento por conta preservados.

Log: 13/10/2026 — Lançamento autorizado e ativado; validação e evidências no [README](README.md). Referências a “só admin” nas etapas anteriores descrevem o lançamento restrito, superado por esta atualização.

## Revisão de legibilidade — 13/10/2026

- [x] Metodologia e limites gerais passam à tela do resultado (`_metodologia.blade.php`), com conteúdo por produto. PDF conserva as lacunas da consulta e evidências.
- [x] Blocos curtos permanecem juntos quando cabem numa página; tabelas extensas continuam paginadas. Badges alinhados e crédito com destaque verde somente para negativa confirmada. Ônus usam rótulos capitalizados e coluna ampliada.

Log: 13/10/2026 — Correções solicitadas pelo usuário aplicadas transversalmente; testes, revisão visual e evidências no README do produto.

## PDF editorial — 13/10/2026

- [x] Abertura compacta navy/dourado com resultado e indicadores próprios, sem capa separada; numeração desde 1. Detalhes, fontes e fluxo de anexos preservados.
- [x] Moeda e número permanecem juntos. Milhares exatos podem abreviar nos indicadores; valores com reais/centavos e detalhes permanecem completos. Faixas da origem não viram valores exatos.

Log: 13/10/2026 — Design aprovado implementado; revisão raster das amostras completas, regressões finais 139 testes/589 asserções e Pint aprovados. Evidências e gerador no README. PDFs claros, sem alteração web. Esta atualização substitui a descrição anterior de capa separada.

## 1. Objetivo

Um PDF que junta, num pedido só:

1. a **matrícula** do imóvel (visualização do RI Digital) e a **leitura por IA** dela: dono atual,
   cadeia de donos, ônus em vigor e cancelados;
2. a **checagem do vendedor**: quem assina é mesmo o dono da matrícula? Tem processo, protesto ou
   dívida que possa travar ou anular a venda (fraude à execução)?
3. os **donos anteriores recentes**: processo contra quem vendeu nos últimos anos pode alcançar o
   imóvel (fraude contra credores);
4. o **imóvel na prefeitura**, quando a cidade tem fonte (hoje só São Paulo capital): tombamento,
   desapropriação, melhoramento viário, área contaminada, valor de referência, multas;
5. um **checklist** do que não dá para consultar e o comprador precisa pedir ao vendedor.

Fecha com semáforo por regra (§6) e leitura escrita (`LeituraRelatorio`, padrão do R1).

## 2. Preço

| Item | Preço Gratuito |
|---|---|
| Relatório (1 vendedor, até 2 donos anteriores, bloco da prefeitura quando houver) | **R$ 129,00** |
| Emolumento da matrícula | **repasse do valor cotado** (`CotacaoRiDigital`), mostrado antes de pagar |
| Pessoas a mais (vendedor digitado, ou co-dono e cônjuge achados na matrícula) | incluídas, até 3 (desde 14/12/2026; antes R$ 29,00 cada) |
| Matrícula já no acervo da conta | **sem emolumento** (reusa o documento, §4.1) |

- A leitura da matrícula (R$ 14,90 avulsa) está **incluída**: o serviço é chamado com
  `origem = relatorio`, sem débito próprio.
- Desconto do plano: mesma regra e piso do R1 (`PrecoRelatorio*` existentes). Emolumento nunca tem
  desconto nem cortesia (regra do `AcordoComercial::regra()` — cortesia não cobre cartório).
- Valores em `config/relatorios.php` → bloco `imovel`, com env como os outros tipos.
- Sem cotação do emolumento (cartório fora da cotação) → o pedido **não sai**; a tela diz
  "não conseguimos cotar a matrícula deste cartório" e oferece usar uma matrícula do acervo.

## 3. Entrada (formulário)

| Campo | Obrigatório | Nota |
|---|---|---|
| Matrícula: número, cartório, município do cartório, UF | sim, ou escolher do acervo | os 4 campos de `advocacia.requisitos_alvo.registradores_matricula`. Município é o do **cartório**, não do imóvel |
| "Usar matrícula que já comprei" | alternativa | lista os resultados `registradores_matricula`/`registradores_certidao` da conta com `comprovante_arquivo` |
| Vendedor: CPF/CNPJ e nome | sim (1) | extras pelo botão "+ vendedor" |
| Imóvel em São Paulo capital? SQL (contribuinte do IPTU, 11 dígitos) | não | só aparece quando UF = SP; sem SQL o bloco da prefeitura fica de fora e o preço não muda |
| Cidade do imóvel, para a certidão de IPTU, e inscrição imobiliária (carnê) | não | lista só com as cidades abertas de `cnd_imovel_municipal` (`iptu_prefeitura`, chave do mapa) e `iptu_inscricao`; inscrição fora do formato da cidade recusa o pedido antes de cobrar; preço não muda. Em SP capital o SQL vira a inscrição quando SP abrir |
| Aceite | sim | "Declaro ter legítimo interesse na compra deste imóvel" (LGPD: finalidade em `composicao.opcoes`) |

Alvo do pedido (`relatorio_pedidos` e lotes) = o **primeiro vendedor**. Imóvel, SQL e vendedores
extras ficam em `composicao.opcoes`. **Sem coluna nova** em `relatorio_pedidos`.

## 4. Etapas

### 4.1 Documento (etapa 1)

- Matrícula do acervo: copiar `arquivo_path`, pular para 4.2.
- Senão, lote R$ 0 (`LoteRelatorio`, `origem = relatorio`) com `registradores_matricula`. O
  emolumento é custo nosso já cobrado no preço do relatório.
- 🔴 `RegistradoresMatriculaFonte::motivoVendaBloqueada()` recusa pedido duplicado do mesmo imóvel
  na nossa conta PJ (pode ser de **outro cliente**). Chamar **antes** de debitar; bloqueado → a
  tela explica e não cobra. Nunca contornar o bloqueio.
- Sem matrícula não há R2. Atraso ou resposta ambígua **não autorizam estorno integral**: depois do prazo técnico (config `timeout_documento_min`, padrão 60), o relatório acompanha o mesmo lote a cada 15 minutos e informa conferência/espera pelo cartório. Nunca repete o ato pago.
- Recusa comprovadamente não paga permite estorno integral. `PagamentoCartorioRelatorio` confere intenção, protocolo, ledger de custo e metadados por lote; protocolo/pagamento prevalecem sobre erro não faturável. Ausência de protocolo não prova ausência de pagamento.
- Falha interna do relatório com emolumento pago/incerto devolve a parte do serviço calculável uma única vez, descontando estornos anteriores, e conserva o emolumento em reconciliação. `estornado_em` só fecha depois de o total ser resolvido. Pedidos antigos sem quebra do preço exigem conferência antes de devolver valores.
- O prazo técnico não é promessa de emissão. A conclusão depende da origem; o monitoramento é de leitura, sem nova compra. Reconciliação final de valores ambíguos ainda exige operação humana.
- Na escada padrão, Imóvel usa `desconto_relatorios_pct` e piso das fontes com impostos apenas no serviço; emolumento separado. Acordos anteriores preservam a regra existente. Custo desconhecido bloqueia orçamento; reserva operacional discriminada já entra no piso: referência de uma leitura medida R$ 0,0459, arredondada para R$ 0,05; tarifas de IA do texto/infraestrutura ainda desconhecidas e sem prova de margem integral. Reconciliação e retenção vigentes em [Relatórios](README.md).

### 4.2 Leitura (etapa 2)

- `LeituraMatricula::ler($arquivoPath)`, gravando em `matricula_leituras` com `origem = relatorio`,
  `valor_cobrado = 0`. Reuso por `(account_id, sha256)` vale aqui também.
- Leitura `ilegivel`/`falhou` → **o relatório segue** sem a seção da leitura, com o aviso "não
  conseguimos ler a matrícula com segurança; confira o PDF anexo", semáforo no mínimo amarelo e
  **desconto automático de R$ 14,90** (estorno parcial com descrição própria).

### 4.3 Conferência vendedor × matrícula (regra, sem IA)

Comparar cada vendedor informado com `proprietarios_atuais` da leitura:

- por CPF/CNPJ quando a leitura tiver documento válido;
- senão por nome normalizado (sem acento, maiúsculas, sem preposições), exigindo igualdade de
  nome completo — **nunca** casar parcial.

Resultados: `confere` · `nao_confere` · `nao_verificavel` (leitura sem documento nem nome legível).
Proprietário atual com CPF/CNPJ válido que **não** foi informado como vendedor (ex.: cônjuge,
condômino) vira alerta. Desde 14/12/2026, no modo `compra`, ele **é consultado** com o pacote do
vendedor (`PessoasDaMatricula`), junto do cônjuge em comunhão escrito na qualificação do dono, até 3
pessoas a mais por pedido somando os vendedores digitados; quem passa do teto, não tem CPF/CNPJ válido
ou é casado com separação convencional de bens (pacto: "total", "absoluta") fica de fora com o motivo; a separação obrigatória (ou "legal") consulta, porque nela o cônjuge também assina (STJ, REsp 1.163.074; Súmula 377 do STF; corrigido em 14/12/2026). O processo de penhora, arresto, sequestro,
indisponibilidade ou ação averbada é lido uma vez pelo número (até 5, `ProcessoDoOnus`). Os modos
`anunciar`, `escritura` e `vigia` seguem só com o alerta.

### 4.4 Vendedores (etapa 3, em paralelo com 4.5 e 4.6)

Para cada vendedor, a composição do **R1 Essencial** (`ComposicaoEssencial`, mesma UF do imóvel
como UF judicial, mais a UF do domicílio do vendedor se diferente, sem custo extra até 2 UFs).
Reaproveitar `LeitorResultados` e os grupos existentes. Nada de fonte nova.

Desde 26/11/2026 o vendedor **PF** leva também, no lote da UF do imóvel, as três certidões que a
escritura e o banco pedem e que o R1 Essencial só traz para PJ: `cnd_estadual`,
`certidao_trf_criminal` e `ceat_trt` (`relatorios.imovel.vendedor_extras`; PJ já as recebia, menos
a criminal, que não se aplica). Fonte fora do ar some; UF que não emite para CPF fica de fora pela
matriz de aplicabilidade, sem acusar "não respondeu". Criminal federal positiva acende **vermelho**,
como a criminal do TJ (`Semaforo::VERMELHO_SE_POSITIVA_CHAVES`).

### 4.5 Donos anteriores (etapa 3)

- Da `cadeia` da leitura, pegar as transmissões dos **últimos 5 anos** (config
  `imovel.donos_anteriores_anos`), mais recentes primeiro, **no máximo 2 pessoas** com CPF/CNPJ
  válido (DV conferido).
- Para cada uma: processos (TJ da UF do imóvel + TRF) e `protestos` com datas. Só isso: o objetivo é
  achar ação que já existia na data da transmissão.
- Processo achado: marcar se a distribuição é **anterior** à data da transmissão (dado do processo
  × data do ato na leitura). Anterior = alerta amarelo "ação contra quem vendeu já existia quando o
  imóvel foi transmitido".
- Sem CPF/CNPJ legível → listar o nome no PDF como "não verificado" com o botão de consulta
  avulsa, sem consultar por nome.

### 4.6 Prefeitura (etapa 3, só São Paulo capital com SQL)

Fontes já no catálogo, todas endereçadas por `sql`:
`geosampa_tombamento`, `geosampa_desapropriacao`, `geosampa_melhoramento_viario`,
`geosampa_areas_contaminadas`, `geosampa_imovel_notificado`, `pref_sp_valor_referencia`,
`pref_sp_multas_unai`. Filtrar por `chavesDisponiveis()`; fonte fora do ar some sem quebrar.

- `svma_certidao_ambiental` **fora**: tem taxa da prefeitura e prazo de balcão.
- Outras cidades: a seção diz "não temos consulta automática à prefeitura de {cidade}; peça ao
  vendedor a certidão negativa de débitos do IPTU" e o item vai para o checklist. IPTU de outras
  capitais é futuro (memória `project_iptu_capitais_futuro`).
- **Certidão de IPTU (28/11/2026):** com `opcoes.iptu`, a `cnd_imovel_municipal` entra no MESMO
  lote da prefeitura, com `imovel_prefeitura` e `inscricao_imobiliaria` no alvo
  (`ComposicaoImovel::iptu`). Cidades: as abertas no mapa (hoje Belo Horizonte e Vila Velha).
  Situação lida do próprio bloco (`MontarRelatorioImovel::situacaoIptu`): "não encontrada" NÃO é
  negativa. O PDF da prefeitura vai anexo depois da matrícula
  ([contrato](../../provedores/prefeituras/README.md)).

## 5. Checklist (texto fixo, no fim do PDF)

Itens que nenhuma fonte entrega, com uma linha de "por quê":

- Declaração de quitação do condomínio assinada pelo síndico, com a ata que o elegeu (dívida de
  condomínio acompanha o imóvel).
- Certidão negativa de IPTU. Sai do checklist só quando a `cnd_imovel_municipal` vem Negativa (ou
  positiva com efeito de negativa). O bloco de SP (GeoSampa) não emite IPTU e não tira o item.
- Certidão de inteiro teor da matrícula com até 30 dias na data da escritura (fé pública; a
  visualização deste relatório não tem). Botão para pedir pela própria plataforma.
- Consulta à CNIB (Central de Indisponibilidade) em nome dos vendedores — **não fazemos
  automaticamente**; a leitura só pega indisponibilidade já averbada nesta matrícula.
- Habite-se e averbação da construção, quando a área construída da leitura divergir do anunciado.
- PJ vendedora: contrato social e ata que autorizam a venda.
- Vendedor casado: assinatura do cônjuge (outorga), salvo separação convencional de bens (a obrigatória também exige).

## 6. Semáforo (regra pura, classe `SemaforoImovel`)

**Vermelho** se qualquer um:
- vendedor `nao_confere` com o dono atual da matrícula;
- ônus em vigor do tipo penhora, arresto, sequestro, indisponibilidade, ou cláusula de
  inalienabilidade; penhora cujo processo está arquivado continua vermelha, com o texto "O processo
  {numero} terminou, mas a penhora continua registrada na matrícula. Peça a baixa no cartório antes da
  escritura." (14/12/2026);
- seção prefeitura com tombamento ou desapropriação;
- algum vendedor com semáforo vermelho do R1 (regras do `Semaforo` existente); desde 14/12/2026 o
  co-dono e o cônjuge achados na matrícula entram aqui do mesmo jeito ("Outro dono X" / "Cônjuge X").

**Amarelo** se qualquer um (e nenhum vermelho):
- hipoteca, alienação fiduciária ou usufruto em vigor (quitáveis/negociáveis, mas condicionam a
  venda);
- vendedor `nao_verificavel`, ou proprietário atual não informado como vendedor (no Posso comprar?, o
  texto diz que ele foi consultado mesmo assim);
- dono anterior com ação distribuída antes da transmissão (§4.5);
- área contaminada, melhoramento viário, imóvel notificado;
- certidão de IPTU positiva ou recusada por débito (a dívida acompanha o imóvel), ou inscrição do
  IPTU não encontrada (conferir o carnê);
- leitura ilegível ou com campos derrubados pela trava (`recusados > 0`);
- algum vendedor amarelo no R1;
- fonte do relatório sem resposta.

**Verde**: nada acima. Texto do verde nunca diz "imóvel livre": "Não encontramos impedimento nas
bases consultadas e na leitura da matrícula. Confira o checklist antes de assinar."

`LeituraRelatorio` recebe `tipo = imovel` e ganha `porRegraImovel()` (mesmo padrão do inquilino),
com as mesmas travas: IA só redige sobre os fatos montados, número fora dos fatos é derrubado.

## 7. PDF (`resources/views/reports/relatorio/imovel.blade.php`)

Ordem: capa com semáforo e gatilhos → imóvel (dados da leitura) → vendedor × matrícula →
ônus em vigor / cancelados → cadeia de donos (tabela com ato) → vendedores (blocos do R1) → donos
anteriores → prefeitura → checklist → fontes consultadas e não respondidas → anexo: o PDF da
matrícula. Regras de PDF do projeto (corpo 11 pt, tabelas 10 pt, `Documento::formatar`).
Ressalva da leitura em destaque, igual à do produto avulso.

## 8. Arquitetura

Seguir o mapa `GerarRelatorioJob::ESTRATEGIAS` (já tem `bens` e `inquilino`): adicionar
`'imovel' => ExecutarRelatorioImovel::class`. Peças:

| Peça | Papel |
|---|---|
| `config/relatorios.php` → `imovel` | preços (§2), `liberado_para` (env, padrão admin), `donos_anteriores_anos`, `donos_anteriores_max`, `vendedores_extra_max`, `timeout_documento_min`, fontes da prefeitura SP |
| `ComposicaoImovel` | fontes por etapa; vendedores via `ComposicaoEssencial` |
| `PrecoRelatorioImovel` | base + extras + emolumento cotado; desconto só na parte nossa |
| `ExecutarRelatorioImovel` | etapas 4.1 → 4.6, estornos parciais |
| `ConferenciaVendedor` | §4.3, pura e testável |
| `SemaforoImovel` | §6, pura e testável |
| `MontarRelatorioImovel` + view | §7 |
| `RelatoriosController` + `index.blade.php` | card "Compra de imóvel", formulário §3, cotação do emolumento ao preencher a matrícula (reusar o endpoint de cotação que a consulta avulsa já usa) |
| `relatorio_pedidos.tipo` | valor novo `imovel`; sem coluna nova |

## 9. Testes (mínimo)

- `ConferenciaVendedor`: CPF igual → confere; nome igual sem CPF → confere; nome parecido
  ("JOSE DA SILVA" × "JOSE SILVA") → `nao_confere`; leitura sem dono → `nao_verificavel`;
  cônjuge na matrícula não informado → alerta.
- `SemaforoImovel`: cada gatilho vermelho e amarelo isolado; tudo limpo → verde; texto do verde
  sem "livre".
- Donos anteriores: transmissão de 6 anos fora; 3 donos recentes → só 2; CPF com DV inválido não
  consulta; processo anterior × posterior à transmissão.
- Feature (fakes, sem chamada paga): matrícula do acervo não cobra emolumento; venda bloqueada não
  debita; recusa comprovadamente não paga → estorno integral; atraso/ambiguidade → acompanha e reconcilia; leitura ilegível → relatório sai + estorno de
  14,90; não-SP sem bloco da prefeitura e com item no checklist; SP com SQL compõe as 7 fontes;
  não-admin vê "Em breve" e 403 no POST; débito único; PDF > 1 KB com a seção de ônus.
- Testes do R1, R3 e R4 continuam verdes.

## 10. Smoke e validação

- Um pedido real como admin com uma matrícula **do acervo** (sem emolumento), vendedor = dono da
  leitura. Depois um com matrícula nova num cartório de emolumento baixo. Medir duração por etapa e
  registrar no Log.
- Validação visual: card, formulário e PDF; claro/escuro, desktop/celular.

## 11. Para quem executa

- Ler antes: R1 §14, R4 (ESTRATEGIAS e o código que deixou), `../leitura-matricula.md`, e o
  docblock de `RegistradoresMatriculaFonte` (bloqueio de duplicata, URL que expira, PDF escaneado).
- Working tree = produção: `config:cache` (www-data) em app, worker-1..3 e scheduler; `docker
  restart` dos três workers conferindo PID; `route:cache` se houver rota nova.
- `/app/relatorios` e arquivos do R1/R3/R4 podem ter alterações não commitadas de outras sessões:
  reler fresco e editar por substituição pontual. **Não commitar sem o Felipe pedir.**
- Ao terminar: status desta spec + Log, `README.md` do diretório, `docs/backlog.md` (1 linha).

## 12. Fora de escopo (v2)

- Certidão de inteiro teor dentro do relatório (chega em horas; exigiria reemitir o PDF).
- CNIB automática por CPF/CNPJ.
- IPTU e dados de prefeitura de outras capitais.
- Imóvel rural (CAR, CCIR, SIGEF): o R3 já cobre a parte de achar; um R2 rural é outro pacote.
- Monitoramento da matrícula até a escritura.

## Log

- 22/12/2026: Vigia até a escritura nos 27 estados (eram 14). Mapa próprio em `relatorios.imovel.vigia`
  (`processos` para o TJ, `trf_processos` para a Justiça Federal), lido só por
  `ComposicaoImovel::processosVigia`: execução, orçamento, cobertura e `vigia_ufs` usam a mesma conta.
  `relatorios.tj.*` e `relatorios.trf_processos` não mudam, então R1 a R4 seguem com o escopo e o preço de
  antes. TJ novo em AL, ES, PI e RS pelo PDPJ e em AP, MA, MT (consultas por grau), PA, PB, PE, RN, RO e RR
  pela fonte do tribunal, com o PDPJ só no grau que ela não cobre; 1º e 2º grau sempre separados. Justiça
  Federal onde o mapa compartilhado não chegava: TRF1, TRF2, TRF3 e TRF5 (SP ganha só o TRF3). Fonte do
  tribunal sem prova para CPF (`varredura_judicial.fontes.{chave}.pessoas`) sai do vendedor pessoa física e
  o PDPJ assume. A cobertura classifica o PDPJ de TRF como Justiça Federal. Custo por rodada: igual ao de
  antes nas UFs que já estavam acesas, mais R$ 0,02 (TJPA) e R$ 0,04 (TJRR) de captcha só para vendedor
  empresa; o protesto segue R$ 1,80. Desenho em `docs/superpowers/specs/2026-12-08-vigia-escritura-design.md`.
- 22/12/2026: CIB do imóvel no R2 e modo `regular` ("Meu imóvel está regular?", R$ 59 + cartório,
  vendido pela OficialData e pela Ficha). Campos opcionais `cib` (código) ou `cib_inscricao` (sem
  ela, vale a inscrição do IPTU), na cidade da matrícula; no `regular`, um dos dois é obrigatório. O
  `cib_imovel` roda em lote próprio (`composicao.cib_lotes`) em todos os modos menos o vigia, sem
  mudar o preço. `ConferenciaCib` compara o cadastro da prefeitura com a matrícula lida: CIB ativo,
  endereço, área construída (privativa em unidade, tolerância de 5 m² ou 5%) e tipo; cada diferença
  vira gatilho amarelo com onde ir e o que levar, e matrícula só com terreno contra CIB com
  construção vira "construção sem averbar". O `regular` não consulta certidão de pessoa: o dono só
  é conferido com a matrícula. A leitura grava o esquema 3 (área do terreno, área construída
  vigente e tipo); só o `regular` relê leitura antiga, os outros modos a usam como está.
  `achados.cib` e `achados.conferencia_cib` saem na API. PDF com a seção "CIB do imóvel e
  matrícula" nos dois canais.
- 22/12/2026: prova real da cível do TJDFT para CPF aprovada (R$ 0); o **DF** acende no Kit da
  escritura. O TJDFT passou a exigir ALTCHA no passo 1, resolvido no provider
  (`docs/provedores/tjdft/smokes.md`).
- 20/12/2026: Kit da escritura acende **MT** com as cíveis de 1º e 2º grau do SEC do TJMT (CPF e
  nascimento, R$ 0,01 de captcha cada) e deixa o **DF** pronto com a cível do NUCER para CPF (nome
  conferido pelo tribunal, R$ 0): o DF acende quando a PF entrar em `advocacia.fontes_pf_liberadas`,
  depois da prova real (`docs/provedores/tjdft/smokes.md`). Mapa próprio do Kit em
  `relatorios.imovel.escritura.civel`, somado em `ComposicaoImovel::civelEscritura`; `relatorios.tj.*`
  não muda, e `relatorios.tj_certidoes_so_pj` mantém a cível do TJDFT só para CNPJ no R1, no Posso
  comprar?, no R4 e na cível avulsa de pessoa. O TJMT que não emite a negativa online (constam
  processos) entra na pasta como não emitida, com onde pedir, e o bloco é compensado.
- 15/12/2026: o PDF vendido pela Ficha virou laudo (`_laudo-imovel`, `LaudoImovel`, `LaudoMatricula`), e a lista `CHECKLIST` foi corrigida conforme a lei, nos dois canais. `processos[]` ganha `valor` (só para o PDF; a API não muda). Detalhe no Log de `docs/produtos/ficha-do-imovel.md`.
- 14/12/2026: Posso comprar? consulta o co-dono e o cônjuge que a leitura acha na matrícula (até 3 pessoas a mais, incluídas no R$ 129; o R$ 29 por vendedor extra saiu do modo `compra` e ficou no kit) e lê o processo de cada ônus judicial pelo número, sem monitorar. Leitura do acervo do esquema antigo é relida sem cobrar.
- 08/12/2026: modo `vigia` (Vigia até a escritura, vendido pela Ficha): R$ 49 + R$ 19 por vendedor extra + a matrícula do início e a da véspera; base no pipeline do R2, rodadas semanais de processos e protestos, véspera com matrícula comparada pelos atos e PDF final. Contrato em `docs/plataforma/api/relatorios.md`.
- 07/12/2026: modo `escritura` (Kit da escritura, vendido pela Ficha do Imóvel): R$ 99 + R$ 29 por
  vendedor extra + inteiro teor (sem acervo), certidões do vendedor (cível do TJ, Justiça Federal, CNDT,
  protestos) abertas no início, espera do cartório até 72 h, leitura por IA só para conferir vendedor ×
  proprietário, PDF próprio (`MontarRelatorioEscritura`, capa-checklist + anexos sem requerente). Mapa
  de UFs em `ComposicaoImovel::mapaEscritura`. Contrato na API: docs/plataforma/api/relatorios.md.
- 28/11/2026: certidão de IPTU no R2. Campos opcionais de cidade (lista das abertas) e inscrição;
  sem acréscimo no preço; lote da prefeitura com a `cnd_imovel_municipal`; PDF anexo; débito ou
  recusa por débito e inscrição não encontrada pintam amarelo; o item do checklist sai só com
  Negativa (corrige: antes saía com qualquer bloco de SP, que não emite IPTU).

- 2026-10-08 — spec criada (leitura da matrícula como base; preço R$ 129 + emolumento).
- 2026-10-08 — Construído e no ar só para admin (`RELATORIOS_IMOVEL_LIBERADO_PARA=admin`). Peças:
  `PedidoRelatorioImovel` (orçamento, abertura, cotação do emolumento, bloqueio de duplicata e
  1º depósito antes do débito, estorno parcial), `ExecutarRelatorioImovel` (Matrícula → Leitura →
  Vendedores e prefeitura → Montagem; ligado em `GerarRelatorioJob::ESTRATEGIAS`, que agora deixa o
  `imovel` rodar também a etapa de identificação), `ComposicaoImovel`, `ConferenciaVendedor`,
  `SemaforoImovel`, `PrecoRelatorioImovel`, `MontarRelatorioImovel` + `reports/relatorio/imovel`
  (matrícula anexada por `AnexosPdf`), `LeituraRelatorio::porRegraImovel()` (texto da IA com
  "livre" é descartado), `RelatorioImovelController` + rotas `app.relatorios.imovel.{orcamento,store}`,
  card e formulário em `autenticado/relatorios/_imovel.blade.php` (incluído no index). 32 testes em
  `tests/Feature/Relatorios/RelatorioImovelTest.php`; suíte de relatórios + cartório 222 verdes.
- 2026-10-08 — Decisões de execução: (1) conferência por nome mantém as preposições — tirá-las
  faria "JOSE DA SILVA" = "JOSE SILVA", contra o teste do §9; (2) processos do vendedor rodam
  sempre, como no R4 (o R1 só roda onde a certidão não sai negativa); (3) vendedor PF sem etapa de
  identificação: a tela aceita nascimento opcional, e fonte que exige a data e não a tem sai como
  "não consultada"; (4) lotes lidos por pessoa (`composicao.pessoas[].lotes`), porque
  `dadosDosLotes()` soma por chave de fonte; (5) cartório informado pelo número do ofício.
- Pendente: smoke real (§10) — um pedido com matrícula do acervo debita R$ 129 do saldo do admin e
  chama as fontes pagas do vendedor; o pedido com matrícula nova paga emolumento. Nenhum dos dois
  foi feito sem autorização. Medir duração por etapa quando rodar.

- 2026-10-11 — Proteção contra estorno por atraso, reconciliação do pagamento e devolução idempotente da parte do serviço; desconto da escada, custo desconhecido bloqueado e avisos antes da compra. Suíte de 212 testes/884 asserções e Pint aprovados, sem emissão paga; revisão visual desktop/mobile claro/escuro com dados simulados.

- 2026-10-11 — Contrato atualizado para compensação por bloco prometido ausente, reserva única por PDF, reconciliação local e retenção aprovada; regras compartilhadas e evidências em [Relatórios](README.md#salvaguardas-em-implementação--11102026). Sem nova chamada paga. Decisão sobre reserva provisória de R$ 1 ainda pendente.

- 2026-12-01 — Modo `anunciar` ("Pronto para anunciar", vendido pela Ficha do Imóvel): R$ 59 + cartório, dono só com processos, sem donos anteriores, PDF e checklist próprios. Padrão segue `compra`; a guarda de pedido aberto compara também o modo.
- 2026-11-26 — Vendedor PF ganha CND estadual, Justiça Federal criminal e CEAT do TRT (pedido do Felipe ao responder lead imobiliário do ES). Sem preço novo; R2 segue sem nenhum pedido real em produção.
- 2026-11-26 — Fonte `cnd_imovel_municipal` (certidão do imóvel no Tributos Web, Vila Velha e Cariacica) criada desligada; ligação ao R2 pendente da primeira emissão real.
