---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, origem, sefaz-ba, cnd-estadual, caminho-proprio]
---

# SEFAZ-BA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual (Certidão Negativa de Débitos Tributários)](certidao-debitos.md): contrato do DSCRE público medido em 30/10/2026 por GET, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only, com original30/10 e provaAPI02/11; gate fechado.

## Contrato e autoridade

Origem institucional: Secretaria da Fazenda do Estado da Bahia, sistema **DSCRE**
(`servicos.sefaz.ba.gov.br/sistemas/DSCRE`), módulo `/Modulos/Publico/`. A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider declarado no registry: `sefaz_ba_dscre` (gratuito; `billable: false`, `price: 0.0`).
Fonte: `CndEstadualDiretaBaFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=BA`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_ba` nasce FECHADO** (linha comentada em `config/advocacia.php`).
Enquanto estiver fechado, a BA sai pela InfoSimples (`sefaz/ba/certidao-debitos`, ~R$ 0,24).

⚠️ Não confundir com as **certidões judiciais** do TJBA (`tjba_certidoes`, `tjba_saj`), que são de
outro órgão e seguem seu próprio contrato.

## Próximos passos e manutenção

- [x] Formulário WebForms, campos com grafia exata e transporte medidos por GET (30/10/2026).
- [x] Texto e campos do documento lidos de uma certidão pública real (27/01/2025) e cobertos por teste.
- [x] Fonte, provider, ramo no resolver, gate fechado e testes offline (30/10/2026).
- [x] **1º ato autorizado pelo Felipe** (30/10/2026): certidão NEGATIVA 20265414051 no nosso CNPJ, 2,32 s, R$ 0 — [ledger](smokes.md).
- [x] Achados do ato no código: o 3º passo (`Relatorios/Relatorio.aspx`) e o fallback de leitura do PDF (`TextoPdf::melhorEsforco`).
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_ba_dscre`.
- [ ] Medir o desfecho **Positiva** (alvo com débito na BA) e o restritivo real (hoje `restrita_regex` é hipótese).
- [ ] Medir emissão por **Inscrição Estadual** e por **CPF**.
- [ ] Avaliar a conferência pública de autenticidade como releitura, sem reemitir.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público, o código do caminho próprio
  com o gate fechado e, no mesmo dia, o **1º ato autorizado**: certidão negativa 20265414051 no nosso
  CNPJ, 2,32 s, R$ 0. Os dois achados do ato (o 3º passo do download e o PDF ilegível pelo leitor
  nativo) entraram no código. Gate segue fechado; nenhum preço, cota ou disponibilidade alterados.

## API estadual própria — homologação02/11,22h

Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**20265468274**,
99057bytes,SHA256`aa7def248ecabbe3953b1da9372b113e8dd7be328a0cdba0bd23bf0385833b89`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Tributos estaduais e dívida ativa/PGE, todos os estabelecimentos; razão social mascarada, identidade peloCNPJ completo; prazo60dias e cartãoCPF/CNPJ conjunto.

- [x] API/fila/arquivo/download/isolamento/replay/falha cobertos localmente,sem rede externa.
- [x] Prova funcional realAPI nesta rodada; banco/contas/fila privados,não abertura pública.
- [ ] Demais alvos,CPF/IE/positiva/restrição próprios,volume e disponibilidade sustentados.

CanalAPI agora exige assinaturaPDF,órgão eCNPJ/CPF associados no original,controle/emissão/
validade/situação legíveis antes doveredito; divergência estorna sem repetir. MT não reenvia
POST interceptado pelo gate naAPI;MS/MA limitam uma leitura de captcha por intenção. Política
web anterior preservada. Nenhum gate/preço/plano/cota alterado;abertura continua conjunta.

Equivalência: [slug atual](https://infosimples.com/consultas/sefaz-ba-certidao-debitos/)
aponta a mesma família/portal. PDFs históricos locais foram encontrados por eventos do
slug mesmo com`uf=null` no bloco; órgão conferido no conteúdo,sem inferir ausência por esse
campo. Comparação do contrato negativo registrada noledger; outros desfechos não se
homologam por essa correspondência.

Log02/11,22h — API e conferência do original reforçadas;154testesPHP/1329asserções e
72 testes Node locais aprovados. Provas/gastos em`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## Revisão03/11 — API e fila

- [x] Prova privadaAPI com conta comum de02/11 reutilizada, hash do original reconferido;
  orçamento/aceite/fila/arquivo/download/isolamento/replay já completos, sem nova emissão.
- [x] Lote **local**20intenções, teto5emvoo e429sem débito extra, arquivos entregues.
- [ ] Terceiro/desfechos e recuperação/volume/disponibilidade sustentados na origem;
  abertura conjunta permanece separada. Nenhuma capacidade comercial deduzida do lote.

Log03/11 — lacuna local de fila coberta, originais preservados e gate fechado; [ledger](smokes.md).
