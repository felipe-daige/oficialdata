<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RpaCanarioPublicoCommand extends Command
{
    protected $signature = 'rpa:canario-publico {--alvo=*} {--listar} {--forcar} {--sem-aviso} {--json}';

    protected $description = 'Confere entradas/schemas públicos por GET sem alvo, solver, emissão ou alteração de gates';

    public function handle(CanariosHttpPublicos $canario, JuntasSessaoVigia $vigia, FonteRegistry $registry): int
    {
        $catalogo = CanariosHttpPublicos::catalogo();
        $fontesPorAlvo = CanariosHttpPublicos::fontesPorAlvo($registry);
        $pedidos = (array) $this->option('alvo');
        if (array_diff($pedidos, array_keys($catalogo)) !== []) {
            $this->error('Alvo desconhecido. Use --listar para conferir o catálogo.');

            return self::INVALID;
        }
        $pior = self::SUCCESS;
        $inscrever = [];
        $medir = [];
        foreach ($catalogo as $id => $spec) {
            if ($pedidos !== [] && ! in_array($id, $pedidos, true)) {
                continue;
            }
            $fontes = $fontesPorAlvo[$id];
            if ($this->option('listar')) {
                $this->line(json_encode(['alvo' => $id, 'rotulo' => $spec['rotulo'], 'fontes' => $fontes, 'metodo' => 'GET',
                    'intervalo_minutos' => CanariosHttpPublicos::INTERVALO_MINUTOS], JSON_UNESCAPED_UNICODE));

                continue;
            }
            if ($fontes === [] || ! config('rpa.canario.ativo', true)) {
                continue;
            }
            $ultimo = Cache::get("rpa:juntas:estado:{$id}");
            $intervalo = ($ultimo['estado'] ?? null) === 'VIVO' ? CanariosHttpPublicos::INTERVALO_MINUTOS : 10;
            if (! $this->option('forcar') && is_array($ultimo)
                && now()->timestamp - (strtotime($ultimo['em'] ?? '') ?: 0) < $intervalo * 60) {
                continue;
            }
            if (! is_array($ultimo)) {
                $inscrever[$id] = ['estado' => 'INICIANDO'];
            }
            $medir[$id] = [$spec, $fontes];
        }
        if ($this->option('listar')) {
            return self::SUCCESS;
        }
        $avisar = ! $this->option('sem-aviso');
        if ($inscrever !== []) {
            $vigia->registrar($inscrever, $avisar);
        }
        foreach ($medir as $id => [$spec, $fontes]) {
            $inicio = microtime(true);
            try {
                $resultado = $canario->medir($spec);
            } catch (\Throwable) {
                $resultado = ['estado' => 'INDEFINIDO', 'http' => 0];
            }
            $vigia->registrar([$id => ['estado' => $resultado['estado']]], $avisar);
            $linha = ['alvo' => $id, 'fontes' => $fontes, 'estado' => $resultado['estado'], 'http' => $resultado['http'],
                'segundos' => round(microtime(true) - $inicio, 2), 'em' => now()->toIso8601String()];
            Log::info('Canário HTTP público medido', $linha);
            $this->line($this->option('json') ? json_encode($linha, JSON_UNESCAPED_UNICODE)
                : $spec['rotulo'].': '.$resultado['estado'].' (HTTP '.$resultado['http'].')');
            if ($resultado['estado'] !== 'VIVO') {
                $pior = self::FAILURE;
            }
        }

        Log::info('Canários HTTP públicos: ciclo concluído', ['medidos' => count($medir), 'catalogo' => count($catalogo), 'houve_falha' => $pior !== self::SUCCESS]);

        return $pior;
    }
}
