<?php

namespace App\Services\Djen;

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use Illuminate\Support\Facades\DB;

/**
 * Grava o que o DJEN devolveu para uma OAB. IDEMPOTENTE: a chave é `(oab, djen_id)`, então backfill,
 * varredura diária e reconciliação podem ver a mesma comunicação sem duplicar linha nem alerta.
 *
 * O processo nasce em `processos` com `monitorado = false` — é a CARTEIRA; acompanhar por completo é
 * o botão da tela do processo, que consome a cota do monitoramento de sempre.
 */
class RegistrarComunicacoesDjen
{
    /** @return array{novas: list<DjenComunicacao>, titular: ?string} */
    public function registrar(OabMonitorada $oab, array $items, bool $historica): array
    {
        $novas = [];
        $titular = null;

        foreach ($items as $it) {
            $titular ??= $this->titularDe($oab, $it);
            $numero = preg_replace('/\D/', '', (string) ($it['numero_processo'] ?? ''));
            if (strlen($numero) !== 20 || empty($it['id'])) {
                continue;
            }

            DB::transaction(function () use ($oab, $it, $numero, $historica, &$novas) {
                $existente = DjenComunicacao::where('oab_monitorada_id', $oab->id)->where('djen_id', $it['id'])->first();
                $cancelada = ($it['status'] ?? 'P') === 'C';

                if ($existente) {
                    if ($cancelada && $existente->status !== 'C') {
                        $existente->update(['status' => 'C', 'cancelada_em' => now(), 'motivo_cancelamento' => mb_substr((string) ($it['motivo_cancelamento'] ?? ''), 0, 500) ?: null]);
                    }

                    return;
                }

                $processo = $this->processo($oab, $numero, $it);
                $texto = DjenTexto::limpar($it['texto'] ?? '');

                $c = DjenComunicacao::create([
                    'oab_monitorada_id' => $oab->id, 'processo_id' => $processo->id, 'djen_id' => $it['id'],
                    'data_disponibilizacao' => $it['data_disponibilizacao'], 'sigla_tribunal' => $it['siglaTribunal'] ?? null,
                    'tipo' => $it['tipoComunicacao'] ?? null, 'orgao' => $it['nomeOrgao'] ?? null, 'texto' => $texto,
                    'link' => $it['link'] ?? null, 'status' => $cancelada ? 'C' : 'P',
                    'cancelada_em' => $cancelada ? now() : null,
                    'motivo_cancelamento' => $cancelada ? (mb_substr((string) ($it['motivo_cancelamento'] ?? ''), 0, 500) ?: null) : null,
                ]);

                $rotulo = trim(($it['tipoComunicacao'] ?? 'Comunicação').' publicada no DJEN — '.($it['nomeOrgao'] ?? ''), ' —');
                ProcessoMovimentacao::firstOrCreate(
                    ['processo_id' => $processo->id, 'data' => $it['data_disponibilizacao'], 'hash' => ProcessoMovimentacao::hashDe($it['data_disponibilizacao'], $rotulo.' #'.$it['id'])],
                    ['texto' => $rotulo, 'teor' => $texto, 'rotulo' => 'djen', 'historica' => $historica, 'detectada_em' => now(),
                        'tier' => ($it['tipoComunicacao'] ?? '') === 'Intimação' ? ProcessoMovimentacao::TIER_CRITICO : ProcessoMovimentacao::TIER_RELEVANTE],
                );

                if (! $cancelada) {
                    $novas[] = $c;
                }
            });
        }

        return ['novas' => $novas, 'titular' => $titular];
    }

    private function processo(OabMonitorada $oab, string $numero, array $it): Processo
    {
        $processo = Processo::withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $oab->user_id, 'numero_cnj' => $numero],
            ['numero_formatado' => $it['numeroprocessocommascara'] ?? $numero, 'tribunal' => self::segmentoDe($numero),
                'grau' => self::grauDe($it['nomeOrgao'] ?? null), 'fonte_chave' => 'djen', 'monitorado' => false,
                'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()],
        );

        $oab->vincular($processo->id, 'djen');

        return $processo;
    }

    private function titularDe(OabMonitorada $oab, array $it): ?string
    {
        foreach ($it['destinatarioadvogados'] ?? [] as $a) {
            $a = $a['advogado'] ?? $a;
            if (ltrim(preg_replace('/\D/', '', (string) ($a['numero_oab'] ?? '')), '0') === $oab->numero
                && strtoupper((string) ($a['uf_oab'] ?? '')) === $oab->uf) {
                return trim((string) ($a['nome'] ?? '')) ?: null;
            }
        }

        return null;
    }

    /** `NNNNNNN-DD.AAAA.J.TR.OOOO` → `J.TR`. */
    public static function segmentoDe(string $numero): ?string
    {
        $d = preg_replace('/\D/', '', $numero);

        return strlen($d) === 20 ? $d[13].'.'.substr($d, 14, 2) : null;
    }

    /** O DJEN não diz o grau; o órgão diz ("Câmara", "Desembargador", "Turma"…). */
    public static function grauDe(?string $orgao): int
    {
        return preg_match('/c[âa]mara|desembargador|turma|[óo]rg[ãa]o especial|tribunal pleno|se[çc][ãa]o c[íi]vel|vice-presid/iu', (string) $orgao) ? 2 : 1;
    }
}
