<?php

namespace App\Services\Monitoramento;

use App\Models\EprocDistribuicao;
use App\Models\RadarDistribuicao;
use App\Models\RadarDistribuicaoAchado;
use App\Models\User;
use App\Notifications\RadarDistribuicaoNotification;
use App\Services\AlertaCentralService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Radar de distribuição (2026-10-19): processo NOVO por tema e região, lido do índice da Lista de
 * Distribuição do eproc do TJSP (`eproc_distribuicoes`). Diferente da vigilância, não há parte
 * conhecida — quem define o alvo é a classe/assunto e a localidade/órgão.
 *
 * Leitura no nosso banco: não chama origem e não cobra. Roda logo depois de cada coleta
 * (`eproc:distribuicao-coletar`, 06:30 + 11/15/19h em dia útil). Avisa só o distribuído depois da
 * criação do radar; o passado aparece na prévia, nunca como "processo novo".
 *
 * Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md
 */
class RadarDistribuicaoService
{
    /** Teto de linhas no e-mail; a ficha do radar e o CSV trazem o resto. */
    public const ITENS_NO_EMAIL = 50;

    /** A coleta refaz ontem e anteontem: a janela de releitura cobre o lançamento tardio. */
    private const DIAS_RELEITURA = 3;

    public function __construct(private AlertaCentralService $alertas) {}

    /** Fase de teste: só admin (decisão de 2026-10-19). Abrir para cliente é mudar aqui. */
    public static function liberadoPara(?User $user): bool
    {
        return (bool) $user?->is_admin;
    }

    /**
     * @param  array{classes?: list<string>, assuntos?: list<string>|null, localidades?: list<string>|null, orgao_contem?: ?string, graus?: list<int>}  $f
     */
    public function consulta(array $f, string $tribunal = '8.26'): Builder
    {
        $q = EprocDistribuicao::query()
            ->where('tribunal', $tribunal)
            ->whereIn('classe', $f['classes'] ?? [])
            ->whereIn('grau', ($f['graus'] ?? []) ?: [1, 2]);

        if (! empty($f['assuntos'])) {
            $q->whereIn('assunto', $f['assuntos']);
        }

        if (! empty($f['localidades'])) {
            $q->whereIn('localidade', $f['localidades']);
        }

        if (filled($f['orgao_contem'] ?? null)) {
            $q->where('orgao', 'ilike', '%'.addcslashes(trim((string) $f['orgao_contem']), '%_\\').'%');
        }

        return $q;
    }

    /**
     * O que o filtro teria achado nos últimos dias — serve para calibrar o radar.
     *
     * @return array{total: int, itens: list<array<string, mixed>>, desde: string}
     */
    public function previa(array $f, int $dias = 30, int $limite = 100, string $tribunal = '8.26'): array
    {
        $desde = now('America/Sao_Paulo')->subDays($dias)->toDateString();
        $q = $this->consulta($f, $tribunal)->where('dia_lista', '>=', $desde);

        return [
            'total' => (clone $q)->count(),
            'itens' => $q->with('partes')->orderByDesc('distribuido_em')->limit($limite)->get()
                ->map(fn (EprocDistribuicao $d) => self::linha($d))->all(),
            'desde' => $desde,
        ];
    }

    /** @return int achados novos gravados, somando todos os radares */
    public function varrer(): int
    {
        $novos = 0;

        RadarDistribuicao::query()->with('user')->where('ativo', true)->orderBy('id')->get()
            ->filter(fn (RadarDistribuicao $r) => self::liberadoPara($r->user))
            ->each(function (RadarDistribuicao $radar) use (&$novos) {
                try {
                    $novos += $this->varrerRadar($radar);
                } catch (\Throwable $e) {
                    // Um radar quebrado não pode calar os outros.
                    report($e);
                }
            });

        return $novos;
    }

    private function varrerRadar(RadarDistribuicao $radar): int
    {
        $agora = now();
        $base = $radar->ultima_varredura_em?->copy()->subDays(self::DIAS_RELEITURA);
        $inicio = $base !== null && $base->greaterThan($radar->desde) ? $base : $radar->desde;
        $diaDesde = $radar->desde->copy()->timezone('America/Sao_Paulo')->toDateString();

        $inseridos = 0;

        $this->consulta($radar->filtros(), $radar->tribunal)
            ->where('dia_lista', '>=', $this->diaSp($inicio))
            ->where(fn (Builder $q) => $q->where('distribuido_em', '>=', $radar->desde)
                ->orWhere(fn (Builder $q) => $q->whereNull('distribuido_em')->where('dia_lista', '>', $diaDesde)))
            ->select('id')
            ->chunkById(1000, function ($linhas) use ($radar, $agora, &$inseridos) {
                $inseridos += RadarDistribuicaoAchado::query()->insertOrIgnore($linhas->map(fn ($l) => [
                    'radar_id' => $radar->id, 'eproc_distribuicao_id' => $l->id, 'achado_em' => $agora,
                ])->all());
            });

        $radar->forceFill(['ultima_varredura_em' => $agora])->save();
        $this->notificar($radar);

        return $inseridos;
    }

    /** Um aviso por radar por varredura: e-mail com a lista + um alerta na central. */
    private function notificar(RadarDistribuicao $radar): void
    {
        $pendentes = $radar->achados()->whereNull('notificado_em')->with('distribuicao.partes')->orderBy('id')->get();

        if ($pendentes->isEmpty()) {
            return;
        }

        $total = $pendentes->count();
        $titulo = ($total === 1 ? '1 processo novo' : "{$total} processos novos").' no radar “'.$radar->nome.'”';
        $itens = $pendentes->take(self::ITENS_NO_EMAIL)->map(fn (RadarDistribuicaoAchado $a) => self::linha($a->distribuicao))->values()->all();

        // `baixa` de propósito: o e-mail próprio do radar já leva a lista; severidade maior faria a
        // central mandar um segundo e-mail genérico do mesmo achado.
        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $radar->user_id,
            'tipo' => 'radar_distribuicao',
            'severidade' => 'baixa',
            'titulo' => $titulo,
            'descricao' => collect($itens)->take(5)->map(fn ($i) => $i['numero'].' · '.$i['classe'].' · '.$i['localidade'])->implode("\n")
                .($total > 5 ? "\n…e mais ".($total - 5).'.' : ''),
            'dedup_extra' => 'radar:'.$radar->id,
            'detalhes_extra' => ['radar_id' => $radar->id, 'total' => $total],
        ]);

        try {
            $radar->user?->notify(new RadarDistribuicaoNotification($radar->id, $radar->nome, $total, $itens));
        } catch (\Throwable $e) {
            Log::warning('Falha ao enfileirar e-mail do radar de distribuição', ['radar_id' => $radar->id, 'message' => $e->getMessage()]);
        }

        RadarDistribuicaoAchado::query()->whereIn('id', $pendentes->pluck('id'))->update(['notificado_em' => now()]);
    }

    /**
     * Valores possíveis dos filtros, dos últimos 120 dias do índice. A leitura custa ~5 s em
     * 3 milhões de linhas, então fica em cache e a coleta a renova.
     *
     * @return array{classes: list<string>, assuntos: list<string>, localidades: list<string>}
     */
    public function opcoes(bool $renovar = false, string $tribunal = '8.26'): array
    {
        $chave = "radar_distribuicao:opcoes:{$tribunal}";

        if ($renovar) {
            Cache::forget($chave);
        }

        return Cache::remember($chave, now()->addDay(), function () use ($tribunal) {
            $desde = now('America/Sao_Paulo')->subDays(120)->toDateString();
            $distintos = fn (string $coluna) => EprocDistribuicao::query()
                ->where('tribunal', $tribunal)->where('dia_lista', '>=', $desde)->whereNotNull($coluna)
                ->distinct()->orderBy($coluna)->pluck($coluna)->all();

            return [
                'classes' => $distintos('classe'),
                'assuntos' => $distintos('assunto'),
                'localidades' => $distintos('localidade'),
            ];
        });
    }

    /** @return array<string, mixed> só escalares: vai para a fila no e-mail */
    public static function linha(EprocDistribuicao $d): array
    {
        $nomes = fn (string $polo) => $d->partes->where('polo', $polo)->pluck('nome')->implode('; ');

        return [
            'numero' => $d->numeroFormatado(),
            'grau' => (int) $d->grau,
            'classe' => (string) $d->classe,
            'assunto' => (string) $d->assunto,
            'localidade' => (string) $d->localidade,
            'orgao' => (string) $d->orgao,
            'distribuido_em' => $d->distribuido_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i')
                ?? $d->dia_lista?->format('d/m/Y'),
            'ativo' => $nomes('ativo'),
            'passivo' => $nomes('passivo'),
        ];
    }

    private function diaSp(CarbonInterface $momento): string
    {
        return $momento->copy()->timezone('America/Sao_Paulo')->toDateString();
    }
}
