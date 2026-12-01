<?php

namespace App\Support\Ficha;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Troca a tela de erro da OficialData pela da Ficha quando o pedido chegou pelo host da Ficha.
 *
 * As telas da OficialData levam para `/app/dashboard`, que não existe neste host. Chamada pelo
 * `$exceptions->respond()` do `bootstrap/app.php`; a lógica mora aqui porque aquele arquivo é
 * bind-mount de ARQUIVO e só muda com recreate do contêiner.
 */
final class ErroFicha
{
    public static function vestir(Response $resposta, Request $request): Response
    {
        $status = $resposta->getStatusCode();

        if ($status < 400 || $request->expectsJson() || ! MarcaFicha::requisicaoNoHost()
            || ($status === 500 && config('app.debug'))) {
            return $resposta;
        }

        [$titulo, $texto] = self::textos($status);

        // Falha ao montar a tela nunca esconde o erro original.
        $nova = rescue(fn () => response()->view('ficha.erro', [
            'titulo' => $titulo.' | '.MarcaFicha::NOME,
            'descricao' => $texto,
            'canonical' => MarcaFicha::url('/'),
            'erro' => true,
            'tituloErro' => $titulo,
            'textoErro' => $texto,
        ], $status), null, false);

        if (! $nova instanceof Response) {
            return $resposta;
        }

        foreach (['Allow', 'Retry-After'] as $cabecalho) {
            if ($resposta->headers->has($cabecalho)) {
                $nova->headers->set($cabecalho, $resposta->headers->get($cabecalho));
            }
        }

        return $nova;
    }

    /** @return array{0: string, 1: string} */
    private static function textos(int $status): array
    {
        return match (true) {
            $status === 404 => ['Página não encontrada', 'O endereço pode estar errado ou a página mudou de lugar. Os produtos estão todos no início.'],
            $status === 419 => ['A página expirou', 'Volte, recarregue a página e tente de novo.'],
            $status === 429 => ['Muitos pedidos seguidos', 'Espere um minuto e tente de novo.'],
            $status >= 500 => ['O site teve um problema', 'O erro foi nosso. Tente de novo em alguns minutos.'],
            default => ['Não foi possível abrir esta página', 'Volte ao início e escolha o que você quer conferir.'],
        };
    }
}
