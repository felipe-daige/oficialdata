---
status: em-andamento
atualizado: 2026-10-20
owner: Felipe
tags: [handoff, saude-fontes, monitoramento, admin, canario]
---

# Handoff — monitor de todas as fontes próprias (20/10/2026, 17:45 BRT)

> Handoff com validade: quando a etapa 2b fechar, o útil vai para
> [`monitor-fontes-proprias.md`](monitor-fontes-proprias.md) (a spec, que é a autoridade) e este
> arquivo é apagado.

## Onde está

Aba **`/app/admin/sessoes/fontes`** ("Todas as fontes", grupo Sessões e logins do admin). Uma linha
por fonte própria (225): estado, desde quando, última prova boa, como sabemos, botão "Verificar agora".

| Peça | Arquivo | O que faz |
|---|---|---|
| Linhas e contadores | `app/Services/Consultas/Saude/PainelFontesProprias.php` | junta registry, `integracao_statuses` (com pausa por env), `fonte_chamadas`, `ProvaDeVida` e o vigia. Estados: `funciona` (prova ≤ 12 h), `fora`, `em_confirmacao`, `sem_prova` |
| Último canário verde | `app/Services/Consultas/Saude/ProvaDeVida.php` | gravado pelo `rpa:canario` e pelo `consulta:canario-tribunal` |
| Botão manual | `VerificacaoManual.php` + `app/Jobs/VerificarFonteManualJob.php` | roda canário existente em **processo próprio** (`php artisan …`), trava 5 min por corrida, teto R$ 0,10 |
| Falha tira da venda | `PortaDeVenda.php` + `app/Jobs/AvisarPortaAdminJob.php` | 2 falhas com ≥ 10 min → fora (`MOTIVO_CANARIO`); 1º `VIVO` → volta; WhatsApp agrupado (`config('resumo.whatsapp')`); porta que nunca passou não derruba |
| Teste de porta | `app/Services/Rpa/CanariosHttpPublicos.php` + `RpaCanarioPublicoCommand.php` | o "teste de porta" É o canário de site simples: GET da entrada + conferência de campos. Portal novo = 1 entrada no catálogo |
| Tela | `resources/views/autenticado/admin/sessoes/fontes.blade.php`, rotas em `routes/web.php`, abas em `app/Support/AdminNav.php` | |

Testes: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest -c tests/phpunit-monitor.xml tests/Feature/Saude tests/Feature/Rpa tests/Feature/Admin/AdminFontesPropriasTest.php'`
(banco próprio `oficialdata_test_monitor`; 447 verdes no último commit desta frente).

## Estado em produção (20/10, 17:41 BRT)

- 62 funcionando · 3 fora (CCC, TJTO 1º/2º, por sessão) · em confirmação: `http_datageo` desde 17:31.
- **INPI** (`inpi_marcas_titular`) saiu da venda às 13:20 — primeiro uso real da regra
  (`ERRO_REDE` desde 01:01). O WhatsApp do `AvisarPortaAdminJob` **chegou** (confirmado pelo Felipe;
  o envio não grava em `whatsapp_mensagens`).
- Cobertura do botão/teste: **61 com botão** · 99 "Ainda sem teste de porta" · 44 PJe por proxy pago ·
  21 dependem de navegador.

## Decisões do Felipe (não reabrir)

- Monitorar todas as fontes próprias num lugar só, dentro do painel de sessões.
- Teste automático **só grátis**. Pago (centavos) **só no botão manual**, nunca sozinho.
- Falha confirmada **tira da venda** e avisa no **WhatsApp**.
- Esta frente cuida **só de monitoramento e interface**. A infraestrutura de navegadores/RPA é do
  Codex: não iniciar/parar Chrome, containers, atendentes; não mexer em perfis, cookies, sessões, CDP,
  VNC, Dockerfiles, `docker-compose.yml`, `scripts/rpa/`, `docker/rpa/infra/`, keep-alive. Não rodar
  sonda nova que abra navegador. Antes de editar `JuntasSessaoVigia.php`, `CatalogoSessoes.php` ou
  `routes/console.php`, registrar o hunk em
  [`../rpa/infraestrutura-chromes.md`](../rpa/infraestrutura-chromes.md) § "Coordenação — monitoramento"
  (já tem o aceite e a lista de arquivos desta frente; manter atualizada).

## Decisões minhas (o Felipe pode trocar)

- Cadência = a do canário que já roda (falha reteste em 10 min, saudável a cada 6 h), não 07:00/14:00:
  grátis e sem tocar o agendamento compartilhado.
- DataJud fora da regra de tirar da venda (58 índices alimentam as mesmas fontes).
- Sinal do vigia só prova "funciona" com estado atual `VIVO`; processo vivo sozinho nunca é prova.
- Fonte `derivado` (`analise_fiscal`) não entra na lista.

## Próximo passo — etapa 2b, leva 2 em diante

1. ✅ **(20/10, 18:10) API JSON sem documento** — tipo `json` (`campos_tipados`, `valores`, `regex`,
   `raiz: lista_vazia`, `http_esperado`, `cabecalhos`): TCU `/captcha`, BCB `/captcha`, TJMT
   `valueslists` + sec2gestao `pedido/consulta-publica?busca=0`, TJDFT
   `certidoes_codigo_validacao?codigo=0`, PJe TJDFT `numeroProcesso=0…0`, TJBA SAJ `numProcessoCnj/0…0`
   (204). 20 fontes, todas `VIVO`. Fica de fora `certidao_tcu`: o host APF recusa GET sem CNPJ.
2. ✅ **(20/10, 18:30) Formulários**: TJRJ (4, saída direta conferida), TRF4 (2), MPT (1, PRT2) e
   WebCidadão (1) `VIVO`. 🔴 Sem porta e quebrados, aguardando o Felipe: **TJTO certidões (9)**,
   `cj_online` redireciona para login gov.br; **CETESB licenciamento (1)**, o POST dá 404. As 10
   seguem `pronta()` e "operacional" (detalhe em `tjto/certidoes.md` e `cetesb/cetesb.md`).
3. **PJe (44 fontes)**: proxy residencial pago. Se o Felipe quiser, botão **só manual** (flag nova no
   alvo, fora do agendado). Nunca automático.
4. Depois: atualizar o contador fixo de cobertura em `CanarioHttpPublicoTest` ("todo alvo tem fonte
   real", hoje `78`; o SICAR tinha somado 1 sem atualizar) a cada leva, de propósito. E marcar HP em
   `docs/provedores/origens.md` nas fontes novas (`car_imovel` nem tem linha lá).

## Regras que custaram caro hoje

- 🔴 **Catálogo do canário vale NA HORA em produção** (working tree = prod; a rodada é de 10 em 10 min).
  Antes de salvar alvo novo: medir com
  `app(App\Services\Rpa\CanariosHttpPublicos::class)->medir($spec)` no `oficialdata-app-1` e só
  publicar se der `VIVO`. e-SAJ e STJ entraram com `form_id` errado (o canário compara o **`id`** do
  form; esses sites usam `name`) e registraram 1ª falha às 13:10 — corrigido antes da 2ª.
- 🔴 **Nunca desligar o baseline do `tests/Pest.php`** (`rpa.onr.base_url = ''`) para comparar: o A/B
  das 07:27–07:41 rodou testes contra o `rpa-onr` de produção com token real e protocolou 3 atos
  pagos (R$ 177,04, `docs/provedores/onr/smokes.md`). Hoje o `TestCase` também troca o `rpa.token`
  por um falso. Estorno: não existe nos termos do RI Digital; Felipe encerrou (ver `smokes.md`).
- `consulta:canario-tribunal` faz `config()->set` e marca o ledger como `canario`: nunca rodar com
  `Artisan::call` dentro do worker (vazaria para as consultas de cliente). Por isso o job do botão abre
  processo próprio.
- Classe/job novo exige `queue:restart` e conferir PID dos 4 workers
  (`docker top oficialdata-worker-N -eo pid,cmd`). Rota nova exige `route:cache` como `www-data`.
- Validação visual: render interno como admin + Chrome headless de **container descartável** (imagem
  do `rpa-cjf`, `docker run --rm`), nunca os Chromes logados. Receita na memória
  `reference_validacao_visual_headless`.
- Achados fora do escopo: topbar do admin passa 10 px no celular (comum a todas as telas, outra sessão
  edita); `tests/Unit/Advocacia/ExpandirPaginasJobTest.php:64` dá erro fatal e aborta a pasta.

## Commits desta frente (20/10)

`5e186a6c` baseline ONR nos testes · `5643c725` `202` neutro no breaker · `a6baee44` ProvaDeVida ·
`8f0c919b` PainelFontesProprias · `fceee111` aba · `835be4de` botão · `6bc1f0c5` PortaDeVenda ·
`566b8c9d` ligação no canário · `e05ca1d9` em confirmação · `5796e431` portas das certidões ·
`41ec562d` motivos sem botão. Nenhum enviado ao GitHub.
