---
status: indefinido
atualizado: 2026-09-03
owner: OficialData
tags: [monitoramento-processos, tjmg, tjsp, pje, esaj, vitrine, infosimples]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# Trocas de card: TJMG e TJSP saem da fonte paga

> Medição de 2026-09-03. **Nada commitado** — árvore compartilhada, commitar por pathspec exato.

## 1. A premissa que sustentava a decisão era falsa

`AppServiceProvider` afirmava, em duas cópias, que no TJMG a fonte paga `tjmg_processos` e a
gratuita `tjmg_pje_processos` eram *"sistemas diferentes e um não enxerga o outro, como `/processo`
e `/processo-eproc` no TJRJ"*. Por causa dessa frase a gratuita foi mantida FORA da prateleira —
`config/advocacia.php` registrava que dois cards "TJMG" fariam o cliente escolher entre sistemas
que ele não sabe distinguir.

🔴 **Nunca foi medido.** E é falso:

```
https://pje.tjmg.jus.br/pje/ConsultaPublica/listView.seam
  -> 200, redireciona para
https://pje-consulta-publica.tjmg.jus.br/          (mesma página, 49.305 bytes nas duas)
```

`pje.tjmg.jus.br/pje/ConsultaPublica` é o host que o RPA usa; `pje-consulta-publica.tjmg.jus.br` é
o que a InfoSimples declara no contrato dela. **É o mesmo portal.** A analogia com o TJRJ vale lá —
`/processo` e `/processo-eproc` são mesmo dois acervos —, o erro foi estendê-la a Minas sem medir.

⚠️ Nenhuma das duas fontes tinha UMA LINHA gravada em produção (`processos` e `consulta_resultados`
zerados para as duas chaves). A decisão de prateleira vinha inteira de uma frase de docblock.

## 2. O duelo, na mesma parte

CNPJ `02558157000162`, as duas fontes chamadas em sequência:

| | `tjmg_processos` (InfoSimples) | `tjmg_pje_processos` (nossa) |
|---|---|---|
| processos achados | 30 | **30 — mesmo total** |
| fichas completas | **1** | **25** |
| movimentos | 15 (de um processo) | **361** |
| partes (ativo+passivo) | 13 (de um processo) | **228** |
| documentos listados | — | **202** |
| custo NOSSO | R$ 0,20 `billable` | **R$ 0,00** |
| tempo | 9,3 s | 74,9 s |

**Interseção 25 de 25. Divergência ZERO** — não existe processo que a paga ache e a nossa não.

A paga devolve `lista_processos` como **30 strings de número CRU** mais o drill de UM processo — e
o contrato dela não declara que o drill seja o primeiro da lista. A nossa devolve 25 fichas
inteiras e **declara os 5 que não abriu** em `fichas_truncadas`, por causa do teto de 25 fichas
(`ESAJ_MAX_FICHAS`), que existe para não derrubar servidor público gratuito.

⚠️ **O teto NÃO foi mexido.** 25 é guarda deliberada; subir para 30 resolveria este CNPJ e abriria
1.000 requisições na parte grande que `config/consultas.php` já mede.

## 3. O que mudou

- `tjmg_pje_processos` **entrou** em `$fontesPesquisaProcessual` e assumiu o card do TJMG.
- `tjmg_processos` **saiu** da prateleira. Continua REGISTRADA como queda: se o PJe cair, ela volta
  por configuração, sem código.
- Rótulo: `TJMG/PJe — Processos por parte (acervo eletrônico)` → **`Processos no TJMG (Minas
  Gerais)`**. O parêntese afirmava uma distinção que não existe, e não há mais segundo card.
- `consultas.fonte_etapa` → `processual`. **Sem esta linha ela cairia no default `cadastrais`** —
  grupo errado, SEM o chip "Não é certidão", na vitrine e no Clearance. Foi exatamente o que
  aconteceu com as três fontes e-SAJ até 2026-09-02.
- `advocacia.esferas` → `estadual`; termos de busca espelhados da paga.
- `consultas.fontes_lentas` → aviso de 1–2 minutos. **74,9 s medidos**: sem o aviso o cliente
  encara um minuto e meio de tela parada achando que travou.
- As duas cópias da frase falsa no `AppServiceProvider` foram corrigidas com a medição.

⚠️ **Preço ao cliente inalterado (R$ 1,00).** O que muda é o que ele recebe (25 fichas em vez de 1)
e o nosso custo (R$ 0,20 → R$ 0,00).

## 4. O gate da nossa integração do TJMG (2026-09-03)

Fechando o assunto "TJMG é nosso": além da troca do card de processos, a **trava de protocolo das
certidões** foi aberta no mesmo dia — `RPA_TJMG_PERMITIR_PROTOCOLO=true`, nos dois lados.

Até aqui as certidões cível e criminal do TJMG estavam **à venda com a trava fechada**: o card
aparecia com preço, o cliente comprava e a execução batia em `TJMG_PROTOCOLO_TRAVADO`. Manter o
card visível é decisão deliberada (`CertidaoTjmgFonte::pronta()` não olha a trava, para o card não
sumir sem explicação) — o problema era o desfecho: `retry` em vez do "indisponível explícito" que o
docblock prometia, então o cliente esperava a fila inteira de tentativas por uma recusa já certa.

Corrigido: `RpaClient::CODIGO_TJMG_TRAVADO` + `RpaTjmgProvider::falha()` tratando o código como
`fatal`. Provado com a trava simulada fechada, sem tocar a rede.

⚠️ **Abrir o gate não cria ato nenhum** — só permite. O ato nasce quando alguém compra. Detalhe,
comandos e o fluxo completo: `docs/verticais/advocacia/certidao-tjmg-rupe.md` §0.3.

Com isso **todo o TJMG passa pela nossa própria integração**: processos pelo nosso robô do PJe
(card na vitrine), certidões pelo nosso robô do RUPE (trava aberta). A `tjmg_processos` da
InfoSimples segue registrada como queda e fora da prateleira.

## 5. TJSP — 1º grau trocado, 2º grau NÃO (2026-09-03)

Mesmo movimento do TJMG, com uma diferença que importa: aqui a premissa antiga era **verdadeira**.
TJSP e-SAJ e InfoSimples são acervos distintos de fato (os dois têm linha em produção). O que
estava errado não era um fato — era a **escolha de qual card fica**.

O motivo escrito era anti-duplicação: *"dois cards idênticos do TJSP, e o cliente teria de
adivinhar a diferença"*. Diagnóstico certo, conclusão invertida — manteve o pior. Medição de
2026-09-01 no mesmo processo (`0041913-62.2006.8.26.0224`), já registrada em
`EsajProcessosFonteBase`:

| | `tjsp_primeiro_grau` (InfoSimples) | `tjsp_esaj_primeiro_grau` (nosso) |
|---|---|---|
| movimentações | **5** | **105** |
| teor do ato | 1 ato | **8 atos** |
| ficha (classe, foro, vara, juiz, valor, partes) | ✅ | ✅ idêntico |
| custo NOSSO | **R$ 0,20** | **R$ 0,00** |

✅ **1º grau**: card é o nosso. `tjsp_primeiro_grau` sai da prateleira, segue registrada como queda.
🔴 **2º grau NÃO trocado, e é medição:** `tjsp_esaj_segundo_grau` tem
`aceitaBuscaPorDocumento() === false` — o `cposg` do TJSP não indexa por CPF/CNPJ, e a vitrine
vende por documento. O card da gratuita voltaria **sempre vazio**. `tjsp_segundo_grau` (paga)
continua sendo a única porta de 2ª instância de SP por documento. Mesma razão que mantém
`trt_processos` fora da vitrine.

⚠️ O rótulo perdeu o `(portal e-SAJ)`: existia para separar da gêmea paga, que saiu.

### De graça no Corporativo

`precos_por_plano.tjsp_esaj_primeiro_grau` já trazia `enterprise => 0.00`, e `enterprise` **é** o
plano de tela "Corporativo" (R$ 3.000) — os códigos divergem dos nomes: `corporativo` na config é
o "Escritório" (R$ 1.200). Duas coisas garantem o zero, de forma independente:

1. a escada declara `enterprise => 0.00`;
2. `planos_ao_custo = ['enterprise']` faz o Corporativo pagar o CUSTO da fonte, que é R$ 0,00.

| plano (tela) | chave | preço |
|---|---|---|
| **Corporativo** R$ 3.000 | `enterprise` | **R$ 0,00** |
| Escritório R$ 1.200 | `corporativo` | R$ 0,20 |
| Equipe R$ 799 | `escritorio` | R$ 0,30 |
| Pro R$ 299 | `profissional` | R$ 0,50 |
| Essencial R$ 99 | `essencial` | R$ 0,60 |

## 6. Aberto

1. **O 2º grau de SP na vitrine ainda é pago**, e só sai de lá se alguém achar porta do e-SAJ que
   indexe o `cposg` por documento — ou se o card do 2º grau passar a aceitar número de processo em
   vez de CPF/CNPJ, que é decisão de vitrine.
2. **O 2º grau de MG é servido por uma fonte que declara `grausAtendidos() === [1]`.** O
   `TribunalRouter` devolve a primeira do tribunal quando o grau pedido não é atendido — é
   deliberado (melhor que declarar descoberto), mas significa que `8.13` grau 2 é consultado no
   acervo de 1º grau. Não é regressão desta mudança; é anterior e continua de pé.
3. **A janela de 15 movimentos continua.** É do PJe legado lido por navegador: medido em 6
   processos do TJMG com 43, 156, 99, 106, 71 e 16 movimentos declarados — todos exibiram 15. A
   fonte declara isso em `janela`, e o comprovante imprime "15 de 43".
