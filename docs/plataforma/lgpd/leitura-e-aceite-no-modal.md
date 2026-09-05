---
status: concluido
atualizado: 2026-08-08
owner: OficialData
tags: [plataforma, lgpd, leitura-e-aceite-no-modal]
---

# Leitura e aceite dos documentos legais dentro do produto

**Entregue em 2026-08-08.** Termos de Uso e Política de Privacidade passam a ser lidos e aceitos
**dentro** do OficialData, num leitor em modal. `/termos` e `/privacidade` continuam existindo, mas
viraram superfície **pública** (visitante sem conta, SEO).

## Problema

O aceite existia desde a fase 1 e o re-aceite forçado desde a 2.2, mas em toda superfície a
**leitura** era um link para fora:

| Superfície | O que fazia | Consequência |
|---|---|---|
| Formulário de criação de conta | `<a href="/termos">` sem `target` | o visitante saía da página e **perdia o formulário inteiro** |
| Modal pós-cadastro (etapa 2) | link em aba nova | aceite sem nenhuma evidência de que o texto foi exibido |
| Interstitial de re-aceite | link em aba nova | idem, e o titular sai do app justamente na hora de provar o consentimento |
| Centro de privacidade | link em aba nova | rota fora de `/app/` = full-load no SPA; a aba nova só disfarçava |

Junto disso, o **texto** estava copiado dentro das blades da landing (`landing_page/paginas/*`), com
chrome, breadcrumb e CTA misturados. Não havia como exibir o mesmo texto em outro lugar sem
duplicar a cláusula — e cláusula duplicada diverge, enquanto a trilha carimba a mesma versão nas
duas.

## Arquitetura

```
config/legal.php ──── versão + vigência de cada documento (fonte única)
        │
App\Support\DocumentoLegal ──── registro: slug -> título, texto, versão,
        │                       coluna do `users`, tipo na trilha
        ├── resources/views/legal/conteudo/{termos,privacidade}.blade.php   (TEXTO puro)
        ├── landing_page/paginas/{termos,privacidade}.blade.php   (página pública: chrome + @include)
        └── LegalController::conteudo  → JSON { titulo, versao, vigente_desde, html }
                    │
        resources/views/components/legal-leitor.blade.php   (leitor em modal)
                    │
        LegalController::aceitar  →  App\Services\Lgpd\AceiteDocumentoService
                                         ├── carimba a coluna de versão do documento
                                         ├── atualiza users.terms_accepted_at
                                         └── grava consent_logs (append-only)
```

**Plugar um documento novo = 1 entrada em `DocumentoLegal::MAPA` + 1 blade de conteúdo.** Signup,
interstitial e centro de privacidade percorrem `DocumentoLegal::slugs()` — nenhum deles conhece
"termos" e "privacidade" por nome.

### O leitor (`<x-legal-leitor />`)

Listener **delegado** em `document` (funciona em conteúdo que o SPA injeta depois), guardado por
`window.__legalLeitorPronto` para não registrar N vezes a cada navegação SPA. Gatilho por atributo:

```html
<button data-legal-abrir="termos">Ler</button>                                  <!-- leitura -->
<button data-legal-abrir="termos" data-legal-modo="marcar"
        data-legal-alvo="#terms_aceitos">Ler e concordar</button>               <!-- marca checkbox -->
<button data-legal-abrir="privacidade" data-legal-modo="aceite"
        data-legal-apos="recarregar">Ler e aceitar</button>                     <!-- POST + trilha -->
```

- `marcar` — usado onde a conta ainda não existe (signup) ou onde há **um POST só no fim**
  (interstitial). Além de marcar, **remove o `disabled`** do checkbox alvo: checkbox desabilitado
  não é enviado no POST, e era assim que o aceite se perdia em silêncio.
- `aceite` — usado no centro de privacidade, quando o titular chega lá por navegação SPA com a
  versão já defasada (o middleware só intercepta GET full-page, então essa porta existe).

### Read gate — botão que nunca fica inerte

Primeira versão era checkbox desabilitado + botão desabilitado, ambos liberados só ao rolar o texto
até o fim. Na prática o usuário clicava nos dois e **nada acontecia**: passou por bug, e foi
relatado como "os botões de confirmar não funcionam". Dois cliques sem resposta e uma dica de 11px
em cinza não são um gate, são um beco.

Hoje há **um** botão, sempre clicável, que troca de papel conforme a leitura:

| Estado | Rótulo | O que faz |
|---|---|---|
| falta texto | `Continuar lendo` (cinza) | avança ~90% da altura visível |
| fim alcançado | `Li e concordo` (navy) | confirma |

Ao lado dele, `NN% lido` e uma barra fina colada no fim do texto. `leituraCompleta` é **monotônico**:
rolar de volta pra cima não retira o direito de confirmar. Texto que cabe sem rolagem conta como
100% na hora.

O avanço usa **atribuição direta em `scrollTop`**, não `scrollBy({behavior:'smooth'})` — scroll
suave não acontece sob `prefers-reduced-motion` nem em headless, e o botão ficava clicando sem sair
do lugar (reproduzido: 13 cliques, travado em 51%).

## Aceite por documento

Antes, "aceitar" era um checkbox só, que carimbava as duas colunas de uma vez. Agora cada documento
tem sua confirmação, sua coluna e sua linha na trilha:

- `TermosReaceiteController::show` lista **só o que está pendente** (`DocumentoLegal::desatualizados`).
- `aceitar` recebe `documentos[]` e **recusa aceite parcial** — meio aceite devolveria o titular ao
  interstitial no clique seguinte.
- O centro de privacidade mostra a data de aceite **por documento**, lida da trilha
  (`PrivacidadeController::ultimoAceitePorDocumento`). `users.terms_accepted_at` guarda só o aceite
  mais recente, qualquer que seja o documento; repetir essa data nas duas linhas mentiria em uma.

## Versão 1.1 dos documentos (2026-08-08)

O texto mudou junto com esta entrega (passou a descrever o re-aceite dentro da plataforma e o
registro da trilha), então `legal.terms_version` e `legal.privacy_version` subiram para **1.1** e
`*_vigente_desde` para `2026-08-08`. Consequência direta e intencional: **todo titular vê o
interstitial de re-aceite no próximo carregamento full-page.**

Para segurar isso em produção sem mexer no código: `LEGAL_TERMS_VERSION=1.0` e
`LEGAL_PRIVACY_VERSION=1.0` no `.env`. Não há config cache em `bootstrap/cache/` nos serviços de
prod hoje — o valor de `config/legal.php` vale na hora.

## Decisão revista: scroll-to-bottom

A fase 1 registrou "**não** forçar scroll-to-bottom no aceite" e isso **continua valendo no
formulário de signup** — lá o checkbox segue livre, para não colocar fricção no funil; os botões só
trocaram o link de saída pelo leitor.

O gate de rolagem entrou onde não custa conversão e onde a prova importa: **modal pós-cadastro
(etapa 2)** e **interstitial de re-aceite**. A LGPD não exige rolagem; o que ela exige é
consentimento informado. O gate é o que transforma "havia um link" em "o texto foi apresentado" —
desde que ele nunca deixe o usuário sem saída, ver "Read gate" acima.

## Interstitial de re-aceite — GUI (2026-08-08)

O interstitial era um card de 34rem com dois checkboxes cinzas e um "Ler" discreto na ponta
direita. Três problemas concretos, todos corrigidos:

- **Ninguém sabia o que estava aceitando.** "Atualizamos os termos" sem dizer o que mudou é pedido
  de assinatura em branco. Cada documento agora traz **O que mudou** — bullets vindos de
  `legal.terms_novidades` / `legal.privacy_novidades`, expostos por `DocumentoLegal::novidades()`.
  **Ao subir a versão, TROCAR esses itens**; lista velha ao lado de texto novo é pior que lista
  nenhuma. Lista vazia esconde o bloco.
- **O alvo do clique era o botãozinho, não o documento.** O **card inteiro** virou gatilho
  (`data-legal-abrir` no container, `role="button" tabindex="0"`). O leitor ganhou handler de
  `keydown` para Enter/Espaço — `<div role="button">` não dispara click no teclado como `<button>`.
- **Botão travado sem explicação = beco.** Barra de progresso (`0 de 2`), estado por card
  (círculo vazio → ✓ verde, "Ler" → "Aceito", borda e fundo verdes) e o texto sob o CTA dizendo
  quantos faltam. Mais marca no topo (sem sidebar, a página parecia erro de navegador), vigência
  por documento e contato de dúvida no rodapé.

O bloco "O que mudou" usa **borda à esquerda, não fundo próprio**: o card troca de cor ao ser
aceito e um fundo cinza virava mancha em cima do verde. O rótulo "O que mudou" fica: sem ele os
bullets parecem resumo do documento, não a lista da versão.

**Compactação (2ª passada):** card de 42rem → 38rem e altura de ~750px → ~505px. Saiu o eyebrow
(redundante com o título), o subtítulo virou uma linha, o contador virou pílula `0/2` na mesma
linha do título, cada documento passou a caber em uma linha + bullets (`px-3 py-2.5`, versão
inline em cinza no lugar do badge, marcador de 20px) e o rodapé juntou nota da trilha + "Sair" numa
linha só.

## Testes

- `tests/Feature/Lgpd/LeituraDocumentosLegaisTest.php` (11) — endpoint público, 404 de slug
  desconhecido, mesmo texto na página pública e no leitor, aceite por documento, aceite não vaza
  para o outro documento, sem link de saída no centro e no formulário.
- `tests/Feature/Lgpd/ReaceiteTermosTest.php` (+5) — aceite parcial recusado, leitura no modal,
  pendência só do documento defasado, bloco "O que mudou" + card como gatilho.
- `tests/Feature/Lgpd/CentroPrivacidadeTest.php` — o teste que exigia `target="_blank"` na rota
  pública foi **invertido**: agora exige que o link de saída **não exista**.

Suíte `tests/Feature/Lgpd`: 68 ✓ (211 assertions).

## Verificação visual

Renderizada e conferida em headless (ver memory `feedback-render-view-autenticada-headless`):
interstitial, leitor aberto com o texto real, centro de privacidade nos dois estados (em dia /
desatualizado), bloco legal do formulário e etapa 2 do modal de boas-vindas. Probe de JS confirmou
a máquina de estados: checkbox travado antes de rolar, liberado depois, botão travado até o
checkbox, checkbox do documento marcado **e habilitado** ao confirmar, submit do interstitial só
liberando com os dois documentos.
