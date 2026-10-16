---
status: concluido
atualizado: 2026-10-16
owner: OficialData
tags: [spu, imoveis-uniao, recon, http-direto, caminho-proprio]
---

# SPU — Dados Cadastrais de Imóvel da União (caminho próprio de `spu_dados_imoveis`)

> **Não é RPA.** A origem responde a HTTP puro, sem login e sem captcha — mesmo caso da
> [CETESB](../cetesb/cetesb.md) e do [SIAM-MG](../semad-mg/siam-mg.md). Na abertura da Fase 0
> (30/09/2026), a fonte usava a revenda `sefaz/spu/dados-imoveis` (R$ 0,19 medido). Em16/10/2026,
> o registry em produção declara `spu_cadastro`; formulário público aprovado no canário, sem nova
> consulta por documento. Fase 0 custou **R$ 0,00**.

## Onde está a origem

A página pública da InfoSimples aponta `sistema.patrimoniodetodos.gov.br/requerimento/38`. Esse
portal (Angular, hCaptcha nos formulários próprios) **não é a origem**: o serviço 38 é do tipo
"link" — `GET /servicos/api/portal/servico/38` devolve
`"formularioWeb": {"nomeFormulario": "Serviço do Tipo Link"}` e
`"link": "https://atendimentovirtual2.spu.planejamento.gov.br/Cadastro/Cad_ConsPedido.asp"`.

A origem real é o **ASP legado do SPUnet**, sem captcha, sem sessão obrigatória, ISO-8859-1.

## Contrato medido (CNPJ da Petrobras, o mesmo do smoke pago de 2026-07-30)

| Passo | Pedido | Resposta |
|---|---|---|
| 1 | `POST Cadastro/Cad_ConsPedido.asp` · `SelRIP=CPF\|CNPJ\|SIAPA` · `TextRip=<só dígitos>` · `OK=+OK+` | `302` → `Dados_Cadastro.asp?CPFCNPJ=…&Municipio=0000&Parametro=CNPJ` |
| 2 | `GET Dados_Cadastro.asp?…` | frameset; o frame `corpo` é `Cad_ListaCNPJ.asp?SelRIP2=CNPJ&SelRIP=CNPJ&CNPJ=…&Parametro=CNPJ&Municipio=0000&RIP=00000000000&Responsavel=000000000` |
| 3 | `GET Cad_ListaCNPJ.asp?…` (PF: `Cad_ListaCPF.asp`, a confirmar) | "Relação com 14 imóveis": RIP + endereço, link `Cad_DadosBasicos.asp?SelRIP=1&RIP=<11 dígitos>&Chama=Nome` por imóvel. 0,14 s |
| 4 | `GET Cad_DadosBasicos.asp?SelRIP=1&RIP=…` | ficha do imóvel. 0,65 s |

O passo 1 pode ser pulado (a URL do passo 3 é montável direto), mas mantê-lo é mais honesto com a
origem e custa 0,09 s.

A ficha do passo 4 traz **exatamente** os campos do `data[0]` da revenda que
`SpuDadosImoveisFonte::mapearSucesso()` lê: GRPU responsável, RIP, situação (`EM USO`),
conceituação (`MARINHA COM ACRESCIDO`), número do processo, tipo de terreno, fotos, cartografia,
UTM, natureza, fração, área total e área da União (`64.802,58 m²` — o mesmo "m?" quebrado em
latin-1 que a classe já limpa), denominação da área, tipo de ocupação, situação da área (lista),
endereço oficial e informal, testadas, CPF/CNPJ e nome do responsável. Rodapé com carimbo de data
("obtidas do Cadastro de Imóveis da SPU em 30/09/2026 14:13 (BSB)").

### Medido na construção (2026-09-30, R$ 0)

- **A lista não precisa de sessão**: o `GET` direto no frame responde. O provider pula o `POST`.
- **CPF**: `Cad_ListaCPF.asp`, com `CPF=` no lugar de `CNPJ=` (confirmado pelo frameset do passo 2).
- **Sem imóvel**: a lista responde `302` para `../Erro.asp?Erro=6020`. A tela do erro só abre com
  `Referer` do próprio cadastro (sem ele, `302` para a home) e diz *"Não existe imóvel cadastrado
  para este responsável"*. Outro código (`Erro=9999` testado) diz *"Problemas com o servidor"* →
  `retry`, nunca nada consta. ⚠️ Documento malformado (`1`, `abc`, DV errado) também dá `6020` — o
  provider valida o documento antes de sair.
- 🔴 **A lista pagina de 60 em 60.** CEF (`00360305000104`): *"Relação com 1976 imóveis"*, 60 linhas
  e um link *"Próximos 1916 imóveis"*. O provider traz só a 1ª página e manda `total_imoveis` com o
  total declarado; a fonte mostra o total verdadeiro, diz quantos vieram e liga `tem_mais_paginas`
  (o aviso de relação truncada do dossiê de bens).
- **Mojibake é da origem**: os bytes `EF BF BD` já saem do servidor, no rótulo e no dado. O parser
  casa rótulo por chave só-ASCII, então não quebra se o SPU consertar a página.
- Tempos pelo `app-test`: 0,8 s com imóveis (lista + ficha), 0,14 s sem imóvel.

## Como está construído

- `SpuCadastroProvider` (`spu_cadastro`) + `SpuCadastroParser`; troca por
  `CONSULTAS_SPU_DADOS_IMOVEIS_PROVIDER=spu_cadastro` (default `infosimples`). Chave e preço da
  fonte não mudam. **Sem fallback pago.**
- Envelope no formato da revenda: `data[0]` = ficha do imóvel principal (o `rip` pedido, quando
  está na relação; senão o 1º) + `lista_imoveis[{rip, endereco}]` + `total_imoveis`. Sem imóvel =
  `code 612`, que a fonte já lê como `NAO_ENCONTRADO`.
- `price = 0.0`, `billable = false`, `origemRespondeu = true` nos dois desfechos (o breaker não lê
  "alvo sem imóvel" como origem caída).
- Comprovante: a fonte passou a implementar `FonteSemComprovanteDaOrigem` + `FonteComprovanteFicha`.
  Com a revenda nada muda (o `site_receipt` vence); no caminho próprio o job gera o PDF nosso com a
  ficha, a relação e as páginas da origem com procedência. O HTML usa `../css/spunet.css`, nada de
  `dsgov`.
- Testes: `tests/Unit/Advocacia/SpuCadastroProviderTest.php`, com as páginas reais em
  `tests/Fixtures/Spu/`.
- Há um beacon passivo do Cloudflare (`/cdn-cgi/challenge-platform/scripts/jsd/main.js`) no HTML.
  Não bloqueou nenhum pedido; monitorar cadência.

## No ar — 2026-09-30

`CONSULTAS_SPU_DADOS_IMOVEIS_PROVIDER=spu_cadastro` em produção. **Lote #814** (user 1, junto de
INPI e BCB): Bradesco 439 imóveis (60 na 1ª página, corte declarado), BB 5, F. D. D. nada consta;
R$ 0 de provedor, nenhuma chamada à InfoSimples, comprovante arquivado nos três.

Dois defeitos achados no lote e corrigidos no mesmo dia:

- 🔴 **A ficha do imóvel principal não veio em 2 dos 2 alvos** (3 alvos em 3 workers ao mesmo
  tempo); a mesma URL abriu normal minutos depois. O provider agora tenta a ficha 2 vezes com
  pausa (`tentativas_ficha`, `pausa_ms`) e, se mesmo assim falhar, a mensagem diz que a ficha não
  abriu. No #814 esses dois alvos ficaram com relação + RIP, sem os campos da ficha.
- 🔴 **O PDF regerado com a imagem da tela saía "Nada consta"** para quem tinha imóveis: o
  `CapturarTelaOrigemJob` não repassava as `fichas` (nem a hora da consulta). Defeito anterior à
  SPU, de qualquer fonte-ficha com tela da origem. Corrigido e os PDFs do #814 regerados. O
  cabeçalho também ganhou rótulo ("SPU Imóveis da União", não "Spu Dados Imoveis").

## Falta

- Termos de uso do SPUnet não lidos.


## Vigilância periódica sem sessão — 16/10/2026

SPU: `GET /Cadastro/Cad_ConsPedido.asp`, campos `SelRIP`/`TextRip` e opções CPF/CNPJ presentes. A navegação entre tipos é JavaScript; não consultou responsável nem imóvel. O provider atual declarado é `spu_cadastro`; referências à revenda na abertura do contrato são históricas.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`. Evidência privada: `assets-privados/saude-canarios-publicos-20261016/`.
