<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Services\Investigacao\AcervoInvestigativo;
use App\Services\Investigacao\FichaPessoa;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\LogoMiniatura;
use App\Support\Uf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstudioController
{
    public function conta(): int
    {
        $ctx = app(AccountContext::class);
        abort_unless($ctx->isOwner() && $ctx->actor()->is_admin && $ctx->actor()->id === auth()->id() && $ctx->permits('consultas'), 403);

        return $ctx->owner()->id;
    }

    public function index()
    {
        $conta = $this->conta();

        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => response()
            ->view('autenticado.investigacao.estudio', ['conta' => $conta])->header('Cache-Control', 'private, no-store'));
    }

    public function lista(Request $request)
    {
        $u = $this->conta();
        $q = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $lista = DB::table('pessoas as p')->where('p.user_id', $u)
            ->join('pessoa_origens as o', 'o.pessoa_id', '=', 'p.id')
            ->leftJoin('investigacoes as i', 'o.investigacao_id', '=', 'i.id')
            ->when($q !== '', function ($b) use ($q) {
                $b->where(function ($b) use ($q) {
                    foreach (['p.nome', 'o.fonte', 'o.papel', 'i.nome'] as $campo) {
                        $b->orWhere($campo, 'ilike', "%$q%");
                    }
                    $doc = preg_replace('/[.\/\s-]/', '', strtoupper($q));
                    if ($doc !== '') {
                        $b->orWhere('p.documento', 'like', "%$doc%");
                    }
                });
            })
            ->when(in_array($request->tipo, ['PF', 'PJ'], true), fn ($b) => $b->whereRaw('length(p.documento)=?', [$request->tipo === 'PF' ? 11 : 14]))
            ->when($request->tipo === 'rede', fn ($b) => $b->where('o.tipo', 'vinculo'))
            ->groupBy('p.id')->orderByDesc('ultima')->orderByDesc('p.id')
            ->selectRaw('p.id,p.documento,p.nome,max(o.created_at) ultima,count(*) origens,(array_agg(o.papel order by o.id desc))[1] papel,(array_agg(o.fonte order by o.id desc))[1] fonte')
            ->selectSub(DB::table('investigacao_pessoa')->selectRaw('count(*)')->where('user_id', $u)
                ->whereColumn('pessoa_id', 'p.id'), 'casos')
            ->paginate($request->input('modo') === 'seletor' ? 5 : 40);
        $casos = Investigacao::where('user_id', $u)->latest('updated_at')->latest('id')->limit(100)
            ->select(['id', 'nome', 'alvo_tipo', 'alvo_documento', 'alvo_nome', 'alvo_semente', 'updated_at'])
            ->selectSub(DB::table('pessoas')->where('user_id', $u)
                ->whereColumn('documento', 'investigacoes.alvo_documento')->select('nome'), 'nome_ficha')
            ->selectSub(DB::table('pessoas')->where('user_id', $u)
                ->where('investigacoes.alvo_tipo', Investigacao::ALVO_DOCUMENTO)
                ->whereColumn('documento', 'investigacoes.alvo_documento')->select('id'), 'ficha_id')
            ->selectSub(DB::table('investigacao_pessoa')->selectRaw('count(*)')->where('user_id', $u)
                ->whereColumn('investigacao_id', 'investigacoes.id'), 'fichas')
            ->selectSub(DB::table('investigacao_painel')->selectRaw("layout->>'tarefa'")->where('user_id', $u)
                ->whereColumn('investigacao_id', 'investigacoes.id'), 'tarefa')
            ->selectSub(DB::table('investigacao_painel')->selectRaw("layout->>'situacao'")->where('user_id', $u)
                ->whereColumn('investigacao_id', 'investigacoes.id'), 'situacao')
            ->get();

        foreach ($casos as $caso) {
            $tipo = $caso->tipoDaSemente();
            if (in_array($tipo, [Investigacao::ALVO_PLACA, Investigacao::ALVO_TELEFONE], true)) {
                $caso->{$tipo} = $caso->sementeDoAlvo();
            }
        }
        $casos->makeHidden('alvo_semente');

        return response()->json(['pessoas' => $lista->items(), 'paginas' => $lista->lastPage(), 'mais' => $lista->hasMorePages(), 'casos' => $casos])->header('Cache-Control', 'private, no-store');
    }

    /** Vitrine do piloto. A cobrança segue nos executores de Consultas. */
    public function consultas(Request $request, CatalogoFontesAvulsas $catalogo, \App\Services\Relatorios\DescobrirAlvoRelatorio $descoberta)
    {
        $conta = $this->conta();
        $modo = $request->validate(['modo' => 'sometimes|in:lista,atalhos,indice'])['modo'] ?? null;

        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $this->vitrine($conta, $catalogo, $descoberta, $modo));
    }

    private function vitrine(int $conta, CatalogoFontesAvulsas $catalogo, \App\Services\Relatorios\DescobrirAlvoRelatorio $descoberta, ?string $modo)
    {
        $itens = [];
        if ($modo === 'indice') {
            foreach ($catalogo->indiceHistorico(auth()->user(), true) as $chave => $fonte) {
                $itens[] = $fonte + ['marca' => $this->marcaFonte($catalogo, $chave)];
            }

            return response()->json(compact('itens'), options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ->header('Cache-Control', 'private, no-store');
        }

        $nome = $descoberta->opcoes(auth()->user()->accountOwner())['PF'];
        $grupos = $modo === 'atalhos' ? $catalogo->gruposPorChave($conta, [
            'registradores_matricula', 'confirmacao_veicular', 'titular_telefone',
            'busca_cpf_por_nome', 'registradores_certidao',
        ]) : $catalogo->grupos(userId: $conta);
        foreach ($grupos as $grupo) {
            foreach ($grupo['fontes'] as $f) {
                $chave = $f['chave'];
                $ativa = $f['selecionavel'] && \App\Support\FonteSensivel::liberada($chave)
                    && ($chave !== 'busca_cpf_por_nome' || $nome['disponivel']);
                $item = [
                    'chave' => $chave, 'nome' => $f['nome'], 'grupo' => $grupo['label'],
                    'descricao' => $f['descricao'] ?? '', 'marca' => $this->marcaFonte($catalogo, $chave),
                    'cota' => $ativa ? ($f['cota'] ?? $f['cota_cartorio'] ?? null) : null,
                    'cap_gratuito' => $ativa ? ($f['cap_gratuito'] ?? null) : null,
                    'valor' => $f['preco_sob_consulta'] ? null : ($f['preco'] ?? null),
                    'minimo' => (bool) $f['preco_a_partir_de'],
                    'estado' => $ativa ? 'disponivel' : ($f['selecionavel'] ? 'indisponivel' : $f['estado']),
                    'tipos' => $f['tipos_pessoa'] ?: $f['tipos_pessoa_planejados'],
                    'esfera' => $f['esfera_label'], 'requisitos' => $f['requisitos_alvo'] ?? [],
                    'pf' => $f['requisitos_pf'] ?? [],
                    'disponivel' => $ativa, 'preco' => $ativa ? $this->precoVitrine($f) : ($f['selecionavel'] ? 'Restrita' : $f['estado_label']),
                ];
                if ($modo === 'lista') {
                    unset($item['cap_gratuito'], $item['disponivel'], $item['marca']['fundo']);
                    $item = array_filter($item, static fn ($v) => $v !== null && $v !== [] && $v !== false);
                }
                $itens[] = $item;
            }
        }
        if ($modo === 'lista') {
            return response()->json(compact('itens'), options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ->header('Cache-Control', 'private, no-store');
        }
        $propria = auth()->user()->empresaPropria();

        return response()->json([
            'itens' => $itens,
            'referencia' => $propria ? 'cliente:'.$propria->id : null,
            'precoNome' => $nome['preco'] ?? null,
            'cotaNome' => $nome['cota'] ?? null,
            'minimo' => (int) config('advocacia.sensivel.finalidade_min', 10),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Fichas da conta e resultados recentes. Nunca expõe o JSON bruto da consulta. */
    public function fichasConsulta(Request $request, FichaPessoa $fichas, HistoricoPorIdentificador $historico)
    {
        $conta = $this->conta();
        $dados = $request->validate(['q' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1|max:100000', 'tipo' => 'nullable|in:PF,PJ']);
        $busca = trim($dados['q'] ?? '');
        $documento = strtoupper(preg_replace('/[.\s\/-]/', '', $busca));

        $carteira = DB::table('pessoas')->where('user_id', $conta)
            ->selectRaw('documento, nome, created_at as data');
        $clientes = DB::table('clientes')->where('user_id', $conta)->where('is_empresa_propria', false)
            ->selectRaw(Documento::sqlChave('documento')." as documento, coalesce(nullif(razao_social, ''), nome) as nome, updated_at as data");
        $participantes = DB::table('participantes')->where('user_id', $conta)
            ->selectRaw('documento, razao_social as nome, updated_at as data');
        $unicos = DB::query()->fromSub($carteira->unionAll($clientes)->unionAll($participantes), 'a')
            ->whereRaw("documento ~ '^(\\d{11}|[A-Z0-9]{12}\\d{2})$'")
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'ilike', "%$busca%")
                ->when($documento !== '', fn ($b) => $b->orWhere('documento', 'like', "%$documento%"))))
            ->when($dados['tipo'] ?? null, fn ($q, $tipo) => $q->whereRaw('length(documento) = ?', [$tipo === 'PF' ? 11 : 14]))
            ->selectRaw("documento, max(nullif(nome, '')) as nome, max(data) as ultima")
            ->groupBy('documento');
        $lista = DB::query()->fromSub($unicos, 'u')
            ->leftJoinLateral(DB::table('pessoas')->select('id')->where('user_id', $conta)
                ->whereColumn('documento', 'u.documento')->limit(1), 'f')
            ->select('u.documento', 'u.nome', 'f.id')
            ->orderByDesc('u.ultima')->orderBy('u.documento')->paginate(30);
        $docs = collect($lista->items())->pluck('documento');
        $doc = Documento::sqlChave("coalesce(nullif(r.alvo_documento,''), p.documento, c.documento)");
        $resultados = $docs->isEmpty() ? collect() : $this->resultadosVisiveis($request, $historico, $conta)
            ->whereIn(DB::raw($doc), $docs)
            ->selectRaw("$doc as documento_ficha")->orderByDesc('r.id')->limit(100)->get()
            ->groupBy('documento_ficha');

        $pessoas = collect($lista->items())->map(function ($p) use ($resultados, $conta, $fichas) {
            $resumos = $resultados->get($p->documento, collect())
                ->flatMap(fn ($r) => $fichas->previasConsulta($conta, $r))->unique('chave')->values();

            return ['id' => $p->id, 'nome' => $p->nome, 'documento' => $p->documento, 'historico' => $resumos];
        });

        return response()->json(['pessoas' => $pessoas, 'paginas' => $lista->lastPage(), 'mais' => $lista->hasMorePages()])->header('Cache-Control', 'private, no-store');
    }

    /** Uma entrada por fonte e execução, sem depender da página atual de fichas. */
    public function historicoConsultas(Request $request, FichaPessoa $fichas, HistoricoPorIdentificador $historico, CatalogoFontesAvulsas $catalogo)
    {
        $conta = $this->conta();
        $dados = $request->validate([
            'q' => 'nullable|string|max:120',
            'fontes' => 'array|max:500',
            'fontes.*' => 'string|max:120',
            'dias' => 'nullable|integer|in:0,1,7,30,90',
            'comprovantes' => 'boolean',
            'indice' => 'boolean',
            'page' => 'integer|min:1|max:100000',
        ]);
        $busca = trim($dados['q'] ?? '');
        $dias = (int) ($dados['dias'] ?? 0);
        $comprovantes = $request->boolean('comprovantes');
        // A busca na interface inclui os nomes amigáveis e as marcas do catálogo.
        // Só as chaves conhecidas da conta podem compor a busca ou a resposta.
        $indice = $request->boolean('indice');
        $permitidas = \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $catalogo->indiceHistorico($request->user(), false));
        $fontes = $busca === '' ? [] : array_values(array_intersect($dados['fontes'] ?? [], array_keys($permitidas)));
        $doc = Documento::sqlChave("coalesce(nullif(r.alvo_documento,''), p.documento, c.documento, r.resultado_dados->'_alvo_contexto'->>'documento')");
        $docParticipante = Documento::sqlChave('p.documento');
        $docCliente = Documento::sqlChave('c.documento');
        $nome = "coalesce(nullif(f.nome,''),
            case when $docParticipante = $doc then nullif(p.razao_social,'') end,
            case when $docCliente = $doc then coalesce(nullif(c.razao_social,''), nullif(c.nome,'')) end,
            r.resultado_dados->'_alvo_contexto'->>'nome')";
        $data = 'coalesce(r.consultado_em, r.created_at)';
        $query = $this->resultadosVisiveis($request, $historico, $conta)
            ->leftJoinLateral(DB::table('pessoas')->select('id', 'nome')->where('user_id', $conta)
                ->whereRaw("documento = $doc")->limit(1), 'f')
            ->selectRaw("f.id as ficha_id, $doc as documento_ficha, $nome as nome_ficha")
            ->when($dias, fn ($q) => $q->whereRaw("$data >= ?", [now('America/Sao_Paulo')->startOfDay()->subDays($dias - 1)->utc()]))
            ->when($comprovantes, fn ($q) => $q->whereRaw("(jsonb_path_exists(r.resultado_dados, '$.*.comprovante') or jsonb_path_exists(r.resultado_dados, '$.*.comprovante_arquivo'))"));
        if ($busca !== '') {
            $termo = '%'.addcslashes($busca, '\\%_').'%';
            $identificador = strtoupper(preg_replace('/[.\s\/-]/', '', $busca));
            $expressao = "$nome ilike ?";
            $params = [$termo];
            if (preg_match('/^(?:[0-9]{1,14}|[A-Z0-9]{12}[0-9]{2})$/', $identificador)) {
                $expressao .= " or $doc like ?";
                $params[] = '%'.$identificador.'%';
            }
            $query->selectRaw("case when ($expressao) then 1 else 0 end as por_ficha", $params)
                ->where(function ($q) use ($expressao, $params, $fontes) {
                    $q->whereRaw($expressao, $params);
                    if ($fontes) {
                        $q->orWhereRaw('jsonb_exists_any(r.resultado_dados, array(select jsonb_array_elements_text(?::jsonb)))', [json_encode($fontes)]);
                    }
                });
        }
        $pagina = $query->orderByRaw("$data desc nulls last, r.id desc")->paginate(25);
        $itens = [];
        foreach ($pagina as $r) {
            $resultados = collect($fichas->previasConsulta($conta, $r))
                ->filter(fn ($item) => isset($permitidas[$item['chave']]));
            $visiveis = $resultados
                ->when($comprovantes, fn ($items) => $items->filter(fn ($item) => $item['comprovante']))
                ->when($busca !== '' && ! $r->por_ficha, fn ($items) => $items->whereIn('chave', $fontes));
            if ($visiveis->isEmpty()) {
                continue;
            }
            $itens[] = [
                'id' => $r->id,
                'lote' => $r->consulta_lote_id,
                'pedido' => route('app.consulta.lote.show', ['id' => $r->consulta_lote_id]),
                'data' => ($r->consultado_em ?? $r->created_at)?->toIso8601String(),
                'ficha' => $r->ficha_id,
                'nome' => $r->nome_ficha,
                'documento' => $r->documento_ficha,
                'total' => $resultados->count(),
                'fontes' => $visiveis->values(),
            ];
        }

        $resposta = ['itens' => $itens, 'paginas' => $pagina->lastPage(), 'mais' => $pagina->hasMorePages()];
        if ($indice) {
            $resposta['indice'] = [];
            foreach (collect($itens)->pluck('fontes')->collapse()->pluck('chave')->unique() as $chave) {
                $resposta['indice'][] = [
                    'chave' => $chave, 'nome' => \App\Support\NomeFonte::de($chave),
                    'marca' => $this->marcaFonte($catalogo, $chave),
                ];
            }
        }

        return response()->json($resposta)->header('Cache-Control', 'private, no-store');
    }

    private function resultadosVisiveis(Request $request, HistoricoPorIdentificador $historico, int $conta)
    {
        return ConsultaResultado::query()->from('consulta_resultados as r')
            ->select(['r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em', 'r.created_at'])
            ->selectRaw(FichaPessoa::PREVIAS_ESTUDIO)
            // Uma chave primária por resultado. Evita varrer a carteira para cada linha quando
            // o PostgreSQL subestima o número de lotes da conta. O escopo abaixo é obrigatório.
            ->leftJoinLateral(DB::table('participantes')->select('user_id', 'documento', 'razao_social')
                ->whereColumn('id', 'r.participante_id')->limit(1), 'p')
            ->leftJoinLateral(DB::table('clientes')->select('user_id', 'documento', 'razao_social', 'nome')
                ->whereColumn('id', 'r.cliente_id')->limit(1), 'c')
            ->whereIn('r.consulta_lote_id', $historico->lotesVisiveis($request->user()))
            ->where(fn ($q) => $q->whereNull('r.participante_id')->orWhere('p.user_id', $conta))
            ->where(fn ($q) => $q->whereNull('r.cliente_id')->orWhere('c.user_id', $conta))
            ->where('r.status', 'sucesso');
    }

    public function emolumentos()
    {
        $this->conta();
        $dados = collect(EmolumentosOnr::ufs())->map(fn ($uf, $sigla) => [
            'previa' => config("rpa.onr.cobertura_por_uf.$sigla.valor"),
            'medido_em' => $uf['medido_em'],
            'municipios' => $uf['municipios'],
        ]);

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    public function sincronizar(Request $request, AcervoInvestigativo $acervo)
    {
        $conta = $this->conta();
        $inicio = $request->validate(['apos' => 'required|integer|min:0'])['apos'];

        return DB::transaction(function () use ($conta, $inicio, $acervo) {
            $lotes = DB::table('consulta_resultados as r')
                ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
                ->leftJoin('participantes as p', 'r.participante_id', '=', 'p.id')
                ->leftJoin('clientes as c', 'r.cliente_id', '=', 'c.id')
                ->where('l.user_id', $conta)->where('r.status', 'sucesso')->where('r.id', '>', $inicio)
                ->where(fn ($q) => $q->whereNull('r.participante_id')->orWhere('p.user_id', $conta))
                ->where(fn ($q) => $q->whereNull('r.cliente_id')->orWhere('c.user_id', $conta))
                ->orderBy('r.id')->limit(100)
                ->selectRaw("r.id, r.consulta_lote_id, coalesce(nullif(r.alvo_documento,''),p.documento,c.documento) documento,
                 p.documento participante_doc,c.documento cliente_doc,p.razao_social participante_nome,coalesce(nullif(c.razao_social,''),c.nome) cliente_nome,
                 r.resultado_dados #>> '{_alvo_contexto,documento}' contexto_doc, r.resultado_dados #>> '{_alvo_contexto,nome}' contexto_nome,
                 r.resultado_dados->>'razao_social' razao_social,
                 r.resultado_dados #>> '{cadastro_pf,cpf}' cadastro_doc,
                 coalesce(nullif(r.resultado_dados #>> '{cadastro_pf,nome_civil}',''),r.resultado_dados #>> '{cadastro_pf,nome}') cadastro_nome,
                 r.resultado_dados #>> '{investigativa_cpf,nome}' investigativa_nome,
                 r.resultado_dados #>> '{titular_telefone,titular_nome}' titular_nome,
                 r.resultado_dados #>> '{confirmacao_veicular,proprietario_documento}' proprietario,
                 r.resultado_dados #>> '{confirmacao_veicular,proprietario_nome}' proprietario_nome,
                 r.resultado_dados #>> '{confirmacao_veicular,possuidor_documento}' possuidor,
                 r.resultado_dados #>> '{confirmacao_veicular,possuidor_nome}' possuidor_nome,
                 r.resultado_dados->'investigativa_cpf'->'parentes' parentes, r.resultado_dados->'titular_telefone'->>'titular_documento' titular")->get();
            foreach ($lotes as $r) {
                $doc = Documento::normalizar($r->documento ?: $r->contexto_doc);
                $id = null;
                if (Documento::valido($doc)) {
                    $nomes = [
                        Documento::normalizar($r->participante_doc) === $doc ? $r->participante_nome : null,
                        Documento::normalizar($r->cliente_doc) === $doc ? $r->cliente_nome : null,
                        Documento::normalizar($r->cadastro_doc) === $doc ? $r->cadastro_nome : null,
                        Documento::ehCpf($doc) ? $r->investigativa_nome : $r->razao_social,
                        Documento::normalizar($r->contexto_doc) === $doc ? $r->contexto_nome : null,
                    ];
                    $nome = collect($nomes)->first(fn ($n) => trim((string) $n) !== '' && Documento::normalizar($n) !== $doc);
                    $id = $acervo->registrar($conta, $doc, $nome, 'resultado', (string) $r->id, 'Consulta '.$r->consulta_lote_id, 'Consultado');
                }
                foreach ([
                    [$r->titular, $r->titular_nome, 'titular_telefone', 'Titular indicado'],
                    [$r->proprietario, $r->proprietario_nome, 'confirmacao_veicular', 'Proprietário'],
                    [$r->possuidor, $r->possuidor_nome, 'confirmacao_veicular', 'Possuidor'],
                ] as [$documento, $nome, $fonte, $papel]) {
                    if (Documento::valido($documento)) {
                        $acervo->registrar($conta, $documento, $nome, 'vinculo', (string) $r->id, $fonte, $papel, null, $id);
                    }
                }
                if (! $id) {
                    continue;
                }
                foreach ((array) json_decode($r->parentes ?? '[]', true) as $item) {
                    $cpf = $item['cpf'] ?? null;
                    if (is_string($cpf) && Documento::ehCpf($cpf) && Documento::valido($cpf)) {
                        $acervo->registrar($conta, $cpf, is_string($item['nome'] ?? null) ? $item['nome'] : null, 'vinculo', (string) $r->id, 'investigativa_cpf', 'Possível parente', null, $id);
                    }
                }
            }

            return response()->json(['apos' => $lotes->last()?->id ?? $inicio, 'mais' => $lotes->count() === 100]);
        });
    }

    private function documento(string $valor): string
    {
        $doc = strtoupper(preg_replace('/[.\/\s-]/', '', $valor));
        if (! Documento::valido($doc) || Documento::normalizar($doc) !== $doc) {
            throw ValidationException::withMessages(['documento' => 'Confira o CPF ou CNPJ completo.']);
        }

        return $doc;
    }

    public function cadastrarPessoa(Request $request, AcervoInvestigativo $acervo)
    {
        $conta = $this->conta();
        $dados = $request->validate(['documento' => 'required|string|max:20', 'nome' => 'nullable|string|max:120']);
        $doc = $this->documento($dados['documento']);
        $ficha = DB::transaction(function () use ($conta, $doc, $dados, $acervo) {
            // Dois envios simultâneos devem abrir a mesma ficha e registrar apenas a primeira origem.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["estudio:$conta:pessoa:$doc"]);
            $id = DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $doc])->value('id');
            if ($id !== null) {
                return ['id' => $id, 'criada' => false];
            }

            $id = $acervo->registrar($conta, $doc, $dados['nome'] ?? null, 'manual', 'cadastro', 'Cadastro manual',
                Documento::ehCpf($doc) ? 'Pessoa física' : 'Pessoa jurídica');

            return ['id' => $id, 'criada' => true];
        });

        return response()->json($ficha, $ficha['criada'] ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    public function novo(Request $request, AcervoInvestigativo $acervo)
    {
        $u = $this->conta();
        $dados = $request->validate(['documento' => 'required|string|max:20', 'nome' => 'nullable|string|max:120', 'tarefa' => 'nullable|string|max:140', 'finalidade' => 'nullable|string|max:2000']);
        $doc = $this->documento($dados['documento']);
        $motivo = trim($dados['finalidade'] ?? '');
        $nome = trim($dados['nome'] ?? '');
        $id = DB::transaction(function () use ($u, $doc, $motivo, $nome, $dados) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["estudio:$u"]);
            $anterior = Investigacao::where(['user_id' => $u, 'alvo_tipo' => 'documento', 'alvo_documento' => $doc])->latest('id')->first();
            if ($anterior && $nome === '') {
                return $anterior->id;
            }
            if (Investigacao::where('user_id', $u)->count() >= 100) {
                throw ValidationException::withMessages(['nome' => 'Limite de 100 casos. Retome um caso existente.']);
            }
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);
            if (strlen($doc) === 11 && mb_strlen($motivo) < $min) {
                throw ValidationException::withMessages(['finalidade' => "Descreva a finalidade em pelo menos $min caracteres."]);
            }

            $novo = Investigacao::create(['user_id' => $u, 'nome' => $nome ?: Documento::formatar($doc), 'alvo_tipo' => 'documento', 'alvo_documento' => $doc, 'finalidade_lgpd' => $motivo ?: null])->id;
            if (! empty($dados['tarefa'])) {
                DB::table('investigacao_painel')->insert([
                    'user_id' => $u, 'investigacao_id' => $novo,
                    'layout' => json_encode(['tarefa' => $dados['tarefa']], JSON_THROW_ON_ERROR),
                ]);
            }

            return $novo;
        });

        return $this->caso($acervo, $id);
    }

    public function caso(AcervoInvestigativo $acervo, int $id)
    {
        $u = $this->conta();
        $caso = $acervo->abrir($u, $id);
        $caso['fichas'] = DB::table('investigacao_pessoa as ip')
            ->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
            ->where(['ip.user_id' => $u, 'ip.investigacao_id' => $id, 'p.user_id' => $u])
            ->orderByDesc('ip.raiz')->orderByDesc('ip.created_at')->orderBy('p.id')
            ->get(['p.id', 'p.nome', 'p.documento', 'ip.raiz']);

        return response()->json($caso)->header('Cache-Control', 'private, no-store');
    }

    // Uma ficha incluída no caderno não é evidência de vínculo no grafo.
    public function adicionar(Request $request, AcervoInvestigativo $acervo, int $id)
    {
        $u = $this->conta();
        $dados = $request->validate(['pessoa' => 'required|integer']);
        DB::transaction(function () use ($acervo, $u, $id, $dados) {
            $caso = Investigacao::where('user_id', $u)->lockForUpdate()->findOrFail($id);
            $p = DB::table('pessoas')->where(['user_id' => $u, 'id' => $dados['pessoa']])->firstOrFail();
            $chave = ['user_id' => $u, 'investigacao_id' => $id, 'pessoa_id' => $p->id];
            if (DB::table('investigacao_pessoa')->insertOrIgnore($chave)) {
                $acervo->registrar($u, $p->documento, null, 'caso', (string) $id, 'Caderno', 'Incluída manualmente', $id);
                $caso->touch();
            }
        });

        return $this->caso($acervo, $id);
    }

    public function perfil(int $id, AcervoInvestigativo $acervo, CatalogoFontesAvulsas $catalogo)
    {
        $u = $this->conta();
        $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail();
        $dados = $acervo->perfil($u, $pessoa);
        $dados['locais'] = $this->locaisCnd($dados['rede'], $pessoa->documento, $u);
        $dados['marcas'] = collect($dados['rede']['arestas'])
            ->flatMap(fn ($aresta) => array_merge([$aresta['fonte'] ?? $aresta['origem'] ?? null], $aresta['fontes'] ?? []))
            ->filter(fn ($chave) => is_string($chave) && preg_match('/^[a-z0-9_]+$/D', $chave))
            ->unique()->mapWithKeys(fn ($chave) => [$chave => $this->marcaFonte($catalogo, $chave)]);

        return response()->json($dados + ['estado' => json_decode($pessoa->perfil), 'revisao' => $pessoa->perfil_revisao])->header('Cache-Control', 'private, no-store');
    }

    private function locaisCnd(array $rede, string $documento, int $conta): array
    {
        $locais = [];
        $nos = collect($rede['nos'])->keyBy('id');
        foreach ($rede['arestas'] as $aresta) {
            if ($aresta['de'] !== $rede['raiz'] && $aresta['para'] !== $rede['raiz']) {
                continue;
            }
            $no = $nos->get($aresta['de'] === $rede['raiz'] ? $aresta['para'] : $aresta['de']);
            if (($no['tipo_informacao'] ?? '') !== 'localizacao' || ! Uf::valida($no['uf'] ?? null)) {
                continue;
            }
            $uf = Uf::normalizar($no['uf']);
            $municipio = trim((string) ($no['cidade'] ?? ''));
            $alvo = ['documento' => $documento, 'user_id' => $conta, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ', 'uf' => $uf];
            if (! array_key_exists($uf, $locais)) {
                $fonte = app(CaminhoDiretoResolver::class)->efetiva(app(CndEstadualFonte::class), $alvo);
                $locais[$uf] = $fonte->aplicavelPara($alvo) ? ['chave' => 'cnd_estadual', 'uf' => $uf] : null;
            }
            $id = $uf.'/'.mb_strtolower($municipio);
            if ($municipio !== '' && ! array_key_exists($id, $locais)) {
                $locais[$id] = app(CndMunicipalFonte::class)->aplicavelPara($alvo + ['municipio' => $municipio])
                    ? ['chave' => 'cnd_municipal', 'uf' => $uf, 'municipio' => $municipio] : null;
            }
        }

        return array_values(array_filter($locais));
    }

    public function salvarPerfil(int $id, Request $request)
    {
        $u = $this->conta();
        $dados = $request->validate(['revisao' => 'required|integer|min:0', 'nota' => 'nullable|string|max:10000',
            'desfazer' => 'sometimes|boolean', 'tentativa' => 'nullable|string|max:255', 'marcas' => 'present|array|max:500', 'marcas.*' => 'string|in:confirmado,descartado,sem_resposta']);
        $q = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id]);
        $pessoa = $q->firstOrFail(['perfil']);
        $anterior = json_decode($pessoa->perfil ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $tentativas = $anterior['tentativas'] ?? [];
        $marcas = $anterior['marcas'] ?? [];
        if ($dados['desfazer'] ?? false) {
            $ultima = array_shift($tentativas);
            abort_unless($ultima, 422);
            if ($ultima['antes'] === null) {
                unset($marcas[$ultima['contato']]);
            } else {
                $marcas[$ultima['contato']] = $ultima['antes'];
            }
            abort_unless($marcas == $dados['marcas'], 422);
        }
        foreach (array_keys($dados['marcas'] + $marcas) as $contato) {
            $antes = $marcas[$contato] ?? null;
            $depois = $dados['marcas'][$contato] ?? null;
            if ($antes !== $depois || ($dados['tentativa'] ?? null) === (string) $contato) {
                array_unshift($tentativas, ['contato' => (string) $contato, 'antes' => $antes, 'estado' => $depois, 'em' => now()->toISOString()]);
            }
        }
        $tentativas = array_slice($tentativas, 0, 50);
        $perfil = json_encode(['nota' => $dados['nota'] ?? '', 'marcas' => $dados['marcas'], 'tentativas' => $tentativas], JSON_THROW_ON_ERROR);
        abort_if(strlen($perfil) > 150000, 422);
        $revisao = $dados['revisao'] + 1;
        abort_unless($q->where('perfil_revisao', $dados['revisao'])->update(['perfil' => $perfil, 'perfil_revisao' => $revisao]), 409, 'Perfil alterado em outra janela. Reabra a ficha antes de editar.');

        return response()->json(compact('revisao', 'tentativas'))->header('Cache-Control', 'private, no-store');
    }

    public function ficha(int $id, FichaPessoa $fichas, CatalogoFontesAvulsas $catalogo)
    {
        $u = $this->conta();
        $p = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail(['id', 'nome', 'documento']);
        $origens = DB::table('pessoa_origens as o')->leftJoin('investigacoes as i', 'o.investigacao_id', '=', 'i.id')
            ->leftJoin('consulta_resultados as r', function ($join) {
                $join->on(DB::raw('r.id::text'), '=', 'o.referencia')->whereNull('o.investigacao_id');
            })->leftJoin('consulta_lotes as l', fn ($join) => $join->on('l.id', '=', 'r.consulta_lote_id')->where('l.user_id', $u))
            ->leftJoin('pessoas as p', 'o.partida', '=', 'p.id')->where(['o.user_id' => $u, 'o.pessoa_id' => $id])->latest('o.id')
            ->get(['l.id as lote', 'o.fonte', 'o.tipo', 'o.papel', 'o.created_at', 'i.nome', 'o.investigacao_id', 'p.nome as partida', 'p.documento as partida_doc']);
        $f = $fichas->paraDocumento($u, $p->documento, comIndicadores: true);
        $dados = ['resumo' => $f['resumo'], 'renda' => ($f['renda']['estado'] === 'Consultado' ? ($f['renda']['dados']['renda_presumida'] ?? null) : null), 'situacao' => $f['cpf']['situacao'],
            'obito' => $f['obitos'] !== [] ? 'Óbito registrado' : (($f['cpf']['dados']['consta_obito'] ?? null) === false ? 'Sem registro de óbito' : null),
            'identidade' => strlen($p->documento) === 11 ? $f['campos_estudio']
                : collect($f['identidade'])->pluck('itens')->collapse()->uniqueStrict()->values(),
            'historico' => collect($f['historico'])->map(fn ($h) => array_intersect_key($h, array_flip(['chave', 'origem', 'estado', 'resultado_rotulo', 'indicador', 'consultado_em', 'detalhes_url', 'comprovante_url', 'comprovante_estado'])))];

        $marcas = collect($dados['historico'])->pluck('chave')->merge($origens->pluck('fonte'))
            ->filter(fn ($chave) => is_string($chave) && preg_match('/^[a-z0-9_]+$/D', $chave))
            ->unique()->mapWithKeys(fn ($chave) => [$chave => $this->marcaFonte($catalogo, $chave)]);

        return response()->json(compact('p', 'origens', 'dados', 'marcas'))->header('Cache-Control', 'private, no-store');
    }

    public function marcaFonte(CatalogoFontesAvulsas $catalogo, string $chave): array
    {
        if ($chave === 'cadastro_quod') {
            return ['nome' => 'Quod', 'logo' => '/images/orgaos/quod-estudio.png', 'fundo' => '#ffffff'];
        }

        return $this->marca($catalogo->marcaOrgao($chave === 'cadastro_local' ? 'cadastro' : $chave));
    }

    private function marca(array $marca): array
    {
        $logo = LogoMiniatura::caminho($marca['logo'] ?? null);

        return ['nome' => $marca['nome'] ?? null, 'logo' => $logo ? '/'.ltrim($logo, '/') : null, 'fundo' => $marca['logo_fundo'] ?? null];
    }

    private function precoVitrine(array $fonte): string
    {
        $cota = $fonte['cota'] ?? $fonte['cota_cartorio'] ?? null;
        if ($cota !== null) {
            return $cota['rotulo'];
        }
        if ($fonte['preco_sob_consulta'] || ! isset($fonte['preco'])) {
            return 'Sob consulta';
        }
        if (! empty($fonte['preco_previsto'])) {
            return $fonte['preco_previsto'];
        }
        $valor = 'R$ '.number_format($fonte['preco'], 2, ',', '.');
        if ($fonte['preco_a_partir_de']) {
            return 'A partir de '.$valor;
        }

        if ($cap = $fonte['cap_gratuito'] ?? null) {
            return $cap['usados'].'/'.$cap['limite'].' gratuitas usadas'.($cap['restantes'] <= 0 ? ' · limite atingido' : '');
        }
        if ($fonte['preco'] <= 0) {
            return ($fonte['incluso_no_plano'] ?? false) ? 'Incluso no plano' : 'Grátis';
        }

        return $valor;
    }

    public function catalogo(int $id, CatalogoFontesAvulsas $catalogo)
    {
        $u = $this->conta();
        $doc = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail()->documento;
        $itens = [];
        foreach ($catalogo->grupos(strlen($doc) === 11 ? 'PF' : 'PJ', $u) as $grupo) {
            foreach ($grupo['fontes'] as $f) {
                if (! $f['selecionavel']) {
                    continue;
                }
                $itens[] = ['nome' => $f['nome'], 'preco_label' => $this->precoVitrine($f), 'grupo' => $grupo['label'], 'chave' => $f['chave'],
                    'cota' => $f['cota'] ?? $f['cota_cartorio'] ?? null,
                    'marca' => $this->marcaFonte($catalogo, $f['chave']),
                    'esfera' => $f['esfera_label'], 'url' => '/app/consultas?'.http_build_query(['documento' => $doc, 'fonte' => $f['chave']])];
            }
        }

        return response()->json($itens)->header('Cache-Control', 'private, no-store');
    }

    public function vinculo(Request $request, AcervoInvestigativo $acervo, int $id)
    {
        $dados = $request->validate(['de' => 'required|integer', 'para' => 'required|integer|different:de', 'rotulo' => 'required|string|min:2|max:120']);
        $acervo->vincular($this->conta(), $id, $dados);

        return $this->caso($acervo, $id);
    }

    public function salvar(Request $request, int $id)
    {
        $u = $this->conta();
        $dados = $request->validate(['revisao' => 'required|integer|min:0', 'layout' => 'required|array:nota,posicoes,marcas,tarefa,situacao', 'layout.tarefa' => 'nullable|string|max:140', 'layout.situacao' => 'sometimes|in:revisar,andamento,concluido', 'layout.nota' => 'nullable|string|max:10000', 'layout.posicoes' => 'array|max:500', 'layout.posicoes.*' => 'array:x,y', 'layout.posicoes.*.x' => 'required|numeric|between:-30000,30000', 'layout.posicoes.*.y' => 'required|numeric|between:-30000,30000', 'layout.marcas' => 'array|max:500', 'layout.marcas.*' => 'in:confirmado,descartado']);
        $query = DB::table('investigacao_painel')->where(['user_id' => $u, 'investigacao_id' => $id]);
        abort_unless($query->exists(), 404);
        $layout = json_encode($dados['layout'], JSON_THROW_ON_ERROR);
        abort_if(strlen($layout) > 100000, 422);
        abort_unless($query->where('revisao', $dados['revisao'])->update(['layout' => $layout, 'revisao' => $dados['revisao'] + 1]), 409, 'Este caso mudou em outra janela. Reabra antes de editar.');

        Investigacao::where('user_id', $u)->whereKey($id)->update(['updated_at' => now()]);

        return response()->json(['revisao' => $dados['revisao'] + 1]);
    }
}
