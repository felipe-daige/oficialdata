---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, origem, justica-trabalho]
---

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Justiça do Trabalho — fontes compartilhadas — fontes e integrações

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `UF e municipio quando exigido para TRT`, `nome e requerente na CEAT fisica conforme regional`.

Quatro chaves físicas/digitais com caminhos alternativos; regional é explícito e SP depende de município. Não trocar físico por digital nem presumir toda a Justiça do Trabalho. Requisitos, estratégias, egresso, homônimos e gates variam por TRT; lista extraída não é carteira integral.

Prova revisada: Testes recorrentes de 28/10/2026 usam fixtures. PF positiva real e alcance por TRT/acervo precisam ser localizados separadamente; prova de CNPJ ou de um TRT não homologa todos os demais.

Referências: [contrato recorrente](README.md#uso-recorrente-da-ceat--28102026), classes `CeatTrtFonte`/`CeatTrtDiretaFonte` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `ceat_direta`, `infosimples`, `pje_certidoes`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-11-13 — CEAT Digital com TRT fixo (`ceat_trt_digital_nacional_trt{1..24}`) para a busca processual nacional da API; fora do catálogo, mesmo gate da direta, desligada até medir ([§10](../../plataforma/api/busca-processual-nacional.md)). TRT3/TRT12 remedidos (processos): ver fichas.

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Uso recorrente da CEAT — 28/10/2026

- [x] `FonteCertidaoPorParte` implementado nas quatro fontes CEAT por herança/trait. `paramsParaParte`
  valida cadastro, gates/estratégia/egresso do TRT pedido e parâmetros do requerente quando exigidos.
  O regional explícito pode diferir da sede, mas SP sem município continua indisponível.
- [x] Vigilância habilita somente `ceat_trt_direta`; não troca acervo físico por digital, não usa
  revenda nem emolumento. A disponibilidade global não substitui a validação regional na assinatura
  e antes da cobrança. Custo da vigilância usa teto conservador R$ 0,015 em `advocacia.custo_maximo`.
- [x] `processosDe` consome os blocos já normalizados, inclusive números extraídos pelos providers
  dos documentos, e exclui grupos de homônimos; não há segundo leitor de formato/PDF.

Log 28/10/2026 — Contrato e mecanismo recorrente testados com dados sintéticos/fixtures locais;
nenhuma nova prova paga ou ampliação de homologação. Uso em produção depende do delta descrito
no [produto](../../produtos/monitoramento-processos/README.md#vigilância-por-certidão-ceat--28102026).
