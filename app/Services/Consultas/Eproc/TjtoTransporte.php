<?php

namespace App\Services\Consultas\Eproc;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TjtoTransporte
{
    private const RAIZ = 'rpa/tjto';

    public function disponivel(int $grau): bool
    {
        $d = json_decode((string) Storage::disk('local')->get(self::RAIZ.'/status.json'), true);

        return isset($d['ts']) && abs(time() - (strtotime($d['ts']) ?: 0)) <= 180 && ($d['graus'][$grau] ?? false) === true;
    }

    public function requisitar(int $grau, string $acao, array $campos = []): ?array
    {
        if (! $this->disponivel($grau)) {
            return null;
        }
        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ.'/pedidos/'.$id.'.json';
        $resposta = self::RAIZ.'/respostas/'.$id.'.json';
        $disco->put($pedido.'.tmp', json_encode(['id' => $id, 'grau' => $grau, 'acao' => $acao, 'criado_em' => time()] + $campos));
        $disco->move($pedido.'.tmp', $pedido);
        $limite = microtime(true) + 90;
        try {
            do {
                if ($disco->exists($resposta)) {
                    return json_decode((string) $disco->get($resposta), true);
                }
                usleep(200000);
            } while (microtime(true) < $limite);

            return null;
        } finally {
            $disco->delete([$pedido, $resposta]);
        }
    }
}
