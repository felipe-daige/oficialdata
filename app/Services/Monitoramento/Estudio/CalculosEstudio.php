<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\CalculoAtualizacao;
use App\Models\Processo;
use App\Services\Correcao\AssistenteSentenca;
use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\DadosAssistenteCalculo;
use App\Services\Correcao\MemoriaAtualizacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CalculosEstudio
{
    private const NUMERO = "regexp_replace(coalesce(calculos_atualizacao.numero_processo, ''), '\\D', '', 'g')";

    private const INDICES_COMUNS = ['ipca', 'inpc', 'igpm', 'ipcae', 'selic'];

    public function __construct(
        private CarteiraEstudio $carteira,
        private DadosAssistenteCalculo $assistente,
        private MemoriaAtualizacao $memoria,
    ) {}

    public function listar(int $conta, int $usuario, array $filtros): array
    {
        $processo = isset($filtros['processo']) ? $this->processo($conta, $filtros['processo']) : null;
        $consulta = $this->consulta($usuario, $conta);
        if ($processo !== null) {
            $consulta->where('vinculo.id', $processo->id);
        }

        $busca = trim($filtros['q'] ?? '');
        if ($busca !== '') {
            $termo = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca).'%';
            $consulta->where(function (Builder $q) use ($busca, $termo) {
                foreach (['titulo', 'numero_processo', 'parte_autora', 'parte_re'] as $campo) {
                    $q->orWhere('calculos_atualizacao.'.$campo, 'ilike', $termo);
                }
                // No rascunho as partes ainda vivem só no preenchimento.
                foreach (['parte_autora', 'parte_re'] as $campo) {
                    $q->orWhereRaw("calculos_atualizacao.rascunho->'dados'->>'{$campo}' ilike ?", [$termo]);
                }
                if (ctype_digit($busca)) {
                    $q->orWhereRaw(self::NUMERO.' like ?', [$termo]);
                }
            });
        }

        $contagens = (clone $consulta)->toBase()->selectRaw(<<<'SQL'
            count(*) as todos,
            count(vinculo.id) as processo,
            count(*) filter (where calculos_atualizacao.rascunho is not null) as rascunho
            SQL)->first();

        $situacao = $filtros['situacao'] ?? 'todos';
        match ($situacao) {
            'processo' => $consulta->whereNotNull('vinculo.id'),
            'rascunho' => $consulta->whereNotNull('calculos_atualizacao.rascunho'),
            default => $consulta,
        };
        $pagina = $consulta->with('lancamentos')
            ->orderByDesc('calculos_atualizacao.updated_at')->orderByDesc('calculos_atualizacao.id')
            ->paginate(
                20,
                ['calculos_atualizacao.*', 'vinculo.id as processo_id', 'vinculo.numero as processo_numero'],
                'pagina',
                $filtros['pagina'] ?? 1,
                (int) $contagens->{$situacao},
            );

        return [
            'rows' => $pagina->getCollection()->map($this->linha(...)),
            'total' => $pagina->total(),
            'page' => $pagina->currentPage(),
            'pages' => $pagina->lastPage(),
            'contagens' => [
                'todos' => (int) $contagens->todos,
                'processo' => (int) $contagens->processo,
                'rascunho' => (int) $contagens->rascunho,
            ],
        ];
    }

    public function contar(int $conta, int $usuario, int $processo): int
    {
        return $this->consulta($usuario, $conta)->where('vinculo.id', $processo)->count();
    }

    public function novo(int $conta, int $usuario, string $fluxo, ?int $id): array
    {
        return $this->dados($usuario, $fluxo, null, $id === null ? null : $this->processo($conta, $id));
    }

    public function abrir(int $conta, int $usuario, int $id): array
    {
        $modelo = CalculoAtualizacao::doUsuario($usuario)->findOrFail($id);
        $processo = $this->assistente->processoPeloNumero(
            $this->carteira->visiveis($conta), $modelo->rascunho['dados']['numero_processo'] ?? $modelo->numero_processo,
        );

        return $this->dados($usuario, $this->assistente->fluxo($modelo), $modelo, $processo);
    }

    private function processo(int $conta, int $id): Processo
    {
        return $this->carteira->visiveis($conta)->findOrFail($id);
    }

    private function consulta(int $usuario, int $conta): Builder
    {
        $processos = $this->carteira->visiveis($conta)
            ->whereRaw('length(numero_cnj) = 20')
            ->select(['id', 'numero_cnj'])
            ->selectRaw("coalesce(nullif(numero_formatado, ''), numero_cnj) as numero");

        return CalculoAtualizacao::doUsuario($usuario)
            ->leftJoinSub($processos, 'vinculo', fn ($join) => $join->on('vinculo.numero_cnj', '=', DB::raw(self::NUMERO)));
    }

    private function linha(CalculoAtualizacao $modelo): array
    {
        $rascunho = $modelo->rascunho !== null;
        $memoria = $rascunho ? null : $this->memoria->tentar($this->memoria->entradaDoModelo($modelo));
        $total = isset($memoria['erro']) ? null : ($memoria['total_devido_cents'] ?? $memoria['total_geral_cents'] ?? null);
        $valores = $modelo->lancamentos->count() ?: (int) ($modelo->valor_causa_base_cents > 0);
        if ($rascunho) {
            $respostas = $modelo->rascunho['dados']['respostas_assistente']['respostas'] ?? [];
            $valores = is_array($respostas['verbas'] ?? null)
                ? count($respostas['verbas'])
                : (int) (($respostas['valor_cents'] ?? 0) > 0);
        }

        return [
            'id' => $modelo->id,
            'fluxo' => $this->assistente->fluxo($modelo),
            'titulo' => $modelo->titulo,
            'processo' => $modelo->processo_id === null ? null : [
                'id' => (int) $modelo->processo_id, 'numero' => $modelo->processo_numero,
            ],
            'numero' => $modelo->numero_processo,
            'total_cents' => $total,
            'data_calculo' => $modelo->data_correcao?->toDateString(),
            'valores' => $valores,
            'rascunho' => $rascunho,
            'atualizado' => ($modelo->updated_at ?? $modelo->created_at)?->toISOString(),
        ];
    }

    private function dados(int $usuario, string $fluxo, ?CalculoAtualizacao $modelo, ?Processo $processo): array
    {
        $dados = $this->assistente->montar($usuario, $modelo, $processo);
        $indices = [];
        foreach (array_keys(CatalogoIndices::todos()) as $slug) {
            if ($slug !== 'taxa_legal') {
                $indices[] = [
                    'slug' => $slug,
                    'rotulo' => CatalogoIndices::rotulo($slug),
                    'comum' => in_array($slug, self::INDICES_COMUNS, true),
                ];
            }
        }

        $entrada = $fluxo === 'memoria' && $modelo !== null && $modelo->rascunho === null
            ? $this->memoria->entradaDoModelo($modelo) + $modelo->only([
                'cliente_id', 'numero_processo', 'parte_autora', 'parte_re', 'descricao_causa', 'observacoes',
            ]) + ['calculo_id' => $modelo->id]
            : null;
        unset($entrada['respostas_assistente']);

        return [
            'fluxo' => $fluxo,
            'salvo' => $dados['salvo'],
            'processo' => $dados['processoVinculado'],
            'sugestoes' => $dados['sugestoes'],
            'clientes' => $dados['clientes'],
            'descricoes' => $dados['descricoes'],
            'indices' => $indices,
            'sugestoes_verbas' => AssistenteSentenca::SUGESTOES_VERBAS,
            'hoje' => now(CarteiraEstudio::FUSO)->toDateString(),
            'bens_penhora' => $dados['bensPenhora'],
            'entrada' => $entrada,
            'memoria' => $entrada === null ? null : $this->memoria->tentar($entrada),
        ];
    }
}
