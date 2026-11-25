---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, cetesb]
---

# CETESB — provas e smokes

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


## 2026-10-16 — Canário de entrada/schema, sem consulta por alvo

DataGEO/SEMIL: `DescribeFeatureType` da camada `datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO`, conferindo nome da camada e campos Razao_Social/Municipio/Classificacao_Atual/MGEOM. Não usa GetFeature, filtro por empresa, geometria ou documento. A aprovação deste schema não prova o licenciamento CETESB.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`.

Custo novo de origem/solver/custas R$0. Sem emissão, CPF/CNPJ de alvo, consulta a imóvel, envio externo de teste ou reinício de browser/container. Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo. Evidências sanitizadas em `assets-privados/saude-canarios-publicos-20261016/`; não são nova homologação de todos os fluxos.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.

## 2026-11-23 — prova da API `areas-contaminadas-sp` e porta do licenciamento

`consulta:smoke-fonte cetesb_areas_contaminadas`, R$ 0,00 (DataGEO `200`). Nome "SHELL BRASIL":
`sucesso`, 6 áreas. Nome "OFICIALDATA": `nao_encontrado`. A razão social da casa (F. D. D. SERVICOS
LTDA) é recusada na entrada por ter menos de 4 caracteres úteis, sem cobrar. API aberta.

Licenciamento: `GET processo_consulta.asp` e `POST processo_resultado.asp` (`cgc` de CNPJ público)
devolvem `404 - File or directory not found`. A fonte `cetesb_licenciamento` segue `pronta()`; a API
não abre e a pausa na tela está no backlog.

## 2026-11-24: entrada nova do licenciamento (e-CETESB), R$ 0

Sondagem por `GET` do `oficialdata-app-1` (`curl -4`), sem login, sem emissão, sem a fonte.
`https://e.cetesb.sp.gov.br/portal-servicos-backend/v1/public/requisitions/` respondeu `200` JSON:
Telefônica (`cnpj=02558157000162`, com e sem máscara) 9 solicitações de 09/01/2024 a 12/01/2026;
CNPJ da casa 0; CPF do dono 0 (com e sem máscara); `cnpj` de 8 dígitos 0; `cpf=123` 0 (inválido
também é `200` vazio); sem filtro 287.815, a mais antiga de 07/03/2023. Detalhe
`.../requisitions/93501842` `200` com `documents[].link` para PDF em `autenticidade.cetesb.sp.gov.br`;
id `1` deu `400` "Solicitação não encontrada". Legado `processo_consulta.asp` segue `404`, sem casa
nova achada. Não é smoke da fonte: o provider ainda chama o ASP morto. Venda segue suspensa. Custo
de origem/solver R$ 0. Contrato em [cetesb.md](cetesb.md#entrada-nova-e-cetesb-medida-em-24112026).

## 2026-11-24: reabertura pelo e-CETESB, smoke da fonte, R$ 0

`consulta:smoke-fonte cetesb_licenciamento` no `oficialdata-app-1`, depois da migração do provider:
Telefônica (`--cnpj=02558157000162`) `sucesso`, 9 solicitações, `billable: false`, `price: 0`, ~7 s com 9
detalhes; CNPJ da casa `nao_encontrado` com o recorte de março de 2023 na mensagem; CNPJ com DV que não
fecha recusado na aplicabilidade, sem chamada. Saídas e prints do card (claro/escuro, 1280/390) em
`assets-privados/cetesb-ecetesb-20261124/`. Venda reaberta no mesmo dia com OK do Felipe. Custo de
origem/solver R$ 0.
