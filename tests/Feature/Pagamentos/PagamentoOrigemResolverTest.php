<?php

use App\Services\Pagamentos\Dto\GuiaPendente;
use App\Services\Pagamentos\PagamentoAssistido;
use App\Services\Pagamentos\PagamentoOrigemResolver;
use App\Services\Pagamentos\PagamentoRecusado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Sem isto, o teste que insere em `provedor_custos` (para travar a janela do teto) deixaria a
// linha viva no banco compartilhado do container de teste — e o próximo `chave` igual (mesmo
// identificador de guia usado em mais de um teste deste arquivo) colidiria em `admin_pendencias`.
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('pagamentos.trilho', 'assistido');
    config()->set('pagamentos.teto_dia_reais', 200.0);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('o trilho vem do config, não do tribunal', function () {
    expect(app(PagamentoOrigemResolver::class)->para('tjpr'))->toBeInstanceOf(PagamentoAssistido::class);
});

it('o teto FREIA a emissão em vez de só avisar', function () {
    config()->set('pagamentos.teto_dia_reais', 10.0);

    $guia = new GuiaPendente('tjpr', '900999', 12.34, pixCopiaCola: '00020126...');

    expect(fn () => app(PagamentoOrigemResolver::class)->pagarComTeto($guia))
        ->toThrow(PagamentoRecusado::class, 'teto diário');
});

it('guia acima do teto NÃO entra na fila do operador — freio é antes, não depois', function () {
    config()->set('pagamentos.teto_dia_reais', 10.0);
    $guia = new GuiaPendente('tjpr', '900999', 12.34, pixCopiaCola: '00020126...');

    try {
        app(PagamentoOrigemResolver::class)->pagarComTeto($guia);
    } catch (PagamentoRecusado) {
    }

    $this->assertDatabaseMissing('admin_pendencias', ['chave' => 'pagamento:tjpr:900999']);
});

it('a janela do teto é o dia operacional de São Paulo, não o dia UTC', function () {
    // 22:00 em São Paulo (2026-09-16) já é 2026-09-17 01:00 em UTC — a virada de dia UTC
    // acontece às 21:00 no horário operacional. Se a query usar `today()` (timezone padrão
    // UTC), ela filtra por "criado em 2026-09-17 UTC" e não enxerga o gasto feito mais cedo
    // no MESMO dia operacional.
    Carbon::setTestNow(Carbon::parse('2026-09-16 22:00:00', 'America/Sao_Paulo'));

    // Gasto de R$ 195 às 10h da manhã (São Paulo) do MESMO dia operacional — em UTC isso é
    // 2026-09-16 13:00:00, ou seja, ainda "dia 16" em UTC também, mas o ponto é que a soma
    // precisa achar essa linha quando "agora" já virou o dia 17 em UTC.
    DB::table('provedor_custos')->insert([
        'provedor' => 'custas_tjpr',
        'slug' => 'custas/tjpr',
        'custo_reais' => 195.0,
        'created_at' => '2026-09-16 13:00:00',
    ]);

    config()->set('pagamentos.teto_dia_reais', 200.0);
    $guia = new GuiaPendente('tjpr', '900999', 10.0, pixCopiaCola: '00020126...');

    // 195 (já gasto no dia operacional) + 10 (guia nova) = 205 > 200: deveria FREAR.
    // Com `today()` em UTC, o gasto de 13h UTC do dia 16 fica de fora da janela "dia 17 UTC"
    // e o teto erradamente permitiria mais R$ 200 completos a partir das 21h.
    expect(fn () => app(PagamentoOrigemResolver::class)->pagarComTeto($guia))
        ->toThrow(PagamentoRecusado::class, 'teto diário');
});
