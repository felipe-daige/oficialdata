---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, tjrj]
---

# TJRJ — provas e smokes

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

## 2026-10-23 — sistema antigo (DCP) por número, API da Consulta Processual (gratuito)

- **Operação:** `POST /consultaprocessual/api/processos/por-numeracao-unica` e
  `…/por-numero/movimentos`, do IP de produção, sem proxy, sem token de captcha
  (`security/recuperar-site-key` respondeu `204`). Custo: R$ 0.
- **Achados:** `0041110-05.2022.8.19.0001` → interno `2022.001.034880-2`, 64 atos, arquivado em
  definitivo em 09/08/2026 (tem apelação no `ejud`, `0075763-36.2022.8.19.0000`);
  `0066629-11.2024.8.19.0001` → `2024.001.047790-4`, 43 atos, último 21/08/2026.
- **Outros sistemas:** `3069474-91.2026.8.19.0001` → item com `url` do eproc (`tipoProcesso: 16`).
- **Vazio:** `0999991-76.2024.8.19.0001` → `412 ["O processo informado não foi encontrado."]`;
  `1234567-89.2024.8.19.0001` → `412 ["Número do processo inválido.…"]`.
- **Achado de transporte:** o `412` vem com `content-encoding: UTF-8`; com decodificação ligada o
  cURL aborta (erro 61). Corrigido com `decode_content: false` e reconferido nos quatro casos.
- **Evidência:** JSON real em `tests/Fixtures/TjrjDcp/` (nomes trocados por fictícios).
- **Limites:** 2º grau (`ejud`), processo volumoso e segredo de justiça não medidos.

## 2026-11-01 — revisão de provas CNPJ eproc, sem nova chamada

Referência histórica: [eproc direto, medição TJRJ de 17/09/2026](../../produtos/monitoramento-processos/eproc-direto.md#tjrj--a-instalação-que-mudou-três-regras-da-família-2026-09-17),
conferida com `TjrjEprocPrimeiroGrauFonte`, `TjrjEprocSegundoGrauFonte` e a base comum.
CNPJ de controle já usado: Light, `60.444.437/0001-46`.

- Primeiro grau: 1.000 processos, teto declarado; fichas lidas na sessão de busca.
- Segundo grau: 1.000 processos, teto declarado; fichas com câmara, relatora e eventos.
- Medição histórica: R$ 0,01 por busca; não representa custo/preço vigente nem nova despesa.
- Escopo: somente eproc público de cada grau, sem legado DCP/eJUD ou garantia criminal.
- Censo local da presente auditoria: ambas aparecem no catálogo PJ. Isso não comprova saúde
  externa atual. Revisão documental custa R$ 0 e não revalida captcha, sessão ou proxy.

## 2026-11-01 — revisão local da família de certidões PJ

`TjrjDistribuicaoFonteBase`, filhas cível/criminal/falência/fazendária, provider e leitor
documental conferidos. Contrato por comarca/finalidade e duas etapas; capital/interior têm
competências distintas. Validação da entrega compara identidade/pedido/natureza; recusa ou
documento divergente não comprova negativa. Testes locais de provider/documento utilizam
fixtures e rede simulada; não são nova homologação de todos os tipos/comarcas.
Sem emissão, CAPTCHA, gasto ou ampliação de abrangência nesta revisão; PF fica adiado.

## 2026-11-01 — classificação documental PF do kit

Dois graus eproc têm provas históricas CNPJ; não foi localizado positivo CPF no contrato/ledger examinados. Revenda `tjrj_eproc_processos` não constitui outro acervo para somar cobrança. DCP/eJUD não ficam cobertos por prova eproc; certidões por comarca continuam complementos independentes.

Referências: [eproc direto](../../produtos/monitoramento-processos/eproc-direto.md) e classes eproc por grau. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Quatro competências por comarca/finalidade, capital/interior separados e pedido/obtenção distintos. PF depende de liberação específica; nascimento/filiação não podem ser inventados. Fazendária de pessoa não é certidão de imóvel.

Positivo/negativo PF por competência não localizado nas referências desta revisão. Capacidade PF atual da classe e presença no catálogo não substituem emissão real identificada; comentário histórico PJ-only não descreve sozinho a configuração vigente.

Referências: `TjrjDistribuicaoFonteBase` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — positivo por CPF no eproc de 1º grau

A busca devolveu **2 execuções fiscais de 2026** (`3113402-92` e `3113403-77.2026.8.19.0001`) para o
CPF do alvo — positivo, embora não sejam o auto que o DJEN publicou, que corre em regional servida
por outro acervo. `tjrj_eproc_primeiro_grau` passou a atender CPF; o 2º grau deu vazio e segue só
CNPJ. O sistema antigo DCP continua fora desta fonte.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-02 — controle por número no DCP: 3/3, R$ 0, e o buraco que ele revela

Fechamento da varredura dos cinco tribunais. Três números do DJEN do CNJ lidos por número, todos
roteados pelo `TribunalRouter` para `tjrj_dcp_processos` e todos **positivos**, de graça:

| Número | O que voltou | Tempo |
|---|---|---|
| `0117588-45.2008.8.19.0001` | Cumprimento de sentença, Comarca da Capital | 1,58 s |
| `0048318-14.2021.8.19.0021` | Reintegração/manutenção de posse, Duque de Caxias | 0,65 s |
| `0004085-89.2026.8.19.0203` | Ação penal sumária (violência doméstica), Regional de Jacarepaguá | 0,32 s |

R$ 0,00 nas três, sem captcha e sem login. O controle cobre 18 anos de acervo (2008 → 2026) e três
competências diferentes, inclusive criminal.

🔴 **O que o controle revela é o buraco, não a cobertura.** `tjrj_dcp_processos` é **só por número** e
está deliberadamente fora da vitrine e da vigilância por documento ([contrato](dcp.md)). Então o
acervo legado `0…` do TJRJ — exatamente o que estes três números provam que o DCP lê bem — **não é
descobrível por documento**: quem nos der um CPF/CNPJ do Rio recebe só o que o eproc enxerga, que
numera `3…`. É o mesmo formato do buraco do TJCE, onde o 1º grau se divide entre e-SAJ e PJe e só o
e-SAJ descobre por documento.

Consequência comercial, para não prometer o que não entregamos: a cobertura PF do Rio provada em
02/11 (duas execuções fiscais de 2026 por CPF, seção acima) é **do eproc**, e não deve ser lida como
"todos os processos do TJRJ para aquele documento". O legado só aparece quando o cliente já tem o
número.

A cadeia por número está correta e foi conferida de graça: `resolver()` manda os `0…` ao DCP e
`outrosSistemas` oferece `tjrj_eproc_primeiro_grau` em seguida, então um número migrado não cai no
vazio. Fechar o buraco exige descoberta por documento no DCP (a SPA tem busca por nome/parte, não
medida) ou o 2º grau do `ejud`, ambos fora desta frente.

Sem emissão, protocolo, captcha ou débito de cliente. Os CNJs são públicos e ficam aqui; nome e CPF
dos alvos em `assets-privados/varredura-pf-20261102/`.

## 2026-11-02 — existe busca por parte no acervo legado do Rio? Medição, R$ 0

Frente aberta porque o controle por número mostrou que o DCP lê bem e não é descobrível por
documento. A pergunta era: a origem tem busca por parte que a gente ainda não usa?

**Resposta: não para o 1º grau.** O que foi medido, sem captcha, sem busca cobrada e sem emissão:

| Caminho | Resultado |
|---|---|
| SPA pública `www3.tjrj.jus.br/consultaprocessual/` (a que o DCP usa) | **só por processo**. Varri os 9 bundles (5,2 MB): toda rota interna cai em `detalhes-processo`, e `nomeParte` é campo de EXIBIÇÃO (nome mostrado quando o processo exige senha), não de busca |
| Portal antigo `www4.tjrj.jus.br/consultaProcessoWebV2/` (tinha busca por nome) | **HTTP 503 em três caminhos, 62 bytes — aposentado** |
| `www3.tjrj.jus.br/ejud/ConsultaProcesso.aspx` | HTTP 200, ASP.NET WebForms, com campos escondidos `NomeParte`, `NomeSocial`, `NumeroOAB`, `CPF`, `ProcCNJ`, `AnoInicio`/`AnoFinal` |

### O achado que não estava no plano: um web service aberto

`https://www3.tjrj.jus.br/ejud/WS/ConsultaEjud.asmx` — **WSDL público** (HTTP 200, 73.376 bytes).
Operações: `DadosProcesso`, `ConsultarProcessos`, `ConsultarMovimentos`,
`ConsultarMovimentosPaginado`, `ListarProtocolos`, `ConsultarProtocolo`, `ConsultarProcInsconst`,
`ConsultarPrecatorio`, `ConsultarProcessoHolos`.

Assinatura da descoberta: **`ConsultarProcessos(cnj, nome, oab, anoInicial, anoFinal)`** →
`ArrayOfProcesso`. O tipo `Processo` é rico: `Partes`/`Personagens`, `NomeAutor`/`NomeReu`,
`Movimentos`, `Assuntos`, `Audiencias`, `RecursosInterpostos`, `InteiroTeor`, `Apensos`,
`Sigiloso`/`SegredoJustica`, `DescrOrigem`, `UrlConsultaPJE`.

- 🔴 **Os eixos são NOME e OAB — não CPF/CNPJ.** Mesmo aqui a descoberta seria nominal, com a
  confirmação de identidade que o nome exige (o problema de homônimo do TJBA, de novo).
- A faixa de anos (`anoInicial`/`anoFinal`) é a alça natural para fatiar relação grande, igual à
  partição por data de autuação do PJe do TJBA.
- **Responde sem reCAPTCHA.** A página faz v3 no cliente (chave visível, limiar 0,3) e o serviço
  atendeu POST JSON direto, em 0,1–3,2 s nas consultas estreitas.
- Formato importa: com o número interno antigo (`2008.001.115614-9`) as duas operações devolvem
  **HTTP 500**; com CNJ formatado devolvem `200` com `{"d":[]}`.

### O que FALTA para fechar, e por que não afirmo mais que isto

**Não tenho controle positivo.** As três respostas vazias que colhi (dois CNJs de 1º grau provados
hoje pelo DCP, e um nome raro de parte do Rio) são compatíveis com "o serviço é do 2º grau", que é o
que o `ejud` sempre foi — mas vazio sem positivo não prova escopo, e essa é a regra da casa. Nome de
órgão público (`ESTADO DO RIO DE JANEIRO`, `MUNICIPIO DO RIO DE JANEIRO`, ano 2024) estourou 120 s
com 0 byte, o que sugere relação enorme, não ausência.

Uma chamada resolve: um CNJ de 2º grau do TJRJ conhecido. A amostra de 100 publicações do DJEN que
peguei era toda de varas de 1º grau, então falta paginar o DJEN por data ou pegar o recurso de um
auto que já temos.

### Leitura comercial

A frente como imaginada — "o site tem busca por nome, basta usá-la" — **não existe para o 1º grau**.
Para descobrir processo do Rio por CPF, o caminho que já temos é a **certidão de distribuição do
TJRJ** (quatro competências, PF provado, emitida sobre o acervo do distribuidor). Em troca,
apareceu um caminho barato para um buraco diferente e hoje descoberto: o **2º grau legado**, que
`dcp.md` registra como não implementado por ser ASPX — se o positivo confirmar, é um serviço aberto,
sem captcha e com resposta rica.

Nenhuma consulta paga, captcha, emissão, protocolo ou débito de cliente nesta medição. O nome de
parte usado é de alvo já registrado em `assets-privados/varredura-pf-20261102/`; aqui não vai nome
nem CPF.

## 2026-11-13 — positivo por CPF no eproc de 2º grau, em laço fechado

`tjrj_eproc_segundo_grau`: **1 auto, o mesmo** agravo de instrumento que a câmara publicou no DJEN
(`3010261-60.2026.8.19.0000`) — o grau passou a atender CPF. Captcha R$ 0,01. O vazio de 02/11 era de
amostragem (CPF sem recurso).

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

As 4 recusam o CNPJ da casa antes de chamar: "A certidão do TJRJ cobre as comarcas do Rio de Janeiro, esta empresa tem sede em outro estado." Sem alvo próprio que sirva, as APIs seguem fechadas.

Atualização 23/11/2026: a certidão é por COMARCA e a comarca sai de `municipio` + `uf` do alvo; a escolha de quem chama vence a sede da Receita. Prova no CNPJ da casa com a comarca do Rio de Janeiro: criminal (#149) e fazendária (#150) protocolados; cível e falência com captcha do CJE não resolvido na 1ª tentativa (nada protocolado), repetidos. A doc da API ganhou o aviso "A certidão é por comarca" e o parâmetro `uf`.
