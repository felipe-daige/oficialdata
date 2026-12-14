<?php

namespace App\Services\Ficha;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * "Continuar com Google" da Ficha (docs/produtos/ficha-do-imovel.md). O botão oficial do Google
 * (Google Identity Services) devolve na página um token de identidade (JWT) assinado pelo Google; o
 * navegador o posta em `/entrar/google` com o CSRF nosso, e aqui o próprio Google o confere
 * (`tokeninfo`), sem pacote novo na imagem.
 *
 * Só serve token emitido para o NOSSO client id (`aud`), pelo Google (`iss`), ainda válido e com o
 * e-mail CONFIRMADO pelo Google: é essa confirmação que deixa ligar o login a uma conta da Ficha que
 * já existe com o mesmo e-mail.
 */
class GoogleFicha
{
    private const TOKENINFO = 'https://oauth2.googleapis.com/tokeninfo';

    private const EMISSORES = ['accounts.google.com', 'https://accounts.google.com'];

    public static function clientId(): string
    {
        return trim((string) config('app.ficha_google_client_id', ''));
    }

    /** Sem client id o botão nem aparece e a rota recusa. */
    public static function ligado(): bool
    {
        return self::clientId() !== '';
    }

    /** @return array{email: string, nome: string}|null */
    public function verificar(string $credencial): ?array
    {
        if (! self::ligado() || $credencial === '' || strlen($credencial) > 4096) {
            return null;
        }

        try {
            $resposta = Http::timeout(10)->get(self::TOKENINFO, ['id_token' => $credencial]);
        } catch (ConnectionException $e) {
            Log::warning('ficha.google: tokeninfo fora do ar', ['erro' => $e->getMessage()]);

            return null;
        }
        if (! $resposta->successful()) {
            return null;
        }

        $dados = $resposta->json();
        $email = mb_strtolower(trim((string) ($dados['email'] ?? '')));
        $confirmado = in_array($dados['email_verified'] ?? null, [true, 'true'], true);

        if (($dados['aud'] ?? null) !== self::clientId()
            || ! in_array($dados['iss'] ?? null, self::EMISSORES, true)
            || (int) ($dados['exp'] ?? 0) <= time()
            || ! $confirmado
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $nome = trim((string) ($dados['name'] ?? ''));

        return ['email' => $email, 'nome' => $nome !== '' ? $nome : strstr($email, '@', true)];
    }
}
