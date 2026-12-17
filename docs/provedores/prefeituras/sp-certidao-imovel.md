---
status: em-andamento
atualizado: 2026-12-17
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, sao-paulo, rpa]
---

# São Paulo: certidão de IPTU pelo formulário anônimo do DUC

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md)

Atende a chave `cnd_imovel_municipal` para imóvel em São Paulo/SP (`sistema` `sp_certidao_anonima`
no mapa `consultas.cnd_imovel_municipal.municipios`), pelo roteador `prefeitura_imovel`. Código:
- PHP: `App\Services\Consultas\Providers\SpCertidaoImovelProvider` (laço de captcha e leitura),
  `App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento` (texto do PDF),
  `RpaClient::spIptuCertidao` e `spIptuResponder`;
- robô: `docker/rpa/src/sp-iptu/certidao.js` (rotas `POST /sp-iptu/certidao` e
  `POST /sp-iptu/certidao/captcha`, fila `sp-iptu`).

## Origem

`https://duc.prefeitura.sp.gov.br/certidoes/forms_anonimo/frmConsultaEmissaoCertificado.aspx`
(Prodam-SP, ASP.NET WebForms). Gratuita, sem login, sem certificado. Documento: "Certidão Conjunta
de Débitos de Tributos Imobiliários", validade de 6 meses, com código de autenticidade.

- Cadeia TLS incompleta: falta o intermediário `Sectigo Public Server Authentication CA OV R36`.
  A imagem do rpa já o instala (`docker/rpa/intermediarias/`). Nunca desligar a verificação.
- curl: a imagem do captcha (`pgImagem.ashx`) leva reset de conexão (TSPD da F5). Por isso o
  caminho é o Chrome honesto do rpa.

## Fluxo (medido em 27/11/2026)

1. Abrir a página. Selecionar `#ctl00_ConteudoPrincipal_ddlTipoCertidao` = `2` (Certidão
   Tributária de IPTU). Isso faz um postback.
2. Captcha do formulário: imagem `#ctl00_ConteudoPrincipal_imgCaptcha`, 4 caracteres.
3. Digitar o SQL (11 dígitos; o campo `#ctl00_ConteudoPrincipal_txtSQL` põe a máscara) e o código
   (`#ctl00_ConteudoPrincipal_txtValorCaptcha`). Clicar `#ctl00_ConteudoPrincipal_btnEmitir` com
   o mouse.
4. **Desafio de imagem da F5** ("Este desafio é para testar se você é um visitante legítimo dos
   serviços da Prefeitura / Prodam-SP", com Support ID):
   - imagem `img[alt='Red dot']`, 6 caracteres;
   - campo `#ans`, botão `#jar`.

   Aparece também para pessoa no navegador de casa (Felipe, 27/11): faz parte do fluxo. Respondido,
   a F5 reenvia sozinha o POST do formulário. Resposta errada: a página volta com "Você digitou o
   código errado" e imagem nova.
5. Desfechos:
   - captcha do formulário errado: `alert("Código da imagem inválido.")` e imagem nova na mesma aba;
   - sucesso: iframe `forms/frmEmissaoCertidoes.aspx?parm=…` com "Emissão da certidão concluída!",
     e o PDF chega como **download** de `Relatorio/CertidaoDebTributosImob.aspx` (ReportViewer).
     Refazer o GET devolve erro do ReportViewer: a sessão já foi consumida. O robô captura o
     download pelo CDP (`Browser.setDownloadBehavior`).

## Captcha

O CapSolver errou letras nos dois captchas (`tjod` para `tjOd`, `tzzpa5` para `fz2Pa5`). O
2Captcha (`TwoCaptcha::resolverImagem` com `case`, `min` e `max`) acertou os dois na emissão real.
Custo ~R$ 0,02 por emissão.

## Contrato da rota do robô

- `POST /sp-iptu/certidao {sql, prazo}` → `CAPTCHA_PENDENTE {sessao, tipo: 'form', imagemBase64, tamanhoEsperado: 4}`.
- `POST /sp-iptu/certidao/captcha {sessao, resposta, prazo}` → um destes:
  - `CAPTCHA_PENDENTE` com `tipo` `f5` (6) ou `form` (4, imagem nova);
  - `VAZIO {mensagem}`: outro diálogo da prefeitura;
  - `VAZIO {mensagem, motivo: 'DEBITO'}`: tela de recusa por débito (`recusaPorDebito`);
  - `SUCESSO {pdfBase64, texto}`: `texto` é o `pdftotext -layout`.
- Erros (`FalhaRpa`, recuperáveis): `SESSAO_EXPIRADA`, `SELETOR_AUSENTE`, `DESAFIO_ANTIBOT`
  (desafio já na abertura), `TIMEOUT`, `FONTE_EM_MANUTENCAO`.
- `POST /sp-iptu/certidao/encerrar {sessao}` (fora da fila): fecha a aba que o Laravel abandonou.
- `prazo` (epoch em ms) é até quando o Laravel lê a resposta (timeout − 5 s). O robô descarta, com
  `TIMEOUT` e sem abrir Chrome, o pedido que esperou na fila serial além dele.
- Uma sessão por vez, TTL 3 min. Postback esperado por até 45 s e desfecho por até 25 s.

## Regras do provider

- Uma emissão de SP por vez na aplicação (`Cache::lock`); quem não pega a vez em 120 s volta
  `retry`.
- Tetos (`rpa.sp_iptu.*`):
  - por emissão, 3 captchas de formulário e 3 desafios da F5;
  - 20 emissões por hora;
  - prazo total de 420 s, abaixo do `--timeout=600` do worker;
  - 150 s por chamada ao robô.
- Leitura do solver de tamanho errado não é enviada. Toda desistência fecha a aba no robô.
- A Ruling M do DUC vale aqui: bloqueio não se insiste, espera-se.
- O SQL impresso no PDF precisa ser o pedido; senão `retry`, nunca entrega.
- `é: REGULAR` → `Negativa`. Qualquer outra situação fica sem veredito (`INDETERMINADO`) até haver
  fixture.
- Recusa por débito (`motivo: 'DEBITO'`) → `sucesso` sem documento: `emitida=false`, `Positiva`, com
  a frase da prefeitura. É resposta conclusiva sobre o imóvel, e cobra como tal.
- Diálogo com "não encontrado / não cadastrado / não existe / inexistente / informado
  incorretamente" → `nao_encontrado`; outro → `retry` com `origemRespondeu` e `semRetentativa`:
  recusa de um alvo não derruba a fonte das outras cidades nem é repetida.
- O dígito do SQL é conferido na fonte (`InscricaoImobiliaria`), antes de gastar captcha: soma dos
  10 primeiros dígitos com pesos 0 a 9 da esquerda para a direita, resto por 11. Resto 10 aceita 0
  ou 1 até haver SQL real com esse resto.

## Respostas sem certidão (medidas em 28/11/2026)

| Caso | O que a prefeitura mostra | Quando |
|---|---|---|
| Dígito errado (`001.071.0393-2`) | diálogo "Existem inconsistências no formulário. Favor verifique. Documento. Setor Quadra Lote informado incorretamente" | ao sair do campo, antes do Emitir; o captcha nem vale e a F5 não aparece |
| Dígito certo, lote inexistente (`001.071.9999-8`) | diálogo "SQL informado não existe na Base. Informe um SQL válido" | depois do Emitir, com o captcha do formulário aceito, antes da F5 |
| Imóvel com débito de IPTU (edital de leilão judicial) | tela `frmListaInconsistenciasImob.aspx`: "Não foi possivel emitir a certidão para SQL informado. O débito pode estar no SQL informado ou no SQL ascendente.", com links para o extrato de débitos e o da dívida ativa | depois do captcha do formulário e de 2 desafios da F5; sem PDF e sem diálogo |

SP **não emite certidão positiva** pela internet: a recusa é a resposta. "SQL ascendente" é o
lote de origem (antes de desdobro ou unificação).

A tela de recusa tem dois links, "extrato de débitos" (`lnkExtratoDebito`) e "Dívida Ativa"
(`lnkDividaAtiva`), ambos `__doPostBack`. Medido em 08/12/2026: os dois levam ao login do SenhaWeb
(`senhawebsts.prefeitura.sp.gov.br`, com "Entrar com gov.br"). Sem login dá para saber SE há débito
(a recusa), mas não os valores; valores só pelo DUC logado (`frm014`).

## Não medido

- Se o cookie de confiança da F5 dura entre sessões (economizaria um captcha).
- SQL real com resto 10 no dígito.
- Certidão "positiva com efeito de negativa" (débito parcelado ou suspenso).

As provas vivas de 28/11/2026 foram rodadas pelo agente a pedido explícito do Felipe; em 27/11 o
classificador do Claude Code havia negado. Na dúvida, a prova viva é rodada pelo Felipe (`!` no
terminal) ou pela própria aplicação.

## Situação fiscal do imóvel (08/12/2026)

A chave `situacao_fiscal_imovel` usa este mesmo robô para `sp:sao-paulo` (linha no mapa
`consultas.situacao_fiscal_imovel.municipios`, sistema `sp_certidao_anonima`, mesmo
`CND_IMOVEL_SP_ATIVO`). O driver `App\Services\Consultas\Providers\SpSituacaoProvider` chama o
`SpCertidaoImovelProvider` e traduz:

- certidão negativa → "Sem débitos em aberto", totais R$ 0,00;
- recusa por débito → "Com débitos em aberto" SEM valores (`total_*` nulos, `valores_debitos` com o
  aviso): os extratos da recusa pedem o SenhaWeb, e o DUC logado não serve SQL de terceiro;
- certidão emitida com situação desconhecida → `retry` sem retentativa;
- SQL com dígito errado → recusa antes de cobrar (`recusaDefinitiva`).

O PDF da certidão não é entregue pela situação. Valores do imóvel de um cliente: caminho a testar é
a delegação do SenhaWeb ([DUC](../prefeitura-sp/duc-prefeitura-sp.md) §3).

## Estado

**Aberta** desde 29/11/2026 na tela, no R2 e na API (`certidao-iptu-sao-paulo`), com o robô no
serviço próprio. `CND_IMOVEL_SP_ATIVO=false` no `.env` fecha a cidade sem deploy de código (exige
`config:cache` e restart dos workers). Prova pelo alvo do endpoint em [smokes](smokes.md).

### Serviço próprio `rpa-sp-iptu` (29/11/2026)

- Imagem delta `docker/rpa/Dockerfile.sp-iptu`: base `rpa-20261113-tjes-waf-a-amd64` (Chrome
  honesto + Xvfb), `src/` e `intermediarias/` da árvore, `CMD node src/servidor.js`. Sem estado.
- Roteamento: `RpaClient::baseUrlDe` manda `/sp-iptu/*` (certidão, captcha e encerrar) a
  `rpa.sp_iptu.base_url` (`RPA_SP_IPTU_BASE_URL`, padrão `http://rpa-sp-iptu:3000`).
- 🔴 O nó não tem certificado A1, e antes disso o robô só importava as intermediárias quando havia
  A1: o Chrome dele daria `ERR_CERT_AUTHORITY_INVALID` no DUC. `prepararCertificado()` agora monta
  o banco NSS com as intermediárias também sem A1 (`testes/certificado-intermediarias.test.mjs`).
- Subir (de `/var/www/html`, depois do merge):
  `docker build -f docker/rpa/Dockerfile.sp-iptu -t felipedaige/oficialdata:rpa-20261129-sp-iptu-a-amd64 docker/rpa`
  e `docker compose --profile rpa up -d --no-deps rpa-sp-iptu`. Tag nova a cada rebuild. 🔴 Não reconstruir nem recriar o `rpa-1`
para isso: a imagem no ar diverge da árvore e recriar mata os três Chromes gov.br de dispositivo
confiável. O caminho é imagem DELTA (`FROM` a imagem do ar + `src/sp-iptu/` + `servidor.js` dela
com as rotas) num serviço próprio roteado por `RpaClient::baseUrlDe`, como o `rpa-cjf`.

**Imagem da CTM (17/12/2026):** a versão do robô com a Certidão Tributária Mobiliária roda na tag
`rpa-20261217-sp-iptu-b-amd64`, construída `FROM felipedaige/oficialdata:rpa-20261129-sp-iptu-a-amd64`
copiando só `docker/rpa/src/sp-iptu/`. O `docker-compose.yml` aponta o `rpa-sp-iptu` para ela. O comando
de build acima, com a tag de 29/11, fica como histórico da primeira imagem.

## CTM por CPF ou CNPJ · 17/12/2026

A fonte comercial permanece `cnd_municipal`. A direta usa `prefeitura_municipal` e escolhe pelo sistema do município. Piumhi continua no WebCidadão. São Paulo usa o DUC com CND_MUNICIPAL_SP_ATIVO=true (padrão false). Quando ambos atendem, a direta vence e a cobertura conta a cidade uma vez. CND_MUNICIPAL_INFOSIMPLES_ATIVO=false retira apenas a revenda municipal (padrão true). Com a revenda ativa e o DUC desligado, SP segue as regras da revenda.

O mesmo POST /sp-iptu/certidao recebe tipo mobiliaria e documento com 11 ou 14 dígitos. O tipo 1 dispara postback. A seleção de CPF limpa os campos. O robô confere o valor mascarado antes do clique. SpDucProvider compartilha trava, cota horária e laço de captcha com o IPTU. É necessário atualizar a imagem do robô antes da prova.

### Leitura medida em comprovantes arquivados

A API classifica `prefeitura_municipal` como próprio em `api.provedores_proprios`. O leitor da CTM exige uma única linha `CPF/CNPJ Raiz:` ou `CPF/CNPJ:`. Aceita a barra final da raiz. Para CNPJ, compara os oito primeiros dígitos de um valor com 8 ou 14 dígitos. Para CPF, exige igualdade dos 11. Sem confirmação, retém o PDF e retorna retry. Preserva o ano em `Certidão Número`, o contribuinte, a liberação, a validade e o Código de Autenticidade. A leitura do IPTU permanece independente.

Após `REGULAR.`, junta as linhas do complemento até o rodapé e preserva o texto em `mensagem`. Sem complemento, o resultado é Negativa. As três ressalvas medidas (artigo 151, créditos que não constituem óbice e autos inscritos em dívida ativa sem óbice à CPD-EN) indicam Positiva com efeito de negativa. Complemento ou situação desconhecida resulta em INDETERMINADO com o PDF identificado.

A recusa de emissão para CNPJ encerra a sessão sem novo captcha. Com raiz confirmada, guarda a frase e as contagens de linhas com S em Pendências (`ccm_pendentes`) e valores não vazios em Pendentes (`debitos_pendentes`). Os endereços ficam na página. Alguma ocorrência indica Positiva, com `emitida=false`. Sem ocorrência ou sem confirmação da raiz, retorna INDETERMINADO sem PDF. Análise de débitos aberta também é INDETERMINADO.

**No ar desde 17/12/2026.** A emissão pelo robô foi provada com o CNPJ da casa (Negativa com PDF, 46 s, duas rodadas de captcha; [ledger](smokes.md)) e São Paulo foi ligado em produção no mesmo dia, com a revenda municipal desligada (`CND_MUNICIPAL_SP_ATIVO=true`, `CND_MUNICIPAL_INFOSIMPLES_ATIVO=false`). Ainda faltam medições para CPF e ausência de cadastro; a F5 da CTM não ficou identificada no log do robô.
