<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\PortaDeVenda;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RpaCanarioPublicoCommand extends Command
{
    protected $signature = 'rpa:canario-publico {--alvo=*} {--listar} {--forcar} {--sem-aviso} {--json}';

    protected $description = 'Confere dados públicos/credenciais sem alvo, solver, emissão ou alteração de gates';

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
        $prioridades = [];
        foreach ($catalogo as $id => $spec) {
            if ($pedidos !== [] && ! in_array($id, $pedidos, true)) {
                continue;
            }
            $fontes = $fontesPorAlvo[$id];
            if ($this->option('listar')) {
                $this->line(json_encode(['alvo' => $id, 'rotulo' => $spec['rotulo'], 'fontes' => $fontes, 'metodo' => $spec['metodo'] ?? 'GET',
                    'intervalo_minutos' => CanariosHttpPublicos::INTERVALO_MINUTOS], JSON_UNESCAPED_UNICODE));

                continue;
            }
            if ($fontes === [] || ! config('rpa.canario.ativo', true)) {
                continue;
            }
            $ultimo = Cache::get("rpa:juntas:estado:{$id}");
            $intervalo = match (true) {
                ($ultimo['estado'] ?? null) === 'VIVO' => CanariosHttpPublicos::INTERVALO_MINUTOS,
                // Inscrito e ainda não medido não é reteste: entra na próxima rodada.
                CanariosHttpPublicos::ehDataJud($id) && ($ultimo['estado'] ?? null) !== 'INICIANDO' => CanariosHttpPublicos::RETESTE_DATAJUD_MINUTOS,
                default => CanariosHttpPublicos::RETESTE_MINUTOS,
            };
            if (! $this->option('forcar') && is_array($ultimo)
                && now()->timestamp - (strtotime($ultimo['em'] ?? '') ?: 0) < $intervalo * 60) {
                continue;
            }
            if (! is_array($ultimo)) {
                $inscrever[$id] = ['estado' => 'INICIANDO'];
            }
            $medir[$id] = [$spec, $fontes];
            $prioridades[$id] = is_array($ultimo) ? (strtotime($ultimo['em'] ?? '') ?: 0) : 0;
        }
        if ($this->option('listar')) {
            return self::SUCCESS;
        }
        $avisar = ! $this->option('sem-aviso');
        $porta = app(PortaDeVenda::class);
        if ($inscrever !== []) {
            $vigia->registrar($inscrever, false);
        }
        // Origens lentas não podem ultrapassar a trava nem deixar os últimos alvos sem vez.
        // Os ainda não medidos conservam sua data antiga e passam à frente na próxima rodada.
        asort($prioridades, SORT_NUMERIC);
        $fim = now()->timestamp + 300;
        $medidos = 0;
        foreach ($prioridades as $id => $_) {
            if (now()->timestamp >= $fim) {
                break;
            }
            [$spec, $fontes] = $medir[$id];
            $inicio = microtime(true);
            try {
                $resultado = $canario->medir($spec);
            } catch (\Throwable) {
                $resultado = ['estado' => 'INDEFINIDO', 'http' => 0];
            }
            $vigia->registrar([$id => ['estado' => $resultado['estado']]], false);
            if ($spec['derruba_venda'] ?? false) {
                $porta->registrar($id, $spec['rotulo'], $fontes, $resultado['estado'],
                    jaPassou: ! empty(Cache::get("rpa:juntas:estado:{$id}")['vivo_em'] ?? null), cobertura: $fontesPorAlvo);
            }
            $medidos++;
            $linha = ['alvo' => $id, 'fontes' => $fontes, 'estado' => $resultado['estado'], 'http' => $resultado['http'],
                'segundos' => round(microtime(true) - $inicio, 2), 'em' => now()->toIso8601String()];
            Log::info('Canário HTTP público medido', $linha);
            $this->line($this->option('json') ? json_encode($linha, JSON_UNESCAPED_UNICODE)
                : $spec['rotulo'].': '.$resultado['estado'].' (HTTP '.$resultado['http'].')');
            if ($resultado['estado'] !== 'VIVO') {
                $pior = self::FAILURE;
            }
        }

        // Sinal imediato por alvo; avisos agrupados por motivo ao final do ciclo. O vigia
        // periódico continua lendo os sinais se este processo for interrompido no meio.
        if ($avisar) {
            $vigia->verificar();
            $porta->avisar();
        }

        Log::info('Canários HTTP públicos: ciclo concluído', ['medidos' => $medidos, 'adiados' => count($medir) - $medidos,
            'catalogo' => count($catalogo), 'houve_falha' => $pior !== self::SUCCESS]);

        return $pior;
    }
}
