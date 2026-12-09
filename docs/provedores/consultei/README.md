---
status: pendente
atualizado: 2026-12-09
owner: Felipe
tags: [provedor, consultei, contrato, veicular, credito]
---

# Consultei: contrato da API

> **Catálogo e preços: [`catalogo.md`](catalogo.md).** Ledger de chamadas pagas: [`smokes.md`](smokes.md).
> Levantado em 2026-12-09 **sem nenhuma chamada paga**. Tudo marcado "a confirmar" depende da
> documentação da API, que ainda não temos (§2).

Bureau revendedor de consultas veiculares, cadastrais, de crédito e jurídicas, com painel web em
`https://app.iconsultei.com.br` (white-label da Credintegra, ASP.NET WebForms atrás de Cloudflare,
versão 2.3.3). Em 2026-10-07 a Sollos foi escolhida no lugar dela para crédito e cadastral
(`../sollos/catalogo.md`); a Consultei voltou à mesa em 2026-12-09 pelo grupo **veicular**, em
especial a busca de veículos por CPF/CNPJ (código 1027).

## 1. Credenciais

No `.env` de produção, seção "Provedores pagos e chaves de API", nunca em repo, doc ou log:

| Chave | O que é |
|---|---|
| `CONSULTEI_API_KEY` | Chave da API (64 caracteres), recebida em 2026-12-09 |
| `CONSULTEI_LOGIN` / `CONSULTEI_SENHA` | Login do painel. A senha foi trocada em 2026-12-09 porque o painel obriga a troca no 1º acesso |

`CONSULTEI_API_KEY` e `CONSULTEI_SENHA` são neutralizadas no serviço `app-test` do
`docker-compose.yml` (`teste-sem-acesso`), como toda credencial paga.

## 2. API: o que se sabe e o que falta

- `https://api.iconsultei.com.br` existe e responde **200 com uma página "Não autorizado"** para
  qualquer caminho (`/`, `/swagger`, `/help`, `/api/v1`, `robots.txt`). Os `*.asmx` respondem
  `302`. Sem a doc, cada caminho é palpite.
- **A documentação NÃO está no painel** (conferido em 2026-12-09 em todas as telas: consultas,
  autorizações, review, relatórios, financeiro, usuários e minha conta) **nem publicada na web**
  (busca sem resultado; `iconsultei.com.br` é um WordPress de 2 páginas).
- Não chutar endpoint com a chave: sem a doc não dá para saber qual chamada executa (e cobra) uma
  consulta. **Pedir à Consultei a documentação da API** (URL, auth, envelope, códigos de erro,
  se "nada consta" cobra, e se o código do produto é o `HfCodigoProduto` do painel).
- Candidato a identificador de produto: o `HfCodigoProduto` de cada ficha do painel (ex.: 1027 =
  veículos por CPF/CNPJ). A confirmar.

## 3. Painel (o que funciona hoje)

- Login: `POST https://app.iconsultei.com.br/` com `__VIEWSTATE`, `__VIEWSTATEGENERATOR`,
  `__EVENTVALIDATION` da página e os campos `ctl00$ContentPlaceHolderBody$txtLogon`,
  `ctl00$ContentPlaceHolderBody$Txtpassword` e `ctl00$ContentPlaceHolderBody$Buttonsubmit=Entrar`.
  Sem captcha no 1º acesso (a página carrega o script do reCAPTCHA, mas não exibe o widget).
- Pegadinha: a sessão cai (vai para o login ou `sessao-encerrada.aspx`) ao abrir uma URL que não
  existe. Navegar só por links do próprio painel.
- Cada consulta é uma ficha `restrito/painel-controle/consultas/default.aspx?info=..&_def=..` com
  o formulário e o botão `Consultar/Processar`. **Clicar no botão executa e cobra.**
- Conta **pré-paga**. Saldo em 2026-12-09: **R$ 0,00**, sem compra, sem consulta no histórico.

## 4. Decisão pendente

Antes de qualquer teste pago: (1) a documentação da API; (2) saldo na conta; (3) o "ok" do Felipe
para UMA chamada do 1027 (R$ 25,20) num alvo de comparação (ver `smokes.md`).
