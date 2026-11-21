---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, tjmg]
---

# TJMG — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-23 — PJe 1.x por número, 1º grau (gratuito)

- **Operação:** consulta pública `pje-consulta-publica.tjmg.jus.br/pje`, do IP de produção, sem proxy,
  sem captcha (reCaptcha com `if (false)`). Custo de origem e de solver: R$ 0.
- **Achados:** `5000997-28.2026.8.13.0460`, `5001619-10.2026.8.13.0460`, `5001651-15.2026.8.13.0460`
  (Ouro Fino; 1 resultado cada, último ato 19/08, 16/10 e 19/10/2026), `5003496-19.2025.8.13.0460`
  e `5007521-64.2019.8.13.0079` (migrados, trilha congelada em 16/07 e 05/08/2026, com a frase
  "Migrada a tramitação do processo do sistema eletrônico originário para o outro sistema eletrônico").
- **Vazio:** `9999999-99.2026.8.13.0460` → tabela vazia, rótulo sem número, nenhuma mensagem.
- **Ficha:** `5003496-19.2025` com 32 atos (3 páginas), 2 partes no ativo e 7 no passivo; 0,8 s.
- **Evidência:** HTML real em `tests/Fixtures/TjmgPje/` (nomes trocados por fictícios).
- **Limites:** 2º grau do PJe e busca por documento não medidos.

## 2026-10-23 — eproc 1º grau por número de um `5…` migrado (pago, autorizado)

- **Operação:** `eproc/tjmg/primeiro-grau` com `processo = 50034961920258130460`, uma chamada,
  autorizada pelo Felipe antes de marcar o processo como migrado.
- **Resultado:** `sucesso` em 7,3 s, 47 eventos (último 15/10/2026, evento 47). Custo: R$ 0,015 (1 captcha).
- **Consequência:** `5003496-19.2025` (id 11391) e `5007521-64.2019.8.13.0079` (id 11393) marcados
  `extras.migrado_para = eproc` (`migrado_em` 2026-07-06 e 2026-07-24), lidos pelo número no eproc.

## 2026-10-23 — primeira leitura dos `5…` só no PJe (gratuita, sem cobrança ao cliente)

- **Operação:** `VarreduraProcessos::executar` direto nos ids 11403, 11404 e 11405, fora do fluxo de
  cobrança. 3 chamadas, 9 s, R$ 0 de origem, `valor_cobrado` nulo.
- **Resultado:** `sem_novidade` nos três; 37, 32 e 35 atos gravados como histórico (sem alerta);
  últimos atos 19/08, 16/10 e 19/10/2026. Próxima varredura agendada: 27/10/2026.
- **Limite observado:** a ficha do `5001651-15.2026` tem 43 atos e ficaram 35: a gravação guarda só a
  data e junta atos de texto igual no mesmo dia (5 "Expedição de carta via correio" de 21/07). Vale
  para toda a família PJe 1.x; segundo ato igual no mesmo dia não vira alerta.

## 2026-10-25 — conferência local das partes e da localização (sem consulta externa)

- Leitura dos 18 processos TJMG ativos no banco: todos tinham polos; 8 com `ativo/passivo` não eram reconhecidos na lista. Após a correção de `PolosProcesso`, os 18 têm parte ativa/passiva reconhecida. Sem regravação ou reconsulta.
- Ficha com logo TJMG, PJe/eproc, grau, foro/vara e portal do sistema; migração declarada para eproc tem precedência.
- Testes focados de partes/localização e tabela: 16 aprovados/212 asserções em banco exclusivo. Chromium: 24 cenários (TJMG PJe/eproc, TJCE e TRF1 × 1440/390/320 × claro/escuro), contraste mínimo 8,16:1 no bloco novo, foco/hover/alternância, sem overflow/erro JS. HTML sintético e rede interceptada, sem navegação ao tribunal; evidências em `assets-privados/partes-localizacao-20261025/`.
- Custo de origem/solver/cliente: R$ 0. Esta conferência não amplia a homologação judicial.

## 2026-10-27 — marca de migrado apagada pela leitura no eproc (correção de dado, sem consulta externa)

- **Achado:** a varredura de 26/10 08:00 leu o `5003496-19.2025` (id 11391) no eproc e regravou
  `extras` sem `migrado_para`/`migrado_em` (marcados em 23/10, entrada acima). Sem a marca, a varredura
  seguinte (30/10) voltaria ao PJe, de trilha congelada.
- **Correção:** `PersistenciaProcessos` passa a preservar a marca na leitura; teste em
  `TjmgPjeEprocTest`. Marca devolvida à mão no 11391 (`migrado_para = eproc`, `migrado_em = 2026-07-06`,
  só essas duas chaves); roteador conferido em produção: `tjmg_eproc_primeiro_grau`. Workers reciclados
  (PIDs novos conferidos).
- Custo de origem/solver/cliente: R$ 0.

## 2026-11-01 — revisão documental dos dois graus eproc para o kit CNPJ

Provas de 14/09/2026 em `TjmgEprocPrimeiroGrauFonte`, `TjmgEprocSegundoGrauFonte` e
[contrato anterior](../../produtos/monitoramento-processos/eproc-direto.md): CEMIG
`06.981.180/0001-16`, 1.000 registros em cada grau, teto declarado. Fichas amostradas com
64 eventos no primeiro e 135 no segundo; amostras não provam todas as fichas nem todos os
acervos. Código/testes locais conferidos; sem nova consulta ou custo. Candidatos PJ do kit,
excluindo descoberta PJe não migrado/clássico e sem inferência criminal integral.

## 2026-11-01 — revisão RUPE PJ, sem protocolo novo

Base `CertidaoTjmgFonte`, filhas e teste `TjmgCertidaoRpaTest` conferidos. Provas e incidente
de natureza de 27–28/08 em [RUPE](../../verticais/advocacia/certidao-tjmg-rupe.md): pedido
cível 202608270035507109 e criminal 202608280035512616. Veredito/natureza no PDF; comarca
e feitos ativos são limites essenciais. Simulação de RPA não valida sessão ou emissão atual.
Sem novo ato no tribunal, captcha, consulta ou gasto.

## 2026-10-27 — varredura dos três `5…` do PJe e alertas falsos na migração (correção de dado, sem consulta externa)

- **Varredura:** os três pela `tjmg_pje_processos`, sem `sem_resposta`, R$ 0 de origem, R$ 0,40 cada ao
  cliente. `5001651-15.2026` (11405) sem novidade, segue no PJe. `5001619-10.2026` (11404) e
  `5000997-28.2026` (11403) **migraram para o eproc em 24/10**: frase lida, `migrado_para = eproc`,
  `migrado_em = 2026-10-24`. 11403 levou 163 s (os outros, 14 s e 1,8 s); causa não investigada.
- **Achado:** 04:01, a busca por documento no eproc do grupo 11389/11394 trouxe 11403 e 11404 de carona
  (já estavam no eproc); 04:02 e 06:03, a leitura por número os leu no PJe. A ficha de cada sistema
  difere só na escrita (vara com "Juízo da", classe com "[CÍVEL] … (1116)", assunto, polos), e cada
  troca gerou "Mudança de vara" (alta, **e-mail imediato**): 4 e-mails falsos ao dono da conta. O eproc
  reescreve os atos do PJe como "Juntado(a) - … - ID no PJe", e 79 atos de março a outubro entraram como
  novidade (alertas informativos 1505 e 1507, a caminho do digest das 18h).
- **Correção do dado:** os 79 atos com data até a última conhecida antes de 27/10 (44 do 11403 até
  19/08, 35 do 11404 até 16/10) marcados `historica = true`; alertas 1505 e 1507 com `notificado_em`
  preenchido (fora do digest, seguem ativos). Ficaram como novidade só os atos posteriores (4 do eproc e
  5–6 do PJe em cada um).
- **Correção do código:** troca de sistema não gera alteração cadastral, não devolve ato antigo como
  novo e não declara lacuna (`PersistenciaProcessos`, teste em `TjmgPjeEprocTest`). Sem ela, a leitura
  de 28/10 pelo eproc mandaria mais dois "Mudança de vara".
- **Aviso ao cliente:** e-mail ao operador que usa o monitoramento da conta (27/10, texto aprovado pelo
  Felipe): avisos de vara errados e já corrigidos, e o processo do TJMT em segredo de justiça fora da
  consulta pública, com a oferta de estudar acesso por credencial ou retirá-lo do monitoramento.
- Custo de origem/solver/cliente: R$ 0.

## 2026-10-27 — lentidão do PJe às 06:00 (medição gratuita, sem cobrança)

- **Achado:** às 06:00:30 a chamada ao PJe do 11403 levou 162,8 s e a seguinte (17089, mesmo lote),
  90,6 s (`fonte_chamadas` 5140 e 5141). No mesmo intervalo eproc, e-SAJ, DCP e o PJe do TJDFT
  responderam no tempo normal (0,3 a 8 s). No resto do dia o PJe do TJMG levou 1,7 a 20 s.
- **Medição (07:40, R$ 0, direto no provider, sem varredura nem gravação):** a mesma leitura do
  `5000997-28.2026` fez 7 requisições (formulário, busca, ficha e 4 páginas) em 1,8 s, nenhuma acima de
  0,6 s. Egresso direto, sem proxy.
- **Leitura:** o atraso foi do portal naquela janela. Os tempos batem com requisições presas até o
  limite de 60 s (`TJMG_PJE_TIMEOUT`) e repetidas após 3 s e 6 s: 162,8 s ≈ duas esperas de 60 s e o
  resto lento; 90,6 s ≈ uma. Inferência: o provider não registra repetição, então não há como confirmar.
- **Margem:** o lote de 4 levou 271 s, abaixo do teto de 900 s do `VarrerLoteMonitoradoJob`
  (`retry_after` 1000 s, sem reentrega). Com o portal parado de vez, uma leitura pode chegar a ~10 min
  (3 tentativas × 3 repetições × 60 s) e um lote de dois já passaria do teto.
- **Seguimento:** cada queda de conexão passou a ir ao log (`pje.transporte.queda`, com os segundos da
  tentativa e o código cURL; 28 = tempo esgotado). O limite de 60 s fica como está até o log dizer se
  o portal trava (quedas perto de 60 s) ou só demora; baixá-lo sem isso troca leitura lenta por falha.
- Custo de origem/solver/cliente: R$ 0.

## 2026-11-01 — classificação documental PF do kit

Dois graus eproc aceitam PF pelo contrato; positivos CEMIG são PJ. Não localizado positivo CPF nesses graus nos registros examinados. PJe não migrado e sistema clássico são outros acervos, sem inclusão pela prova eproc. Certidão RUPE por comarca não é carteira processual integral.

Referências: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md) e classes eproc por grau. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

RUPE por comarca, somente feitos em andamento. Não inferir comarca vizinha por domicílio. Solicitação é ato não idempotente: retomar protocolo existente, sem reemitir. Homônimo ou divergência não é positiva.

Contrato registra cível PF liberada em 27/08/2026. Não localizar prova criminal PF apenas pela declaração de capacidade das duas naturezas; conferir o PDF específico antes de promover homologação.

Referências: [contrato RUPE](../../verticais/advocacia/certidao-tjmg-rupe.md), `CertidaoTjmgFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — positivo por CPF no eproc de 1º grau, em laço fechado

Supera o registro anterior deste ledger ("não localizado positivo CPF nesses graus"): agora existe.

Alvo escolhido entre as PARTES de processos que já estavam no nosso acervo — parte PF com 8 autos de
Juizado Especial na comarca 0024. O nome foi resolvido em CPF pela nossa própria fonte
`busca_cpf_por_nome`; o bot devolveu três homônimas e a primeira testada deu vazio, o que por si já
mostra que homônimo não se promove por nome. A segunda devolveu **8 de 8**, os mesmos CNJs que o
acervo tinha: 1094920-29, 1094923-81, 1094924-66, 1094931-58, 1094933-28, 1094937-65, 1094939-35 e
1094941-05, todos `2026.8.13.0024`. Prova em laço fechado — a busca por documento reencontrou o que
já havíamos lido por outro caminho, então não é vazio nem é homônimo.

🔴 **O 2º grau continua FORA de PF.** Rodado com o mesmo CPF, devolveu vazio: isso não é prova
nenhuma, nem contra nem a favor, e grau não herda positivo do outro. `tjmg_eproc_segundo_grau`
segue só CNPJ.

Custo: R$ 0,015 por corrida de captcha, três corridas (duas no 1º grau, uma no 2º), em
`provedor_custos` com origem `cli:consulta:conferir-tribunal`. Nenhuma emissão, protocolo ou débito
de cliente. CPF e nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`.
Autorização do Felipe em 02/11/2026 para usar CPF de parte do acervo e o custo de captcha.

## 2026-11-08 — falso alerta legado de partes, processo 17080

- Diagnóstico local: processo `5001619-10.2026.8.13.0460`, conta 1, nomes preservados em `polos` e `extras.partes_documentos`. Evento 1397, detectado em 27/10/2026 às 09:04:51 UTC, comparava `ativo/passivo` do PJe com `embargante/embargado` do eproc. Não prova saída de parte.
- Correção: removido somente o falso evento 1397 após cópia integral em `assets-privados/processo-17080-20261108/alteracao-1397-original.json`; polos e movimentações preservados. Os outros eventos cadastrais não foram alterados nesta rodada. Backup permite restaurar a linha original.
- Exibição: quando há papéis substituídos dos dois lados, mostra os retratos inteiros; não acrescenta `ativo: — · passivo: —`. Entrada/remoção isolada continua no diff. Proteção existente contra alterações entre sistemas confirmada com PJe/eproc e polos do caso.
- Prova: 68 testes/213 asserções (`TjmgPjeEprocTest`, `LinhaDoTempoTest`), Pint, Chromium 1440/390 px × claro/escuro com HTML real e rede interceptada. Capturas no mesmo diretório privado. Não é smoke da origem, nem prova de saúde/completude. Custo novo R$ 0; sem reconsulta, solver ou débito.

## 2026-11-09 — porta da API `/v1/consultas/certidao-tjmg-civel`, com EMISSÃO real

Autorização do Felipe em 09/11/2026. Alvo próprio (CNPJ 63112970000107, empresa própria da conta 1),
token de admin emitido para o smoke e revogado no fim. Chamada por `https://api.oficialdata.com.br`,
canal `api`, `comarca_id = 24` (Belo Horizonte) explícito.

**Protocolo 1093 — `200`, certidão NEGATIVA emitida:**

| campo | valor |
|---|---|
| `numero_solicitacao` (RUPE) | `202611090036452638` |
| `certidao_codigo` | `2611-0916-0022-0021-3270` |
| `emissao_data` / `data_validade` | 2026-11-09 / 2027-02-07 |
| custo de origem | R$ 0 (RUPE é gratuito) |

**Emissão IMEDIATA**, não em 2 dias úteis — confirma a medição de 2026-08-27 e corrige a expectativa
que eu havia escrito na spec (previa fechar em `EM_EMISSAO`).

🔴 **A resposta saiu SEM `documento_url`, e isso é o contrato funcionando.** A chamada não pediu
`documento_oficial`, então o PDF do tribunal não foi arquivado nem cobrado (§3.4 de
`precos-por-faixa-e-protestos.md`). É a primeira prova desse gate numa fonte
`FonteDocumentoOficialDaOrigem` real — até aqui ele só tinha teste.

⚠️ **Lacuna de contrato medida:** `comarca` voltou `null` apesar de `comarca_id = 24` ter sido aceito
e usado (a certidão é por comarca e foi emitida). O cliente não tem como saber, pela resposta, qual
comarca o documento cobre — e isso importa justamente porque a certidão não é estadual. `mensagem`
também voltou `null`. Corrigir na fonte, não na doc.

Nenhuma cobrança ao cliente (`price: 0.0`, conta com a fonte inclusa no plano).

## 2026-11-09 — certidão CRIMINAL PF emitida: o título do PDF, finalmente visto

Ato real autorizado pelo responsável, alvo próprio (CPF do dono), comarca de **Belo Horizonte**
(`comarca_id = 31`), pelo robô próprio (`rpa_tjmg`).

**O que faltava.** Desde 2026-08-27 a fonte criminal existia no código com uma ressalva escrita:
"o título do PDF criminal — de onde sai o veredito — ainda não foi visto". O pedido real daquele dia
foi o CÍVEL. Como o veredito desta família é lido do TÍTULO do documento, abrir a porta antes disso
seria vender um parser nunca exercitado.

**Resultado.** Solicitação **202611090036457575**, liberada em 09/11/2026 às 22:33 (SP), válida até
07/02/2027. Título do PDF:

> CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA

`CertidaoTjmgFonte::normalizar()` leu: `status = Negativa`, `nada_consta`, código de autenticidade
`2611-0922-3311-0204-7786`, `emissao_data = 2026-11-09`, `data_validade = 2027-02-07`,
`comarca = BELO HORIZONTE`. PDF de 15.390 bytes arquivado no volume do RPA.

🔴 **Escopo maior que o da cível, e está na ementa:** a certidão criminal do TJMG cobre **execução
penal** no mesmo documento. Quem vender "certidão criminal" aqui está entregando as duas coisas.

**Medições.** 475 s de ponta a ponta — são três etapas no portal (`tjmg-iniciar` 67 s,
`tjmg-confirmar` 120 s, `tjmg-andamento` até a liberação). **R$ 0,00 de origem**: RUPE não cobra e
não houve captcha, confirmado em `provedor_custos` (nenhuma linha para o ato). É o custo que sustenta
a faixa de R$ 0,33 / R$ 0,19 pela API em vez do piso de fonte sensível.

⚠️ Um aviso não fatal no RPA: `Page.captureScreenshot timed out` na etapa 2, então o comprovante
sintético daquela etapa não foi arquivado. A certidão e o comprovante de andamento saíram normais.

Consequência: `EspecificacaoCertidaoTjmgCriminal::integravel()` virou `true` no mesmo dia.

## 2026-11-11 — seis certidões recusadas DEPOIS do débito, zero protocolo no TJMG (R$ 0,00 de origem)

- **Operação:** nenhuma. É o ponto da entrada: a API da conta 115 (L.M. Corretora) pediu
  `certidao-tjmg-civel`/`criminal` seis vezes (lotes **#1105**, **#1106**, **#1111**, **#1112**,
  **#1113**, **#1114**) para um CPF, e **nada foi protocolado no RUPE**. Custo de origem: R$ 0,00 —
  o robô não rodou.
- **Causa:** a comarca não era decidível (CPF sem município no cadastro e sem `comarca_id` no
  payload) e `aplicavelPara()` recusou dentro do job. A porta da API não faz essa pergunta (ela lê
  `requisitos_alvo`, `FonteRecusaDefinitiva` e `FonteCoberturaAlvo`, e a fonte não declarava
  nenhum), então cada chamada entrou com `202`, debitou R$ 0,33 e fechou inaplicável. O
  `/v1/orcamento` tinha respondido `disponivel: true` um segundo antes, porque lê a mesma matriz.
- **Dinheiro:** os seis débitos foram estornados pelo fechamento do lote (transações 1424, 1428,
  1432, 1434, 1437, 1438). Saldo final do cliente intacto.
- **Conserto:** `CertidaoTjmgFonte` implementa `FonteCoberturaAlvo` e a recusa saiu de graça na
  porta (`602`, `billable: false`, sem lote), com o texto nomeando `comarca_id`; `nome` ganhou
  `obrigatorio_pf`; o card de `nao_aplicavel` repete o `_motivo` em vez de "Não foi possível
  consultar o TJMG agora", que descrevia uma tentativa que nunca houve. Ver
  [aplicabilidade-por-alvo](../../plataforma/camada-consultas/aplicabilidade-por-alvo.md).
- **Limites:** a prova positiva da fonte segue sendo a de 09/11/2026 (solicitação
  `202611090036452638`). Nada foi retestado aqui, e não há smoke pago novo nesta entrada.

## 2026-11-13 — eproc de 2º grau: vazio de amostragem, prova pendente

`tjmg_eproc_segundo_grau` deu vazio com o CPF de parte de apelação publicada pela 16ª Câmara Cível
(`5002322-02.2024.8.13.0624`) — mas o `link` do DJEN aponta para o sistema antigo (`www4.tjmg.jus.br`)
e o número é de PJe de 1º grau: o recurso não está no eproc. Alvo certo: agravo de numeração eproc
(`1…-….8.13.0000`), já colhido no DJEN; espera o `busca_cpf_por_nome`. R$ 0,015.

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-11-13 (madrugada, 2ª tentativa) — positivo por CPF no eproc de 2º grau

Com parte de agravo de numeração eproc (`1922108-36.2026.8.13.0000`, 16ª Câmara Cível) a busca pelo
CPF devolveu **1 auto**: a apelação `4059004-49.2004.8.13.0024` (7ª Câmara Cível), em que o alvo é
**apelado** e o documento que a própria origem mascara começa com o mesmo prefixo do CPF. Identidade
confirmada pela origem; `tjmg_eproc_segundo_grau` passou a atender CPF. O agravo do DJEN não voltou —
não está no eproc de 2º grau, e isso é limite de acervo, não da busca. R$ 0,03 (duas corridas, a 2ª
com `--salvar` para ler as partes).
