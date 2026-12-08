---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, evidencias, prefeitura-sp]
---

# Prefeitura de São Paulo — provas e smokes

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


## 2026-12-08 — DUC: login por e-CNPJ pelo proxy BR e `frm014` de SQL de terceiro

Autorizado pelo Felipe como teste ÚNICO, para não arriscar o IP da produção (o mesmo F5 atende a
certidão anônima de IPTU, que está no ar). Contêiner descartável com a imagem do robô de SP,
certificado montado só para leitura, política `AutoSelectCertificateForUrls` com
`senhawebsts.prefeitura.sp.gov.br`, `seletores.json` do repositório e saída pelo proxy ISP BR
(`200.234.132.153`, conferido antes de tocar o DUC). R$ 0.

- 13:35:23 login contabilizado (1 de 8 no dia); 13:35:34 SenhaWeb leu o certificado (FDD); 13:35:48
  sessão gravada.
- `frm014` com o SQL `073.021.0210-4` (edital de leilão judicial): navegação de 45 s esgotada,
  sessão derrubada (`frm01_Inicio.aspx?ac=EXPIRADO`). Sem desafio de imagem, sem reset.
- Parado aí (Ruling M). Contêiner, sessão e arquivos apagados.

Conclusão: com IP brasileiro o sintoma de outubro se repete; o portal não serve débito de SQL que
não é do logado. Para valores de imóvel de cliente, o caminho a testar é a delegação do SenhaWeb.

## 2026-10-16 — Canário de entrada/schema, sem consulta por alvo

GeoSampa: 21 camadas, incluindo lote compartilhado, cada uma com identidade e sinal separados. Os contratos vêm do mesmo mapa usado pelo provider; conferem nome da camada, geometria e colunas SQL quando exigidas. `DescribeFeatureType` não consulta imóvel. Schema aprovado não comprova a semântica dos filtros espaciais nem incidência em um alvo.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`.

Custo novo de origem/solver/custas R$0. Sem emissão, CPF/CNPJ de alvo, consulta a imóvel, envio externo de teste ou reinício de browser/container. Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo. Evidências sanitizadas em `assets-privados/saude-canarios-publicos-20261016/`; não são nova homologação de todos os fluxos.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.
