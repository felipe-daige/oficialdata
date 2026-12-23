---
status: concluido
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, trf4, eproc, processos, justica-federal]
---

> **Memória do tribunal:** [TRF4](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TRF4 — Consulta Processual Unificada (Justiça Federal do PR, RS e SC)

## Documentos neste diretório

- [Catálogo](consulta-catalogo.md): portal, cobertura e custo.
- [Smokes](consulta-smokes.md): ledger das medições.

## Contrato medido (2026-10-01) — NO AR desde 2026-10-01

O eproc do TRF4 (`eproc.jf{pr,rs,sc}.jus.br/eprocV2`) **não tem busca pública por parte**: a página
`processo_consulta_publica` só traz o menu, e "Consulta Processo sem Chave" leva ao portal clássico
**`consulta.trf4.jus.br/trf4/controlador.php`** — que cobre os processos eletrônicos (eproc V2) e os
antigos.

| item | valor medido |
|---|---|
| formulário | `GET ?acao=consulta_processual_valida_pesquisa&txtOrigemPesquisa=1&selOrigem={TRF\|PR\|RS\|SC}&selForma={CP\|OA\|NU\|NO\|NC\|NP\|CD\|PA}&txtValor=…&chkMostrarBaixados=S&txtDataFase=01/01/1970` |
| formas | `NU` número · `CP` CPF/CNPJ · `OA` OAB · `NO` nome · `NC` com chave · `NP` originário · `CD`/`PA` CDA |
| origem | `TRF` (2º grau) · `PR` · `RS` · `SC` (1º grau por seção) — busca por documento é POR origem |
| captcha | Cloudflare Turnstile `0x4AAAAAAAz9OO6niUx_NsLp`; POST em `?acao=consulta_processual_valida_pesquisa` com os hidden do `frmValidaPesquisa` + `cf-turnstile-response` + `hdnInfraCaptcha=1` + `sbmContinuar`. Token resolvido SEM proxy foi aceito do nosso IP |
| saída | datacenter direto (`200`) até 21/12/2026; desde então o IP da VPS leva `500` vazio e a consulta sai pela **ISP BR** (ponto `trf4_consulta`, flag `proxy_isp`; sem ela, recusa). [Ledger](consulta-smokes.md#20261221-22--o-ip-da-vps-leva-500-vazio-pela-isp-responde) |
| recusa por dado | `txaInfraValidacao`: "CPF/CNPJ não cadastrado…" — é RESPOSTA (o documento não é parte cadastrada), não falha de captcha |
| relação | uma página só, agrupada por cidade → vara; cada linha `CLASSE - NÚMERO (Processo Eletrônico - E-Proc V2 - RS)` com link da ficha (`selForma=NU`) |
| ficha | capa (autuação, juiz, órgão, situação, valor, competência, assuntos), partes + advogados, eventos `SEQ · DATA · MOVIMENTO` com **`Prazo: N dias Data final: …`** escrito no evento |
| trilha | 10 eventos por tela; `numPagina=1,2…` traz os próximos; `todaspartes=S` traz todas as partes |
| sessão | depois de UM token, outras fichas abrem na mesma sessão SEM captcha; sem sessão, a ficha pede Turnstile |

⚠️ **Relação sem teto e PESADA:** Caixa (`00360305000104`) no RS = **8.391 processos numa página**,
3,1 MB, 63 s. O timeout da família eproc (40 s) não serve; a relação precisa de timeout próprio e de
limite de fichas abertas por consulta.

🔴 **PR e SC: busca por CPF/CNPJ só alcança processos ANTIGOS** (Caixa: 14 no PR, 308 em SC, nenhum
eproc V2; no RS veio o eproc inteiro). Por número as três seções funcionam. A fonte declara isso na
mensagem do resultado — "0 no PR" não é "nada consta".

Desde 01/11/2026 o provider preserva `forma_consulta` (`documento`, `numero` ou `oab`) no
envelope. No primeiro grau, respostas documentais normalizadas levam `relacao_parcial=true`,
inclusive vazias, pois PR/SC não tiveram o eproc pesquisado. Isso não cria continuação comprável
nem altera a consulta por número; somente impede o relatório de tratar o recorte como completo.

**Implementação:** `Trf4ConsultaProvider` + `Trf4\Trf4Parser` + `Trf4Processos{Primeiro,Segundo}GrauFonte`
(provider `trf4_consulta`, slug `trf4/{grau}`, CNJ `4.04`). Seção do número pelo código de origem
(`70` PR · `71` RS · `72` SC); 1º grau por documento busca nas três. Guarda até `max_processos` (2.000)
e declara o total real (`tetoDaRelacao()` → card "2000+"). OAB ainda não medida — fora de
`BUSCA_POR_OAB_MEDIDA`. Testes: `tests/Unit/Advocacia/Trf4ConsultaTest.php` (fixtures reais em
`tests/Fixtures/Trf4/`).

⚠️ O INSS (`29979036000140`) responde "CPF/CNPJ não cadastrado" no PR: entes públicos podem estar
cadastrados sem documento. Para homologar, usar alvo que é parte POR CNPJ (ex.: Caixa).

## Log

- 2026-10-01 — Medição inicial: formas de busca, Turnstile, relação da Caixa no RS (8.391), ficha por número com prazo, ficha na sessão sem token. Nada implementado.
- 2026-10-01 — Implementado e ligado: número nas 3 seções e no TRF, CNPJ no 1º (3 seções) e 2º grau. PR/SC por documento só alcançam o legado (declarado no resultado).
