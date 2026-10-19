<?php

namespace App\Services\Monitoramento;

use App\Models\EprocDistribuicao;
use App\Models\RadarDistribuicao;
use App\Models\RadarDistribuicaoAchado;
use App\Models\User;
use App\Notifications\RadarDistribuicaoNotification;
use App\Services\AlertaCentralService;
use App\Support\NomeParte;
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
 * Doc: docs/produtos/radar-distribuicao/README.md
 */
class RadarDistribuicaoService
{
    /** Teto de linhas no e-mail; a ficha do radar e o CSV trazem o resto. */
    public const ITENS_NO_EMAIL = 50;

    /** A coleta refaz ontem e anteontem: a janela de releitura cobre o lançamento tardio. */
    private const DIAS_RELEITURA = 3;

    /**
     * Cobertura que o radar consegue ler, por UF. Hoje só existe o índice da Lista de Distribuição
     * do eproc do TJSP — e ele é PARCIAL: fora ficam e-SAJ, Justiça Federal e do Trabalho. UF nova
     * só entra aqui quando houver índice coletado para ela; a tela e a validação leem esta lista.
     */
    public const COBERTURAS = [
        'SP' => ['tribunal' => '8.26', 'sistema' => 'TJSP · eproc', 'graus' => '1º e 2º grau'],
    ];

    /** Texto canônico do alcance; nunca prometer "todos os processos de SP". */
    public const ROTULO_COBERTURA = 'SP · TJSP · eproc — cobertura parcial';

    public const EXPLICACAO_COBERTURA = 'Inclui os processos presentes na lista pública de distribuição do eproc/TJSP, nos graus selecionados. Não inclui processos do e-SAJ, da Justiça Federal ou da Justiça do Trabalho.';

    public const SEM_LOCALIDADE = 'Todas as localidades do índice eproc/TJSP';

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

    /** UF da cobertura gravada no radar (o radar guarda o tribunal, não a UF). */
    public static function ufDoTribunal(?string $tribunal): ?string
    {
        foreach (self::COBERTURAS as $uf => $c) {
            if ($c['tribunal'] === $tribunal) {
                return $uf;
            }
        }

        return null;
    }

    /** Primeiro dia da janela da prévia, em SP. */
    public static function inicioPrevia(int $dias = 30): string
    {
        return now('America/Sao_Paulo')->subDays($dias)->toDateString();
    }

    /** A janela da prévia como consulta: a tela pagina e o CSV percorre a janela inteira. */
    public function consultaPrevia(array $f, int $dias = 30, string $tribunal = '8.26'): Builder
    {
        return $this->consulta($f, $tribunal)->where('dia_lista', '>=', self::inicioPrevia($dias));
    }

    /**
     * O que o filtro teria achado nos últimos dias — serve para calibrar o radar.
     *
     * @return array{total: int, itens: list<array<string, mixed>>, desde: string}
     */
    public function previa(array $f, int $dias = 30, int $limite = 100, string $tribunal = '8.26'): array
    {
        $q = $this->consultaPrevia($f, $dias, $tribunal);

        return [
            'total' => (clone $q)->count(),
            'itens' => $q->with('partes')->orderByDesc('distribuido_em')->limit($limite)->get()
                ->map(fn (EprocDistribuicao $d) => self::linha($d))->all(),
            'desde' => self::inicioPrevia($dias),
        ];
    }

    /**
     * Quantidades para montar o radar: total da UF, total com os filtros e uma contagem por opção
     * de cada filtro, no MESMO recorte da prévia (últimos `$dias` dias). Cada faceta conta com os
     * OUTROS filtros aplicados e ignora o próprio — é o que deixa comparar alternativas dentro do
     * mesmo filtro. Lista vazia = sem restrição (aqui é exploração; o radar exige classe ao salvar).
     * Medido em 19/10/2026: ~249 mil linhas em 30 dias, 0,1–0,2 s por agrupamento; cache curto
     * porque o índice só muda nas coletas.
     *
     * @param  array{classes?: list<string>, assuntos?: list<string>, localidades?: list<string>, orgao_contem?: ?string, graus?: list<int>}  $f
     * @return array{dias: int, desde: string, uf_total: int, total: int, facetas: array{classes: array<string, int>, assuntos: array<string, int>, localidades: array<string, int>, graus: array<int, int>}}
     */
    public function contagens(array $f, string $tribunal = '8.26', int $dias = 30): array
    {
        $f = [
            'classes' => array_values(array_unique(array_map('strval', $f['classes'] ?? []))),
            'assuntos' => array_values(array_unique(array_map('strval', $f['assuntos'] ?? []))),
            'localidades' => array_values(array_unique(array_map('strval', $f['localidades'] ?? []))),
            'orgao_contem' => trim((string) ($f['orgao_contem'] ?? '')),
            'graus' => array_values(array_unique(array_map('intval', $f['graus'] ?? []))),
        ];
        sort($f['classes']);
        sort($f['assuntos']);
        sort($f['localidades']);
        sort($f['graus']);
        $desde = self::inicioPrevia($dias);
        $chave = 'radar_distribuicao:contagens:'.md5(json_encode([$f, $tribunal, $desde]));

        return Cache::remember($chave, now()->addMinutes(10), function () use ($f, $tribunal, $desde, $dias) {
            $recorte = function (?string $exceto) use ($f, $tribunal, $desde): Builder {
                $q = EprocDistribuicao::query()->where('tribunal', $tribunal)->where('dia_lista', '>=', $desde);
                $colunas = ['classes' => 'classe', 'assuntos' => 'assunto', 'localidades' => 'localidade', 'graus' => 'grau'];

                foreach ($colunas as $faceta => $coluna) {
                    if ($faceta !== $exceto && $f[$faceta] !== []) {
                        $q->whereIn($coluna, $f[$faceta]);
                    }
                }

                if ($f['orgao_contem'] !== '') {
                    $q->where('orgao', 'ilike', '%'.addcslashes($f['orgao_contem'], '%_\\').'%');
                }

                return $q;
            };
            $porValor = fn (string $faceta, string $coluna) => $recorte($faceta)->whereNotNull($coluna)
                ->selectRaw("{$coluna} as valor, count(*) as n")->groupBy($coluna)
                ->pluck('n', 'valor')->map(fn ($n) => (int) $n)->all();

            return [
                'dias' => $dias,
                'desde' => $desde,
                'uf_total' => EprocDistribuicao::query()->where('tribunal', $tribunal)->where('dia_lista', '>=', $desde)->count(),
                'total' => $recorte(null)->count(),
                'facetas' => [
                    'classes' => $porValor('classes', 'classe'),
                    'assuntos' => $porValor('assuntos', 'assunto'),
                    'localidades' => $porValor('localidades', 'localidade'),
                    'graus' => $porValor('graus', 'grau'),
                ],
            ];
        });
    }

    /**
     * Busca textual sobre linhas do índice: número (só dígitos), classe, assunto, localidade,
     * órgão e nome de parte. Roda no BANCO, sobre todo o conjunto filtrado — nunca só a página
     * carregada. Sem acento e sem caixa dos dois lados (`unaccent` já existe no banco).
     */
    public static function aplicarBusca(Builder $q, ?string $termo): Builder
    {
        $termo = trim((string) $termo);

        if ($termo === '') {
            return $q;
        }

        $digitos = preg_replace('/\D/', '', $termo);
        $padrao = '%'.addcslashes(mb_strtolower($termo), '%_\\').'%';
        $nome = NomeParte::normalizar($termo);
        $tabela = $q->getModel()->getTable();

        return $q->where(function (Builder $w) use ($digitos, $padrao, $nome, $tabela) {
            if (strlen($digitos) >= 4) {
                $w->orWhere("{$tabela}.numero_cnj", 'like', '%'.$digitos.'%');
            }

            foreach (['classe', 'assunto', 'localidade', 'orgao'] as $coluna) {
                $w->orWhereRaw("unaccent(lower({$tabela}.{$coluna})) like unaccent(?)", [$padrao]);
            }

            if ($nome !== '') {
                $w->orWhereHas('partes', fn (Builder $p) => $p->where('nome_normalizado', 'like', '%'.addcslashes($nome, '%_\\').'%'));
            }
        });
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
            'id' => (int) $d->id,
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
