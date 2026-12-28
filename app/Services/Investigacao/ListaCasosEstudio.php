<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\NomeFonte;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ListaCasosEstudio
{
    private const POR_PAGINA = 20;

    private const DIAS_PARADO = 7;

    private const PRIORIDADE = ['novidade' => 0, 'parado' => 1, 'consultando' => 2, 'andamento' => 3, 'concluido' => 4, 'arquivado' => 5];

    private const ACENTOS = ['áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn'];

    /** Onde a busca procura cada tipo de achado: as chaves dos objetos de `resultado_dados`. */
    private const CAMPOS_BUSCA = [
        'endereco' => ['logradouro', 'endereco', 'enderecos', 'contato'],
        'empresa' => ['razao_social', 'nome_fantasia'],
        'cnpj' => ['cnpj', 'cpf_cnpj'],
        'processo' => ['numero_processo', 'numero_cnj', 'processo'],
        'matricula' => ['matricula'],
        'placa' => ['placa'],
    ];

    private const ABERTOS = [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO];

    public function __construct(
        private readonly HistoricoPorIdentificador $historico,
        private readonly FichaPessoa $fichas,
        private readonly AchadoEstudio $achados,
    ) {}

    /**
     * A conta admite até 100 casos. Classificar todas as raízes da busca antes de recortar a página.
     * Com `$termo`, fica quem casou pelos próprios campos (`casou`, de EstudioController::listarCasos) ou
     * pelo que as consultas acharam, na mesma leitura das prévias. O arquivado sai de todos os filtros
     * menos Arquivados. `$equipe` (membros, dono, eu) liga o Responsável quando há outro membro na conta.
     *
     * @param  array{membros?: array<int, string>, dono?: int, eu?: int}  $equipe
     */
    public function pagina(User $user, Collection $casos, int $pagina, string $filtro, bool $recentes, string $termo = '', array $equipe = []): array
    {
        $docs = $casos->whereNotNull('ficha_id')->pluck('alvo_documento')->unique()->values()->all();
        $busca = $termo === '' ? null : self::buscaNosAchados($termo);
        $raizes = $docs ? $this->raizes($user, $docs, $busca) : [];
        if ($termo !== '') {
            $casos = $casos->filter(fn ($caso) => $caso->casou || isset($raizes[$caso->alvo_documento]['busca']) && $caso->ficha_id);
        }
        $membros = count($equipe['membros'] ?? []) > 1 ? $equipe['membros'] : [];
        $agora = now();
        $limite = $agora->copy()->subDays(self::DIAS_PARADO);
        $contagens = ['todos' => 0, 'novidade' => 0, 'consultando' => 0, 'parado' => 0, 'concluido' => 0, 'arquivados' => 0]
            + ($membros ? ['meus' => 0] : []);
        foreach ($casos as $caso) {
            $raiz = $caso->ficha_id ? ($raizes[$caso->alvo_documento] ?? []) : [];
            $ultimo = $raiz['fontes'][0]['data'] ?? null;
            $resultado = $ultimo ? Carbon::parse($ultimo) : null;
            $atividade = max($caso->updated_at, $resultado);
            $caso->ultima_atividade = $atividade?->toIso8601String();
            $caso->arquivado = $caso->arquivado_em !== null;
            $caso->situacao = match (true) {
                $caso->arquivado => 'arquivado',
                $caso->situacao === 'concluido' => 'concluido',
                isset($raiz['andamento']) => 'consultando',
                $resultado && (! $caso->visto_em || $resultado->gt($caso->visto_em)) => 'novidade',
                $atividade && $atividade->lte($limite) => 'parado',
                default => 'andamento',
            };
            if ($membros) {
                $id = isset($membros[(int) $caso->responsavel_id]) ? (int) $caso->responsavel_id : $equipe['dono'];
                $caso->responsavel = ['id' => $id, 'nome' => $membros[$id]];
            }
            $caso->meu = $membros && ! $caso->arquivado && $caso->responsavel['id'] === $equipe['eu'];
            $contagens[$caso->arquivado ? 'arquivados' : 'todos']++;
            if (isset($contagens[$caso->situacao])) {
                $contagens[$caso->situacao]++;
            }
            if ($caso->meu) {
                $contagens['meus']++;
            }
            $caso->andamento = $caso->situacao === 'consultando' ? $raiz['andamento'] : null;
            $caso->dias_parado = $caso->situacao === 'parado' ? (int) $atividade->diffInDays($agora) : null;
            $caso->fontes = $raiz['fontes'] ?? [];
            $caso->ultimo_achado = $raiz['ultimo_achado'] ?? null;
            // Achado na Busca: só quando o caso entrou pelo que foi achado, não pelo nome ou documento.
            $caso->achado_busca = $termo !== '' && ! $caso->casou ? ($raiz['busca'] ?? null) : null;
            unset($caso->visto_em, $caso->arquivado_em, $caso->responsavel_id, $caso->casou);
        }

        $casos = match ($filtro) {
            'arquivados' => $casos->where('arquivado', true),
            'meus' => $membros ? $casos->where('meu', true) : $casos->where('arquivado', false),
            'novidade', 'consultando', 'parado', 'concluido' => $casos->where('situacao', $filtro),
            default => $casos->where('arquivado', false),
        };
        $casos->each(function ($caso) {
            unset($caso->meu);
        });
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

    /** O último achado de um alvo, pela mesma leitura da lista. É o que o aviso de caso repetido mostra. */
    public function ultimoAchado(User $user, string $documento): ?array
    {
        return $this->raizes($user, [$documento])[$documento]['ultimo_achado'] ?? null;
    }

    /**
     * O cartão de cada ficha em Pessoas, pela mesma leitura dos Casos: até três achados em texto curto (o que
     * pede atenção primeiro) e, para Sua Empresa, a situação na Receita, certidões e processos. `completar`
     * liga o atalho Completar Ficha quando só o cadastro foi lido e nenhuma consulta está em andamento.
     */
    public function cartoesPessoas(User $user, array $documentos): array
    {
        if ($documentos === []) {
            return [];
        }

        return collect($this->raizes($user, $documentos, detalhe: true))->map(function (array $raiz) {
            $fontes = collect($raiz['fontes'] ?? []);
            $familias = $fontes->groupBy(fn (array $f) => FamiliaEstudio::daFonte($f['chave']) ?? $f['chave']);
            $certidoes = $familias->get('certidoes', collect());
            $processos = $familias->has('processos') ? self::processos($familias['processos']) : false;

            $achados = $this->achadosDoCartao($familias);

            return [
                'achados' => $achados,
                'completar' => ! isset($raiz['andamento']) && ($fontes->isEmpty() || ($achados[0]['texto'] ?? null) === 'Só o Cadastro'),
                'receita' => is_string($raiz['receita'] ?? null) ? $raiz['receita'] : null,
                'certidoes' => $certidoes->isEmpty() ? null : ($certidoes->contains(self::pendente(...)) ? 'Com Pendência' : 'Em Dia'),
                'processos' => match ($processos) {
                    false => null, 0 => 'Nenhum', null => 'Encontrados', default => self::contagem($processos, 'Processo'),
                },
                'atualizada' => $fontes->first()['data'] ?? null,
            ];
        })->all();
    }

    /** Texto curto, sem número inventado: o cartão tem altura fixa e o detalhe fica na ficha. */
    private function achadosDoCartao(SupportCollection $familias): array
    {
        $identidade = ['cadastro_pf', 'cadastro_local', 'renda_presumida'];
        $achados = collect();
        $negativas = 0;
        foreach ($familias as $familia => $fontes) {
            if (in_array($familia, ['localizar', 'credito', 'certidoes', ...$identidade], true)) {
                continue;
            }
            $negativas += $fontes->where('achou', false)->count();
            if ($familia === 'processos') {
                $n = self::processos($fontes);
                if ($n !== 0) {
                    $achados->push(['texto' => $n === null ? 'Processos Encontrados' : self::contagem($n, 'Processo'), 'icone' => 'processo', 'alerta' => false]);
                }

                continue;
            }
            foreach ($fontes->where('achou', true) as $fonte) {
                $chave = $fonte['chave'];
                $n = is_numeric($fonte['total'] ?? null) && $fonte['total'] > 0 ? (int) $fonte['total'] : null;
                $grupo = $familia === 'rural' ? 'rural' : $chave;
                if ($achados->contains('grupo', $grupo)) {
                    continue;
                }
                $achados->push(['grupo' => $grupo, 'chave' => $chave, 'texto' => match (true) {
                    $chave === 'protestos' => self::contagem($n, 'Protesto'),
                    $chave === 'cadastro' => self::contagem($n, 'Sócio', sem: 'Quadro de Sócios'),
                    $chave === 'participacao_societaria' => self::contagem($n, 'Empresa', sem: 'Participação Societária'),
                    $chave === 'pesquisa_previa_bens' => self::contagem($n, 'Imóvel', 'Imóveis', 'Indício de Imóvel'),
                    $familia === 'rural' => self::contagem($n, 'Imóvel Rural', 'Imóveis Rurais'),
                    $chave === 'falencias' => 'Falência',
                    str_contains($chave, 'cadin') => 'No Cadin',
                    $familia === 'dividas' => isset($fonte['valor']) ? self::reais($fonte['valor']).' em Dívida Ativa' : 'Dívida Ativa',
                    default => Str::limit(NomeFonte::de($chave), 30),
                }, 'alerta' => $familia === 'dividas'
                    || (bool) preg_match('/^(ibama|ceis|cnep|cepim|ceaf|cnj_improbidade|trabalho_escravo|mte_|ofac|onu_|icij)/', $chave)]);
            }
        }
        $certidoes = $familias->get('certidoes', collect());
        if ($certidoes->isNotEmpty()) {
            $pendente = $certidoes->contains(self::pendente(...));
            $achados->push(['texto' => $pendente ? 'Certidão com Pendência' : 'Certidões em Dia', 'icone' => 'certificate', 'alerta' => $pendente]);
        }
        $chaves = $familias->collapse()->pluck('chave');
        if ($achados->isEmpty() && $chaves->isNotEmpty() && $chaves->diff(['cadastro', ...$identidade])->isEmpty()) {
            return [['texto' => 'Só o Cadastro', 'chave' => $chaves->first(), 'alerta' => false]];
        }
        if ($negativas && $achados->count() < 3) {
            $achados->push(['texto' => 'Nada Consta em '.$negativas, 'icone' => 'check', 'alerta' => false]);
        }

        return $achados->sortByDesc('alerta')->take(3)->map(fn ($a) => array_diff_key($a, ['grupo' => true]))->values()->all();
    }

    /** 0 quando nada consta e null quando achou sem total. A busca nacional já reúne os tribunais. */
    private static function processos(SupportCollection $fontes): ?int
    {
        $achou = $fontes->where('achou', true);
        if ($achou->isEmpty()) {
            return 0;
        }
        $contadas = $achou->where('chave', 'busca_processual_nacional')->whenEmpty(fn () => $achou);

        return $contadas->every(fn ($f) => is_numeric($f['total'] ?? null)) ? max(1, (int) $contadas->sum('total')) : null;
    }

    private static function pendente(array $certidao): bool
    {
        return $certidao['achou'] && (bool) preg_match('/positiva(?! com efeito)|irregular/iu', (string) $certidao['resumo']);
    }

    /** O total que a fonte informou, curto para caber no cartão: R$ 850, R$ 3,3 mil, R$ 48 mil, R$ 1,4 mi. */
    private static function reais(float $valor): string
    {
        [$n, $escala] = match (true) {
            $valor >= 1e9 => [$valor / 1e9, ' bi'],
            $valor >= 1e6 => [$valor / 1e6, ' mi'],
            $valor >= 1e3 => [$valor / 1e3, ' mil'],
            default => [$valor, ''],
        };
        $texto = number_format($n, $escala !== '' && $n < 10 ? 1 : 0, ',', '.');

        return 'R$ '.preg_replace('/,0$/', '', $texto).$escala;
    }

    private static function contagem(?int $n, string $um, ?string $varios = null, ?string $sem = null): string
    {
        return $n === null ? ($sem ?? $um) : $n.' '.($n === 1 ? $um : ($varios ?? $um.'s'));
    }

    /**
     * A coluna `busca` da leitura das prévias: o primeiro campo de um resultado que casa com o termo, entre
     * endereço, empresa, CNPJ, placa, número de processo e matrícula. Cada forma do termo liga só o que ela
     * pode ser: texto procura endereço e empresa; número procura CNPJ, processo e matrícula; placa, placa.
     * `null` quando o termo não serve a nenhum desses campos.
     *
     * @return array{0: string, 1: list<string>}|null
     */
    private static function buscaNosAchados(string $termo): ?array
    {
        $texto = Str::ascii(mb_strtolower($termo)) ?: mb_strtolower($termo);
        $digitos = preg_replace('/\D/', '', $termo);
        $numerico = $digitos !== '' && preg_match('/^[\d.\/\s-]+$/', $termo) === 1;
        $placa = preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($termo)));
        $condicoes = [];
        if (! $numerico && mb_strlen($texto) >= 3) {
            $condicoes['endereco'] = ['strpos(translate(lower(k.valor), ?, ?), ?) > 0', [...self::ACENTOS, $texto]];
            $condicoes['empresa'] = $condicoes['endereco'];
        }
        if ($numerico && strlen($digitos) >= 8) {
            $condicoes['cnpj'] = ['length(k.digitos) = 14 and strpos(k.digitos, ?) > 0', [$digitos]];
        }
        if ($numerico && strlen($digitos) >= 7) {
            $condicoes['processo'] = ['strpos(k.digitos, ?) > 0', [$digitos]];
        }
        if ($numerico && strlen($digitos) <= 12 && ltrim($digitos, '0') !== '') {
            $condicoes['matricula'] = ["ltrim(k.digitos, '0') = ?", [ltrim($digitos, '0')]];
        }
        if (preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $placa)) {
            $condicoes['placa'] = ["upper(regexp_replace(k.valor, '[^A-Za-z0-9]', '', 'g')) = ?", [$placa]];
        }
        if (! $condicoes) {
            return null;
        }
        $sql = [];
        $valores = [];
        foreach ($condicoes as $campo => [$condicao, $binds]) {
            $sql[] = "(k.campo = '$campo' and $condicao)";
            array_push($valores, ...$binds);
        }
        $chaves = array_merge(...array_values(array_intersect_key(self::CAMPOS_BUSCA, $condicoes)));
        // Percorre só os objetos do resultado (strict $.**) e, neles, só as chaves que o termo pode casar,
        // inclusive valores em lista. O campo `logradouro` monta o endereço com número e cidade.
        $consulta = <<<'SQL'
            (select jsonb_build_object('chave', f.chave, 'campo', k.campo, 'valor', k.valor,
                    'extra', jsonb_strip_nulls(jsonb_build_object('cnpj', o.item->>'cnpj', 'nome', coalesce(o.item->>'razao_social', o.item->>'nome'),
                        'cartorio', o.item->>'cartorio', 'uf', o.item->>'uf', 'modelo', coalesce(o.item->>'marca_modelo', o.item->>'modelo'),
                        'classe', coalesce(o.item->>'classe', o.item->>'classe_processual'))))
                from jsonb_each(case when jsonb_typeof(r.resultado_dados) = 'object' then r.resultado_dados else '{}' end) f(chave, bloco)
                cross join lateral jsonb_path_query(f.bloco, 'strict $.** ? (@.type() == "object")') o(item)
                cross join lateral jsonb_each(o.item) kv(chave, valor)
                cross join lateral jsonb_array_elements(case when jsonb_typeof(kv.valor) = 'array' then kv.valor else jsonb_build_array(kv.valor) end) e(v)
                cross join lateral (select c.campo, c.valor, regexp_replace(c.valor, '\D', '', 'g') digitos from (select case
                        when kv.chave in ('logradouro', 'endereco', 'enderecos')
                            or kv.chave = 'contato' and o.item->>'tipo' ilike 'endere%' then 'endereco'
                        when kv.chave in ('razao_social', 'nome_fantasia') then 'empresa'
                        when kv.chave in ('cnpj', 'cpf_cnpj') then 'cnpj'
                        when kv.chave = 'placa' then 'placa'
                        when kv.chave in ('numero_processo', 'numero_cnj', 'processo') then 'processo'
                        when kv.chave = 'matricula' then 'matricula'
                    end campo, case when kv.chave = 'logradouro' then concat_ws(', ',
                        nullif(concat_ws(' ', o.item->>'tipo_logradouro', e.v #>> '{}'), ''), o.item->>'numero',
                        nullif(concat_ws('/', o.item->>'municipio', o.item->>'uf'), '')) else e.v #>> '{}' end valor) c) k
                where left(f.chave, 1) <> '_' and jsonb_typeof(f.bloco) in ('object', 'array') and kv.chave in (:chaves)
                    and jsonb_typeof(e.v) in ('string', 'number') and (:condicoes)
                limit 1) as busca
            SQL;

        return [strtr($consulta, [':chaves' => "'".implode("', '", $chaves)."'", ':condicoes' => implode(' or ', $sql)]), $valores];
    }

    private function raizes(User $user, array $docs, ?array $busca = null, bool $detalhe = false): array
    {
        $doc = HistoricoPorIdentificador::documentoEstudio();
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
            ->when($busca, fn ($q) => $q->selectRaw(...$busca))
            ->orderByRaw('coalesce(r.consultado_em, r.created_at) desc, r.id desc')->get();
        $raizes = [];
        foreach ($linhas as $linha) {
            $documento = $linha->documento;
            $previas = $this->fichas->previasConsulta($user->id, $linha, paraCasos: true);
            foreach ($previas as $previa) {
                $chave = self::chaveVendida($previa['chave']);
                if (in_array($chave, ['cadastro', 'cadastro_pf'], true)) {
                    $raizes[$documento]['receita'] ??= $previa['bloco']['situacao_cadastral']
                        ?? $previa['bloco']['situacao'] ?? null;
                }
                // Assim como em Nesta Ficha, uma falha posterior não apaga a conclusão.
                $raizes[$documento]['fontes'][$chave] ??= $this->achados->daFonte(
                    $chave, $previa['bloco'], $previa['resumo'], $linha
                );
            }
            if (in_array($linha->lote_status, self::ABERTOS, true)) {
                $raizes[$documento]['andamento'] ??= $this->andamento($linha, $previas);
            }
            // O resultado mais recente que casou com a busca é o que a linha mostra.
            if ($busca && $linha->busca && ! isset($raizes[$documento]['busca'])) {
                $achado = json_decode($linha->busca, true);
                $valor = AchadoEstudio::daBusca($achado);
                $raizes[$documento]['busca'] = $valor ? ['chave' => self::chaveVendida($achado['chave']), 'valor' => $valor] : null;
            }
        }
        // Antes do primeiro resultado o alvo ainda pode existir só no pivot.
        $fila = $this->historico->alvosEmConsultaEstudio($user, $docs)
            ->leftJoin('monitoramento_planos as plano', 'plano.id', 'consulta_lotes.plano_id')
            ->selectRaw('coalesce(consulta_lotes.fontes_selecionadas::jsonb, plano.consultas_incluidas::jsonb) as fontes_selecionadas')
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
            $raiz['fontes'] = $detalhe ? $fontes->all()
                : $fontes->map(fn ($fonte) => array_diff_key($fonte, ['rotulo' => true, 'total' => true, 'valor' => true]))->all();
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
