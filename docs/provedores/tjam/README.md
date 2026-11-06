---
status: em-andamento
atualizado: 2026-11-06
owner: OficialData
tags: [judicial, tribunal, tjam]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJAM — memória de cobertura

## 🟢 PF por documento HOMOLOGADA nos dois graus — 06/11/2026

Cinco autos positivos com CPF, dois CPFs por grau, cada um devolvendo o auto do próprio titular,
identidade confirmada pela coluna de partes da relação. R$ 0,00, sem captcha. PF nunca foi o limite:
`EsajProcessosFonteBase::aceitaPessoa()` já declarava `['PF','PJ']` e o campo é o mesmo `DOCPARTE`.
[Provas](smokes.md#2026-11-06--pf-por-documento-homologada-nos-dois-graus-e-o-que-sai-do-índice-é-o-auto-migrado).

## 🔴 O que sai do índice por documento é o auto MIGRADO, não a origem — 06/11/2026

Isto **corrige** a medição de 02/11, que lia "base cobre só a origem 0001, 9,3%". Os positivos de
06/11 são das origens **4600** (Iranduba) e **4900**; nenhum da 0001. Três partes confirmadas na
ficha deram 0 por documento, e os três autos abrem por NÚMERO com 119/122/39 movimentações, todos
com o movimento **"Processo transferido para o PROJUDI"**; o auto administrativo que não migrou
(1.118 movimentos) segue indexado. Controle no mesmo minuto: um CNPJ devolve 8 no 1º grau e 1.857 no
2º — **o limite não é de pessoa física, é do acervo migrado, e vale igual para PJ.**

A origem não era o eixo certo: por número o portal abre auto migrado, por documento não. A nota
âmbar "Base parcial do tribunal" continua correta no card; o que muda é a explicação do limite.

🔴 **Frente aberta: fonte PROJUDI do TJAM** (`projudi.tjam.jus.br`), onde está o acervo vivo. O
motor já tem três providers Projudi (`ProjudiPublicoProvider`, `ProjudiTjgoProvider`,
`TjbaProjudiProvider`) — é um quarto variante, não obra nova. Nada foi pausado nem repreçado.

🔴 **TRAVADO no F5 Shape, e o navegador honesto NÃO passa (medido em 06/11/2026).** A consulta
pública existe e o host é `projudi-consulta.tjam.jus.br/publica` (não `consulta.tjam.jus.br`, que não
tem registro A). Não é recusa de IP: é desafio JavaScript do Shape (`bobcmn`, `DOSL7.challenge`), e
num Chrome real ele **não completa** — nenhum cookie `TSPD` em 60 s, e os cookies encolhem aos 30 s,
sinal de desafio falhando e reiniciando. Coerente com o teto de 40% de CPU da VPS.

🔴 **O gargalo é o desafio, não a rota que falta no nó RPA** — exercido por `docker exec` com
`comChromeHonesto`, sem rebuild e sem derrubar os Chromes com login gov.br.

⚠️ **E falta exercer a metade decisiva:** o Chrome real saiu pelo egresso de **datacenter**. No TJES
o que abre é navegador honesto **+ IP residencial juntos**, cada metade sozinha em 403. A ponte
`proxy-local.js` já está na imagem e `comChromeHonesto` aceita `--proxy-server`, então o teste é de
uma corrida — próximo passo, antes de código. Nó `rpa-tjam` dedicado é viável a custo zero de sessão
(imagem DELTA + serviço próprio, precedente `rpa-cjf`); `build` não derruba nada, só o
`--force-recreate` do `rpa-1` derruba.
[Medição](smokes.md#-é-f5-shapetspd-e-o-navegador-honesto-não-passa-daqui-medido).

⚠️ **`destinatarios` do DJEN não é lista de partes** (mistura advogado e intimado): dois nomes
colhidos por lá não eram parte dos autos em que apareciam. Conferir a parte na ficha antes de pagar
por CPF.

## Revisão processual PF para o kit — 01/11/2026 (superada em 06/11)

Dois graus e-SAJ aceitam busca documental, mas as provas examinadas por grau foram CNPJ/número. Positivo CPF não localizado; não herdar o positivo de outro tribunal que usa o mesmo parser. Homônimo, grau, paginação e limites continuam exigindo prova específica.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes e-SAJ deste tribunal. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AM**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ 1º (8) e cposgcr (318 na revalidação).
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
