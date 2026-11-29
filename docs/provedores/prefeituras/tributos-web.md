---
status: em-andamento
atualizado: 2026-11-28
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
| Cariacica/ES | `https://sistemas.cariacica.es.gov.br/tbw` | **inativo** (`CND_IMOVEL_CARIACICA_ATIVO`, padrão `false`): mesma aba e campos conferidos por GET, falta emissão real |
| Serra/ES | `https://tributacao.serra.es.gov.br:8080/tbserra` | **inativo**: HTTPS com cadeia de certificado incompleta (curl 60). Não desligar verificação de TLS para buscar documento oficial |
| Guarapari/ES | `http://servicos-tributario.guarapari.es.gov.br:8080/tb` | fora: versão antiga, `execobj=ServicoCertidaoNegativaContrib`, sem medição |

Município novo do mesmo sistema = uma linha no mapa.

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
- [x] Preço decidido em 26/11/2026: R$ 4,90 (ver Regras).
- [x] Abrir a fonte, depois da emissão real (28/11/2026: Vila Velha; Cariacica fica inativa até a sua).
- [ ] Ligar ao R2: inscrição + município do imóvel no pedido, certidão no bloco da prefeitura, sai do checklist.
- [ ] Serra: resolver a cadeia TLS com a intermediária correta. Guarapari: medir a versão antiga.
- [ ] As 18 cidades de SP no mesmo sistema (endereços levantados no censo de 26/11, ainda não persistidos no repositório).
