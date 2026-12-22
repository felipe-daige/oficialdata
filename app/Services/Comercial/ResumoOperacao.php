<?php

namespace App\Services\Comercial;

use App\Models\ConsultaLote;
use App\Models\ParecerUso;
use App\Services\Admin\AuditoriaReceitaService;
use App\Services\Analista\AvisoAnalista;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Resumo diário e semanal da operação para o WhatsApp do admin (2026-10-16).
 *
 * Responde, em uma tela de celular, o que o dono precisa saber: onde as consultas foram feitas (tela,
 * API, investigação, relatório, automações), o dinheiro REAL dos clientes, quem mais usou, o que
 * falhou e só o que pede ação. Contas internas (admins, domínio próprio e testes) contam nas consultas e ficam fora
 * do dinheiro — senão o teste de hoje vira receita.
 *
 * 🔴 Janela em São Paulo, comparada em UTC: as colunas são `timestamp` sem fuso gravadas em UTC pelo
 * Laravel, então o dia de negócio é calculado aqui e convertido — nunca `CURRENT_DATE` no SQL.
 */
class ResumoOperacao
{
    public const DIARIO = 'diario';

    public const SEMANAL = 'semanal';

    private const FUSO = 'America/Sao_Paulo';

    /** Rótulo de cada `consulta_lotes.origem`, na ordem em que aparecem na mensagem. */
    private const ORIGENS = [
        'consultas' => 'Tela de consulta',
        'api' => 'API',
        'investigacao' => 'Investigação',
        'relatorio' => 'Relatórios',
        'renovacao_certidao' => 'Renovação automática',
        'monitoramento_auto' => 'Monitoramento automático',
        'suporte' => 'Suporte',
        'smoke' => 'Testes',
        '' => 'Outras',
    ];

    /** Prefixo do tipo no ledger → produto. Estorno é o mesmo prefixo com sufixo `_refund`. */
    private const PRODUTOS = [
        'consulta_' => 'Consultas',
        'monitoramento_' => 'Monitoramento',
        'vigilancia_' => 'Vigilância',
        'relatorio' => 'Relatórios',
        'leitura_' => 'Leitura de matrícula',
        'clearance_' => 'Clearance',
        'busca_processual' => 'Busca processual',
    ];

    /** @var Collection<int, ParecerUso> recomendações citadas no último texto diário; ver {@see self::confirmarAvisos()} */
    private Collection $citados;

    private const DIAS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

    /**
     * Texto pronto para o WhatsApp, ou `null` no diário sem movimento nenhum.
     *
     * `$referencia`: o dia a resumir (diário) ou um dia da semana a resumir (semanal). Padrão:
     * ontem / a semana passada, em São Paulo.
     */
    public function texto(string $tipo, ?CarbonImmutable $referencia = null): ?string
    {
        [$ini, $fim] = $this->periodo($tipo, $referencia);
        $dados = $this->dados($ini, $fim);
        $this->citados = collect();

        // Recomendações do analista: só no diário, e um dia parado com recomendação ainda manda o aviso.
        $recomendacoes = $tipo === self::DIARIO ? (config('analista.aviso_ativo') ? app(AvisoAnalista::class)->paraOResumo() : collect()) : collect();

        // "Atenção" pede ação mesmo num dia parado (pedido de cartório pendurado, e-CIB de volta).
        if ($tipo === self::DIARIO && ! $dados['movimento'] && $recomendacoes->isEmpty() && $dados['atencao'] === []) {
            return null;
        }
        $this->citados = $recomendacoes;

        $anterior = $tipo === self::SEMANAL ? $this->dados($ini->subWeek(), $ini) : null;

        return $this->montar($tipo, $ini, $fim, $dados, $anterior);
    }

    /**
     * Marca como avisadas as recomendações do último texto. Chamar SÓ depois de o envio dar certo:
     * quem apenas imprime não gasta o teto do dia nem some com a recomendação.
     */
    public function confirmarAvisos(): void
    {
        if (isset($this->citados)) {
            app(AvisoAnalista::class)->marcarAvisados($this->citados);
            $this->citados = collect();
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} início e fim (exclusivo) em São Paulo */
    public function periodo(string $tipo, ?CarbonImmutable $referencia = null): array
    {
        $agora = CarbonImmutable::now(self::FUSO);

        if ($tipo === self::SEMANAL) {
            $ini = ($referencia ?? $agora->subWeek())->setTimezone(self::FUSO)->startOfWeek(CarbonImmutable::MONDAY);

            return [$ini, $ini->addWeek()];
        }

        $ini = ($referencia ?? $agora->subDay())->setTimezone(self::FUSO)->startOfDay();

        return [$ini, $ini->addDay()];
    }

    /** @return array<string, mixed> */
    public function dados(CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $de = $ini->utc()->toDateTimeString();
        $ate = $fim->utc()->toDateTimeString();
        // Conta interna pela regra do `/app/admin` (operador OU e-mail no domínio próprio): só
        // `is_admin` deixava a conta de demonstração entrar como cliente, com receita e custo.
        $internos = app(AuditoriaReceitaService::class)->usuariosInternos()->pluck('id')->map(fn ($id) => (int) $id)->all();

        $lotes = DB::table('consulta_lotes')->where('created_at', '>=', $de)->where('created_at', '<', $ate)
            ->get(['id', 'user_id', 'origem']);
        $interno = fn ($l) => in_array((int) $l->user_id, $internos, true) || $l->origem === 'smoke';
        $lotesInternos = $lotes->filter($interno)->pluck('id')->all();

        $origens = [];
        foreach (self::ORIGENS as $chave => $rotulo) {
            $n = $lotes->filter(fn ($l) => (string) ($l->origem ?? '') === $chave
                || ($chave === '' && ! array_key_exists((string) $l->origem, self::ORIGENS)))->count();
            if ($n > 0) {
                $origens[$rotulo] = $n;
            }
        }

        $movimentos = DB::table('credit_transactions')->where('created_at', '>=', $de)->where('created_at', '<', $ate)
            ->when($internos !== [], fn ($q) => $q->whereNotIn('user_id', $internos))
            ->get(['user_id', 'type', 'amount', 'valor_promocional', 'source_type', 'source_id']);
        $consumo = $movimentos->filter(fn ($m) => $this->produto($m->type) !== null);
        // Real = o que não veio do saldo promocional (bônus/trial). Débito e estorno têm sinais opostos,
        // então a soma direta já é o líquido; o sinal é invertido para falar em receita.
        $real = fn (Collection $c) => -round($c->sum(fn ($m) => (float) $m->amount - (float) ($m->valor_promocional ?? 0)), 2);
        $debitos = $consumo->filter(fn ($m) => ! str_ends_with($m->type, '_refund'));
        $estornos = $consumo->filter(fn ($m) => str_ends_with($m->type, '_refund'));

        $porProduto = $consumo->groupBy(fn ($m) => $this->produto($m->type))
            ->map(fn ($c) => $real($c))->filter(fn ($v) => abs($v) >= 0.01)->sortDesc()->all();

        $custos = DB::table('provedor_custos')->where('created_at', '>=', $de)->where('created_at', '<', $ate)
            ->get(['provedor', 'custo_reais', 'consulta_lote_id']);
        $custoInterno = round((float) $custos->whereIn('consulta_lote_id', $lotesInternos)->sum('custo_reais'), 2);
        $custoClientes = round((float) $custos->sum('custo_reais') - $custoInterno, 2);

        $depositos = $movimentos->filter(fn ($m) => $m->type === 'purchase' && (float) $m->amount > 0);

        $receita = $real($consumo);
        $promo = -round($consumo->sum(fn ($m) => (float) ($m->valor_promocional ?? 0)), 2);

        return [
            'movimento' => $lotes->isNotEmpty() || $movimentos->isNotEmpty(),
            'consultas' => $lotes->count(),
            'consultas_clientes' => $lotes->count() - count($lotesInternos),
            'consultas_internas' => count($lotesInternos),
            'origens' => $origens,
            'debitado' => $real($debitos) + 0.0,
            'estornado' => -$real($estornos) + 0.0,
            'receita' => $receita,
            'promo' => $promo,
            'por_produto' => $porProduto,
            'custo_clientes' => $custoClientes,
            'custo_interno' => $custoInterno,
            'margem' => round($receita - $custoClientes, 2),
            'depositos' => round((float) $depositos->sum('amount'), 2),
            'depositos_n' => $depositos->count(),
            'clientes' => $this->clientes($lotes->reject($interno), $consumo, $real),
            'falhas' => $this->falhas($estornos),
            'atencao' => $this->atencao($estornos, $custos),
            'novos_cadastros' => DB::table('users')->where('created_at', '>=', $de)->where('created_at', '<', $ate)->where('is_admin', false)->count(),
            'pedidos_trial' => DB::table('trial_qualificacoes')->where('created_at', '>=', $de)->where('created_at', '<', $ate)->count(),
            'assinaturas' => DB::table('account_subscriptions as s')->join('subscription_plans as p', 'p.id', '=', 's.subscription_plan_id')
                ->where('s.created_at', '>=', $de)->where('s.created_at', '<', $ate)->pluck('p.nome')->all(),
        ];
    }

    private function produto(string $tipo): ?string
    {
        foreach (self::PRODUTOS as $prefixo => $nome) {
            if (str_starts_with($tipo, $prefixo)) {
                return $nome;
            }
        }

        return null;
    }

    /** @return list<array{nome: string, consultas: int, receita: float}> do maior para o menor */
    private function clientes(Collection $lotesClientes, Collection $consumo, callable $real): array
    {
        $ids = $lotesClientes->pluck('user_id')->merge($consumo->pluck('user_id'))->map(fn ($id) => (int) $id)->unique();
        $nomes = DB::table('users')->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(fn ($id) => [
            'nome' => (string) ($nomes[$id] ?? "usuário {$id}"),
            'consultas' => $lotesClientes->where('user_id', $id)->count(),
            'receita' => $real($consumo->where('user_id', $id)),
        ])->sortByDesc(fn ($c) => [$c['receita'], $c['consultas']])->values()->all();
    }

    /** @return array<string, int> fonte → lotes estornados */
    private function falhas(Collection $estornos): array
    {
        $lotes = $estornos->where('source_type', ConsultaLote::class)->pluck('source_id')->filter()->unique();
        $contagem = [];

        foreach (DB::table('consulta_resultados')->whereIn('consulta_lote_id', $lotes)->pluck('resultado_dados') as $json) {
            foreach (array_keys((array) (json_decode((string) $json, true)['_fontes_erro'] ?? [])) as $chave) {
                if ($chave !== 'cadastro') {
                    $nome = NomeFonte::de($chave);
                    $contagem[$nome] = ($contagem[$nome] ?? 0) + 1;
                }
            }
        }
        arsort($contagem);

        return $contagem;
    }

    /** Só o que pede ação: dinheiro perdido e pedido de cartório sem confirmação. @return list<string> */
    private function atencao(Collection $estornos, Collection $custos): array
    {
        $itens = [];
        $estornados = $estornos->where('source_type', ConsultaLote::class)->pluck('source_id')->map(fn ($id) => (int) $id)->unique();

        foreach ($custos->where('provedor', 'ridigital')->whereIn('consulta_lote_id', $estornados->all()) as $c) {
            $itens[] = "Lote {$c->consulta_lote_id}: pagamos ".$this->reais((float) $c->custo_reais).' ao cartório e devolvemos ao cliente';
        }

        $limite = now()->subMinutes((int) config('resumo.pendurado_minutos', 30));
        foreach (DB::table('certidao_pedidos')->where('estado', 'vm_protocolando')->where('updated_at', '<', $limite)
            ->whereRaw("correlacao->>'vm_fase' = 'envio'")->get(['id', 'consulta_lote_id', 'updated_at']) as $p) {
            $desde = CarbonImmutable::parse($p->updated_at, 'UTC')->setTimezone(self::FUSO)->format('d/m H:i');
            $itens[] = "Pedido de cartório #{$p->id} (lote {$p->consulta_lote_id}) sem confirmação desde {$desde}";
        }

        if ($ecib = $this->ecibVoltou()) {
            $itens[] = $ecib;
        }

        return $itens;
    }

    /**
     * O PDF oficial do CIB (e-CIB) dava 500 na Receita em 22/12/2026. O atendente do CIB tenta um por dia e grava o
     * resultado no batimento (`ecib`); quando vier PDF, entregar o documento da fonte vira trabalho a fazer.
     */
    private function ecibVoltou(): ?string
    {
        $disco = Storage::disk('local');
        $arquivo = 'rpa/cib/status.json';
        $ecib = $disco->exists($arquivo) ? (((array) json_decode((string) $disco->get($arquivo), true))['ecib'] ?? null) : null;
        if (! is_array($ecib) || ($ecib['ok'] ?? false) !== true) {
            return null;
        }
        $quando = isset($ecib['ts']) ? ' em '.CarbonImmutable::parse((string) $ecib['ts'])->setTimezone(self::FUSO)->format('d/m') : '';

        return "A Receita voltou a entregar o PDF oficial do CIB (e-CIB){$quando}: dá para pôr o documento da fonte no relatório";
    }

    private function montar(string $tipo, CarbonImmutable $ini, CarbonImmutable $fim, array $d, ?array $antes): string
    {
        $semanal = $tipo === self::SEMANAL;
        $titulo = $semanal
            ? 'Semana de '.$ini->format('d/m').' a '.$fim->subDay()->format('d/m')
            : self::DIAS[$ini->dayOfWeek].', '.$ini->format('d/m');
        $comparar = fn (string $chave, bool $dinheiro = true) => $antes === null ? ''
            : ' (semana anterior '.($dinheiro ? $this->reais($antes[$chave]) : $antes[$chave]).')';

        $l = ["*OficialData: {$titulo}*", ''];

        $recomendacoes = $this->citados ?? collect();
        if (! $semanal && ! $d['movimento']) {
            // Só chega aqui com recomendação ou "Atenção" (o diário parado sem elas nem é montado): sem o corpo zerado.
            $l[] = 'Sem consultas nem movimento de saldo no dia.';

            return implode("\n", [...$l, ...$this->blocoAtencao($d['atencao']), ...$this->blocoAnalista($recomendacoes)]);
        }

        $internas = $d['consultas_internas'] === 1 ? '1 interna' : "{$d['consultas_internas']} internas";
        $l[] = "*Consultas: {$d['consultas']}* ({$d['consultas_clientes']} de clientes · {$internas})".$comparar('consultas_clientes', false);
        if ($d['origens'] !== []) {
            $l[] = implode(' · ', array_map(fn ($rotulo, $n) => "{$rotulo} {$n}", array_keys($d['origens']), $d['origens']));
        }

        $l[] = '';
        $l[] = '*Dinheiro (só clientes)*';
        $l[] = 'Consumo '.$this->reais($d['debitado']).' · estornado '.$this->reais($d['estornado']);
        $l[] = 'Receita líquida '.$this->reais($d['receita'])
            .($d['promo'] > 0 ? ' (+ '.$this->reais($d['promo']).' de bônus/trial)' : '').$comparar('receita');
        if (count($d['por_produto']) > 1) {
            $l[] = implode(' · ', array_map(fn ($p, $v) => "{$p} ".$this->reais($v), array_keys($d['por_produto']), $d['por_produto']));
        }
        $l[] = 'Custo de provedores '.$this->reais($d['custo_clientes'])
            .($d['custo_interno'] > 0 ? ' (+ '.$this->reais($d['custo_interno']).' em uso interno)' : '');
        $l[] = '*Margem: '.$this->reais($d['margem']).'*'.$comparar('margem');
        $l[] = 'Depósitos '.$this->reais($d['depositos'])." ({$d['depositos_n']})".$comparar('depositos');

        $clientes = array_slice($d['clientes'], 0, $semanal ? 5 : 3);
        if ($clientes !== []) {
            $l[] = '';
            $l[] = '*Quem mais usou*';
            foreach ($clientes as $c) {
                $l[] = "{$c['nome']}: {$c['consultas']} ".($c['consultas'] === 1 ? 'consulta' : 'consultas').', '
                    .(abs($c['receita']) < 0.01 ? 'sem cobrança (cota do plano)' : $this->reais($c['receita']));
            }
            if ($semanal) {
                $l[] = count($d['clientes']).' clientes ativos na semana';
            }
        }

        if ($d['falhas'] !== []) {
            $l[] = '';
            $l[] = '*Falhas estornadas:* '.implode(' · ', array_map(fn ($f, $n) => "{$f} {$n}", array_keys($d['falhas']), $d['falhas']));
        }

        $l = [...$l, ...$this->blocoAtencao($d['atencao'])];

        $novos = array_filter([
            $d['novos_cadastros'] > 0 ? "{$d['novos_cadastros']} ".($d['novos_cadastros'] === 1 ? 'cadastro' : 'cadastros') : null,
            $d['pedidos_trial'] > 0 ? "{$d['pedidos_trial']} ".($d['pedidos_trial'] === 1 ? 'pedido de trial' : 'pedidos de trial') : null,
            $d['assinaturas'] !== [] ? count($d['assinaturas']).' '.(count($d['assinaturas']) === 1 ? 'assinatura' : 'assinaturas')
                .' ('.implode(', ', $d['assinaturas']).')' : null,
        ]);
        if ($novos !== []) {
            $l[] = '';
            $l[] = '*Novos:* '.implode(' · ', $novos);
        }

        $l = [...$l, ...$this->blocoAnalista($recomendacoes)];

        return implode("\n", $l);
    }

    /** @param list<string> $itens @return list<string> */
    private function blocoAtencao(array $itens): array
    {
        return $itens === [] ? [] : ['', '*Atenção*', ...array_map(fn (string $item) => "• {$item}", $itens)];
    }

    /** @return list<string> */
    private function blocoAnalista(Collection $recomendacoes): array
    {
        if ($recomendacoes->isEmpty()) {
            return [];
        }

        $aviso = app(AvisoAnalista::class);
        $l = ['', '*Analista: '.($recomendacoes->count() === 1 ? 'uma recomendação' : $recomendacoes->count().' recomendações').'*'];
        foreach ($recomendacoes as $p) {
            $l[] = '• '.$aviso->linha($p);
        }

        return $l;
    }

    private function reais(float $valor): string
    {
        return ($valor < 0 ? '−' : '').'R$ '.number_format(abs($valor), 2, ',', '.');
    }
}
