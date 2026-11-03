---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, estados, planejamento]
---

# Trabalho judicial por estado

**Prioridade planejada — 17/10/2026: SP/TJSP.** Usuário solicitou fortalecer e-SAJ, medir/configurar o alcance do2º grau e fechar descoberta/acompanhamento eproc; [plano revisado com Astra](../tjsp/README.md#plano-de-descoberta-e-vigilância-tjsp--17102026), implementação/homologação pendentes. Nenhuma cobertura nova liberada; frentes MT/GO e demais pendências abaixo preservadas. Justiça Federal/Trabalhista de SP não está incluída implicitamente na frente TJSP.

**Retomada TJSP — 18/10/2026:** [Ficha](../tjsp/README.md#motor-por-foro-e-preparação-operacional--18102026): foro506 integrado430×2, motor automático após corte1000 sob mesmo orçamento/retomada/alcance parcial;134 testes/751 asserções/Pint e UI nos dois temas.53/INSS mantidos parciais sem releitura. Lote eproc/limites e promoção/reversão pcntl preparados, sem gasto/deploy; autorização/limitador e acesso documental pendentes.19/20 futuros, gates desligados/sem DDL; objetivo aberto, MT/GO preservados.

**Frente MT — 15/10/2026 (pedido após reunião): cobertura integral no Mato Grosso, todas as justiças.** Ordem: TJMT processos → TJMT certidões (SEC) → TRT23 (Anubis) → TRF1 processos → TRE-MT/TSE → fechamento. S1 entregue: [TJMT](../tjmt/README.md) processos à venda pela Consulta Processual unificada (PJe, Apolo, Projudi), com carteira por OAB. S2a: seis certidões online do SEC (PF) à venda. S2b (certidões com custas) medido e estacionado até automatizar o pagamento. S3: [TRT23](../trt23/README.md) processos por número de volta (Anubis resolvido com passaporte renovado sozinho), 1º e 2º grau à venda. S4: [TRF1](../trf1/README.md) processos à venda desde 16/10 (validado na plataforma, lote #986). Monitoramento por número acompanha o processo entre os graus (16/10). S5: [TRE-MT](../tre-mt/README.md) limite declarado — a Consulta Unificada do TSE recusa acesso automatizado; caminho é API/convênio. GO segue com as pendências registradas na própria ficha.

**Ampliação PDPJ — 15/10/2026: GO/TJGO.** Login humano concluído e processo público TJGO retornado por CNJ com157 movimentos. Encadeamento inclui os dois serviços; renovação de sessão e conector comercial PDPJ, descoberta documental e consulta criminal por CPF continuam pendentes. Oferta já liberada Projudi/certidões preservada. [Estado e limites](../tjgo/README.md#pdpj-autenticado--15102026).

**Frente vigente — 15/10/2026: GO/TJGO.** Oferta ampliada, a pedido do usuário, com treze modalidades sob orçamento e atendimento: solicitação sem débito, cotação pela equipe e aceite versionado antes da cobrança/emissão. Seis negativas e processos existentes preservados. Não houve pagamento/emissão real nesta publicação; homologação automática das modalidades pagas continua pendente. [Contrato e limites](../tjgo/certidoes.md#atendimento-e-orcamento--15102026).

**Frente de14/10/2026: GO/TJGO.** Usuário priorizou disponibilizar a oferta aos clientes: Projudi/acompanhamento1º/2º e seis negativas confirmados em produção para conta não admin, sem gate novo. Duas varreduras reais confirmaram persistência/releitura/reagendamento;79 testes/422 asserções. Carteira completa de controle/travessia acima40 e SEEU próprio por CNJ homologados tecnicamente. CPF arquivado positivo, PDPJ autenticado e certidões assistidas continuam como ampliação pendente, sem bloquear oferta comprovada. [Estado e provas](../tjgo/README.md).

**Frente histórica13/10/2026: GO/TJGO (superada pela atualização14/10 ao fim deste índice).** Descoberta arquivada OAB/CNPJ comprovada; carteira agrega os recortes com checkpoint e continuação além de40 implementada/testada; homologação real pendente. API beta por documento implementada. Operador concluiu teste admin11/11 páginas, sem prova de carteira integral. SEEU público com dois controles GO positivos após WAF; ficha pública com metadados/partes comprovada nas evidências; atos AJAX/PDPJ/conector pendentes. PJ1 exigiu guia no POST real, sem PDF; seis negativas automáticas mantidas. Jurisprudência excluída por instrução do usuário. [Contrato/próximos passos](../tjgo/projudi.md#integracao-da-carteira-e-api--13102026) · [Ledger](../tjgo/projudi-smokes.md#2026-10-13--carteira-api-e-pesquisa-das-pendencias). Registros abaixo são históricos.

**Frente de 02/11/2026: ampliar CERTIDÃO de distribuição, o gargalo do dossiê.** Alvo: PE · PA · ES · CE · PR · SC, os maiores buracos de população. Rodada de reconhecimento fechada **por R$ 0,00** (teto autorizado de R$ 5,00, nada gasto): 🟢 **PE tem o melhor transporte dos seis e mesmo assim não nasce** — API pública sem login, ciclo de 0,93 s, mas nenhum alvo recebe documento, nem pelo navegador da própria origem; **SC** está a uma emissão de ser vendável, travada por `609` do provedor com a origem no ar; **PA** tem revenda, mas só criminal/PF e com campos que a fazem sumir; **PR** e **CE** esbarram no trilho de pagamento de custas; **ES** exige navegador honesto, com 403 provado nos dois egressos. Detalhe em cada ficha. Nenhuma emissão foi feita e nenhuma fonte foi liberada.

[Como manter e consultar](README.md)

**Histórico da decisão da etapa, 09/10/2026:** [continuar descoberta arquivada TJGO](../tjgo/README.md#decisao-da-etapa--09102026), mantendo oferta comercial limitada existente. Dois controles arquivados/vínculos revalidados gratuitamente; nenhum cache de sessão preservado, nova busca depende de autorização específica. 168 testes/1.006 asserções; custo novo R$ 0. CPF arquivado, descoberta por documento/OAB, carteira integral, downloads/jurisprudência e SEEU continuam abertos. Seleção atual: 30 autos realmente GO/15 vínculos PJ/zero PF; quatro controles inconclusivos anteriores eram de outro tribunal. Teste OAB até nove páginas preparado sem execução.

**Histórico de 08/10: GO → TJGO → cobertura dos acervos públicos com limites documentados. Ficha arquivada e ativo de 2º comprovados pelo provider gratuito por CNJ; cadastro/carteira OAB implementados com checkpoint e limites. Carteira limitada validada pela fila (40/130 páginas, 562 vínculos); carteira integral, descoberta de arquivados e acesso SEEU pendentes. Publicações Projudi: 24 atos e paginação comprovados, entrega na ficha sob demanda sem cobrança adicional; originais integrados em 10/10 no recorte público medido. Webservices XML oficiais 74/75/76/77 medidos, pendências sem entrega comercial; juiz/relator integrado ao provider gratuito por número. PROAD administrativo: metadados por número entregues em ferramenta autenticada gratuita; inteiro teor/descoberta/integralidade pendentes. Seis negativas liberadas; certidões com custas adiadas pelo usuário.**
**Frente processual GO, 08/10/2026:** investigação gratuita registrada na [ficha TJGO](../tjgo/README.md#ampliacao-processual-gratuita--08102026): NATWEB com proibição de automação em quatro módulos; descarte e SEEU GO bloqueados; ficha arquivada posteriormente comprovada e cadastro/carteira OAB implementados, com validação real limitada posterior; EXECPENWEB com migração determinada para SEEU. Projudi homologado e frente de certidões preservados; nenhuma fonte nova liberada.
**Retomada GO, 08/10/2026:** [matriz consolidada](../tjgo/README.md#matriz-consolidada--retomada-gratuita-de-08102026) com runtime/304 evidências anteriores revalidados sem gastos; APIs/PDFs editoriais e documentos de duas publicações pela ficha (HTML assinado/recibo/PDF com selo) comprovados, sem entrega documental nova no produto. Sessões OAB expiradas/teto 40 preservado; descoberta arquivada por CPF/CNPJ/OAB, pesquisa de jurisprudência e abrangência/entrega documental pendentes; SEEU atual/alternativo em WAF. Nenhuma nova chamada paga autorizada; custas continuam adiadas.
TO/TJTO mantém SEEU e SICAP judicial pendentes, com provas na ficha; trocar de frente não os encerra.
**Rodada GO consentida posterior, 08/10/2026:** CPF próprio/documentos do usuário 1 autorizados,
quatro tarefas/R$ 0,12 estimados; buscas CPF/CNPJ/OAB sem arquivado nos recortes, um
arquivado PJ confirmado apenas por CNJ. Provider final nas páginas 41–44/129: 58 CNJs
adicionais, união histórica 620; fila/teto 40 preservados, sem carteira integral homologada.
Erro de status do envio STJ/STF corrigido no parser, 125 testes/782 asserções aprovados.
[Provas e limites](../tjgo/projudi-smokes.md#2026-10-08--buscas-consentidas-e-paginas-41-a-44).
Os demais estados entram quando escolhidos; não há ordem comercial inventada nesta organização.
Uma região compartilhada tem uma única ficha, ligada a todos os estados correspondentes.

A coluna eleitoral e os TJMs são lembretes de inventário, não integrações entregues. Justiça
militar sem TJM próprio deve ser investigada no TJ competente; não inferir ausência do ramo.

| UF / estado | Estadual | Federal | Trabalho | Eleitoral | Militar estadual com tribunal próprio | Próxima frente |
|---|---|---|---|---|---|---|
| AC — Acre | [TJAC](../tjac/README.md) | [TRF1](../trf1/README.md) | [TRT14](../trt14/README.md) | [TRE-AC](../tre-ac/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| AL — Alagoas | [TJAL](../tjal/README.md) | [TRF5](../trf5/README.md) | [TRT19](../trt19/README.md) | [TRE-AL](../tre-al/README.md) | Ver TJ | 02/11: e-SAJ com CPF nos dois graus; fonte do **eproc** criada e fechada — 403 em quatro transportes (HTTP direto, HTTP residencial, dois nós fixados e Chrome real, cujo título de página era `403 Forbidden`). Falta só navegador honesto **com** saída residencial. A certidão do próprio TJAL declara que não contempla o Eproc. Contraste que fecha o estado: no mesmo dia o PJe 2º do **TJBA** levava 403 pelo datacenter e **abriu pelo residencial** — o TJAL recusa também o residencial, então não é rota, é lista de rede ([ledger](../tjal/eproc-smokes.md)) |
| AP — Amapá | [TJAP](../tjap/README.md) | [TRF1](../trf1/README.md) | [TRT8](../trt8/README.md) | [TRE-AP](../tre-ap/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| AM — Amazonas | [TJAM](../tjam/README.md) | [TRF1](../trf1/README.md) | [TRT11](../trt11/README.md) | [TRE-AM](../tre-am/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| BA — Bahia | [TJBA](../tjba/README.md) | [TRF1](../trf1/README.md) | [TRT5](../trt5/README.md) | [TRE-BA](../tre-ba/README.md) | Ver TJ | 02/11: controle por número OK no PJe 1º (ledger), no Projudi (2 autos do DJEN) e **no PJe 2º pela saída residencial** — o 403 é contra o datacenter, e pelo IPRoyal o CNJ do DJEN voltou na 1ª tentativa. Egresso residencial **declarado**, e o controle refeito pelo comando do produto (`sucesso`, 1 processo); a fonte lê de novo mas segue `fora` pelo canário de 22/10 até um sucesso real, e não há acervo alternativo na cadeia ([ledger](../tjba/smokes.md)) |
| CE — Ceará | [TJCE](../tjce/README.md) | [TRF5](../trf5/README.md) | [TRT7](../trt7/README.md) | [TRE-CE](../tre-ce/README.md) | Ver TJ | 02/11: certidão **sem slug na InfoSimples** e a origem **cobra** (guia UFIRCE) com entrega assíncrona em 3 dias úteis. Depende do trilho de [pagamento de custas](../../plataforma/pagamento-de-custas.md), que compartilha com o PR e cujo caminho `btg` ainda não existe. Processos e-SAJ/PJe seguem como estão |
| DF — Distrito Federal | [TJDFT](../tjdft/README.md) | [TRF1](../trf1/README.md) | [TRT10](../trt10/README.md) | [TRE-DF](../tre-df/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| ES — Espírito Santo | [TJES](../tjes/README.md) | [TRF2](../trf2/README.md) | [TRT17](../trt17/README.md) | [TRE-ES](../tre-es/README.md) | Ver TJ | 02/11: **403 medido nos DOIS egressos** — `awselb/2.0`, 118 bytes, igual pelo datacenter e pelo residencial. Ao contrário do TJBA, trocar de IP não abre: falta **navegador honesto**. Sem slug de ES na InfoSimples. Só emite a negativa e recusa por homonímia ([ficha](../tjes/README.md)) |
| GO — Goiás | [TJGO](../tjgo/README.md) | [TRF1](../trf1/README.md) | [TRT18](../trt18/README.md) | [TRE-GO](../tre-go/README.md) | Ver TJ | Projudi e seis negativas liberados; carteira completa de controle e travessia/retomada acima de40 homologadas; SEEU ficha/atos próprios medidos; PDPJ autenticado, CPF arquivado positivo e certidões restantes dependem de dados/ações específicos; custos autorizados |
| MA — Maranhão | [TJMA](../tjma/README.md) | [TRF1](../trf1/README.md) | [TRT16](../trt16/README.md) | [TRE-MA](../tre-ma/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| MT — Mato Grosso | [TJMT](../tjmt/README.md) | [TRF1](../trf1/README.md) | [TRT23](../trt23/README.md) | [TRE-MT](../tre-mt/README.md) | Ver TJ | TJMT processos à venda (S1, com OAB); seis certidões online SEC à venda (S2a); certidões com custas (S2b) estacionadas até automatizar o pagamento; TRT23 processos por número (PJe, passaporte Anubis) à venda (S3); TRF1 processos (PJe 1.x, partição por data, 1º e 2º grau) à venda (S4); TRE-MT: TSE recusa acesso automatizado, limite declarado (S5); monitoramento acompanha o processo entre graus (16/10) |
| MS — Mato Grosso do Sul | [TJMS](../tjms/README.md) | [TRF3](../trf3/README.md) | [TRT24](../trt24/README.md) | [TRE-MS](../tre-ms/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| MG — Minas Gerais | [TJMG](../tjmg/README.md) | [TRF6](../trf6/README.md) | [TRT3](../trt3/README.md) | [TRE-MG](../tre-mg/README.md) | [TJMMG](../tjmmg/README.md) | Escolher após fechar ou registrar limites da frente atual |
| PA — Pará | [TJPA](../tjpa/README.md) | [TRF1](../trf1/README.md) | [TRT8](../trt8/README.md) | [TRE-PA](../tre-pa/README.md) | Ver TJ | 02/11: a revenda `tribunal/tjpa/cert-criminal` existe e é aberta, mas a doc pública mostra que é **só criminal, só PF**, e pede `rg` + `orgao_emissor_rg` + `uf_emissor_rg` + `nome_mae` + `endereco` — campos que não derivam do documento e fazem a fonte sumir para quase todo CPF. A ORIGEM faz mais (cível e criminal, PF e PJ, **emite a positiva**): o caminho é robô próprio, não a revenda |
| PB — Paraíba | [TJPB](../tjpb/README.md) | [TRF5](../trf5/README.md) | [TRT13](../trt13/README.md) | [TRE-PB](../tre-pb/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| PR — Paraná | [TJPR](../tjpr/README.md) | [TRF4](../trf4/README.md) | [TRT9](../trt9/README.md) | [TRE-PR](../tre-pr/README.md) | Ver TJ | 02/11: `tribunal/tjpr/processo` **é pesquisa, não certidão** (doc pública conferida: devolve lista de processos, sem PDF nem fé pública) — e processos do PR já saem por robô próprio (Projudi e SCMPP). Certidão continua cara: 2º grau estadual **cobra** e o 1º é dos ~160 Ofícios do Distribuidor, ~155 sem canal online. Depende do trilho de custas, junto com o CE |
| PE — Pernambuco | [TJPE](../tjpe/README.md) | [TRF5](../trf5/README.md) | [TRT6](../trt6/README.md) | [TRE-PE](../tre-pe/README.md) | Ver TJ | 🟢 02/11, **a praça mais rica dos seis abertos nesta frente**: `certidoesunificadas.app.tjpe.jus.br` (Angular + JHipster, **sem login**) expõe **12 endpoints de emissão, 8 vendáveis** — 4 cíveis por grau/pessoa, 2 de licitação PJ, 2 criminais — com captcha **próprio de imagem** (6 caracteres, +áudio) e conferência por número. Zero slug de PE na InfoSimples; o ciclo custa só o solver (~R$ 0,01). O ciclo **funciona em 0,93 s** e o captcha é de solver, mas **a fonte não nasce**: 8 chamadas diretas mais uma execução completa no Chrome real — com cookie de sessão, `x-xsrf-token` e o payload que a própria tela monta — terminaram todas em "não emitida", tanto para o nosso CNPJ limpo quanto para a COMPESA, litigante permanente do estado. Sem nível A e sem nível B. Contrato real capturado na ficha; hipótese que sobra é busca **nominal**, como no TJRS ([contrato](../tjpe/certidoes.md) · [ledger](../tjpe/smokes.md)) |
| PI — Piauí | [TJPI](../tjpi/README.md) | [TRF1](../trf1/README.md) | [TRT22](../trt22/README.md) | [TRE-PI](../tre-pi/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| RJ — Rio de Janeiro | [TJRJ](../tjrj/README.md) | [TRF2](../trf2/README.md) | [TRT1](../trt1/README.md) | [TRE-RJ](../tre-rj/README.md) | Ver TJ | 02/11: CPF positivo no eproc 1º; controle do **DCP** 3/3 a R$ 0 (2008→2026). 🔴 O legado `0…` é **só por número**: não é descobrível por documento — próxima frente é descoberta por parte no DCP ([contrato](../tjrj/dcp.md)) |
| RN — Rio Grande do Norte | [TJRN](../tjrn/README.md) | [TRF5](../trf5/README.md) | [TRT21](../trt21/README.md) | [TRE-RN](../tre-rn/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| RS — Rio Grande do Sul | [TJRS](../tjrs/README.md) | [TRF4](../trf4/README.md) | [TRT4](../trt4/README.md) | [TRE-RS](../tre-rs/README.md) | [TJMRS](../tjmrs/README.md) | Escolher após fechar ou registrar limites da frente atual |
| RO — Rondônia | [TJRO](../tjro/README.md) | [TRF1](../trf1/README.md) | [TRT14](../trt14/README.md) | [TRE-RO](../tre-ro/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| RR — Roraima | [TJRR](../tjrr/README.md) | [TRF1](../trf1/README.md) | [TRT11](../trt11/README.md) | [TRE-RR](../tre-rr/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| SC — Santa Catarina | [TJSC](../tjsc/README.md) | [TRF4](../trf4/README.md) | [TRT12](../trt12/README.md) | [TRE-SC](../tre-sc/README.md) | Ver TJ | 02/11: `certidao_tjsc` está **construída, precificada e no catálogo avulso, mas fora de `fontes_publicas_liberadas`** — `pronta()` = `false` por nunca ter havido emissão provada. A tentativa de homologar deu **`609` quatro vezes** (`site_receipts: []`, R$ 0,00, nenhum pedido protocolado) enquanto `certidoes.tjsc.jus.br` respondia **200 em 0,14 s**: a falha é do provedor, não do tribunal. Retentar é grátis; teto do ciclo R$ 1,46 ([ledger](../tjsc/smokes.md)) |
| SP — São Paulo | [TJSP](../tjsp/README.md) | [TRF3](../trf3/README.md) | [TRT2](../trt2/README.md), [TRT15](../trt15/README.md) | [TRE-SP](../tre-sp/README.md) | [TJMSP](../tjmsp/README.md) | 20/10: eproc por CNJ em produção nas 3 instâncias (1º/Fazenda/turmas via `SP`, 2º via host próprio). Busca CPF/CNPJ eproc só base SP logada (Jus Postulandi); 2º/EF sem busca de terceiros. Vigilância e-SAJ com gates desligados; teto2º e aviso ao vivo pendentes. MT/GO preservados |
| SE — Sergipe | [TJSE](../tjse/README.md) | [TRF5](../trf5/README.md) | [TRT20](../trt20/README.md) | [TRE-SE](../tre-se/README.md) | Ver TJ | Escolher após fechar ou registrar limites da frente atual |
| TO — Tocantins | [TJTO](../tjto/README.md) | [TRF1](../trf1/README.md) | [TRT10](../trt10/README.md) | [TRE-TO](../tre-to/README.md) | Ver TJ | Certidões TJTO; SEEU/SICAP pendentes |

## Como trabalhar uma UF

1. Abrir a ficha do TJ e conferir o próximo passo e as pendências.
2. Ler contratos e smokes dos sistemas relevantes; revalidar o código e a origem (Fase 1).
3. Tratar processos e certidões separadamente; registrar tipo, grau, PF/PJ, busca e limitações.
4. Implementar somente o que foi medido, testar, ativar por gate e fazer smoke autorizado.
5. Atualizar a ficha do tribunal, contrato/ledger e uma linha no backlog no mesmo commit.
6. Antes de chamar a UF de coberta, revisar também TRF, TRT, eleitoral/militar e fontes nacionais
   que fizerem parte da oferta. Bloqueios documentados não impedem avançar, mas continuam abertos.

## Referências territoriais

A associação regional serve à navegação, não decide competência de um processo. São Paulo tem
TRT2 e TRT15: é preciso conferir a localidade. Referências oficiais consultadas em 07/10/2026:
[CJF — regionalização e seis TRFs](https://www.cjf.jus.br/publico/exposicao-virtual-a-jf-nos-35-anos-da-cr/),
[TRF6 — Minas Gerais](https://portal.trf6.jus.br/institucional/),
[TST — estrutura regional](https://www.tst.jus.br/documents/18640430/33216013/RGJT.pdf).

[CNJ — relação de tribunais](https://www.cnj.jus.br/tribunais/) e
[CNJ — tribunais militares estaduais](https://www.cnj.jus.br/tribunais-de-justica-militar/)
complementam a identificação dos órgãos.

**Retomada GO autorizada, 10/10/2026:** custos aprovados para prosseguir; OAB páginas 1–9
em duas sessões/101 públicos sem controle arquivado. Jurisprudência ICMS positiva, página 2
comprovada e um inteiro teor PDF/16 páginas; prova técnica, entrega no produto pendente.
Quatro tarefas novas/R$ 0,12 estimados de solver. Descoberta arquivada e demais pendências
mantidas abertas, conforme [ficha TJGO](../tjgo/README.md#retomada-autorizada--10102026).

**Entrega GO em 10/10/2026:** documentos públicos Projudi integrados sob demanda na ficha, PDF/HTML/CMS reais e controller sem débito; 31 testes/94 asserções e parciais revisadas visualmente nos dois temas/desktop/celular. Descoberta arquivada/carteira integral/jurisprudência integrada/SEEU/custas continuam abertos; custos aprovados. [Estado e limites](../tjgo/README.md#documentos-publicos-entregues-na-ficha--10102026).

**Descoberta GO em 10/10/2026:** filtro explícito de arquivados no provider/fonte confirmado por OAB (14 páginas, 151 públicos/133 Arquivado, controle conhecido recuperado) e CNPJ (15 Arquivado, primeira de5.418 páginas, controle recuperado). Parser da anotação corrigido; 122 testes/628 asserções. CPF arquivado e integração automática de ambos os recortes à fila/UI/API ainda abertos; não declarar carteira integral. [Contrato](../tjgo/projudi.md#descoberta-explicita-de-arquivados--10102026).

**GO em11/10/2026:** teste padrão/arquivados por OAB/documento disponível apenas ao admin em `/app/admin/tjgo`, paginação manual/JSON interno sem alterar carteira.49 testes/225 asserções e visual formulário claro/escuro desktop/celular. SEEU revalidado405/captcha; PJ1 formulário atual em hostpjd200 sem emissão homologada. Jurisprudência fora da etapa por decisão do usuário; pendências permanecem explícitas.

**GO em12/10:** operador enviou resultados positivos do teste admin padrão/arquivados, inclusive processo grau2 e situação de arquivamento qualificada. Duas páginas não completam o recorte de11 páginas anunciado; carteira/API comercial e controle CPF continuam pendentes. Jurisprudência fora desta etapa.

**GO13/10:** teste admin TJGO ganhou consulta sequencial em um botão, com progresso/deduplicação e Parar/Continuar, até40 páginas. Sem liberar carteira/API comercial ou inferir cobertura integral; validação sintética nos dois temas/desktop/celular, custo novoR$0.


**GO 14/10/2026:** carteira completa do controle histórico homologada pela fila (14+9 páginas/252 CNJs), percurso1–52 e retomada53–56 reais em controle de alto volume, banco exclusivo/sem atribuir OAB ao usuário. SEEU público próprio por CNJ ficha/atos/acervo reais107/270 eventos,106/266 válidos/replay; PDPJ autenticado, CPF arquivado positivo e certidões restantes continuam dependentes de dados/ações específicos. [Ficha e provas atuais](../tjgo/README.md#homologação-real-de-carteira-e-seeu--14102026).
