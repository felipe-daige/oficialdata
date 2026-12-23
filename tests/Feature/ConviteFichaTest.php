<?php

use App\Models\BemEncontrado;
use App\Models\MatriculaLeitura;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Bem;
use App\Support\ConviteFicha;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    (new SubscriptionPlanSeeder)->run();
    config(['app.ficha_indicacao' => 'servicos']);
});

it('liga a Ficha apenas às vitrines imobiliárias e à escolha de imóveis da Maria', function () {
    foreach (['/' => 'caso', '/imobiliarias' => 'imobiliarias', '/solucoes/imoveis' => 'imoveis'] as $url => $origem) {
        $html = $this->get($url)->assertOk()->assertSee('css/convite-ficha.css')
            ->assertSee('data-convite-ficha="'.$origem.'"', false)
            ->assertSee('Saldos e assinaturas separados.')->assertSee('utm_content='.$origem)
            ->assertSee('target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"', false)
            ->assertDontSee('fichadoimovel.com.br/experimentar')
            ->assertDontSee('data-dispensar-ficha')->getContent();
        expect(substr_count($html, 'data-convite-ficha='))->toBe(1);
    }

    foreach (['/advocacia', '/empresas', '/credito-e-cobranca', '/precos', '/login'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('data-convite-ficha=')->assertDontSee('css/convite-ficha.css');
    }
});

it('retoma o convite da Ficha após o login e mantém o login comum nos demais casos', function () {
    $user = User::factory()->create(['password' => bcrypt('testeAcesso391')]);
    $this->get('/login')->assertOk()->assertSee('Bem-vindo de volta')->assertDontSee('Continue na OficialData');
    $url = '/app/ganhe-saldo?utm_source=fichadoimovel&utm_medium=indicacao&utm_campaign=escritorio&utm_content=inicio';
    $this->get($url)->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('Continue na OficialData');
    $volta = $this->post('/login', ['email' => $user->email, 'password' => 'testeAcesso391'])
        ->assertRedirect()->assertSessionMissing('url.intended')->headers->get('Location');
    expect(parse_url($volta, PHP_URL_PATH))->toBe('/app/ganhe-saldo')
        ->and(ConviteFicha::veioDaFicha($volta))->toBeTrue();
    expect(ConviteFicha::veioDaFicha('/app/ganhe-saldo?utm_source=fichadoimovel'))->toBeFalse()
        ->and(ConviteFicha::veioDaFicha(str_replace('ganhe-saldo', 'perfil', $url)))->toBeFalse();
});

it('permite desligar a indicação e só anuncia a campanha em modo teste', function () {
    foreach (['desligada', 'invalida'] as $modo) {
        config(['app.ficha_indicacao' => $modo]);
        expect(ConviteFicha::para('previa'))->toBeNull();
        $this->get('/')->assertOk()->assertDontSee('data-convite-ficha=')->assertDontSee('css/convite-ficha.css');
    }
    config(['app.ficha_indicacao' => 'teste']);
    $this->get('/solucoes/imoveis')->assertOk()
        ->assertSee('fichadoimovel.com.br/experimentar?origem=oficialdata')
        ->assertSee('7 dias')->assertSee('leitura grátis');
    expect(ConviteFicha::para('leitura')['descricao'])->not->toContain('leitura grátis');
});

it('leva só a origem comercial sem dados de quem pesquisou nem parâmetros da página', function () {
    $this->get('/imobiliarias?origem=externa&cpf=11144477735&utm_content=qualquer')
        ->assertSee('href="https://fichadoimovel.com.br/?utm_source=oficialdata&amp;utm_medium=indicacao&amp;utm_campaign=imobiliaria&amp;utm_content=imobiliarias"', false);
    expect(ConviteFicha::para('desconhecida'))->toBeNull();
    foreach (['caso', 'imobiliarias', 'imoveis', 'previa', 'bens', 'matricula', 'leitura'] as $origem) {
        $url = ConviteFicha::para($origem)['url'];
        expect(parse_url($url, PHP_URL_HOST))->toBe('fichadoimovel.com.br');
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        expect($params)->toBe(['utm_source' => 'oficialdata', 'utm_medium' => 'indicacao', 'utm_campaign' => 'imobiliaria', 'utm_content' => $origem]);
    }
});

it('só sugere a compra com matrícula encontrada ou PDF entregue e não duplica o card de leitura', function () {
    $pdf = ['chave' => 'registradores_certidao', 'comprovante_url' => '/arquivo-exemplo'];
    $previa = ['chave' => 'pesquisa_previa_bens', 'listas' => [['linhas' => ['Matrícula 123'], 'acoes' => []]]];
    expect(ConviteFicha::origemResultado($pdf))->toBe('matricula')
        ->and(ConviteFicha::origemResultado($pdf + ['leitura_matricula' => ['resultado_id' => 1]]))->toBeNull()
        ->and(ConviteFicha::origemResultado(['chave' => 'registradores_matricula']))->toBeNull()
        ->and(ConviteFicha::origemResultado($previa))->toBe('previa')
        ->and(ConviteFicha::origemResultado(['chave' => 'pesquisa_previa_bens', 'listas' => []]))->toBeNull()
        ->and(ConviteFicha::origemResultado(['chave' => 'outra'] + $pdf))->toBeNull();

    $html = view('autenticado.consulta.partials._leitura-matricula', ['leitura' => null, 'resultadoId' => 18])->render();
    expect($html)->toContain('data-leitura-pedir=', 'data-convite-ficha="matricula"', '/produtos/posso-comprar?', 'data-dispensar-ficha');
});

it('preserva ações da OficialData e oferece o kit depois da leitura concluída, inclusive por AJAX', function () {
    $user = User::factory()->create(['is_admin' => true, 'name' => 'Marina Silva']);
    $membro = app(AccountService::class)->ensureForOwner($user);
    $leitura = MatriculaLeitura::create([
        'account_id' => $membro->account_id, 'user_id' => $user->id, 'arquivo_path' => 'teste/matricula.pdf',
        'arquivo_sha256' => hash('sha256', 'teste'), 'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'origem' => 'bens',
        'leitura' => ['imovel' => ['matricula' => '48.213', 'cartorio' => 'Cartório de exemplo'], 'proprietarios_atuais' => [], 'cadeia' => [], 'onus_vigentes' => []],
    ]);
    $url = route('app.matricula.leituras.show', $leitura);
    $this->actingAs($user)->get($url)->assertOk()->assertSee('js/convite-ficha.js')->assertSee('Baixar leitura (PDF)')
        ->assertSee('data-convite-ficha="leitura"', false)->assertSee('/produtos/kit-da-escritura?')->assertDontSee('/experimentar');
    $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('data-convite-ficha="leitura"', false)->assertDontSee('js/convite-ficha.js');
    foreach ([MatriculaLeitura::STATUS_PROCESSANDO, MatriculaLeitura::STATUS_FALHOU, MatriculaLeitura::STATUS_ILEGIVEL] as $status) {
        $leitura->update(['status' => $status]);
        $this->get($url)->assertOk()->assertDontSee('data-convite-ficha=');
    }
});

it('aparece uma vez no acervo com matrícula e fica de fora quando o alvo só tem veículo', function () {
    config(['busca_bens.acervo_publico' => true]);
    $user = User::factory()->create(['is_admin' => true, 'name' => 'Marina Silva']);
    $alvo = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11144477735', 'razao_social' => 'Pessoa Exemplo',
    ]);
    $dados = ['user_id' => $user->id, 'cliente_id' => $alvo->cliente_id, 'participante_id' => $alvo->id,
        'alvo_tipo' => 'participante', 'alvo_documento' => $alvo->documento, 'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO, 'consultado_em' => now()];
    BemEncontrado::create($dados + ['tipo' => Bem::TIPO_VEICULO, 'identificador' => 'ABC1D23', 'fonte' => 'placa']);
    $url = route('app.bens.alvo', ['tipo' => 'participante', 'id' => $alvo->id]);
    $this->actingAs($user)->get($url)->assertOk()->assertSee('ABC1D23')->assertDontSee('data-convite-ficha=');
    foreach ([Bem::TIPO_IMOVEL_MATRICULADO, Bem::TIPO_IMOVEL_RURAL] as $i => $tipo) {
        BemEncontrado::create($dados + ['tipo' => $tipo, 'identificador' => 'registro-'.$i, 'fonte' => 'pesquisa_previa_bens',
            'detalhes' => ['matricula' => '4821'.$i, 'cartorio' => '1º Registro de Imóveis']]);
    }
    $html = $this->get($url)->assertOk()->assertSee('data-convite-ficha="bens"', false)
        ->assertSee('data-dispensar-ficha')->getContent();
    expect(substr_count($html, 'data-convite-ficha='))->toBe(1);
});
