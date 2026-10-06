---
status: concluido
atualizado: 2026-10-06
owner: OficialData
tags: [provedor, tjto, eproc, processos, govbr]
---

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
