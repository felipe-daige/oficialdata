---
status: concluido
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, origem, sefaz-ma, cnd-estadual, caminho-proprio]
---

# SEFAZ-MA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual](certidao-debitos.md): contrato do formulário JSF medido em 31/10/2026, incluindo a cadeia TLS que a origem não serve e o captcha de imagem.
- [Smokes](smokes.md): ledger append-only de atos na origem. ✅ **Primeira certidão em 31/10/2026**, mais os três atos que falharam antes.

## Contrato e autoridade

Origem institucional: Secretaria de Estado da Fazenda do Maranhão, aplicação **JSF/RichFaces**
(`sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf`).
A chave comercial continua **`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto,
o preço ou a cota.

Provider no registry: `sefaz_ma_cnd`. Fonte: `CndEstadualDiretaMaFonte`, **fora do `FonteRegistry`**
— quem a devolve é o `CaminhoDiretoResolver::efetiva()` para alvo `uf=MA`, com o gate aberto.

🔴 **O MA passou meses como "não medido" por um diagnóstico errado.** A tabela de UFs dizia
"cadeia TLS incompleta; falta o intermediário no nosso bundle". A falta é na **resposta da origem**:
o servidor manda só a folha, sem o `GlobalSign GCC R3 DV TLS CA 2020`. Resolvido em 31/10/2026
buscando o elo no campo AIA do próprio certificado, com verificação **estrita**.

⚠️ **Custa, e dentro da regra.** O captcha é imagem de 4 caracteres resolvida por OCR comprado
(~R$ 0,015/tentativa) — ~16× mais barato que os ~R$ 0,24 da revenda, e por isso cabe na decisão de
31/10/2026 que autoriza pagar solucionador quando o ato sai abaixo da revenda.

🔴 **Gate `cnd_estadual_direta_ma` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Cadeia TLS resolvida sem relaxar verificação (31/10/2026) — `Support\Egresso\CadeiaIncompleta`.
- [x] Contrato do formulário mapeado por GET público, com os campos e o captcha (31/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e **18 testes offline** (31/10/2026).
- [x] ✅ **Primeiro ato em 31/10/2026**: certidão NEGATIVA nº 269601/26, 9,25 s, R$ 0,0150 de OCR. Quatro tentativas — ver [ledger](smokes.md).
- [x] As duas hipóteses caíram: o fluxo tem **três passos A4J** e o campo do documento **troca de nome**; as expressões do PDF foram corrigidas contra o original (a primeira versão inventava o número).
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_ma_cnd` (9,3 s, 1 amostra).
- [ ] Medir a confiabilidade do OCR com volume: 1 acerto não é uma taxa.
- [ ] Medir os desfechos **Positiva** e **restritivo** (o restritivo é hipótese em config).

## Log

- 2026-10-31 — ✅ **MA entrega.** Certidão NEGATIVA nº 269601/26 em 9,25 s, R$ 0,0150. Três atos
  falharam antes com `NullPointerException` e a mesma tela byte a byte: o fluxo tem **três passos
  A4J**, o campo do documento **troca de nome** no meio, e quem diz se há documento é o
  `oncomplete` renderizado pelo servidor. Gate segue FECHADO — virada conjunta.
- 2026-10-31 — Diretório aberto. Cadeia TLS destravada (a falha era da origem, não do nosso
  bundle), formulário JSF mapeado por GET público, e o caminho próprio escrito com o gate FECHADO:
  provider, fonte, ramo do resolver e 18 testes sem rede. **Nenhuma certidão emitida**, nenhum
  preço, cota ou disponibilidade alterados.
