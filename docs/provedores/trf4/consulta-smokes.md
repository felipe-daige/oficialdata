---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, trf4, smokes]
---

# Evidência operacional — TRF4

Ledger append-only. Sonda: `assets-privados/smokes/eproc-tjsp-20261001/trf4.php` (Turnstile pelo
CapSolver sem proxy, saída direta). Nada persistido, nenhum débito de cliente.

## 2026-10-01 — medição inicial

| chamada | alvo | resposta | custo |
|---|---|---|---|
| GET eproc `eproc.jf{pr,rs,sc}.jus.br/eprocV2` `processo_consulta_publica` | — | `200` ~29 KB, só menu; "Consulta Processo sem Chave" → `consulta.trf4.jus.br` | R$ 0 |
| GET `consulta.trf4.jus.br` CP | — | formulário com Turnstile `0x4AAAAAAAz9OO6niUx_NsLp` | R$ 0 |
| CNPJ PR | INSS `29979036000140` | "CPF/CNPJ não cadastrado. Tente outra forma de consulta…" | 1 Turnstile, R$ 0,01 |
| CNPJ RS | Caixa `00360305000104` | **8.391 processos**, uma página, 3,1 MB, 63 s | 1 Turnstile, R$ 0,01 |
| Número RS | `5000021-27.2010.4.04.7101` | ficha completa: capa, partes, advogados, 10 eventos (36→27), prazo e data final no evento | 1 Turnstile, R$ 0,01 |
| Ficha na mesma sessão | `5000055-93.2010.4.04.7103` | abriu SEM token (16.844 b) | R$ 0 |

Total: 3 Turnstile, ~R$ 0,03 estimados (não conciliado). Artefatos em `/tmp/eproc-tjsp/trf4-*` do
`oficialdata-app-1` e copiados para `assets-privados/smokes/eproc-tjsp-20261001/artefatos/`.

## 2026-10-01 — smokes do provider (`Trf4ConsultaProvider`) e ativação

Sonda `assets-privados/smokes/eproc-tjsp-20261001/trf4-provider.php`, gate só na memória, `max_fichas=2`.

| chamada | alvo | resultado | custo |
|---|---|---|---|
| número 1º (RS) | `5000021-27.2010.4.04.7101` | ficha, **36 eventos 1→36** (3 páginas na sessão) | R$ 0,01 |
| número 1º (PR) | `5004751-31.2026.4.04.7001` (DJEN) | 133 de 134 eventos (buraco → `eventos_publicos_parciais`) | R$ 0,01 |
| número 1º (SC) | `5033884-06.2026.4.04.7200` (DJEN) | 26 eventos 1→26, 4 polos | R$ 0,01 |
| CNPJ 2º (TRF) | Caixa `00360305000104` | **780 processos** | R$ 0,01 |
| CNPJ 1º (PR+RS+SC) | Caixa | **8.391** (todos do RS), 42 s | R$ 0,03 |
| CNPJ PR (sonda) | Caixa · BB `00000000000191` | 14 e 4 processos, **só numeração antiga** | R$ 0,02 |
| CNPJ SC (sonda) | Caixa | 308 processos, **só numeração antiga** | R$ 0,01 |

🔴 **No PR e em SC a busca por CPF/CNPJ não alcança o eproc V2** (só o legado); no RS alcança. Por
número as três seções abrem o eproc. A fonte avisa isso no resultado (`normalizar()`), e conta as
linhas de numeração antiga em `processos_numeracao_antiga`.

Ligado em produção: `TRF4_CONSULTA_HABILITADO=true` (append no `.env`, inode preservado) →
`config:cache` em app, worker 1/2/3 e scheduler → `queue:restart`, PIDs novos conferidos. Dentro do
worker: as duas fontes `pronta()`, roteador manda `…4.04.70xx` ao 1º grau, card no catálogo.
Total desta rodada: 9 Turnstile, ~R$ 0,09 estimados.



### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-tjsp-20261001` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-tjsp-20261001`.

## 2026-11-01 — revisão do recorte CNPJ e regressão local

Provas de 01/10 acima conferidas com fontes, provider e fixtures locais: candidatos do kit nos
dois graus, com os limites de PR/SC, numeração antiga e armazenamento preservados. Provider
passa a registrar modalidade; normalizador marca o primeiro grau documental como parcial,
inclusive vazio. Leitura por número não recebe essa marca. Sem chamada externa nem custo;
histórico positivo não comprova disponibilidade atual nem cobertura criminal integral.

## 2026-11-01 — classificação documental PF do kit

As duas fontes declaram CPF, mas as provas revisadas de descoberta são CNPJ; positivo CPF não localizado. No 1º grau, PR/SC só legado por documento e RS eproc são recortes distintos; não estender a prova entre seções ou confundir leitura por número com filtro CPF.

Referências: [contrato da consulta](consulta.md) e [ledger](consulta-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF no 1º grau, em laço fechado; 2º grau vazio

A busca por CPF devolveu **o mesmo auto** publicado no DJEN (`5002313-55.2024.4.04.7210`, Juizado
Especial Federal em SC): `trf4_processos_primeiro_grau` passou a atender CPF, valendo para PR, RS e
SC. O **2º grau deu vazio** com o mesmo CPF e segue só CNPJ.

⚠️ A corrida anterior, em outro alvo, deu `retry` duas vezes seguidas (origem sem resposta, UF PR) e
não gerou custo. `retry` não é veredito: repetir antes de concluir qualquer coisa.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-13 — positivo por CPF no 2º grau, em laço fechado

`trf4_processos_segundo_grau`: **1 auto, o mesmo** que o gabinete publicou no DJEN
(`5068650-31.2025.4.04.7100`, apelação cível) — o grau passou a atender CPF. R$ 0,01. O vazio de 02/11
era de amostragem.

⚠️ Na colheita, "Seção Judiciária" no nome do órgão é **1º grau** (CEJUSCON): o filtro de 2º grau
precisa excluí-la.

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-12-21/22 — o IP da VPS leva `500` vazio; pela ISP responde

Desde **21/12/2026 17:31** todo pedido a `consulta.trf4.jus.br/trf4/controlador.php` que sai do IP da
VPS volta **HTTP `500` com corpo vazio**, inclusive `acao=principal`. Nós do check-host no Brasil
recebem `302` normal. O canário `http_trf4_consulta` leu `ERRO_REDE` e o disjuntor tirou as duas
fontes da venda (origem automática): Justiça Federal do PR, SC e RS fora dos relatórios e do Vigia.

| chamada (sem captcha resolvido, sem documento) | saída | resposta | custo |
|---|---|---|---|
| `GET consulta.trf4.jus.br …?acao=principal` | VPS direto | `500`, corpo vazio | R$ 0 |
| `GET consulta.trf4.jus.br …?acao=consulta_processual_valida_pesquisa` | VPS direto | `500`, corpo vazio | R$ 0 |
| o mesmo `valida_pesquisa` | ISP (`Saida::por('trf4_consulta', 'isp')`) | `200`, `frmValidaPesquisa` com `hdnInfraCaptcha` e Turnstile | R$ 0 |
| `GET consulta.trf4.jus.br …?acao=principal&` | ISP | `302` para `https://www.trf4.jus.br/trf4/controlador.php?acao=principal&` | R$ 0 |
| `GET www.trf4.jus.br …?acao=principal&` | VPS direto | `200` | R$ 0 |
| `GET www.trf4.jus.br …?acao=consulta_processual_valida_pesquisa` | VPS direto | redireciona de volta a `consulta.` | R$ 0 |

Conclusão: o endereço da busca continua `consulta.trf4.jus.br` (o `www` devolve o `valida_pesquisa`
para lá); o que mudou foi a borda recusar o IP da VPS. Correção: toda requisição do provider e o
canário saem pela ISP (ponto `trf4_consulta`), e sem ela a fonte recusa. Falta, depois do deploy, a
prova da busca inteira pela ISP (Turnstile resolvido sem proxy e POST pela ISP).

