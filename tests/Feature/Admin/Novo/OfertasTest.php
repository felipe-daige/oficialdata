<?php

use App\Models\ConsultaKit;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\ConsultaPerguntaSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
});

/**
 * Nomes dos campos dos formulários que postam em $acao (só o caminho conta: as telas antigas usam
 * caminho relativo, a nova usa route()). Com $dentroDe, só dentro do elemento com esse id.
 * O token CSRF e o marcador da gaveta ficam de fora: o resto tem de ser o mesmo nas duas telas.
 *
 * @return list<string>
 */
function ofertasCamposDoFormulario(string $html, string $acao, ?string $dentroDe = null): array
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);
    $caminho = parse_url($acao, PHP_URL_PATH);
    $nomes = [];
    $achou = false;
    foreach ($xpath->query(($dentroDe ? "//*[@id='{$dentroDe}']" : '').'//form') as $form) {
        if (parse_url($form->getAttribute('action'), PHP_URL_PATH) !== $caminho) {
            continue;
        }
        $achou = true;
        foreach ($xpath->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $form) as $campo) {
            $nomes[] = $campo->getAttribute('name');
        }
    }
    expect($achou)->toBeTrue("nenhum formulário para {$caminho}".($dentroDe ? " em #{$dentroDe}" : ''));
    $nomes = array_values(array_unique(array_diff($nomes, ['_token', '_gaveta'])));
    sort($nomes);

    return $nomes;
}

function ofertasTextoVisivel(string $html): string
{
    $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', $html);

    return html_entity_decode(strip_tags($html));
}

it('reúne planos, kits, perguntas e pautas, parâmetros e materiais', function () {
    $essencial = SubscriptionPlan::where('codigo', 'essencial')->firstOrFail();

    $resposta = $this->get(route('app.admin.ofertas'))->assertOk()
        ->assertSeeInOrder(['Planos', 'Kits', 'Perguntas e pautas', 'Parâmetros', 'Materiais comerciais'])
        ->assertSee('Essencial')
        ->assertSee('href="'.route('app.admin.ofertas', ['plano' => $essencial->id]).'"', false)
        ->assertSee('Comparar planos')
        ->assertSee('Depósito mínimo')
        ->assertDontSee('data-gaveta-aberta=', false)
        ->assertDontSee('admin-console.css');

    $texto = ofertasTextoVisivel($resposta->getContent());
    expect($texto)->not->toContain('—')->not->toContain(' · ');
});

it('protege a tela Ofertas', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get(route('app.admin.ofertas'))->assertForbidden();
    auth()->logout();
    $this->get(route('app.admin.ofertas'))->assertRedirect();
});

it('abre o plano em gaveta larga com os mesmos campos da edição antiga e volta para Ofertas', function () {
    $plano = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $acao = route('app.admin.planos.update', $plano->id);
    $url = route('app.admin.ofertas', ['plano' => $plano->id]);

    $nova = $this->get($url)->assertOk()->assertSee('data-gaveta-aberta="editar-plano"', false)
        ->assertSee('<dialog class="adm-gaveta larga" id="editar-plano"', false)->getContent();
    $antiga = $this->get(route('app.admin.planos.edit', $plano->id))->assertOk()->getContent();
    expect(ofertasCamposDoFormulario($nova, $acao, 'editar-plano'))->toBe(ofertasCamposDoFormulario($antiga, $acao));

    $dados = [
        '_gaveta' => 'editar-plano', 'nome' => 'Profissional novo', 'preco_mensal_reais' => '109', 'preco_anual_reais' => '1090',
        'saldo_incluso_reais' => '0', 'faixa_slug' => $plano->faixa_slug, 'frequencia_padrao_dias' => '30',
        'profundidade_auto_monitor' => 'cadastral', 'assentos_inclusos' => '2', 'rollover_cap_multiplicador' => '1',
        'ordem' => (string) $plano->ordem, 'is_active' => '1', 'cap_frequencia_minima_dias' => '30',
    ];
    $this->from($url)->post($acao, $dados)->assertRedirect(route('app.admin.ofertas'))->assertSessionHas('status');
    expect($plano->fresh()->nome)->toBe('Profissional novo');

    // Erro de validação volta para a URL do plano e reabre a mesma gaveta.
    $this->from($url)->post($acao, ['nome' => ''] + $dados)->assertRedirect($url)->assertSessionHasErrors('nome');
    $this->get($url)->assertSee('data-gaveta-aberta="editar-plano"', false);

    // Plano fora da vitrine não abre, nem pela tela nova.
    $interno = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();
    $this->get(route('app.admin.ofertas', ['plano' => $interno->id]))->assertNotFound();
});

it('lista os kits e abre criar e editar em gaveta com os campos antigos', function () {
    // As fontes do kit precisam estar prontas, como em ConsultaKitsTest; nada sai para a rede.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    $kit = ConsultaKit::create([
        'nome' => 'Kit Ofertas', 'slug' => 'kit-ofertas', 'fontes' => ['certidao_stj', 'certidao_trf'],
        'desconto_percentual' => 10, 'ativo' => true, 'ordem' => 1,
    ]);
    $pessoal = ConsultaKit::create([
        'user_id' => User::factory()->create()->id, 'nome' => 'Meu plano', 'slug' => 'meu-plano',
        'fontes' => ['certidao_stj'], 'desconto_percentual' => 0, 'ativo' => true, 'ordem' => 1,
    ]);

    $this->get(route('app.admin.ofertas'))->assertSee('1 kit');
    $this->get(route('app.admin.ofertas', ['gaveta' => 'kits']))->assertOk()
        ->assertSee('<dialog class="adm-gaveta larga" id="kits"', false)
        ->assertSee('Kit Ofertas')->assertDontSee('Meu plano')
        ->assertSee('href="'.route('app.admin.ofertas', ['kit' => $kit->id]).'"', false)
        ->assertSee('href="'.route('app.admin.ofertas', ['kit' => 'novo']).'"', false);

    $novo = $this->get(route('app.admin.ofertas', ['kit' => 'novo']))->assertOk()
        ->assertSee('data-gaveta-aberta="editar-kit"', false)->getContent();
    $antigoNovo = $this->get(route('app.admin.kits.novo'))->assertOk()->getContent();
    expect(ofertasCamposDoFormulario($novo, route('app.admin.kits.store'), 'editar-kit'))
        ->toBe(ofertasCamposDoFormulario($antigoNovo, route('app.admin.kits.store')));

    $editar = $this->get(route('app.admin.ofertas', ['kit' => $kit->id]))->assertOk()->getContent();
    $antigo = $this->get(route('app.admin.kits.edit', $kit->id))->assertOk()->getContent();
    expect(ofertasCamposDoFormulario($editar, route('app.admin.kits.update', $kit->id), 'editar-kit'))
        ->toBe(ofertasCamposDoFormulario($antigo, route('app.admin.kits.update', $kit->id)));
    expect($editar)->toContain('action="'.route('app.admin.kits.destroy', $kit->id).'"');

    $this->get(route('app.admin.ofertas', ['kit' => $pessoal->id]))->assertNotFound();

    $this->post(route('app.admin.kits.update', $kit->id), [
        '_gaveta' => 'editar-kit', 'nome' => 'Kit Ofertas 2', 'fontes' => ['certidao_stj', 'certidao_trf'],
        'desconto_percentual' => 10, 'ordem' => 1, 'ativo' => 1, 'publico' => 'todos',
    ])->assertRedirect(route('app.admin.ofertas', ['gaveta' => 'kits']))->assertSessionHas('status');
    expect($kit->fresh()->nome)->toBe('Kit Ofertas 2');

    $this->post(route('app.admin.kits.destroy', $kit->id), ['_gaveta' => 'editar-kit'])
        ->assertRedirect(route('app.admin.ofertas', ['gaveta' => 'kits']));
    expect(ConsultaKit::find($kit->id))->toBeNull();

    // Sem o marcador da gaveta, a tela antiga segue voltando para a lista antiga.
    $this->post(route('app.admin.kits.store'), [
        'nome' => 'Kit Antigo', 'fontes' => ['certidao_stj', 'certidao_trf'],
        'desconto_percentual' => 0, 'ordem' => 1, 'ativo' => 1, 'publico' => 'todos',
    ])->assertRedirect(route('app.admin.kits.index'));
});

it('lista perguntas e pautas e abre os editores em gaveta com os campos antigos', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    $pergunta = App\Models\ConsultaPergunta::firstOrFail();
    $pauta = App\Models\ConsultaPauta::firstOrFail();

    $this->get(route('app.admin.ofertas', ['gaveta' => 'perguntas']))->assertOk()
        ->assertSee('<dialog class="adm-gaveta larga" id="perguntas"', false)
        ->assertSee($pauta->rotulo)->assertSee($pergunta->rotulo)
        ->assertSee('Derivadas do catálogo')
        ->assertSee(e(route('app.admin.ofertas', ['pergunta' => 'novo', 'corrigir' => 'certidoes_tjgo_outras'])), false)
        ->assertSee('href="'.route('app.admin.ofertas', ['pauta' => 'nova']).'"', false);

    $pares = [
        [['pergunta' => $pergunta->id], 'editar-pergunta', route('app.admin.perguntas.update', $pergunta->id), route('app.admin.perguntas.edit', $pergunta->id)],
        [['pergunta' => 'novo'], 'editar-pergunta', route('app.admin.perguntas.store'), route('app.admin.perguntas.novo')],
        [['pauta' => $pauta->id], 'editar-pauta', route('app.admin.perguntas.pautas.update', $pauta->id), route('app.admin.perguntas.pautas.edit', $pauta->id)],
        [['pauta' => 'nova'], 'editar-pauta', route('app.admin.perguntas.pautas.store'), route('app.admin.perguntas.pautas.nova')],
    ];
    foreach ($pares as [$query, $gaveta, $acao, $antiga]) {
        $nova = $this->get(route('app.admin.ofertas', $query))->assertOk()
            ->assertSee('data-gaveta-aberta="'.$gaveta.'"', false)->getContent();
        expect(ofertasCamposDoFormulario($nova, $acao, $gaveta))
            ->toBe(ofertasCamposDoFormulario($this->get($antiga)->assertOk()->getContent(), $acao));
    }

    $d = app(App\Services\Advocacia\CatalogoPerguntas::class)->de('certidoes_tjgo_outras');
    $this->get(route('app.admin.ofertas', ['pergunta' => 'novo', 'corrigir' => 'certidoes_tjgo_outras']))
        ->assertSee('value="certidoes_tjgo_outras"', false)->assertSee($d->texto)->assertSee('sobrescreve');

    $this->post(route('app.admin.perguntas.pautas.update', $pauta->id), [
        '_gaveta' => 'editar-pauta', 'chave' => $pauta->chave, 'rotulo' => 'Pauta revista',
        'perguntas' => ['quem_e', 'processos_{uf}'], 'ativo' => '1',
    ])->assertRedirect(route('app.admin.ofertas', ['gaveta' => 'perguntas']))->assertSessionHas('status');
    expect($pauta->fresh()->rotulo)->toBe('Pauta revista');

    $url = route('app.admin.ofertas', ['pergunta' => 'novo']);
    $this->from($url)->post(route('app.admin.perguntas.store'), [
        '_gaveta' => 'editar-pergunta', 'chave' => 'teste_eixo', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'outros', 'cobertura' => 'nacional',
    ])->assertRedirect($url)->assertSessionHasErrors('eixo');
    $this->get($url)->assertSee('data-gaveta-aberta="editar-pergunta"', false);

    $this->post(route('app.admin.perguntas.destroy', $pergunta->id), ['_gaveta' => 'editar-pergunta'])
        ->assertRedirect(route('app.admin.ofertas', ['gaveta' => 'perguntas']));
    $this->post(route('app.admin.perguntas.pautas.destroy', $pauta->id), ['_gaveta' => 'editar-pauta'])
        ->assertRedirect(route('app.admin.ofertas', ['gaveta' => 'perguntas']));
});

it('edita os parâmetros comerciais em gaveta pelas rotas de sempre', function () {
    $acao = route('app.admin.comercial.update', 'minimum_deposit');
    $tela = $this->get(route('app.admin.ofertas'))->assertOk()
        ->assertSee('id="parametro-minimum_deposit"', false)
        ->assertSee('id="parametro-celular_obrigatorio"', false)
        ->assertSee('id="parametro-custo_api_repasse_cartorio"', false)
        ->assertDontSee('id="parametro-mapas_teto_mensal_reais"', false)
        ->assertSee('Prévia com os valores em uso')
        ->getContent();
    expect(ofertasCamposDoFormulario($tela, $acao, 'parametro-minimum_deposit'))
        ->toBe(ofertasCamposDoFormulario($this->get(route('app.admin.comercial.index'))->getContent(), $acao));

    $this->from(route('app.admin.ofertas'))->post($acao, ['_gaveta' => 'parametro-minimum_deposit', 'valor' => '150'])
        ->assertRedirect(route('app.admin.ofertas'));
    $tela = $this->get(route('app.admin.ofertas'))->assertSee('Customizado')->getContent();
    expect($tela)->toContain('action="'.route('app.admin.comercial.reset', 'minimum_deposit').'"');

    $this->from(route('app.admin.ofertas'))->post($acao, ['_gaveta' => 'parametro-minimum_deposit', 'valor' => '-1'])
        ->assertRedirect(route('app.admin.ofertas'))->assertSessionHasErrors('valor');
    $this->get(route('app.admin.ofertas'))->assertSee('data-gaveta-aberta="parametro-minimum_deposit"', false);
});

it('mostra os valores órfãos com o remover de hoje', function () {
    // Antes da primeira requisição: o serviço guarda os valores gravados na instância.
    DB::table('comercial_parametros')->insert(['chave' => 'preco_antigo', 'valor' => '3', 'created_at' => now(), 'updated_at' => now()]);

    $this->get(route('app.admin.ofertas'))->assertOk()
        ->assertSee('1 valor órfão')
        ->assertSee('id="parametros-orfaos"', false)
        ->assertSee('preco_antigo')
        ->assertSee('action="'.route('app.admin.comercial.orfaos.limpar', 'preco_antigo').'"', false);

    $this->from(route('app.admin.ofertas'))->post(route('app.admin.comercial.orfaos.limpar', 'preco_antigo'))
        ->assertRedirect(route('app.admin.ofertas'));
    expect(DB::table('comercial_parametros')->where('chave', 'preco_antigo')->exists())->toBeFalse();
});

it('mostra o comparativo de planos só quando a gaveta é pedida', function () {
    $this->get(route('app.admin.ofertas'))->assertViewHas('comparativo', null)
        ->assertSee('href="'.route('app.admin.ofertas', ['gaveta' => 'comparativo']).'"', false);

    $this->get(route('app.admin.ofertas', ['gaveta' => 'comparativo', 'dias' => 60]))->assertOk()
        ->assertSee('<dialog class="adm-gaveta larga" id="comparativo"', false)
        ->assertSee('Clientes por economia possível')
        ->assertSee('Nenhum cliente fez consultas nos últimos 60 dias.');
});

it('lista os materiais comerciais com o link de baixar', function () {
    $raiz = sys_get_temp_dir().'/ofertas-materiais-'.uniqid();
    File::ensureDirectoryExists($raiz.'/propostas-api');
    File::put($raiz.'/propostas-api/Proposta-Comercial-OficialData-2026-12-01.pdf', '%PDF-1.4');
    config()->set('marketing.materiais.raiz', $raiz);

    try {
        $this->get(route('app.admin.ofertas'))->assertOk()
            ->assertSee('Proposta comercial')
            ->assertSee(e(route('app.marketing.materiais.baixar', ['arquivo' => 'propostas-api/Proposta-Comercial-OficialData-2026-12-01.pdf'])), false)
            ->assertSee('href="'.route('app.marketing.materiais').'"', false);
    } finally {
        File::deleteDirectory($raiz);
    }
});

it('mantém as telas antigas de Ofertas no ar até a Entrega 4', function () {
    foreach (['app.admin.planos.index', 'app.admin.kits.index', 'app.admin.perguntas.index', 'app.admin.comercial.index', 'app.admin.comparativo-planos'] as $rota) {
        $this->get(route($rota))->assertOk();
    }
});
