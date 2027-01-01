<?php

namespace App\Services\Consultas;

use App\Jobs\ProcessarConsultaJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\SaldoService;
use App\Support\EscopoConsulta;
use App\Support\Uf;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

/**
 * Reconsulta de fontes com falha transitória (classe `retry`, ex. código 600 da InfoSimples).
 *
 * A fonte que falhou já foi estornada no fechamento do lote (ver ResultadoFonte::ehFalhaEstornavel),
 * então a reconsulta cobra com desconto. Retry é ilimitado. Elegíveis: `retry` e
 * `erro_participante` — `fatal`/`interno` não.
 *
 * **Duas unidades de cobrança, uma por formato de lote** (`ConsultaLote::ehAvulsoPorFontes`):
 *  - **à la carte (fontes/kits)**: preço POR FONTE com erro = o unitário efetivamente cobrado
 *    daquela fonte no lote (`CatalogoFontesAvulsas::precificar`, já com o desconto do kit) ×
 *    desconto de retry. Reconsultar 1 de 6 fontes custa 1/6, não o carrinho inteiro. Este lote
 *    não tem `plano_id`, então a regra antiga precificava R$ 0,00 — era o bug que manteve o
 *    botão desligado para todo o vertical advocacia.
 *  - **plano (legado, ainda usado pelo monitoramento)**: preço do PLANO × desconto, por CNPJ
 *    afetado. Mantido intacto de propósito.
 *
 * Fonte PENDURADA (`ConsultaPendencia` aguardando) nunca é elegível: o valor dela já está retido
 * e o sistema retesta sozinho — oferecer o botão seria cobrar 2× pelo mesmo dado.
 *
 * Settlement (FecharRetryService): re-falha total da classe `retry` = estorno → líquido zero
 * (o provedor não fatura instabilidade). Re-falha `erro_participante` MANTÉM a cobrança: a fonte
 * oficial respondeu recusando os dados e a InfoSimples fatura essa resposta (`billable: true`).
 * No lote à la carte o estorno é POR FONTE (mesma granularidade da cobrança).
 */
class RetryConsultaService
{
    /** @var array<int, array<string, float>> Memo do mapa fonte→preço de venda por lote. */
    private array $precosVendaMemo = [];

    public function __construct(
        private FonteRegistry $registry,
        private PersistenciaCnpj $persistencia,
        private SaldoService $credits,
    ) {}

    /**
     * Varre os resultados do lote e separa as fontes em falha entre elegíveis (retry) e
     * inelegíveis (fatal / interno / pendurada), com o preço já calculado — por FONTE no lote à
     * la carte, por CNPJ (plano × desconto) no lote de plano.
     *
     * @return array{
     *   elegiveis: array<int, array<string, mixed>>,
     *   inelegiveis: array<int, array<string, mixed>>,
     *   motivos: array<string, array<string, mixed>>,
     *   alvos: array<int, array<string, mixed>>,
     *   persistentes: array<int, array<string, mixed>>,
     *   suporte: ?array{contexto:string, mensagem:string},
     *   por_fonte: bool,
     *   desconto_pct_efetivo: int,
     *   total_preco_creditos: float
     * }
     */
    public function pendentesRetry(ConsultaLote $lote): array
    {
        $elegiveis = [];
        $inelegiveis = [];
        $motivos = [];
        $porFonte = $lote->ehAvulsoPorFontes();
        $penduradas = $this->fontesPenduradas($lote);

        // KYC de empresa tem preço fechado por CNPJ (`PrecoKyc`): repetir fonte a fonte cobraria o preço
        // de catálogo. O que falhou já voltou ao saldo; repete-se o KYC pela tela dele.
        $rows = isset($lote->resultado_resumo['kyc']) ? collect() : ConsultaResultado::where('consulta_lote_id', $lote->id)
            ->with(['participante', 'cliente'])
            ->get();

        foreach ($rows as $row) {
            $dados = (array) $row->resultado_dados;
            $erros = $this->persistencia->normalizarFontesErro($dados['_fontes_erro'] ?? []);
            if (! $erros) {
                continue;
            }

            [$alvoTipo, $alvoId, $cnpj, $razao] = $this->alvoDe($row);
            $contextoAlvo = (array) ($dados['_alvo_contexto'] ?? []);
            // Preço POR ALVO: fonte `FontePrecoDinamico` (emolumento de cartório) custa diferente
            // por município/UF do alvo. Sem passar o contexto, `precoDe` cai no `precoReferencia()`,
            // que é um PISO — a reconsulta cobraria menos do que a consulta e o valor retido numa
            // pendura sairia abaixo do que o cliente pagou.
            $precosAlvo = $porFonte
                ? $this->precosVendaDoAlvo($lote, $alvoTipo, $alvoId, $contextoAlvo)
                : [];

            foreach ($erros as $chave => $e) {
                if ($chave === 'serasa') {
                    continue;
                }
                $fonte = $this->registry->get($chave);

                // `custoCreditos()` de uma `FontePrecoDinamico` é o TETO de catálogo, não o preço
                // deste alvo: na `registradores_matricula` ele vale R$ 60,00 de propósito, acima do
                // emolumento típico, enquanto o lote #354 cobrou os R$ 43,00 cotados no cartório de
                // Dourados. O card de reconsulta exibia o teto — número que nunca foi debitado de
                // ninguém. `$precosAlvo` já traz o cotado por município/UF; o teto fica de reserva
                // para o lote de plano, onde não há preço por fonte.
                $custo = \App\Support\Consultas\ConsumoPlano::valor((int) $lote->user_id, (float) ($precosAlvo[$chave] ?? ($fonte?->custoCreditos() ?? 0)));

                $base = [
                    'alvo_tipo' => $alvoTipo,
                    'alvo_id' => $alvoId,
                    'cnpj' => $cnpj,
                    'razao' => $razao,
                    'fonte' => $chave,
                    'titulo' => $this->titulo($chave),
                    'codigo' => $e['codigo'],
                    'tentativas' => (int) $e['tentativas'],
                    'custo_creditos' => $custo,
                ];

                // Retry ILIMITADO: falhas `retry` (instabilidade) e `erro_participante` (fonte
                // recusou os dados do CNPJ, ex. 620) seguem elegíveis independente de quantas
                // vezes já foram reconsultadas — o botão coexiste com o "Comunicar com o suporte".
                // Só `fatal` (problema da NOSSA conta/infra no provedor) e `interno` ficam fora.
                // ... e a própria FONTE pode vetar: quando ela declara (`FonteComDiagnostico`) que
                // repetir ESTE código NELA falha idêntico, oferecer o botão é vender ao cliente
                // uma segunda cobrança com resultado conhecido.
                $vetadaPelaFonte = $this->overrideBloqueiaReconsulta($chave, (int) $e['codigo']);

                // Pendurada = valor JÁ retido e reteste automático em curso (docs/plataforma/camada-consultas/saude-fontes.md).
                // Cobrar a reconsulta aqui é cobrar 2× pelo mesmo dado — até 2026-08-11 a tela só
                // AVISAVA (banner de penduradas) e mantinha o botão ativo ao lado.
                $pendurada = isset($penduradas[$alvoTipo.':'.$alvoId.':'.$chave]);

                // Origem fora do ar (pausa por env ou breaker): `get()` devolve a fonte de
                // propósito (o follow-up de 2 etapas precisa dela), mas `fontesDe()` a exclui da
                // execução. Sem espelhar isso aqui, a reconsulta COBRA e o job pula a fonte —
                // e num `erro_participante` a marca antiga sobrevive intacta, o settlement lê
                // "entregue" e a cobrança fica de pé sem uma única chamada ao provedor.
                $foraDoAr = $this->registry->indisponivel($chave)
                    || \App\Support\Consultas\ProtestosNoAcordo::fechada($chave, (int) $lote->user_id);

                // Entrada extra que a fonte exige (`advocacia.requisitos_alvo`: matrícula do
                // imóvel, SQL, CAR, ano…) e que NÃO está no contexto persistido do alvo. A
                // reconsulta não tem tela de formulário: a fonte cairia em `nao_aplicavel`, sem
                // chamada ao provedor, depois de já ter sido cobrada.
                $semEntrada = $this->faltaEntradaObrigatoria($chave, $contextoAlvo);

                // Fonte cuja REPETIÇÃO gasta dinheiro na ORIGEM (emolumento de cartório em
                // `registradores/matric/pedido`) não pode ser reofertada às cegas: repetir
                // protocola um SEGUNDO ato e paga o emolumento de novo, sem estorno possível.
                //
                // `ProcessarConsultaJob` já tira essas fontes do reteste AUTOMÁTICO (`retestavel`
                // → `ResultadoFonte::ehPenduravel()` false). Este é o caminho MANUAL, e ele precisa
                // da mesma trava — mais ainda depois daquela mudança: sem pendência aberta, a fonte
                // deixa de cair no filtro `$pendurada` acima e passaria a aparecer no botão.
                // O `605` é o caso perigoso: volta `billable: false` (parece reteste seguro) mas só
                // diz que a resposta não chegou, não que o cartório deixou de processar.
                // Recuperar exige reconciliar em `registradores/matric/lista` antes — decisão
                // humana informada, não um clique em "Reconsultar".
                $naoIdempotente = $fonte instanceof \App\Services\Consultas\Contracts\FonteNaoIdempotente;

                $elegivel = $e['origem'] === 'integracao'
                    && in_array($e['status'], ['retry', 'erro_participante'], true)
                    && $fonte !== null
                    && ! $vetadaPelaFonte
                    && ! $pendurada
                    && ! $foraDoAr
                    && ! $semEntrada
                    && ! $naoIdempotente;

                if ($elegivel) {
                    // À la carte cobra o unitário REAL da fonte (com kit) × desconto; no lote de
                    // plano o preço da fonte é informativo — quem manda é o preço do plano/CNPJ.
                    $base['preco_cheio_creditos'] = (float) ($precosAlvo[$chave] ?? 0.0);
                    $base['preco_creditos'] = $porFonte
                        ? $this->aplicarDesconto($base['preco_cheio_creditos'])
                        : $this->precoPorFonte($custo);
                    $info = $this->motivoDe((int) $e['codigo'], $chave);
                    $base['motivo'] = $info['motivo'];
                    $motivos[$info['motivo']] ??= array_diff_key($info, ['motivo' => null]);
                    $elegiveis[] = $base;
                } else {
                    $base['motivo'] = match (true) {
                        $pendurada => 'pendurada',
                        // Antes de `sem_entrada`: o motivo do DINHEIRO é o que o usuário precisa
                        // ler primeiro. (Até 2026-08-21 as duas condições coincidiam na
                        // `registradores_matricula`, porque os `imovel_*` não iam para o contexto;
                        // agora vão — `PersistenciaCnpj::gravarContextoAlvo` —, e a ordem segue
                        // valendo por si.)
                        $naoIdempotente => 'nao_idempotente',
                        $semEntrada => 'sem_entrada',
                        $vetadaPelaFonte => 'reconsulta_inutil',
                        $e['status'] === 'fatal' => 'fatal',
                        $e['origem'] === 'interno' => 'interno',
                        default => 'indisponivel',
                    };
                    // Texto da própria fonte: precisa dizer que o dinheiro voltou e que ninguém
                    // ficou com um pedido pela metade — senão o cliente refaz por fora, que é
                    // exatamente o que a trava existe para evitar.
                    //
                    // `reconciliado` é o veredito que o job gravou em `_fontes_erro` depois de
                    // perguntar à origem (`FonteReconciliavelPorLista`). Com ele, o texto deixa de
                    // ser "pode ter sido pedido, não repetimos" e passa a ser "conferimos, nada foi
                    // cobrado". Sem ele — origem muda, sem credencial, casamento ambíguo — fica o
                    // texto antigo: mesma ação, sem prometer o que ninguém verificou.
                    if ($naoIdempotente) {
                        $conferido = ($e['reconciliado'] ?? false) === true
                            && $fonte instanceof \App\Services\Consultas\Contracts\FonteReconciliavelPorLista;

                        $base['motivo_detalhe'] = match (true) {
                            $conferido => (string) $fonte->motivoNadaProtocolado(),
                            method_exists($fonte, 'motivoSemReteste') => (string) $fonte->motivoSemReteste(),
                            default => '',
                        };
                    }
                    $inelegiveis[] = $base;
                }
            }
        }

        // Cobrança da reconsulta:
        //  - lote de plano: preço do PLANO com desconto, por CNPJ afetado (≥1 fonte elegível);
        //  - lote à la carte: SOMA das fontes elegíveis daquele CNPJ (cada uma no seu unitário).
        // Nos dois casos o backend reconsulta só as fontes que falharam.
        $precoPlano = $this->precoPlanoRetry($lote);
        $alvos = [];
        foreach ($elegiveis as $e) {
            $k = $e['alvo_tipo'].':'.$e['alvo_id'];
            $alvos[$k] ??= [
                'alvo_tipo' => $e['alvo_tipo'],
                'alvo_id' => $e['alvo_id'],
                'cnpj' => $e['cnpj'],
                'razao' => $e['razao'],
                'fontes' => [],
                // Mapa chave→preço: vira o envelope de cobrança do settlement por fonte.
                'precos_por_fonte' => [],
                // Mesma informação em forma de lista, para a tela renderizar título + preço sem
                // depender de zipar dois arrays por índice.
                'fontes_detalhe' => [],
                'preco_creditos' => $porFonte ? 0.0 : $precoPlano,
            ];
            $alvos[$k]['fontes'][] = $e['titulo'];
            if ($porFonte) {
                $alvos[$k]['precos_por_fonte'][$e['fonte']] = (float) $e['preco_creditos'];
                $alvos[$k]['fontes_detalhe'][] = [
                    'chave' => $e['fonte'],
                    'titulo' => $e['titulo'],
                    'preco_creditos' => (float) $e['preco_creditos'],
                ];
                $alvos[$k]['preco_creditos'] = round(
                    $alvos[$k]['preco_creditos'] + (float) $e['preco_creditos'],
                    2
                );
            }
        }
        $alvos = array_values($alvos);

        // Desconto efetivo exibido = preço real cobrado vs preço cheio. Pode diferir do desconto
        // nominal (config) porque o arredondamento é pra CIMA no centavo. No lote à la carte a
        // base cheia é a soma dos unitários das fontes elegíveis (com kit), não o carrinho todo.
        $descontoEfetivoPct = $porFonte
            ? $this->descontoEfetivoAvulso($elegiveis)
            : $this->descontoEfetivoPlano($lote, $precoPlano);

        // Suporte: fontes JÁ reconsultadas ≥1× e que ainda falham (tentativas≥1) → oferece
        // "Comunicar com o suporte" COEXISTINDO com o Reconsultar (que segue disponível, ilimitado).
        $persistentes = array_values(array_filter(
            array_merge($elegiveis, $inelegiveis),
            fn ($x) => ($x['tentativas'] ?? 0) >= 1,
        ));
        // 🔴 Fonte NÃO IDEMPOTENTE nunca acumula tentativa: o sistema não retenta (protocolaria
        // outro ato pago) e a UI não oferece o botão. Sem esta linha, `tentativas` fica em 0 para
        // sempre e o cliente nunca vê o caminho do suporte — justamente onde ele MAIS precisa,
        // porque é o único caso sem nenhum auto-serviço. Foi o beco do lote #354: falhou, estornou,
        // e a tela não tinha um só caminho adiante.
        $semAutoServico = array_values(array_filter(
            $inelegiveis,
            fn ($x) => ($x['motivo'] ?? null) === 'nao_idempotente',
        ));

        $persistentes = array_merge($persistentes, array_udiff(
            $semAutoServico,
            $persistentes,
            fn ($a, $b) => strcmp($a['fonte'].$a['alvo_id'], $b['fonte'].$b['alvo_id']),
        ));

        $suporte = null;
        if ($persistentes) {
            $fontes = array_values(array_unique(array_map(fn ($i) => $i['titulo'], $persistentes)));
            $codigos = array_values(array_unique(array_filter(array_map(fn ($i) => (string) $i['codigo'], $persistentes))));
            $cnpjsAfetados = count(array_unique(array_map(fn ($i) => $i['alvo_tipo'].':'.$i['alvo_id'], $persistentes)));
            $suporte = [
                'contexto' => \Illuminate\Support\Str::limit("Lote #{$lote->id} · ".implode(', ', $fontes).' · '.$cnpjsAfetados.' CNPJ(s)', 120, ''),
                // "após a reconsulta" seria falso para a fonte não-idempotente, que nunca foi
                // reconsultada — o texto que o cliente manda ao suporte não pode descrever um passo
                // que ele não deu.
                'mensagem' => \Illuminate\Support\Str::limit(
                    ($semAutoServico !== [] && count($persistentes) === count($semAutoServico)
                        ? 'Fonte(s) que falharam e não podem ser repetidas automaticamente (código InfoSimples '
                        : 'Fonte(s) sem resultado após a reconsulta (código InfoSimples ')
                    .implode('/', $codigos).'): '.implode(', ', $fontes)
                    .'. Os CNPJs continuam sem certidão. Podem verificar?', 500, ''),
            ];
        }

        return [
            'elegiveis' => $elegiveis,
            'inelegiveis' => $inelegiveis,
            'motivos' => $motivos,
            'alvos' => $alvos,
            'persistentes' => $persistentes,
            'suporte' => $suporte,
            'por_fonte' => $porFonte,
            'desconto_pct_efetivo' => $descontoEfetivoPct,
            'total_preco_creditos' => round(array_sum(array_column($alvos, 'preco_creditos')), 2),
        ];
    }

    /**
     * Chaves "{tipo}:{id}:{fonte}" das consultas deste lote que estão PENDURADAS — valor retido,
     * reteste automático em curso (docs/plataforma/camada-consultas/saude-fontes.md). Elas continuam em `_fontes_erro`
     * (a marca de erro é gravada antes de pendurar), então sem este filtro apareceriam no botão.
     *
     * @return array<string, true>
     */
    private function fontesPenduradas(ConsultaLote $lote): array
    {
        return \App\Models\ConsultaPendencia::where('referencia_id', $lote->id)
            ->where('user_id', $lote->user_id)
            ->aguardando()
            ->get(['alvo_tipo', 'alvo_id', 'fonte'])
            ->mapWithKeys(fn ($p) => [$p->alvo_tipo.':'.$p->alvo_id.':'.$p->fonte => true])
            ->all();
    }

    /**
     * A fonte exige entrada extra (`advocacia.requisitos_alvo`) que o contexto persistido do alvo
     * não tem? A reconsulta reusa o alvo gravado no lote — não abre formulário —, então sem o
     * campo a fonte cai em `nao_aplicavel` sem chamar o provedor, depois de cobrada.
     *
     * @param  array<string, mixed>  $contexto  `_alvo_contexto` do resultado deste alvo
     */
    private function faltaEntradaObrigatoria(string $chave, array $contexto): bool
    {
        foreach ((array) config("advocacia.requisitos_alvo.{$chave}", []) as $campo) {
            if (blank($contexto[$campo] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mapa fonte→preço de venda do lote à la carte PARA UM ALVO, memoizado por (lote, alvo).
     *
     * Duas escolhas deliberadas:
     *  · passa a SELEÇÃO INTEIRA do lote (`fontes_selecionadas`) — `kitPara` só casa um kit quando
     *    a seleção bate exata, então pedir o preço de um subconjunto perderia o desconto e a
     *    reconsulta sairia mais cara que a consulta original;
     *  · passa o CONTEXTO DO ALVO — fonte `FontePrecoDinamico` (emolumento de cartório) tem preço
     *    por município/UF; sem ele `precoDe` devolve o `precoReferencia()`, que é só um piso.
     * Fonte fora da seleção (o `cadastro` grátis é auto-injetado) custa 0.
     *
     * @param  array<string, mixed>  $contextoAlvo
     * @return array<string, float>
     */
    private function precosVendaDoAlvo(ConsultaLote $lote, string $alvoTipo, int $alvoId, array $contextoAlvo): array
    {
        $memo = $lote->id.':'.$alvoTipo.':'.$alvoId;
        $fontes = (array) $lote->fontes_selecionadas;
        $fontes = array_values(array_filter(
            $fontes,
            fn ($chave) => ! \App\Support\Consultas\ProtestosNoAcordo::fechada((string) $chave, (int) $lote->user_id),
        ));

        return $this->precosVendaMemo[$memo] ??= $this->espelharCaminhosDiretos(
            app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)
                ->precificar($fontes, (int) $lote->user_id, $contextoAlvo)['precos'],
        );
    }

    /**
     * O catálogo precifica o que foi VENDIDO (`fontes_selecionadas`); `_fontes_erro` guarda o que
     * ROdou. Quando o `CaminhoDiretoResolver` troca o caminho, as duas chaves divergem — e sem
     * espelhar o preço a reconsulta cai no `?? 0.0` e sai **de graça**.
     *
     * 🔴 Medido no lote 571 (2026-09-04): a `cnd_federal` foi vendida a R$ 0,40, o robô executou
     * como `cnd_federal_direta`, e o card de reconsulta anunciava R$ 0,00. Não sangrava caixa de
     * provedor (o robô é nosso), mas cada clique gasta minutos de RPA contra a Receita e mostra ao
     * cliente um preço que não é o do produto. O defeito é antigo; só ficou visível quando a fonte
     * voltou a entrar em `_fontes_erro` e o botão reapareceu.
     *
     * Espelha, nunca sobrescreve: se o catálogo já precificou a chave direta, ela manda.
     *
     * @param  array<string, float>  $precos
     * @return array<string, float>
     */
    private function espelharCaminhosDiretos(array $precos): array
    {
        foreach (CaminhoDiretoResolver::CAMINHOS_DIRETOS as $vendida => $direta) {
            if (isset($precos[$vendida]) && ! isset($precos[$direta])) {
                $precos[$direta] = $precos[$vendida];
            }
        }

        return $precos;
    }

    /**
     * Desconto efetivo do lote à la carte: cobrado vs cheio, sobre as MESMAS fontes elegíveis.
     * Lê o cheio de cada linha (`preco_cheio_creditos`) porque o preço é por alvo — recomputar um
     * mapa único aqui voltaria a achatar as fontes de preço dinâmico no piso.
     *
     * @param  array<int, array<string, mixed>>  $elegiveis
     */
    private function descontoEfetivoAvulso(array $elegiveis): int
    {
        $cheio = 0.0;
        $cobrado = 0.0;
        foreach ($elegiveis as $e) {
            $cheio += (float) ($e['preco_cheio_creditos'] ?? 0.0);
            $cobrado += (float) $e['preco_creditos'];
        }

        return $cheio > 0
            ? (int) round((1 - $cobrado / $cheio) * 100)
            : (int) config('consultas.retry.desconto_pct', 50);
    }

    private function descontoEfetivoPlano(ConsultaLote $lote, float $precoPlano): int
    {
        $custoPlano = (float) ($lote->plano?->custo_creditos ?? 0);

        return $custoPlano > 0
            ? (int) round((1 - $precoPlano / $custoPlano) * 100)
            : (int) config('consultas.retry.desconto_pct', 50);
    }

    /**
     * @param  array<int, array{custo_creditos?: float}>  $elegiveis
     * @return array{creditos:float, reais:float}
     */
    public function precificar(array $elegiveis): array
    {
        $creditos = 0.0;
        foreach ($elegiveis as $e) {
            $creditos += $this->precoPorFonte((float) ($e['custo_creditos'] ?? 0));
        }

        return ['creditos' => $creditos, 'reais' => round($creditos, 2)];
    }

    /**
     * Cobra e re-despacha a reconsulta SÓ das fontes que falharam de cada CNPJ — soma das fontes
     * elegíveis (à la carte) ou plano × desconto por CNPJ (lote de plano). Backend-autoritativo:
     * não recebe seleção do front — recalcula os CNPJs/fontes elegíveis. O settlement (estorno do
     * que não for entregue) é feito pelo FecharRetryService no `finally` do batch.
     *
     * @return array{creditos:float}
     */
    public function executar(ConsultaLote $lote): array
    {
        abort_unless(
            ConsultaLote::normalizeStatus($lote->status) === ConsultaLote::STATUS_FINALIZADO,
            422,
            'Lote ainda em processamento.'
        );

        $pend = $this->pendentesRetry($lote);
        abort_if(empty($pend['alvos']), 422, 'Nenhum CNPJ elegível para reconsulta.');

        $custoTotal = (float) $pend['total_preco_creditos'];
        abort_unless($this->credits->hasEnough($lote->user, $custoTotal), 402, 'Saldo insuficiente para a reconsulta.');

        // 🔴 A reconsulta re-cobra exatamente as fontes que falharam, e entre elas há fonte de
        // REPASSE (certidão de óbito, cartório PJ, ambientais): emolumento, dinheiro nosso que sai
        // para um terceiro e não volta. Crédito de campanha não pode pagá-lo — é o primeiro
        // anti-objetivo do analista de uso. A operação não é bloqueada: só deixa de usar a cortesia
        // nessa parcela. Lote de plano não traz `precos_por_fonte` e só usa fonte ordinária, então
        // a parcela fica 0 por construção.
        $custosPorFonte = [];
        foreach ($pend['alvos'] as $alvo) {
            foreach (($alvo['precos_por_fonte'] ?? []) as $fonteChave => $valor) {
                $custosPorFonte[$fonteChave] = ($custosPorFonte[$fonteChave] ?? 0.0) + (float) $valor;
            }
        }
        $parcelaSemCortesia = \App\Services\Analista\ParcelaSemCortesia::de(array_keys($custosPorFonte), $custosPorFonte);
        abort_if(
            $parcelaSemCortesia > 0 && ! $this->credits->saldoProprioSuficiente($lote->user, $custoTotal, $parcelaSemCortesia),
            402,
            $this->credits->motivoSaldoProprio()
        );

        $this->credits->debitar($lote->user, $custoTotal, 'consulta_retry', "Reconsulta lote #{$lote->id}", $lote, parcelaSemCortesia: $parcelaSemCortesia);

        // Tela de processamento: vira o lote p/ `processando` com tab_id novo (strip limpo). A view
        // já renderiza o card de progresso + SSE a partir do status; os jobs escrevem em
        // progresso:{user}:{tab}. SÓ após validações + deduct (senão o lote ficaria preso sem job).
        // Tudo daqui até o dispatch num try: se o batch não for despachado (falha de fila/DB), o
        // `finally` nunca registra → reverte o flip e estorna o débito p/ o lote não ficar preso.
        try {
            $lote->tab_id = (string) \Illuminate\Support\Str::uuid();
            $lote->status = ConsultaLote::STATUS_PROCESSANDO;
            $lote->save();

            // Fontes elegíveis (chaves) por alvo.
            $fontesPorAlvo = [];
            foreach ($pend['elegiveis'] as $e) {
                $fontesPorAlvo[$e['alvo_tipo'].':'.$e['alvo_id']][] = $e['fonte'];
            }

            $jobs = [];
            $alvosFontes = [];
            $totalAlvos = count($pend['alvos']);
            foreach (array_values($pend['alvos']) as $i => $alvo) {
                $tipo = $alvo['alvo_tipo'];
                $id = (int) $alvo['alvo_id'];
                $fontes = $fontesPorAlvo[$tipo.':'.$id] ?? [];
                foreach ($fontes as $f) {
                    $this->persistencia->incrementarTentativaFonte($lote->id, $tipo, $id, $f);
                    $alvosFontes[] = ['alvo_tipo' => $tipo, 'alvo_id' => $id, 'fonte' => $f];
                }
                // Envelope de cobrança consumido pelo FecharRetryService. Duas formas, e a forma
                // É o contrato do estorno: escalar (lote de plano) = tudo-ou-nada por CNPJ; mapa
                // fonte→valor (à la carte) = estorna fonte a fonte, na mesma granularidade em que
                // cobrou — senão uma fonte que voltasse blindaria a cobrança das que re-falharam.
                Cache::put(
                    "consulta_retry_charge:{$lote->id}:{$tipo}:{$id}",
                    empty($alvo['precos_por_fonte'])
                        ? (float) $alvo['preco_creditos']
                        : ['fontes' => $alvo['precos_por_fonte']],
                    86400
                );
                // Índice/total REAIS: com 1/1 hardcodado, o 2º CNPJ repostava 0% depois do 100%
                // do 1º (a barra da UI não tem clamp anti-retrocesso).
                // `precosVenda` = exatamente o que foi cobrado agora (com desconto), para o valor
                // retido numa eventual pendura bater com o débito. Ver montarJob.
                $jobs[] = $this->montarJob(
                    $lote, $tipo, $id, $fontes, $i + 1, $totalAlvos,
                    $alvo['precos_por_fonte'] ?: null,
                );
            }

            // `finally` (não `then`): roda no sucesso E na falha → o lote nunca fica preso em
            // `processando` e o settlement (estorno se zero-sucesso) sempre acontece.
            $batch = Bus::batch($jobs)
                ->name("consulta-retry-{$lote->id}")
                ->finally(fn () => app(FecharRetryService::class)->fechar($lote->id, $alvosFontes));
            if (($fila = $lote->filaParceiro()) !== null) {
                $batch->onQueue($fila);
            }
            $batch->dispatch();
        } catch (\Throwable $e) {
            // Nenhum job foi enfileirado → estorna o débito e restaura o terminal (não fica preso).
            $this->credits->add(
                $lote->user,
                $custoTotal,
                type: 'consulta_retry_refund',
                description: "Estorno: falha ao despachar reconsulta do lote #{$lote->id}",
                source: $lote,
            );
            $lote->status = ConsultaLote::STATUS_CONCLUIDO;
            $lote->save();

            throw $e;
        }

        return ['creditos' => $custoTotal];
    }

    /**
     * Monta o job de reconsulta escopado a `$fontes`.
     *
     * PÚBLICO porque o reteste automático das pendências (docs/plataforma/camada-consultas/saude-fontes.md) precisa do
     * MESMO envelope: `consultasIncluidas`/`etapas` derivados do plano ou do catálogo (sem eles
     * `FonteRegistry::fontesDe([])` devolve vazio e o job não roda fonte nenhuma) e o alvo com
     * `matriz_filial`/`municipio` de `resolverAlvo`. Duplicar isso num handler paralelo foi
     * exatamente o defeito pego na revisão da F4.
     */
    public function montarJob(ConsultaLote $lote, string $tipo, int $id, array $fontes, int $alvoIndice = 1, int $totalAlvos = 1, ?array $precosVenda = null, bool $sondarForaDoAr = false, bool $retesteDePendencia = false): ProcessarConsultaJob
    {
        // Lote à la carte (plano null + fontes_selecionadas) deriva do catálogo; legado usa o plano.
        // `somenteFontes` restringe o que roda de fato — consultasIncluidas/etapas são só o envelope.
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $alvo = $this->resolverAlvo($lote->id, $tipo, $id);
        $tipoPessoa = (string) ($alvo['tipo_pessoa'] ?? 'PJ');
        $consultasIncluidas = $lote->plano
            ? $lote->plano->resolvedConsultasIncluidas()
            : $catalogo->atributosDe((array) $lote->fontes_selecionadas, $tipoPessoa);
        $etapas = $lote->plano
            ? $lote->plano->resolvedEtapas()
            : $catalogo->etapasDe((array) $lote->fontes_selecionadas, $tipoPessoa);

        return new ProcessarConsultaJob(
            loteId: $lote->id,
            alvoTipo: $tipo,
            alvoId: $id,
            userId: $lote->user_id,
            tabId: (string) $lote->tab_id,
            consultasIncluidas: $consultasIncluidas,
            alvo: $alvo,
            etapas: $etapas,
            alvoIndice: $alvoIndice,
            totalAlvos: $totalAlvos,
            somenteFontes: $fontes,
            serasaDoPedido: in_array('serasa', (array) $lote->fontes_selecionadas, true),
            // Sem isto o job cai no custo INTERNO da fonte (`valorEstornavel`) em vez do preço de
            // venda: a pendura criada durante a reconsulta reteria R$ 0,26 de uma fonte vendida a
            // R$ 1,00, e o estorno da pendência devolveria menos do que o usuário pagou.
            //
            // `$precosVenda` explícito = o que ESTA execução cobrou. A reconsulta manual passa o
            // mapa COM desconto: reter o preço cheio de uma fonte cobrada pela metade devolveria
            // ao cliente o dobro do que ele pagou quando a pendência esgotasse a escada.
            // O reteste automático da pendência passa o `valor_retido` dela (célula coberta pela
            // cota = R$ 0 — `ConsultaCnpjPendenciaHandler`). Sem mapa nenhum vale o preço de venda
            // cheio do lote. Discriminante é `ehAvulsoPorFontes()`, não `plano`:
            // lote de clearance tem plano E fontes nulos, e `precificar([])` devolve `[]` — um
            // array, não null —, o que zeraria `valorEstornavel` de todas as fontes.
            precosVenda: $precosVenda ?? ($lote->ehAvulsoPorFontes()
                ? $catalogo->precificar((array) $lote->fontes_selecionadas, (int) $lote->user_id, $alvo)['precos']
                : null),
            // Repassado só pela SONDA do motor de pendências: autoriza chamar a origem com o
            // breaker aberto. Ver `ProcessarConsultaJob::$sondarForaDoAr`.
            sondarForaDoAr: $sondarForaDoAr,
            // Quem chama daqui pode ser o reteste da PENDÊNCIA ou a reconsulta MANUAL, e só o
            // primeiro suprime o carimbo de INDISPONÍVEL — a reconsulta manual cobra na hora e
            // precisa do estorno. O default `false` é o da reconsulta manual, que de todo modo já
            // reprova fonte fora do ar na elegibilidade e não chega aqui com uma.
            retesteDePendencia: $retesteDePendencia,
        );
    }

    /**
     * @return array{cnpj:string, uf:?string, municipio:?string, crt:mixed, matriz_filial:?string, razao_social:?string}
     */
    private function resolverAlvo(int $loteId, string $tipo, int $id): array
    {
        // Retry não roda o cadastro de novo (só as fontes que falharam), então o indicador
        // oficial (RFB) de matriz/filial vem do resultado já persistido nesse lote — sem ele,
        // CndFederalFonte::params() cairia de volta na ORDEM do CNPJ (heurística que já
        // mandou consulta pro CNPJ errado num caso real: ver lote #220).
        $dadosResultado = ConsultaResultado::where('consulta_lote_id', $loteId)
            ->where($tipo === 'cliente' ? 'cliente_id' : 'participante_id', $id)
            ->value('resultado_dados');
        $dadosResultado = is_array($dadosResultado) ? $dadosResultado : [];
        $matrizFilial = $dadosResultado['matriz_filial'] ?? null;
        $contexto = $this->comLugarDoLote($loteId, (array) ($dadosResultado['_alvo_contexto'] ?? []));

        // 🔴 ONDE consultar escolhido pelo usuário vence o cadastro também na reconsulta
        // (`EscopoConsulta`). Sem isto, o reteste automático da CND estadual do MT (lote 1535,
        // 10/12/2026, MT bloqueado pelo anti-robô) saiu com a UF do cadastro e emitiu a certidão
        // de SP no card do MT. Município do cadastro não acompanha uma UF escolhida diferente:
        // "Campinas" no MT não é lugar nenhum (mesma regra do passo do cadastro no job).
        $ufEscolhida = EscopoConsulta::foiEscolhido($contexto, 'uf') ? ($contexto['uf'] ?? null) : null;
        $municipioEscolhido = EscopoConsulta::foiEscolhido($contexto, 'municipio') ? ($contexto['municipio'] ?? null) : null;
        $lugar = function (?string $ufCadastro, ?string $municipioCadastro) use ($contexto, $ufEscolhida, $municipioEscolhido): array {
            $uf = $ufEscolhida ?: ($ufCadastro ?: ($contexto['uf'] ?? null));
            $municipio = $municipioEscolhido ?: (
                $ufEscolhida && strtoupper((string) $ufCadastro) !== strtoupper((string) $ufEscolhida) ? null : $municipioCadastro
            );

            return ['uf' => $uf, 'municipio' => $municipio];
        };

        // `municipio` pela mesma razão: sem o cadastro pra injetar o município autoritativo, as
        // fontes que resolvem endpoint POR CIDADE ficariam INDISPONÍVEIS só na reconsulta —
        // CndMunicipalFonte (slug por UF+cidade) e CeatTrtFonte (em SP, TRT2 × TRT15). O cadastro
        // do próprio alvo é o melhor substituto disponível aqui.
        if ($tipo === 'cliente') {
            $c = Cliente::find($id);
            $documento = preg_replace('/[^0-9]/', '', (string) $c?->documento);
            $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';

            return array_merge($contexto, [
                'documento' => $documento,
                'tipo_pessoa' => $tipoPessoa,
                'cpf' => $tipoPessoa === 'PF' ? $documento : null,
                'cnpj' => $tipoPessoa === 'PJ' ? $documento : null,
                // Cadastro tem precedência sobre o contexto, menos no lugar ESCOLHIDO; o contexto
                // cobre o alvo PF, cuja UF de domicílio veio da ficha e não existe em `clientes.uf`.
                ...$lugar($c?->uf, $c?->municipio),
                'crt' => null,
                'matriz_filial' => $matrizFilial,
                'razao_social' => $c?->razao_social ?? $c?->nome,
                'nome' => $contexto['nome'] ?? $c?->razao_social ?? $c?->nome,
                'data_inicio_atividade' => $contexto['data_inicio_atividade']
                    ?? $c?->data_inicio_atividade?->format('Y-m-d'),
            ]);
        }

        $p = Participante::find($id);
        $documento = preg_replace('/[^0-9]/', '', (string) $p?->documento);
        $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';

        return array_merge($contexto, [
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'cpf' => $tipoPessoa === 'PF' ? $documento : null,
            'cnpj' => $tipoPessoa === 'PJ' ? $documento : null,
            ...$lugar($p?->uf, $p?->municipio),
            'crt' => $p?->crt,
            'matriz_filial' => $matrizFilial,
            'razao_social' => $p?->razao_social,
            'nome' => $contexto['nome'] ?? $p?->razao_social,
            'data_inicio_atividade' => $contexto['data_inicio_atividade']
                ?? $p?->data_inicio_atividade?->format('Y-m-d'),
        ]);
    }

    /**
     * A UF de um lote da CND estadual em várias UFs (`CndEstadualMultiUf`) é FIXA: cada lote do
     * grupo é uma UF escolhida. Lote gravado antes de o contexto guardar a escolha
     * (`EscopoConsulta::CHAVE_ESCOLHIDOS`) só tem a UF no `resultado_resumo`.
     *
     * @param  array<string, mixed>  $contexto
     * @return array<string, mixed>
     */
    private function comLugarDoLote(int $loteId, array $contexto): array
    {
        $resumo = (array) (ConsultaLote::whereKey($loteId)->value('resultado_resumo') ?? []);
        $uf = Uf::normalizar(is_string($resumo['cnd_multiuf']['uf'] ?? null) ? $resumo['cnd_multiuf']['uf'] : null);

        if (! Uf::valida($uf)) {
            return $contexto;
        }

        $contexto['uf'] = $uf;
        $contexto[EscopoConsulta::CHAVE_ESCOLHIDOS] = array_values(array_unique(
            [...(array) ($contexto[EscopoConsulta::CHAVE_ESCOLHIDOS] ?? []), 'uf'],
        ));

        return $contexto;
    }

    /**
     * Resolve o código InfoSimples para o motivo acionável + apresentação.
     *
     * Além do texto, devolve os dois eixos que decidem o que a tela deve OFERECER:
     * - `responsavel`: de quem é o problema (`origem` do órgão, `usuario` nos dados do alvo,
     *   `plataforma` na nossa integração, `provedor` no InfoSimples);
     * - `reconsulta_util`: se repetir tem chance de mudar o resultado.
     *
     * O fallback `tecnica_pontual` ("pode reconsultar já") só é seguro para falha transitória —
     * por isso todo código de classe `fatal` está mapeado explicitamente no config. Sem isso, um
     * `606` (faturado, falha idêntica) herdava o convite a reconsultar.
     *
     * `$chave` (fonte) é opcional só por retrocompatibilidade: passando-a, uma fonte que reinterpreta
     * o código (`FonteComDiagnostico`) sobrescreve os dois eixos — o mesmo número tem sentidos
     * diferentes por origem, e é aqui que isso vira ou não uma cobrança repetida.
     *
     * @return array{motivo:string,rotulo:string,aguardar_minutos:int,icone:string,orientacao:string,responsavel:string,reconsulta_util:bool}
     */
    public function motivoDe(int $codigo, ?string $chave = null): array
    {
        $motivo = (string) config("consultas.retry.codigo_motivo.{$codigo}", 'tecnica_pontual');
        $apresentacao = (array) config("consultas.retry.motivos.{$motivo}", []);

        $base = ['motivo' => $motivo] + $apresentacao + [
            'responsavel' => 'provedor',
            'reconsulta_util' => true,
        ];

        // Override da fonte vence os eixos, e SÓ os eixos: `rotulo`/`orientacao`/`icone` continuam
        // vindo do motivo global, que agrupa fontes diferentes na mesma tarja da tela do lote.
        $override = app(DiagnosticoFonteResolver::class)->override($chave, $codigo);
        foreach (['responsavel', 'reconsulta_util'] as $eixo) {
            if ($override !== null && array_key_exists($eixo, $override)) {
                $base[$eixo] = $override[$eixo];
            }
        }

        return $base;
    }

    /**
     * Reconsultar esta falha tem chance de mudar o resultado? `false` quando a causa não muda
     * sozinha (configuração nossa, integração desatualizada, dados recusados pela origem) — nesses
     * casos a tela deve explicar em vez de oferecer o botão, porque vários desses códigos são
     * faturados e falhariam idêntico.
     */
    public function reconsultaUtil(int $codigo, ?string $chave = null): bool
    {
        return (bool) $this->motivoDe($codigo, $chave)['reconsulta_util'];
    }

    /**
     * A FONTE declarou que repetir este código nela não muda nada? Só o override bloqueia a oferta;
     * o `reconsulta_util` global permanece informativo, como sempre foi.
     *
     * A assimetria é deliberada: o global é grosso (o `620`, marcado `false` no config, segue
     * elegível hoje porque em várias origens a repetição depois de uma correção FUNCIONA), enquanto
     * o override é uma afirmação específica daquela origem — "aqui não tem o que corrigir". Tirar o
     * botão com base no global mudaria o comportamento de fontes que ninguém auditou; com base no
     * override, muda só onde alguém leu o contrato da origem e assinou embaixo.
     */
    private function overrideBloqueiaReconsulta(?string $chave, int $codigo): bool
    {
        $override = app(DiagnosticoFonteResolver::class)->override($chave, $codigo);

        return ($override['reconsulta_util'] ?? true) === false;
    }

    /**
     * Preço da reconsulta por CNPJ = custo do plano consultado com o desconto de retry aplicado.
     * Em R$, arredondado pra CIMA no centavo (nunca subcobra).
     */
    public function precoPlanoRetry(ConsultaLote $lote): float
    {
        return \App\Support\Consultas\ConsumoPlano::valor((int) $lote->user_id, $this->aplicarDesconto(($lote->plano?->custo_creditos ?? 0)));
    }

    private function precoPorFonte(float $custo): float
    {
        return $this->aplicarDesconto($custo);
    }

    /**
     * Desconto de retry sobre um valor em R$, arredondado pra CIMA no centavo (nunca subcobra).
     * Passa por centavos inteiros pra não herdar ruído binário do float (ex.: 2.40 × 50).
     */
    private function aplicarDesconto(float $valor): float
    {
        $pct = (int) config('consultas.retry.desconto_pct', 50);
        $centavos = (int) round($valor * 100);

        return (int) ceil($centavos * (100 - $pct) / 100) / 100;
    }

    private function titulo(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }

    /**
     * @return array{0:string,1:int,2:string,3:string} [tipo, id, cnpj, razao]
     */
    private function alvoDe(ConsultaResultado $row): array
    {
        if ($row->cliente_id) {
            return ['cliente', $row->cliente_id, (string) ($row->cliente?->documento ?? ''), (string) ($row->cliente?->razao_social ?? '')];
        }

        return ['participante', $row->participante_id, (string) ($row->participante?->documento ?? ''), (string) ($row->participante?->razao_social ?? '')];
    }
}
