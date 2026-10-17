---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, trt23]
---

# TRT23 — provas e smokes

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

## 2026-10-16 — Anubis na `pje-consulta-api`: spike autorizado

Desafio `fast`/dificuldade 8 resolvido por binário C em 330 s (2 threads); `pass-challenge` → `302`
com `techaro.lol-anubis-auth-347ddb4a` (JWT, 7 dias, preso a IP + UA); `dadosbasicos` do
0000011-88.2026.5.23.0022 voltou JSON (`id 625401`, `ATSum`). Ficha completa NÃO puxada (captcha de
imagem). Custo de origem/solver R$ 0. Comparação com DataJud no mesmo processo em
[contrato](pje-consulta-anubis.md#por-que-não-o-datajud).

## 2026-10-16 — prova técnica do renovador (produção)

Primeira renovação pela agenda (`pje:anubis-renovar`, scheduler, 01:30 SP = 04:30 UTC — sem passaporte, renova a qualquer
hora): 10,77 s, passaporte até 2026-10-23 01:30 SP. Do `app-1`, com o passaporte gravado e os cabeçalhos do provider, `dadosbasicos`
devolveu JSON. Achado: sem `Accept-Language` o mesmo cookie recebe o desafio — a `restriction` inclui
esse cabeçalho (corrigido em `bfc064f3`). Custo R$ 0. Fontes seguem em `fontes_em_manutencao` até a
ficha real paga e a varredura.

## 2026-10-16 — ficha real 1º grau pelo provider (paga, autorizada)

`consulta:smoke-fonte trt23_pje_consulta_api_primeiro_grau --processo=0000011-88.2026.5.23.0022`
(01:42 SP): `sucesso`, passaporte Anubis + captcha de imagem (2Captcha, R$ 0,015). Ficha: ATSum, 2ª Vara
do Trabalho de Rondonópolis, situação Arquivo, distribuição 2026-01-12, valor R$ 20.000,00, 1 parte
em cada polo, **70 movimentações** (DataJud: 63), última em 2026-09-03 "Arquivados os autos
definitivamente". Custo R$ 0,015.

## 2026-10-16 — ficha real 2º grau pelo provider (paga, autorizada)

`consulta:smoke-fonte trt23_pje_consulta_api_segundo_grau --processo=0000985-02.2024.5.23.0021`:
`sucesso`, R$ 0,015. AP, "OJ de Análise de Recurso", situação "Elaborar despacho", valor R$ 7.983,07,
1 parte em cada polo, **126 movimentações**, última em **2026-10-14** ("Conclusos os autos para
despacho") — o índice do DataJud estava parado em 05/10. Custo R$ 0,015.

## 2026-10-16 — abertura

`trt23_pje_consulta_api_primeiro_grau` e `_segundo_grau` saíram de `advocacia.fontes_em_manutencao`
(OK do dono); `config:cache` em app, scheduler e workers; workers reciclados (PIDs novos). Registry:
as duas `pronta()` e fora da manutenção. Varredura real de processo monitorado: pendente.

## 2026-10-16 — varredura real de processo monitorado (R$ 0, banco de teste)

`VarreduraProcessos` três vezes no `0000985-02.2024.5.23.0021` com o passaporte vigente do Anubis:
1ª varredura gravou 179 movimentações como histórico (0 alertas); 2ª sem novidade; 3ª (apagada a mais
recente para simular ato novo) detectou 1 e avisou 1. Fonte `trt23_pje_consulta_api_primeiro_grau`.
⚠️ Limite: a varredura por número lê só o grau gravado no processo. Este processo subiu ao 2º grau em
27/05/2026 ("Remetidos os autos para Órgão jurisdicional competente para processar recurso") e o 2º
grau tem movimento até 14/10 — o monitoramento não acompanha a subida (lacuna da plataforma para
tribunal com fonte por grau; decisão pendente com o dono).

## 2026-10-16 — monitoramento acompanha o 2º grau (R$ 0, banco de teste)

Depois de `3b7c0082`/`b8aa096f`: o `0000985-02.2024.5.23.0021` monitorado no 1º grau → 1ª varredura lê
o 1º grau (sinal "Remetidos os autos … para processar recurso") e o 2º grau; capa vai ao 2º grau
(`trt23_pje_consulta_api_segundo_grau`), 272 movimentações, a mais recente de 16/10/2026; recém-
monitorado = linha de base nos dois graus, sem aviso. 2ª varredura: 1 chamada, sem duplicar, sem voltar
a capa; `graus_lidos` = [1, 2] preservado.
