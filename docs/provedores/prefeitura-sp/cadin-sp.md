---
status: concluido
atualizado: 2026-10-01
owner: OficialData
tags: [cadin, prefeitura-sp, captcha-imagem, http-direto, caminho-proprio]
---

# CADIN Municipal de São Paulo (caminho próprio de `pref_sp_cadin`)

> **Não é RPA.** É HTTP direto, com captcha de imagem lido pelo 2Captcha, como no
> [BCB](../banco-central/bcb-valores-receber.md). **NO AR desde 2026-10-01** (`cadin_sp`, default em
> `consultas.pref_sp_cadin_provider`). Antes saía pela revenda (`pref/sp/sao-paulo/cadin`, R$ 0,20).
> Agora custa cerca de R$ 0,01 de OCR por tentativa. Reverter: `CONSULTAS_PREF_SP_CADIN_PROVIDER=infosimples`.

## Origem

`https://www3.prefeitura.sp.gov.br/cadin/Pesq_Deb.aspx`: ASP.NET WebForms, sem login, aberto ao
IPv4 da VPS.

1. `GET Pesq_Deb.aspx` devolve o cookie `ASP.NET_SessionId`, o `__VIEWSTATE`/`__EVENTVALIDATION`
   e o `<img src="CaptchaImage.aspx?guid=…">`.
2. `GET CaptchaImage.aspx?guid=…` devolve um PNG de 4 caracteres em maiúsculas. O 2Captcha
   (`TwoCaptcha::resolverImagem`) acertou **9 de 9 de primeira** em 2026-10-01.
3. `POST Pesq_Deb.aspx` leva os campos ocultos, mais `txt_CNPJ` (COM máscara), `txtimg` (em
   maiúsculas), `cmd_Pesq=Pesquisar` e `txt_Esconde=cnpj|cpf`.

🔴 **`PageProdamSPPosicao` vazio derruba a origem em HTTP 500**, com captcha certo ou errado. O
navegador manda `Form=0;0/`. Achado comparando campo a campo com o POST real do Chrome (capturado
no `rpa-1` com puppeteer). O `consentimento:__tokencac` **não** vai: o navegador não o envia.

## Desfechos medidos (2026-10-01)

| Alvo | Tela | Desfecho |
|---|---|---|
| Petrobras `33000167000101` | `lbl_Result` "Foram encontradas 139 pendências … CNPJ Raiz" + tabela `dg_Dados` com 2 órgãos (PGM 110, Tributos Imobiliários 29) | positivo |
| Univen `67276923000141` | "Foi encontrada 1 pendência" | positivo |
| CPFL `33050196000188` | `lbl_NaoAchou` "NÃO FORAM ENCONTRADAS PENDÊNCIAS PARA O CNPJ …" | `nao_encontrado` (612) |
| captcha errado | `alert('Informe corretamente os Caracteres!')` | novo desafio, até `tentativas_captcha` |
| POST sem `PageProdamSPPosicao` | HTTP 500 "Runtime Error" | `retry` |

⚠️ A consulta é pelo **CNPJ raiz**: cobre todas as filiais, e a frase da origem diz isso. Ela vai
inteira em `mensagem`.

Os positivos foram achados cruzando com a base PGFN (UF SP, dívida federal > R$ 5 mi): 3 de 6.

## O que fica de fora

- **"Gerar Comprovante"** (comprovante oficial, com autenticidade conferível em `Pesq_Comprovante.aspx`):
  existe na tela e não foi integrado. Hoje o comprovante é a página coletada (`ColetaPaginasDaOrigem`).
  É candidato natural a melhoria.
- **Paginação da `dg_Dados`:** a tabela tem um paginador, mas é uma linha por órgão, e até agora só
  apareceu página 1.

## Código e testes

`App\Services\Consultas\Providers\CadinSpProvider` · `tests/Unit/Advocacia/CadinSpProviderTest.php`
(14 testes, com o OCR mockado). As fixtures reais estão em `tests/Fixtures/CadinSp/`, com o JWT do
componente de consentimento removido.
