<?php

namespace App\Services\Analista;

use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Costura a jornada anônima à pessoa no cadastro: os eventos do `visitante_id` que ainda não têm
 * dono passam a apontar para o novo usuário. É o que revela de qual fonte veio quem leu uma página
 * pública minutos antes de criar a conta.
 *
 * O cookie `od_visitante` é escrito por JS (`cookie-consent.blade.php`) e SÓ depois do aceite dos
 * opcionais: o consentimento vive em localStorage, que o servidor não lê, então o gate é no
 * cliente. Sem aceite não há cookie, o `visitante_id` fica nulo e a jornada pré-cadastro é parcial.
 *
 * 🔴 NÃO é httpOnly de propósito: é identificador anônimo de visita, não credencial, e o JS precisa
 * criá-lo. Não "consertar".
 * 🔴 Lido do cabeçalho CRU: cookie de JS não está cifrado e o EncryptCookies o descarta de
 * `$request->cookie()`. Nunca ler por lá.
 *
 * Nunca lança: cadastro que falha por causa de telemetria é pior que jornada não costurada.
 */
class ColarVisitante
{
    private const COOKIE = 'od_visitante';

    private const FORMATO = '/^[A-Za-z0-9-]{8,36}\z/';

    /**
     * Janela de colagem: o caso real são minutos (leu a página às 12:09, cadastrou às 12:26); 7 dias
     * cobre "voltou na semana para decidir" e não alcança a navegação antiga de quem era outra pessoa.
     */
    private const JANELA_DIAS = 7;

    public function visitanteDaRequisicao(Request $request): ?string
    {
        $cabecalho = (string) $request->headers->get('cookie', '');
        foreach (explode(';', $cabecalho) as $par) {
            [$nome, $valor] = array_pad(explode('=', trim($par), 2), 2, '');
            if ($nome === 'od_visitante') {
                $valor = rawurldecode($valor);

                return preg_match(self::FORMATO, $valor) === 1 ? $valor : null;
            }
        }

        return null;
    }

    public function colar(User $user, Request $request): void
    {
        try {
            $visitante = $this->visitanteDaRequisicao($request);
            if ($visitante === null) {
                return;
            }

            $colados = EventoUso::where('visitante_id', $visitante)->whereNull('user_id')
                ->where('criado_em', '>=', now()->subDays(self::JANELA_DIAS))
                ->update(['user_id' => $user->id]);

            // Apaga o cookie: o mesmo navegador não pode colar a jornada de outra pessoa depois. O
            // partial de consentimento recria um id novo na próxima visita (jornada limpa).
            Cookie::queue(Cookie::forget(self::COOKIE));

            if ($colados > 0) {
                app(RegistrarEventoUso::class)->registrar(
                    $user, EventoUso::VISITANTE_COLADO, ['eventos' => $colados], $visitante,
                );
            }
        } catch (Throwable $e) {
            Log::warning('Visitante não colado', ['user_id' => $user->id, 'erro' => $e->getMessage()]);
        }
    }
}
