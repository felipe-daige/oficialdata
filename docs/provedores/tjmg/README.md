---
status: em-andamento
atualizado: 2026-12-03
owner: OficialData
tags: [judicial, tribunal, tjmg]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJMG — memória de cobertura

## CPF liberado no eproc de 1º grau — 02/11/2026

`tjmg_eproc_primeiro_grau` passou a atender **CPF** na varredura judicial
(`varredura_judicial.fontes`), por positivo em laço fechado: a busca pelo documento de uma parte do
nosso próprio acervo devolveu os mesmos 8 autos que já tínhamos lido por outro caminho. O 2º grau
**não** foi liberado — com o mesmo CPF deu vazio, e grau não herda prova do outro.
[Provas e custo](smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau-em-laço-fechado).
Limite do grau (teto de 1.000, PJe não migrado e sistema clássico fora) não mudou.

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF valido`, `nome exato`, `comarca TJMG resolvida ou escolhida`.

RUPE por comarca, somente feitos em andamento. Não inferir comarca vizinha por domicílio. Solicitação é ato não idempotente: retomar protocolo existente, sem reemitir. Homônimo ou divergência não é positiva.

Prova revisada: Contrato registra cível PF liberada em 27/08/2026. Não localizar prova criminal PF apenas pela declaração de capacidade das duas naturezas; conferir o PDF específico antes de promover homologação.

Referências: [contrato RUPE](../../verticais/advocacia/certidao-tjmg-rupe.md), `CertidaoTjmgFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Dois graus eproc aceitam PF pelo contrato; positivos CEMIG são PJ. Não localizado positivo CPF nesses graus nos registros examinados. PJe não migrado e sistema clássico são outros acervos, sem inclusão pela prova eproc. Certidão RUPE por comarca não é carteira processual integral.

Referências: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md) e classes eproc por grau. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

**Certidões RUPE PJ — revisão 01/11/2026:** duas naturezas na base `CertidaoTjmgFonte`,
provider `rpa_tjmg`, slug `tjmg/certidao`; escopo por **comarca** e feitos **ativos**.
Não significa negativa estadual ou histórica. Pedido é ato não idempotente: retomada consulta
o protocolo existente. Natureza/veredito/identidade vêm do PDF, não apenas da tela de
andamento. Provas e incidentes no [contrato RUPE](../../verticais/advocacia/certidao-tjmg-rupe.md),
revisão no [ledger](smokes.md); gates/preço/município-comarca continuam obrigatórios.

**Kit CNPJ, 01/11/2026:** os dois graus eproc têm positivos CEMIG de 14/09/2026,
1.000 registros por grau, referenciados no [ledger](smokes.md). Contrato herdado de
`EprocProcessosFonteBase`, provider `eproc`, slugs `eproc/tjmg/primeiro-grau` e
`eproc/tjmg/segundo-grau`: relação `data[0].processos[]`, consulta documental e fichas
públicas com limites próprios. Teto de 1.000 não implica histórico completo. PJe não migrado
e clássico são lacunas distintas; consulta por número no PJe não prova descoberta CNPJ.
Ambos candidatos do kit desabilitado, sujeitos ao catálogo/gates/preço da conta; sem nova chamada.

Eproc 1º/2º e certidões RUPE têm caminhos distintos. Documentos antigos que dizem que a fonte RUPE não existe divergem das classes de certidão registradas nesta leitura; conferir classe/config e provas antes de reabrir implementação.

**Dois sistemas processuais no 1º grau (23/10/2026):** o TJMG migra o PJe para o eproc comarca a comarca, com o mesmo número `5…`. O `5…` que não migrou só existe no PJe, lido por número pela `tjmg_pje_processos`; o resto fica com o eproc. Contrato e roteamento em [pje.md](pje.md). Eproc lendo por número um `5…` migrado provado em 23/10 ([ledger](smokes.md)). Pendente: 2º grau do PJe (não medido) e atos iguais no mesmo dia, que a gravação junta.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [PJe 1.x por número](pje.md): contrato da consulta pública do PJe e o roteamento PJe × eproc.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidao-tjmg-rupe.md](../../verticais/advocacia/certidao-tjmg-rupe.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-03 — **PDPJ combinada ao lado do eproc** no modal "Buscar processos" e na busca nacional (`advocacia.pdpj_ao_lado_da_propria`, aprovado pelo Felipe). O lote 1175 (24/11) achou 2 processos pela PDPJ e nenhum pelo eproc dos dois graus; `tjmg_pje_processos` só abre por número, então o PJe não migrado não é descoberto por CPF/CNPJ pela fonte própria. O #135 tinha tirado a PDPJ do modal e reabriu a lacuna; corrigido aqui. As `_g1`/`_g2` seguem fora. No total da busca nacional, a PDPJ só soma o que passar do que o tribunal já contou (`ResultadoBuscaNacional`).
- 2026-12-01 — `certidao_tjmg_criminal` passa do preço de investigação (R$ 9,90) ao das certidões (R$ 4,90 no Gratuito, com o desconto do plano), decisão do Felipe. Segue sensível: a finalidade declarada continua exigida. Na API já tinha o preço da cível desde 09/11. Teste: `AjustesPreco20261201Test`.

- [x] 2026-11-11 — Certidão TJMG na API: doc pública e recusa na porta diziam que `municipio` só resolvia as 298 sedes, falso desde 2026-08-28 (mapa de 853 municípios). `municipio` virou o caminho recomendado e `comarca_id` o atalho opcional; decidido NÃO publicar lista nem endpoint de comarcas (id interno do RUPE não vira contrato). No lugar, o `/v1/orcamento` das duas certidões devolve `alvo.comarca` e `alvo.comarca_id` deduzidos, para conferir de graça antes de protocolar. Motivo: dúvida do integrador da LM Corretora. Sem consulta externa.

- [x] 2026-11-08 — Processo 17080: `ativo/passivo` do PJe viraram `embargante/embargado` no eproc, preservando nomes. Falso evento legado de partes corrigido com backup; regressão confirma a proteção entre sistemas, sem consulta externa. [Ledger](smokes.md#2026-11-08--falso-alerta-legado-de-partes-processo-17080).

- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; partes recuperadas na apresentação sem reconsulta. Ficha destaca logo/localização e distingue PJe/eproc, inclusive migração. Contrato em [pje.md](pje.md); conferência local no [ledger](smokes.md).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- [x] 2026-10-27 — 11403 e 11404 migraram para o eproc em 24/10; lidos pelos dois sistemas no mesmo dia, geraram 4 e-mails falsos de "Mudança de vara" e 79 atos antigos como novidade. Atos corrigidos para histórico, troca de sistema deixou de alertar ([ledger](smokes.md)).
- [x] 2026-10-27 — Leitura no eproc apagava `extras.migrado_para` (id 11391, 26/10) e a varredura seguinte voltaria ao PJe; marca preservada em `PersistenciaProcessos` e devolvida ao 11391 ([ledger](smokes.md)).
- 2026-10-23 — PJe do TJMG volta só por número (`tjmg_pje_processos`): três `5…` monitorados desde 21/09 nunca liam andamento pelo eproc. Frase de migração do PJe reconhecida; medição gratuita no [ledger](smokes.md).
