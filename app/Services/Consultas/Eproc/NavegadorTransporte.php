<?php

namespace App\Services\Consultas\Eproc;

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Transporte do Chrome honesto; cookies ficam no RPA, como no atendente do CCC. */
class NavegadorTransporte
{
    private const RAIZ = 'rpa/eproc-transporte';

    public function disponivel(): bool
    {
        $dados = json_decode((string) Storage::disk('local')->get(self::RAIZ.'/status.json'), true);
        $ts = strtotime($dados['ts'] ?? '');

        return $ts !== false && abs(time() - $ts) <= 60;
    }

    public function requisitar(string $sessao, string $url, string $metodo = 'GET', array $campos = []): ?Response
    {
        if (! $this->disponivel()) {
            return null;
        }

        $dados = $this->enviar(['sessao' => $sessao, 'url' => $url, 'metodo' => $metodo, 'campos' => $campos]);
        if (! isset($dados['html'], $dados['http'])) {
            return null;
        }

        return new Response(new PsrResponse((int) $dados['http'], ['Content-Type' => 'text/html; charset=UTF-8'], $dados['html']));
    }

    public function fechar(string $sessao): void
    {
        $this->enviar(['sessao' => $sessao, 'metodo' => 'FECHAR'], 5);
    }

    private function enviar(array $dados, int $espera = 75): ?array
    {
        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ.'/pedidos/'.$id.'.json';
        $resposta = self::RAIZ.'/respostas/'.$id.'.json';
        $disco->put($pedido.'.tmp', json_encode($dados + ['id' => $id, 'criado_em' => time()]));
        $disco->move($pedido.'.tmp', $pedido);

        $limite = microtime(true) + $espera;
        try {
            do {
                if ($disco->exists($resposta)) {
                    return json_decode((string) $disco->get($resposta), true);
                }
                usleep(200_000);
            } while (microtime(true) < $limite);

            return null;
        } finally {
            $disco->delete([$pedido, $resposta]);
        }
    }
}
