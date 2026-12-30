<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\AccountActivityLog;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Models\MercadoPagoPayment;
use App\Models\Participante;
use App\Models\RecargaAutomatica;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\CotaMembroService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Clearance\CertificadoDigitalService;
use App\Services\Consultas\FranquiaCota;
use App\Services\Entitlements\EntitlementService;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Services\PricingCatalogService;
use App\Support\AccountContext;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\NomeParte;
use App\Support\Planos\MatrizPlanos;
use App\Support\Planos\NomePlano;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EstudioContaController
{
    public function perfil(Request $request, AccountContext $context): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);

        return response()->json($this->dadosDoPerfil($request, $context))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Os dados pessoais são de quem entrou; plano, saldo, cota e empresa são da conta.
     *
     * @return array<string, mixed>
     */
    public function dadosDoPerfil(Request $request, AccountContext $context): array
    {
        $user = $context->actor();
        $dono = $context->owner();
        $membros = $context->account()->members()->with('user:id,name,sobrenome')
            ->orderByRaw("papel = 'owner' desc")->orderBy('id')->limit(4)->get();
        $aparelhos = null;
        if (config('session.driver') === 'database') {
            $aparelhos = $this->sessoes($request)
                ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
                ->latest('last_activity')->get(['id', 'user_agent', 'last_activity'])
                ->map(fn ($sessao) => [
                    'atual' => $sessao->id === $request->session()->getId(),
                    'navegador' => $sessao->user_agent,
                    'atividade' => $sessao->last_activity,
                ]);
        }

        return [
            'name' => $user->name, 'sobrenome' => $user->sobrenome,
            'desde' => ($context->isOwner() ? $user : $context->membership())->created_at?->format('d/m/Y'),
            'cpf' => $user->cpf, 'telefone' => \App\Support\TelefoneBr::formatar($user->telefone),
            'celular_confirmado' => (bool) $user->telefone_verificado_em,
            'cpf_conferido' => $this->cpfConferido($user, $context),
            'email' => $user->email, 'verificado' => $user->hasVerifiedEmail(),
            'empresa_ficha' => app(\App\Services\Investigacao\LigadosDaPessoa::class)->empresa()?->id,
            'certificado' => $context->canManageTeam() ? $this->certificado($dono) : null,
            'empresa' => $dono->empresa, 'cnpj' => Documento::formatar($dono->cnpj),
            'whatsapp' => $user->whatsapp_avisos,
            'aparelhos' => $aparelhos,
            'plano' => NomePlano::de($dono),
            ...$this->caixaDaConta($context),
            'cota' => FranquiaConsumo::paraUsuario($dono->id)['consultas'],
            'total' => $context->account()->members()->count(),
            'equipe' => $membros->map(fn ($m) => [
                'nome' => trim($m->user->name.' '.$m->user->sobrenome),
                'papel' => match ($m->papel) {
                    'owner' => 'Titular', 'admin' => 'Gestor', 'leitura' => 'Leitura', default => 'Operador',
                },
            ]),
        ];
    }

    /** O que a tela diz do certificado A1. O arquivo e a senha nunca saem do servidor. */
    private function certificado(User $dono): array
    {
        $empresa = $dono->empresaPropria();
        $atual = $empresa ? app(CertificadoDigitalService::class)->status($empresa) : null;

        return ['pode' => $empresa !== null] + ($atual ? [
            'titular' => $atual['titular_nome'], 'cnpj' => Documento::formatar($atual['cnpj']),
            'validade' => $atual['validade']->format('d/m/Y'), 'dias' => $atual['dias_para_expirar'],
        ] : []);
    }

    public function saldo(Request $request, AccountContext $context, PricingCatalogService $precos, CatalogoFontesAvulsas $catalogo): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);
        $pedido = $request->validate(['mostrar' => ['nullable', 'in:entradas,saidas'], 'linhas' => ['nullable', 'integer', 'min:5', 'max:500']]);

        return response()->json($this->dadosDoSaldo($context, $pedido['mostrar'] ?? null, $precos, $catalogo, (int) ($pedido['linhas'] ?? 5)))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * O caixa é um só, do dono; o membro vê o da conta e, se houver, o próprio teto de gasto.
     *
     * @return array{saldo: float, titular: bool, limite_membro: array{teto: float, disponivel: float}|null}
     */
    public function caixaDaConta(AccountContext $context): array
    {
        $limite = $context->isOwner() ? null : app(CotaMembroService::class)->resumo($context->membership());

        return [
            'saldo' => $context->owner()->credits,
            'titular' => $context->isOwner(),
            'limite_membro' => ($limite['teto'] ?? null) === null ? null
                : ['teto' => $limite['teto'], 'disponivel' => $limite['disponivel']],
        ];
    }

    /**
     * Cartão e recarga são só do titular. No extrato o membro vê as linhas em que ele é o ator,
     * e o uso da cota só dos lotes que ele criou.
     *
     * @return array<string, mixed>
     */
    public function dadosDoSaldo(AccountContext $context, ?string $filtro, PricingCatalogService $precos, CatalogoFontesAvulsas $catalogo, int $linhas = 5): array
    {
        $titular = $context->isOwner();
        $user = $context->owner();
        $extrato = SaldoTransacao::where('user_id', $user->id)
            ->when(! $titular, fn ($query) => $query->where('actor_user_id', $context->actor()->id))
            ->when($filtro, fn ($query) => $query->where('amount', $filtro === 'entradas' ? '>' : '<', 0))
            ->latest()->orderByDesc('id')->limit($linhas + 1)->get()
            ->map(fn ($t) => $this->transacao($t, $catalogo));
        if ($filtro !== 'entradas') {
            // O que a cota cobriu não passa pelo saldo, mas o desenho do extrato o lista junto.
            $extrato = $extrato->concat($this->usosDaCota($user, $catalogo, $titular ? null : $context->actor()->id, $linhas + 1))
                ->sortByDesc('quando')->values();
        }
        $recarga = $titular ? RecargaAutomatica::where('user_id', $user->id)->whereIn('status', [
            RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_PENDENTE, RecargaAutomatica::STATUS_INADIMPLENTE,
        ])->first() : null;
        $plano = app(EntitlementService::class)->planFor($user);
        $franquia = FranquiaConsumo::paraUsuario($user->id);
        $cartao = $titular ? app(CarteiraCartoes::class)->ativo($user) : null;

        return [
            ...$this->caixaDaConta($context),
            'plano' => NomePlano::de($user, $plano),
            'mensalidade' => $plano->preco_mensal_centavos / 100,
            'cota' => $franquia['consultas'],
            'fora_da_cota' => $franquia['consultas']['limite'] === null ? null
                : MatrizPlanos::cobrancaConsultas((array) $plano->capabilities),
            // A mesma data do "Renova em" da tela antiga: o fim do ciclo, ou do teste.
            'renova_em' => $franquia['renova_em']?->format('d/m/Y'),
            'minimo' => $precos->minimoPara($user),
            'documento' => ! $user->cpf && ! $user->cnpj,
            // Só bandeira e final: o Asaas não devolve a validade, e o contrato proíbe guardá-la.
            'cartao' => $cartao ? ['rotulo' => $cartao->rotulo(), 'bandeira' => $cartao->bandeira, 'final' => $cartao->final] : null,
            'recarga' => $recarga?->only('status', 'valor', 'limite_creditos'),
            'ha_mais' => $extrato->count() > $linhas && $linhas < 500,
            'extrato' => $extrato->take($linhas)->map(fn ($linha) => array_diff_key($linha, ['quando' => true]))->values(),
        ];
    }

    /**
     * Uma linha por lote coberto pela cota, lida do ledger da franquia. O ledger não guarda quem pediu:
     * com `$atorId`, a autoria vem da trilha de criação do lote, e uso sem lote fica de fora.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function usosDaCota(User $user, CatalogoFontesAvulsas $catalogo, ?int $atorId = null, int $limite = 5): Collection
    {
        $conta = $user->ownedAccount;
        if ($conta === null) {
            return collect();
        }
        $grupos = FranquiaConsumoRegistro::where('account_id', $conta->id)->whereNull('estornado_em')
            ->where('unidades', '>', 0)
            ->when($atorId !== null, fn ($q) => $q->whereIn('consulta_lote_id', AccountActivityLog::autoriaDasConsultas()
                ->where('a.account_id', $conta->id)->where('a.actor_user_id', $atorId)->select('a.subject_id')))
            // O ato de cartório na cota ainda paga o emolumento: a transação dele já está no extrato.
            ->whereIn('eixo', array_diff(EixoFranquia::TODOS, [EixoFranquia::CARTORIO]))
            ->latest()->orderByDesc('id')->limit($limite * 8)->get()
            ->groupBy(fn ($r) => $r->consulta_lote_id ? 'lote:'.$r->consulta_lote_id : 'linha:'.$r->id)
            ->take($limite);
        $nomes = $this->nomesDosAlvos($user, $grupos->collapse()->pluck('alvo_chave'));
        $franquia = app(FranquiaCota::class);

        return $grupos->map(function (Collection $linhas) use ($catalogo, $nomes, $franquia, $user) {
            $primeira = $linhas->first();
            $fontes = $linhas->pluck('fonte_chave')->unique()->values();
            $alvos = $linhas->pluck('alvo_chave')->unique();
            $nome = $alvos->count() === 1 ? ($nomes[$alvos->first()] ?? null) : null;
            $marca = $fontes->count() === 1 ? $catalogo->marcaOrgao($fontes[0]) : [];
            $logo = \App\Support\LogoMiniatura::caminho($marca['logo'] ?? null);
            $consultas = $fontes->count() === 1 ? NomeFonte::de($fontes[0]) : $fontes->count().' Consultas';

            return [
                'quando' => $primeira->created_at?->getTimestamp(),
                'data' => $primeira->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y'),
                'valor' => 0,
                'descricao' => $consultas.($nome ? ', '.$nome : ($alvos->count() > 1 ? ', '.$alvos->count().' Pessoas' : '')),
                'cota' => $franquia->janelaDiaria($user, $primeira->eixo) ? 'Cota do Dia' : 'Cota do Mês',
                'logo' => $logo ? '/'.ltrim($logo, '/') : null,
                'orgao' => $marca['nome'] ?? null,
            ];
        })->values();
    }

    /**
     * Nomes dos cadastros apontados pelo ledger (`participante:31`, `cliente:5`), só da conta.
     *
     * @param  Collection<int, string>  $chaves
     * @return array<string, string>
     */
    private function nomesDosAlvos(User $user, Collection $chaves): array
    {
        $ids = ['participante' => [], 'cliente' => []];
        foreach ($chaves->unique() as $chave) {
            [$tipo, $id] = array_pad(explode(':', (string) $chave, 2), 2, null);
            if (isset($ids[$tipo]) && ctype_digit((string) $id)) {
                $ids[$tipo][] = (int) $id;
            }
        }
        $nomes = [];
        foreach (Participante::where('user_id', $user->id)->whereKey($ids['participante'])->get(['id', 'razao_social']) as $p) {
            $nomes['participante:'.$p->id] = $p->razao_social;
        }
        foreach (Cliente::where('user_id', $user->id)->whereKey($ids['cliente'])->get(['id', 'nome', 'razao_social']) as $c) {
            $nomes['cliente:'.$c->id] = $c->nome ?: $c->razao_social;
        }

        return array_filter($nomes);
    }

    /**
     * O selo "CPF Conferido na Receita" só repete uma conferência JÁ gravada: resultado `cadastro_pf`
     * (Receita Federal) de um lote da própria conta, no CPF do cadastro, situação regular e o mesmo
     * nome. Nunca dispara consulta, paga ou gratuita.
     */
    private function cpfConferido(User $user, AccountContext $context): bool
    {
        $nome = NomeParte::normalizar($user->name.' '.$user->sobrenome);
        if (! Cpf::valido($user->cpf) || $nome === '') {
            return false;
        }

        return ConsultaResultado::query()
            ->join('consulta_lotes', 'consulta_lotes.id', '=', 'consulta_resultados.consulta_lote_id')
            ->where('consulta_lotes.user_id', $context->account()->owner_user_id)
            ->where('consulta_resultados.alvo_documento', Cpf::digitos($user->cpf))
            ->whereRaw("jsonb_typeof(consulta_resultados.resultado_dados->'cadastro_pf') = 'object'")
            ->orderByDesc('consulta_resultados.id')->limit(10)
            ->selectRaw("consulta_resultados.resultado_dados->'cadastro_pf'->>'situacao_cadastral' as situacao")
            ->selectRaw("consulta_resultados.resultado_dados->'cadastro_pf'->>'nome' as nome")
            ->selectRaw("consulta_resultados.resultado_dados->'cadastro_pf'->>'nome_civil' as nome_civil")
            ->toBase()->get()
            ->contains(fn ($r) => mb_strtoupper(trim((string) $r->situacao)) === 'REGULAR'
                && in_array($nome, [NomeParte::normalizar($r->nome), NomeParte::normalizar($r->nome_civil)], true));
    }

    private function transacao(SaldoTransacao $t, CatalogoFontesAvulsas $catalogo): array
    {
        $origem = in_array($t->source_type, [ConsultaLote::class, CertidaoPedido::class, MercadoPagoPayment::class], true)
            ? $t->source()->where('user_id', $t->user_id)->first() : null;
        $fonte = match (true) {
            $origem instanceof ConsultaLote && count($origem->fontes_selecionadas ?? []) === 1 => $origem->fontes_selecionadas[0],
            $origem instanceof CertidaoPedido => $origem->fonte,
            default => null,
        };
        $marca = is_string($fonte) ? $catalogo->marcaOrgao($fonte) : [];
        $logo = \App\Support\LogoMiniatura::caminho($marca['logo'] ?? null);
        // Depósito diz por onde entrou, com o símbolo do meio (Pix, cartão ou boleto).
        $meio = $t->type === 'purchase' && $origem instanceof MercadoPagoPayment ? match ($origem->payment_method) {
            'pix' => 'pix', 'boleto' => 'boleto', 'credit_card', 'debit_card' => 'cartao', default => null,
        } : null;

        return [
            'quando' => $t->created_at?->getTimestamp(),
            'data' => $t->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y'),
            'valor' => $t->amount,
            // Descrições antigas separavam com " · "; a tela usa vírgula.
            'descricao' => $meio ? 'Depósito por '.['pix' => 'Pix', 'cartao' => 'Cartão', 'boleto' => 'Boleto'][$meio]
                : ($t->description === null ? null : str_replace(' · ', ', ', $t->description)),
            'pix' => $meio === 'pix',
            'meio' => $meio,
            'logo' => $logo ? '/'.ltrim($logo, '/') : null,
            'orgao' => $marca['nome'] ?? null,
        ];
    }

    public function sairDosOutros(Request $request): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);
        abort_unless(config('session.driver') === 'database', 404);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $request->user();
        // Invalida também os cookies de login persistente dos outros navegadores.
        $user->setRememberToken(\Illuminate\Support\Str::random(60));
        $user->save();
        $this->sessoes($request)->where('id', '<>', $request->session()->getId())->delete();

        return response()->json(['success' => true]);
    }

    private function sessoes(Request $request): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $request->user()->id);
    }
}
