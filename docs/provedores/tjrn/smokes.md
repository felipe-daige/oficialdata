# TJRN — provas e smokes

[Visão geral](README.md) · [Fontes](fontes.md)

Ledger append-only: data, operação, resultado, custo. Nunca salvar segredo ou sessão aqui.

## 2026-11-16 — PJe 2.x pela ponte do navegador (R$ 0,00) — LIGADO para CNPJ

- `pje1g`/`pje2g.tjrn.jus.br/pje/ConsultaPublica` redirecionam para a SPA 2.x `pje{1,2}gconsulta.tjrn.jus.br`;
  o `env.js` aponta a API para `pje{1,2}gconsulta-api.tjrn.jus.br` com `captchaEnabled: 'false'`.
- **Borda:** Akamai nos três hosts — `curl` do datacenter leva "Access Denied" (edgesuite). O Chrome honesto do
  `rpa-1` passa: a aba entra pela SPA e chama a API como o próprio site, `fetch` cross-origin **sem credenciais**
  (com `credentials: include` o CORS recusa). A SPA navega sozinha ao carregar: a ponte espera a rede assentar.
- **Teto:** BB com `size=2000` devolveu 2.000 nos dois graus (2,4 s no 1º; 0,9 s no 2º), com a mensagem-padrão
  "somente os 300 primeiros" — o número real entregue é 2.000.
- **Documento das partes mascarado** na API (`poloAtivo`/`poloPassivo`): sem CPF em laço fechado; só CNPJ.

| hora (SP) | grau | consulta | resultado | tempo |
|---|---|---|---|---|
| 03:54 | 1º | CNPJ próprio | `nao_encontrado` | 7,5 s |
| 03:56 | 2º | CNPJ do BB | `sucesso`, 2.000 (teto, lista incompleta) + 1 ficha (19 movimentos, gabinete) | 17,1 s |

Fontes `tjrn_pje_primeiro_grau` e `tjrn_pje_segundo_grau` (provider `pje_consulta_publica`, `via_navegador`): uma
busca por consulta, uma ficha, 2 s entre chamadas e trava de 90 s — o mesmo ritmo do TRF3, porque é o mesmo Akamai.
