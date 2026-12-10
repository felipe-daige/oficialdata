<?php

use App\Models\CartorioDocumentoPedido;
use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function usuarioDaVisao(string $visao): User
{
    return User::factory()->create(['dashboard_prefs' => ['visao' => $visao]]);
}

// ------------------------------------------------------------------ movimentações

it('exibe a movimentação em português, não a chave de classificação', function () {
    $user = usuarioDaVisao('advogado');

    $processo = Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => '10000000120258260100',
        'numero_formatado' => '1000000-01.2025.8.26.0100',
        'tribunal' => 'TJSP',
        'monitorado' => true,
    ]);

    $texto = 'Petição Juntada Nº Protocolo: WJMJ.26.40799072-6 Tipo da Petição: Petições Diversas';

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDay(),
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe(now()->subDay()->toDateString(), $texto),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        // O rótulo gravado é minúsculo e sem acento de propósito — é chave, não texto de tela.
        'rotulo' => 'peticao juntada',
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('Petição Juntada')
        ->assertDontSee('peticao juntada');
});

it('corta o título no mesmo ponto do rótulo, preservando caixa e acento', function () {
    $c = app(ClassificadorMovimentacao::class);

    expect($c->titulo('Petição Juntada Nº Protocolo: WJMJ.26.40799072-6'))->toBe('Petição Juntada')
        ->and($c->titulo('Certidão de Publicação Expedida Relação: 0371/2026'))->toBe('Certidão de Publicação Expedida')
        ->and($c->titulo('Conclusos para Decisão'))->toBe('Conclusos para Decisão')
        // O corte tem de cair no mesmo lugar do rótulo: se os índices do espelho normalizado
        // desalinhassem por causa dos acentos, a frase sairia truncada no meio de uma palavra.
        ->and($c->titulo('Proferidas Outras Decisões não Especificadas Vistos. Concedo o prazo'))
        ->toBe('Proferidas Outras Decisões não Especificadas');
});

// ------------------------------------------------------------------ vigilância

it('agrupa a mesma parte vigiada em vários tribunais numa linha só', function () {
    $user = usuarioDaVisao('advogado');
    $cliente = $user->clientes()->create([
        'razao_social' => 'ACME Comércio LTDA',
        'documento' => '12345678000199',
        'tipo_pessoa' => 'PJ',
    ]);

    foreach ([['8.26', 1], ['8.26', 2], ['8.19', 1]] as [$tribunal, $grau]) {
        VigilanciaParte::create([
            'user_id' => $user->id,
            'cliente_id' => $cliente->id,
            'tribunal' => $tribunal,
            'grau' => $grau,
            'status' => VigilanciaParte::STATUS_ATIVA,
            'frequencia_dias' => 7,
            'paginas_por_varredura' => 1,
            'preco_mensal' => 15,
            'proxima_varredura_em' => now()->addDays(3),
        ]);
    }

    $html = $this->actingAs($user)->get('/app/dashboard?painel=1')->assertOk()->getContent();

    // Uma linha para a parte — não três — e os tribunais dentro do expansível.
    expect(substr_count($html, 'ACME Comércio LTDA'))->toBe(1)
        ->and($html)->toContain('3 tribunais/graus')
        // Sem travessão em texto da tela (21/11/2026).
        ->and($html)->toContain('TJSP - 1º grau')
        ->and($html)->toContain('TJSP - 2º grau')
        ->and($html)->toContain('TJRJ - 1º grau');
});

// ------------------------------------------------------------------ matrícula clicável

it('leva a matrícula para o resultado da consulta que a pediu', function () {
    $user = usuarioDaVisao('imobiliaria');

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['registradores_matricula'],
    ]);

    CartorioDocumentoPedido::create([
        'documento' => 'registradores_matricula',
        'user_id' => $user->id,
        'uf' => 'SP',
        'municipio' => 'São Paulo',
        'municipio_slug' => 'sao-paulo',
        'cartorio' => 6,
        'matricula' => '21916',
        'origem' => CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'consulta_lote_id' => $lote->id,
        'observado_em' => now(),
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('href="'.route('app.consulta.lote.show', $lote->id).'"', false);
});

it('não vira link quando o pedido não tem lote vinculado', function () {
    $user = usuarioDaVisao('imobiliaria');

    CartorioDocumentoPedido::create([
        'documento' => 'registradores_matricula',
        'user_id' => $user->id,
        'uf' => 'SP',
        'municipio' => 'Santos',
        'municipio_slug' => 'santos',
        'cartorio' => 2,
        'matricula' => '48210',
        // Bloqueio observado por sonda administrativa: não há consulta nem resultado por trás.
        'origem' => CartorioDocumentoPedido::ORIGEM_RECUSA,
        'consulta_lote_id' => null,
        'observado_em' => now(),
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('Matrícula 48210')
        ->assertDontSee('Abrir o resultado da consulta');
});

// ------------------------------------------------------------------ atividade recente

it('nomeia a consulta avulsa pelas fontes em vez do literal Consulta', function () {
    $user = usuarioDaVisao('contador');
    $cliente = $user->clientes()->create([
        'razao_social' => 'ACME Comércio LTDA',
        'documento' => '12345678000199',
        'tipo_pessoa' => 'PJ',
    ]);

    ConsultaLote::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        // Lote à la carte: sem plano. Era exatamente o caso que caía em "Consulta".
        'fontes_selecionadas' => ['registradores_matricula', 'cnd_federal'],
    ]);

    // A atividade recente chega pelo bloco adiado (`/app/dashboard/atividade`, 27/10/2026).
    $this->actingAs($user)
        ->get('/app/dashboard/atividade')
        ->assertOk()
        ->assertSee(e(\App\Support\NomeFonte::de('registradores_matricula').' +1 - ACME Comércio LTDA'), false);
});

// ------------------------------------------------------------------ layout do cockpit

it('põe o filtro logo acima do que ele filtra, com atalhos fora da região', function () {
    $html = $this->actingAs(User::factory()->create(['is_admin' => true, 'dashboard_prefs' => ['visao' => 'contador']]))
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->getContent();

    $atalhos = strpos($html, 'ATALHOS') ?: strpos($html, 'Atalhos');
    $filtro = strpos($html, 'data-control="cliente"');
    // Primeiro bloco da região filtrada desde que o resumo operacional saiu do painel.
    $tendencia = strpos($html, 'data-card="tendencia"');
    $atividade = strpos($html, 'Atividade recente');

    // Atalhos e atividade recente não respondem ao filtro: ficam fora do intervalo dele.
    expect($atalhos)->toBeLessThan($filtro)
        ->and($filtro)->toBeLessThan($tendencia)
        ->and($tendencia)->toBeLessThan($atividade);
});

it('mostra o aviso de base desatualizada como card do design system', function () {
    $html = $this->actingAs(User::factory()->create(['is_admin' => true, 'dashboard_prefs' => ['visao' => 'contador']]))
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-dashboard-stale')
        ->and($html)->toContain('Base fiscal desatualizada')
        // A caixa âmbar de sangria inteira saiu: o bloco usa a moldura de card como todo o resto.
        ->and($html)->not->toContain('background-color:#fffbeb');

    // O aviso fala do recorte, então tem de vir depois do filtro.
    expect(strpos($html, 'data-control="periodo"'))->toBeLessThan(strpos($html, 'data-dashboard-stale'));
});
