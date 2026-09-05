<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Quem enxerga a Busca de Bens funcionando — fonte ÚNICA do gate.
 *
 * O produto está no ar, mas em janela fechada: só admin recebe a tela real (carteira, dossiê,
 * cobertura, ofertas). Para o resto a rota responde a vitrine "em breve" e o item da sidebar
 * ganha o selo — o item CONTINUA no menu de propósito: esconder o destino é mentir por omissão
 * sobre um produto que existe e vai abrir.
 *
 * Três consumidores leem daqui (controller, sidebar, Ctrl+K). Repetir `is_admin` em cada um era
 * garantir que um deles envelhecesse na hora de abrir para todo mundo
 * ([[feedback-fonte-unica-entre-features]]).
 *
 * 🔴 **São TRÊS janelas desde 2026-08-30, não uma.** Antes havia um gate só, e abrir a investigação
 * abriria junto o acervo e o dossiê — três coisas com prontidão bem diferente:
 *
 * | Janela | Chave | Estado |
 * |---|---|---|
 * | canvas `/app/investigacao` | `BUSCA_BENS_PUBLICA` | ✅ aberto |
 * | acervo `/app/bens` | `BUSCA_BENS_ACERVO_PUBLICO` | fechado (abre vazio para conta nova) |
 * | dossiê (gerar/baixar) | `BUSCA_BENS_DOSSIE_PUBLICO` | fechado (cobra, fila, 39 páginas) |
 *
 * Abrir qualquer uma = a chave dela `=true` no `.env` (+ `config:cache` em app, workers e
 * scheduler). Sem deploy, sem tocar nestas classes.
 */
class BuscaBens
{
    /**
     * Gate desta requisição. Lê o ATOR, nunca `Auth::user()` direto.
     *
     * 🔴 `ResolveAccountContext` faz `Auth::setUser($owner)` em rota de conta: quem `auth()->user()`
     * devolve ali é o DONO da conta, não quem está operando. Ler `is_admin` dali erra nas duas
     * direções — o admin que entra na conta de um cliente perde a tela, e o colaborador comum
     * dentro da conta de um admin GANHA. É o mesmo motivo pelo qual `EnsureAdmin` resolve o ator.
     */
    public static function liberada(): bool
    {
        return self::liberadaPara(self::ator());
    }

    public static function liberadaPara(?User $user): bool
    {
        return self::abertaPara($user, 'busca_bens.publica');
    }

    /**
     * O ACERVO `/app/bens` — fechado mesmo com a investigação aberta (2026-08-30).
     *
     * Não é cautela sobrando: a tela responde "o que já foi localizado nesta conta", e para quem
     * acabou de chegar ela abre vazia. O trabalho começa no canvas, e é para lá que o menu manda —
     * mandar o cliente novo para um acervo em branco é vender um produto pela sua pior tela.
     */
    public static function acervoLiberado(): bool
    {
        return self::acervoLiberadoPara(self::ator());
    }

    public static function acervoLiberadoPara(?User $user): bool
    {
        return self::abertaPara($user, 'busca_bens.acervo_publico');
    }

    /**
     * O DOSSIÊ da investigação (gerar e baixar o PDF) — fechado (2026-08-30).
     *
     * É a peça mais cara e a menos rodada do módulo: cobra, despacha para a fila e monta 39 páginas
     * com imagens embutidas (medido no caso 20: 9 s e >200 MB). Abrir o canvas não obriga a abrir
     * isto junto — foi exatamente por juntar tudo num gate só que a abertura de hoje liberou três
     * coisas de prontidão diferente de uma vez.
     *
     * 🔴 O selo "Breve" na toolbar NÃO é o gate. As três rotas do dossiê recusam no servidor;
     * esconder o botão sem fechar a rota é convite a adivinhar a URL.
     */
    public static function dossieLiberado(): bool
    {
        return self::dossieLiberadoPara(self::ator());
    }

    public static function dossieLiberadoPara(?User $user): bool
    {
        return self::abertaPara($user, 'busca_bens.dossie_publico');
    }

    /**
     * A JANELA está aberta para a base? — sem olhar quem pergunta.
     *
     * 🔴 É o que o SELO "Breve" precisa saber, e é diferente do gate de acesso. O selo anuncia o
     * estado do PRODUTO, não o privilégio de quem olha: por isso ele aparece para todos, admin
     * incluído, enquanto a janela está fechada. Ler o gate do ator faria o selo sumir só para o
     * admin — que é exatamente quem NÃO deveria achar que a tela já abriu para os clientes.
     *
     * Foi o erro cometido e pego pelo teste em 2026-08-30, e a regra já estava escrita no
     * CLAUDE.md antes disso.
     */
    public static function janelaPublica(): bool
    {
        return (bool) config('busca_bens.publica', false);
    }

    public static function janelaAcervoPublica(): bool
    {
        return (bool) config('busca_bens.acervo_publico', false);
    }

    public static function janelaDossiePublica(): bool
    {
        return (bool) config('busca_bens.dossie_publico', false);
    }

    /**
     * A regra de ACESSO, escrita UMA vez: admin sempre enxerga; o resto depende da chave daquela
     * janela.
     *
     * As três janelas passam por aqui de propósito. Cada uma com o próprio `if` seria três lugares
     * para alguém esquecer o `! $user` — e usuário nulo tem de dar `false`, nunca `true` por
     * omissão.
     */
    private static function abertaPara(?User $user, string $chave): bool
    {
        if (! $user) {
            return false;
        }

        return (bool) config($chave, false) || (bool) $user->is_admin;
    }

    private static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
