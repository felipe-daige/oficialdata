<?php

namespace App\Services\Consultas;

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Patrimonio\OfertasPatrimonio;
use App\Support\Bem;
use App\Support\Cnpj;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Você já consultou" da etapa Alvos: matrícula, telefone, e-mail ou placa que o usuário JÁ
 * pesquisou, lidos do `_alvo_contexto` dos resultados. Sem tabela própria (medido em 2026-10-06:
 * 31 identificadores no banco todo). docs/produtos/consulta-cnpj/historico-por-identificador.md
 *
 * 🔴 O contexto também guarda o telefone e o e-mail DA PESSOA (dados PF do alvo). Só conta como
 * "consultado" quando o bloco da fonte que pesquisa aquele identificador está no resultado.
 */
class HistoricoPorIdentificador
{
    public const MAX_GRUPOS = 5;

    private const FONTES = [
        'matricula' => ['registradores_matricula', 'registradores_certidao'],
        'telefone' => ['titular_telefone'],
        'email' => ['titular_email'],
        'placa' => ['confirmacao_veicular'],
    ];

    private const CHAVE = [
        'matricula' => 'imovel_matricula',
        'telefone' => 'telefone',
        'email' => 'email',
        'placa' => 'placa',
    ];

    private const DADOS = [
        'matricula' => ['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'],
        'telefone' => ['telefone'],
        'email' => ['email'],
        'placa' => ['placa'],
    ];

    /** Oferta que o "Consultar" de um bem achado usa — a mesma do canvas e do dossiê de bens. */
    private const OFERTA_DO_BEM = [
        'matricula' => 'registradores_matricula',
        'placa' => 'confirmacao_veicular',
    ];

    public function __construct(
        private EntitlementService $entitlements,
        private OfertasPatrimonio $ofertas,
    ) {}

    /** @return array{tipo: string, valor: string}|null */
    public static function classificar(string $termo): ?array
    {
        $t = trim($termo);
        if ($t === '') {
            return null;
        }
        if (str_contains($t, '@')) {
            $email = mb_strtolower($t);

            return filter_var($email, FILTER_VALIDATE_EMAIL) ? ['tipo' => 'email', 'valor' => $email] : null;
        }
        $placa = strtoupper((string) preg_replace('/[\s-]/', '', $t));
        if (preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $placa)) {
            return ['tipo' => 'placa', 'valor' => $placa];
        }
        if (preg_match('/^[\d.\/\-\s()+]+$/', $t)) {
            $d = (string) preg_replace('/\D/', '', $t);
            if (strlen($d) >= 12 && str_starts_with($d, '55')) {
                $d = substr($d, 2);
            }
            // 0 de tronco ("067…"): 11 ou 12 dígitos começando em 0 viram o DDD + número.
            if ((strlen($d) === 11 || strlen($d) === 12) && str_starts_with($d, '0')) {
                $d = substr($d, 1);
            }
            if (strlen($d) === 10 || strlen($d) === 11) {
                return ['tipo' => 'telefone', 'valor' => $d];
            }

            return $d !== '' && strlen($d) <= 9 ? ['tipo' => 'matricula', 'valor' => $d] : null;
        }
        if (preg_match('/^[A-Za-z0-9.\/-]{1,20}$/', $t) && preg_match('/\d/', $t)) {
            return ['tipo' => 'matricula', 'valor' => strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $t))];
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function buscar(User $user, string $termo): array
    {
        $c = self::classificar($termo);
        if ($c === null) {
            return [];
        }

        $expr = "consulta_resultados.resultado_dados->'_alvo_contexto'->>'".self::CHAVE[$c['tipo']]."'";
        $normalizado = match ($c['tipo']) {
            'email' => "lower(trim({$expr}))",
            'placa' => "upper(regexp_replace({$expr}, '[[:space:]-]', '', 'g'))",
            // DDI 55 e 0 de tronco saem nos dois lados (PHP e SQL), senão "067…" nunca casa.
            'telefone' => "regexp_replace(regexp_replace(regexp_replace({$expr}, '[^0-9]', '', 'g'), '^55([0-9]{10,11})$', '\\1'), '^0([0-9]{10,11})$', '\\1')",
            default => "upper(regexp_replace({$expr}, '[^0-9A-Za-z]', '', 'g'))",
        };

        $lotes = $this->lotesVisiveis($user);

        $linhas = ConsultaResultado::query()
            ->with(['lote:id,created_at', 'participante:id,razao_social', 'cliente:id,nome,razao_social'])
            ->whereIn('consulta_lote_id', $lotes)
            ->whereRaw('jsonb_exists_any(consulta_resultados.resultado_dados, ?::text[])', ['{'.implode(',', self::FONTES[$c['tipo']]).'}'])
            ->whereRaw("{$normalizado} = ?", [$c['valor']])
            ->orderByDesc('consulta_lote_id')
            ->limit(200)
            ->get();

        $grupos = [];
        foreach ($linhas as $r) {
            $ctx = (array) ($r->resultado_dados['_alvo_contexto'] ?? []);
            $dados = array_filter(
                array_intersect_key($ctx, array_flip(self::DADOS[$c['tipo']])),
                fn ($v) => is_string($v) && $v !== '',
            );
            $chave = $c['tipo'].'|'.$c['valor'].'|'.mb_strtoupper(($dados['imovel_cartorio'] ?? '').'|'.($dados['imovel_municipio'] ?? '').'|'.($dados['imovel_uf'] ?? ''));
            if (isset($grupos[$chave])) {
                continue; // ordenado do mais recente: o primeiro de cada grupo vence
            }
            $fonte = collect(self::FONTES[$c['tipo']])->first(fn ($f) => array_key_exists($f, (array) $r->resultado_dados));
            $grupos[$chave] = [
                'tipo' => $c['tipo'],
                'identificador' => $c['valor'],
                'rotulo' => self::rotulo($c['tipo'], $c['valor'], $dados),
                'fonte' => $fonte,
                'fonte_nome' => NomeFonte::de($fonte),
                'consultado_em' => optional($r->lote?->created_at)->toDateString(),
                'lote_id' => (int) $r->consulta_lote_id,
                'alvo_ref' => $r->participante_id ? 'participante:'.$r->participante_id : ($r->cliente_id ? 'cliente:'.$r->cliente_id : null),
                'alvo_nome' => $r->participante?->razao_social ?: ($r->cliente?->razao_social ?: $r->cliente?->nome),
                'dados' => $dados,
            ];
            if (count($grupos) >= self::MAX_GRUPOS) {
                break;
            }
        }

        return array_values($grupos);
    }

    /** A lista de Casos também precisa dos lotes que ainda estão em andamento. */
    public function resultadosEstudio(User $user): Builder
    {
        $conta = $user->id;

        return ConsultaResultado::query()->from('consulta_resultados as r')
            ->select(['r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em', 'r.created_at'])
            // Uma chave primária por resultado. Evita varrer a carteira para cada linha quando
            // o PostgreSQL subestima o número de lotes da conta. O escopo abaixo é obrigatório.
            ->leftJoinLateral(DB::table('participantes')->select('user_id', 'documento', 'razao_social')
                ->whereColumn('id', 'r.participante_id')->limit(1), 'p')
            ->leftJoinLateral(DB::table('clientes')->select('user_id', 'documento', 'razao_social', 'nome')
                ->whereColumn('id', 'r.cliente_id')->limit(1), 'c')
            ->whereIn('r.consulta_lote_id', $this->lotesVisiveis($user))
            ->where(fn ($q) => $q->whereNull('r.participante_id')->orWhere('p.user_id', $conta))
            ->where(fn ($q) => $q->whereNull('r.cliente_id')->orWhere('c.user_id', $conta));
    }

    public static function documentoEstudio(): string
    {
        return Documento::sqlChave("coalesce(nullif(r.alvo_documento, ''), p.documento, c.documento, r.resultado_dados->'_alvo_contexto'->>'documento')");
    }

    /** Lotes que ainda podem estar só no pivot, antes do primeiro resultado. */
    public function alvosEmConsultaEstudio(User $user, array $docs): Builder
    {
        $documento = Documento::sqlChave('coalesce(p.documento, c.documento)');

        return $this->lotesVisiveis($user)->whereIn('consulta_lotes.status', [
            ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO,
        ])->leftJoin('consulta_lote_participantes as lp', 'lp.consulta_lote_id', 'consulta_lotes.id')
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', 'lp.participante_id')->where('p.user_id', $user->id))
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', 'consulta_lotes.cliente_id')->where('c.user_id', $user->id)->whereNull('lp.participante_id'))
            ->whereIn(DB::raw($documento), $docs)->selectRaw("$documento as documento");
    }

    /** Mesmo recorte do histórico: a busca nunca mostra o que o histórico esconde. */
    public function lotesVisiveis(User $user)
    {
        $retencao = $this->entitlements->retencaoMeses($user);

        return ConsultaLote::query()
            ->where('consulta_lotes.user_id', $user->id)
            ->deConsulta()
            ->whereDoesntHave('cliente', fn ($q) => $q->where('is_empresa_propria', true))
            ->when($retencao !== null, fn ($q) => $q->where('consulta_lotes.created_at', '>=', now()->subMonths($retencao)))
            ->select('consulta_lotes.id');
    }

    /**
     * "Encontrado em consultas": o identificador que uma consulta DESCOBRIU, sem o usuário tê-lo
     * digitado — matrícula da pesquisa prévia, placa e empresa achadas no nome de alguém, telefone
     * e e-mail da ficha investigativa. Separado de {@see self::buscar()} de propósito: "eu
     * pesquisei" e "apareceu num resultado" são afirmações diferentes. Decisão do Felipe,
     * 2026-10-08. docs/produtos/consulta-cnpj/historico-por-identificador.md
     *
     * @return list<array<string, mixed>>
     */
    public function encontrados(User $user, string $termo): array
    {
        $digitos = (string) preg_replace('/\D/', '', $termo);
        $c = strlen($digitos) === 14 && preg_match('/^[\d.\/\-\s]+$/', trim($termo)) && Cnpj::valido($digitos)
            ? ['tipo' => 'empresa', 'valor' => $digitos]
            : self::classificar($termo);

        if ($c === null) {
            return [];
        }

        $itens = in_array($c['tipo'], ['telefone', 'email'], true)
            ? $this->contatosDaFicha($user, $c['tipo'], $c['valor'])
            : $this->bensAchados($user, $c['tipo'], $c['valor']);

        return array_slice($itens, 0, self::MAX_GRUPOS);
    }

    /** @return list<array<string, mixed>> */
    private function bensAchados(User $user, string $tipo, string $valor): array
    {
        $retencao = $this->entitlements->retencaoMeses($user);

        $bens = BemEncontrado::doUsuario($user->id)
            ->when($retencao !== null, fn ($q) => $q->where('consultado_em', '>=', now()->subMonths($retencao)))
            // A placa confirmada pela placa é o que o usuário DIGITOU: já sai em "Você já consultou".
            ->whereNotIn('fonte', self::FONTES[$tipo] ?? [])
            ->tap(fn ($q) => match ($tipo) {
                'matricula' => $q->whereIn('tipo', Bem::TIPOS_IMOVEL_COM_MATRICULA)
                    ->whereRaw("upper(regexp_replace(coalesce(detalhes->>'matricula', ''), '[^0-9A-Za-z]', '', 'g')) = ?", [$valor]),
                'placa' => $q->where('tipo', Bem::TIPO_VEICULO)
                    ->whereRaw("upper(regexp_replace(coalesce(nullif(detalhes->>'placa', ''), identificador, ''), '[^0-9A-Za-z]', '', 'g')) = ?", [$valor]),
                default => $q->where('tipo', Bem::TIPO_EMPRESA)
                    ->whereRaw("regexp_replace(coalesce(identificador, ''), '[^0-9]', '', 'g') = ?", [$valor]),
            })
            ->with(['participante:id,razao_social', 'cliente:id,nome,razao_social'])
            ->orderByDesc('consultado_em')
            ->limit(50)
            ->get();

        $itens = [];
        foreach ($bens as $bem) {
            $alvoTipo = $bem->participante_id ? 'participante' : ($bem->cliente_id ? 'cliente' : null);
            $alvoId = $bem->participante_id ?: $bem->cliente_id;
            $registro = $bem->registro() ?? [];
            // Mesma matrícula/placa/empresa achada para o mesmo alvo em duas pesquisas: uma linha.
            $chave = $tipo.'|'.$valor.'|'.mb_strtoupper((string) ($registro['cartorio'] ?? '')).'|'.$alvoTipo.':'.$alvoId;
            if (isset($itens[$chave])) {
                continue;
            }

            $oferta = isset(self::OFERTA_DO_BEM[$tipo])
                ? collect($this->ofertas->paraBem($bem, (string) $bem->alvo_documento))
                    ->first(fn ($o) => ($o['chave'] ?? null) === self::OFERTA_DO_BEM[$tipo] && ($o['disponivel'] ?? false))
                : null;

            $itens[$chave] = [
                'tipo' => $tipo,
                'identificador' => $valor,
                'rotulo' => match ($tipo) {
                    'matricula' => implode(' · ', array_filter([
                        'Matrícula '.($registro['matricula'] ?? $valor),
                        $registro['cartorio'] ?? null,
                        // O nome do cartório já traz a cidade quase sempre; UF sozinha só sem os dois.
                        $bem->municipio ? mb_convert_case(mb_strtolower($bem->municipio), MB_CASE_TITLE).($bem->uf ? '/'.$bem->uf : '')
                            : (isset($registro['cartorio']) ? null : $bem->uf),
                    ])),
                    'placa' => implode(' · ', array_filter(['Placa '.$valor, $bem->descricao])),
                    default => trim(($bem->descricao ? preg_replace('/\s*·.*$/u', '', (string) $bem->descricao).' · ' : '').Cnpj::formatar($valor)),
                },
                'fonte' => $bem->fonte,
                'fonte_nome' => NomeFonte::de($bem->fonte),
                'consultado_em' => optional($bem->consultado_em)->toDateString(),
                'alvo_nome' => $bem->participante?->razao_social ?: ($bem->cliente?->razao_social ?: $bem->cliente?->nome),
                'ver_url' => $alvoTipo ? route('app.bens.alvo', ['tipo' => $alvoTipo, 'id' => $alvoId], false) : null,
                'ver_rotulo' => 'Ver bens',
                // Link pronto da oferta (prefill do cartório já resolvido); o preço é confirmado lá.
                'consultar_url' => $oferta['url'] ?? null,
                'consultar_rotulo' => $oferta ? ($tipo === 'placa' ? 'Consultar placa' : 'Consultar matrícula') : null,
            ];
        }

        return array_values($itens);
    }

    /** @return list<array<string, mixed>> */
    private function contatosDaFicha(User $user, string $tipo, string $valor): array
    {
        $condicao = $tipo === 'telefone'
            ? "exists (select 1 from jsonb_array_elements(case when jsonb_typeof(consulta_resultados.resultado_dados->'investigativa_cpf'->'telefones') = 'array' then consulta_resultados.resultado_dados->'investigativa_cpf'->'telefones' else '[]'::jsonb end) t
                 where regexp_replace(regexp_replace(regexp_replace(t->>'numero', '[^0-9]', '', 'g'), '^55([0-9]{10,11})$', '\\1'), '^0([0-9]{10,11})$', '\\1') = ?)"
            : "exists (select 1 from jsonb_array_elements_text(case when jsonb_typeof(consulta_resultados.resultado_dados->'investigativa_cpf'->'emails') = 'array' then consulta_resultados.resultado_dados->'investigativa_cpf'->'emails' else '[]'::jsonb end) e
                 where lower(trim(e)) = ?)";

        $linhas = ConsultaResultado::query()
            ->with(['lote:id,created_at', 'participante:id,razao_social', 'cliente:id,nome,razao_social'])
            ->whereIn('consulta_lote_id', $this->lotesVisiveis($user))
            ->whereRaw("jsonb_exists(consulta_resultados.resultado_dados, 'investigativa_cpf')")
            ->whereRaw($condicao, [$valor])
            ->orderByDesc('consulta_lote_id')
            ->limit(50)
            ->get();

        $itens = [];
        foreach ($linhas as $r) {
            $ref = $r->participante_id ? 'participante:'.$r->participante_id : ($r->cliente_id ? 'cliente:'.$r->cliente_id : null);
            if (isset($itens[$ref ?? 'sem:'.$r->id])) {
                continue; // uma linha por pessoa: a ficha mais recente vence
            }
            $itens[$ref ?? 'sem:'.$r->id] = [
                'tipo' => $tipo,
                'identificador' => $valor,
                'rotulo' => self::rotulo($tipo, $valor, []),
                'fonte' => 'investigativa_cpf',
                'fonte_nome' => NomeFonte::de('investigativa_cpf'),
                'consultado_em' => optional($r->lote?->created_at)->toDateString(),
                'alvo_nome' => $r->participante?->razao_social ?: ($r->cliente?->razao_social ?: $r->cliente?->nome),
                'ver_url' => '/app/consulta/lote/'.$r->consulta_lote_id,
                'ver_rotulo' => 'Ver resultado',
                // "Consultar" = busca reversa do contato, com a pessoa da ficha como alvo. Vai pelo
                // mesmo atalho do "Consultar de novo" (confirmação com preço antes de cobrar).
                'consultar_fonte' => $tipo === 'telefone' ? 'titular_telefone' : 'titular_email',
                'alvo_ref' => $ref,
                'dados' => [$tipo => $valor],
            ];
        }

        return array_values($itens);
    }

    private static function rotulo(string $tipo, string $valor, array $dados): string
    {
        return match ($tipo) {
            'telefone' => 'Telefone '.(strlen($valor) === 11
                ? sprintf('(%s) %s-%s', substr($valor, 0, 2), substr($valor, 2, 5), substr($valor, 7))
                : sprintf('(%s) %s-%s', substr($valor, 0, 2), substr($valor, 2, 4), substr($valor, 6))),
            'email' => 'E-mail '.$valor,
            'placa' => 'Placa '.$valor,
            default => implode(' · ', array_filter([
                'Matrícula '.$valor,
                isset($dados['imovel_cartorio']) ? (ctype_digit($dados['imovel_cartorio']) ? $dados['imovel_cartorio'].'º RI' : $dados['imovel_cartorio']) : null,
                isset($dados['imovel_municipio'])
                    ? mb_convert_case(mb_strtolower($dados['imovel_municipio']), MB_CASE_TITLE).(isset($dados['imovel_uf']) ? '/'.strtoupper($dados['imovel_uf']) : '')
                    : null,
            ])),
        };
    }
}
