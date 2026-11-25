<?php

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\SessaoEprocGovbr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

/*
 * Teto diário de pedidos ao portal eproc do TJMS (decisão do Felipe, 24/11/2026: 50 por dia, tela e
 * API somadas). Todo pedido sai pela conta gov.br da casa, com o nome do dono impresso no PDF: o
 * freio é nosso, antes de o tribunal estranhar o volume. Atingido, a venda é recusada antes do
 * débito e o job que já estava na fila não protocola.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-24 15:00:00', 'UTC')); // 12:00 em São Paulo
    config([
        'consultas.saude.ativo' => false,
        'consultas.fontes_pausadas' => [],
        'advocacia.email_solicitante' => 'certidoes@exemplo.test',
        'consultas.providers.eproc_certidoes.protocolo_direto' => true,
        'consultas.providers.eproc_certidoes.portais.tjms' => 'https://certidoes.tjms.jus.br',
        'consultas.providers.eproc_certidoes.teto_diario.tjms' => 3,
        'advocacia.fontes_pf_liberadas' => ['certidao_tjms_direta', 'certidao_tjms_falencia', 'certidao_tjms_inventarios'],
    ]);
    SessaoEprocGovbr::registrarViva('tjms', now()->addHours(2)->toIso8601String());
});

afterEach(fn () => Carbon::setTestNow());

function pedidoEprocNoDia(string $slugObter, string $criadoUtc, string $tipo = 'certidao_tjms_falencia'): void
{
    $pedido = CertidaoPedido::create([
        'user_id' => User::factory()->create()->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '63112970000107',
        'tipo' => $tipo, 'slug_obter' => $slugObter, 'estado' => CertidaoPedido::BAIXADA,
    ]);
    $pedido->forceFill(['created_at' => $criadoUtc, 'updated_at' => $criadoUtc])->saveQuietly();
}

function alvoTetoTjms(): array
{
    return ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'MS', 'municipio' => 'Dourados'];
}

it('no teto, a venda é recusada antes do débito e o job não protocola', function (string $chave) {
    foreach (['2026-11-24 03:30:00', '2026-11-24 10:00:00', '2026-11-24 14:59:00'] as $quando) {
        pedidoEprocNoDia('eproc-certidoes/tjms/obter', $quando);
    }
    $bloqueio = app(CatalogoFontesAvulsas::class)->fontesComVendaBloqueada([$chave], alvoTetoTjms())[$chave] ?? '';
    $efetiva = app(App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva(app(FonteRegistry::class)->get($chave), alvoTetoTjms());

    expect($bloqueio)->toContain('limite diário')->toContain('nada foi cobrado')->not->toContain('—')
        ->and($efetiva->aplicavelPara(alvoTetoTjms()))->toBeFalse()
        ->and($efetiva->motivoIndisponivel(alvoTetoTjms()))->toContain('limite diário');
})->with(['certidao_tjms', 'certidao_tjms_direta', 'certidao_tjms_falencia', 'certidao_tjms_inventarios']);

it('conta só os pedidos do portal eproc do TJMS feitos hoje em São Paulo', function () {
    // 23:30 de ontem em São Paulo: fica fora do dia.
    pedidoEprocNoDia('eproc-certidoes/tjms/obter', '2026-11-24 02:30:00');
    // SAJ do TJMS e eproc do TJSP não usam a mesma conta no mesmo portal.
    pedidoEprocNoDia('saj-certidoes/tjms/obter', '2026-11-24 10:00:00', 'certidao_tjms_criminal');
    pedidoEprocNoDia('eproc-certidoes/tjsp/obter', '2026-11-24 10:00:00', 'certidao_tjsp_direta');
    pedidoEprocNoDia('eproc-certidoes/tjms/obter', '2026-11-24 10:00:00');
    pedidoEprocNoDia('eproc-certidoes/tjms/obter', '2026-11-24 11:00:00', 'certidao_tjms_direta');

    expect(app(CatalogoFontesAvulsas::class)->fontesComVendaBloqueada(['certidao_tjms_falencia'], alvoTetoTjms()))->toBe([])
        ->and(app(FonteRegistry::class)->get('certidao_tjms_falencia')->aplicavelPara(alvoTetoTjms()))->toBeTrue();
});

it('teto zero desliga o freio', function () {
    config(['consultas.providers.eproc_certidoes.teto_diario.tjms' => 0]);
    foreach (range(1, 5) as $i) {
        pedidoEprocNoDia('eproc-certidoes/tjms/obter', '2026-11-24 10:0'.$i.':00');
    }

    expect(app(CatalogoFontesAvulsas::class)->fontesComVendaBloqueada(['certidao_tjms_falencia'], alvoTetoTjms()))->toBe([]);
});

it('o teto padrão é 50 por dia', function () {
    $cfg = require base_path('config/consultas.php');
    expect($cfg['providers']['eproc_certidoes']['teto_diario']['tjms'])->toBe(50);
});
