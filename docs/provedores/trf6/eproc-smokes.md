---
status: concluido
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, trf6, smokes]
---

# Evidência operacional — TRF6/eproc

Ledger append-only. Data local 2026-10-05 (execuções após 00h UTC de 2026-10-06).
Sem persistir processo, assinar acompanhamento ou debitar saldo de cliente.
Evidências privadas: `assets-privados/smokes/eproc-expansao-20261005/`.

## 2026-10-05 — Fase 1, medição anterior ao código

| Chamada | Alvo | Resultado | Custo estimado |
|---|---|---|---|
| HTTP pela config herdada e HTTP direto | formulário do 2º | HTTP 200, página F5/TSPD, sem captcha; residencial não respondeu ao formulário | R$ 0 |
| Chrome honesto (spawn + CDP, sem stealth) | formulário | abriu o formulário verdadeiro, imagem e campos padrão | R$ 0 |
| Chrome honesto por CNPJ | INSS `29979036000140` | 1.000 linhas; teto escrito; ficha amostrada 16 eventos 1–16, prazos declarados | 1 imagem, R$ 0,015 |
| HTTP com cookies emprestados durante a sonda | INSS | captcha recusado na primeira tentativa; segunda trouxe 1.000 e 16 eventos | 2 imagens, R$ 0,030 |
| HTTP com cookies emprestados, duas sessões | `60000198920234060000` | **Acesso Bloqueado**, Bot-ID de suporte da origem; cookie não homologa transporte HTTP | 2 imagens, R$ 0,030 |
| Chrome honesto por número | mesmo número | ficha verdadeira e link de todos os eventos; captcha aceito | 1 imagem, R$ 0,015 |

Total desta fase: 6 soluções, **R$ 0,090 estimados**; nenhum extrato conciliado.
Uma tentativa manual reutilizou resposta antiga e devolveu formulário (não gastou solver novo);
não foi tomada como ausência de processo.

## 2026-10-05 — Implementação/homologação com gate só em memória

| Artefato UTC | Alvo | Resultado | Custo |
|---|---|---|---|
| `trf6-2g-processo-004706` | `60000198920234060000` | sucesso, 1 processo, 16 eventos | R$ 0,015 |
| `trf6-2g-documento-004819` | INSS | retorno vazio inválido para homologação: nosso rádio limpava o documento; corrigido e testado | R$ 0,015 |
| `trf6-2g-documento-004946` | INSS | sucesso, 1.000, 16 eventos na amostra | R$ 0,015 |
| `trf6-2g-processo-005026` | número | sucesso, 1 processo, 16 eventos; três HTML reais salvos em fixture | R$ 0,015 |

Total até a ativação: 10 soluções, **R$ 0,150 estimados**.
Suíte final: **56 testes / 265 asserções** no banco próprio (5 testes novos, 51 regressões).
2 testes Node passaram; Pint passou. PIDs dos workers antes → depois:
`516387 → 597649`, `516488 → 597572`, `536158 → 597728`.

## 2026-10-05 — Produção, gate efetivo ligado

Fonte registrada + `ProviderResolver` e config efetiva de produção, sem override de gate/portal;
a sonda reduz apenas max_fichas para 1 e salva os HTML privados.

| Artefato UTC | Alvo | Resultado | Custo |
|---|---|---|---|
| `trf6-2g-processo-005329` | `60000198920234060000` | sucesso, 1 processo, 16 eventos 1–16 | R$ 0,015 |
| `trf6-2g-documento-005519` | INSS `29979036000140` | sucesso, 1.000 processos e 16 eventos na amostra | R$ 0,015 |

Gate efetivo true, `pronta()` true e roteador → `trf6_eproc_segundo_grau` conferidos.
Total da sessão: 12 soluções, **R$ 0,180 estimados**, sem conciliação de extrato.
Nenhuma chamada InfoSimples, nenhuma busca por OAB. Chrome `tjsp-eproc-processos` preservado.


### Conferência posterior de workers (2026-10-06)

Ao integrar o TJTO, nova regressão conjunta passou (65 testes/291 asserções; reforço TJTO 9 testes/30 asserções) e os três workers foram renovados novamente: `1023185/1023141/1023048`. TRF6 2º segue com gate ligado e transporte independente; nenhum restart do rpa-1/Chrome compartilhado.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261005` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261005`.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

## 2026-10-20 — prova gratuita da entrada após recuperação

NavegadorTransporte::requisitar abriu processo_consulta_publica pela fila e Chrome: HTTP200, frmProcessoLista=true, txtNumProcesso=true. Sessão temporária fechada no finally. Sem submissão de alvo, solver, emissão ou cobrança; custoR$0. Não comprova consulta integral nem resolução de desafio.

## 2026-11-01 — revisão histórica do primeiro grau, sem nova chamada

`Trf6EprocProcessosFonte` registra descoberta CNPJ com 61 processos e comparação de ficha
própria com 79 eventos contra revenda com 5. Contrato em [eproc.md](eproc.md), classes/provider
e fixtures locais conferidos. Identificação do controle daquela medição não está no docblock;
não atribuir a ele o INSS usado em 05/10 no segundo grau. Prova histórica sustenta candidato
PJ para relação do primeiro grau, sem herdar teto do segundo, abrangência criminal ou legado.
Para revalidação externa, usar CNPJ público autorizado e registrar alvo/custo/envelope no ledger.
Custo novo R$ 0, sem chamada externa ou validação de disponibilidade atual.

## 2026-11-01 — classificação documental PF do kit

Os dois graus eproc declaram PF e têm provas históricas por CNPJ/número; positivo CPF não localizado nos registros examinados. Herança entre as filhas não homologa automaticamente o outro grau. PJe, legado físico e certidões são recortes independentes.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — sem veredito por CPF: duas corridas em `retry`

`trf6_eproc_processos` não completou em duas tentativas (origem sem resposta), e o 2º grau devolveu
vazio com o mesmo CPF. Nenhuma das duas coisas libera ou condena a fonte para PF. Sem custo
registrado. Repetir quando a origem estiver respondendo.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-09 — porta da API `/v1/consultas/processos-trf6-primeiro-grau`

Smoke da PORTA, não da fonte: autorização do Felipe em 09/11/2026, alvo próprio
(CNPJ 63112970000107, empresa própria da conta 1), token de admin emitido para o smoke e revogado
no fim. Chamadas por `https://api.oficialdata.com.br`, canal `api`.

| protocolo | desfecho | cobrou? |
|---|---|---|
| 1091 | `615` — captcha do eproc não resolvido | **não** (`billable: false`) |
| 1094 | ver abaixo | — |

O `615` é falha do solver, não da porta: o `202` saiu, o protocolo nasceu, o polling fechou com
código classificado e **sem débito**. É o comportamento desejado — origem que não entrega não
cobra. A porta ficou provada em `202 → protocolo → 200 classificado`.

Custo de origem: R$ 0 (o eproc é gratuito). Custo de solver no `615`: a tentativa foi perdida, e é
por isso que ela não vira cobrança ao cliente.

## 2026-11-09 (cont.) — a causa do `615`: F5/Shape no 1º grau, e o 1º grau NUNCA entregou

Diagnóstico pago autorizado pelo Felipe (R$ 0,02, `consulta:conferir-tribunal … --permitir-paga`),
mais sondagem HTTP que não gasta nada.

**O `615` era sintoma.** `GET https://eproc1g.trf6.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
por HTTP simples devolve `200` com **6.245 bytes que não são o formulário**: é o desafio do F5/Shape
(`window["bobcmn"]`, `window["blobfp"]`, `re.security.f5aas.com`, *"Please enable JavaScript to view
the page content"*). Sem formulário não existe `divInfraCaptcha`, então
`EprocProvider::resolverCaptcha()` devolve `null` e a consulta morre em "não foi possível resolver o
código de confirmação".

Comparação no mesmo instante, mesmo caminho, mesmo user-agent:

| portal | bytes | `divInfraCaptcha` | captcha em base64 | `txtInfraCaptcha` |
|---|---|---|---|---|
| TJMG 1º grau | 59.896 | 5 | 2 | 10 |
| **TRF6 1º grau** | **6.245** | **0** | **0** | **0** |

🔴 **E o 1º grau nunca entregou nada:** zero linhas em `provedor_custos` no histórico INTEIRO para
`trf6_eproc_processos`. O 2º grau, que declara `navegador_honesto` desde 2026-10-05 por causa do
mesmo F5, tem 3 chamadas reais (2 `sucesso` em 06/10, 1 `nao_encontrado` em 02/11). A fonte de 1º
grau estava `pronta() = true`, roteada, e devolvendo `retry` para quem a pedisse.

**Conserto aplicado:** `navegador_honesto => true` em `consultas.providers.eproc.portais.trf6.primeiro-grau`,
espelhando a irmã. `config:cache` nos seis contêineres e `docker restart` nos quatro workers, PIDs
conferidos antes e depois.

**Resultado: avançou, mas ainda não entrega.** O desfecho mudou de "não foi possível resolver o
código de confirmação" para **"o eproc não respondeu ao formulário de consulta"** — a borda deixou
de ser o bloqueio, e agora o formulário é que não responde. Próximos candidatos, por ordem: `fixar_no`
(o host pode resolver para vários nós do balanceador, e no TJRJ dois de três respondiam `403` a
tudo) e aquecimento de cookie do F5 antes do POST. Nenhum dos dois medido ainda.

Nenhuma cobrança ao cliente em nenhuma das três corridas (`billable: false` nas três).

## 2026-11-13 — positivo por CPF no eproc de 1º grau; 2º grau ainda sem alvo próprio

`trf6_eproc_processos` (1º grau): **3 autos**, entre eles o mesmo embargos à execução publicado no DJEN
(`6003431-83.2024.4.06.3818`) — o grau passou a atender CPF (os `retry` de 02/11 não voltaram). 47 s,
R$ 0,015. `trf6_eproc_segundo_grau` deu vazio com um CPF de apelação de **numeração herdada do TRF1**
(`1003896-76.2018.4.01.3803`), o que não prova nada; o alvo certo é agravo de numeração própria
(`6…-…4.06.0000`) e espera o `busca_cpf_por_nome`.

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-11-13 — 2º grau: a busca por CPF não acha parte PF confirmada (dois casos)

Dois autos lidos **por número** no `trf6_eproc_segundo_grau`, cada um com a parte PF presente e o
documento mascarado pela própria origem começando pelo prefixo do CPF do alvo — e a busca por esse
CPF respondeu "Nenhum registro encontrado" nos dois:

| Auto | Parte | Prefixo da origem = prefixo do CPF | Busca por CPF |
|---|---|---|---|
| `6017937-04.2026.4.06.0000` (agravo de instrumento, numeração própria) | agravada | sim | vazio |
| `1003896-76.2018.4.01.3803` (apelação/remessa, numeração herdada do TRF1) | apelada | sim | vazio |

O formulário é o padrão do eproc (`rdoTipo=CPF`, `txtCpfCnpj` só dígitos) e o mesmo POST acha PF no
2º grau do TJAC, TJMG e TJRJ. PJ funciona neste grau. Causa não identificada — o registro é de
**limite medido**, não de prova que falta: PF segue fora da varredura neste grau, com o motivo escrito
em `varredura_judicial.pendencias`. O 1º grau do TRF6 acha PF normalmente (seção anterior). Custo das
duas leituras por número e da busca: ~R$ 0,05.

## 2026-12-16: 1º grau reaberto (OK do Felipe, R$ 0,015)

`trf6_eproc_processos` foi a `degradado` às 07:44 no lote 1576, com a VPS sob limite de CPU ("o eproc não
respondeu ao formulário"). Com o limite retirado, CNPJ da casa às 08:54: `nao_encontrado` em 25,8 s, um captcha,
e a fonte voltou a `operacional`.
