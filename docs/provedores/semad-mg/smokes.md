---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, evidencias, semad-mg]
---

# SEMAD / órgãos ambientais de Minas Gerais — provas e smokes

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

SIAM mantém resultados positivos parciais com ressalva. Se um caminho reconhecido retorna zero e o outro falha/tem forma desconhecida, agora devolve retry; só zero reconhecido nos dois caminhos permite ausência. Testes simulados; HTTP público sem sessão, manutenção de login não se aplica.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.


## 2026-10-16 — Canário de entrada/schema, sem consulta por alvo

SIAM: `GET /index.jsp`, campos `cpf_cnpj` e `cpf_cnpj_emp` presentes. Não submeteu nenhum documento; as duas buscas POST continuam fora desta prova.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`.

Custo novo de origem/solver/custas R$0. Sem emissão, CPF/CNPJ de alvo, consulta a imóvel, envio externo de teste ou reinício de browser/container. Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo. Evidências sanitizadas em `assets-privados/saude-canarios-publicos-20261016/`; não são nova homologação de todos os fluxos.

Comprovação do agendamento16/10/2026: ciclo real iniciado10:10:16 UTC e concluído10:10:22 UTC;24 medições HTTP200/VIVO, sem forçar execução manual. Ciclos seguintes registraram zero medições enquanto o sinal estava dentro das6h. Logs sanitizados no diretório privado de evidências desta etapa.

## 22/12/2026 | Verificação local do comprovante

A evidência do SIAM passou a usar `pdf.comprovante.index`. A paginação por partes substitui o corte de 400 registros no comprovante. Cobertura do renderizador em `ComprovanteTest`. Teste com dados fictícios, sem acesso ao provedor, execução de robô ou cobrança. O contrato externo permanece igual.
