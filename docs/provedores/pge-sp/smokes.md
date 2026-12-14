---
status: em-andamento
atualizado: 2026-12-06
owner: OficialData
tags: [provedor, evidencias, pge-sp]
---

# PGE-SP — provas e smokes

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

06/12/2026 — Lote 1268: 15 respostas HTTP 200 sem resultado reconhecido e três timeouts na Dívida Ativa. Verificação posterior: GET com os cabeçalhos do provider no container de produção retornou HTTP 451 sem ViewState. Sem documento ou compra de CAPTCHA nessa verificação.

- 2026-12-06 — Certidão Única SIDEB localizada no catálogo por PGE-SP na chave estadual existente. Piloto limitado aos dois CNPJs medidos. Suíte local com 10 testes aprovados, sem nova emissão externa.

- 06/12/2026 — Inclusão individual autorizada no piloto SIDEB para o alvo do lote 1268. Após preparar o navegador, o serviço informou AGUARDANDO_HUMANO. Nenhuma emissão iniciada.

- 06/12/2026, 14h20 — Sonda R$ 0 (só `GET` e um `POST` com token falso, sem compra de captcha): `GET` direto e por egresso ISP com `200` e ViewState; residencial `403`. O formulário traz `decLblTipoConsulta:j_id72` e "Consultar" em `consultaDebitoForm:j_id100`; o código mandava `j_id89` e `j_id117`. POST com token falso: `500` "Serviço em Manutenção" com os dois ids, então a recusa do captcha falso não distingue os ids. Prova paga com token real fica para depois do merge.

- 06/12/2026, depois do PR #217 — Duas chamadas com captcha real (~R$ 0,02 cada), CNPJ do lote 1268: (1) código do PR em classe temporária, antes do merge, `200` com relação de CDAs; (2) `consultas:backfill-fonte pge_sp_divida_ativa --status=AUSENTE --lote=1268`, resultado 2219 `AUSENTE → Positiva`, 7 CDAs, R$ 2.088,44, sem nova cobrança ao cliente. Ids lidos da página confirmados em produção.
