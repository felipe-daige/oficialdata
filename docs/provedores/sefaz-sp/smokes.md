---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, evidencias, sefaz-sp]
---

# SEFAZ-SP — provas e smokes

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

## 2026-10-18 — CND-SP / Hidratop fora da janela, teste autorizado

- Autorização: pedido expresso do usuário para consultar agora usando a Hidratop.
- Alvo: HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA, CNPJ `97551165000193`.
  Cadastro local tem UF `MS`; consulta deliberadamente dirigida a `SP` para testar esse portal,
  sem alterar o cadastro ou afirmar que SP é seu domicílio.
- Execução única às 17h33 BRT (domingo): `InfoSimplesProvider::consultar`, slug
  `sefaz/sp/certidao-debitos`, parâmetros da `CndEstadualFonte`, respeitando throttle.
  Sem passar pelo gate local de horário; sem mudar configuração global, criar lote ou debitar
  saldo de cliente. Sem retry.
- Resultado: `code=615`, `status=retry`, `data_count=0`, `header.billable=false`,
  `header.price="0.0"`. Mensagem: API temporariamente pausada; motivo provável informado pelo
  provedor é instabilidade na origem. Não houve certidão.
- Evidência privada: `assets-privados/smokes/2026-10-18-sefaz-sp-hidratop/resposta.json`,
  sem token ou parâmetros de autenticação.
- Limite: prova indisponibilidade do caminho comercial naquele instante; não prova tentativa
  de emissão na origem, causa por horário, funcionamento 24h ou compatibilidade com SIDEB.
  Custo de provedor R$ 0,00; nenhum solver utilizado.
