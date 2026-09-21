---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjrs, eproc, processos]
---

# TJRS — eproc oficial

## Documentos neste diretório

- [Catálogo](catalogo.md): graus e custo.
- [Smokes](smokes.md): medições e bloqueios.

## Contrato e implementação

`TjrsEprocPrimeiroGrauFonte`/`TjrsEprocSegundoGrauFonte`, CNJ `8.21`, reutilizam `EprocProvider`: HTTP, cookies e CAPTCHA. Endereço: `https://eproc{1|2}g.tjrs.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`.

**Contrato local ainda sem resposta positiva medida.** Campos compartilhados: `txtNumProcesso`, `txtCpfCnpj`, `rdoTipo`, `txtInfraCaptcha`; chave opcional no POST `txtNumChave`. Não presumir teto ou tipo idêntico de CAPTCHA antes de homologar. Nenhum PJe, DataJud ou DJEN neste fluxo.

Chave criptografada reaproveita `processos.eproc_chave`, fora de URL/log. Chave recusada tenta consulta pública com sessão nova. Segue “todos os eventos” quando disponível. Só remove a declaração de janela quando a sequência de 1 ao maior evento está presente. Sem chave, acompanhamento sujeito aos limites públicos.

Fallback **assistido** ao portal oficial na prévia de cobertura. Não há segundo host do RS homologado para fallback automático; a mesma URL não é repetida.

## Gates e fases

- `EPROC_TJRS_1G_HABILITADO`/`EPROC_TJRS_2G_HABILITADO`: `false`.
- `EPROC_TJRS_1G_URL`/`EPROC_TJRS_2G_URL`: hosts oficiais por grau.
- `EPROC_TJRS_VIA_PROXY_RESIDENCIAL`: opcional. 🔴 **Não serve, e a hipótese morreu em 2026-09-21:** o `403` não é egresso — Chrome real do IP de produção leva o mesmo `403`. O eproc do TJRS está atrás do SSO do PDPJ (`sso.cloud.pje.jus.br`, `client_id=eproc-tjrs-1g`), a MESMA porta GOV.BR do TJSP. Caminho é importar sessão, não trocar de saída. Ver [smokes](smokes.md).
- [x] Fontes, catálogo, roteamento e testes do transporte compartilhado.
- [ ] Importar sessão GOV.BR (playbook do TJSP, já no ar) e confirmar que a conta Prata do titular abre a consulta do TJRS — pode exigir OAB. Só então CAPTCHA, ficha e os dois graus.
- [ ] Homologar chave autorizada, completude e atualização antes de ativar.

`ProcessosSulTest` e regressão `EprocTrf6Test`/`EprocTjmgTest`/`EprocTjrjTest`: fixtures compartilhadas **não homologam RS**. [Motor](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-09-20 — Integração construída e desligada: HTTP 403 na rede disponível, inclusive via saída residencial testada.
