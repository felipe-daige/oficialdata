---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, evidencias, sefaz-rs]
---

# SEFAZ-RS / SVRS — provas e smokes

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

## 2026-10-15 — Auditoria de sessão e intervenção

Consulta da página de entrada, sem submeter documento: origem devolveu `/Erro/NivelGovBrInsuficiente`. Detector agora relata `ACESSO_RECUSADO`, separado de sessão ausente e de lista vazia. Atendente tem batimento, mas isso não corrige o nível de autorização. Operador precisa conferir nível/acesso na origem.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.

## 2026-10-15 23:08–23:11 BRT — Recuperação CCC após login humano

- Operador refez login gov.br e informou conta ouro. Página antiga de recusa exige prata ou superior; sem exposição de dados da conta.
- Às 02:08:15 UTC de 16/10, GET `/NFE/CCC` em aba temporária confirmou os campos `CodUf`, `CodInscrMf` e botão `BtnPesquisarCodInscrMf`. Aba temporária fechada; abas anteriores preservadas. Nenhum documento submetido.
- Monitor próprio `ccc=VIVO` desde 01:41:18 UTC; sinal recente às 02:04:52 UTC. O atendente ainda relatava `EXPIRADA`, embora o formulário estivesse acessível: bloqueio circular no retorno do login.
- Correção: atendente reaproveita o sinal específico e recente do monitor, sem sondagem paralela. Processo CCC ocioso atualizado após conferir PID e ausência de `.atendendo`; navegador/container intocados. Às 02:10:22 e 02:10:53 UTC ambos os status do atendente eram `VIVA`; Laravel confirmou `atendenteVivo()` e fonte `pronta()` verdadeiros.
- Validação simulada: 9 casos CCC (queda/recuperação, frescor, isolamento por fonte e precedência) + 16 manter + 16 encadear aprovados. Sintaxe Node aprovada.
- Custo de origem/solver/custas: R$ 0. Sem emissão, consulta por CPF/CNPJ ou mensagem externa de teste. Abertura/reutilização comprovadas; consulta integral e renovação após expiração real não retestadas.
