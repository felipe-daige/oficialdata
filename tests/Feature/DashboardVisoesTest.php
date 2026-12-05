<?php

use App\Models\BemEncontrado;
use App\Models\CartorioDocumentoPedido;
use App\Models\Processo;
use App\Models\User;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O dashboard passou a ser TRÊS painéis atrás de uma preferência (2026-08-12). O que estes testes
 * seguram é a fronteira: cada visão monta o seu e NÃO monta o dos outros — o cockpit fiscal é a
 * parte cara da tela, e ele vazar para a visão do advogado é exatamente a regressão que o recorte
 * por visão existe para evitar.
 */
function usuarioNaVisao(string $visao): User
{
    return User::factory()->create(['dashboard_prefs' => ['visao' => $visao]]);
}

it('monta o cockpit fiscal na visão contador', function () {
    $this->actingAs(usuarioNaVisao('contador'))
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertViewHas('cockpit')
        ->assertViewHas('visao', 'contador')
        ->assertSee('Painel operacional da carteira fiscal')
        ->assertSee('id="dashboard-cockpit"', false)
        ->assertSee('data-card="tendencia"', false);
});

it('monta o painel processual na visão advogado, sem o cockpit fiscal', function () {
    $user = usuarioNaVisao('advogado');

    Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => '10000000120258260100',
        'numero_formatado' => '1000000-01.2025.8.26.0100',
        'tribunal' => 'TJSP',
        'monitorado' => true,
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertViewHas('painel')
        ->assertViewHas('visao', 'advogado')
        ->assertViewMissing('cockpit')
        ->assertSee('Painel processual')
        ->assertSee('id="dashboard-advogado"', false)
        ->assertSee('Próximos compromissos')
        // O cockpit não pode aparecer: montá-lo aqui custaria a dedup de notas por nada.
        ->assertDontSee('id="dashboard-cockpit"', false)
        ->assertDontSee('data-card="tendencia"', false);
});

it('monta o painel de imóveis na visão imobiliária, sem o cockpit fiscal', function () {
    $user = usuarioNaVisao('imobiliaria');

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertViewHas('painel')
        ->assertViewHas('visao', 'imobiliaria')
        ->assertViewMissing('cockpit')
        ->assertSee('Painel de negócio')
        ->assertSee('id="dashboard-imobiliaria"', false)
        ->assertSee('Matrículas pedidas')
        ->assertDontSee('id="dashboard-cockpit"', false)
        ->assertDontSee('data-card="tendencia"', false);
});

it('troca o painel quando a visão muda pelo endpoint', function () {
    $user = usuarioNaVisao('contador');

    $this->actingAs($user)->get('/app/dashboard?painel=1')->assertSee('id="dashboard-cockpit"', false);

    $this->actingAs($user)
        ->postJson('/app/visao', ['visao' => 'advogado'])
        ->assertOk()
        ->assertJsonPath('visao', 'advogado');

    $this->actingAs($user->fresh())
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('id="dashboard-advogado"', false)
        ->assertDontSee('id="dashboard-cockpit"', false);
});

// Asserção sobre o dado da view, não sobre o HTML: os rótulos dos atalhos ("Vigilância de
// partes", "Prazos e audiências") também são itens de MENU, e um assertDontSee no corpo inteiro
// bateria na sidebar em vez de no card de atalhos.
it('leva atalhos próprios de cada visão', function () {
    $this->actingAs(usuarioNaVisao('contador'))->get('/app/dashboard?painel=1')
        ->assertViewHas('atalhos', fn (array $a) => isset($a['Importar EFD']) && ! isset($a['Vigilância de partes']));

    $this->actingAs(usuarioNaVisao('advogado'))->get('/app/dashboard?painel=1')
        ->assertViewHas('atalhos', fn (array $a) => isset($a['Vigilância de partes']) && ! isset($a['Importar EFD']));

    $this->actingAs(usuarioNaVisao('imobiliaria'))->get('/app/dashboard?painel=1')
        ->assertViewHas('atalhos', fn (array $a) => isset($a['Busca de bens']) && ! isset($a['Importar EFD']));
});

it('mostra o seletor de visão no header, apontando pro mesmo endpoint da sidebar', function () {
    $html = $this->actingAs(usuarioNaVisao('advogado'))
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->getContent();

    // Duas faixas na página (sidebar + header), um endpoint só: é o que impede os dois controles
    // de divergirem.
    expect(substr_count($html, 'data-sidebar-visao'))->toBe(2)
        ->and($html)->toContain('data-visao-recarrega')
        ->and(substr_count($html, route('app.visao.salvar')))->toBe(2);
});

it('lista os pedidos de cartório e o vínculo do imóvel na visão imobiliária', function () {
    $user = usuarioNaVisao('imobiliaria');

    CartorioDocumentoPedido::create([
        'documento' => 'registradores_certidao',
        'user_id' => $user->id,
        'uf' => 'SP',
        'municipio' => 'São Paulo',
        'municipio_slug' => 'sao-paulo',
        'cartorio' => 6,
        'matricula' => '21916',
        'origem' => CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'observado_em' => now(),
    ]);

    BemEncontrado::create([
        'user_id' => $user->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => '12345678000199',
        'tipo' => Bem::TIPO_IMOVEL_URBANO,
        'identificador' => 'Matrícula 4321',
        'vinculo' => Bem::VINCULO_EX_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'uf' => 'SP',
        'municipio' => 'Santos',
        'fonte' => 'teste',
        'consultado_em' => now(),
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('Matrícula 21916')
        ->assertSee('6º RI')
        ->assertSee('Inteiro teor')
        // 🔴 O vínculo é obrigatório na linha: a existência do registro não afirma propriedade.
        ->assertSee('Ex-proprietário');
});
