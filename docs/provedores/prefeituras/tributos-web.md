---
status: em-andamento
atualizado: 2026-11-29
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, tributos-web]
---

# Tributos Web (Smarapd/SIL): certidão de débitos do imóvel

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md)

Sistema tributário municipal da Smarapd/SIL. Atende a chave `cnd_imovel_municipal` (certidão de
débitos do IMÓVEL pela inscrição imobiliária), provider `tributos_web`, chamado pelo roteador
`prefeitura_imovel` desde 27/11/2026 (o mesmo que leva SP e BH; ver [README](README.md)). Código:
`App\Services\Consultas\Providers\TributosWebProvider` e
`App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte`.

## Por que este sistema primeiro

Não existe API nacional de IPTU, e a revenda não cobre: a InfoSimples tem 10 slugs de IPTU, todos
restritos, nenhum no ES. A escala é por fornecedor de software tributário, não por cidade. No censo
dos sites das 1.000 maiores cidades (26/11/2026), o Tributos Web foi o fornecedor de maior população
entre os identificados: 23 cidades, 4,7 mi de habitantes, 18 em SP e 4 no ES (Vila Velha, Serra,
Cariacica, Guarapari).

🔴 **Ele roda no domínio da prefeitura**, não num host do fornecedor
(`https://tributacao.vilavelha.es.gov.br/tbw/loginWeb.jsp`). Busca por domínio do fornecedor não o
encontra; a assinatura é o caminho `…/loginWeb.jsp?execobj=ServicosWebSite`.

## Cobertura

`config('consultas.cnd_imovel_municipal.municipios')`, chave `uf:cidade-normalizada`:

| Município | `base_url` | Estado |
|---|---|---|
| Vila Velha/ES | `https://tributacao.vilavelha.es.gov.br/tbw` | **aberto** em 28/11; certidão real nº 273801/2026 |
| Cariacica/ES | `https://sistemas.cariacica.es.gov.br/tbw` | **inativo** (`CND_IMOVEL_CARIACICA_ATIVO`, padrão `false`): mesma aba, MAS com o campo do dono (abaixo); 2 inscrições de leilão deram "Nenhum cadastro foi encontrado." em 29/11 |
| Mogi das Cruzes/SP | `https://servicos.mogidascruzes.sp.gov.br/tbw` | **inativo** desde 29/11: campo do dono; "Cadastro de Imobiliário/Contribuinte não localizado!!" em 2 inscrições |
| Itaquaquecetuba/SP | `https://itaquaquecetuba.siltecnologia.com.br` (sem `/tbw`) | **inativo** desde 29/11: campo do dono; máscara da inscrição `#####-##-##-####-##-###`; não localizado em 2 inscrições |
| Sertãozinho/SP | `https://pmsertaozinho.smarapd.com.br/tb` | **inativo** desde 29/11: campo do dono; não localizado em 2 inscrições |
| Cubatão/SP | `https://smarweb.cubatao.sp.gov.br/tbw` | **inativo** desde 29/11: campo do dono; não localizado em 2 inscrições |
| Serra/ES | `https://tributacao.serra.es.gov.br:8080/tbserra` | **inativo**: HTTPS com cadeia de certificado incompleta (curl 60). Não desligar verificação de TLS para buscar documento oficial |
| Guarapari/ES | `http://servicos-tributario.guarapari.es.gov.br:8080/tb` | fora: versão antiga, `execobj=ServicoCertidaoNegativaContrib`, sem medição |

Município novo do mesmo sistema = uma linha no mapa.

### Variante com o documento do dono (sondada em 29/11/2026, provada em 30/11/2026)

Mogi das Cruzes, Itaquaquecetuba, Cariacica, Sertãozinho e Cubatão têm a mesma aba
`tabCertNegImovel` (prefixo `i25`, captcha de imagem), mas com um campo a mais, **`i25cnpj`**,
rotulado "CNPJ/CPF do Proprietário, Compromissário, Posseiro ou Responsável". O JavaScript não o
exige. Com o campo vazio, as 10 inscrições de anúncio de leilão (2 por cidade) voltaram "Cadastro
de Imobiliário/Contribuinte não localizado!!" (Cariacica: "Nenhum cadastro foi encontrado.").
**Provado em 30/11/2026: o servidor procura o PAR inscrição + documento do dono.** Mesma inscrição de
Mogi das Cruzes (imóvel de leilão de banco): com o CNPJ do banco dono, "Foram detectadas restrições,
favor verificar as pendências…"; com outro CNPJ ou vazio, "não localizado". Em Cariacica, imóvel da
Caixa com o CNPJ da Caixa: "Foram encontradas restrições". As duas respostas são recusa por débito
(IPTU atrasado de imóvel de leilão), tratadas como Positiva sem documento.

O driver manda o CPF/CNPJ do alvo em `{p}cnpj` só quando a tela tem o campo (o documento do alvo vai
em `documento_proprietario` para todo sistema e os outros o ignoram). Tela com o campo e alvo sem
documento: `fatal` antes do captcha. Com o campo, "não localizado" ganha a dica de conferir se o
documento consultado é o do dono. No R2 o alvo é o vendedor; na tela e na API, o documento
consultado. **As 5 seguem fechadas até uma emissão real** (falta um imóvel sem débito com dono
conhecido).

Diferença a medir junto: no retorno `true¬{id}`, o JS dessas cidades chama
`toNewWin(null, "finalizar", "checkExecRel," + id)` direto, sem o `checkrel` + `ExecRel` de Vila
Velha.

Outras do censo (sondagem por GET, R$ 0): Serra, São Caetano do Sul e Bertioga com cadeia TLS
incompleta; Bauru e Hortolândia com a aba atrás de identificação (nome, e-mail, celular); Guarapari,
Itatiba, Ituiutaba, Ourinhos, Nova Odessa, Pederneiras, Itápolis e Ituverava na versão antiga `/tb`
(`ServicoHome`); Itapevi (502), Ribeirão Pires e Olímpia (tempo esgotado) fora do ar na sondagem.

## Contrato (medido em Vila Velha, 26/11/2026)

Sem login. Tudo na mesma sessão (cookie `JSESSIONID`).

1. `GET {base}/loginWeb.jsp?execobj=ServicosWebSite&tab=tabCertNegImovel` → HTML da aba
   "Certidão Negativa de Imóvel". `<form action='/tbw/servlet/controle' id='form'>`, campos
   `{p}inscricao` e `{p}captchafield`, botão `{p}btngerar`, onde `{p}` é o prefixo da aba (`i25` em
   Vila Velha e Cariacica). O provider lê o prefixo do `id` do botão.
2. `GET /tbw/getCaptcha.jpg` → JPEG de 5 caracteres. Captcha de IMAGEM (não reCAPTCHA), resolvido
   por `CapSolver::resolverImagem` (`ImageToTextTask`).
3. `POST {action}` (`application/x-www-form-urlencoded`), corpo
   `cmd=&parametros=&submitedType=fastSubmit&tag={p}btngerar&` + os inputs do form (menos rádio,
   checkbox e botão) com `{p}inscricao` e `{p}captchafield` preenchidos. Resposta em texto puro:
   - `false¬Nenhum cadastro foi encontrado.` (inscrição inexistente, medido);
   - `false¬Texto da imagem incorreto.` (captcha errado, medido);
   - `true¬CertidaoNegativadeDebito` (pedido aceito: o `{id}` é o NOME do relatório; medido em
     28/11/2026).
4. `POST {action}` `cmd=checkrel&parametros={id}&submitedType=fastSubmit&tag=` **mais todos os
   campos do formulário** (inscrição e captcha inclusos) → `true`. Sem os campos o servlet responde
   `<error>null</error>`: foi o que derrubou a primeira tentativa do provider.
5. `POST {action}` `cmd=finalizar&parametros=ExecRel,{id}&submitedType=toNewWin&tag=` mais os campos
   → `302` para `/tbw/resultados/{código}.pdf` (o cliente HTTP segue). O provider exige `%PDF`.

Medido em 28/11/2026 no Chrome do rpa (reconhecimento) e emitido: Vila Velha, inscrição
`04.06.026.1173.000`, "CERTIDÃO NEGATIVA DE DÉBITOS PARA COM A FAZENDA PÚBLICA MUNICIPAL" nº
273801/2026, válida até 28/12/2026. O `CertidaoPdfParser` lê o texto fora de ordem: a data de
validade vem ANTES do rótulo "Esta Certidão é valida até", e o número aparece como "Número da
Certidão:". As expressões do provider cobrem as duas ordens.

Tempo medido: página 0,3 s, captcha 0,9 s, envio 0,3 s.

## Desfechos na fonte

| Origem | Provider | Bloco | Cobra |
|---|---|---|---|
| PDF emitido | `sucesso` | status lido do texto do PDF; sem tipo legível = `INDETERMINADO` | sim |
| "Nenhum cadastro…" | `nao_encontrado` | `NAO_ENCONTRADA` (não é negativa) | sim |
| Recusa citando débito/dívida/pendência | `sucesso` | `Positiva`, `emitida=false`, frase da origem | sim |
| Captcha recusado nas 2 tentativas | `retry` | nenhum | não |
| Outra frase | `fatal` + `origemRespondeu` | nenhum | não |
| Sem `%PDF` depois do `true¬{id}` | `retry` | nenhum, página arquivada | não |

⚠️ A frase da recusa por débito ainda não foi vista; o casamento por palavra é provisório.

## Regras

- A inscrição pedida precisa aparecer no texto do PDF (com ou sem pontos); senão `retry`, nunca
  entrega.
- O imóvel é a inscrição **e o município do imóvel** (`municipio_imovel`, `uf_imovel`). Sem
  fallback para o município do cadastro da pessoa: a numeração é local e o mesmo número em outra
  prefeitura é outro imóvel.
- Não grava em `certidoes`: o registro canônico é por documento da pessoa, e dois imóveis do mesmo
  vendedor se sobrescreveriam.
- Custo nosso: ~US$ 0,0008 por captcha, até 2 por consulta. Origem gratuita.
- Preço (Felipe, 26/11/2026): **R$ 4,90 para o Gratuito**, a faixa da CND municipal da pessoa.
  Quem decide é `advocacia.precos.cnd_imovel_municipal`: sem ela a etapa `imoveis` põe a fonte na
  categoria `simples` e a tela mostrava R$ 2,99 (o 4,90 de `consultas.fontes` só alimenta
  `custoCreditos()`, lido pelo retry). Planos da escada pagam com o desconto sobre os 4,90 acima da
  cota. Referência de mercado: prefeitura emite de graça online; intermediários R$ 24,90 a R$ 187.
  "Nenhum cadastro" (inscrição errada) cobra, como toda resposta da origem.
- Gate: `cnd_imovel_municipal` em `advocacia.fontes_publicas_liberadas`, aberto em 28/11/2026; cada
  cidade por `ativo` no mapa. Na vitrine desde 28/11/2026 (Registro de imóveis): a cidade vem de uma lista
  fechada (`imovel_prefeitura`, chave do mapa) e a inscrição como no carnê. API e R2 a seguir.

## Pendências

- [x] Emissão com inscrição real (28/11/2026, Vila Velha): `checkrel` e `finalizar` exigem os campos do formulário; PDF de certidão negativa lido.
- [ ] Recusa por débito (positiva) e Cariacica com inscrição real.
- [x] Variante com o documento do dono: provada em 30/11/2026 (Mogi e Cariacica), `{p}cnpj` com o documento do alvo.
- [ ] Abrir as 5 da variante: emissão real com um imóvel sem débito e dono conhecido; ao abrir, a tela e a doc da API dizem que o CPF/CNPJ consultado tem de ser o do dono.
  🔴 No mesmo commit, corrigir a doc da API: `EspecificacaoCertidaoIptu::parametros()` diz que o `cpf_cnpj`
  "não é enviado à prefeitura", o que deixa de ser verdade para essas 5 (e vale conferir a nota de privacidade).
- [x] Preço decidido em 26/11/2026: R$ 4,90 (ver Regras).
- [x] Abrir a fonte, depois da emissão real (28/11/2026: Vila Velha; Cariacica fica inativa até a sua).
- [ ] Ligar ao R2: inscrição + município do imóvel no pedido, certidão no bloco da prefeitura, sai do checklist.
- [ ] Serra: resolver a cadeia TLS com a intermediária correta. Guarapari: medir a versão antiga.
- [x] Cidades do mesmo sistema persistidas em [cobertura-iptu.md](cobertura-iptu.md) (censo de 29/11/2026, 28 cidades) e sondadas acima.
