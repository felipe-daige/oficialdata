<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\ChavesDaFonte;

/**
 * O que o fechamento comum não cobre na busca processual nacional.
 *
 * O estorno por fonte do motor devolve o tribunal que FALHOU, porque o job registra a falha. O
 * tribunal que NUNCA RODOU não deixa registro nenhum: a cadeia de fatias parou no meio (job matado
 * três vezes, worker reiniciado) e o `consultas:expirar-travados` fecha o lote. Sem isto o cliente
 * pagaria aqueles tribunais sem receber. E a unidade de cota da busca é UMA linha com chave própria
 * (`PrecoBuscaNacional::CHAVE_COTA`), que o estorno por fonte nunca alcança — quem a devolve é
 * esta classe, quando nenhum tribunal entregou.
 *
 * Fica de fora o tribunal com pendência aberta: a pendência retém o valor e tem escada própria de
 * reteste; devolvê-lo aqui seria estornar duas vezes quando ela expirar. Desde 11/11/2026 a fatia da
 * busca não pendura mais (falhou, estorna na hora — `ProcessarConsultaJob::pendurarFontes`); a
 * guarda fica para lote antigo e para pendência aberta à mão.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §5.
 */
class FechamentoBuscaNacional
{
    public function __construct(private readonly FonteRegistry $registry) {}

    /**
     * @param  list<string>  $fontesFalhas  chaves vendidas que o estorno por fonte já devolveu
     * @param  list<int>|null  $fatiasLiquidadas  fatias cujo job chegou ao fim e escreveu a chave de
     *                                            estorno; `null` = todas (lote sem composição gravada)
     * @return array{estorno_extra: float, devolver_cota: bool, entregues: int}
     */
    public function ajustar(ConsultaLote $lote, array $fontesFalhas, ?array $fatiasLiquidadas = null): array
    {
        $plano = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);
        $fontes = array_values((array) ($plano['fontes'] ?? []));
        $precos = (array) ($plano['precos'] ?? []);

        // 🔴 Fatia que NÃO liquidou (cadeia morta, lote fechado com ela rodando): o job grava
        // `_fontes_erro` na hora, mas a chave de estorno só no fim do `handle()`. O erro gravado não
        // prova que o estorno saiu — ali, todo tribunal sem entrega volta ao saldo (revisão 11/11).
        $fatiaDe = [];
        foreach ((array) ($plano['composicao_fatias'] ?? []) as $i => $fatia) {
            foreach ((array) $fatia as $fonte) {
                $fatiaDe[(string) $fonte] = (int) $i;
            }
        }
        $liquidada = fn (string $fonte): bool => $fatiasLiquidadas === null
            || ! isset($fatiaDe[$fonte])
            || in_array($fatiaDe[$fonte], $fatiasLiquidadas, true);

        $dados = [];
        $comErro = [];
        foreach (ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['resultado_dados']) as $linha) {
            $bloco = is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
            $dados += $bloco;
            $comErro = array_merge($comErro, array_keys((array) ($bloco['_fontes_erro'] ?? [])));
        }

        $pendentes = ConsultaPendencia::query()
            ->where('tipo', ConsultaPendencia::TIPO_CONSULTA_CNPJ)
            ->where('referencia_id', $lote->id)
            ->pluck('fonte')->all();

        $extra = 0.0;
        $entregues = 0;
        $emEspera = 0;
        foreach ($fontes as $fonte) {
            $variantes = ChavesDaFonte::de($fonte);
            $estornadaPorFonte = array_intersect($variantes, $fontesFalhas) !== [];
            $falhou = $estornadaPorFonte || array_intersect($variantes, $comErro) !== [];
            $pendurado = array_intersect($variantes, $pendentes) !== [];
            $entregou = ! $falhou && $this->entregou($variantes, $dados);

            if ($pendurado) {
                // A pendência pode entregar depois: nem estorna aqui, nem libera a unidade.
                $emEspera++;

                continue;
            }

            if ($entregou) {
                $entregues++;

                continue;
            }

            // Não entregou. Estorna aqui se o estorno por fonte não alcançou o tribunal: ou ele nem
            // rodou (sem bloco, sem erro), ou a fatia dele não liquidou.
            $naoRodou = ! $falhou && ! $this->temBloco($variantes, $dados);
            if (! $estornadaPorFonte && ($naoRodou || ! $liquidada($fonte))) {
                $extra += (float) ($precos[$fonte] ?? 0.0);
            }
        }

        return [
            'estorno_extra' => round($extra, 2),
            'devolver_cota' => $entregues === 0 && $emEspera === 0,
            'entregues' => $entregues,
        ];
    }

    /**
     * Entregou = há bloco do tribunal e ele não é o carimbo de INDISPONÍVEL.
     *
     * @param  list<string>  $variantes
     * @param  array<string, mixed>  $dados
     */
    private function entregou(array $variantes, array $dados): bool
    {
        foreach ($variantes as $chave) {
            foreach ((array) ($this->registry->get($chave)?->fornece() ?? [$chave]) as $atributo) {
                $bloco = $dados[(string) $atributo] ?? null;
                if (is_array($bloco)) {
                    return strtoupper(trim((string) ($bloco['status_consulta'] ?? $bloco['status'] ?? ''))) !== 'INDISPONIVEL';
                }
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $variantes
     * @param  array<string, mixed>  $dados
     */
    private function temBloco(array $variantes, array $dados): bool
    {
        foreach ($variantes as $chave) {
            foreach ((array) ($this->registry->get($chave)?->fornece() ?? [$chave]) as $atributo) {
                if (array_key_exists((string) $atributo, $dados)) {
                    return true;
                }
            }
        }

        return false;
    }
}
