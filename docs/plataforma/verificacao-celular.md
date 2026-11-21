---
status: em-andamento
atualizado: 2026-11-20
owner: felipe
tags: [seguranca, auth, whatsapp, admin]
---

# Verificação de celular por WhatsApp

## Por quê

O cadastro exige `users.telefone`, mas ninguém confere se o número pertence à pessoa. Para o
Felipe, confirmar o celular importa **mais** que confirmar o e-mail (que segue soft: `MustVerifyEmail`
sem middleware `verified`, ver docblock de `User`). Objetivo: o admin poder exigir o número
confirmado de todos, ou só de contas que ele marcou como suspeitas.

## Metas / não-metas

- **Meta:** código de 6 dígitos enviado ao WhatsApp da pessoa, digitado numa tela de trava na
  entrada do `/app`.
- **Meta:** modos — opcional (padrão), obrigatório por usuário (marca do admin, serve de piloto),
  obrigatório por conta suspeita (marca do admin; suspeita exige celular **e** e-mail) e
  obrigatório para todos (chave global do admin).
- **Não-meta:** 2FA a cada login. Confirma-se uma vez; refaz só se o número mudar.
- **Não-meta:** API `/v1`. Token é da `Account`, não passa pela sessão.
- **Anti-meta:** trancar fora quem não consegue receber WhatsApp sem saída — admin sempre pode
  marcar o número como confirmado na ficha.

## Abordagens consideradas

- **A. Trava na entrada (escolhida pelo Felipe, 2026-11-20).** Middleware no grupo `/app`; quem
  precisa confirmar e ainda não confirmou só vê a tela de verificação. Um ponto de controle.
- **B. Trava nas ações sensíveis** (cota, trial, API, pagamento). Cadastro sem atrito, mas cada
  ação nova é uma brecha esquecida. Descartada.

## Desenho

**Dados** (editar `0001_01_01_000000_create_users_table.php` + `ALTER` em prod; registrar em
`schema.md`):
- `users.telefone_verificado_em` (timestamp, null) — limpa quando `telefone` muda.
- `users.exige_celular_em` (timestamp, null) — exigência individual, sem acusar suspeita.
- `users.suspeita_em` (timestamp, null), `users.suspeita_motivo` (string, null),
  `users.suspeita_por` (FK user admin, null).

**Chave global:** `comercial_parametros.celular_obrigatorio` via `ComercialParametroService`,
default `false` (chave ausente = desligado). *Chamada minha: reaproveita a tabela chave-valor que
o admin já edita, evita tabela nova.*

**Regra (`App\Support\Auth\VerificacaoExigida`, fonte única):**
- precisa de celular = `celular_obrigatorio` ligado **ou** `exige_celular_em` **ou** `suspeita_em`;
- precisa de e-mail = `suspeita_em` preenchido;
- impersonação nunca é travada.

**Middleware `ExigeVerificacaoContato`** no grupo `/app`, depois de `EnsureNaoBloqueado`.
Liberadas: a própria tela/rotas de verificação, logout, links de suporte. AJAX/JSON recebe `409`
com `redirect`; navegação comum recebe redirect para `/app/verificar-contato`.

**Código** (cache, sem tabela): hash do código, TTL 10 min, 5 tentativas, reenvio após 60 s,
teto de 5 envios/hora por usuário e por número. Envio pela `EvolutionWhatsappService`, texto sem
emoji. Evolution fora do ar → mensagem honesta na tela + link de suporte.

**Tela** `/app/verificar-contato`: mostra o número (mascarado), "Enviar código", campo do código,
"Trocar número" (normaliza BR, salva e reinicia). Se suspeita, segundo passo de e-mail com o fluxo
atual de `EmailVerificationController`. Light e dark, desktop e celular.

**Modo opcional:** aviso discreto no perfil com botão "Confirmar celular", sem trava.

**Admin** (ficha do usuário, escrita no `AdminUsuarioAcaoController`): selo verificado/não,
"Exigir confirmação de celular" / "Dispensar", "Marcar como suspeita" (motivo obrigatório) / "Remover suspeita", "Marcar celular como
confirmado". Chave global na tela de parâmetros do admin. Toda ação vai para a trilha de auditoria.

**Multiusuário:** cada pessoa confirma o próprio número; a marca de suspeita é por usuário.

**Número repetido:** número já confirmado em outra conta **não bloqueia**; a ficha do admin
mostra "também confirmado em: <contas>" (decisão do Felipe, 2026-11-20 — sócios e escritórios
dividem número).

**Trial:** pedido em `/app/ganhe-saldo` exige celular confirmado mesmo no modo opcional (decisão
do Felipe, 2026-11-20). O formulário leva à tela de verificação e volta.

## Rollout

1. Entregar com a chave global **desligada**.
2. Piloto: admin marca "Exigir confirmação de celular" na conta do Felipe; ele testa o fluxo real
   (envio, código errado, reenvio, troca de número, light/dark, celular).
3. Só depois do ok dele, ligar `celular_obrigatorio` para todos.

## Para o implementador

Nomes de rota/classe, copy da tela e do WhatsApp, layout do selo na ficha.

## Log

- 2026-11-20 — desenho inicial, abordagem A escolhida; aprovado com número repetido = aviso,
  trial exige celular, piloto na conta do Felipe antes de ligar para todos.
- 2026-11-20 — implementado (working tree, sem commit): colunas em `users` (ALTER aplicado em prod),
  `VerificacaoExigida`, `CodigoCelularService` (cache), middleware `ExigeVerificacaoContato`, tela
  `/app/verificar-contato` (`?opcional=1` para confirmação voluntária), ações na ficha do admin,
  gate no trial, aviso no perfil, chave `celular_obrigatorio` em `/app/admin/comercial` (desligada).
  Reset da confirmação mora num hook `saving` do `User` (cobre todo escritor). Falta: piloto do Felipe.
- 2026-11-20 — piloto ligado na conta 1 (Felipe). Usuários antigos (decisão do Felipe): aviso no
  topo com prazo **05/12/2026** (`VerificacaoExigida::PRAZO_PADRAO`) + botão no perfil que abre
  modal (layout, `partials/confirmar-whatsapp`); sem celular válido (10 contas: 8 vazias, 1 fixo,
  1 inválido, incluindo 2 admins) = informar número obrigatório já (`VerificacaoExigida::numero`).
  Em 05/12 a chave `celular_obrigatorio` é ligada À MÃO. Nada de disparo em massa de código
  (risco de bloqueio do número da Evolution). Membro de leitura isento do 403 nas rotas de
  verificação; admin travado passa em `app.admin.*`.
- 2026-11-20 — modal refeito em 3 etapas (número → 6 caixas → confirmado). Caixas e máscara em
  `public/js/verificacao-contato.js` + `partials/otp-caixas`: só dígitos entram, colar aceita lixo
  em volta, a sexta caixa confirma sozinha. **Regra do Felipe: o servidor recebe e grava telefone
  e código SÓ com dígitos** (tela de trava, modal e `atualizarPerfil`).
- 2026-11-20 — perfil ganha bloco "WhatsApp" no molde do "E-mail de acesso" (selo Confirmado/Não
  confirmado, número, botão que abre o modal) e máscara no campo Telefone; ficha do admin mostra
  selo "WhatsApp confirmado/não confirmado" (+ "Suspeita") no topo e linha WhatsApp em "Conta e acesso".
- 2026-11-20 — mensagem do WhatsApp enxuta: `Código OficialData: 123456 (vale 10 min)`. CPF do perfil
  trava depois de salvo (servidor recusa troca/remoção com 422; só o admin troca, no formulário de
  edição do usuário, com trilha em `usuario_editar`).
