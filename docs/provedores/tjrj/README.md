---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [judicial, tribunal, tjrj]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJRJ — memória de cobertura

## CPF liberado no eproc de 1º grau — 02/11/2026

`tjrj_eproc_primeiro_grau` passou a atender **CPF**: a busca devolveu duas execuções fiscais de 2026
para o alvo. O 2º grau deu vazio e segue só CNPJ; o sistema antigo DCP continua fora desta fonte.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `UF RJ e municipio/comarca CJE`, `finalidade da modalidade`.

Quatro competências por comarca/finalidade, capital/interior separados e pedido/obtenção distintos. PF depende de liberação específica; nascimento/filiação não podem ser inventados. Fazendária de pessoa não é certidão de imóvel.

Prova revisada: Positivo/negativo PF por competência não localizado nas referências desta revisão. Capacidade PF atual da classe e presença no catálogo não substituem emissão real identificada; comentário histórico PJ-only não descreve sozinho a configuração vigente.

Referências: `TjrjDistribuicaoFonteBase` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Dois graus eproc têm provas históricas CNPJ; não foi localizado positivo CPF no contrato/ledger examinados. Revenda `tjrj_eproc_processos` não constitui outro acervo para somar cobrança. DCP/eJUD não ficam cobertos por prova eproc; certidões por comarca continuam complementos independentes.

Referências: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md) e classes eproc por grau. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RJ**.

## Onde retomar

**Certidões PJ no dossiê — revisão 01/11/2026:** cível, criminal, falência e fazendária
usam `TjrjDistribuicaoFonteBase`, provider `tjrj_certidoes`, duas etapas de pedido/obtenção.
Escopo é comarca/finalidade, com competências próprias da capital e do interior; não equivale
a varredura estadual. Tipo, documento e pedido entregue são conferidos. Prazo/limites e preço
dependem do pedido e catálogo; não disparar reemissão para “acompanhar”. Ramo PF depende de
gate específico e fica adiado nesta frente. Revisão no [ledger](smokes.md).

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

**Dois sistemas processuais no 1º grau (23/10/2026):** o acervo `0…` anterior ao eproc segue no sistema antigo (DCP) e é lido por número pela `tjrj_dcp_processos`, na API pública da Consulta Processual; o `3…` fica com o eproc. Contrato e roteamento em [dcp.md](dcp.md). Pendente: 2º grau do sistema antigo (`ejud`), processo volumoso e segredo de justiça.

## Documentos neste diretório

- [`cje-no-navegador.md`](cje-no-navegador.md) — 🔴 **leia antes de portar o CJE para robô.** As 6 telas do assistente medidas no navegador em 03/11 (R$ 0,00, nada protocolado), as seis armadilhas que fazem a tela "travar sem erro", e a confirmação de que o hCaptcha do CJE tem o mesmo formato do TJPA — o driver comum serve sem alteração.

### Contrato do recorte eproc no kit CNPJ (01/11/2026)

`tjrj_eproc_primeiro_grau` e `tjrj_eproc_segundo_grau` usam o provider próprio `eproc`,
com slugs `eproc/tjrj/primeiro-grau` e `eproc/tjrj/segundo-grau`. As classes herdam
`EprocProcessosFonteBase`: consulta documental, envelope normalizado de relação processual,
limite por portal e custo de captcha próprio; `alvo_nome` auxilia a participação da parte,
pois os documentos nas fichas podem vir mascarados. A confirmação do polo não decorre apenas
do CNPJ usado na busca. Gates e preço permanecem no catálogo da conta.

As provas CNPJ de 17/09/2026, referenciadas no [ledger](smokes.md), permitem incluir ambos
como candidatos do kit, declarando teto de 1.000 registros por grau. DCP/eJUD não integram
este recorte. Não duplicar com a revenda `tjrj_eproc_processos`, nem inferir abrangência
criminal ou ausência de processos restritos. Custos históricos não são orçamento atual.
Não houve nova consulta externa nesta revisão; a disponibilidade atual não foi homologada.

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Sistema antigo (DCP) por número](dcp.md): contrato da API da Consulta Processual e o roteamento DCP × eproc.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-03 — **PDPJ combinada ao lado do eproc** no modal "Buscar processos" e na busca nacional ([regra](../tjmg/README.md#log)). Medição R$ 0: um CNPJ já pesquisado em 23/11 deu 2 processos no eproc próprio (1º e 2º grau) e 15 na PDPJ; os 13 a mais têm número `0…`, de varas e câmaras, todos distribuídos até 2024 (antes da leitura própria). Pelo padrão do número parecem DCP e PJe, não conferido processo a processo; a fonte própria só abre o DCP, e por número.
- 2026-11-01 — Contrato do recorte CNPJ eproc e referências às provas dos dois graus conferidos contra classes/censo local; incluídos como candidatos do kit ainda desabilitado, sem chamada externa.

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-23 — Sistema antigo (DCP) por número (`tjrj_dcp_processos`): dois `0…` monitorados desde 20/10 nunca liam andamento pelo eproc. Medição gratuita no [ledger](smokes.md).
