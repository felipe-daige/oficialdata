---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

# TJSP — inventário de fontes

**Teste real19/10/2026, posterior ao diagnóstico abaixo:** na sessão Jus Postulandi/baseSP,
`pesquisa_processo_doc_parte` aceitou CNPJ/CPF próprios (vazios em movimento), CNPJ USP retornou6
registros e consulta CNJ abriu `processo_selecionar` com identidade documental, polos e eventos.
Sem peças, baixados, paginação ou outras bases medidas. Controle positivo CPF terceiro autorizado
expressamente depois do bloqueio inicial retornou2 processos, incluindo o CNJ de controle.
Não instalar conector/ativar gate
com base apenas nessa prova manual. [Provas e limites](README.md#consultas-autenticadas-jus-postulandi--19102026).

Atualização posterior19/10: responsável sem OAB informou criação de Jus Postulandi e login
por certificado concluído; aba “Painel Jus Postulan…” identificada visualmente no VNC/display93,
perfil `/tmp/govbr-diagnostico-20261019/perfil`. Usuário marcou não pedir2FA novamente neste
dispositivo: preservar perfil/dados; duração e permissões documentais de terceiros não medidas.
Essa atualização supera o bloqueio de login histórico abaixo, sem homologar integração.

19/10/2026: e-CNPJ instalado no Chrome VNC tem `clientAuth` e validade vigente. Usuário relatou
erro de extração de identidade no SSO; causa não confirmada. Acesso alternativo oficial
Certisign abriu sem conclusão em20s; isso não comprova incompatibilidade do certificado nem
permissões processuais. Ver [diagnóstico e limites](README.md#diagnóstico-do-e-cnpj-no-vnc--19102026).

[Visão geral](README.md)

## Encadeamento de autenticação existente — 18/10/2026

`docker/rpa/ferramentas/govbr-encadear.mjs` contém `tjspeproc` para processos e `tjsp` para
certidões; o grupo `eproc` inclui somente a família de certidões. O alvo processual não tem
importação/manutenção implementada. URL de controlador ou link de saída não provam capacidade
de descobrir CPF/CNPJ. PDPJ tem alvo e manutenção próprios; não transferir cookies de certidões.

Prova com perfis existentes: entrada processual TJSP → SSO próprio, formulário de usuário/senha
mais certificado, sem link Gov.br encontrado; PDPJ → Jus.br → botão oficial Gov.br → login
pedindo CPF. Não houve autenticação concluída, consulta processual ou medição de permissões.
Próximo passo: renovar login humano habitual e medir a capacidade real antes de exigir outra
conta/provedor. Evidência e estado na ficha/ledger; custo tarifado R$0.

## Descoberta com cursores por acervo — 17/10/2026

`EsajProvider` aceita `acervo` somente se for o caderno principal ou o Colégio declarado no
destino. `somente_relacao=true` não abre fichas adicionais nem movimentações sob demanda.
`sem_custo=true` exige documento, relação e acervo explícito; recusa egresso tarifado, captcha
que exigiria solver e consulta implícita de controle para zero inicial. O vazio do zero no 2º
grau fica `documento_nao_indexado`, sem negativa. Não foi demonstrado teto novo de 2º grau.

Sonda `sem_custo` exige a trava do host mesmo se `portal_exclusivo=false` no caminho legado.
Timeout/aquisição recusada devolve `retry` sem leitura nem liberação da trava alheia; host
inválido devolve `fatal` sem rede. Essa exigência não altera a espera comercial legada.
Queda durante HTTP e expiração real da trava do host foram exercitadas com cache `database`
isolado:60s (timeout30+folga30), bloqueio sem leitura antes do vencimento e recuperação depois.
Não é medição da fila de produção nem autorização de solver/proxy.

Filtro de cpopg medido no formulário nativo em18/10: `cdForo=100`, Foro Central Cível,
retornou14 processos para USP; foro506/Ribeirão teve430 CNJs distintos em duas passagens
idênticas de18 páginas (36 leituras, até10 por invocação). União observada444, sem sobreposição
entre esses dois foros; não é domínio completo de partições. Foro53 declarou1000 já filtrado:
ressalva de corte persiste. Recusa temporária não é vazio. Não confundir `cdForo` com
`localPesquisa.cdLocal` do2º grau.
Partição506 integrada na sonda explícita `--foro=506` e no motor novo após corte1000 observado:
orçamento1–3 compartilhado, estado `cpopg_foro506`, sem reiniciar a relação geral parcial.
Descobertas usam `cpopg` para deduplicar sobreposição, com foro na evidência e baseline próprio
do recorte. Relação506 conferida430×2 em39 chamadas totais (37 novas, uma recusa/retomada),
igual à referência manual. Gate desligado; persistência automática provada só em teste.
Checkpoint isolado e confirmação
do `comboForo` publicado em cada resposta; divergência não avança. Demais códigos, inclusive53,
não integrados. DOM medido tem705 IDs únicos, com entradas históricas/externas, não705 partições
exaustivas. Foro53:75 distintos em3 páginas, total1000; formulário sem refinamento combinável
de data/classe/vara. Domínio judicial completo, sobreposições e refinamentos precisam de prova própria. A primeira página filtrada não remove a ressalva do corte1000 no acervo geral.

Na página1 sem acervo explícito, a mescla legada traz `acervos` com status, validade, página e
total independentes; `parcial` informa falha ou páginas remanescentes. Páginas2+ legadas continuam
das Câmaras: nunca percorrem o Colégio. A enumeração nova usa uma sequência própria por caderno.
`pagina_publicada` é lida do HTML, separada da página solicitada. Clamp medido no Colégio/USP:
página além do fim repete exatamente a última; só esse caso comprovado é aceito como fim.

Comandos, dentro do container:

```bash
# Prévia sem rede/escrita; INSS é controle institucional conhecido, não documento do cliente.
php artisan tjsp:enumerar-relacao 29979036000140 --acervo=cposg --execucao=inss-20261017 --paginas=3
# Adicionar --executar autoriza até três leituras diretas gratuitas; repetir retoma o checkpoint.
php artisan tjsp:estrutura-vigilancia
# --aplicar cria as quatro tabelas e quatro colunas opcionais. A ativação do motor é separada.
```

Checkpoint e capturas sanitizadas: `assets-privados/tjsp-vigilancia-20261017/<execucao>/<acervo>/`.
Os arquivos criados no app estão no filesystem do container: copiar para o diretório privado do
host antes de qualquer substituição do container. JSON usa whitelist e HTML remove scripts,
inputs, metadados, URLs/atributos de credencial e conteúdo oculto de formulários; hashes original
e sanitizado são separados. Não há contratação, débito de usuário ou envio pelo comando.

Motor novo e alertas permanecem desligados por gates próprios. Seu orçamento de páginas é
`paginas_por_varredura` (máximo3), sem elevar o limite existente. Cada execução registra
descobertas por documento e grau, sem fronteira global de IDs. Nome é candidato, inclusive PJ;
o complemento nominal não homologa identidade nem continuidade histórica do índice. Acesso
documental eproc continua uma dependência, sem contrato inventado por mocks.

## Fontes verificadas no código e runtime

### Contrato do índice/calendário/conferência vigente em18/10/2026

`IndiceDistribuicaoProvider` aceita `grau=1|2`, `limite` até2000 e `cursor` da própria resposta.
`total_encontrado` conta todo o snapshot; `truncado`/`tem_mais`/`proximo_cursor` declaram
continuação. Cursor inclui contexto do nome/grau, fronteira superior de IDs e próximo ID;
inserções tardias ficam para o próximo ciclo. Sem cursor, a primeira página abre novo snapshot.
Não é prova de identidade, de completude histórica ou de ausência de ações antigas.

No motor, falha/`retry` ou inelegibilidade temporária do índice preserva o cursor anterior e
as páginas já persistidas. Só resposta válida avança ou encerra o snapshot; exceção não abre
outro snapshot silenciosamente. Conferido nos testes de retomada de18/10.

Trava do motor TTL900s: contenção retorna `adiadas=1/pendentes=1`, preserva dono/checkpoint e
persiste `proxima_varredura_em=agora+905s`. Job inicial agenda continuação `database`, fila
`monitoramento`, exclusiva por vigilância/documento/início. Não cobra nem inicia outro ciclo
já finalizado; revalida assinatura/documento/início antes e depois do motor. Cancelamento marca
progresso interrompido; espera nunca publica conclusão. Contenção repetida chama `release(905)`
somente no próprio job. Campos opcionais de progresso têm defaults na propriedade, inclusive
na desserialização de payload anterior (regressão do primeiro ensaio). `retryUntil`24h prevalece
sobre tries2 nas liberações por contenção; `maxExceptions=2`, timeout600, unicidade24h.
Precedência conferida em `Worker::markJobAsFailedIfAlreadyExceedsMaxAttempts` da imagem instalada.
Scheduler `monitoramento:varrer-vigilancias` horário recupera a data persistida, inclusive se
falhar o enqueue. Não depende da existência do job original nem altera a fila global.

Runtime18/10: `retry_after=1000`, worker `--timeout=600 --tries=3`; job inicial sobrescreve
tries para2. Sem `pcntl_signal` na imagem observada, timeout por sinal não foi homologado.
Ensaio anterior reteve900s mas precisou de enqueue manual; permanece no ledger histórico.
Prova automática concluída às05h26 SP: SIGKILL durante leitura, tentativa2 bloqueada agenda
continuação e terceiro worker retoma após900s reais, sem enqueue manual; fila vazia, uma
execução/capa/vínculo/descoberta e zero alertas. Continuação sem cobrança, progresso final com
ressalva parcial. `retry_after=2` apenas no banco de teste para forçar retry antecipado;
fontes/cobrança/transportes interceptados. `validacao/auto-recuperacao-20261018b.json` no ledger.
Não prova supervisor, captcha ou latência externa. Usuário confirmou não haver conta processual habilitada para integração documental eproc.

`tjsp:calendario-distribuicao` lê somente o ledger dia×grau: falta de linha é `sem_evidencia`,
hoje coletado é `aberta`, divergência/falha não preserva selo `completa`. O coletor conserva
contagens e hash da última coleta, e a última conclusão completa em campo próprio. Blocos de500
agora participam da mesma transação; total gravado divergente reverte a gravação integral.
O comando `tjsp:estrutura-vigilancia --aplicar` cria a tabela opcional `eproc_distribuicao_coletas`
com chave única por tribunal, grau, base e dia. A lista comum usa base vazia e a de execução fiscal usa `EF`.

`ConferirDocumentoTjspJob` recebe vínculo+execução, valida conta/documento/prazo/status/grau antes
e depois da rede. `VIGILANCIA_TJSP_CONFERIR_NOMINAIS=false` impede gasto novo; gate futuro limita
agendamento a3 por execução e só usa instância configurada. Ficha com máscara não confirma;
documento integral ou confirmação humana registrada podem confirmar vínculo, e polo é avaliado
separadamente. Conferência automática relê o vínculo sob `FOR UPDATE` após a rede, preservando
decisão humana mesmo quando recebeu model anterior à decisão. Registro por documento também
trava a linha, além da trava por conta/CNJ. No motor novo a sonda gratuita independente não usa
o cache comercial das Câmaras para vetar o Colégio; guards do provider continuam por acervo.
Papel documental é guardado também na evidência da descoberta/grau; alerta não usa o campo
compartilhado do vínculo para inferir réu na ação original. UI identifica o grau da prova de polo.

`tjsp:observar-piloto` é prévia por padrão. `--executar` aceita somente18/19/20 de outubro2026,
controle USP/cposgcr, até dez leituras diretas gratuitas e reserva exclusiva por data; não repete
após interrupção. Agenda executa apenas19/20 às09h35 de São Paulo e expira. Provas em storage
privado comum app/scheduler; comparação é `novos_na_relacao`, nunca distribuição/alerta provados.
Não abre ficha, usa solver/proxy, cria assinatura, debita cota ou envia transporte externo.

`POST /app/processos/{id}/conferencia` aceita `vinculo_documento_id` quando há vínculos novos;
com dois documentos ele é obrigatório. Confirmar/descartar um vínculo não remove a capa nem
altera a identidade do outro. Sem vínculos novos, o fluxo legado permanece disponível, agora
sem confirmação automática PJ por nome e sem alerta de identidade provável.

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjsp](../../../app/Services/Consultas/Fontes/Advocacia/TjspPedidoCertidaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCertidaoCivelSegundoGrauFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalSegundoGrauFonte.php) | `requerimento_email` | Certidão | não | — | — / — / — |
| [certidao_tjsp_falencias](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_falencias_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelSegundoGrauEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [tjsp_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjsp_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjsp_eproc_distribuicao](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoFonte.php) | `eproc_distribuicao` | Processos / descoberta | não (fora da liberação desde 02/12/2026) | 1, 2 | não / sim / não |
| [tjsp_eproc_distribuicao_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoPrimeiroGrauFonte.php) | `eproc_distribuicao` | Processos / descoberta | sim | 1 | não / sim / não |
| [tjsp_eproc_distribuicao_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoSegundoGrauFonte.php) | `eproc_distribuicao` | Processos / descoberta | sim | 2 | não / sim / não |
| [tjsp_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocPrimeiroGrauFonte.php) | `tjsp_eproc` | Processos / descoberta | sim | 1 | não / sim / não |
| [tjsp_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocSegundoGrauFonte.php) | `tjsp_eproc` | Processos / descoberta | sim | 2 | não / sim / não |
| [tjsp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspPrimeiroGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 1 | sim / sim / — |
| [tjsp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspSegundoGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 2 | sim / sim / — |

## Timeout e autorização documental — 18/10/2026

Candidata pcntl em `deployment/Dockerfile.worker-pcntl`, mesma base efetiva do worker;
Dockerfile principal inclui extensão e falha de build se funções de sinal faltarem. Não aplicada
à produção. Sem pcntl o Laravel não arma alarme e timeout600 não encerra execução; retry_after1000
não é timeout do processo. Prova2s original→8s versus candidata→JobTimedOut2s e reinício Docker
isolado/sentinela. Repetição em banco exclusivo comprovou600,001s, falha persistida, reinício Docker
e sentinela automática. Artefatos em `runtime-pcntl-exclusivo-20261018/`; primeiro ensaio
compartilhado é limitado e preservado. Detalhes/evidências na ficha/ledger.
Não confundir essa prova com recuperação TJSP após SIGKILL900s ou supervisão de produção.

Pesquisa documental documentada no perfil de advogado logado; sociedade/assistentes dependem
credenciamento específico e prova de permissões. Resolução963/2025 art.20,V exige atenção à
autorização de robôs; MNI art.22 não promete acesso para empresa SaaS. Conta indisponível;
jar certidões/OAB pessoal não são substitutos. Solicitação CNJ preparada na ficha:6 consultas,
6 solvers,10MB residenciais, subtotal conservadorUS$0,0915/tetoUS$0,10 e R$1,00, sem recarga. TUR tem dois controles oficiais da pauta201498 (resposta pública pendente);
autorização institucional, aceite do gasto e limitador efetivo de bytes continuam pendentes.

INSS/Câmaras:42 leituras totais, duas passagens20 páginas com493/495 distintos (união496),
variação/repetições e resposta além do fim não vazia. Estado terminal parcial; não reabrir mesma
execução para tentar conferir por repetição. Há32 leituras novas desta etapa, sem custo externo.
Controles oficiais de2º/TUR para propostaCNJ registrados na ficha e no manifesto privado;
consulta unificada ensaiada em20/10: `SP` cobre 1º grau, Fazenda e turmas; `TJSP` exige o host
`eproc2g-consulta` (`consulta_unificada.urls.segundo-grau`), em produção. Acesso documental precisa medir SP/EF/TJSP conforme
Infoeproc146, perfil real/2FA e autorização de automação; sociedade exige documentação da
sociedade de advogados/SGS, não cadastro genérico do CNPJ da empresa de tecnologia.
