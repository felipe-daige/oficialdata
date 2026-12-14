<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\Monitoramento\PortalProcessualOficial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('partes do PJe aparecem no acervo e na ficha com o tribunal e o sistema corretos', function ($numero, $fonte, $sigla, $grau, $portal) {
    Http::preventStrayRequests();
    $user = User::factory()->create();
    $processo = Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero), 'grau' => $grau,
        'fonte_chave' => $fonte, 'foro' => 'Comarca de teste', 'vara' => 'Vara Cível',
        'polos' => [
            'ativo' => 'Empresa Aurora - CNPJ: 02.1**.***/****-** (REQUERENTE), Ana Pereira - OAB MG12345 - CPF: 111.***.***-** (ADVOGADO)',
            'passivo' => 'Empresa Horizonte - CNPJ: 23.3**.***/****-** (REQUERIDO(A))',
        ],
    ]);
    $polos = app(PolosProcesso::class);
    expect($polos->autora($processo))->toBe('Empresa Aurora')
        ->and($polos->re($processo))->toBe('Empresa Horizonte')
        ->and($polos->legiveis($processo)[0]['advogados'])->toBe(['Ana Pereira'])
        ->and($polos->ladoDoCliente($processo, 'Empresa Aurora'))
        ->toMatchArray(['frase' => 'o cliente está no polo ativo', 'contra' => 'Empresa Horizonte']);

    $this->actingAs($user)->get('/app/processos/acervo?modo=lista')->assertOk()
        ->assertSee('Empresa Aurora')->assertSee('Empresa Horizonte')->assertDontSee('Partes não informadas');
    $this->get('/app/processos/'.$processo->id)->assertOk()
        ->assertSee('Empresa Aurora')->assertSee('Empresa Horizonte')->assertSee('Ana Pereira')
        ->assertSee('data-processo-localizacao', false)->assertSee('data-logo-tribunal="'.$sigla.'"', false)
        // Sistema como selo com logo (2026-10-25), não mais texto corrido.
        ->assertSee('data-sistema="pje"', false)->assertSee('images/orgaos/sistemas/pje.png', false)
        ->assertSee($grau.'º grau')->assertSee('Comarca de teste')
        ->assertSee('Vara Cível')->assertSee($portal, false)->assertSee('Abrir no tribunal');
    Http::assertNothingSent();
})->with([
    'TJMG' => ['50034961920258130460', 'tjmg_pje_processos', 'TJMG', 1, 'https://pje-consulta-publica.tjmg.jus.br/pje/ConsultaPublica/listView.seam'],
    'TJCE 1º' => ['30363764920248060001', 'tjce_pje_primeiro_grau', 'TJCE', 1, 'https://pje-consulta.tjce.jus.br/pje1grau/ConsultaPublica/listView.seam'],
    'TJCE 2º' => ['30363764920248060001', 'tjce_pje_segundo_grau', 'TJCE', 2, 'https://pje-consulta.tjce.jus.br/pje2grau/ConsultaPublica/listView.seam'],
    'TRF1 1º' => ['10000000120264013600', 'trf1_pje_primeiro_grau', 'TRF1', 1, 'https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam'],
    'TRF1 2º' => ['10000000120264013600', 'trf1_pje_segundo_grau', 'TRF1', 2, 'https://pje2g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam'],
]);

test('PJe com litisconsortes separa nomes e associa advogados sem criar partes ficticias', function () {
    $p = new Processo(['polos' => [
        'ativo' => 'Empresa Aurora - CNPJ: 02.1**.***/****-** (AUTOR), Ana - OAB MG123 - CPF: 111.***.***-** (ADVOGADO), Empresa Horizonte - CNPJ: 23.3**.***/****-** (AUTOR), Bia - OAB MG456 - CPF: 222.***.***-** (ADVOGADO)',
        'passivo' => 'Estado de Minas Gerais - CNPJ: 18.7**.***/****-** (RÉU) AGE Advocacia Geral do Estado',
    ]]);
    $polos = app(PolosProcesso::class);
    $partes = $polos->legiveis($p);
    expect(array_column($partes, 'nome'))->toBe(['Empresa Aurora', 'Empresa Horizonte', 'Estado de Minas Gerais'])
        ->and($partes[0]['advogados'])->toBe(['Ana'])
        ->and($partes[1]['advogados'])->toBe(['Bia'])
        ->and($polos->nomesComparaveis($p->polos))->toHaveCount(3);
});

test('origem do processo migrado aponta ao eproc mesmo com fonte PJe anterior e gate desligado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    $p = new Processo([
        'numero_cnj' => '50034961920258130460', 'tribunal' => '8.13', 'grau' => 1,
        'fonte_chave' => 'tjmg_pje_processos', 'extras' => ['migrado_para' => 'eproc', 'sistema_origem' => 'pje'],
    ]);
    $origem = PortalProcessualOficial::localizacao($p);
    expect($origem['sistema'])->toBe('eproc')
        ->and($origem['portal'])->toContain('externo_controlador.php?acao=processo_consulta_publica')
        ->and($origem['portal'])->not->toContain('listView.seam');
});

test('papel desconhecido nao e classificado e origem desconhecida nao inventa sistema', function () {
    $p = new Processo(['numero_cnj' => '50034961920258130460', 'polos' => ['terceiro' => 'Ana']]);
    $polos = app(PolosProcesso::class);
    expect($polos->autora($p))->toBeNull()->and($polos->re($p))->toBeNull()
        ->and($polos->legiveis($p)[0]['polo'])->toBeNull()
        ->and(PortalProcessualOficial::localizacao($p)['sistema'])->toBeNull();
});
