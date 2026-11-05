---
status: concluido
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes]
---

# TJES — inventário de fontes

[Visão geral](README.md) · [Smokes](smokes.md)

## Fontes verificadas no código e runtime

| Chave | Grau / natureza | Pessoa | Preço de tabela | Custo |
|---|---|---|---|---|
| `certidao_tjes` | 1ª instância · `99` Todas exceto família (cível, criminal, auditoria militar, execuções fiscais, recuperação judicial) | PF · PJ | R$ 1,00 | R$ 0,00 |
| `certidao_tjes_civel_2g` | 2ª instância · `1` Cível | PF · PJ | R$ 1,00 | R$ 0,00 |
| `certidao_tjes_criminal_2g` | 2ª instância · `5` Criminal | PF · PJ | R$ 1,00 | R$ 0,00 |

Classes: `CertidaoTjesFonteBase` + `CertidaoTjesFonte`, `CertidaoTjesCivel2gFonte`,
`CertidaoTjesCriminal2gFonte`. Provider `rpa_tjes` (`RpaTjesProvider`), cliente
`RpaClient::tjesCertidao()`, nó `rpa-tjes` (`docker/rpa/src/tjes/`, imagem delta
`Dockerfile.tjes`). Liberadas em `advocacia.fontes_publicas_liberadas` em 05/11/2026, depois do
smoke PJ nos dois graus.

Registradas também em: `advocacia.catalogo_fontes` (card + especificidades), `esferas`
(`estadual`), `precos`, `custo_proprio`, `requisitos_pf` (`nome`, `nome_mae`), `grupos.judicial`,
`busca_sinonimos`, `consultas.fonte_etapa|fonte_nome|fontes`, `orgaos.por_fonte` → `tjes`,
`relatorios.certidoes_dossie.ES`, `relatorios.observacoes_tj.ES`,
`ResultadoDetalhePresenter::ORDEM`/`SIGLAS` e `ComprovanteArquivador::ROTULOS_FONTE`.

**Uma emissão cobre cinco naturezas no 1º grau** — vender cível, criminal, fiscal e recuperação
separadas cobraria cinco vezes pelo mesmo documento (decisão do Felipe, 05/11/2026). O 2º grau não
tem "todas": são duas certidões. Família (`3`) fica fora, por ser dado sensível.

## O que ainda NÃO existe para o ES

- **Varredura processual.** Nenhuma classe para `8.08`, e não é por falta de trabalho nosso: a
  consulta pública do TJES devolve `300` e manda para o **PDPJ/JUSBR**, com login gov.br. A
  descoberta por documento do ES mora lá — medir no JUSBR antes de prometer cobertura.
- **PF homologado.** O catálogo aceita PF, mas a origem confere o nome da mãe contra o cadastro;
  sem a grafia exata, a resposta é `CADASTRO_DIVERGENTE` (fatal, sem cobrança).
- **Veredito positivo.** Nosso alvo não tem processo no ES, então só o "NADA CONSTA" foi medido.
- **Certidão de família e execução penal (SEEU)** seguem fora do produto.

Fontes nacionais não são automaticamente homologação local.
