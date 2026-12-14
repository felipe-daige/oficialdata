<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Atalho "Imóvel · matrícula" da tela de consultas (Felipe, 09/12/2026): além do que se pede pela matrícula ali mesmo,
 * todas as consultas do imóvel, cada uma com a MESMA trava da sua tela.
 */

function atalhoImovelAbrirTudo(): void
{
    foreach (['qualificada', 'eprotocolo', 'monitor', 'previa_nacional', 'certidoes_tipo'] as $produto) {
        config(["consultas.registradores.{$produto}.habilitado" => true, "consultas.registradores.{$produto}.somente_admin" => false]);
    }
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
}

function atalhoImovelHtml(): string
{
    return view('autenticado.consulta.partials._modal-especifica', ['empresaPropriaRef' => 'cliente:7'])->render();
}

it('o atalho do imóvel oferece as telas do registro, a pesquisa prévia e a prefeitura', function () {
    atalhoImovelAbrirTudo();
    $this->actingAs(User::factory()->create(['cnpj' => '19131243000197', 'cpf' => null]));
    $html = atalhoImovelHtml();

    expect($html)
        ->toContain('value="registradores_matricula"')->toContain('value="registradores_certidao"')
        ->toContain('href="/app/consultas/certidoes-imovel"')->toContain('href="/app/consultas/monitor-registral"')
        ->toContain('href="/app/consultas/pesquisa-nacional"')->toContain('href="/app/consultas/pesquisa-qualificada"')
        ->toContain('href="/app/consultas/protocolo-eletronico"')
        ->toContain('href="/app/consultas?fonte=pesquisa_previa_bens"')
        // Prefeitura e bombeiros: direto às fontes, associadas à empresa própria.
        ->toContain(e('/app/consultas?fluxo=alvos&alvo=cliente%3A7&fonte=situacao_fiscal_imovel'))
        ->toContain(e('/app/consultas?fluxo=alvos&alvo=cliente%3A7&fonte=cnd_imovel_municipal'))
        ->toContain(e('/app/consultas?fluxo=alvos&alvo=cliente%3A7&fonte=avcb_imovel'))
        ->toContain('Encontrar imóveis de uma pessoa')->toContain('Registrar um título')->toContain('data-ce-sair')
        ->not->toContain('—');

    // Um ícone por item (Felipe, 09/12/2026): rádios da matrícula e cada link, decorativo para leitor de tela.
    $itens = substr_count($html, 'class="ce-servico"') + substr_count($html, 'class="ce-atalho"');
    expect(substr_count($html, 'class="ce-icone" aria-hidden="true"'))->toBe($itens)->and($itens)->toBeGreaterThan(10);
});

it('produto fechado para a conta não aparece no atalho', function () {
    atalhoImovelAbrirTudo();
    config(['consultas.registradores.eprotocolo.somente_admin' => true, 'consultas.registradores.monitor.habilitado' => false]);
    $this->actingAs(User::factory()->create(['cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => false]));
    $html = atalhoImovelHtml();

    expect($html)->not->toContain('/app/consultas/protocolo-eletronico')->not->toContain('Registrar um título')
        ->not->toContain('/app/consultas/monitor-registral')
        ->toContain('/app/consultas/certidoes-imovel')->toContain('/app/consultas/pesquisa-qualificada');
});

it('o Ctrl+K oferece as telas do registro de imóveis abertas à conta, e só elas', function () {
    atalhoImovelAbrirTudo();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
    $u = User::factory()->create(['cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => false]);
    $telas = ['/app/consultas/certidoes-imovel', '/app/consultas/monitor-registral', '/app/consultas/pesquisa-nacional',
        '/app/consultas/pesquisa-qualificada', '/app/consultas/protocolo-eletronico', '/app/consultas/cadeia-dominial'];

    $itens = collect(\App\Support\PaletteRegistry::build($u))->keyBy('href');
    foreach ($telas as $tela) {
        expect($itens->has($tela))->toBeTrue($tela)->and($itens[$tela]['grupo'])->toBe('Consultas');
    }

    config(['consultas.registradores.eprotocolo.somente_admin' => true, 'consultas.registradores.cadeia_dominial.habilitado' => false]);
    $fechado = collect(\App\Support\PaletteRegistry::build($u))->pluck('href');
    expect($fechado)->not->toContain('/app/consultas/protocolo-eletronico')->not->toContain('/app/consultas/cadeia-dominial')
        ->toContain('/app/consultas/pesquisa-qualificada');
});
