---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, tjac, smokes]
---

# Evidência operacional — TJAC eproc

Ledger append-only.

## 2026-10-01 — Fase 1 da [expansão](../../produtos/monitoramento-processos/eproc-expansao-2026-10.md)

Sonda `assets-privados/smokes/eproc-expansao-20261001/smoke.php` pelo `EprocProvider` real, gate e
portal ligados **só na memória** do processo (config de produção intacta), `max_fichas=1`, UA Chrome
141 da config. Nada persistido, nenhum débito de cliente. HTML de cada resposta + `result.json` em
`assets-privados/smokes/eproc-expansao-20261001/artefatos/`.

| chamada | alvo | resposta da origem | custo |
|---|---|---|---|
| GET formulário 1º/2º, dc e residencial | — | `200` ~60 KB, `divInfraCaptcha` com imagem PNG, `hdnInfraPrefixoCookie=TJAC_Eproc_` | R$ 0 |
| CNPJ INSS 1º | `29979036000140` | **1.000** processos, *"Serão listados apenas os 1000 primeiros registros"*; 1ª ficha `5000408-25.2025` 36 eventos 1–36, prazo declarado, 3 docs públicos; 1.000/1.000 com autor e réu | 1 imagem, R$ 0,015 |
| CNPJ INSS 2º (1ª) | idem | `retry` — "Código da imagem (captcha) incorreto." | 1 imagem, R$ 0,015 |
| CNPJ INSS 2º (2ª) | idem | 1 processo — origem vai direto à ficha (`5000043-92.2026`, Apelação, 1 evento) | 1 imagem, R$ 0,015 |
| CNPJ BB 2º | `00000000000191` | 114 processos, 113 com autor/réu; ficha 26 eventos 1–26, 7 prazos declarados | 1 imagem, R$ 0,015 |
| OAB 1º | `AC003793` | **1.000** (teto), 1.000 `5…`; ficha 35 de 38 eventos (`eventos_publicos_parciais`) | 1 imagem, R$ 0,015 |
| Número 1º (migrado) | `0001014-41.2021.8.01.0014` | ficha, **111 eventos 1–111**, 13 docs públicos; o mesmo número no e-SAJ (grátis) traz 107 movimentações e a frase de migração de 21/09/2026 | 1 imagem, R$ 0,015 |
| Número 2º | `5001565-02.2026.8.01.0000` | Precatório, 3 eventos 1–3 | 1 imagem, R$ 0,015 |
| Ficha pelo `hash` fora da sessão | `5000034-39.2026.8.01.0012` (linha 500 da relação INSS) | `200`, capa + eventos, sem formulário | R$ 0 |
| Documento público | evento 110 do migrado | `200` HTML do documento, sem captcha | R$ 0 |

## 2026-10-01 — Fase 3: homologação e ativação autorizadas

Configuração final do código, gate habilitado apenas em memória durante a sonda; `max_fichas=1`. Depois dos resultados, ativação de produção por solicitação do usuário. Sem débito de cliente. Custo é estimativa configurada por captcha, sem conciliação de extrato/proxy. HTML e resultado integral em `assets-privados/smokes/eproc-expansao-20261001/fase3/`.

| Artefato (grau, tipo, alvo, horário UTC) | Status | Processos | Eventos na ficha amostrada | Custo |
|---|---|---|---|---|
| `tjac-primeiro-grau-documento-29979036000140-212902` | sucesso | 1000 | 36 | R$ 0.015 |
| `tjac-primeiro-grau-processo-00010144120218010014-212823` | sucesso | 1 | 111 | R$ 0.015 |
| `tjac-segundo-grau-documento-00000000000191-212844` | sucesso | 114 | 26 | R$ 0.015 |
| `tjac-segundo-grau-processo-50015650220268010000-212855` | sucesso | 1 | 3 | R$ 0.015 |

27 testes / 147 asserções passaram. Catálogo, `pronta()` e roteamento conferidos após recarregar configuração; cards e-SAJ/eproc continuam separados.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261001` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261001`.

## 2026-11-02 — positivo por CPF no eproc de 1º grau

Primeira corrida deu `retry` (origem sem resposta) e a segunda devolveu **2 autos**
(`5002478-15.2025.8.01.0001` e `5011934-52.2026.8.01.0001`). `tjac_eproc_primeiro_grau` passou a
atender CPF. Registro do `retry` fica aqui porque ele não é veredito: repetir antes de concluir.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-13 — positivo por CPF no eproc de 2º grau, em laço fechado

`tjac_eproc_segundo_grau`: **1 auto, o mesmo** que o gabinete de desembargador publicou no DJEN
(`5015481-03.2026.8.01.0001`, apelação cível) — o grau passou a atender CPF. 8 s. O vazio da primeira
tentativa do dia não valia como prova: aquele CPF era de processo do acervo e-SAJ, que tem fonte
própria (`tjac_esaj_segundo_grau`, também provada por CPF hoje).

Método: parte PF de processo publicado no DJEN por órgão de 2º grau, no sistema desta fonte (host
`eproc` no `link`), classe cível; CPF pela `busca_cpf_por_nome`; busca com `consulta:conferir-tribunal`.
Nome e CPF em `assets-privados/varredura-pf-20261113/`.
