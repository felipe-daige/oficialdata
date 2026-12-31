<?php

namespace App\Services\Provedores;

use App\Models\IntegracaoStatus;
use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Notifications\MensalidadeProvedorAdmin;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Provedor cobrado por ASSINATURA — até quando podemos consultar, e o que fazer quando não podemos.
 *
 * 🔴 **Por que existe (lote 629, 2026-09-13).** O caixa dos provedores (`SaldoProvedorService`)
 * responde "quanto ainda temos"; o bot do Telegram não tem saldo nenhum — tem mensalidade. Quando
 * ela venceu, o bot passou a responder *"Seu plano expirou. Por favor, renove o seu plano"* em vez
 * da ficha. A plataforma leu isso como "resposta fora do formato": estornou o cliente, manteve as
 * CINCO fontes na vitrine e não avisou ninguém. Cada consulta seguinte gastava mensagem na conta
 * do Telegram, fazia o cliente esperar e voltava com "tente de novo em alguns minutos" — sobre
 * algo que só volta quando alguém paga.
 *
 * Três responsabilidades, e a ordem entre elas importa:
 *
 * 1. **Travar** — o bloqueio é por PROVEDOR e alcança todas as fontes dele, derivadas do registry
 *    (`provider()`), nunca de uma lista à mão que envelheceria na próxima fonte do bot.
 * 2. **Avisar** — uma vez por bloqueio, por e-mail + Telegram de plantão (o canal do
 *    `@oficialdatabot`, que é outro caminho: ele fala pela Bot API e não depende da ponte nem do
 *    plano vencido).
 * 3. **Lembrar** — antes de vencer, porque o conserto leva um Pix e não um deploy.
 *
 * 🔴 **Quem TRAVA é a resposta do bot, não o calendário.** A data de validade é estimativa nossa
 * (pagamento + 30 dias); o plano do fornecedor pode durar algumas horas a mais. Travar por
 * calendário tiraria da venda uma origem que ainda responde — por isso `bloqueado()` lê o flag
 * escrito por uma resposta REAL, e o vencimento por data apenas avisa.
 *
 * Contrato do bot e ledger: docs/provedores/skynet/README.md.
 */
class MensalidadeProvedorService
{
    public const ESTADO_SEM_REGISTRO = 'sem_registro';

    public const ESTADO_EM_DIA = 'em_dia';

    public const ESTADO_VENCENDO = 'vencendo';

    public const ESTADO_VENCIDA = 'vencida';

    public function __construct(
        private FonteRegistry $registry,
        private FonteSaudeService $saude,
        private IproyalApi $iproyal,
    ) {}

    /** Provedores cobrados por assinatura, na ordem do catálogo. @return list<string> */
    public function provedores(): array
    {
        return array_keys((array) config('provedores.mensalidades', []));
    }

    public function cobradoPorMensalidade(string $provedor): bool
    {
        return in_array($provedor, $this->provedores(), true);
    }

    /**
     * As fontes que dependem desta assinatura — derivadas do registry, nunca listadas à mão.
     *
     * @return list<string>
     */
    public function fontesDe(string $provedor): array
    {
        // Proxy pago (IPRoyal): dependem dele os pontos que o DECLARAM (e não só os que saem por ele
        // agora — desligado, a efetiva vira "recusa" e a lista sumiria justo quando importa). Lidos
        // da mesma tabela que o `egresso:tabela` imprime.
        if (($egresso = config("provedores.mensalidades.{$provedor}.egresso")) !== null) {
            return array_values(array_keys(array_filter(
                \App\Support\Egresso\Egresso::tabela(),
                fn (array $linha) => in_array($egresso, explode('→', (string) $linha['declarada']), true),
            )));
        }

        return array_values(array_map(
            fn ($fonte) => $fonte->chave(),
            array_filter($this->registry->todas(), fn ($fonte) => $fonte->provider() === $provedor),
        ));
    }

    /** A assinatura está vencida segundo a ORIGEM (não segundo o calendário)? */
    public function bloqueado(string $provedor): bool
    {
        return (bool) Cache::get($this->chaveBloqueio($provedor));
    }

    /**
     * A origem disse que o plano venceu. Tira as fontes do ar e avisa — **uma vez**.
     *
     * @return bool `true` quando este é o bloqueio novo (foi quem avisou), `false` quando já
     *              estava bloqueado. É o que impede um lote de 5 fontes mandar 5 e-mails iguais.
     */
    public function registrarExpiracao(string $provedor, string $evidencia): bool
    {
        if ($this->bloqueado($provedor)) {
            return false;
        }

        // Sem TTL: só sai por pagamento registrado. Mesma forma do congelamento da ponte — uma
        // trava que se desfaz sozinha vira atraso, com a causa intacta do outro lado.
        Cache::forever($this->chaveBloqueio($provedor), [
            'em' => now()->toIso8601String(),
            'evidencia' => mb_substr($evidencia, 0, 300),
        ]);

        $fontes = $this->fontesDe($provedor);

        foreach ($fontes as $chave) {
            $this->saude->marcarMensalidadeVencida($chave, 'a assinatura do provedor venceu e a origem recusa novas consultas.');
        }

        Log::warning('Mensalidade de provedor vencida: fontes fora da venda', [
            'provedor' => $provedor,
            'fontes' => $fontes,
            'evidencia' => mb_substr($evidencia, 0, 300),
        ]);

        $this->avisarAdmins($provedor, self::ESTADO_VENCIDA, $fontes, $evidencia);

        return true;
    }

    /**
     * Registra o pagamento do período e devolve as fontes à venda.
     *
     * A validade conta do PAGAMENTO (30 dias corridos), não do dia 1º — é assim que o fornecedor
     * conta, e inventar um ciclo de calendário aqui faria o lembrete tocar no dia errado todo mês.
     */
    public function registrarPagamento(
        string $provedor,
        float $valor,
        ?\DateTimeInterface $pagoEm = null,
        ?int $userId = null,
        ?string $observacao = null,
    ): ProvedorSaldo {
        $pagoEm = Carbon::instance($pagoEm ? Carbon::instance($pagoEm) : now());
        $dias = (int) config("provedores.mensalidades.{$provedor}.dias", 30);

        $linha = ProvedorSaldo::create([
            'provedor' => $provedor,
            'saldo_reais' => $valor,
            'tipo' => ProvedorSaldo::TIPO_MENSALIDADE,
            'registrado_por_user_id' => $userId,
            'observacao' => $observacao,
            'referencia_em' => $pagoEm,
            'valido_ate' => $pagoEm->copy()->addDays($dias),
        ]);

        Cache::forget($this->chaveBloqueio($provedor));
        Cache::forget($this->chaveAvisoVencimento($provedor));

        foreach ($this->fontesDe($provedor) as $chave) {
            $this->saude->reabrirSeDerrubadaPelaMensalidade($chave);
        }

        Log::info('Mensalidade de provedor registrada', [
            'provedor' => $provedor,
            'valor' => $valor,
            'valido_ate' => $linha->valido_ate?->toDateString(),
            'por_user_id' => $userId,
        ]);

        return $linha;
    }

    /**
     * Situação da assinatura para a tela e para o lembrete.
     *
     * @return array{
     *   provedor: string, rotulo: string, estado: string, valido_ate: ?Carbon,
     *   dias_restantes: ?int, valor_reais: float, pago_em: ?Carbon, bloqueado: bool,
     *   fontes: list<string>, fontes_fora: int
     * }
     */
    public function situacao(string $provedor, bool $lerOrigem = true): array
    {
        $ultima = ProvedorSaldo::ultimaMensalidadeDe($provedor);
        $validoAte = $ultima?->valido_ate;

        // IPRoyal com token (01/12/2026): o saldo REAL vence a estimativa pela data do pagamento
        // registrado, que mandou "vencida" por um mês com os dois proxies no ar.
        $api = $lerOrigem ? $this->lerApi($provedor) : [];
        $saldoGb = $api['saldo_gb'] ?? null;
        $renovacaoAutomatica = $api['renovacao_automatica'] ?? null;
        $validoAte = $api['expira'] ?? $validoAte;
        $avisarTrafegoGb = (float) config("provedores.mensalidades.{$provedor}.avisar_trafego_gb", 0.5);

        $avisarAntes = (int) config("provedores.mensalidades.{$provedor}.avisar_dias_antes", 5);

        // Dias INTEIROS que faltam, contados do fim do dia do vencimento: quem paga não pensa em
        // horas, e arredondar para baixo faria o último dia aparecer como "vence hoje" desde a
        // manhã anterior.
        $dias = $validoAte ? (int) floor(now()->diffInDays($validoAte, false)) : null;

        // Plano por GB (IPRoyal residencial): o corte real é o GB acabar, então o consumo medido
        // desde o último pagamento também põe o cartão em "vencendo".
        $franquiaMb = config("provedores.mensalidades.{$provedor}.franquia_mb");
        $consumoMb = $franquiaMb !== null ? $this->consumoMbDesde($provedor, $ultima?->referencia_em) : null;
        $consumoAlto = $saldoGb !== null
            ? $saldoGb < $avisarTrafegoGb
            : $franquiaMb !== null && $consumoMb !== null
                && $consumoMb >= $franquiaMb * (int) config("provedores.mensalidades.{$provedor}.avisar_consumo_pct", 80) / 100;

        $estado = match (true) {
            // Tráfego residencial não expira: com o saldo lido, a data não entra na conta.
            $saldoGb !== null => match (true) {
                $saldoGb <= 0 => self::ESTADO_VENCIDA,
                $consumoAlto => self::ESTADO_VENCENDO,
                default => self::ESTADO_EM_DIA,
            },
            $validoAte === null => self::ESTADO_SEM_REGISTRO,
            $validoAte->isPast() => self::ESTADO_VENCIDA,
            // Renovação automática ligada no pedido: o cartão de crédito paga sozinho, e "vence em
            // breve" todo dia por 5 dias seria ruído. Se a renovação falhar, a data passa e avisa.
            $renovacaoAutomatica === true => self::ESTADO_EM_DIA,
            ($dias !== null && $dias <= $avisarAntes) || $consumoAlto => self::ESTADO_VENCENDO,
            default => self::ESTADO_EM_DIA,
        };

        $fontes = $this->fontesDe($provedor);

        return [
            'provedor' => $provedor,
            'rotulo' => (string) config("provedores.mensalidades.{$provedor}.rotulo", config("provedores.rotulos.{$provedor}", $provedor)),
            'estado' => $estado,
            'valido_ate' => $saldoGb !== null ? null : $validoAte,
            'dias_restantes' => $saldoGb !== null ? null : $dias,
            'valor_reais' => (float) ($ultima?->saldo_reais ?? config("provedores.mensalidades.{$provedor}.valor_reais", 0)),
            'pago_em' => $ultima?->referencia_em,
            'bloqueado' => $this->bloqueado($provedor),
            'moeda' => config("provedores.mensalidades.{$provedor}.moeda"),
            'franquia_mb' => $franquiaMb !== null ? (int) $franquiaMb : null,
            'consumo_mb' => $consumoMb,
            'consumo_alto' => $consumoAlto,
            'lido_da_api' => $api !== [],
            'saldo_gb' => $saldoGb,
            'avisar_trafego_gb' => $avisarTrafegoGb,
            'saldo_conta_usd' => $api['saldo_conta_usd'] ?? null,
            'renovacao_automatica' => $renovacaoAutomatica,
            'fontes' => $fontes,
            'fontes_fora' => IntegracaoStatus::whereIn('chave', $fontes)
                ->where('status', IntegracaoStatus::STATUS_FORA)
                ->count(),
        ];
    }

    /**
     * O que a API da IPRoyal diz deste cartão, quando ele declara `api_iproyal` e há token.
     * Leitura que falhou some do array, e o cartão volta ao cálculo pela data.
     *
     * @return array{saldo_gb?: float, expira?: Carbon, renovacao_automatica?: bool, saldo_conta_usd?: float}
     */
    private function lerApi(string $provedor): array
    {
        $tipo = config("provedores.mensalidades.{$provedor}.api_iproyal");

        if ($tipo === null || ! $this->iproyal->configurada()) {
            return [];
        }

        $leitura = [];

        if ($tipo === 'trafego' && ($gb = $this->iproyal->trafegoResidencialGb()) !== null) {
            $leitura['saldo_gb'] = $gb;
        }

        if ($tipo === 'pedido_isp' && ($pedido = $this->iproyal->pedidoIsp()) !== null) {
            $leitura['expira'] = $pedido['expira'];
            $leitura['renovacao_automatica'] = $pedido['renovacao_automatica'];
        }

        // A carteira só acompanha uma leitura principal: sozinha ela não diz nada do cartão.
        if ($leitura !== [] && ($usd = $this->iproyal->saldoContaUsd()) !== null) {
            $leitura['saldo_conta_usd'] = $usd;
        }

        return $leitura;
    }

    /**
     * MB que a saída paga gastou desde o pagamento, pelo `ContadorBytes` do egresso (40 dias de
     * histórico). É APROXIMAÇÃO para baixo: o contador vê o payload, não o overhead TLS nem o que o
     * CapSolver faz pelo nosso proxy — por isso o alerta toca a 80%, não a 100%.
     */
    private function consumoMbDesde(string $provedor, ?\DateTimeInterface $desde): ?float
    {
        $egresso = config("provedores.mensalidades.{$provedor}.egresso");

        if ($egresso === null || $desde === null) {
            return null;
        }

        $bytes = 0;
        $dia = Carbon::instance($desde)->timezone('America/Sao_Paulo')->startOfDay();
        $hoje = now('America/Sao_Paulo')->startOfDay();

        for (; $dia->lte($hoje); $dia->addDay()) {
            foreach (\App\Support\Egresso\ContadorBytes::ler($dia->format('Y-m-d'))[$egresso] ?? [] as $soma) {
                $bytes += (int) $soma['bytes'];
            }
        }

        return round($bytes / 1048576, 1);
    }

    /** @return list<array<string, mixed>> */
    public function situacoes(bool $lerOrigem = true): array
    {
        return array_map(fn (string $p) => $this->situacao($p, $lerOrigem), $this->provedores());
    }

    /**
     * Lembrete de vencimento — **uma vez por dia**, e só enquanto está para vencer.
     *
     * Vencida sem bloqueio ainda avisa: a data passou e a origem pode recusar a qualquer consulta.
     * Já bloqueada não avisa de novo — o e-mail do bloqueio é mais grave e já foi.
     */
    public function lembrarVencimentos(bool $forcar = false): int
    {
        $avisados = 0;

        foreach ($this->provedores() as $provedor) {
            $situacao = $this->situacao($provedor);

            if ($situacao['bloqueado']
                || ! in_array($situacao['estado'], [self::ESTADO_VENCENDO, self::ESTADO_VENCIDA], true)) {
                continue;
            }

            $chave = $this->chaveAvisoVencimento($provedor);

            if (! $forcar && Cache::get($chave) === now()->toDateString()) {
                continue;
            }

            $this->avisarAdmins($provedor, $situacao['estado'], $situacao['fontes'], null, $situacao);
            Cache::put($chave, now()->toDateString(), now()->addDays(2));
            $avisados++;
        }

        return $avisados;
    }

    /**
     * Best-effort, sempre: este método roda no caminho de falha de uma consulta paga. Uma exceção
     * aqui viraria erro interno do job, e o cliente ficaria sem dado E sem estorno.
     */
    private function avisarAdmins(string $provedor, string $estado, array $fontes, ?string $evidencia = null, ?array $situacao = null): void
    {
        try {
            $admins = User::where('is_admin', true)->get();

            if ($admins->isEmpty()) {
                Log::warning('Mensalidade de provedor sem admin para avisar', ['provedor' => $provedor]);

                return;
            }

            $situacao ??= $this->situacao($provedor);

            Notification::send($admins, new MensalidadeProvedorAdmin(
                provedor: $provedor,
                rotulo: (string) $situacao['rotulo'],
                estado: $estado,
                valorReais: (float) $situacao['valor_reais'],
                moeda: $situacao['moeda'] ?? null,
                consumoMb: $situacao['consumo_mb'] ?? null,
                franquiaMb: $situacao['franquia_mb'] ?? null,
                validoAte: $situacao['valido_ate'],
                diasRestantes: $situacao['dias_restantes'],
                fontes: $fontes,
                evidencia: $evidencia,
                // Só a resposta da origem trava (registrarExpiracao grava o flag antes de chamar
                // aqui). Vencida pela DATA é outro aviso, com outro texto.
                bloqueado: (bool) $situacao['bloqueado'],
                saldoGb: $situacao['saldo_gb'] ?? null,
            ));
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre mensalidade de provedor', [
                'provedor' => $provedor,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * O que o CLIENTE lê quando a consulta esbarra numa assinatura vencida.
     *
     * 🔴 Duas coisas que o texto tem de fazer, e a segunda é a que faltava no lote 629: dizer que
     * **não houve cobrança** (o dinheiro é a primeira pergunta de quem viu a busca falhar) e dar
     * uma SAÍDA. "Tente de novo em alguns minutos" era pior que nada — a origem não volta com o
     * tempo, volta com um pagamento nosso, e o cliente repetia a busca à toa.
     *
     * O canal é o WhatsApp de suporte TÉCNICO: uma origem nossa fora do ar é defeito da
     * plataforma, não dúvida comercial.
     */
    public function mensagemAoCliente(string $provedor): string
    {
        $whatsapp = trim((string) config('support.whatsapp_url'));

        $texto = 'Esta busca depende de uma origem que está temporariamente indisponível para a '
            .'plataforma inteira, não é um problema com o documento consultado. Nada foi cobrado de '
            .'você, e a nossa equipe já foi avisada automaticamente.';

        return $whatsapp === ''
            ? $texto
            : $texto.' Se precisar desta consulta com urgência, fale com o administrador: '.$whatsapp;
    }

    private function chaveBloqueio(string $provedor): string
    {
        return "provedor-mensalidade-vencida:{$provedor}";
    }

    private function chaveAvisoVencimento(string $provedor): string
    {
        return "provedor-mensalidade-avisado:{$provedor}";
    }
}
