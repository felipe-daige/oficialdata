<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\Investigacao;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Consultas\Contracts\FonteDaTelaPropria;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Services\Investigacao\AcervoInvestigativo;
use App\Services\Investigacao\AlvosSemDocumento;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Services\Investigacao\FichaPessoa;
use App\Services\Investigacao\FontesInvestigacaoCompleta;
use App\Services\Investigacao\ImovelEstudio;
use App\Services\Investigacao\LeituraDaFicha;
use App\Services\Investigacao\LeituraDoCaso;
use App\Services\Investigacao\LigadosDaPessoa;
use App\Services\Investigacao\ListaCasosEstudio;
use App\Services\Investigacao\LoteEstudio;
use App\Services\Investigacao\PontePessoaEstudio;
use App\Services\Investigacao\ResolverAlvoPorSemente;
use App\Services\Investigacao\ResultadoPorPessoa;
use App\Services\Investigacao\SincronizarAcervo;
use App\Services\Monitoramento\MonitoramentoEstudio;
use App\Services\Rfb\NomeCanonico;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\Consultas\ContadorCota;
use App\Support\Consultas\EscopoUfFonte;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\FontesRetiradas;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Consultas\MarcaCnd;
use App\Support\Documento;
use App\Support\FonteSensivel;
use App\Support\Kyc\ComposicaoKycEmpresa;
use App\Support\Kyc\PrecoKyc;
use App\Support\LogoMiniatura;
use App\Support\Mapas\PreviaLocalizacao;
use App\Support\Pdf\Ficha;
use App\Support\RegistroImoveisApresentacao;
use App\Support\TrilhaConta;
use App\Support\Uf;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EstudioController
{
    private ?CatalogoFontesAvulsas $catalogoDoMotivo = null;

    /** A fonte que a gaveta de cada atalho marca primeiro dá o consumo do atalho. */
    private const FONTES_DOS_ATALHOS = [
        'localizar' => 'cadastro_quod', 'bens' => 'pesquisa_previa_bens', 'dividas' => 'protestos',
        'vinculos' => 'participacao_societaria', 'certidoes' => 'cnd_federal', 'rural' => 'sigef_parcelas',
        'previa' => 'pesquisa_previa_bens', 'matricula' => 'registradores_matricula',
    ];

    /**
     * As fontes que cada atalho abre de fato: dão os logos dos órgãos no cartão (até 3, sem repetir).
     * Localizar só consulta bureau e fica com o ícone; a Checagem segue a composição do KYC.
     */
    private const ORGAOS_DOS_ATALHOS = [
        'localizar' => ['cadastro_quod', 'investigativa_cpf'],
        'bens' => ['pesquisa_previa_bens', 'participacao_societaria'],
        'dividas' => ['protestos', 'pgfn_devedores'],
        'vinculos' => ['participacao_societaria', 'cadastro'],
        'processos' => ['datajud_historico', 'tjsp_eproc_primeiro_grau', 'trt_processos'],
        'certidoes' => ['cnd_federal', 'cndt', 'certidao_trf'],
        'rural' => ['sigef_parcelas', 'car_imovel', 'sncr_ccir'],
        'previa' => ['pesquisa_previa_bens'],
        'matricula' => ['registradores_matricula'],
    ];

    public function conta(): int
    {
        abort_unless(self::liberado(), 403);

        return app(AccountContext::class)->owner()->id;
    }

    /** Quem abre o Estúdio. A página antiga do lote pergunta aqui antes de mandar para a gaveta. */
    public static function liberado(): bool
    {
        $ctx = app(AccountContext::class);

        return $ctx->isOwner() && (bool) $ctx->actor()?->podeAcessarEstudio() && $ctx->actor()->id === auth()->id() && $ctx->permits('consultas');
    }

    /**
     * Membros da conta dona, o titular primeiro: `[user_id => nome]`. Com um só membro, o
     * Responsável não aparece em lugar nenhum. Nunca lê fora de `AccountContext::account()`.
     */
    private function membros(): array
    {
        return AccountMember::query()->where('account_members.account_id', app(AccountContext::class)->account()->id)
            ->join('users as u', 'u.id', 'account_members.user_id')
            ->orderByRaw('account_members.papel = ? desc', [AccountMember::PAPEL_OWNER])->orderBy('account_members.id')
            ->selectRaw("u.id, coalesce(nullif(trim(concat_ws(' ', u.name, u.sobrenome)), ''), u.email) nome")
            ->pluck('nome', 'id')->all();
    }

    public function index()
    {
        $conta = $this->conta();

        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => response()
            ->view('autenticado.investigacao.estudio', ['conta' => $conta])->header('Cache-Control', 'private, no-store'));
    }

    /** O Início: o consumo de cada atalho, os casos para retomar e o que mudou. Leitura pura, sem cobrança. */
    public function inicio(Request $request, CatalogoFontesAvulsas $catalogo, MonitoramentoEstudio $monitoramento)
    {
        $u = $this->conta();
        // A mesma leitura da lista de Casos, pela atividade mais recente.
        $request->merge(['modo' => 'casos', 'page' => 1, 'ordem' => 'recentes']);
        $casos = collect($this->listarCasos($request, $u)['casos'])->map(fn (Investigacao $caso) => [
            ...$caso->only(['id', 'nome', 'alvo_tipo', 'alvo_documento', 'alvo_nome', 'nome_ficha', 'placa', 'telefone', 'ficha_id', 'situacao']),
            'estado' => match ($caso->situacao) {
                'novidade' => 'Resultado Novo',
                'consultando' => ($caso->andamento['total'] ?? 0) > 0
                    ? "Consultando {$caso->andamento['feitas']} de {$caso->andamento['total']}" : 'Consultando',
                'parado' => "Parado Há {$caso->dias_parado} Dias",
                'concluido' => 'Concluído',
                default => 'Em Andamento',
            },
        ]);

        return response()->json([
            'casos' => $casos->take(3)->values(),
            'voltar' => $casos->where('situacao', '!=', 'concluido')->take(3)->values(),
            'mudancas' => $monitoramento->naoVistas($u, 3),
            'atalhos' => $this->consumoDosAtalhos($catalogo, $u),
            'logos' => $this->logosDosAtalhos($catalogo),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function consumoDosAtalhos(CatalogoFontesAvulsas $catalogo, int $conta): array
    {
        $consumo = fn (array $f) => [
            'valor' => $f['preco_sob_consulta'] ? null : ($f['preco'] ?? null),
            'minimo' => (bool) $f['preco_a_partir_de'], 'cota' => $f['cota'] ?? $f['cota_cartorio'] ?? null,
        ];
        $fontes = [];
        foreach ($catalogo->gruposPorChave($conta, array_values(array_unique(self::FONTES_DOS_ATALHOS))) as $grupo) {
            foreach ($grupo['fontes'] as $f) {
                if ($f['estado'] === 'restrita') {
                    $fontes[$f['chave']] = $this->camposRestricao($f);
                } elseif ($f['motivo_manutencao'] === ExigeDeposito::MOTIVO) {
                    $fontes[$f['chave']] = ['estado' => 'deposito'];
                } elseif ($f['selecionavel']) {
                    $fontes[$f['chave']] = $consumo($f);
                }
            }
        }
        $atalhos = array_map(fn (string $chave) => $fontes[$chave] ?? null, self::FONTES_DOS_ATALHOS);
        $ator = auth()->user();
        $dono = $ator->accountOwner();
        $busca = app(FontesInvestigacaoCompleta::class)->ofertaBuscaNacional($dono);
        $atalhos['processos'] = $busca === null ? null : (($busca['estado'] ?? null) === 'restrita'
            ? $busca + ['nome' => $busca['titulo']]
            : $consumo($busca + ['preco_sob_consulta' => false, 'preco_a_partir_de' => false]));
        $atalhos['checagem'] = FonteSensivel::restrita(FonteSensivel::CHECAGEM_EMPRESA)
            ? FonteSensivel::ofertaRestrita('KYC e KYB') + ['nome' => 'KYC e KYB']
            : ($dono->ownedAccount ? ['valor' => app(PrecoKyc::class)->cotar($dono->ownedAccount), 'minimo' => false, 'cota' => null] : null);

        return $atalhos;
    }

    /** Só marca de órgão oficial: fonte de bureau não tem `orgaos.por_fonte` e fica de fora. */
    private function logosDosAtalhos(CatalogoFontesAvulsas $catalogo): array
    {
        $fontes = self::ORGAOS_DOS_ATALHOS + ['checagem' => ComposicaoKycEmpresa::fontes()];

        return array_map(fn (array $chaves) => collect($chaves)
            ->map(fn (string $chave) => $this->marca(RegistroImoveisApresentacao::fonte($chave)
                ? RegistroImoveisApresentacao::marcaApi() : $catalogo->marcaOrgao($chave)))
            ->filter(fn (array $marca) => $marca['logo'] && $marca['nome'])
            ->unique('logo')->take(3)->values()->all(), $fontes);
    }

    public function lista(Request $request)
    {
        $u = $this->conta();
        $modo = $request->input('modo');
        // Sem modo, conservar a resposta conjunta para os clientes anteriores.
        $cartoes = $modo === 'lista' && $request->boolean('cartoes');
        $rede = $cartoes ? app(LigadosDaPessoa::class) : null;
        $monitoradas = $rede?->monitoradas() ?? [];
        $propria = $rede?->empresa();
        $novidades = array_map('strval', array_keys(array_filter($monitoradas, fn (array $m) => $m['novidades'] > 0)));
        $dados = $modo === 'casos' ? [] : $this->listarPessoas($request, $u, $propria, $novidades, $rede);
        if ($cartoes) {
            $pessoas = $dados['pessoas']->concat($dados['sua_empresa'] ? [$propria] : []);
            $resumos = app(ListaCasosEstudio::class)->cartoesPessoas(app(AccountContext::class)->owner(),
                $pessoas->pluck('documento')->unique()->values()->all());
            foreach ($pessoas as $pessoa) {
                $cartao = $resumos[$pessoa->documento] ?? [];
                $pessoa->achados = $cartao['achados'] ?? [];
                $pessoa->novidades = $monitoradas[$pessoa->documento]['novidades'] ?? 0;
                // Sem leitura nenhuma também completa: só a consulta em andamento esconde o atalho.
                $pessoa->completar = $cartao === [] || $cartao['completar'];
                // A origem grava em UTC. O cliente mostra a hora em São Paulo.
                $pessoa->ultima = $pessoa->ultima ? Carbon::parse($pessoa->ultima, 'UTC')->toIso8601String() : null;
                if ($pessoa === $propria) {
                    unset($pessoa->completar);
                    $pessoa->ultima = $cartao['atualizada'] ?? null;
                    $pessoa->acompanhando_desde = $monitoradas[$pessoa->documento]['desde'] ?? null;
                    foreach (['receita', 'certidoes', 'processos'] as $campo) {
                        $pessoa->{$campo} = $cartao[$campo] ?? null;
                    }
                }
            }
            $documento = Documento::normalizar(mb_substr($request->string('q')->toString(), 0, 100));
            $dados['ficha_exata'] = Documento::valido($documento)
                ? DB::table('pessoas')->where('user_id', $u)->where('documento', $documento)->value('id')
                : null;
            // Ficha só com o nome: ainda não é linha de `pessoas`, onde o documento é obrigatório.
            $semCpf = AlvosSemDocumento::fichasSemCpf($u, $request->string('q')->toString());
            $dados['contagens']['PF'] += count($semCpf);
            $dados['contagens']['todas'] += count($semCpf);
            if (in_array($request->input('tipo'), [null, '', 'PF'], true)) {
                $dados['total_pessoas'] += count($semCpf);
                $dados['sem_cpf'] = Paginator::resolveCurrentPage() === 1 ? $semCpf : [];
                foreach ($dados['sem_cpf'] as $ficha) {
                    $ficha->ultima = Carbon::parse($ficha->ultima, 'UTC')->toIso8601String();
                }
            }
        }
        if ($modo === 'seletor' && $request->input('tipo') !== 'PJ' && Paginator::resolveCurrentPage() === 1) {
            $dados['sem_cpf'] = array_slice(AlvosSemDocumento::fichasSemCpf($u, $request->string('q')->toString()), 0, 5);
        }
        if ($modo === 'lista' && $request->boolean('outros_alvos') && ! $request->filled('tipo')) {
            $dados['outros_alvos'] = AlvosSemDocumento::listar($u, busca: $request->string('q')->toString(), semDono: true);
        }
        if (! in_array($modo, ['lista', 'seletor'], true)) {
            $dados += $this->listarCasos($request, $u);
        }

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    /** Sua Empresa fica fora da página e vai à parte, mas conta e filtra como as outras fichas. */
    private function listarPessoas(Request $request, int $u, ?object $propria = null, array $novidades = [], ?LigadosDaPessoa $rede = null): array
    {
        $q = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $seletor = $request->input('modo') === 'seletor';
        $tamanho = $seletor ? 5 : 40;
        $pagina = Paginator::resolveCurrentPage();
        $porTipo = in_array($request->tipo, ['PF', 'PJ'], true);
        $cartoes = $rede !== null;
        $base = DB::table('pessoa_origens as o')->where('o.user_id', $u)
            ->when($rede, fn ($b) => $b->joinSub($rede->situacoes(), 's', 's.pessoa_id', '=', 'o.pessoa_id'))
            ->when($propria?->id !== null, fn ($b) => $b->where('o.pessoa_id', '<>', $propria->id))
            ->when($q !== '' || $porTipo || $cartoes || $request->tipo === 'novidades', fn ($b) => $b
                ->join('pessoas as p', 'p.id', '=', 'o.pessoa_id')->where('p.user_id', $u))
            ->when($q !== '', function ($b) use ($q, $u) {
                $b->leftJoin('investigacoes as i', fn ($join) => $join->on('o.investigacao_id', '=', 'i.id')->where('i.user_id', $u))
                    ->where(function ($b) use ($q) {
                        foreach (['p.nome', 'o.fonte', 'o.papel', 'i.nome'] as $campo) {
                            $b->orWhere($campo, 'ilike', "%$q%");
                        }
                        $doc = preg_replace('/[.\/\s-]/', '', strtoupper($q));
                        if ($doc !== '') {
                            $b->orWhere('p.documento', 'like', "%$doc%");
                        }
                    });
            });
        $contagens = [];
        if ($cartoes) {
            $ligadas = (clone $base)->where('s.investigada', false);
            if ($q === '') {
                $base->where('s.investigada', true);
            }
            $contagens = (array) (clone $base)->selectRaw('count(distinct o.pessoa_id) as todas,
                count(distinct o.pessoa_id) filter (where length(p.documento) = 11) as "PF",
                count(distinct o.pessoa_id) filter (where length(p.documento) = 14) as "PJ"')->first();
            $contagens['novidades'] = $novidades === [] ? 0
                : (clone $base)->whereIn('p.documento', $novidades)->distinct()->count('o.pessoa_id');
            $contagens['ligadas'] = $ligadas->distinct()->count('o.pessoa_id');
            if ($request->tipo === 'ligadas') {
                $base = $ligadas;
            }
            $contagens = array_map('intval', $contagens);
        }
        $tipo = $propria ? (strlen($propria->documento) === 11 ? 'PF' : 'PJ') : null;
        $novaPropria = $propria && in_array($propria->documento, $novidades, true);
        $empresa = $propria && ($q === '' || mb_stripos((string) $propria->nome, $q) !== false
            || (($doc = preg_replace('/[.\/\s-]/', '', strtoupper($q))) !== '' && str_contains($propria->documento, $doc)));
        if ($cartoes && $empresa) {
            $contagens['todas']++;
            $contagens[$tipo]++;
            $contagens['novidades'] += (int) $novaPropria;
        }
        $empresa = $empresa && match ($request->tipo) {
            'PF', 'PJ' => $request->tipo === $tipo, 'novidades' => $novaPropria, 'rede' => false, 'ligadas' => ! $cartoes, default => true,
        };
        $base->when($request->tipo === 'novidades', fn ($b) => $b->whereIn('p.documento', $novidades))
            ->when($porTipo, fn ($b) => $b->whereRaw('length(p.documento)=?', [$request->tipo === 'PF' ? 11 : 14]))
            ->when($request->tipo === 'rede', fn ($b) => $b->where('o.tipo', 'vinculo'));

        // Contar fichas na mesma passagem. Só a página visível precisa dos detalhes da origem.
        $fichas = (clone $base)->groupBy('o.pessoa_id')
            ->selectRaw('o.pessoa_id, max(o.created_at) ultima, count(*) over () total')
            ->when(! $seletor, fn ($b) => $b->selectRaw('count(*) origens, max(o.id) origem'))
            ->when($rede, fn ($b) => $b->selectRaw('bool_or(s.investigada) investigada'))
            ->orderByDesc('ultima')->orderByDesc('o.pessoa_id')->forPage($pagina, $tamanho);
        $pessoas = DB::query()->fromSub($fichas, 'f')
            ->join('pessoas as p', 'p.id', '=', 'f.pessoa_id')->where('p.user_id', $u)
            ->select(['p.id', 'p.documento', 'p.nome', 'f.total'])
            ->when(! $seletor, fn ($b) => $b->join('pessoa_origens as o', 'o.id', '=', 'f.origem')->where('o.user_id', $u)
                ->addSelect(['f.ultima', 'f.origens', 'o.papel', 'o.fonte'])
                ->selectSub(DB::table('investigacao_pessoa')->selectRaw('count(*)')->where('user_id', $u)
                    ->whereColumn('pessoa_id', 'f.pessoa_id'), 'casos')
                ->selectSub($this->casosDaPessoa($u)->whereColumn('ip.pessoa_id', 'f.pessoa_id')
                    ->selectRaw("json_agg(json_build_object('id', i.id, 'nome', i.nome) order by ip.raiz desc, i.updated_at desc, i.id desc)"), 'casos_lista'))
            ->when($rede, fn ($b) => $b->addSelect('f.investigada')
                ->selectSub($rede->quantidade(), 'ligados')
                ->selectSub($rede->vinculoDoCartao(), 'vinculo'))
            ->orderByDesc('f.ultima')->orderByDesc('f.pessoa_id')->get();
        $total = $pessoas->first()->total ?? ($pagina > 1 ? $base->distinct()->count('o.pessoa_id') : 0);
        foreach ($pessoas as $pessoa) {
            unset($pessoa->total);
            if (! $seletor) {
                $pessoa->casos_lista = json_decode($pessoa->casos_lista ?? '[]', true);
            }
            if ($cartoes) {
                $pessoa->vinculo = $rede->cartao($pessoa);
                $pessoa->ligados = (int) $pessoa->ligados;
            }
        }
        if ($empresa && $pagina === 1) {
            $propria->ligados = (int) ($propria->ligados ?? 0);
            $propria->investigada = true;
        }
        $paginas = max(1, (int) ceil($total / $tamanho));

        return ['pessoas' => $pessoas, 'paginas' => $paginas, 'mais' => $pagina < $paginas] + ($cartoes ? [
            'total_pessoas' => (int) $total + (int) $empresa, 'contagens' => $contagens,
            'sua_empresa' => $empresa && $pagina === 1 ? $propria : null,
        ] : []);
    }

    public function ligados(Request $request, int $id, LigadosDaPessoa $rede)
    {
        $this->conta();
        $dados = $rede->gaveta(
            $id,
            $request->string('q')->toString(),
            $request->string('grupo')->toString(),
            Paginator::resolveCurrentPage(),
        );

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    /** Os casos em que a ficha está. A ordem das colunas fica com quem lê. */
    private function casosDaPessoa(int $u)
    {
        return DB::table('investigacao_pessoa as ip')->join('investigacoes as i', 'i.id', '=', 'ip.investigacao_id')
            ->where(['ip.user_id' => $u, 'i.user_id' => $u]);
    }

    private function listarCasos(Request $request, int $u): array
    {
        // A lista antiga não passa página e recebe os mesmos metadados de até 100 casos.
        $paginado = $request->input('modo') === 'casos' && $request->has('page');
        $base = Investigacao::where('investigacoes.user_id', $u)
            ->leftJoin('pessoas as p', fn ($j) => $j->on('p.documento', 'investigacoes.alvo_documento')
                ->on('p.user_id', 'investigacoes.user_id'))
            ->select(['investigacoes.id', 'investigacoes.nome', 'alvo_tipo', 'alvo_documento', 'alvo_nome',
                'alvo_semente', 'investigacoes.updated_at', 'p.nome as nome_ficha'])
            ->latest('investigacoes.updated_at')->latest('investigacoes.id')
            ->leftJoin('investigacao_painel as painel', fn ($j) => $j
                ->on('painel.investigacao_id', 'investigacoes.id')->on('painel.user_id', 'investigacoes.user_id'))
            ->selectRaw("case when alvo_tipo = 'documento' then p.id end ficha_id, painel.layout->>'situacao' situacao");
        // A mesma contagem nos dois modos, na própria leitura da lista e só com fichas da conta.
        $pessoas = DB::table('investigacao_pessoa')->selectRaw('count(*)')->where('user_id', $u)
            ->whereColumn('investigacao_id', 'investigacoes.id');
        $base->selectSub($pessoas, $paginado ? 'pessoas' : 'fichas');
        // A prévia do caso na lista mostra a Próxima Ação.
        $base->selectRaw("painel.layout->>'tarefa' tarefa");

        $dados = [];
        if ($paginado) {
            $q = mb_substr(trim($request->string('q')->toString()), 0, 140);
            if ($q !== '') {
                // A busca também acha o caso pelo que ele achou: a lista marca quem casou pelos próprios
                // campos, e ListaCasosEstudio procura o resto nos resultados da mesma leitura do resumo.
                // strpos trata % e _ literalmente. Nunca pesquisar a semente de e-mail oculta.
                $sql = "strpos(translate(lower(concat_ws(chr(10), investigacoes.nome, alvo_nome,
                    p.nome, painel.layout->>'tarefa')), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn'), ?) > 0
                    or investigacoes.id::text = ?";
                $valores = [\Illuminate\Support\Str::ascii(mb_strtolower($q)) ?: mb_strtolower($q), preg_replace('/^#/', '', $q)];
                $identificador = preg_replace('/[.\/\s()\-]/', '', strtoupper($q));
                if ($identificador !== '') {
                    $sql .= " or strpos(alvo_documento, ?) > 0 or (alvo_semente ~ '^([0-9]{10,11}|[A-Z]{3}[0-9][0-9A-Z][0-9]{2})$'
                        and strpos(alvo_semente, ?) > 0)";
                    array_push($valores, $identificador, $identificador);
                }
                $base->selectRaw("coalesce($sql, false) as casou", $valores);
            }
            $dados = app(ListaCasosEstudio::class)->pagina(
                $request->user(),
                $base->selectRaw("coalesce(painel.revisao, 0) revisao,
                    coalesce(painel.layout->'visto'->>?::text, painel.layout->>'visto_em') visto_em,
                    painel.layout->'arquivado'->>'em' arquivado_em, painel.layout->'responsavel'->>'id' responsavel_id",
                    [(string) app(AccountContext::class)->actor()->id])->get(),
                Paginator::resolveCurrentPage(),
                $request->string('situacao')->toString(),
                $request->input('ordem') === 'recentes',
                $q,
                ['membros' => $this->membros(), 'dono' => $u, 'eu' => app(AccountContext::class)->actor()->id],
            );
            $casos = $dados['casos'];
        } else {
            $casos = $base->limit(100)->get();
        }
        foreach ($casos as $caso) {
            $tipo = $caso->tipoDaSemente();
            if (in_array($tipo, [Investigacao::ALVO_PLACA, Investigacao::ALVO_TELEFONE], true)) {
                $caso->{$tipo} = $caso->sementeDoAlvo();
            }
        }

        return ['casos' => $casos->makeHidden('alvo_semente')] + $dados;
    }

    /** Vitrine do piloto. A cobrança segue nos executores de Consultas. */
    public function consultas(Request $request, CatalogoFontesAvulsas $catalogo, \App\Services\Relatorios\DescobrirAlvoRelatorio $descoberta)
    {
        $conta = $this->conta();
        $modo = $request->validate(['modo' => 'sometimes|in:lista,atalhos,indice,familias,consumo'])['modo'] ?? null;
        if ($modo === 'consumo') {
            // Mesmo acesso da página. Uma leitura após o pedido, sem montar o catálogo ou reservar cota.
            $cotas = [];
            foreach (FranquiaConsumo::paraUsuario($conta) as $eixo => $dados) {
                if (! is_array($dados) || ! isset($dados['limite'])) {
                    continue;
                }
                $cotas[] = [
                    'eixo' => $eixo,
                    'limite' => $dados['limite'],
                    'restante' => $dados['livres'] ?? max(0, $dados['limite'] - $dados['usado']),
                ];
            }

            return response()->json([
                'cotas' => $cotas,
                'gratis' => FranquiaConsumo::gratis($request->user()),
                'relogio' => ContadorCota::relogioEstudio($request->user()),
                'saldo' => app(SaldoService::class)->getBalance($request->user()),
            ])->header('Cache-Control', 'private, no-store');
        }

        // Documento novo ainda não tem ficha. O tipo basta, sem pôr o documento na URL.
        if ($modo === 'familias') {
            $tipo = $request->validate(['tipo_pessoa' => 'required|in:PF,PJ'])['tipo_pessoa'];

            return $this->catalogoPorTipo($catalogo, $conta, $tipo, null, true);
        }

        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $this->vitrine($conta, $catalogo, $descoberta, $modo));
    }

    private function gruposConsultas(CatalogoFontesAvulsas $catalogo, int $conta, ?string $tipo = null): array
    {
        $grupos = $catalogo->grupos($tipo, $conta);
        if (($quod = $catalogo->quodAvulsaEstudio($conta, $tipo)) && isset($grupos['credito'])) {
            $grupos['credito']['fontes'][] = $quod;
        }

        return $grupos;
    }

    private function indiceConsultas(CatalogoFontesAvulsas $catalogo, \App\Models\User $usuario, bool $detalhar): array
    {
        $indice = $catalogo->indiceHistorico($usuario, $detalhar);
        if (FonteSensivel::visivelNoEstudio('quod_restritivo_acoes')) {
            $indice['quod_restritivo_acoes'] = $detalhar ? [
                'chave' => 'quod_restritivo_acoes',
                'nome' => \App\Support\NomeFonte::de('quod_restritivo_acoes'),
                'grupo' => config('advocacia.grupos.credito.label'),
                'esfera' => \App\Support\EsferaFonte::label(\App\Support\EsferaFonte::de('quod_restritivo_acoes')),
                'tipos' => ['PF', 'PJ'],
            ] : true;
        }

        return $indice;
    }

    private function vitrine(int $conta, CatalogoFontesAvulsas $catalogo, \App\Services\Relatorios\DescobrirAlvoRelatorio $descoberta, ?string $modo)
    {
        $itens = [];
        if ($modo === 'indice') {
            foreach ($this->indiceConsultas($catalogo, auth()->user(), true) as $chave => $fonte) {
                $itens[] = $fonte + ['marca' => $this->marcaFonte($catalogo, $chave)];
            }

            return response()->json(compact('itens'), options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ->header('Cache-Control', 'private, no-store');
        }

        $nome = $descoberta->opcoes(auth()->user()->accountOwner())['PF'];
        $grupos = $modo === 'atalhos' ? $catalogo->gruposPorChave($conta, [
            'registradores_matricula', 'confirmacao_veicular', 'titular_telefone', 'titular_email',
            'busca_cpf_por_nome', 'registradores_certidao',
        ]) : $this->gruposConsultas($catalogo, $conta);
        foreach ($grupos as $grupo) {
            foreach ($grupo['fontes'] as $f) {
                $chave = $f['chave'];
                $ativa = $f['selecionavel']
                    && ($chave !== 'busca_cpf_por_nome' || $nome['disponivel']);
                $item = $this->camposEscolher($f) + [
                    'chave' => $chave, 'nome' => $f['nome'], 'grupo' => $grupo['label'],
                    'marca' => $this->marcaFonte($catalogo, $chave),
                    'cota' => $ativa ? ($f['cota'] ?? $f['cota_cartorio'] ?? null) : null,
                    'cap_gratuito' => $ativa ? ($f['cap_gratuito'] ?? null) : null,
                    'estado' => $ativa ? 'disponivel' : ($f['selecionavel'] ? 'indisponivel' : $f['estado']),
                    'esfera' => $f['esfera_label'],
                    'disponivel' => $ativa, 'preco' => $ativa ? $this->precoVitrine($f) : ($f['selecionavel'] ? 'Indisponível' : $f['estado_label']),
                ];
                if ($modo === 'atalhos' && $f['motivo_manutencao'] === ExigeDeposito::MOTIVO) {
                    $item['deposito'] = true;
                }
                if ($modo === 'lista') {
                    unset($item['cap_gratuito'], $item['disponivel'], $item['marca']['fundo']);
                    $item = array_filter($item, static fn ($v) => $v !== null && $v !== [] && $v !== false);
                }
                $itens[] = $item;
            }
        }
        if ($modo !== 'atalhos') {
            $itens = [...$this->ofertasEspeciais($itens), ...$itens];
            $busca = app(FontesInvestigacaoCompleta::class)->ofertaBuscaNacional(FonteSensivel::ator()->accountOwner());
            if (($busca['estado'] ?? null) === 'restrita') {
                $itens[] = $busca + [
                    'nome' => $busca['titulo'], 'grupo' => 'Processos', 'esfera' => 'Nacional',
                    'marca' => $this->marcaFonte($catalogo, $busca['chave']), 'tipos' => ['PF', 'PJ'],
                ];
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
            'precoNome' => FonteSensivel::restrita('busca_cpf_por_nome') ? null : ($nome['preco'] ?? null),
            'cotaNome' => FonteSensivel::restrita('busca_cpf_por_nome') ? null : ($nome['cota'] ?? null),
            'minimo' => (int) config('advocacia.sensivel.finalidade_min', 10),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Fichas da conta e resultados recentes. Nunca expõe o JSON bruto da consulta. */
    public function fichasConsulta(Request $request, FichaPessoa $fichas, HistoricoPorIdentificador $historico)
    {
        $conta = $this->conta();
        $dados = $request->validate(['q' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1|max:100000', 'tipo' => 'nullable|in:PF,PJ', 'relatorios' => 'boolean']);
        $busca = trim($dados['q'] ?? '');
        $documento = strtoupper(preg_replace('/[.\s\/-]/', '', $busca));

        // pessoas.created_at é a hora local da sessão do banco e consultado_em é UTC: o
        // greatest só compara os dois depois de levar a consulta à mesma convenção.
        $consultas = DB::table('consulta_resultados as r')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->where('l.user_id', $conta)->whereColumn('r.pessoa_id', 'p.id')
            ->selectRaw("(max(r.consultado_em) at time zone 'UTC') at time zone current_setting('TimeZone') as ultima");
        $lista = DB::table('pessoas as p')->where('p.user_id', $conta)->where('p.propria', false)
            ->whereRaw("p.documento ~ '^(\\d{11}|[A-Z0-9]{12}\\d{2})$'")
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.nome', 'ilike', "%$busca%")
                ->when($documento !== '', fn ($b) => $b->orWhere('p.documento', 'like', "%$documento%"))))
            ->when($dados['tipo'] ?? null, fn ($q, $tipo) => $q->whereRaw('length(p.documento) = ?', [$tipo === 'PF' ? 11 : 14]))
            ->leftJoinLateral($consultas, 'u')
            ->select('p.id', 'p.documento', 'p.nome')
            ->selectRaw("(greatest(p.created_at, u.ultima) at time zone current_setting('TimeZone')) at time zone 'UTC' as movida")
            ->orderByRaw('greatest(p.created_at, u.ultima) desc')->orderBy('p.documento')->paginate(30);
        $porId = collect($lista->items())->pluck('documento', 'id');
        // Sem cadastro antigo nem pessoa na linha, o resultado entra pelo documento consultado.
        $resultados = $porId->isEmpty() ? collect() : $this->resultadosVisiveis($request, $historico)
            ->addSelect('r.pessoa_id', 'r.alvo_documento')
            ->where(fn ($q) => $q->whereIn('r.pessoa_id', $porId->keys())
                ->orWhere(fn ($o) => $o->whereNull('r.cliente_id')->whereNull('r.participante_id')
                    ->whereIn(DB::raw(Documento::sqlChave('r.alvo_documento')), $porId->values())))
            ->orderByDesc('r.id')->limit(100)->get()
            ->groupBy(fn ($r) => $porId->get($r->pessoa_id) ?? Documento::normalizar($r->alvo_documento));

        // Só a tela de Relatórios pede: o Conhecer mais recente de cada documento.
        $relatorios = ! $request->boolean('relatorios') ? null : RelatorioPedido::where('user_id', $conta)
            ->whereIn('documento', $porId->values())->where('composicao->opcoes->modelo', 'conhecer')
            ->where('status', '!=', RelatorioPedido::STATUS_FALHOU)->orderBy('id')->get(['id', 'documento', 'status', 'created_at'])->keyBy('documento');

        $pessoas = collect($lista->items())->map(function ($p) use ($resultados, $conta, $fichas, $relatorios) {
            $resumos = $resultados->get($p->documento, collect())
                ->flatMap(fn ($r) => $fichas->previasConsulta($conta, $r))->unique('chave')->values();

            return ['id' => $p->id, 'nome' => $p->nome, 'documento' => $p->documento, 'historico' => $resumos]
                + ($relatorios === null ? [] : ['relatorio' => ($r = $relatorios->get($p->documento)) === null ? null : [
                    'quando' => $r->created_at->toIso8601String(), 'aberto' => $r->aberto(),
                    'url' => route('app.relatorios.resultado', ['id' => $r->id, 'estudio' => 1], false),
                ]]);
        });

        // Só com o nome: aparece no lugar da data dela, com o atalho para informar o CPF.
        $semCpf = $lista->currentPage() > 1 || ($dados['tipo'] ?? null) === 'PJ' ? [] : AlvosSemDocumento::fichasSemCpf($conta, $busca);
        foreach ($semCpf as $ficha) {
            $ficha->antes = collect($lista->items())->first(fn ($p) => $p->movida <= $ficha->ultima)?->documento;
        }

        return response()->json(['pessoas' => $pessoas, 'sem_cpf' => $semCpf, 'paginas' => $lista->lastPage(), 'mais' => $lista->hasMorePages()])->header('Cache-Control', 'private, no-store');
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
            'estado' => 'nullable|in:andamento,prontas,sem_resposta',
            'page' => 'integer|min:1|max:100000',
        ]);
        $busca = trim($dados['q'] ?? '');
        $dias = (int) ($dados['dias'] ?? 0);
        $comprovantes = $request->boolean('comprovantes');
        $estado = $dados['estado'] ?? null;
        $pedidos = $this->pedidosSemResultado($request->user(), $historico, $busca, $dias);
        if (in_array($estado, ['andamento', 'sem_resposta'], true)) {
            $pagina = $pedidos($estado)->orderByDesc('consulta_lotes.id')->paginate(25);

            return response()->json([
                'itens' => [], 'pedidos' => $this->linhasDePedido($pagina->getCollection()), 'paginas' => $pagina->lastPage(),
                'mais' => $pagina->hasMorePages(), 'contagens' => $this->contagensDePedidos($historico, $request->user()),
            ])->header('Cache-Control', 'private, no-store');
        }
        // A busca na interface inclui os nomes amigáveis e as marcas do catálogo.
        // Só as chaves conhecidas da conta podem compor a busca ou a resposta.
        $indice = $request->boolean('indice');
        $permitidas = \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $this->indiceConsultas($catalogo, $request->user(), false));
        $fontes = $busca === '' ? [] : array_values(array_merge(
            array_intersect($dados['fontes'] ?? [], array_keys($permitidas)),
            FontesRetiradas::buscarNoHistorico($busca)
        ));
        $doc = Documento::sqlChave("coalesce(nullif(r.alvo_documento,''), p.documento, c.documento, r.resultado_dados->'_alvo_contexto'->>'documento')");
        $docParticipante = Documento::sqlChave('p.documento');
        $docCliente = Documento::sqlChave('c.documento');
        $nome = "coalesce(nullif(f.nome,''),
            case when $docParticipante = $doc then nullif(p.razao_social,'') end,
            case when $docCliente = $doc then coalesce(nullif(c.razao_social,''), nullif(c.nome,'')) end,
            r.resultado_dados->'_alvo_contexto'->>'nome')";
        $data = 'coalesce(r.consultado_em, r.created_at)';
        $query = $this->resultadosVisiveis($request, $historico)
            ->leftJoinLateral(DB::table('pessoas')->select('id', 'nome')->where('user_id', $conta)
                ->whereRaw("documento = $doc")->limit(1), 'f')
            ->selectRaw("f.id as ficha_id, $doc as documento_ficha, $nome as nome_ficha")
            ->when($dias, fn ($q) => $q->whereRaw("$data >= ?", [now('America/Sao_Paulo')->startOfDay()->subDays($dias - 1)->utc()]))
            ->when($comprovantes, fn ($q) => $q->whereRaw("(jsonb_path_exists(r.resultado_dados, '$.*.comprovante') or jsonb_path_exists(r.resultado_dados, '$.*.comprovante_arquivo'))"));
        if (FonteSensivel::liberada('serasa')) {
            $query->selectRaw(<<<'SQL'
                (select jsonb_object_agg(chave, bloco)
                 from jsonb_each(case when jsonb_typeof(r.resultado_dados) = 'object'
                     then r.resultado_dados else '{}'::jsonb end) as base(chave, bloco)
                 where chave in ('credito_score_pf', 'credito_score_pj', 'serasa', 'quod_restritivo_acoes', 'protestos',
                    '_fontes_meta', '_fontes_erro', '_fontes_excluidas')
                   and jsonb_exists_any(r.resultado_dados, array['serasa', 'quod_restritivo_acoes'])) as blocos_credito
                SQL);
        }
        if ($busca !== '') {
            $termo = '%'.addcslashes($busca, '\\%_').'%';
            $identificador = strtoupper(preg_replace('/[.\s\/-]/', '', $busca));
            $expressao = "$nome ilike ?";
            $params = [$termo];
            if (preg_match('/^(?:[0-9]{1,14}|[A-Z0-9]{12}[0-9]{2})$/', $identificador)) {
                $expressao .= " or $doc like ?";
                $params[] = '%'.$identificador.'%';
            }
            if (($pedido = $this->numeroDoPedido($busca)) !== null) {
                $expressao .= ' or r.consulta_lote_id = ?';
                $params[] = $pedido;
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
                ->map(function (array $item) use ($permitidas) {
                    if (isset($permitidas[$item['chave']])) {
                        return $item;
                    }

                    $nome = FontesRetiradas::nomeHistorico($item['chave']);

                    return $nome === null ? null : $item + ['nome_historico' => $nome];
                })->filter();
            $visiveis = $resultados
                ->when($comprovantes, fn ($items) => $items->filter(fn ($item) => $item['comprovante']))
                ->when($busca !== '' && ! $r->por_ficha, fn ($items) => $items->whereIn('chave', $fontes));
            if ($visiveis->isEmpty()) {
                continue;
            }
            $credito = [];
            if (($r->blocos_credito ?? null) && ! $comprovantes && $visiveis->count() === $resultados->count()) {
                $linha = (clone $r)->setAttribute('resultado_dados', json_decode($r->blocos_credito, true, flags: JSON_THROW_ON_ERROR));
                $reunido = $fichas->creditoReunido([$linha])['credito_reunido'] ?? null;
                if ($reunido && collect($reunido['bases'])->where('consultada', true)->count() > 1) {
                    $credito['credito_reunido'] = array_intersect_key($reunido, array_flip(['bases', 'total', 'quantidade', 'nada']));
                }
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
            ] + $credito;
        }

        $resposta = ['itens' => $itens, 'paginas' => $pagina->lastPage(), 'mais' => $pagina->hasMorePages(),
            'contagens' => $this->contagensDePedidos($historico, $request->user())];
        if ($estado === null && ! $comprovantes) {
            // Os pedidos sem resposta entram no dia deles: cada página leva os do próprio intervalo.
            $quando = fn ($r) => Carbon::parse($r->consultado_em ?? $r->created_at)->utc();
            $primeira = $pagina->onFirstPage();
            $sem = $pedidos('sem_resposta')
                ->when(! $primeira && $pagina->isNotEmpty(), fn ($q) => $q->where('consulta_lotes.created_at', '<=', $quando($pagina->first())))
                ->when($pagina->hasMorePages(), fn ($q) => $q->where('consulta_lotes.created_at', '>', $quando($pagina->last())))
                ->orderByDesc('consulta_lotes.id')->limit(50)->get();
            $andamento = $primeira ? $pedidos('andamento')->orderByDesc('consulta_lotes.id')->limit(50)->get() : $sem->take(0);
            $resposta['pedidos'] = $this->linhasDePedido($andamento->concat($sem));
        }
        if ($indice) {
            $resposta['indice'] = [];
            foreach (collect($itens)->pluck('fontes')->collapse()->pluck('chave')->unique() as $chave) {
                if (! isset($permitidas[$chave])) {
                    continue;
                }
                $resposta['indice'][] = [
                    'chave' => $chave, 'nome' => \App\Support\NomeFonte::de($chave),
                    'marca' => $this->marcaFonte($catalogo, $chave),
                ];
            }
        }

        return response()->json($resposta)->header('Cache-Control', 'private, no-store');
    }

    private function numeroDoPedido(string $busca): ?int
    {
        return preg_match('/^(?:pedido\s*)?#?\s*(\d{1,9})$/iu', $busca, $m) ? (int) $m[1] : null;
    }

    /** Pedidos que ainda não têm resposta: os que correm e os que fecharam sem nenhuma. */
    private function pedidosPorEstado(HistoricoPorIdentificador $historico, User $conta, string $estado)
    {
        $abertos = [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO];
        $comResposta = fn ($q) => $q->select(DB::raw(1))->from('consulta_resultados as cr')
            ->whereColumn('cr.consulta_lote_id', 'consulta_lotes.id')->where('cr.status', 'sucesso');

        return match ($estado) {
            'andamento' => $historico->lotesVisiveis($conta)->whereIn('consulta_lotes.status', $abertos),
            'sem_resposta' => $historico->lotesVisiveis($conta)->whereNotIn('consulta_lotes.status', $abertos)->whereNotExists($comResposta),
            'prontas' => $historico->lotesVisiveis($conta)->whereNotIn('consulta_lotes.status', $abertos)->whereExists($comResposta),
        };
    }

    private function contagensDePedidos(HistoricoPorIdentificador $historico, User $conta): array
    {
        return collect(['andamento', 'prontas', 'sem_resposta'])
            ->mapWithKeys(fn ($estado) => [$estado => $this->pedidosPorEstado($historico, $conta, $estado)->count()])->all();
    }

    /** @return \Closure(string): \Illuminate\Database\Eloquent\Builder */
    private function pedidosSemResultado(User $conta, HistoricoPorIdentificador $historico, string $busca, int $dias): \Closure
    {
        // Quem foi consultado pode estar só na lista do pedido, antes da primeira resposta.
        $alvo = DB::table('consulta_lotes as l')
            ->leftJoin('consulta_lote_participantes as lp', 'lp.consulta_lote_id', '=', 'l.id')
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', '=', 'lp.participante_id')->where('p.user_id', $conta->id))
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', '=', 'l.cliente_id')->where('c.user_id', $conta->id))
            ->leftJoin('consulta_resultados as r', 'r.consulta_lote_id', '=', 'l.id')
            ->whereColumn('l.id', 'consulta_lotes.id')->orderBy('p.id')->limit(1)
            ->selectRaw("coalesce(nullif(p.razao_social,''), nullif(c.razao_social,''), nullif(c.nome,''), r.resultado_dados->'_alvo_contexto'->>'nome') as alvo_nome,
                coalesce(p.documento, c.documento, nullif(r.alvo_documento,'')) as alvo_documento");

        return fn (string $estado) => $this->pedidosPorEstado($historico, $conta, $estado)
            ->leftJoinLateral($alvo, 'alvo')
            ->addSelect('consulta_lotes.status', 'consulta_lotes.fontes_selecionadas', 'consulta_lotes.total_participantes',
                'consulta_lotes.created_at', 'alvo.alvo_nome', 'alvo.alvo_documento')
            ->when($dias, fn ($q) => $q->where('consulta_lotes.created_at', '>=',
                now('America/Sao_Paulo')->startOfDay()->subDays($dias - 1)->utc()))
            ->when($busca !== '', function ($q) use ($busca) {
                $documento = strtoupper(preg_replace('/[.\s\/-]/', '', $busca));
                $pedido = $this->numeroDoPedido($busca);
                $q->where(fn ($w) => $w->where('alvo.alvo_nome', 'ilike', '%'.addcslashes($busca, '\\%_').'%')
                    ->when(preg_match('/^(?:[0-9]{3,14}|[A-Z0-9]{12}[0-9]{2})$/', $documento),
                        fn ($o) => $o->orWhereRaw(Documento::sqlChave('alvo.alvo_documento').' like ?', ['%'.$documento.'%']))
                    ->when($pedido !== null, fn ($o) => $o->orWhere('consulta_lotes.id', $pedido)));
            });
    }

    private function linhasDePedido(\Illuminate\Support\Collection $lotes): array
    {
        return $lotes->map(function (ConsultaLote $lote) {
            $fontes = array_values((array) $lote->fontes_selecionadas);
            $nome = $fontes ? \App\Support\NomeFonte::de($fontes[0]) : 'Consulta de CNPJ';

            return [
                'lote' => $lote->id, 'pedido' => route('app.consulta.lote.show', ['id' => $lote->id]),
                'data' => $lote->created_at?->toIso8601String(),
                'estado' => in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true) ? 'andamento' : 'sem_resposta',
                'chave' => $fontes[0] ?? null, 'titulo' => $nome, 'outras' => max(0, count($fontes) - 1),
                'nome' => $lote->alvo_nome, 'documento' => $lote->alvo_documento, 'alvos' => (int) $lote->total_participantes,
            ];
        })->values()->all();
    }

    private function resultadosVisiveis(Request $request, HistoricoPorIdentificador $historico)
    {
        return $historico->resultadosEstudio($request->user())
            ->selectRaw(FichaPessoa::PREVIAS_ESTUDIO)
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

    public function sincronizar(Request $request, SincronizarAcervo $sincronizar)
    {
        $conta = $this->conta();
        $inicio = $request->validate(['apos' => 'required|integer|min:0'])['apos'];

        return response()->json($sincronizar->executar($conta, (int) $inicio))->header('Cache-Control', 'private, no-store');
    }

    public function alvosConsulta(Request $request, PontePessoaEstudio $ponte)
    {
        $this->conta();
        $dados = $request->validate([
            'previa' => 'required|boolean',
            'pessoas' => 'required|array|list|min:1|max:50',
            'pessoas.*' => 'required|array:id,documento,nome',
            'pessoas.*.id' => 'nullable|integer|min:1',
            'pessoas.*.documento' => 'required_without:pessoas.*.id|nullable|string|max:20',
            'pessoas.*.nome' => 'nullable|string|max:120',
            'caso_id' => 'nullable|integer|min:1',
            'finalidade' => 'nullable|string|max:2000',
        ]);
        $alvos = $ponte->lote(app(AccountContext::class), $dados['pessoas'], $dados['previa'],
            $dados['caso_id'] ?? null, $dados['finalidade'] ?? null);

        return response()->json($alvos)->header('Cache-Control', 'private, no-store');
    }

    public function cadastrarPessoa(Request $request, CadastroPessoaEstudio $cadastro)
    {
        $conta = $this->conta();
        $dados = $request->validate(['documento' => 'required|string|max:20', 'nome' => 'nullable|string|max:120']);
        $ficha = $cadastro->cadastrar($conta, $dados['documento'], $dados['nome'] ?? null);

        return response()->json(['id' => $ficha['id'], 'criada' => $ficha['criada']], $ficha['criada'] ? 201 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Novo Caso. Pela gaveta única (23/12/2026) o caso nasce com o nome da pessoa (`nome_pessoa`) ou do
     * alvo, sem perguntar nome de caso nem tarefa. Sem `nome` (título do caso), o mesmo alvo reabre o caso
     * mais recente dele, fora os arquivados, em vez de duplicar. `repetido` é o "Criar Mesmo Assim" do aviso
     * de caso repetido ({@see self::casoAberto()}): cria outro caso mesmo com um aberto. Placa, telefone,
     * e-mail e nome sem documento abrem o caso pela semente e ficam guardados em Outros Alvos, ligados a ele,
     * na mesma transação.
     */
    public function novo(Request $request, AcervoInvestigativo $acervo, AlvosSemDocumento $alvos)
    {
        $u = $this->conta();
        $dados = $request->validate([
            'documento' => 'required_without:valor|nullable|string|max:20',
            'tipo' => 'required_without:documento|nullable|string|in:nome,placa,telefone,email',
            'valor' => 'required_without:documento|nullable|string|max:255',
            'nome' => 'nullable|string|max:120',
            'nome_pessoa' => 'nullable|string|max:120',
            'tarefa' => 'nullable|string|max:140',
            'apelido' => 'nullable|string|max:120',
            'finalidade' => 'nullable|string|max:2000',
            'repetido' => 'sometimes|boolean',
        ]);
        $motivo = trim($dados['finalidade'] ?? '');
        $nome = trim($dados['nome'] ?? '');
        $repetido = (bool) ($dados['repetido'] ?? false);
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $doc = empty($dados['documento']) ? null : CadastroPessoaEstudio::documento($dados['documento']);
        [$id, $reaberto] = DB::transaction(function () use ($u, $doc, $motivo, $nome, $repetido, $min, $dados, $acervo, $alvos) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["estudio:$u"]);
            [$alvo, $rotulo, $anterior] = $doc ? [[], '', $this->casosDoDocumento($u, $doc)]
                : $this->alvoDoCaso($u, $dados['tipo'], (string) $dados['valor']);
            if ($nome === '' && ! $repetido && $anterior = $anterior->naoArquivados()->latest('id')->first()) {
                return [$anterior->id, true];
            }
            if (Investigacao::where('user_id', $u)->count() >= 100) {
                throw ValidationException::withMessages(['nome' => 'Limite de 100 casos. Retome um caso existente.']);
            }
            // CPF e alvo sem documento levam a buscas de dado pessoal: o motivo vem já na abertura.
            if ((! $doc || strlen($doc) === 11) && mb_strlen($motivo) < $min) {
                throw ValidationException::withMessages(['finalidade' => "Descreva a finalidade em pelo menos $min caracteres."]);
            }

            if ($doc) {
                // `nome` é o título do caso; o nome da pessoa vem à parte e vale também para a ficha.
                $informado = $acervo->nomeInformado($doc, $dados['nome_pessoa'] ?? null);
                $titulo = $nome ?: ($informado ?? (trim((string) DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('nome')) ?: Documento::formatar($doc)));
                $caso = Investigacao::create(['user_id' => $u, 'nome' => mb_substr($titulo, 0, 120), 'alvo_tipo' => 'documento', 'alvo_documento' => $doc, 'finalidade_lgpd' => $motivo ?: null]);
                $acervo->ligarAlvo($caso, $informado);
            } else {
                $caso = Investigacao::create($alvo + ['user_id' => $u, 'nome' => mb_substr($nome ?: $rotulo, 0, 120),
                    'alvo_documento' => null, 'finalidade_lgpd' => $motivo, 'grafo' => null]);
                $guardar = ['tipo' => $dados['tipo'], 'valor' => $dados['valor'], 'caso_id' => $caso->id,
                    'apelido' => trim($dados['apelido'] ?? '') ?: null];
                $guardado = $alvos->guardar($u, $guardar);
                // A ficha só com o nome que estava solta entra no caso. Se já é de outro caso, este ganha a sua.
                if ($dados['tipo'] === 'nome' && $guardado['caso_id'] === null) {
                    $alvos->ligar($u, $guardado['id'], $caso->id);
                } elseif ($dados['tipo'] === 'nome' && $guardado['caso_id'] !== $caso->id) {
                    $alvos->guardar($u, $guardar + ['outra' => true]);
                }
            }
            if (! empty($dados['tarefa'])) {
                DB::table('investigacao_painel')->insert([
                    'user_id' => $u, 'investigacao_id' => $caso->id,
                    'layout' => json_encode(['tarefa' => $dados['tarefa']], JSON_THROW_ON_ERROR),
                ]);
            }

            return [$caso->id, false];
        });

        $resposta = $this->caso($acervo, $id);

        return $resposta->setData($resposta->getData(true) + ['reaberto' => $reaberto]);
    }

    private function casosDoDocumento(int $u, string $doc)
    {
        return Investigacao::where(['user_id' => $u, 'alvo_tipo' => 'documento', 'alvo_documento' => $doc]);
    }

    /**
     * Aviso de caso repetido: o caso que o mesmo alvo reabriria (o mais recente da conta, fora os
     * arquivados), com o último achado da mesma leitura da lista. Nunca bloqueia: a gaveta oferece
     * Abrir Caso e Criar Mesmo Assim. Sem caso, `null`.
     */
    public function casoAberto(User $user, string $tipo, string $valor): ?array
    {
        $u = $this->conta();
        try {
            $casos = in_array($tipo, ['cpf', 'cnpj'], true) ? $this->casosDoDocumento($u, CadastroPessoaEstudio::documento($valor))
                : $this->alvoDoCaso($u, $tipo, $valor)[2];
        } catch (ValidationException) {
            return null;
        }
        $caso = $casos->naoArquivados()->latest('id')->first(['id', 'nome', 'alvo_documento']);
        if (! $caso) {
            return null;
        }
        $pessoa = $caso->alvo_documento
            ? DB::table('pessoas')->where(['user_id' => $u, 'documento' => $caso->alvo_documento])->value('nome') : null;

        return ['id' => $caso->id, 'nome' => $caso->nome, 'pessoa' => $pessoa,
            'ultimo_achado' => $caso->alvo_documento ? app(ListaCasosEstudio::class)->ultimoAchado($user, $caso->alvo_documento) : null];
    }

    /** As colunas do caso que começa por um alvo sem documento, o nome dele e a consulta que acha o caso anterior. */
    private function alvoDoCaso(int $u, string $tipo, string $valor): array
    {
        if ($tipo === Investigacao::ALVO_NOME) {
            $nome = preg_replace('/\s+/u', ' ', trim($valor));
            $canonico = NomeCanonico::normalizar($nome);
            if (count(array_filter(explode(' ', $canonico))) < 2) {
                throw ValidationException::withMessages(['valor' => 'Informe o nome completo: pelo menos duas palavras.']);
            }

            return [['alvo_tipo' => $tipo, 'alvo_nome' => $nome, 'alvo_nome_canonico' => $canonico], $nome,
                Investigacao::where(['user_id' => $u, 'alvo_tipo' => $tipo, 'alvo_nome_canonico' => $canonico])];
        }
        $comando = app(ResolverAlvoPorSemente::class)->comandoDe($tipo);
        $semente = $comando->normalizar($valor);
        if ($semente === null) {
            throw ValidationException::withMessages(['valor' => $comando->rotulo().': '.$comando->exigencia()]);
        }
        $formatada = match ($tipo) {
            Investigacao::ALVO_TELEFONE => preg_replace('/^(\d{2})(\d{4,5})(\d{4})$/', '($1) $2-$3', $semente),
            default => $semente,
        };

        return [['alvo_tipo' => $tipo, 'alvo_semente' => $semente, 'alvo_nome' => null, 'alvo_nome_canonico' => null],
            ['placa' => 'Veículo', 'telefone' => 'Telefone', 'email' => 'E-mail'][$tipo].' '.$formatada,
            Investigacao::where(['user_id' => $u, 'alvo_tipo' => $tipo, 'alvo_semente' => $semente])];
    }

    /** A abertura altera só o marcador de leitura, sem invalidar edições em outras abas. */
    private function registrarLeitura(int $conta, int $id, ?CarbonInterface $em = null): void
    {
        // Um visto por pessoa: o de um membro não apaga o Resultado Novo do outro.
        DB::statement("
            insert into investigacao_painel (user_id, investigacao_id, layout)
            values (?, ?, jsonb_build_object('visto', jsonb_build_object(?::text, ?::text)))
            on conflict (user_id, investigacao_id) do update
                set layout = investigacao_painel.layout || jsonb_build_object('visto',
                    coalesce(investigacao_painel.layout->'visto', '{}') || (excluded.layout->'visto'))
        ", [$conta, $id, (string) app(AccountContext::class)->actor()->id, ($em ?? now())->toISOString()]);
    }

    /** Sem derivação da rede ou registro de novas origens. Só a tela do caso marca a leitura. */
    public function resumo(Request $request, LeituraDoCaso $leitura, int $id)
    {
        $u = $this->conta();
        $caso = DB::table('investigacoes as i')->where(['i.user_id' => $u, 'i.id' => $id])
            ->leftJoin('investigacao_painel as p', fn ($j) => $j->on('p.investigacao_id', 'i.id')->on('p.user_id', 'i.user_id'))
            ->selectRaw("i.id, i.nome, coalesce(p.revisao, 0) revisao,
                (p.layout->>'tarefa') tarefa, (p.layout->>'situacao') situacao, (p.layout->>'nota') nota,
                (p.layout->'arquivado'->>'em') arquivado, (p.layout->'responsavel'->>'id') responsavel,
                (p.layout->'valor_divida') valor_divida,
                coalesce(p.layout->'visto'->>?::text, p.layout->>'visto_em') visto",
                [(string) app(AccountContext::class)->actor()->id])
            ->firstOrFail();

        $dados = [
            'id' => $id, 'nome' => $caso->nome, 'revisao' => $caso->revisao,
            'layout' => (object) array_filter(['tarefa' => $caso->tarefa, 'situacao' => $caso->situacao, 'nota' => $caso->nota], fn ($v) => $v !== null),
            'fichas' => $this->fichasDoCaso($u, $id),
            'outros_alvos' => AlvosSemDocumento::listar($u, $id),
            'arquivado' => $caso->arquivado,
        ] + $this->equipeDoCaso($u, $caso->responsavel);

        // Quem só precisa do nome (Adicionar Alvo) não pode apagar o Resultado Novo.
        if ($request->boolean('leitura')) {
            $modelo = Investigacao::where('user_id', $u)->findOrFail($id);
            // Antes de gravar o visto novo, senão nada sai como Novo. O visto é o instante anterior à
            // leitura: resultado que chega durante ela não foi mostrado. `null` no caso sem CPF ou CNPJ.
            $em = now();
            $dados['leitura'] = $this->temDocumento($modelo, $dados['fichas'])
                ? $leitura->resumo($modelo, $caso->visto, json_decode($caso->valor_divida ?? 'null', true))
                : null;
            $this->registrarLeitura($u, $id, $em);
        }

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    /** Todos os fatos da linha do tempo, para a gaveta. Não marca a leitura. */
    public function linha(LeituraDoCaso $leitura, int $id)
    {
        $u = $this->conta();
        $caso = Investigacao::where('user_id', $u)->findOrFail($id);
        $linha = $this->temDocumento($caso, $this->fichasDoCaso($u, $id))
            ? $leitura->linhaInteira($caso)
            : ['eventos' => [], 'total' => 0];

        return response()->json($linha)->header('Cache-Control', 'private, no-store');
    }

    /** A leitura do dossiê parte de CPF ou CNPJ: caso só por nome, placa ou contato não tem o que ler. */
    private function temDocumento(Investigacao $caso, iterable $fichas): bool
    {
        return collect($fichas)->pluck('documento')->push($caso->alvo_documento)->contains(fn ($d) => Documento::valido($d));
    }

    /** O Responsável só existe com outro membro na conta. Fora dos membros atuais, vale o titular. */
    private function equipeDoCaso(int $u, ?string $responsavel): array
    {
        $membros = $this->membros();
        if (count($membros) < 2) {
            return [];
        }
        $id = isset($membros[(int) $responsavel]) ? (int) $responsavel : $u;

        return [
            'responsavel' => ['id' => $id, 'nome' => $membros[$id]],
            'membros' => array_map(fn ($id, $nome) => compact('id', 'nome'), array_keys($membros), $membros),
        ];
    }

    /**
     * Arquivar, Desarquivar, Definir Responsável e Valor da Dívida. Marcas do caso fora da revisão do
     * quadro, como o `visto`: gravam quem mudou e quando, e nenhuma edição em outra aba as apaga (`salvar`).
     * Arquivar não apaga nada, não para consulta e o caso continua abrindo pelo link.
     */
    public function gerir(Request $request, int $id)
    {
        $u = $this->conta();
        $dados = $request->validate([
            'arquivado' => [Rule::requiredIf(! $request->hasAny(['responsavel', 'valor_divida'])), 'boolean'],
            'responsavel' => 'sometimes|integer',
            'valor_divida' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000',
                function ($atributo, $valor, $falhar) {
                    if (! is_int($valor)) {
                        $falhar('Informe um valor inteiro em centavos.');
                    }
                }],
        ]);
        Investigacao::where('user_id', $u)->findOrFail($id, ['id']);
        $membros = $this->membros();
        if (isset($dados['responsavel']) && (count($membros) < 2 || ! isset($membros[$dados['responsavel']]))) {
            throw ValidationException::withMessages(['responsavel' => 'Escolha um membro da conta.']);
        }
        $marca = ['por' => app(AccountContext::class)->actor()->id, 'em' => now()->toISOString()];
        $novo = isset($dados['responsavel']) ? ['responsavel' => ['id' => (int) $dados['responsavel']] + $marca] : [];
        $sai = [];
        if (array_key_exists('arquivado', $dados)) {
            $dados['arquivado'] ? $novo['arquivado'] = $marca : $sai[] = 'arquivado';
        }
        if (array_key_exists('valor_divida', $dados)) {
            $dados['valor_divida'] === null ? $sai[] = 'valor_divida'
                : $novo['valor_divida'] = ['centavos' => (int) $dados['valor_divida']] + $marca;
        }
        [$antes, $layout] = DB::transaction(function () use ($u, $id, $novo, $sai) {
            // A trava põe em fila duas gestões do mesmo caso, para o Rastro comparar com o valor certo.
            Investigacao::where('user_id', $u)->lockForUpdate()->findOrFail($id, ['id']);
            $ler = fn () => json_decode(DB::table('investigacao_painel')->where(['user_id' => $u, 'investigacao_id' => $id])->value('layout') ?? '{}', true);
            $antes = $ler();
            DB::statement('
                insert into investigacao_painel (user_id, investigacao_id, layout)
                values (?, ?, ?::jsonb)
                on conflict (user_id, investigacao_id) do update
                    set layout = (investigacao_painel.layout - ?::text[]) || excluded.layout
            ', [$u, $id, json_encode((object) $novo, JSON_THROW_ON_ERROR), '{'.implode(',', $sai).'}']);

            return [$antes, $ler()];
        });
        $this->rastrearGestao($u, $id, $antes, $layout);

        return response()->json(['arquivado' => $layout['arquivado']['em'] ?? null, 'valor_divida' => $layout['valor_divida'] ?? null]
            + $this->equipeDoCaso($u, isset($layout['responsavel']['id']) ? (string) $layout['responsavel']['id'] : null));
    }

    /** Só o que mudou de fato entra no Rastro: repetir o mesmo valor não gera registro. */
    private function rastrearGestao(int $u, int $id, array $antes, array $depois): void
    {
        if (isset($antes['arquivado']) !== isset($depois['arquivado'])) {
            TrilhaConta::registrarCaso($u, $id, isset($depois['arquivado']) ? TrilhaConta::CASO_ARQUIVADO : TrilhaConta::CASO_DESARQUIVADO);
        }
        $responsavel = $depois['responsavel']['id'] ?? null;
        // Sem escolha gravada, o responsável é o dono da conta.
        if ($responsavel !== null && (int) $responsavel !== (int) ($antes['responsavel']['id'] ?? $u)) {
            TrilhaConta::registrarCaso($u, $id, TrilhaConta::CASO_RESPONSAVEL, ['responsavel_id' => (int) $responsavel]);
        }
        $centavos = $depois['valor_divida']['centavos'] ?? null;
        if ($centavos !== ($antes['valor_divida']['centavos'] ?? null)) {
            TrilhaConta::registrarCaso($u, $id, TrilhaConta::CASO_VALOR_DIVIDA, ['centavos' => $centavos]);
        }
    }

    private function fichasDoCaso(int $u, int $id)
    {
        return DB::table('investigacao_pessoa as ip')
            ->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
            ->where(['ip.user_id' => $u, 'ip.investigacao_id' => $id, 'p.user_id' => $u])
            ->orderByDesc('ip.raiz')->orderByDesc('ip.created_at')->orderBy('p.id')
            ->get(['p.id', 'p.nome', 'p.documento', 'ip.raiz']);
    }

    public function caso(AcervoInvestigativo $acervo, int $id)
    {
        $u = $this->conta();
        $caso = $acervo->abrir($u, $id);
        $this->registrarLeitura($u, $id);
        // O quadro devolve o layout inteiro ao salvar. As marcas do caso ficam de fora dele.
        unset($caso['layout']->visto_em, $caso['layout']->visto, $caso['layout']->arquivado, $caso['layout']->responsavel,
            $caso['layout']->valor_divida);
        $caso['fichas'] = $this->fichasDoCaso($u, $id);

        return response()->json($caso)->header('Cache-Control', 'private, no-store');
    }

    public function ligacoes(AcervoInvestigativo $acervo, int $id)
    {
        $u = $this->conta();
        $dados = $acervo->ligacoes($u, $id);
        $dados['fichas'] = $this->fichasDoCaso($u, $id);
        $dados['outros_alvos'] = AlvosSemDocumento::listar($u, $id);

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
    }

    // Uma ficha incluída no caderno não é evidência de vínculo no grafo.
    public function adicionar(Request $request, AcervoInvestigativo $acervo, CadastroPessoaEstudio $cadastro, int $id)
    {
        $u = $this->conta();
        $dados = $request->validate(['pessoa' => 'required|integer']);
        $cadastro->adicionar($u, $id, $dados['pessoa']);

        return $this->caso($acervo, $id);
    }

    public function perfil(int $id, AcervoInvestigativo $acervo, CatalogoFontesAvulsas $catalogo, ImovelEstudio $imoveis)
    {
        $u = $this->conta();
        $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail();
        if (request()->boolean('somente_locais')) {
            return response()->json($acervo->perfil($u, $pessoa, somenteLocais: true))->header('Cache-Control', 'private, no-store');
        }
        $entrada = request()->validate(['caso' => 'nullable|integer|min:1']);
        $dados = $acervo->perfil($u, $pessoa, casoSelecionado: $entrada['caso'] ?? null);
        $dados['bens'] = $imoveis->cartoes($u, $pessoa->documento);
        $dados['locais'] = $this->locaisCnd($dados['rede'], $pessoa->documento, $u);
        $dados['marcas'] = collect($dados['rede']['arestas'])
            ->flatMap(fn ($aresta) => array_merge([$aresta['fonte'] ?? $aresta['origem'] ?? null], $aresta['fontes'] ?? []))
            ->filter(fn ($chave) => is_string($chave) && preg_match('/^[a-z0-9_]+$/D', $chave))
            ->unique()->mapWithKeys(fn ($chave) => [$chave => $this->marcaFonte($catalogo, $chave)]);

        $estado = json_decode($pessoa->perfil);

        return response()->json($dados + ['estado' => $estado, 'visita' => $estado->{'visita_'.auth()->id()} ?? null, 'revisao' => $pessoa->perfil_revisao])->header('Cache-Control', 'private, no-store');
    }

    /** Satélite do endereço da ficha. A fachada é outra imagem paga: só vem quando a pessoa abre o endereço. */
    public function localizacao(Request $request, int $id, string $token, PreviaLocalizacao $previas)
    {
        abort_unless(DB::table('pessoas')->where(['user_id' => $this->conta(), 'id' => $id])->exists(), 404);
        abort_if(($previa = $previas->resolverPorToken($token, $request->boolean('fachada'))) === null, 404);

        return response()->json($previa)->header('Cache-Control', 'private, no-store');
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
                $locais[$uf] = $fonte->aplicavelPara($alvo) ? $this->localCnd('cnd_estadual', $uf) : null;
            }
            $id = $uf.'/'.mb_strtolower($municipio);
            if ($municipio !== '' && ! array_key_exists($id, $locais)) {
                $locais[$id] = app(CndMunicipalFonte::class)->aplicavelPara($alvo + ['municipio' => $municipio])
                    ? $this->localCnd('cnd_municipal', $uf, $municipio) : null;
            }
        }

        return array_values(array_filter($locais));
    }

    /** A linha da CND na ficha: o lugar por extenso e o brasão do estado ou da prefeitura. */
    private function localCnd(string $chave, string $uf, ?string $municipio = null): array
    {
        $local = ['uf' => $uf] + ($municipio === null ? [] : ['municipio' => $municipio]);

        return ['chave' => $chave] + $local + [
            'nome' => $municipio === null ? Uf::nome($uf) : $municipio.'/'.$uf,
            'marca' => $this->marca(MarcaCnd::para($chave, $local) ?? []),
        ];
    }

    public function salvarPerfil(int $id, Request $request, FichaPessoa $fichas, LeituraDaFicha $leitura, \App\Services\Investigacao\IdentificacaoDaPessoa $identificacao)
    {
        $u = $this->conta();
        if ($request->boolean('visita')) {
            // A visita não muda a revisão: abrir o Histórico não pode recusar a edição de outra janela.
            abort_unless(DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])
                ->update(['perfil->visita_'.auth()->id() => now()->toISOString()]), 404);

            return response()->json((object) []);
        }
        $dados = $request->validate(['revisao' => 'required|integer|min:0', 'nota' => 'nullable|string|max:10000', 'nome_escolhido' => 'sometimes|nullable|string|max:255',
            'campos_escolhidos' => 'sometimes|array|max:40', 'campos_escolhidos.*' => 'nullable|string|max:255',
            'desfazer' => 'sometimes|boolean', 'tentativa' => 'nullable|string|max:255', 'marcas' => 'present|array|max:500', 'marcas.*' => 'string|in:confirmado,descartado,sem_resposta']);
        $q = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id]);
        $pessoa = $q->firstOrFail(['perfil', 'documento']);
        $anterior = json_decode($pessoa->perfil ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $escolhas = $dados['campos_escolhidos'] ?? [];
        $guardadas = $anterior['campos_escolhidos'] ?? [];
        // Só confere o que mudou: a tela reenvia as escolhas antigas a cada anotação.
        $novas = array_filter($escolhas, fn ($valor, $campo) => $valor !== null
            && $valor !== ($campo === 'nome' ? $anterior['nome_escolhido'] ?? null : $guardadas[$campo] ?? null), ARRAY_FILTER_USE_BOTH);
        if ($novas) {
            $valores = $leitura->valoresDaIdentidade(
                $fichas->paraDocumento($u, $pessoa->documento, comIndicadores: true, comBlocos: true, comCruzamentos: true),
                $identificacao->daFicha($u, $pessoa->documento));
            foreach ($novas as $campo => $valor) {
                abort_unless(in_array($valor, $valores[$campo] ?? [], true), 422, 'Escolha um dos valores que as fontes trouxeram.');
            }
        }
        // O nome já tem lugar próprio, lido no topo da ficha.
        if (array_key_exists('nome', $escolhas)) {
            $dados['nome_escolhido'] = $escolhas['nome'];
            unset($escolhas['nome']);
        }
        if ($escolhas) {
            $dados['campos_escolhidos'] = array_filter(array_replace($guardadas, $escolhas), fn ($valor) => $valor !== null);
        } else {
            unset($dados['campos_escolhidos']);
        }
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
        // As escolhas e as visitas continuam guardadas quando só a nota ou uma marca muda.
        $perfil = json_encode(['nota' => $dados['nota'] ?? '', 'marcas' => $dados['marcas'], 'tentativas' => $tentativas]
            + array_intersect_key($dados, ['nome_escolhido' => true, 'campos_escolhidos' => true]) + $anterior, JSON_THROW_ON_ERROR);
        abort_if(strlen($perfil) > 150000, 422);
        $revisao = $dados['revisao'] + 1;
        abort_unless($q->where('perfil_revisao', $dados['revisao'])->update(['perfil' => $perfil, 'perfil_revisao' => $revisao]), 409, 'Perfil alterado em outra janela. Reabra a ficha antes de editar.');

        return response()->json(compact('revisao', 'tentativas'))->header('Cache-Control', 'private, no-store');
    }

    public function ficha(int $id, FichaPessoa $fichas, CatalogoFontesAvulsas $catalogo, ImovelEstudio $imoveis)
    {
        $u = $this->conta();
        $p = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail(['id', 'nome', 'documento']);
        $origens = DB::table('pessoa_origens as o')->leftJoin('investigacoes as i', fn ($join) => $join->on('o.investigacao_id', '=', 'i.id')->where('i.user_id', $u))
            ->leftJoin('consulta_resultados as r', function ($join) use ($u) {
                // A origem `processo` guarda o id do processo, não de um resultado de consulta.
                $join->on(DB::raw('r.id::text'), '=', 'o.referencia')->whereNull('o.investigacao_id')->where('o.tipo', '<>', 'processo')
                    ->whereIn('r.consulta_lote_id', DB::table('consulta_lotes')->where('user_id', $u)->select('id'));
            })->leftJoin('consulta_lotes as l', fn ($join) => $join->on('l.id', '=', 'r.consulta_lote_id')->where('l.user_id', $u))
            ->leftJoin('pessoas as p', fn ($join) => $join->on('o.partida', '=', 'p.id')->where('p.user_id', $u))->where(['o.user_id' => $u, 'o.pessoa_id' => $id])->latest('o.created_at')->latest('o.id')
            ->get(['p.id as partida_id', 'l.id as lote', 'o.fonte', 'o.tipo', 'o.papel', 'o.created_at', 'i.nome', 'o.investigacao_id', 'p.nome as partida', 'p.documento as partida_doc']);
        $origens = $origens->reject(fn ($o) => is_string($o->fonte) && ! FonteSensivel::visivelNoEstudio($o->fonte))->values();
        $procedencia = app(LigadosDaPessoa::class)->procedencia($p, $origens);
        $f = $fichas->paraDocumento($u, $p->documento, comIndicadores: true, comBlocos: true, comCruzamentos: true);
        // Os registros das sanções só vão na resposta mais recente de cada fonte, a única que a tela abre.
        $vistas = [];
        $dados = $this->resumoFicha($f, $p->documento) + array_intersect_key($f, ['credito_reunido' => true, 'cruzamentos' => true]) + [
            'historico' => collect($f['historico'])->map(function ($h) use (&$vistas) {
                $campos = ['chave', 'origem', 'estado', 'resultado_rotulo', 'resumo', 'apoio', 'credito', 'divida', 'indicador', 'consultado_em', 'detalhes_url', 'comprovante_url', 'comprovante_estado'];
                if (! isset($vistas[$h['chave']])) {
                    $campos[] = 'sancao';
                }
                $vistas[$h['chave']] = true;

                return array_intersect_key($h, array_flip($campos));
            })];

        $dados['bens'] = $imoveis->cartoes($u, $p->documento);
        // Só na ficha aberta por quem está logado na conta: não vai ao PDF nem à lista.
        $dados['informados'] = app(\App\Services\Investigacao\IdentificacaoDaPessoa::class)->daFicha($u, $p->documento);
        $perfil = json_decode(DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->value('perfil') ?? '{}', true) ?: [];
        $escolhas = ($perfil['campos_escolhidos'] ?? []) + array_filter(['nome' => $perfil['nome_escolhido'] ?? null]);
        $dados['leitura'] = app(LeituraDaFicha::class)->montar($u, $p, $f, $dados['bens'], $origens, $escolhas, $dados['informados']);

        $marcas = collect($dados['historico'])->pluck('chave')->merge($origens->pluck('fonte'))
            ->filter(fn ($chave) => is_string($chave) && preg_match('/^[a-z0-9_]+$/D', $chave))
            ->unique()->mapWithKeys(fn ($chave) => [$chave => $this->marcaFonte($catalogo, $chave)]);

        // A aba Resumo da ficha abre o caso da pessoa; o alvo do caso vem primeiro.
        $casos = $this->casosDaPessoa($u)->where('ip.pessoa_id', $id)
            ->orderByDesc('ip.raiz')->orderByDesc('i.updated_at')->orderByDesc('i.id')->get(['i.id', 'i.nome']);

        $acompanhada = ! empty(app(LigadosDaPessoa::class)->monitoradas()[$p->documento]['desde']);

        return response()->json(compact('p', 'origens', 'dados', 'marcas', 'casos', 'procedencia', 'acompanhada'))->header('Cache-Control', 'private, no-store');
    }

    /** A ficha em PDF: o mesmo perfil e o mesmo histórico da tela, com os comprovantes anexados. */
    public function fichaPdf(int $id, AcervoInvestigativo $acervo, FichaPessoa $fichas, Ficha $pdf)
    {
        $u = $this->conta();
        // Medida com 40 imóveis, 12 veículos e 10 comprovantes: 14 s de CPU. O teto segura o pior caso na requisição.
        set_time_limit(120);
        $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail();
        $f = $fichas->paraDocumento($u, $pessoa->documento, comIndicadores: true, comBlocos: true);
        $conteudo = $pdf->gerar($u, $pessoa, $acervo->perfil($u, $pessoa), $this->resumoFicha($f, $pessoa->documento)
            + array_intersect_key($f, ['credito_reunido' => true, 'historico' => true]));
        $nome = (strlen(Documento::normalizar($pessoa->documento)) === 11 ? 'ficha-pessoa-' : 'ficha-empresa-').Documento::normalizar($pessoa->documento).'.pdf';

        return response($conteudo, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nome.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Topo da ficha, igual na tela e no PDF. */
    private function resumoFicha(array $f, string $documento): array
    {
        return ['resumo' => $f['resumo'], 'renda' => ($f['renda']['estado'] === 'Consultado' ? ($f['renda']['dados']['renda_presumida'] ?? null) : null), 'situacao' => $f['situacao'],
            'obito' => $f['obitos'] !== [] ? 'Óbito registrado' : (($f['cpf']['dados']['consta_obito'] ?? null) === false ? 'Sem registro de óbito' : null),
            'identidade' => strlen($documento) === 11 ? $f['campos_estudio']
                : collect($f['identidade'])->pluck('itens')->collapse()->uniqueStrict()->values()];
    }

    public function marcaFonte(CatalogoFontesAvulsas $catalogo, string $chave): array
    {
        if ($marca = config("orgaos.estudio.{$chave}")) {
            return $this->marca($marca);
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
        if (($fonte['estado'] ?? null) === 'restrita') {
            return $fonte['estado_label'];
        }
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

        // O número das grátis do dia fica na faixa da gaveta. A linha mostra só a forma curta.
        if ($cap = $fonte['cap_gratuito'] ?? null) {
            return $cap['restantes'] > 0 ? 'Grátis' : 'Grátis Volta Amanhã';
        }
        if ($fonte['preco'] <= 0) {
            return ($fonte['incluso_no_plano'] ?? false) ? 'Incluso no plano' : 'Grátis';
        }

        return $valor;
    }

    private function camposRestricao(array $fonte): array
    {
        return ($fonte['estado'] ?? null) === 'restrita'
            ? array_intersect_key($fonte, array_flip(['estado', 'estado_label', 'pedir_acesso_url', 'nome']))
            : [];
    }

    private function ofertasEspeciais(array $itens): array
    {
        $ofertas = [];
        $credito = [
            'chave' => FonteSensivel::CREDITO_COMPLETO, 'nome' => 'Crédito Completo', 'grupo' => 'Crédito e restrições',
            'categoria' => 'credito', 'marca' => [], 'tipos' => ['PF', 'PJ'], 'descricao' => 'Dívidas e Score, sem Repetir',
        ];
        $serasa = collect($itens)->firstWhere('chave', 'serasa');
        if (FonteSensivel::restrita(FonteSensivel::CREDITO_COMPLETO) && ($serasa['estado'] ?? null) === 'restrita') {
            $ofertas[] = $credito + FonteSensivel::ofertaRestrita($credito['nome']) + ['disponivel' => false];
        } elseif (($serasa['estado'] ?? null) === 'disponivel') {
            $ofertas[] = $credito + ['estado' => 'disponivel', 'disponivel' => true];
        }

        return $ofertas;
    }

    /** Uma instância por requisição: `camposEscolher()` roda em cada fonte do catálogo. */
    private function catalogoDoMotivo(): CatalogoFontesAvulsas
    {
        return $this->catalogoDoMotivo ??= app(CatalogoFontesAvulsas::class);
    }

    private function camposEscolher(array $f): array
    {
        return array_diff_key($this->camposRestricao($f), ['nome' => true]) + [
            'descricao' => match ($f['chave'] ?? null) {
                'credito_score_pf', 'credito_score_pj' => 'Score e negativações da Boa Vista.',
                'serasa' => 'Dívidas, score e motivo.',
                'quod_restritivo_acoes' => 'Dívidas e cobranças.',
                'renda_presumida' => 'Estimativa de renda para CPF.',
                'cadastro_quod' => 'Cadastro e contatos associados ao documento.',
                default => $f['descricao'] ?? '',
            },
            'valor' => $f['preco_sob_consulta'] ? null : ($f['preco'] ?? null),
            'minimo' => (bool) $f['preco_a_partir_de'],
            'motivo' => $this->catalogoDoMotivo()->pedeMotivoDeEmpresa($f['chave'] ?? ''),
            'requisitos' => $f['requisitos_alvo'] ?? [],
            'pf' => $f['requisitos_pf'] ?? [],
            'tipos' => $f['tipos_pessoa'] ?: ($f['tipos_pessoa_planejados'] ?? []),
        ];
    }

    public function catalogo(int $id, CatalogoFontesAvulsas $catalogo, Request $request)
    {
        $u = $this->conta();
        $doc = DB::table('pessoas')->where(['user_id' => $u, 'id' => $id])->firstOrFail()->documento;

        return $this->catalogoPorTipo($catalogo, $u, strlen($doc) === 11 ? 'PF' : 'PJ', $doc, $request->boolean('familias'), $request->boolean('fechadas'));
    }

    private function catalogoPorTipo(CatalogoFontesAvulsas $catalogo, int $conta, string $tipo, ?string $doc, bool $familias, bool $fechadas = false)
    {
        $itens = [];
        $registry = app(FonteRegistry::class);
        $url = fn (string $chave) => $doc === null ? null : '/app/consultas?'.http_build_query(['documento' => $doc, 'fonte' => $chave]);
        foreach ($this->gruposConsultas($catalogo, $conta, $tipo) as $categoria => $grupo) {
            foreach ($grupo['fontes'] as $f) {
                $chave = $f['chave'];
                // Só o Início tem uma linha desabilitada para Veículos em manutenção.
                $pausada = $familias && $chave === 'historico_veicular' && $f['estado'] === 'manutencao';
                $fonte = $registry->get($chave);
                if (! $f['selecionavel'] && ! $pausada && $f['estado'] !== 'restrita') {
                    // A ficha mostra a categoria inteira: a que espera o depósito e a fora do ar vêm fechadas, com o motivo.
                    if (! $fechadas || $fonte === null || ! in_array($f['estado'], ['indisponivel', 'manutencao'], true)
                        || $fonte instanceof FonteDaTelaPropria || $fonte instanceof RegistradoresCadeiaDominialFonte
                        || ! in_array($tipo, $f['tipos_pessoa'], true)) {
                        continue;
                    }
                    if ($f['motivo_manutencao'] === ExigeDeposito::MOTIVO) {
                        $f['estado'] = 'deposito';
                    }
                }
                $itens[] = $this->camposEscolher($f) + [
                    'nome' => $f['nome'], 'preco_label' => $pausada ? $f['estado_label'] : $this->precoVitrine($f),
                    'grupo' => $grupo['label'], 'categoria' => $categoria, 'chave' => $chave, 'estado' => $f['estado'],
                    'cota' => $f['cota'] ?? $f['cota_cartorio'] ?? null,
                    'marca' => $this->marcaFonte($catalogo, $chave), 'esfera' => $f['esfera_label'],
                    'ufs' => EscopoUfFonte::ufsDe($chave), 'url' => $f['selecionavel'] ? $url($chave) : null,
                    'graus' => $fonte instanceof FonteProcessual && $fonte->aceitaBuscaPorDocumento() ? $fonte->grausAtendidos() : null,
                ];
            }
        }
        $ator = FonteSensivel::ator();
        $busca = app(FontesInvestigacaoCompleta::class)->ofertaBuscaNacional($ator->accountOwner());
        if ($busca !== null) {
            $busca += [
                'estado' => 'disponivel',
                'preco_sob_consulta' => false, 'preco_a_partir_de' => false, 'tipos_pessoa' => ['PF', 'PJ'],
            ];
            $itens[] = $this->camposEscolher($busca) + [
                'nome' => $busca['titulo'], 'preco_label' => $this->precoVitrine($busca),
                'grupo' => 'Processos', 'categoria' => 'processos', 'chave' => $busca['chave'], 'estado' => $busca['estado'],
                'cota' => $busca['cota'] ?? null, 'marca' => $this->marcaFonte($catalogo, $busca['chave']),
                'esfera' => 'Nacional', 'ufs' => null, 'url' => $busca['estado'] === 'restrita' ? null : $url($busca['chave']), 'graus' => null,
            ];
        }

        return response()->json([...$this->ofertasEspeciais($itens), ...$itens])->header('Cache-Control', 'private, no-store');
    }

    public function consultaLote(int $id, LoteEstudio $leitura)
    {
        $lote = ConsultaLote::where('user_id', $this->conta())->findOrFail($id);

        return response()->json($leitura->ler($lote))->header('Cache-Control', 'private, no-store');
    }

    public function resultadoLote(int $id, ResultadoPorPessoa $pessoas)
    {
        $lote = ConsultaLote::where('user_id', $this->conta())->findOrFail($id);

        return response()->json($pessoas->ler($lote))->header('Cache-Control', 'private, no-store');
    }

    public function pessoaLote(int $id, string $chave, ResultadoPorPessoa $pessoas, LoteEstudio $leitura)
    {
        $lote = ConsultaLote::where('user_id', $this->conta())->findOrFail($id);
        $linhas = $pessoas->agrupar($lote)[$chave] ?? abort(404);

        return response()->json($leitura->ler($lote, $linhas))->header('Cache-Control', 'private, no-store');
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
        $parcial = $request->boolean('resumo');
        if ($parcial) {
            $request->validate(['layout' => 'array:tarefa,situacao,nota']);
        }
        DB::transaction(function () use ($u, $id, $dados, $parcial) {
            // O resumo também pode ser editado antes da primeira abertura do quadro.
            $caso = Investigacao::where('user_id', $u)->lockForUpdate()->findOrFail($id, ['id']);
            $chave = ['user_id' => $u, 'investigacao_id' => $id];
            $query = DB::table('investigacao_painel')->where($chave);
            if ($parcial) {
                DB::table('investigacao_painel')->insertOrIgnore($chave);
            }
            // O resumo pode marcar a leitura sem tomar o bloqueio da investigação.
            $painel = $query->lockForUpdate()->firstOrFail(['layout', 'revisao']);
            $anterior = json_decode($painel->layout, true, flags: JSON_THROW_ON_ERROR);
            $layout = $dados['layout'] + ($parcial ? $anterior
                : array_intersect_key($anterior, array_flip(['visto_em', 'visto', 'arquivado', 'responsavel', 'valor_divida'])));
            $json = json_encode($layout, JSON_THROW_ON_ERROR);
            abort_if(strlen($json) > 100000, 422);
            abort_unless($query->where('revisao', $dados['revisao'])->update(['layout' => $json, 'revisao' => $dados['revisao'] + 1]), 409, 'Este caso mudou em outra janela. Reabra antes de editar.');
            if (filled($layout['nota'] ?? null) && blank($anterior['nota'] ?? null)) {
                TrilhaConta::registrarCaso($u, $id, TrilhaConta::CASO_ANOTACAO_CRIADA);
            }
            $caso->touch();
        });

        return response()->json(['revisao' => $dados['revisao'] + 1]);
    }
}
