---
status: concluido
atualizado: 2026-10-06
owner: OficialData
tags: [provedor, tjto, eproc, processos, govbr]
---

> **Memória do tribunal:** [TJTO](../tribunais/tjto.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJTO — consulta pública do eproc

## Documentos neste diretório

- [Catálogo](catalogo.md): fontes, graus e custo.
- [Smokes](smokes.md): provas, sessão e ativação.

## Contrato medido

A busca usa `https://eproc{1|2}.tjto.jus.br/eprocV2_prod_{1|2}grau/externo_controlador.php?acao=tjto@md_tjto_consulta_publica/listar`. Autenticação gov.br via `idp.tjto.jus.br/connect/authorize`; consentimento concluído com autorização expressa do usuário. **Não usa conta de advogado nem OAB para consulta.**

Encadeamento: `bash docker/rpa/ferramentas/login-humano-vnc.sh encadear --rotulo tjsp-eproc-processos --alvos tjto1,tjto2`. Preserva o Chrome e o rpa-1 existentes. Iniciar o atendente: `bash docker/rpa/ferramentas/tjto-atendente.sh`. Após reinício do container, executar o script novamente; não recriar o RPA durante homologação.

A aba CPF/CNPJ (`aba_ativa=3`) carrega `txtCpfCnpj`. A chamada DataTables é POST à ação `tjto@md_tjto_consulta_publica/buscar_processos_consulta_publica`, com hash colhido na sessão, `bolConsultar=true`, `tokenReCaptchaV2`, `start`, `length`, `draw` e colunas/ordenação. reCAPTCHA v2 sitekey `6LeU9DIpAAAAAA1cd41V-SIHh7owOwzeBQ4i3724`. Solver 2Captcha do Laravel; cookies nunca saem do Chrome. Sem stealth.

Envelope: JSON com `recordsTotal`, `recordsFiltered`, `data[]`, campos `NumProcesso`, `NomeAutores`, `NomeReus`. 25 registros nas medições iniciais; implementação solicita 100 por página e aceita `pagina`. **Não é teto da origem:** o total completo é preservado em `total_encontrado`, páginas em `paginas`. Uma ficha é aberta por página; demais registros declaram que os eventos não foram capturados nessa passagem.

Ficha por número: `/consulta_publica/{1|2}G/processo/{20 dígitos}/{informacoes_adicionais|partes|eventos}`. Capa usa rótulos, não IDs do eproc padrão. Partes por polo e eventos por número; sequência incompleta conserva declaração de janela. Mensagem “não existe ou é necessário informar a chave” é **retry**, nunca negativa. Documentos integrais continuam sujeitos à chave; não coletamos PDFs protegidos.

Implementação: `TjtoEprocPrimeiroGrauFonte`/`TjtoEprocSegundoGrauFonte` herdam a família, CNJ `8.27`, `FonteReconheceNumero` + TribunalRouter. Config em `consultas.providers.eproc.portais.tjto`; EprocProvider delega somente este tribunal ao `TjtoEprocProvider`. `TjtoFichaParser` lê contrato específico. Sem rota nova, migration ou fallback pago.

## Gates e sessão

`EPROC_TJTO_1G_HABILITADO` e `EPROC_TJTO_2G_HABILITADO` nascem **false**. Venda exige também heartbeat recente (180 s) com grau autenticado em `rpa/tjto/status.json`. Arquivos de pedido/resposta são privados, sem token/cookie no log.

Keep-alive do atendente: dois minutos por grau. A sessão da aplicação pode expirar apesar do ping: após reentrada às 03:47 UTC, viva até 04:01:32 e caída às 04:03:34 (UTC, 06/10). Isso mede aproximadamente **14–16 minutos após a reentrada observada**, não prova o teto desde o login inicial. O broker TJTO reabriu o 1º sem login humano; atendente agora tenta essa reentrada uma vez por visita, só pelo link oficial. Se chegar ao gov.br ou perder marcador, grau sai da venda. O 2º permaneceu autenticado após cerca de duas horas; não inferir duração ilimitada.

A sonda inicial lia antes de renderizar e marcou false indevidamente: não usar seus registros para duração. Sonda v2 arquivada privadamente. Nunca encerrar o Chrome `tjsp-eproc-processos` nem recriar o rpa-1.

## Validação

- [x] Fase 1 número/CNPJ nos dois graus, fixtures reais (somente nome do usuário autenticado substituído).
- [x] Testes parser, sessão/gate, resposta ambígua, sequência de eventos e total/paginação; banco `tests/phpunit-eproc.xml`.
- [x] Atendente com validação estrita de grau, ação, documento, número e página.
- [x] Gates de produção ligados e workers renovados; PIDs no ledger.
- [x] Smokes finais produção número/CNPJ nos dois graus e página 2 do 2º grau.

## Log

- 2026-10-06 — Contrato próprio medido, fontes e atendente integrados; sessão expira apesar de ping, reentrada pelo broker validada. Ver ledger para smokes finais.

O formulário é reservado por grau por até cinco minutos durante o solver; o keep-alive não o recarrega e outra consulta do mesmo grau espera via retry. A reserva usa UUID do pedido, não aceita URL arbitrária.

## TJTO além do eproc — Fase 1 em 2026-10-06

**Cobertura integral não homologada.** Eproc 1º/2º ativo não equivale a todos os acervos.
A [página oficial de certidões](https://www.tjto.jus.br/servicos/certidoes)
cita **EPROC, SPROC, SEEU e SICAP**, o último nas certidões de 2º grau. Certidões automáticas
pesquisam apenas eproc; certidões manuais abrangem os quatro. Essa afirmação não comprova
acesso automatizado, relação completa nem monitoramento dos outros três.

| Acervo | Prova de 06/10 | Situação |
|---|---|---|
| eproc 1º/2º | Atendente autenticado nos dois graus às 13:44 UTC, com reentrada automática | Entregue no escopo público medido; sessão continua necessária |
| SPROC | Link oficial no [Portal TIC](https://www.tjto.jus.br/tic); consulta pública HTTP sem login encontrada dentro do logon | [Conector histórico cível PJ ativo](../tjto-sproc/README.md) |
| SEEU | HTTP 405 AWS WAF no host principal e em `seeuintegra`; Chrome honesto direto e residencial chegou ao desafio visual | Bloqueado nesta medição: dois vouchers AWS não abriram o formulário |
| SICAP judicial | Citado oficialmente para 2º grau, sem porta de consulta localizada; hostname presumido `sicap.tjto.jus.br` não resolveu | Não homologado; DNS negativo não prova extinção do acervo |

SPROC: entrada oficial `http://sproc.tjto.jus.br/sprocinter/paginas/`; link público
`/SPROCNEWCONSULTAS/sprocprincipal.htm`. HTTPS falhou na negociação TLS, HTTP respondeu 200.
A busca `Juridico/ResConProcParte_Certidao.asp`, GET com `TXT_NOMEPARTE`, `TXT_NOMEUND`,
`TXT_CODUND`, `natureza`, devolveu **119 cadastros de partes** para o nome INSTITUTO NACIONAL
DO SEGURO SOCIAL (100 na primeira página), não 119 processos. Cadastro `1645185`, CNPJ
`29.979.036/0538-56`, declarou **209 processos**; isso não identifica a matriz pesquisada no
eproc. Amostra `2009.0005.5892-8/0`: ficha pública com **22 movimentações**, incluindo baixa
por digitalização, **sem CNJ de destino**. Formulário por número aceita protocolo antigo
`TXT_NUMERO`/`TXT_NANT`, recurso `TXT_RECURSO`, e `CMB_NUMMOV=99` para todas as movimentações.
Não fabricar CNJ nem transformar nome em confirmação documental; paginação completa foi homologada na entrega SPROC abaixo;
mapeamento protocolo antigo → processo eproc permanece pendente.

SEEU: consulta `https://seeu.pje.jus.br/seeu/processo/consultaPublica.do?actionType=iniciar`.
Chrome descartável via spawn + puppeteer.connect, sem stealth: HTTP405/“Human Verification”;
“Iniciar” abriu captcha visual. Pela saída residencial, dois `AmazonTask` devolveram vouchers
aceitos por `submitCaptcha`, mas o reload conservou o desafio (13:44 UTC). Não houve consulta
processual, débito de cliente ou chamada InfoSimples; custo dos dois vouchers não reconciliado.
A fonte existente `CnjSeeuProcessosFonte` não é entrega TJTO: só pesquisa documento, não atende
número, `tribunaisAtendidos()` vazio e gate específico desligado. Não ligar esse índice nacional
como porta genérica `8.27`: execução penal é uma fração do tribunal.

Provas HTML/PNG privadas: `assets-privados/smokes/tjto-integral-20261006/`. Chrome compartilhado
`tjsp-eproc-processos` e rpa-1 preservados; somente Chromes próprios descartáveis encerrados.
Nenhuma implementação ou gate adicional publicado antes de contrato positivo. Próximas provas:
SEEU positivo por número/documento; vínculo legado SPROC/CNJ e paginação; localização do SICAP
judicial (não confundir com SICAP-LCO do TCE). Processos não públicos dependem de autorização
específica e não entram na promessa de consulta pública integral.

- 2026-10-06 — Expansão integral medida: SPROC público positivo sem CNJ, SEEU bloqueado pelo WAF e SICAP sem porta localizada; entrega permanece restrita ao eproc homologado.

### Entrega SPROC posterior à Fase 1 — 2026-10-06

Fonte `tjto_sproc_historico` ativa por env: CNPJ exato + razão social, histórico cível PJ.
INSS matriz: 372 processos nas 19 páginas; primeira ficha 43 atos, protocolo direto 22 atos.
Histórico sem acompanhamento e sem CNJ inventado. SEEU/SICAP continuam sem homologação.
Contrato e ledger: [SPROC](../tjto-sproc/README.md).
