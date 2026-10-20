<?php

namespace App\Services\Consultas\Saude;

use App\Console\Commands\RpaCanarioCommand;
use App\Jobs\VerificarFonteManualJob;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Rpa\CanariosHttpPublicos;
use Illuminate\Support\Facades\Cache;

/**
 * Botão "Verificar agora" da aba "Todas as fontes": roda À MÃO um teste que já existe.
 *
 * Decisão do Felipe em 20/10/2026: teste que custa centavos (captcha de tribunal) pode rodar aqui,
 * nunca sozinho, com teto de R$ 0,10 por clique. Nada que abra navegador nesta frente — ONR e CNDT
 * aguardam a infraestrutura comum (docs/plataforma/rpa/infraestrutura-chromes.md). Docs:
 * docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
class VerificacaoManual
{
    public const TETO = 0.10;

    public const TRAVA_MINUTOS = 5;

    private const PREFIXO = 'saude:verificacao-manual:';

    /** @var array<string, list<string>>|null fonte → alvos HP, montado uma vez por instância (a tela pergunta por linha). */
    private ?array $alvosPorFonte = null;

    /** @var array<string, float> tribunal → custo máximo da corrida */
    private array $custoPorTribunal = [];

    public function __construct(private readonly FonteRegistry $registry) {}

    /**
     * O que o botão rodaria para esta fonte. `comando` nulo = sem botão, e `motivo` diz por quê.
     *
     * @return array{comando: ?string, argumentos: list<string>, custo: float, motivo: ?string}
     */
    public function opcao(string $fonte): array
    {
        if ($this->alvosPorFonte === null) {
            $this->alvosPorFonte = [];
            foreach (CanariosHttpPublicos::fontesPorAlvo($this->registry) as $alvo => $chaves) {
                foreach ($chaves as $chave) {
                    $this->alvosPorFonte[$chave][] = '--alvo='.$alvo;
                }
            }
        }
        if (isset($this->alvosPorFonte[$fonte])) {
            return self::rodar('rpa:canario-publico', [...$this->alvosPorFonte[$fonte], '--forcar'], 0.0);
        }

        $tribunal = $this->tribunalDe($this->registry->get($fonte));
        if ($tribunal !== null) {
            $custo = $this->custoPorTribunal[$tribunal] ??= $this->custoMaximo($tribunal);

            return $custo > self::TETO
                ? self::sem('Custaria até R$ '.number_format($custo, 2, ',', '.').', acima do teto de R$ 0,10 do botão.')
                : self::rodar('consulta:canario-tribunal', ["--tribunal={$tribunal}"], $custo);
        }

        $provider = (string) $this->registry->get($fonte)?->provider();
        $doRpaCanario = in_array($fonte, array_merge(...array_column(RpaCanarioCommand::ALVOS, 'fontes')), true);
        if ($doRpaCanario || str_starts_with($provider, 'rpa_')) {
            return self::sem('O teste abre navegador: aguarda a infraestrutura comum dos navegadores.');
        }
        // Os portais PJe saem por proxy residencial cobrado por tráfego (`via_proxy_residencial`).
        if ($provider === 'pje_consulta_api') {
            return self::sem('Sai por proxy pago: nunca no teste automático; botão manual ainda não existe.');
        }

        return self::sem('Ainda sem teste de porta.');
    }

    /** Enfileira o teste. Devolve o motivo da recusa, ou `null` quando foi pedido. */
    public function pedir(string $fonte): ?string
    {
        $opcao = $this->opcao($fonte);
        if ($opcao['comando'] === null) {
            return $opcao['motivo'];
        }

        // A trava é da CORRIDA, não da fonte: as duas instâncias de um tribunal rodam juntas.
        if (! Cache::add(self::chave($opcao), now()->utc()->toIso8601String(), self::TRAVA_MINUTOS * 60)) {
            return 'Esta verificação foi pedida há menos de '.self::TRAVA_MINUTOS.' minutos. Aguarde e recarregue a tela.';
        }

        VerificarFonteManualJob::dispatch($opcao['comando'], $opcao['argumentos']);

        return null;
    }

    /** ISO em UTC de quando a corrida desta fonte foi pedida, durante a trava. */
    public function emAndamento(string $fonte): ?string
    {
        $opcao = $this->opcao($fonte);

        return $opcao['comando'] === null ? null : Cache::get(self::chave($opcao));
    }

    /** Pior caso: nenhum alvo devolve acervo e a corrida gasta todos, nas duas instâncias. */
    private function custoMaximo(string $tribunal): float
    {
        $custo = 0.0;
        foreach ($this->registry->todas() as $outra) {
            if ($this->tribunalDe($outra) === $tribunal) {
                $custo += count((array) config('consultas.canario_tribunal.alvos.'.$outra->chave(), []))
                    * (float) config("consultas.providers.esaj.portais.{$tribunal}.custo_captcha", 0.0);
            }
        }

        return round($custo, 2);
    }

    /** Mesmo recorte do `consulta:canario-tribunal`: e-SAJ de verdade, à venda. */
    private function tribunalDe(?object $fonte): ?string
    {
        if (! $fonte instanceof EsajProcessosFonteBase || $fonte->provider() !== 'esaj' || ! $fonte->pronta()) {
            return null;
        }

        return strtolower(explode('/', $fonte->slug())[1] ?? '') ?: null;
    }

    private static function chave(array $opcao): string
    {
        return self::PREFIXO.md5($opcao['comando'].' '.implode(' ', $opcao['argumentos']));
    }

    private static function rodar(string $comando, array $argumentos, float $custo): array
    {
        return ['comando' => $comando, 'argumentos' => $argumentos, 'custo' => $custo, 'motivo' => null];
    }

    private static function sem(string $motivo): array
    {
        return ['comando' => null, 'argumentos' => [], 'custo' => 0.0, 'motivo' => $motivo];
    }
}
