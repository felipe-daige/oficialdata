---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, sefaz-mg]
---

# SEFAZ-MG — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


## Canário de entrada e sessão pública — 16/10/2026

- [x] SIARE: GET `CONSULTA_001?ACAO=VISUALIZAR`, IPv4 como o provider; exige campos ACAO/identificacao/numeroIdentificacao e opções com rótulos CPF/CNPJ e valores não vazios. Valores serializados variáveis não são fixados, publicados ou usados para consulta. Prova real16/10 14:47:33 UTC: VIVO/HTTP200 em0,49s. Cookie anônimo novo na operação, sem sessão humana persistente; POST e tabela de PTAs/paginação não retestados.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem sistema paralelo: comando */10, saudável6h, falha elegível10min sujeita ao orçamento de ciclo5min; prioridade das leituras antigas, silêncio6h20min, lembrete6h/recuperação por alvo e espelho persistente. Inscrição inicial adiada não é falha comprovada. Sem POST de busca, CPF/CNPJ de alvo, solver, emissão ou mensagem externa de teste. O monitor não altera gates/oferta/preços; formulário aprovado não prova resultado integral/paginação.

101 testes/529 asserções aprovados (canários/vigia e providers INPI/SIARE), incluindo alteração de formulário/opções/captcha, jar temporário reutilizado, IPv4, recusa da entrada e gate TRF1 sem expectativa artificial; HTTP/notificações simulados. Pint em2 arquivos aprovado. Provas sanitizadas: `assets-privados/saude-canarios-formularios-20261016/`. Custo novo de origem/solver/custas R$0; recursos de outras tarefas preservados.

Log16/10/2026: entrada incluída na vigilância compartilhada; evidência e limites acima, sem nova homologação de consulta integral.

## 2026-10-19 — revisão local dos403

Lotes1010/1027: `cnd_estadual_direta_mg`,403/fatal, mensagem Erro de permissão, sem novo veredito. Classificador continua recusando inferência de regularidade. Não foi repetida consulta; nenhuma emissão/solver/fallback/cobrança/estorno, custo novo R$0. Próxima investigação na ficha, sem causa presumida.

## 02/11/2026,20h — CDT pela API comercial em manutenção

Alvos autorizados63.112.970/0001-07 e44.230.464/0001-60. Um ato por alvo, sem solver,
proxy pago ou fallback. HTTPS real/orçamento/aceite202/filaapi/worker-api/arquivo privado/
acompanhamento/download200, TLS validado; oferta somenteadmin, nenhum gate novo aberto.

| Alvo | Protocolo | Controle | Bytes | SHA256 |
|---|---|---|---|---|
| Própria |1071|5DBFA3B4BE67AE7EC31AE0D444DDCA92|268437|`9e9292594fb3ddb71afdd4d37843400d79a90963a5919126f48808b01c7fb83b`|
| Brasil Salomão |1073|81A0DA367C70ED476D67FA39658FAD4A|268430|`94b65dc9b12f0e11ffa69c91c1789b3304ea912609bd7ce0f644e75b6b4bda99`|

Ambos negativos, CNPJ completo/razão social conferidos noPDF: F.D.D.SERVICOSLTDA e
BRASIL SALOMAO E MATTHES ADVOCACIA. Texto/visual/hash conferidos; administrativo+dívida
ativa, exceçãoITCD literal, validade explícita31/01/2027.1071 levou31s no worker, cliente
encerrou espera ainda202 aos29s, GET posterior recuperou sem reemitir;1073 atédownload21,873s.
Cada pedido consumiuuma unidade da cota, débito de saldoR$0 e custo externoR$0. Tokens
revogados, replay202 conservou protocolo e conflito422 não gerou novo job/ato. Intenção
persistente fora do cache e políticaAPI impedem nova emissão após redelivery/401/419;
web preservada. Capacidade medida: duas operações nesta rodada, sem carga/concorrência
sustentada/SLA. Não há sessão humana nestaCDT; canárioSIARE não mede emissãoCDT.
Provas privadas:`assets-privados/sefaz-estaduais-pb-api-20261102/api-mg-*/` e
`api-mg-rs-conferencia-banco.json`. Prévia do terceiro recusou diretório compartilhado antes
dePOSTAPI/origem;metadados do piloto preservados, prova própria reconferida no banco/arquivos.

## 02/11/2026,21h — CADDI em conta comum isolada,uma emissão real

Autorização ampla vigente e plano concreto anunciado: própriaOficialData/F D D,
CNPJ63.112.970/0001-07,uma operaçãoMG,R$0 externo,sem solver/proxy/fallback pago/retry.
Conta semadmin em banco temporário/KernelHTTP/fila database privados, provider/origem
reais; não é entradaHTTPS públicaCADDI. Protocolo local**9000000000001**,
controle**A832A25DA87D9FBB39DA47F1C43A40A8**,**268384bytes**,SHA256
`56ac6a57605bc0dae231ef046fda4dfc817c684e1edb109d0c6bf604b74282c9`. Original/texto/visual/identidade conferidos.

Orçamento200/R$0,30,débitoR$0,30 no aceite202,acompanhamento202 antes do worker e200
ao concluir,download200. Saldo/cota/financeiro fictícios em banco exclusivo; produção
não alterada. Outro dono404 para protocolo/documento;escopo legado errado403 em teste
local de todas asUFs e também na rodada realMG/AP/PB. Tokens temporários revogados.
Controle/razao social/CNPJ completo/escopo administrativo+dívida ativa/ressalvaITCD/validade31/01/2027 conferidos. Conferidor corrigido deBinaryFileResponse paraStreamedResponse e para espaços internos do extrator. Recuperação só porGET; chave inicial do replay não persistida, sem novoPOST nesta rodada. Replay permanece provado em testes/prova administrativa.

Nenhuma reemissão foi usada para corrigir o piloto.
Provas:`assets-privados/sefaz-estaduais-caddi-20261102/rodada-conferida/mg/`.

RestriçãoMG/RS é resultado cobrado semPDF no teste do canal; falha técnica das quatroUFs
estorna e não cria repetição/pendência emissora. ContratoCADDI precisa distinguir esses
desfechos antes de cobrar por documento. Gate/oferta vigente preservados,nenhuma liberação
pública por esta homologação;abertura conjunta continua pendente.
