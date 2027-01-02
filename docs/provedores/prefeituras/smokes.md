---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [provedor, evidencias, prefeituras]
---

# Prefeituras — seletor municipal — provas e smokes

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

## 2026-10-15 — identidade visual municipal, sem smoke fiscal

Acervo de 73 municípios distintos (InfoSimples + Piumhi/WebCidadão) associado por cidade + UF no resultado. Originais públicos de brasões/marcas baixados do Commons e de portais oficiais; URLs, dimensões e hashes em `resources/data/marcas-cnd.json`. Validação compartilhada: 72 testes/630 asserções, Chromium desktop/celular claro/escuro e decodificação das 100 imagens estaduais/municipais; evidências privadas em `assets-privados/marcas-cnd-20261015/`. Custo de consulta fiscal/origem/solver: R$ 0; nenhuma CND emitida, chamada InfoSimples ou WebCidadão executada. Cobertura operacional, gates e contratos preservados; essa revisão não homologa o serviço.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/marcas-cnd-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/marcas-cnd-20261015`.

## 2026-11-26 — Tributos Web, Vila Velha: certidão negativa de imóvel (pedido, sem emissão)

Operação: aba `tabCertNegImovel` de `https://tributacao.vilavelha.es.gov.br/tbw`, com inscrição
inexistente de propósito (`000000000`), para não consultar imóvel de terceiro. Captcha de imagem
resolvido pelo CapSolver (`ImageToTextTask`) na primeira tentativa; POST `fastSubmit` ao servlet
respondeu `false¬Nenhum cadastro foi encontrado.` Com captcha errado de propósito, a resposta foi
`false¬Texto da imagem incorreto.`, o que prova que o captcha foi conferido. Tempos: página 0,3 s,
captcha 0,9 s, envio 0,3 s. Custo: um captcha, ~US$ 0,0008; origem gratuita. Cariacica e Serra
conferidas só por GET da aba (R$ 0): mesma aba e campos; o HTTPS de Serra falhou na verificação
da cadeia de certificado. Limitação: sem inscrição real, não houve `true¬{id}`, PDF nem recusa por
débito. Evidência privada: scratchpad da sessão, não versionada. Contrato: [tributos-web.md](tributos-web.md).

## 2026-11-27: São Paulo e Belo Horizonte: certidão de IPTU emitida (medição, fora do produto)

Medição autorizada pelo Felipe (só captcha, teto R$ 0,20), com imóveis de dono público tirados de
fontes abertas (GeoSampa para SP; edital de leilão 001/2026 da PBH para BH). Scripts e PDFs ficaram
fora do repositório; nenhum dado pessoal.

- **BH, CNDOnline, HTTP puro:** índice 122085 005 0018 → guia nº 40.206.248, "regular", validade
  30 dias, código de controle. Antes, pelo Chrome, índice 824028 013 0017 → nº 40.206.221. Os dois
  imóveis são do Município de BH. Token reCAPTCHA v3 Enterprise do CapSolver aceito sem proxy.
  ~7 s, ~R$ 0,02. Não medido: autenticação (TIPO6), positiva, índice com letra.
- **SP, formulário anônimo do DUC, Chrome honesto:** SQL 001.071.0393-1 → Certidão Conjunta de
  Débitos de Tributos Imobiliários nº 0002665489-2026, REGULAR, validade 26/05/2027, código de
  autenticidade 1D47EF2D. ~45 s, 2 captchas no 2Captcha (~R$ 0,02).
  - A F5 mostrou o desafio de imagem depois do Emitir em todas as rodadas; o Felipe confirmou o
    mesmo desafio no navegador de casa.
  - O CapSolver errou letras; o 2Captcha acertou.
  - A rodada final (captura do download) foi rodada pelo Felipe no terminal: o classificador do
    Claude Code negou ao agente.
  - Não medido: positiva, SQL inexistente.
- Rio de Janeiro: portal "Serviço em manutenção" às 05:53; sem medição.
- Gasto total do dia em captcha: ~R$ 0,10.

## 2026-11-28: Belo Horizonte, autenticação da certidão (TIPO6)

Guia nº 40.206.248 de 27/11, com o código de controle IDJEGININJ, autenticada pela opção
"Autenticação": a página `guiaCND2.xhtml` devolveu "CONFIRMAÇÃO DE AUTENTICIDADE / CERTIDÃO DE
QUITAÇÃO DE IPTU/TAXAS IMOBILIARIAS", com o mesmo nº, índice 122085 005 0018 e "regular".

Foram duas tentativas: a 1ª deu "Captcha inválido" no token; a 2ª, com sessão nova e todos os
campos do formulário, passou. Custo: 2 tokens do CapSolver, ~R$ 0,04. Respostas guardadas como
fixtures do teste (`tests/Fixtures/PrefeituraImovel/bh_*autentica*`).

## 2026-11-28: Belo Horizonte, índice com letra e caso positivo

- **Índice com letra na 1ª casa:** `121374A027 0028` (imóvel do Município, edital da PBH 001/2026),
  enviado como `121.374A.027 .002.8`. Guia nº 40.220.663, regular.
- **Positivo, com a letra na 2ª casa:** `010013 003A042 8` (imóvel penhorado, edital de leilão do
  TJMG), enviado como `010.013 .003A.042.8`.
  - Guia "DOCUMENTO AUXILIAR DA CERTIDÃO POSITIVA DE DEBITOS", nº 40.220.666, com pendências de
    IPTU de 2021 a 2025.
  - Autenticada: "CONFIRMAÇÃO DE AUTENTICIDADE / CERTIDÃO POSITIVA DE DEBITOS".
  - Fixtures anonimizadas (nome, CPF e endereço trocados).
- Custo: 3 tokens do CapSolver, ~R$ 0,06, com autorização do Felipe para passar do teto de R$ 0,20.

## 2026-11-28: Vila Velha (Tributos Web), primeira certidão real

Inscrição `04.06.026.1173.000`, imóvel do edital de leilão 001/2026 da Prefeitura de Vila Velha.
- O provider em produção parou no `checkrel` (`<error>null</error>`).
- Um reconhecimento no Chrome do rpa mostrou o fluxo certo:
  - o `checkrel` e o `finalizar` vão com todos os campos do formulário;
  - o `finalizar` redireciona (302) para `/tbw/resultados/{código}.pdf`.
- PDF emitido: CERTIDÃO NEGATIVA nº 273801/2026, válida até 28/12/2026.
- Custo: 4 captchas de imagem no CapSolver (2 pelo provider, 2 no reconhecimento), menos de
  R$ 0,01.

## 2026-11-28: São Paulo, SQL inexistente e imóvel com débito (medição, fora do produto)

Três rodadas do formulário anônimo do DUC no Chrome honesto do `rpa-1` (script de medição, não a
rota do robô, que ainda não está no ar). Captchas no 2Captcha: 9 imagens, cerca de R$ 0,05.
- `001.071.0393-2` (dígito trocado): diálogo "Setor Quadra Lote informado incorretamente" antes do
  Emitir. Daí a regra do dígito na fonte.
- `001.071.9999-8` (dígito certo, lote inexistente): diálogo "SQL informado não existe na Base.
  Informe um SQL válido" depois do captcha do formulário.
- SQL de imóvel penhorado por dívida de IPTU (edital de leilão judicial do Foro Regional de
  Santana): captcha do formulário, 2 desafios da F5 e a tela "Não foi possivel emitir a certidão
  para SQL informado. O débito pode estar no SQL informado ou no SQL ascendente.". SP não emite
  positiva pela internet.
- Um pedido direto ao `ValidaSQL.js` levou `ERR_CONNECTION_RESET` da F5 (sem formulário): não
  repetir; a regra do dígito saiu de SQLs reais.

## 2026-11-29: prova da API (BH e Vila Velha) e sondagem de 5 cidades Tributos Web

Autorizada pelo Felipe (só captcha). Cada emissão montou o alvo como o endpoint
`certidao-iptu-{cidade}` monta (`CamposDeAlvo` + spec da cidade, CNPJ da casa como quem pede) e
chamou o roteador `prefeitura_imovel` no `oficialdata-app-1`, sem persistir e sem saldo.

- **BH** (`122085 005 0018`, edital PBH 001/2026): sucesso, Negativa, nº 40.226.052, validade
  29/12/2026, autenticada; 11,7 s.
- **Vila Velha** (`04.06.026.1173.000`, edital PMVV 001/2026): sucesso, Negativa, nº 274218/2026,
  validade 29/12/2026; 3,4 s.
- **Mogi das Cruzes, Itaquaquecetuba, Sertãozinho, Cubatão:** 2 inscrições de anúncio de leilão
  cada, todas "Cadastro de Imobiliário/Contribuinte não localizado!!" (0,4 a 3,6 s). **Cariacica:**
  2 inscrições, "Nenhum cadastro foi encontrado.". O formulário dessas 5 tem o campo do CPF/CNPJ do
  dono (`i25cnpj`), enviado vazio; ver a variante em [tributos-web.md](tributos-web.md).
- Custo: ~R$ 0,07 (12 emissões; captchas de imagem e 2 tokens de reCAPTCHA em BH).
- Inscrições e PDFs no scratchpad da sessão, fora do repositório; nenhum dado pessoal aqui.

## 2026-11-29: São Paulo pelo nó próprio `rpa-sp-iptu` (prova da tela e da API)

Autorizada pelo Felipe (só captcha). Alvo montado como o endpoint `certidao-iptu-sao-paulo`
(`CamposDeAlvo` + spec da cidade, CNPJ da casa), roteador `prefeitura_imovel` no
`oficialdata-app-1`, sem persistir e sem saldo. O pedido foi ao `rpa-sp-iptu` (log do nó: certidão
e 2 captchas, formulário e F5; o `rpa-1` não recebeu nada).

- SQL `001.071.0393-1` (GeoSampa, o mesmo de 27/11): sucesso, Negativa, nº 0002665489-2026,
  emissão 27/11/2026, validade 26/05/2027, autenticidade 1D47EF2D; PDF de 64 KB; 27,2 s.
- A prefeitura devolveu a MESMA certidão da medição de 27/11: com uma certidão válida, o DUC não
  gera outra.
- Custo: 2 captchas no 2Captcha, ~R$ 0,02.

## 2026-11-30: Rio de Janeiro, medição do portal (script, antes do driver)

Rodada pelo Felipe (`!`, só captcha), por script no `oficialdata-app-1` que só fala HTTP com o
portal: nada persistido, sem saldo. Inscrições de editais de leilão da JFRJ (TRF2).

- **Tempo mínimo:** antes de ~7 s da abertura o portal responde "Sessão expirada!" mesmo com o código
  certo. Separado com código errado de propósito, sem solver (custo zero): 3 e 6 s "Sessão
  expirada", 8 a 15 s "Código digitado não confere".
- **Certidões emitidas** (HTML, 26 KB, 20 a 27 s com a espera): `1721285-3` Negativa (nº
  00-9.237.754/2026-3); `0764018-8` Positiva, dívida ativa de 3 exercícios (nº 00-9.237.755/2026-2);
  `0680440-5` Positiva, dívida ativa de 7 exercícios e 10 cotas vencidas de 2026 (nº
  00-9.237.756/2026-1). Validade de 90 dias.
- **Dígito errado** (`1721285-4`): "Inscrição Imobiliária Inválida!", só depois do captcha aceito.
  Confirma o dígito pelo Luhn, que bate nas 4 inscrições reais.
- **Inexistente com dígito certo** (`9999999-7`) e `0688460-5`: 6 captchas recusados em cada, sem
  resposta da inscrição.
- **Captcha:** 2Captcha aceito em ~6 de ~15 leituras; CapSolver 0 de 6 (devolve 4 a 6 caracteres).
- Custo: ~R$ 0,15 (cerca de 25 leituras de captcha, das duas casas).
- Fixtures em `tests/Fixtures/PrefeituraImovel/rio_*`, com nome e endereço do contribuinte trocados.
  Respostas brutas no scratchpad da sessão, fora do repositório.

## 2026-11-30: Betha Cidadão Web, Barbacena/MG (script, antes do driver)

Por script no host que só fala HTTP com `e-gov.betha.com.br/cdweb`: nada persistido, sem saldo, sem
captcha (Barbacena não pede). Inscrições de editais de leilão da Caixa e de leilão judicial.

- **Formato:** a busca é por string exata. `02.02.009.0174.0006.001` (como o edital publica), só
  dígitos e sem o ponto: "Não foi encontrado o imóvel para a inscrição imobiliária informada."
  `02.02.009.0174.0006.1` achou o imóvel (endereço e matrícula do edital). Idem para as outras duas.
- **Certidões emitidas** (PDF de ~16,6 KB, 3 a 6 s): nº 11877 Negativa e nº 11878 Negativa, validade
  28/02/2027; nº 11879 **Positiva** ("Com débitos pendentes até a presente data"). Código de controle
  de 16 caracteres em cada.
- **Relatório:** `<report reportId>` no 1º POST; a 1ª volta com o `reportId` responde vazio, a 2ª
  tem a conexão fechada pelo servidor, a 3ª traz a `<url>` do PDF. Igual nas três.
- **Varredura das entidades do Sudeste** (110, só GET e busca de código inexistente): 69 com a
  certidão pela inscrição (3 com captcha), 17 só pelo CPF/CNPJ do dono, 19 sem área do contribuinte.
- Custo: R$ 0.
- Fixtures em `tests/Fixtures/PrefeituraImovel/betha_*`, com endereço, inscrição, código do imóvel e
  IP trocados. PDFs e respostas brutas no scratchpad da sessão, fora do repositório.

## 2026-11-30: Betha, prova pelo alvo do endpoint em 11 cidades (no ar `df85dc4b`)

Script no tinker do `oficialdata-app-1` (`CamposDeAlvo` + spec `certidao-iptu-{cidade}`, CNPJ da
casa), roteador `prefeitura_imovel`, sem persistir e sem saldo. Inscrições de editais de leilão
(Caixa e judiciais), escritas como o edital publica. ~4 s por cidade, R$ 0 (sem captcha).

| Cidade | Inscrição enviada | Achada como | Desfecho |
|---|---|---|---|
| Barbacena/MG | `02.02.009.0174.0006.001` | `…0006.1` | Negativa nº 11880, validade 28/02/2027 |
| Ibirité/MG | `02.83.002.0109.001.000.1` | igual | Positiva nº 107666, validade 30/12/2026 |
| Atibaia/SP | `070850010301217991` | `07.085.001.03.0121799.1` | Positiva (nº 269735 e sem validade impressa: modelo próprio, lido depois da correção) |
| Resende/RJ | `236241924153` | `23.6.24.19.24.153` | Positiva nº 22927, validade 28/02/2027 |
| Araras/SP | `2120557003487` | `21.2.05.57.003.487` | Positiva nº 114472, validade 28/02/2027 |
| Itaúna/MG | `02.04.001.0015.010.0` | igual | Negativa nº 24980, validade 28/02/2027 |
| Formiga/MG | `00.07.288.0096.0000.1` | igual | Negativa nº 6950, validade 30/12/2026 |
| Batatais/SP | `010107703270011` | `01.01.077.0327.001.1` | Positiva nº 6000, validade 28/02/2027 |
| Alfenas/MG | `01.05.397.0347.1` | igual | Positiva nº 7138, validade 30/12/2026 |
| Divinópolis/MG | `01.036.00246.00136.00002.1` | igual | `retry`: o PDF imprime a inscrição sem o `.1` (nº 46602, Negativa, por script). Guarda corrigida: aceita com o código do imóvel colado |
| Varginha/MG | `311990370000` | `31.199.0370.000` | `fatal`: "Certidão não disponível para emissão: Para mais informações entre em contato com a Prefeitura". Por script, 3 de 5 imóveis emitem Negativa (modelo próprio: "NÚMERO VÁLIDO ATÉ", validade de 60 dias); 2 recebem essa recusa, provavelmente por débito |

As 9 primeiras abrem; Divinópolis e Varginha esperam nova prova com a leitura corrigida no ar.

## 2026-11-30: Betha, 2ª prova pelo alvo do endpoint (no ar `d2a8ee54`)

Mesmo script, com a leitura dos modelos de PDF do PR #55 no ar. R$ 0.

- Divinópolis/MG `01.036.00246.00136.00002.1`: Negativa nº 46603, validade 28/02/2027, código
  CWHD5BJW2ESIG6M1 (o PDF segue imprimindo a inscrição sem o `.1`; aceito pelo código do imóvel).
- Varginha/MG `180640500127` → `18.064.0500.127`: Negativa nº 30112, validade 29/01/2027, código
  CW2XXPACYMDK3WQ1.

As duas abrem.

## 2026-11-30: Conam, medição por script (antes do driver)

Script no host que só fala HTTP com `portal.cidadao.conam.com.br`, sem captcha, sem saldo.
Inscrições de editais de leilão (Caixa e judiciais). R$ 0.

- **Formulários** (GET das 16 cidades do censo): 14 sem captcha; Praia Grande com reCAPTCHA
  Enterprise invisível; Mairiporã pede código e inscrição juntos com captcha. Página
  `certidao_imobiliario.php` ou `…_soap.php`, lida da home.
- **Ferraz de Vasconcelos:** 5 inscrições achadas; 4 com "Existem débitos para este cadastro" (sem
  botão de imprimir) e 1 emitida: Negativa nº 4160/2026, validade de 180 dias.
- **Poá:** 4 de 5 achadas; 1 com débito; emitida Negativa nº 2984/2026 (inscrição impressa com
  pontos).
- **Caçapava:** 3 achadas, todas "Consta Débito para este cadastro"; a inscrição vale com ou sem
  pontos e sem o zero à esquerda.
- **Caieiras:** 1 achada e **impressa positiva** (nº 59693/2026, validade de 30 dias), PDF 1.7 com
  fonte sem `ToUnicode`, lido pelo `pdftotext`.
- Fixtures em `tests/Fixtures/PrefeituraImovel/conam_*`, com proprietário, inscrição, código e o
  JSON `dados` trocados. PDFs no scratchpad da sessão, fora do repositório.

## 2026-11-30: Rio, primeira prova pelo alvo do endpoint (portal em manutenção)

Depois do deploy do driver (`b2c71f72`), alvo montado como `certidao-iptu-rio-de-janeiro`
(`CamposDeAlvo`, CNPJ da casa), inscrição `1721285-3`, às 01:32: `retry` em 0,3 s. O portal servia
"Serviço em manutenção!" com status 200 no lugar do formulário, e o driver lia isso como "captcha não
abriu". Nenhum captcha gasto. Passa a ter desfecho próprio (`retry` "em manutenção").

## 2026-11-30: Rio, emissão pelo alvo do endpoint (portal de volta)

Portal fora da manutenção às 06:03. Mesmo alvo (`certidao-iptu-rio-de-janeiro`, CNPJ da casa),
inscrição `1.721.285-3`, nada persistido, sem saldo; só o captcha (~R$ 0,03, autorizado pelo Felipe).

- `sucesso` em 46,2 s: **Negativa** nº 00-9.237.760/2026-5, validade 28/02/2027, PDF de 52 KB com a
  chancela ("Certidão de Situação Fiscal e Enfitêutica do Imóvel").

Abre.

## 2026-11-30: Conam, emissão pelo alvo do endpoint (no ar `a1bc132e`)

Alvo montado como `certidao-iptu-{cidade}` (`CamposDeAlvo`, CNPJ da casa), nada persistido, sem
saldo, sem captcha: R$ 0. Inscrições de editais de leilão.

- Ferraz de Vasconcelos `2000420025000`: **Negativa** nº 4161/2026, validade 29/05/2027, 6,2 s.
- Poá `432316236071200000`: **Negativa** nº 2985/2026, validade condicional (nula), 4,1 s.
- Caieiras `343234295000100000`: **Positiva** nº 59694/2026 (a prefeitura imprime), validade
  30/12/2026, 2,8 s.

As três abrem.

## 2026-11-30: Conam, Itapeva pelo alvo do endpoint

Busca grátis com inscrições de anúncios de leilão: Itapeva pelo código do cadastro (a página só tem
esse campo), Caçapava pela inscrição. Caçapava achou os 3 imóveis, todos com "Consta Débito" (sem
botão de imprimir): segue fechada até um imóvel sem débito.

- Itapeva `0014193` pelo alvo `certidao-iptu-itapeva`, R$ 0: **Negativa** nº 4069/2026, 2,1 s. O PDF
  traz "validade de 06 (seis) meses": o driver lia só dias e devolvia validade nula; corrigido
  (30/11/2026 → 30/05/2027).

Abre.

## 2026-11-30: Tributos Web, variante com o documento do dono (hipótese)

Script em tinker no app (passos do driver + `{p}cnpj`), nada persistido, sem saldo; 6 captchas do
CapSolver (~US$ 0,005), com o OK do Felipe. Inscrições de anúncios de leilão; documento = CNPJ
público do banco dono.

- Mogi das Cruzes `27.029.053.006-3`: CNPJ do banco dono → "Foram detectadas restrições, favor
  verificar as pendências na Emissão do boleto ou Compareça a Prefeitura."; CNPJ da casa →
  "Cadastro de Imobiliário/Contribuinte não localizado!!"; vazio → idem.
- Cariacica `3412112690145001`, CNPJ da Caixa → "Atenção! Foram encontradas restrições. Favor entrar
  em contato com a prefeitura." (HTML com entidades); `3414314380001000`, CNPJ da Caixa → "Nenhum
  cadastro foi encontrado." (o cadastro deve estar no nome do mutuário antigo).
- Itaquaquecetuba `44452-12-96-0200-05-006`, CNPJ da Caixa → "não localizado".

Conclusão: o servidor confere o par inscrição + dono. Nenhuma emissão (os dois que bateram têm
débito); as 5 cidades seguem fechadas.

## 2026-11-30: Betha, 3ª prova pelo alvo do endpoint (no ar `72b3b263`)

Alvo montado como `certidao-iptu-{cidade}` (`CamposDeAlvo`, CNPJ da casa), nada persistido, sem saldo,
sem captcha: R$ 0. Inscrições de anúncios de leilão da Caixa e de leiloeiro.

- Lagoa da Prata/MG `01.06.149.0075.1` (a Caixa publica `10614900751`, sem o zero à esquerda): **Positiva**
  nº 7208, validade 30/12/2026, 4 s.
- Socorro/SP `01.02.251.0070.001`: **Negativa** nº 3568, validade 30/12/2026, 6,8 s. O modelo põe
  "Número Validade 30/12/2026 3568": número lido depois da correção (vinha nulo).
- Santa Fé do Sul/SP `1782500`: **Positiva** nº 4315, validade 30/12/2026, 4,3 s.

As três abrem. Captcha e busca: Ribeirão das Neves/MG `200511050024000` (captcha via 2Captcha, dois
pedidos, centavos, custo exato não medido) emitiu positiva nº 19435, mas o PDF não traz a inscrição: `retry`, fica fechada. Busca grátis por
código do imóvel (tela sem inscrição): Jardinópolis `17389`, Serrana `1050425`/`900422`, Cachoeiras
`76950`/`959079` acharam; falta a emissão.

## 2026-11-30: Betha, 4ª prova pelo alvo do endpoint, pelo código do imóvel (no ar `f0407133`)

Alvo `certidao-iptu-{cidade}` (`CamposDeAlvo`, CNPJ da casa), nada persistido, sem saldo, sem captcha:
R$ 0. Códigos de anúncios de leilão (o campo `inscricao_imobiliaria` leva o código).

- Jardinópolis/SP `17389` (inscrição `00197.MOD.A.000.1`): **Positiva** nº 44416, validade 28/02/2027, 4 s.
- Serrana/SP `1050425` (inscrição `1.053.00624.00.1`): **Negativa** nº 5979, validade 30/12/2026, 3,9 s.
- Cachoeiras de Macacu/RJ `76950` (inscrição `01.06.032.0096.002`): **Negativa** nº 6142, validade
  29/05/2027, 4 s.

As três abrem.

## 2026-11-30: Conam, 3ª prova pelo alvo do endpoint (no ar `82daa553`)

Alvo `certidao-iptu-{cidade}`, nada persistido, sem saldo, sem captcha: R$ 0. Números de anúncios de leilão.

- Porto Ferreira `0068-0005-0018`: **Positiva** impressa nº 12745, validade 30 dias, 4,8 s (só os dígitos
  `006800050018` não acha).
- Santa Rita do Passa Quatro `02.1075.0079.000`: **Positiva** impressa sem número, "Valido até 90 dias", 2,1 s.
- Igaraçu do Tietê `395` (código do cadastro): **Positiva** impressa nº 809/2026, válida até 31/12/2026, 2,5 s.

Número e validade vinham nulos (o driver não lia os três modelos); corrigido. Barra Bonita `01.03.815.0300.001`
e `01.01.155.0190.001`: dois imóveis sem débito, botão "Imprimir" que o driver não aceitava; corrigido, a emissão
fica para depois do deploy. Sem débito não achados: Bebedouro (4 inscrições), Cordeirópolis (1, com débito).

As três abrem.

## 2026-11-30: Conam e Betha, provas pelo alvo do endpoint (no ar `fd7833b3`)

Alvo `certidao-iptu-{cidade}`, nada persistido, sem saldo, sem captcha: R$ 0. Números de anúncios de leilão.

- Barra Bonita/SP (Conam) `01.03.815.0300.001`: **Negativa** nº 2754/2026, validade 29/05/2027, 5,8 s; botão
  "Imprimir" provado em produção.
- Cláudio/MG (Betha) `02.01.063.0019.0`: **Positiva** nº 8242, validade 28/02/2027, 3,8 s.
- Pinheiral/RJ (Betha) `01.008.023.0004.1`: **Positiva** nº 7627, validade 28/02/2027, 3,9 s.
- Santa Rosa de Viterbo/SP (Betha) `00630.0056`: **Negativa** nº 1823, validade 29/01/2027, 4,6 s.

As quatro abrem. Não achados: Dois Córregos (código `1042000`), Mantena, Cajuru, Santa Gertrudes e
Embu-Guaçu (sem número público).

## 2026-11-30: Niterói, e-Cidade (script, antes do driver)

Por script no host que só fala HTTP com `portais.niteroi.rj.gov.br/e-cidadeonline`: nada persistido, sem
saldo, sem captcha, R$ 0. Matrículas de anúncios de leilão.

- `1264621`: **Negativa**, validade 30 dias, Código de Autenticidade de 35 dígitos, PDF de 108 KB.
- `2324705`: **Positiva de débito**; `1482892`: **Positiva com efeito de negativa** (situação "regular").
- Formatos: só dígitos (com hífen ou ponto a prefeitura diz "não conferem"); zeros à esquerda aceitos.
- A busca mostra o CPF/CNPJ do dono sem máscara: a página não é guardada.

O driver `ecidade_matricula` entra fechado; a emissão pelo alvo do endpoint é depois do deploy.

## 2026-11-30: Niterói, emissão pelo alvo do endpoint (no ar `568561a9`)

Alvo `certidao-iptu-niteroi` (`CamposDeAlvo`, CNPJ da casa), nada persistido, sem saldo, sem captcha, R$ 0.
Matrículas de anúncios de leilão.

- `1264621`: **Negativa**, validade 30/12/2026, 1,4 s.
- `2324705`: **Positiva**, 2 s; `1482892`: **Positiva com efeito de negativa**, 1,5 s.

Abre.

## 2026-11-30: Cetil, Araruama (script, antes do driver)

Por script no host que só fala HTTP com `webapp1-araruama.cidade360.cloud:8443/cidadao`: nada persistido,
sem saldo, sem captcha, R$ 0. Cadastros de anúncios de leilão; nome do requerente genérico ("INTERESSADO").

- `106964`, `10989`, `6382`, `7397`: **Negativa** (`NUMERO` 2026/346155 a 346160), validade 28/02/2027.
- `116513`: **Positiva**, com a lista das parcelas em aberto.
- `497090`: "Cadastro inexistente na base de dados.".
- Montes Claros (`1325670240000` sem o último 0 e variações): "Cadastro inexistente"; sem cadastro público
  para provar.

O driver `cetil_cidadao` entra fechado; a emissão pelo alvo do endpoint é depois do deploy.

## 2026-11-30: Cetil, provas (no ar `b9d1bb00`)

Alvo `certidao-iptu-araruama` em produção, nada persistido, sem saldo, sem captcha, R$ 0.

- Araruama `106964`: **Negativa** nº 346167/2026, validade 28/02/2027, 7,1 s; `116513`: **Positiva** nº
  346169/2026. **Abre.**
- Montes Claros `1460188` e Paraíba do Sul `30718`, com o driver de produção: `retry`, a trava não achou o
  cadastro no PDF. Motivos: o de Montes Claros traz o cadastro com um zero a mais (`14601880`) e outros rótulos; o
  de Paraíba do Sul é uma imagem. Montes Claros corrigido e provado com o código novo contra o portal real
  (Negativa nº 252217/2026); emissão pelo endpoint depois do deploy. Paraíba do Sul fechada.
- Sem cadastro achado: Pádua (`942671`) e Campo Limpo Paulista (`04101003004`): "Cadastro inexistente".

## 2026-11-30: Cetil, Montes Claros pelo alvo do endpoint (no ar `87620fe4`)

Alvo `certidao-iptu-montes-claros`, nada persistido, sem saldo, sem captcha, R$ 0.

- `1460188`: **Negativa** nº 252286/2026, validade 30/12/2026, 10,7 s.

Abre. Positiva de Montes Claros ainda não vista.

## 2026-12-01: Campinas, Certidões Web (driver no ar só depois do merge; base `57379e52`)

Autorizado pelo Felipe ("ok" ao custo do captcha). Origem gratuita; custo só do Turnstile pelo CapSolver sem
proxy, ~US$ 0,001 por resolução, **14 resoluções no dia** (~US$ 0,014). Nada persistido, sem saldo. Códigos
cartográficos de anúncios de leilão; nenhum dado do dono na página nem no PDF.

- Script de sondagem: só dígitos (`34125333026601001`, `34231314012401027`) → `C`, não localizado; com os
  pontos da máscara → `U` e `H`. Token sem proxy aceito em todas.
- `3412.53.33.0266.01001` (`U`): **Positiva com efeito de negativa**, emissão 01/12/2026, validade 30/01/2027,
  assinatura eletrônica, 5,6 s. Repetição imediata do mesmo código deu uma vez o corpo vazio; a seguinte
  emitiu (o driver trata como `I`).
- Driver `CampinasCertidoesWebProvider` (classe do PR carregada no `oficialdata-app-1` por `require` de
  `/tmp`): `3423.13.14.0124.01027` → `H`, positiva sem documento com a frase da prefeitura;
  `3412.53.33.0266.01009` → `nao_encontrado`; `3412.53.33.0266.01001` → primeiro `retry` (a trava não achou
  "Código Cartográfico?:", corrigido), depois **sucesso** com PDF, 5,6 s.

Abre. Negativa pura de Campinas ainda não vista.

## 2026-12-01: Campinas pelo alvo do endpoint (no ar `cf82a5b2`)

Alvo `certidao-iptu-campinas`, nada persistido, sem saldo; 1 Turnstile (~US$ 0,001), coberto pelo OK do mesmo dia.

- `34125333026601001` (só dígitos, a normalização põe os pontos): **Positiva com efeito de negativa**, validade
  30/01/2027, 12,8 s.

## 2026-12-01: Siap e-Gov (Jacareí, Nilópolis, Japeri, São Gonçalo)

Por script e pelo driver do PR carregado no `oficialdata-app-1` (`require` de `/tmp`), nada persistido, sem saldo.
Origem gratuita. Jacareí, Nilópolis e Japeri sem captcha, **R$ 0**. São Gonçalo: captcha de imagem no 2Captcha,
teto de R$ 0,20 autorizado pelo Felipe; 8 resoluções nos scripts e mais 4 consultas do driver (até 3 resoluções cada, não contadas uma a uma). Inscrições de anúncios da Caixa.

- Jacareí: `441125473123305030` **Negativa** nº 1147048/2026; `441143323011005011` **Negativa** nº 1147248/2026;
  `441126445022800000` **Positiva** nº 1147049/2026; `441214116028500000` **Positiva** nº 1147050/2026; inexistente →
  `nao_encontrado`. 2,4 a 4,2 s.
- Nilópolis: `00148480` **Negativa** nº 170727/2026 (HTML), 1,0 s; `00430694`, `00434368`, `00432822`, `00140624` e
  `00192520`: débito, sem emissão.
- Japeri: `100920` **Positiva** nº 46105/2026 (HTML), 0,7 s.
- São Gonçalo: 9 imóveis (`315390003`, `516970006`, `173489000`, `160679000`, `854245099`, `354796004`, `853582150`,
  `853583188`, `846138367`), os 9 com débito. Os 4 pedidos pelo driver: positiva sem documento, 11,7 a 17,7 s. Fica fechada.

## 2026-12-01: Siap e-Gov pelo alvo do endpoint (no ar `4f7c67be`)

Alvos `certidao-iptu-jacarei`, `-nilopolis` e `-japeri`, nada persistido, sem saldo, sem captcha, R$ 0.

- Jacareí `441125473123305030`: **Negativa** nº 1147048/2026, 5,9 s. Nilópolis `00148480`: **Negativa** nº
  170727/2026, 0,7 s. Japeri `100920`: **Positiva** nº 46105/2026, 0,8 s.

## 2026-12-01: Sorocaba, portal SIAT da DSF

Por script e pelo driver do PR carregado no `oficialdata-app-1` (`require` de `/tmp`), nada persistido, sem saldo,
sem captcha, R$ 0. CPF/CNPJ de quem emite: o CNPJ da casa. Inscrições de anúncios da Caixa.

- `362110049901004`: **Negativa** nº 0.639.468/26-07 (script) e nº 0.639.483/26-38 (driver), validade 01/02/2027,
  0,8 s. A primeira passada do driver deu `retry`: o texto nativo do PDF sai em `?`; corrigido com o `pdftotext`.
- `546257052300000`, `46.24.44.0263.01.001`, `356327193500000`, `443233055600000`: "Certidão Negada … Não é possível
  emitir a certidão de forma automática" (`fatal`, sem afirmar débito).
- `362110049901999`: "Cadastro Imobiliário não encontrado." (`nao_encontrado`).

## 2026-12-01: Sorocaba pelo alvo do endpoint (no ar `e6a670a6`)

Alvo `certidao-iptu-sorocaba`, nada persistido, sem saldo, sem captcha, R$ 0.

- `36.21.10.0499.01.004` (a normalização tira os pontos): **Negativa** nº 0.639.759/26-04, validade 01/02/2027, 1,1 s.

## 2026-12-01: Vitória, sistema tributário (inscrição fiscal)

Por script e pelo driver do PR carregado no `oficialdata-app-1` (`require` de `/tmp`), nada persistido, sem saldo,
sem captcha, R$ 0.

- `17021474` (inscrição fiscal de anúncio de leilão): **Negativa**, validade 30/01/2027, 2,4 s.
- `21356747` (número de anúncio da Caixa): "Inscrição Fiscal inválida! Favor conferí-la." (`nao_encontrado`).
- Inscrições imobiliárias de editais da JFES (`07.01.058.0012.012`, só dígitos e com pontos): erro de conversão do
  servidor; não é o número que a tela pede.

## 2026-12-01: Vitória pelo alvo do endpoint (no ar `6935f632`)

Alvo `certidao-iptu-vitoria`, nada persistido, sem saldo, sem captcha, R$ 0.

- `17021474`: **Negativa**, validade 30/01/2027, 2,1 s. A inscrição imobiliária `07.01.103.0159.004` é recusada
  antes de consultar, com o aviso de qual número a prefeitura pede.

## 2026-12-01: Mauá, GRP da Thema

Por script e pelo driver do PR carregado no `oficialdata-app-1` (`require` de `/tmp`), nada persistido, sem saldo.
Origem gratuita; captcha de imagem no 2Captcha, teto de R$ 0,20 autorizado pelo Felipe: 5 resoluções (~R$ 0,05),
mais uma palavra errada de propósito (grátis). Inscrições de anúncios da Caixa.

- `12.147.002`: **Negativa** nº 20478/2026 (script) e nº 20482/2026 (driver, 7 s), validade 90 dias.
- `12.132.224` (anúncio da Caixa) e `99.999.999` (número inventado): a mesma frase "Não foi possível gerar a certidão… só é gerada quando a
  Inscrição informada não possui débitos" (`fatal`, sem afirmar débito).
- Palavra errada: "Palavra de Verificação não confere, tente novamente!".

## 2026-12-01: Mauá pelo alvo do endpoint (no ar `b64e9e72`)

Alvo `certidao-iptu-maua`, nada persistido, sem saldo; captcha dentro do teto de R$ 0,20 autorizado para Mauá.

- `12.147.002`: **Negativa** nº 20489/2026, validade 01/03/2027, 9,1 s.

## 2026-12-07: situação fiscal do imóvel, Prescon (Itapecerica da Serra), pelo driver

`PresconSituacaoProvider` carregado da worktree em `/tmp` do app-1, sem lote e sem cobrança, R$ 0
(sem captcha). TLS estrito com o intermediário do `CadeiaIncompleta`.

- `22212.22.73.0001.00.000`: `sucesso`, IPTU 2026 em aberto (406 - IPTU, R$ 13.627,38), dívida ativa
  "Não existem débitos pendentes", 0,8 s.
- `23431.54.17.0001.00.000`: `nao_encontrado` ("O Nº da Inscrição Imobiliária está incorreta"), 0,4 s.

## 2026-12-07: situação fiscal do imóvel pelo caminho completo, em produção (7204492f)

Fonte `situacao_fiscal_imovel` → `ProviderResolver` (`prefeitura_situacao`) → driver `prescon`,
sem lote, R$ 0. Depois do #266 (intermediário TLS versionado; antes dele, `ConnectionException`).

- `22212.22.73.0001.00.000`: `SUCESSO`, "Com débitos em aberto", IPTU R$ 13.627,38, dívida ativa R$ 0,00, 1,4 s.
- `23431.54.17.0001.00.000`: `NAO_ENCONTRADO`, 0,5 s.

Resultado: tela e API `situacao-fiscal-imovel` abertas.

## 2026-12-08: situação fiscal do imóvel pela tela e pelo endpoint, depois do deploy (34f3f6cb)

Conta da casa (usuário 1, plano Comercial: R$ 0 na cota), R$ 0 de origem. Sessão de navegador e
token (`consultas:situacao-fiscal-imovel`) temporários, apagados ao fim.

| Canal | Lote/protocolo | Entrada | Desfecho |
|---|---|---|---|
| Tela | 1331 | Itapecerica, `22212.22.73.0001.00.000` | "Com débitos em aberto", IPTU R$ 13.627,38, dívida ativa R$ 0,00, 1,5 s; card conferido claro/escuro, desktop/celular |
| API | 1332 | a mesma | `SUCESSO`, mesmos valores, 0,9 s |
| API | 1333 | `23431.54.17.0001.00.000` | `NAO_ENCONTRADO`, 0,5 s |
| API | - | `sp:sao-paulo` | `602` antes de cobrar: "ainda não é consultada nesta cidade" |
| API | 1334 | `abc` | `NAO_ENCONTRADO` sem tocar a origem, mas gastou 1 da cota |
| API | - | sem token | `401` |

O 1334 virou correção: inscrição fora do formato passa a ser recusada antes de cobrar
(`recusaDefinitiva`). No mesmo PR: "Exercício" com acento no card, e o exemplo público da API
trocou esta inscrição real por uma fictícia.

## 2026-12-08: situação fiscal depois do #272 (4136d546)

Conta da casa, R$ 0 de origem; token e sessão temporários apagados ao fim.

- API: `abc` e `2221222730001` → `602` antes de cobrar ("tem 18 dígitos"); sem inscrição e sem
  cidade → `602` com o campo que falta; nenhuma das quatro gastou cota.
- API 1335: cidade `SP:ITAPECERICA-DA-SERRA` e inscrição só em dígitos → `SUCESSO`, mesmos valores
  (o leitor novo da página 3 lê a página real); o contexto do alvo guardou cidade e inscrição.
- Tela 1336 e "Consultar novamente": volta com a fonte marcada, a cidade e a inscrição preenchidas.

## 2026-12-08: dívida ativa real em Itapecerica, pelo driver

Inscrição `23453.34.77.0313.00.000` (imóvel da Caixa, anúncio público de leilão), sem lote, R$ 0:
`sucesso` em 1,2 s, IPTU 2026 em aberto R$ 13.714,74 e dívida ativa 2025 R$ 15.482,05 e 2024
R$ 1.829,93 (coluna "Total"; conferida contra principal + correção + multa + juros + honorários).
Primeira dívida ativa vista na origem; página guardada higienizada como fixture.

## 2026-12-08: SP, links de extrato na recusa por débito

SQL `073.021.0210-4` (edital de leilão judicial já usado em 28/11), robô de SP com o Chrome da
produção: 1 captcha do formulário e 2 da F5 (2Captcha, ~R$ 0,03). Recusa por débito, como em 28/11.
Os links "extrato de débitos" e "Dívida Ativa" da recusa levam ao login do SenhaWeb: sem login não
há valores.

## 2026-12-08: situação fiscal do imóvel em São Paulo, pelo endpoint (b4a53da6)

Conta da casa (cota), token temporário `consultas:situacao-fiscal-imovel` apagado ao fim. Robô da
certidão anônima, 2Captcha (~R$ 0,05 por consulta; o custo não entra em `provedor_custos`, lacuna
que vem da certidão de SP).

| Protocolo | SQL | Desfecho | Tempo |
|---|---|---|---|
| - | `001.071.0393-2` (dígito errado) | `602` antes de cobrar | - |
| 1340 | `073.021.0210-4` (edital de leilão judicial) | `SUCESSO`, "Com débitos em aberto", totais `null`, `valores_debitos` com o aviso | 37 s |
| 1341 | `001.071.0393-1` (anúncio público) | `SUCESSO`, "Sem débitos em aberto", R$ 0,00 | 69 s |

Contexto do alvo com cidade e inscrição; nenhum PDF guardado pela situação. Card conferido claro e
escuro, computador e celular (lote 1340).

## 2026-12-08: Boa Vista/RR, SAATRI (IPTU do exercício), sondagem

`https://boavista.saatri.com.br/Imobiliario/EmitirIptu` (prefeitura 42), sem login: formulário
`frm_EmitirIptu` com `Pstr_CpfCnpj` (obrigatório em Boa Vista), `Pstr_InscricaoImobiliaria` (máscara
`99.99.999.9999.999.9`, 15 dígitos), `__RequestVerificationToken` e reCAPTCHA v2 (sitekey na
página). POST simples, sem navegador: o reCAPTCHA saiu no 2Captcha em 47 s (~R$ 0,01).

- Par público: inscrição `01.13.011.0129.001.0` (imóvel da Caixa à venda, Nova Cidade) + CNPJ da
  Caixa → `hdn_Mensagem` = "Registro não localizado. Imóvel não localizado para o CPF/CNPJ … com a
  Inscrição imobiliária …". O cadastro do imóvel retomado segue em nome de outra pessoa.
- A resposta com imóvel achado é a tabela de PARCELAS do IPTU do ano (`Parcela`, `Vencimento`,
  `Vl. Original`, `Desconto`, `Acréscimo`, `Vl. Atualizado`): IPTU do exercício, sem dívida ativa.
  Certidão de débitos e o resto ficam atrás de login.

Sem um par inscrição + CPF/CNPJ do dono não há como provar o caminho; não montado.

## 17/12/2026 · São Paulo · CTM

Postback informado pelo solicitante, sem emissão. Testes locais com respostas simuladas, sem resolver captcha pago. Pendentes com OK do Felipe o PDF real e seus campos, F5, recusa por débito e ausência de cadastro. Gate desligado por padrão.

### 17/12/2026 · Revisão documental da CTM

A revisão conferiu o rótulo e a raiz em seis PDFs de CNPJ arquivados e identificou três complementos de positiva com efeito de negativa. A recusa arquivada confirma a frase e as duas colunas de pendências. O teste de DOM usa células fictícias. Sem emissão nova ou captcha pago. CPF, contribuinte sem cadastro e F5 continuam sem medição. O gate de SP permanece desligado por padrão.

### 17/12/2026 · Prova paga da emissão da CTM (CNPJ da casa)

Autorizada pelo Felipe para uma única emissão, depois do merge do PR #509 e da troca do `rpa-sp-iptu`
para a imagem `rpa-20261217-sp-iptu-b-amd64`. Chamada direta ao `SpCertidaoMobiliariaProvider`
(`tinker` no `app-1`, fora de lote), alvo CNPJ da casa.

- Resultado: `sucesso`, `emitida=true`, status Negativa (sem complemento após `REGULAR.`), raiz do
  CNPJ conferida no PDF, certidão nº 2805794 - 2026, emitida em 17/12/2026, validade 15/06/2027.
  PDF de 108.650 bytes com `%PDF`, SHA-256 `8702d40204b23fc31e55e400a2f8d5a43edb34ace3f455dc8035f4cc7d5c8ad8`.
- Tempo: 46,4 s no provider (formulário 18,3 s, captcha 2,1 s, captcha final e PDF 14,5 s no robô).
- Captcha: duas rodadas de imagem no 2Captcha, cerca de R$ 0,02. O robô não registra o tipo da
  segunda (F5 ou repetição do formulário), então a F5 da CTM segue sem medição própria.
- Limitação: o PDF não foi arquivado (chamada fora do job). CPF e contribuinte sem cadastro seguem
  sem medição.

Com a prova, `CND_MUNICIPAL_SP_ATIVO=true` e `CND_MUNICIPAL_INFOSIMPLES_ATIVO=false` entraram no
`.env` de produção no mesmo dia, com `config:cache` e workers com PID novo. O card `cnd_municipal`,
`fora` desde 10/12/2026 pelo `603` permanente da revenda, voltou ao controle automático pela ação do
admin (`IntegracaoStatusEditor::automatizar`).

## 19/12/2026 — Teste local de pausa

A pausa da InfoSimples retira da cobertura da CND municipal as cidades exclusivas da revenda. A cobertura direta permanece sujeita ao provedor `prefeitura_municipal` e à configuração de cada cidade. Validação em `PausaProvedorTest` com HTTP simulado. Sem chamada externa, custo ou nova homologação.

## 02/01/2027, São Luís (`stm_sao_luis`), R$ 0

Driver rodado da worktree contra o site real, autorizado pelo Felipe.

| Caso | Resultado | Tempo |
|---|---|---|
| CNPJ com imóveis | `sucesso`, 23 imóveis em 3 páginas | 5,5 s |
| Fonte e bens, de ponta a ponta | 23 imóveis, 23 bens, 16 apartamentos | 13,8 s |
| CNPJ da casa, sem imóvel | `nao_encontrado`, "Nenhum resultado foi encontrado" | 6,1 s |
| Certidão de imóvel sem débito | `sucesso`, Negativa, validade de 4 meses, código de autenticidade e CIB | 1,5 s |
| Certidão de imóvel com débito | `sucesso`, Positiva sem PDF (os dois modelos recusados) | 3,3 s |
| Inscrição inexistente | `nao_encontrado` | 0,3 s |

Não medido: CPF, e a emissão da Positiva com efeito de negativa.
