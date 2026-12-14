---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, sefaz-ap]
---

# SEFAZ-AP — ledger append-only

[Estado](README.md) · [Contrato](certidao-debitos.md)

## 31/10/2026 — descoberta sem alvo

- Chromium153 headful no nó RPA CJF existente, TLS estrito, sem solver/proxy pago.
- Entrada DIA_060, cabeçalho e frame `DIAf_EmitirCertidaoDebito.do?limparSessao=true`200;
  formulário visitante com IE/CNPJ/CPF. Dois carregamentos posteriores expiraram; o timeout
  isolado não invalida a resposta200 nem prova recusa. Nenhum POST de emissão nesta descoberta.
- A mensagem “recursos não suportados” da sonda antiga é fallback`noframes`, não bloqueio.
- Replay offline do HTML bruto: controles associados a form.elements; CPF mostra RG/expeditor/UF,
  com particularidade de associação descrita no contrato. Nenhuma emissão/rede externa no replay.
- Evidências: `assets-privados/cnd-estadual-descoberta-20261031/`, manifestoSHA256.
  Custo origem/solver/revendaR$0. Nenhum gate/preço/cota alterado.

## 31/10/2026 — autorização e execução cliente, documento ainda não obtido

- Usuário autorizou **uma submissão AP** para CNPJ próprio`63.112.970/0001-07`, por Chromium,
  selecionar CNPJ e clicar uma vez em Submeter; custo previstoR$0, sem solver/proxy pago,
  sem repetição automática; interromper diante de taxa/requisito novo.
- Primeira execução do cliente, às18:07–18:09BRT: formulário alcançado, destino`blank` criado,
  mas Puppeteer devolveu`Runtime.callFunctionOn timed out`. Zero submissões observadas,
  nenhum evento de navegação no destino, que ficou em`about:blank`; nenhum PDF/veredito.
- Preservado o registro, sem concluir indisponibilidade da origem ou emissão. Replay offline
  reproduziu travamento no clique do rádio antes de preencher o documento quando a aba está
  em segundo plano. Correção e validação local em andamento antes de qualquer envio à origem.
- Custo externoR$0. Autorização de uma submissão não permite um segundo POST ambíguo.

## 31/10/2026 — único POST autorizado, negativa visível; captura original incompleta

- Antes do POST houve um carregamento que expirou sem formulário, alvo enviado ou submissão.
  Replay offline comprovou seleção/máscara corrigidas e exatamente um POST local (sem rede externa).
- Ato real: **um POST**, às18:18:25BRT, CNPJ próprio`63.112.970/0001-07`, Chromium153/RPA CJF.
  Resposta200`application/pdf`. Visualizador mostrou **NEGATIVA**, controle`D401.7147.93D3.FE85`,
  emissão31/10/2026,18:18:25, prazo60dias (validade calculada30/12/2026). Sem solver/captcha/proxy
  tarifado/InfoSimples; custo externo**R$0**. Nenhuma segunda emissão foi feita.
- **Limitação concreta:**`response.buffer()` gravou536bytes de HTML do visualizador em arquivo
  rotuladoPDF; o original não foi arquivado. Screenshot comprova documento visível, não hash/extração
  do PDF. Arquivo inválido preservado como evidência, nunca adotado como comprovante.
- Origem visível: tributos estaduais e dívida ativa; contém ressalva sobre licitação/requerente
  localizado no Amapá. Sem número separado do código de controle na amostra.
- Evidências privadas:`ap-ato-real/` sob`assets-privados/cnd-estadual-descoberta-20261031/`;
  transcrição visual explicitamente identificada na fixture, nunca apresentada como PDF extraído.
- Correção de captura: CDP antes do plugin, por precedente MPSP;9 testes Node e piloto Chromium
  real com servidor loopback/bytes sintéticos passaram. Não é nova emissão nem prova do original real.
- Provider/fonte/rota/resolvers e smoke implementados,40 testes AP+PR/152asserções e Pint aprovados.
  Gate comentado, baseURL vazia, rota ainda não implantada. Desfecho desconhecido/sem PDF falha sem
  veredito/fallback; job não repete nem pendura o pedido. CPF/IE/positiva/restritivo/dedup não homologados.

## 31/10/2026 — validação pública descoberta, sem emissão adicional

- Menu oficial liga`dia_114`; frame visitante e formulário`DIAf_ValidarCertidaoDebito.do` medidos.
  Operação`hidAcao=validar`, exige documento, data/hora, controle e tipo da certidão existente.
- Navegações seguintes para recuperar a certidão existente expiraram antes de submeter validação;
  tentativa direta também não obteve formulário. **Zero POSTs de validação**, sem emissão/custo.
- Pendência concreta: obter original da certidão existente pela validação/operador; não inferir
  indisponibilidade definitiva nem repetir emissão. Evidências sanitizadas preservadas.

## 31/10/2026 — segundo ato especificamente autorizado, PDF original capturado

- Nova autorização expressa do usuário para **um novo POST**, próprio CNPJ`63.112.970/0001-07`,
  operaçãoDIA_060/Submeter, custo externo previstoR$0, sem solver/proxy tarifado/retry/gate aberto.
  Foi esclarecido antes que era novo ato e poderia emitir ou reentregar documento vigente.
- **Um POST**, às18:54:38BRT. HTTP200, captura CDP antes do plugin, assinatura`%PDF-` conferida.
  **NEGATIVA**, controle**88DD.278F.93F5.25A6**, emissão31/10/2026,18:54:38, prazo**60dias**,
  validade calculada30/12/2026. Alvo conferido no texto extraído e no parser Laravel.
- PDF original**6.784bytes**; SHA256
  `42059036f70f7693041831bf4fbb148b8910e6a68647e680b6ab51bb3a30683a`.
  Evidência privada:`ap-ato02-cdp/documento-original.pdf` sob
  `assets-privados/cnd-estadual-descoberta-20261031/`; texto, metadata e manifesto irmãos.
- Certifica tributos estaduais e dívida ativa no âmbitoSEFAZ/PGE/SATE; ressalva de licitação
  e requerente localizado no AP, e apresentação conjunta do cartão CPF/CNPJ da Receita.
  Avisos preservados no provider/normalizador. Não há número separado do código de controle.
- Os controles e horários diferem do primeiro ato do mesmo alvo: **dedup não observada**.
  Tempo E2E não instrumentado; marcador anterior ao submit21:54:38.316UTC e resumo21:54:41.757UTC
  incluem espera/captura local e não são média de latência da origem.
- **Custo externo total deste atoR$0**. Nenhuma InfoSimples/captcha/proxy pago/terceira emissão.
  Original real virou fixture do teste provider/PDF/envelope; não confundir testes sintéticos com
  essa prova. Gate fechado, baseURL vazia, serviço ainda não implantado; demais desfechos pendentes.
- Validação final após o original: **41 testes AP+PR/160asserções**,9 testes Node, piloto CDP
  Chromium local e Pint aprovados. O teste do PDF real passa no container de testes sem poppler,
  exercitando o leitor nativo; não houve nova emissão para testar o parser.


## 02/11/2026 — prova E2E pelo atendente implantado, gate fechado

- Autorização ampla vigente do operador: todas as UFs da migração,sem novo pedido por ato;
  limites financeiros e ausência de retry preservados. Plano/marcador privado exclusivo
  antes de iniciar: própria OficialData/F D D,CNPJ63.112.970/0001-07,um POST máximo,R$0.
- Artisan `cnd-estadual:smoke-direta AP --cnpj=63112970000107 --confirmo` passou pelo
  RpaClient e atendente isolado `http://rpa:3018`,token/fila existentes,Chromium real.
  Resultado02/11 11:50:13BRT: sucesso200,negativa,original6.784bytes,controle
  **3982.3278.9CBD.49A9**,prazo60dias,validade calculada01/01/2027.
- Tempo observado no Laravel **9,04s**. SHA256
  `51747e2481f5be1156f295c5b1fd1dcc7f20683c7f16aa0625dc753611d3c21c`.
  Original PDF/texto/normalização arquivados. Ressalva sobre licitação/requerente no AP e
  apresentação conjunta do cartãoCPF/CNPJ preservada,não suprimida pela negativa.
- Custo externoR$0,sem solver/proxy pago/InfoSimples,saldo ou lote de cliente. Um atendimento
  autorizado,sem repetição;novo controle/horário não demonstra dedup. A fonte permanece
  não idempotente,gateAPfalse. Amostra própria não homologa CPF/IE/outros desfechos/volume.
- Atendente/release/URL configurados sem restart de container ou Chrome humano. Prova de
  token401/200 e restart só do atendente no ledger estadual;perfis preservados.
- Provas:`assets-privados/sefaz-estaduais-implantacao-20261102/ap-ato01/`,plano,log Artisan,
  original PDF/texto,resultado e manifestoSHA256. Não confundir configuração de nó com abertura comercial.

## 02/11/2026 — dois alvos autorizados, fila e identidade reais

- Autorização adicional do usuário: “e o do brasil salomao, faz nos 2”. CNPJ44.230.464/0001-60,
  razão social BRASIL SALOMAO E MATTHES ADVOCACIA, conferido em comprovante local anterior.
- Duas chamadas Laravel simultâneas às13:25:58, uma tentativa/POST por CNPJ, sem retry;
  custo externoR$0 por ato. Gate fechado. Brasil Salomão negativo, controleEF2E.FA5E.9D15.0F61,
  emissão13:26:04,6786bytes,6,86s; SHA256`8bc2395392ff95e3b9e8031a49d88372e1ff995ca781f9a376df1cd34a492bab`.
- Própria negativa,5F50.72A8.9D15.2A10,13:26:11,6784bytes,13,65s incluindo espera;
  SHA256`ad5b9ce30f8f59d584e6ca0497b3d61ba6c5929d6be4d4a6fce992804608bc98`.
- CNPJs dos PDFs conferidos, sem nomes/razão social impressos; escopo SEFAZ/PGE-SATE,
  prazo literal60dias, validade calculada01/01/2027, ressalvas de licitação/cartão preservadas.
- Eventos13:25:58.975→13:26:05.729 e13:26:05.729→13:26:12.558 provam execução sem
  sobreposição de6754ms/6829ms no mesmo nó; cada pedido usa Chrome/perfil descartável.
  `esperouMs=0` mede espera após mutex da conta, **não** espera total do segundo pedido.
- Amostra2/concorrência1; não homologar volume sustentado nem concorrência agregada de RPAs.
  PDF terceiro real virou fixture de teste; bytes trocados entre CNPJs são recusados.
- Planos, logs, eventos e originais em`assets-privados/sefaz-estaduais-reuso-20261102/`.
  Proteção durável por UUID preparada/testada, não presente na release que executou esta amostra.

## 02/11/2026 — manutenção13:42 e guardas verificados sem emissão

- Release50ae8e6a-dd400a8b6df1, snapshot/manifesto conferidos; somente atendente estadual
  reiniciado, Chromes/perfis preservados. Gates AP/SP/PE/PB e demais novos fechados.
- Reserva por pedido e guardasPE implantados; replay e conflito recusados na infraestrutura
  para documento sintético rejeitado localmente por SP, sem visitar origem ou gerar documento.
  Recriação do registro em outro processo conservou recusa. Não generalizar isso a dedup de
  negócio com UUIDs novos; nem a ensaio de volume/concorrência entre processos RPA.
- SondaPE corrigida implantada, mas pontePE aguarda Permitir: solicitação voltou sem
  conexão confirmada/causa preservada, sem retry. Timeout/recusa são hipóteses; não há prova
  de expiração gov.br.
  SP reconectou tecnicamente; login humano/terceiro ainda pendentes. Nenhuma nova emissão.
- 54 testes Node e29 PHP/200asserções passaram, incluindo seis tarefas na fila real local com
  uma falha e isolamento de dois alvosSP em abas/arquivos distintos. São testes sem origem.
- Provas privadas: pre/pos-manutencao.json, manifestos e monitor-passivo-parcial.jsonl em
  `assets-privados/sefaz-estaduais-reuso-20261102/`.

## 02/11/2026 — observação passiva concluída14:02:23

- Sete amostras entre13:32:22 e14:02:23,1800,656s, zero navegação/emissão/renovação.
  ConexãoSP presente em todas; PE alternou conectado/aguardando consentimento/aguardando humano.
- Não prova autenticação de servidor/TTL ou reuso emissor. Ensaio limitado encerrado, supervisor
  ativo; não existe novo canário funcional24/7 homologado nesta rodada. CustoR$0, gates intactos.
- Originais de amostras/resultado e manifesto final em
  `assets-privados/sefaz-estaduais-reuso-20261102/`. Aguardando IP celular para VNC restrito;
  nenhuma nova tentativa CDP ou QR iniciada em loop para prolongar sessão.

## 02/11/2026,21h — CADDI em conta comum isolada,uma emissão real

Autorização ampla vigente e plano concreto anunciado: própriaOficialData/F D D,
CNPJ63.112.970/0001-07,uma operaçãoAP,R$0 externo,sem solver/proxy/fallback pago/retry.
Conta semadmin em banco temporário/KernelHTTP/fila database privados, provider/origem
reais; não é entradaHTTPS públicaCADDI. Protocolo local**9000000000003**,
controle**7103.2BA3.9EB8.811F**,**6786bytes**,SHA256
`ef5250cb1a55032d45ac696371fa207c158480bb984c2965deb2f9d64c1bc8ac`. Original/texto/visual/identidade conferidos.

Orçamento200/R$0,30,débitoR$0,30 no aceite202,acompanhamento202 antes do worker e200
ao concluir,download200. Saldo/cota/financeiro fictícios em banco exclusivo; produção
não alterada. Outro dono404 para protocolo/documento;escopo legado errado403 em teste
local de todas asUFs e também na rodada realMG/AP/PB. Tokens temporários revogados.
CNPJ completo, escopoSEFAZ/PGE/SATE, prazo60dias/validade calculada01/01/2027 e ressalvas de licitação/cartãoCNPJ conferidos. Conferidor adaptado aCNPJ/CPF; recuperação só porGET do mesmo protocolo. Payload passa a informar validade calculada/escopo/situação por teste local, sem novo ato para isso.

Replay202 manteve protocolo e conflito422 não criou outro ato; reserva durável preservada.
Provas:`assets-privados/sefaz-estaduais-caddi-20261102/rodada-conferida/ap/`.

Carga local separada,zeroChrome/redeexterna:100intenções/200requests porUF,90sucessos
locais/10falhas injetadas,pico1;100replays simultâneos+100após recriar+100conflitos
recusados. Leitura de reserva durante gravação falha fechada, sem executar de novo. API
local20intenções em4ondas de5,sexta429/sem débito,arquivos/downloads;relógio virtual
respeitou60requisições/min/token. Não prova100emissões reais ou capacidade sustentada.

RestriçãoMG/RS é resultado cobrado semPDF no teste do canal; falha técnica das quatroUFs
estorna e não cria repetição/pendência emissora. ContratoCADDI precisa distinguir esses
desfechos antes de cobrar por documento. Gate/oferta vigente preservados,nenhuma liberação
pública por esta homologação;abertura conjunta continua pendente.

- 09/12/2026, ~08h — Emissão pelo caminho completo do sistema (provider, CNPJ da casa) logo após a
  abertura (#308): a 1ª tentativa ficou 52 s e falhou sem motivo (exceção dentro do robô; a reserva ficou
  `RESERVADO`); rodando o robô à parte emitiu em 16 s, e a 2ª pelo provider saiu negativa (válida até
  07/02/2027). R$ 0.
