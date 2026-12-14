---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, catalogo, tjgo]
---

# TJGO — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

**Oferta vigente confirmada em14/10/2026, conta não admin:** `tjgo_projudi_processos` selecionável para PF/PJ e roteado para acompanhamento nos dois graus; as seis negativas da tabela abaixo selecionáveis para a pessoa correspondente. Cinco entradas PF/três PJ (sete fontes distintas), todas disponíveis. Nenhum gate precisou ser alterado. Scheduler horário e duas varreduras reais por CNJ comprovaram movimentos, releitura sem duplicação e próximo agendamento; workers receberam recarga graciosa. [Ledger](projudi-smokes.md#2026-10-14--oferta-para-clientes-e-acompanhamento-real). Fotografias e limitações datadas abaixo permanecem históricas; ampliações não comprovadas não bloqueiam essa oferta nem são anunciadas como entregues.

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [tjgo_projudi_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiProcessosFonte.php) | `projudi_tjgo` | Próprio; motor interno desde 03/12/2026, fora da vitrine | sim | não / não | — |
| [tjgo_projudi_processos_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiPrimeiroGrauFonte.php) | `projudi_tjgo` | Próprio, 1º grau | sim | sim / sim | — |
| [tjgo_projudi_processos_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiSegundoGrauFonte.php) | `projudi_tjgo` | Próprio, 2º grau | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

## Lacunas verificadas em 08/10/2026

Na investigação anterior à preparação das certidões, nenhuma chave nova havia sido registrada. Naquele momento, número/nome tinham falhas e OAB era candidata. A correção posterior de
processos está registrada abaixo; certidões mantêm sua homologação independente.
Ver [investigação, contratos preliminares e acervos](README.md).

## Certidões candidatas registradas em 08/10/2026

Seis negativas automáticas (PF 1º/2º e PJ 2º) selecionáveis para a pessoa correspondente,
com PDF e original conferidos. PF 1º: todas as comarcas/desde 05/1996 confirmadas nos PDFs; emissor interno Goiânia/12. Gates individuais permitem pausa;
preço segue categoria/plano/acordo atual, custo operacional estimado R$ 0,03 separado das
custas de origem. Contrato: [certidões](certidoes.md), provider próprio `tjgo_certidoes`.
Estado runtime refeito em 08/10/2026 após atualização de config e workers; sem cobertura integral.

| Chave | Pessoa | `pronta()` | Selecionável |
|---|---|---|---|
| `certidao_tjgo_civel_1g_pf` | PF | sim | sim |
| `certidao_tjgo_criminal_1g_pf` | PF | sim | sim |
| `certidao_tjgo_civel_2g_pf` | PF | sim | sim |
| `certidao_tjgo_criminal_2g_pf` | PF | sim | sim |
| `certidao_tjgo_civel_2g_pj` | PJ | sim | sim |
| `certidao_tjgo_criminal_2g_pj` | PJ | sim | sim |

Implementação: `app/Services/Consultas/Fontes/Advocacia/TjgoCertidaoFonte.php`.
Não há fonte automática PJ 1º grau, positiva, narrativa ou de guia neste preparo.

**Mapeamento adicional de 08/10/2026:** os 12 modelos do catálogo público de guias tiveram
formulário GET HTTP 200. Inventário e requisitos no [contrato de certidões](certidoes.md#mapa-de-fechamento--guias-e-atendimento-08102026).
São caminhos candidatos, sem chaves comerciais novas, preço cotado ou entrega homologada.
Incluem narrativa digital/física e negativas/positivas assistidas por grau/pessoa; nenhuma guia
foi emitida ou paga. Não inferir disponibilidade comercial deste inventário.

## Correção posterior em 08/10/2026

Mesma chave/provider, sem alteração de preço ou gates: número/nome corrigidos, documento
preservado e OAB completa homologada no provider com paginação e sigilo. CPF positivo homologado;
cadastro genérico preserva complemento; carteira GO tem checkpoint e limite, com prova real limitada registrada na auditoria posterior. Contrato/ledger atualizados na ficha TJGO.

## Ampliação processual gratuita — 08/10/2026

Nenhuma chave, preço ou gate novo. Quatro módulos NATWEB proíbem automação; descarte sem
positivo; SEEU GO bloqueado; EXECPENWEB com migração determinada para SEEU. Correção defensiva
na fonte **nacional** `cnj_seeu_processos`, ainda indisponível, não fonte TJGO própria.
A fotografia inicial desta ampliação foi superada: ficha arquivada digital homologada
pelo provider final por CNJ, cadastro OAB com complemento implementado. Descoberta de
arquivados por parte/OAB e carteira integral continuam pendentes; prova limitada da fila abaixo. Matriz, provas e testes na
[ficha TJGO](README.md#ampliacao-processual-gratuita--08102026) e [ledger](projudi-smokes.md#2026-10-08--ampliacao-processual-sem-gastos).


## Oferta auditada em 08/10/2026 — catálogo em execução

`CatalogoFontesAvulsas::grupos(PF/PJ)`, sem usuário: oito entradas (processos em ambos
os tipos e seis negativas), todas `selecionavel=true`, `estado=disponivel`. Preço anunciado
**R$ 3,90** por consulta processual e **R$ 4,90** por certidão. São valores da medição,
não nova autoridade de preços: plano, franquia, acordo e expansão de páginas seguem o catálogo.
Prova privada: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/tribunais/tjgo/tjgo-cobertura-auditoria-20261008/catalogo-runtime.json`.

| Oferta | Evidência real | Limite que acompanha a venda |
|---|---|---|
| Consulta pública Projudi por CNJ/CPF/CNPJ/nome/OAB completa | Positivos nos ledgers; CNJ arquivado/1º e ativo/2º revalidados nesta auditoria (160/301 eventos). OAB `GO27024S`: página inteira de 15 fichas, 130 páginas anunciadas | Digital público; grau por ficha. Nome exige revisão. Inscrição com complemento explícito. Páginas adicionais sob demanda; não prometer todo o tribunal/carteira nem ausência fora do recorte |
| Negativas PF cível/criminal 1º grau | PDF/original já homologados no ledger de certidões | Todas as comarcas desde 05/1996, conforme PDF; dados de identidade obrigatórios; encaminhamento manual não é certidão entregue |
| Negativas PF/PJ cível/criminal 2º grau | Quatro PDFs/originais homologados | Recorte de cada PDF; positiva/homonímia pode exigir distribuidor. PJ 1º não incluído |
| Publicações DJEN TJGO | Dois CNJs com positivos reais | Publicações, sem promessa de carteira ou histórico integral; grafias OAB com/sem letra não equivalem automaticamente |
| Publicações Projudi por CNJ na ficha do processo | 24 atos/duas amostras e paginação; controller real confirmou página final, sem débito | Complemento sob demanda sem cobrança adicional. Texto da relação e metadados; sem original/PDF, pesquisa nominal ou histórico integral. Processo deve pertencer à conta |
| PROAD administrativo por número | Arquivado institucional: 21 andamentos datados e 25 metadados de documento; controller real sem débito | Ferramenta autenticada gratuita, ligada ao acervo. Somente metadados por número administrativo; sem originais, descoberta, negativos ou integralidade garantida |
| Carteira automática OAB GO | Checkpoint/teto: 562 vínculos preservados e Parcial; smoke isolado final 41–44/129 com 58 CNJs adicionais (união histórica 620) | Fila/retomada validadas até 40/130; smoke além de 40 não homologa fila integral. Teto de produção 40 páginas, restritos excluídos. Origem mudou 130→129 páginas; não anunciar completude |

**Fora da oferta automatizada comprovada:** NATWEB físico/arquivo/turmas (restrição expressa),
descarte sem positivo, SEEU GO sem positivo, resíduo EXECPENWEB, jurisprudência
Projudi e SDM2 sem positivo/inteiro teor homologados, originais de publicações Projudi,
inteiro teor/descoberta/integralidade PROAD, certidões com custas
adiadas. DataJud/DJEN são complementos de escopo próprio, não substitutos desses acervos.

Esta matriz descreve evidência e limites da oferta existente; nenhum card, fonte, gate ou
preço foi criado ou alterado. A seção adicional da ficha entrega publicações sob demanda.
Contrato e novas provas no [ledger](projudi-smokes.md).

**Publicações Projudi, atualização posterior:** coletor/CLI gratuito por CNJ confirmou 24
atos de ativo/arquivado e paginação, sem fonte comercial nova. Entrega posterior na ficha
disponível sob demanda, sem cobrança adicional; não vender original/PDF ou descoberta nominal.
[Contrato](projudi.md#publicacoes-por-cnj--get-gratuito-comprovado-em-08102026).

**Ficha por número, atualização posterior:** complemento gratuito com juiz/relator pelas
operações públicas XML 74/77, opcional sob `abrir_responsaveis`, confirmado no provider final
em arquivado/1º e ativo/2º. Mesmo card/chave/preço, sem ampliar busca por parte/OAB ou prometer
magistrado quando o serviço opcional falha. Operação 75 também positiva tecnicamente nos
mesmos 160/301 movimentos, sem substituir a ficha HTML. [Contrato](projudi.md#webservices-publicos-oficiais--08102026).

**PROAD administrativo, atualização posterior:** coletor técnico/CLI por número homologado
no arquivado institucional (21 andamentos datados, 25 metadados, marco sem data separado).
Ferramenta autenticada de metadados por número disponível em `/app/processos/proad-tjgo`,
ligada ao acervo e sem cobrança adicional; sem API comercial ou fonte/card/preço avulso novo.
Não equiparar número PROAD a CNJ,
metadado de documento a original ou um arquivado à cobertura integral/ativa do sistema.
[Contrato próprio](proad.md), [prova](projudi-smokes.md#2026-10-08--proad-publico-metadados-validados).

**Retomada gratuita, 08/10/2026 19:20 Brasília:** catálogo atual reconfirmou as oito
entradas/preços da medição acima; fichas públicas/juiz/relator, publicações e PROAD reais
revalidados sem custo. A [matriz consolidada](README.md#matriz-consolidada--retomada-gratuita-de-08102026)
separa entregue, disponível com limites, pendente e bloqueado. API pública institucional
de editoriais localizada: dez revistas 2016–2025 e nove informativos 2026; PDFs 2025/setembro/2026
obtidos. **Acervo editorial candidato, sem chave/provider/card/preço ou entrega comercial nova**;
não substituir originais de atos/jurisprudência Projudi por esses PDFs. Carteira permanece
limitada em 40, sessões expiradas, descoberta arquivada por documento/OAB sem homologação
nova; SEEU atual/alternativo WAF 405, sem oferta GO comprovada. [Contrato/prova](projudi.md#editoriais-oficiais--api-publica-verificada-em-08102026).

**Documentos pela ficha, prova posterior gratuita:** duas decisões da relação de publicações
correlacionadas a HTMLs originais assinados/recibos e PDFs com selo de 2/11 páginas, sem
solver/proxy/login. Integridade CMS e identidade conferidas; cadeia/revogação não validadas.
**Disponível na origem com limites; entrega de download no produto pendente**, sem chave,
card ou preço documental novo. Não vender todo ato/inteiro teor nem afirmar que a pesquisa
de jurisprudência/download direto de publicações foi homologada. [Contrato](projudi.md#documentos-publicos-pela-ficha--08102026).

**Rodada consentida posterior:** quatro tarefas/R$ 0,12 estimados autorizados; CPF próprio
vazio, CNPJ 45 fichas/3 de 1.955 páginas, OAB de controle 49/4 de 9, sem arquivado nos
recortes. Arquivado desse CNPJ confirmado por CNJ; descoberta continua pendente. Status
de envio STJ/STF separado do status dos autos após erro real, 125 testes/782 asserções.
[Ledger](projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44).

**Decisão da etapa, 09/10/2026:** oito entradas disponíveis e preços-base reconfirmados no
runtime; manter a oferta limitada, **continuar a frente técnica de descoberta arquivada**.
Dois arquivados por CNJ revalidados a R$ 0, com vínculo cadastral PJ/nominal e OAB
número+complemento (UF não explícita no XML); isso não homologa descoberta por documento/OAB.
Nenhuma sessão preservada, nenhum solver novo. [Matriz atual e requisitos de venda](README.md#decisao-da-etapa--09102026).
Suíte TJGO 168 testes/1.006 asserções; teto/checkpoints 40 e homologações pendentes preservados.

**Controles, correção de 09/10:** seleção por segmento CNJ comprovou 15 controles PJ realmente
GO (14 Ativo/um Arquivado); os quatro retornos inconclusivos anteriores eram de outro tribunal.
Nenhum vínculo PF no acervo atual da conta 1 nem nos resultados TJGO de documentos autorizados.
Sem nova consulta externa/custo; teste OAB de nove páginas preparado sem execução.
Oferta/limites preservados; [contrato](projudi.md#selecao-de-controles-e-teste-preparado--09102026).

**Retomada autorizada em 10/10/2026:** OAB nove páginas em duas sessões, 101 públicos,
sem descoberta do arquivado de controle; carteira/teto 40 preservados. Jurisprudência Projudi
agora positiva tecnicamente por ICMS, segunda página e PDF real de 16 páginas; sem entrega
comercial nova, fonte/card/gate/preço alterados. Quatro tarefas novas/R$ 0,12 estimados de
solver, custos autorizados. Integração documental/descoberta/SEEU/custas continuam abertos.

**Entrega documental em 10/10/2026:** arquivos públicos da ficha Projudi integrados sob demanda, PDF/HTML/CMS reais e PDF pelo controller sem débito; 31 testes/94 asserções e revisão visual das parciais nos dois temas/desktop/celular. Benefício da ficha existente, sem fonte/card/preço novo. Cobertura documental integral e demais pendências continuam abertas. [Contrato](projudi.md#entrega-de-documentos-na-ficha--10102026).

**Descoberta arquivada em 10/10/2026:** critério explícito no provider/fonte, cache próprio; OAB14 páginas/151 públicos/133 Arquivado e controle recuperado; CNPJ15 Arquivado na página1/5.418, controle recuperado. Parser corrige anotação ARQUIVADO. 122 testes/628 asserções. UI/API e fila padrão não agregam esse critério; carteira integral/CPF continuam pendentes, sem fonte ou preço novo. [Contrato](projudi.md#descoberta-explicita-de-arquivados--10102026).

**Teste admin em11/10/2026:** Admin → Fontes → Teste TJGO (`/app/admin/tjgo`), consulta explícita padrão/arquivados por documento/OAB com paginação manual e JSON interno; sem importação/débito ou liberação comercial nova.49 testes/225 asserções, formulário nos dois temas/tamanhos. SEEU WAF revalidado; seis negativas entregues, formulário PJ1 em hostpjd200 ainda sem PDF homologado. Jurisprudência excluída da etapa pelo usuário.

**Admin em12/10:** usuário confirmou resultados distintos na tela:26 públicos listados nas duas páginas arquivadas (um grau2/status qualificado) e8 Ativo na primeira página padrão. Relato de tela, sem nova verificação da origem ou prova de titularidade da OAB; não libera carteira integral/API comercial.

**Admin13/10:** teste TJGO com consulta de todas as páginas em um clique, sequencial1..última até40, CNJs deduplicados, parada/retomada na mesma tela. Mesmo endpoint interno/sem importação/liberação comercial; sete testes e navegador nos dois temas/tamanhos, nenhuma chamada paga.

## Atualização operacional — 13/10/2026

Mesma chave Projudi: carteira agrega ambos os recortes com teto40; API beta `processos-tjgo` por CPF/CNPJ/página/recorte registrada. Registro de rota não homologa execução produtiva integral. [Contrato](projudi.md#integracao-da-carteira-e-api--13102026) · [Ledger](projudi-smokes.md#2026-10-13--carteira-api-e-pesquisa-das-pendencias). SEEU mantém chave nacional/gates; PJ1 exigiu guia no POST real, sem PDF.


## Homologação — 14/10/2026

Chaves TJGO e seis negativas preservadas. Carteira Projudi completa de controle público e travessia/retomada acima de 40 comprovadas pela fila em banco exclusivo, sem OAB de exemplo na conta produtiva. SEEU permanece chave nacional `cnj_seeu_processos`, com caminho próprio por CNJ e gates anteriores: [contrato CNJ](../cnj/README.md#seeu-público-próprio-por-cnj--14102026). Não inferir cobertura integral, liberação SEEU/PDPJ ou certidões restantes de pronta(). [Estado/provas](README.md#homologação-real-de-carteira-e-seeu--14102026).

<a id="modalidades-com-orcamento--15102026"></a>

## Modalidades com orçamento — 15/10/2026

Estado comercial `orcamento` (**Sob consulta**), ação **Solicitar orçamento**, sem checkbox de consulta automática nem preço presumido. Execução humana declarada `assistido`; origem institucional TJGO. Solicitação sem cobrança, emissão/pagamento somente depois de orçamento e aceite. As seis automáticas e processos acima preservados. `pronta()` falsa não bloqueia a solicitação do orçamento, mas bloqueia execução pelo motor automático. [Contrato](certidoes.md#atendimento-e-orcamento--15102026).

| Chave | Pessoa | Modelo de guia | Oferta |
|---|---|---|---|
| `certidao_tjgo_civel_1g_pj` | PJ | 33056 | Orçamento + atendimento |
| `certidao_tjgo_criminal_1g_pj` | PJ | 33056 | Orçamento + atendimento |
| `certidao_tjgo_licitacao` | PJ | 32156 | Orçamento + atendimento |
| `certidao_tjgo_manual_1g_pf` | PF | 32150 | Orçamento + atendimento |
| `certidao_tjgo_manual_2g_pf` | PF | 34957 | Orçamento + atendimento |
| `certidao_tjgo_manual_2g_pj` | PJ | 34956 | Orçamento + atendimento |
| `certidao_tjgo_autoria_pf` | PF | 32755 | Orçamento + atendimento |
| `certidao_tjgo_autoria_pj` | PJ | 32855 | Orçamento + atendimento |
| `certidao_tjgo_execucao` | PF, PJ | 32355 | Orçamento + atendimento |
| `certidao_tjgo_interdicao` | PF | 30494 | Orçamento + atendimento |
| `certidao_tjgo_pratica_forense` | PF | 24317 | Orçamento + atendimento |
| `certidao_tjgo_narrativa_digital` | PF, PJ | 22547 | Orçamento + atendimento |
| `certidao_tjgo_narrativa_fisica` | PF, PJ | 36057 | Orçamento + atendimento |

Licitação não anuncia certidão falimentar separada; conteúdo precisa ser confirmado na cotação. Guia SANEAGO anterior não paga e sem reemissão nesta publicação. Homologação de compensação/PDF real das modalidades com custas continua pendente.
