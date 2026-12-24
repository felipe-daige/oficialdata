<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ListaCasosEstudio
{
    private const POR_PAGINA = 20;

    private const DIAS_PARADO = 7;

    private const PRIORIDADE = ['novidade' => 0, 'parado' => 1, 'consultando' => 2, 'andamento' => 3, 'concluido' => 4];

    private const ABERTOS = [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO];

    public function __construct(
        private readonly HistoricoPorIdentificador $historico,
        private readonly FichaPessoa $fichas,
        private readonly AchadoEstudio $achados,
    ) {}

    /** A conta admite até 100 casos. Classificar todas as raízes da busca antes de recortar a página. */
    public function pagina(User $user, Collection $casos, int $pagina, string $filtro, bool $recentes): array
    {
        $docs = $casos->whereNotNull('ficha_id')->pluck('alvo_documento')->unique()->values()->all();
        $raizes = $docs ? $this->raizes($user, $docs) : [];
        $agora = now();
        $limite = $agora->copy()->subDays(self::DIAS_PARADO);
        $contagens = ['todos' => $casos->count(), 'novidade' => 0, 'consultando' => 0, 'parado' => 0, 'concluido' => 0];
        foreach ($casos as $caso) {
            $raiz = $caso->ficha_id ? ($raizes[$caso->alvo_documento] ?? []) : [];
            $ultimo = $raiz['fontes'][0]['data'] ?? null;
            $resultado = $ultimo ? Carbon::parse($ultimo) : null;
            $atividade = max($caso->updated_at, $resultado);
            $caso->ultima_atividade = $atividade?->toIso8601String();
            $caso->situacao = match (true) {
                $caso->situacao === 'concluido' => 'concluido',
                isset($raiz['andamento']) => 'consultando',
                $resultado && (! $caso->visto_em || $resultado->gt($caso->visto_em)) => 'novidade',
                $atividade && $atividade->lte($limite) => 'parado',
                default => 'andamento',
            };
            if (isset($contagens[$caso->situacao])) {
                $contagens[$caso->situacao]++;
            }
            $caso->andamento = $caso->situacao === 'consultando' ? $raiz['andamento'] : null;
            $caso->dias_parado = $caso->situacao === 'parado' ? (int) $atividade->diffInDays($agora) : null;
            $caso->fontes = $raiz['fontes'] ?? [];
            $caso->ultimo_achado = $raiz['ultimo_achado'] ?? null;
            unset($caso->visto_em);
        }

        if ($filtro !== 'todos' && isset($contagens[$filtro])) {
            $casos = $casos->where('situacao', $filtro);
        }
        $total = $casos->count();
        $ordenados = $casos->sortBy(function ($caso) use ($recentes) {
            $ordem = $recentes ? 0 : self::PRIORIDADE[$caso->situacao];
            $data = ! $recentes && $caso->situacao === 'novidade' ? $caso->fontes[0]['data'] : $caso->ultima_atividade;
            $asc = ! $recentes && $caso->situacao === 'parado';

            return [$ordem, ($asc ? 1 : -1) * strtotime($data ?? ''), -$caso->id];
        });
        $casos = $ordenados->forPage($pagina, self::POR_PAGINA)->values();
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));

        return compact('casos', 'total', 'paginas', 'contagens');
    }

    private function raizes(User $user, array $docs): array
    {
        $doc = Documento::sqlChave("coalesce(nullif(r.alvo_documento, ''), p.documento, c.documento, r.resultado_dados->'_alvo_contexto'->>'documento')");
        $linhas = $this->historico->resultadosEstudio($user)
            ->join('consulta_lotes as l', 'l.id', 'r.consulta_lote_id')
            ->leftJoin('monitoramento_planos as plano', 'plano.id', 'l.plano_id')
            ->whereIn(DB::raw($doc), $docs)
            ->selectRaw("$doc as documento, l.status as lote_status,
                coalesce(l.fontes_selecionadas::jsonb, plano.consultas_incluidas::jsonb) as fontes_selecionadas,
                case when l.status in (?, ?) then jsonb_build_object(
                    'rede', case when r.resultado_dados->'_rede_execucao'->>'tab_id' is not distinct from l.tab_id::text
                        then r.resultado_dados->'_rede_execucao' end,
                    'metadados', r.resultado_dados->'_fontes_meta',
                    'falhas', r.resultado_dados->'_fontes_erro',
                    'excluidas', r.resultado_dados->'_fontes_excluidas'
                ) end as execucao", self::ABERTOS)
            ->selectRaw(FichaPessoa::PREVIAS_CASOS)
            ->orderByRaw('coalesce(r.consultado_em, r.created_at) desc, r.id desc')->get();
        $raizes = [];
        foreach ($linhas as $linha) {
            $documento = $linha->documento;
            $previas = $this->fichas->previasConsulta($user->id, $linha, paraCasos: true);
            foreach ($previas as $previa) {
                $chave = self::chaveVendida($previa['chave']);
                // Assim como em Nesta Ficha, uma falha posterior não apaga a conclusão.
                $raizes[$documento]['fontes'][$chave] ??= $this->achados->daFonte(
                    $chave, $previa['bloco'], $previa['resumo'], $linha
                );
            }
            if (in_array($linha->lote_status, self::ABERTOS, true)) {
                $raizes[$documento]['andamento'] ??= $this->andamento($linha, $previas);
            }
        }
        // Antes do primeiro resultado o alvo ainda pode existir só no pivot.
        $documento = Documento::sqlChave('coalesce(p.documento, c.documento)');
        $fila = $this->historico->lotesVisiveis($user)->whereIn('consulta_lotes.status', self::ABERTOS)
            ->leftJoin('consulta_lote_participantes as lp', 'lp.consulta_lote_id', 'consulta_lotes.id')
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', 'lp.participante_id')->where('p.user_id', $user->id))
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', 'consulta_lotes.cliente_id')->where('c.user_id', $user->id)->whereNull('lp.participante_id'))
            ->leftJoin('monitoramento_planos as plano', 'plano.id', 'consulta_lotes.plano_id')
            ->whereIn(DB::raw($documento), $docs)->selectRaw("$documento as documento,
                coalesce(consulta_lotes.fontes_selecionadas::jsonb, plano.consultas_incluidas::jsonb) as fontes_selecionadas")
            ->latest('consulta_lotes.id')->toBase()->get();
        foreach ($fila as $lote) {
            $raizes[$lote->documento]['andamento'] ??= $this->andamento($lote, []);
        }

        foreach ($raizes as &$raiz) {
            $fontes = collect($raiz['fontes'] ?? [])->filter()->sortByDesc('data')->values();
            $achado = $fontes->firstWhere('achou');
            // A chave deixa o cliente achar a família da fonte, sem repetir o mapa aqui.
            $raiz['ultimo_achado'] = $achado ? [
                'chave' => $achado['chave'], 'rotulo' => $achado['rotulo'], 'valor' => $achado['resumo'], 'data' => $achado['data'],
            ] : null;
            $raiz['fontes'] = $fontes->map(fn ($fonte) => array_diff_key($fonte, ['rotulo' => true]))->all();
        }

        return $raizes;
    }

    private static function chaveVendida(string $chave): string
    {
        // O cadastro de CNPJ grava o quadro de sócios diretamente na raiz da resposta.
        if ($chave === 'qsa') {
            return 'cadastro';
        }

        return array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true) ?: $chave;
    }

    private function andamento(object $linha, array $previas): array
    {
        $execucao = json_decode($linha->execucao ?? '{}', true);
        $rede = $execucao['rede'] ?? [];
        $fontes = array_column($rede['fontes'] ?? [], 'chave');
        $fontes = $fontes ?: (json_decode($linha->fontes_selecionadas ?? '[]', true) ?? []);
        $feitas = array_map(self::chaveVendida(...), array_column($previas, 'chave'));
        foreach (['metadados', 'falhas', 'excluidas'] as $campo) {
            foreach ($execucao[$campo] ?? [] as $chave => $meta) {
                if (! in_array(strtoupper($meta['status'] ?? ''), ['PENDENTE', 'PROCESSANDO'], true)) {
                    $feitas[] = self::chaveVendida($chave);
                }
            }
        }
        // A pílula considera ativa a reconsulta cujo último retorno é anterior ao início desta tentativa.
        $ativas = array_merge($rede['ativas'] ?? [], [$rede['ativa'] ?? null]);
        foreach ($rede['fontes'] ?? [] as $fonte) {
            $chave = $fonte['chave'];
            $meta = $execucao['metadados'][$fonte['executada'] ?? $chave] ?? $execucao['metadados'][$chave] ?? null;
            if (in_array($chave, $ativas, true) && (! $meta || ($meta['em'] ?? '') < ($rede['ativa_em'] ?? ''))) {
                $feitas = array_diff($feitas, [self::chaveVendida($chave)]);
            }
        }
        $fontes = array_unique(array_map(self::chaveVendida(...), array_filter($fontes, 'is_string')) ?: $feitas);
        $faltam = array_values(array_diff($fontes, $feitas));

        return ['feitas' => count($fontes) - count($faltam), 'total' => count($fontes),
            'faltam' => array_map(NomeFonte::de(...), $faltam)];
    }
}
