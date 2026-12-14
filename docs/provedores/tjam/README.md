---
status: em-andamento
atualizado: 2026-12-02
owner: OficialData
tags: [judicial, tribunal, tjam]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJAM — memória de cobertura

## 🟢 CNPJ de volta à busca nacional pelo PDPJ — 18/11/2026

`pdpj_processos_tjam` (base nacional do CNJ filtrada pelo JTR 804, sessão gov.br do `:90`, R$ 0): controle
com 96.654 processos, nosso CNPJ negativo, pelo Laravel de produção. A amostra traz a origem `1000` (Juizados
de Manaus, acervo do Projudi), que o e-SAJ por documento não alcança. Capa e último ato, sem trilha. CPF liberado no mesmo dia (laço fechado 3/3).
O e-SAJ segue fora da varredura e vendável na avulsa; a frente Projudi continua aberta para trilha e CPF.
[Ledger](../cnj/smokes.md#2026-11-18--pdpj-tjam-e-tjpr-pelo-laravel-de-produção).

## Retomada — ambiente gráfico verificado em 16/11/2026

- [x] Conferir o ambiente usado nas provas: `oficialdata-rpa-tjes-1` não expõe
  `/dev/dri`, e seu `/app/src/navegador-honesto.js` força ANGLE/SwiftShader, como o
  arquivo correspondente na working tree.
- [x] Usuário disponibilizou seu computador em 16/11; falta conferir aceleração no Chrome.
- [ ] Validar a hipótese gráfica no computador disponibilizado, com acesso manual ao portal.
- [ ] Confirmar acesso e contrato público antes de implementar/homologar o Projudi.

O cgroup do container informa `cpu.max = max 100000`: não há quota nesse nível.
Isso não mede limitação da VPS pelo hipervisor nem invalida a medição histórica de CPU.
GPU permanece **hipótese**, sem prova causal de recusa pelo F5. Remover flags não cria
hardware gráfico. Nenhum acesso ao tribunal, retry, rebuild ou mudança de gate nesta retomada.
[Verificação local](smokes.md#2026-11-16--verificacao-local-do-ambiente-grafico).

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
âmbar "Base parcial" (era "Base parcial do tribunal" até 06/12/2026, encurtado para caber no card) continua correta no card; o que muda é a explicação do limite.

🟢 **Fechado pelo lado CNPJ e pelo lado "existe outra base?" em 07/11/2026, R$ 0,00.** Três
medições: (1) dos **15 cadernos** varridos em `consultasaj.tjam.jus.br` só `cpopg` e `cposgcr`
respondem com formulário (`cposg` 503, o resto 302/400) — **não há terceira porta**, coerente com a
varredura de família de 02/09; (2) a relação por `DOCPARTE` do Bradesco devolve os **mesmos 8 autos
com e sem `cdForo=-1`**, e eles são de **três origens** (4600, 0001, 0022), então o `cpopg` **não é
preso à 0001** e o recorte também não é filtro nosso; (3) censo novo do DJEN com **250 publicações
TJAM**: 103 trazem permalink e **103/103 apontam para `projudi.tjam.jus.br`, zero para o e-SAJ**;
origem dominante é a `1000` (119, Juizados de Manaus) e a `0001` é **14,4%**, não 9,3%.
→ A medida honesta da cobertura é o permalink (0 de 103), não a contagem de origem; e a frase certa é
"o e-SAJ serve o que **não migrou**". `config/varredura_judicial.php` foi corrigido, e o comentário
órfão que repetia a leitura velha sobre a chave do **MS** saiu de lá.
[Medição](smokes.md#2026-11-07--não-existe-outra-base-do-e-saj-no-am-e-a-leitura-origem-0001-morre-aqui).

🔴 **Frente aberta: fonte PROJUDI do TJAM** (`projudi.tjam.jus.br`), onde está o acervo vivo. O
motor já tem três providers Projudi (`ProjudiPublicoProvider`, `ProjudiTjgoProvider`,
`TjbaProjudiProvider`) — é um quarto variante, não obra nova. Nada foi pausado nem repreçado.

🔴 **TRAVADO no F5 Shape, com taxa de 1 em 21 (par completo medido em 06/11/2026).** A consulta
pública existe e o host é `projudi-consulta.tjam.jus.br/publica` (não `consulta.tjam.jus.br`, que não
tem registro A). Não é recusa de IP: é desafio JavaScript do Shape (`bobcmn`, `DOSL7.challenge`).

🟢 **O par navegador honesto + IP residencial PASSA** — uma corrida abriu
`/processo/consultaPublicaNova.do` (44 kB, 55 scripts, `bobcmn` sumiu). Isto **corrige** o veredito
anterior ("o navegador honesto não passa"), que vinha de erro de método: lia o corpo da PRIMEIRA
resposta e os cookies, e a primeira resposta é o desafio até nas corridas que passam — o encolhimento
de cookie aos 30 s acontece igual nas duas. A prova é o DOM/URL **depois** do desafio.

🔴 **Remedido em 06/11, à noite, com método corrigido — e o egresso continua NÃO sendo a variável.**
O método anterior lia o DOM numa chamada só e estourava o `protocolTimeout`, porque a VM do Shape
trava a thread do renderer; agora cada leitura é um tick isolado numa corrida de 8 s, em laço de
40 s. Critério de passagem: `bobcmn` ausente **E** campos de formulário presentes.

| Egresso | Corridas | Passou |
|---|---|---|
| ISP BR dedicado (`200.234.132.153`, ML Telecom) | 3 | 0 — nenhuma leitura de DOM em 40 s |
| Mobile IPRoyal | 6 | 0 |
| Residencial (medição anterior) | 19 | 1 |
| Direto, datacenter (medição anterior) | 2 | 0 |

⚠️ **`bobcmn` ausente NÃO é passagem** — foi o erro de leitura de uma versão anterior desta seção,
que chegou a declarar que o mobile passava. O que as corridas do mobile devolveram, sem nenhum
formulário: `Request Rejected` com **254 bytes** (página de bloqueio do próprio F5),
`ERR_CONNECTION_CLOSED`, `ERR_TUNNEL_CONNECTION_FAILED` e, em uma corrida,
`Oracle GlassFish Server 3.1.2.2 - Error report` com **1012 bytes e 0 scripts**. Só esta última
sugere ter chegado ao servidor do tribunal, e uma observação isolada não é veredito.

⚠️ **O pool mobile do IPRoyal não é brasileiro:** as corridas saíram por `37.208.152.106`,
`31.94.29.105`, `122.171.20.132` (este último indiano) e `154.124.141.195` — IP diferente a cada
corrida, país variando. Metade das falhas é do próprio túnel, não do tribunal, então este braço mede
pouco contra portal brasileiro. Mobile e ISP ficam descartados; o residencial segue sendo o único
que já passou, 1 em 19.

🔴 **Insistir em série continua sendo circunvenção e não se faz.** O caminho segue sendo GPU real ou
navegador fora desta VPS, ou o pedido institucional. Decisão do Felipe.

🔴 **Mas a taxa é 1/21, e o egresso não a muda** (residencial 1/19, direto 0/2 — ao contrário do
TJES). Anti-throttle (0/3) e `--autoplay-policy` + clique real (0/3) também não. Em toda falha a VM
do Shape colhe o fingerprint (`/TSPD/?type=11` e `type=12`) e nunca entrega o terceiro `/TSPD/`;
sobra como suspeito o próprio fingerprint — GL por swiftshader, sem GPU
(`project_hostinger_cap_cpu_chrome_gpu`). **Insistir em série é circunvenção de verificação de robô e
não se faz**; o caminho, se a frente continuar, é GPU real ou navegador fora desta VPS. Decisão do
Felipe. Exercido por `docker exec` no `rpa-tjes-1` (já tem credencial residencial), sem rebuild e sem
derrubar sessão. Nó `rpa-tjam` dedicado segue viável a custo zero de sessão (imagem DELTA + serviço
próprio, precedente `rpa-cjf`) — só não é o gargalo.
[Medição](smokes.md#2026-11-06-2ª-rodada--o-par-completo-passa-no-shape-mas-1-vez-em-21).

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

- 2026-12-02 — PDPJ vendido por grau na tela: `pdpj_processos_tjam_g1` e `_g2` (a origem não filtra grau; a relação é varrida até 2.000 e ficam os do grau). A combinada `pdpj_processos_tjam` saiu da vitrine e segue na busca nacional, numa chamada. [CNJ](../cnj/README.md#2026-12-02--pdpj-vendido-por-grau-na-vitrine).
- 2026-11-16 — Ambiente gráfico conferido no container de execução; GPU não exposta e SwiftShader forçado. Validação em máquina com GPU pendente, sem nova consulta externa.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ 1º (8) e cposgcr (318 na revalidação).
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
