---
status: concluido
atualizado: 2026-08-21
owner: OficialData
tags: [landing, banners, capturas, home]
---

# Landing — provas visuais da home

Destilado do handoff de banners (2026-08-16 a 2026-08-19), que foi apagado depois de concluído.
Aqui fica só o que continua verdadeiro e o que custa caro reaprender.

## O que a home mostra hoje

`resources/views/landing_page/paginas/inicio.blade.php`:

- **"Uma base, três operações"** — três cards, cada um com `figure.od-vertical-card__shot`
  (captura real + legenda curta). Não há ícone outline stock, nem `<ul>` de bullets, nem variante
  `--primary`. No celular, **uma captura de celular por card** — `--od-shot-zoom` não existe mais.
- **"Catálogo aberto"** — desde 2026-08-19 a seção **renderiza o catálogo de verdade**, não uma foto
  dele. 🔴 Por isso a home **não inclui mais o `modal-catalogo`**: com a vitrine na própria página, o
  modal seria o mesmo conteúdo duas vezes.
- 🔴 **Fontes sensíveis ficam fora da porta de entrada, de propósito**: antecedentes criminais,
  mandados de prisão e afins não abrem a home.

## Recaptura automatizada

`php artisan landing:capturar-telas` + `scripts/landing-capturas/capturar.sh`.

**Não é um comando artisan puro, e não pode ser**: `chromium` e `node` vivem no HOST e o container
não tem nenhum dos dois — o artisan orquestra, o script executa fora. `medir.js` devolve o retângulo
de cada card e é ele que define o recorte.

🔴 **O script recusa o usuário 1** (conta real do dono): fotografar a landing a partir dela
publicaria dado de cliente. Existe seeder de conta de demonstração — **nunca** apontá-lo para o
usuário 1.

## Armadilhas já pagas — não repetir

| Armadilha | O que acontece |
|---|---|
| **CSS passa pelo Vite** | Editar `resources/css/public-site.css` não muda nada sem `npm run build`. O `npm` só existe no HOST, não no container |
| **Screenshot em branco** | Imagem abaixo da dobra não rasteriza em headless: capturar com `ALTURA` maior que a página inteira (16000 no mobile) **e** rodar `carregar-imgs.js` antes |
| **Recorte cortando letra** | Medir rente ao conteúdo perde a primeira e a última letra quando a moldura tem `border-radius` + `overflow: hidden`. Medir pela caixa **com** padding |
| **Cookie de sessão** | Navegar autenticado na landing redireciona para o app — usar `--user-data-dir` limpo |
| **Preferência de visão** | O painel muda por `users.dashboard_prefs['visao']`. Se alterar para capturar, **restaurar depois** |
| **Sessões headless** | Cada captura cria linha em `sessions`: limpar por `user_agent like '%HeadlessChrome%'` |
| **`cover` corta** | Nenhum ajuste de zoom conserta recorte de `cover` — o pixel não está no arquivo. Recapturar |

## Aberto

- **Workspaces de "Além da consulta" ainda são mockups desenhados em HTML**, não capturas do
  produto. Trocá-los é a mesma correção que os três banners receberam e hoje cabe num comando — mas
  a seção é a mais elaborada da página e a troca mexe em muita marcação. **Decisão de produto,
  conversar antes.**

## Log

- **2026-08-21** — Handoff destilado neste doc e apagado. O pendente "mount de `public/images`"
  fechou junto: os containers foram recriados na renomeação para OficialData, então o bind
  `public/images:ro` finalmente vale e asset novo não precisa mais de `docker cp`.
- **2026-08-19** — "Catálogo aberto" passou a renderizar o catálogo real; `modal-catalogo` saiu da home.
- **2026-08-17** — Banners recapturados com escala igual; recaptura automatizada.
