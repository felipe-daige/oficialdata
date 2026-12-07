---
status: concluido
atualizado: 2026-12-07
owner: OficialData
tags: [bombeiros, avcb, pm-sp, captcha-imagem, http-direto, caminho-proprio]
---

# Bombeiros SP — AVCB/CLCB por endereço (caminho próprio de `pm_sp_licenca_bombeiros`)

> **Não é RPA.** É HTTP direto, com captcha de imagem lido pelo 2Captcha, como no
> [CADIN SP](../prefeitura-sp/cadin-sp.md). **NO AR desde 2026-10-01** (`bombeiros_sp`, default em
> `consultas.pm_sp_licenca_bombeiros_provider`). Antes saía pela revenda (`pm/sp/licenca-bombeiros`,
> R$ 0,20). Agora custa de R$ 0,01 a 0,03 de OCR. Reverter:
> `CONSULTAS_PM_SP_LICENCA_BOMBEIROS_PROVIDER=infosimples`.

## Origem

Via Fácil Bombeiros (PM-SP), `https://viafacil2.policiamilitar.sp.gov.br/sgsci/`. Achada no
`site_receipt` da revenda. É ASP.NET, sem login, e responde ao IPv4 da VPS.

1. `GET Publico/PesquisarAVCBLogradouro.aspx` devolve a sessão, os campos ocultos e o captcha: PNG
   **inline** em base64, 4 caracteres, mais `Captcha$hdnCpt`. O `hdnCpt` não é MD5 puro da resposta
   (testado).
2. `GET AjaxHandlers/PesquisarLogradouroHandler.ashx?Logradouro=<nome>&Municipio=<nome>&PesquisaPublica=true`
   devolve a lista de logradouros. A busca é por **contém** e ignora acento. Cada linha traz
   `SelecionarEnderecoPesquisaPublica(codLogradouro, codMunicipio, municipio, bairro, endereco, …)`.
   Vai só o **nome**, sem o tipo, porque a própria tela manda desconsiderar "Rua, Avenida…".
3. `POST` do formulário: `MunicipioPesquisa` (o código tirado da linha), `txtLogradouroPesquisa`,
   `txtNumero`, `Captcha$txtCaptcha` e `btnPesquisar`. Captcha errado responde *"O texto informado
   está diferente do texto gerado pelo sistema."*
4. `GET Publico/PesquisarAVCBLogradouro.aspx?codigoLogradouro=…&codigoMunicipio=…&endereco=…&bairro=…&numero=…&tipo=`
   devolve "DETALHES DO AVCB Nº …" com os rótulos `lblSituacao`, `lblLogradouro`, `lblComplemento`,
   `lblMunicipio`, `lblBairro` e `lblOcupacao`, ou "Nenhum registro encontrado.".

⚠️ **Os passos 2 e 4 respondem sem captcha** (medido): a tela só protege o formulário. O provider
segue a ordem do navegador mesmo assim, resolvendo o captcha antes do detalhe.

O select de município é preenchido por `ListarMunicipiosHandler.ashx`, que devolve vazio para
`curl`. Não faz falta: o código do município vem na linha do logradouro (é o IBGE, por exemplo
3550308 para São Paulo e 3509502 para Campinas).

## Regras

- 🔴 **Logradouro só por nome EXATO.** "ALFREDO PUJOL" também traz "RUA DOUTOR ALFREDO PUJOL
  FILHO", e um logradouro inexistente ainda devolve vizinhos parecidos. Chutar a linha mais próxima
  entregaria o AVCB de outro imóvel. Sem nome exato, o desfecho é `erro_participante` (estorna),
  nunca nada consta. A comparação ignora acento e caixa.
- 🔴 **O tipo da via conta (07/12/2026).** Medido em Itapecerica da Serra: a base tem "RUA AVENIDA
  QUINZE DE NOVEMBRO" e "RUA QUINZE DE NOVEMBRO", e "Avenida Quinze de Novembro, 100" trazia a CLCB da
  RUA (outro imóvel) porque o tipo era descartado. Com tipo digitado, só via do mesmo tipo (abreviação
  vale: "AV", "R.") ou via cujo nome começa pelo tipo digitado ("RUA AVENIDA ..."). Sem tipo e com Rua e
  Avenida de mesmo nome: `fatal` com estorno listando as opções, sem captcha.
- **Sugestões.** Sem via aceita, a mensagem traz até 3 nomes da mesma cidade com semelhança de 60% ou
  mais (`similar_text`), da própria lista da origem, sem chamada a mais. Medido em Guarujá: "Miguel
  Estéfno" sugere "AVENIDA MIGUEL ESTÉFANO" (97%); "Marjory da Silva Prado" sugere "AVENIDA MARJORI
  PRADO" (74%).
- **O bairro não muda nada:** o mesmo código em dois bairros devolve o mesmo detalhe.
- Mais de um código para o mesmo nome: tenta até `max_candidatos` (cada detalhe é um GET grátis).
  Só "nenhum registro" em todos afirma o nada consta.
- 🔴 **Licença guardada por FAIXA (07/12/2026, caso real de cliente).** O Via Fácil registra a
  fachada por um número e o resto no complemento: "AVENIDA DOUTOR LINO DE MORAES LEME, 1082,
  complemento 1090" (AVCB 769422). A busca exata por 1084, 1086, 1088 ou 1090 responde "Nenhum
  registro", e o cliente que tinha AVCB recebia "não consta". O detalhe com **número vazio** lista
  todas as licenças da via (GET grátis, sem captcha; 24 na Lino de Moraes Leme, 51 na Av. Santa
  Catarina). Quando o número exato não tem registro, o provider lê essa lista e aceita a licença cujo
  complemento ABRANGE o número (`complementoAbrange`): número solto é a outra ponta da fachada, só do
  mesmo lado da via e até 50 números; "85 ao 91" é faixa escrita; lista ("698/700/702") e "e 1192"
  valem só aqueles números; CEP, outra rua, bairro e texto não abrangem nada. O bloco diz em que
  número a licença está ("registrada no nº 1082 (complemento: 1090), que abrange o nº 1086").
- **Sem licença no número, a mensagem cita até 3 licenças do mesmo lado a até 100 números**
  ("nos nº 1132 (CLCB Vigente), 1094 (AVCB Vigente) e 1082 (AVCB Vigente)") e sugere consultar
  pelo número ou pela rua da licença, porque imóvel de esquina costuma estar registrado pela outra
  rua. Segue `nao_encontrado` (cobrado: a consulta foi feita). Falha ao ler a lista não muda o nada
  consta do número.
- 🔴 **A consulta pública lista licenças VIGENTES** (medido 07/12/2026: 75 de 75 nas duas vias, nenhuma
  vencida). Por isso o nada consta diz "nenhuma licença vigente", nunca "nenhuma licença emitida": um
  AVCB vencido não aparece, e o cliente que tem o documento leria a frase antiga como erro nosso.

## Desfechos medidos (2026-10-01)

| Endereço | Desfecho |
|---|---|
| RUA ALFREDO PUJOL, 930, São Paulo | AVCB 830671, vigente, Residencial (A-1). Igual à revenda em 28/09 |
| AVENIDA PAULISTA, 1313 | AVCB 761079, vigente |
| AV PAULISTA, 1578 | nada consta |
| AV. JOSÉ DE SOUZA CAMPOS, 900, Campinas | nada consta |
| RUA QUE NAO EXISTE XYZ | `erro_participante`, R$ 0 |

⚠️ **O OCR erra bastante aqui** (linhas cruzando as letras): cerca de metade das tentativas, mesmo com
`minLength`/`maxLength` = 4. Por isso `tentativas_captcha` = 4 e a consulta leva de 6 a 18 s.
Melhoria possível: testar o CapSolver neste captcha.

## Chave irmã `avcb_imovel` (07/12/2026)

Mesma origem e mesmo provider (`bombeiros_sp`), outra ENTRADA: o endereço do imóvel vem digitado
(`imovel_logradouro`, `imovel_numero`, `imovel_cidade`), para PF e PJ, em vez da sede lida da
consulta cadastral. Cidade fora de SP é recusada antes de chamar (`foraDeCobertura`, sem cobrar).
Classe `AvcbImovelFonte` (estende `PmSpLicencaBombeirosFonte`), API `avcb-imovel-sp`
(`EspecificacaoAvcbImovel`). Aberta em 07/12/2026 depois da prova real (RUA ALFREDO PUJOL, 930
vigente; RUA QUE NAO EXISTE XYZ com estorno); ver [smokes](smokes.md). Testes:
`tests/Unit/Advocacia/AvcbImovelFonteTest.php`, `tests/Feature/Consultas/AvcbImovelCamposTest.php`,
`tests/Feature/Api/EspecificacaoAvcbImovelTest.php`.

## Código e testes

`App\Services\Consultas\Providers\BombeirosSpProvider` · `tests/Unit/Advocacia/BombeirosSpProviderTest.php`. As fixtures reais estão em `tests/Fixtures/BombeirosSp/`. O `TwoCaptcha::resolverImagem`
ganhou `min`/`max` (→ `minLength`/`maxLength`).
