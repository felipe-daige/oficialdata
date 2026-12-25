---
status: em-andamento
atualizado: 2026-12-25
owner: OficialData
tags: [provedor, evidencias, incra]
---

# INCRA — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [sigef-smokes](sigef-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Auditoria de sessão e intervenção

O vigia compartilhado passou a ler o batimento existente (45s), sem executar consulta nem solver. Processo atual com batimento não comprova sessão ou entrega: falhas/último fatal do fluxo e revalidação continuam registrados no ledger específico SIGEF. Perfil/navegador/atendente de outra tarefa preservados.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.

## 20/12/2026 — Leitura de saúde das parcelas e dos detalhes do SIGEF

O GET gratuito de saúde da Ficha mostrou `sigef_parcelas` e `sigef_detalhes_parcela` operacionais
sob controle automático. As duas ainda exibiam um aviso de reinício e `desde` de 23/10, apesar
do retorno de fora para operacional em 15/12. O [contrato de saúde](../../plataforma/api/relatorios.md#saúde-das-fontes)
passa a omitir esses campos. A verificação usou a leitura já disponível e testes locais.
Nenhuma nova chamada ao SIGEF, ação no robô ou emissão. Custo adicional de R$ 0,00.

## 2026-12-25 — recusa da borda F5 depois do captcha (robô próprio, US$ 0,08 de captcha)

Diagnóstico do `F5_REJEITOU` que derruba `sigef_parcelas` desde 16/12, com o robô próprio pelo provider direto,
sem lote e sem cobrança (CNPJs da evidência de outubro). Sessão gov.br vencida às 01:31 SP; o religador refez sozinho
(`relogin-livro.jsonl`, ok em 2 rodadas). Logo depois do relogin, **1 SUCESSO** (01:35 SP). As seguintes, 4 min depois,
falharam: ou o desafio não carregou (`DESAFIO_NAO_CARREGOU`, retry), ou o portal devolveu "Request Rejected" no envio
da busca, 0,3 s depois da validação oficial (`/recaptcha/validacao` 200 com corpo vazio, igual a outubro). Depois de
uma recusa, a próxima é recusada já na abertura do formulário.

Hipótese do tamanho **descartada por medição**: a busca vai por GET com o token do hCaptcha (2.656 caracteres) repetido
em `g-recaptcha-response` e `h-captcha-response`, endereço de 6.500 caracteres. Tirar a cópia no Chrome (`Fetch`) baixou
para 3.890, e a borda recusou do mesmo jeito. O código experimental não foi publicado; o atendente voltou ao da `main`.

Leitura: bloqueio por sessão ou por IP depois da primeira busca (mesma família do TRF4 e da CND Federal barrados no IP
da VPS). Próximo passo, sem gastar mais captcha: Felipe passar uma busca à mão no Chrome `:92` por VNC, ou o Chrome do
SIGEF sair pelo proxy ISP como o do CIB (o `:92` é compartilhado com o eproc, decisão dele).

## 2026-12-25 (2) — Chrome do SIGEF pelo proxy ISP (robô próprio, captcha de centavos)

Com OK do Felipe, o Chrome `:92` (perfil `eproc-processos`, hoje só do SIGEF; o TJTO usa o `:96`) foi relançado pela
ponte do proxy ISP (`127.0.0.1:18098`, a mesma do CIB). IP de saída conferido numa aba temporária: o do proxy, não o
da VPS. Sessão gov.br preservada, sem relogin. Em 6 buscas seguidas (CNPJs da evidência de outubro): **nenhuma recusa
F5**, 1 SUCESSO (SLC, 05:30 SP-3), as outras pararam no captcha (`DESAFIO_NAO_CARREGOU` 4, `CAPTCHA_NAO_RESOLVIDO` 1,
`TIMEOUT` 1, este durante 403 passageiros do proxy às 05:20). Pelo IP novo o hCaptcha manda o desafio "objeto fora do
padrão", que o 2Captcha erra mais. A recusa da borda era o IP da VPS; o que sobra é o captcha intermitente de sempre.
Permanente no relançamento: `"proxy": "isp"` no `docker/rpa/chromes.json` (CIB e SIGEF) e `ferramentas/ponte-isp.sh`.

## 2026-12-25 — CCIR por robô próprio (`sncr_ccir_direta`), R$ 0

Tela pública do SNCR num Chrome honesto novo do `rpa-1`, IP da VPS, sem proxy. Imóvel da prova da revenda de
31/08/2026 (Fazenda Esperança, Sonora/MS, código SNCR do ledger da InfoSimples), titular PJ do lote 459.

| # | Entrada | Desfecho | Captcha |
|---|---|---|---|
| 1 | titular certo (PJ, Sociedade Anônima Fechada) | `opcoesCcir` com dados; PDF não baixado (sonda sem o clique) | 0 rodadas |
| 2 | idem | CNPJ não ficou no campo (painel PJ redesenhou): volta ao formulário com "obrigatório". Corrigido: digitar depois do redesenho e conferir | 0 |
| 3 | idem | `CCIR78114270267.pdf`, 2 páginas, 15.979,5893 ha, 28 matrículas, Quitado | 0 |
| 4 | CNPJ da casa | "Dados informados divergentes com o cadastro" | 0 |
| 5 | atendente real, fila isolada: titular certo | `sucesso` em 32 s, PDF + texto + tela | 0 |
| 6 | atendente real: CNPJ da casa | `dados_divergentes` em 30 s | 0 |

Custo: R$ 0 (origem gratuita, hCaptcha liberou sem desafio). O texto do PDF virou o fixture anonimizado
`tests/Fixtures/Incra/ccir-exemplo.txt`.

## 2026-12-25 — CCIR titular PF pelo robô próprio, R$ 0

`consulta:smoke-fonte sncr_ccir_direta --cpf=<CPF de teste>` com o imóvel de Sonora/MS: o Incra recebeu o CPF e
respondeu "Dados informados divergentes com o cadastro" (fatal, `billable false`). Prova que o ramo PF do formulário
chega à conferência; liberou `sncr_ccir` em `advocacia.fontes_pf_liberadas`.

