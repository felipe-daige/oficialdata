---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, origem, sefaz-pb, cnd-estadual, atf]
---

# SEFAZ-PB — ATF em descoberta

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato de navegação medido e requisitos ainda por validar.
- [Catálogo operacional](catalogo-operacional.md): chave comercial e executor atual.
- [Smokes](smokes.md): ledger de navegação e futuras operações autorizadas.

## Estado atual

Chromium153 real no RPA existente alcançou o formulário público **como visitante**, sem
login SER, e emitiu dois originais REGULAR para os alvos autorizados. Provider/fonte/resolver,
parser, cliente RPA, rota estadual e testes preparados. **Rota PB ainda não implantada**, baseURL
vazia e gate fechado; sem E2E Laravel contra serviço PB nesta rodada. A nova release deverá
preservar as sessões SP/PE e seguir a manutenção estadual. Não abrir gate com base nos PDFs.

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

Próxima etapa: aplicar a rotaHTTP preparada na manutenção do atendente, confirmar UUID/token,
baseURL e gates; depois planejar uma operação E2E Laravel explícita, sem refazer emissões para
sustentar sessão. A conexãoPE existente precisa ser preservada ou reconectada com Permitir
humano, se a manutenção realmente a interromper. O detector de desafio considera framesATF
aninhados; o request de captcha não é contado como emissão. Nunca transplantar o contratoAP.

Na descoberta inicial não se testou clique; os dois atos posteriores passaram pelo reCAPTCHA
nativo sem desafio humano observado. Nenhuma barreira humana obrigatória foi demonstrada. Presença de reCAPTCHA
não prova necessidade de solver, intervenção humana ou inviabilidade. Se o clique apresentar
desafio, pedir resolução humana específica no VNC mantendo esse formulário; não usar serviço pago.
Resposta/PDF/identidade/escopo/prazo medidos acima; validação pública, E2E Laravel implantado,
volume e demais desfechos continuam pendentes.

## Testes

Regressão estadualPHP:198testes/869asserções; suíteNode60testes,zero falhas/cancelamentos.
Inclui parser dos dois originais, troca de CNPJ, escopo/prazo/ressalvas alterados, HTML/hash
inválido, gate/preço/UF, job sem retry e reserva durávelPB antes de fila. Dry-run ArtisanPB
resolveu a própria fonte sem enviar pedido. PilotoPE reproduziu proteçãoSPA/contexto novo
com doisPOSTs interceptados e zero rede externa. Testes não equivalem à implantaçãoPB.

## Sessão, capacidade e monitoramento

Sem login persistente noDIA_060: Chrome/perfil descartável por pedido. Portanto TTL humano e
reuso de sessão não se aplicam ao desenho atual. Dois atos **sequenciais**, ainda sem carga
sustentada/filaPB real ou concorrência agregada. Rota preparada usa fila e reserva durável de
pedido existentes; testes recusam replay antes da fila, sem garantir dedup de UUIDs novos.
Sem monitor funcionalPB ativo: sonda GET existe, mas não foi agendada. Dependência humana
atual: nenhuma nestes dois atos; captcha interativo futuro deve ser resolvido no fluxo oficial,
sem solver pago/retry. CLI manual conserva desafio até10min; adapter automático para sem
repetir e encerra seu Chrome, exigindo diagnóstico/ato humano coordenado em caso de desafio.

## Validação e log

- [x] Formulário visitante e códigos publicados identificados, com Chromium real e zero POST.
- [x] Sonda independente e dois testes de contrato, inclusive rejeição de semântica AP.
- [x] Clique nativo limitado e dois originais com identidade/escopo medidos; provider/integração/testes preparados.
- [ ] Implantação HTTP/baseURL/E2E Laravel e demais requisitos, sem reiniciar perfis humanos.
- [ ] Alvos autorizados, fila/isolamento/duplicidade e abertura conjunta após homologação.

- 2026-11-02 — `DIA_060` visitante medido; reCAPTCHA observado sem concluir barreira humana.
  Sonda somente GET em2,846s; nenhum documento/solver/gate ou chamada paga.

- 2026-11-02 — Dois originaisREGULAR/R$0 porumPOST nativo cada;sem desafio humano nestas
  amostras. Provider/fonte/resolvers/parser/rota/testes preparados,sem implantaçãoPB ou gate.
