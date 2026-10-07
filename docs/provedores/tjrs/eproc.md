---
status: congelado
atualizado: 2026-10-05
owner: OficialData
tags: [provedor, tjrs, eproc, processos]
---

> **Memória do tribunal:** [TJRS](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJRS — eproc oficial

## Documentos neste diretório

- [Catálogo](eproc-catalogo.md): graus e custo.
- [Smokes](eproc-smokes.md): medições e bloqueios.

## Contrato e implementação

`TjrsEprocPrimeiroGrauFonte`/`TjrsEprocSegundoGrauFonte`, CNJ `8.21`, reutilizam `EprocProvider`: HTTP, cookies e CAPTCHA. Endereço: `https://eproc{1|2}g.tjrs.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`.

**Contrato local ainda sem resposta positiva medida.** Campos compartilhados: `txtNumProcesso`, `txtCpfCnpj`, `rdoTipo`, `txtInfraCaptcha`; chave opcional no POST `txtNumChave`. Não presumir teto ou tipo idêntico de CAPTCHA antes de homologar. Nenhum PJe, DataJud ou DJEN neste fluxo.

Chave criptografada reaproveita `processos.eproc_chave`, fora de URL/log. Chave recusada tenta consulta pública com sessão nova. Segue “todos os eventos” quando disponível. Só remove a declaração de janela quando a sequência de 1 ao maior evento está presente. Sem chave, acompanhamento sujeito aos limites públicos.

Fallback **assistido** ao portal oficial na prévia de cobertura. Não há segundo host do RS homologado para fallback automático; a mesma URL não é repetida.

## Gates e fases

- `EPROC_TJRS_1G_HABILITADO`/`EPROC_TJRS_2G_HABILITADO`: `false`.
- `EPROC_TJRS_1G_URL`/`EPROC_TJRS_2G_URL`: hosts oficiais por grau.
- `EPROC_TJRS_VIA_PROXY_RESIDENCIAL`: 🔴 **eixo ERRADO, não só inútil — desligado (2026-09-21).** O `403` é uma **regra fixa de WAF (Cloudflare) na string `acao=processo_consulta_publica`**, 100% determinística: independe de UA, cookie, IP, TLS e navegador real. Sem sessão o app responde **302** (→ `SSO/login`), não 403 — logo o 403 não é sessionlessness. Quebrar a string (`%00`) passa a borda mas cai em ação desconhecida → SSO. **A única ação de consulta pública é justamente a bloqueada, e o transporte HTTP da família (`EprocProvider`) bate nela** — nenhum proxy resolve. Ver [smokes](eproc-smokes.md).
🔴 **FRENTE CONGELADA em 2026-09-21 — sem chave, e a única chave existente está vetada.** A cadeia
de SSO (`eproc → PDPJ realm pje → broker tjrs → keycloak-eks.tjrs.jus.br realm eproc → base nativa`)
**não federa gov.br em nenhum realm** (medido, ver [smokes](eproc-smokes.md)). As portas possíveis:

1. gov.br — **morta** (não existe na cadeia).
2. Conta nativa do eproc TJRS via **OAB/advogado** — **vetada pela decisão do produto: não usamos OAB, nunca** (Felipe, 2026-09-21).
3. Cadastro de cidadão no eproc — ainda que existisse, enxerga só processos onde a pessoa é parte, não a busca ampla por CPF/CNPJ que é o produto; e o cadastro provavelmente reexige gov.br/certificado.
4. HTTP público — **lacrado por WAF** determinístico; egresso/proxy medidos e mortos.

**Não há caminho a construir.** Nada a fazer no código até o TJRS habilitar gov.br para o eproc ou
abrir uma consulta pública sem conta — o que não depende de nós.

- [x] Fontes, catálogo, roteamento e testes do transporte compartilhado (permanecem, desligados).
- [x] Root cause do 403 medido: regra de WAF na URI, caminho público lacrado. Ver [smokes](eproc-smokes.md).
- [x] Cadeia de SSO medida: TJRS não fala gov.br; porta é conta nativa (OAB), vetada. Frente congelada.
- Gates seguem OFF; TJRS fora de `fontes_publicas_liberadas`. Reabrir só se a origem mudar.

`ProcessosSulTest` e regressão `EprocTrf6Test`/`EprocTjmgTest`/`EprocTjrjTest`: fixtures compartilhadas **não homologam RS**. [Motor](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-09-20 — Integração construída e desligada: HTTP 403 na rede disponível, inclusive via saída residencial testada.
- 2026-09-21 — Root cause corrigido: o 403 é regra de WAF na string `acao=processo_consulta_publica` (determinística; sem sessão o app dá 302, não 403), e a única ação de consulta pública é a bloqueada — caminho público lacrado por desenho. Ver [smokes](eproc-smokes.md).
- 2026-09-21 — Cadeia de SSO medida (`eproc → PDPJ → broker tjrs → keycloak-eks.tjrs.jus.br realm eproc → base nativa`): **nenhum realm federa gov.br**. Porta é conta nativa do eproc TJRS (OAB), **vetada pela decisão de produto (nunca OAB)**. **Frente CONGELADA** — sem chave viável. Gates OFF.


## Remedição de 2026-10-05

- [x] Chrome honesto (spawn + connect, zero stealth) medido em ambos os graus.
- [x] HTTP 403 `Forbidden` nos dois, provas privadas registradas no [ledger](eproc-smokes.md).
- [x] Frente interrompida após a reprovação; ambos os gates permanecem false.
