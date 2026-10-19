---
status: concluido
atualizado: 2026-10-19
owner: OficialData
tags: [sefaz-mg, cnd, cdt, certidao, mtls, certificado-a1, mg, keycloak, oidc]
---

# CND estadual de MG direta — CDT da SEFAZ-MG por mTLS

> **Handoff escrito para quem NÃO estava na sessão.** Tudo marcado como MEDIDO foi exercido contra
> o portal real em 2026-08-28, com o e-CNPJ A1 da F D D. O que é hipótese está marcado como tal.

## 0. O que fazer, em uma frase

Construir a fonte `cnd_estadual_direta_mg`, que emite a CDT (Certidão de Débitos Tributários) da
SEFAZ-MG **em 4 chamadas HTTP a partir do próprio Laravel**, autenticando com o certificado A1 por
mTLS — sem InfoSimples, sem GOV.BR e **sem RPA**.

🔴 **Esta spec substitui a versão que vivia em `docs/plataforma/rpa/` e planejava um RPA.**
O RPA foi construído, exercido e **descartado**: o mesmo login fecha em `curl`, e a consulta é um
`GET` único. Ver §7 — o caminho por chromium fica registrado só como arqueologia.

## 1. Por que isto existe

A CND estadual de MG **vende hoje** (`cnd_estadual` com `uf=MG`) e **não entrega**. Os dois caminhos
pelo provedor estão fechados, cada um por um motivo diferente, e ambos foram MEDIDOS:

| Caminho | Estado medido em 2026-08-28 |
|---|---|
| InfoSimples + login GOV.BR | `620` **faturado R$ 0,28** — exige um acesso manual do titular do login no portal, uma vez, para autorizar. Depende de ato humano |
| InfoSimples + certificado A1 | `604` **não faturado** — os params `pkcs12_*` têm de vir cifrados no esquema deles, que não é público |
| **Direto no portal + A1 (esta spec)** | 🟢 **FIM A FIM MEDIDO.** Login fecha, CDT sai para terceiro, PDF vem junto. R$ 0 de provedor |

🔴 **A prova de que o `604` é da cifra deles, não do nosso certificado** — duas hipóteses testadas,
as duas de graça (`604` não é billable):

1. Reembalar o `.pfx` com AES-256 (abre no OpenSSL 3 sem `-legacy`): **mesmo `604`**.
2. Mandar `pkcs12_pass=x`, com 1 caractere e **sem certificado nenhum**: **mesmo `604`**.

O segundo caso encerra a questão: um valor de 1 caractere não tem o que "decriptar". O erro dispara
pela **presença** dos params. Não adianta mexer no certificado.

**Precedente direto:** `cnd_municipal_direta` (Piumhi/MG, WebCidadão) já sai do provedor e emite no
sistema da prefeitura, R$ 0. Ver [`webcidadao.md`](webcidadao.md).

## 2. O gate da fase 0, respondido: **a CDT SAI PARA TERCEIROS** 🟢

Era a pergunta que decidia o produto. Medido: com o certificado da F D D, a CDT foi emitida para
CNPJ de terceiro (CEMIG, `17.155.730/0001-64` → `Negativa`) e para CPF de terceiro. O portal expõe
`{"cnpjsVinculados":["63112970000107"]}`, mas essa lista **só pré-preenche o campo** — o backend
não a usa como trava.

O portal oferece **três alvos**, todos com campo livre:

| Alvo | Campo | Endpoint medido |
|---|---|---|
| EMPRESA | `cnpj` | `GET /api/consultar/cnpj/{cnpj}` |
| CIDADÃO | `cpf` | `GET /api/consultar/cpf/{cpf}` |
| PRODUTOR RURAL PF | `inscricaoEstadual` | `GET /api/consultar/ie/{ie}` |

🔴 **Consultar É emitir.** Cada `GET` gera uma certidão real, com código de autenticidade próprio e
validade de 90 dias. **Não existe dry-run** — a mesma chamada repetida devolve um código NOVO. Isso
tem duas consequências: não dá para "testar de graça sem emitir", e o comprovante que arquivarmos é
o da chamada que o cliente pagou, nunca o de uma sonda anterior.

## 3. O fluxo, MEDIDO — 4 chamadas

```
Portal:  https://cdt.fazenda.mg.gov.br      (SPA React; curl na raiz devolve só o shell)
Login:   https://acesso.fazenda.mg.gov.br   (Keycloak, realm `extranet`, client `cdt-frontend`)
```

**1 · GET do `authorize` com PKCE** (nenhum segredo de cliente; o client é público)

```
https://acesso.fazenda.mg.gov.br/realms/extranet/protocol/openid-connect/auth
  ?client_id=cdt-frontend
  &redirect_uri=https%3A%2F%2Fcdt.fazenda.mg.gov.br%2F
  &response_type=code&response_mode=fragment&scope=openid
  &state=<aleatório>&nonce=<aleatório>
  &code_challenge=<base64url(sha256(verifier))>&code_challenge_method=S256
```

Devolve o HTML do "Login Único". ⚠️ **O link do certificado está no HTML, mas em caminho RELATIVO** —
`grep` de URL absoluta não acha (custou uma rodada):

```
/realms/extranet/broker/certificate/login?client_id=cdt-frontend&tab_id=…&client_data=…&session_code=…
```

`tab_id` e `session_code` são efêmeros e só valem dentro dessa sessão. Bater naquela URL fora do
fluxo dá `400` — **isso é esperado, não é falha do certificado**.

**2 · GET desse link COM o certificado** (`--cert`/`--key`, cookie jar ligado, seguindo redirects).
É aqui que o mTLS acontece: o servidor pede o certificado no handshake.

```
303 /realms/extranet/broker/certificate/login
302 /realms/certificate/protocol/openid-connect/auth        ← este já traz um code=… ⚠️
302 /realms/extranet/broker/certificate/endpoint
302 https://cdt.fazenda.mg.gov.br/#state=…&code=<CODE>      ← o único que serve
```

⚠️ **O `code` volta no FRAGMENTO** (`response_mode=fragment`), não na query. Cliente HTTP que
descarta fragmento de `Location` perde o código — ler o header `Location` cru.

🔴 **NÃO pare no primeiro `code=` da cadeia.** O salto do meio também carrega um, e ele é do realm
INTERNO `certificate` — existe para o próprio `broker/certificate/endpoint` consumir. Mandá-lo ao
`token` do realm `extranet` devolve `400 {"error":"invalid_grant","error_description":"Code not
valid"}`. **O `curl` não expõe essa armadilha**: como ele segue a cadeia inteira com `-L`, gasta o
intermediário no caminho e só entrega o último. Foi o que quebrou a primeira versão em PHP
(2026-08-28) — a condição de parada tem de ser o DESTINO ser o `redirect_uri`, nunca a presença do
parâmetro.

**3 · POST do token**

```
POST /realms/extranet/protocol/openid-connect/token
grant_type=authorization_code & client_id=cdt-frontend & code=<CODE>
& redirect_uri=https://cdt.fazenda.mg.gov.br/ & code_verifier=<verifier>
```

**MEDIDO: `expires_in: 300` (5 min), `refresh_expires_in: 1800` (30 min), `token_type: Bearer`.**
O token foi reaproveitado para 4 consultas seguidas sem relogar. **Um login serve um lote inteiro** —
cachear o token (com folga, ~4 min) e só refazer o handshake quando expirar.

**4 · GET da consulta**, `Authorization: Bearer <access_token>`.

## 4. Contrato da resposta — MEDIDO

```json
{
  "codigoAutenticidade": "F954F411DAAF5CEF2BD4C72A4921DF3D",
  "dataEmissao": "28/08/2026",
  "dataValidade": "26/11/2026",
  "situacao": "Negativa",
  "identificacao": "17155730000164",
  "tipoIdentificacao": "CNPJ",
  "nomeIdentificacao": "COMPANHIA ENERGETICA DE MINAS GERAIS-CEMIG",
  "inscricaoEstadual": "-",
  "debitos": [],
  "certidao": {
    "nomeArquivo": "cdt_17155730000164_28_08_2026_145103.pdf",
    "tipoArquivo": "application/pdf",
    "conteudo": "<PDF inteiro em base64>"
  }
}
```

🟢 **O PDF vem EMBUTIDO na mesma resposta** — não há segunda chamada de download, não há URL
temporária que expira. O corpo tem ~350 KB. `ComprovanteArquivador` recebe os bytes direto, sem
baixar nada (diferente do RPA, que grava em arquivo e devolve caminho relativo).

- `dataValidade` = emissão + **90 dias** → a fonte é `FonteDocumentoVigente`.
- `situacao`: só **`Negativa`** foi observada. **`Positiva` e `Positiva com Efeito de Negativa` são
  HIPÓTESE** — não temos alvo com débito em MG para exercer. `debitos[]` presumivelmente se enche
  nesses casos; o veredito deve sair de `situacao`, nunca de `debitos` estar vazio (é a armadilha do
  [[project-falso-nada-consta-lista]]: relação ausente ≠ relação vazia).
- `inscricaoEstadual` veio `"-"` mesmo para a CEMIG. **Não usar esse campo para enriquecer a ficha**
  sem antes ver um caso em que ele venha preenchido.

**Códigos medidos:**

| HTTP | Corpo | Quando |
|---|---|---|
| `200` | payload acima | emitiu |
| `403` | `{"message":"Erro de permissão"}` | **CDT restrita ao contribuinte** (desde 2026-10-19). Regra publicada pela SEFAZ-MG: terceiro emite sem login a Negativa e a Positiva com efeito de negativa; a **Positiva** só sai para o próprio contribuinte (sigilo fiscal, certificado digital no SIARE). Vira `sucesso` com status `Restrita ao contribuinte` (âmbar, sem PDF, sem afirmar débito, não grava em `certidoes`). Casos: Banco do Brasil, MARBOI (lote 732) e Transportes Bem Vindo (lotes 1010/1027) |
| `400` | `{"message":"Erro de validação"}` | IE malformada |

✅ **Causa do `403` fechada em 2026-10-19** pela regra oficial acima ([mg.gov.br — Emitir CDT](https://www.mg.gov.br/servico/emitir-certidao-de-debitos-tributarios-cdt)). A mesma empresa do incidente de 19/10 também não tem negativa para terceiro no RS ([CSF RS](../../provedores/sefaz-rs/certidao-situacao-fiscal.md)). A investigação abaixo fica como histórico.

🔴 **`403` da MARBOI investigado em 2026-09-23 — é recusa da ORIGEM para aquele CNPJ, não do nosso acesso:**
- O titular do gov.br de sistema tentou À MÃO no portal: mesma tela *"Erro de permissão"*.
- Controle no mesmo dia: `07464960000151` (Piumhi, IE ativa em MG) emitiu `200` Negativa — ter IE em
  MG **não** explica o `403`, e o portal não mudou desde agosto.
- `GET /api/consultar/ie/{ie}` com a IE comum da empresa (`0010495220051`, via publica.cnpj.ws) →
  `400 Erro de validação` em qualquer formato: a porta de IE é só de produtor rural.
- `X-Environment` (o front manda `internet`): `internet` → mesmo `403`; `intranet` → `401`; outros →
  `500 Endpoint não encontrado`. Sem o header o comportamento é idêntico ao `internet`.
- `GET /api/solicitante/{papeis,cnpj,ie}` mostra o vínculo da sessão: só o CNPJ do titular do A1.
  Hipótese em aberto: a origem só libera o CNPJ recusado para quem é vinculado a ele (empresa ou
  contador). Caminho de entrega: o próprio contribuinte emite com o acesso dele.

✅ **CNPJ de fora de MG emite** (2026-09-23): `56012420000142` (CAFE UTAM S A, matriz em SP, sem IE em MG) saiu `200`, Negativa. Pela tela o caminho só é escolhido quando a UF do cadastro é MG — empresa de outra UF não chega aqui.

## 5. O certificado

```
Arquivo (host):  storage/app/private/certificados/sistema/fdd-63112970000107.pfx
Senha:           070802   (também em `.env`)
Titular:         CN=F D D SERVICOS LTDA:63112970000107
Emissor:         CN=Autoridade Certificadora SERPRORFBv5   ← EXATO, sem sufixo
Validade:        24/08/2026 → 24/08/2027
```

🔴 **`openssl_pkcs12_read` do PHP NÃO abre certificado ICP-Brasil neste contêiner.** O OpenSSL 3
recusa `RC2-40-CBC` (cifra legada que a ICP-Brasil ainda usa) sem o provider `legacy`, e o
`openssl.cnf` vem da IMAGEM. O sintoma ENGANA: devolve *"senha incorreta ou arquivo inválido"* para
senha certa e arquivo válido.

✅ **Corrigido em 2026-08-28** em `CertificadoDigitalService::certificadoPem()`: tenta a extensão
primeiro e cai para a CLI com `-legacy`. A senha vai por `-passin env:`, nunca em `argv` (argumento
de processo é legível por qualquer um com `ps`).

O PEM que sai daí serve direto no cliente HTTP: `curl --cert cert.pem --key cert.pem` (chave e cadeia
no mesmo arquivo). No Laravel é `Http::withOptions(['cert' => …, 'ssl_key' => …])`.

## 6. O que ainda NÃO foi medido

- [ ] `situacao` diferente de `Negativa`, e o formato de `debitos[]` quando há débito
- [ ] Limite de chamadas / throttle da origem. Nada apanhou em ~8 emissões seguidas, mas ninguém
      procurou o teto
- [ ] O que o `403 Erro de permissão` significa de fato
- [ ] Se `refresh_token` renova sem repetir o handshake mTLS (provável, não exercido)
- [ ] Se a IE de produtor rural tem formato próprio (o `400` foi contra IE inventada)

## 7. O caminho por RPA — construído, exercido e DESCARTADO

Fica registrado porque a receita funciona e pode servir a outro portal mTLS. **Não use aqui.**

O chromium do Linux lê certificado de cliente de um banco NSS, não de arquivo:

```bash
apt-get install -y libnss3-tools
certutil -d sql:$HOME/.pki/nssdb -N --empty-password
pk12util -i cert.pfx -d sql:$HOME/.pki/nssdb -w senha.txt
```

E precisa da política `AutoSelectCertificateForUrls` em `/etc/chromium/policies/managed/*.json`,
senão o chromium abre o seletor de certificado — modal, invisível ao puppeteer, e a corrida trava
até o timeout **sem erro legível**.

🔴 **O `CN` do filtro da política é o do EMISSOR e tem de bater LETRA POR LETRA.** O nickname que o
`certutil -L` lista (`Autoridade Certificadora SERPRORFBv5 - ICP-Brasil`) **não é** o CN
(`Autoridade Certificadora SERPRORFBv5`). Com o sufixo errado a política carrega, aparece como
"Mandatory OK" em `chrome://policy`, e ainda assim o seletor abre — o sintoma é indistinguível de
"não tem certificado". Tirar o CN de `certutil -L -n "<nickname>"`, nunca da lista.

⚠️ `chrome://policy` **não mostra nada por `innerText`** — a tabela vive em shadow DOM. Conferir com
travessia recursiva de `shadowRoot`, ou a conclusão "a política não carregou" sai errada.

Tudo isso foi removido do `oficialdata-rpa-1` depois da medição: o contêiner está de volta ao estado
da imagem, sem `nss-tools`, sem política e sem banco NSS com chave privada dentro.

**Evidência da medição:** `storage/app/rpa/recon-mg/` (capturas das telas + `apis.json` com os
corpos das respostas).

## 8. Fases

| # | Fase | Entrega |
|---|---|---|
| ~~0~~ | ~~Reconhecimento~~ | ✅ **FEITO 2026-08-28.** Gate respondido: sai para terceiro |
| ~~1~~ | ~~`SefazMgSessao`~~ | ✅ `app/Services/Consultas/SefazMg/SefazMgSessao.php` — os 3 passos do login, PKCE, redirects seguidos à mão, token em cache com TTL derivado do `expires_in` e trava contra login concorrente |
| ~~2~~ | ~~A `Fonte` e o provider~~ | ✅ `CndEstadualDiretaMgFonte` + `SefazMgCdtProvider`, registrados no `AppServiceProvider`, no `ProviderResolver` e nos 4 pontos do presenter. `FonteDocumentoVigente` (90 dias); o PDF vai do `certidao.conteudo` direto ao `ComprovanteArquivador` |
| ~~4~~ | ~~Roteamento~~ | ✅ `ProcessarConsultaJob` troca a instância quando `uf=MG`, como já faz com Piumhi — **atrás do gate de `pronta()`** (ver §8.1) |
| ~~3~~ | ~~Venda~~ | ✅ **LIGADA em produção 2026-08-28.** `cnd_estadual_direta_mg` no `.env`, `config:cache` nos 5 contêineres, `queue:restart`. Fora da vitrine de propósito: é caminho de execução, não card |

### 8.1 Como ela foi ligada (feito em 2026-08-28)

`pronta()` exige dois gates ao mesmo tempo — liberação de produto **e** certificado configurado. `pronta()` exige dois gates ao mesmo tempo — liberação de
produto **e** certificado configurado —, e o roteamento do job só troca a instância se ela estiver
pronta. Isso é de propósito: a `cnd_estadual` do provedor EXISTE para MG (ela só não entrega), então
trocar por um caminho não liberado seria substituir uma falha que explica por uma que não explica.

⚠️ **O `.env` é bind mount de ARQUIVO, montado `:ro` nos contêineres** — editar de dentro dá
*"Read-only file system"*, e `sed -i` no host renomeia um temp por cima, troca o inode e faz os
contêineres pararem de ver o arquivo. Editar no HOST preservando o inode (`open(p,'r+')` +
`truncate`), e conferir com `stat -c %i` **dentro** de cada contêiner.

```bash
# 1. liberar (CSV que soma à lista validada)
ADVOCACIA_FONTES_PUBLICAS_LIBERADAS=...,cnd_estadual_direta_mg

# 2. config:cache nos TRÊS contêineres — cada um tem o próprio bootstrap/cache
docker exec -u www-data oficialdata-app-1       php artisan config:cache
docker exec -u www-data oficialdata-worker-1    php artisan config:cache
docker exec -u www-data oficialdata-scheduler-1 php artisan config:cache

# 3. 🔴 reciclar o worker: o FonteRegistry é montado no BOOT do processo longo
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan queue:restart
```

⚠️ **O smoke aqui EMITE.** Não existe consulta de conferência nesta origem: a primeira execução em
produção já gera uma certidão real em nome da F D D. Guardar a saída em arquivo
([[feedback-smoke-pago-salvar-saida]]) vale igual, mesmo a origem sendo gratuita — repetir para
reler é outro ato no órgão.

## 9. Decisões em aberto para o dono

1. **O certificado é da F D D SERVIÇOS, não da OficialData.** É a F D D que passa a assinar as
   emissões perante a SEFAZ-MG, e cada consulta deixa rastro nominal lá. Se as duas não forem a
   mesma coisa na prática, isso é decisão de negócio.
2. **A porta de CPF devolve o NOME de qualquer pessoa física com cadastro em MG**, sem consentimento
   do titular — é certidão pública, mas o alcance é o de uma fonte de dado pessoal. Decidir se
   `cnd_estadual_direta_mg` para CPF entra em `advocacia.fontes_sensiveis` (exigindo finalidade
   declarada, como antecedentes e mandado — ver [[project-consultas-fonte-sensivel-lgpd]]).

## 10. Log

- **2026-08-28** — ⚠️ Os lotes de validação não apareciam no histórico: foram criados com o
  `cliente_id` do participante, que é a **empresa própria**, e `consultaCnpjLotesQuery()` filtra
  `whereDoesntHave('cliente', is_empresa_propria)` de propósito. Lote avulso real nasce com
  `cliente_id = null`. Erro do script de validação, não do produto — corrigido nos dois lotes.
- **2026-08-28** — 🟢 **LIGADA EM PRODUÇÃO.** `.env` (inode preservado), `config:cache` em app +
  3 workers + scheduler, `queue:restart`. Provada pela FILA no **lote 452** — worker de verdade,
  com registry recarregado, roteou para a via direta e entregou `Negativa` com PDF arquivado. Era o
  modo de falha do lote #423 (worker com registry velho fecha o lote em 0 s e cobra sem entregar);
  aqui não aconteceu. Fila zerada, nenhum job falho. Produção respondendo 200.
- **2026-08-28** — **Lote 451: consulta real, persistida, no histórico do user 1** (participante
  `QUEIJOS PIUMHI LTDA - EPP`, o único alvo de MG da conta). Roteou para a via direta, gravou
  resultado, arquivou o PDF em `comprovantes/1/2026/08/` e registrou a **certidão #59** com
  `valida_ate = 2026-11-26` — ou seja, já entra nos alertas de vencimento. Cobrança R$ 0: validação
  técnica não é venda. 🔴 A tela expôs um defeito: a chave VENDIDA (`cnd_estadual`) desenhava um
  segundo card *"ainda não foi realizada"* ao lado do card entregue, com um chip cinza igual na
  fita. Corrigido com o mapa `CAMINHOS_DIRETOS` no presenter — **a `cnd_municipal` tinha o mesmo
  defeito desde 2026-08-27** e nunca fora renderizada num teste.
- **2026-08-28** — 🟢 **SMOKE REAL DO CAMINHO PHP: PASSOU.** CEMIG, `Negativa`, validade 26/11/2026,
  PDF de 268 KB com brasão, QR e código de autenticidade batendo com o `raw`. Login 19,7 s, consulta
  5,5 s, e a **2ª consulta reusou o token** (4,9 s, sem relogar) com código de autenticidade
  DIFERENTE — a prova prática de que consultar é emitir. A primeira tentativa falhou em
  `invalid_grant: "Code not valid"` e revelou a armadilha do **`code` do meio da cadeia** (§3, passo
  2): o `curl` a escondia. Corrigido, com teste de regressão, e o `token` agora registra
  `error`/`error_description` — um `400` seco não distingue PKCE errado de code inválido.
- **2026-08-28** — **Fases 1, 2 e 4 entregues.** `SefazMgSessao` (login mTLS + PKCE + cache do
  Bearer), `SefazMgCdtProvider` (uma chamada, PDF em base64, `401` reloga uma vez) e
  `CndEstadualDiretaMgFonte` (CPF e CNPJ, `FonteDocumentoVigente` de 90 dias), com o roteamento por
  UF no `ProcessarConsultaJob`. `CertificadoDigitalService::pemParaMtls()` extrai certificado **e
  chave** com o mesmo resgate `-legacy`. 25 testes novos; a fonte **nasce desligada** (§8.1). De
  quebra, o card de certidão passou a mostrar o **Contribuinte** — o titular não aparecia, o que
  também deixava a `cnd_municipal_direta` sem o nome de quem a certidão certifica.
- **2026-08-28** — **Fase 0 executada e spec reescrita.** O RPA foi montado (NSS + política) e
  chegou logado ao CDT; o gate foi respondido: **a CDT sai para terceiro**. Aí a inspeção da rede
  mostrou que a consulta é **um `GET` que já traz o PDF em base64** — e o login inteiro foi
  refeito em `curl`, do `oficialdata-app-1`, fim a fim. O RPA saiu do desenho. Doc movido de
  `plataforma/rpa/` para `plataforma/camada-consultas/`. Nada construído em código ainda.
- **2026-08-28** — Spec criada como plano de RPA. Medido que o portal usa mTLS e que o handshake com
  o e-CNPJ A1 fecha; medido que o caminho InfoSimples+A1 está bloqueado pela cifra deles (`604`,
  provado com `pkcs12_pass=x`).
