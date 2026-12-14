---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, sefaz-pb]
---

# SEFAZ-PB — ledger append-only

[Contrato](README.md)

## 02/11/2026 — descoberta pública, zero emissão

- Páginas institucionais cidadão/empresa HTTP200; iframes identificam `DIA_060`/`DIA_061`.
- Chromium153.0.8010.36 no RPA existente, perfil descartável separado de SP/PE: função060
  abriu HTTP200 como visitante, IE/CNPJ/CPF, POST no `.do`, target vazio, reCAPTCHA e callback
  nativo. Primeira leitura13:24BRT/6,611s com3s deliberados; sonda versionada13:34:41/2,846s.
- Nenhum preenchimento/clique, token lido, POST, login humano, documento, solver, proxy pago
  ou chamada ao intermediário. ExternoR$0;2testes do contrato passaram, sem herdar AP.
- Contador15min observado, não TTL comprovado;24h/gratuidade publicados pela Carta de Serviços,
  sem transformar publicação em disponibilidade medida. Dependência humana ainda não demonstrada.
- Evidência privada `assets-privados/sefaz-estaduais-reuso-20261102/pb-contrato.json`,
  páginas públicas preservadas e `/estado/sefaz-estaduais/evidencias/pb-sonda-20261102/sonda.json`.
- Próximo: clique nativo limitado e captura do primeiro resultado; se houver desafio interativo,
  solicitar só sua resolução humana. Gate fechado, sem provider enquanto faltar contrato do PDF.

## 02/11/2026 — dois originais REGULAR, sem solver ou desafio humano

- Autorização geral UFs e dois alvos registrada; plano anterior a cada clique. Própria:
  marker/umclique nativo, único POST ATF,PDF emitido17:18:53,5796bytes,
  5F2A.1F69.9DEA.35DA,9,636s desde abrir Chrome/R$0;
  SHA256`6f23ad92da1742243e427b26943ea7513934ff0dbba530ce5647345c4142a450`.
- Brasil Salomão: adapter real em Chrome novo, um clique/POST,PDF17:23:06,
  CC63.BC44.9DEE.118F,10,544s/R$0,
  SHA256`b037b37919a49909015a70b47f83b9458f6da8806c5dba7a8e708e0d4f2002f1`.
- Nativo reCAPTCHA concluiu sem desafio humano nas duas amostras; requests do desafio
  separados doPOST ATF, sem ler/modificar token nem invocar callback. Não prometer que sempre passa.
- CNPJ completo e códigos distintos nos originais; sem razão social impressa. LiteralREGULAR,
  débitos administrativos definitivamente constituídos/dívida ativa,sem inscrição ativa;
  exclusões/ressalvas licitação-PB/transporte metropolitano/cartãoCPF-CNPJ preservadas.
- Prazo60dias, validade calculada01/01/2027. Originais+texto+hash+visual conferidos;
  nenhum outro desfecho/CPF/IE, volume sustentado, validação pública ou Laravel implantado provado.
- Provider/fonte/normalizer/resolvers/RpaClient/rotaPB preparados/testados; gatecomentado,
  URL vazia, fora doRegistry, sem fallback/retry. Implantação aguarda manutenção preservandoSP/PE.
- Evidências privadas`assets-privados/sefaz-estaduais-reuso-20261102/pb-ato01/`,`pb-terceiro/`;
  fixtures reais no órgão de testes. Sessão descartável por pedido,sem TTL humano a manter.
- SondaHTTP empresarial061: shell200 apontouIntranet.do,retorno200TratamentoErro.jsp,
  sem formulário. Não demonstra causa/login/inviabilidade; contratação empresarial ainda não medida.

## 02/11/2026 — verificação final sem nova emissão

- 198testesPHP/869asserções e60Node passaram (zero cancelados/falhas), incluindo fontes
  estaduais anteriores/cardmultiUF, parsers de terceirosSP/PE/PB, sem retry/fallback e rotaPB
  com reserva antes da fila. Corrida no teste de replay corrigida com barreira explícita;
  execução anterior com testes cancelados não foi tratada como aprovação.
- Detector PB verifica iframeATF aninhado sem ler tokens/framesGoogle; não homologa ausência
  de desafio futuro. Dry-run ArtisanPB mostrou fonte/params e não enviou pedido.
- Release ativa50ae8e6a-dd400a8b6df1 preservada; novas peçasPB/diagnósticoPE aguardam
  manutenção. URLPB vazia e gate fechado. Nenhum reboot/restartChrome/container nesta etapa.
- Manifesto final e verificações em`assets-privados/sefaz-estaduais-reuso-20261102/`.

## 02/11/2026 — implantação PB exclusiva e prova funcional real

- AtendentePB3019/URL implantados em manutenção; releasefinal`ff588c6b-ec61fc992217`,
  manifesto conferido.3018 e Chromes1943430/2193895/inícios/conexões preservados.
- Duas chegadas18:59:21, fila serial9,307/8,072s, umPOST por alvo e perfis descartáveis:
  própria9468.C720.9E46.4E36,5797bytes,9,357s total,R$0,
  SHA256`a13ffc41cd26d7a36d760a02b6b3c113cd44b7429a82e05156e8c9385382af34`;
  Brasil Salomão45BD.5069.9E46.6BAA,5796bytes,17,411s incluindo fila,R$0,
  SHA256`8adcb3abd0aada16b6bd32e999a2f96a334523f6bb34ea6ed9a76b38982d400e`.
  Originais arquivados viaComprovanteArquivador;CNPJ/hash/texto/visual/escopo/ressalvas conferidos.
- Replay de ambos/conflito de alvo/replay após restart somentePB recusados sem novos atos.
  Duas chegadas não homologam volume sustentado ou concorrência entre outros processos RPA.
- API1068 recusada antes de reserva/filaRPA porUUIDv5 incompatível;zeroPOST/cota devolvida.
  Contrato corrigido para v4/v5 apenasPB. Novo intentoAPI1069: umPOST próprio,REGULAR
  833A.74DC.9E51.5F33,5797bytes,R$0 externo/uma unidade da cota,
  SHA256`704206fde10361890b8f4a108a5bc63f75bc823a4357b86930b0024a099986bb`.
  Worker database real em fila de manutenção;acompanhamento/downloadHTTPS200 com bytes
  originais, replay202/protocolo1069,conflito422,zero novos jobs/atos. Tokens revogados.
- PilotoCLIroot deixou diretório privado sem acesso web;propriedade dos arquivos/diretório
  da rodada corrigida parawww-data,sem alterar bytes. Futuro piloto deve usar-uwww-data.
- Nenhuma intervenção humana/captcha nas emissões desta rodada; não garante desafio futuro.
  Supervisor técnico ativo,sem monitor funcionalPB agendado/SLA. Gates fechados. Provas:
  `assets-privados/sefaz-estaduais-pb-api-20261102/`. Não homologaCADDI nem todas asUFs.

- Atualização19:31 —3018 recebeuUUIDv4/v5 e diagnósticoPE na release`ff588c6b-ec61fc992217`;
  mesmos Chromes/PIDs/inícios,SP reconectado,PE conectado apósPermitir humano e formulário
  reconhecido sem emissão. WorkerAPI ocioso recarregado,sem afetar outros workers ou RPAs.

## 02/11/2026,21h — CADDI em conta comum isolada,uma emissão real

Autorização ampla vigente e plano concreto anunciado: própriaOficialData/F D D,
CNPJ63.112.970/0001-07,uma operaçãoPB,R$0 externo,sem solver/proxy/fallback pago/retry.
Conta semadmin em banco temporário/KernelHTTP/fila database privados, provider/origem
reais; não é entradaHTTPS públicaCADDI. Protocolo local**9000000000004**,
controle**CDEE.3526.9EB9.0002**,**5795bytes**,SHA256
`a7db7a66f4cfb38989a0cd3fa1a5f05ca0bf4b8ce03819ecfac515298e2ed2c8`. Original/texto/visual/identidade conferidos.

Orçamento200/R$0,30,débitoR$0,30 no aceite202,acompanhamento202 antes do worker e200
ao concluir,download200. Saldo/cota/financeiro fictícios em banco exclusivo; produção
não alterada. Outro dono404 para protocolo/documento;escopo legado errado403 em teste
local de todas asUFs e também na rodada realMG/AP/PB. Tokens temporários revogados.
CNPJ completo,REGULAR/semIEativa, débitos administrativos definitivos+dívida ativa, prazo60dias/validade calculada01/01/2027 e ressalvas de licitação/cartãoCNPJ conferidos. Conferidor adaptado aCNPJ/CPF; recuperação porGET do mesmo protocolo, sem outro ato.

Replay202 manteve protocolo e conflito422 não criou outro ato; reserva durável preservada.
Provas:`assets-privados/sefaz-estaduais-caddi-20261102/rodada-conferida/pb/`.

Carga local separada,zeroChrome/redeexterna:100intenções/200requests porUF,90sucessos
locais/10falhas injetadas,pico1;100replays simultâneos+100após recriar+100conflitos
recusados. Leitura de reserva durante gravação falha fechada, sem executar de novo. API
local20intenções em4ondas de5,sexta429/sem débito,arquivos/downloads;relógio virtual
respeitou60requisições/min/token. Não prova100emissões reais ou capacidade sustentada.

RestriçãoMG/RS é resultado cobrado semPDF no teste do canal; falha técnica das quatroUFs
estorna e não cria repetição/pendência emissora. ContratoCADDI precisa distinguir esses
desfechos antes de cobrar por documento. Gate/oferta vigente preservados,nenhuma liberação
pública por esta homologação;abertura conjunta continua pendente.

- 09/12/2026, ~08h — Emissão pelo caminho completo (provider, CNPJ da casa) logo após a abertura (#308),
  release `16d4fcf8-b59bb7095212`: negativa em 9 s, válida até 07/02/2027. R$ 0.
