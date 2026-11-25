---
status: em-andamento
atualizado: 2026-11-21
owner: OficialData
tags: [provedor, tjpr, eproc, processos]
---

> **Memória do tribunal:** [TJPR](README.md). Ledger: [eproc-smokes.md](eproc-smokes.md).

# TJPR — eproc oficial (consulta pública)

O TJPR aderiu ao eproc em out/2025 e migra do Projudi por fases (cronograma oficial não localizado; o
Projudi segue com o grosso do acervo e **fora** da busca nacional por nota de reCAPTCHA). A consulta
pública do eproc é a porta própria do TJPR por documento.

## Contrato

- Hosts: `https://eproc1g.tjpr.jus.br` e `https://eproc2g.tjpr.jus.br`, app `/eproc`,
  `externo_controlador.php?acao=processo_consulta_publica`. Responde `200` **do datacenter, sem login**.
- Formulário eproc padrão: `txtNumProcesso`, `txtCpfCnpj` + `rdoTipo`, `txtStrParte`, `txtStrOAB`,
  `txtNumChave`; **captcha de imagem do Infra** embutido (`data:image`, 4 caracteres), resolvido pelo
  2Captcha como no TJAC/TJMG/TRF6 (~R$ 0,015 declarado por consulta). Erro de captcha volta como `retry`.
- Relação sem paginação; **teto de 1.000** atingido no 1º grau (Estado do PR). 2º grau sem teto medido.
- Ficha pelo `hash` da linha: trilha completa (sem janela), polos rotulados, classe. **Documento das partes
  mascarado** — por isso o CPF não se prova pela ficha.
- Login: realm próprio `sso.tjpr.jus.br/realms/eproc` (certificado, perfil Jus Postulandi) — não usado.

## Implementação

`TjprEprocPrimeiroGrauFonte` / `TjprEprocSegundoGrauFonte` (`EprocProcessosFonteBase`, CNJ `8.16`),
portal em `consultas.providers.eproc.portais.tjpr` (`EPROC_TJPR_{1G,2G}_HABILITADO`, padrão `true`).
**Sem `FonteReconheceNumero`:** o prefixo foi medido em 21/11/2026 (sequencial `60…` em 1.085 de 1.085 números
da relação), mas o roteador por número ainda não foi ligado; o número continua com o Projudi e esta fonte serve à
busca por documento.

## Estado

- [x] 21/11/2026 — CNPJ provado nos dois graus e ligado.
- [x] 21/11/2026 — CPF em laço fechado nos dois graus (parte PF da relação do controle → CPF pela busca por
      nome → mesmos autos) e ligado na varredura e na busca nacional. [Ledger](eproc-smokes.md).
- [x] 21/11/2026 — Prefixo do sequencial: `60…` (1.085 de 1.085).
- [ ] Roteador por número: `FonteReconheceNumero` com o prefixo `60` (tirar esses números do Projudi).
- [ ] Remedir o peso do eproc conforme a migração avança (DJEN de 19/11: 0 de 2.900 publicações com link eproc).
