---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [incra, sigef, rpa, parcelas]
---

# INCRA/SIGEF — contrato próprio

Origem: `https://sigef.incra.gov.br/consultar/parcelas/`. Chaves de produto
`sigef_parcelas` e `sigef_detalhes_parcela`; implementação em [SIGEF RPA](sigef-parcelas.md).
A consulta na origem é gratuita; classificação hCaptcha é custo nosso, não revenda.

## Detalhes próprios — homologados e ativos (2026-10-07)

- [x] Aviso de tempo próprio por fonte/provider parametrizado a partir do ledger: parcelas9–16s sem imagens; ficha~2s com pesquisa recente ou30–89s com pesquisa/captcha. Não é prazo garantido nem inclui fila.

- [x] Lote842 novo: duas fontes entregues no alvo positivo, PDFs privados arquivados; card com campos completos, custo do captcha e preço de venda separados no admin.

- [x] Lote 841: jobs de alvos diferentes aguardam a mesma sessão no Laravel,
  em vez de falhar imediatamente por concorrência no broker; teste sem chamada paga.
- [x] Ficha nova real aberta após pesquisa por Código da Parcela; UUID, quatro seções,
  campos e PDF conferidos. Fixtures sanitizadas em `tests/Fixtures/Sigef/detalhes-*`.
- [x] Provider/DTO/parser/rota próprios, gate independente, testes e delta instalado.
- [x] Job com resposta simulada arquiva PDF e enriquece patrimônio sem outra fonte.
- [x] Job real, PDF novo arquivado e patrimônio persistido: pedido
  `ac3a8b35-bc0b-409c-a6ed-51ab81802ee2`, 9 assertions; ativação global conferida.

`CONSULTAS_SIGEF_DETALHES_PROVIDER=rpa_sigef_detalhes` e
`RPA_SIGEF_DETALHES_HABILITADO=true` efetivos no app, três workers e scheduler:
provider próprio, pronta=true e custo de revenda0. Config limpo, filas recarregadas
graciosamente e processos novos dos três workers conferidos. Nenhum fallback
implícito. Seleção/gate de parcelas independente e ativa. Captcha intermitente
continua podendo encerrar tentativa sem cobrança; não prometer sucesso garantido.

`POST /sigef/parcelas/detalhes` recebe exclusivamente `{codigo_parcela}` UUID,
com Bearer `RPA_TOKEN`. Broker e atendente usam a mesma fila, lock, heartbeat,
cancelamento e deadline170s; envelope anterior `documento/pagina` preservado.
Só o nó dedicado foi recriado (imagem `rpa-sigef-20261007-detalhes`); o atendente
foi atualizado ocioso por `sigef-atendente.sh atualizar`, sem reiniciar Chrome/rpa-1.

Pesquisa recente com link exato permite abrir a ficha sem novo captcha. Quando
não permite, campo pelo label/htmlFor, captcha oficial e submit original. Monitor
CDP usa corpo durável: HTTP200 vazio prova validação; corpo perdido é desconhecido.
A ficha exige URL e código idênticos e as quatro seções homologadas:
`Informações da parcela`, `Informações da Área Georreferenciada`,
`Identificação do(a) detentor(a)` e `Informações de Registro`.

DTO `SigefDetalhesResultadoV1` rejeita blocos vazios/incompletos, UUID divergente,
matrícula com sufixo de descoberta e PDF fora de `rpa/sigef/`. Preserva responsável,
RT, código SNCR com zeros, cartório, município/UF, matrícula limpa, CNS, natureza,
situação e máscaras de detentores. CNS é adaptado para `registro.cnd` no envelope
legado. Registro confirmado mantém true/false/null; não promove titularidade.
Vértices/limites não entram no JSON principal. Ausência exige mensagem explícita
após pesquisa validada; login/F5/captcha são falhas sem cobrança.

PDF da página oficial: corpo11pt, tabelas10pt e apoio9pt, mapeado por `arquivo_rpa`
e `arquivoDoRpa()` para arquivamento privado pelo job. Comprovante da homologação
inicial em `storage/app/arquivo-assets-20261015/historico-referencia/referencias/sigef/detalhes-20261007/ficha-real.pdf`.
Job completo novo em `job-real.json`/`job-real.pdf` no mesmo diretório privado;
PDF A4 de quatro páginas, legibilidade revisada. Runner temporário montou apenas
o subdiretório RPA em leitura, banco de testes/arquivo privado isolados, transação
revertida e runner removido; nenhum resultado de cliente em produção foi criado.

Validação: 51 testes PHP/260 assertions e Pint; smoke real9 assertions;
28 testes Node. Suítes ampliadas tiveram quatro falhas fora do SIGEF (expectativas
do catálogo/sidebar em ConsultaAvulsaFontes e preços de crf_fgts em
AcordoComercialTest), registradas sem alterar UI ou regras dessas fontes.

Custo de origem e de revenda do provider próprio: R$0; captcha medido em USD no
[ledger](sigef-smokes.md), sem converter ou repassar como compra InfoSimples. Custo
operacional completo em reais ainda não homologado. `CustoFonte` resolve pelo
provider selecionado; R$0,30 histórico da revenda continua para rollback explícito.
Preço público e exceções de acordos continuam no catálogo vigente, também na API.
Não alterar preço público só porque a origem é gratuita.

O mapeamento abaixo descreve o estado anterior à implementação; este bloco é o
estado atual. Pendência paga e teto de cada execução ficam no ledger.

### Incidente do lote 841 — 2026-10-07

As quatro execuções SIGEF falharam, com cobrança R$0. No CNPJ positivo, pedido
`a8521843-3f13-427e-adf3-0ba3cc17ec3f` esgotou quatro classificações sem token
(`CAPTCHA_NAO_RESOLVIDO`); detalhes `f3353fa1-3a5c-49b9-b8af-42403bfc64fe`
terminou `CLASSIFICADOR_RECUSOU` após `ERROR_CAPTCHA_UNSOLVABLE`. Nenhuma
validação oficial, resultado ou PDF novo entregue nessas tentativas. As duas
chamadas do segundo alvo duraram 5/4ms enquanto a primeira ocupava o broker;
não geraram pedidos no atendente. Pelo fluxo verificado, foram recusas de
concorrência (`SIGEF_OCUPADO`), não consultas negativas.

Correção: `ProcessarConsultaJob` com fonte própria SIGEF reserva lock compartilhado
`rpa:sigef:sessao` antes do handle. Quem chega durante outra execução volta à fila
após30s; deadline fixo serializado usa a janela do lote, três exceções reais são
o teto e o lock expira após timeout do job+60s. Contador por UUID do job distingue
execuções de simples espera, preservando as guardas de pedidos não idempotentes
e replay. Fontes sem SIGEF próprio mantêm três tentativas e o middleware anterior.
Mutex/deadline/cancelamento/heartbeat do broker continuam como segunda proteção;
smokes diretos concorrentes ainda recebem409. Captcha continua intermitente.

Teste de lote: usar CNPJ positivo com o UUID pertencente a ele para as duas fontes.
O CNPJ negativo mede apenas parcelas por titular: não reutilizar nele o UUID
positivo, pois detalhes consulta uma parcela e não verifica a relação com esse CNPJ.
Lote841 preservado; diagnóstico e testes não repetiram consultas pagas.

Validação do delta:41 testes/201 assertions, Pint e diff check; smoke pago
opt-in pulado. Suíte ampliada:35 passaram, um teste de chave de progresso
(`ProcessarConsultaJobTest:402`) falhou também com cópia temporária do job
anterior a este delta, confirmando falha preexistente fora do SIGEF. Nenhum
arquivo de produção foi substituído para essa comparação. Os três workers
foram recarregados graciosamente e novos PIDs conferidos; todos mantêm cache
database e gates próprios ativos. Atendente PID881601 permaneceu o mesmo,
ocioso após7 atendimentos. Não houve revalidação paga da origem nesta correção.

### Lote 842, apresentação e preços — 2026-10-07

Resultado1786, CNPJ **14.972.350/0001-24**: as duas fontes próprias entregaram
respostas novas. Parcelas:94 totais/10 páginas; detalhes:UUID
`dca4a53a-236c-439e-aaa6-d2bb66a5e179`. PDFs privados existem, respectivamente
415201 e405634 bytes. Pedidos e horários novos no [ledger](sigef-smokes.md).
Pesquisa recente permitiu abrir a ficha diretamente; nenhum pedido deste lote
criou tarefa paga no 2Captcha. Isso comprova esta execução, não estabilidade geral.

`ResultadoDetalhePresenter::blocoSigefDetalhes` exibe área em hectares, UUID,
situação da parcela, matrícula limpa, registro não confirmado, cartório/CNS,
município/UF, natureza, SNCR com zeros, entrada, responsável técnico e detentores
mascarados. Também preserva o comprovante. O verde indica entrega da fonte:
certificação não comprova propriedade nem vínculo com o CPF/CNPJ do lote.
Os dados já salvos são apresentados sem reconsultar nem alterar o patrimônio.
Dúvida do usuário em07/10: positiva no SIGEF significa parcela/ficha encontrada,
não pendência jurídica; manter o verde de entrega e a situação registral por
extenso, sem aplicar a semântica de certidão positiva.

Preço público padrão vigente: **R$2,99 por fonte**, sujeito a plano/acordo e
override administrativo. **Base comercial ao custo: R$0**, resolvida pelo
provider próprio; não é custo operacional total. Referência medida:
**USD0.006 por tarefa concluída de captcha**, até quatro tarefas por tentativa
(**USD0.024** de referência); consultas sem tarefa paga podem custar USD0.
Falhas também consomem tarefas e recusas podem ter custo não informado.
Não converter para reais sem medição, nem usar R$0,30 da antiga revenda como custo
atual. Admin → Fontes → abrir cada SIGEF informa provider, origem gratuita,
referência USD, data e base ao custo separadamente do preço editável.
Config de referência: `sigef.custo_captcha`; regras comerciais/API preservadas.
A oferta de páginas mantém limites/regras existentes; corrigido apenas o número
de registros por página para10, conforme relação própria medida (não uma parcela).
Validação deste delta:78 testes PHP/432 assertions e Pint; smoke pago opt-in
pulado. Prévia Blade com dados reais, sem chamadas externas, revisada em1440,390
e320px, claro/escuro: Inter, campos legíveis, sem overflow, alternância e controles
conferidos. Config aplicado no app, três workers e scheduler; providers/gates,
preço público2,99, base0 e captchaUSD0.006 conferidos em todos. Workers
recarregados graciosamente (PIDs3508171/3508328/3508332,04:06:40 local);
atendente originalPID881601 preservado,10 atendimentos/ocioso.

## Tempo observado e aviso na tela — 2026-10-07

`consultas.tempos_fontes.{chave}.{provider}` guarda data, condições, duração e
número de amostras; `aviso` pode ser sobrescrito por `SIGEF_PARCELAS_AVISO_TEMPO`
ou `SIGEF_DETALHES_AVISO_TEMPO`. O job escolhe pelo provider efetivo antes da
chamada. O aviso legado de1–2min permanece apenas para a seleção de revenda.

- Parcelas sem classificação de imagens:9,4s e15,2s (dois pedidos do lote842),
  aviso arredondado9–16s. O positivo mediu15,151s; a referência anterior17s era
  aproximação incorreta, corrigida pela leitura dos timestamps.
- Detalhes com pesquisa recente:1,786s, uma amostra; aviso cerca de2s.
- Detalhes com pesquisa/captcha concluídos:30,320s/55,372s/88,513s, três amostras;
  aviso30–89s. Falhas observadas até147,030s não entram como sucesso esperado.

Tempos são do atendente, incluem a captura do PDF, excluem fila Laravel e
arquivamento posterior; amostra pequena, sem p50/p95 ou garantia. Captcha/fila
podem aumentar a duração. HTTP continua180s, broker170s e janela serial do lote
preservados: ajustar aviso não altera os limites, cobrança, sessão ou PDF.
Validação:18 testes/144 assertions (17 SIGEF +1 fallback legado), Pint; smoke pago
pulado. Aviso revisado no componente isolado em desktop1440px/celular390px,
claro/escuro; emissão anterior à chamada testada no backend. Tela completa de
carregamento está sendo alterada por outro agente, não foi modificada nem
homologada por esta tarefa. Nenhuma chamada externa.

## Contrato medido

- F5 TSPD exige Chrome honesto. A sessão existente abre o formulário depois do
  botão oficial “Entrar” e do handshake SSO, sem pedir interação humana nesta rodada.
- O aviso de certificado PJ restringe o perfil, mas **não impede esta consulta**.
- Campo do alvo localizado pelo rótulo `CPF/CNPJ do(a) Detentor(a)`, nunca pelo name.
- hCaptcha normal/checkbox, sitekey `9954f5b6-4250-4e52-aaee-5628161a5776`.
  **Rolar o iframe até a área visível antes do clique**. Ler texto de iframe escondido
  não prova erro: “tente novamente” existe mesmo no DOM inicial.
- Após token na própria aba, clicar “Pesquisar”: o handler POSTa
  `/recaptcha/validacao` com `h-captcha-response` e `X-CSRFToken`; somente no
  sucesso submete o formulário. Não enviar por cliente HTTP externo.
- Sem marcador de relação ou de ausência explícita, devolver falha sem cobrança.
  Nunca tratar login, F5, captcha ou relação ilegível como negativa.

## Estado

- [x] Corrigir rejeição de canvas com instrução “Selecione…” e distinguir desafio não carregado de formato não suportado; 20 testes Node 22 passaram.
- [x] Corrigir deslocamento do popup durante captura: não expandir viewport, conferir estabilidade do recorte e reler posição antes de cada clique; ignorar referência opcional invisível (largura/altura zero).
- [ ] Estabilizar resolução completa do captcha: o solucionador ainda pode devolver `ERROR_CAPTCHA_UNSOLVABLE`, sem resultado SIGEF e sem cobrança ao cliente.
- [x] SSO existente reutilizado sem humano; formulário e grade nove imagens medidos.
- [x] Relação positiva (94 totais, páginas 1/2) e negativa próprias medidas; provider, nó delta e atendente ativos.

## Log

- 2026-12-15: sessão vencida e captcha recusado ou sem solução viram `retry` (as 2 repetições do job; a próxima já acha a sessão relogada) e o SIGEF fica fora da pendência (`consultas.saude.sem_pendencia`), porque cada reteste custa captcha. Pior caso cerca de R$ 0,54, abaixo do menor preço com desconto.
- 2026-12-15: "sem solução" do classificador pede outro desafio dentro do teto de rodadas, em vez de encerrar a consulta na 1ª. Relogin sob demanda conferido em produção. [Ledger](sigef-smokes.md).
- 2026-10-15 — Lotes 925/926 (12/10) e 943 (14/10, user 628) falharam com `SESSAO_EXPIRADA` no ledger do atendente: o login SIGEF usa o SSO gov.br do Chrome confiável `tjsp-eproc-processos`, e o keep-alive `govbr-manter` ficou parado de 09/10 ~12h UTC até 15/10 04:09 UTC (sem medições no `medicoes.jsonl`). SIGEF não está entre os alvos do keep-alive; depende da sessão gov.br mantida pelas juntas. R$ 2,99 estornado no 943. Após o relogin, sonda gratuita só do passo SSO (home → Entrar → volta com `/consultar/parcelas`) passou em 11 s, sem formulário nem captcha. O provider grava só a mensagem genérica; o código do robô fica apenas no `smokes.jsonl`.

- 2026-10-07 — Tempo de parcelas/ficha parametrizado pelo provider próprio e condições medidas; aviso antes da chamada, fallback legado preservado, revisão isolada do aviso nos dois temas e memória atualizada, preservando o layout em edição por outro agente.

- 2026-10-07 — Lote842 confirmado com respostas/PDFs novos e sem tarefa paga; ficha completa no card e custo variável separado do preço no admin. Memória e catálogo atualizados; revisão visual claro/escuro desktop/celular.

- 2026-10-07 — Lote841 diagnosticado: captcha no alvo positivo e concorrência no segundo, R$0 cobrado; espera compartilhada no job corrigida e testada sem chamadas pagas. Resolução do captcha permanece pendente.

- 2026-10-07 — Detalhes próprios homologados e ativados após job novo/PDF/patrimônio reais; 51 PHP, 28 Node e Pint. Config conferido no app, três workers e scheduler; Chrome e parcelas preservados, sem fallback. Captcha continua intermitente.

- 2026-10-06 — Versão corrigida implantada no atendente, 20 testes aprovados. Último reteste `25c90266-c6e5-45a8-811b-44020afe0abb` terminou em `ERROR_CAPTCHA_UNSOLVABLE` do solucionador; entrega completa ainda não revalidada. Lote 835 preservado, sem cobrança, sem substituir histórico por evidência antiga.

- 2026-10-06 — Retestes descobriram deslocamento do popup por captura além do viewport, referência invisível de largura zero e aba oculta por outro atendente (focus emulation não basta). Captura estável sem expansão, referência opcional visível e bringToFront antes de cada captura/clique; recuperação gratuita limitada do widget antes da primeira classificação. 20 testes Node 22 passaram.

- 2026-10-06 — Canvas de seleção reconhecido por `tipoDesafio`; geometria validada e gestos não implementados recusados antes do gasto. F5 na abertura do formulário permite uma única reabertura gratuita, sem retry pago. Atendente atualizado sem reiniciar Chrome; 17 testes passaram no Node 22. Contrato CoordinatesTask conferido na [documentação oficial](https://2captcha.com/api-docs/coordinates), incluindo referência `imgInstructions`; resultados das validações no ledger.

- 2026-10-06 — Diagnóstico do lote 835/result1778: ledger do atendente registra formulário pronto às 19:22:36 UTC, checkbox às 19:22:39 e `DESAFIO_NAO_SUPORTADO` às 19:22:59. Não houve tarefa de classificação enviada nessa execução. O driver não encontrou desafio compatível no prazo; o log não distingue formato não implementado de falha de detecção/carregamento do iframe. Cadastro entregue não comprova entrega SIGEF; lote cobrado R$ 0,00. Nenhuma reconsulta realizada nesta auditoria.
- 2026-10-05 — formulário recuperado por SSO existente, grade hCaptcha acessível;
  primeiro smoke de classificação preparado no ledger antes do gasto.

## Implementação em homologação

`CONSULTAS_SIGEF_PARCELAS_PROVIDER` escolhe `infosimples` (padrão) ou
`rpa_sigef_parcelas`; `RPA_SIGEF_HABILITADO` começa false. Seleção própria
sem habilitação é indisponível, nunca revenda implícita. `RPA_SIGEF_BASE_URL`
aponta exclusivamente ao nó dedicado (`http://rpa-sigef:3000`); timeout 180 s.
POST `/sigef/parcelas/consultar` recebe `documento` só dígitos e `pagina` inteiro
1..5, header `Authorization: Bearer RPA_TOKEN`. Não recebe login/cookie gov.br.

Servidor delta autentica e enfileira pedido com deadline no volume compartilhado.
Respostas aceitas pelo DTO exigem `estado=SUCESSO|VAZIO`, alvo e página conferidos,
`total_registros`, `total_paginas`, `parcelas` coerentes e `arquivo` PDF relativo
a `rpa/sigef/`. Falha/timeout sem resultado comprovado não é cobrado.
Nó delta e atendente implantados. GET F5 corrigido preservando submit original e aguardando novo documento no retorno SSO.

- 2026-10-05 — Seleção/gate, DTO e broker testados, sem ativação; custo conhecido
  USD 0.084 no ledger, uma tarefa recusada sem custo informado; relação própria pendente.

## Ativação — 2026-10-06

Usuário pediu troca: parcelas seleciona `rpa_sigef_parcelas`, habilitado, nó delta
`rpa-sigef-20261006-a` implantado, atendente ativo, negativa própria pelo Laravel
com PDF e positiva de 94 parcelas pelo Chrome. Detalhes da parcela continua
InfoSimples. Testes: 32 PHP, 14 Node; fixtures próprias positivas/negativa.

- 2026-10-06 — Corrigidos SSO/F5, parser de total global, atendente, comprovante e
  classificação na aba; instruções de teste e operação no documento RPA.

## Mapeamento — detalhes da parcela (2026-10-07)

Escopo solicitado: preparar a integração própria de `sigef_detalhes_parcela`;
nenhuma alteração de implementação, ativação ou chamada paga nesta etapa.
O usuário confirmou que a consulta própria `sigef_parcelas` funcionou no teste
manual posterior às correções; confirmação do usuário, não nova auditoria de lote.

### Evidência gratuita na origem

A fixture existente `tests/Fixtures/Sigef/positiva-pagina1.json` contém links no
formato `/geo/parcela/detalhe/{uuid}/`. Em 2026-10-07, abrir um desses links numa
aba temporária da sessão Chrome existente redirecionou para `/consultar/parcelas`
com aviso: “Para voltar a consultar é necessário um novo preenchimento do CAPTCHA.”
O formulário exibiu o rótulo **Código da Parcela** e iframe de captcha. Aba temporária
fechada, Chrome/sessão preservados; nenhuma classificação paga ou InfoSimples.
Isso prova que GET direto isolado não basta nessa condição, não que todas as fichas
exijam um captcha novo quando a pesquisa acabou de ser realizada.

### Fluxo proposto, a confirmar antes de implementar o parser

1. Reutilizar SSO, Chrome e serialização existentes do SIGEF.
2. Pesquisar pelo **Código da Parcela**, localizando input pelo `label/htmlFor`,
   nunca por `name` embaralhado pelo F5; limpar filtros de detentor incompatíveis.
3. Resolver captcha dentro da aba e preservar POST `/recaptcha/validacao` e submit
   original do portal. Em sessão com pesquisa recente, medir primeiro se o link
   de detalhe já abre, sem repetir captcha desnecessariamente.
4. Abrir somente link oficial de detalhe cujo UUID corresponda ao pedido, na mesma
   sessão; confirmar URL e código exibido. Não adivinhar endpoints ou selecionar
   a primeira linha sem conferir identidade.
5. Medir HTML/labels da ficha, o acesso a cada seção e eventual proteção adicional.
   Capturar fixture sanitizada e PDF; contrato HTML do detalhe ainda não foi lido.
   Ausência exige mensagem explícita; login/F5/captcha/HTML incompleto são falhas.

### Contrato existente que deve sobreviver

`app/Services/Consultas/Fontes/Advocacia/SigefDetalhesParcelaFonte.php` ainda herda
`FonteGovBrInfoSimples`, sem seleção de provider próprio. Entrada interna
`parcela_codigo` ou `codigo_parcela`; revenda recebe somente `codigo_parcela`
mais credencial de sistema. Validar UUID no novo caminho antes da consulta.
Não enviar CPF/CNPJ do alvo ou credenciais GOV.BR ao broker próprio.

A normalização consome `informacoes_parcela`, `registro`, `area_georreferenciada`
e `identificacao_detentor`, conforme contrato da revenda (não confundir com DOM).
Preservar código, denominação, área, situação da parcela, data de entrada,
responsável técnico, cartório, município, UF, matrícula limpa, CNS, situação do
registro, natureza, SNCR e detentores. Compatibilidade da revenda tem a grafia
`registro.cnd` para CNS. Adaptar isso no DTO, não inventar rótulo do portal.
`registro_confirmado` mantém true/false/null; matrícula viaja com ressalva do
registro. Não inferir UF, não remover máscaras de documentos nem promover
confiança patrimonial. Vértices/limites permanecem fora do JSON principal.
O normalizador atual considera blocos vazios negativa; por isso o DTO próprio
precisa rejeitar página incompleta ANTES de chegar à normalização.

### Pontos de implementação (proposta, ainda não existentes)

- Config/gate independentes para detalhes em `config/sigef.php`; seleção explícita,
  sem mudar flags de parcelas e sem fallback pago implícito.
- Provider próprio e DTO versionado para detalhes; registrar `ProviderResolver`.
  Manter chave comercial `sigef_detalhes_parcela` e slug já usados pelo produto.
- Método em `RpaClient`; rota proposta `POST /sigef/parcelas/detalhes` no nó delta,
  corpo `{codigo_parcela}`. `baseUrlDe` já roteia todo `/sigef/` para o nó dedicado.
- Broker/atendente hoje só aceitam documento+página. Evoluir envelope com operação
  e validação por tipo, mantendo compatibilidade com pedidos de parcelas, lock,
  heartbeat, cancelamento e deadline. Usar a MESMA fila/sessão serializada.
- Parser de ficha independente; compartilhar apenas sessão/captcha/transporte.
  Reusar `desafio.mjs`: instruções de seleção, captura sem expansão do viewport,
  posição atual por clique, referência invisível ignorada e aba trazida à frente.
- PDF relativo `rpa/sigef/`, legível pelo Laravel; mapear `arquivo_rpa` e expor
  `arquivoDoRpa()` na fonte, como em `SigefParcelasFonte`, para o job arquivar.
- Revisar custo efetivo por provider (`CustoFonte`, catálogo plataforma/API/acordos).
  Não confundir custo operacional do captcha com custo de revenda ou preço público.
- Consumidores já existentes: `PatrimonioService`, `OfertasPatrimonio`,
  `ResultadoDetalhePresenter`, `config/advocacia.php` e transporte `dados_pf`.
  Preservar aprofundamento SIGEF → detalhes → matrícula sem comprar matrícula
  nem acionar outra fonte na homologação.

### Validação e publicação

- [x] Mapear código, consumidores e link real; recon gratuito do gate na origem.
- [x] Homologar DOM de ficha real, identidade, campos e comprovante.
- [x] Implementar DTO/provider/parser/rota/envelope sem regressão em parcelas.
- [x] Testar erro sem cobrança, UUID inválido/divergente, ausência explícita,
  registro confirmado/não confirmado/ausente, deadline/cancelamento, PDF e
  persistência patrimonial. Regressões existentes: `FonteGovBrTest`,
  `ConsultaAvulsaFontesTest`, `BuscaDeBensTest`, `SigefParcelasResultadoTest`
  e `docker/rpa/src/sigef/*.test.mjs`.
- [x] Implantar delta apenas do nó SIGEF e atualizar atendente ocioso. Nunca recriar
  `oficialdata-rpa-1` ou fechar Chrome. Atualizar config nos três workers, limpar
  cache e reiniciar filas quando necessário; conferir seleção efetiva.
- [x] Smoke real ponta a ponta e PDF, com preparação/limite/custo no `smokes.md`,
  depois ativação explícita. Não registrar sucesso usando resultado antigo.

- 2026-10-07 — Mapeamento da próxima fonte preparado sem integrar: link de detalhe
  exige novo captcha na sessão testada; contrato normalizado e pontos de extensão
  registrados acima. Sucesso manual de parcelas confirmado pelo usuário.

## Bloqueio por dependência local — 19/10/2026

Vigia alimenta o breaker por chave comercial quando a dependência própria está selecionada. Recuperação exige todos os sinais mapeados e só reabre queda do vigia; decisão manual, falha por voto e revenda preservadas. [Mapa/testes](README.md#sessões-e-processos-bloqueiam-a-venda--19102026), sem nova homologação de consulta/emissão.
