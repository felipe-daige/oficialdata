---
status: em-andamento
atualizado: 2026-12-08
owner: OficialData
tags: [provedor, origem, sefaz-pb, cnd-estadual, atf]
---

# SEFAZ-PB: ATF próprio, gate aberto em 08/12/2026

> **08/12/2026: gate ABERTO por ordem do Felipe** (tela e `cnd-estadual-pb`), com a InfoSimples
> sem saldo desde 02/12. A trava dos dois CNPJs do piloto saiu das três camadas (fonte, provider e
> robô); qualquer CNPJ numérico segue para o atendente `rpa:3019`. O parser só aceita negativa do
> PRÓPRIO alvo: positiva, contribuinte cadastrado na UF ou formulário novo viram `retry`, sem
> veredito e com estorno. Os outros desfechos e a capacidade sustentada seguem sem medição.
> Implantação depois do merge: release nova, restart só da unit da UF, `.env` e `config:cache`.

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato de navegação medido e requisitos ainda por validar.
- [Catálogo operacional](catalogo-operacional.md): chave comercial e executor atual.
- [Smokes](smokes.md): ledger de navegação e futuras operações autorizadas.

## Estado atual

Chromium153 real no RPA existente alcançou o formulário público **como visitante**, sem
login SER, e emitiu dois originais REGULAR para os alvos autorizados. Provider/fonte/resolver,
parser, cliente RPA, rota estadual e testes implantados em processo exclusivo na porta3019.
**E2E Laravel e fila real concluídos**, inclusive para o terceiro autorizado; API em manutenção
também atravessou worker database e downloadHTTPS. Gate fechado; não abrir com base nos PDFs.

Gate fechado;
chave `cnd_estadual`, preço, cota, ausência de fallback pago e abertura conjunta preservados.

O iframe publicado na página institucional de cidadão aponta para
`https://www4.sefaz.pb.gov.br/atf/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060&idSERVirtual=S&h=https://www.sefaz.pb.gov.br/ser/servirtual/credenciamento/info`.
A página de empresa publica `DIA_061`, cujo app/requisito de autenticação ainda não
foi homologado nesta rodada. SondaHTTP adicional17:30BRT encontrou shell200 para
`DIAf_EmitirCertidaoDebitoIntranet.do` e retorno200 em `TratamentoErro.jsp`, sem formulário.
Não inferir login necessário pela sondaHTTP isolada. Não adivinhar esse contrato nem equiparar cidadão a CPF exclusivo:
o `DIA_060` oferece **IE/CNPJ/CPF**.

## Originais e contrato de documento medidos — 02/11

**Conta integradora comum21h04:** um ato próprio63112970000107,R$0 externo,
KernelHTTP privado → fila database/worker real →3019 → arquivo/download200.
Controle**CDEE.3526.9EB9.0002**,5795bytes,SHA256
`a7db7a66f4cfb38989a0cd3fa1a5f05ca0bf4b8ce03819ecfac515298e2ed2c8`.
SituaçãoREGULAR/CNPJ/semIEativa/escopo/prazo60dias/ressalvas conferidos no texto e visual.
Conta semadmin em banco exclusivo: orçamento/débitoR$0,30 em saldo fictício; outra conta404,
escopo legado errado403, replay202/mesmo protocolo, conflito422. Tokens revogados. Conferidor
ajustado aCNPJ/CPF e download pelo mesmo protocolo, sem novo ato. Sem abertura públicaCADDI
ou mudança de financeiro/planos/gates. Provas:`assets-privados/sefaz-estaduais-caddi-20261102/`.

Carga **local**:100intenções/200requests,90retornos locais/10falhas injetadas,pico1;
100duplicatas simultâneas/100replays após recriar/100conflitos bloqueados. API local:
20intenções em4ondas de5;sexta429/sem débito e cobrança/arquivo/download conferidos.
Não mede100atos reais ou capacidade de origem/navegador/semáforo agregado. Somente os dois
CNPJs autorizados e o desfechoREGULAR semIEativa permanecem no contrato. Log02/11,21h:
prova funcional de conta comum privada e carga local concluídas, canal público/contaCADDI,
outros desfechos e capacidade agregada pendentes,gate fechado.

### Implantação e prova funcional — 18h57–19h18

`oficialdata-sefaz-pb.service` exclusivo, `RPA_ESTADUAIS_UFS=PB`, porta3019 só na rede Docker,
`RPA_SEFAZ_PB_BASE_URL=http://rpa:3019`, estado em`/estado/sefaz-pb/atendente`.
Release final`ff588c6b-ec61fc992217`, manifestoSHA256 conferido. Nenhum import/conectorSP/PE
na instânciaPB; rotaSP nela responde404. Atendente3018 e Chromes humanos permaneceram com
mesmos PIDs/inícios e conexões. PB reiniciado isoladamente para provar reserva durável.

| Laravel → RPA → ComprovanteArquivador | Original | Bytes | Tempo total | SHA256 |
|---|---|---|---|---|
| Própria63.112.970/0001-07 |9468.C720.9E46.4E36|5797|9,357s|`a13ffc41cd26d7a36d760a02b6b3c113cd44b7429a82e05156e8c9385382af34`|
| Brasil Salomão44.230.464/0001-60 |45BD.5069.9E46.6BAA|5796|17,411s incluindo fila|`8adcb3abd0aada16b6bd32e999a2f96a334523f6bb34ea6ed9a76b38982d400e`|
| API própria, lote1069 |833A.74DC.9E51.5F33|5797|worker e download conferidos|`704206fde10361890b8f4a108a5bc63f75bc823a4357b86930b0024a099986bb`|

Pedidos próprios/terceiro chegaram juntos18:59:21. Fila executou9,307s e8,072s, sem
sobreposição; `esperouMs=0` do logger não inclui espera no mutex da mesma conta. Cada pedido
abriu Chrome/perfil descartável, fezumPOST e entregou bytes/CNPJ/código distintos. Replay de
ambos, conflito de CNPJ no mesmoUUID e replay após restartPB recusados antes da fila, sem
novos atos. Isso prova esta fila de dois, não volume sustentado ou semáforo agregado de outros
processos RPA. Custo externoR$0 por emissão; sem captcha humano nas amostras.

API: orçamento/aceite pelo KernelHTTP de produção em processo de manutenção; worker database
real consumiu fila exclusiva, sem mock de origem. Acompanhamento/download/replay passaram
pela entradaHTTPS; PDF preservou hash/identidade, replay202 mesmo protocolo, conflito422 e
zero novos jobs. Saldo preservado, uma unidade da cota consumida. Tokens temporários revogados.
Não é homologação de clienteCADDI nem abertura comercial. [Contrato API](../../plataforma/api/README.md#cnd-estadual-própria-em-manutenção--02112026).

Lote1068 foi recusado antes da filaRPA: UUIDv5 do Laravel incompatível com validadorv4.
Zero POST naSEFAZ e cota devolvida. Contrato corrigido/testado para v4/v5 e aplicado só emPB;
1069 é novo intento explícito. PilotoCLIroot criou diretório mensal privado sem acesso web:
propriedade dos arquivos/diretório da rodada corrigida parawww-data, sem mudar bytes.
Próximos pilotos devem usar`docker exec -u www-data`. Provas separadas em
`assets-privados/sefaz-estaduais-pb-api-20261102/`.

| Alvo autorizado | Código | Tempo observado | SHA256 |
|---|---|---|---|
| OficialData63.112.970/0001-07 |5F2A.1F69.9DEA.35DA|9,636s desde abrir Chrome,CLI|`6f23ad92da1742243e427b26943ea7513934ff0dbba530ce5647345c4142a450`|
| Brasil Salomão44.230.464/0001-60 |CC63.BC44.9DEE.118F|10,544s,adapter real|`b037b37919a49909015a70b47f83b9458f6da8806c5dba7a8e708e0d4f2002f1`|

Um clique e um POST ATF por alvo/R$0; reCAPTCHA nativo concluiu sem desafio humano nas duas
amostras. Isso não garante ausência de desafio futuro. Captura anterior ao visualizador,
assinaturaPDF/hash/CNPJ/texto/visual conferidos. Não há razão social impressa: identidade do
PDF é CNPJ completo; vínculo esperado do terceiro vem do comprovante local autorizado.

Título **CERTIDÃO**, situação literal **REGULAR**, débitos fiscais administrativos
**definitivamente constituídos e inscritos em Dívida Ativa**, sem inscrição ativa; exclui
exigibilidade suspensa e preserva cobrança futura. Prazo literal60dias, validade calculada
01/01/2027; não inventar data explícita. Restrição de licitação é condicional a requerente
na PB e objetos descritos, com ressalva para transporte urbano metropolitano. Exige apresentação
conjunta do cartão CPF/CNPJ. Não herdar texto/escopo de AP ou PE.

Parser preserva `situacao_origem=REGULAR`, classifica apenas esse contrato como negativa no
bloco existente e rejeita escopo/prazo/alvo/ressalva desconhecidos. Hash/bytes originais mantidos;
normalização usa a frase específica, sem “nada consta na Receita Estadual”. Fonte não idempotente,
fora do registry, gate comentado, dois CNPJs expressamente autorizados. Outros alvos/IE/CPF,
positiva/restrição/processamento e validade pública ainda pendentes.

## Contrato parcial medido em 02/11

Frame `/atf/dia/DIAf_EmitirCertidaoDebito.do`, HTTP200, charset ISO-8859-1,
form POST para o mesmo caminho, **target vazio**. Campos: `hidAcao`, `hidHistorico`,
`hidLimpar`, **`hidMostrarCamposCPF`**, `rdbTpDocumento` (`1` IE, `2` CNPJ, `3` CPF),
`edtNrDocumento`, `g-recaptcha-response` e botão submit sem nome. Nenhum alvo preenchido.
Há reCAPTCHA e botão com callback `onSubmit`; a definição nativa valida e chama `form.submit()`.
Não invocar esse callback diretamente nem preencher token. Valores de captcha não são lidos.
CPF possui lógica de RG/órgão/UF; sua obrigatoriedade efetiva não foi homologada.

Isso difere do AP: target, campo adicional, captcha e callback próprios. A sonda independente
em `docker/rpa/src/sefaz-pb/` recusa o contrato AP, bloqueia todos os POSTs e apenas descreve
a estrutura pública. A primeira navegação levou6,611s incluindo espera deliberada de3s;
a sonda versionada posterior mediu **2,846s**, zero POST. Não são tempos de emissão.
O contador visível iniciou próximo de15min; é prazo anunciado na tela, não expiração medida.

A [Carta de Serviços](https://cartaservico.sefaz.pb.gov.br/saibamais.php?id=91)
publica gratuidade e atendimento online24h. Isso é requisito publicado, não disponibilidade
ou custo de emissão já demonstrados. O formulário orienta serviço distinto para opção ao
Simples Nacional; preservar essa distinção no futuro documento.

## Próximo ato e dependências

Próxima etapa: ampliar desfechos/identificadores autorizados, medir capacidade sustentada e
validar a abertura conjunta. RotaHTTP/baseURL/UUID/token/E2E já foram conferidos. Não refazer
emissões para sustentar sessão. A instânciaPB preservou a conexãoPE existente.
O detector de desafio considera framesATF
aninhados; o request de captcha não é contado como emissão. Nunca transplantar o contratoAP.

Na descoberta inicial não se testou clique; os dois atos posteriores passaram pelo reCAPTCHA
nativo sem desafio humano observado. Nenhuma barreira humana obrigatória foi demonstrada. Presença de reCAPTCHA
não prova necessidade de solver, intervenção humana ou inviabilidade. Se o clique apresentar
desafio, pedir resolução humana específica no VNC mantendo esse formulário; não usar serviço pago.
Resposta/PDF/identidade/escopo/prazo e E2E implantado medidos acima; validação pública,
volume e demais desfechos continuam pendentes.

## Testes

Preparação anterior:198testesPHP/869asserções e60Node. Validação final desta implantação:
94testesPHP/1117asserções em banco exclusivo e62Node,zero falhas/cancelamentos;Pint12arquivos.
Inclui parser dos dois originais, troca de CNPJ, escopo/prazo/ressalvas alterados, HTML/hash
inválido, gate/preço/UF, job sem retry e reserva durávelPB antes de fila. Dry-run ArtisanPB
resolveu a própria fonte sem enviar pedido. PilotoPE reproduziu proteçãoSPA/contexto novo
com doisPOSTs interceptados e zero rede externa. Testes não equivalem à implantaçãoPB.

## Sessão, capacidade e monitoramento

Sem login persistente noDIA_060: Chrome/perfil descartável por pedido. Portanto TTL humano e
reuso de sessão não se aplicam ao desenho atual. Dois pedidos concorrentes foram serializados
na filaPB real; sem carga sustentada ou concorrência agregada. Reserva durável recusa replay;
job conserva UUIDv5 por lote/alvo/provider, sem garantir dedup de intenções novas/UUIDs novos.
Sem monitor funcionalPB ativo: sonda GET existe, mas não foi agendada. Dependência humana
atual: nenhuma nestes dois atos; captcha interativo futuro deve ser resolvido no fluxo oficial,
sem solver pago/retry. CLI manual conserva desafio até10min; adapter automático para sem
repetir e encerra seu Chrome, exigindo diagnóstico/ato humano coordenado em caso de desafio.

## Validação e log

- [x] Formulário visitante e códigos publicados identificados, com Chromium real e zero POST.
- [x] Sonda independente e dois testes de contrato, inclusive rejeição de semântica AP.
- [x] Clique nativo limitado e dois originais com identidade/escopo medidos; provider/integração/testes preparados.
- [x] Implantação HTTP/baseURL/E2E Laravel, fila/isolamento/replay real e dois alvos autorizados, sem reiniciar perfis humanos.
- [ ] Demais contratos, capacidade/disponibilidade sustentadas e abertura conjunta após homologação.

- 2026-11-02 — `DIA_060` visitante medido; reCAPTCHA observado sem concluir barreira humana.
  Sonda somente GET em2,846s; nenhum documento/solver/gate ou chamada paga.

- 2026-11-02 — Dois originaisREGULAR/R$0 porumPOST nativo cada;sem desafio humano nestas
  amostras. Provider/fonte/resolvers/parser/rota/testes preparados,sem implantaçãoPB ou gate.
- 2026-11-02 — PB exclusivo3019 implantado; dois E2E em fila e API1069 com downloadHTTPS,
  identidades/hash/replay conferidos. UUIDv5 corrigido após recusa sem emissão1068; gates fechados.
