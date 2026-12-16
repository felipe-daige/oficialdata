<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Support\Documento\Conferencia;
use App\Support\Ficha\MarcaFicha;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * O endereço do QR no fim do PDF da Ficha (Felipe, 16/12/2026: o validador ainda mandava para a OficialData). Quem assina o
 * código é a OficialData, que monta o PDF: a Ficha pergunta a ela e mostra na própria página. Diz que o código saiu daqui e
 * quando, nada sobre a pessoa ou o imóvel: o PDF circula fora da conta de quem pediu.
 */
final class ConferenciaFichaController extends Controller
{
    public function __invoke(string $codigo): Response
    {
        $r = $this->conferir($codigo);

        return response()->view('ficha.conferencia', [
            'titulo' => ($r['estado'] === 'valido' ? 'Documento conferido' : 'Conferir documento').' | '.MarcaFicha::NOME,
            'descricao' => 'Confira se um PDF saiu da '.MarcaFicha::NOME.'.', 'canonical' => MarcaFicha::url('/'), 'privado' => true,
            'codigo' => $codigo, 'r' => $r,
        ], $r['estado'] === 'fora' ? 503 : 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    /** @return array{estado: string, hash?: string, emitido_em?: string} `valido`, `invalido` ou `fora` (a OficialData não respondeu) */
    private function conferir(string $codigo): array
    {
        if (preg_match('/^[a-z]{2,5}-[0-9A-F]{2,64}-\d{8}-[0-9a-f]{10}$/i', $codigo) !== 1) {
            return ['estado' => 'invalido'];
        }
        // Sem a Ficha separada (testes e o app único), a chave que assina é a deste app.
        if (config('app.papel') !== 'ficha') {
            $d = Conferencia::verificar($codigo);

            return $d === null ? ['estado' => 'invalido'] : ['estado' => 'valido', 'hash' => $d['hash'], 'emitido_em' => $d['emitido_em']->format('d/m/Y')];
        }

        $chave = 'ficha-conferencia:'.sha1($codigo);
        if (is_array($guardado = Cache::get($chave))) {
            return $guardado;
        }
        try {
            $j = Http::baseUrl(rtrim((string) config('app.ficha_motor.url'), '/'))->acceptJson()->connectTimeout(5)->timeout(10)
                ->get('/v/'.$codigo)->throw()->json();
        } catch (\Throwable $e) {
            report($e);

            return ['estado' => 'fora'];
        }
        if (! is_array($j) || ! array_key_exists('valido', $j)) {
            return ['estado' => 'fora'];
        }
        $r = $j['valido'] === true
            ? ['estado' => 'valido', 'hash' => (string) ($j['hash'] ?? ''), 'emitido_em' => CarbonImmutable::parse((string) $j['emitido_em'])->format('d/m/Y')]
            : ['estado' => 'invalido'];
        Cache::put($chave, $r, $r['estado'] === 'valido' ? now()->addDay() : now()->addMinutes(5));

        return $r;
    }
}
