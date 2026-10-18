<?php

namespace App\Services\Perfis;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Clientes\MovimentoClienteUnificadoQuery;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\CertidaoBadge;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\HoraBr;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Leitura do perfil executivo. Não executa consultas externas nem modifica snapshots. */
class PerfilExecutivoService
{
    public function __construct(private ResultadoDetalhePresenter $presenter) {}

    public function montar(Model $entidade, array $perfil, Request $request): array
    {
        $tipo = $entidade instanceof Cliente ? 'cliente' : 'participante';
        $base = '/app/'.$tipo.'/'.$entidade->id;
        $secao = in_array($request->query('secao'), ['cadastro', 'consultas', 'fiscal', 'historico'], true)
            ? $request->query('secao') : 'resumo';
        $userId = (int) $entidade->user_id;
        $documento = Documento::normalizar((string) $entidade->documento);
        $clientes = Cliente::where('user_id', $userId)->where('documento', $documento)->pluck('id');
        $participantes = Participante::where('user_id', $userId)->where('documento', $documento)->pluck('id');
        $resultados = ConsultaResultado::query()
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where(function ($q) use ($clientes, $participantes) {
                $q->whereIn('cliente_id', $clientes)->orWhereIn('participante_id', $participantes);
            })
            ->with('lote:id,user_id,fontes_selecionadas,plano_id')
            ->orderByDesc('consultado_em')->orderByDesc('id');

        $ultimas = [];
        $linhas = [];
        // O histórico conserva execuções repetidas; o resumo conserva a última POR FONTE.
        // lazy limita a memória dos payloads brutos, que podem conter processos extensos.
        foreach ($resultados->lazy(100) as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            $esperadas = array_keys((array) ($dados['_fontes_erro'] ?? []));
            $blocos = $this->presenter->blocos($resultado, $esperadas, true);
            if ($blocos === [] && in_array($resultado->status, ['erro', 'timeout'], true)) {
                $blocos[] = ['chave' => 'consulta', 'titulo' => 'Consulta', 'badge' => ['label' => $resultado->status === 'timeout' ? 'Tempo esgotado' : 'Falha na consulta', 'hex' => CertidaoBadge::HEX_FALHOU]];
            }
            foreach ($blocos as $bloco) {
                $chave = $bloco['chave'];
                $selecionadas = (array) $resultado->lote?->fontes_selecionadas;
                // Em lotes avulsos o cadastro pode acompanhar a CND como contexto salvo.
                // Só é uma execução cadastral se foi pedido ou há metadado da sua execução.
                if ($chave === 'cadastro' && $selecionadas !== []
                    && array_intersect($selecionadas, ['cadastro', 'situacao_cadastral', 'razao_social']) === []
                    && ! isset($dados['_fontes_meta']['cadastro'])) {
                    continue;
                }
                $identidade = $chave.':'.json_encode([$bloco['parametros'] ?? [], $bloco['marca_institucional']['nome'] ?? null]);
                $data = DataBr::parse(data_get($dados, '_fontes_meta.'.$chave.'.em')) ?? $resultado->consultado_em;
                $linha = $this->linha($bloco, $data, '/app/consulta/lote/'.$resultado->consulta_lote_id.'?fonte='.rawurlencode($chave));
                $linhas[] = $linha;
                if (! isset($ultimas[$identidade]) || ($data && (! $ultimas[$identidade]['data'] || $data->gt($ultimas[$identidade]['data'])))) {
                    $ultimas[$identidade] = $linha;
                }
            }
        }

        // Inclui documentos emitidos fora de um lote ainda existente (ex.: pedidos em 2 etapas).
        $registro = $this->presenter->detalheDoRegistro($tipo, (int) $entidade->id, $userId);
        foreach ($registro['blocos'] ?? [] as $bloco) {
            if (! collect($ultimas)->contains('chave', $bloco['chave'])) {
                $linha = $this->linha($bloco, null, null);
                $ultimas[$bloco['chave']] = $linha;
                $linhas[] = $linha;
            }
        }
        // Projeções históricas sem lote continuam visíveis, sem atribuir a elas uma data inventada.
        foreach ($perfil['fontes_consulta'] ?? [] as $bloco) {
            if (! collect($ultimas)->contains('chave', $bloco['chave'])) {
                $linha = $this->linha($bloco, null, null);
                $ultimas[$bloco['chave']] = $linha;
                $linhas[] = $linha;
            }
        }
        $linhas = collect($linhas)->sortByDesc(fn ($l) => $l['data']?->getTimestamp() ?? 0)->values();
        $filtros = [
            'busca' => Str::limit(trim(is_string($request->query('busca')) ? $request->query('busca') : ''), 150, ''),
            'situacao' => in_array($request->query('situacao'), ['atencao', 'regular', 'neutro', 'comprovante'], true) ? $request->query('situacao') : '',
            'periodo' => in_array($request->query('periodo'), ['7', '30', '90'], true) ? $request->query('periodo') : '',
        ];
        $filtradas = $linhas->filter(function ($linha) use ($filtros) {
            $busca = Str::lower(Str::ascii($filtros['busca']));
            if ($busca !== '' && ! str_contains(Str::lower(Str::ascii($linha['nome'].' '.$linha['titulo'].' '.$linha['label'])), $busca)) {
                return false;
            }
            if ($filtros['periodo'] !== '' && (! $linha['data'] || $linha['data']->lt(now()->subDays((int) $filtros['periodo'])))) {
                return false;
            }

            return match ($filtros['situacao']) {
                'atencao' => $linha['atencao'],
                'comprovante' => (bool) $linha['comprovante'],
                'regular' => $linha['tom'] === 'green',
                'neutro' => $linha['tom'] === 'neutral',
                default => true,
            };
        })->values();
        $pagina = min(max(1, (int) $request->query('consultas_page', 1)), max(1, (int) ceil($filtradas->count() / 12)));
        $paginadas = new LengthAwarePaginator($filtradas->forPage($pagina, 12)->values(), $filtradas->count(), 12, $pagina, [
            'path' => $base, 'pageName' => 'consultas_page', 'query' => ['secao' => 'consultas'] + array_filter($filtros),
        ]);

        $fontesResumo = collect($ultimas)->values()->reject(fn ($l) => $l['chave'] === 'cadastro');
        if ($fontesResumo->isEmpty()) {
            $fontesResumo = collect($ultimas)->values();
        }

        return [
            'tipo' => $tipo, 'base' => $base, 'secao' => $secao,
            'nome' => $entidade->razao_social ?: $entidade->nome ?: ucfirst($tipo),
            'documento' => Documento::formatar($documento),
            'resumo_fontes' => $fontesResumo->take(6),
            'tem_avaliacao' => collect($ultimas)->contains(fn ($l) => in_array($l['tom'], ['green', 'red'], true) && $l['chave'] !== 'cadastro'),
            'ultimas_consultas' => $linhas->take(4),
            'consultas' => $paginadas, 'filtros' => $filtros,
            'contagens' => ['todas' => $linhas->count(), 'atencao' => $linhas->where('atencao', true)->count(), 'comprovante' => $linhas->filter(fn ($l) => (bool) $l['comprovante'])->count()],
            'movimentacao' => $secao === 'resumo' ? $this->movimentacao($entidade) : [],
            'origem' => $entidade instanceof Cliente ? $this->origemCliente($entidade) : null,
        ];
    }

    private function linha(array $bloco, mixed $data, ?string $retorno): array
    {
        $chave = $bloco['chave'];
        $hex = $bloco['badge']['hex'] ?? CertidaoBadge::HEX_NEUTRO;
        $tom = match ($hex) {
            CertidaoBadge::HEX_REGULAR => 'green',
            CertidaoBadge::HEX_IRREGULAR => 'red',
            CertidaoBadge::HEX_INDETERMINADO, CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO => 'amber',
            default => 'neutral',
        };
        $nomes = ['cadastro' => 'Dados cadastrais', 'cadastro_pf' => 'Situação do CPF', 'cnd_federal' => 'Receita Federal', 'cnd_estadual' => 'SEFAZ Estadual', 'cnd_municipal' => 'Municipal', 'crf_fgts' => 'FGTS', 'cndt' => 'CNDT', 'sintegra' => 'SINTEGRA'];
        $label = $bloco['badge']['label'] ?? 'Consulta concluída';
        $validade = collect($bloco['itens'] ?? [])->first(fn ($i) => in_array(mb_strtolower($i['label'] ?? ''), ['validade', 'válida até'], true));
        $vence = DataBr::parse(is_string($validade['valor'] ?? null) ? $validade['valor'] : null);
        if ($vence && $tom === 'green' && $vence->lt(now()->startOfDay()->addDays(8))) {
            $dias = (int) now()->startOfDay()->diffInDays($vence->copy()->startOfDay(), false);
            $label = $dias < 0 ? 'Vencida' : ($dias === 0 ? 'Vence hoje' : 'Vence em '.$dias.' '.($dias === 1 ? 'dia' : 'dias'));
            $tom = 'amber';
        }

        return [
            'chave' => $chave, 'nome' => $bloco['marca_institucional']['nome'] ?? $nomes[$chave] ?? $bloco['titulo'],
            'titulo' => $bloco['titulo'], 'label' => $label, 'tom' => $tom,
            'parametros' => collect($bloco['parametros'] ?? [])->map(fn ($p) => $p['label'].': '.$p['valor'])->implode(' · '),
            'atencao' => in_array($tom, ['red', 'amber'], true), 'data' => $data?->copy()->timezone(HoraBr::FUSO),
            'comprovante' => $bloco['comprovante_url'] ?? null,
            'comprovante_rotulo' => $bloco['comprovante_rotulo'] ?? 'Ver comprovante',
            'retorno' => $retorno, 'marca' => $bloco['marca_institucional'] ?? null,
        ];
    }

    private function movimentacao(Model $entidade): array
    {
        $userId = (int) $entidade->user_id;
        $base = $entidade instanceof Cliente
            ? DB::query()->fromSub(MovimentoClienteUnificadoQuery::base($userId), 'mov')->where('cliente_id', $entidade->id)
            : DB::table('efd_notas')->where('user_id', $userId)->where('participante_id', $entidade->id)
                ->where('cancelada', false)->whereRaw(\App\Services\BiService::dedupParticipanteSql('efd_notas'));
        // Mostra o período REAL do acervo, que frequentemente não é o ano corrente.
        $ultima = (clone $base)->max('data_emissao');
        if (! $ultima) {
            return [];
        }
        $fim = DataBr::parse($ultima)->startOfMonth();
        $inicio = $fim->copy()->subMonths(11);
        $valores = $base->where('data_emissao', '>=', $inicio->toDateString())
            ->selectRaw("to_char(data_emissao, 'YYYY-MM') as mes, tipo_operacao, SUM(valor_total) as valor")
            ->groupByRaw("to_char(data_emissao, 'YYYY-MM'), tipo_operacao")->get();
        $meses = [];
        for ($i = 0; $i < 12; $i++) {
            $mes = $inicio->copy()->addMonths($i);
            $linhas = $valores->where('mes', $mes->format('Y-m'));
            $meses[] = ['label' => $mes->locale('pt_BR')->translatedFormat('M'), 'data' => $mes->format('m/Y'), 'entrada' => (float) $linhas->where('tipo_operacao', 'entrada')->sum('valor'), 'saida' => (float) $linhas->where('tipo_operacao', 'saida')->sum('valor')];
        }

        return ['meses' => $meses, 'periodo' => $inicio->format('m/Y').' a '.$fim->format('m/Y'), 'maximo' => max(1, $valores->max('valor'))];
    }

    private function origemCliente(Cliente $cliente): ?array
    {
        $efd = \App\Models\EfdImportacao::where('user_id', $cliente->user_id)->where('cliente_id', $cliente->id)->oldest()->first(['id', 'filename']);
        if ($efd) {
            return ['arquivo' => $efd->filename, 'url' => route('app.importacao.efd.detalhes', $efd->id, false)];
        }
        $xml = \App\Models\XmlImportacao::where('user_id', $cliente->user_id)->where('cliente_id', $cliente->id)->oldest()->first(['id', 'filename']);

        return $xml ? ['arquivo' => $xml->filename, 'url' => route('app.importacao.xml.detalhes', $xml->id, false)] : null;
    }
}
