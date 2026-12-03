---
status: em-andamento
atualizado: 2026-12-02
owner: OficialData
tags: [judicial, tribunal, tjrs]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJRS — memória de cobertura

**Processos por CNPJ, 18/11/2026:** pelo PDPJ do CNJ (`pdpj_processos_tjrs`), base nacional filtrada por este
tribunal, R$ 0, na varredura PJ e na busca nacional. Capa e último ato, sem a trilha; CPF sem prova.
Contrato e prova: [CNJ](../cnj/README.md#pdpj-fonte-por-tribunal--18112026).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `RG`, `orgao_expedidor`, `uf_rg`, `nome_mae`, `birthdate`.

Onze tipos PF. Sete cíveis de 1º pesquisam nome exato; CPF impresso não confirma identidade. Folha corrida: condenação definitiva ou pena ativa; criminal: condenação definitiva, não distribuição pendente. Duas LC 135/2010 de 2º não são certidões genéricas e conferem identidade por RG, pois não imprimem CPF. Recusa/homonímia não é veredito.

Prova revisada: Contrato registra onze emissões PF em 21/09/2026 com qualificação completa. Endereço não é requisito PF; sexo/nacionalidade/estado civil não recebem defaults. Nome do cadastro do tribunal pode divergir no 2º, com RG conferido.

Referências: [contrato das três famílias](../../verticais/advocacia/certidoes-distribuicao-tjrs.md), `TjrsDistribuicaoFonteBase`/`TjrsInelegibilidadeFonteBase` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Dois graus eproc continuam com acesso/contrato positivo não concluídos no recorte examinado. Campo CPF publicado ou implementação compartilhada não substituem resposta positiva. Não contornar o bloqueio, pedir credencial OAB ou promover cadastro nominal de certidão a descoberta CPF.

Referências: [contrato eproc congelado](eproc.md) e [ledger](eproc-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RS**.

## Onde retomar

**Certidões CNPJ no dossiê — revisão 01/11/2026:** sete tipos cíveis de 1º grau aceitam PJ.
Consulta é **nominal**, pela razão social exata: CNPJ impresso não comprova pesquisa documental
ou validação cadastral. Cobertura estadual por comarcas não inclui certidão cível genérica de
2º grau. Folha corrida/criminal/inelegibilidade são PF no contrato e ficam para depois.
Recusa eletrônica pode decorrer de homonímia/nome e não é veredito positivo. Contrato detalhado
em [certidões TJRS](../../verticais/advocacia/certidoes-distribuicao-tjrs.md), código
`TjrsDistribuicaoFonteBase`; revisão no [ledger](smokes.md). Complemento nominal independente,
sem promoção à descoberta documental automática do kit.

**Remedição 21/11/2026:** consulta pública eproc segue `403`; login pousa no realm nativo do TJRS (sem gov.br); o app novo `consulta.tjrs.jus.br` busca parte só por nome. Sem porta própria por documento ([ledger](eproc-smokes.md#2026-11-21--remedição-sso-pelo-pdpj-login-nativo-e-o-app-novo-por-nome)).

Processos eproc: gates não prontos nesta leitura; prova de 403 também com Chrome honesto em 06/10 está no ledger. Frente encerrada após o bloqueio conforme orientação do usuário. Isso NÃO bloqueia automaticamente as certidões: há fontes próprias registradas prontas no mesmo tribunal.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjrs-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Pedido de acesso automatizado](pedido-acesso-automatizado.md) — dois e-mails prontos em 21/11/2026: suporte do eproc (`eproc@tjrs.jus.br`, API/MNI ou convênio) e SIC pela Lei de Acesso à Informação (`informacoescidadao@tjrs.jus.br`, prazo legal de 20 dias). **Enviados em 21/11/2026 17:52**; prazo do SIC 11/12/2026.
- [certidoes-distribuicao-tjrs.md](../../verticais/advocacia/certidoes-distribuicao-tjrs.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-02 — PDPJ vendido por grau na tela: `pdpj_processos_tjrs_g1` e `_g2` (a origem não filtra grau; a relação é varrida até 2.000 e ficam os do grau). A combinada `pdpj_processos_tjrs` saiu da vitrine e segue na busca nacional, numa chamada. [CNJ](../cnj/README.md#2026-12-02--pdpj-vendido-por-grau-na-vitrine).
- 2026-11-21 — Pedido de acesso finalizado: canais conferidos no portal (suporte do eproc e SIC/LAI); a API de Dados Abertos do TJRS só tem orçamento. Enviados no mesmo dia, 17:52, de contato@oficialdata.com.br.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
