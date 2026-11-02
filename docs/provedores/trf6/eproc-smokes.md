---
status: concluido
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, trf6, smokes]
---

# Evidência operacional — TRF6/eproc

Ledger append-only. Data local 2026-10-05 (execuções após 00h UTC de 2026-10-06).
Sem persistir processo, assinar acompanhamento ou debitar saldo de cliente.
Evidências privadas: `assets-privados/smokes/eproc-expansao-20261005/`.

## 2026-10-05 — Fase 1, medição anterior ao código

| Chamada | Alvo | Resultado | Custo estimado |
|---|---|---|---|
| HTTP pela config herdada e HTTP direto | formulário do 2º | HTTP 200, página F5/TSPD, sem captcha; residencial não respondeu ao formulário | R$ 0 |
| Chrome honesto (spawn + CDP, sem stealth) | formulário | abriu o formulário verdadeiro, imagem e campos padrão | R$ 0 |
| Chrome honesto por CNPJ | INSS `29979036000140` | 1.000 linhas; teto escrito; ficha amostrada 16 eventos 1–16, prazos declarados | 1 imagem, R$ 0,015 |
| HTTP com cookies emprestados durante a sonda | INSS | captcha recusado na primeira tentativa; segunda trouxe 1.000 e 16 eventos | 2 imagens, R$ 0,030 |
| HTTP com cookies emprestados, duas sessões | `60000198920234060000` | **Acesso Bloqueado**, Bot-ID de suporte da origem; cookie não homologa transporte HTTP | 2 imagens, R$ 0,030 |
| Chrome honesto por número | mesmo número | ficha verdadeira e link de todos os eventos; captcha aceito | 1 imagem, R$ 0,015 |

Total desta fase: 6 soluções, **R$ 0,090 estimados**; nenhum extrato conciliado.
Uma tentativa manual reutilizou resposta antiga e devolveu formulário (não gastou solver novo);
não foi tomada como ausência de processo.

## 2026-10-05 — Implementação/homologação com gate só em memória

| Artefato UTC | Alvo | Resultado | Custo |
|---|---|---|---|
| `trf6-2g-processo-004706` | `60000198920234060000` | sucesso, 1 processo, 16 eventos | R$ 0,015 |
| `trf6-2g-documento-004819` | INSS | retorno vazio inválido para homologação: nosso rádio limpava o documento; corrigido e testado | R$ 0,015 |
| `trf6-2g-documento-004946` | INSS | sucesso, 1.000, 16 eventos na amostra | R$ 0,015 |
| `trf6-2g-processo-005026` | número | sucesso, 1 processo, 16 eventos; três HTML reais salvos em fixture | R$ 0,015 |

Total até a ativação: 10 soluções, **R$ 0,150 estimados**.
Suíte final: **56 testes / 265 asserções** no banco próprio (5 testes novos, 51 regressões).
2 testes Node passaram; Pint passou. PIDs dos workers antes → depois:
`516387 → 597649`, `516488 → 597572`, `536158 → 597728`.

## 2026-10-05 — Produção, gate efetivo ligado

Fonte registrada + `ProviderResolver` e config efetiva de produção, sem override de gate/portal;
a sonda reduz apenas max_fichas para 1 e salva os HTML privados.

| Artefato UTC | Alvo | Resultado | Custo |
|---|---|---|---|
| `trf6-2g-processo-005329` | `60000198920234060000` | sucesso, 1 processo, 16 eventos 1–16 | R$ 0,015 |
| `trf6-2g-documento-005519` | INSS `29979036000140` | sucesso, 1.000 processos e 16 eventos na amostra | R$ 0,015 |

Gate efetivo true, `pronta()` true e roteador → `trf6_eproc_segundo_grau` conferidos.
Total da sessão: 12 soluções, **R$ 0,180 estimados**, sem conciliação de extrato.
Nenhuma chamada InfoSimples, nenhuma busca por OAB. Chrome `tjsp-eproc-processos` preservado.


### Conferência posterior de workers (2026-10-06)

Ao integrar o TJTO, nova regressão conjunta passou (65 testes/291 asserções; reforço TJTO 9 testes/30 asserções) e os três workers foram renovados novamente: `1023185/1023141/1023048`. TRF6 2º segue com gate ligado e transporte independente; nenhum restart do rpa-1/Chrome compartilhado.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261005` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261005`.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

## 2026-11-02 — sem veredito por CPF: duas corridas em `retry`

`trf6_eproc_processos` não completou em duas tentativas (origem sem resposta), e o 2º grau devolveu
vazio com o mesmo CPF. Nenhuma das duas coisas libera ou condena a fonte para PF. Sem custo
registrado. Repetir quando a origem estiver respondendo.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.
