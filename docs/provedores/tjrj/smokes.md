---
status: em-andamento
atualizado: 2026-10-23
owner: OficialData
tags: [provedor, evidencias, tjrj]
---

# TJRJ — provas e smokes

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

## 2026-10-23 — sistema antigo (DCP) por número, API da Consulta Processual (gratuito)

- **Operação:** `POST /consultaprocessual/api/processos/por-numeracao-unica` e
  `…/por-numero/movimentos`, do IP de produção, sem proxy, sem token de captcha
  (`security/recuperar-site-key` respondeu `204`). Custo: R$ 0.
- **Achados:** `0041110-05.2022.8.19.0001` → interno `2022.001.034880-2`, 64 atos, arquivado em
  definitivo em 09/08/2026 (tem apelação no `ejud`, `0075763-36.2022.8.19.0000`);
  `0066629-11.2024.8.19.0001` → `2024.001.047790-4`, 43 atos, último 21/08/2026.
- **Outros sistemas:** `3069474-91.2026.8.19.0001` → item com `url` do eproc (`tipoProcesso: 16`).
- **Vazio:** `0999991-76.2024.8.19.0001` → `412 ["O processo informado não foi encontrado."]`;
  `1234567-89.2024.8.19.0001` → `412 ["Número do processo inválido.…"]`.
- **Achado de transporte:** o `412` vem com `content-encoding: UTF-8`; com decodificação ligada o
  cURL aborta (erro 61). Corrigido com `decode_content: false` e reconferido nos quatro casos.
- **Evidência:** JSON real em `tests/Fixtures/TjrjDcp/` (nomes trocados por fictícios).
- **Limites:** 2º grau (`ejud`), processo volumoso e segredo de justiça não medidos.
