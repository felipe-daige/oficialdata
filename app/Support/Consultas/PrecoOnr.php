<?php

namespace App\Support\Consultas;

use App\Models\Account;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Consultas\VolumeMensal;
use App\Services\Entitlements\EntitlementService;
use App\Support\Monitoramento\LeituraProcessos;

/** Taxas dos três produtos ONR; não altera as demais fontes de repasse. */
final class PrecoOnr
{
    public const FONTES = ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'];

    /**
     * Cadeia dominial: taxa PRÓPRIA nas mesmas tabelas (`planos.onr.taxas`, `taxas_por_degrau`,
     * `integradores.*.taxas`, `api.onr_taxas`; Felipe, 26/11/2026), mas fora de {@see self::FONTES}:
     * ela não passa pela cotação nem pelo carrinho genérico (o cartório orça depois do pedido), e as
     * frases e cards das três seguem só com as três.
     */
    public const CADEIA = 'registradores_cadeia_dominial';

    /** Toda chave com taxa ONR nas tabelas de config: as três da cotação mais a cadeia. */
    public const FONTES_COM_TAXA = [...self::FONTES, self::CADEIA];

    private static function conta(?User $usuario): ?Account
    {
        if ($usuario === null) {
            return null;
        }

        return LeituraProcessos::lembrar('onr:conta:'.$usuario->id, fn () => $usuario->accountOwner()->ownedAccount()->first());
    }

    public static function condicao(string $fonte, array $alvo = [], ?array &$explicacao = null): array
    {
        $condicao = self::calcularCondicao($fonte, $alvo, $explicacao);
        // O débito congela a condição. Uma troca de provedor não deve alterar o estorno.
        if (isset($alvo['_preco_onr'][$fonte]) || isset($condicao['percentual_legado'])) {
            return $condicao;
        }

        return self::comExecucaoPropria($fonte, $condicao);
    }

    private static function comExecucaoPropria(string $fonte, array $condicao): array
    {
        // Mesmos seletores de pedido e conferência usados por CaminhoDiretoResolver.
        $propria = match ($fonte) {
            'registradores_matricula' => config('consultas.registradores.direta.protocolo.matricula', false),
            'registradores_certidao' => config('consultas.registradores.direta.protocolo.certidao', false),
            default => false,
        };
        if ($propria) {
            $condicao['execucao_absorvida'] = true;
        }

        return $condicao;
    }

    private static function calcularCondicao(string $fonte, array $alvo, ?array &$explicacao): array
    {
        $explicacao = ['motivo' => 'emolumentos_e_servico', 'piso_minimo_aplicado' => false];
        // Cartório dentro da cota do plano (Felipe, 2026-10-15): o assinante paga SÓ o emolumento
        // — sem taxa, sem execução — e a emissão gasta 1 consulta da cota. A marca é posta por
        // `ExecutarLoteAvulsoService::aplicarFranquia()` na célula que a cota cobriu, na tela e na
        // API, e viaja no alvo do job para o preço congelado do pedido (estorno) bater com o débito.
        // 🔴 Toda chamada pela API paga a operação UMA vez (Felipe, 2026-10-16): ou gasta 1 da cota,
        // ou a NOSSA parte não fica abaixo do piso `api.piso_taxa_cartorio`. Na cota, só o emolumento —
        // a assinatura já pagou captcha, robô e servidor; ao custo, a taxa some mas o piso fica.
        $canalApi = ($alvo['canal'] ?? null) === MargemOnrResolver::CANAL_API;
        $piso = $canalApi ? max(0.0, (float) config('api.piso_taxa_cartorio', 0.30)) : 0.0;

        // Desde 2026-10-27 a cota cobra a taxa reduzida do degrau (`taxaNaCota`), congelada no alvo
        // em `_cota_onr_taxa` pelo débito; marca sem a taxa (pedido anterior) segue só emolumento.
        if (in_array($fonte, (array) ($alvo['_cota_onr'] ?? []), true)) {
            $taxa = max(0.0, (float) ($alvo['_cota_onr_taxa'][$fonte] ?? 0.0));
            $explicacao['motivo'] = $taxa > 0 ? 'taxa_na_cota' : 'somente_emolumentos';

            return ['taxa' => $taxa, 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'na_cota' => true, 'so_emolumento' => $taxa <= 0];
        }

        // Condição aceita no débito, conservada para a conferência assíncrona. Desde as faixas de
        // volume (07/12/2026) vale nos DOIS canais: recalcular depois do débito contaria o próprio
        // ato e subiria de posição, e o estorno devolveria outro valor.
        if (isset($alvo['_preco_onr'][$fonte])) {
            return $alvo['_preco_onr'][$fonte];
        }

        $userId = (int) ($alvo['user_id'] ?? 0);
        $regra = AcordoComercial::regra(AcordoComercial::para(LeituraProcessos::usuario($userId)), $fonte);
        if ($regra['modo'] === 'custo' || LeituraProcessos::lembrar('onr:corporativo:'.$userId, fn () => AcordoComercial::corporativoAssinado($userId))) {
            $explicacao = ['motivo' => 'preco_ao_custo', 'piso_minimo_aplicado' => $piso > 0];

            return ['taxa' => $piso, 'cobertura_pct' => 0.0, 'operacional' => 0.0];
        }

        // Taxa de cartório COMBINADA COM A CONTA (Felipe, 2026-10-29): vale na tela e na API, com a
        // execução por nossa conta — igual ao que a cota faz. Os dois caminhos vizinhos não serviam:
        // o acordo personalizado troca a tabela de preço inteira (na conta 79 mudou 313 preços e foi
        // revertido) e o piloto da API concede a taxa do Integrador, igual para todos os que entram nele.
        $combinada = self::taxaCombinadaDaConta($fonte, $userId);
        if ($combinada !== null) {
            $explicacao['motivo'] = 'preco_negociado';
            $explicacao['piso_minimo_aplicado'] = $combinada < $piso;

            return ['taxa' => max($piso, $combinada), 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'execucao_absorvida' => true];
        }

        // Plano da categoria INTEGRADOR (Felipe, 2026-10-30): taxa de atacado nos dois canais, com a
        // execução por nossa conta. Vem DEPOIS do acordo por conta — exceção negociada continua
        // soberana — e ANTES do canal, porque o que define o preço é o plano, não o transporte.
        $integrador = self::taxaDoPlanoIntegrador($fonte, $userId);
        if ($integrador !== null) {
            $explicacao['motivo'] = 'taxa_integrador';
            $explicacao['piso_minimo_aplicado'] = $integrador < $piso;

            return ['taxa' => max($piso, $integrador), 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'execucao_absorvida' => true];
        }

        // Taxa do DEGRAU do plano (Felipe, 2026-10-31), nos dois canais, com a execução por nossa
        // conta. Vem ANTES do canal pelo mesmo motivo do integrador: quem define o preço é o plano,
        // não o transporte — um Escritório que integra não deve pagar a tabela do avulso. Antes de
        // 31/10 esta taxa só existia DENTRO da cota; o cartório virou extraordinário
        // ({@see \App\Support\Planos\EscadaPlanos::cartorioNaCota}) e a taxa passou a valer sempre.
        // Faixa de VOLUME do mês (Felipe, 07/12/2026): o preço cheio de quem não tem plano nem
        // acordo, e teto para o degrau e o desconto de plano — cada um paga a MENOR.
        $faixa = self::faixaDoAto($fonte, $alvo, $userId);

        $doPlano = self::taxaDoDegrau($fonte, $userId);
        if ($doPlano !== null) {
            $taxa = $faixa !== null ? min($doPlano, $faixa['taxa']) : $doPlano;
            $explicacao['motivo'] = $faixa !== null && $faixa['taxa'] < $doPlano ? 'faixa_volume' : 'taxa_do_plano';
            if ($explicacao['motivo'] === 'faixa_volume') {
                $explicacao['volume'] = $faixa['volume'];
            }
            $explicacao['piso_minimo_aplicado'] = $taxa < $piso;

            return ['taxa' => max($piso, $taxa), 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'execucao_absorvida' => true];
        }

        // Pedido anterior ao reajuste: mantém a condição já aceita.
        if ($canalApi && isset($alvo['_margem_onr_pct'])) {
            return ['taxa' => 0.0, 'cobertura_pct' => 0.0, 'operacional' => 0.0, 'percentual_legado' => (float) $alvo['_margem_onr_pct']];
        }

        // Só o plano contratado entra no preço do cartório. Investigativos usam a tabela do
        // Gratuito na tela e na API (Felipe, 17/12/2026). Na API, a faixa de volume ainda se aplica.
        $dono = $userId > 0 ? LeituraProcessos::usuario($userId)?->accountOwner() : null;
        $plano = $dono === null ? null : app(EntitlementService::class)->planoContratado($dono);
        $investigativo = $plano?->categoria() === SubscriptionPlan::CATEGORIA_INVESTIGATIVO;
        if ($canalApi && ! $investigativo && $plano !== null && $plano->codigo !== SubscriptionPlan::CODIGO_FREE) {
            // Mantém a taxa do canal para os demais planos contratados sem degrau ou integrador.
            $taxas = (array) config('api.onr_taxas', []);

            return self::menorComFaixa(['taxa' => (float) ($taxas[$fonte] ?? 0), 'cobertura_pct' => 0.0, 'operacional' => 0.0], $faixa, $piso, $explicacao);
        }

        $desconto = $investigativo ? 0.0 : self::descontoDe($plano?->capability('margem_avulsa'));

        return self::menorComFaixa(self::comDesconto($fonte, $desconto), $faixa, $piso, $explicacao);
    }

    /**
     * Taxa da faixa de volume deste ato (Padrão, Volume, Atacado), pela posição no mês da conta.
     * A posição vem congelada no alvo (`_posicao_volume`, posta no débito); sem ela, o próximo ato
     * da conta (orçamento, vitrine logada); sem usuário, posição 1. `null` = fonte sem faixa.
     *
     * @return array{taxa: float, volume: array{contador: string, posicao: int, faixa: string}}|null
     */
    private static function faixaDoAto(string $fonte, array $alvo, int $userId): ?array
    {
        // Cota diária (08/12/2026): na TELA o desconto é o plano; a faixa de volume fica só na API,
        // senão quem não assina e faz 51+ atos pagaria menos que o assinante do Essencial.
        if (($alvo['canal'] ?? null) !== MargemOnrResolver::CANAL_API) {
            return null;
        }
        $posicao = $alvo['_posicao_volume'][$fonte] ?? null;
        if (! is_numeric($posicao)) {
            $user = $userId > 0 ? LeituraProcessos::usuario($userId) : null;
            $posicao = $user === null ? 1 : app(VolumeMensal::class)->proximaPosicao($user, EixoFranquia::VOLUME_CARTORIO);
        }
        $posicao = max(1, (int) $posicao);
        $nome = VolumeMensal::faixa(EixoFranquia::VOLUME_CARTORIO, $posicao);
        $taxa = self::taxaDaFaixa($fonte, $nome);

        return $taxa === null ? null : ['taxa' => $taxa, 'volume' => ['contador' => 'cartorio', 'posicao' => $posicao, 'faixa' => $nome]];
    }

    /**
     * Taxa de cartório de uma faixa de volume. A Padrão é `planos.onr.taxas` (o preço cheio, fonte
     * única que a config já deriva da tabela das faixas); Volume e Atacado vêm de
     * `planos.onr.faixas_volume.taxas`.
     */
    public static function taxaDaFaixa(string $fonte, string $faixa): ?float
    {
        $taxa = $faixa === 'padrao'
            ? config("planos.onr.taxas.{$fonte}")
            : config("planos.onr.faixas_volume.taxas.{$faixa}.{$fonte}");

        return is_numeric($taxa) ? (float) $taxa : null;
    }

    /** A condição do plano ou a da faixa, a que der a MENOR taxa. Empate fica com a faixa. */
    private static function menorComFaixa(array $condicao, ?array $faixa, float $piso, ?array &$explicacao): array
    {
        if ($faixa !== null && $faixa['taxa'] <= $condicao['taxa']) {
            $condicao['taxa'] = $faixa['taxa'];
            $explicacao['motivo'] = 'faixa_volume';
            $explicacao['volume'] = $faixa['volume'];
        }
        $explicacao['piso_minimo_aplicado'] = $condicao['taxa'] < $piso;
        $condicao['taxa'] = max($piso, $condicao['taxa']);

        return $condicao;
    }

    /**
     * Taxa de cartório de quem chama a API SEM plano: a mesma da tela do Gratuito (Felipe,
     * 25/11/2026). Fonte única do "avulso da API" em vitrine, matriz, guia, PDFs e na Clara —
     * `api.onr_taxas` deixou de ser esse número (ficou piso de `comDesconto` e taxa da API para
     * plano contratado sem degrau).
     */
    public static function taxaAvulsaApi(string $fonte): float
    {
        return (float) config('planos.onr.taxas.'.$fonte, 0);
    }

    /** @return array<string, float> as três taxas avulsas da API, na ordem de {@see self::FONTES} */
    public static function taxasAvulsasApi(): array
    {
        return array_combine(self::FONTES, array_map(self::taxaAvulsaApi(...), self::FONTES));
    }

    /**
     * Taxa combinada com a CONTA (`planos.onr.taxas_por_conta`), em qualquer canal. `null` = sem
     * acordo de taxa nesta fonte; fonte ausente no mapa da conta segue o preço normal, para o
     * acordo cobrir só o que foi negociado.
     */
    private static function taxaCombinadaDaConta(string $fonte, int $userId): ?float
    {
        $mapa = (array) config('planos.onr.taxas_por_conta', []);
        if ($mapa === [] || $userId <= 0) {
            return null;
        }
        $conta = self::conta(LeituraProcessos::usuario($userId));
        $taxa = $conta === null ? null : ($mapa[$conta->id][$fonte] ?? null);

        return is_numeric($taxa) ? max(0.0, (float) $taxa) : null;
    }

    /**
     * Taxa de atacado do plano da categoria integrador (`planos.integradores.<codigo>.taxas`).
     * `null` = o plano contratado não é de integrador (nem piloto vigente), ou a taxa não cobre
     * esta fonte.
     *
     * 🔴 **O piloto da API paga ESTA taxa** (Felipe, 2026-11-10). Antes havia uma tabela própria
     * (`api.onr_taxas_piloto`, 5/10/15) mais a lista das contas que a tinham comprado: um terceiro
     * preço de cartório, que o sistema não oferece em lugar nenhum, então quem testava via um
     * número que não existiria depois do teste. O piloto é o plano Integrador por 15 dias — o
     * mesmo preço de quem assina —, e por isso vale nos DOIS canais, como a taxa do plano.
     */
    private static function taxaDoPlanoIntegrador(string $fonte, int $userId): ?float
    {
        // Sem categoria integrador configurada não há plano para resolver: não vale carregar o
        // usuário e as capabilities em TODO cálculo de preço de cartório.
        $integradores = (array) config('planos.integradores', []);
        if ($integradores === []) {
            return null;
        }
        $user = $userId > 0 ? LeituraProcessos::usuario($userId) : null;
        if ($user === null) {
            return null;
        }
        $caps = \App\Support\Planos\EscadaPlanos::caps($user);
        if (($caps['categoria'] ?? null) === \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR) {
            // O plano que VALE, não o contratado: no trial de integrador a conta é Gratuito.
            $codigo = \App\Support\Planos\EscadaPlanos::codigo($user);
        } else {
            // Piloto vigente sem assinatura: a condição do teste É a do Integrador, até o último
            // dia (`AcessoApi::emPiloto`, dia comercial de Brasília). Depois disso o preço volta
            // sozinho para a tabela do canal, sem mexer em config nenhuma.
            $conta = self::conta($user);
            if ($conta === null || ! \App\Support\AcessoApi::emPiloto($conta)) {
                return null;
            }
            $codigo = (string) array_key_first($integradores);
        }
        $taxa = config("planos.integradores.{$codigo}.taxas.{$fonte}");

        return is_numeric($taxa) ? max(0.0, (float) $taxa) : null;
    }

    /**
     * Taxa do degrau da escada do plano contratado (`planos.onr.taxas_por_degrau`). `null` = o
     * plano não está na escada ordinária (Gratuito, investigativo, integrador) ou a cota dele não
     * alcança nem o primeiro degrau — nesses casos quem responde é o canal ou a tabela da tela.
     */
    private static function taxaDoDegrau(string $fonte, int $userId): ?float
    {
        $user = $userId > 0 ? LeituraProcessos::usuario($userId) : null;
        if ($user === null) {
            return null;
        }
        $degrau = \App\Support\Planos\EscadaPlanos::degrauCartorio(\App\Support\Planos\EscadaPlanos::caps($user));
        $taxa = $degrau === null ? null : (\App\Support\Planos\EscadaPlanos::taxasPorDegrau()[$degrau][$fonte] ?? null);

        return is_numeric($taxa) ? max(0.0, (float) $taxa) : null;
    }

    /**
     * Na cota diária de cartório e na localização investigativa, a taxa é zero.
     * Para os demais planos, conserva o degrau e as promessas de taxa por conta.
     */
    public static function taxaNaCota(string $fonte, User|int|null $user): ?float
    {
        $user = is_int($user) ? LeituraProcessos::usuario($user) : $user;
        $caps = \App\Support\Planos\EscadaPlanos::caps($user);
        if (($caps['categoria'] ?? null) === \App\Models\SubscriptionPlan::CATEGORIA_INVESTIGATIVO
            && in_array($fonte, (array) config('planos.cartorio_na_localizacao', []), true)) {
            return 0.0;
        }

        // Cota DIÁRIA de cartório (08/12/2026): dentro dela o ato sai só pelo emolumento.
        if ($user !== null && \App\Support\Planos\EscadaPlanos::cartorioNaCota($caps)) {
            return 0.0;
        }
        $degrau = \App\Support\Planos\EscadaPlanos::degrauCartorio($caps);
        if ($user === null || $degrau === null) {
            return null;
        }
        $conta = $user->accountOwner()->ownedAccount()->first();
        if ($conta !== null && in_array($conta->id, array_map('intval', (array) config('planos.onr.cota_sem_taxa_contas', [])), true)) {
            return 0.0;
        }

        return (float) (\App\Support\Planos\EscadaPlanos::taxasPorDegrau()[$degrau][$fonte] ?? 0.0);
    }

    /** Nome de cada degrau nos textos ao cliente. O último vale "do X em diante" (é o topo da escada). */
    private const NOMES_DEGRAU = ['essencial' => 'Essencial', 'profissional' => 'Profissional', 'escritorio' => 'Escritório', 'corporativo' => 'Comercial'];

    /**
     * As taxas por degrau em uma frase — pesquisa prévia, visualização e inteiro teor, nessa ordem.
     * Fonte ÚNICA do texto de guia, notas, PDF e vitrine: a config muda e todos acompanham, em vez
     * de cada tela repetir números à mão.
     *
     * ⚠️ O nome diz "na cota" por história (a taxa nasceu lá em 27/10/2026). Desde 31/10 o cartório
     * é extraordinário e a taxa vale SEMPRE, então quem chama não deve emoldurá-la com "dentro da
     * cota" — a frase é a taxa do plano, simplesmente.
     */
    public static function textoTaxasNaCota(): string
    {
        $real = fn (float $v): string => 'R$ '.(floor($v) == $v ? (string) (int) $v : number_format($v, 2, ',', '.'));
        $taxas = \App\Support\Planos\EscadaPlanos::taxasPorDegrau();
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

    /** A taxa da tela para um plano do catálogo, pelo desconto aplicável ao cartório em cada família. */
    public static function paraPlano(string $fonte, string $codigo): array
    {
        // Integrador tem taxa escrita, não desconto sobre a tabela da tela.
        $taxa = config("planos.integradores.{$codigo}.taxas.{$fonte}");
        if (is_numeric($taxa)) {
            return self::comExecucaoPropria($fonte, ['taxa' => (float) $taxa, 'cobertura_pct' => 0.0, 'operacional' => 0.0]);
        }

        $desconto = config("planos.escada.{$codigo}.desconto") ?? 0;

        return self::comExecucaoPropria($fonte, self::comDesconto($fonte, (float) $desconto));
    }

    /**
     * Taxa do Gratuito com o desconto de cartório aplicável. Usa `api.onr_taxas` como piso,
     * limitado à taxa cheia.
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
        if (($condicao['na_cota'] ?? false) || ($condicao['so_emolumento'] ?? false) || ($condicao['execucao_absorvida'] ?? false)) {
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
