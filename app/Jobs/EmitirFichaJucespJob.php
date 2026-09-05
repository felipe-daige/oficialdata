<?php

namespace App\Jobs;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\FichaJucespService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ThrottleProvider;
use App\Services\SaldoService;
use App\Support\Documento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Emite a ficha da JUCESP por NIRE e a mescla no resultado ORIGINAL, depois do aceite pago
 * (`FichaJucespService`). Uma chamada, um NIRE — sem laço, sem re-despacho.
 *
 * Por que existe: consultar por CNPJ faz BUSCA e devolve os NIREs; só o NIRE emite a ficha (smoke de
 * 2026-07-30). Spec: `docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F3.
 *
 * Estorno: se a origem não entregar a ficha, o valor volta INTEGRAL — diferente da expansão de
 * páginas, aqui não há entrega parcial a preservar. "Não entregou" inclui o `200` que devolve só
 * `nire`/`nome`, porque é o mesmo resultado de busca que o usuário já tinha antes de pagar.
 */
class EmitirFichaJucespJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public int $loteId,
        public int $resultadoId,
        public string $nire,
        public int $userId,
        public float $preco,
    ) {}

    public function handle(
        FonteRegistry $registry,
        ProviderResolver $providers,
        ThrottleProvider $throttle,
        SaldoService $saldo,
        ComprovanteArquivador $comprovantes,
        FichaJucespService $ficha,
    ): void {
        $lote = ConsultaLote::find($this->loteId);
        $resultado = ConsultaResultado::find($this->resultadoId);
        $fonte = $registry->get(FichaJucespService::FONTE);

        if ($lote === null || $resultado === null || $fonte === null) {
            return;
        }

        $entregue = false;
        $motivo = null;

        try {
            $alvo = $this->alvoDe($resultado) + ['nire' => $this->nire];

            $throttle->aguardar($fonte->provider());
            $resp = $providers->resolver($fonte->provider())
                ->consultar($fonte->slugPara($alvo), $fonte->params($alvo));

            $dados = $fonte->normalizar($resp->raw, $resp->status);
            $novo = (array) ($dados[FichaJucespService::FONTE] ?? []);

            // `SUCESSO` + dado societário = ficha na mão. Um `200` que devolva só a busca volta como
            // INDETERMINADO pela própria fonte, e aí não houve entrega.
            $entregue = ($novo['status_consulta'] ?? null) === 'SUCESSO'
                && ((array) ($novo['dados'] ?? [])) !== [];

            if ($entregue) {
                $arquivo = $comprovantes->arquivar(
                    (string) ($novo['comprovante'] ?? ''),
                    $this->userId,
                    ComprovanteArquivador::rotuloFonte(FichaJucespService::FONTE, $this->nire),
                );
                if ($arquivo !== null) {
                    $novo['comprovante_arquivo'] = $arquivo['path'];
                    $novo['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
                }

                $this->mesclar($resultado, $novo);
            } else {
                $motivo = (string) ($novo['mensagem'] ?? 'A JUCESP não emitiu a ficha deste NIRE.');
            }
        } catch (\Throwable $e) {
            $motivo = 'Falha ao consultar a JUCESP.';
            Log::warning('EmitirFichaJucespJob: falha na emissão', [
                'lote' => $this->loteId,
                'nire' => $this->nire,
                'erro' => $e->getMessage(),
            ]);
        }

        $this->fechar($lote, $saldo, $entregue, $motivo);
    }

    /** Reconstrói o alvo da consulta original a partir do contexto persistido pelo lote. */
    private function alvoDe(ConsultaResultado $resultado): array
    {
        $contexto = (array) (((array) $resultado->resultado_dados)['_alvo_contexto'] ?? []);
        $documento = (string) ($contexto['documento'] ?? '');

        return $contexto + [
            'documento' => $documento,
            'tipo_pessoa' => strlen(Documento::normalizar($documento)) === 11 ? 'PF' : 'PJ',
        ];
    }

    /**
     * Substitui o bloco pela ficha emitida, sob lock. Preserva `outras_empresas` e
     * `total_encontradas` da busca: o usuário continua vendo os demais NIREs e pode emitir outro —
     * perder essa lista obrigaria a refazer a busca (nova chamada paga).
     *
     * ⚠️ A busca e a emissão podem estar em blocos DIFERENTES desde 2026-07-30: quem consultou antes
     * dessa data tem a busca em `jucesp_ficha`, e a emissão agora produz `jucesp_completa`. Por isso
     * a lista de NIREs é procurada em `FONTES_ORIGEM`, não só no bloco de destino — senão o cliente
     * pagaria de novo pela busca só para reencontrar o segundo NIRE.
     */
    private function mesclar(ConsultaResultado $resultado, array $novo): void
    {
        DB::transaction(function () use ($resultado, $novo) {
            /** @var ConsultaResultado $linha */
            $linha = ConsultaResultado::whereKey($resultado->getKey())->lockForUpdate()->first();
            $dados = (array) $linha->resultado_dados;

            $anterior = [];
            foreach (FichaJucespService::FONTES_ORIGEM as $chave) {
                $candidato = (array) ($dados[$chave] ?? []);
                if ($candidato !== []) {
                    $anterior = $candidato;
                    break;
                }
            }

            foreach (['outras_empresas', 'total_encontradas'] as $campo) {
                if (isset($anterior[$campo]) && ! isset($novo[$campo])) {
                    $novo[$campo] = $anterior[$campo];
                }
            }

            // Marca de onde veio a ficha: sem isso, um resultado emitido por NIRE fica
            // indistinguível de um que já nasceu completo pela consulta por CNPJ.
            $novo['ficha_emitida_por_nire'] = $this->nire;

            // Emissão por NIRE reescreve o bloco da fonte: o comprovante da consulta anterior
            // (busca por CNPJ) perderia o ponteiro e viraria arquivo sem origem na central.
            $dados[FichaJucespService::FONTE] = ComprovanteArquivador::preservarComprovanteAnterior(
                (array) ($dados[FichaJucespService::FONTE] ?? []),
                $novo,
            );
            $linha->resultado_dados = $dados;
            $linha->save();
        });
    }

    /** Fecha o lote. Não entregou = estorno integral: não há entrega parcial nesta operação. */
    private function fechar(ConsultaLote $lote, SaldoService $saldo, bool $entregue, ?string $motivo): void
    {
        if (! $entregue) {
            $user = User::find($this->userId);
            if ($user !== null && $this->preco > 0) {
                $saldo->add(
                    $user,
                    $this->preco,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($this->preco, 2, ',', '.')
                        ." — ficha JUCESP do NIRE {$this->nire} não emitida (emissão #{$lote->id})",
                    source: $lote,
                );
            }
        }

        $resumo = (array) $lote->resultado_resumo;
        $resumo['entregue'] = $entregue;
        if ($motivo !== null) {
            $resumo['motivo'] = $motivo;
        }

        $lote->resultado_resumo = $resumo;
        $lote->status = 'concluido';
        $lote->processado_em = now();
        $lote->save();
    }
}
