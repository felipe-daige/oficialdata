<?php

namespace App\Services\Ficha;

use App\Services\Asaas\AsaasClient;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdminSistemaFicha
{
    private const CACHE_SEGUNDOS = 60;

    private const TETO_SEGUNDOS = 3;

    public function verificacoes(): array
    {
        $linhas = [
            'api' => ['API da OficialData', $this->api(...)],
            'scheduler' => ['Agendador', $this->agendador(...)],
            'fila' => ['Fila do worker', $this->fila(...)],
            'asaas' => ['Asaas', $this->asaas(...)],
            'portoes' => ['Portões', $this->portoes(...)],
        ];

        return array_map(function (array $linha, string $chave) {
            [$nome, $verificar] = $linha;

            return ['nome' => $nome] + $this->lembrar($chave, $verificar);
        }, $linhas, array_keys($linhas));
    }

    private function lembrar(string $chave, Closure $verificar): array
    {
        // O resultado da fila continua disponível mesmo se o banco estiver com problemas.
        return Cache::store('file')->remember('ficha:admin:sistema:v1:'.$chave, self::CACHE_SEGUNDOS, function () use ($verificar) {
            return $verificar() + ['verificado' => CarbonImmutable::now(AdminPedidosFicha::FUSO)];
        });
    }

    private function api(): array
    {
        $url = rtrim(trim((string) config('app.ficha_motor.url')), '/');
        $token = trim((string) config('app.ficha_motor.token'));
        if ($url === '' || $token === '') {
            return ['estado' => 'aviso', 'selo' => 'Sem configuração', 'texto' => 'Falta o endereço ou a credencial da Ficha.'];
        }

        try {
            $status = Http::withToken($token)->acceptJson()->withoutRedirecting()
                ->connectTimeout(self::TETO_SEGUNDOS)->timeout(self::TETO_SEGUNDOS)->get($url.'/v1/token')->status();
        } catch (ConnectionException) {
            return ['estado' => 'erro', 'selo' => 'Indisponível', 'texto' => 'A API não respondeu em até 3 segundos.'];
        }

        return $status === 200
            ? ['estado' => 'ok', 'selo' => 'Disponível', 'texto' => 'A API aceitou a credencial da Ficha.']
            : ['estado' => 'erro', 'selo' => 'Indisponível', 'texto' => "A verificação da API retornou HTTP {$status}."];
    }

    private function agendador(): array
    {
        $arquivo = (string) config('consultas.saude.batimento_scheduler_arquivo', storage_path('logs/saude-scheduler.timestamp'));
        $conteudo = is_file($arquivo) ? @file_get_contents($arquivo, length: 32) : false;
        $timestamp = trim((string) $conteudo);

        if (! ctype_digit($timestamp) || (int) $timestamp < 1) {
            return ['estado' => 'erro', 'selo' => 'Sem batimento', 'texto' => 'Nenhum batimento do agendador disponível.'];
        }

        $batimento = CarbonImmutable::createFromTimestamp((int) $timestamp, AdminPedidosFicha::FUSO);
        $idade = now()->timestamp - $batimento->timestamp;
        [$estado, $selo] = match (true) {
            $idade < 0 => ['erro', 'Horário inválido'],
            $idade <= 120 => ['ok', 'Em dia'],
            $idade <= 300 => ['aviso', 'Atrasado'],
            default => ['erro', 'Parado'],
        };

        return ['estado' => $estado, 'selo' => $selo, 'texto' => 'Último batimento em '.$batimento->format('d/m/Y').' às '.$batimento->format('H:i:s').'.'];
    }

    private function fila(): array
    {
        try {
            $db = DB::connection(config('queue.connections.database.connection'));
            $resultado = $db->transaction(function () use ($db) {
                $db->statement("set local statement_timeout = '".(self::TETO_SEGUNDOS * 1000)."ms'");
                $agora = CarbonImmutable::now('UTC');
                $falhas = $db->table('failed_jobs')->whereBetween('failed_at', [$agora->subDay(), $agora]);

                return $db->query()
                    ->selectSub($db->table('jobs')->selectRaw('count(*)')->whereNull('reserved_at'), 'pendentes')
                    ->selectSub((clone $falhas)->selectRaw('count(*)'), 'falhas')
                    ->selectSub($falhas->selectRaw('left(split_part(exception, chr(10), 1), 1200)')
                        ->orderByDesc('failed_at')->orderByDesc('id')->limit(1), 'erro')->first();
            });
        } catch (QueryException) {
            return ['estado' => 'erro', 'selo' => 'Indisponível', 'texto' => 'Não foi possível consultar a fila.'];
        }

        $pendentes = (int) $resultado->pendentes;
        $falhas = (int) $resultado->falhas;
        [$estado, $selo] = match (true) {
            $falhas > 0 => ['erro', 'Com falhas'],
            $pendentes > 0 => ['aviso', 'Com pendências'],
            default => ['ok', 'Em dia'],
        };

        return [
            'estado' => $estado, 'selo' => $selo,
            'texto' => trans_choice('{1} 1 job pendente|[0,*] :count jobs pendentes', $pendentes)
                .' · '.trans_choice('{1} 1 falha nas últimas 24 h|[0,*] :count falhas nas últimas 24 h', $falhas),
            'erro' => $this->mensagem($resultado->erro),
        ];
    }

    private function mensagem(?string $erro): ?string
    {
        if (! filled($erro)) {
            return null;
        }

        // Exibe a primeira linha sem stack trace, parâmetros de URL ou detalhes de SQL.
        if (preg_match('/SQLSTATE\[[\w]+\]/', $erro, $sql)) {
            return $sql[0];
        }
        $erro = preg_replace('/https?:\/\/[^\s<>]+/i', '[URL]', $erro);
        $erro = preg_replace('/\b(?:bearer\s+|(?:password|senha|token|api[-_ ]?key|secret)["\']?\s*[=:]\s*["\']?)[^\s,"\';]+/i', '[credencial]', $erro);

        return Str::limit(AdminPedidosFicha::mascarar(trim($erro)), 320);
    }

    private function asaas(): array
    {
        return AsaasClient::recebimento()->configurado()
            ? ['estado' => 'ok', 'selo' => 'Configurado', 'texto' => 'A chave de recebimento está configurada.']
            : ['estado' => 'aviso', 'selo' => 'Sem configuração', 'texto' => 'Falta a chave de recebimento.'];
    }

    private function portoes(): array
    {
        return [
            'estado' => 'ok', 'selo' => 'Lidos',
            'portoes' => [
                'Compra' => config('app.ficha_compra') ? 'Ligada' : 'Desligada',
                'Kit da escritura' => $this->rotuloPortao(config('app.ficha_kit_escritura')),
                'Vigia' => $this->rotuloPortao(config('app.ficha_vigia')),
                'Posso alugar?' => $this->rotuloPortao(config('app.ficha_posso_alugar')),
                'Endereço mais recente' => $this->rotuloPortao(config('app.ficha_endereco_recente')),
                'Indexação' => config('app.ficha_indexar') ? 'Ligada' : 'Desligada',
                'Google' => GoogleFicha::ligado() ? 'Ligado' : 'Desligado',
            ],
        ];
    }

    private function rotuloPortao(mixed $valor): string
    {
        return match ($valor) {
            'todos' => 'Todos',
            'admin' => 'Só admin',
            default => 'Fechado',
        };
    }
}
