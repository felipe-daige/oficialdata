<?php

namespace App\Services\Djen;

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Já chegou?" do monitoramento por OAB — o conteúdo do `<x-progresso-card>` no formato do
 * `ProgressoCard.atualizar()` (docs/plataforma/design-system/progresso-card.md).
 *
 * Números REAIS, nunca interpolados:
 *  - fase 1 (histórico do DJEN): publicações já gravadas (banco) contra o `count` da 1ª página (cache);
 *  - fase 2 (carteira nos tribunais): tribunais concluídos contra os dos estados marcados (cache,
 *    escrito pela `CarteiraTribunalOab` a cada fonte).
 * Sem o total, a barra fica indeterminada (`fracao = null`) — o padrão proíbe barra que anda sozinha.
 */
class ProgressoOab
{
    private const TTL = 86400;

    /** `count` do DJEN satura em 10000: acima disso o contador diria um total falso. */
    private const SATURADO = 10000;

    public function historicoTotal(OabMonitorada $oab, int $count): void
    {
        Cache::put($this->chave($oab, 'djen_total'), $count, self::TTL);
    }

    /** Estados salvos (ou OAB nova): a carteira passa a "em andamento" já, antes de o job começar. */
    public function carteiraPendente(OabMonitorada $oab): void
    {
        Cache::put($this->chave($oab, 'carteira'), ['total' => null, 'feitos' => 0, 'atual' => null, 'unidades' => [], 'concluida' => false], self::TTL);
    }

    /** @param list<array{chave?: string, sigla: string, nome: string}> $unidades */
    public function carteiraInicio(OabMonitorada $oab, array $unidades, array $grausParciaisTjba = []): void
    {
        Cache::put($this->chave($oab, 'carteira'), ['total' => count($unidades), 'feitos' => 0,
            'atual' => $unidades[0]['nome'] ?? null, 'unidades' => $unidades, 'concluida' => false,
            'graus_parciais_tjba' => $grausParciaisTjba], self::TTL);
    }

    public function carteiraFonte(OabMonitorada $oab, int $feitos, ?string $atual, ?array $unidades = null): void
    {
        $c = Cache::get($this->chave($oab, 'carteira'), []);
        if ($unidades !== null) {
            // Os graus da BA só entram quando a Militância devolve o nome completo.
            $c['unidades'] = $unidades;
            $c['total'] = count($unidades);
        }
        Cache::put($this->chave($oab, 'carteira'), array_merge($c, ['feitos' => $feitos, 'atual' => $atual]), self::TTL);
    }

    /** @return list<int> */
    public function grausParciaisTjba(OabMonitorada $oab): array
    {
        return Cache::get($this->chave($oab, 'carteira'))['graus_parciais_tjba'] ?? [];
    }

    /** @param list<int> $graus */
    public function carteiraParcialTjba(OabMonitorada $oab, array $graus, bool $continuar): void
    {
        $chave = $this->chave($oab, 'carteira');
        // Guarda apenas os graus, até a próxima busca semanal ou nova escolha de estados.
        Cache::put($chave, array_merge(Cache::get($chave, []), [
            'graus_parciais_tjba' => $graus, 'parcial' => ! $continuar,
        ]), 8 * self::TTL);
    }

    public function carteiraFim(OabMonitorada $oab): void
    {
        Cache::forget($this->chave($oab, 'carteira'));
    }

    /** @return array{concluido: bool, fase: string, cartao: array<string, mixed>} */
    public function estado(OabMonitorada $oab): array
    {
        $carteira = Cache::get($this->chave($oab, 'carteira'));
        $historicoPronto = $oab->backfill_concluido_em !== null;
        $carteiraPronta = $carteira === null ? $oab->carteira_buscada_em !== null : (bool) ($carteira['concluida'] ?? false);
        $processos = DB::table('oab_processos')->where('oab_monitorada_id', $oab->id)->count();
        $achados = $processos === 0 ? null : $processos.($processos === 1 ? ' processo encontrado' : ' processos encontrados');

        if ($historicoPronto && ($oab->carteira_tjgo['limitada'] ?? false)) {
            return ['concluido' => false, 'parcial' => true, 'fase' => 'limite', 'cartao' => [
                'estado' => 'Parcial', 'contador' => null, 'frase' => 'Coleta TJGO interrompida no limite de páginas',
                'detalhe' => ($oab->carteira_tjgo['versao'] ?? 1) === 2
                    ? 'O limite total de40 páginas entre busca padrão e arquivados foi atingido. Os vínculos foram preservados; a carteira permanece parcial.'
                    : 'As primeiras 40 páginas públicas foram lidas e os vínculos preservados. O tribunal informa '.(int) ($oab->carteira_tjgo['paginas'] ?? 0).' páginas. A carteira não foi concluída.',
                'fracao' => null, 'achados' => $achados,
            ]];
        }

        // Gratuito: a OAB é só de alertas e não busca carteira — esperar por ela deixaria o cartão
        // girando para sempre. Concluído assim que o histórico do DJEN chega.
        $dono = \App\Models\User::find($oab->user_id);
        if ($historicoPronto && $dono !== null
            && app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas($dono)) {
            return ['concluido' => true, 'fase' => 'concluido', 'cartao' => [
                'estado' => 'Concluído', 'contador' => null, 'frase' => 'Alertas ativos',
                'detalhe' => 'As intimações novas chegam pela varredura diária do DJEN. A busca da carteira nos tribunais vem com os planos pagos.',
                'fracao' => 1.0, 'achados' => $achados,
            ]];
        }

        if ($historicoPronto && ($carteira['parcial'] ?? false)) {
            $graus = implode(' e ', array_map(fn ($grau) => $grau.'º grau', $carteira['graus_parciais_tjba']));

            return ['concluido' => false, 'parcial' => true, 'fase' => 'limite', 'cartao' => [
                'estado' => 'Parcial', 'contador' => null, 'frase' => 'Consulta parcial no PJe do TJBA ('.$graus.')',
                'detalhe' => 'Faltou conferir parte dos períodos ou das fichas. Os vínculos confirmados estão salvos.',
                'fracao' => null, 'achados' => $achados,
            ]];
        }

        if ($historicoPronto && $carteiraPronta) {
            return ['concluido' => true, 'fase' => 'concluido', 'cartao' => [
                'estado' => 'Concluído', 'contador' => null, 'frase' => 'Carteira pronta',
                'detalhe' => 'As intimações novas chegam pela varredura diária do DJEN.', 'fracao' => 1.0, 'achados' => $achados,
            ]];
        }

        if (! $historicoPronto) {
            $total = Cache::get($this->chave($oab, 'djen_total'));
            $feitos = DjenComunicacao::where('oab_monitorada_id', $oab->id)->count();
            $total = $total === null ? null : min((int) $total, self::SATURADO);

            return ['concluido' => false, 'fase' => 'historico', 'cartao' => [
                'estado' => 'Em andamento',
                'contador' => $total ? ['feitos' => min($feitos, $total), 'total' => $total, 'unidade' => 'publicações'] : null,
                'frase' => 'Lendo o histórico da OAB no DJEN…',
                'detalhe' => 'Todas as publicações para esta OAB, em qualquer tribunal. Pode deixar a página aberta, ela se atualiza sozinha.',
                'fracao' => $total ? round(0.5 * min(1, $feitos / $total), 3) : null,
                'unidades' => null,
                'achados' => $achados,
            ]];
        }

        $total = $carteira['total'] ?? null;
        $feitos = (int) ($carteira['feitos'] ?? 0);

        return ['concluido' => false, 'fase' => 'tribunais', 'cartao' => [
            'estado' => 'Em andamento',
            'contador' => $total ? ['feitos' => $feitos, 'total' => $total, 'unidade' => 'tribunais'] : null,
            'frase' => ($carteira['atual'] ?? null) ? 'Buscando a carteira no '.$carteira['atual'].'…' : 'Preparando a busca nos tribunais…',
            'detalhe' => 'A lista de processos da OAB no site de cada tribunal dos estados marcados.',
            'fracao' => $total ? round(0.5 + 0.5 * min(1, $feitos / $total), 3) : null,
            'unidades' => $carteira['unidades'] ?? null ?: null,
            'achados' => $achados,
        ]];
    }

    private function chave(OabMonitorada $oab, string $sufixo): string
    {
        return "oab:{$oab->id}:progresso:{$sufixo}";
    }
}
