<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\FonteCertidaoPorParte;
use App\Services\Consultas\ThrottleProvider;
use Illuminate\Support\Facades\DB;

/** Ciclo de certidão: sem paginação, consulta de ficha ou fallback pago. */
final class VigilanciaCertidao
{
    public function executar(VigilanciaParte $vigilancia, FonteCertidaoPorParte $fonte, ConsultaProvider $provider): array
    {
        $r = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];
        // O delta ainda não instalado mantém o destino indisponível; não emite nem cobra.
        if (! \Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'certidao_estado')) {
            return $r;
        }
        try {
            $params = $fonte->paramsParaParte(app(VigilanciaPartes::class)->alvoCertidao(
                $vigilancia->participante ?? $vigilancia->cliente, $vigilancia->user,
            ), $vigilancia->tribunal);
        } catch (\RuntimeException) {
            $vigilancia->update(['pausada_motivo' => 'cobertura', 'proxima_varredura_em' => now()->addDay()]);

            return $r;
        }
        if ($vigilancia->inclusa_plano && ! app(FranquiaPartes::class)->reservarVerificacao($vigilancia)) {
            return $r;
        }
        try {
            app(ThrottleProvider::class)->aguardar($fonte->provider());
            $r['chamadas']++;
            $resp = $provider->consultar($fonte->slug(), $params);
            $bloco = $fonte->normalizar($resp->raw, $resp->status)[$fonte->chave()] ?? [];
        } catch (\Throwable $e) {
            report($e);
            $bloco = [];
        }
        $veredito = (int) ($bloco['trt'] ?? 0) === (int) substr($vigilancia->tribunal, 3)
            ? $fonte->vereditoDe($bloco) : 'Indeterminado';
        if ($veredito === 'Indeterminado') {
            $vigilancia->update(['pausada_motivo' => 'cobertura', 'proxima_varredura_em' => now()->addDay()]);

            return $r;
        }
        $numeros = $fonte->processosDe($bloco);

        // Estado e alerta atômicos; serializa respostas concorrentes sem repetir o mesmo evento.
        return DB::transaction(function () use ($vigilancia, $veredito, $numeros, $r) {
            $atual = VigilanciaParte::whereKey($vigilancia->id)->lockForUpdate()->firstOrFail();
            $antes = $atual->certidao_estado ?? [];
            $novos = array_values(array_diff($numeros, $antes['numeros'] ?? []));
            $semNumero = $veredito === 'Positiva' && $numeros === [] && (($antes['veredito'] ?? null) !== 'Positiva' || ($antes['numeros'] ?? []) !== []);
            $baixa = $veredito === 'Negativa' && ($antes['veredito'] ?? null) === 'Positiva';
            $r['processos'] = count($numeros);
            $r['novos'] = count($novos);
            if ($novos !== [] || $semNumero || $baixa) {
                $descricao = $baixa ? 'A certidão informa que não constam ações trabalhistas.'
                    : ($semNumero ? 'Consta ação trabalhista; número indisponível nesta certidão.'
                        : implode("\n", array_map(fn ($n) => Processo::formatarNumero($n), $novos)));
                app(AlertaCentralService::class)->registrarAlertaMonitoramento([
                    'user_id' => $atual->user_id,
                    'tipo' => 'processo_novo_contra_parte',
                    'severidade' => $baixa ? 'baixa' : 'alta',
                    'titulo' => ($baixa ? 'Baixa na certidão de ' : 'Ações trabalhistas na certidão de ').$atual->nomeDaParte(),
                    'descricao' => $descricao."\n{$atual->tribunal} · 1º grau. Alcance: acervo coberto pela CEAT deste regional.",
                    'participante_id' => $atual->participante_id,
                    'cliente_id' => $atual->cliente_id,
                    'dedup_extra' => 'certidao:'.$atual->id.':'.((int) ($antes['versao'] ?? 0) + 1),
                ]);
                $r['alertas'] = max(1, count($novos));
            }
            $atual->update([
                'certidao_estado' => ['veredito' => $veredito, 'numeros' => $numeros, 'versao' => (int) ($antes['versao'] ?? 0) + 1],
                'ultima_varredura_em' => now(),
                'proxima_varredura_em' => \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(now()->addDays($atual->frequencia_dias)),
                'varreduras_total' => (int) $atual->varreduras_total + 1,
                'pausada_motivo' => null,
            ]);

            return $r;
        });
    }
}
