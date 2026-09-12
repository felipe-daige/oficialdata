---
status: concluido
atualizado: 2026-07-11
owner: Felipe
tags: [produtos, clearance, cnpj-mascarado]
---

# Contraparte mascarada na busca avulsa (CNPJ `00000...` + nome `RAIZ***`)

> **Status:** ✅ concluído (2026-07-11) — código + testes verdes (suíte Clearance 102 passed / 331 assertions), validado contra dados reais de prod, worker reiniciado.
> **Owner:** Felipe
> **Backlog:** `docs/backlog.md` → "Clearance — contraparte mascarada (consulta sem certificado)"

## Contexto

A busca avulsa por chave roda **consulta pública (sem certificado digital)** na SEFAZ via
InfoSimples (`consulta_sem_certificado=true` em `nfe_consultas`/`cte_consultas`). Nesse modo o
portal **mascara a contraparte** do documento:

- **CNPJ**: os **5 primeiros dígitos são zerados**. Ex.: RAIZEN `09538958000105` chega como
  `00000958000105`. Os **9 dígitos finais são reais** (fim da raiz + filial + DV do CNPJ original).
- **Nome**: truncado com asteriscos. Ex.: `RAIZ***`, `ROGE***`.

Bug original (descoberto na nota da HIDRATOP, `nfe_consultas` id 42, user 1): o destinatário
`RAIZ***`/`00000958000105` **já existia** no acervo do usuário como participante 1527
(`09538958000105`, RAIZEN AGRICOLA CAARAPO LTDA, origem EFD), mas o sistema:

1. Exibia o dado mascarado cru e tratava a contraparte como desconhecida ("não tá no sistema").
2. Mostrava o bloco "Organize sua carteira" oferecendo o lado mascarado como candidato a cliente —
   clicar criaria `Cliente` com CNPJ lixo `00000958000105`.
3. `ParticipanteAutoCadastroService` criaria `Participante` lixo com o documento mascarado
   (passava no filtro `strlen === 14`).

## Solução — `CnpjMascaradoResolver`

Fonte única: **`app/Services/Clearance/CnpjMascaradoResolver.php`**.

### Detecção de máscara (`estaMascarado`)

CNPJ mascarado = **14 dígitos** + **prefixo `00000`** + **DV inválido**. A checagem de DV é
essencial: CNPJs reais de raiz baixa existem (Banco do Brasil `00000000000191` tem DV válido) e
não podem ser confundidos com máscara. A máscara sempre tem DV quebrado, porque o DV original foi
calculado sobre os dígitos completos e não fecha sobre os zerados.

### Resolução (`identificarParticipante` / `identificarCliente`)

Casa o documento mascarado contra o acervo do usuário (`participantes` ou `clientes`):

1. Busca cadastros do `user_id` cujo `documento` termina no **sufixo de 9 dígitos**
   (`LIKE '%958000105'`).
2. Se o nome mascarado tem **prefixo útil (≥ 3 letras antes de `***`)**, filtra candidatos cuja
   `razao_social` começa com ele — comparação normalizada (maiúsculas, sem acento).
3. Só aceita se sobrar **exatamente 1** candidato. Zero ou 2+ = `null`.

### Política de conflito de raiz/sufixo — **nunca chuta**

Dois cadastros distintos podem terminar no mesmo sufixo (colisão de fim de raiz + filial + DV).
Tratamento:

| Cenário | Resultado |
|---|---|
| 1 match por sufixo, nome bate (ou sem nome útil) | identifica |
| 2+ matches, prefixo do nome desambigua pra 1 | identifica |
| 2+ matches, nome não desambigua (ou ausente) | **null** — não identificado |
| 1 match, mas nome mascarado conflita com a razão social | **null** — não identificado |

Colisão **degrada pra "não identificado"**, nunca pra associação errada. Não identificado = a tela
mostra o dado mascarado como veio da SEFAZ e o lado fica inelegível pra virar cliente (usuário
cadastra manualmente com o CNPJ completo se quiser).

## Pontos de integração

| Camada | Arquivo | Comportamento |
|---|---|---|
| Auto-cadastro | `ParticipanteAutoCadastroService` (constructor-injected) | CNPJ mascarado **nunca** vira `firstOrCreate` — sem participante lixo. Se o real já existe no acervo, já está no sistema; senão fica sem cadastro. |
| Resumo do resultado | `ClearanceController::formatarResultadoConsultaDfe` | `dest` exibe razão social real do participante identificado + flag `dest_identificado_acervo`; `dest_cnpj` vira o documento real. |
| Detalhes NF-e | `ClearanceController::detalhesSnapshotDfe` (bloco `dest`) | Nome/documento reais + `identificado_acervo` → badge "Identificado no seu acervo". |
| Detalhes CT-e | idem, array `partes` (tomador/remetente/dest/expedidor/recebedor) | Cada parte passa pelo resolver; badge por parte. |
| Bloco "Organize sua carteira" | `ClearanceController::montarClassificacaoPartes` | Lado mascarado: identificado como **cliente** → bloco some; identificado como **participante** → exibe dados reais + badge, botão usa CNPJ real; **não identificado** → sem botão, nota explicando a máscara. |
| Guard server-side | `ClearanceController::classificarPartesBusca` | Lado mascarado só vira cliente se o resolver identificar participante (usa documento/razão reais); senão **422** — defesa mesmo se o front for burlado. |
| View | `resources/views/autenticado/clearance/buscar-resultado.blade.php` | Badge teal `#0e7490` "Identificado no seu acervo" (resumo, partes NF-e/CT-e, bloco de classificação); texto de lado inelegível. |

Dados não mascarados pela SEFAZ (`dest_uf`, `dest_municipio`) continuam exibidos crus — só
nome/documento vêm do acervo quando identificado.

## Testes

`tests/Feature/Clearance/CnpjMascaradoResolverTest.php` (7):
detecção (mascarado, BB raiz baixa, real, curto, null), match único, doc não mascarado → null,
conflito de sufixo ± desambiguação por nome, nome conflitante → null, isolamento por usuário,
resolução de cliente.

Estendidos:
- `ParticipanteAutoCadastroTest` — mascarado nunca vira participante.
- `ClassificarPartesTest` — mascarado identificado vira cliente com CNPJ **real**; não identificado
  → 422 sem cliente lixo; view com dados reais + badge e trava do lado sem match; bloco some quando
  o mascarado já é cliente.

Validação em prod (read-only, tinker): `00000958000105`/`RAIZ***` → RAIZEN `09538958000105`;
`00000932000105`/`ROGE***` → ROGERIO DA SILVA MACEDO `27371932000105`.

## Com certificado A1: outro caminho — e ele já está pronto

Quando a consulta rodar **com certificado digital A1** (`consulta_sem_certificado=false`), a SEFAZ
devolve a contraparte **completa** (CNPJ com DV válido, razão social inteira). Nesse cenário:

- `estaMascarado()` retorna `false` → **toda a cadeia do resolver vira no-op por construção**.
  Não existe flag pra ligar/desligar nem branch a manter: **o gate é o próprio dado**.
- Auto-cadastro cria o participante normalmente com o CNPJ real da SEFAZ.
- Resultado exibe o dado da SEFAZ cru, **sem** badge "Identificado no seu acervo" (a badge marca
  identificação *derivada*, que só existe quando houve máscara).
- Classificação de partes libera os dois lados ("Este é meu cliente" em ambos), guard 422 nunca
  dispara.

Cravado em teste: `ClassificarPartesTest` → *"consulta completa (certificado A1): dados sem
máscara não passam pelo resolver — fluxo normal"* (snapshot com `consulta_sem_certificado=false`
+ dest completo + participante homônimo no acervo → sem badge, sem trava, classificação cria
cliente com o CNPJ da SEFAZ). Se uma mudança futura quebrar a separação dos dois caminhos, esse
teste falha.

**O que ainda NÃO existe**: o consumo do certificado nas consultas. O cadastro A1 está entregue
(`CertificadoDigitalService`, tabela `certificados_digitais`, UI em Minha Empresa — spec
`docs/superpowers/specs/2026-06-08-cadastro-certificado-a1-design.md`), mas `DocumentoConsultaService`
ainda chama o endpoint público. Quando a "consulta-com-cert" for implementada, **nada neste
resolver precisa mudar** — ele degrada pra fallback permanente dos usuários sem certificado.
Tributos/itens completos da NF-e também só vêm com certificado (pendência registrada no backlog
do clearance Laravel).

## Debug / troubleshooting

Sintomas e causas prováveis (nesta ordem de verificação):

| Sintoma | Checar |
|---|---|
| Contraparte aparece mascarada (`RAIZ***`) mas o participante existe | 1) `consulta_sem_certificado` no snapshot é `true`? (se `false`, dado deveria vir completo — problema é no normalizer, não aqui). 2) Sufixo bate? `SELECT id, documento, razao_social FROM participantes WHERE user_id=? AND documento LIKE '%<9 dígitos finais>'` — **2+ linhas = colisão** (esperado: degrada pra não identificado). 3) Prefixo do nome mascarado casa com o começo da `razao_social` (comparação é maiúscula/sem acento)? Nome divergente em match único também dá null — by design. |
| Badge "Identificado no seu acervo" em dado que parece completo | `estaMascarado()` exige prefixo `00000` + DV inválido. CNPJ real de raiz baixa (BB `00000000000191`) tem DV válido e NUNCA deve marcar. Se marcou, o DV do documento está errado na origem — inspecionar o payload bruto do snapshot. |
| Participante lixo `00000...` criado | Regressão no guard do `ParticipanteAutoCadastroService` (o `continue` de mascarado) OU worker rodando código velho — **restart do worker é obrigatório** após editar service usado por job (`docker restart oficialdata-worker-1`). |
| Cliente lixo `00000...` criado | Regressão no guard 422 de `classificarPartesBusca` (front pode ser burlado; o back é a defesa). |
| Identificação "sumiu" após usuário deletar/editar participante | Esperado: a identificação é derivada no render, não persistida. Cadastrar o participante de novo (CNPJ completo) religa na hora. |

Reprodução rápida (read-only, prod):

```bash
docker exec oficialdata-app-1 php artisan tinker --execute="
\$r = app(\App\Services\Clearance\CnpjMascaradoResolver::class);
var_dump(\$r->estaMascarado('00000958000105'));                      // true
\$p = \$r->identificarParticipante(1, '00000958000105', 'RAIZ***');  // RAIZEN ou null
echo \$p ? \$p->documento.' / '.\$p->razao_social : 'NULL';
"
```

Casos reais de referência (user 1): `nfe_consultas` id 42 (`RAIZ***`/`00000958000105` → RAIZEN
`09538958000105`, participante 1527) e id 41 (`ROGE***`/`00000932000105` → ROGERIO DA SILVA
MACEDO `27371932000105`, participante 1772).

## Decisões já tomadas

- **2026-07-11 — Nunca chutar em colisão**: ambiguidade degrada pra "não identificado"; associação
  errada de contraparte é pior que nenhuma.
- **2026-07-11 — DV como discriminador de máscara**: prefixo `00000` sozinho não basta (raiz baixa
  real existe); máscara exige DV inválido.
- **2026-07-11 — Não persistir a identificação**: o resolver roda na leitura (render). O snapshot
  guarda o que a SEFAZ devolveu; o vínculo com o participante real é derivado. Se o usuário
  cadastrar o participante depois, a identificação passa a funcionar retroativamente sem migração.
- **2026-07-11 — CNPJ mascarado não cadastra nada**: nem participante (auto-cadastro), nem cliente
  (classificação). Cadastro exige documento completo.

## Decisões em aberto

- Persistir o vínculo identificado (coluna `participante_id` no snapshot) se aparecer necessidade
  de consultar/filtrar por contraparte identificada em SQL (hoje é só render).
- Aplicar o resolver em outras superfícies que leem `nfe_consultas`/`cte_consultas` (listagem
  mista, detalhe da nota, BI) — hoje cobre a tela de resultado da busca avulsa.
- **Consulta com certificado A1** (task separada, fora do escopo deste resolver): plugar o cert
  cadastrado no `DocumentoConsultaService`/InfoSimples pra receber dados completos + tributos.
  Este resolver não muda quando isso acontecer (vira fallback dos usuários sem cert).

## Log de progresso

- 2026-07-11 — Bug identificado (nota HIDRATOP id 42, dest RAIZEN mascarado tratado como
  desconhecido). Resolver criado, integrado em 6 pontos, 27 testes alvo + suíte clearance 102
  passed. Validado contra prod. Worker reiniciado.
- 2026-07-11 — Caminho A1 (dados completos, resolver no-op) documentado e cravado em teste
  dedicado (`ClassificarPartesTest`, cenário `consulta_sem_certificado=false`). Seção de
  debug/troubleshooting adicionada com sintomas, queries e casos reais de referência.
- 2026-07-11 — **Banner "Consulta pública (sem certificado digital)"** no resultado da busca
  avulsa (`consulta_sem_certificado=true`): explica a máscara (contraparte, descrições de itens
  reduzidas `C...`, totais/tributos vazios) com CTA "Cadastrar certificado A1" →
  `/app/minha-empresa#certificado-digital` (âncora nova na seção do certificado). Se o usuário
  já tem cert válido (`certificados_digitais.user_id` + `validade >= hoje`), o copy muda e o CTA
  some (consumo do cert ainda não existe). Pill informativa também no header de Produtos.
  SPA ganhou scroll pra âncora (`#id`) após render (`spa.js` + `npm run build`). Eventos SEFAZ
  viraram **linha do tempo** vertical (Emissão → eventos ordenados por data parseada de
  `dd/mm/yyyy às HH:MM:SS±TZ`; `detalhes.eventos_chips` → `eventos_timeline`, chips do lote
  intactos). Suíte clearance 105 passed / 349 assertions.
