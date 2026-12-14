---
status: em-andamento
atualizado: 2026-12-10
owner: OficialData
tags: [provedor, sefaz-ro, cnd-estadual, descoberta]
---

# SEFIN-RO: CND estadual própria (robô com OCR pago), aberta em 10/12/2026

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Estado vigente: 10/12/2026

**Destravado em 09/12/2026, 14h12.** Chrome honesto no nó CJF **sem bloquear pedidos**, CNPJ da casa
digitado só com dígitos, captcha de imagem lido pelo OCR pago do 2Captcha (ImageToText, US$ 0,0055) e um
POST: negativa nº 20265599919863. A página **não tem widget de reCAPTCHA** (o script do Google carrega sem
chave); os não-GET são o chat `sydleone` e o Google Analytics. A causa exata do `tipo=erro` de 03/11 não foi
isolada (a guarda da época bloqueava esses pedidos auxiliares; o formato do documento também mudou).

**Robô (`src/sefaz-ro/certidao.mjs`):** reserva por pedido antes de qualquer ato; um único envio; repetir o
pedido devolve o resultado gravado; CNPJ (tipo 3) e CPF (tipo 2); OCR pago por pedido com teto mensal
`RPA_SEFAZ_RO_TETO_USD_MES` (padrão US$ 3) no livro `/estado/sefaz-ro-api/autonomo-livro.jsonl`; HTML oficial
(`original.html`) + PDF de impressão do Chrome. Rota `POST /sefaz-ro/certidao` no atendente estadual, porta
3029 no nó CJF (`infra/oficialdata-sefaz-ro.service.in`, chave em `/etc/oficialdata-sefaz-ro.env`).

**Laravel:** `SefazRoCertidaoProvider` (`sefaz_ro_certidao`), `CertidaoRoDocumento` (só negativa do próprio
alvo), `CndEstadualDiretaRoFonte` (gate `cnd_estadual_direta_ro`), `RpaClient::sefazRoCertidao`. A conferência
da impressão compara o texto sem espaços (o extrator separa letras e parte o CNPJ). A API `cnd-estadual-ro`
deixa a revenda e passa à faixa própria.

## Retomada para sessão nova — 03/11/2026

**Última evidência:** duas submissões próprias às 15h18/15h21, descritas no [ledger](smokes.md).
Capturas em `assets-privados/sefaz-estaduais-retomada1517-20261103/ro-primeiro/` e
`ro-segundo/`; a segunda contém pedido/headers/Location completos privados. Manifesto
conferido offline nesta preparação, sem nova submissão.

**Comprovado:** CNPJ=3, serviço=02, captcha PNG/texto e um POST nativo por tentativa;
302 para formulário `tipo=erro`, zero PDF/confirmação de emissão. Segundo intervalo
imagem→POST de 11,283s e JSESSIONID igual. **Hipóteses:** OCR incorreto, TTL, vínculo
interno do desafio, erro de origem ou requisito auxiliar; resposta genérica não distingue.
URL da revenda coincide, mas não prova equivalência de documento ainda inexistente.

**Tentativas e freios:** primeiro intervalo 60,375s; o segundo teste reduziu a espera,
sem alterar o desfecho. Não houve terceiro POST. Não reexecutar os scripts consumidos,
trocar captcha/solver para adivinhar, limpar marcadores ou repetir submissão automaticamente.
`docker/rpa/src/sefaz-ro/medicao.mjs` tem guardas/captura e seis testes locais; PDF sintético
não é prova funcional. Nenhum provider/fonte/API RO deve nascer de retorno presumido.

**Próxima ação:** auditoria da segunda captura/formulário/JS concluída16h20 sem causa ou
referênciaPDF. Buscar explicação verificável/referência nativa suficiente antes de terceiro
POST; não repetir a auditoria ou captcha sem dúvida nova. RO segue em descoberta e AM
avançou independentemente. Original/identidade/escopo/datas/equivalência são pré-requisitos
de provider/API; nenhum terceiroPOST foi realizado.

**Preservar:** diretórios privados, marcadores/reservas consumidos e trilha por intenção.
Os testes usaram Chrome descartável/headless no CJF, separado dos perfis humanos; não há
sessão gov.br a reconstruir para RO. Preservar nó CJF/DF 3020, principal 3000, atendentes
3018/3019 e Chromes SP/PE; não copiar cookies/headers aos docs. Gate/abertura conjunta e
ausência de fallback pago mantidos. [Ordem e autorizações](../sefaz-estaduais/caminho-proprio.md#retomada-para-sessão-nova--03112026).

- [x] Duas tentativas e critérios de parada registrados, sem novo POST nesta preparação.
- [x] Diagnóstico offline da segunda captura concluído em03/11,16h20, sem novo POST.
- [ ] Causa do erro e contrato suficiente/original antes de implementar provider/API.

Log 03/11/2026 — Retomada preparada por diagnóstico, com freio explícito antes de terceiro POST.

Diagnóstico16h20: PNG guardado é idêntico à imagem embutida e ao hash da leitura; inspeção
visual lê `592c`, exatamente o enviado. Cinco campos esperados e mesmoJSESSIONID conferidos;
scripts inline capturados só validam/habilitam tipo/documento, sem transformar captcha.
Resposta emissora302/corpo0/Locationerro continua sem explicação nem referênciaPDF. Isso
reduz dúvidas sobre pareamento, sem provar aceitação do captcha/vínculo interno ou causa de
origem. **Terceiro POST não executado**; RO continua descoberta. Log/prova no[ledger](smokes.md).

Log03/11,17h — diagnóstico adicional das capturas: Origin/Referer oficiais e Content-Typeform
conferem, cookie presente. Screenshot do retorno mostra apenas formulário reinicializado,
sem mensagem causal; o captcha novo não é o enviado. Faltam causa do ramo servidor`tipo=erro`
(log/código oficial) ou par nativo bem-sucedido da mesma versão com pedido/retorno/PDF.
Sec-Fetch não consta nos headersFetch guardados; semExtraInfo não inferir ausência na rede
nem inventar correção de cabeçalhos. Sem hipótese+mudança discriminantes, nenhum terceiroPOST.

## Documentos neste diretório

- Este README: contrato parcial e duas submissões controladas sem documento.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Ledger](smokes.md): observações,gasto e lacunas.

## Contrato parcial —02/11,22h

Entrada:`https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp`. GET público eChromium153 real no nóRPA CJF,perfil descartável/headless,
sem disfarce,credenciais,solver ou emissão;POSTs bloqueados eTLS estrito.

Form POST para `/Publico/certidaoNegativaResultado.jsp`,sem target.
Select `tipoParametro`:1IE,3CNPJ,2CPF. Campos `pCpf`, `sefin_response`required,submit
`Submit2`,hidden `servico` semvalor lido. A tela ofereceEmissão/Autenticação e texto de
imagem. ScriptreCAPTCHA também carregado; não presumir que `sefin_response` seja token
reCAPTCHA,nem herdar contratoAP/PB. Trêsrequisições auxiliares nãoGET bloqueadas,nenhuma
emissão. Não houve escolha de tipo,preenchimento ou clique.

## Estado e retomada

- [x] Formulário público medido em Chromium real sem alvo na descoberta de 02/11; dois POSTs próprios posteriores registrados abaixo.
- [ ] Medir tipos/enums,ação nativa,requisição emissora e obtenção do original.
- [ ] Conferir identidade/escopo/validade/equivalência,dedup,falha,recuperação,fila/isolamento.
- [ ] Provider/fonte/API não implementados semcontrato suficiente. Nenhumgate próprio aberto.

Próximo passo é observar a navegaçãoauxiliar necessária e o formulário nativo,sem inferir
inviabilidade porcaptcha/navegador/falha isolada. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.


## Próxima implementação —03/11

- [x] SeleçãoCNPJ3/habilitação de documento, actionrelativa e validaçãoJS medidas emChrome
  real. Captcha éPNG embutido/texto required; scriptreCAPTCHA não define o campo.
- [x] Medir hidden `servico=02` e resultado de submissão nativa: retorno302/erro genérico.
- [ ] Obter PDF e conferir escopo/equivalência antes de provider/API.

EscolhidaRO pelo acesso público funcional, sem depender das sessõesgov.br. A descoberta
não usousolver nem submeteu alvo. Log03/11 —2,592s/zeroatos/R$0; [ledger](smokes.md).
PendênciasAM e das demaisUFs preservadas na matriz estadual.

## Resultado controlado — 03/11, 15h18–15h21

Duas tentativas próprias separadas, cada uma com um POST nativo e sem repetição automática,
no Chrome descartável do nó CJF. A primeira voltou ao formulário com `tipo=erro`, sem PDF.
Após diagnóstico da sessão e do intervalo de60,375s, um teste adicional com imagem nova
reduziu o intervalo para11,283s e teve o mesmo resultado. Não houve terceiro POST.

Contrato de envio medido: `tipoParametro=3`, `pCpf=63112970000107`, captcha textual
`sefin_response`, `Submit2=Enviar`, `servico=02`, formulário URL encoded. Na segunda captura,
o pedido realmente transmitiu esses campos e JSESSIONID; seu valor permaneceu igual.
Location literal: HTTP para o formulário público com `tipo=erro`; a navegação observada
terminou em HTTPS/200. Não houve login, mensagem explicativa, PDF ou confirmação de emissão.
Isso não comprova leitura errada, TTL, vínculo interno do captcha nem inviabilidade.

- [x] Imagem/resposta, cookies e retorno registrados por tentativa; primeira sem pedido/Location brutos, segunda guarda também
  pedido/headers/Location privados para diagnóstico sem novo ato.
- [x] Motor de captura preparado em `docker/rpa/src/sefaz-ro/medicao.mjs`: alvo/serviço/captcha
  exatos, marcador antes de transmitir, bloqueio de segundo POST e TLS, Location só privado.
- [ ] Causa do erro genérico e contrato de entrega/PDF continuam abertos. Provider/fonte/API
  não foram publicados sem original conferível. Não repetir para simular sucesso.

[Contrato público da revenda](https://infosimples.com/consultas/sefaz-ro-certidao-debitos/)
reconferido sem chamada paga: mesma URL oficial, CNPJ/CPF/IE e campos de controle/datas.
Não substitui equivalência do original nem homologa outros desfechos.
Log03/11 — seis testes Node locais aprovados; duas submissões, zero documentos, gasto externo
realR$0, sem solver pago. Provas e retomada no [ledger](smokes.md); gates fechados.

## Instrumentação para a próxima hipótese —03/11,19h52

`src/sefaz-ro/rede.mjs` integrado ao guarda: registra privadamente eventosNetwork e
ExtraInfo do POST e sua cadeia de redirects, inclusive quandoExtraInfo chega antes do evento
principal. Terceiros não são persistidos; resumo só indica presença/ausência de captura,
sem cabeçalhos/cookies. Falha de gravação conhecida bloqueia transmissão no guarda.
Ausência do evento não é ausência do cabeçalho real. Não preencher a lacuna histórica por
inferência: os dois atos antigos continuam semExtraInfo, sem causa definida, semPDF.

Nove testes locaisRO e pilotoChromium contra servidor sóloopback aprovaram correlação,
headersSec-Fetch e cadeiaPOST302/GET200; zero rede/POSTSEFAZ. Instrumentação pronta não
fornece a hipótese de negócio/erro servidor que falta para terceiro ato autorizado.
Log03/11 — diagnóstico avançou na qualidade da captura futura, sem repetição às cegas;
AM prosseguiu e entregou originalHTML. Provas noledger; provider/APIRO ainda sem contrato.
