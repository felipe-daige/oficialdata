<?php

namespace App\Services\Admin;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\AdminActionLog;
use App\Models\AssistenteConversa;
use App\Models\ConsentLog;
use App\Models\ConsultaLote;
use App\Models\SubscriptionPlan;
use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Cadastro\CadastroOpcoesService;
use App\Services\Comercial\BonusQualificacaoService;
use App\Services\Consultas\FranquiaCota;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\EixoFranquia;
use App\Support\Documento;
use App\Support\Financeiro\TipoSaldo;
use App\Support\FonteSensivel;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\TelefoneBr;
use App\Support\TrialOferta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Os dados da ficha do cliente no admin novo, a partir do usuário DONO (docs/produtos/admin/README.md).
 *
 * A conta pode não existir: a linha de accounts nasce no primeiro acesso, e quem se cadastrou e nunca
 * entrou abre a ficha com conta nula (sem API, equipe nem cota). As listas saem com limite, para conta
 * grande nunca virar um cartão gigante: 5 consultas, 5 conversas e 10 ações do admin.
 *
 * "Hoje" e "mês" são do relógio de São Paulo: a janela sai do PHP e vai em UTC para o banco, que guarda
 * as colunas em UTC sem fuso.
 */
final class FichaClienteAdmin
{
    public const CONSULTAS = 5;

    public const CONVERSAS = 5;

    public const TRILHA = 10;

    private const PAPEIS = [
        AccountMember::PAPEL_OWNER => 'Dono',
        AccountMember::PAPEL_ADMIN => 'Administrador',
        AccountMember::PAPEL_OPERADOR => 'Operador',
        AccountMember::PAPEL_LEITURA => 'Leitura',
    ];

    public function __construct(
        private EntitlementService $entitlements,
        private FranquiaCota $franquia,
    ) {}

    /**
     * @return array{dono: User, conta: ?Account, nome: string, desde: CarbonImmutable, documento: ?string,
     *     whatsapp: ?string, telefonesConfirmados: Collection<int, User>,
     *     perfilCadastro: array{dados: array<string, mixed>, documentos: list<array{string, ?string, string, ?ConsentLog}>},
     *     pedidoTrial: ?TrialQualificacao, plano: SubscriptionPlan, plano_nome: string, saldo: ?float, consultas_hoje: int,
     *     cota: ?array{usado: int, limite: int, diaria: bool}, gasto_mes: float, pagas_mes: int,
     *     trial: array{ativo: bool, expira_em: ?CarbonImmutable, origem: ?string, usado: bool, inicio: ?CarbonImmutable, plano: ?string, dias: ?int},
     *     api: array{liberada: bool, desde: ?CarbonImmutable, pedida_em: ?CarbonImmutable, tokens: int},
     *     fontes_sensiveis: list<string>, fontes_opcoes: list<array{chave: string, nome: string, liberada_em: ?CarbonImmutable}>,
     *     assistente_liberado: bool, assistente_desde: ?CarbonImmutable, assistente_aberto: bool,
     *     assinatura: ?AccountSubscription, acordo: ?array{rotulo: string, mensalidade_centavos: ?int, termina_em: ?CarbonImmutable, vigente: bool},
     *     equipe: list<array{id: int, nome: string, papel: string, ultimo_acesso: ?CarbonImmutable, usuario: User}>,
     *     convites: int, consultas: list<array{titulo: string, detalhe: string, situacao: string, cor: string}>,
     *     conversas: list<array{id: int, titulo: string, detalhe: string}>,
     *     trilha_admin: list<array{acao: string, detalhe: string, motivo: string}>}
     */
    public function dados(User $dono): array
    {
        $agora = CarbonImmutable::now(HoraBr::FUSO);
        $conta = Account::query()->where('owner_user_id', $dono->id)->withCount('tokens')->with('members.user')->first();
        $membros = $conta === null ? collect() : $conta->members
            ->filter(fn (AccountMember $m) => $m->user !== null && $m->user_id !== $dono->id)
            ->sortBy(fn (AccountMember $m) => mb_strtolower($this->nomeDe($m->user)))
            ->values();
        $pessoas = $membros->pluck('user_id')->prepend($dono->id)->all();

        $plano = $this->entitlements->planFor($dono);
        $trial = $this->trial($dono);
        $assinatura = AccountSubscription::with('plan')->where('user_id', $dono->id)->first();
        $liberadas = (array) ($conta?->fontes_sensiveis_liberadas ?? []);

        $hoje = $agora->startOfDay();
        $mes = $agora->startOfMonth();
        $lotesDaConta = fn () => ConsultaLote::query()->whereIn('consulta_lotes.user_id', $pessoas);

        return [
            'dono' => $dono,
            'conta' => $conta,
            'nome' => $conta?->nome ?: $this->nomeDe($dono),
            'desde' => CarbonImmutable::instance($conta?->created_at ?? $dono->created_at),
            'documento' => $this->documento($dono),
            'whatsapp' => ($digitos = preg_replace('/\D/', '', (string) $dono->telefone)) !== '' ? $digitos : null,
            'telefonesConfirmados' => $this->outrosComTelefoneConfirmado($dono),
            'perfilCadastro' => $this->perfilCadastro($dono),
            'plano' => $plano,
            // No trial o plano emprestado já vem com "(trial)" no nome; o chip de trial diz o resto.
            'plano_nome' => $trial['ativo'] && $trial['plano'] !== null ? $trial['plano'] : $plano->nome,
            'saldo' => $dono->is_admin ? null : (float) $dono->credits,
            'consultas_hoje' => $lotesDaConta()->where('consulta_lotes.created_at', '>=', $hoje->utc())
                ->where('consulta_lotes.created_at', '<', $hoje->addDay()->utc())->count(),
            'cota' => $conta === null ? null : $this->cota($dono),
            'gasto_mes' => $this->gastoNoMes($dono, $mes),
            'pagas_mes' => $lotesDaConta()->where('creditos_cobrados', '>', 0)
                ->where('consulta_lotes.created_at', '>=', $mes->utc())->where('consulta_lotes.created_at', '<', $mes->addMonth()->utc())->count(),
            'trial' => $trial,
            'pedidoTrial' => $conta ? app(BonusQualificacaoService::class)->daConta($dono) : null,
            'api' => [
                'liberada' => $conta?->api_liberada_em !== null,
                'desde' => $this->instante($conta?->api_liberada_em),
                'pedida_em' => $this->instante($conta?->api_pedida_em),
                'tokens' => (int) ($conta->tokens_count ?? 0),
            ],
            'fontes_sensiveis' => array_keys($liberadas),
            'fontes_opcoes' => array_map(fn (string $chave) => [
                'chave' => $chave,
                'nome' => NomeFonte::de($chave),
                'liberada_em' => isset($liberadas[$chave]) ? $this->instante($liberadas[$chave]['em'] ?? null) : null,
            ], FonteSensivel::chavesDoEixo()),
            'assistente_liberado' => $conta?->assistente_liberado_em !== null,
            'assistente_desde' => $this->instante($conta?->assistente_liberado_em),
            'assistente_aberto' => (bool) config('assistente.aberto_para_todos'),
            'assinatura' => $assinatura,
            'acordo' => $this->acordo($assinatura),
            'equipe' => $this->equipe($dono, $membros, $pessoas),
            'convites' => $conta === null ? 0 : $conta->activeInvitations()->count(),
            'consultas' => $this->consultas($dono, $pessoas, $agora),
            'conversas' => $this->conversas($dono, $agora),
            'trilha_admin' => $this->trilha($dono, $pessoas, $agora),
        ];
    }

    private function perfilCadastro(User $dono): array
    {
        $opcoes = app(CadastroOpcoesService::class);
        $persona = $dono->persona;
        $aceites = ConsentLog::where('user_id', $dono->id)->where('acao', ConsentLog::ACAO_ACEITE)
            ->whereIn('tipo', [ConsentLog::TIPO_TERMOS, ConsentLog::TIPO_PRIVACIDADE])
            ->orderByDesc('id')->get()->unique('tipo')->keyBy('tipo');

        return [
            'dados' => [
                'Profissão' => $persona ? (collect($opcoes->personas())->pluck('label', 'slug')->get($persona)
                    ?? config("cadastro.personas.{$persona}.label") ?? $persona) : null,
                'CPF' => $dono->cpf ? Documento::formatar($dono->cpf) : null,
                'Faturamento anual' => $opcoes->faturamentos()[$dono->faturamento_anual] ?? $dono->faturamento_anual,
                'Consultas por mês' => $opcoes->volumes()[$dono->volume_consultas_mes] ?? $dono->volume_consultas_mes,
                'Objetivo inicial' => $opcoes->objetivos((string) $persona)[$dono->objetivo_inicial]['label'] ?? $dono->objetivo_inicial,
                'Como conheceu' => config('cadastro.origens.'.$dono->origem_cadastro) ?? $dono->origem_cadastro,
                'Campanha' => implode(', ', array_filter([$dono->origem_utm['utm_source'] ?? null, $dono->origem_utm['utm_campaign'] ?? null])),
                'OAB' => $dono->oab_numero ? $dono->oab_numero.'/'.$dono->oab_uf : null,
            ],
            'documentos' => [
                ['Termos', $dono->terms_version, (string) config('legal.terms_version'), $aceites->get(ConsentLog::TIPO_TERMOS)],
                ['Privacidade', $dono->privacy_version, (string) config('legal.privacy_version'), $aceites->get(ConsentLog::TIPO_PRIVACIDADE)],
            ],
        ];
    }

    private function outrosComTelefoneConfirmado(User $dono): Collection
    {
        $canonico = TelefoneBr::canonico($dono->telefone);
        if (strlen($canonico) < 8) {
            return collect();
        }

        return User::query()
            ->whereKeyNot($dono->id)
            ->whereNotNull('telefone_verificado_em')
            ->whereRaw("regexp_replace(telefone, '[^0-9]', '', 'g') LIKE ?", ['%'.substr($canonico, -8)])
            ->get(['id', 'email', 'telefone'])
            ->filter(fn (User $outro) => TelefoneBr::canonico($outro->telefone) === $canonico);
    }

    private function trial(User $dono): array
    {
        $manual = TrialOferta::ehManual($dono->trial_source);

        return [
            'ativo' => $dono->hasActiveTrial(),
            'expira_em' => $this->instante($dono->trial_expires_at),
            'origem' => $dono->trial_source,
            'usado' => (bool) $dono->trial_used,
            'inicio' => $this->instante($dono->trial_started_at),
            'plano' => $manual ? TrialOferta::planoNomeDe($dono->trial_source) : null,
            'dias' => $manual ? TrialOferta::diasDe($dono->trial_source) : null,
        ];
    }

    /** Cota de consultas do plano: hoje (cota diária) ou no ciclo. Sem cota declarada, nada. */
    private function cota(User $dono): ?array
    {
        $limite = (int) ($this->franquia->limite($dono, EixoFranquia::CONSULTAS) ?? 0);
        if ($limite <= 0) {
            return null;
        }

        return [
            'usado' => max(0, $limite - $this->franquia->restante($dono, EixoFranquia::CONSULTAS)),
            'limite' => $limite,
            'diaria' => $this->franquia->janelaDiaria($dono, EixoFranquia::CONSULTAS),
        ];
    }

    /**
     * O que saiu do saldo com produto no mês: consumo menos estorno, pela natureza do ledger
     * (TipoSaldo). Ajuste do admin, compra e saldo vencido não são gasto.
     */
    private function gastoNoMes(User $dono, CarbonImmutable $mes): float
    {
        $liquido = (float) DB::table('credit_transactions')
            ->where('user_id', $dono->id)
            ->where('created_at', '>=', $mes->utc())
            ->where('created_at', '<', $mes->addMonth()->utc())
            ->whereIn('type', [...TipoSaldo::tiposDeConsumo(), ...TipoSaldo::tiposDeEstorno()])
            ->sum('amount');

        return round(max(0.0, -$liquido), 2);
    }

    private function acordo(?AccountSubscription $assinatura): ?array
    {
        if ($assinatura?->plan?->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO || empty($assinatura->acordo_personalizado)) {
            return null;
        }
        $acordo = $assinatura->acordo_personalizado;

        return [
            'rotulo' => trim((string) ($acordo['rotulo'] ?? '')) ?: 'Acordo personalizado',
            'mensalidade_centavos' => isset($acordo['mensalidade_centavos']) ? (int) $acordo['mensalidade_centavos'] : null,
            'termina_em' => $this->instante($acordo['termina_em'] ?? null),
            'vigente' => $assinatura->vigente(),
        ];
    }

    private function equipe(User $dono, $membros, array $pessoas): array
    {
        $acessos = DB::table('sessions')->whereIn('user_id', $pessoas)->groupBy('user_id')
            ->selectRaw('user_id, max(last_activity) as ultima')->pluck('ultima', 'user_id');
        $pessoa = fn (User $u, string $papel) => [
            'id' => (int) $u->id,
            'nome' => $this->nomeDe($u),
            'papel' => $papel,
            'ultimo_acesso' => isset($acessos[$u->id]) ? CarbonImmutable::createFromTimestamp((int) $acessos[$u->id], 'UTC') : null,
            'usuario' => $u,
        ];

        return collect([$pessoa($dono, 'Dono')])
            ->concat($membros->map(fn (AccountMember $m) => $pessoa($m->user, self::PAPEIS[$m->papel] ?? ucfirst((string) $m->papel))))
            ->values()->all();
    }

    private function consultas(User $dono, array $pessoas, CarbonImmutable $agora): array
    {
        $nomes = User::whereIn('id', $pessoas)->get(['id', 'name', 'sobrenome', 'email'])->keyBy('id');

        return ConsultaLote::query()
            ->whereIn('consulta_lotes.user_id', $pessoas)
            ->select(['consulta_lotes.id', 'consulta_lotes.user_id', 'consulta_lotes.status', 'consulta_lotes.total_participantes',
                'consulta_lotes.fontes_selecionadas', 'consulta_lotes.created_at'])
            ->selectSub(fn ($q) => $q->from('consulta_lote_participantes as clp')
                ->join('participantes as p', 'p.id', '=', 'clp.participante_id')
                ->whereColumn('clp.consulta_lote_id', 'consulta_lotes.id')
                ->orderBy('clp.participante_id')->limit(1)
                ->selectRaw("coalesce(nullif(trim(p.razao_social), ''), p.documento)"), 'alvo')
            ->orderByDesc('consulta_lotes.created_at')->orderByDesc('consulta_lotes.id')
            ->limit(self::CONSULTAS)->get()
            ->map(function (ConsultaLote $lote) use ($dono, $nomes, $agora) {
                // Sem razão social o alvo é o documento cru, que ganha a máscara de CPF ou CNPJ.
                $alvo = $lote->alvo !== null && preg_match('/^[\d.\/-]+$/', $lote->alvo) ? Documento::formatar($lote->alvo) : $lote->alvo;
                $outros = max(0, (int) $lote->total_participantes - 1);
                $fontes = collect((array) $lote->fontes_selecionadas)->map(fn ($chave) => NomeFonte::de((string) $chave));
                [$situacao, $cor] = match ($lote->status) {
                    ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO => ['Em andamento', 'at'],
                    ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_FINALIZADO => ['Concluída', 'ok'],
                    ConsultaLote::STATUS_ERRO => ['Erro', 'rs'],
                    default => [ucfirst((string) $lote->status), 'ci'],
                };
                $partes = [$this->quando($lote->created_at, $agora)];
                if ($fontes->isNotEmpty()) {
                    $partes[] = $fontes->take(2)->join(', ').($fontes->count() > 2 ? ' e mais '.($fontes->count() - 2) : '');
                }
                if ((int) $lote->user_id !== (int) $dono->id && isset($nomes[$lote->user_id])) {
                    $partes[] = 'por '.$this->nomeDe($nomes[$lote->user_id]);
                }

                return [
                    'titulo' => ($alvo ?: 'Consulta nº '.$lote->id).($outros > 0 ? ' e mais '.$outros : ''),
                    'detalhe' => implode(' · ', $partes),
                    'situacao' => $situacao,
                    'cor' => $cor,
                ];
            })->all();
    }

    /** Conversas da Clara da conta: `user_id` é o dono (quem paga), inclusive as dos membros. */
    private function conversas(User $dono, CarbonImmutable $agora): array
    {
        return AssistenteConversa::query()
            ->where('assistente_conversas.user_id', $dono->id)
            ->leftJoin('users as ator', 'ator.id', '=', 'assistente_conversas.ator_id')
            ->select(['assistente_conversas.id', 'assistente_conversas.titulo', 'assistente_conversas.updated_at',
                'ator.name as ator_nome', 'ator.sobrenome as ator_sobrenome', 'ator.email as ator_email'])
            ->orderByDesc('assistente_conversas.updated_at')->orderByDesc('assistente_conversas.id')
            ->limit(self::CONVERSAS)->get()
            ->map(fn (AssistenteConversa $c) => [
                'id' => (int) $c->id,
                'titulo' => trim((string) $c->titulo) ?: 'Conversa sem título',
                'detalhe' => (trim($c->ator_nome.' '.$c->ator_sobrenome) ?: ($c->ator_email ?? 'Pessoa removida')).' · '.$this->quando($c->updated_at, $agora),
            ])->all();
    }

    private function trilha(User $dono, array $pessoas, CarbonImmutable $agora): array
    {
        return AdminActionLog::with(['admin:id,name,sobrenome,email', 'alvo:id,name,sobrenome,email'])
            ->whereIn('target_user_id', $pessoas)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::TRILHA)->get()
            ->map(fn (AdminActionLog $log) => [
                'acao' => $log->acao_label,
                'detalhe' => implode(' · ', array_filter([
                    $log->admin ? 'por '.$this->nomeDe($log->admin) : null,
                    (int) $log->target_user_id !== (int) $dono->id && $log->alvo ? 'em '.$this->nomeDe($log->alvo) : null,
                    $this->quando($log->created_at, $agora),
                ])),
                'motivo' => Str::limit((string) $log->motivo, 140),
            ])->all();
    }

    /** "hoje 16:02", "ontem 18:30" ou "20/12 às 10:00", no relógio de São Paulo. */
    private function quando($instante, CarbonImmutable $agora): string
    {
        if ($instante === null) {
            return 'sem data';
        }
        $local = CarbonImmutable::instance($instante)->setTimezone(HoraBr::FUSO);
        $dias = (int) $local->startOfDay()->diffInDays($agora->startOfDay());

        return match (true) {
            $dias <= 0 => 'hoje '.$local->format('H:i'),
            $dias === 1 => 'ontem '.$local->format('H:i'),
            $local->year === $agora->year => $local->format('d/m').' às '.$local->format('H:i'),
            default => $local->format('d/m/Y'),
        };
    }

    private function documento(User $dono): ?string
    {
        if (filled($dono->cnpj)) {
            return 'CNPJ '.(Documento::formatar($dono->cnpj) ?? $dono->cnpj);
        }

        return filled($dono->cpf) ? 'CPF '.(Documento::formatar($dono->cpf) ?? $dono->cpf) : null;
    }

    private function nomeDe(User $u): string
    {
        return trim($u->name.' '.$u->sobrenome) ?: (string) $u->email;
    }

    private function instante(mixed $valor): ?CarbonImmutable
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        try {
            return $valor instanceof \DateTimeInterface ? CarbonImmutable::instance($valor) : CarbonImmutable::parse((string) $valor);
        } catch (\Throwable) {
            return null;
        }
    }
}
