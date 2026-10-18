---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [tjgo, certidoes, contrato, homologacao]
---

# TJGO — certidões

<a id="atendimento-e-orcamento--15102026"></a>

## Atendimento e orçamento — 15/10/2026

Usuário autorizou oferta **com atendimento e custas aprovadas**, preservando a restrição de não pagar/emitir testes. As seis negativas automáticas mantêm seus contratos. As treze modalidades de [catálogo](catalogo-operacional.md#modalidades-com-orcamento--15102026) seguem um fluxo separado, sem entrar na seleção/cobrança automática das consultas.

Autoridades: `CertidoesAssistidas` (modelos/pessoas/nome), `TjgoCertidaoAssistidaFonte` (registro/roteiro), `OrcamentoCertidao` (máquina e cobrança), `TjgoCertidaoAssistidaController` (conta/validação). Provider declarado `assistido`; nenhuma chamada à origem na solicitação. `pronta()` e `aplicavelPara()` são falsas por desenho: comprar exige orçamento e aceite próprios. Estado comercial `orcamento`/“Sob consulta”, CTA “Solicitar orçamento”, sem preço grátis ou inclusão em franquia. FontePrecoDinamico identifica repasse; preço genérico não autoriza venda.

Reutiliza `certidao_pedidos` e suas colunas JSON, sem migration:

1. Cliente escolhe modalidade e cadastro próprio (cliente/participante), comarca/unidade e finalidade. PF exclusivo exige mãe/nascimento; análise manual exige área; narrativa/execução exigem processo; prática exige OAB, período/tipo declarados. Nome e documento vêm do cadastro validado e congelam no pedido.
2. Estado `orcamento`, sem lote, débito, prazo de emissão, captcha, guia, pagamento ou e-mail ao tribunal. Reenvio de mesma fonte/alvo retorna pedido aberto existente; cancelar permite novo pedido. Estes estados ficam fora do sweep.
3. Admin cota custas reais e serviço em campos distintos, com referência da custa, distribuidor, escopo, prazo (1–90 dias corridos) e validade da cotação (1–30 dias). Estado `aguarda_aprovacao`; versão UUID muda a cada cotação. Não generalizar R$77,53 das prévias anteriores.
4. Cliente aceita o valor/escopo e a versão vigente. Lock transacional, conta/alvo, saldo/cota de membro e expiração conferidos; débito único ligado a lote e resultado. Sem aceite, saldo ou cotação válida não há cobrança. Custas são repasse fora da franquia. Após aceite, `solicitada`, trilha assistida existente, preço real congelado para estorno.
5. Operador reconcilia guia existente, emite/paga manualmente nos limites aprovados e registra guia, data, valor igual às custas aprovadas, recibo PDF privado e protocolo. O sistema apenas registra pagamento **já realizado**, não emite guia nem executa pagamento bancário. Ledger `tjgo_custas`, conta do cliente/lote/fonte; reenvio não duplica. Recibo acessível somente a admin autenticado. Não registrar guia não paga como despesa.
6. Equipe confere identidade, grau, natureza, conteúdo e autenticidade; upload exige declaração dessa conferência. Documento descritivo pode ser `Emitida` sem veredito presumido, ou Negativa/Positiva conforme documento. PDF arquivado e registrado no motor existente, sem validade presumida. Timeout usa preço congelado e estorno do motor; documento posterior ao estorno não recobra.

Rotas cliente: GET/POST `/app/consultas/tjgo-atendimento`, POST `/{pedido}/aprovar`, POST `/{pedido}/cancelar`. Cotação: POST `/app/admin/atendimento-assistido/{pedido}/cotar-tjgo`; recibo: GET `/{pedido}/comprovante-tjgo`, ambos admin. Protocolo/entrega usam as rotas assistidas existentes. CSRF, autorização da conta/módulo e somente leitura herdados. API pública de emissão não criada.

Limites: o portal publica modelos e encaminha positivas ao distribuidor; atendimento não prova emissão automática nem prazo oficial. Licitação não promete documento falimentar separado sem confirmação do conteúdo. Isenção, competência e requerente reais devem ser conferidos pela equipe; não inferir interesse pessoal. A guia SANEAGO anterior segue **não paga**, sem nova autorização de desembolso por esta oferta. Provas desta entrega são testes isolados e revisão visual, não compensação/PDF real das modalidades pagas.


[Ficha](README.md) · [Ledger](smokes.md) · [Catálogo](catalogo-operacional.md)

## Estado verificado e venda

**14/10/2026 — prioridade do usuário: disponibilizar a oferta comprovada aos clientes.** Runtime de conta não admin confirmou as quatro negativas PF e duas PJ selecionáveis/disponíveis, com requisitos PF de nome/mãe/nascimento. Gates produtivos já ativos; nenhuma nova emissão ou custas nesta conferência. As modalidades assistidas abaixo continuam como ampliação, sem impedir a venda das seis automáticas. [Prova comercial](smokes.md#2026-10-14--oferta-das-seis-negativas-para-clientes).

**Seis negativas automáticas liberadas (PF 1º/2º e PJ 2º)** após emissão de PDF e conferência do
original em `CertidaoPublica`: cível/criminal PF e cível/criminal PJ. As seis modalidades estão registradas e selecionáveis para a pessoa correspondente. PJ 1º grau, positivas, narrativa
ou guias não estão integradas como emissão automática. Nenhuma cobertura integral anunciada.

Transporte/provider/fonte exclusivos de certidões, independentes da busca de processos:
`CertidaoTjgoConsulta`, `CertidaoTjgoTransporte`, `CertidaoTjgoDocumento`,
`TjgoCertidoesProvider` e `TjgoCertidaoFonte`. Não há migration, alteração de fonte fiscal,
provider/parser processual, fallback pago ou pagamento de custas.

Gates individuais `TJGO_CERTIDOES_{CIVEL|CRIMINAL}_{1G_PF|2G_PF|2G_PJ}_HABILITADO`, default `true`,
mais allowlist comercial. Desligar qualquer gate interrompe aquela modalidade sem nova emissão.
Entradas em grupo de certidões, nomes, esfera/UF, requisitos PF, custos e comprovantes reutilizam
as autoridades existentes. Preço segue categoria/plano/acordo vigente; não se alteraram preços
ou regras de outras fontes. Custo operacional estimado R$ 0,03 por emissão/conferência, distinto
das custas do tribunal: até dois Turnstile, amostra US$ 0,0012/tarefa, mais saída residencial.
O saldo instantâneo do solver não é fatura individual nem comprova tarefa grátis.

## Entrada e transporte

Base fixa: `https://projudi.tjgo.jus.br/`.

| Chave | Pessoa/grau/área | GET | Situação |
|---|---|---|---|
| `certidao_tjgo_civel_1g_pf` | PF, 1º, cível | `CertidaoNegativaPositivaPublica?PaginaAtual=1&TipoArea=1` | Liberada |
| `certidao_tjgo_criminal_1g_pf` | PF, 1º, criminal | Mesmo endpoint, área 2 | Liberada |
| `certidao_tjgo_civel_2g_pf` | PF, 2º, cível | `CertidaoSegundoGrauNegativaPositivaPublica?PaginaAtual=1` | Liberada |
| `certidao_tjgo_criminal_2g_pf` | PF, 2º, criminal | Mesmo endpoint, área 2 no POST | Liberada |
| `certidao_tjgo_civel_2g_pj` | PJ, 2º, cível | `CertidaoSegundoGrauNegativaPositivaPublicaPJ?PaginaAtual=1` | Liberada |
| `certidao_tjgo_criminal_2g_pj` | PJ, 2º, criminal | Mesmo endpoint, área 2 no POST | Liberada |

POST no mesmo endpoint, sem query: `PaginaAtual=3`, `PaginaAnterior=null`,
`TituloPagina=null`, `TipoArea=1|2`, `imgSubmeter=Gerar Certidão`.
PF: `Nome`, `Cpf`, `NomeMae`, `DataNascimento` (`dd/mm/aaaa`). A entrada aceita
`data_nascimento` ou `birthdate`, este último usado pelo cadastro/formulário comum.
PJ: `RazaoSocial`, `Cnpj` numérico. Documento tem validação local de dígitos verificadores;
nome, filiação e nascimento são reais/declaratórios, nunca preenchidos por suposição.
**2º grau não pede comarca.** PF 1º exige `Id_Comarca`/`Comarca` no POST: emissor oficial Goiânia (`12`) preenchido internamente, sem inferir domicílio. Os PDFs cível/criminal medidos declaram **TODAS AS COMARCAS**, confirmado no original. Cliente não precisa descobrir comarca. Parser recusa PDF sem essa abrangência; não anuncia cobertura de acervos anteriores a maio/1996.

Form/action/campos/área/sitekey conferidos antes do captcha. Turnstile medido:
`0x4AAAAAABeYdOewv6AT0dzB`; POST com `g-recaptcha-response` e `cf-turnstile-response`.
Cookie jar novo por operação, redirects desabilitados e mesmo IP residencial do solver.
GET pode retornar `FORMULARIO_CONFERIDO`; POST investigativo permanece evidência bruta.
Execução comercial exige as duas etapas documentais abaixo antes de responder sucesso.

## PDF, identidade, abrangência e validação

POST das seis modalidades medido com PDF direto, sem link HTML intermediário. Parser exige
título negativo, corpo `NADA CONSTA em tramitação`, natureza correspondente, grau, identidade,
código repetido e data/hora, gratuidade e abrangência. PF confere também mãe e nascimento.
Nome/documento são comparados com a entrada; afirmação declaratória do tribunal não substitui
conferência da titularidade. PDF ilegível/layout desconhecido ou resposta ambígua não é negativa.

As quatro modalidades de 2º grau cobrem SSG, Processo Digital e competência da Justiça Militar Estadual de **2º grau**.
Cíveis PF/PJ e criminal PJ excluem SEEU. **Criminal PF consulta SEEU no corpo do PDF medido**;
não transpor essa cobertura a outra modalidade ou ao conector de processos.
Nenhuma amostra expressa prazo oficial de validade: registro `valida_ate=null`, sem inventar
30/60/90 dias. Não representa certidão de todos os graus/acervos.

`CertidaoPublica`: GET de formulário `method=post`, `action=CertidaoPublica`;
POST `PaginaAtual=3`, `PaginaAnterior=null`, `codCertidao=<12 dígitos>` e novo Turnstile.
Devolve PDF original, não certificado de autenticação separado. Conferem código, identidade,
modalidade, data/hora e abrangência entre emissão e original. Bytes diferem no rodapé; não exigir
igualdade binária. Até dois captchas por execução; não seguir URL arbitrária/login/redirect.

`TextoPdf::identityH(..., winAnsi: true)` aplica o encoding explícito WinAnsi das fontes Type1
medidas, preservando acentos de nomes/mães. Opt-in não altera os leitores existentes;
sem encoding suportado o parser recusa em vez de completar letras desconhecidas.

`FonteDocumentoVigente`, `ComprovanteArquivador` e motor comuns arquivam PDF em disco privado e
registram certidão. Sem vigência oficial não há reuso baseado em prazo fictício.
Retorno manual do TJGO é fatal/estornado pelo motor, sem certidão, pedido ou protocolo inventado.

## Manual e custas

**Retomada PJ1 em14/10 à noite (15/10 UTC):** usuário pediu priorizar a entrega PJ de1º grau. Modelo33056, formulários PJD cível/criminal, JS de emissão e gerar boleto revalidados por GET200, sem identidade, solver, emissão ou pagamento. Guia exige área, nome/CNPJ, comarca/distribuidor; dados do alvo/competência solicitados antes de emissão real. Gov.br/PDPJ não substitui esse requerimento da certidão TJGO. Prova privada `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-20261014/pj1-retomada-20261015.json`.

**Teste posterior SANEAGO autorizado:** POST real cível PJ1 no PJD exigiu Número do Requerimento (Guia), sem PDF de certidão. Modelo33056/áreaCível/Goiânia12/distribuidor898 confirmou préviaR$77,53 e emitiu uma guia DUAJ em PDF após OCR do código da origem. Emissão final: POST `GuiaEmissaoPrevia`, campos hidden de `GuiaPreviaCalculoForm`, `PaginaAtual=1`, `PassoEditar=1`, `textoDigitado` real e `imgEmitirGuia=Imprimir`; mesmo cookie jar da prévia. Confirmação pelo número/CNPJ/área/total no PDF, sem depender de `Id_GuiaEmissao` HTML. **Guia não é certidão.**

`GerarBoleto`: GETPaginaAtual4 + Turnstile; POSTPaginaAtual2/PassoConsultar1/numeroGuiaConsulta completo confirmou guia/valor e devolveu cadastro obrigatório do pagador. Campos: tipoPessoaJ/F, RazaoSocial/Cnpj ou Nome/Cpf, Logradouro/Bairro/Cidade/Uf/Cep, novo Turnstile. Botão nativo Atualizar submete PaginaAtual6/PassoEditar8; etapa preparada, ainda **não executada**. Revisão automática recusou envio dos dados reais da empresa própria e geração final do boleto por considerar essa autorização específica ausente; confirmação solicitada. Sem pagamento, compensação, atendimento ou certidão; PJ1 permanece não liberada. Auditoria privada `saneago-pj1-auditoria.json`.

O mapeamento atualizado das modalidades restantes, formulários, comarca/distribuidor e critérios
de liberação está em [Mapa de fechamento](#mapa-de-fechamento--guias-e-atendimento-08102026).

Cível PJ 2º do Banco do Brasil retornou `mensagemErro` com “Essa certidão não pode ser emitida
de forma automática” e orientação ao distribuidor de 2º grau. Resposta reconhecida como
`REQUERIMENTO_MANUAL`; **não prova positiva, homonímia ou tarifa**. Outro CNPJ emitiu negativa
cível gratuita, logo não se pode inferir que toda cível PJ seja paga/manual.

[Portal oficial](https://www.tjgo.jus.br/index.php/processos/emissao-de-certidoes) encaminha
positivas ao distribuidor. PJ 1º exige distribuidor/guia; link antigo retornou 404 na investigação.
`CertidaoGuia` em geral consulta cópia emitida pelo distribuidor, com exceção narrativa.
Narrativa, licitação/falência/recuperação, autoria, execução, interdição e prática forense têm
caminhos próprios, sem contrato de emissão/entrega homologado nesta implementação.

Quando contratados, reutilizar `AtendimentoAssistidoProvider`, `CertidaoPedidoService` e pagamento
de origem existentes. Encaminhamento não autoriza custas. Nenhuma guia foi paga nesta frente;
a autorização R$ 0,30 dos smokes de processos não foi consumida por certidões.
[FAQ](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic)
e [localizador](https://projudi.tjgo.jus.br/CertidaoPublica) completam as referências oficiais.

## Smoke e verificações

`tjgo:certidao-smoke --entrada=/tmp/tjgo-certidao.json`: JSON privado com pessoa/grau/tipo/alvo.
Sem `--token-arquivo` faz somente GET, sem solver. Token explícito permite POST investigativo,
sem cobrança de cliente e sem declaração automática de homologação. Evidência privada em
`storage/app/private/smokes/tjgo-certidoes/<uuid>/`; manifest sem identidade/token/headers/cookies.
Remove eventual token ecoado antes de salvar. PDF pode conter identidade: nunca publicar.

- [x] Quatro modalidades 2º: emissão, identidade/tipo/grau/abrangência e original conferidos.
- [x] Parser estrito, fonte/provider, catálogo e arquivamento/registro/estorno.
- [x] 34 testes TJGO (334 assertions): seis famílias, identidade/acento/filiação, contratos,
  ambiguidade/manual, custo/estorno e motor. Com regressões PDF: 63 testes/468 assertions.
- [x] Catálogo visual em PF/PJ, desktop/celular, claro/escuro e alternância de tema.
- [x] PF 1º: emissor oficial, PDF TODAS AS COMARCAS/desde 05/1996 e localizador conferidos; catálogo e motor testados.
- [ ] PJ 1º/positivas/narrativa/guia e distribuidor: custas autorizadas em10/10; emissão/pagamento/entrega reais ainda pendentes.
- [ ] Prazo oficial de validade; manter nulo até comprovação.

Teste geral de chips: falha em 12 rótulos existentes de TJTO/TRF3/TRF6; nenhum TJGO entre as falhas. Não alteradas fontes de outras frentes.

Fixtures PJ são PDFs públicos reais; PF usa contrato real com identidade sintética nos testes,
originais/conferência PF exclusivamente privados. Ledger registra tarefas e hashes reais.

## Log

- 2026-10-08 — Preparação de seis candidatas bloqueadas e smoke GET; sem emissão inicial.
- 2026-10-08 — Cível PJ Banco do Brasil encaminhada ao distribuidor, sem tarifa comprovada.
- 2026-10-08 — Criminal PJ Banco do Brasil: negativa gratuita e original conferidos.
- 2026-10-08 — Cível PJ e cível/criminal PF emitidas/conferidas; quatro negativas 2º liberadas
  por autorização de revenda, preservando distinção SEEU, validade nula e estorno manual.
- 2026-10-08 — Smoke adicional com CPF próprio explicitamente autorizado: cível/criminal PF 2º emitidas e verificadas pela implementação final, sem mocks; identidade e PDFs somente privados, provas/custos no ledger.

## Primeiro grau PF — contrato medido e liberado em 08/10/2026

Cível/criminal negativas emitidas com CPF próprio explicitamente autorizado. Emissor selecionado
Goiânia/12, obtido por GET AJAX oficial `PaginaAtual=1632`, `Passo=1`, `nomeBusca1=GOIANIA`.
Isso é encaminhamento técnico de emissão, não residência ou limitação da pesquisa: **ambos PDFs
expressamente TODAS AS COMARCAS**, conferidos no localizador. Sem custas de origem.

Cível: bancos informatizados de primeiro grau, ações em andamento desde 05/1996, incluindo
execuções patrimoniais/fiscais, falências/concordatas/recuperação/insolvência na redação do PDF.
Segredo de justiça e jurisdição voluntária não positivam; exclui SEEU. Não vender como emissão
PJ de falência nem como documento separado dessas espécies.
Criminal: ação penal/execução penal em andamento, desde 05/1996; inclui Auditoria Militar,
JECrim e SEEU. Somente ações penais/execuções positivam, conforme documento.
Ambas sem prazo oficial de validade expresso. Mesma conferência identidade PF e original,
arquivamento/registro/estorno comuns. Requisitos de contratação: nome, CPF, mãe e nascimento.

- 2026-10-08 — PF 1º cível/criminal emitidas e localizadas; parser/normalizer e motor testados,
  gates/catálogo liberados, abrangência TODAS AS COMARCAS conferida. PJ 1º permanece manual/com custas.

## Mapa de fechamento — guias e atendimento (08/10/2026)

**Inventário do catálogo público completo: 12 modelos de guia conferidos por GET HTTP 200.**
Isto prova formulário disponível, não guia gerada, compensação, certidão emitida ou homologação.
Nenhum POST, pagamento, captcha resolvido ou contato com cartório nesta rodada. Seis negativas
automáticas continuam com a homologação anterior; todas as modalidades abaixo permanecem fora
da venda até medir a entrega correspondente.

Evidência: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-certidoes-mapeamento-20261008/manifest.json`, HTML dos modelos,
scripts públicos e respostas de seleção. Manifest contém URL, status, campos e SHA-256;
os HTML desta rodada não contêm dados de requerente preenchidos.

### Modalidades e contrato de entrada observado

Para cada ID abaixo, formulário público:
`https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=<ID>&PaginaAtual=2`.
Form `guiaGenerica`, `method=post`, `action=GuiaEmissaoPrevia`.
Campos observados são os específicos visíveis; blocos genéricos de processo/atualização de valor
também aparecem em diversos modelos e não provam que todos sejam obrigatórios.

| Serviço | Modelo | Campos específicos | Caminho de entrega / o que falta provar |
|---|---|---|---|
| Negativa/positiva PJ 1º, cível ou criminal | [33056](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=33056&PaginaAtual=2) | `meta_AreaRadio`, `meta_Area`, `meta_Nome`, `meta_Cnpj`, comarca/distribuidor | Guia + distribuidor. Medir conteúdo, área, grau, abrangência, PDF e validação; prioridade 1 |
| Licitação; falência/concordata/recuperação | [32156](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=32156&PaginaAtual=2) | `meta_Nome`, `meta_Cnpj`, comarca/distribuidor | FAQ indica guia/distribuidor. A descrição do formulário fala em participação em licitação: exigir confirmação do conteúdo falimentar, não equiparar pelo título |
| Negativa/positiva PF 1º assistida | [32150](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=32150&PaginaAtual=2) | Área, nome/CPF/mãe/nascimento, interesse pessoal/finalidade, comarca/distribuidor | Para requerimento manual; não substitui as negativas automáticas gratuitas já homologadas |
| Negativa/positiva PF 2º assistida | [34957](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=34957&PaginaAtual=2) | Mesmos dados PF/área/finalidade e seleção do distribuidor | Medir encaminhamento ao distribuidor de 2º; negativas automáticas existentes continuam independentes |
| Negativa/positiva PJ 2º assistida | [34956](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=34956&PaginaAtual=2) | Área, `meta_Nome`, `meta_Cnpj`, comarca/distribuidor | Para emissão recusada/positiva; não concluir que toda PJ 2º paga custas |
| Autoria PF | [32755](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=32755&PaginaAtual=2) | Nome/CPF/mãe/nascimento, comarca/distribuidor | Certifica autoria de processos; medir PDF e definição de autoria |
| Autoria PJ | [32855](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=32855&PaginaAtual=2) | Nome/CNPJ, comarca/distribuidor | Mesmo caminho assistido; medir escopo por pessoa jurídica |
| Execução | [32355](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=32355&PaginaAtual=2) | `Id_Processo`, `ProcessoVinculado`, comarca/distribuidor | Descrição: processo de execução ativo e com despacho. Não confundir com negativa criminal/execução penal por CPF |
| Interdição | [30494](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=30494&PaginaAtual=2) | Nome/CPF/mãe/nascimento, interesse pessoal/finalidade, comarca/distribuidor | Medir certidão e eventual isenção, sem escolher interesse pessoal por conveniência |
| Prática forense | [24317](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=24317&PaginaAtual=2) | `meta_TipoRadio`/`meta_Tipo` (Quantitativa ou Normal/Detalhada), mês/ano inicial/final, `meta_Oab`, `meta_OabComplemento`, `meta_OabUf`, interesse pessoal, comarca/distribuidor | Dois conteúdos no mesmo modelo. Anos vêm preenchidos com 2024 no GET: nunca reutilizar esse default como período pretendido |
| Narrativa digital com custas | [22547](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=22547&PaginaAtual=2) | Processo vinculado (`Id_Processo`/`ProcessoVinculado`), `meta_Nome` e `meta_Cpf` do requerente | Candidata à emissão online após compensação, via `CertidaoGuia`; falta medir guia, reconhecimento, PDF e validação |
| Narrativa de processo físico | [36057](https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo=36057&PaginaAtual=2) | `ProcessoFisico`, `Comarca`, `Serventia`, `meta_Nome` obrigatórios; campos de documento conforme formulário | Guia própria, não estender a automação digital ao legado físico; entrega ainda não medida |

Identidade PF nos modelos: `meta_Nome`, `meta_Cpf`, `meta_DataNascimento`, `meta_NomeMae`.
Área: valores declaratórios `Cível`/`Criminal` em `meta_AreaRadio`, copiados para `meta_Area`;
não usar o `TipoArea=1/2` da emissão automática nestas guias por analogia.
Interesse pessoal: `meta_InteressePessoalRadio` (`Sim`/`Não`), `meta_InteressePessoal`,
e `meta_Finalidade` nos modelos que exibem finalidade.

Botão de **prévia do cálculo** altera `PaginaAtual=8` e chama `verificaCamposObrigatorios()`
em `js/GuiaMontada.js`. Não executado. Não há contrato medido de emissão final, linha digitável,
Pix, validade/vencimento da guia ou pagamento. Formulário de guia GET não exibiu Turnstile;
isso não prova ausência de captcha na sequência. Modal genérico de certificado no rodapé
também não prova que o requerente precisa de A1/A3 para esta operação pública.

### Comarca: como ajudar sem adivinhar abrangência

Campos comuns: `Id_Comarca`/`Comarca`, `Id_Serventia`/`Distribuidor`.
Há busca de distribuidor filtrada por comarca e área. GET medido:
`GuiaEmissaoPrevia?AJAX=ajax&Passo=1&PaginaAtual=1682&nomeBusca1=&PosicaoPaginaAtual=0&filtroTabela=12&filtroTabela2=Cível`
(área codificada na URL). Retornou `898` = Goiânia - Distribuidor Cível e `1873` = Divisão de
Distribuição do Tribunal. Com `Criminal`: `4693` = Goiânia - Distribuidor Criminal e novamente
`1873`. **A lista admite unidades de graus diferentes; não selecionar o primeiro item.**

O autocomplete genérico `Comarca?AJAX=ajax&Passo=1&PaginaAtual=2...` retornou HTTP **555**
com mensagem de sessão expirada na sondagem anônima. Alternativa pública já medida:
`CertidaoNegativaPositivaPublica?AJAX=ajax&Passo=1&PaginaAtual=1632&nomeBusca1=GOIANIA&PosicaoPaginaAtual=0&tempFluxo1=undefined&tempFluxo2=undefined`
→ Goiânia `12`, Aparecida de Goiânia `3`. IDs conferidos, sem emissão. Termo GOIANIA retorna
ambas: comparar o nome integral. Não habilitar uma dependência do endpoint 555 como se funcionasse.

Proposta para o pedido assistido: localizar município da sede (PJ) ou domicílio informado (PF)
como **sugestão**, consultar a unidade na [agenda oficial](https://sigo.tjgo.jus.br/agenda-eletronica)
ou [lista de distribuidores](https://docs.tjgo.jus.br/institucional/departamentos/software/cartorios.html),
e confirmar com o operador o distribuidor, competência e abrangência antes da guia.
Sede fora de GO não determina comarca goiana. Comarca emissora PJ ainda não foi provada como
pesquisa estadual: PDF/atendimento deve confirmar esse ponto. A seleção técnica Goiânia/12
das negativas PF automáticas só é válida porque seus PDFs expressam todas as comarcas.

### Custas: referência oficial e prévias de cálculo

Fontes vigentes consultadas:
[Provimento Conjunto 179/2025, tabela para 2026](https://www.tjgo.jus.br/files/2026/01%20-%20Janeiro/Provimento%20Conjunto%20179-2026.pdf)
e [Taxa Judiciária, atualização de 2026](https://www.tjgo.jus.br/index.php/processos/taxa-judiciaria).

- Outras certidões: item **16.II** no 1º grau e **4.II** no 2º: **R$ 57,54** na tabela.
- Indicador 06 da taxa judiciária (certidões extraídas de livros/processos/documentos): **R$ 19,99**.
- Modelos de 1º/específicos exibem `qtd_item_1_9025` (16.II) e `qtd_item_1_191` (taxa), quantidade 1.
  Negativa/positiva 2º assistida exibe `qtd_item_1_9005` (4.II) e `qtd_item_1_191`, quantidade 1.
- A soma dos dois itens é **R$ 77,53**. As prévias abaixo confirmam o total em seis modelos;
  nos demais, permanece referência sem prova de incidência integral. Interesse pessoal/isenção,
  finalidade e itens efetivos precisam ser conferidos na prévia. Não cadastrar preço comercial
  por analogia com modalidade ainda não cotada.

**Atualização da rodada de custos (08/10/2026):** executadas somente prévias gratuitas por
POST `PaginaAtual=8`, sem clicar em Emitir e Imprimir, gerar boleto ou pagar. O total de
**R$ 77,53 (57,54 + 19,99)** foi confirmado nas prévias abaixo, quantidade 1 de cada item,
sem isenção. CNPJ público do Banco do Brasil nas modalidades PJ; narrativas sem requerente
preenchido. Prévia não é guia final nem certidão; não prova resultado positivo/negativo.

| Modalidade | Valor de origem | Evidência atual |
|---|---|---|
| Seis negativas automáticas PF 1º/2º e PJ 2º já vendáveis | R$ 0,00 de custas | PDFs/originais homologados anteriormente; captcha/proxy são custos operacionais separados |
| PJ 1º cível | R$ 77,53 | Prévia 33056 com CNPJ público e distribuidor cível 898 |
| Licitação | R$ 77,53 | Prévia 32156; conteúdo falimentar/recuperação ainda precisa de confirmação na entrega |
| Autoria PJ | R$ 77,53 | Prévia 32855 |
| Negativa/positiva PJ 2º assistida, cível | R$ 77,53 | Prévia 34956, unidade do Tribunal 1873; não aplicar à negativa automática gratuita |
| Narrativa digital / física | R$ 77,53 cada | Prévias 22547 e 36057 sem requerente; não comprova emissão possível sem processo/identidade |
| Autoria PF, interdição, negativa/positiva PF 1º/2º assistida cível | R$ 77,53 cada | Prévias 32755, 30494, 32150 e 34957 confirmadas após autorização específica de uso da identidade; sem isenção |
| Prática forense | R$ 77,53 de referência | Falta OAB/complemento/UF, tipo e período autorizados para cálculo válido |
| Execução | R$ 77,53 de referência | Prévia sem processo recusada com Informe um Processo; falta processo autorizado e cálculo válido |
| Homonímia / narrativa isenta ou específica | Não determinado para o caso | Depende de finalidade/isenção/unidade; não atribuir automaticamente R$ 77,53 |

Área criminal PJ assistida não recebeu prévia própria: mesmos itens de formulário, R$ 77,53
é referência para essa área até cotação específica. As prévias sem alvo, mesmo HTTP 200,
retornaram erro em vários modelos; HTTP 200 sozinho não confirma valor. Formulário de cálculo
oferece Emitir e Imprimir e orienta gerar boleto após emissão; **esses passos não foram executados**.
Não foi emitida linha digitável nem confirmado Pix. Nenhum preço comercial/gate mudou.

Evidências de custos em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-certidoes-custos-20261008/manifest.json` e HTMLs.
Validação local conferiu hashes, `PaginaAtual=8`, Total da Guia e ausência de pagamento/captcha.
Tentativa de conferir prévias PF com os dados pessoais anteriormente autorizados foi recusada
pela revisão automática por escopo distinto; não executada naquela rodada. **Após autorização
expressa do usuário apenas para cálculo gratuito**, as quatro prévias PF acima retornaram
HTTP 200/Total da Guia R$ 77,53. Arquivos com identidade exclusivamente privados, modo 0600;
manifest sem CPF/nome/filiação/nascimento. Nenhuma guia final/pagamento/solver executado.
São agora **dez modelos com total confirmado em prévia**, com as ressalvas por área/isenção e
identificação; execução e prática forense permanecem referência, homonímia não foi cotada.

Prazos da [FAQ](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic):
PJ 1º tem compensação estimada de **2–72 horas**, depois atendimento do distribuidor escolhido;
narrativa digital paga tem compensação estimada de **15 minutos**, sem medição local de SLA.
Prazo bancário não é prazo de entrega. Narrativa isenta depende de serventia; conteúdo específico
depende de petição. Homonímia exige qualificação/declaração na unidade competente, com referência
de até 15 dias úteis na FAQ; recusa automática não é prova de positiva ou homonímia.

### Entrega, validação e reaproveitamento do motor

**Divergências oficiais a resolver na homologação assistida:** o
[Código de Normas](https://docs.tjgo.jus.br/corregedoria/CodigoDeNormasDoJudicial.pdf), art. 84 §2º,
prevê negativa eletrônica gratuita para PF/PJ, enquanto a FAQ atual §15.2 orienta PJ 1º à taxa
e distribuidor; o endpoint automático PJ 1º antigo retornou 404. Registrar a orientação efetiva
da unidade e a prévia por modalidade antes de pagar ou estabelecer custo. Esta divergência não
autoriza afirmar que guia PJ seja gratuita nem que a tabela incida em todo caso.

Homonímia: art. 99 e anexos II/III do Código trazem formulário de solicitação e declaração.
Solicitação pede nome do alvo, nome/CPF/telefone/e-mail/endereço/CEP do solicitante, processos,
comarca/vara e assinatura; declaração pede filiação e nascimento. O anexo cita 5 dias úteis e
retirada pessoal, mas a FAQ atual cita até 15 dias úteis. Confirmar prazo e entrega remota com a
unidade; não cadastrar SLA comercial com uma dessas referências isolada. Art. 99 §2º prevê
consulta estadual para negativa com ocorrência de homonímia, sem provar a abrangência de
outras espécies PJ. Nenhum desses formulários foi protocolado nesta rodada.

`CertidaoGuia` observado: `numeroGuia` completo incluindo série; `TipoCertidao=O|R`
(Online/Relatório), Turnstile e POST. Com exceção da narrativa com custas, é **cópia de certidão
já expedida pelo distribuidor**. Não chamar esse formulário de emissão automática PJ 1º.
`CertidaoPublica` continua como localizador por código; verificar se o PDF manual recebido tem
código/validação compatíveis antes de reutilizar o contrato das seis negativas.

Peças existentes verificadas no código e nas rotas, sem novo consumidor TJGO nesta rodada:

- `Assistido/AtendimentoAssistidoProvider` gera protocolo **interno**, não protocolo do tribunal.
- `CertidaoPedidoService` e `FonteAtendimentoAssistido` sustentam requerimento/acompanhamento;
  `/app/admin/atendimento-assistido` possui listagem e ações de protocolar, entregar e avisar.
- `Pagamentos/PagamentoOrigemResolver`, `GuiaPendente` e `PagamentoAssistido` sustentam custas
  assistidas. `PagamentoAssistido` preserva `linhaDigitavel` em `dados.linha_digitavel` desde13/10; boleto sem Pix e repetição testados. Consumidor TJGO de guia/emissão continua pendente.
- `ComprovanteArquivador`, `CertidaoRegistro`, validade e estorno existentes devem ser reutilizados;
  não criar migration nem inferir validade de 30/60/90 dias para PDF ainda não emitido.

Fluxo proposto: dados/competência → prévia conferida e preço discriminado → autorização de custas
→ guia final/pagamento idempotente → compensação → protocolo no distribuidor (ou narrativa online)
→ PDF → identidade/tipo/grau/abrangência/autenticidade → arquivo e entrega. Guia paga sem PDF deve
ficar em acompanhamento; não fazer pagamento repetido nem registrar nada consta por ausência de retorno.
Nenhum envio por e-mail/WhatsApp foi feito; para homologar atendimento real, solicitar instrução
expressa de contato, além da autorização financeira própria.

### Ordem para fechar e critérios de liberação

1. **PJ cível 1º**: prévia/guia com CNPJ autorizado, comarca/unidade confirmadas, total e meio de
   pagamento medidos; pagamento autorizado; entrega real e original conferidos.
2. **Licitação/falência/recuperação**: confirmar conteúdo pretendido com distribuidor e medir
   documento próprio; não aproveitar certidão PF ou 2º como substituta.
3. **Positivas e homonímia**, por grau/pessoa: atendimento autorizado, sem presumir resultado da
   recusa automática; PDF manual e verificador medidos.
4. **Narrativa digital paga**: processo/requerente autorizados, guia paga, compensação e retirada
   online; narrativa específica/isenta/física ficam com serventia até homologação própria.
5. **Autoria, execução, interdição e prática forense**: um smoke com entrega e validação por
   conteúdo/tipo. Quantitativa e detalhada precisam de amostras distintas.

Liberar cada fonte somente após os requisitos acima; não ampliar o mapa de Relatórios, preço,
allowlist ou gates com base neste inventário. Certidão de antecedentes solicitada por outro juízo
(FAQ §18) e relatório de interrupções (FAQ §17) são serviços institucionais distintos, sem revenda
automática homologada; não confundir com a negativa criminal já disponível.

- [x] Mapeamento GET dos 12 modelos, campos, seleção e referências de custos/prazos.
- [ ] Guia real por modalidade; prévias medidas e custas autorizadas em10/10, sem pagamento/PDF final.
- [ ] Protocolo/entrega assistida, PDF, abrangência e validação de cada modalidade restante.
- 2026-10-08 — Catálogo de guias integralmente mapeado por GET, sem pagamento; referências
  2026 de custas identificadas, seleção de distribuidor medida e lacunas do motor registradas.


## Egresso centralizado — 08/10/2026

Provider passou a usar `Egresso::para('tjgo_certidoes', sessão)` para URL e campos, com
residencial obrigatório e recusa sem saída. Teste comparou a grafia/sessão do montador anterior;
sobreposições operacionais passam a valer. Gates/modalidades/preços preservados. Correção
apenas de arquitetura, sem emissão paga ou nova homologação documental; [ledger](smokes.md).

## Autorização de custos — 10/10/2026

Usuário aprovou custos para continuar o fechamento TJGO. Isso supera o adiamento financeiro anterior, sem provar guia paga/PDF ou autorizar por si só envio de mensagem a distribuidor. Nenhuma nova guia/pagamento/protocolo/entrega foi executada nesta rodada processual. Permanecem necessários alvo/competência/requerente corretos, fluxo idempotente e documento real conferido por modalidade; seis negativas atuais não mudam.

## Formulário PJ1 em outro host oficial — 11/10/2026

GET `https://pjd.tjgo.jus.br/CertidaoNegativaPositivaPublicaPJ?PaginaAtual=1&TipoArea=1` voltou200/12.352 bytes: PJ1 cível/criminal, território estadual/comarca, razão social/CNPJ, reCAPTCHA. Mesmo endpoint no hostProjudi voltou404/1.269 bytes. Revisita apenas de formulário, sem emissão, captcha pago ou PDF conferido. FAQ atual orienta taxa/distribuidor para PJ1, enquanto normas e formulário antigo sugerem disponibilidade eletrônica; divergência não resolvida. Seis modalidades automáticas atuais seguem entregues. Não declarar todas as gratuitas ou PJ1 exclusivamente paga até homologar esse fluxo. Evidências privadas `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-admin-20261011/`; ledger do tribunal.

- 2026-10-13 — Corrigida perda da linha digitável no pagamento assistido; nove testes/21 asserções de pagamentos aprovados. Sem emissão de guia, pagamento ou nova modalidade liberada.


## Dependências reais do fechamento — 14/10/2026

Seis negativas automáticas preservadas. [FAQ oficial atualizada em 08/10](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic) reconsultada: §15.2 exige guia, compensação de 2–72 h e contato com distribuidor para PJ1; §15.3 positivas PF/PJ 2º exigem distribuição; §14 narrativa digital paga tem retirada eletrônica após compensação estimada de 15 min. Regras declaradas não provam entrega ou SLA medido.

Custos já autorizados. Faltam dados e ações específicos: alvo cadastrado autorizado; comarca/distribuidor e abrangência; requerente real, interesse pessoal/finalidade; CNJ autorizado para execução/narrativa; OAB completa, tipo e período para prática forense. Dados PF fornecidos apenas para prévia gratuita não viram requerimento final por inferência. Não usar default 2024, escolher comarca pela ordem ou inventar interesse.

`PagamentoOrigemResolver` possui somente trilho assistido; pagador BTG não implementado. Linha digitável preservada não comprova pagamento. Modalidades pagas exigem ação bancária do operador, comprovante/compensação e PDF/original conferidos. Atendimento ao distribuidor exige instrução expressa de contato ou ação do operador; nenhum terceiro contatado.

Revalidação atual: 15 GETs HTTP 200 com formulário efetivo — 12 modelos, `CertidaoGuia`, `GerarBoleto` e PJ1 no PJD. Form/action/campos obrigatórios e hashes em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-fechamento-20261014/guias-get/manifest.json`. Sem POST, identidade, captcha, guia final, pagamento ou PDF.

Divergência corrigida no inventário: narrativa física 36057 exige `ProcessoFisico`, `Comarca`, `Serventia` e `meta_Nome`; não reutilizar `Id_Processo`/`ProcessoVinculado` do modelo digital. `CertidaoGuia` segue cópia por guia completa e série; `GerarBoleto` pede número/série, não paga. Formulário disponível não equivale a entrega.

Rascunho assistido e entrada com campos exatos preparados nas provas privadas, sem identidade/protocolo inventados. Só liberar modalidade após guia/pagamento/compensação quando aplicáveis, PDF real com identidade/tipo/grau/abrangência e autenticidade/original conferidos.

- 2026-10-14 — Fluxos, 12 modelos e formulários de boleto/localizador/PJ1 revalidados por GET; custos mantidos, dados e ações específicos solicitados; nenhum requerimento final/pagamento/PDF novo.
