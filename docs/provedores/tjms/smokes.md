---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, evidencias, tjms]
---

# TJMS — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-11 — auditoria local do consumo em relatórios

Conferidas configuração carregada e classes e-SAJ/eproc dos dois graus, sem rede externa. A
composição dos relatórios consulta `CatalogoFontesAvulsas` e capacidades por documento; mapa
renovado por leitura local autenticada, orçamento e retorno à aba. Não é smoke de tribunal nem
prova de cobertura integral. Custo novo R$ 0; sem emissão, protocolo ou consulta paga. As
certidões por pedido continuam com contrato e prazo próprios. Evidências de interface simulada:
`assets-privados/relatorios-cobertura-20261011/`.

## 2026-10-11 — preparação PF sem emissão

Leitura do formulário oficial de pedido SAJ confirmou opção pessoa física/CPF, sem envio de
formulário, captcha ou protocolo. Reaproveitado contrato dos modelos `91`/`92` medido em 22/09:
cível RG/CIN + gênero; criminal acrescenta mãe, pai e nascimento. Endpoints de campos por modelo
não foram recuperados pelo leitor web nesta rodada; nenhum novo contrato inferido do HTML genérico.

Preparação de código: cível passa a herdar PF da base com liberação específica ainda fechada;
fonte comercial exige caminho próprio pronto, liberado PF e sem indisponibilidade. CPF não
executa fallback de protocolo/download na revenda. Cível/criminal incluídas na composição do
relatório sob seleção operacional. Testes de gate, requisitos e roteamento aprovados; revisão
Chromium 1440/390 px claro/escuro, com disponibilidade simulada. Custo novo R$ 0. Não constitui
homologação PF nem abertura comercial. Falta alvo autorizado com dados reais, pedido e PDF
conferidos por modelo; completar os dados do alvo no fluxo de relatório continua necessário.

## 2026-10-12 — integração de dados do relatório, sem emissão

Runtime somente leitura: `certidao_tjms`, `certidao_tjms_direta` e `certidao_tjms_criminal`
aceitam somente PJ, `pronta=true`, nenhuma na liberação PF. Rotas de relatórios conferidas no Artisan.
Coleta por modelo, validação antes do débito, JSON de identificação e parâmetros SAJ testados com
cadastros sintéticos. Leitura de certidão posterior pelo relatório preserva pedido/débito e escopo
por conta. Nenhuma nova chamada externa, protocolo ou PDF de origem; custo novo R$ 0.

Container `oficialdata-app-test-1`, configuração `tests/phpunit-relatorios.xml` (banco próprio):
suíte ampliada com 95 testes aprovados e 5 falhas (580 asserções). Falhas em arquivos não alterados
nesta tarefa: classificação TRF3 espera Positiva e recebe INDETERMINADO; quatro testes legados de
estorno TJMS configuram `advocacia.precos` em R$2/3,50, mas o runtime de testes devolve R$4,90.
Essas falhas não constituem homologação nem foram ocultadas; nenhuma regra comercial foi mudada
para satisfazê-las. Testes novos de contratação/transmissão e entrega posterior: 2/48 aprovados.
Pint dos seis arquivos PHP aprovados.

Chromium: PF/PJ × 1440/390 px × claro/escuro, queda/retorno de catálogo, preenchimento dos campos
TJMS e preservação no retorno SPA aprovados, com transporte simulado. Revisão visual dos quatro
pares de tema/tamanho; evidências `assets-privados/relatorios-cobertura-20261011/dados-tjms-*.png`.
Calendário nativo ajustado para contraste no escuro. Cadastro real ainda incompleto: CPF e grafia
materna exata pendentes; dados pessoais ficam fora do ledger. Gates PF não alterados.

### Revalidação dos estornos

As quatro falhas TJMS foram isoladas: o catálogo aplica piso por categoria além da tabela por
fonte. Os testes legados controlavam somente a tabela e esperavam valor abaixo desse piso.
O teste agora zera o piso de certidões somente no seu ambiente, mantendo preço de produção intacto.
Suíte `CertidaoPedidoEstornoTest`: 9 testes / 21 asserções aprovados no banco isolado, incluindo
idempotência, preço congelado e cota zero. A falha TRF3 da suíte ampliada permanece fora desta frente.
Nenhuma emissão real realizada; CPF e nome materno exato continuam necessários para homologação.

## 2026-10-12 — emissão PF real autorizada, modelos 91 e 92

Após confirmação explícita do usuário, emissão pelo SAJ próprio, sem fallback de revenda e sem
alteração dos gates comerciais. Alvo PF informado pelo titular, cadastro cliente 512 da conta 1;
dados pessoais completos preservados somente nas evidências privadas.

| Modelo | Pedido SAJ | CertidaoPedido | Certidão | Resultado | Custo informado |
|---|---|---|---|---|---|
| 91 cível | 10743161 | 89 | 664114 | PDF baixado, negativa | R$ 0,01 captcha |
| 92 criminal | 10743165 | 90 | 664117 | PDF baixado, negativa | R$ 0,01 captcha |

Ambos acompanhados por `CertidaoPedidoService`, uma conferência inicial pelo caminho existente,
sem novo débito do cliente. PDFs arquivados no disco privado em `comprovantes/1/2026/10/`;
respostas/intenção em `storage/app/private/smokes/tjms-pf-20261012/` no container da aplicação.
Validade declarada: 30 dias; pesquisa até 11/10/2026. Texto dos dois PDFs lido e conferido.

Cível não apresenta filiação e exclui eproc. Criminal apresenta a primeira grafia materna autorizada,
exclui execução penal no SEEU e exige documento complementar desse sistema. Ambos avisam que os
parâmetros foram inseridos pelo solicitante: emissão não valida independentemente a grafia materna.
Segunda grafia não foi enviada porque o primeiro pedido foi aceito, evitando duplicidade.

Natureza criminal medida: “feitos criminais”. Pendências para liberar: codificar esse padrão e a
ressalva SEEU no catálogo, regressões e reconferência do mapa após gates. Gates PF ainda fechados.

## 2026-10-12 — ressalva e pesquisa SEEU

Ressalva criminal baseada no PDF 664117 incorporada ao catálogo. Documentação oficial de
certidões e autenticação SEEU consultada gratuitamente; serviço exige acesso autorizado ainda
não comprovado. Nenhuma consulta de pessoa/ato SEEU, custo R$0; nenhum gate SEEU aberto.

Validação: 24 testes/177 asserções TJMS+SEEU aprovados no container e banco isolados; Pint aprovado. Ressalva usa componente compartilhado existente; revisão visual específica deste novo texto não executada. Configuração de produção em cache não foi recarregada nesta etapa.

## 2026-10-12 — liberação operacional PF

Configuração recarregada em app, três workers e scheduler; views limpas e reinício gracioso
solicitado. Runtime confirmou cível/criminal PF+PJ prontas e composição MS PF com ambas.
Ressalvas eproc/SEEU carregadas. 30 testes/237 asserções de dados/cobertura/tela e 39/254 de
gates/montagem aprovados; Pint aprovado. Chromium PF/PJ 1440/390 claro/escuro e SPA aprovado
com transporte simulado. Sem nova emissão ou cobrança. Complemento SEEU permanece pendente.

## Certidões eproc — preparação de sessão em 12/10/2026

GET público atual: início/download 200; `/identificarSolicitante` 404, entrada atual `/login` 200.
Sessões conhecidas: TJSP/TJSC vivas, TJMS ausente. Evidências HTML privadas no app em
`storage/app/private/smokes/tjms-eproc-20261012/`. Nenhum login automático ou protocolo novo.

Suporte TJMS acrescentado ao login/extrator RPA e comandos existentes de importação/manutenção;
jar isolado por tribunal, sem reaproveitar cookie TJSP/TJSC. Manutenção automática padrão continua
TJSP/TJSC até homologar TJMS. Código RPA precisa ser implantado na imagem antes de usar a opção.
Teste Node específico TJMS aprovado; PHP comandos: 21 testes/70 asserções antes do ajuste de padrão.
Suíte Node local completa teve falha por ausência de `puppeteer-core`; suíte da imagem antiga teve
falha preexistente de contrato `http/status` e não valida o código novo. Não chamar isto homologação.

Falta login humano gov.br prata/ouro no portal TJMS, inspeção do formulário autenticado (modelos,
graus, campos e retorno), fonte específica sem fallback, protocolo autorizado e PDF real por modelo,
registro/catalogação e integração nos relatórios, testes e liberação somente após provas.

## 2026-10-14 — espera no relatório, validação local sem emissão

Teste simulado com `CertidaoPedido` PROCESSANDO/DISPONIVEL/BAIXADA ligado a lote já concluído: os cinco tipos continuam processando até entrega/arquivamento. Bloco EM_EMISSAO também impede decisão antecipada de processos. Falhas terminais/reteste encerrado permitem avançar com lacuna explícita. Nenhuma chamada externa, protocolo ou débito novo; custo R$ 0. Não é smoke do tribunal nem nova homologação. Contrato e detalhes em [Relatórios](../../produtos/relatorios/README.md).


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/relatorios-cobertura-20261011` → `storage/app/evidencias-frontend/relatorios-cobertura-20261011`.

## 2026-11-01 — auditoria documental do kit CNPJ

CNPJ positivo e-SAJ cposg5 (459 no controle alternativo); esta nota não valida 1º grau.
Prova histórica em [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md),
seções da expansão de 02/09 e revalidação de 10/09. Contagens são das medições, não expectativa
atual. Consulta documental não prova cobertura criminal, identidade de cada registro ou
completude do tribunal; outros sistemas, sigilo e paginação mantêm limites próprios.
Sem consulta externa, gasto ou alteração de oferta nesta revisão. CPF fica para etapa posterior.

## 2026-11-01 — revisão contratual das certidões SAJ PJ

Classes da família SAJ/modelos 91–95 e [contrato histórico](../../verticais/advocacia/certidoes-distribuicao-tjms.md)
conferidos. Modelo 91 tem pedido/PDF histórico; para os demais, preservar as pendências de
protocolo/entrega por modelo registradas no contrato, mesmo quando o catálogo os oferece.
Não inferir alcance eproc de emissão SAJ. Conferência de pedido não é protocolo novo nem
homologação de toda natureza. Sem emissão, solver ou custo novo nesta revisão.

## 2026-11-01 — classificação documental PF do kit

Quatro fontes de processos e-SAJ/eproc declaram PF. As provas processuais revisadas são CNPJ, OAB ou número; CPF positivo não localizado por grau. Certidões PF 91/92 de 12/10 são documentos independentes, não validam descoberta processual. Captcha do SAJ 1º e negativos CNPJ do eproc 2º não são herdados como prova PF.

Referências: [ledger eproc](eproc-smokes.md) e classes por sistema/grau. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Modelos PF 91 cível/92 criminal; criminal acrescenta mãe, pai e nascimento. Protocolo e conferência têm gates distintos; CPF não faz fallback para revenda CNPJ. SAJ não certifica eproc e criminal exclui SEEU.

Negativas PF 91/92 e identidade/natureza dos PDFs conferidas em 12/10/2026, conforme ficha e ledger. Não homologam positivos nem busca processual PF.

Referências: [contrato PF e dados por modelo](README.md#contrato-de-entrada-e-entrega-nos-relatórios--12102026) e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — positivo por CPF nos dois graus do e-SAJ, com assimetria entre eles

2º grau devolveu **3 autos**, um deles (`0821975-27.2026.8.12.0001`) o mesmo publicado no DJEN —
laço fechado. `tjms_esaj_segundo_grau` passou a atender CPF.

🔴 **1º grau: prova de CPF existe, prova de CNPJ não.** A corrida declarou **26 autos** e entregou
**25 na página 1** (paginação). Por isso a entrada em `varredura_judicial.fontes` nasceu com
`pessoas => ['PF']` apenas, e o texto de pendência por CNPJ continua valendo. ✅ O grau estava **fora da venda pela saúde
automática desde 01/11** e **voltou a `operacional` às 17:32 de 02/11 por causa desta corrida**: a
conferência fala com o provider OBSERVADO, então o sucesso dela vota no disjuntor (diferente do
canário de tribunal, que não vota). A fonte voltou à venda e a liberação de PF chegou ao catálogo.

O 1º grau cobra captcha próprio (~R$ 0,01 por busca); o eproc de 1º grau deu vazio com o mesmo CPF e
segue só CNPJ.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

Abrem `certidao-tjms-criminal` e `certidao-tjms-crime-militar` pelos pedidos reais de 21/11/2026 (CertidaoPedido 137 e 138, negativa, PDF com o CNPJ da casa). Cível (`certidao_tjms_direta`), falência e inventários: etapa 1 recusada pela origem em 22/11 ("Não foi possível executar esta operação. Tente novamente mais tarde.", duas vezes no cível), nada protocolado; seguem fechadas.

## 2026-11-23: modelos cível, falência e inventários saíram do SAJ

`esaj.tjms.jus.br/sco/abrirCadastro.do` hoje oferece só os modelos 92 (criminal) e 94 (crime militar). Os modelos 91 (cível), 93 (falências) e 95 (inventários) não existem mais no formulário, e a conferência de avisos responde "Não foi possível executar esta operação. Tente novamente mais tarde." (nada protocolado). O TJMS levou as certidões para o portal eproc `certidoes.tjms.jus.br`, que exige login gov.br (commit 21248805). `certidao_tjms_direta`, `_falencia` e `_inventarios` falham na tela também.

## 2026-11-23: cível, falência e inventários pelo portal eproc, PJ e PF (OK do Felipe)

Portal `certidoes.tjms.jus.br` (mesmo eproc do TJSP), conta gov.br da casa (nível ouro), R$ 0, todas **Negativas** com o PDF aberto:

- PJ, CNPJ da casa: pedidos 153 (cível, `modelo[]` 1), 154 (falência, 4) e 155 (inventários, 7), emitidos em minutos.
- PF, CPF do dono: 13756-13758 com as caixas `*_nao_tem` saíram com "Declarou não possuir esse genitor no registro civil" impresso; a caixa de mãe e pai é declaração de INEXISTÊNCIA, não "não conheço" (o mesmo vale no TJSP). Com "Requisitar somente com CPF" (`requisicao_somente_com_cpf_checkbox=1`), sem caixas e sem endereço, o PDF sai só com nome e CPF: 13763 (cível), 13765 (falência), 13767 (inventários). É o formato adotado.
- O PDF cobre os dois acervos ("nos sistemas EPROC/SAJ") e não aponta processos em que o pesquisado é autor. Rodapé: "Solicitado por" com nome e CPF mascarado do titular da conta gov.br. Autenticidade conferível por 360 dias; o eproc não declara validade.

As chaves comerciais seguem as mesmas (`certidao_tjms`/`_direta`, `_falencia`, `_inventarios`), agora sobre `TjmsEprocDistribuicaoFonteBase`. Sem revenda por baixo: com a sessão caída o pedido é recusado sem cobrança.

## 2026-11-23/24: as três pelo motor, PJ e PF, e abertura (OK do Felipe)

Pelo `consulta:smoke-fonte --registrar-pedido`, etapa 2 colhida pelo sweep em cerca de 1 minuto, R$ 0, todas **Negativas** com o PDF aberto (documento, natureza e ausência da frase de filiação conferidos): cível 156 (PJ) e 157 (PF) em 23/11; falência 158 (PJ) e 159 (PF) e inventários 160 (PJ) e 161 (PF) em 24/11.

Em 24/11 as três saíram de `CONSULTAS_FONTES_PAUSADAS`; falência e inventários saíram da janela de admin e abriram na API (`certidao-tjms-falencia`, `certidao-tjms-inventarios`). A do cível segue fechada na API. O PDF de falência não fala em concordata e cobre todas as comarcas: o card foi corrigido.

## 2026-12-20 Relogin no eproc do TJMS

Entre 17h58 e 18h05 (Brasília), o `eproc-relogin` usou o Chrome `:90` já aberto no
`oficialdata-rpa-1`. O SHA-256 de `cdp-browser-ws.mjs` coincidiu com o módulo da
[imagem delta](../../plataforma/rpa/rebuild-rpa-1.md#4-o-build)
(`c51a607258ec1ec3799b4e3517169bdd14c641f98fa6c7f3865265175ec77081`).
A prova ocorreu no contêiner em execução. A nova imagem ficou reservada para a próxima recriação.

1. Na primeira execução de `--uma tjms`, os dois recortes mostraram a grade completa de
   380 × 380 px, com divisórias de 10 px nas posições 120 a 129 e 250 a 259 em ambos os eixos.
   O Login Único aceitou o desafio após duas rodadas de R$ 0,02. No retorno ao TJMS, o portal
   pediu a habilitação de cookies e o tempo de espera se esgotou.
2. A segunda execução de `--uma tjms`, com o serviço de captcha desligado, aproveitou o SSO
   existente. A autenticação e a importação da sessão levaram 17,26 s e terminaram às 18h05min21s,
   com validade indicada até 20h05min21s (Brasília).

**Custo registrado de R$ 0,04** na primeira execução e R$ 0,00 na segunda. Nenhuma certidão
foi emitida. A prova se limita à recuperação da sessão e preserva a cobertura publicada.
