<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/** Taxas dos três produtos ONR; não altera as demais fontes de repasse. */
final class PrecoOnr
{
    public const FONTES = ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'];

    public static function condicao(string $fonte, array $alvo = [], ?array &$explicacao = null): array
    {
        $explicacao = ['motivo' => 'emolumentos_e_servico', 'piso_minimo_aplicado' => false];
        // Cartório dentro da cota do plano (Felipe, 2026-10-15): o assinante paga SÓ o emolumento
        // — sem taxa, sem execução — e a emissão gasta 1 consulta da cota. A marca é posta por
        // `ExecutarLoteAvulsoService::aplicarFranquia()` na célula que a cota cobriu, na tela e na
        // API, e viaja no alvo do job para o preço congelado do pedido (estorno) bater com o débito.
        // 🔴 Toda chamada pela API paga a operação UMA vez (Felipe, 2026-10-16): ou gasta 1 da cota,
        // ou a NOSSA parte não fica abaixo do piso `api.preco_consulta`. Na cota, só o emolumento —
        // a assinatura já pagou captcha, robô e servidor; ao custo, a taxa some mas o piso fica.
        $piso = ($alvo['canal'] ?? null) === MargemOnrResolver::CANAL_API
            ? max(0.0, (float) config('api.preco_consulta', 0.30))
            : 0.0;

        // Desde 2026-10-27 a cota cobra a taxa reduzida do degrau (`taxaNaCota`), congelada no alvo
        // em `_cota_onr_taxa` pelo débito; marca sem a taxa (pedido anterior) segue só emolumento.
        if (in_array($fonte, (array) ($alvo['_cota_onr'] ?? []), true)) {
            $taxa = max(0.0, (float) ($alvo['_cota_onr_taxa'][$fonte] ?? 0.0));
            $explicacao['motivo'] = $taxa > 0 ? 'taxa_na_cota' : 'somente_emolumentos';

            return ['taxa' => $taxa, 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'na_cota' => true, 'so_emolumento' => $taxa <= 0];
        }

        $userId = (int) ($alvo['user_id'] ?? 0);
        $regra = AcordoComercial::regra(AcordoComercial::para($userId), $fonte);
        if ($regra['modo'] === 'custo' || AcordoComercial::corporativoAssinado($userId)) {
            $explicacao = ['motivo' => 'preco_ao_custo', 'piso_minimo_aplicado' => $piso > 0];

            return ['taxa' => $piso, 'cobertura_pct' => 0.0, 'operacional' => 0.0];
        }

        if (($alvo['canal'] ?? null) === MargemOnrResolver::CANAL_API) {
            // Condição aceita pelo servidor, conservada para a conferência assíncrona.
            if (isset($alvo['_preco_onr'][$fonte])) {
                return $alvo['_preco_onr'][$fonte];
            }

            // Pedido anterior ao reajuste: não recalcular a condição já aceita.
            if (isset($alvo['_margem_onr_pct'])) {
                return ['taxa' => 0.0, 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'percentual_legado' => (float) $alvo['_margem_onr_pct']];
            }

            // Piloto de API vigente segue na taxa combinada até o último dia (reajuste de
            // 2026-10-14): mudar o preço no meio do teste é mudar a regra do teste.
            $piloto = self::taxasDoPiloto($userId);
            $taxas = $piloto ?? (array) config('api.onr_taxas', []);
            if ($piloto !== null) {
                $explicacao['motivo'] = 'preco_negociado';
            }
            $explicacao['piso_minimo_aplicado'] = (float) ($taxas[$fonte] ?? 0) < $piso;

            return ['taxa' => max($piso, (float) ($taxas[$fonte] ?? 0)), 'cobertura_pct' => 0.0, 'operacional' => 0.0];
        }

        // Plano CONTRATADO (trial não barateia o cartório): o mesmo desconto das consultas extras.
        $user = $userId > 0 ? User::find($userId) : null;
        $margem = $user === null ? null : app(EntitlementService::class)->planoContratado($user->accountOwner())->capability('margem_avulsa');

        return self::comDesconto($fonte, self::descontoDe($margem));
    }

    /**
     * Taxas de API do piloto (`api.onr_taxas_piloto`) quando a conta está em piloto vigente E foi
     * vendida nessa taxa (`api.onr_taxas_piloto_contas`). Piloto sozinho só abre o acesso.
     */
    private static function taxasDoPiloto(int $userId): ?array
    {
        $taxas = (array) config('api.onr_taxas_piloto', []);
        $conta = $taxas !== [] && $userId > 0 ? User::find($userId)?->accountOwner()->ownedAccount()->first() : null;

        return $conta !== null
            && in_array($conta->id, array_map('intval', (array) config('api.onr_taxas_piloto_contas', [])), true)
            && \App\Support\AcessoApi::emPiloto($conta) ? $taxas : null;
    }

    /**
     * Taxa do cartório DENTRO da cota para este usuário (tela e API): a do degrau do plano
     * (`planos.onr.taxas_na_cota`), zero nas contas com promessa de custo. `null` = o plano não
     * põe cartório na cota.
     */
    public static function taxaNaCota(string $fonte, User|int|null $user): ?float
    {
        $user = is_int($user) ? User::find($user) : $user;
        $degrau = \App\Support\Planos\EscadaPlanos::degrauCartorio(\App\Support\Planos\EscadaPlanos::caps($user));
        if ($user === null || $degrau === null) {
            return null;
        }
        $conta = $user->accountOwner()->ownedAccount()->first();
        if ($conta !== null && in_array($conta->id, array_map('intval', (array) config('planos.onr.cota_sem_taxa_contas', [])), true)) {
            return 0.0;
        }

        return (float) config("planos.onr.taxas_na_cota.{$degrau}.{$fonte}", 0.0);
    }

    /** Nome de cada degrau nos textos ao cliente. O último vale "do X em diante" (é o topo da escada). */
    private const NOMES_DEGRAU = ['essencial' => 'Essencial', 'profissional' => 'Profissional', 'escritorio' => 'Escritório'];

    /**
     * As taxas dentro da cota, por degrau, em uma frase — pesquisa prévia, visualização e inteiro
     * teor, nessa ordem. Fonte ÚNICA do texto de guia, notas, PDF e vitrine: a config muda e todos
     * acompanham, em vez de cada tela repetir números à mão.
     */
    public static function textoTaxasNaCota(): string
    {
        $real = fn (float $v): string => 'R$ '.(floor($v) == $v ? (string) (int) $v : number_format($v, 2, ',', '.'));
        $taxas = (array) config('planos.onr.taxas_na_cota', []);
        $ultimo = array_key_last($taxas);

        $partes = [];
        foreach ($taxas as $degrau => $porFonte) {
            $valores = array_map(fn (string $f) => $real((float) ($porFonte[$f] ?? 0)), self::FONTES);
            $nome = self::NOMES_DEGRAU[$degrau] ?? ucfirst((string) $degrau);
            $partes[] = $valores[0].', '.$valores[1].' e '.$valores[2]
                .($degrau === $ultimo ? " do {$nome} em diante" : " no {$nome}");
        }

        $fim = array_pop($partes);

        return $partes === [] ? (string) $fim : implode(', ', $partes).' e '.$fim;
    }

    /** A taxa da tela para um plano do catálogo, pelo `desconto` do plano em `config/planos.php`. */
    public static function paraPlano(string $fonte, string $codigo): array
    {
        $desconto = config("planos.escada.{$codigo}.desconto") ?? config("planos.investigativos.{$codigo}.desconto") ?? 0;

        return self::comDesconto($fonte, (float) $desconto);
    }

    /**
     * Taxa regressiva da tela (Felipe, 2026-10-27): a taxa do Gratuito com o desconto do plano, o
     * mesmo das consultas extras. Piso: a taxa da API (`api.onr_taxas`) — o assinante da tela nunca
     * paga menos que o revendedor, e o robô atende os dois com a mesma capacidade.
     */
    private static function comDesconto(string $fonte, float $desconto): array
    {
        $base = (float) config('planos.onr.taxas.'.$fonte);
        $taxa = round($base * (1 - min(100.0, max(0.0, $desconto)) / 100), 2);
        $piso = min($base, (float) config('api.onr_taxas.'.$fonte, 0));

        return [
            'taxa' => max($taxa, $piso),
            'cobertura_pct' => 0.0,
            'operacional' => 0.0,
        ];
    }

    /** `margem_avulsa` do tipo `desconto` vira o percentual; qualquer outro formato não desconta. */
    private static function descontoDe(mixed $margem): float
    {
        return is_array($margem) && ($margem['tipo'] ?? null) === 'desconto' && is_numeric($margem['valor'] ?? null)
            ? (float) $margem['valor']
            : 0.0;
    }

    public static function detalhar(string $fonte, float $emolumento, float $execucao = 0.0, array $alvo = [], ?array $condicao = null): array
    {
        $condicao ??= self::condicao($fonte, $alvo);
        // Na cota a execução é nossa: o assinante paga emolumento + a taxa do degrau.
        if (($condicao['na_cota'] ?? false) || ($condicao['so_emolumento'] ?? false)) {
            $execucao = 0.0;
        }
        if (isset($condicao['percentual_legado'])) {
            $condicao['taxa'] = round($emolumento * max(0.0, $condicao['percentual_legado']) / 100, 2);
        }
        $base = $emolumento + $execucao;
        $antes = $base + $condicao['taxa'] + $condicao['operacional'];
        $pct = min(99.0, max(0.0, $condicao['cobertura_pct']));
        $total = $pct > 0
            ? ceil(($antes / (1 - $pct / 100) - 0.0000001) * 100) / 100
            : round($antes, 2);

        return [
            'emolumento' => round($emolumento, 2),
            'custo_api' => $execucao,
            'taxa_servico' => $condicao['taxa'],
            'operacional' => $condicao['operacional'],
            'cobertura_pct' => $pct,
            'impostos_taxas' => round($total - $antes, 2),
            // Compatibilidade com os presenters existentes: todo acréscimo ao repasse/execução.
            'margem' => round($total - $base, 2),
            'margem_pct' => null,
            'total' => $total,
        ];
    }
}
