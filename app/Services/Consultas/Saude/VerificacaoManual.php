<?php

namespace App\Services\Consultas\Saude;

use App\Console\Commands\RpaCanarioCommand;
use App\Jobs\VerificarFonteManualJob;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Support\Egresso\Egresso;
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

    /** Testes de porta por proxy pago por dia (São Paulo), somadas todas as fontes e admins. */
    public const LIMITE_PAGOS_DIA = 20;

    /**
     * R$ por GB do IPRoyal residencial: US$ 7/GB (`provedores.mensalidades.iproyal_residencial`) a ~R$ 6,
     * arredondado para cima. Estimativa, não fatura.
     */
    public const REAIS_POR_GB = 45.0;

    /** O curl não vê o TLS do túnel: soma-se a mais, por requisição. Teto do aviso: 60 KB. */
    public const BYTES_TLS = 8000;

    public const BYTES_TETO = 60000;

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
            return self::rodar('rpa:canario-publico', [...$this->alvosPorFonte[$fonte], '--forcar'], 0.0) + ['tipo' => 'porta'];
        }

        $tribunal = $this->tribunalDe($this->registry->get($fonte));
        if ($tribunal !== null) {
            $custo = $this->custoPorTribunal[$tribunal] ??= $this->custoMaximo($tribunal);

            return $custo > self::TETO
                ? self::sem('Custaria até R$ '.number_format($custo, 2, ',', '.').', acima do teto de R$ 0,10 do botão.')
                : self::rodar('consulta:canario-tribunal', ["--tribunal={$tribunal}"], $custo);
        }

        $provider = (string) $this->registry->get($fonte)?->provider();
        // PJe da Justiça do Trabalho: SÓ manual (decisão de 20/10/2026), mesmo nos graus de saída
        // direta. Teste de porta, um GET sem captcha; no residencial, confirmação de gasto.
        if ($provider === 'pje_consulta_api') {
            $pago = Egresso::para($fonte)->url() !== null;

            return self::rodar('saude:porta-pje', ['--fonte='.$fonte], $pago ? self::custoProxy(self::BYTES_TETO) : 0.0) + [
                'pago' => $pago, 'tipo' => 'porta',
                'custo_rotulo' => $pago ? 'proxy pago, menos de R$ 0,01' : 'grátis (saída direta)',
            ];
        }
        $doRpaCanario = in_array($fonte, array_merge(...array_column(RpaCanarioCommand::ALVOS, 'fontes')), true);
        if ($doRpaCanario || str_starts_with($provider, 'rpa_')) {
            return self::sem('O teste abre navegador: aguarda a infraestrutura comum dos navegadores.');
        }

        // Saída residencial (cobrada por GB): teste automático nunca; manual só onde foi pedido (PJe).
        if ((Egresso::tabela()[$fonte]['efetiva'] ?? null) === 'residencial' || Egresso::para($provider)->url() !== null) {
            return self::sem('Sai por proxy pago: sem teste automático.');
        }

        return self::sem('Ainda sem teste de porta.');
    }

    /**
     * Enfileira o teste. Devolve o motivo da recusa, ou `null` quando foi pedido. Gasto de proxy pago
     * só com `$confirmado` (o diálogo da tela) e dentro do limite do dia.
     */
    public function pedir(string $fonte, ?int $por = null, bool $confirmado = false): ?string
    {
        $opcao = $this->opcao($fonte);
        if ($opcao['comando'] === null) {
            return $opcao['motivo'];
        }
        $pago = (bool) ($opcao['pago'] ?? false);
        if ($pago && ! $confirmado) {
            return 'Este teste gasta proxy pago: confirme no diálogo antes de rodar.';
        }
        $dia = self::PREFIXO.'pagos:'.now('America/Sao_Paulo')->format('Y-m-d');
        if ($pago && (int) Cache::get($dia, 0) >= self::LIMITE_PAGOS_DIA) {
            return 'Limite de '.self::LIMITE_PAGOS_DIA.' testes por proxy pago hoje atingido.';
        }

        // A trava é da CORRIDA, não da fonte: as duas instâncias de um tribunal rodam juntas.
        if (! Cache::add(self::chave($opcao), now()->utc()->toIso8601String(), self::TRAVA_MINUTOS * 60)) {
            return 'Esta verificação foi pedida há menos de '.self::TRAVA_MINUTOS.' minutos. Aguarde e recarregue a tela.';
        }
        if ($pago) {
            Cache::add($dia, 0, now()->addDays(2));
            Cache::increment($dia);
        }

        $argumentos = $opcao['comando'] === 'saude:porta-pje' && $por !== null
            ? [...$opcao['argumentos'], '--por='.$por] : $opcao['argumentos'];
        VerificarFonteManualJob::dispatch($opcao['comando'], $argumentos, $por);

        return null;
    }

    /** R$ estimados de proxy residencial para tantos bytes vistos pelo curl, já com o TLS. */
    public static function custoProxy(int $bytes): float
    {
        return round(($bytes + self::BYTES_TLS) / 1e9 * self::REAIS_POR_GB, 6);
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
