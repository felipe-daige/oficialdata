<?php

namespace App\Console\Commands;

use App\Models\FonteSaudeEvento;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Services\Consultas\Saude\PortaManual;
use App\Services\Consultas\Saude\VerificacaoManual;
use Illuminate\Console\Command;

/**
 * Teste de PORTA manual de uma fonte PJe da Justiça do Trabalho (`pje_consulta_api`), pedido pelo
 * botão da aba "Todas as fontes" (decisão do Felipe, 20/10/2026). Nunca agendado: 24 dos 44 graus
 * saem pelo proxy residencial, cobrado por GB.
 *
 * Um GET, número zerado, sem captcha (`PjeConsultaApiProvider::porta()`). Grava o resultado, o
 * consumo e quem pediu em `fonte_saude_eventos` (tipo `verificacao`), o gasto estimado do proxy em
 * `provedor_custos` (`origem = canario`) e o último resultado para a tela (`PortaManual`). Prova que
 * a porta responde; não é consulta e não mexe na venda.
 */
class SaudePortaPjeCommand extends Command
{
    protected $signature = 'saude:porta-pje {--fonte=} {--por=}';

    protected $description = 'Teste de porta manual (um GET, sem captcha) de uma fonte PJe da Justiça do Trabalho';

    public function handle(FonteRegistry $registry, PjeConsultaApiProvider $provider): int
    {
        $chave = (string) $this->option('fonte');
        $fonte = $registry->get($chave);
        if ($fonte === null || $fonte->provider() !== 'pje_consulta_api') {
            $this->error('Fonte fora da família pje_consulta_api.');

            return self::INVALID;
        }
        $por = is_numeric($this->option('por')) ? (int) $this->option('por') : null;

        $medida = $provider->porta($fonte->slug());
        $custo = $medida['via'] === 'residencial' ? VerificacaoManual::custoProxy($medida['bytes']) : 0.0;
        PortaManual::registrar($chave, $medida + ['custo' => $custo, 'por' => $por]);

        $quem = $por !== null ? (User::query()->whereKey($por)->value('name') ?? 'usuário').' (#'.$por.')' : 'linha de comando';
        FonteSaudeEvento::create([
            'chave' => $chave,
            'tipo' => FonteSaudeEvento::TIPO_VERIFICACAO,
            'codigo' => $medida['http'],
            'billable' => $custo > 0,
            'motivo' => sprintf('Teste de porta manual, não é consulta: %s, HTTP %d, %d bytes pela saída %s, custo estimado R$ %s. Pedido por %s.',
                $medida['estado'], $medida['http'], $medida['bytes'], $medida['via'], number_format($custo, 4, ',', '.'), $quem),
        ]);
        if ($medida['via'] === 'residencial') {
            ProvedorCusto::create([
                'provedor' => 'pje_consulta_api', 'slug' => $fonte->slug(), 'fonte_chave' => $chave,
                'custo_reais' => $custo, 'billable' => false, 'code' => $medida['http'], 'status' => $medida['estado'],
                'origem' => 'canario', 'created_at' => now(),
            ]);
        }

        $this->line(sprintf('%s: %s (HTTP %d, %d bytes, %s)', $chave, $medida['estado'], $medida['http'], $medida['bytes'], $medida['via']));

        return $medida['estado'] === PortaManual::PORTA_OK ? self::SUCCESS : self::FAILURE;
    }
}
