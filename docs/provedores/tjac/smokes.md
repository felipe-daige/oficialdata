---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, tjac]
---

# TJAC — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — auditoria documental do kit CNPJ

CNPJ positivo e-SAJ 1º (106 em dois controles) e 2º (10).
Prova histórica em [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md),
seções da expansão de 02/09 e revalidação de 10/09. Contagens são das medições, não expectativa
atual. Consulta documental não prova cobertura criminal, identidade de cada registro ou
completude do tribunal; outros sistemas, sigilo e paginação mantêm limites próprios.
Sem consulta externa, gasto ou alteração de oferta nesta revisão. CPF fica para etapa posterior.

## 2026-11-01 — classificação documental PF do kit

As filhas e-SAJ e eproc aceitam PF pelo contrato compartilhado, mas as provas processuais examinadas são CNPJ/OAB/número. Não foi localizado positivo CPF por grau nos ledgers/contratos revisados; isto não afirma que nunca houve teste. Antes de admissão PF, localizar resposta positiva autorizada com identidade e alcance declarados.

Referências: [e-SAJ](../../produtos/monitoramento-processos/esaj-direto.md), [eproc](eproc.md) e [ledger eproc](eproc-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF no e-SAJ de 1º grau, em laço fechado

A busca por CPF devolveu **o mesmo auto** que o DJEN havia publicado para a parte
(`0721545-44.2024.8.01.0001`, 2ª Vara Cível): `tjac_esaj_primeiro_grau` passou a atender CPF.
O 2º grau deu **vazio** com o mesmo CPF e segue só CNPJ — grau não herda prova do vizinho.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-13 — positivo por CPF no e-SAJ de 2º grau, em laço fechado

`tjac_esaj_segundo_grau`: **1 auto, o mesmo** que a Primeira Câmara Cível publicou no DJEN
(`0009734-51.2012.8.01.0001`, apelação cível) — o grau passou a atender CPF (R$ 0,00). O mesmo CPF no
`tjac_eproc_segundo_grau` deu vazio, e isso **não** é prova contra o eproc: o processo é do acervo
e-SAJ. A prova própria do eproc 2º espera um alvo de processo eproc (o nome escolhido não existia na
base do `busca_cpf_por_nome`).

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.
