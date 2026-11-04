---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-al, cnd-estadual, piloto]
---

# SEFAZ-AL — negativa original e entrega privada; orquestração integrada pendente

[Origens](../origens.md) · [Matriz estadual](../sefaz-estaduais/portais-uf.md)

## Documentos neste diretório

- Este README: contrato nativo, provas e limites de integração.
- [Catálogo operacional](catalogo-operacional.md): chave e executores.
- [Smokes](smokes.md): ledger de atos, solver, custos observados e recuperação.

## Contrato medido em Chromium

Entrada pública `https://contribuinte.sefaz.al.gov.br/certidao/#/emitir-certidao`, Angular,
versão exibida1.0.5.202606261720. O shell transitório sem campos não é contrato ausente:
aguardar `#inscricao` e a inicialização do `mat-select#tipoInscricao`. CNPJ, CPF e CACEAL;
CNPJ medido no seletor nativo, inscrição formatada e desmascarada pelo próprio componente.
Não usar somente `button[type=submit]`: o botão tem propriedade submit por padrão, sem
atributoHTML; `button.action-button` medido. Uma preparação perdeu clique na transição
Angular e outra tentou proteger botão inexistente; ambas pararam antes do desafio/validação/
emissão. Não são recusas da SEFAZ. Scripts/chunks públicos originais preservados privadamente.

O componente consulta a sitekey porGET `sfz-certidao-api/api/public/hcaptcha-site-key`;
hCaptcha é um desafio visual separado. Seu callback faz **POST `validaHcaptcha` com o token
opaco**, antes de habilitar Emitir. O diálogo de visualização executa **POST `emitirCertidao`**,
JSON exato `{numeroDocumento:"63112970000107",tipoDocumento:"CNPJ"}`. As URLs relativas
resolvem em `/certidao/sfz-certidao-api/api/public/...`. A resposta emissora200 é JSON com
`conteudo` base64 do PDF (ou PDF se o contrato mudar, sempre conferir os bytes); não é HTML
impresso. O viewer é posterior à captura da resposta. `reimprimirCertidao.pdf` porGET aparece
noJS, mas não foi testado: não usar como recuperação presumida. Rotas privadas de positiva/
extrato ficam bloqueadas no piloto; não entrar com credencial por hipótese de necessidade.

`docker/rpa/src/sefaz-al/medicao.mjs` separa reserva de desafio, no máximo1 validação e1
POST emissor, valida alvo/corpo, guarda headers/cookies/contexto cifrados e aborta duplicatas.
A reserva é anterior ao callback nativo; uma falha de persistência impede transmitir.
`recuperacao.mjs` recupera somente bytes do retorno cifrado e confere vínculo/identidade do
pedido, sem rede/solver; o PDF recuperado ainda exige parser de identidade/escopo/datas.

## Emissão real e automatização do desafio

03/11 às23:34:40, própria63.112.970/0001-07: **56AC-A0C2-B761-49C4**, negativa original
7373bytes, emitida03/11/2026 e válida até02/01/2027. SHA256
`c73b3f9a3f06601250e1f0533096943ee4fc6496190a17f550113f97e678ca8b`.
CNPJ exato; Nome/Contribuinte vazio no original (não preencher por inferência). Escopo literal:
registros da SEFAZ, débitos tributários e obrigações acessórias, todos os estabelecimentos.
Não ampliar para dívida ativa/PGE. Texto e inspeção visual do original conferidos.

O primeiro acionamento nativo abriu desafio visual, zero validações/emissões. Solicitado
VNC dedicado noCJF/display96; o usuário preferiu automatizar. Acesso temporário restrito ao
IP autorizado foi encerrado, sem usar perfisSP/PE. **Autorização específica**: até2 tarefas
2Captcha CoordinatesTask/GridTask, somente imagem/instrução, sem documento/cookies/token,
sem recarga/proxy/solver alternativo, no máximo1 validação/1 emissão. As duas rodadas
CoordinatesTask foram resolvidas na mesma aba, com callbacks nativos: tarefa84318918306 e
84318921653, custo real retornado **US$0,006 cada / US$0,012 total**. Nenhum token comprado
ou copiado de outra sessão. Não converter esse custo para reais sem câmbio observado.
A autorização limitada foi consumida; não criar novas tarefas pagas automaticamente.

Uma validação200 e uma emissão200, sem clique ou resolução humana do captcha. Isso demonstra
viabilidade da amostra automática, não frequência de desafio, taxa de acerto ou escala.
`captcha.mjs` deixa o passo de classificação reutilizável, com limite2, persistência pré-gasto,
detecção grade/canvas, custo retornado e interrupção em recusa/limite; testes locais com
classificador simulado, sem novas tarefas pagas. A credencial do solver ficou só na memória,
sem argv/arquivo/log, e os recortes não incluem CNPJ ou dados de sessão.

O metadado inicial do coletor dizia `solver_pago=false/custo_reais=0`, pois foi preparado
para resolução humana e depois recebeu a classificação autorizada. **Não usar esses campos
como custo final**: o ledger e `solver-resultado.json` são a prova do gasto realUS$0,012.
A chave da cifragem do coletor piloto usa o namespace compartilhado já existente`sefaz-ce-contexto-v1`;
não interpretar o nome da chave como origemCE nem perder esse detalhe na recuperação.

## Provider, API e recuperação — alcance exato

`SefazAlCertidaoProvider`, `CertidaoAlDocumento`, `CndEstadualDiretaAlFonte`, resolver/config/
RpaClient e `SefazAl/RecuperarDocumentoApi` implementados, gate novo fechado/URLglobal vazia.
Mesmo produto/chave`cnd_estadual`, comPJ própria medida apenas. O contrato do documento foi
comparado sem chamadas pagas:2eventos200 do slug`sefaz/al/certidao-debitos`,86PDFs estaduais
examinados,3originaisAL encontrados, todos aceitos pelo mesmo parser/escopo;2vinculados aos
resultados dos eventosInfoSimples. Catálogo público aponta a mesma entrada:
[InfoSimplesAL](https://infosimples.com/consultas/sefaz-al-certidao-debitos/).
Equivalência comprovada da família negativa, sem afirmar cobertura de outros desfechos.

**ProtocoloAPI privado9900000000006**, conta comum9950000000001: orçamento200/aceite202/fila1.
O ato original antecedeu o protocolo. A entrega foi validada por **reuso explícito** do PDF
real emRPA→provider→arquivo privado→download. Primeiro job falhou por nome incorreto do
método; correção do método/UUID do piloto e propriedade dos arquivos preservou os registros
anteriores. Tentativas de recuperação sem arquivo legível/serviço correto também preservadas,
sem repetir solver ou emissão. Recuperação final23h43: status/download200,7373bytes e hash
idênticos, outra conta404/status ePDF, conflito422, replay mantém protocolo/ledger, jobs0,
tokens0. A recuperação real do retorno cifrado também foi executada em outro processo,
mesmo hash e outro alvo recusado, sem rede àorigem. Nunca chamar isso de nova emissão pelojob.

**Bloqueio concreto:** conectar, num único pedido API, a reserva, a sessão RPA, a classificação
pelo serviço existente, validação/emissão nativas e arquivamento. As peças e os passos foram
medidos, mas o piloto ainda usou um processo auxiliar de classificação e a entregaAPI foi
reuso posterior. `entrega.mjs` só lê intenções/arquivos vinculados e retorna manutenção quando
ausentes; não finge que emite. Nenhum atendenteAL emissor permanente foi aberto. Um próximo
ato pago exigirá novo limite específico; não usar emissões repetidas para preencher matriz.

- [x] Formulário/scripts/desafio e captura/checkpoint antes do ato medidos.
- [x] Uma emissão original própria automática e recuperação cifrada conferidas.
- [x] Provider/API/arquivo privado/download por reuso real do documento.
- [ ] Orquestração integrada em um novo pedidoAPI, terceiro/outros desfechos e escala.
- [ ] Monitor funcionalAL e decisão conjunta de abertura.

Log03/11,23h50 — AL avançou deSPA a original, resolução automática limitada/US$0,012,
equivalência negativa e entregaAPI por recuperação; integração emissora num único job permanece
explícita. PerfisSP/PE/AM/MS preservados, gates fechados, sem fallback pago ou alteração comercial.
