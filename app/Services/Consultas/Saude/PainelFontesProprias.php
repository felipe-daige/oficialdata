<?php

namespace App\Services\Consultas\Saude;

use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Support\Carbon;

/**
 * Monta a aba "Todas as fontes" do painel de sessões: uma linha por fonte PRÓPRIA com a melhor prova
 * de vida grátis que já existe — consulta real, canário (verde de `ProvaDeVida` ou alvo HP do vigia)
 * ou sessão mantida —, sem testar nada.
 *
 * Só LÊ. Processo vivo não é prova: sinal do vigia só vale para "agora" com o estado atual `VIVO`, e
 * fonte de sessão só com TODAS as dependências do `mapaVenda()` vivas. Sem prova aparece como
 * `sem_prova`, nunca como ok. Docs: docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
class PainelFontesProprias
{
    /** Revenda, passo humano e fonte derivada de outras: não são executor nosso. */
    public const EXTERNOS = ['infosimples', 'directdata', 'sollos', 'skynet', 'minhareceita', 'assistido', 'requerimento_email', 'derivado'];

    /** Desfechos que provam que a origem atendeu — os mesmos do breaker. */
    public const STATUS_BONS = ['sucesso', 'nao_encontrado', 'indeterminado'];

    public const JANELA_HORAS = 12;

    private const ORDEM = ['fora' => 0, 'em_confirmacao' => 1, 'sem_prova' => 2, 'funciona' => 3];

    public function __construct(
        private readonly FonteRegistry $registry,
        private readonly JuntasSessaoVigia $vigia,
        private readonly PortaDeVenda $porta,
    ) {}

    /** @return array{linhas: list<array<string, mixed>>, contadores: array{funciona: int, fora: int, em_confirmacao: int, sem_prova: int, total: int}} */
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
        $limite = now()->subHours(self::JANELA_HORAS);

        $linhas = [];
        foreach ($fontes as $fonte) {
            $chave = $fonte->chave();
            // Cada prova: [instante, tipo, vale para "agora"].
            $provas = [
                [self::iso($consultas[$chave] ?? null), 'consulta', true],
                [ProvaDeVida::canario($chave), 'canario', true],
            ];
            foreach ($alvosHp[$chave] ?? [] as $alvo) {
                $provas[] = [self::iso($estados[$alvo]['vivo_em'] ?? null), 'canario', ($estados[$alvo]['estado'] ?? null) === 'VIVO'];
            }
            if (isset($mapaVenda[$chave])) {
                $provas[] = $this->provaDeSessao($mapaVenda[$chave], $estados);
            }
            $provas = array_filter($provas, fn ($p) => $p[0] !== null);
            usort($provas, fn ($a, $b) => strcmp($b[0], $a[0]));
            $melhor = $provas[0] ?? null;
            $vale = array_filter($provas, fn ($p) => $p[2] && Carbon::parse($p[0])->gte($limite));
            // 1ª falha do teste de porta ainda sem a 2ª: a venda segue, mas a linha avisa.
            $falhas = array_filter(array_map(fn ($alvo) => $this->porta->emConfirmacao($alvo), $alvosHp[$chave] ?? []));
            sort($falhas);

            $linha = $status[$chave] ?? null;
            $publicado = $linha?->status;
            [$estado, $desde] = match (true) {
                in_array($publicado, [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true) => ['fora', self::iso($linha->detectado_em ?? $linha->updated_at)],
                $falhas !== [] => ['em_confirmacao', self::iso($falhas[0])],
                $vale !== [] => ['funciona', null],
                default => ['sem_prova', $melhor[0] ?? null],
            };

            $linhas[] = [
                'chave' => $chave,
                'nome' => $linha?->nome ?: $chave,
                'portal' => $fonte->provider(),
                'estado' => $estado,
                'publicado' => $publicado,
                'desde' => $desde,
                'ultima_prova' => $melhor[0] ?? null,
                'como' => $melhor[1] ?? null,
            ];
        }

        usort($linhas, fn ($a, $b) => [self::ORDEM[$a['estado']], $a['chave']] <=> [self::ORDEM[$b['estado']], $b['chave']]);
        $contagem = array_count_values(array_column($linhas, 'estado'));

        return [
            'linhas' => $linhas,
            'contadores' => [
                'funciona' => $contagem['funciona'] ?? 0,
                'fora' => $contagem['fora'] ?? 0,
                'em_confirmacao' => $contagem['em_confirmacao'] ?? 0,
                'sem_prova' => $contagem['sem_prova'] ?? 0,
                'total' => count($linhas),
            ],
        ];
    }

    /**
     * Sessão só prova com TODAS as dependências relatando: o instante é o da mais antiga (é quando a
     * sessão inteira esteve de pé por último), e vale para agora só se todas estão `VIVO`.
     */
    private function provaDeSessao(array $dependencias, array $estados): array
    {
        $instantes = array_map(fn ($alvo) => self::iso($estados[$alvo]['vivo_em'] ?? null), $dependencias);
        if (in_array(null, $instantes, true)) {
            return [null, 'sessao', false];
        }
        sort($instantes);
        $vivas = array_filter($dependencias, fn ($alvo) => ($estados[$alvo]['estado'] ?? null) === 'VIVO');

        return [$instantes[0], 'sessao', count($vivas) === count($dependencias)];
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
