---
status: em-andamento
atualizado: 2026-09-03
owner: OficialData
tags: [provedor, cnj, improbidade, smoke, ledger]
---

# CNJ Improbidade — ledger de smokes (append-only)

Prova de vida do caminho NATIVO (`CnjImprobidadeProvider`, portal
`www.cnj.jus.br/improbidade_adm/consultar_requerido.php`). Cada linha é uma chamada REAL feita à
origem — o comando `improbidade:smoke {documento}` não cobra saldo nem persiste, mas consome um
token de 2Captcha (~R$ 0,01) por execução.

**Nunca reescrever linha.** Toda medição nova entra no fim da tabela.

## Convenções

- **documento** anonimizado: 3 primeiros dígitos + `***` + 2 finais (`084***521**`). Nunca o número cheio.
- **custo**: só o token do 2Captcha (a origem é pública e gratuita). `—` quando o caminho nem chegou ao solve.
- ⚠️ **`storage/app/rpa/improbidade/` precisa ser de `www-data`.** O diretório nasceu `root` nos
  smokes rodados como root, e o run seguinte como `www-data` falhou em `file_put_contents` — o
  provider degradou certo (veredito entregue, `certidao_oficial=false`, sem estorno), mas a certidão
  se perdeu. É a regra geral do projeto: artisan sempre com `-u www-data`.
- **certidão**: o CNJ imprime um **"número de controle"** no formato `XXXX.XXXX.XXXX.XXXX` (4 grupos
  de 4 hex, ponto-separados), conferível em `.../improbidade_adm/autenticar_certidao.php`.
  `codigoDoPdf()` / `codigoValidador()` achatam os literais `(…)Tj` do content stream e casam esse
  formato. Cada emissão gera um número novo. Se não achar (layout diferente), sai `null` e o veredito
  continua válido (sucesso degradado, sem estorno).

## Ledger

| data | documento | tipo | veredito | certidão emitida | bytes PDF | latência | custo | observação |
|---|---|---|---|---|---|---|---|---|
| 2026-09-03 | `084***521**` | CPF | NEGATIVA | negativa · código n/d | 78.657 | — | ~R$ 0,01 | Fase 0. CPF limpo. `data[0]`: `certidao_negativa:true`, `registros:0`, `registros_lista:[]`. PDF da certidão negativa baixado e íntegro; número da certidão não localizado na camada de texto (extração best-effort). |
| 2026-09-03 | `054***013**` | CNPJ | NEGATIVA | negativa · código n/d | 78.664 | — | ~R$ 0,01 | Fase 0. CNPJ limpo. Mesmo shape do CPF limpo. PDF da certidão negativa íntegro; código não extraído. |
| 2026-09-03 | busca por nome `"SILVA"` | — | — (recon) | — | — | — | ~R$ 0,01 | Fase 0. Busca por NOME (não por documento), só para medir o shape do ramo POSITIVO: `pesquisarRequeridoGetTabela` devolveu **11.344 registros** com âncoras `visualizar_condenacao.php` / `visualizar_processo.php`. Não é smoke de veredito por alvo — serviu de fixture do parser (`positivo-busca-nome.sajax.txt`). |
| 2026-09-03 | `054***013**` | CNPJ | NEGATIVA | negativa · `6A99.EAB0.8B5A.2984` | 78.664 | ~63 s | ~R$ 0,01 | **E2E confirmado** via `improbidade:smoke` (provider real). `certidao_oficial=true`, PDF arquivado em `storage/app/rpa/improbidade/`. PDF confere: "Certidão Negativa", "NÃO CONSTA", CNPJ `05.444.853/0013-70`. Número de controle extraído do content stream fragmentado. |
| 2026-09-03 | `033***01**` | CNPJ | **POSITIVA** | positiva · `6A99.F059.8205.C433` | 79.082 | ~63 s | ~R$ 0,01 | **Ramo POSITIVO medido na origem viva** (PJ com condenação transitada em julgado, JF/RN). `data[0]`: `certidao_positiva:true`, `registros:1`, `registros_lista[0]` com `cpf_cnpj`+`nome`+`processo` (`condenacao:null`, fora do MVP). Relação de **3 colunas** confirmada — a origem devolve o documento FORMATADO (`03.303.400/0001-64`), o parser reduz a dígitos. Certidão Positiva íntegra ("Certidão Positiva", "CONSTA"), com a MESMA frase "número de controle" da negativa → extração sem ajuste. Corpo sajax virou a fixture real `positivo-doc-real.sajax.txt`. |
| 2026-09-03 | busca por nome `"LTDA"` (tipoPessoa J) | — | — (recon) | — | — | — | ~R$ 0,02 | Recon **grátis na origem** para localizar um alvo positivo: o portal público NÃO expõe CPF/CNPJ em tela nenhuma (nem `visualizar_condenacao.php`, nem a lista de partes de `visualizar_processo.php` — ambas conferidas sem sessão). Documento só aparece na busca POR documento, que ecoa o digitado. Caminho que funcionou: listar razões sociais de PJ condenada (2.299 no acervo) e casar o CNPJ por fonte externa, conferindo a UF pelo número CNJ do processo. |

## Pendências antes do flip em produção

- ~~Smoke POSITIVO por DOCUMENTO~~ ✅ **2026-09-03**: ramo positivo medido na origem viva (veredito,
  `registros_lista` de 3 colunas e certidão `tipoCertidao=P`). Nada do layout positivo exigiu ajuste
  de código — a frase "número de controle" é a mesma da negativa.
- **A latência da fonte É a do captcha** (os passos HTTP somam ~4 s). Medido em 2026-09-03, 5
  amostras por solver: 2Captcha mediana ~5 s com cauda de 61–77 s (fila humana); CapSolver mediana
  ~17 s com teto 21 s (ML). Desde então a fonte usa `RecaptchaV2Cascata` em CORRIDA (os dois
  disparados juntos, vence o primeiro): **39 · 20,1 · 5 · 22,5 s** medidos em produção, contra 80 s
  do #538. A cascata SEQUENCIAL tentada antes somava as esperas (20,7 + 38,0 = 58,7 s) e foi
  descartada. `CNJ_IMPROBIDADE_LATENCIA_P50_S` /
  `_P95_S` seguem `null` no manifesto até o primeiro lote real.
- ⚠️ **Comparar latência com a revenda é comparar coisas diferentes**: a InfoSimples responde em ~4 s
  porque paga o captcha do lado dela, e cobra R$ 0,24. Consulta #537 (revenda) 4 s / R$ 0,24 ·
  #538 (nativo, antes da cascata) 80 s / R$ 0,01 + certidão oficial.
- Ao ligar a flip: `config:cache` (app + worker + scheduler) **e** `queue:restart`.
