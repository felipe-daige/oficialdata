---
status: concluido
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, sefaz-ma]
---

# SEFAZ-MA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## ✅ Primeiro ato — 31/10/2026, certidão emitida

Autorizado pelo Felipe. Alvo **nosso** (CNPJ da OficialData).

| Campo | Valor |
|---|---|
| Data | 31/10/2026, 03:22:08 (hora da origem) |
| Alvo | CNPJ próprio, `6311297…0107` |
| Desfecho | **NEGATIVA** |
| Certidão nº | **269601/26** |
| Validade | 29/01/2027 — **90 (noventa) dias**, o prazo mais longo das seis UFs |
| Tempo real | **9,25 s** (OCR + três passos do formulário) |
| Gasto nosso | **R$ 0,0150** — 1 tentativa de captcha. Certidão: "EMITIDA GRATUITAMENTE" |
| PDF | `assets-privados/smokes/2026-10-31-sefaz-ma/ma-negativa-269601-26.pdf` (4.011 bytes) |
| sha256 | `87692a16fe96d20881af7044c5460db54622bd8e8f07bf792fe2482f7ada5dbc` |

🟢 **MA certifica negativa para quem não é contribuinte dele**: o documento diz "CPF/CNPJ … NÃO
INSCRITO NO CADASTRO DE CONTRIBUINTES DO ICMS DO ESTADO MARANHÃO" e certifica assim mesmo — igual a
MT. Não é recusa, é o caso normal de alvo de fora do estado.

### Os três atos que falharam antes, e o que cada um ensinou

Ficam registrados porque o caminho errado tem valor. **R$ 0,045 no total**, nada emitido.

| # | Desfecho | O que estava errado |
|---|---|---|
| 1 | `retry`, `java.lang.NullPointerException` com HTTP 200 | mandei `tipoEmissao=2` com o documento no campo de IE, sem o passo de AJAX do rádio |
| 2 | idêntico, **mesmo hash de tela** | implementei o passo de AJAX, mas reparseei a resposta como página inteira — ela é **parcial**, sem `<form>`, então o parser devolveu `null` e caiu no formulário antigo |
| 3 | idêntico, **mesmo hash de novo** | corrigi a releitura e descobri que o campo **troca de nome** (`inscricaoEstadual` 9 → `cpfCnpj` 14), mas ainda submetia direto: faltava o passo do meio |

🔴 **O hash igual nas três foi o que me disse que eu estava consertando a coisa errada.** A tela de
erro era byte a byte a mesma, e só na terceira vez eu paguei o preço de ler o formulário inteiro em
vez de ajustar campo por campo — exatamente a lição que MT já havia cobrado dez dias antes neste
mesmo caderno.

🔴 **O quarto ato passou, mas voltou com um número FALSO**: `certidao_codigo = "EGATIVA"`, recortado
de "NEGATIVA" por uma expressão genérica. Pior que campo vazio, porque vai para o bloco do cliente
como se fosse o número da certidão. Corrigido contra o documento real, com teste.

## Medições sem custo — 2026-10-31 (R$ 0, sem emissão)

Tudo por GET público, com identificação honesta (`OficialData/1.0`).

| O que foi medido | Resultado |
|---|---|
| TLS antes do remendo | ❌ `unable to get local issuer certificate` — a origem serve **só a folha** |
| TLS com o intermediário do AIA | ✅ `http=200`, `ssl_verify_result=0`, **0,17 s** — verificação estrita |
| `GET …/emissaoCertidaoNegativa.jsf` | `200`, 12.397 bytes — o formulário real |
| Captcha | `<img>` RichFaces `Paint2DResource`, **100×25**, resposta de **4 caracteres** |
| Campos | no [contrato](certidao-debitos.md), com a grafia exata |

⚠️ **O OCR acertou de primeira no único ato que chegou lá** (1 tentativa, R$ 0,0150). Um acerto
**não é uma taxa**: a confiabilidade do OCR no captcha do MA segue por medir com volume.

## 02/11/2026,22h — cadeiaAPI,documento,identidade e equivalência

Autorização ampla vigente e plano concreto anunciado: CNPJ próprio63112970000107,
uma submissão porUF/rodada,sem repetição automática;novos gates fechados.
Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**269601/26**,
4023bytes,SHA256`98107c3903028766693cfffc11fc068aa68e366817cc168218805985a224664c`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Somente tributos estaduais administrados pelaSEFAZ; não presumir dívida ativaPGE. SemIEICMS, CNPJ completo,90dias e validade explícita29/01/2027; origem devolveu controle/data originais31/10.

OrigemR$0. CapSolver:1ImageToTextTask explicitamente autorizada22h37, resolução reconhecida,
variação de saldoUSD0 na precisão retornada; API não informou custo individual. Não converter
paraR$ ou inferir gratuidade futura; não houve recarga/solver alternativo/tarefa extra.
AmostraMA levou499,464s desde aceite incluindo espera de resposta manual; não é latência
do portal. Controle269601/26/emissão31/10/2026 preservados; novo rodapé02/11/2026,PDF4023bytes
com hash diferente do primeiro original, sem inventar nova data de emissão.

Acervo pago foi lido localmente,sem nova chamada: Um evento200,PDF1007 de18/10/2026 localizado: negativa de tributos estaduais administrados
pelaSEFAZ,mesmo texto-base e ressalvas do próprio. Alvo histórico diferente,não é comparação
do mesmo alvo; não amplia paraPGE/dívida ativa/CPF/IE/outros desfechos.

O primeiro recorte exigiaUF noJSON e não encontrava arquivos; corrigido por leitura do
conteúdo arquivado pois esse campo énull nos lotes históricos. Busca não é prova de inexistência
fora desse acervo. Referência pública do slug conferida,mesmo portal declarado.

ConferênciaAPI:PDF sem órgão/alvo/controle/datas/situação legíveis é recusado,sem negativo
por descarte.154PHP/1329asserções cobrem5UFs,redelivery,arquivo/GET,replay/conflito e falha;
72Node estaduais locais aprovados. Fonte/serviço ativos não comprovam volume/SLA;volume,
CPF/IE/positiva/restritivo próprios continuam abertos. Nada de preço/plano/cota nesta rodada.
Provas privadas:`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## 03/11/2026 — cliente OCR nativo validado sem ato real

Seleção CapSolver somenteAPI implementada, padrão TwoCaptcha/web preservado e gate fechado.
Testes locais: resposta válida passa pelo provider/parser com original arquivado; resposta
curta/nula não submete emissão, uma tarefa simulada por intenção, sem cascata/poll desnecessário.
Sem chave/seleção inválida: fecha antes da rede. Nenhuma tarefa externa, submissão ou gasto
MA nesta rodada; o ato02/11 e seu custo individual não informado permanecem no ledger.
Integração técnica local não amplia CPF/IE/desfechos/volume nem prova nova emissão nativa.


## 03/11/2026,03:00 — API completa pelo cliente CapSolver nativo

Ato limitado autorizado pelo operador para todasUFs nesta rodada; própria63.112.970/0001-07,
uma tarefa ImageToTextTask, uma preparação rádioA4J, uma ação emissoraA4J e umPOST final
para o PDF. Contador bruto do piloto“emissoes=2” soma açãoA4J e download, não duas ações
emissoras. Sem solver alternativo, recarga ou repetição. Gate/padrão produção preservados.

Protocolo9600000000001 em banco/conta comum privados: orçamento200/aceite202/fila database/
worker/provider real/original arquivado/download200.6,613s da cadeia, provider2,465s.
PDF4023bytes,controle269601/26,emissão31/10/2026 03:22:08,validade29/01/2027,
rodapé03/11/2026 03:00:12,SHA256
`227a8597b0948105d9e7def6bddcf4b191c5c053b765deecdb346b5c449d546d`.
Texto e visual: CNPJ correto/não inscritoICMS, somente tributos administrados pelaSEFAZ,
ressalva cobrança futura. Não presumir DA/PGE. Número e data original mantidos como medidos.

Replay202 mesmo protocolo, conflito422/nenhuma origem extra; outro dono404 no estado e
arquivo. Fila e tokens finais0. ValorR$0,30 do saldo é fictício no banco exclusivo, não
mudança de tarifa ou financeiro real. OrigemR$0; uma tarefaOCR, custo individual não
retornado, sem conversão estimada paraR$. Não inferir gratuidade pelo custo sentinela0.

Imagem e textoOCR desta rodada guardados somente no diretório privado, para diagnóstico
correlato. Caminhos de rede JSF foram saneados para retirar jsessionid e dados efêmeros
Paint2D antes de reutilização em relatórios; não exportar essas URLs ou respostas inteiras.
Demais alvos/desfechos/volume e abertura conjunta pendentes. Provas privadas da rodada0300.


## 03/11,03:53 — saúde operacional integrada, sem emissão

Timer existente `oficialdata-sefaz-monitor-passivo.timer` continua a cada5min; atualização
somente do seu snapshot, sem restart3018/3019/DF3020, Chrome ou perfil humano. Release
`/estado/sefaz-estaduais/monitor-releases/7945e68d98480887`, manifestoSHA256
`7945e68d98480887b3bdc02112b11de1d9197eb846a088b12525c918a0e8f316`.
Primeiras duas amostras03:53:12 e03:58:20BRT: GETDF eGETMA200, atendenteDF respondeu;
nenhuma tarefaOCR, login, navegação de navegador ou emissão. TLS estrito, com o mesmo
intermediário públicoMA usado pelo provider, sem `verify=false`.

Dimensões independentes no `estado.json` eJSONL privado:
- processo: DF3020 respondeu aoGETestado autenticado; MA é providerHTTP sem daemon próprio;
- origem: status/latência deGETpúblico fixo, sem cookies, body persistido ou redirects;
- funcional: referência datada/hash à última entrega **de homologação privada**, idade
  observada e disponibilidade atual explicitamenteNAO_MEDIDA, sem canário emissor.

`avisos_origens` sinaliza atendenteDF semresposta ouGETsem2xx; falha técnica não apaga prova
histórica e sucesso doGET não homologa formulário/emissão. Não há alarme externo independente
para silêncio do próprio timer: conferir batimento/exitstatus, e atraso>15min será percebido
pela próxima leitura. Não abrir gates por esses sinais. OrigemGETR$0, nenhum novo gastoOCR.
Provas, manifesto e batimentos: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.

## 10/11 — ato real tentado, MA segue FECHADA

Com a autorização do Felipe para abrir toda API que passasse no smoke, o `POST` de emissão foi
tentado no CNPJ da casa (63112970000107): **`retry` em 10,09 s, HTTP 0, R$ 0,00 gastos** — "O portal
da SEFAZ-MA não respondeu ao formulário da certidão". Nenhum documento, nenhum OCR cobrado.

O gate `cnd_estadual_direta_ma` continua comentado, agora por **medição e não por decisão**: MA segue
pela InfoSimples na tela e `POST /v1/consultas/cnd-estadual-ma` segue `somenteAdmin`. O que falta é
entender por que o formulário não responde (o portal é JSF, e a cadeia incompleta do certificado da
origem já exigiu tratamento próprio) — não falta permissão.
- 09/12/2026, 12h45 — `cnd-estadual:smoke-direta MA --cnpj=<casa> --confirmo` pelo worker: negativa
  nº 269601/26 (reemissão da vigente, emissão 31/10/2026, validade 29/01/2027), OCR R$ 0,015. O `retry`
  de 10/11 (portal sem resposta ao formulário) não se repetiu. Gate aberto em seguida.
