<?php

namespace App\Services\Cadastros;

use App\Services\Consultas\ResultadoDetalhePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ConsultaResumo
{
    public function __construct(private ResultadoDetalhePresenter $presenter) {}

    /** Último retorno por fonte, inclusive falhas: uma tentativa nova não pode parecer regular por um retorno antigo. */
    public function resumir(Collection $resultados, Collection $certidoes): array
    {
        $fontes = [];
        $contagens = ['atencao' => 0, 'vencidas' => 0, 'falha' => 0, 'indeterminado' => 0];
        $registros = $certidoes->keyBy('tipo');
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();

        foreach ($resultados->sortByDesc(fn ($r) => sprintf('%s-%020d', $r->consultado_em?->format('Y-m-d H:i:s.u') ?? '', $r->id)) as $resultado) {
            $erros = (array) ($resultado->resultado_dados['_fontes_erro'] ?? []);
            foreach ($this->presenter->certidoes($resultado, array_keys($erros)) as $fonte) {
                $chave = $fonte['chave'];
                if (isset($fontes[$chave])) {
                    continue;
                }
                $registro = $registros->get($chave);
                $vencida = $registro?->valida_ate !== null && $registro->valida_ate->format('Y-m-d') < $hoje->format('Y-m-d');
                $estado = $fonte['estado'] ?? 'neutro';
                if (array_key_exists($estado, $contagens)) {
                    $contagens[$estado]++;
                }
                $contagens['vencidas'] += (int) $vencida;
                $fontes[$chave] = $fonte + [
                    'consultado_em' => $resultado->consultado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                    'lote_id' => $resultado->consulta_lote_id,
                    'valida_ate' => $registro?->valida_ate?->format('d/m/Y'),
                    'vencida' => $vencida,
                ];
            }
        }

        // Uma certidão arquivada continua existindo mesmo sem resultado ligado ao cadastro.
        foreach ($registros as $chave => $registro) {
            if (isset($fontes[$chave])) {
                continue;
            }
            $badge = \App\Support\CertidaoBadge::classificar($this->presenter->blocoDoRegistro($registro), true);
            $vencida = $registro->valida_ate !== null && $registro->valida_ate->format('Y-m-d') < $hoje->format('Y-m-d');
            $contagens['vencidas'] += (int) $vencida;
            $irregular = ($badge['hex'] ?? null) === \App\Support\CertidaoBadge::HEX_IRREGULAR;
            $contagens['atencao'] += (int) $irregular;
            $fontes[$chave] = [
                'chave' => $chave, 'titulo' => \App\Support\NomeFonte::de($chave),
                'label' => $badge['label'] ?? 'Documento arquivado',
                'hex' => $badge['hex'] ?? '#374151',
                'estado' => $irregular ? 'atencao' : 'neutro',
                'consultado_em' => null, 'lote_id' => $registro->consulta_lote_id,
                'valida_ate' => $registro->valida_ate?->format('d/m/Y'), 'vencida' => $vencida,
            ];
        }

        return ['fontes' => array_values($fontes), 'contagens' => $contagens];
    }
}
