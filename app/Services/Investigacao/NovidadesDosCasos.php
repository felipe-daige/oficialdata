<?php

namespace App\Services\Investigacao;

use App\Models\Alerta;
use App\Models\BemEncontrado;
use App\Models\CertidaoPedido;
use App\Models\Investigacao;
use App\Models\PesquisaPreviaPedido;
use App\Support\Bem;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Faixa "Novidades nos seus casos" da entrada de `/app/investigacao`.
 *
 * Responde, antes de abrir qualquer quadro, "em qual caso eu mexo agora?". Quatro sinais, todos
 * lidos do que JÁ está no banco:
 *
 * | Sinal | Origem | Janela |
 * |---|---|---|
 * | cruzamento | `alertas.tipo = cruzamento_cadastro` ativo que cita o alvo de um caso | 30 dias |
 * | entregue | `certidao_pedidos` baixada para o alvo | 7 dias |
 * | na origem | `certidao_pedidos` aberta + `pesquisa_previa_pedidos` em andamento | enquanto durar |
 * | achados | `bens_encontrados` gravado DEPOIS da última alteração do quadro | 14 dias |
 *
 * ⚠️ Não existe "última visita" gravada. O marco dos achados é o `updated_at` do quadro, com
 * margem de 10 minutos: resultado que chega logo depois de um salvamento quase sempre foi visto
 * com o quadro aberto, e anunciá-lo como novo ensinaria a ignorar a faixa.
 *
 * 🔴 Não consulta origem e não cobra. As janelas são calculadas no PHP (UTC), nunca com `now()`
 * do SQL — o Postgres está em São Paulo e as colunas são naive (CLAUDE.md, timezone).
 *
 * Spec: docs/produtos/investigacao/README.md
 */
final class NovidadesDosCasos
{
    public const LIMITE = 4;

    /** Resultado gravado logo depois do salvamento conta como visto com o quadro aberto. */
    private const MARGEM_VISTO_MINUTOS = 10;

    /**
     * @param  Collection<int, Investigacao>  $investigacoes
     * @return array{itens: list<array<string,mixed>>, total: int, por_caso: array<int,int>}
     */
    public function para(int $userId, Collection $investigacoes): array
    {
        // Documento → caso mais recente. A lista chega ordenada por `updated_at` desc, então o
        // primeiro a ocupar a chave é o quadro mexido por último.
        $casos = [];

        foreach ($investigacoes as $investigacao) {
            $doc = Documento::normalizar((string) $investigacao->alvo_documento) ?? '';

            if ($doc !== '' && ! isset($casos[$doc])) {
                $casos[$doc] = $investigacao;
            }
        }

        if ($casos === []) {
            return ['itens' => [], 'total' => 0, 'por_caso' => []];
        }

        $docs = array_map('strval', array_keys($casos));
        $agora = Carbon::now();

        $itens = array_merge(
            $this->cruzamentos($userId, $casos, $agora),
            $this->entregues($userId, $docs, $casos, $agora),
            $this->naOrigem($userId, $docs, $casos),
            $this->achados($userId, $docs, $casos, $agora),
        );

        // Cruzamento primeiro (liga casos), depois documento entregue, pedido parado e achado.
        // Dentro do mesmo tipo, o mais recente.
        $peso = ['cruzamento' => 0, 'entregue' => 1, 'origem' => 2, 'achados' => 3];
        usort($itens, function (array $a, array $b) use ($peso) {
            return [$peso[$a['tipo']], -($a['quando']?->getTimestamp() ?? 0)]
                <=> [$peso[$b['tipo']], -($b['quando']?->getTimestamp() ?? 0)];
        });

        $porCaso = [];
        foreach ($itens as $item) {
            $porCaso[$item['investigacao_id']] = ($porCaso[$item['investigacao_id']] ?? 0) + 1;
        }

        return [
            'itens' => array_slice($itens, 0, self::LIMITE),
            'total' => count($itens),
            // Selo do cartão "Continue de onde parou": a faixa mostra só as quatro primeiras.
            'por_caso' => $porCaso,
        ];
    }

    /**
     * Alerta de cruzamento que nomeia o alvo de um caso — pelo lado de quem consultou ou de quem
     * foi citado. Quando os DOIS lados são casos, a linha diz que liga os dois.
     *
     * @param  array<string, Investigacao>  $casos
     * @return list<array<string,mixed>>
     */
    private function cruzamentos(int $userId, array $casos, Carbon $agora): array
    {
        $alertas = Alerta::doUsuario($userId)
            ->where('tipo', 'cruzamento_cadastro')
            ->where('status', 'ativo')
            ->where('created_at', '>=', $agora->copy()->subDays(30))
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'titulo', 'detalhes', 'created_at']);

        $itens = [];

        foreach ($alertas as $alerta) {
            $detalhes = (array) ($alerta->detalhes ?? []);
            $alvo = $casos[(string) ($detalhes['documento_alvo'] ?? '')] ?? null;
            $citado = $casos[(string) ($detalhes['documento_citado'] ?? '')] ?? null;
            $caso = $alvo ?? $citado;

            if ($caso === null) {
                continue;
            }

            $outro = ($alvo && $citado && $alvo->id !== $citado->id) ? $citado : null;

            $itens[] = $this->item(
                'cruzamento',
                (string) $alerta->titulo,
                $outro ? 'Liga este caso a '.$outro->nome.'.' : 'Apareceu numa consulta já paga.',
                $caso,
                $alerta->created_at,
            );
        }

        return $itens;
    }

    /**
     * @param  list<string>  $docs
     * @param  array<string, Investigacao>  $casos
     * @return list<array<string,mixed>>
     */
    private function entregues(int $userId, array $docs, array $casos, Carbon $agora): array
    {
        $pedidos = CertidaoPedido::query()
            ->where('user_id', $userId)
            ->where('estado', CertidaoPedido::BAIXADA)
            ->whereIn('alvo_documento', $docs)
            ->where('concluido_em', '>=', $agora->copy()->subDays(7))
            ->orderByDesc('concluido_em')
            ->get(['alvo_documento', 'tipo', 'concluido_em']);

        $itens = [];

        foreach ($pedidos->groupBy('alvo_documento') as $doc => $doCaso) {
            $caso = $casos[(string) $doc] ?? null;

            if ($caso === null) {
                continue;
            }

            $ultimo = $doCaso->first();
            $total = $doCaso->count();

            $itens[] = $this->item(
                'entregue',
                $total === 1
                    ? NomeFonte::de((string) $ultimo->tipo).' entregue'
                    : $total.' documentos entregues',
                $total === 1 ? 'O arquivo já está em Meus Arquivos.' : 'O último: '.NomeFonte::de((string) $ultimo->tipo).'.',
                $caso,
                $this->data($ultimo->concluido_em),
            );
        }

        return $itens;
    }

    /**
     * @param  list<string>  $docs
     * @param  array<string, Investigacao>  $casos
     * @return list<array<string,mixed>>
     */
    private function naOrigem(int $userId, array $docs, array $casos): array
    {
        $porDoc = [];

        $certidoes = CertidaoPedido::query()
            ->where('user_id', $userId)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->whereIn('alvo_documento', $docs)
            ->get(['alvo_documento', 'solicitado_em', 'created_at']);

        foreach ($certidoes as $pedido) {
            $porDoc[(string) $pedido->alvo_documento][] = $this->data($pedido->solicitado_em ?? $pedido->created_at);
        }

        $pesquisas = PesquisaPreviaPedido::query()
            ->where('user_id', $userId)
            ->whereIn('estado', [PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO])
            ->whereIn('documento', $docs)
            ->get(['documento', 'created_at']);

        foreach ($pesquisas as $pedido) {
            $porDoc[(string) $pedido->documento][] = $this->data($pedido->created_at);
        }

        $itens = [];

        foreach ($porDoc as $doc => $datas) {
            $caso = $casos[(string) $doc] ?? null;

            if ($caso === null) {
                continue;
            }

            $datas = array_filter($datas);
            $desde = $datas === [] ? null : min($datas);
            $total = count($porDoc[$doc]);

            $itens[] = $this->item(
                'origem',
                $total === 1 ? '1 pedido ainda na origem' : $total.' pedidos ainda na origem',
                $desde ? 'Aguardando desde '.$desde->copy()->setTimezone('America/Sao_Paulo')->format('d/m').'. Avisamos quando chegar.' : 'Avisamos quando chegar.',
                $caso,
                $desde,
            );
        }

        return $itens;
    }

    /**
     * Empresas e bens gravados para o alvo DEPOIS da última alteração do quadro.
     *
     * @param  list<string>  $docs
     * @param  array<string, Investigacao>  $casos
     * @return list<array<string,mixed>>
     */
    private function achados(int $userId, array $docs, array $casos, Carbon $agora): array
    {
        $linhas = BemEncontrado::doUsuario($userId)
            ->whereIn('alvo_documento', $docs)
            ->where('created_at', '>=', $agora->copy()->subDays(14))
            ->get(['alvo_documento', 'tipo', 'created_at']);

        $contagem = [];

        foreach ($linhas as $linha) {
            $doc = (string) $linha->alvo_documento;
            $caso = $casos[$doc] ?? null;
            $criado = $this->data($linha->created_at);

            if ($caso === null || $criado === null) {
                continue;
            }

            $marco = $caso->updated_at?->copy()->addMinutes(self::MARGEM_VISTO_MINUTOS);

            if ($marco !== null && $criado->lessThanOrEqualTo($marco)) {
                continue;
            }

            $contagem[$doc] ??= ['empresas' => 0, 'bens' => 0, 'quando' => $criado];
            $contagem[$doc][$linha->tipo === Bem::TIPO_EMPRESA ? 'empresas' : 'bens']++;

            if ($criado->greaterThan($contagem[$doc]['quando'])) {
                $contagem[$doc]['quando'] = $criado;
            }
        }

        $itens = [];

        foreach ($contagem as $doc => $c) {
            $partes = array_filter([
                $c['bens'] > 0 ? $c['bens'].' '.($c['bens'] === 1 ? 'bem' : 'bens') : null,
                $c['empresas'] > 0 ? $c['empresas'].' '.($c['empresas'] === 1 ? 'empresa' : 'empresas') : null,
            ]);
            $total = $c['bens'] + $c['empresas'];

            $itens[] = $this->item(
                'achados',
                implode(' e ', $partes).($total === 1 ? ' novo' : ' novos'),
                'Chegaram depois da última alteração no quadro.',
                $casos[(string) $doc],
                $c['quando'],
            );
        }

        return $itens;
    }

    /** @return array<string,mixed> */
    private function item(string $tipo, string $titulo, string $detalhe, Investigacao $caso, ?Carbon $quando): array
    {
        return [
            'tipo' => $tipo,
            'titulo' => $titulo,
            'detalhe' => $detalhe,
            'investigacao_id' => $caso->id,
            'caso' => $caso->nome,
            'quando' => $quando,
            'quando_rotulo' => self::quandoRotulo($quando),
        ];
    }

    private function data(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return $valor instanceof Carbon ? $valor : Carbon::parse((string) $valor);
    }

    /**
     * "hoje", "ontem", "há 3 dias" ou a data — no dia de São Paulo, não no de Greenwich.
     * Público porque os cartões "Continue de onde parou" falam do tempo com a mesma régua.
     */
    public static function quandoRotulo(?Carbon $quando): ?string
    {
        if ($quando === null) {
            return null;
        }

        $local = $quando->copy()->setTimezone('America/Sao_Paulo')->startOfDay();
        $hoje = Carbon::now('America/Sao_Paulo')->startOfDay();
        $dias = (int) $local->diffInDays($hoje);

        return match (true) {
            $dias <= 0 => 'hoje',
            $dias === 1 => 'ontem',
            $dias < 7 => 'há '.$dias.' dias',
            default => $local->format('d/m'),
        };
    }
}
