<?php

namespace App\Services\Dashboard;

use App\Models\BemEncontrado;
use App\Models\CartorioDocumentoPedido;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\AlertaCentralService;
use App\Services\SaldoService;
use App\Support\Bem;

/**
 * Painel do dashboard na visão IMOBILIÁRIA.
 *
 * A pergunta desta visão é "o imóvel e as partes estão limpos para fechar?", e ela se responde com
 * três coisas: o que já foi puxado de cartório, o que a busca de bens encontrou no nome das partes
 * e se as certidões ainda valem. Volume de notas fiscais e tendência de faturamento — o miolo do
 * painel do contador — não entram, porque quem intermedeia compra e venda não consome EFD/XML.
 *
 * Leitura pura do que já foi pago: nenhum bloco daqui dispara consulta nova, protocola pedido no
 * RI Digital nem gasta emolumento.
 */
class PainelImobiliariaService
{
    /**
     * Tipos de bem que são imóvel — o recorte do KPI e do card.
     *
     * Alias da lista canônica: quando `imovel_matriculado` nasceu (2026-08-29), esta cópia local
     * teria continuado contando só os três tipos antigos, e o KPI da imobiliária zeraria justamente
     * para o achado do ONR — que é o que a visão dela mais usa.
     */
    public const TIPOS_IMOVEL = Bem::TIPOS_IMOVEL;

    /** Rótulo curto por documento de cartório (a chave é a `fonte` da consulta). */
    private const DOCUMENTO_LABEL = [
        'registradores_matricula' => 'Visualização',
        'registradores_certidao' => 'Inteiro teor',
    ];

    /** Janela do KPI de pedidos de cartório. */
    public const DIAS_PEDIDOS = 90;

    private const LIMITE_LISTA = 6;

    public function __construct(
        protected SaldoService $saldoService,
        protected AlertaCentralService $alertaCentralService,
        protected DashboardDataService $dashboardDataService,
    ) {}

    /** @return array<string,mixed> */
    public function montar(int $userId, User $user): array
    {
        $bloco = fn (callable $fn, $fallback) => rescue($fn, $fallback, report: false);

        return [
            'kpis' => $bloco(fn () => $this->kpis($userId, $user), [
                'cartorio' => ['janela' => 0, 'total' => 0, 'inteiro_teor' => 0],
                'imoveis' => ['total' => 0, 'partes' => 0],
                'saldo' => ['disponivel' => 0.0],
            ]),
            'pedidos' => $bloco(fn () => $this->pedidos($userId), []),
            'imoveis' => $bloco(fn () => $this->imoveis($userId), []),
            'triagem' => $bloco(fn () => $this->triagem($userId), []),
            'meta' => ['dias_pedidos' => self::DIAS_PEDIDOS],
        ];
    }

    /** @return array<string,mixed> */
    private function kpis(int $userId, User $user): array
    {
        $pedidos = CartorioDocumentoPedido::where('user_id', $userId);

        $imoveis = BemEncontrado::where('user_id', $userId)->whereIn('tipo', self::TIPOS_IMOVEL);

        return [
            'cartorio' => [
                'janela' => (clone $pedidos)->where('created_at', '>=', now()->subDays(self::DIAS_PEDIDOS))->count(),
                'total' => (clone $pedidos)->count(),
                'inteiro_teor' => (clone $pedidos)->where('documento', 'registradores_certidao')->count(),
            ],
            'imoveis' => [
                'total' => (clone $imoveis)->count(),
                // Partes DISTINTAS com imóvel localizado: é o número que diz de quantos alvos a
                // busca já trouxe patrimônio, e contar bem inflaria (um vendedor com 8 lotes).
                'partes' => (clone $imoveis)->distinct('alvo_documento')->count('alvo_documento'),
            ],
            'saldo' => [
                'disponivel' => (float) $this->saldoService->getBalance($user),
            ],
        ];
    }

    /**
     * Últimos documentos de cartório pedidos pela conta.
     *
     * `origem = recusa` entra na lista de propósito: o portal recusou por já existir pedido
     * vigente, então o documento ESTÁ disponível e não gastou emolumento novo. Esconder a linha
     * faria o usuário pedir de novo o que já tem.
     *
     * @return array<int,array<string,mixed>>
     */
    private function pedidos(int $userId): array
    {
        return CartorioDocumentoPedido::where('user_id', $userId)
            ->orderByDesc('observado_em')
            ->orderByDesc('id')
            ->limit(self::LIMITE_LISTA)
            ->get()
            ->map(fn (CartorioDocumentoPedido $p) => [
                'documento' => self::DOCUMENTO_LABEL[$p->documento] ?? $p->documento,
                'inteiro_teor' => $p->documento === 'registradores_certidao',
                'matricula' => $p->matricula,
                'cartorio' => $p->cartorio ? "{$p->cartorio}º RI" : null,
                'local' => trim(($p->municipio ?: '').($p->uf ? ' / '.$p->uf : ''), ' /') ?: null,
                'vigente' => $p->origem === CartorioDocumentoPedido::ORIGEM_RECUSA,
                'data' => $p->observado_em?->format('d/m/Y'),
                // O documento em si vive no RESULTADO da consulta que o pediu — é lá que está o
                // PDF, o veredito e a quebra do que foi pago. Pedido sem lote vinculado existe
                // (bloqueio registrado por sonda administrativa, ver ProbeRegistradores*Command):
                // esses não são clicáveis, porque não há resultado nenhum para abrir.
                'url' => $p->consulta_lote_id
                    ? route('app.consulta.lote.show', $p->consulta_lote_id)
                    : null,
            ])
            ->all();
    }

    /**
     * Imóveis localizados na busca de bens, agrupados por alvo.
     *
     * 🔴 A linha NÃO afirma propriedade — `vinculo` vai junto por isso (docs/produtos/busca-de-bens §1).
     *
     * @return array<int,array<string,mixed>>
     */
    private function imoveis(int $userId): array
    {
        return BemEncontrado::query()
            ->where('user_id', $userId)
            ->whereIn('tipo', self::TIPOS_IMOVEL)
            ->orderByDesc('consultado_em')
            ->orderByDesc('id')
            ->limit(self::LIMITE_LISTA)
            ->get()
            ->map(fn (BemEncontrado $b) => [
                'tipo' => Bem::TIPOS[$b->tipo] ?? $b->tipo,
                'identificador' => $b->identificador,
                'descricao' => $b->descricao ? mb_strimwidth((string) $b->descricao, 0, 90, '…') : null,
                'vinculo' => Bem::VINCULOS[$b->vinculo] ?? Bem::VINCULOS[Bem::VINCULO_INDETERMINADO],
                'local' => trim(($b->municipio ?: '').($b->uf ? ' / '.$b->uf : ''), ' /') ?: null,
                'url' => $this->urlDoAlvo($b),
            ])
            ->all();
    }

    /**
     * O id do alvo tem de sair da coluna que o `alvo_tipo` manda: a linha pode ter os DOIS ids
     * preenchidos (participante que também é cliente), e escolher pelo primeiro não-nulo levaria
     * `/app/bens/cliente/{id_do_participante}` — 404 ou, pior, o alvo de outra pessoa.
     */
    private function urlDoAlvo(BemEncontrado $bem): ?string
    {
        $id = $bem->alvo_tipo === BemEncontrado::ALVO_CLIENTE ? $bem->cliente_id : $bem->participante_id;

        return $id ? route('app.bens.alvo', ['tipo' => $bem->alvo_tipo, 'id' => $id]) : '/app/bens';
    }

    /**
     * "Precisa de atenção" da visão imobiliária — mesmo shape do cockpit (a view do card é
     * compartilhada). O que trava um fechamento: certidão vencida, alerta grave e parte em risco.
     *
     * @return array<int,array<string,mixed>>
     */
    private function triagem(int $userId): array
    {
        $alertasAlta = (int) ($this->alertaCentralService->obterResumo($userId)['por_severidade']['alta'] ?? 0);

        $certidoesDesatualizadas = ConsultaResultado::query()
            ->join('participantes', 'participantes.id', '=', 'consulta_resultados.participante_id')
            ->where('participantes.user_id', $userId)
            ->where('consulta_resultados.status', ConsultaResultado::STATUS_SUCESSO)
            ->where('consulta_resultados.consultado_em', '<', now()->subDays(30))
            ->distinct('consulta_resultados.participante_id')
            ->count('consulta_resultados.participante_id');

        // Vínculo que o produto NÃO conseguiu classificar: a linha existe, mas ninguém pode
        // afirmar de quem é o bem. É a pendência mais cara de ignorar antes de fechar negócio.
        $vinculoIndeterminado = BemEncontrado::where('user_id', $userId)
            ->whereIn('tipo', self::TIPOS_IMOVEL)
            ->where(fn ($q) => $q->where('vinculo', Bem::VINCULO_INDETERMINADO)->orWhereNull('vinculo'))
            ->count();

        return [
            ['chave' => 'alertas_alta', 'label' => 'Alertas de alta severidade', 'count' => $alertasAlta, 'hex' => '#dc2626', 'url' => '/app/alertas'],
            ['chave' => 'certidoes', 'label' => 'Certidões desatualizadas (+30d)', 'count' => (int) $certidoesDesatualizadas, 'hex' => '#b45309', 'url' => '/app/consultas'],
            ['chave' => 'risco', 'label' => 'Partes em risco alto ou crítico', 'count' => $this->dashboardDataService->contarRisco($userId), 'hex' => '#ca8a04', 'url' => '/app/participantes'],
            ['chave' => 'vinculo', 'label' => 'Imóveis com vínculo indeterminado', 'count' => $vinculoIndeterminado, 'hex' => '#ca8a04', 'url' => '/app/bens'],
        ];
    }
}
