<?php

namespace App\Services\Djen;

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\ParteDoProcesso;
use Illuminate\Support\Facades\DB;

/**
 * Grava o que o DJEN devolveu para uma OAB. IDEMPOTENTE: a chave é `(oab, djen_id)`, então backfill,
 * varredura diária e reconciliação podem ver a mesma comunicação sem duplicar linha nem alerta — e
 * duas cópias do mesmo job em workers diferentes não derrubam uma à outra (`createOrFirst`).
 *
 * O processo nasce em `processos` com `monitorado = false` — é a CARTEIRA; acompanhar por completo é
 * o botão da tela do processo, que consome a cota do monitoramento de sempre.
 */
class RegistrarComunicacoesDjen
{
    public function __construct(private ParteDoProcesso $partes) {}

    /**
     * @return array{novas: list<DjenComunicacao>, titular: ?string} `novas` fica vazia no backfill
     *                                                               (`$historica`): numa OAB saturada seriam dezenas de milhares de modelos na memória para nada
     */
    public function registrar(OabMonitorada $oab, array $items, bool $historica): array
    {
        $novas = [];
        $titular = null;

        foreach ($items as $it) {
            // A letra identifica outra inscrição. Resposta ampla/critério ignorado não pode
            // atribuir publicação ao número errado. Cancelamento conhecido continua aplicável.
            if (($oab->complemento ?? '') !== '' && ! $this->destinatarioConfere($oab, $it)
                && ! (($it['status'] ?? '') === 'C' && DjenComunicacao::where('oab_monitorada_id', $oab->id)->where('djen_id', $it['id'] ?? null)->exists())) {
                continue;
            }
            $titular ??= $this->titularDe($oab, $it);
            $numero = preg_replace('/\D/', '', (string) ($it['numero_processo'] ?? ''));
            if (strlen($numero) !== 20 || empty($it['id']) || empty($it['data_disponibilizacao'])) {
                continue;
            }

            $nova = DB::transaction(fn () => $this->uma($oab, $it, $numero, $historica));
            if ($nova !== null && ! $historica) {
                $novas[] = $nova;
            }
        }

        return ['novas' => $novas, 'titular' => $titular];
    }

    /** A comunicação NOVA e ativa, ou `null` (já conhecida, ou chegou cancelada). */
    private function uma(OabMonitorada $oab, array $it, string $numero, bool $historica): ?DjenComunicacao
    {
        $cancelada = ($it['status'] ?? 'P') === 'C';
        $motivo = mb_substr((string) ($it['motivo_cancelamento'] ?? ''), 0, 500) ?: null;

        $existente = DjenComunicacao::where('oab_monitorada_id', $oab->id)->where('djen_id', $it['id'])->first();
        if ($existente) {
            if ($cancelada && $existente->status !== 'C') {
                $existente->update(['status' => 'C', 'cancelada_em' => now(), 'motivo_cancelamento' => $motivo]);
                $this->rebaixarMovimentacao($existente, $it);
            }

            return null;
        }

        // Publicação que já chega cancelada fica registrada (é a chave da reconciliação), mas não
        // põe processo na carteira nem ato na linha do tempo: ela não aconteceu.
        $processo = $cancelada ? null : $this->processo($oab, $numero, $it);
        $texto = DjenTexto::limpar($it['texto'] ?? '');

        $c = DjenComunicacao::createOrFirst(
            ['oab_monitorada_id' => $oab->id, 'djen_id' => $it['id']],
            [
                'processo_id' => $processo?->id, 'data_disponibilizacao' => $it['data_disponibilizacao'],
                'sigla_tribunal' => $it['siglaTribunal'] ?? null, 'tipo' => $it['tipoComunicacao'] ?? null,
                'orgao' => $it['nomeOrgao'] ?? null, 'texto' => $texto, 'link' => $this->linkSeguro($it['link'] ?? null),
                'status' => $cancelada ? 'C' : 'P', 'cancelada_em' => $cancelada ? now() : null,
                'motivo_cancelamento' => $cancelada ? $motivo : null,
            ],
        );

        // Outra cópia do job gravou antes: a comunicação não é nova para ESTA chamada.
        if (! $c->wasRecentlyCreated || $processo === null) {
            return null;
        }

        [$data, $rotulo, $hash] = $this->identidade($it);
        ProcessoMovimentacao::firstOrCreate(
            ['processo_id' => $processo->id, 'data' => $data, 'hash' => $hash],
            [
                'texto' => $rotulo, 'teor' => $texto, 'rotulo' => 'djen', 'historica' => $historica, 'detectada_em' => now(),
                // Nasce NOTIFICADA: quem avisa é o `NotificadorIntimacoesOab`. Pendente aqui, o
                // processo monitorado mandaria um segundo alerta pelo `NotificadorMovimentacoes`.
                'notificada_em' => now(),
                'tier' => ($it['tipoComunicacao'] ?? '') === 'Intimação' ? ProcessoMovimentacao::TIER_CRITICO : ProcessoMovimentacao::TIER_RELEVANTE,
            ],
        );

        return $c;
    }

    /** Publicação anulada não pode seguir como ato CRÍTICO na linha do tempo e no painel. */
    private function rebaixarMovimentacao(DjenComunicacao $c, array $it): void
    {
        if ($c->processo_id === null) {
            return;
        }

        [$data, , $hash] = $this->identidade($it);
        ProcessoMovimentacao::where('processo_id', $c->processo_id)->where('data', $data)->where('hash', $hash)
            ->update(['tier' => ProcessoMovimentacao::TIER_RUIDO]);
    }

    /** @return array{0: string, 1: string, 2: string} data, rótulo e hash da movimentação da comunicação */
    private function identidade(array $it): array
    {
        $rotulo = trim(($it['tipoComunicacao'] ?? 'Comunicação').' publicada no DJEN — '.($it['nomeOrgao'] ?? ''), ' —');

        return [$it['data_disponibilizacao'], $rotulo, ProcessoMovimentacao::hashDe($it['data_disponibilizacao'], 'djen #'.$it['id'])];
    }

    /** O link vai para um `href`: só http(s), nunca `javascript:`. */
    private function linkSeguro(?string $link): ?string
    {
        $link = trim((string) $link);

        return preg_match('~^https?://~i', $link) ? mb_substr($link, 0, 1000) : null;
    }

    private function processo(OabMonitorada $oab, string $numero, array $it): Processo
    {
        $processo = Processo::withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $oab->user_id, 'numero_cnj' => $numero],
            // `grau` vem do NÚMERO, nunca do nome do órgão: o chute por "Turma" casava Turma Recursal
            // (juizado) e roteava o monitoramento pago para a fonte errada. Origem `0000` (4 últimos
            // dígitos do CNJ) é competência originária do TRIBUNAL = 2º grau; sem isto o 12159
            // (Agravo de Instrumento, TJMS) foi procurado no 1º grau e "não existia" (2026-09-30).
            // Qualquer outra origem fica nula e o roteador assume o 1º grau.
            ['numero_formatado' => $it['numeroprocessocommascara'] ?? $numero, 'tribunal' => self::segmentoDe($numero),
                'grau' => str_ends_with($numero, '0000') ? 2 : null, 'fonte_chave' => 'djen', 'monitorado' => false,
                'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()],
        );

        $this->partes->herdarNaCarteiraOab($processo);
        $oab->vincular($processo->id, 'djen');

        return $processo;
    }

    private function destinatarioConfere(OabMonitorada $oab, array $it): bool
    {
        foreach ($it['destinatarioadvogados'] ?? [] as $item) {
            if ($this->inscricaoConfere($oab, $item['advogado'] ?? $item)) {
                return true;
            }
        }

        return false;
    }

    private function inscricaoConfere(OabMonitorada $oab, array $advogado): bool
    {
        $uf = strtoupper((string) ($advogado['uf_oab'] ?? ''));
        $numero = (string) ($advogado['numero_oab'] ?? '');
        $lida = \App\Support\Oab::completa($numero) ?? \App\Support\Oab::completa($uf.$numero);

        return $lida !== null && $lida->uf === $oab->uf && $lida->numero === $oab->numero
            && (($oab->complemento ?? '') === '' || $lida->complemento === $oab->complemento);
    }

    private function titularDe(OabMonitorada $oab, array $it): ?string
    {
        foreach ($it['destinatarioadvogados'] ?? [] as $a) {
            $a = $a['advogado'] ?? $a;
            if ($this->inscricaoConfere($oab, $a)) {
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
}
