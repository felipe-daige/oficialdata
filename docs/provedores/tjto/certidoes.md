---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [tjto, certidoes, contrato]
---

# TJTO — contrato medido de certidões

> 🟢 **16/12/2026: as nove reabertas para pessoa física**, cada uma com PDF negativo conferido no verificador
> ([provas](certidoes-smokes.md)). PJ segue fechada em `config/consultas.php`.

> 🔴 **Histórico: venda SUSPENSA à mão em 20/10/2026, 19:31 BRT** (decisão do Felipe; `fora` + `origem=manual`,
> nenhum automático reabre). Nenhum lote, pedido, pendência ou assinatura aberta usava as 9 fontes; as 6
> certidões já emitidas (do Felipe, válidas até 06/12) foram preservadas. **Reativar** só depois de
> uma emissão real conferida (documento válido entregue), pelo console (`automatizar`); a porta voltar a
> responder não basta. A recuperação das sessões TJTO é de outra frente.
>
> 🔴 **20/10/2026, 18:30 BRT: a entrada deixou de ser anônima.** O GET de `cj_online` responde `302`
> para `externo_controlador.php?acao=tjto@md_tjto_logar_com_govbr/paginaLogin` nos dois graus, também
> com o cookie da primeira visita (medido do `app-1`, sem documento). A página de login ainda linka o
> mesmo `cj_online`. O provider devolve `retry` ("não entregou o formulário"); as 9 fontes seguem
> `pronta()` e "operacional" até alguém decidir. Último uso real: sucesso em 08/10. O "GET anônimo"
> da Fase 1 abaixo é histórico. Sem teste de porta: um alvo que nunca passou não pode ser validado.

> 🟢 **15/12/2026: emissão pela sessão gov.br provada no 1º grau.** Cível PF, CPF do dono: formulário,
> envio e etapa do nome pela aba logada do `tjto-atendente` em cerca de 11 s; certidão negativa, código
> conferido, validade de 60 dias, **sem o titular da sessão impresso**. O link do PDF (`idCertidao` com
> `hash`) abre **sem sessão** (200 em 1,8 s), então o PDF vem por HTTP direto; só o verificador (`acao=cj`)
> exige login. Com a sessão caída depois do envio, a entrega sai com `verificada=false` em vez de `retry`,
> que emitiria outra certidão (o #454 só fez isso no provider; a fonte ainda recusava, corrigido no mesmo dia). O CNPJ da casa vai ao requerimento manual (fora da base do CNJ). Prova em
> [smokes](certidoes-smokes.md). **Cível e criminal de 1º e 2º grau reabertas para pessoa física** em 15/12, com prova em
> cada uma; as outras cinco reabertas em 16/12 do mesmo jeito.

> **Relogin sob demanda e só pessoa física (15/12/2026, decisão do Felipe).** Cada pedido começa por
> `TjtoTransporte::garantirSessao` (ação `GARANTIR` do atendente): sessão viva segue, sessão caída reloga
> uma vez, e sem sessão nada é emitido (`retry`, nada cobrado). PJ fica fechada em `config/consultas.php`:
> o PDF diz que empresa paga despesas e o CNPJ da casa foi ao requerimento manual, embora outra PJ tenha
> saído automática em outubro. Acervos: o PDF cobre **só o eproc** do grau e exclui PROJUDI, SPROC, SEEU e
> segredo; o requerimento manual é que junta eproc, SPROC e SEEU, sem prazo.

[Catálogo](certidoes-catalogo.md) · [Provas](certidoes-smokes.md) · [Spec](certidoes-spec.md)

## Fase 1 — 07/10/2026

Entrada oficial: https://www.tjto.jus.br/servicos/certidoes. Os links são carregados pelo módulo
SmartServices, categoria 189. O emissor automático é público: o GET anônimo confirmou formulário
sem login/CAPTCHA, independentemente da sessão usada para consultas processuais.

Base por grau: `https://eproc{1|2}.tjto.jus.br/eprocV2_prod_{1|2}grau/`.
GET `externo_controlador.php?acao=cj_online`; POST à ação `cj_online`, com
`hdnInfraTipoPagina=1`, `txtCpfCnpj`, `competencia`, `sbmNovo=Consultar`.
Competências: 1 Geral, 2 Cível, 3 Criminal, 4 Falência, 5 Execuções Fiscais, 6 Tutela e Curatela.
O 1º grau oferece todas as seis; o 2º oferece somente 1/2/3. Justiça Militar (7) fora da spec.

Se a consulta ao CNJ falha, a origem devolve `cj_online_off` e exige `txtStrParte` (nome real),
limpando o documento e a competência. Repreencher os três campos. Não inventar nome, nem
interpretar essa tela como ausência de processos. Manter cookie jar isolado por operação.

Emissão retorna `window_certidao = window.open(...)`, ação
`visualizar_pdf_certidao_judicial`, `idCertidao` hexadecimal de oito caracteres; pode haver hash.
Baixar somente esse caminho/host/grau, sem aceitar URL fornecida pelo cliente. HTML 200 sem PDF
é falha. PDFs reais capturados: seis modalidades PF de 1º grau e três PF de 2º; PJ Cível, Criminal, Geral nos dois graus e Tutela/Curatela no 1º. `TextoPdf::identityH` extrai o texto oficial.
Conferir documento completo, instância, título, número, emissão e veredito antes de entregar.

Verificação: GET/POST ação `cj`, `txtCertidao=<código>`, `hdnInfraTipoPagina=1`,
`sbmNovo=Consultar`. Sucesso medido: “Consulta de certidão realizada com sucesso”, com link
para o mesmo PDF. O documento **declara validade de 60 dias**, além da janela de autenticidade;
não derivar esse prazo apenas da FAQ. Emissão usa horário de Brasília.

## Abrangência e dinheiro

O PDF automático declara eproc, polo passivo; exclui segredo/sigilo, PROJUDI, SPROC, SEEU e
falência/recuperação/insolvência com devedor no polo ativo, além das ressalvas impressas.
Não chamar de TJTO completo. A presença de processo não determina veredito criminal.

Nenhum desembolso observado na emissão cível/criminal de 2º grau. O documento ressalva que PJ
se sujeita a despesas processuais; não anunciar gratuidade irrestrita. Falência e Execuções
Fiscais PJ de 1º grau exibem exigência de boleto pago (atos 3147/3146). Manual oficial informa
até três dias úteis **após pagamento**, ainda sem smoke pago. Sem autorização de valor conhecido,
não pagar ou enviar automaticamente pedidos que gerem custas.

“Não foi possível a emissão ... EPROC” encaminha para
`https://app.tjto.jus.br/certidao/Home/Inicio?origem=eproc`. É análise manual, nunca positivo ou
negativo, nem protocolo já criado. Enquanto o requerimento não for homologado, falha reembolsável
sem reenviar/pagar, com indicação explícita do fluxo necessário.

## Requerimento manual: medido, ainda não homologado

`Home/AcessoExterno` reutilizou SSO no Chrome compartilhado e abriu `Certidao` sem novo login.
Não requer nem usa OAB. Uma aba própria foi usada; atendentes/abas reservadas preservados.
`Certidao/Solicitar` contém antiforgery token e UUID; dados PF (tipo 1) / PJ (tipo 3), grau 1/2,
modalidades em GET `Certidao/ListarDados?certidaoTipoId=<tipo>&grau=<grau>`.

Formulário PJ exige dados da empresa **e do solicitante**: CPF/nome, nascimento, RG/órgão,
estado civil, endereço, contatos, filiação/nacionalidade, conforme validações. Não preencher
com identidade fictícia. Declaração LGPD presente. Nenhum pedido salvo nesta medição; protocolo,
correlação, guia, polling e PDF manual não comprovados. Sessão manual não tem janela de expiração
medida; não herdar a janela das consultas processuais.

Estados publicados: Solicitada(1), Em Análise(2), Nada Consta(4), Nada Consta com Rol(5),
Consta(6), Retificação(7), Em Contestação(8), Contestação(9), Aprovada(10), Reprovada(11),
Substituta(12), Não Emitida(13). Nenhum desses estados foi observado num protocolo real.
O portal antigo `siscoce.tjto.jus.br/solicitacao_certidao/consulta` aceita `uid`; não misturar
seus identificadores com os do portal novo.

## Pendências e próximo passo

- [x] Formulários automáticos, consulta local, duas emissões PJ de 2º grau e verificador medidos.
- [x] Login manual distinto inspecionado desde a Fase 1, sem interromper sessões existentes.
- [x] CPF autorizado: nove PDFs; Brasil Salomão: sete PDFs PJ, incluindo 1º/Geral/Tutela.
- [ ] Dados reais completos do solicitante; orçamento oficial antes de qualquer autorização paga.
- [ ] Protocolo manual real, idempotência e retomada; guia/pagamento autorizado e PDF manual.
- [x] Homologação do motor/arquivamento/registro vigente: lotes 868/869; 9 chaves, 16 capacidades ativas.

## Log

- 2026-10-07 — Fase 1 registrada antes da implementação: cível/criminal PJ 2º com PDFs reais;
  1º e Geral encaminham ao manual nos alvos medidos, e custas PJ 4/5 impedem descoberta paga.

- 2026-10-07 — Ampliação da Fase 1: CPF autorizado emitiu nove negativas; Brasil Salomão sete. INSS mantém encaminhamentos manuais. A [Portaria 02/2023](https://wwa.tjto.jus.br/elegis/Documentos/Imprimir/3368), arts. 3/47, confirma custas PJ e validade de 60 dias. Solicitante manual real deve ser identificado; CNPJ não substitui gov.br nem seus campos PF. Não usar o CPF do operador como identidade padrão de todos os clientes.

## Implementação e operação

`TjtoCertidoesProvider` usa CookieJar por operação e só segue o **302 relativo** medido para `cj_online_off&mensagem=S`. Documentos são validados e conferidos antes de sucesso. `TjtoCertidaoFonte` normaliza, o job arquiva os bytes privados e `CertidaoRegistro` grava vigência. Falência/Execuções Fiscais PJ também têm trava estrutural, mesmo com env incorretamente ligado.

Gates: `TJTO_CERTIDOES_{CIVEL|CRIMINAL|GERAL|FALENCIA|EXECUCAO_FISCAL|TUTELA_CURATELA}_{1|2}G_{PF|PJ}_HABILITADO`. Só nove modalidades/graus de formulário são registradas; 16 capacidades habilitadas, conforme matriz. Custo observado R$ 0; preço final é o do `CatalogoFontesAvulsas`, com categoria, plano, acordo e cota. O config base de R$ 1,00 não é cotação: a vitrine desta homologação mostrou R$ 4,90 cheio/R$ 0,10 para a conta, e a cota levou o lote a R$ 0. Atualizar config em app/workers/scheduler e `queue:restart` quando mudar gates/código. Sem nova rota/schema/migration.
