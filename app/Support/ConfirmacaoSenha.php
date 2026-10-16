<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Reconfirmação de senha para ver segredo já emitido (token da API, segredo do webhook).
 *
 * Mesma chave de sessão do `RequirePassword` do Laravel, para um `password.confirm` futuro
 * reaproveitar a confirmação feita aqui. A janela é nossa (`api.tokens.confirmacao_senha_segundos`,
 * 15 min), bem mais curta que as 3 h do framework: o que se libera é credencial que movimenta o
 * saldo da conta.
 *
 * Confere a senha do ATOR logado, nunca a do dono: quem prova ser quem diz é quem está diante da
 * tela. docs/plataforma/api/tela-tokens.md §2.2.
 */
final class ConfirmacaoSenha
{
    public const CHAVE_SESSAO = 'auth.password_confirmed_at';

    public static function valida(Request $request): bool
    {
        $em = (int) $request->session()->get(self::CHAVE_SESSAO, 0);
        $janela = (int) config('api.tokens.confirmacao_senha_segundos', 900);

        // `now()`, não `time()`: é o relógio que o teste consegue adiantar.
        return $em > 0 && (now()->getTimestamp() - $em) < $janela;
    }

    public static function confirmar(Request $request, string $senha): bool
    {
        $usuario = $request->user();

        if ($usuario === null || $senha === '' || ! Hash::check($senha, (string) $usuario->getAuthPassword())) {
            return false;
        }

        $request->session()->put(self::CHAVE_SESSAO, now()->getTimestamp());

        return true;
    }
}
