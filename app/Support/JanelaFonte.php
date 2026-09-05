<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Fonte em JANELA FECHADA: o código está em produção, o preço está certo, mas só o admin consegue
 * selecionar e executar. Mesma ideia da [[BuscaBens]] — produto que existe e ainda não abriu.
 *
 * Existe porque "ligar a fonte" tinha só dois estados: invisível ou vendendo. Faltava o estado do
 * meio, que é onde toda fonte nova passa: dá para clicar, mas ninguém de fora pode pagar por uma
 * entrega que ainda não foi exercida ponta a ponta.
 *
 * **A fonte continua aparecendo no catálogo para todo mundo**, com o motivo de manutenção — o card
 * anuncia o estado do PRODUTO, não o privilégio de quem olha. É a mesma regra do selo `BREVE` da
 * Busca de Bens.
 *
 * 🔴 **Sem ator resolvível, a janela NÃO restringe — e isso é deliberado.** `grupos()` e
 * `chavesDisponiveis()` também rodam fora de requisição: `AplicabilidadeMatriz` os consulta dentro
 * do job, onde não há sessão. Se a ausência de ator virasse "bloqueado", o worker recusaria uma
 * fonte de um lote **já cobrado** — trocaríamos uma venda indevida por um calote nosso. A trava que
 * protege o cliente é a da REQUISIÇÃO, que é onde a compra acontece.
 */
final class JanelaFonte
{
    /** Chaves em janela fechada. Vazio = nenhuma; abrir é tirar a chave do config, sem deploy. */
    public static function fechadas(): array
    {
        return array_values(array_filter((array) config('advocacia.fontes_janela_admin', [])));
    }

    public static function emJanelaFechada(string $chave): bool
    {
        return in_array($chave, self::fechadas(), true);
    }

    /** Esta requisição pode selecionar e executar a fonte? Lê o ATOR, nunca `Auth::user()` direto. */
    public static function liberada(string $chave): bool
    {
        return self::liberadaPara(self::ator(), $chave);
    }

    public static function liberadaPara(?User $user, string $chave): bool
    {
        if (! self::emJanelaFechada($chave)) {
            return true;
        }

        // Ver o 🔴 do docblock: fora de requisição não há quem barrar, e barrar aqui quebraria o
        // job de um lote pago.
        if (! $user) {
            return ! app()->runningInConsole() ? false : true;
        }

        return (bool) $user->is_admin;
    }

    /**
     * O ATOR da requisição — quem está operando, não o dono da conta.
     *
     * 🔴 `ResolveAccountContext` faz `Auth::setUser($owner)` em rota de conta: ler `is_admin` de
     * `auth()->user()` erra nas duas direções (o admin dentro da conta de um cliente perde o
     * acesso; o colaborador dentro da conta de um admin ganha). Mesma resolução da `BuscaBens`.
     */
    private static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
