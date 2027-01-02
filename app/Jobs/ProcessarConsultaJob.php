<?php

namespace App\Jobs;

use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CibImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpCcmFonte;
use App\Services\Consultas\Fontes\CndFederalFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use App\Services\Consultas\InscricaoMunicipalResolver;
use App\Services\Consultas\PausaProvedor;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Consultas\ThrottleProvider;
use App\Support\Consultas\MetadadosFonte;
use App\Support\Consultas\PrazoDoAlvo;
use App\Support\Documento;
use App\Support\Pdf\OrigemComprovante;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class ProcessarConsultaJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels {
        InteractsWithQueue::attempts as private tentativasDaFila;
    }

    public int $tries = 3;

    public ?int $maxExceptions = null;

    private ?\DateTimeInterface $filaSigefAte = null;

    private ?int $tentativaSigef = null;

    private ?int $tentativaAposCib = null;

    /**
     * Orçamento de tempo DESTE job, calculado no construtor a partir das fontes pedidas.
     *
     * 🔴 O `--timeout=600` do worker quase custou uma entrega: o lote 432 (2026-08-28) consumiu
     * **591 s de 600** com duas certidões do TJMG. Job morto ali morre DEPOIS de o tribunal ter
     * protocolado — o dinheiro volta e ficam solicitações órfãs (foi o lote 431). O valor da
     * PROPRIEDADE vence o `--timeout` do worker, então é aqui que a folga é criada.
     */
    public int $timeout = 600;

    /**
     * A resposta da fonte em curso veio do cache de dedup numa tentativa 2+ do JOB — a anterior
     * morreu depois de pagar. Desliga a conversão HTML→PDF do comprovante desta fonte; ver
     * `consultarProvider()`. Não serializa com o job: é estado da execução.
     */
    private bool $replayDeTentativaAnterior = false;

    /** @var array<string, float> R$ que cada fonte já custou neste alvo, falhas incluídas (teto da repetição) */
    private array $gastoPorFonte = [];

    /**
     * Busca nacional em sequência por conta: o lote que precisa fechar antes deste começar, e quantas
     * buscas há na frente. Fora do construtor de propósito: job serializado antes desta versão não traz as
     * propriedades, e só o default da classe sobrevive ao unserialize.
     */
    public ?int $aguardaLote = null;

    public int $posicaoFila = 0;

    /**
     * API acima do teto da conta (`api.em_voo`, 07/12/2026): o lote foi aceito NA ESPERA e só roda
     * quando a conta tiver vez (`VagaApiConta::tomar`). Fora do construtor pelo mesmo motivo acima.
     */
    public bool $esperaVagaApi = false;

    public int $posicaoEsperaApi = 0;

    /** Prazo deste alvo (`resultado_resumo.prazo_segundos` do lote); só existe durante o `handle()`. */
    private ?PrazoDoAlvo $prazo = null;

    public function __construct(
        public int $loteId,
        public string $alvoTipo,   // 'participante' | 'cliente'
        public int $alvoId,
        public int $userId,
        public string $tabId,
        public array $consultasIncluidas,
        public array $alvo,
        public array $etapas,
        // Posição (1-based) deste alvo no lote e total de alvos — para o progresso ser GLOBAL
        // (não resetar a 0% a cada empresa num lote multi-CNPJ). Default = lote de 1 alvo.
        public int $alvoIndice = 1,
        public int $totalAlvos = 1,
        // Reconsulta: quando não-null, só estas fontes (por chave) são processadas — o resto do
        // plano é pulado. Usado pelo retry pra re-bater a InfoSimples apenas nas fontes que
        // falharam, sem custo nas que já deram certo. Default null = processa o plano inteiro.
        public ?array $somenteFontes = null,
        // Faixa da barra ocupada por esta fase (default 0→100 = a Consulta CNPJ inteira, sem
        // mudança de comportamento). O clearance completo usa 50→95, porque os documentos já
        // consumiram a primeira metade — sem isso a barra voltava pra 0 na fase da contraparte.
        public int $pctBase = 0,
        public int $pctSpan = 100,
        // Emitir a etapa `inicializacao` (1) ao começar o alvo. No clearance completo isso é
        // desligado: a etapa 1 já foi cumprida pela fase dos documentos, e reemiti-la faria o strip
        // VOLTAR pra "Preparando consulta" no meio da consulta da contraparte.
        public bool $emitirInicializacao = true,
        // Lote avulso por fontes (advocacia): PREÇO DE VENDA por chave de fonte, em R$. O estorno
        // de falha estornável devolve o que foi COBRADO do usuário (ex.: R$ 1,00/fonte), não o
        // custo interno InfoSimples (consultas.fontes.*). Null = lote de plano (comportamento
        // original: estorna o custo interno da fonte).
        public ?array $precosVenda = null,
        // SONDA do breaker: esta execução pode chamar a origem MESMO com a fonte `fora`.
        //
        // 🔴 Sem isto o breaker era uma TRAVA, não um disjuntor. Medido na `cnd_federal` em
        // 2026-09-03: breaker abriu 01:01:34, último contato com a origem 01:11:41, e das 01:11 às
        // 04:45 as pendências #6–#9 subiram de tentativa 3 para 4 sem UMA chamada
        // (`provedor_custos` e `fonte_saude_eventos` vazios na janela). A causa é circular —
        // reabrir exige sucesso, sucesso exige chamada, e `fontesDe()` corta a fonte `fora` antes
        // do laço. Como a vitrine também não vende fonte `fora`, nada mais no sistema a chamava:
        // as 5 pendências queimariam a escada inteira e estornariam em 05/09 sem nenhuma tentativa
        // real, e a CND Federal ficaria fora da vitrine até um humano reparar à mão.
        //
        // Só o caminho da SONDA passa true, e `PendenciaService::sondas()` já garante UMA pendência
        // por fonte por ciclo — o teto de chamadas na origem morta não muda.
        public bool $sondarForaDoAr = false,
        // Resposta externa já comprada antes de o alvo existir. O payload leva só token opaco; a
        // ficha fica no cache do servidor, vinculada a este lote. Hoje vale para `/cpf3`.
        public ?array $preconsultas = null,
        // Esta execução é o RETESTE de uma `ConsultaPendencia` já aberta (via
        // `ConsultaCnpjPendenciaHandler`/`ReprocessarPendenciasCommand`), não a passada original.
        //
        // 🔴 É ela que gateia o carimbo de INDISPONÍVEL (fora do ar / sem fonte registrada) desde
        // 2026-10-14: num reteste de pendência quem é dona do valor retido é a pendência. Antes o
        // gate era `somenteFontes !== null`, verdadeiro também em todo lote à la carte — e a fonte
        // fora do ar sumia sem bloco e sem estorno do cliente que pagou. Sem este parâmetro, `RetryConsultaService::montarJob()` e
        // `ConsultaCnpjPendenciaHandler::reprocessar()` quebravam com `Unknown named parameter` em
        // TODA chamada — retry manual e reteste automático de pendência ficaram fora do ar em
        // produção até aqui (achado e corrigido em 2026-09-19, fora do escopo do commit que o traz;
        // a mudança em si — a chamada dos dois sites acima — já estava commitada, só faltava isto).
        public bool $retesteDePendencia = false,
        // Capturado pelo servidor na compra administrativa; nunca aceito do payload do alvo.
        public ?int $atorEstadualAdminId = null,
        // Busca processual nacional (API, 11/11/2026): índice da FATIA (sistema) deste job dentro da
        // cadeia do alvo. Várias fatias do mesmo alvo no mesmo lote precisam de chave de estorno
        // própria — a chave por alvo é sobrescrita (`Cache::put`). Null = um job por alvo, como sempre.
        public ?int $fatia = null,
        public ?int $atorSerasaId = null,
        // Relatório, pedido da Ficha e reconsulta: a permissão foi conferida quando o pedido foi aceito,
        // e aqui não há mais administrador na sessão. Vem do lote gravado, nunca do payload.
        public bool $serasaDoPedido = false,
    ) {
        $this->timeout = $this->orcamentoSegundos();
        if ($this->usaCib()) {
            $this->maxExceptions = 3;
        }
        if ($this->usaSigefProprio()) {
            // Esperar o lock não é uma tentativa na origem. Prazo fixo no payload,
            // sem renovar a janela a cada release, e teto de exceções preservado.
            $this->filaSigefAte = now()->addMinutes(max(1, (int) config('consultas.lote.stale_minutos', 20)))->toImmutable();
            $this->maxExceptions = 3;
        }
    }

    private function usaCib(): bool
    {
        // O reteste de pendência é síncrono e já tem sua própria escada de tentativas.
        return ! $this->retesteDePendencia && in_array('cib_imovel',
            $this->somenteFontes ?? array_merge(array_keys($this->consultasIncluidas), array_values($this->consultasIncluidas)), true);
    }

    /** Erro explícito do atendente segue o teto do auto-retry, usando o mesmo ID e prazo. */
    private function retentarCib(string $id): bool
    {
        $max = (int) config('consultas.retry.auto.por_fonte.cib_imovel', config('consultas.retry.auto.max_tentativas', 1));
        $chave = 'cib:'.$id.':erros';
        Cache::add($chave, 0, 21600);

        return Cache::increment($chave) <= $max;
    }

    public function retryUntil(): ?\DateTimeInterface
    {
        if ($this->usaCib()) {
            // Laravel grava esta data no payload original. Cada release preserva o limite de
            // exceções, sem gastar as três tentativas só de esperar a vez do atendente.
            $janela = $this->esperaVagaApi ? DesfechoLoteResolver::janelaEsperaApi($this->posicaoEsperaApi)
                : max(1, (int) config('consultas.lote.stale_minutos', 20));

            return now()->addMinutes($janela + DesfechoLoteResolver::folgaCib())->toImmutable();
        }

        if ($this->filaSigefAte !== null) {
            return $this->filaSigefAte;
        }

        // Quem espera a vez da conta na API: cada volta à fila não é tentativa; o prazo é a janela do
        // lote, que cresce com a posição (`DesfechoLoteResolver::janelaMinutosDe`).
        if ($this->esperaVagaApi) {
            return now()->addMinutes(\App\Services\Consultas\DesfechoLoteResolver::janelaEsperaApi($this->posicaoEsperaApi))->toImmutable();
        }

        // Fatia da busca nacional: cada reentrega barrada pela trava conta uma tentativa, e estourar as
        // três falhava a fatia e CANCELAVA o resto da busca com a execução original viva (lote 1170).
        // O limite vira a janela da busca; exceção de verdade segue com teto em `maxExceptions`. Lido
        // quando o elo entra na fila (payload), não quando a cadeia nasce.
        return $this->fatiaDoJob() !== null
            // Quem espera a vez ganha uma janela por busca na frente: o prazo é contado na fila.
            ? now()->addMinutes(max(1, (int) config('api.busca_nacional.janela_lote_minutos', 90)) * ($this->posicaoFila + 1))->toImmutable()
            : null;
    }

    /** Lote da API na espera e a conta ainda sem vez? Quem toma a vaga a marca (`VagaApiConta::tomar`). */
    private function aguardaVagaApi(): bool
    {
        return $this->esperaVagaApi && ! app(\App\Services\Api\VagaApiConta::class)->tomar($this->loteId);
    }

    /** A busca anterior da mesma conta ainda está aberta? Lote apagado ou fechado libera a vez. */
    private function aguardaBuscaAnterior(): bool
    {
        return $this->aguardaLote !== null && \App\Models\ConsultaLote::query()
            ->whereKey($this->aguardaLote)
            ->whereIn('status', [\App\Models\ConsultaLote::STATUS_PENDENTE, \App\Models\ConsultaLote::STATUS_PROCESSANDO])
            ->exists();
    }

    public function attempts()
    {
        return $this->tentativaAposCib ?? $this->tentativaSigef ?? $this->tentativasDaFila();
    }

    private function usaSigefProprio(): bool
    {
        $fontes = $this->somenteFontes ?? array_merge(array_keys($this->consultasIncluidas), array_values($this->consultasIncluidas));

        return (in_array('sigef_parcelas', $fontes, true) && config('sigef.provider') === 'rpa_sigef_parcelas'
                && config('sigef.habilitado', false))
            || (in_array('sigef_detalhes_parcela', $fontes, true) && config('sigef.detalhes.provider') === 'rpa_sigef_detalhes'
                && config('sigef.detalhes.habilitado', false));
    }

    /**
     * Quanto tempo este job pode levar, somando o extra MEDIDO das fontes lentas.
     *
     * 🔴 O teto é DERIVADO do `retry_after` da fila, nunca escolhido à mão: job que passa dele é
     * re-reservado enquanto ainda roda, e numa fonte não idempotente isso protocola o mesmo pedido
     * DUAS vezes no tribunal. A margem de 100 s cobre o intervalo de varredura.
     */
    private function orcamentoSegundos(): int
    {
        $cfg = (array) config('consultas.orcamento_job', []);
        $extras = (array) ($cfg['extra_por_fonte'] ?? []);

        // As fontes que este job realmente vai rodar: numa reconsulta, só as que foram pedidas.
        $fontes = $this->somenteFontes ?? array_keys($this->consultasIncluidas);

        $orcamento = (int) ($cfg['base'] ?? 600);

        foreach ($fontes as $chave) {
            $orcamento += (int) ($extras[(string) $chave] ?? 0);
        }

        $teto = (int) config('queue.connections.database.retry_after', 90) - 100;

        return max(60, min($orcamento, $teto));
    }

    /**
     * Amarra o ledger de custo do provedor a ESTE lote.
     *
     * 🔴 `RegistroCustoProvedor::contexto()` existia desde que o ledger nasceu e NINGUÉM o
     * chamava: em 2026-09-08 as 920 linhas de `provedor_custos` em produção tinham
     * `consulta_lote_id` nulo — 100%. A falha era muda, do jeito mais caro: a trilha do operador
     * não conseguia dizer o que UM pedido custou e, para ter algum número, mostrava
     * `Fonte::custoCreditos()` (preço de TABELA) na coluna "custo provedor". No lote 570 isso
     * anunciava R$ 2,00 de custo sobre R$ 0,24 realmente faturados pela InfoSimples, e uma margem
     * de −R$ 1,56 onde a real era zero.
     *
     * 🔴 Middleware, e não uma linha no `handle()`, por causa do `finally`. O registro é
     * **singleton** (`AppServiceProvider`) num worker de processo longo: sem limpar o contexto o
     * lote seguinte herdaria o id deste, e um job que estoura no meio deixaria a marca colada em
     * tudo que viesse depois. Errar aqui é pior que não marcar — atribui gasto ao pedido errado.
     */
    public function middleware(): array
    {
        $middleware = [
            // Busca nacional esperando a anterior da conta: volta à fila sem ocupar worker. Antes da
            // trava (quem espera não está executando) e no MESMO elo, que é o `[0]` que os testes rodam.
            fn (self $job, \Closure $next) => $job->aguardaBuscaAnterior() ? $job->release(60) : ($job->aguardaVagaApi() ? $job->release(\App\Services\Api\VagaApiConta::RELEASE_SEGUNDOS) : $job->semExecucaoEmDobro(function () use ($job, $next) {
                $custo = app(\App\Services\Provedores\RegistroCustoProvedor::class);
                $custo->contexto('consulta', $job->loteId, $job->accountIdDoLote());

                try {
                    return $next($job);
                } finally {
                    $custo->esquecerContexto();
                }
            })),
        ];

        if ($this->usaSigefProprio()) {
            // Um job por alvo pode rodar em cada worker. O broker recusa concorrentes:
            // reservar a mesma sessão ANTES do handle faz os demais aguardarem na fila.
            $middleware[] = (new WithoutOverlapping('rpa:sigef:sessao'))
                ->shared()->releaseAfter(30)->expireAfter($this->timeout + 60);
            $middleware[] = function (self $job, \Closure $next) {
                $uuid = $job->job?->payload()['uuid'] ?? null;
                if ($job->filaSigefAte !== null && is_string($uuid) && $uuid !== '') {
                    // Só conta passagens que adquiriram a sessão. O guard de pedidos
                    // não idempotentes e o replay não podem confundir espera com execução.
                    $marca = 'consulta:sigef:execucoes:'.$uuid;
                    Cache::add($marca, 0, 21600);
                    $job->tentativaSigef = (int) Cache::increment($marca);
                }

                return $next($job);
            };
        }

        return $middleware;
    }

    /**
     * Roda só se nenhuma outra execução DESTE job estiver viva — ver `TravaReentrega`.
     *
     * 🔴 A reentrega barrada não pode terminar como sucesso: o framework encadearia o próximo elo e
     * contaria no batch outra vez (o do lote 1170 fechou com −9 pendentes). Ela volta à fila e, quando a
     * original tiver terminado, sai sem elo e sem batch.
     */
    public function semExecucaoEmDobro(\Closure $rodar): mixed
    {
        $uuid = $this->job?->uuid();
        if (! is_string($uuid) || $uuid === '') {
            return $rodar();
        }

        $trava = new \App\Support\Consultas\TravaReentrega($uuid);
        if (! $trava->adquirir()) {
            // Fora da busca nacional a próxima volta estouraria as tentativas e falharia o batch de um
            // job que está rodando. A trava prova que a original vive: é ela quem termina.
            if ($this->retryUntil() === null && $this->tentativasDaFila() >= $this->tries) {
                $this->descartarReentrega('original ainda rodando');
            } else {
                \Illuminate\Support\Facades\Log::info('consulta: reentrega aguarda a execução original', $this->contextoReentrega());
                $this->release(60);
            }

            return null;
        }

        try {
            if ($trava->concluida()) {
                $this->descartarReentrega('original já terminou');

                return null;
            }

            $resultado = $rodar();
            if (! $this->job->isReleased() && ! $this->job->hasFailed()) {
                $trava->marcarConcluida();
            }

            return $resultado;
        } finally {
            $trava->soltar();
        }
    }

    private function descartarReentrega(string $motivo): void
    {
        \Illuminate\Support\Facades\Log::warning('consulta: reentrega descartada', ['motivo' => $motivo] + $this->contextoReentrega());
        $this->chained = [];
        $this->batchId = null;
        $this->delete();
    }

    /** @return array<string, mixed> */
    private function contextoReentrega(): array
    {
        return ['consulta_lote_id' => $this->loteId, 'fatia' => $this->fatiaDoJob(), 'fontes' => $this->somenteFontes, 'tentativa' => $this->tentativasDaFila()];
    }

    /**
     * A conta dona deste lote, para o ledger de custo saber de quem foi a chamada.
     *
     * 🔴 Existe porque o worker NÃO tem `AccountContext`: ele é um processo longo sem request, e
     * `RegistroCustoProvedor::contaAtual()` devolvia `null` em toda consulta. Medido em 2026-09-14:
     * `account_id` estava 0 de 1.078 linhas em produção. Quem sabe a conta aqui é o LOTE.
     *
     * Nulo é resultado legítimo (lote apagado, usuário sem conta) e o ledger aceita — perder a
     * atribuição é melhor do que atribuir à conta errada.
     */
    public function accountIdDoLote(): ?int
    {
        return \App\Models\ConsultaLote::find($this->loteId)
            ?->user
            ?->accountOwner()
            ->ownedAccount
            ?->id;
    }

    private function loteDaApi(): bool
    {
        return \App\Models\ConsultaLote::whereKey($this->loteId)->value('origem') === 'api';
    }

    public function handle(
        FonteRegistry $registry,
        ThrottleProvider $throttle,
        PersistenciaCnpj $persistencia,
        ComprovanteArquivador $comprovanteArquivador,
        InscricaoMunicipalResolver $imResolver,
    ): void {
        // 🔴 Lote já ENCERRADO por expiração: o `ExpirarLotesTravadosCommand` fechou e estornou o
        // que não foi entregue. Um job que volta depois disso (worker morto, `tries` restante) só
        // pagaria provedor sem entregar a ninguém — o SIGEF do lote 807 foi faturado às 15:47 com o
        // lote expirado às 15:35. Só a passada ORIGINAL: reteste (`somenteFontes`) tem dono próprio,
        // e a reconsulta manual reabre o lote como `processando` antes de despachar.
        // Busca nacional: toda fatia tem `somenteFontes`, então o guard acima não a pegaria. Fatia
        // que volta com o lote já fechado (cadeia expirada) pagaria robô para um lote estornado.
        // Lote à la carte também leva `somenteFontes`: se expirou sem NENHUMA linha de resultado, voltou
        // inteiro ao cliente (`FecharLoteService::nemComecou`) e o job que só estava na fila não roda.
        // Reteste e reconsulta nunca caem aqui: partem de uma linha que existe.
        if (($this->somenteFontes === null && $this->loteExpirado()) || $this->fatiaDeLoteFechado() || $this->loteExpirouSemComecar()) {
            \Illuminate\Support\Facades\Log::warning('consulta: job descartado: lote já expirado', [
                'consulta_lote_id' => $this->loteId,
                'alvo' => $this->alvoTipo.':'.$this->alvoId,
                'tentativa' => $this->attempts(),
            ]);

            return;
        }

        // Guarda anti-abuso de ORIGEM (2026-09-15). Adiar, nunca falhar: a proteção é nossa, e um
        // erro na tela seria do cliente. Ver `App\Support\Consultas\CadenciaConta` para o porquê
        // de a franquia não cobrir este risco.
        $conta = $this->accountIdDoLote();

        if ($conta !== null && ! app(\App\Support\Consultas\CadenciaConta::class)->permite($conta)) {
            $this->release(60);

            return;
        }

        $total = count($this->etapas);
        // Etapa inicial: inicializacao. Suprimida quando esta é a 2ª fase de um fluxo maior
        // (clearance completo) — ver $emitirInicializacao.
        if ($this->emitirInicializacao) {
            [$nIni, $lIni] = $this->etapaPorChave('inicializacao', 'Preparando consulta');
            $this->progresso(
                etapa: $nIni, total: $total, label: $lIni, status: 'processando',
                progresso: $this->pctGlobal(0, 1), mensagem: $this->prefixoAlvo().$lIni,
            );
        }

        // Alvo mutável: a UF autoritativa vem do cadastro (minhareceita) e alimenta as
        // fontes UF-dependentes (ex: CND Estadual). O cadastro é a 1ª fonte de todo plano.
        $alvo = $this->alvo;

        // SOLICITANTE (requerente) das certidões judiciais que o exigem — o CPF na CEAT, e também o
        // NOME no TRT18. É a identidade de QUEM PEDE — o dono da conta, não o alvo consultado.
        // Injetado uma vez aqui (choke point de todo lote: plano e avulso); a Fonte lê do alvo. A
        // leitura mora em `SolicitanteConta`, a mesma do backfill e do smoke.
        $alvo = \App\Support\SolicitanteConta::injetar($alvo, (int) $this->userId);

        // 🔴 QUEM pede e POR QUAL alvo — no mesmo choke point, e pelo mesmo motivo do bloco acima.
        // Fonte que abre pedido pago na origem (Pesquisa Prévia do ONR) precisa dos três: o usuário
        // é o dono do pedido no portal, e o par referência é a chave de idempotência que impede o
        // segundo emolumento. O alvo montado pelo controller não trazia nada disso, e o provider
        // barrava a consulta ANTES de enfileirar: no lote 339 (2026-08-20) o cliente pagou
        // R$ 27,04, nenhum pedido nasceu no ONR e a tela não disse uma palavra.
        $alvo['user_id'] ??= $this->userId;
        $alvo['referencia_tipo'] ??= $this->alvoTipo;
        $alvo['referencia_id'] ??= $this->alvoId;

        // Ordena as fontes pela ETAPA (cadastrais→federais→estaduais) para que o
        // progresso avance de forma monotônica. O cadastro (etapa 2) cai naturalmente em
        // primeiro, garantindo a captura de UF/município antes das fontes UF-dependentes.
        $tipoPessoa = strtoupper((string) ($alvo['tipo_pessoa'] ?? (
            strlen(Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? ''))) === 11
                ? 'PF'
                : 'PJ'
        )));
        $fontes = $registry->fontesDe($this->consultasIncluidas, $tipoPessoa);
        // 🔴 O que `fontesDe()` DEIXOU DE FORA por indisponibilidade. Sem isto o alvo perde a fonte
        // em silêncio: `fontesDe()` devolve a lista já filtrada, o loop abaixo nunca vê a chave, e
        // o resultado sai sem bloco, sem `_fontes_erro` e sem `_fontes_meta` — igualzinho a uma
        // fonte que nunca foi pedida. O próprio `FonteRegistry::indisponivel()` promete que "o alvo
        // recebe INDISPONÍVEL"; era promessa não cumprida.
        $forasDoAr = $registry->fontesForaDoArDe($this->consultasIncluidas, $tipoPessoa);
        // 🔴 E o que o registro NEM CONHECE. `fontesDe()` e `fontesForaDoArDe()` abrem as duas com
        // `if ($fonte && …)`: atributo ausente de `porAtributo` escapa das duas caladamente, e o
        // alvo perde a fonte sem bloco, sem `_fontes_erro`, sem `_fontes_meta` e sem estorno.
        // Aconteceu no lote 518 — worker com opcache congelado sem a fonte que a vitrine vendeu.
        // Ver `FonteRegistry::atributosSemFonteDe()`.
        $semFonte = $registry->atributosSemFonteDe($this->consultasIncluidas);
        // Fontes DERIVADAS (ex.: analise_fiscal) não fazem chamada externa: são só flag de unlock
        // do bloco enriquecido do cadastro. Fora do loop de provedores (não viram etapa/consulta).
        $fontes = array_values(array_filter($fontes, fn ($f) => $f->provider() !== 'derivado'));
        $forasDoAr = array_values(array_filter($forasDoAr, fn ($f) => $f->provider() !== 'derivado'));
        // Busca nacional: `consultasIncluidas` é a UNIÃO das fatias. A fatia 0 não pode carimbar
        // INDISPONÍVEL num tribunal da fatia 3 — ele pode voltar antes de a fatia dele rodar.
        $pdpjEmOutrasFatias = [];
        if ($this->fatiaDoJob() !== null && $this->somenteFontes !== null) {
            // Na busca nacional de um alvo, a combinada (ex. TJCE) roda na fatia do PDPJ.
            // Conta como cobertura para a reserva, mas continua executando só na sua fatia.
            // Em lote multi-alvo a união pode incluir chaves compradas para outra pessoa.
            if ($this->totalAlvos === 1) {
                $pdpjEmOutrasFatias = array_filter($fontes, fn ($f) => $f instanceof PdpjProcessosFonte
                    && ! in_array($f->chave(), $this->somenteFontes, true));
            }
            $forasDoAr = array_values(array_filter($forasDoAr, fn ($f) => in_array($f->chave(), $this->somenteFontes, true)));
            $semFonte = array_values(array_intersect($semFonte, $this->somenteFontes));
        }
        usort($fontes, fn ($a, $b) => $this->etapaParaFonte($a->chave())[0] <=> $this->etapaParaFonte($b->chave())[0]);

        // Reconsulta escopada: processa SÓ as fontes selecionadas. Filtrar ANTES do loop faz o
        // índice/total do progresso refletirem o escopo do retry (ex.: "1 de 1"), não o plano todo.
        if ($this->somenteFontes !== null) {
            $fontes = array_values(array_filter(
                $fontes,
                fn ($fonte) => in_array($fonte->chave(), $this->somenteFontes, true),
            ));

            // SONDA: devolve ao laço as fontes que `fontesDe()` cortou por breaker aberto. É a
            // única chamada que a origem morta recebe, e é o que fecha o ciclo de recuperação —
            // ver o comentário de `$sondarForaDoAr` no construtor. Sai de `$forasDoAr` junto para
            // não existir nas duas listas: a fonte vai ser CHAMADA, não carimbada INDISPONÍVEL.
            if ($this->sondarForaDoAr) {
                // 🔴 Atravessa o BREAKER, nunca a PAUSA POR ENV. `indisponivel()` soma as duas, mas
                // elas não são a mesma coisa: o breaker é uma suspeita automática que existe para
                // ser desmentida por uma chamada, e a pausa é um humano dizendo "não chame esta
                // origem". Sondar uma fonte pausada faria o kill-switch parar de desligar. A linha
                // fechada à mão no console é o mesmo humano (`bloqueioHumano`).
                $sondaveis = array_values(array_filter(
                    $forasDoAr,
                    fn ($fora) => in_array($fora->chave(), $this->somenteFontes, true)
                        && ! $registry->bloqueioHumano($fora->chave()),
                ));

                $fontes = array_merge($fontes, $sondaveis);

                // Sai de `$forasDoAr` para não existir nas duas listas: vai ser CHAMADA, não
                // carimbada INDISPONÍVEL. A pausada permanece aqui e segue o caminho de sempre.
                $chavesSondadas = array_map(fn ($fora) => $fora->chave(), $sondaveis);
                $forasDoAr = array_values(array_filter(
                    $forasDoAr,
                    fn ($fora) => ! in_array($fora->chave(), $chavesSondadas, true),
                ));
            }
        }

        // PDPJ de RESERVA na execução (18/11/2026): pesquisa processual própria fora do ar agora (breaker
        // ou pausa) roda pela base do CNJ, mesmo tribunal e mesmo grau, sob a chave vendida — em vez
        // de INDISPONÍVEL e estorno. Sem reserva pronta, nada muda. Ver `App\Services\Consultas\Pdpj\ReservaPdpj`.
        $reservaPdpj = app(\App\Services\Consultas\Pdpj\ReservaPdpj::class);
        foreach ($forasDoAr as $i => $fora) {
            $substituta = $reservaPdpj->para($fora, $alvo, [...$fontes, ...$pdpjEmOutrasFatias]);
            if ($substituta !== null) {
                $fontes[] = $substituta;
                unset($forasDoAr[$i]);
                \Illuminate\Support\Facades\Log::info('PDPJ de reserva no lugar de fonte fora do ar', [
                    'lote_id' => $this->loteId, 'fonte' => $fora->chave(), 'reserva' => $substituta->chaveBase(),
                ]);
            }
        }
        $forasDoAr = array_values($forasDoAr);

        // Idempotência de retry: fontes pagas já persistidas numa tentativa anterior não são
        // re-consultadas (evita re-cobrar InfoSimples se o worker matar/re-executar o job).
        $persistencia->gravarContextoAlvo($this->loteId, $this->alvoTipo, $this->alvoId, $alvo);
        $persistencia->comPrecosVenda($this->precosVenda);
        $jaPersistidas = $persistencia->chavesPersistidas($this->loteId, $this->alvoTipo, $this->alvoId);

        // Antes de qualquer outra fonte: voltar à fila não pode repetir um ato nem descartar
        // estornos acumulados. Só a resposta terminal passa pela normalização e pelo comprovante.
        $respostaCib = null;
        if ($this->usaCib() && ! in_array('cib_imovel', $jaPersistidas, true)) {
            foreach ($fontes as $fonte) {
                if (! $fonte instanceof CibImovelFonte || ! $fonte->aplicavelPara($alvo) || PausaProvedor::ativa($fonte->provider())) {
                    continue;
                }

                $idCib = $fonte->pedidoId($this->loteId, $this->alvoTipo, $this->alvoId);
                $respostaCib = $this->consultarProvider($fonte, $alvo, $this->resolverProvider($fonte->provider()), $throttle, $idCib);
                if ($respostaCib->status === 'aguardando' || ($respostaCib->status === 'retry' && $this->retentarCib($idCib))) {
                    $this->release(max(1, (int) config('consultas.cib.release_segundos', 30)));

                    return;
                }

                // A proteção dos atos não idempotentes distingue espera de reexecução real.
                if ($uuid = $this->job?->uuid()) {
                    $marca = 'consulta:cib:execucoes:'.$uuid;
                    Cache::add($marca, 0, 21600);
                    $this->tentativaAposCib = (int) Cache::increment($marca);
                }
                break;
            }
        }

        $totalFontes = count($fontes);
        // Quem decide entre o provedor e o caminho DIRETO (municipal, estadual MG, federal) —
        // um gate por fonte, cada um com razão econômica própria, documentados na classe.
        // Ver docs/plataforma/camada-consultas/sefaz-mg-cdt.md e docs/provedores/receita-federal/cnd-federal.md.
        //
        // Resolvido aqui, e não no construtor: o job é serializado na fila, e instância de fonte no
        // payload viajaria a cada tentativa sem necessidade nenhuma.
        $caminhoDireto = app(\App\Services\Consultas\CaminhoDiretoResolver::class);

        $loteRede = \App\Models\ConsultaLote::find($this->loteId);
        // Reteste de pendência fica de fora: quem é dona do valor retido é a pendência.
        $prazoSegundos = (int) ($loteRede?->resultado_resumo['prazo_segundos'] ?? 0);
        $this->prazo = $prazoSegundos > 0 && ! $this->retesteDePendencia ? PrazoDoAlvo::iniciar($prazoSegundos) : null;
        $kycLote = isset($loteRede?->resultado_resumo['kyc']) && ! $this->retesteDePendencia && $this->precosVenda !== null;

        $redeExecucao = [
            'tab_id' => $this->tabId,
            'iniciado_em' => $loteRede?->updated_at?->toIso8601String(),
            'fontes' => array_map(function ($f) use ($caminhoDireto, $alvo) {
                $efetiva = $caminhoDireto->efetiva($f, $alvo);

                return ['chave' => $this->chaveVendida($efetiva->chave()),
                    'executada' => $efetiva->chave(), 'nome' => $this->nomeFonte($efetiva->chave()),
                    'atributos' => $efetiva->fornece()];
            }, $fontes),
        ];
        $persistencia->gravarRedeExecucao($this->loteId, $this->alvoTipo, $this->alvoId, $redeExecucao);

        $notificarParalelas = function (array $chaves) use (&$redeExecucao, $persistencia) {
            $redeExecucao['ativas'] = array_map(fn ($chave) => $this->chaveVendida($chave), $chaves);
            $redeExecucao['ativa_em'] = now()->toIso8601String();
            $persistencia->gravarRedeExecucao($this->loteId, $this->alvoTipo, $this->alvoId, $redeExecucao);
        };

        // ⚡ Certidões do CJF do mesmo alvo (cível, criminal, eleitoral) pedidas JUNTAS, em paralelo,
        // antes do laço: ~35 s em sequência viram ~14 s. O laço abaixo não muda — cada fonte recebe
        // do provider a resposta já pronta. Ver `AnteciparCertidoesCjf`.
        app(\App\Services\Consultas\Cjf\AnteciparCertidoesCjf::class)->executar($fontes, $alvo, $jaPersistidas, $notificarParalelas);
        // Idem para TRF3 e TRF6, cada tribunal no seu pedido conjunto. Ver `AnteciparCertidoesTrf`.
        app(\App\Services\Consultas\JusticaFederal\AnteciparCertidoesTrf::class)->executar($fontes, $alvo, $jaPersistidas, $notificarParalelas);

        // O processo pode morrer depois de persistir INDISPONÍVEL e antes de salvar o estorno
        // no cache. O replay pula essa fonte; sua devolução precisa sobreviver ao mesmo salto.
        // FontesFalhas guarda a mesma devolução para a cota, pela chave VENDIDA.
        [$creditosFalhos, $fontesFalhas] = $this->estornosNaoAplicaveisPersistidos(
            $jaPersistidas,
            array_merge(array_map(fn ($fonte) => $fonte->chave(), [...$fontes, ...$forasDoAr]), $semFonte),
        );
        $retentaveis = [];
        /** @var array<string, array{valor: float, resultado: ResultadoFonte}> candidatas a pendura */
        $penduraveis = [];

        // Origem fora do ar na hora de EXECUTAR: mesma conduta do `aplicavelPara()` falso logo
        // abaixo — persiste INDISPONÍVEL com o motivo e devolve o que foi cobrado adiantado.
        //
        // O estorno não é zelo: no lote avulso o cliente paga TUDO no `executar`, então pular sem
        // devolver é ficar com o dinheiro sem entregar nada. É a lição do lote 297 (município
        // digitado errado, R$ 31 debitados, zero entregue, zero estornado), que já tinha sido
        // aprendida um `if` abaixo e não valia aqui em cima. `valorEstornavel` devolve 0 sem
        // `precosVenda`, então o lote de PLANO — que debita por fonte executada — segue idêntico.
        // 🔴 SÓ na passada ORIGINAL do lote. Num RETESTE (`somenteFontes` preenchido) quem manda é a
        // pendência: ela já retém o valor e tem escada própria de backoff (5, 30, 60… até 63,6 h).
        // Gravar INDISPONÍVEL aqui faz o `ReprocessarPendenciasCommand` enxergar bloco persistido,
        // declarar "Resultado obtido no reteste automático" e ENCERRAR a pendência como entregue —
        // o cliente fica com o carimbo de indisponível no lugar da certidão e o valor retido é
        // consumido como se tivesse sido entregue, sem estorno. Foi o que aconteceu com as
        // pendências #6/#7/#8 em 2026-09-03 02:40–02:43 antes deste guard.
        //
        // O caminho de reconsulta MANUAL já barra fonte fora do ar em `RetryConsultaService`
        // (`$foraDoAr` reprova a elegibilidade), então nenhum dos dois retestes perde trilha.
        // 🔴 A pergunta é "a PENDÊNCIA é dona deste valor?", e não "veio `somenteFontes`?": todo lote
        // à la carte (tela, API, relatório) preenche `somenteFontes` com a linha da matriz do alvo, e
        // o guard antigo tirava o carimbo E o estorno justamente de quem pagou adiantado (lotes
        // #653/#658, 2026-09-15; reaberto até 2026-10-14). Reteste MANUAL já barra fora do ar na
        // elegibilidade (`RetryConsultaService`), então só a pendência fica de fora.
        foreach (! $this->retesteDePendencia ? $forasDoAr : [] as $fonte) {
            // Bloco já persistido numa tentativa anterior manda: o worker pode ter morrido depois
            // de entregar esta fonte, e trocar um resultado bom por INDISPONÍVEL destruiria dado
            // pago. Mesma razão do `$jaPersistidas` no loop principal.
            if (in_array($fonte->chave(), $jaPersistidas, true)) {
                continue;
            }

            $motivo = 'A origem desta fonte estava fora do ar no momento da consulta. '
                .'O valor foi devolvido ao seu saldo.';

            $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, new ResultadoFonte(
                $fonte->chave(),
                $fonte->normalizar(['_motivo' => $motivo], 'nao_aplicavel'),
                'nao_aplicavel', 0, $motivo,
            ));

            $creditosFalhos += $this->valorEstornavel($fonte->chave(), 0.0);
            $fontesFalhas[$this->chaveVendida($fonte->chave())] = true;

            \Illuminate\Support\Facades\Log::warning('Fonte fora do ar no momento da execução', [
                'consulta_lote_id' => $this->loteId,
                'fonte' => $fonte->chave(),
                'alvo_tipo' => $this->alvoTipo,
                'alvo_id' => $this->alvoId,
            ]);
        }

        // Chave PEDIDA que este processo não sabe resolver. Mesma conduta do bloco acima — bloco
        // INDISPONÍVEL com motivo + devolução do que foi cobrado adiantado —, com duas diferenças
        // que importam:
        //
        // 1. O bloco é montado AQUI, à mão, e não por `$fonte->normalizar()`: não existe instância
        //    de fonte para chamar. O formato é o mesmo de `FonteInfoSimplesBase::blocoIndisponivel()`
        //    (`status` + `mensagem`, mais `consultas_realizadas`), então a tela e o PDF já o leem.
        // 2. `Log::error`, não `warning`. Fonte fora do ar é fato da ORIGEM e o alarme certo é o
        //    `FonteIndisponivelAdmin`; chave vendida que o worker não resolve é defeito NOSSO de
        //    deploy — quase sempre worker com opcache velho (`app/` é bind-mount, mas o worker roda
        //    com `validate_timestamps => Off`, então commitar não publica: exige `queue:restart`).
        //    Merece acordar alguém, e a mensagem tem de dizer isso sem exigir arqueologia.
        //
        // 🔴 SÓ na passada ORIGINAL, pelo mesmo motivo do bloco de fonte fora do ar: num reteste
        // quem é dona do dinheiro é a pendência, e gravar bloco aqui faria o
        // `ReprocessarPendenciasCommand` declarar entrega e consumir o valor retido sem estorno.
        foreach (! $this->retesteDePendencia ? $semFonte : [] as $chaveSemFonte) {
            // Bloco já persistido manda, igual ao laço acima: numa reexecução do job depois de um
            // deploy correto a fonte pode ter entregue de verdade, e trocar isso por INDISPONÍVEL
            // destruiria dado pago.
            if (in_array($chaveSemFonte, $jaPersistidas, true)) {
                continue;
            }

            $motivo = 'Esta fonte não pôde ser executada por uma falha interna nossa. '
                .'O valor foi devolvido ao seu saldo.';

            $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, new ResultadoFonte(
                $chaveSemFonte,
                [
                    $chaveSemFonte => ['status' => 'INDISPONIVEL', 'mensagem' => $motivo],
                    'consultas_realizadas' => [$chaveSemFonte],
                ],
                'nao_aplicavel', 0, $motivo,
            ));

            $creditosFalhos += $this->valorEstornavel($chaveSemFonte, 0.0);
            $fontesFalhas[$this->chaveVendida($chaveSemFonte)] = true;

            \Illuminate\Support\Facades\Log::error(
                'Fonte vendida que este processo não sabe resolver, provável worker com código velho (queue:restart)',
                [
                    'consulta_lote_id' => $this->loteId,
                    'fonte' => $chaveSemFonte,
                    'alvo_tipo' => $this->alvoTipo,
                    'alvo_id' => $this->alvoId,
                    'tipo_pessoa' => $tipoPessoa,
                ],
            );
        }

        foreach ($fontes as $i => $fonte) {
            // 🔴 CND Municipal é UMA fonte para quem compra e DOIS caminhos de execução: o provedor
            // cobre 72 municípios e a integração própria no sistema da prefeitura cobre os que ele
            // não alcança (`consultas.cnd_municipal_direta.municipios`, hoje Piumhi/MG). Quem
            // decide é o MUNICÍPIO DO ALVO — e este é o único ponto do job em que o alvo e a fonte
            // estão os dois em mãos: `provider()`, `params()`, `custoCreditos()` e `normalizar()`
            // não recebem alvo nenhum.
            //
            // Trocar a INSTÂNCIA aqui, e não rotear dentro da classe, deixa todo o resto do caminho
            // (provider, throttle, dedup, comprovante, custo, estorno) exatamente como já era e já
            // é testado nas duas classes separadamente. As duas coberturas são disjuntas por
            // construção — `CoberturaCndMunicipal::sobreposicao()` mede isso —, então nunca há
            // dúvida sobre qual das duas responde.
            //
            // Caminho DIRETO (robô/certificado próprio) no lugar do provedor, quando ele cobre
            // este alvo. A regra mora no `CaminhoDiretoResolver` e não aqui porque o backfill
            // também re-executa fontes: enquanto a decisão era deste laço, re-executar uma
            // `cnd_estadual` de MG por fora do job ia parar no endpoint do provedor que já se sabe
            // que não entrega, e cobrava por isso.
            //
            // ANTES do `$jaPersistidas`: a chave persistida é a do caminho que ROdou, e conferir a
            // dedup com a chave do outro faria o retry re-executar — em órgão, re-executar é EMITIR
            // de novo, cobrado.
            $estadualAdmin = $fonte instanceof \App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
            $atorEstadualValido = ! $estadualAdmin
                || \App\Support\Consultas\CndEstadualAdministrativa::atorContinuaAdmin($this->atorEstadualAdminId);
            // Sem ator capturado ou com privilégio revogado, a fonte privada permanece
            // indisponível e segue o estorno existente, sem origem, solver ou retentativa.
            if ($atorEstadualValido) {
                $fonte = $caminhoDireto->efetiva($fonte, $alvo);
            }

            // Progresso por GRUPO de etapa da fonte (várias fontes → mesma etapa; sem loop).
            [$nEtapa, $lEtapa] = $this->etapaParaFonte($fonte->chave());

            // % GLOBAL (alvos concluídos + fração de fontes do alvo atual), monotônico — a UI
            // não tem clamp anti-retrocesso, então o valor precisa só crescer. Várias fontes
            // caem na mesma etapa (federais/estaduais): emitir esse % + a mensagem/campos
            // por fonte faz a barra AVANÇAR dentro do grupo (antes ficava "parada" porque o
            // payload por grupo era idêntico e o SSE dedup-a por hash) E faz lotes multi-CNPJ
            // não resetarem a 0% a cada empresa. A mensagem nomeia a fonte (e a empresa, se >1).
            $pct = $this->pctGlobal($i, $totalFontes);
            $nomeFonte = $this->nomeFonte($fonte->chave());
            $this->fonteRedeAtual = $this->chaveVendida($fonte->chave());
            $redeExecucao['ativa'] = $this->chaveVendida($fonte->chave());
            $redeExecucao['ativa_em'] = now()->toIso8601String();
            $persistencia->gravarRedeExecucao($this->loteId, $this->alvoTipo, $this->alvoId, $redeExecucao);
            $mensagem = $this->prefixoAlvo().'Consultando '.$nomeFonte.' ('.($i + 1)." de {$totalFontes})";
            // O tempo do provider efetivo vence o aviso legado; a migração não herda a
            // latência da revenda. A mesma mensagem segue no snapshot SSE e no polling.
            $motivoLento = (string) config("consultas.tempos_fontes.{$fonte->chave()}.{$fonte->provider()}.aviso",
                config("consultas.fontes_lentas.{$fonte->chave()}", ''));
            // O que ESTA certidão não cobre (App\Support\RessalvaDeLeitura) — declarada no
            // catálogo (`advocacia.catalogo_fontes.{chave}.especificidades[].leitura`), lida aqui
            // pra toda fonte que a tiver, não só certidão de tribunal.
            $ressalvasLeitura = \App\Support\RessalvaDeLeitura::de($fonte->chave());

            // Posta ANTES de processar: a barra mostra o grupo atual enquanto a chamada
            // (lenta, com throttle + retry) está em andamento. Postar depois deixava a barra
            // travada na etapa anterior (ex: "Dados cadastrais") durante toda a 1ª consulta.
            // fonte_nome/indice/total são estruturados p/ a checklist por fonte no front montar
            // sem precisar parsear a string da mensagem.
            $this->progresso(
                etapa: $nEtapa, total: $total, label: $lEtapa, status: 'processando',
                progresso: $pct, mensagem: $mensagem,
                fonteNome: $nomeFonte, fonteIndice: $i + 1, fonteTotal: $totalFontes,
                avisoLento: $motivoLento !== '' ? $motivoLento : null,
                ressalva: $ressalvasLeitura !== [] ? implode(' · ', $ressalvasLeitura) : null,
            );

            // Já consultada numa tentativa anterior (retry) → não re-chamar nem re-cobrar.
            // Cadastro (minhareceita, gratuito) não tem chave própria no blob, então sempre roda.
            if (in_array($fonte->chave(), $jaPersistidas, true)) {
                continue;
            }

            // Prazo do alvo estourado: a fonte nem começa e o que foi cobrado por ela volta.
            if ($this->prazo?->estourou()) {
                $persistencia->marcarErroFonte(
                    $this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(), 'integracao', 'nao_consultado',
                    mensagem: 'Não consultado dentro do prazo de '.intdiv($prazoSegundos, 60)
                        .' minutos. O valor desta parte foi devolvido.',
                );
                $creditosFalhos += $this->valorEstornavel($fonte->chave(), 0.0);
                $fontesFalhas[$this->chaveVendida($fonte->chave())] = true;

                continue;
            }

            // CND Municipal: injeta a inscrição municipal (IM) no alvo ANTES do aplicavelPara.
            // Prefeituras que exigem IM (ex.: Ribeirão Preto/SP) só consultam com esse número; o
            // aplicavelPara abaixo usa a IM já resolvida pra decidir se pula (sem IM → INDISPONIVEL,
            // sem chamar/cobrar o 606 billable). O número é resolvido UMA vez (perfil → cross →
            // acervo XML) e persistido; próximas consultas vêm do perfil, sem reconsulta — só a
            // certidão reconsulta. Ver InscricaoMunicipalResolver.
            if ($fonte instanceof CndMunicipalFonte) {
                $im = $imResolver->resolver($alvo, $this->alvoTipo, $this->alvoId, $this->userId);
                if ($im !== null) {
                    $alvo['inscricao_municipal'] = $im;
                }
            }

            // Cobertura do provedor indisponível p/ este alvo (ex: UF/cidade fora do mapa, ou
            // município que exige IM sem IM no perfil) → pula sem chamar nem cobrar; persiste como
            // INDISPONIVEL com o MOTIVO (não é falha estornável).
            $pausado = PausaProvedor::ativa($fonte->provider());
            $serasaBloqueada = $fonte->chave() === 'serasa' && ! $this->serasaDoPedido
                && (($ator = $this->atorSerasaId !== null ? \App\Models\User::find($this->atorSerasaId) : null) === null
                    || ! \App\Support\FonteSensivel::liberadaPara($ator, 'serasa'));
            if ($serasaBloqueada || $pausado || ! $fonte->aplicavelPara($alvo)) {
                $motivo = match (true) {
                    $serasaBloqueada => 'Consulta não liberada para esta conta.',
                    $pausado => PausaProvedor::MOTIVO,
                    default => $fonte->motivoIndisponivel($alvo),
                };
                $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, new ResultadoFonte(
                    $fonte->chave(),
                    $fonte->normalizar(['_motivo' => $motivo], 'nao_aplicavel'),
                    'nao_aplicavel', 0, $motivo,
                ));

                // "Sem cobrar" é verdade no lote de PLANO, onde o débito acontece por fonte
                // executada. No lote AVULSO o cliente já pagou tudo adiantado no `executar`, então
                // pular sem devolver é ficar com o dinheiro sem entregar nada — foi o que aconteceu
                // no lote 297: município digitado errado ("Taquatiringa"), R$ 31 debitados, zero
                // entregue, zero estornado. `valorEstornavel` devolve 0 quando não há `precosVenda`,
                // então o lote de plano segue idêntico.
                $creditosFalhos += $this->valorEstornavel($fonte->chave(), 0.0);
                $fontesFalhas[$this->chaveVendida($fonte->chave())] = true;

                continue;
            }

            // 🔴 O cliente já tem esta certidão VÁLIDA? Então entrega a dele, sem ir à origem.
            //
            // Vale o relógio, não o dinheiro: a CND Federal pelo robô próprio custa 155–386 s de
            // espera (SPA Angular + hCaptcha probabilístico) para produzir um documento que a 2ª via
            // torna idêntico ao que já está no acervo — e a certidão vale 180 dias. É como a
            // InfoSimples responde em segundos numa fonte onde ela bate na MESMA parede que nós.
            //
            // 🔴 **Cobra normalmente, e é decisão de produto (2026-09-04).** O status é `sucesso`,
            // logo `ehFalhaEstornavel()` é falso e nada entra em `$creditosFalhos`. O cliente
            // comprou uma CND válida e recebeu uma CND válida, com código verificável na Receita.
            //
            // `custoCreditos: 0` e `billable: false` porque nenhuma chamada saiu: declarar custo
            // aqui inventaria gasto de provedor que não existe (ver memory
            // `feedback-price-billable-e-custo-do-provedor`).
            //
            // Lista fechada em `consultas.reaproveitar_vigente` — devolve `null` e a consulta segue
            // normal para toda fonte fora dela, sem certidão, com validade curta ou arquivo sumido.
            $reaproveitado = app(\App\Services\Consultas\CertidaoVigenteReuso::class)->bloco(
                $fonte,
                (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                $this->userId,
                $this->alvoTipo,
                $comprovanteArquivador,
            );

            if ($reaproveitado !== null) {
                $resultado = new ResultadoFonte($fonte->chave(), $reaproveitado, 'sucesso', 0.0, billable: false);
                $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, $resultado);

                continue;
            }

            // Relógio da fonte: o `gravar` desta chamada fecha a marca em `_fontes_meta.<chave>`
            // (`inicio` + `duracao_ms`, com throttle e retry dentro).
            $persistencia->iniciarFonte($this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(), $fonte->provider());
            $resultado = $this->consultarFonte($fonte, $alvo, $throttle, $persistencia, $comprovanteArquivador,
                $fonte instanceof CibImovelFonte ? $respostaCib : null);

            // 🔴 `null` = exceção NOSSA no processamento (já marcada `interno`). Defeito nosso é
            // `fatal` e estorna: sem isto a fonte paga que estoura não entrava em estorno nenhum, e
            // a rede "nada entregue" do fechamento não pega quando o cadastro grátis rodou junto —
            // lote 944 (2026-10-14), R$ 20,29 cobrados sem documento. Lote de plano (sem
            // `precosVenda`) segue fora, como no fora-do-ar: ele debita por fonte executada.
            if ($resultado === null && ! $this->temPedidoAbertoDaFonte($fonte->chave())) {
                $valor = $this->valorEstornavel($fonte->chave(), 0.0);

                if ($valor > 0) {
                    $creditosFalhos += $valor;
                    $fontesFalhas[$this->chaveVendida($fonte->chave())] = true;
                }
            }

            // Colheita grátis: a resposta da CND Municipal traz a inscrição municipal do
            // contribuinte. Grava no perfil (resolve o NÚMERO 1x) pra reusar via cross-cadastro
            // e nas prefeituras que EXIGEM IM de entrada. Sem chamada extra — vem da CND que já
            // rodou. `persistir` não sobrescreve IM já salva.
            if ($fonte instanceof CndMunicipalFonte && $resultado?->status === 'sucesso') {
                $imColhida = trim((string) ($resultado->dados['cnd_municipal']['inscricao_municipal'] ?? ''));
                if ($imColhida !== '') {
                    $imResolver->persistir($this->alvoTipo, $this->alvoId, $imColhida);
                }
            }

            // CCM SP é a fonte dedicada para resolver a inscrição municipal paulistana. Persiste
            // somente um 200 com CCM inequívoco e respeita a IM manual já existente; a IM efetiva
            // também entra no alvo em memória para fontes municipais posteriores do mesmo lote.
            if ($fonte instanceof PrefSpCcmFonte && $resultado?->status === 'sucesso') {
                $identificadores = (array) ($resultado->dados['pref_sp_ccm']['identificadores'] ?? []);
                $ccm = preg_replace(
                    '/\D/',
                    '',
                    (string) ($identificadores['ccm_normalizado'] ?? $identificadores['ccm'] ?? ''),
                );
                if ($ccm !== '') {
                    $imResolver->persistir($this->alvoTipo, $this->alvoId, $ccm);
                    $alvo['inscricao_municipal'] = $imResolver->doPerfil($this->alvoTipo, $this->alvoId) ?? $ccm;
                }
            }

            if ($resultado?->ehFalhaEstornavel()) {
                $valor = $this->valorEstornavel($fonte->chave(), $resultado->custoCreditos);

                // Falha por culpa da ORIGEM (provedor não faturou): em vez de estornar agora e
                // deixar o cliente de mãos vazias, o valor fica RETIDO e o sistema retesta sozinho
                // até entregar ou desistir. Só CANDIDATA aqui — o auto-retry in-job ainda roda
                // depois deste laço e pode recuperar a fonte; pendurar agora criaria pendência
                // para consulta que já foi entregue segundos depois.
                if ($resultado->ehPenduravel()) {
                    $penduraveis[$fonte->chave()] = ['valor' => $valor, 'resultado' => $resultado];
                } else {
                    $creditosFalhos += $valor;
                    $fontesFalhas[$this->chaveVendida($fonte->chave())] = true;
                }
            }

            // Falha transitória (classe `retry`) entra na passada de auto-retry ao fim do alvo.
            // Cadastro fica fora: as fontes UF-dependentes já rodaram com o alvo sem a mutação,
            // então retentá-lo tarde demais não corrige nada.
            //
            // 🔴 `retestavel: false` (FonteNaoIdempotente) fica fora TAMBÉM daqui. O contrato já
            // barrava a fila de pendências (`ehPenduravel`), mas esta passada é outro caminho de
            // reteste automático e não o consultava: o lote 302 (2026-08-12) disparou TRÊS
            // `certid/pedido` em 54s por causa de um `600`. Só não pagou 3× o emolumento porque o
            // saldo do portal estava R$ 0,12 abaixo do preço e nenhuma tentativa protocolou.
            // Reteste de pedido de cartório é decisão humana: a origem cobra por tentativa, não
            // devolve, e sem rota de listagem (`certid/lista` não existe) ninguém reconcilia.
            // O CIB antecipado já repetiu na fila, com o mesmo identificador do pedido.
            if ($resultado?->status === 'retry' && $resultado->retestavel && $fonte->chave() !== 'cadastro') {
                $retentaveis[] = ['fonte' => $fonte, 'falhouEm' => microtime(true)];
                // Ainda vai ser repetida: a rede não pode dar a fonte por encerrada com o alvo em curso.
                if ($this->tetoRetryAuto($fonte->chave()) > 0) {
                    $redeExecucao['retentar'][] = $this->chaveVendida($fonte->chave());
                }
            }
        }

        $creditosFalhos = $this->retentarFontes(
            $retentaveis,
            $penduraveis,
            $alvo,
            $throttle,
            $persistencia,
            $comprovanteArquivador,
            $creditosFalhos,
            $totalFontes,
            $total,
            $fontesFalhas,
            $redeExecucao,
        );

        // Re-grava o contexto com o alvo JÁ ENRIQUECIDO pelo cadastro (data_inicio_atividade,
        // razão social e município oficiais). A gravação da linha 119 acontece antes do loop,
        // quando esses campos ainda não existem — sem esta segunda passada, a reconsulta manual
        // de uma fonte que depende deles (BCB Valores a Receber de PJ) cairia em INDISPONÍVEL
        // mesmo tendo funcionado na consulta original. Sem mudança, não gera escrita.
        $persistencia->gravarContextoAlvo($this->loteId, $this->alvoTipo, $this->alvoId, $alvo);

        // Fecha o progresso DESTE alvo em pctGlobal(total, total). Sem isso a última emissão
        // parava em (N-1)/N — e num retry escopado a 1 fonte a ÚNICA emissão era 0%, deixando
        // a barra parada durante a reconsulta inteira. Multi-alvo segue monotônico: o fechamento
        // do alvo K coincide com o ponto de partida do alvo K+1.
        [$nFim, $lFim] = $totalFontes > 0
            ? $this->etapaParaFonte($fontes[$totalFontes - 1]->chave())
            : [$total, 'Consulta'];
        $this->progresso(
            etapa: $nFim, total: $total, label: $lFim, status: 'processando',
            progresso: $this->pctGlobal($totalFontes, max(1, $totalFontes)),
            mensagem: $this->prefixoAlvo().'Fontes consultadas ('.$totalFontes.' de '.$totalFontes.')',
            fonteNome: $totalFontes > 0 ? $this->nomeFonte($fontes[$totalFontes - 1]->chave()) : null,
            fonteIndice: $totalFontes, fonteTotal: $totalFontes,
        );

        // Pendura o que sobrou depois do auto-retry: origem fora do ar, provedor não faturou.
        // O valor NÃO entra no estorno do lote — fica retido até entregar ou expirar a escada.
        // O que não conseguir ser pendurado volta pro estorno, para o cliente nunca ficar sem o
        // dado E sem o dinheiro.
        $creditosFalhos += $this->pendurarFontes($penduraveis, $alvo, $fontesFalhas);

        // KYC de empresa: a parte que a resposta mostra como `nao_consultado` (INDETERMINADO, bloco sem
        // "consta" nem "nada consta") volta ao saldo como a que falhou, que é o que o contrato publica. O
        // alvo nunca recebe mais do que pagou. Lote sem `kyc` não passa aqui.
        if ($kycLote) {
            $creditosFalhos = min(
                $creditosFalhos + $this->estornoKycSemResposta($fontesFalhas),
                round(array_sum($this->precosVenda), 2),
            );
        }

        // Estorno preciso: total por participante (overwrite = idempotente em retry do job).
        // Somado por FecharLoteService ao fechar o lote. Ver project_camada_consultas_laravel.
        // Com `fatia` (busca nacional), a chave é da fatia: várias fatias dividem lote e alvo.
        Cache::put(\App\Support\Consultas\ChavesEstornoLote::valor($this->loteId, $this->alvoTipo, $this->alvoId, $this->fatiaDoJob()), $creditosFalhos, 86400);
        // Cota da franquia (escada 2026-10): as MESMAS fontes que entram no estorno em R$ voltam
        // para a cota — célula coberta foi cobrada a zero, então o estorno em dinheiro dela é zero
        // e só a cota tem o que devolver. A PENDURADA fica fora (a reserva segue retida, como o
        // dinheiro). Overwrite = idempotente em retry do job.
        Cache::put(\App\Support\Consultas\ChavesEstornoLote::fontes($this->loteId, $this->alvoTipo, $this->alvoId, $this->fatiaDoJob()), array_keys($fontesFalhas), 86400);
    }

    /**
     * Satélite e fachada dos endereços que o resultado trouxe, prontos para o PDF.
     *
     * A ficha investigativa inclui todos os endereços distintos, por decisão de 16/10/2026.
     * As demais fontes mantêm o teto configurado; orçamento e precisão do mapa continuam no
     * serviço compartilhado. Falta de imagem não apaga o endereço da ficha investigativa.
     *
     * ⚠️ Falha aqui NUNCA tira o comprovante de quem pagou — o serviço já degrada em `null` e o
     * documento sai sem a seção. É a mesma regra do print da tela da origem.
     *
     * @param  array<string,mixed>  $bloco
     * @return list<array<string,mixed>>
     */
    private function localizacoesDoComprovante(object $fonte, array $bloco): array
    {
        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteComprovanteLocalizavel) {
            return [];
        }

        $teto = max(1, (int) config('consultas.comprovantes.max_localizacoes', 2));
        $servico = app(\App\Services\Mapas\ImagensLocalizacaoComprovante::class);
        if ($fonte instanceof \App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte) {
            return $servico->paraEnderecos($fonte->enderecosComprovante($bloco));
        }
        $saida = [];

        foreach ($fonte->enderecosComprovante($bloco) as $endereco) {
            if (count($saida) >= $teto) {
                break;
            }

            $secao = $servico->para($endereco);

            if ($secao !== null) {
                $saida[] = $secao;
            }
        }

        return $saida;
    }

    /**
     * Arquiva as páginas cruas que a origem devolveu e devolve a PROCEDÊNCIA de cada uma.
     *
     * 🔴 O `html` fica de fora do que volta: ele vai para o disco, não para o `resultado_dados`.
     * Guardar HTML de portal em jsonb incharia a linha do resultado — que é lida em toda listagem
     * — sem nenhum ganho de consulta. O que fica no banco é o ponteiro e o hash.
     *
     * @param  list<array<string, mixed>>  $paginas
     * @return list<array<string, mixed>>
     */
    private function arquivarPaginasDaOrigem(array $paginas, ComprovanteArquivador $arquivador, string $rotulo): array
    {
        $procedencia = [];

        foreach (array_values($paginas) as $i => $pagina) {
            if (! is_array($pagina)) {
                continue;
            }

            // Duas formas de evidência bruta, mesma prateleira: `html` é a TELA que o portal
            // raspado devolveu (CETESB, SIAM/MG); `corpo` é o payload de uma origem que fala API e
            // não tem tela nenhuma (Portal da Transparência/CGU). `formato` decide a extensão do
            // arquivo — JSON salvo como `.html` seria arquivo mentindo sobre o próprio conteúdo.
            $html = $pagina['html'] ?? null;
            $corpo = $pagina['corpo'] ?? null;
            $formato = (string) ($pagina['formato'] ?? 'html');
            unset($pagina['html'], $pagina['corpo']);

            $bruto = is_string($html) && trim($html) !== '' ? $html : $corpo;

            if (is_string($bruto) && trim($bruto) !== '') {
                $arquivo = $arquivador->arquivarPaginaOrigem(
                    $bruto,
                    $this->userId,
                    $rotulo.' pagina '.($i + 1),
                    $formato,
                );

                if ($arquivo !== null) {
                    $pagina['arquivo'] = $arquivo['path'];
                    $pagina['arquivado_em'] = $arquivo['arquivado_em'];
                }
            }

            $procedencia[] = $pagina;
        }

        return $procedencia;
    }

    /**
     * @param  list<array<string, mixed>>  $procedencia
     */
    private function despacharCapturaDeTela(
        array $procedencia,
        string $chaveFonte,
        string $rotulo,
        string $documento,
        string $alvoNome,
    ): void {
        // 🔴 Só HTML vira imagem. Origem que fala API (Portal da Transparência/CGU) arquiva JSON:
        // fotografar aquilo e legendar "a tela da origem como ela aparece" — o que a blade diz —
        // seria afirmar que existe uma tela que nunca existiu, e ainda gastaria chromium por página.
        $temTela = false;
        foreach ($procedencia as $pagina) {
            $temTela = $temTela
                || (! empty($pagina['arquivo']) && ($pagina['formato'] ?? 'html') === 'html');
        }

        if (! $temTela || ! config('consultas.comprovantes.paginas_origem.captura.ativa', true)) {
            return;
        }

        \App\Jobs\CapturarTelaOrigemJob::dispatch(
            $this->loteId, $this->alvoTipo, $this->alvoId, $chaveFonte, $this->userId, $rotulo,
            $documento, $alvoNome,
        )->onQueue('rpa');
    }

    /**
     * Consulta UMA fonte e persiste o desfecho (resultado, marca de erro de integração ou de
     * erro interno). Retorna null quando a fonte estourou exceção nossa (já marcada como
     * 'interno'). $alvo é mutável: o cadastro grava UF/município autoritativos nele.
     */
    private function consultarFonte(
        Fonte $fonte,
        array &$alvo,
        ThrottleProvider $throttle,
        PersistenciaCnpj $persistencia,
        ComprovanteArquivador $comprovanteArquivador,
        ?RespostaProvider $antecipada = null,
    ): ?ResultadoFonte {
        try {
            // 🔴 REEXECUÇÃO DO JOB não pode reprotocolar ato de cartório.
            //
            // O `matric/pedido` tem timeout de 540 s — o teto praticável, porque o worker roda com
            // `--timeout=600`. Estourar esse teto faz o worker MATAR o job, e com `$tries = 3` o
            // Laravel o repõe na fila: a segunda volta chamaria `matric/pedido` de novo, protocolando
            // um segundo ato e pagando um segundo emolumento pelo mesmo imóvel — sem estorno
            // possível, porque ato registral não volta atrás. O mesmo vale para uma exceção
            // qualquer no meio do job (banco, cache, OOM) depois de a fonte já ter sido chamada.
            //
            // A tentativa 2+ não repete a chamada: pergunta à ORIGEM o que ela registrou
            // (`matric/lista`, R$ 0,20, sem emolumento) e fecha por ali. Achou protocolo, entrega;
            // não achou, estorna. Nos dois casos ninguém paga duas vezes.
            if ($this->attempts() > 1
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteNaoIdempotente
                && empty($this->preconsultas[$fonte->chave()] ?? null)) {
                return $this->fecharSemRepetirPedido($fonte, $alvo, $persistencia);
            }

            $provider = $this->resolverProvider($fonte->provider());
            $resp = $antecipada ?? $this->consultarProvider($fonte, $alvo, $provider, $throttle);
            $resp = $this->aguardarEsperaCurta($fonte, $provider, $resp);

            $dados = $fonte->normalizar($resp->raw, $resp->status);

            $bloco = $dados[$fonte->chave()] ?? null;
            if (is_array($bloco)) {
                $documento = (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '');
                $rotulo = ComprovanteArquivador::rotuloFonte($fonte->chave(), $documento);

                // Replay de tentativa anterior: guarda o HTML como veio, sem dompdf — ver
                // `$replayDeTentativaAnterior`. Evidência em HTML é melhor que job morto de novo.
                $htmlParaPdf = config('consultas.comprovantes.html_para_pdf', true);
                if ($this->replayDeTentativaAnterior) {
                    config(['consultas.comprovantes.html_para_pdf' => false]);
                }

                // 🔴 A origem respondeu e NÃO EMITIU (INDETERMINADO — o 611 da CND Federal). O
                // documento da origem, quando existe (a tela do órgão, a certidão do robô), FICA.
                // O que se recusa é o arquivo "sintetizado" do provedor, que expõe a API e diz
                // "dados incompletos" como se o erro fosse nosso (lote 947): aí, e quando não sobra
                // documento nenhum, o comprovante é NOSSO — logo abaixo do download por bytes.
                $semEmissao = ComprovanteArquivador::pedeComprovanteSemEmissao($fonte->chave(), $bloco, $resp->status);

                $arquivo = ! empty($bloco['comprovante'])
                    ? $comprovanteArquivador->arquivar(
                        (string) $bloco['comprovante'],
                        $this->userId,
                        $rotulo,
                        // Fonte que entrega DOCUMENTO (matrícula, certidão, pesquisa prévia) tem
                        // teto próprio — o de comprovante recusava a entrega já paga.
                        ComprovanteArquivador::tamanhoMaximoDe($fonte->chave()),
                        recusarSintetizado: $semEmissao,
                    )
                    : null;
                config(['consultas.comprovantes.html_para_pdf' => $htmlParaPdf]);
                $this->replayDeTentativaAnterior = false;

                // 🔴 Documento da origem que chega em BYTES, não em URL: o portal serve o PDF
                // dentro da SESSÃO que o acabou de emitir (WebCidadão/prefeituras), e a URL sozinha
                // devolveria HTML de sessão expirada para quem tentasse baixá-la depois. O provider
                // já trouxe os bytes; aqui eles viram arquivo pelo mesmo caminho e com o mesmo teto.
                //
                // A chave sai do bloco SEMPRE, inclusive quando o arquivamento falha: certidão
                // inteira em base64 dentro de `consulta_resultados` (jsonb) incharia a linha em
                // centenas de KB sem servir a consulta nenhuma.
                if ($arquivo === null && ! empty($bloco['comprovante_bytes_base64'])) {
                    $bytes = base64_decode((string) $bloco['comprovante_bytes_base64'], true);

                    if (is_string($bytes) && $bytes !== '') {
                        $arquivo = $comprovanteArquivador->arquivarBytes(
                            $bytes,
                            $this->userId,
                            'pdf',
                            $rotulo,
                            ComprovanteArquivador::tamanhoMaximoDe($fonte->chave()),
                        );
                    }
                }

                unset($bloco['comprovante_bytes_base64'], $dados[$fonte->chave()]['comprovante_bytes_base64']);

                if ($arquivo === null && $fonte instanceof CertidaoTjpaCivelFonte && ($bloco['nada_consta'] ?? null) === true) {
                    $mensagem = 'Não foi possível guardar o PDF da certidão do TJPA. Nada foi cobrado.';
                    $resp = new RespostaProvider('fatal', 0, ['mensagem' => $mensagem], $mensagem, billable: false, semRetentativa: true);
                    $dados = $fonte->normalizar($resp->raw, $resp->status);
                    $bloco = $dados[$fonte->chave()];
                }

                // Sem emissão e sem documento da origem (nem o do robô, que já vem no bloco): o
                // comprovante é nosso. Ver o comentário de `$semEmissao` acima.
                if ($arquivo === null && $semEmissao && empty($bloco['comprovante_arquivo'])) {
                    $arquivo = $comprovanteArquivador->arquivarSemEmissao(
                        $this->userId,
                        $fonte->chave(),
                        $documento,
                        (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                        (string) ($bloco['mensagem'] ?? ''),
                        isset($alvo['uf']) ? (string) $alvo['uf'] : null,
                        now(),
                    );
                    if ($arquivo !== null) {
                        $dados[$fonte->chave()]['comprovante_sintetico'] = true;
                        unset($dados[$fonte->chave()]['comprovante']);
                    }
                }

                // Pesquisa Prévia do ONR: a origem devolve JSON e NADA mais — sem `site_receipt`
                // (InfoSimples) e sem PDF (RI Digital). O comprovante é nosso, e sai nos dois
                // desfechos: o achado é a peça que aponta a matrícula a penhorar, e a ausência só
                // vale como prova se vier com o alcance da busca. Antes da evidência genérica de
                // "nada consta" de propósito — esta é mais rica e cobre o caso positivo também.
                if ($arquivo === null
                    && empty($bloco['comprovante'])
                    && $fonte->chave() === 'pesquisa_previa_bens'
                    && ($bloco['status_consulta'] ?? null) !== 'EM_EMISSAO'
                    && array_key_exists('ocorrencia', $bloco)) {
                    // 🔴 O OFICIAL PRIMEIRO. Descoberto em 2026-08-20: o ONR monta o relatório
                    // num iframe e manda o browser imprimir — ou seja, existe documento da origem,
                    // só não existe rota de API que o sirva. Imprimir aquela tela é o mesmo que a
                    // InfoSimples faz no `site_receipt`, e é comprovante de qualidade melhor que o
                    // nosso: traz o carimbo, as ressalvas e o texto legal do próprio ONR.
                    $slugPesquisa = (string) ($bloco['pesquisa_slug'] ?? '');
                    $origem = [];

                    if ($slugPesquisa !== '') {
                        try {
                            // 🔴 SÓ AS LEITURAS aqui — ~1 s. A impressão custa ~10 s (medido no
                            // lote 351) e prendia o worker COM O CLIENTE PARADO na tela. Estes
                            // números, sim, são do caminho crítico: alimentam o card e o
                            // comprovante sintético, que na busca NEGATIVA é o documento final,
                            // porque o ONR não emite relatório sem achado.
                            $oficial = app(\App\Services\Rpa\RpaClient::class)->leiturasOficiais($slugPesquisa);
                            $origem = (array) ($oficial['oficiais'] ?? []);
                        } catch (\Throwable $e) {
                            // BEST-EFFORT: o pedido já foi pago e respondido, e ficar sem os
                            // números da origem não pode derrubar uma consulta que deu certo — o
                            // sintético sai com a nossa própria contagem.
                            \Illuminate\Support\Facades\Log::warning('leituras oficiais da Pesquisa Prévia falharam', [
                                'slug' => $slugPesquisa,
                                'erro' => $e->getMessage(),
                            ]);
                        }
                    }

                    // 🔴 AUDITORIA: os números da origem ficam GRAVADOS, não só impressos.
                    // Documento que não pode ser reconciliado contra a fonte é papel bonito — com
                    // isto, um terceiro confere o PDF contra o que o ONR respondeu.
                    if (($origem['estatisticas'] ?? null) !== null) {
                        $dados[$fonte->chave()]['origem_estatisticas'] = $origem['estatisticas'];
                    }
                    if (($origem['recibo'] ?? null) !== null) {
                        $dados[$fonte->chave()]['origem_recibo'] = $origem['recibo'];
                    }

                    if ($arquivo === null) {
                        // 🔴 O sintético é o ÚNICO documento da busca NEGATIVA: o ONR só emite
                        // relatório quando há cartório com ocorrência. Por isso ele vai com os
                        // números da origem — o alcance da busca é o que dá valor a "nada consta",
                        // e contá-lo por conta própria era pedir para o cliente confiar em nós.
                        $arquivo = $comprovanteArquivador->arquivarPesquisaPrevia(
                            $this->userId, $rotulo, $bloco + ['origem' => $origem, 'consultado_em' => $bloco['data_pesquisa'] ?? now()->toIso8601String()],
                        );

                        if ($arquivo !== null) {
                            $dados[$fonte->chave()]['comprovante_sintetico'] = true;
                        }
                    }

                    // A impressão do oficial vai POR FORA: o cliente já tem resultado e documento,
                    // e o PDF da origem troca o sintético no mesmo card segundos depois. Só faz
                    // sentido quando houve ocorrência — sem achado o ONR não emite relatório, e o
                    // job apenas confirmaria isso gastando uma corrida de browser.
                    if ($slugPesquisa !== '' && ($bloco['ocorrencia'] ?? false) === true) {
                        \App\Jobs\ImprimirComprovantePesquisaPreviaJob::dispatch(
                            $this->loteId, $this->alvoTipo, $this->alvoId, $slugPesquisa, $this->userId, $rotulo,
                        )->onQueue('rpa');
                    }
                }

                // Participação societária do dump da RFB: a origem é um CSV mensal e não emite
                // documento nenhum — não há `site_receipt`, protocolo nem certidão de participações
                // societárias na Receita. O comprovante é nosso, e sai nos DOIS desfechos, pelo
                // mesmo motivo da Pesquisa Prévia: o achado é a empresa cujas cotas se penhora, e
                // ele saía sem peça alguma enquanto o "nada consta" saía com PDF (lotes 346/347).
                // Antes da evidência genérica de propósito — esta traz competência, critério de
                // casamento e alcance, que é o que substitui a fé pública que ela não tem.
                if ($arquivo === null
                    && empty($bloco['comprovante'])
                    && $fonte->chave() === 'participacao_societaria'
                    && array_key_exists('nada_consta', $bloco)) {
                    $arquivo = $comprovanteArquivador->arquivarParticipacaoSocietaria(
                        $this->userId,
                        $rotulo,
                        $bloco,
                        [
                            'consultado_em' => $bloco['consultado_em'] ?? now()->toIso8601String(),
                            'documento' => $documento,
                            'alvo_nome' => (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                        ],
                    );

                    if ($arquivo !== null) {
                        $dados[$fonte->chave()]['comprovante_sintetico'] = true;
                    }
                }

                // Origem que NÃO emite documento nenhum — responde uma tela e mais nada (CETESB,
                // SIAM/MG). O comprovante é nosso, e sai nos DOIS desfechos: sem isto o cliente
                // pagava, recebia 54 linhas no card e ficava sem nada para arquivar, enquanto um
                // "nada consta" saía com PDF pela evidência genérica logo abaixo — quanto mais a
                // consulta entregava, menos papel sobrava (lote 372).
                //
                // Vem ANTES da evidência genérica de propósito: esta leva a TABELA do que a origem
                // devolveu, que é o que se audita.
                //
                // 🔴 Dois vocabulários de desfecho porque duas famílias caem aqui: as raspadas por
                // HTTP direto (`FonteDirectDataBase`) carimbam `status_consulta`; as de LISTA da CGU
                // pela API oficial (CEIS/CNEP/CEPIM/leniência no ramo `portal_transparencia`) herdam
                // `FonteListaInfoSimples`, que só emite `status` = Positiva/Negativa. Sem o segundo
                // ramo o desfecho POSITIVO dessas quatro saía sem documento nenhum — na revenda o
                // `site_receipt` cobria os dois lados; a CGU devolve só JSON.
                if ($arquivo === null
                    && empty($bloco['comprovante'])
                    && $fonte instanceof \App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem
                    && (
                        in_array($bloco['status_consulta'] ?? null, ['SUCESSO', 'NAO_ENCONTRADO'], true)
                        || in_array($bloco['status'] ?? null, ['Positiva', 'Negativa'], true)
                    )) {
                    // A página que a origem devolveu é a ÚNICA evidência que existe aqui, e ela já
                    // passou pela nossa mão. Fica arquivada como veio, e a procedência (URL, params,
                    // HTTP, SHA-256) vai impressa: é o que separa "a OficialData afirma" de "este
                    // endereço, nesta hora, devolveu estes bytes".
                    $procedencia = $this->arquivarPaginasDaOrigem($resp->paginas, $comprovanteArquivador, $rotulo);

                    if ($procedencia !== []) {
                        $dados[$fonte->chave()]['origem_paginas'] = $procedencia;
                    }

                    $comercial = OrigemComprovante::comercial($fonte->chave(), $bloco);
                    $localizacoes = $comercial ? [] : $this->localizacoesDoComprovante($fonte, $bloco);
                    $arquivo = $comprovanteArquivador->arquivarEvidenciaNadaConsta(
                        $this->userId,
                        $fonte->chave(),
                        $rotulo,
                        [
                            'bloco' => $bloco,
                            'documento' => $documento,
                            'alvo_nome' => (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                            'mensagem' => (string) ($bloco['mensagem'] ?? ''),
                            // Sem isto o comprovante sintético imprimia "Data/hora da consulta: Não
                            // informada no registro" com o carimbo no bloco (CAR, lotes 1036/1037).
                            // Bloco sem carimbo próprio (as buscas por placa/telefone/nome): a
                            // consulta acabou de rodar, então a hora é esta — lote 1059 saiu
                            // "Não informada no registro".
                            'consultado_em' => $bloco['consultado_em'] ?? now()->toIso8601String(),
                            'busca' => \App\Support\Consultas\BuscaReversa::de(
                                [$fonte->chave()],
                                [$fonte->chave() => $bloco, '_alvo_contexto' => $alvo],
                            ),
                            'registros' => (array) ($bloco['registros'] ?? []),
                            'colunas' => $fonte->colunasComprovante(),
                            'procedencia' => $procedencia,
                            // A segunda forma do corpo, para a fonte cujo resultado não é uma
                            // tabela de N linhas iguais. Ver `FonteComprovanteFicha`.
                            'fichas' => $fonte instanceof \App\Services\Consultas\Contracts\FonteComprovanteFicha
                                ? $fonte->fichasComprovante($bloco)
                                : [],
                            'localizacoes' => $localizacoes,
                        ],
                    );

                    if ($arquivo !== null) {
                        $dados[$fonte->chave()]['comprovante_sintetico'] = true;

                        if ($fonte instanceof \App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte) {
                            $dados[$fonte->chave()]['comprovante_enderecos_ilustrados'] = array_values(array_column(
                                array_filter($localizacoes, fn (array $local) => ! empty($local['imagens'])),
                                'endereco',
                            ));
                        }

                        // A tela da origem oficial é acrescentada fora do caminho crítico.
                        if (! $comercial) {
                            $this->despacharCapturaDeTela(
                                $procedencia,
                                $fonte->chave(),
                                $rotulo,
                                $documento,
                                (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                            );
                        }
                    }
                }

                // Sem comprovante da origem, mas a fonte respondeu "nada consta" (612 billable):
                // gera a evidência sintética para não deixar o usuário sem documento de arquivo de
                // uma consulta que foi cobrada (CEIS/CNEP/PGFN/INPI/mandado — lote 263/264).
                //
                // 🔴 …exceto quando o documento é do TRIBUNAL (`comprovante_do_tribunal`, TJBA): ele
                // vem junto ou chega pelo `BaixarDocumentoTjbaJob`, e o card mostra "a caminho"
                // enquanto isso. Um sintético aqui nasceria como botão ATIVO com o papel NOSSO.
                if ($arquivo === null && empty($bloco['comprovante']) && ! empty($bloco['nada_consta'])
                    && empty($bloco['comprovante_do_tribunal'])) {
                    $arquivo = $comprovanteArquivador->arquivarEvidenciaNadaConsta(
                        $this->userId,
                        $fonte->chave(),
                        $rotulo,
                        [
                            'bloco' => $bloco,
                            'documento' => $documento,
                            'alvo_nome' => (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                            'mensagem' => (string) ($bloco['mensagem'] ?? ''),
                            'consultado_em' => $bloco['consultado_em'] ?? now()->toIso8601String(),
                            'codigo' => $resp->httpCode ?: null,
                        ],
                    );

                    if ($arquivo !== null) {
                        $dados[$fonte->chave()]['comprovante_sintetico'] = true;
                    }
                }

                if ($arquivo !== null) {
                    $dados[$fonte->chave()]['comprovante_arquivo'] = $arquivo['path'];
                    $dados[$fonte->chave()]['comprovante_arquivado_em'] = $arquivo['arquivado_em'];

                    // Dado que a origem só IMPRIME no documento (CEAT TRT15: os processos). A fonte
                    // lê o arquivo e devolve o bloco como veio quando não acha nada — ver
                    // `FonteLeComprovante`.
                    if ($fonte instanceof \App\Services\Consultas\Contracts\FonteLeComprovante) {
                        try {
                            $dados[$fonte->chave()] = $fonte->completarComComprovante(
                                $dados[$fonte->chave()],
                                \Illuminate\Support\Facades\Storage::disk('local')->path($arquivo['path']),
                            );
                        } catch (\Throwable) {
                            // Leitura é complemento: falhar aqui não pode derrubar a entrega paga.
                        }
                    }
                }
            }

            // UF e município do cadastro são autoritativos p/ as fontes UF/cidade-dependentes —
            // MENOS no que o usuário escolheu em "Onde consultar".
            //
            // 🔴 Sem esta condição a escolha morria aqui: o controller dava precedência a ela, e
            // este passo a reescrevia com o endereço da Receita. A certidão do TJRJ para "Niterói"
            // saía na comarca da sede, cobrada (`EscopoEscolhidoSobreviveReceitaTest`).
            // O município da Receita também não entra quando a UF escolhida é OUTRA: "São Paulo"
            // colado num escopo do RJ não é lugar nenhum.
            if ($fonte->chave() === 'cadastro') {
                $ufEscolhida = \App\Support\EscopoConsulta::foiEscolhido($alvo, 'uf');
                $ufReceita = strtoupper(trim((string) ($dados['endereco']['uf'] ?? '')));

                if ($ufReceita !== '' && ! $ufEscolhida) {
                    $alvo['uf'] = $dados['endereco']['uf'];
                }
                if (! empty($dados['endereco']['municipio'])
                    && ! \App\Support\EscopoConsulta::foiEscolhido($alvo, 'municipio')
                    && (! $ufEscolhida || strtoupper(trim((string) ($alvo['uf'] ?? ''))) === $ufReceita)) {
                    $alvo['municipio'] = $dados['endereco']['municipio'];
                }
                // A natureza jurídica é a fonte oficial para distinguir o CNPJ de uma entidade
                // domiciliada no exterior. Fontes estaduais seguintes (SINTEGRA) usam o indicador
                // para pular sem chamada e sem cobrança; a existência formal de CNPJ brasileiro
                // não transforma essa entidade em contribuinte de ICMS de uma UF.
                if (! empty($dados['natureza_juridica'])) {
                    $alvo['natureza_juridica'] = $dados['natureza_juridica'];
                    $alvo['domiciliada_exterior'] = str_contains(
                        mb_strtolower((string) $dados['natureza_juridica']),
                        'exterior',
                    );
                }
                // Logradouro + número: o AVCB da PM-SP é consultado pelo ENDEREÇO do imóvel, não
                // pelo CNPJ. Vindo daqui, a fonte roda sem pedir campo novo na tela. O tipo vai
                // junto ("AVENIDA PAULISTA") porque é o que se digita no campo de busca da origem;
                // `numero_endereco` não é `numero` para não colidir com o número de outra fonte.
                if (! empty($dados['endereco']['logradouro'])) {
                    $alvo['logradouro'] = trim(
                        ($dados['endereco']['tipo_logradouro'] ?? '').' '.$dados['endereco']['logradouro']
                    );
                }
                if (! empty($dados['endereco']['numero'])) {
                    $alvo['numero_endereco'] = (string) $dados['endereco']['numero'];
                }
                // Razão social oficial (RFB) — exigida como `nome` por fontes de busca nominal
                // (ex.: CEAT TRT). Sobrescreve a razão vinda do banco no alvo inicial.
                if (! empty($dados['razao_social'])) {
                    $alvo['razao_social'] = $dados['razao_social'];
                }
                // Indicador oficial (RFB) de matriz/filial, propagado pras fontes seguintes
                // (ex.: CndFederalFonte::params()) — mais confiável que a ORDEM do CNPJ.
                if (! empty($dados['matriz_filial'])) {
                    $alvo['matriz_filial'] = $dados['matriz_filial'];
                }
                // Abertura oficial da PJ — complemento exigido pelo BCB Valores a Receber.
                // Propaga em memória para que a fonte seguinte use o dado fresco sem persistir
                // alterações no Participante/Cliente.
                if (! empty($dados['data_inicio_atividade'])) {
                    $alvo['data_inicio_atividade'] = $dados['data_inicio_atividade'];
                }

                // Raio-X tributário (regime + estimativa) roda SEMPRE junto do cadastro: desde
                // 2026-09-03 a Análise Fiscal deixou de ser produto separado e virou parte da
                // consulta cadastral GRÁTIS (mesma chamada minhareceita, custo zero). O split
                // existia só para cobrar a descoberta do regime — decisão comercial revertida.
                // A chave `analise_fiscal` continua registrada e resolve para nada (histórico).

                // Regime tributário é da PJ inteira, mas a RFB só publica no CNPJ da
                // matriz — filial consultada ficava "Não informado". 1 chamada extra
                // (grátis, minhareceita) pra matriz completa o regime; falha aqui não
                // derruba o cadastro (fica "Não informado" como antes).
                $cnpjAlvo = \App\Support\Cnpj::digitos((string) ($alvo['cnpj'] ?? ''));
                if ($fonte instanceof \App\Services\Consultas\Fontes\CadastroFonte
                    && $resp->status === 'sucesso'
                    && $fonte->regimeIndefinido($dados)
                    && ($alvo['matriz_filial'] ?? null) === 'filial') {
                    try {
                        $throttle->aguardar($fonte->provider());
                        $respMatriz = $provider->consultar('', ['cnpj' => \App\Support\Cnpj::matriz($cnpjAlvo)]);
                        if ($respMatriz->status === 'sucesso') {
                            $dados = $fonte->aplicarRegimeDaMatriz($dados, $respMatriz->raw);
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }

                // Regime seguiu indefinido (RFB não publica, nem na matriz) → estima pelo
                // perfil (natureza/CNAE/EFD/exclusão do Simples) com origem 'estimado'. A
                // ficha nunca deixa a estimativa sobrescrever regime real já persistido.
                if ($fonte instanceof \App\Services\Consultas\Fontes\CadastroFonte
                    && $resp->status === 'sucesso'
                    && $fonte->regimeIndefinido($dados)) {
                    $dados = app(\App\Services\Consultas\RegimeEstimadoResolver::class)
                        ->aplicar($dados, $this->userId, $this->alvoTipo, $this->alvoId);
                }
            }

            // Cadastro PF pago também é fonte de identidade para as consultas seguintes do mesmo
            // alvo (TSE/BNMP/antecedentes). Não toca no model Participante; só enriquece o alvo em
            // memória (para as fontes seguintes deste lote) E persiste o nome civil OFICIAL no
            // perfil durável — resolve 1× por CPF e o antecedentes deixa de tomar 608 por nome
            // divergente nas próximas consultas, sem re-pagar o cadastro_pf (padrão da IM).
            if ($fonte->chave() === 'cadastro_pf') {
                // Nascimento OFICIAL fica no alvo (nunca sobrescreve o digitado): o antecedentes
                // compara os dois e, se divergirem, nem chama — o 608 da PF é faturado.
                $nascimentoOficial = trim((string) ($dados['cadastro_pf']['data_nascimento'] ?? ''));
                if ($nascimentoOficial !== '') {
                    $alvo['birthdate_oficial'] = $nascimentoOficial;
                }

                $nomeOficial = trim((string) ($dados['cadastro_pf']['nome_civil'] ?? $dados['cadastro_pf']['nome'] ?? ''));
                if ($nomeOficial !== '') {
                    $alvo['nome'] = $nomeOficial;
                    $alvo['razao_social'] = $nomeOficial;
                    app(\App\Services\PrivCpfDataService::class)->registrarNomeOficial(
                        (string) ($alvo['documento'] ?? $alvo['cpf'] ?? ''),
                        $nomeOficial,
                        // Nascimento oficial (normalizado). SOBRESCREVE o digitado no perfil
                        // durável: a Receita é a verdade, e era o perfil com data errada que mais
                        // precisava dela — antes o valor podre barrava a própria correção.
                        (string) ($dados['cadastro_pf']['data_nascimento'] ?? ''),
                    );
                }
            }

            // Bloqueio reembolsável da origem (TJRJ dedup 30 dias, ONR "matrícula já solicitada"):
            // 620 billable, mas nada emitido e nada a pollar. Reclassifica pra `fatal` (estornável —
            // ehFalhaEstornavel) e injeta um bloco claro no lugar do blob vazio. NÃO cria
            // CertidaoPedido (status ≠ sucesso). Quem não declara o contrato segue a política padrão.
            $statusFonte = $resp->status;
            $mensagemFonte = $resp->mensagem;
            $bloqueioReembolsavel = false;
            if ($resp->status === 'erro_participante'
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteBloqueioReembolsavel
                && ($blocoDedup = $fonte->blocoDedupReembolsavel($resp->raw)) !== null) {
                $dados = $blocoDedup;
                $statusFonte = 'fatal';
                $bloqueioReembolsavel = true;
                $mensagemFonte = $blocoDedup[$fonte->chave()]['mensagem'] ?? $mensagemFonte;

                // A origem acabou de declarar que este documento já está vigente na nossa conta.
                // Guardar o fato é o que impede a MESMA recusa de ser comprada de novo amanhã: o
                // estorno conserta o dinheiro, não o laço. Não gastou emolumento — por isso
                // `ORIGEM_RECUSA`, distinta do protocolo que pagou.
                if ($fonte instanceof \App\Services\Consultas\Contracts\FonteContextoPedido) {
                    app(\App\Services\Consultas\Cartorio\RegistroPedidosCartorio::class)->registrar(
                        $fonte->chave(),
                        $fonte->contextoPedido($alvo),
                        $this->userId,
                        \App\Models\CartorioDocumentoPedido::ORIGEM_RECUSA,
                        null,
                        $this->loteId,
                    );
                }
            }

            // NOSSA conta no provedor ficou sem crédito (RI Digital/ONR). Não é erro do alvo nem do
            // cliente: o pedido dele está correto e nós é que não temos caixa para protocolar. Falhar
            // aqui faria o cliente refazer — e cada refazer é outra chamada paga que também vai
            // falhar. Represa, avisa os dois lados, e o admin processa a fila depois de depositar.
            //
            // Casa por MENSAGEM: o `620` de saldo é o mesmo código de cartório fora do ar
            // (SaldoProvedorDetector). E NÃO cria CertidaoPedido: sem protocolo não há etapa 2 —
            // criar um pedido sem `numero_pedido` deixaria uma máquina de estados órfã girando.
            $represado = false;
            if ($fonte instanceof \App\Services\Consultas\Contracts\FonteProvedorComFila
                && $this->semCreditoNoProvedor($fonte, $resp, $alvo)) {
                try {
                    app(\App\Services\Consultas\Credito\FilaCreditoService::class)->represar(
                        $fonte->provedorDeCredito(),
                        $fonte->slug(),
                        \App\Models\User::findOrFail($this->userId),
                        $fonte->params($alvo),
                        $fonte->descricaoPedidoRepresado($alvo),
                        $fonte->custoEstimadoReais($alvo),
                        'consulta_lote',
                        $this->loteId,
                    );

                    $dados = [$fonte->chave() => $fonte->blocoRepresado()];
                    $statusFonte = 'sucesso';
                    $mensagemFonte = $dados[$fonte->chave()]['mensagem'] ?? $mensagemFonte;
                    $represado = true;
                } catch (\Throwable $e) {
                    // Represar falhou: segue a política padrão de falha em vez de engolir o pedido.
                    report($e);
                }
            }

            // Fonte cuja repetição custa dinheiro NA ORIGEM (emolumento de cartório) não pode ser
            // retestada sozinha: o `605` volta `billable:false` e entraria na fila de pendências,
            // que reconsulta a cada minuto — protocolando outro pedido e pagando outro emolumento.
            $naoIdempotente = $fonte instanceof \App\Services\Consultas\Contracts\FonteNaoIdempotente;

            // Correlação achada na ORIGEM depois de uma falha ambígua (nunca no caminho de sucesso,
            // onde ela vem do `data[0]` da própria etapa 1). Vazia = nada reconciliado.
            $correlacaoReconciliada = [];

            // A origem chegou a RESPONDER sobre este pedido? Separa "conferimos e nada foi
            // protocolado" de "não deu para conferir" — duas frases diferentes sobre dinheiro, e a
            // segunda não pode ser dita como se fosse a primeira.
            $reconciliacaoConclusiva = false;

            // Resposta MUDA — corpo sem `code`, sem `header` — é tão ambígua quanto o `605`: a
            // chamada saiu e a resposta da API não voltou. Lote #773 (2026-09-25): depois de ~98 s o
            // balanceador da InfoSimples respondeu HTML no lugar dela, o classificador chamou o
            // `code 0` de `fatal` e o cliente foi estornado sem ninguém perguntar ao portal se o
            // ato tinha sido protocolado. Como `retry`, cai na mesma reconciliação abaixo e no sweep.
            if ($naoIdempotente && ! $represado && $statusFonte === 'fatal'
                && $resp->httpCode === 0 && $resp->billable === null) {
                $statusFonte = 'retry';
            }

            if ($naoIdempotente && $statusFonte === 'retry') {
                // 🔴 ANTES de estornar, PERGUNTAR. O `605` de `matric/pedido` diz que a resposta não
                // chegou, não que o cartório deixou de processar — e o motor tratava os dois mundos
                // como um só, estornando por presunção (lote #354, 2026-08-21). Quando a presunção
                // erra, o emolumento já saiu do nosso saldo e o documento fica órfão: o cliente
                // pede de novo e paga o segundo ato pelo mesmo imóvel.
                //
                // A pergunta custa uma chamada barata que NÃO protocola ato (`matric/lista`,
                // R$ 0,20, sem emolumento) e só roda aqui, no caminho de falha ambígua.
                [
                    'status' => $statusFonte,
                    'mensagem' => $mensagemFonte,
                    'dados' => $dados,
                    'correlacao' => $correlacaoReconciliada,
                    'conclusiva' => $reconciliacaoConclusiva,
                ] = $this->reconciliarPedidoAmbiguo($fonte, $alvo, $statusFonte, $mensagemFonte, $dados);
            }

            // 🔴 Etapa 1 que voltou `sucesso` mas SEM correlação é entrega impossível, não sucesso.
            //
            // `CertidaoPedidoService::criar()` devolve `null` quando `extrairCorrelacao()` vem vazia
            // — e o chamador logo abaixo DESCARTA esse retorno. O resultado ficava gravado como
            // `sucesso`: cliente cobrado, nenhuma máquina de estados criada, nenhuma etapa 2 para
            // rodar, e nenhum estorno. O card ainda exibia o `site_receipt` da etapa 1 (o recibo do
            // PEDIDO) como se fosse o documento.
            //
            // Vale para as duas fontes de cartório, e na certidão de inteiro teor é o caso mais
            // caro: sem `numero_pedido` não há como buscar o documento nem reconciliá-lo — não
            // existe `certid/lista`, e o emolumento (R$ 76,98) já saiu do nosso saldo no portal.
            // Reclassificar para `fatal` devolve o dinheiro do cliente (`ehFalhaEstornavel`) em vez
            // de reter pagamento por algo que nunca vai chegar.
            // `$correlacaoReconciliada` isenta: nesse caminho o `raw` é o do TIMEOUT (sem
            // `numero_pedido`, por definição), mas o protocolo existe — veio da lista da origem.
            // Sem esta condição o sucesso reconciliado seria reclassificado como `fatal` e
            // estornado, jogando fora justamente o documento que a reconciliação acabou de achar.
            if ($statusFonte === 'sucesso'
                && ! $represado
                && $correlacaoReconciliada === []
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas
                && $fonte->extrairCorrelacao((array) ($resp->raw['data'][0] ?? [])) === []) {
                \Illuminate\Support\Facades\Log::error('Etapa 1 sem correlação: pedido intrastreável', [
                    'fonte' => $fonte->chave(),
                    'lote' => $this->loteId,
                    'slug' => $fonte->slug(),
                ]);

                $statusFonte = 'fatal';
                $mensagemFonte = 'A origem aceitou o pedido mas não devolveu o número de protocolo, '
                    .'sem o qual não há como acompanhar nem entregar o documento. O valor foi '
                    .'devolvido integralmente ao seu saldo. Se o cartório tiver registrado o pedido, '
                    .'o suporte consegue recuperá-lo, informe a data e o imóvel.';
                $dados = [$fonte->chave() => [
                    'status_consulta' => 'INDISPONIVEL',
                    'mensagem' => $mensagemFonte,
                ]];
            }

            // 🔴 ARQUIVO QUE O RPA GRAVOU PRECISA SER ADOTADO ANTES DE VIRAR `arquivo_path` — e ANTES
            // do `ResultadoFonte`/`gravar` abaixo, senão o caminho adotado não entra no
            // `resultado_dados` persistido e o card do resultado fica sem como abrir o documento.
            //
            // O volume `app_storage` é o mesmo nos dois contêineres, mas o CAMINHO não é: o RPA o
            // monta em `/dados`, o Laravel em `storage/`. Guardar o absoluto do contêiner produzia
            // um `arquivo_path` que não abria em tela nenhuma — PDF do TJMG gravado, do tamanho
            // certo, e o cliente sem documento (lote 432, 2026-08-28). Aqui já há `userId`, que é o
            // que `comprovantes/{user}/` exige.
            if ($statusFonte === 'sucesso' && method_exists($fonte, 'arquivoDoRpa')) {
                $doRpa = $fonte->arquivoDoRpa((array) ($dados[$fonte->chave()] ?? []));

                if (filled($doRpa)) {
                    try {
                        $adotado = app(\App\Services\Consultas\ComprovanteArquivador::class)
                            ->adotarArquivoDoRpa($this->userId, $fonte->chave(), $doRpa);

                        if ($adotado !== null && filled($adotado['path'] ?? null)) {
                            $dados[$fonte->chave()]['arquivo_path'] = $adotado['path'];

                            // 🔴 O PDF que o RPA gravou é TAMBÉM o comprovante desta consulta. O card
                            // do resultado resolve o link por `comprovante_arquivo` (ver
                            // `ResultadoDetalhePresenter::comprovanteUrl`); sem espelhar aqui, a
                            // certidão era baixada, adotada e registrada em `certidoes` e mesmo assim
                            // o resultado da consulta ficava sem como abri-la. Vale p/ CNDT e TJMG
                            // (as fontes com `arquivoDoRpa` síncrono).
                            //
                            // A certidão OFICIAL adotada do volume vence uma evidência SINTÉTICA de
                            // "nada consta" (fontes de lista, ex.: improbidade CNJ) — o cliente quer o
                            // documento com fé pública, não o nosso render. Se não havia comprovante,
                            // também assume.
                            if (empty($dados[$fonte->chave()]['comprovante_arquivo'])
                                || ! empty($dados[$fonte->chave()]['comprovante_sintetico'])) {
                                $dados[$fonte->chave()]['comprovante_arquivo'] = $adotado['path'];
                                $dados[$fonte->chave()]['comprovante_arquivado_em'] = $adotado['arquivado_em'] ?? null;
                                unset($dados[$fonte->chave()]['comprovante_sintetico']);
                            }
                        }
                    } catch (\Throwable $e) {
                        // Documento entregue e não adotado é melhor que consulta derrubada: o
                        // resultado segue com o veredito, só sem o anexo.
                        report($e);
                    }
                }
            }

            // 🔴 Documento oficial pela API é PEDIDO (2026-11-08): quem não pediu não leva. Isto fica
            // AQUI, depois de arquivar E depois de adotar o arquivo do RPA, porque antes havia dois
            // furos: (1) a certidão que o robô grava entra por `adotarArquivoDoRpa()` acima, então um
            // descarte precoce deixava CNDT, TJMG e TRF6 — cinco das sete fontes com documento
            // oficial — entregando o PDF do órgão de graça; (2) descartar a chave `comprovante` antes
            // do arquivamento impedia o `completarComComprovante()` da `cnd_estadual` de ler a tabela
            // de débitos do papel, e o cliente perdia DADO que pagou.
            if (! \App\Support\Api\FaixaPrecoApi::arquivaDocumento($alvo, $fonte)) {
                [$semDoc, $apagar] = \App\Support\Api\FaixaPrecoApi::semDocumento(
                    (array) ($dados[$fonte->chave()] ?? []),
                );
                $dados[$fonte->chave()] = $semDoc;

                foreach ($apagar as $path) {
                    try {
                        \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
                    } catch (\Throwable $e) {
                        // Arquivo órfão é melhor que consulta derrubada: o veredito já está pronto.
                        report($e);
                    }
                }
            } elseif ($statusFonte === 'sucesso' && empty($bloco['comprovante_arquivo'])
                && ! empty($dados[$fonte->chave()]['comprovante_arquivo']) && empty($dados[$fonte->chave()]['comprovante_sintetico'])
                && ! $this->loteDaApi()) {
                // Só depois da decisão de entrega da API e da leitura do original pela fonte.
                // A cópia composta é da tela: a API entrega o original e ninguém abriria a cópia,
                // que ainda contaria no armazenamento do cliente.
                $comprovante = $comprovanteArquivador->arquivarComDocumento(
                    $this->userId, $fonte->chave(), $dados[$fonte->chave()], $alvo,
                );
                if ($comprovante !== null) {
                    $dados[$fonte->chave()]['comprovante_consulta_arquivo'] = $comprovante;
                }
            }

            // O PDF OFICIAL não veio junto do veredito (TJBA): o job insiste fora do caminho crítico,
            // e o card mostra o botão "a caminho" até ele chegar. Mesmo molde do comprovante oficial
            // da Pesquisa Prévia — ler o docblock de `BaixarDocumentoTjbaJob`.
            if ($statusFonte === 'sucesso' && ! empty($dados[$fonte->chave()]['comprovante_pendente'])) {
                \App\Jobs\BaixarDocumentoTjbaJob::dispatch(
                    $this->loteId, $this->alvoTipo, $this->alvoId, $this->userId, $fonte->chave(),
                )->onQueue('rpa');
            }

            // Certidão Unificada do CJF que saiu sem alguma região: a reconsulta SÓ delas fica para
            // horas depois, juntando ao mesmo PDF. Ler o docblock de `ComplementarCertidaoCjfJob`.
            if ($statusFonte === 'sucesso'
                && $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase
                && ! empty($dados[$fonte->chave()]['complemento']['pendente'])) {
                \App\Jobs\ComplementarCertidaoCjfJob::agendar(
                    $this->loteId, $this->alvoTipo, $this->alvoId, $this->userId, $fonte->chave(),
                    (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                );
            }

            $resultado = new ResultadoFonte(
                $fonte->chave(), $dados,
                $statusFonte, $fonte->custoCreditos(), $mensagemFonte,
                // `billable` + código decidem se a falha é pendurada (retém e retesta) ou estornada
                // na hora — ver ResultadoFonte::ehPenduravel().
                $resp->billable, $resp->httpCode,
                // O CIB antecipado já esgotou as tentativas dentro do prazo do pedido.
                retestavel: $fonte->chave() !== 'serasa' && ! $naoIdempotente && ! $resp->semRetentativa && $antecipada === null,
            );
            $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, $resultado);

            // Titular do telefone / dono da placa viram participante (pacote D). Nunca lança.
            // docs/produtos/consulta-cnpj/titular-automatico.md
            app(\App\Services\Consultas\TitularAutomatico::class)
                ->aposResultado($this->loteId, $this->alvoTipo, $this->alvoId, $resultado);

            // Fonte de 2 ETAPAS (fase 4): a etapa 1 (aqui) só CADASTROU o pedido no tribunal. Cria
            // a máquina de estados (CertidaoPedido) que agenda o follow-up da etapa 2 (obter). NÃO
            // grava em `certidoes` — o bloco vem com status "Em andamento" (o registro já o pula).
            //
            // O pedido RECONCILIADO entra pela mesma porta: para a máquina de estados não há
            // diferença entre um protocolo que voltou no `data[0]` e um que foi achado na lista da
            // origem — nos dois casos o emolumento já saiu e a etapa 2 é o que entrega o documento.
            // O `data[0]` sintético existe só porque `criar()` extrai a correlação de lá.
            if ((($resp->status === 'sucesso' && ! $represado) || $correlacaoReconciliada !== [])
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas) {
                try {
                    app(\App\Services\Consultas\CertidaoPedidoService::class)->criar(
                        $fonte,
                        $alvo,
                        $correlacaoReconciliada !== []
                            ? $correlacaoReconciliada
                            : (array) ($resp->raw['data'][0] ?? []),
                        $this->userId,
                        $this->alvoTipo,
                        $this->alvoId,
                        (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                        $this->loteId,
                        // Preço REAL desta célula (fix #2): 0 quando a cota da franquia cobriu —
                        // `estornar()` congela esse valor em vez de recomputar pela tabela vigente.
                        $this->valorEstornavel($fonte->chave(), $fonte->custoCreditos()),
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Fonte de 2 etapas por E-MAIL (CJF): a etapa 1 foi ACEITA mas ainda não emitida
            // (bloco "Em andamento") — o tribunal manda o PDF na caixa de sistema em ~6h. Cria o
            // pedido trilha-e-mail (docs/verticais/advocacia/certidoes.md); o ingestor IMAP
            // o finaliza quando o e-mail chega. Não grava em `certidoes` (o registro pula pendente).
            $blocoFonte = (array) ($dados[$fonte->chave()] ?? []);
            if ($resp->status === 'sucesso'
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmail
                && ($blocoFonte['status'] ?? null) === \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO) {
                try {
                    app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
                        $fonte,
                        $alvo,
                        $blocoFonte,
                        $this->userId,
                        $this->alvoTipo,
                        $this->alvoId,
                        (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                        $this->loteId,
                        $this->valorEstornavel($fonte->chave(), $fonte->custoCreditos()),
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Acervo processual (tabelas `processos` / `processo_movimentacoes`): guarda os
            // processos e a trilha de movimentações que esta MESMA chamada já trouxe e que o
            // resumo descarta — inclusive `peticoes_diversas` (~53 itens por processo), que fora
            // daqui seria dado pago jogado fora. É a base do monitoramento de movimentações
            // (docs/produtos/monitoramento-processos/README.md). Falha aqui nunca derruba a consulta.
            if ($resp->status === 'sucesso' && $fonte instanceof \App\Services\Consultas\Contracts\FonteProcessual) {
                try {
                    app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class)->gravar(
                        $fonte,
                        $resp->raw,
                        $this->userId,
                        $this->alvoTipo === 'participante' ? $this->alvoId : null,
                        $this->alvoTipo === 'cliente' ? $this->alvoId : null,
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Registro canônico de documento vigente (tabela `certidoes`): alimenta os alertas de
            // vencimento e aponta o PDF já arquivado. Falha aqui nunca derruba a consulta.
            //
            // O gate é `documentoComVigencia()`, não `instanceof FonteCertidaoInfoSimples`: aquele
            // teste incluía as fontes de LISTA (que herdam daquela classe só pelo shape do badge) e
            // excluía licença sanitária, que tem prazo. Ver o docblock em `FonteInfoSimplesBase`.
            //
            // 🔴 E o `instanceof` é do CONTRATO, não da base InfoSimples: enquanto toda certidão
            // vinha do provedor, herança e capacidade coincidiam. A primeira certidão de origem
            // PRÓPRIA (`cnd_municipal_direta`) emitia PDF com número e validade de 60 dias e não
            // registrava nada — documento em mãos, alerta de vencimento nenhum.
            if ($resp->status === 'sucesso'
                && $fonte instanceof \App\Services\Consultas\Contracts\FonteDocumentoVigente
                && $fonte->documentoComVigencia()) {
                try {
                    app(\App\Services\Consultas\CertidaoRegistro::class)->registrar(
                        $fonte->chave(),
                        $fonte->blocoCertidao((array) ($dados[$fonte->chave()] ?? [])),
                        $this->userId,
                        $this->alvoTipo,
                        $this->alvoId,
                        (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                        $this->loteId,
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Fonte pedida que não ENTREGOU RESPOSTA (retry/fatal) = falha NA INTEGRAÇÃO. Marca a
            // origem p/ a UI distinguir de erro interno e de "fora do plano".
            //
            // 🔴 A condição é `! entregouResposta()`, não `empty($dados)`. Uma fonte em `retry` pode
            // produzir bloco só para não sumir da tela (CndFederalDiretaFonte desde o lote 564) — e
            // com o teste antigo ela deixava de entrar em `_fontes_erro`. Esse mapa é o LIVRO-CAIXA
            // lido por três caminhos, e os três mentiram no lote 571: `ReprocessarPendenciasCommand`
            // deu a pendência por entregue no 1º ciclo e mandou "Resultado disponível" sobre uma CND
            // que não foi emitida, `FecharRetryService` daria a reconsulta por entregue (sem
            // estorno) e `RetryConsultaService::pendentesRetry` nunca ofereceu o botão de
            // reconsultar. O bloco resolve a tela; `_fontes_erro` resolve o dinheiro e o reteste.
            if (! $resultado->entregouResposta() && $resp->status !== 'sucesso') {
                $persistencia->marcarErroFonte(
                    $this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(),
                    // 🔴 O status FINAL do resultado, não o cru da origem: o bloqueio reembolsável
                    // chega como `erro_participante` e sai daqui `fatal`. Gravar o cru fazia o
                    // `RetryConsultaService` oferecer (e cobrar) reconsulta de uma recusa que não
                    // muda — lote 751, CRF FGTS de CPF sem empregador, R$ 0,50 (2026-09-24).
                    'integracao', $resultado->status, $resp->httpCode,
                    // Carrega o veredito da reconciliação até a tela de reconsulta: sem isto ela
                    // repetiria "o pedido pode ter sido registrado no cartório" mesmo depois de a
                    // origem ter dito que não foi — duas frases sobre o mesmo dinheiro.
                    reconciliado: $reconciliacaoConclusiva,
                    // A origem respondeu e não havia o que emitir: o `fatal` é só o estorno. Vale
                    // para o bloqueio reembolsável e para todo provider que DECLARA que a origem
                    // atendeu (TJRS "não fornecido por meio eletrônico", TJTO requerimento manual,
                    // CNDT documento recusado). Sem a declaração, segue falha.
                    origemRespondeu: $bloqueioReembolsavel
                        || ($resultado->status === 'fatal' && $resp->origemRespondeu === true),
                    mensagem: $resultado->mensagem,
                );
            }

            return $resultado;
        } catch (\Throwable $e) {
            // Exceção no nosso processamento da fonte = ERRO INTERNO. Não derruba as demais
            // fontes do alvo (antes uma exceção matava o job inteiro).
            report($e);
            $persistencia->marcarErroFonte($this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(), 'interno');

            return null;
        }
    }

    /**
     * Fecha uma fonte não-idempotente na REEXECUÇÃO do job, sem tocar na origem que cobra.
     *
     * O gatilho é `attempts() > 1`: o job já rodou uma vez e morreu — worker matando por timeout
     * (`--timeout=600` contra os 540 s do `matric/pedido`, folga de 60 s para o resto do job),
     * exceção nossa, container reiniciado. Em qualquer desses casos a chamada de etapa 1 PODE já
     * ter saído, e refazê-la protocolaria um segundo ato registral pelo mesmo imóvel. Ato registral
     * não estorna: seria prejuízo puro, do nosso bolso ou do cliente.
     *
     * Então a segunda volta não consulta — RECONCILIA. Achou o protocolo, entrega pela etapa 2;
     * não achou, cai como falha estornável. `retestavel: false` mantém a fonte fora da fila de
     * pendências, e `billable: false` porque nada foi faturado nesta volta.
     */
    private function fecharSemRepetirPedido(
        Fonte&\App\Services\Consultas\Contracts\FonteNaoIdempotente $fonte,
        array $alvo,
        PersistenciaCnpj $persistencia,
    ): ?ResultadoFonte {
        \Illuminate\Support\Facades\Log::warning('Job reexecutado: fonte não-idempotente não será repetida', [
            'fonte' => $fonte->chave(),
            'lote' => $this->loteId,
            'tentativa' => $this->attempts(),
        ]);

        $veredito = $this->reconciliarPedidoAmbiguo($fonte, $alvo, 'retry', null, []);

        $resultado = new ResultadoFonte(
            $fonte->chave(),
            $veredito['dados'],
            $veredito['status'],
            $fonte->custoCreditos(),
            $veredito['mensagem'],
            // Nada foi chamado nesta volta, então nada foi faturado — e sem código de provedor não
            // há o que classificar. Com `retestavel: false` a fonte não pendura de qualquer forma.
            billable: false,
            codigo: null,
            retestavel: false,
        );
        $persistencia->gravar($this->loteId, $this->alvoTipo, $this->alvoId, $resultado);

        if ($veredito['correlacao'] !== []
            && $fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas) {
            try {
                app(\App\Services\Consultas\CertidaoPedidoService::class)->criar(
                    $fonte,
                    $alvo,
                    $veredito['correlacao'],
                    $this->userId,
                    $this->alvoTipo,
                    $this->alvoId,
                    (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''),
                    $this->loteId,
                    $this->valorEstornavel($fonte->chave(), $fonte->custoCreditos()),
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (! $resultado->entregouResposta()) {
            $persistencia->marcarErroFonte(
                $this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(),
                'integracao', 'retry', null,
                reconciliado: $veredito['conclusiva'],
            );
        }

        return $resultado;
    }

    /**
     * A falha ambígua de uma fonte não-idempotente: a origem protocolou, ou não?
     *
     * 🔴 O caso que originou o método (lote **#354**, 2026-08-21): `registradores/matric/pedido`
     * estourou o timeout de 540 s e voltou `605`. O motor leu como "não protocolou", estornou os
     * R$ 43,00 e mandou o cliente pedir de novo — sem que ninguém tivesse perguntado nada ao
     * cartório. Naquele lote a leitura acertou (a lista, consultada à mão depois, confirmou que
     * nada tinha sido protocolado), mas ela era um CHUTE, e o chute tem dois lados:
     *
     * - errar para "não protocolou" quando protocolou: emolumento gasto do nosso bolso, documento
     *   órfão sem rota de recuperação, e o cliente pagando um segundo ato pelo mesmo imóvel;
     * - errar para "protocolou" quando não protocolou: cliente pagando por um documento que não vem.
     *
     * Perguntar custa menos que qualquer um dos dois: `matric/lista` sai por R$ 0,20 e **não usa
     * saldo do portal** — listar não protocola ato, então não gera emolumento. E só roda aqui, no
     * caminho de falha; o sucesso nunca passa por este método.
     *
     * Três desfechos, e nenhum deles é "não sei":
     *
     * 1. **Achou o protocolo** → `sucesso`, valor RETIDO (o emolumento saiu mesmo), card
     *    `EM_EMISSAO` e a máquina de estados da etapa 2 assume a entrega.
     * 2. **A origem respondeu e não tinha nada** → segue estornável, com o texto definitivo:
     *    o cliente pode repetir sem risco de pagar duas vezes.
     * 3. **Não deu para perguntar** (sem credencial, lista fora, casamento ambíguo) → volta ao
     *    comportamento antigo, `motivoSemReteste()`. Estornar continua sendo o erro barato.
     *
     * ⚠️ `conclusiva` distingue 2 de 3, e a distinção é sobre DINHEIRO: dizer "conferimos e nada
     * foi cobrado" quando ninguém conferiu é afirmar ao cliente algo que não sabemos.
     *
     * @param  array<string, mixed>  $dados
     * @return array{status: string, mensagem: ?string, dados: array<string, mixed>, correlacao: array<string, mixed>, conclusiva: bool}
     */
    private function reconciliarPedidoAmbiguo(
        Fonte&\App\Services\Consultas\Contracts\FonteNaoIdempotente $fonte,
        array $alvo,
        string $statusFonte,
        ?string $mensagemFonte,
        array $dados,
    ): array {
        $inconclusiva = [
            'status' => $statusFonte,
            'mensagem' => $fonte->motivoSemReteste(),
            'dados' => $dados,
            'correlacao' => [],
            'conclusiva' => false,
        ];

        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteReconciliavelPorLista) {
            return $inconclusiva;
        }

        try {
            $veredito = $fonte->reconciliarPedido($alvo);
        } catch (\Throwable $e) {
            // A reconciliação é um extra no caminho de falha. Se ela mesma falhar, o desfecho volta
            // a ser o de antes — nunca pode derrubar o fechamento do lote nem reter dinheiro.
            report($e);

            return $inconclusiva;
        }

        $correlacao = (array) ($veredito['correlacao'] ?? []);

        if ($correlacao === []) {
            // A origem respondeu e não tinha nada: a incerteza acabou, e o texto pode afirmar que
            // nenhum emolumento foi cobrado. Se ela NÃO respondeu, fica o texto antigo — a mesma
            // ação (estorno) sob uma frase que não promete o que ninguém verificou.
            return ($veredito['respondeu'] ?? false) === true
                ? [
                    'status' => $statusFonte,
                    'mensagem' => $fonte->motivoNadaProtocolado(),
                    'dados' => $dados,
                    'correlacao' => [],
                    'conclusiva' => true,
                ]
                : $inconclusiva;
        }

        \Illuminate\Support\Facades\Log::warning('Pedido de cartório recuperado por reconciliação', [
            'fonte' => $fonte->chave(),
            'lote' => $this->loteId,
            'correlacao' => $correlacao,
        ]);

        $bloco = $fonte->blocoReconciliado($correlacao);

        return [
            'status' => 'sucesso',
            'mensagem' => $bloco[$fonte->chave()]['mensagem'] ?? $mensagemFonte,
            'dados' => $bloco,
            'correlacao' => $correlacao,
            'conclusiva' => true,
        ];
    }

    /**
     * O pedido falhou porque o NOSSO caixa no provedor acabou?
     *
     * Dois caminhos, e o segundo nasceu de uma medição:
     *
     * 1. **A origem diz.** O `620` de saldo traz a frase e o `SaldoProvedorDetector` a reconhece.
     * 2. **A origem cala.** Medido em 2026-08-13 com o portal em R$ 14,88 contra emolumento de
     *    R$ 76,98: o `certid/pedido` responde `600` genérico, `errors: []`, `billable: false` —
     *    nenhuma pista. A falta de crédito derruba a tentativa antes de validar qualquer coisa.
     *    Foi assim no lote 302 (faltavam R$ 0,12): o pedido virou falha genérica, o cliente foi
     *    estornado e o admin não soube que precisava depositar. Nesse caso a resposta vem do saldo
     *    real (`info-conta`, R$ 0,20, sem emolumento), e só no caminho de falha.
     *
     * 🔴 Sem isto o desfecho de "sem caixa" é o pior possível: o cliente refaz, cada refazer é
     * outra chamada que também falha, e a fila de crédito — que existe justamente para isso —
     * nunca é acionada.
     */
    private function semCreditoNoProvedor(
        \App\Services\Consultas\Contracts\FonteProvedorComFila $fonte,
        RespostaProvider $resp,
        array $alvo,
    ): bool {
        $detector = app(\App\Services\Consultas\Credito\SaldoProvedorDetector::class);

        if ($resp->status === 'erro_participante' && $detector->ficouSemCredito($resp)) {
            return true;
        }

        // Caminho PRÓPRIO confere o caixa da conta PJ antes do clique (`CaixaOnr`, `SEM_SALDO` do
        // nó). O `info-conta` é saldo da REVENDA: R$ 0,20 por falha para ler outra conta, e um saldo
        // baixo lá represava pedido próprio por falta de caixa que não existe (2026-10-16).
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteCertidaoDireta) {
            return false;
        }

        // Falha MUDA: só aqui vale gastar a consulta de saldo. Sucesso não passa por este caminho,
        // e falha com mensagem já foi decidida acima.
        if (! in_array($resp->status, ['retry', 'erro_participante', 'fatal'], true)) {
            return false;
        }

        return $detector->confirmaSemCreditoPeloSaldo(
            $fonte->provedorDeCredito(),
            $fonte->custoEstimadoReais($alvo),
        );
    }

    /**
     * A espera de tela das fontes que respondem em MINUTOS (`FonteEsperaCurta`).
     *
     * O problema que ela resolve, nas palavras do dono do produto (2026-08-19): *"não teve a tela de
     * processamento que as outras têm, foi direto pro resultado"*. A Pesquisa Prévia do ONR aceita o
     * pedido na hora e responde em ~1 min; devolver `retry` na primeira volta fechava o lote em 1
     * segundo e jogava o cliente num card vazio de uma consulta que ia ficar pronta.
     *
     * Aqui o motor repergunta ao provider (leitura da fila do RPA, sem tocar na origem e sem gastar
     * nada) até o teto da fonte, emitindo progresso a cada volta. Três desfechos:
     *
     * 1. **Respondeu dentro do teto** — a resposta sai como qualquer outra fonte, e o cliente viu
     *    tudo acontecer na tela de processamento.
     * 2. **Estourou o teto COM pedido pago na origem** — vira `sucesso` com bloco `EM_EMISSAO`: o
     *    emolumento já saiu, então o valor fica e a entrega segue pelo acompanhamento, como na
     *    certidão de inteiro teor. O que muda é a unidade do relógio (minutos corridos, não horas
     *    úteis de cartório).
     * 3. **Estourou o teto SEM nada protocolado** — segue `retry`, que é falha estornável: espera
     *    que não virou pedido não pode ficar com o dinheiro do cliente.
     *
     * 🔴 O preço disto é um worker do motor preso durante a espera. É a troca aceita de propósito —
     * e o teto (`config/rpa.php → onr.espera_tela_segundos`) é o que a mantém limitada. O SSE do
     * progresso vive 5 min: teto acima disso troca a tela de espera por uma tela congelada.
     */
    private function aguardarEsperaCurta(Fonte $fonte, ConsultaProvider $provider, RespostaProvider $resp): RespostaProvider
    {
        if ($resp->status !== 'retry'
            || ! $fonte instanceof \App\Services\Consultas\Contracts\FonteEsperaCurta
            || ! $provider instanceof \App\Services\Consultas\Contracts\ProviderReconferivel) {
            return $resp;
        }

        $teto = max(0, $fonte->esperaMaximaSegundos());
        $intervalo = max(1, $fonte->esperaIntervaloSegundos());
        $inicio = microtime(true);
        $nomeFonte = $this->nomeFonte($fonte->chave());
        [$nEtapa, $lEtapa] = $this->etapaParaFonte($fonte->chave());
        $total = count($this->etapas);

        while ((microtime(true) - $inicio) < $teto) {
            // Mensagem ANTES do sono: a primeira volta é o que troca "Consultando..." por "aguardando
            // o ONR", e ela precisa aparecer sem o cliente esperar o primeiro intervalo inteiro.
            //
            // 🔴 SEM contador de segundos no texto. Ele não informa nada que o spinner e o aviso já
            // não digam, e tinha um custo real: o texto mudava a cada volta, então o snapshot mudava
            // de hash e o front repintava — junto com o polling de 5 s, era o que fazia o aviso da
            // origem lenta piscar. Mensagem estável = snapshot estável = tela parada de propósito.
            $this->progresso(
                etapa: $nEtapa, total: $total, label: $lEtapa, status: 'processando',
                progresso: null,
                mensagem: $this->prefixoAlvo()."Aguardando o resultado: {$nomeFonte}",
                fonteNome: $nomeFonte,
                avisoLento: $fonte->mensagemEspera(),
            );

            sleep($intervalo);

            $novo = $provider->reconferir($resp->raw);

            if ($novo === null) {
                break; // sem correlação para reperguntar: nada a ganhar insistindo
            }

            $resp = $novo;

            if ($resp->status !== 'retry') {
                return $resp;
            }
        }

        // Nada protocolado: o dinheiro volta, então o pedido sai da fila junto. Se ele chegou à origem
        // neste último instante, vale o estado real, e não a devolução.
        // 🔴 Pedido só ESPERANDO A VEZ (`na_fila`) não é devolvido: a fila é o desenho, não a falha.
        // Ele vira acompanhamento e a entrega tardia o entrega (ou devolve, vencido o prazo).
        if ($resp->status === 'retry' && ($resp->raw['tocou_origem'] ?? false) !== true
            && ($resp->raw['na_fila'] ?? false) !== true) {
            $resp = $provider->desistir($resp->raw) ?? $resp;

            if ($resp->status !== 'retry') {
                return $resp;
            }
        }

        return $this->degradarParaAcompanhamento($fonte, $resp);
    }

    /**
     * Teto estourado: decide entre entregar depois (pedido pago na origem, ou só esperando a vez
     * na fila da conta) e devolver o dinheiro (nada protocolado e nada mais por vir). A diferença é
     * `tocou_origem` / `na_fila`, que o provider grava no `raw`.
     */
    private function degradarParaAcompanhamento(Fonte $fonte, RespostaProvider $resp): RespostaProvider
    {
        $pago = ($resp->raw['tocou_origem'] ?? false) === true;
        $naFila = ! $pago && ($resp->raw['na_fila'] ?? false) === true;

        if (! $pago && ! $naFila) {
            return $resp; // `retry` = falha estornável; ver ResultadoFonte::ehFalhaEstornavel
        }

        $desde = \Carbon\CarbonImmutable::parse(
            $resp->raw['pago_em'] ?? $resp->raw['criado_em'] ?? now()->toIso8601String(),
        );

        $minutos = $fonte instanceof \App\Services\Consultas\Contracts\FonteEsperaCurta
            ? $fonte->prazoEntregaMinutos()
            : 5;

        \Illuminate\Support\Facades\Log::info('Espera de tela estourada: pedido segue em acompanhamento', [
            'fonte' => $fonte->chave(),
            'lote' => $this->loteId,
            'protocolo' => $resp->raw['protocolo'] ?? null,
            'pedido' => $resp->raw['pedido_id'] ?? null,
            'na_fila' => $naFila,
        ]);

        return new RespostaProvider(
            'sucesso',
            202,
            $resp->raw + [
                '_em_emissao' => true,
                'consultado_em' => $desde->toIso8601String(),
                'previsao_entrega_em' => $desde->addMinutes($minutos)->toIso8601String(),
                // O que o CLIENTE pagou por esta fonte, congelado no bloco. É o valor que a entrega
                // tardia devolve se o ONR não responder — e ele só existe aqui: o lote guarda o
                // total, não o unitário, e recalcular depois pegaria o preço de outro dia.
                'preco_cobrado' => $this->valorEstornavel($fonte->chave(), 0.0),
            ],
            $resp->mensagem,
            // O emolumento JÁ saiu do nosso saldo no portal: a consulta é faturada mesmo sem o
            // resultado em mãos. Marcar `billable: false` aqui apagaria da saúde/consumo um ato
            // que custou dinheiro de verdade. Na fila, ainda não saiu nada.
            billable: $pago,
            price: $pago ? (float) ($resp->raw['valor_orcado'] ?? 0) : 0.0,
        );
    }

    /**
     * Chamada ao provedor com DEDUP intra-lote: requisições idênticas (provider+slug+params)
     * dentro do mesmo lote reutilizam a resposta de SUCESSO já obtida — ex.: CND Federal de N
     * filiais normaliza pro MESMO CNPJ de matriz (N chamadas pagas viram 1). Só sucesso é
     * cacheado (falha transitória de um alvo não contamina o outro); lote novo re-consulta.
     */
    /**
     * A fatia deste job, tolerando payload ANTERIOR à propriedade (11/11/2026): propriedade
     * promovida não ganha o default na desserialização, e ler `$this->fatia` direto num job antigo
     * de `failed_jobs` estouraria no fim do `handle()` — depois de pagar as fontes e sem gravar o
     * estorno.
     */
    private function fatiaDoJob(): ?int
    {
        return $this->fatia ?? null;
    }

    /** Fatia da busca nacional que chega com o lote já FECHADO (concluído ou erro) não roda. */
    private function fatiaDeLoteFechado(): bool
    {
        return $this->fatiaDoJob() !== null && \App\Models\ConsultaLote::query()
            ->whereKey($this->loteId)
            ->whereIn('status', [\App\Models\ConsultaLote::STATUS_CONCLUIDO, \App\Models\ConsultaLote::STATUS_ERRO])
            ->exists();
    }

    private function loteExpirado(): bool
    {
        return \App\Models\ConsultaLote::query()
            ->whereKey($this->loteId)
            ->where('status', \App\Models\ConsultaLote::STATUS_ERRO)
            ->where('error_code', 'lote_expirado')
            ->exists();
    }

    private function loteExpirouSemComecar(): bool
    {
        return $this->loteExpirado()
            && ! \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->exists();
    }

    private function consultarProvider(Fonte $fonte, array $alvo, ConsultaProvider $provider, ThrottleProvider $throttle, ?string $pedidoCib = null): RespostaProvider
    {
        $this->replayDeTentativaAnterior = false;

        $tokenPreconsulta = trim((string) ($this->preconsultas[$fonte->chave()] ?? ''));
        if ($tokenPreconsulta !== '') {
            $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? '')) ?? '';
            $preconsultada = app(\App\Services\Consultas\PreconsultaCpfStore::class)->respostaParaLote(
                $this->userId,
                $tokenPreconsulta,
                $documento,
                $this->tabId,
                $this->loteId,
            );

            // Nunca cair silenciosamente na origem: o usuário já pagou pela resposta do modal.
            // Se o cache sumiu, registramos falha sem nova chamada e sem segundo débito.
            return $preconsultada ?? new RespostaProvider(
                'fatal',
                0,
                [],
                'A resposta usada para preencher o CPF não pôde ser reaproveitada. Nenhuma nova consulta foi cobrada.',
                billable: false,
            );
        }

        $slug = $fonte->slugPara($alvo);
        $params = $fonte->params($alvo);
        if ($pedidoCib !== null) {
            $params['pedido_id'] = $pedidoCib;
        }
        // Mesma intenção de negócio conserva UUID entre entregas duplicadas do job/cache perdido.
        // O documento fica fora do UUID: mudar o alvo no mesmo pedido deve conflitar no RPA.
        if ($fonte instanceof \App\Services\Consultas\Fontes\CndEstadualApiFonte
            || in_array($fonte->provider(), ['sefaz_ap_certidao', 'sefaz_sp_certidao', 'sefaz_pe_regularidade', 'sefaz_pb_certidao', 'sefaz_am_certidao', 'sefaz_ce_certidao', 'sefaz_al_certidao', 'sefaz_sc_certidao', 'sefaz_rr_certidao', 'sefaz_se_certidao', 'sefaz_ro_certidao', 'sefaz_to_certidao', 'sefaz_pi_certidao', 'sefaz_mt_cnd'], true)) {
            $params['pedido_id'] = (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                "oficialdata:estadual:{$this->userId}:{$this->loteId}:{$this->alvoTipo}:{$this->alvoId}:".$fonte->provider(),
            );
        }
        if (in_array($fonte->provider(), ['sefaz_pe_regularidade', 'sefaz_mt_cnd', 'sefaz_pi_certidao', 'sefaz_to_certidao', 'sefaz_ro_certidao', 'sefaz_am_certidao', 'sefaz_ce_certidao', 'sefaz_al_certidao', 'sefaz_sc_certidao', 'sefaz_rr_certidao', 'sefaz_se_certidao'], true)
            || $fonte instanceof \App\Services\Consultas\Fontes\CndEstadualApiFonte && $fonte->provider() === 'sefaz_ms_pndfis') {
            $params['responsavel_api_id'] = (string) $this->userId;
        }
        $chaveDedup = "consulta_dedup:{$this->loteId}:".md5($fonte->provider().'|'.$slug.'|'.json_encode($params));

        $hit = Cache::get($chaveDedup);
        if (is_array($hit)) {
            // Replay numa tentativa 2+ do JOB: a 1ª pode ter morrido DEPOIS de pagar, dentro do
            // arquivamento do comprovante (lote 807: o recibo HTML do SIGEF `612` estoura a memória
            // do dompdf, erro fatal que nenhum catch pega). Refazer a conversão mataria de novo.
            $this->replayDeTentativaAnterior = $this->attempts() > 1;

            // Só SUCESSO é cacheado, então o hit reaproveita a resposta faturada da 1ª chamada:
            // `billable`/`price` viajam junto para o consumo real continuar auditável (e para o hit
            // não parecer uma resposta grátis para a camada de saúde).
            return new RespostaProvider(
                $hit['status'],
                (int) $hit['httpCode'],
                (array) $hit['raw'],
                $hit['mensagem'] ?? null,
                $hit['billable'] ?? null,
                $hit['price'] ?? null,
            );
        }

        if ($fonte instanceof \App\Services\Consultas\Fontes\CndEstadualApiFonte
            && ! app(\App\Services\Api\IntencaoCndEstadual::class)->reservar(
                $params['pedido_id'], (string) $params['documento'], $fonte->provider(),
            )) {
            return new RespostaProvider('retry', 0, [],
                'Esta intenção estadual já foi reservada. Confira o resultado anterior; nenhuma nova emissão foi iniciada.',
                billable: false, price: 0.0, origemRespondeu: false);
        }

        // Orçamento da consulta (Felipe, 24/11/2026: "não pode exceder o que o usuário paga"). Depois
        // da chave de dedup de propósito: o limite muda a cada chamada, e na chave faria a reentrega
        // de um sucesso já pago passar batida pelo cache e pagar de novo.
        $orcamento = in_array($fonte->chave(), \App\Support\Consultas\OrcamentoCustoConsulta::fontes(), true)
            ? \App\Support\Consultas\OrcamentoCustoConsulta::restante(
                \App\Models\ConsultaLote::findOrFail($this->loteId), $fonte->chave(), $this->precosVenda, $this->gastoPorFonte,
            )
            : null;
        if ($orcamento !== null) {
            $buscas = (int) floor($orcamento / max(0.01, (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04)) + 1e-9);
            if ($buscas < 1) {
                \Illuminate\Support\Facades\Log::warning('consulta: fonte barrada pelo orçamento da consulta', [
                    'consulta_lote_id' => $this->loteId, 'fonte' => $fonte->chave(), 'restante' => $orcamento,
                ]);

                return new RespostaProvider('retry', 0, [],
                    'O limite de custo desta consulta foi atingido e este tribunal não foi pesquisado de novo.',
                    billable: false, price: 0.0, origemRespondeu: false);
            }
            $params['max_buscas'] = $buscas;
        }

        $throttle->aguardar($fonte->provider());

        // Quem gasta é ESTA fonte, e o slug não a identifica: as famílias de certidão compartilham
        // endpoint (ver `RegistroCustoProvedor::$fonteChave`). Sem isto, o custo da família inteira
        // era carimbado na primeira competência do registry.
        $ledger = app(\App\Services\Provedores\RegistroCustoProvedor::class);
        $ledger->fonte($fonte->chave());

        try {
            $resp = $provider->consultar($slug, $params);
        } finally {
            $ledger->fonte(null);
        }
        $this->gastoPorFonte[$fonte->chave()] = ($this->gastoPorFonte[$fonte->chave()] ?? 0.0) + (float) ($resp->price ?? 0);

        // A saúde da fonte é observada dentro do próprio provider (`ProviderObservado`, montado
        // pelo `ProviderResolver`), não aqui: só assim as OUTRAS 11 entradas do provedor
        // — monitoramento, vigilância, clearance, certidões de 2 etapas — também são cobertas.
        // Hit de dedup nunca chega lá, que é o correto: replay não é evidência nova.

        // 🔴 `nao_encontrado` também: é resposta TERMINAL e paga (o `612` da InfoSimples), não falha
        // a retentar. Fora do cache, o worker que morria depois dela pagava a mesma chamada a cada
        // tentativa do job — o SIGEF do lote 807 foi faturado 3×, o do lote 756, 9×.
        if (in_array($resp->status, ['sucesso', 'nao_encontrado'], true)) {
            Cache::put($chaveDedup, [
                'status' => $resp->status,
                'httpCode' => $resp->httpCode,
                'raw' => $resp->raw,
                'mensagem' => $resp->mensagem,
                'billable' => $resp->billable,
                'price' => $resp->price,
            ], 21600);
        }

        return $resp;
    }

    /**
     * Auto-retry das fontes que falharam com classe `retry` (transitória): re-tenta cada uma
     * até consultas.retry.auto.max_tentativas vezes, com BACKOFF crescente por tentativa
     * (cooldown × nº da tentativa: 15s na 1ª, 30s na 2ª). A espera é contada desde a falha, então
     * o tempo já gasto nas fontes seguintes abate. Ajusta o estorno: fonte recuperada deixa de
     * ser estornada; re-falha não conta duas vezes.
     *
     * @param  array<int, array{fonte: Fonte, falhouEm: float}>  $retentaveis
     * @param  array<string, array{valor: float, resultado: ResultadoFonte}>  $penduraveis  por REFERÊNCIA:
     *                                                                                      fonte recuperada aqui sai da fila de pendura (senão o cliente receberia
     *                                                                                      e-mail de "resultado disponível" de algo que já chegou na hora)
     * @return int unidades internas do valor a estornar
     */
    private function retentarFontes(
        array $retentaveis,
        array &$penduraveis,
        array $alvo,
        ThrottleProvider $throttle,
        PersistenciaCnpj $persistencia,
        ComprovanteArquivador $comprovanteArquivador,
        float $creditosFalhos,
        int $totalFontes,
        int $totalEtapas,
        array &$fontesFalhas = [],
        array $redeExecucao = [],
    ): float {
        $cooldown = (int) config('consultas.retry.auto.cooldown_segundos', 30);

        // 🔴 O TETO É POR FONTE, e o do laço é só o MAIOR deles — quem decide se cada fonte segue
        // é a própria linha dela em `consultas.retry.auto.por_fonte`. Ler o porquê antes de mexer:
        // `docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md` §"Teto por fonte".
        //
        // Em resumo: subir o teto GLOBAL é quase sempre desperdício. Medido em 30 dias de produção
        // (2026-09-21) — só ~6 falhas esgotaram as 2 tentativas, e a maioria era origem fora do ar,
        // que 30 s depois continua fora. O 3º retry só paga onde a falha é ALEATÓRIA DE JANELA
        // CURTA, e aí paga muito: a 2/3 por tentativa, 2 tentativas entregam ~89% e 3 entregam
        // ~96%. Fonte nova só entra no mapa com a taxa MEDIDA, nunca por precaução.
        $tetoDe = fn (string $chave): int => $this->tetoRetryAuto($chave);
        // Teto de DINHEIRO, além do de tentativas: origem cara (o PJe do TJBA vai a R$ 1,60 por chamada)
        // ganha uma repetição, nunca duas. O gasto é o deste alvo nesta execução, falhas incluídas.
        $tetoGasto = (float) config('consultas.retry.auto.teto_gasto_reais', 0);
        $maxTentativas = $retentaveis === []
            ? 0
            : max(array_map(fn (array $r): int => $tetoDe($r['fonte']->chave()), $retentaveis));

        // O retrato da rede acompanha a repetição. `ativa_em` novo põe a fonte de volta em consulta;
        // `retentar` cobre a espera entre as tentativas. Sem isto a tela dizia "Sem Resposta" com o
        // lote ainda rodando (lote 1711, SIGEF, 01/01/2027).
        $gravarRede = function (array $mudancas) use (&$redeExecucao, $persistencia): void {
            if ($redeExecucao === []) {
                return;
            }
            $redeExecucao = array_replace($redeExecucao, $mudancas);
            $persistencia->gravarRedeExecucao($this->loteId, $this->alvoTipo, $this->alvoId, $redeExecucao);
        };
        $vendidas = fn (array $lista): array => array_map(fn (array $r): string => $this->chaveVendida($r['fonte']->chave()), $lista);
        if ($maxTentativas > 0) {
            $gravarRede(['ativa' => null, 'ativas' => []]);
        }

        for ($t = 1; $t <= $maxTentativas && $retentaveis; $t++) {
            $aindaFalhando = [];
            foreach ($retentaveis as $r) {
                /** @var Fonte $fonte */
                $fonte = $r['fonte'];

                // Já gastou o teto DELA: sai da fila sem consumir a rodada das outras.
                if ($t > $tetoDe($fonte->chave())) {
                    $aindaFalhando[] = $r;

                    continue;
                }
                $gasto = $this->gastoPorFonte[$fonte->chave()] ?? 0.0;
                if ($tetoGasto > 0 && $gasto >= $tetoGasto) {
                    \Illuminate\Support\Facades\Log::warning('consulta: repetição barrada pelo teto de gasto', [
                        'consulta_lote_id' => $this->loteId, 'fonte' => $fonte->chave(), 'gasto' => round($gasto, 2), 'teto' => $tetoGasto,
                    ]);
                    $aindaFalhando[] = $r;

                    continue;
                }

                // Backoff crescente: a espera-alvo cresce com o nº da tentativa (15s, 30s, ...);
                // desconta o tempo já decorrido desde a falha (fontes seguintes já "gastaram" parte).
                $espera = ($cooldown * $t) - (microtime(true) - $r['falhouEm']);
                // Nova tentativa que não cabe no prazo do alvo não começa.
                if ($this->prazo && ($this->prazo->estourou() || $this->prazo->restante() < max($cooldown, $espera))) {
                    $aindaFalhando[] = $r;

                    continue;
                }
                if ($espera > 0) {
                    usleep((int) ($espera * 1_000_000));
                }

                [$nEtapa, $lEtapa] = $this->etapaParaFonte($fonte->chave());
                $nomeFonte = $this->nomeFonte($fonte->chave());
                // % da última fonte do alvo (o maior já emitido) — mantém a barra monotônica.
                $this->progresso(
                    etapa: $nEtapa, total: $totalEtapas, label: $lEtapa, status: 'processando',
                    progresso: $this->pctGlobal(max(0, $totalFontes - 1), $totalFontes),
                    mensagem: $this->prefixoAlvo()."Nova tentativa: {$nomeFonte} ({$t} de {$tetoDe($fonte->chave())})",
                    fonteNome: $nomeFonte, fonteIndice: $totalFontes, fonteTotal: $totalFontes,
                );

                $gravarRede(['ativa' => $this->chaveVendida($fonte->chave()), 'ativa_em' => now()->toIso8601String()]);
                $persistencia->incrementarTentativaFonte($this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave());
                $persistencia->iniciarFonte($this->loteId, $this->alvoTipo, $this->alvoId, $fonte->chave(), $fonte->provider());
                $resultado = $this->consultarFonte(
                    $fonte,
                    $alvo,
                    $throttle,
                    $persistencia,
                    $comprovanteArquivador,
                );

                $chave = $fonte->chave();

                if ($resultado?->status === 'retry') {
                    $aindaFalhando[] = ['fonte' => $fonte, 'falhouEm' => microtime(true)];
                    // Segue pendurável (ou passa a ser, se a 1ª falha tinha sido faturada).
                    if ($resultado->ehPenduravel()) {
                        $penduraveis[$chave] = ['valor' => $this->valorEstornavel($chave, $resultado->custoCreditos), 'resultado' => $resultado];
                    }
                } elseif ($resultado !== null && ! $resultado->ehFalhaEstornavel()) {
                    // Recuperou (sucesso/nao_encontrado/indeterminado/erro_participante): o dado
                    // foi entregue/cobrado. Cancela o que estava reservado — estorno OU pendura,
                    // nunca os dois (a fonte pendurada nunca entrou em $creditosFalhos).
                    if (isset($penduraveis[$chave])) {
                        unset($penduraveis[$chave]);
                    } else {
                        $creditosFalhos = max(0, $creditosFalhos - $this->valorEstornavel($chave, $resultado->custoCreditos));
                        unset($fontesFalhas[$this->chaveVendida($chave)]);
                    }
                } elseif ($resultado !== null && ! $resultado->ehPenduravel() && isset($penduraveis[$chave])) {
                    // retry→fatal permanente/faturado: deixa de ser pendurável e volta ao estorno
                    // imediato — retestar não mudaria a resposta.
                    $creditosFalhos += $penduraveis[$chave]['valor'];
                    $fontesFalhas[$this->chaveVendida($chave)] = true;
                    unset($penduraveis[$chave]);
                }
                // retry→exceção interna (null) mantém o que já estava reservado.
            }
            $retentaveis = $aindaFalhando;
            // Quem já gastou o teto dela encerra aqui; as outras seguem à espera da próxima rodada.
            $gravarRede(['ativa' => null, 'retentar' => $vendidas(array_filter(
                $retentaveis, fn (array $r): bool => $t < $tetoDe($r['fonte']->chave())))]);
        }

        return $creditosFalhos;
    }

    /** Repetições automáticas desta fonte no mesmo alvo: a linha dela em `por_fonte` ou o padrão. */
    private function tetoRetryAuto(string $chave): int
    {
        return max(0, (int) (config('consultas.retry.auto.por_fonte', [])[$chave]
            ?? config('consultas.retry.auto.max_tentativas', 1)));
    }

    /**
     * Materializa as pendências das fontes que sobraram sem resposta por culpa da origem.
     *
     * Best-effort de propósito: falha ao gravar a pendência não pode derrubar a consulta que o
     * cliente já pagou. Quando isso acontece, o valor cai no estorno normal do lote (caminho
     * antigo) — o cliente não recebe o dado, mas também não perde o dinheiro.
     *
     * @param  array<string, array{valor: float, resultado: \App\Services\Consultas\Dto\ResultadoFonte}>  $penduraveis
     * @return float valor que NÃO conseguiu ser pendurado e precisa voltar para o estorno do lote
     */
    private function pendurarFontes(array $penduraveis, array $alvo, array &$fontesFalhas = []): float
    {
        if ($penduraveis === []) {
            return 0.0;
        }

        // 🔴 Busca processual nacional (job com `fatia`) NÃO pendura: falhou, estorna já. A resposta
        // da busca é uma fotografia entregue de uma vez — com pendência o tribunal saía `falhou` +
        // `estornado: true` com o valor RETIDO, e o resultado mudava depois do `200` quando a
        // pendência entregava (amostra #1128, Felipe 11/11/2026: "corrija o tribunal que fica
        // esperando nova tentativa"). Quem quer o tribunal de novo repete a busca.
        // Alvo com prazo, a mesma conduta: quem prometeu resposta em minutos devolve na hora.
        if ($this->fatiaDoJob() !== null || $this->prazo !== null) {
            $valor = 0.0;
            foreach ($penduraveis as $chave => $item) {
                $valor += $item['valor'];
                $fontesFalhas[$this->chaveVendida($chave)] = true;
            }

            return $valor;
        }

        $naoPendurado = 0.0;

        $documento = (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '');
        $servico = app(\App\Services\Consultas\Saude\PendenciaService::class);

        foreach ($penduraveis as $chave => $item) {
            try {
                $servico->pendurar(
                    userId: $this->userId,
                    loteId: $this->loteId,
                    fonte: $chave,
                    alvoTipo: $this->alvoTipo,
                    alvoId: $this->alvoId,
                    alvoDocumento: $documento !== '' ? $documento : null,
                    valorRetido: $item['valor'],
                    codigo: $item['resultado']->codigo,
                    mensagem: $item['resultado']->mensagem,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Falha ao pendurar consulta: valor cai no estorno do lote', [
                    'lote_id' => $this->loteId,
                    'fonte' => $chave,
                    'erro' => $e->getMessage(),
                ]);

                $naoPendurado += $item['valor'];
                $fontesFalhas[$this->chaveVendida($chave)] = true;
            }
        }

        return $naoPendurado;
    }

    /**
     * Pedido de cartório/tribunal já aberto para esta fonte, neste lote e neste alvo. Exceção que
     * estoura DEPOIS do protocolo não estorna aqui: a entrega pode chegar horas depois pelo
     * acompanhamento (`CertidaoPedidoService`), que é quem decide o dinheiro desse pedido.
     */
    private function temPedidoAbertoDaFonte(string $chaveFonte): bool
    {
        return \App\Models\CertidaoPedido::query()
            ->where('consulta_lote_id', $this->loteId)
            ->whereIn('tipo', array_unique([$chaveFonte, $this->chaveVendida($chaveFonte)]))
            ->where($this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id', $this->alvoId)
            ->exists();
    }

    /**
     * Parte paga do KYC que respondeu sem veredito ({@see \App\Services\Api\Kyc\ResultadoKycEmpresa::semResposta()}):
     * devolve o preço dela, como a fonte que falhou. A que já entrou no estorno fica de fora.
     *
     * @param  array<string, true>  $fontesFalhas
     */
    private function estornoKycSemResposta(array &$fontesFalhas): float
    {
        $escopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';
        $dados = (array) (\App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($escopo, $this->alvoId)->first(['resultado_dados'])?->resultado_dados ?? []);

        $valor = 0.0;
        foreach ((array) $this->precosVenda as $chave => $preco) {
            if ((float) $preco <= 0 || isset($fontesFalhas[$chave])
                || ! \App\Services\Api\Kyc\ResultadoKycEmpresa::semResposta($dados, (string) $chave)) {
                continue;
            }
            $valor += (float) $preco;
            $fontesFalhas[$chave] = true;
        }

        return $valor;
    }

    /** @return array{float, array<string, true>} */
    private function estornosNaoAplicaveisPersistidos(array $persistidas, array $chavesDoJob): array
    {
        // Pendência tem dono próprio; planos debitam só o executado. Não reabrir seus valores.
        if ($this->retesteDePendencia || $this->precosVenda === null || $persistidas === []) {
            return [0.0, []];
        }

        $escopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';
        $linha = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($escopo, $this->alvoId)->first(['resultado_dados']);
        $meta = $linha?->resultado_dados['_fontes_meta'] ?? [];
        $pedidas = $this->somenteFontes ?? $chavesDoJob;
        $total = 0.0;
        $fontes = [];
        foreach ($meta as $real => $dados) {
            $vendida = $this->chaveVendida($real);
            if (($dados['status'] ?? null) !== 'nao_aplicavel'
                || ! in_array($real, $persistidas, true)
                || (! in_array($real, $pedidas, true) && ! in_array($vendida, $pedidas, true))
                || isset($fontes[$vendida])) {
                continue;
            }

            $total += $this->valorEstornavel($real, 0.0);
            // Inclusive preço zero: a unidade da franquia também precisa voltar.
            $fontes[$vendida] = true;
        }

        return [$total, $fontes];
    }

    /**
     * Valor a estornar por falha estornável DESTA fonte: no lote avulso é o preço de venda
     * cobrado (precosVenda); no lote de plano é o custo interno da fonte (comportamento original).
     *
     * 🔴 O preço mora na chave VENDIDA, mas depois do `CaminhoDiretoResolver::efetiva()` o laço só
     * conhece a chave da direta (`jucesp_nire_socio_direta`). Sem a volta pelo par, o estorno saía
     * R$ 0 — lotes 754/755 (2026-09-24): cinco falhas da JUCESP, R$ 5,00 retidos em silêncio e a
     * pendência encerrada dizendo que o valor tinha voltado. A chave própria vence a do par: a
     * `tjsp_esaj_*` é direta de outra E vendida na vitrine atual.
     */
    private function valorEstornavel(string $chaveFonte, float $custoInterno): float
    {
        if ($this->precosVenda !== null) {
            return (float) ($this->precosVenda[$this->chaveVendida($chaveFonte)] ?? 0);
        }

        return $custoInterno;
    }

    /**
     * A chave que o cliente COMPROU para a fonte que o laço executou. Mesma regra do preço
     * (`valorEstornavel`): a chave própria vence quando está em `precosVenda`; senão volta pelo par
     * de `CaminhoDiretoResolver::CAMINHOS_DIRETOS` (`certidao_stj_direta` → `certidao_stj`). É por
     * esta chave que o ledger da franquia (`franquia_consumos.fonte_chave`) guarda a cota.
     */
    private function chaveVendida(string $chaveFonte): string
    {
        if ($this->precosVenda !== null && array_key_exists($chaveFonte, $this->precosVenda)) {
            return $chaveFonte;
        }

        $vendida = array_search($chaveFonte, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return $vendida !== false ? $vendida : $chaveFonte;
    }

    private function resolverProvider(string $nome)
    {
        return app(\App\Services\Consultas\ProviderResolver::class)->resolver($nome);
    }

    /** Etapa (numero, label) por chave no array de etapas do plano. */
    private function etapaPorChave(string $chave, string $fallbackLabel): array
    {
        foreach ($this->etapas as $e) {
            if (is_array($e) && ($e['chave'] ?? null) === $chave) {
                return [(int) ($e['numero'] ?? 0), (string) ($e['label'] ?? $fallbackLabel)];
            }
        }

        return [count($this->etapas), $fallbackLabel];
    }

    /**
     * Etapa (numero, label) do GRUPO ao qual a fonte pertence.
     *
     * 🔴 O grupo sai de `MetadadosFonte`, não mais de `config('consultas.fonte_etapa')` direto: a
     * config continua vencendo, mas fonte AUSENTE dela agora responde por si em vez de cair em
     * `cadastrais`. As três fontes e-SAJ estavam nesse buraco desde que nasceram.
     *
     * 🔴 O fallback é o NOME da fonte, nunca a chave. O grupo da fonte pode não estar entre as
     * etapas do lote — acontece quando o lote foi montado antes de a fonte entrar no mapa de
     * etapas, ou com config cache velho no processo que o criou — e aí o `etapa_label` do SSE ia
     * cru para a tela: o badge de progresso exibiu **`certidao_tjsp_criminal`** ao cliente em
     * 2026-08-30. Mesmo defeito do e-mail que imprimia a chave no lugar do rótulo
     * (memory `feedback-nome-fonte-nunca-chave-crua`).
     */
    private function etapaParaFonte(string $chaveFonte): array
    {
        $chaveEtapa = MetadadosFonte::grupo($chaveFonte);

        return $this->etapaPorChave($chaveEtapa, $this->nomeFonte($chaveFonte));
    }

    /** Nome amigável da fonte p/ a mensagem de progresso (config consultas.fonte_nome). */
    private function nomeFonte(string $chaveFonte): string
    {
        return \App\Support\NomeFonte::de($chaveFonte);
    }

    /**
     * % GLOBAL do lote, monotônico: alvos já concluídos + a fração de fontes do alvo atual,
     * normalizado pelo total de alvos. Garante que um lote de N empresas vá de 0 a 100 sem
     * resetar a cada empresa (cada alvo ocupa uma faixa de 1/N).
     */
    private function pctGlobal(int $fonteIndice, int $totalFontes): int
    {
        $base = max(0, $this->alvoIndice - 1);            // alvos concluídos antes deste (0-based)
        $frac = $totalFontes > 0 ? $fonteIndice / $totalFontes : 0;
        $fracao = ($base + $frac) / max(1, $this->totalAlvos);   // 0..1 desta fase

        return (int) round($this->pctBase + $fracao * $this->pctSpan);
    }

    /** Prefixo "Empresa X de N · " na mensagem quando o lote tem mais de um alvo. */
    private function prefixoAlvo(): string
    {
        return $this->totalAlvos > 1 ? "Empresa {$this->alvoIndice} de {$this->totalAlvos} · " : '';
    }

    private ?string $fonteRedeAtual = null;

    private function progresso(
        int $etapa,
        int $total,
        string $label,
        string $status,
        ?int $progresso = null,
        ?string $mensagem = null,
        ?string $fonteNome = null,
        ?int $fonteIndice = null,
        ?int $fonteTotal = null,
        ?string $avisoLento = null,
        ?string $ressalva = null,
    ): void {
        $payload = [
            'tab_id' => $this->tabId,
            'etapa' => $etapa,
            'total_etapas' => $total,
            'etapa_label' => $label,
            'status' => $status,
        ];

        // Campos opcionais consumidos pela UI (consulta-lote-detalhe.js): `progresso` move a barra
        // (resolveProgressPercent), `mensagem` é o feedback textual (resolveProgressMessage) e
        // fonte_nome/indice/total alimentam a checklist por fonte. O SSE encaminha o payload inteiro.
        if ($progresso !== null) {
            $payload['progresso'] = $progresso;
        }
        if ($mensagem !== null) {
            $payload['mensagem'] = $mensagem;
        }
        if ($fonteNome !== null) {
            $payload['fonte_nome'] = $fonteNome;
            $payload['fonte_chave'] = $this->fonteRedeAtual;
            $payload['alvo_tipo'] = $this->alvoTipo;
            $payload['alvo_id'] = $this->alvoId;
        }
        if ($fonteIndice !== null) {
            $payload['fonte_indice'] = $fonteIndice;
        }
        if ($fonteTotal !== null) {
            $payload['fonte_total'] = $fonteTotal;
        }
        // `fonte_lenta` + motivo: só presente enquanto uma origem lenta está sendo consultada. A
        // próxima emissão (fonte rápida) não traz o campo → o aviso some sozinho no front.
        if ($avisoLento !== null) {
            $payload['fonte_lenta'] = true;
            $payload['fonte_aviso_lento'] = $avisoLento;
        }
        // `fonte_ressalva`: o que ESTA certidão não cobre (App\Support\RessalvaDeLeitura), visível
        // enquanto ela está sendo consultada — mesma frase que hoje só aparecia antes de comprar
        // (card da vitrine) e depois (resultado/e-mail). Some sozinho na fonte seguinte, igual ao
        // aviso de origem lenta.
        if ($ressalva !== null) {
            $payload['fonte_ressalva'] = $ressalva;
        }

        Cache::put("progresso:{$this->userId}:{$this->tabId}", $payload, 600);
    }
}
