---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-df, contrato, cnd-estadual]
---

# DF — certidão de débitos pelo portal público

[Estado](README.md) · [Ledger](smokes.md) · [Catálogo](catalogo-operacional.md)

## Contrato medido em 03/11

Entrada `https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao`.
Abrir painel Emissão de Certidão, selecionar o rótulo Pessoa Jurídica e conferir rádio2
marcado antes de digitar CNPJ em `#documento`. Defaults conferidos: finalidade21/Junto ao
GDF e tipoC/Certidão de Débitos. CPF, imóvel, veículo, tipoD e outras finalidades não
foram homologados. Não confundir uma tentativa de clique com seleção efetiva do rádio.

`POST /WPI/api/Login/GetMenuPSV` é bootstrap público, não emissão. Turnstile é nativo;
o motor `comChromeHonesto` existente recebeu prontidão sem solver pago. As tentativas de
preparação com `puppeteer.launch` falharam na verificação, inclusive com janela real;
esse comportamento não provou inviabilidade. Nenhum token é exportado ou preenchido.

Um clique nativo Gerar PDF produz `POST /WPI/psv/api/emissao/certidaoCloudflare/debito`.
Campos conferidos antes de transmitir: `Identificador=2`, `ArgumentoPesquisa=CNPJ`,
`TipoCertidao=C`, `FinalidadeCertidao=21`, `EmiteCertidao=N`, `AreaDeSolicitacao=P`,
`TurnstileToken` não vazio. O flagN não significa consulta sem efeito emissor.

O handler nativo segue para `GET /WPI/api/Report/token/CertidaoDoUsuario_PF_PJ/pdf` com
os parâmetros `P_Identificador=2`, `P_Argumento_Pesquisa`, `P_Tipo_Certidao=1`,
`P_Finalidade_Certidao=21`, `P_Area_Solicitacao` e dados efêmeros do desafio. Esses dados
ficam no navegador, sem persistência em logs. Guarda de um POST e um relatório por ato;
captura CDP do corpo antes do visualizador PDF, sem refazer download pela rede.

## Original e normalização

Negativa própria confirmada em dois atos distintos e planejados: descobertaRPA e cadeia
API privada. O PDF abrange tributos distritais **inclusive dívida ativa**, finalidade
Junto ao GDF, CNPJ não cadastrado no DF e ressalva de cobrança futura. Nome/endereço
genéricos não substituem a identificação: CNPJ completo precisa conferir no original.

Número, emissão e validade vêm do PDF. A resposta JSON intermediária trouxe número vazio
e emissão `0001-01-01`; isso não pode substituir a data do documento. Validade explícita
por extenso convertida para ISO, sem somar prazo presumido. O extrator nativo intercala
alguns valores antes dos rótulos; o conferidor aceita somente a sequência medida dessas
colunas, além do texto com layout. Outro órgão/alvo/finalidade/escopo/data é recusado.

A frase “CNPJ não cadastrado no Distrito Federal” é opcional. Apenas sua presença define
`sem_inscricao_ativa=true` e inclui o aviso na mensagem. “NAO CADASTRADO” em endereço ou
cidade não determina a inscrição. O asterisco depois da validade não altera a data.
Positiva, CPEN, restrição e demais identificadores continuam fora deste contrato.

## Integração, fila e recuperação

`SefazDfCertidaoProvider` → `RpaClient::sefazDfCertidao` → atendente DF3020 no nó CJF.
URL explícita `rpa.sefaz_df.base_url`, vazia por padrão; vazio não cai no nó genérico.
`CndEstadualDiretaDfFonte` conserva `cnd_estadual`, fica fora do FonteRegistry e implementa
`FonteNaoIdempotente`. O gate `cnd_estadual_direta_df` foi aberto
em 08/12/2026 para web e API. O caminho próprio exige a URL do atendente.

O atendente reserva o UUIDv4/v5 em arquivo antes da fila serial do DF. Enquanto a reserva
existe, bloqueia repetições e conflitos. A reserva não expira. O navegador e o contexto
são descartáveis por operação, sem tocar nos perfis humanos SP/PE. O lote local de 12
pedidos alternando os dois alvos autorizados confirmou uma execução por vez. A capacidade
da origem e a concorrência agregada com os demais serviços do CJF seguem sem medição.

### Turnstile pago (21/12/2026)

Desde 17/12/2026 o widget responde `600010` ao Chrome do CJF, mesmo sem a guarda CDP
(sondagem de 21/12). Felipe aprovou o fallback pago. Só depois de 20 s sem token nativo o
robô reserva US$ 0,01 no livro mensal `/estado/sefaz-df/turnstile-livro.jsonl` (teto
`RPA_SEFAZ_DF_TETO_USD_MES`, padrão US$ 1) e compra UMA tarefa `TurnstileTaskProxyless`.
O token entra pelo callback que o app registrou no `turnstile.render`, capturado por um gancho
instalado antes da navegação. O POST continua saindo do botão nativo, pela guarda de um envio.
Sem `RPA_SEFAZ_DF_TURNSTILE_CHAVE` (arquivo `/etc/oficialdata-sefaz-df.env`, root:600), nada muda.
Sitekey diferente de `0x4AAAAAAAaOvnbOLak1uio1` ou callback ausente não gera tarefa paga.
O journal registra `turnstile.pago` com `resolvido`, `custo_usd` e `codigo`, nunca o token.
No sucesso, o evento é `SEFAZ_DF_TURNSTILE_PAGO`.

Prova única de 21/12/2026 no CNPJ da casa, revisão `f5788f8a-91a7bb25717a`: verificação nativa
sem token, uma tarefa paga resolvida (US$ 0,0075), um POST e um relatório. Negativa nº
388209842192026, emitida em 21/12/2026 e válida até 21/03/2027, conferida pelo parser.

### Diagnóstico de falhas

O robô conta o POST emissor e grava `post-iniciado.json` antes de liberar o envio pelo CDP.
Uma falha na verificação nativa pode ocorrer sem chegar a esse ponto. Desde a
[publicação de `58380bf6-e692b997f086`](smokes.md#21122026--publicação-do-pr-686-no-cjf),
o robô bloqueia chamadas tardias, aguarda as já iniciadas e encerra a sessão antes de
decidir se a reserva pode ser liberada.

- Com zero POSTs confirmados, remove apenas a pasta vazia da tentativa e sincroniza o
  diretório pai. O retorno `FALHA` com `DF_NADA_ENVIADO` e `posts` igual ao inteiro
  zero libera o UUID. O Laravel devolve `retry`, sem cobrança e com
  `semRetentativa=false`. Outra solicitação pode usar o mesmo UUID. A fonte continua
  `FonteNaoIdempotente`, sem repetição automática pelo job.
- Após o primeiro POST ou em caso de dúvida sobre o envio, encerramento ou limpeza,
  a reserva permanece. Uma falha sem essa confirmação ou uma entrega inválida recebe
  `semRetentativa=true`. Nenhuma reserva anterior é removida retroativamente.

O journal recebe `SEFAZ_DF_FALHA` com `etapa`, `codigo`, `posts` e `relatorios`. As contagens
são da guarda e não atestam entrega pela origem. `pagina_interrompida` aparece apenas se
o Puppeteer sinalizar queda da própria página. O journal mantém a causa original mesmo
quando o atendente responde `DF_NADA_ENVIADO`.

Desde a [publicação de `ce8fa0e7-69e11f3e4d7a`](smokes.md#21122026--publicação-do-pr-689-no-cjf),
o robô acrescenta o objeto `turnstile` ao journal quando falha a espera por prontidão.
Desde a entrada ele observa a navegação de um iframe de
`challenges.cloudflare.com` (`iframe_observado`) e guarda apenas o primeiro `codigo`
de seis dígitos em erro identificado do widget no console ou em `pageerror`. Se o código
não aparecer, o campo fica ausente. `espera_ms` mede a espera após a conferência do
formulário e `tempo_esgotado` distingue o limite de 20 s de outras interrupções.
Os observadores saem ao fim da preparação. Se o token chegar, o robô descarta os sinais
mesmo que o POST falhe depois. A resposta ao Laravel permanece igual.

Para `ORIGEM_DF_RECUSOU_PEDIDO` (HTTP ≥ 400 no POST), o journal inclui `http` e
`trecho`. O CDP lê a resposta já recebida. Só uma expressão de erro reconhecida, de até
100 caracteres, pode entrar no log. Corpo desconhecido, excessivo ou indisponível resulta
em `trecho` nulo. Os dois campos são internos. Nunca registrar URL, documento, nome,
cookies, token, texto de exceção ou corpo bruto.

## Equivalência e limites

O [slug vendido](https://infosimples.com/consultas/sefaz-df-certidao-debitos/) declara a
mesma entrada e campos de controle/emissão/validade. Acervo local: três eventos200 e
três recibos sintetizados, todos com `conseguiu_emitir_certidao_negativa=false`; não foi
encontrado original oficial revendido nesses registros. Correspondência do portal/campos
é medida, comparação documental de uma entrega histórica ainda pendente. Não inferir
regularidade geral, finalidade de licitação ou cobertura de outros tipos pelo slug.

## Histórico da implantação em manutenção em 03/11/2026

Serviço `oficialdata-sefaz-df.service`, porta3020 no `oficialdata-rpa-cjf-1`, release
`/estado/sefaz-df/releases/b61ed1786bb4de45`, manifesto
`b61ed1786bb4de450248c74d3a01c2aaa00a33eaa8600f6c88f5f0c6c1906700`.
Aplicação: gerar release imutável com as dependências indicadas pelo manifesto, conferir
hashes, substituir RELEASE/REVISAO no template `docker/rpa/infra/oficialdata-sefaz-df.service.in`,
validar unit, daemon-reload e iniciar somente esse serviço. Não reiniciar o container.
Verificar GETestado200 autenticado/401 sem token, revisão e gatefalse. Em falha de deploy,
parar apenas a unitDF; preservar marcadores, PDFs e protocolos para conciliar o ato anterior.

Status técnico não prova emissão funcional ou disponibilidade contínua. Ainda não há
canário funcional recorrente DF; monitorar processo/estado não renova captcha ou sessão.
Abrir comercialmente continua uma decisão conjunta separada. Gastos reais no ledger.


## Saúde operacional sem ato emissor —03/11

Monitor passivo5min mede GETpúblico sem sessão; DF também consulta estado técnico3020.
Último PDF privado é referência histórica com hash/data/idade, sem afirmar emissão atual.
MA continua tributosSEFAZ; DF continua finalidade21/JuntoaoGDF e alvo próprio não cadastrado.
Outros desfechos, equivalência integral, volume e disponibilidade não foram ampliados pelo
monitor. Procedimento, limites e amostras no [ledger](smokes.md).
