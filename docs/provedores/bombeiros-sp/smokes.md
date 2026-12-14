---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, evidencias, bombeiros-sp]
---

# Corpo de Bombeiros de São Paulo — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## 2026-12-07: `avcb_imovel` (endereço digitado), prova antes de abrir

Driver em produção (`AvcbImovelFonte::params()` + `BombeirosSpProvider::consultar()`, app-1, sem
lote e sem cobrança de cliente), autorizado pelo Felipe:

| Endereço | Desfecho | Tempo | Custo |
|---|---|---|---|
| RUA ALFREDO PUJOL, 930, São Paulo | `sucesso`: AVCB 830671, AVCB Vigente, Residencial (A - 1), Santana | 16,6 s | captcha R$ 0,01 |
| RUA QUE NAO EXISTE XYZ, 1, São Paulo | `fatal`, origem respondeu, sem retentativa: "logradouro não localizado", valor devolvido | 0,4 s | R$ 0 (não chega ao captcha) |

Resultado: tela (`fontes_publicas_liberadas`) e API `avcb-imovel-sp` abertas (PR #248).

## 2026-12-07: `avcb-imovel-sp` pelo endpoint, depois do deploy (05f0cf9d)

`POST /v1/consultas/avcb-imovel-sp` com a conta da casa (conta 1), token temporário só com o escopo
`consultas:avcb-imovel-sp`, apagado ao fim. Sem token: `401`.

| Protocolo | Endereço | Desfecho | Cobrança |
|---|---|---|---|
| 1305 | RUA ALFREDO PUJOL, 930, São Paulo | `200`, `SUCESSO`: AVCB 830671, AVCB Vigente, Residencial (A - 1) | R$ 0 (cota da conta); captcha R$ 0,01 |
| 1306 | RUA QUE NAO EXISTE XYZ, 1, São Paulo | `601`, `billable: false`: logradouro não localizado, valor devolvido | R$ 0 |

## 2026-12-07: licença por faixa pelo endpoint, depois do deploy (d4ff9334)

`POST /v1/consultas/avcb-imovel-sp` com a conta da casa (conta 1), token temporário só com o escopo
`consultas:avcb-imovel-sp` (id 66), apagado ao fim. Sem token: `401`. Caso real da conta 165: a busca
exata por 1086 responde "Nenhum registro" no Via Fácil.

| Protocolo | Endereço | Desfecho | Cobrança |
|---|---|---|---|
| 1325 | AVENIDA DOUTOR LINO DE MORAES LEME, 1086, São Paulo | `200`, `SUCESSO`: AVCB 769422, AVCB Vigente, Serviço profissional (D - 1), endereço 1082 complemento 1090; mensagem "Licença registrada no nº 1082 (complemento: 1090), que abrange o nº 1086." | R$ 0 (cota da conta); captcha R$ 0,03 (3 tentativas de OCR) |

## 2026-12-07 (tarde): tipo da via e sugestões, depois do deploy aa7637f1 (PR #253)

Driver em produção (sem lote) e endpoint com token temporário da conta 1 (só `consultas:avcb-imovel-sp`,
apagado ao fim), autorizados pelo Felipe. Captcha total R$ 0,05 no driver + R$ 0,02 no endpoint.

| Caminho | Endereço | Desfecho |
|---|---|---|
| driver | Avenida Quinze de Novembro, 100, Itapecerica da Serra | `nao_encontrado` (busca a via "RUA AVENIDA QUINZE DE NOVEMBRO"; antes trazia a CLCB da RUA) |
| driver | Rua Quinze de Novembro, 100, Itapecerica da Serra | CLCB 1292777, vigente |
| driver | Quinze de Novembro (sem tipo), 100, Itapecerica da Serra | CLCB 1292777 (único nome exato) |
| driver | Avenida Miguel Estéfno, 1001, Guarujá | `fatal`, R$ 0, sugere AVENIDA MIGUEL ESTÉFANO; RUA INÁCIO MIGUEL ESTÉFANO |
| driver | Avenida Marjory da Silva Prado, 1100, Guarujá | `fatal`, R$ 0, sugere AVENIDA MARJORI PRADO (1ª de 3) |
| driver | Av Miguel Estéfano, 1001, guaruja | AVCB 731296, vigente |
| driver | R. Alfredo Pujol, 930, São Paulo | AVCB 830671, vigente |
| driver | Rua das Flores, 10, Rio de Janeiro | recusado antes de cobrar (fora de SP) |
| endpoint 1307 | Avenida Miguel Estéfano, 1001, Guarujá | `200` SUCESSO, AVCB 731296 |
| endpoint 1308 | Avenida Miguel Estéfno, 1001, Guarujá | `601`, sugestões na mensagem, R$ 0 |
| endpoint 1309 | Avenida Quinze de Novembro, 100, Itapecerica da Serra | `200` NAO_ENCONTRADO |
| endpoint | Rua Alfredo Pujol, s/n, São Paulo | `602` recusado antes de cobrar (número só dígitos) |

Pela TELA, ponta a ponta (sessão temporária da conta 1, apagada ao fim): alvo CNPJ da casa, card
"Bombeiros SP: AVCB/CLCB do imóvel", janela "Preencher dados" com os três campos e o aviso "Falta
preencher", "Av Miguel Estéfano, 1001, Guarujá", Consultar agora: lote 1310, AVCB 731296 vigente, R$ 0
(cota), endereço digitado no contexto (a sede em Dourados/MS não interferiu). Card conferido em claro e
escuro (desktop) e, no lote 1305, também no celular.

Rodada anterior do mesmo dia (antes do #253), também medida: Paulista 1578 sem licença; Av. Paulista 1313
AVCB 761079; Eduardo Roberto Daher 1135 (Itapecerica) sem licença; Puglisi 300 (Guarujá) sem licença.


## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.
