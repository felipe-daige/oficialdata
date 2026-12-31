<?php

namespace App\Services\Consultas;

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\MonitoramentoConsulta;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Exceptions\CapGratuitoAtingido;
use App\Services\Consultas\Exceptions\PreconsultaCpfInvalida;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\PricingCatalogService;
use App\Services\SaldoService;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Kyc\PrecoKyc;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * O núcleo de DINHEIRO do lote avulso por fontes: orça, debita, cria o lote e despacha o motor.
 *
 * 🔴 Existe para ter UM só lugar onde a consulta à la carte cobra. Nasceu de dentro do
 * `ConsultaController::executarFontes` quando a API pública precisou executar a mesma coisa: a
 * alternativa era um segundo caminho de débito, e dois caminhos de dinheiro divergem — o primeiro
 * a ganhar um estorno novo, um cap novo ou uma regra de preço nova deixa o outro para trás, e o
 * sintoma aparece na fatura do cliente.
 *
 * O que NÃO mora aqui, de propósito: validação de payload, montagem de alvo e forma da resposta.
 * Isso é da porta — tela e API pedem coisas diferentes e devolvem coisas diferentes. O que as duas
 * têm de fazer igual é cobrar.
 *
 * Contrato de execução, na ordem (§1.3 de docs/plataforma/api/padrao-de-implementacao.md):
 * orçar → cap/saldo → DEBITAR → criar o lote → despachar. O débito vem antes do lote porque o
 * lote é o comprovante do que foi cobrado; se o débito falhar, não há o que registrar.
 */
class ExecutarLoteAvulsoService
{
    public function __construct(
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly SaldoService $saldo,
        private readonly PricingCatalogService $pricing,
        private readonly PersistenciaCnpj $persistencia,
        private readonly PreconsultaCpfStore $preconsultasCpf,
        private readonly FranquiaCota $franquia,
    ) {}

    /**
     * @param  Matriz  $matriz  quem já decidiu, por PAR (fonte, alvo), o que roda e o que não
     * @param  array{tab_id: string, cliente_id?: int|null, finalidade_sensivel?: string|null, frequencia_dias?: int|null, modo?: string, rotulo?: string|null, total_confirmado?: float|null}  $opcoes
     * @return array{lote: ConsultaLote, custo_total: float, fontes: list<string>, etapas: array<int, mixed>, preco: array<string, mixed>, alvos: list<array<string, mixed>>, recorrencia: array<string, mixed>|null, precos_por_alvo: array<string, array<string, mixed>>}
     *
     * @throws CapGratuitoAtingido|SaldoInsuficiente|\Throwable
     */
    public function executar(User $user, Matriz $matriz, array $opcoes): array
    {
        if (in_array(\App\Support\Consultas\CndEstadualAdministrativa::CHAVE, $matriz->fontesSelecionadas(), true)) {
            abort_unless(\App\Support\Consultas\CndEstadualAdministrativa::permitida(), 403);
            abort_if(isset($opcoes['frequencia_dias']), 422, 'A CND estadual própria exige execução administrativa manual.');
        }
        if (in_array('serasa', $matriz->fontesSelecionadas(), true) || in_array('serasa', $matriz->fontesAplicaveis(), true)) {
            abort_unless(\App\Support\FonteSensivel::liberada('serasa'), 403);
            if (isset($opcoes['frequencia_dias']) || ! empty($opcoes['kyc']) || ($opcoes['modo'] ?? null) === 'api') {
                throw \Illuminate\Validation\ValidationException::withMessages(['fontes' => 'A Serasa exige seleção avulsa na plataforma.']);
            }
        }
        if (in_array('quod_restritivo_acoes', $matriz->fontesAplicaveis(), true) && empty($opcoes['kyc'])) {
            abort_unless(! empty($opcoes['credito_estudio']) && \App\Support\FonteSensivel::liberada('serasa')
                && ! isset($opcoes['frequencia_dias']) && ($opcoes['modo'] ?? null) !== 'api', 403);
        }

        // A API também trava: cartório ONR pela API disputa a cota desde 2026-10-15.
        // Busca processual nacional (API, 11/11/2026) também trava: a cotação decide se a busca sai
        // pela cota (R$ 0 + 1 unidade), e entre ela e a reserva outro lote não pode levar a unidade.
        if (\App\Support\Planos\EscadaPlanos::ativa($user) || \App\Support\Planos\EscadaPlanos::investigativo($user)
            || ! empty($opcoes['busca_nacional']) || ! empty($opcoes['kyc'])) {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $matriz, $opcoes) {
                $conta = $user->accountOwner()->ownedAccount;
                if ($conta) {
                    \App\Models\Account::whereKey($conta->id)->lockForUpdate()->firstOrFail();
                }

                return $this->executarInterno($user, $matriz, $opcoes);
            });
        }

        return $this->executarInterno($user, $matriz, $opcoes);
    }

    private function executarInterno(User $user, Matriz $matriz, array $opcoes): array
    {
        $alvos = collect($matriz->alvosComFonte());
        $tiposAlvos = $alvos->pluck('tipo_pessoa')->unique()->values()->all();
        $fontesAplicaveis = $matriz->fontesAplicaveis();
        $totalAlvos = $alvos->count();
        $tabId = (string) $opcoes['tab_id'];
        $preconsultas = $this->preconsultasValidas($user, $matriz, $alvos->all(), $tabId);

        // Precificação com kit (desconto aplicado por fonte): o mapa `precos` vira precosVenda —
        // o estorno devolve exatamente o unitário cobrado, com ou sem desconto.
        $preco = $this->catalogo->precificar($fontesAplicaveis, (int) $user->id);

        // SOMA por alvo em vez de `total × N`: fonte de repasse (matrícula de imóvel) custa por
        // CARTÓRIO, e dois alvos do mesmo lote podem apontar para imóveis em municípios diferentes
        // — no limite R$ 9,79 em BH contra R$ 52,18 no Rio. Para fonte de preço fixo o resultado é
        // idêntico (N parcelas iguais), então isto generaliza em vez de abrir caso especial.
        //
        // 🔴 Cada parcela usa as fontes APLICÁVEIS ÀQUELE alvo (`fontesDe`), não a seleção inteira:
        // célula que não roda não pode ser cobrada.
        //
        // Preço de cada alvo UMA vez, sem cota (já com o abatimento da ficha paga no modal): é
        // este mapa que vira o `precosVenda` do job.
        $precosPorAlvo = [];
        $buscaNacional = ! empty($opcoes['busca_nacional']);
        $cotacoesBusca = [];
        // KYC de empresa: preço por CNPJ (`PrecoKyc`, a faixa avança dentro do lote), fora da cota e do
        // volume. Cotado aqui, sob a trava da conta, para dois pedidos não pegarem a mesma faixa. Fonte
        // fora do ar não entra na linha do CNPJ nem é cobrada; as que ficam somam o total do CNPJ.
        $kyc = $opcoes['kyc'] ?? null;
        if ($kyc !== null) {
            $precosKyc = app(PrecoKyc::class)->precificar(
                $user->accountOwner()->ownedAccount,
                $kyc['partes'],
                $alvos->map(fn (array $alvo) => $matriz->fontesDe($alvo))->values()->all(),
            );
        }
        // Os dois têm preço próprio do pedido: não disputam cota célula a célula nem contam volume.
        $precoFechado = $buscaNacional || $kyc !== null;
        foreach ($alvos as $alvo) {
            $chaveAlvo = Matriz::chaveDe($alvo);
            if ($kyc !== null) {
                ['precos' => $porFonte, 'total' => $total] = $precosKyc[count($precosPorAlvo)];
                $precosPorAlvo[$chaveAlvo] = ['precos' => $porFonte, 'total' => $total, 'bruto' => $total,
                    'desconto_reais' => 0.0, 'kit' => null];

                continue;
            }
            if ($buscaNacional) {
                // 🔴 Preço por BUSCA, não por tribunal ({@see \App\Support\Api\PrecoBuscaNacional}):
                // o total rateado vira o `precosVenda` do job, e o estorno por fonte que já existe
                // devolve `total ÷ N` por tribunal que falhar.
                // Complemento (20/11/2026): preço FIXO vindo do controller (a parte dos tribunais que
                // falharam na origem), nunca cota — a busca de origem já gastou a dela.
                $cotacoesBusca[$chaveAlvo] = isset($opcoes['preco_busca'])
                    ? ['coberta' => false, 'total' => (float) $opcoes['preco_busca'], 'motivo' => 'complemento',
                        'precos' => \App\Support\Api\PrecoBuscaNacional::ratear((float) $opcoes['preco_busca'], $matriz->fontesDe($alvo))]
                    : \App\Support\Api\PrecoBuscaNacional::cotar($user, $matriz->fontesDe($alvo));
                $precosPorAlvo[$chaveAlvo] = [
                    'precos' => $cotacoesBusca[$chaveAlvo]['precos'],
                    'total' => $cotacoesBusca[$chaveAlvo]['total'],
                    'bruto' => $cotacoesBusca[$chaveAlvo]['total'],
                    'desconto_reais' => 0.0,
                    'kit' => null,
                ];

                continue;
            }
            $precosPorAlvo[$chaveAlvo] = $this->precificarAlvo(
                $matriz->fontesDe($alvo),
                $user,
                $alvo,
                isset($preconsultas[$chaveAlvo]),
            );
        }

        // Alvo com ao menos uma fonte grátis (R$ 0 na tabela, fora da cota e da ficha já paga no
        // modal) conta 1 nas grátis do dia, mesmo com fonte paga no mesmo lote (24/12/2026). Lido
        // antes da cota, que também zera a célula. O preço fechado do pedido (busca nacional, KYC)
        // rateia um valor pago entre as fontes e não tem fonte grátis.
        $alvosGratis = $precoFechado ? 0 : count(array_filter($precosPorAlvo, self::temFonteGratis(...)));

        // Cota do plano (escada 2026-10), na tela E na API (Felipe, 2026-10-16 — a decisão F7, que
        // deixava a API fora da cota, caiu): toda chamada paga a operação UMA vez, ou gastando 1 da
        // cota (R$ 0; cartório pelo emolumento), ou pela faixa do canal (`FaixaPrecoApi`).
        $semCota = [];
        $alvosPorChave = [];
        foreach ($alvos as $alvo) {
            $alvosPorChave[Matriz::chaveDe($alvo)] = $alvo;
        }
        // A busca nacional não disputa a cota célula a célula: ela é UMA unidade, já decidida na
        // cotação acima e reservada depois de o lote nascer (`reservarBusca`).
        ['precos_por_alvo' => $precosPorAlvo, 'cobertas' => $celulasCobertas, 'cota_onr' => $cotaOnr, 'cota_onr_taxa' => $cotaOnrTaxa] =
            $precoFechado
                ? ['precos_por_alvo' => $precosPorAlvo, 'cobertas' => [], 'cota_onr' => [], 'cota_onr_taxa' => []]
                : $this->aplicarFranquia($user, $precosPorAlvo, $semCota, $alvosPorChave);

        // Desconto por VOLUME no mês (07/12/2026): cada célula paga ganha a posição dela no mês da
        // conta e é repreçada nessa faixa. A posição viaja no alvo do job e vira linha no ledger.
        ['precos_por_alvo' => $precosPorAlvo, 'posicoes' => $posicoesVolume, 'registros' => $registrosVolume] =
            $precoFechado
                ? ['precos_por_alvo' => $precosPorAlvo, 'posicoes' => [], 'registros' => []]
                : $this->aplicarVolume($user, $precosPorAlvo, $celulasCobertas, $alvosPorChave);

        $custoTotal = round(array_sum(array_column($precosPorAlvo, 'total')), 2);

        if (isset($opcoes['total_confirmado']) && (int) round($custoTotal * 100) !== (int) round($opcoes['total_confirmado'] * 100)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'cotacao' => 'O valor mudou. Confira uma nova cotação antes de confirmar.',
            ]);
        }

        // Seleção sem custo (só fontes grátis, como cadastro e participação societária) NÃO passa pelo gate de saldo:
        // `hasEnough($user, 0)` é sempre true. Sem o cap aqui, a consulta cadastral vira ilimitada
        // para quem nunca comprou. Com fonte paga junto, contam só os alvos com fonte grátis, e o
        // lote guarda quantos foram (`ConsultaLote::ALVOS_GRATIS`) para a contagem do dia.
        $gratisNoDia = $custoTotal > 0 ? $alvosGratis
            : ($preconsultas === [] && empty($opcoes['cap_gratuito_verificado']) ? $totalAlvos : 0);
        $gratisDoLoteMisto = 0;
        if ($gratisNoDia > 0) {
            $cap = $this->pricing->gratuitoCapStatus($user, $gratisNoDia);
            if ($cap['bloqueado']) {
                throw new CapGratuitoAtingido($cap);
            }
            $gratisDoLoteMisto = $custoTotal > 0 && ! $cap['ilimitado'] ? $alvosGratis : 0;
        }

        if (! $this->saldo->hasEnough($user, $custoTotal)) {
            throw new SaldoInsuficiente($custoTotal, (float) $this->saldo->getBalance($user));
        }

        // 🔴 O débito é AGREGADO (um valor só), então o crédito de campanha só pode cobrir a parte
        // ORDINÁRIA: a parcela de repasse (emolumento de cartório) exige saldo próprio. Fonte de
        // repasse se descobre pela interface `FontePrecoDinamico`, nunca por lista à mão. A
        // operação não é bloqueada — só deixa de usar a cortesia nessa parcela.
        $custosPorFonte = [];
        foreach ($precosPorAlvo as $precoAlvo) {
            foreach ($precoAlvo['precos'] as $fonteChave => $valor) {
                $custosPorFonte[$fonteChave] = ($custosPorFonte[$fonteChave] ?? 0.0) + (float) $valor;
            }
        }
        $parcelaSemCortesia = \App\Services\Analista\ParcelaSemCortesia::de($fontesAplicaveis, $custosPorFonte);
        if ($parcelaSemCortesia > 0 && ! $this->saldo->saldoProprioSuficiente($user, $custoTotal, $parcelaSemCortesia)) {
            throw new SaldoInsuficiente($custoTotal, (float) $this->saldo->getBalance($user), $this->saldo->motivoSaldoProprio());
        }

        $modo = (string) ($opcoes['modo'] ?? 'avulsa_fontes');
        $frequenciaDias = $opcoes['frequencia_dias'] ?? null;
        $finalidadeSensivel = $opcoes['finalidade_sensivel'] ?? null;

        $lote = null;
        $debitado = false;
        $ciclosMonitoramento = [];
        $tokensVinculados = [];

        try {
            // O lote nasce depois do débito, então o rótulo do extrato é montado aqui, com o que o
            // usuário de fato pediu.
            $debitado = $this->saldo->debitar(
                $user,
                $custoTotal,
                'consulta_lote',
                $opcoes['rotulo'] ?? ('Consulta à la carte · '.$totalAlvos.' alvo(s) · '.count($fontesAplicaveis).' fonte(s)'),
                parcelaSemCortesia: $parcelaSemCortesia,
            );

            if ($debitado === false) {
                throw new \RuntimeException('Falha ao debitar o saldo.');
            }

            $lote = ConsultaLote::create([
                'user_id' => $user->id,
                'cliente_id' => $opcoes['cliente_id'] ?? null,
                'plano_id' => null,
                // O que o lote de fato EXECUTA, não o que foi marcado na vitrine. Guardar aqui uma
                // fonte que não rodou em alvo nenhum faria a tela de resultado cobrá-la
                // eternamente como pendente.
                'fontes_selecionadas' => $fontesAplicaveis,
                'status' => ConsultaLote::STATUS_PROCESSANDO,
                'total_participantes' => $totalAlvos,
                'creditos_cobrados' => $custoTotal,
                'tab_id' => $tabId,
                'resultado_resumo' => $kyc !== null
                    ? array_filter(['api_slug' => $opcoes['api_slug'] ?? null]) + [
                        // Só CNPJ que levou o pacote inteiro conta no volume do mês (`PrecoKyc`).
                        'kyc' => ['partes' => $kyc['partes'], 'pacotes' => count(array_filter(array_column($precosKyc, 'pacote')))],
                        // Lido pelo job (`PrazoDoAlvo`), por isso nasce com o lote, antes do dispatch.
                        'prazo_segundos' => (int) config('api.kyc_empresa.prazo_segundos'),
                    ]
                    : (isset($opcoes['api_slug'])
                    // Marca de QUAL API criou o lote (busca nacional, 11/11/2026): o lote multi-fonte
                    // não se deixa deduzir pela fonte, e o acompanhamento, o consumo e o webhook
                    // leem esta chave antes da dedução. Ver `App\Support\Api\ApiDoLote`.
                    ? array_filter([
                        'api_slug' => (string) $opcoes['api_slug'],
                        'busca_nacional' => $buscaNacional ? [
                            // Chave do reaproveitamento de 24 h (`ReaproveitamentoBuscaNacional`).
                            'documento' => (string) ($alvos->first()['documento'] ?? ''),
                            'fontes' => $fontesAplicaveis,
                            'precos' => array_merge(...array_values(array_column($precosPorAlvo, 'precos'))),
                            'cota_registro_id' => null,
                            'fatias' => count((array) ($opcoes['fatias'] ?? [])) ?: 1,
                            // Quais fontes cada fatia roda: o fechamento estorna o tribunal de fatia
                            // que não liquidou (cadeia morta) mesmo com erro já gravado.
                            'composicao_fatias' => array_values(array_map('array_values', (array) ($opcoes['fatias'] ?? []))),
                        ] + array_filter([
                            // Complemento: busca de origem e o que dela já entregou (a projeção lê de lá).
                            'complementa' => $opcoes['complementa'] ?? null,
                            // Sequência por conta: de quem espera a vez e quantas há na frente.
                            'aguarda_lote' => $opcoes['aguarda_lote'] ?? null,
                            'posicao_fila' => ($opcoes['posicao_fila'] ?? 0) ?: null,
                            'herdadas' => isset($opcoes['herdadas']) ? array_values((array) $opcoes['herdadas']) : null,
                        ], fn ($v) => $v !== null) : null,
                    ], fn ($v) => $v !== null)
                    : (isset($opcoes['cnd_multiuf']) ? ['cnd_multiuf' => $opcoes['cnd_multiuf']]
                    : (! empty($opcoes['telefone_direto']) ? ['telefone_direto' => true] : null))),
                // QUEM criou este lote. Até 2026-08-31 o `$modo` só ia para o log, e o fechamento
                // não tinha como saber se devia chamar o webhook do cliente — a mesma fonte é
                // vendida na tela, então inferir pela fonte faria o ERP dele reagir a um clique
                // que uma pessoa deu no navegador.
                // Na tela, o código da TELA que pediu (`TelaOrigemConsulta`) — só a trilha lê.
                'origem' => $modo === 'api' ? ConsultaLote::ORIGEM_API : ($opcoes['origem'] ?? null),
                // Trilha de auditoria LGPD: só preenche quando a seleção tem fonte sensível.
                'sensivel_finalidade' => $finalidadeSensivel,
                'sensivel_base_legal' => $finalidadeSensivel !== null ? config('advocacia.sensivel.base_legal') : null,
                'sensivel_declarado_em' => $finalidadeSensivel !== null ? now() : null,
            ]);

            // O débito saiu ÓRFÃO (o lote é o comprovante e nasce depois): amarrar aqui é o que
            // deixa a trilha do admin dizer QUAL membro da equipe pediu, e o que faz o estorno
            // herdar o ator e devolver cota a quem gastou.
            $this->saldo->vincularOrigem($debitado, $lote);

            if ($gratisDoLoteMisto > 0) {
                $lote->forceFill(['resultado_resumo' => ['gratis_no_dia' => $gratisDoLoteMisto] + (array) $lote->resultado_resumo])->save();
            }

            // A trava da conta cobre preço e reserva nas duas categorias: outro lote não pode
            // levar a última unidade entre a cotação gratuita e a gravação do consumo.
            $this->franquia->reservar($user, $lote->id, $celulasCobertas);

            // Volume do mês: uma linha por célula paga, com a chave do alvo e a fonte VENDIDA, para o
            // estorno por fonte que já existe (`FecharLoteService`) marcar a linha junto.
            foreach ($registrosVolume as $registro) {
                app(\App\Services\Consultas\VolumeMensal::class)
                    ->registrar($user, $registro['eixo'], $registro['fonte'], $registro['alvo'], (int) $lote->id);
            }

            // Busca nacional coberta pela cota: UMA linha, de 1 unidade. Se a unidade sumiu sob a
            // trava (não deveria: a cotação rodou na mesma transação), aborta — o `catch` abaixo
            // estorna e marca o lote em erro. Nunca busca a R$ 0 sem unidade gravada.
            foreach ($cotacoesBusca as $chaveAlvo => $cotacao) {
                if (! $cotacao['coberta']) {
                    continue;
                }
                $registro = $this->franquia->reservarBusca($user, (string) $chaveAlvo, (int) $lote->id);
                if ($registro === null) {
                    throw new \RuntimeException('A cota da busca processual acabou durante o aceite.');
                }
                $resumo = (array) $lote->resultado_resumo;
                $resumo['busca_nacional']['cota_registro_id'] = $registro;
                $lote->forceFill(['resultado_resumo' => $resumo])->save();
            }

            // A ficha comprada no modal passa a pertencer a ESTE lote antes do dispatch. Falhar
            // aqui aborta e estorna o débito novo; nunca seguimos cobrando a fonte outra vez.
            foreach ($preconsultas as $chaveAlvo => $token) {
                $alvoPreconsultado = $alvos->first(fn (array $alvo) => Matriz::chaveDe($alvo) === $chaveAlvo);
                if (! is_array($alvoPreconsultado) || ! $this->preconsultasCpf->vincular(
                    $user,
                    $token,
                    (string) ($alvoPreconsultado['documento'] ?? ''),
                    $tabId,
                    (int) $lote->id,
                )) {
                    throw new PreconsultaCpfInvalida(
                        'A consulta usada para preencher este CPF expirou ou já foi utilizada. Revise o alvo antes de executar.',
                    );
                }
                $tokensVinculados[$chaveAlvo] = $token;
            }

            // Só os participantes que sobraram na matriz: anexar quem não executa nada faria o
            // lote listar alvos que nunca foram consultados.
            $participantesDoLote = $alvos->where('tipo', 'participante')->pluck('id')->all();
            if (! empty($participantesDoLote)) {
                $lote->participantes()->attach($participantesDoLote);
            }

            // Trilha do que NÃO roda, gravada AGORA e não pelo job: a exclusão é decisão da
            // COMPRA, não da execução. Enquanto morava no job, um worker parado deixava o lote
            // parcial sem nenhum registro do motivo.
            foreach ($matriz->exclusoesPorAlvo() as $chaveAlvo => $exclusoes) {
                [$tipoAlvo, $idAlvo] = array_pad(explode(':', (string) $chaveAlvo, 2), 2, null);
                if ($idAlvo === null) {
                    continue;
                }
                $this->persistencia->gravarFontesExcluidas($lote->id, $tipoAlvo, (int) $idAlvo, $exclusoes);
            }

            Log::info('Consulta avulsa por fontes: lote criado', [
                'consulta_lote_id' => $lote->id,
                'user_id' => $user->id,
                'modo' => $modo,
                'fontes' => $fontesAplicaveis,
                'fontes_marcadas' => $matriz->fontesSelecionadas(),
                'alvos_sem_fonte' => count($matriz->alvosSemFonte()),
                'kit' => $preco['kit']['nome'] ?? null,
                'total_alvos' => $totalAlvos,
                'creditos_cobrados' => $custoTotal,
            ]);

            // Atributos e etapas saem da UNIÃO das fontes aplicáveis, e são iguais para todo job:
            // etapa idêntica em todos é requisito do strip do SSE — `total_etapas` diferente entre
            // alvos faria a régua de progresso mudar de tamanho no meio do lote.
            $consultasIncluidas = [];
            foreach ($tiposAlvos as $tipoPessoa) {
                $consultasIncluidas = array_merge(
                    $consultasIncluidas,
                    $this->catalogo->atributosDe($fontesAplicaveis, $tipoPessoa),
                );
            }
            $consultasIncluidas = array_values(array_unique($consultasIncluidas));
            $tipoEtapas = in_array('PJ', $tiposAlvos, true) ? 'PJ' : 'PF';
            $etapas = $this->catalogo->etapasDe($fontesAplicaveis, $tipoEtapas);

            // `precosVenda` é POR ALVO, não do lote: é o unitário que o estorno devolve, e com
            // fonte de repasse dois alvos podem ter sido cobrados por valores diferentes.
            // `somenteFontes` é a linha da matriz deste alvo — sem ele, o job cairia de volta na
            // união e cobraria fonte que este alvo não paga.
            $jobs = $alvos->values()->map(function (array $alvo, int $i) use (
                $lote,
                $user,
                $tabId,
                $consultasIncluidas,
                $etapas,
                $totalAlvos,
                $matriz,
                $preconsultas,
                $precosPorAlvo,
                $cotaOnr,
                $cotaOnrTaxa,
                $posicoesVolume,
                $modo,
            ) {
                $chaveAlvo = Matriz::chaveDe($alvo);
                $token = $preconsultas[$chaveAlvo] ?? null;
                $precos = $precosPorAlvo[$chaveAlvo]['precos'];
                unset($alvo['_preconsulta_token']);
                // Cartório coberto pela cota: o preço congelado no pedido (estorno) tem de ser o
                // emolumento debitado, não o preço com taxa (`PrecoOnr::condicao`).
                if (($cotaOnr[$chaveAlvo] ?? []) !== []) {
                    $alvo['_cota_onr'] = $cotaOnr[$chaveAlvo];
                    $alvo['_cota_onr_taxa'] = $cotaOnrTaxa[$chaveAlvo] ?? [];
                }
                // Posição de volume congelada: o job e a conferência assíncrona repreçam na mesma faixa.
                if (($posicoesVolume[$chaveAlvo] ?? []) !== []) {
                    $alvo['_posicao_volume'] = $posicoesVolume[$chaveAlvo];
                }

                return new ProcessarConsultaJob(
                    loteId: $lote->id,
                    alvoTipo: $alvo['tipo'],
                    alvoId: $alvo['id'],
                    userId: $user->id,
                    tabId: $tabId,
                    consultasIncluidas: $consultasIncluidas,
                    alvo: $alvo,
                    etapas: $etapas,
                    alvoIndice: $i + 1,
                    totalAlvos: $totalAlvos,
                    somenteFontes: $this->catalogo->fontesExecutaveisPara(
                        $matriz->fontesDe($alvo),
                        (string) ($alvo['tipo_pessoa'] ?? 'PJ'),
                        modoApi: $modo === 'api',
                    ),
                    precosVenda: $precos,
                    preconsultas: $token !== null ? ['investigativa_cpf' => $token] : null,
                    atorEstadualAdminId: in_array(\App\Support\Consultas\CndEstadualAdministrativa::CHAVE, $matriz->fontesDe($alvo), true)
                        ? \App\Support\Consultas\CndEstadualAdministrativa::ator()?->id : null,
                    atorSerasaId: in_array('serasa', $matriz->fontesDe($alvo), true)
                        ? \App\Support\FonteSensivel::ator()?->id : null,
                );
            })->all();

            // Busca nacional: cada alvo vira uma CADEIA de jobs, um por fatia (sistema). Cadeia, não
            // paralelo — `PersistenciaCnpj::gravar` regrava a linha do alvo sem trava. Cada job tem o
            // próprio teto de tempo e a própria chave de estorno (`fatia`). Ver `FatiasBuscaNacional`.
            if (! empty($opcoes['fatias'])) {
                $jobs = array_map(function (ProcessarConsultaJob $job) use ($opcoes) {
                    $cadeia = [];
                    foreach (array_values((array) $opcoes['fatias']) as $i => $fatia) {
                        $somente = array_values(array_intersect((array) $job->somenteFontes, (array) $fatia));
                        if ($somente === []) {
                            continue;
                        }
                        $parte = clone $job;
                        $parte->somenteFontes = $somente;
                        $parte->precosVenda = array_intersect_key((array) $job->precosVenda, array_flip($somente));
                        $parte->fatia = $i;
                        // A fatia vale pela janela da busca (`retryUntil`), então o teto de erros é este.
                        $parte->maxExceptions = 3;
                        $parte->aguardaLote = isset($opcoes['aguarda_lote']) ? (int) $opcoes['aguarda_lote'] : null;
                        $parte->posicaoFila = (int) ($opcoes['posicao_fila'] ?? 0);
                        $cadeia[] = $parte;
                    }

                    return $cadeia;
                }, $jobs);
            }

            // Contratação da repetição. Roda DEPOIS de o lote existir (o ciclo 1 aponta para ele) e
            // ANTES do dispatch (o `then()` precisa saber quais ciclos finalizar). Congela, por
            // alvo, a linha da matriz DAQUELE alvo — o que já não se aplica a este CNPJ não passa
            // a se aplicar por estar no carrinho de outro.
            $recorrencia = null;
            if ($frequenciaDias !== null) {
                $recorrencia = app(\App\Actions\Monitoramento\ContratarRecorrencia::class)->execute(
                    $user,
                    (int) $lote->id,
                    $alvos->map(fn (array $alvo) => [
                        'tipo' => (string) $alvo['tipo'],
                        'id' => (int) $alvo['id'],
                        'tipo_pessoa' => (string) ($alvo['tipo_pessoa'] ?? 'PJ'),
                        'fontes' => $matriz->fontesDe($alvo),
                        'nome' => (string) ($alvo['razao_social'] ?? $alvo['nome'] ?? $alvo['documento'] ?? ''),
                    ])->all(),
                    $frequenciaDias,
                    // A MESMA declaração que autorizou a consulta de hoje autoriza a repetição —
                    // ela viaja para a assinatura e volta em cada ciclo. Sem ela, as fontes
                    // sensíveis continuam fora da repetição (e a resposta as nomeia).
                    $finalidadeSensivel,
                );
            }

            $ciclosMonitoramento = $recorrencia['ciclos'] ?? [];

            // API acima do teto da conta (`api.em_voo`, 07/12/2026): aceita, cobrada e NA ESPERA. O job
            // só roda quando a conta tiver vez (`VagaApiConta::tomar`), sem devolver erro ao cliente.
            if ($modo === 'api' && is_int($opcoes['espera_vaga_api'] ?? null)) {
                app(\App\Services\Api\VagaApiConta::class)->marcarEspera($lote, $opcoes['espera_vaga_api']);
                foreach ($jobs as $job) {
                    if ($job instanceof ProcessarConsultaJob) {
                        $job->esperaVagaApi = true;
                        $job->posicaoEsperaApi = $opcoes['espera_vaga_api'];
                        // Esperar a vez não é tentativa; exceção de verdade segue com teto.
                        $job->maxExceptions = 3;
                    }
                }
            }

            $batch = Bus::batch($jobs)
                ->name("consulta-avulsa-{$lote->id}")
                ->then(function () use ($lote, $ciclosMonitoramento) {
                    app(FecharLoteService::class)
                        ->fechar($lote->id, resumo: ['engine' => 'laravel', 'modo' => 'avulsa_fontes']);

                    // O mesmo lote fecha a consulta e o ciclo 1 da assinatura: é ele que dá ao
                    // ciclo 2 a base de comparação do diff.
                    foreach ($ciclosMonitoramento as $cicloId) {
                        app(\App\Actions\Monitoramento\FinalizarCicloMonitoramento::class)->execute($cicloId);
                    }
                });

            // 🔴 Lote da API na fila PRÓPRIA (`worker-api` no compose), nunca na `default` da tela:
            // um integrador com 300 alvos não pode passar na frente de quem clicou. Ver `api.fila`.
            if ($modo === 'api') {
                $batch->onQueue((string) ($opcoes['fila'] ?? config('api.fila', 'api')));
            }

            // Busca nacional: um elo da cadeia que falha de vez CANCELA o batch e o `then()` nunca
            // dispara — o integrador faria polling de `202` até a janela do lote vencer, com nada
            // rodando. Fecha na hora; o fechamento devolve o que não rodou (`FechamentoBuscaNacional`).
            if ($buscaNacional) {
                $batch->catch(function () use ($lote) {
                    app(FecharLoteService::class)
                        ->fechar($lote->id, resumo: ['engine' => 'laravel', 'modo' => 'busca_nacional', 'origem' => 'cadeia_falhou']);
                });
            }

            $batch->dispatch();

            return [
                'lote' => $lote,
                'custo_total' => $custoTotal,
                'fontes' => $fontesAplicaveis,
                'etapas' => $etapas,
                'preco' => $preco,
                'alvos' => $alvos->values()->all(),
                'recorrencia' => $recorrencia,
                'precos_por_alvo' => $precosPorAlvo,
            ];
        } catch (\Throwable $e) {
            Log::error('Consulta avulsa por fontes: exceção ao executar', [
                'user_id' => $user->id,
                'consulta_lote_id' => $lote?->id,
                'error' => $e->getMessage(),
            ]);

            $lote?->update([
                'status' => ConsultaLote::STATUS_ERRO,
                'error_code' => 'INTERNAL_ERROR',
                'error_message' => $e->getMessage(),
            ]);

            // 🔴 O estorno é a razão de o try envolver TUDO a partir do débito: o dinheiro já saiu,
            // e uma exceção depois dele sem devolução é cobrança sem consulta.
            if ($debitado && $custoTotal > 0) {
                $this->saldo->add(
                    $user,
                    $custoTotal,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($custoTotal, 2, ',', '.').', falha ao iniciar a consulta avulsa'
                        .($lote !== null ? " (lote #{$lote->id})" : ''),
                    source: $lote,
                );
            }

            // A cota reservada volta junto com o dinheiro: lote que não nasceu não consome franquia.
            if ($lote !== null) {
                FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)
                    ->whereNull('estornado_em')
                    ->update(['estornado_em' => now()]);
            }

            // O ciclo 1 aponta para um lote que não vai rodar: sem isto ele ficaria `pendente` para
            // sempre, e o diff do ciclo 2 procuraria a base de comparação num lote sem resultado.
            foreach ($ciclosMonitoramento as $cicloId) {
                MonitoramentoConsulta::find($cicloId)
                    ?->marcarErro('lote_falhou', 'O lote que seria o primeiro ciclo falhou ao iniciar.');
            }

            if ($lote !== null) {
                foreach ($tokensVinculados as $chaveAlvo => $token) {
                    $this->preconsultasCpf->liberar($user, $token, (int) $lote->id);
                }
            }

            throw $e;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $alvos
     * @return array<string, string> token por `tipo:id`
     */
    private function preconsultasValidas(User $user, Matriz $matriz, array $alvos, string $tabId): array
    {
        $validas = [];

        foreach ($alvos as $alvo) {
            if (! in_array('investigativa_cpf', $matriz->fontesDe($alvo), true)) {
                continue;
            }

            $token = trim((string) ($alvo['_preconsulta_token'] ?? ''));
            if ($token === '') {
                continue;
            }

            if ($this->preconsultasCpf->obter(
                $user,
                $token,
                (string) ($alvo['documento'] ?? ''),
                $tabId,
            ) === null) {
                throw new PreconsultaCpfInvalida(
                    'A consulta usada para preencher este CPF expirou ou já foi utilizada. Revise o alvo antes de executar.',
                );
            }

            $validas[Matriz::chaveDe($alvo)] = $token;
        }

        return $validas;
    }

    /**
     * A cota do plano sobre preços já calculados por alvo — UM lugar, usado pelo débito (aqui) e
     * pelo orçamento da tela (`ConsultaController::calcularCustoFontes`), para o número mostrado
     * ser o número debitado. Só LÊ a cota (`alocar`); quem grava é o `reservar` do débito.
     *
     * Só célula que CUSTA disputa a cota — fonte grátis (`cadastro`) e CPF já pago na pré-consulta
     * sairiam a R$ 0 de todo jeito, e cobri-las queimaria franquia sem poupar nada ao cliente.
     * Ordem = alvos × fontes, determinística.
     *
     * @param  array<string, array<string, mixed>>  $precosPorAlvo  chave do alvo => `precificar()`
     * @param  list<string>  $semCota  chaves de alvo que não disputam a cota (canal API, F7)
     * @return array{precos_por_alvo: array<string, array<string, mixed>>, cobertas: list<array{alvo: string, fonte: string}>, cota_onr: array<string, list<string>>, cota_onr_taxa: array<string, array<string, float>>}
     */
    public function aplicarFranquia(User $user, array $precosPorAlvo, array $semCota = [], array $alvos = []): array
    {
        $celulas = [];
        foreach ($precosPorAlvo as $chaveAlvo => $precoAlvo) {
            $foraDaCota = in_array((string) $chaveAlvo, $semCota, true);
            foreach ($precoAlvo['precos'] as $fonte => $valor) {
                $onr = in_array((string) $fonte, \App\Support\Consultas\PrecoOnr::FONTES, true);
                // Cartório ONR (2026-10-15) disputa a cota também pela API (exceção ao F7), mas só
                // com o alvo em mãos: coberto ele sai pelo EMOLUMENTO, não a R$ 0, e sem alvo não
                // há como cotá-lo — zerar a célula daria o dinheiro do cartório de graça.
                if (($onr && ! isset($alvos[$chaveAlvo])) || ($foraDaCota && ! $onr)) {
                    continue;
                }
                // A prévia investigativa usa localização apenas na tela. A API da escada
                // continua usando o eixo de cartório quando o plano tem essa cota.
                if (($alvos[$chaveAlvo]['canal'] ?? null) === MargemOnrResolver::CANAL_API
                    && in_array($fonte, (array) config('planos.cartorio_na_localizacao', []), true)
                    && EscadaPlanos::investigativo($user)) {
                    continue;
                }
                if ((float) $valor > 0) {
                    $celulas[] = ['alvo' => (string) $chaveAlvo, 'fonte' => (string) $fonte];
                }
            }
        }

        $cobertas = $celulas === [] ? [] : $this->franquia->alocar($user, $celulas);

        // Planos com uso justo recusam localizações acima do teto diário, inclusive a prévia.
        if ($this->localizacaoForaDoDia($user, $celulas, $cobertas)) {
            throw new \App\Services\Consultas\Exceptions\UsoJustoAtingido(
                (int) app(\App\Services\Entitlements\EntitlementService::class)->localizacaoTetoDia($user)
            );
        }

        // Taxa do cartório dentro da cota, pelo degrau do plano (2026-10-27): calculada uma vez por
        // fonte e congelada no alvo do job, para o estorno devolver o que foi debitado.
        $taxasCota = [];
        foreach ($celulas as $c) {
            if (($cobertas[$c['alvo'].'|'.$c['fonte']] ?? false) && in_array($c['fonte'], \App\Support\Consultas\PrecoOnr::FONTES, true)) {
                $taxasCota[$c['fonte']] ??= (float) (\App\Support\Consultas\PrecoOnr::taxaNaCota($c['fonte'], $user) ?? 0.0);
            }
        }

        foreach ($precosPorAlvo as $chaveAlvo => $precoAlvo) {
            $precosPorAlvo[$chaveAlvo] = $this->aplicarCota($user, $precoAlvo, (string) $chaveAlvo, $cobertas, $alvos[$chaveAlvo] ?? [], $taxasCota);
        }

        $cobertasLista = array_values(array_filter($celulas, fn ($c) => $cobertas[$c['alvo'].'|'.$c['fonte']] ?? false));
        // Fontes ONR que a cota cobriu, por alvo: o débito põe isto no alvo do job (`_cota_onr`).
        $cotaOnr = [];
        $cotaOnrTaxa = [];
        foreach ($cobertasLista as $c) {
            if (in_array($c['fonte'], \App\Support\Consultas\PrecoOnr::FONTES, true)) {
                $cotaOnr[$c['alvo']][] = $c['fonte'];
                $cotaOnrTaxa[$c['alvo']][$c['fonte']] = $taxasCota[$c['fonte']] ?? 0.0;
            }
        }

        return [
            'precos_por_alvo' => $precosPorAlvo,
            'cobertas' => $cobertasLista,
            'cota_onr' => $cotaOnr,
            'cota_onr_taxa' => $cotaOnrTaxa,
        ];
    }

    /**
     * Posição de volume de cada célula paga (Felipe, 07/12/2026): cartório (tela e API) no contador
     * `volume_cartorio`, demais consultas da API no `volume_api`. As posições seguem a ordem das
     * células a partir do próximo número livre da conta, então um lote que atravessa a divisa cobra
     * cada célula na sua faixa. Célula coberta pela cota e de preço zero não ocupa posição.
     *
     * @param  array<string, array<string, mixed>>  $precosPorAlvo
     * @param  list<array{alvo: string, fonte: string}>  $cobertas
     * @param  array<string, array<string, mixed>>  $alvos
     * @return array{precos_por_alvo: array<string, array<string, mixed>>, posicoes: array<string, array<string, int>>, registros: list<array{alvo: string, fonte: string, eixo: string}>}
     */
    public function aplicarVolume(User $user, array $precosPorAlvo, array $cobertas, array $alvos): array
    {
        $coberta = [];
        foreach ($cobertas as $c) {
            $coberta[$c['alvo'].'|'.$c['fonte']] = true;
        }
        $volume = app(\App\Services\Consultas\VolumeMensal::class);
        $proxima = [];
        $posicoes = [];
        $registros = [];

        foreach ($precosPorAlvo as $chaveAlvo => $precoAlvo) {
            $alvo = $alvos[$chaveAlvo] ?? [];
            $mudou = false;
            foreach ($precoAlvo['precos'] as $fonte => $valor) {
                $fonte = (string) $fonte;
                if ((float) $valor <= 0 || isset($coberta[$chaveAlvo.'|'.$fonte])) {
                    continue;
                }
                $eixo = $this->eixoDeVolume($fonte, $alvo);
                if ($eixo === null) {
                    continue;
                }
                $proxima[$eixo] ??= $volume->proximaPosicao($user, $eixo);
                $posicao = $proxima[$eixo]++;
                $posicoes[$chaveAlvo][$fonte] = $posicao;
                $registros[] = ['alvo' => (string) $chaveAlvo, 'fonte' => $fonte, 'eixo' => $eixo];

                $repreco = $this->catalogo->precificar([$fonte], (int) $user->id, ['_posicao_volume' => [$fonte => $posicao]] + $alvo);
                if (isset($repreco['precos'][$fonte])) {
                    $precoAlvo['precos'][$fonte] = round((float) $repreco['precos'][$fonte], 2);
                    if (isset($precoAlvo['condicoes'][$fonte], $repreco['condicoes'][$fonte])) {
                        $precoAlvo['condicoes'][$fonte] = $repreco['condicoes'][$fonte];
                    }
                    $mudou = true;
                }
            }
            if ($mudou) {
                $precoAlvo['total'] = round(array_sum($precoAlvo['precos']), 2);
                $precosPorAlvo[$chaveAlvo] = $precoAlvo;
            }
        }

        return ['precos_por_alvo' => $precosPorAlvo, 'posicoes' => $posicoes, 'registros' => $registros];
    }

    /** Contador de volume da célula, ou `null` quando ela fica fora das faixas. */
    private function eixoDeVolume(string $fonte, array $alvo): ?string
    {
        if (in_array($fonte, \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA, true)) {
            return \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO;
        }

        return ($alvo['canal'] ?? null) === \App\Support\Consultas\MargemOnrResolver::CANAL_API
            && $this->catalogo->publicadaNaApi($fonte)
            && \App\Support\Api\FaixaPrecoApi::contaNoVolume($fonte)
                ? \App\Support\Consultas\EixoFranquia::VOLUME_API
                : null;
    }

    /**
     * Verifica se alguma localização ultrapassa o teto diário de um plano com uso justo.
     *
     * @param  list<array{alvo:string,fonte:string}>  $celulas
     * @param  array<string, bool>  $cobertas
     */
    private function localizacaoForaDoDia(User $user, array $celulas, array $cobertas): bool
    {
        if (! app(\App\Services\Entitlements\EntitlementService::class)->localizacaoIlimitada($user)) {
            return false;
        }
        foreach ($celulas as $c) {
            if (EixoFranquia::de($c['fonte'], investigativo: true) === EixoFranquia::LOCALIZACAO
                && ! ($cobertas[$c['alvo'].'|'.$c['fonte']] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Célula coberta pela cota sai a R$ 0 — e vai assim ao `precosVenda` do job, então o estorno
     * em R$ dela devolve 0 (a cota volta pelo ledger `franquia_consumos`). Roda DEPOIS do
     * abatimento da pré-consulta, que por isso guarda o valor real.
     *
     * @param  array<string, mixed>  $preco  saída de `precificarAlvo()`
     * @param  array<string, bool>  $cobertas  `"{alvo}|{fonte}" => coberta` (`FranquiaCota::alocar`)
     * @param  array<string, float>  $taxasCota  taxa do cartório na cota, por fonte ONR
     * @return array<string, mixed>
     */
    private function aplicarCota(User $user, array $preco, string $chaveAlvo, array $cobertas, array $alvo = [], array $taxasCota = []): array
    {
        $mudou = false;
        foreach (array_keys($preco['precos']) as $fonte) {
            if ($cobertas[$chaveAlvo.'|'.$fonte] ?? false) {
                // Cartório coberto paga o emolumento (dinheiro de terceiro) + a taxa do degrau, nunca R$ 0.
                $onr = in_array((string) $fonte, \App\Support\Consultas\PrecoOnr::FONTES, true);
                $condicao = null;
                $marca = ['_cota_onr' => [(string) $fonte], '_cota_onr_taxa' => [(string) $fonte => $taxasCota[$fonte] ?? 0.0]];
                $preco['precos'][$fonte] = $onr
                    ? round($this->catalogo->precoDe((string) $fonte, $marca + $alvo, (int) $user->id, $condicao), 2)
                    : 0.0;
                if (isset($preco['condicoes'][$fonte])) {
                    $preco['condicoes'][$fonte] = $onr ? $condicao : [
                        'motivo' => 'coberto_pela_cota',
                        'piso_minimo_aplicado' => false,
                    ];
                }
                $mudou = true;
            }
        }

        if ($mudou) {
            $preco['total'] = round(array_sum($preco['precos']), 2);
        }

        return $preco;
    }

    /**
     * Alvo que conta 1 nas grátis do dia: tem fonte a R$ 0 na tabela, fora a ficha de CPF já paga
     * no modal. A cotação da etapa 3 usa a mesma regra para avisar o limite antes do envio.
     *
     * @param  array<string, mixed>  $preco  saída de `precificarAlvo()`, antes da cota
     */
    public static function temFonteGratis(array $preco): bool
    {
        foreach ($preco['precos'] as $fonte => $valor) {
            if ((float) $valor <= 0 && ! ($fonte === 'investigativa_cpf' && (float) ($preco['abatimento_preconsulta_reais'] ?? 0) > 0)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $fontes */
    private function precificarAlvo(array $fontes, User $user, array $alvo, bool $reaproveitarCpf): array
    {
        $preco = $this->catalogo->precificar($fontes, (int) $user->id, $alvo);
        if (! $reaproveitarCpf || ! array_key_exists('investigativa_cpf', $preco['precos'])) {
            return $preco;
        }

        $preco['abatimento_preconsulta_reais'] = (float) $preco['precos']['investigativa_cpf'];
        $preco['precos']['investigativa_cpf'] = 0.0;
        $preco['total'] = round(array_sum($preco['precos']), 2);
        $preco['desconto_reais'] = round((float) $preco['bruto'] - (float) $preco['total'], 2);

        return $preco;
    }
}
