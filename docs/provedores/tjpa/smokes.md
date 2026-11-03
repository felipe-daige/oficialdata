---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, tjpa]
---

# TJPA — provas e smokes

[Visão geral](README.md) · [Contrato](certidoes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação e escopo,
resultado, custo de origem/solver e limitações.

## 2026-11-03 — tentativa de emissão PF (nível A): NÃO concluída, por falta de solver

Autorizada por Felipe, alvo **CPF do dono**, natureza Cível. **Nenhuma emissão aconteceu.**

O que funcionou, e confirma os requisitos decididos no §7 do [contrato](certidoes.md):

- Etapa 1 do PF aceita **CPF + data de nascimento** e navega para a conferência.
- Na conferência, todos os campos entraram e ficaram **válidos** (`ng-invalid: false`):
  nome completo, **nome da mãe**, nascimento e estado civil (lista medida: CASADO, SOLTEIRO,
  DIVORCIADO, UNIÃO ESTÁVEL, SEPARADO, VIÚVO, NÃO INFORMADO). Naturalidade e nacionalidade vieram
  por default, como previsto.

O que barrou, em duas frentes:

1. ⚠️ **Os dropdowns de Natureza e Tipo não abrem** com a estratégia de clique que funcionou no PJ
   (seta à direita e centro, com espera). Estão visíveis no DOM e a API já devolveu os catálogos.
   Detalhe de automação ainda não resolvido — não é recusa da origem.
2. 🔴 **Os dois solvers falharam no hCaptcha** nas últimas execuções: o 2Captcha devolveu
   repetidamente *"Workers could not solve the Captcha"* e estouro de espera, e o CapSolver
   devolveu *"We don't support this service"* **também com `HCaptchaTask`**.

### 🔴 O achado, medido tipo a tipo — e NOSSO CÓDIGO ESTÁ CERTO

Duas leituras anteriores minhas estavam erradas; esta é a medida, por teste seco de cada tipo
contra a nossa conta:

| Tipo | Resposta |
|---|---|
| `HCaptchaTask` | *"We don't support this service"* → **descontinuado no CapSolver** |
| `HCaptchaTaskProxyless` | idem |
| **`HCaptchaTurboTask`** | sem proxy: *"Missing proxy params"* → **o tipo é RECONHECIDO**; com proxy completo: *"This service is not supported: HCaptchaTurboTask"* |

Ou seja: **`HCaptchaTurboTask` é o produto atual de hCaptcha do CapSolver, e é exatamente o que
`App\Services\Captcha\CapSolver::resolverHCaptcha` usa — o código está correto.** O que falta é
o serviço **habilitado na conta**: saldo US$ 2,52 e `packages: []`. A mensagem do próprio erro
manda falar com o suporte deles.

⚠️ Não encontrei confirmação pública de que o Turbo exija pacote; a ação é um chamado ao suporte
do CapSolver, não uma mudança de código.

Consequência operacional que vale conferir: **o `TjrjCertidoesProvider`, que vende 4 certidões em
produção, depende do 2Captcha sozinho para hCaptcha, sem alternativa** — e o 2Captcha falhou
repetidamente hoje. Não é incidente observado no TJRJ (o sitekey é outro), mas é um ponto único de
falha numa fonte que vende.

Custo: solves que falham não são cobrados; as execuções bem-sucedidas do dia somam ~R$ 0,10.

## 2026-11-03 — emissão real autorizada, alvo nosso (1 chamada)

Autorizada por Felipe. Alvo: **CNPJ da casa**, PJ, natureza Cível, tipo `idTipoCertidao 4`
(distribuição de falência e recuperação judicial). Chrome honesto com stub de `window.hcaptcha`.

| Etapa | Resultado |
|---|---|
| `GET protocolo/validar-criacao?nrDocSolicitante=…&idTipoCertidao=4` | 200 · `{"bloqueado":false,"idProtocolo":null}` |
| `POST portalcertidao/certidaoCivel` | 200 · `{"idSolicitacao":487297,"erro":1.0,"mensagem":"Processo(s) encontrado(s). A solicitação para este tipo de certidão passará por análise."}` |
| Tela seguinte | `/informacao-analise` — "Certidão não pode ser gerada automaticamente", prazo **5 dias úteis**, botão "Protocolar Solicitação" |

**Custo: R$ 0,00 de origem e R$ 0,00 de solver NA EMISSÃO** (~R$ 0,02 foram do hCaptcha da etapa 1,
que é barreira de tela). Nenhum documento gerado, nenhuma custa cobrada.

🟢 **A emissão não carrega captcha.** Cabeçalhos registrados: `content-type`, `accept`, `origin`,
`referer`, `user-agent`, `sec-ch-ua*` e um `cookie` de sessão. Nada mais.

🟢 **A origem distingue o desfecho, com mensagem textual** — ao contrário do TJPE, que devolve
`{"emitida":false}` em 17 bytes sem motivo. É o que torna o nível B viável aqui.

⚠️ Não se conclua que a casa tem processo no Pará: o tribunal não valida a razão social contra a
Receita (ela é digitada e viaja no corpo), então o casamento pode ser **nominal**, e
`F. D. D. SERVICOS LTDA` é nome genérico — mesmo risco de homonímia medido no TJRS.

Limitações: **não** prova o nível A (não saiu documento, porque o alvo caiu em "processo
encontrado"), não prova a ressalva do PDF nem a granularidade. **"Protocolar Solicitação" NÃO foi
clicado** — protocolar é ato, e a autorização era de uma emissão.

## 2026-11-02/03 — leitura e mapeamento (R$ 0,00 de origem)

Canal localizado, catálogo por GET público (4 naturezas, 10 tipos), os dois formulários campo a
campo, 33 endpoints da API, fluxo de duas telas e o portão de captcha provado em
`dadosusuario/validar-hcaptcha`. Detalhe em [certidoes.md](certidoes.md). Nenhuma emissão.
