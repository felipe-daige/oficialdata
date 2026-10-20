<?php

namespace App\Services\Consultas\Saude;

use App\Console\Commands\RpaCanarioCommand;
use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Support\Carbon;

/**
 * Monta a aba "Todas as fontes" do painel de sessões: uma linha por fonte PRÓPRIA, com quatro
 * perguntas separadas (decisão de 20/10/2026, depois que porta respondendo foi contada como
 * "funciona"):
 *
 * - **venda**: a fonte está à venda agora (`pronta()` e nenhum bloqueio de pausa, suspensão manual
 *   ou breaker)?
 * - **porta**: o endereço de entrada responde com a forma esperada (teste de porta automático, tela
 *   conferida pelo `rpa:canario` ou teste manual)? Não prova consulta.
 * - **saúde técnica**: o breaker e as sessões de que ela depende acusam falha?
 * - **consulta funcional**: houve consulta real (ou canário que roda a consulta inteira, com alvo de
 *   teste) com desfecho bom?
 *
 * "Funciona" exige consulta funcional nas últimas {@see self::JANELA_CONSULTA_HORAS} horas, à venda e
 * sem falha técnica. Porta ou sessão viva sozinhas dão no máximo "acessível". Só LÊ.
 * Docs: docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
class PainelFontesProprias
{
    /** Revenda, passo humano e fonte derivada de outras: não são executor nosso. */
    public const EXTERNOS = ['infosimples', 'directdata', 'sollos', 'skynet', 'minhareceita', 'assistido', 'requerimento_email', 'derivado'];

    /** Desfechos que provam que a origem atendeu — os mesmos do breaker. */
    public const STATUS_BONS = ['sucesso', 'nao_encontrado', 'indeterminado'];

    /** Consulta funcional que ainda vale para "agora". */
    public const JANELA_CONSULTA_HORAS = 24;

    /** Porta que ainda vale para "agora": cobre o teste de 6 em 6 h e o `rpa:canario` diário. */
    public const JANELA_PORTA_HORAS = 26;

    public const ESTADOS = ['fora', 'em_confirmacao', 'com_falha', 'sem_prova', 'acessivel', 'funciona', 'desligada'];

    public function __construct(
        private readonly FonteRegistry $registry,
        private readonly JuntasSessaoVigia $vigia,
        private readonly PortaDeVenda $porta,
    ) {}

    /** @return array{linhas: list<array<string, mixed>>, contadores: array<string, int>} */
    public function montar(): array
    {
        $fontes = array_filter($this->registry->todas(), fn ($f) => ! in_array($f->provider(), self::EXTERNOS, true));
        $status = IntegracaoStatus::aplicarPausaPorEnv(IntegracaoStatus::all())->keyBy('chave');
        $consultas = FonteChamada::query()->whereIn('status', self::STATUS_BONS)->whereNotNull('fonte_chave')
            ->groupBy('fonte_chave')->selectRaw('fonte_chave, max(created_at) as ultima')->pluck('ultima', 'fonte_chave');
        $estados = $this->vigia->estados();
        $mapaVenda = $this->vigia->mapaVenda();
        $alvosHp = [];
        foreach (CanariosHttpPublicos::fontesPorAlvo($this->registry) as $alvo => $chaves) {
            foreach ($chaves as $chave) {
                $alvosHp[$chave][] = $alvo;
            }
        }
        // O `rpa:canario` (ONR, CNDT) só confere a TELA: é porta. O de tribunal roda a consulta.
        $soTela = array_merge(...array_column(RpaCanarioCommand::ALVOS, 'fontes'));
        $limiteConsulta = now()->subHours(self::JANELA_CONSULTA_HORAS);
        $limitePorta = now()->subHours(self::JANELA_PORTA_HORAS);

        $linhas = [];
        foreach ($fontes as $fonte) {
            $chave = $fonte->chave();
            $linha = $status[$chave] ?? null;
            $publicado = $linha?->status;
            $canario = ProvaDeVida::canario($chave);

            $venda = $this->venda($fonte, $chave);
            $porta = $this->porta($chave, $alvosHp[$chave] ?? [], $estados, in_array($chave, $soTela, true) ? $canario : null, $limitePorta);
            $saude = $this->saude($publicado, $mapaVenda[$chave] ?? null, $estados);

            $provas = array_filter([
                [self::iso($consultas[$chave] ?? null), 'consulta'],
                [in_array($chave, $soTela, true) ? null : $canario, 'canario'],
            ], fn ($p) => $p[0] !== null);
            usort($provas, fn ($a, $b) => strcmp($b[0], $a[0]));
            $consulta = $provas[0] ?? [null, null];
            $recente = $consulta[0] !== null && Carbon::parse($consulta[0])->gte($limiteConsulta);

            [$estado, $desde] = match (true) {
                $venda === 'desligada' => ['desligada', null],
                $venda !== 'a_venda' => ['fora', self::iso($linha?->detectado_em ?? $linha?->updated_at)],
                $porta['confirmando'] !== null => ['em_confirmacao', $porta['confirmando']],
                $saude['estado'] === 'falha' || $porta['estado'] === 'falha' => ['com_falha', $saude['desde'] ?? $porta['desde']],
                $recente => ['funciona', null],
                $porta['estado'] === 'ok' || $saude['como'] === 'sessao' => ['acessivel', $consulta[0]],
                default => ['sem_prova', $consulta[0]],
            };

            $linhas[] = [
                'chave' => $chave,
                'nome' => $linha?->nome ?: $chave,
                'portal' => $fonte->provider(),
                'estado' => $estado,
                'publicado' => $publicado,
                'desde' => $desde,
                'venda' => $venda,
                'mensagem' => $linha?->mensagem,
                'porta' => ['estado' => $porta['estado'], 'em' => $porta['em'], 'como' => $porta['como']],
                'saude' => ['estado' => $saude['estado'], 'como' => $saude['como']],
                'consulta' => ['em' => $consulta[0], 'como' => $consulta[1], 'recente' => $recente],
            ];
        }

        $ordem = array_flip(self::ESTADOS);
        usort($linhas, fn ($a, $b) => [$ordem[$a['estado']], $a['chave']] <=> [$ordem[$b['estado']], $b['chave']]);
        $contagem = array_count_values(array_column($linhas, 'estado'));

        return [
            'linhas' => $linhas,
            'contadores' => array_map(fn ($e) => $contagem[$e] ?? 0, array_combine(self::ESTADOS, self::ESTADOS))
                + ['total' => count($linhas)],
        ];
    }

    /** `a_venda`, `suspensa` (fechada à mão), `pausada` (env), `fora` (breaker) ou `desligada` (`pronta()` falso). */
    private function venda(object $fonte, string $chave): string
    {
        return match (true) {
            ! $fonte->pronta() => 'desligada',
            $this->registry->pausada($chave) => 'pausada',
            $this->registry->bloqueioHumano($chave) => 'suspensa',
            $this->registry->indisponivel($chave) => 'fora',
            default => 'a_venda',
        };
    }

    /**
     * Porta: o melhor teste de entrada que existe. `ok` só com o último resultado bom e dentro da
     * janela; `falha` quando o resultado mais novo de algum teste é ruim.
     *
     * @param  list<string>  $alvos
     * @return array{estado: ?string, em: ?string, como: ?string, desde: ?string, confirmando: ?string}
     */
    private function porta(string $chave, array $alvos, array $estados, ?string $tela, Carbon $limite): array
    {
        $oks = [];
        $falhas = [];
        $confirmando = [];
        foreach ($alvos as $alvo) {
            $relato = $estados[$alvo] ?? null;
            if (($vivo = self::iso($relato['vivo_em'] ?? null)) !== null) {
                $oks[] = [$vivo, 'automatico'];
            }
            if ($relato !== null && ! in_array($relato['estado'] ?? null, ['VIVO', 'INICIANDO'], true)) {
                $falhas[] = self::iso($relato['falha_desde'] ?? null) ?? self::iso($relato['em'] ?? null) ?? '';
            }
            if (($primeira = $this->porta->emConfirmacao($alvo)) !== null) {
                $confirmando[] = $primeira;
            }
        }
        if ($tela !== null) {
            $oks[] = [$tela, 'tela'];
        }
        $manual = PortaManual::ultimo($chave);
        if ($manual !== null) {
            if ($manual['ok']) {
                $oks[] = [$manual['em'], 'manual'];
            } elseif (($ultimoOk = PortaManual::ultimoOk($chave)) === null || strcmp($manual['em'], $ultimoOk) > 0) {
                $falhas[] = $manual['em'];
            }
        }
        usort($oks, fn ($a, $b) => strcmp($b[0], $a[0]));
        sort($falhas);
        sort($confirmando);
        $melhor = $oks[0] ?? [null, null];

        return [
            'estado' => $falhas !== [] ? 'falha' : ($melhor[0] !== null && Carbon::parse($melhor[0])->gte($limite) ? 'ok' : null),
            'em' => $melhor[0],
            'como' => $melhor[1],
            'desde' => ($falhas[0] ?? '') ?: null,
            'confirmando' => $confirmando[0] ?? null,
        ];
    }

    /**
     * Saúde técnica: o que o breaker publicou e, para fonte de sessão, se TODAS as dependências do
     * `mapaVenda()` estão vivas. Sem falha registrada não é prova de que a consulta funciona.
     *
     * @param  list<string>|null  $dependencias
     * @return array{estado: string, como: string, desde: ?string}
     */
    private function saude(?string $publicado, ?array $dependencias, array $estados): array
    {
        if (in_array($publicado, [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true)) {
            return ['estado' => 'falha', 'como' => 'breaker', 'desde' => null];
        }
        if ($dependencias !== null) {
            $caidas = array_filter($dependencias, fn ($alvo) => ($estados[$alvo]['estado'] ?? null) !== 'VIVO');
            if ($caidas !== []) {
                $desde = array_filter(array_map(fn ($alvo) => self::iso($estados[$alvo]['falha_desde'] ?? null), $caidas));
                sort($desde);

                return ['estado' => 'falha', 'como' => 'sessao', 'desde' => $desde[0] ?? null];
            }

            return ['estado' => $publicado === IntegracaoStatus::STATUS_DEGRADADO ? 'instavel' : 'ok', 'como' => 'sessao', 'desde' => null];
        }

        return ['estado' => $publicado === IntegracaoStatus::STATUS_DEGRADADO ? 'instavel' : 'ok', 'como' => 'breaker', 'desde' => null];
    }

    /** ISO 8601 em UTC; vazio ou ilegível vira `null` (nunca prova). */
    private static function iso(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance($valor)->utc()->toIso8601String();
        }
        if (! is_string($valor) || $valor === '' || strtotime($valor) === false) {
            return null;
        }

        return Carbon::parse($valor, 'UTC')->utc()->toIso8601String();
    }
}
