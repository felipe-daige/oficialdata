---
status: concluido
atualizado: 2026-08-16
owner: OficialData
tags: [verticais, advocacia, revisao-migracao-dominio-2026-08-14]
---

# Achados da revisão na migração de domínio (não revisados pelo dono da mudança)

Contexto: a revisão de 2026-08-14 rodou sobre a branch `revisao/cobertura-vitrine` **e** sobre a
árvore suja. A árvore carregava uma mudança em andamento de OUTRA sessão — a migração
`fiscaldock.com.br` → `oficialdata.com.br`, com o novo `app/Support/Marca.php`. Estes seis achados
são daquela mudança, não do trabalho de cobertura. Ficam aqui para não morrerem junto com a sessão.

> ✅ **OS SEIS FORAM FECHADOS em 2026-08-16** (commit `cde58a81`), exceto o #4, que fica aberto
> por decisão registrada. O que cada um virou:
>
> | # | Achado | Desfecho |
> |---|---|---|
> | 1 | `support_address` não tirava o `www.` | `config/mail.php` passa a ser só `env(...)` sem default; a derivação fica em `Marca`, e o `SupportController` usa `Marca::emailSuporte()` em vez de `config()` cru |
> | 2 | UID do ICS no domínio antigo | **Medido antes de decidir: `users.agenda_token` não-nulo = 0.** Sem base instalada, congelar o namespace no domínio abandonado não protegia ninguém — a constante passa a `oficialdata.com.br`, com a query de conferência no docblock |
> | 3 | rota `/robots.txt` inalcançável | Coexistência mantida (a imagem embarca o arquivo), mas coberta por `tests/Feature/RobotsTxtTest.php`. **Achado extra:** a imagem anuncia `fiscaldock.com` — domínio que nunca foi do produto |
> | 4 | bind de ARQUIVO no compose | 🔴 **Aberto por decisão.** Trocar por diretório sombrearia `public/` inteiro, que carrega assets da imagem. A saída certa é a imagem parar de embarcar o `robots.txt`; até lá, o bind fica. **Confirmado na prática:** o inode do `.env` do `app-test` já tinha divergido (host `387060` × container `385209`), e a suíte rodava com `APP_URL` do domínio velho |
> | 5 | docblock do IMAP com a caixa errada | Corrigido para `certidoes@`, com o motivo de não ser `contato@` |
> | 6 | JSON-LD com o nome hardcoded | Corrigido em **cinco** blades, não nas duas listadas: `inicio`, `precos`, `solucoes/index`, `blog/index`, `blog/show` |
>
> Achado colateral: `PdfReportTest` cravava `fiscaldock.com.br` e só passava por causa do `.env`
> velho preso no inode do container de teste. Recriado o container, o teste caiu — o código estava
> certo. Hoje ele afirma o comportamento (host de `APP_URL`, sem esquema e sem `www.`).

## 1. `config/mail.php` — default de suporte não passa pelo `Marca::dominio()`

O default de `support_address` deriva o domínio com `parse_url(..., PHP_URL_HOST)` inline e **não
tira o `www.`**. Com `APP_URL=https://www.oficialdata.com.br` o default vira
`suporte@www.oficialdata.com.br`, caixa que não existe. `Marca::dominio()` já faz o strip
(`preg_replace('/^www\./i', ...)`) e é a fonte única declarada.

Efeito colateral: com `config('mail.support_address')` sempre preenchido, o fallback
`self::caixa('suporte')` em `Marca::emailSuporte()` vira código morto. E o docblock do próprio
`Marca` diz que evitou `config/` porque config é cacheado em produção — a mudança devolve a
derivação de domínio para lá.

## 2. `PrazosController` — UID do ICS fixado no domínio ANTIGO duplica agenda

`IcsFeed` emite `UID:<uid>@<dominio>`. O valor era `$request->getHost()`; quem sincronizou depois do
corte de 2026-08-12 já tem UID `@oficialdata.com.br` guardado no cliente de calendário. Fixar em
`fiscaldock.com.br` faz cada evento voltar como novo e **duplica a agenda inteira** dessas pessoas —
exatamente o que o comentário diz estar evitando. Fixar o domínio é a correção certa; a constante
precisa casar com o host que foi emitido por último, e a janela de migração é custo consciente.

## 3. `public/robots.txt` — rota declarada fonte da verdade, mas inalcançável

`routes/web.php` registra `/robots.txt` derivando o `Sitemap:` de `Marca::url()`, e o cabeçalho do
arquivo estático chama a rota de "fonte de verdade". Só que o nginx serve o estático primeiro: a
requisição nunca chega ao PHP. Na prática vale a linha hardcoded do arquivo. Mudar `APP_URL`
atualiza a rota (morta) e deixa o servido apontando para o domínio velho — o drift que a mudança
queria eliminar. Ou o estático sai, ou a rota sai.

## 4. `docker-compose.yml` — bind de ARQUIVO único (`public/robots.txt`)

Mesmo furo que o `CLAUDE.md` já documenta para o `phpunit.xml`: bind de arquivo resolve o inode na
subida do container; `git checkout`, `git pull` ou save atômico do editor trocam o inode e o
container segue servindo o conteúdo antigo, sem sintoma visível. Montar o diretório ou embutir o
arquivo na imagem evita.

## 5. `ImapInboxReader` — docblock aponta a caixa errada

O comentário reescrito diz que `CERTIDOES_IMAP_USER` é "hoje contato@"; o `.env` implantado tem
`certidoes@oficialdata.com.br` (mesma caixa de `ADVOCACIA_EMAIL_SOLICITANTE`). Quem for depurar
entrega de certidão perdida vai abrir a caixa errada — e `contato@` recebe mail de verdade, então a
hipótese errada demora a cair. Ver [[reference-emails-transacionais]] em `docs/superpowers/specs/`.

## 6. JSON-LD com o nome da marca hardcoded

`landing_page/paginas/inicio.blade.php` (linhas 6, 32, 42) e `blog/index.blade.php` mantêm
`'name' => 'OficialData'` literal ao lado de chamadas `Marca::url()`. O `llms.blade.php` já usa
`Marca::nome()`. No próximo rename, o `llms.txt` acompanha e os schemas Organization/WebSite/Service
seguem anunciando o nome velho no domínio novo.
