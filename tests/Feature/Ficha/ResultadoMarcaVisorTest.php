<?php

use App\Models\AccountSubscription;
use App\Models\FichaPedido;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Ficha\MarcaImobiliaria;
use App\Support\Ficha\PaginasPdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Tela do resultado (Felipe, 16/12/2026): o relatório completo aberto ao lado, em páginas; um botão abre o relatório da Ficha
 * e outro gera o relatório com a marca da empresa. A marca é liberada para todos; sem plano, o PDF com ela é pago.
 */

function rmConta(?string $plano = null, string $email = 'imob@exemplo.com', float $saldo = 0): User
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email, 'name' => 'Imob', 'cpf' => '52998224725', 'credits' => $saldo]);
    app(AccountService::class)->ensureForOwner($u);
    if ($plano !== null) {
        $p = SubscriptionPlan::where('codigo', $plano)->firstOrFail();
        AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $p->id, 'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
            'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_'.$u->id, 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    }

    return $u->fresh();
}

/** O PDF que a Ficha entrega na consulta de pessoa: o laudo dela na frente e o original do órgão atrás. */
function rmPdf(): string
{
    return Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Certidão trabalhista. Ficha do Imóvel. Autenticidade fichadoimovel.com.br/v/rel-1</p>'
        .'<div style="page-break-before: always"></div><p>PODER JUDICIÁRIO. JUSTIÇA DO TRABALHO. Certidão negativa de débitos trabalhistas.</p>')->output();
}

function rmPedido(User $u, string $produto = 'documento-certidao-trabalhista'): FichaPedido
{
    $caminho = 'ficha/pdfs/'.Str::random(8).'.pdf';
    Storage::disk('local')->put($caminho, rmPdf());

    return FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => FichaPedido::PRONTO,
        'valor' => 4.9, 'protocolo_oficialdata' => 900, 'arquivo_path' => $caminho, 'pdf_expira_em' => now()->addMonths(6), 'pago_em' => now(),
        'dados' => ['tipo' => 'documento', 'documento' => 'certidao-trabalhista', 'uf' => 'SP', 'pessoa' => ['documento' => '63112970000107', 'nome' => 'EMPRESA EXEMPLO LTDA'],
            'motor' => ['resultado' => ['pessoas' => [['documento' => '63112970000107', 'nome' => 'EMPRESA EXEMPLO LTDA', 'papel' => 'pessoa', 'consultada' => true,
                'fontes' => [['chave' => 'cndt', 'rotulo' => 'CNDT (débitos trabalhistas)', 'grupo' => 'trabalhista', 'situacao' => 'negativa',
                    'status_texto' => 'Código 1/2026 · emitida em 16/12/2026 · vale até 14/06/2027']], 'processos' => [], 'protestos' => []]]]]]]);
}

function rmMarcaNaApi(int $status = 200): void
{
    Http::fake(['motor.teste/v1/documentos/900/marca' => Http::response($status === 200 ? rmPdf() : ['erro' => 'x'], $status, ['Content-Type' => $status === 200 ? 'application/pdf' : 'application/json'])]);
}

beforeEach(function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    Storage::fake('local');
    Notification::fake();
    Http::preventStrayRequests();
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok', 'app.ficha_marca_preco' => 4.90]);
    $this->h = 'https://fichadoimovel.com.br';
});

it('as páginas do PDF: o laudo da Ficha e o original do órgão, cada um com a sua imagem', function () {
    $p = rmPedido(rmConta());

    expect(PaginasPdf::de($p))->toBe([['n' => 1, 'tipo' => 'ficha'], ['n' => 2, 'tipo' => 'original']]);
    $png = $this->get($this->h.'/pedidos/'.$p->token.'/pagina/2')->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent();
    expect(substr($png, 0, 4))->toBe("\x89PNG")->and(getimagesizefromstring($png)[0])->toBe(1400);
    $this->get($this->h.'/pedidos/'.$p->token.'/pagina/3')->assertNotFound();
    $this->get($this->h.'/pedidos/'.$p->token.'/pagina/0')->assertNotFound();
});

it('a certidão abre com o relatório completo ao lado, em páginas, sem o PDF do navegador, e com os dois botões', function () {
    $u = rmConta();
    $p = rmPedido($u);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('t-visor t-visor--lado', false)->assertSee('data-aba="ficha"', false)->assertSee('data-visor-aba="ficha"', false)
        ->assertSee('/pedidos/'.$p->token.'/pagina/2', false)->assertSee('Pagamento e dados do pedido')->assertDontSee('Voltar aos pedidos')
        // O nome do PDF nosso leva a palavra da logo (Felipe, 16/12/2026).
        ->assertSee('Relatório <span class="t-marca-nome"><span class="fi-sr">ficha</span><svg class="fi-logo-palavra"', false)
        ->assertSee('o relatório FichaDoImovel com o documento original no fim')->assertDontSee('elatório da Ficha')->assertDontSee('fichadoimovel</')
        // O relatório abre com todas as páginas, incluindo o original.
        ->assertSeeInOrder(['data-visor-aba="ficha"', 'data-visor-aba="original"'], false)
        ->assertSeeInOrder(['data-tipo="ficha" data-n="1">', 'data-tipo="original" data-n="2">'], false)
        ->assertDontSee('<iframe', false)->assertDontSee('data-ver="pdf"', false)->getContent();
    $dados = json_decode(Str::before(Str::after($html, 'id="ficha-dados">'), '</script>'), true);
    expect($dados['comVisor'])->toBeTrue()->and($dados['marcaPdf'])->toBe(['gratis' => false, 'preco' => 'R$ 4,90', 'pronto' => null]);
    // Sem marca salva, a janela traz o formulário que volta a este pedido.
    expect($html)->toContain('name="pedido" value="'.$p->codigo().'"')->not->toContain('—');
});

it('sem plano: gerar com a marca cobra uma vez do saldo, guarda o PDF e não cobra de novo', function () {
    $u = rmConta(null, saldo: 10);
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u);
    rmMarcaNaApi();

    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertOk()->assertJsonPath('url', $p->naArea().'/marca.pdf');
    expect((float) $u->fresh()->credits)->toBe(5.1);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/documentos/900/marca' && $r['marca_cliente']['nome'] === 'Casa Alta Imóveis');
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo().'/marca.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // De novo: o mesmo PDF, sem cobrar e sem pedir à OficialData.
    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertOk();
    Http::assertSentCount(1);
    // Trocou a logo: gera de novo, sem cobrar outra vez.
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis', 'contato' => 'CRECI 1-J'], null);
    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertOk();
    expect((float) $u->fresh()->credits)->toBe(5.1);
    Http::assertSentCount(2);
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('Abrir o PDF com a minha marca');
});

it('sem saldo: não gera, não pede à OficialData e diz como resolver', function () {
    $u = rmConta();
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u);
    rmMarcaNaApi();

    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertStatus(422)
        ->assertJsonPath('acao.rotulo', 'Adicionar saldo')->assertJsonPath('erro', fn ($e) => str_contains($e, 'R$ 4,90'));
    Http::assertNothingSent();
});

it('no plano: sem custo', function () {
    $u = rmConta('ficha_corretor');
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u);
    rmMarcaNaApi();

    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertOk();
    expect((float) $u->fresh()->credits)->toBe(0.0);
});

it('a OficialData falhou: o valor volta e nada fica marcado como pago', function () {
    $u = rmConta(null, saldo: 10);
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u);
    rmMarcaNaApi(500);

    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertStatus(422)->assertJsonPath('erro', fn ($e) => str_contains($e, 'Nada foi cobrado'));
    expect((float) $u->fresh()->credits)->toBe(10.0)->and(data_get($p->fresh()->dados, 'marca_pdf.pago'))->toBeNull();
});

it('sem marca salva, pede para salvar; salvar sem plano volta ao pedido com a janela aberta', function () {
    $u = rmConta(null, saldo: 10);
    $p = rmPedido($u);

    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertStatus(422)->assertJsonPath('erro', 'Salve a sua marca antes de gerar.');
    $this->actingAs($u)->post($this->h.'/app/plano/marca', ['nome' => 'Casa Alta Imóveis', 'pedido' => $p->codigo()])->assertRedirect($this->h.'/app/pedido/'.$p->codigo().'#marca');
    expect(app(MarcaImobiliaria::class)->da($u)['nome'])->toBe('Casa Alta Imóveis');
});

it('outra conta não gera nem baixa; relatório e pedido sem PDF não têm o botão', function () {
    $u = rmConta(null, saldo: 10);
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u);
    $outra = rmConta(null, 'outra@exemplo.com', 10);

    $this->actingAs($outra)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertNotFound();
    $this->actingAs($outra)->get($this->h.'/app/pedido/'.$p->codigo().'/marca.pdf')->assertNotFound();
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo().'/marca.pdf')->assertNotFound();

    $p->update(['arquivo_path' => null]);
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertDontSee('data-marca ', false)->assertDontSee('data-visor', false);
});

/* Etapa 2 (16/12/2026): o botão ao lado de todo "Baixar", em todo relatório; o documento do cartório fica sem marca. */

it('relatório: o botão fica ao lado do Baixar e na ficha simples, e gerar pede o relatório de novo com a marca', function () {
    $u = rmConta(null, saldo: 10);
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u, 'posso-comprar');
    $p->update(['dados' => ['modo' => 'compra', 'imovel' => ['matricula' => '48213', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA SOUZA PRADO', 'nascimento' => '1971-03-14']]]]);
    Http::fake(['motor.teste/v1/relatorios/900/marca' => Http::response(rmPdf(), 200, ['Content-Type' => 'application/pdf'])]);

    // Sem a tela do resultado (só a ficha simples), o botão fica ao lado do "Baixar o PDF" dela.
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('Baixar o PDF')->assertSee('href="#marca"  data-marca-abrir', false)->assertSee('data-marca data-gerar=', false);
    // Com a tela, ao lado do "Baixar" do topo.
    $cert = rmPedido($u);
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$cert->codigo())->assertOk()->assertSee('class="t-baixar t-baixar--marca" data-marca-abrir', false);
    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertOk();
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/relatorios/900/marca' && $r['marca_cliente']['nome'] === 'Casa Alta Imóveis');
    expect((float) $u->fresh()->credits)->toBe(5.1);
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('Abrir com a minha marca')
        ->assertSee('href="'.$p->naArea().'/marca.pdf" target="_blank"', false);
});

it('documento do cartório não ganha o botão da marca', function () {
    $u = rmConta(null, saldo: 10);
    app(MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis'], null);
    $p = rmPedido($u, 'documento-matricula');

    // (O texto do botão está no molde da tela; quem decide se ele aparece é o servidor, com `marcaPdf`.)
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertDontSee('t-baixar--marca', false)
        ->assertDontSee('data-marca-abrir', false)->assertDontSee('data-marca data-gerar=', false)->assertSee('"marcaPdf":false', false);
    $this->actingAs($u)->postJson($this->h.'/app/pedido/'.$p->codigo().'/marca')->assertStatus(422);
    Http::assertNothingSent();
});

it('laudo de várias folhas: todas são do relatório até a do validador; o resto é do órgão (pedido 8, 16/12/2026)', function () {
    $u = rmConta();
    $p = rmPedido($u, 'documento-processos');
    Storage::disk('local')->put($p->arquivo_path, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Onde procuramos. TJAP, TJBA.</p>'
        .'<div style="page-break-before: always"></div><p>Busca pelo CNPJ. Autenticidade fichadoimovel.com.br/v/rel-1</p>'
        .'<div style="page-break-before: always"></div><p>PODER JUDICIARIO. Certidao de acoes trabalhistas.</p>'
        .'<div style="page-break-before: always"></div><p>Tribunal Regional. Certidao.</p>')->output());

    expect(array_column(PaginasPdf::de($p), 'tipo'))->toBe(['ficha', 'ficha', 'original', 'original']);
});

it('o QR do PDF da Ficha sai no verde dela; o da OficialData, no navy de sempre', function () {
    $paleta = fn (string $uri) => substr(base64_decode(substr($uri, strlen('data:image/png;base64,'))), 0, 200);
    expect($paleta(App\Support\QrCode::pngDataUri('https://fichadoimovel.com.br/v/x', 4, 4, App\Support\Ficha\MarcaFicha::TINTA)))->toContain("\x09\x25\x18")
        ->and($paleta(App\Support\QrCode::pngDataUri('https://oficialdata.com.br/v/x')))->toContain("\x14\x29\x4a")->not->toContain("\x09\x25\x18");

    $html = view('reports.relatorio._editorial-fecho', ['hashEditorial' => 'ABC123', 'marcaPdf' => App\Support\Reports\MarcaPdf::ficha(7)])->render();
    preg_match('#src="(data:image/png;base64,[^"]+)"#', $html, $m);
    expect($paleta($m[1]))->toContain("\x09\x25\x18");
});

it('a trabalhista abre só a ficha da conta e oculta o documento no link público', function ($doc, $tipo, $mascara) {
    $u = rmConta();
    $p = rmPedido($u);
    $dados = $p->dados;
    $dados['pessoa']['documento'] = $doc;
    $p->update(['dados' => $dados]);
    $atributos = ['documento' => $doc, 'nome' => 'Exemplo', 'tipo' => $tipo];
    App\Models\FichaPessoa::create(['user_id' => User::factory()->create()->id] + $atributos);
    $ler = fn ($html) => json_decode(Str::before(Str::after($html, 'id="ficha-dados">'), '</script>'), true);
    $this->actingAs($u);
    $this->get($p->naArea())->assertOk()->assertDontSee('data-identificacoes');
    $alvo = App\Models\FichaPessoa::create(['user_id' => $u->id] + $atributos);
    $html = $this->get($p->naArea())->assertOk()->assertDontSee($doc)->getContent();
    $tela = $ler($html);
    expect($tela['veredito'])->toBe('nada')
        ->and($html)->toContain('href="'.$this->h.'/app/pessoas/'.$alvo->id.'"', $mascara, 'Ver ficha');
    auth()->logout();
    $publico = $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertDontSee($doc)->getContent();
    expect($publico)->not->toContain('data-identificacoes', '/app/pessoas/'.$alvo->id);
})->with([
    ['63112970000107', 'PJ', 'CNPJ ••.112.970/0001-••'],
    ['11144477735', 'PF', 'CPF •••.444.777-••'],
]);

it('mostra os seis registros de Sanções e mantém o anexo do CNJ separado do relatório', function () {
    $p = rmPedido($u = rmConta(), 'documento-sancoes');
    $dados = $p->dados;
    $dados['documento'] = 'sancoes';
    $fontes = ['ceis' => 'CEIS', 'cnep' => 'CNEP', 'improbidade' => 'CNJ', 'sit_trabalho_escravo' => 'MTE', 'ofac_sancoes' => 'OFAC', 'onu_sancoes' => 'ONU'];
    $linhas = [];
    $html = '<p>Comprovantes de consulta</p>';
    foreach ($fontes as $chave => $nome) {
        $linhas[] = ['chave' => $chave, 'rotulo' => $nome, 'situacao' => 'negativa'];
        $html .= '<p>'.$nome.' 17/12/2026 22:54:2'.count($linhas).($nome === 'CNJ' ? ' Documento em anexo' : '').'</p>';
    }
    $dados['motor']['resultado']['pessoas'][0]['fontes'] = $linhas;
    $p->update(['dados' => $dados]);
    Storage::disk('local')->put($p->arquivo_path, Barryvdh\DomPDF\Facade\Pdf::loadHTML($html.'<p>fichadoimovel.com.br/v/teste</p><p style="page-break-before:always">CNJ</p>')->output());

    $resposta = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk();
    $resposta->assertSee('data-cheia-aba="original"', false)
        ->assertSee('aria-label="Próxima página"', false)->assertSee('aria-label="Aumentar zoom"', false)
        ->assertSee('data-visor-aba="ficha" aria-pressed="true"', false)
        ->assertSee('data-visor-aba="original" aria-pressed="false"', false)
        ->assertSee('data-registros hidden', false)
        ->assertSee('Comprovantes das consultas')->assertSee('6 fontes consultadas')
        ->assertSeeInOrder(['22:54:21', '22:54:22', '22:54:23', 'aria-label="Ver documento original — CNJ"', '22:54:24', '22:54:25', '22:54:26'], false);
    expect(substr_count($resposta->getContent(), 'data-ver-anexo'))->toBe(1);
    Http::assertNothingSent();
});

it('mantém os registros mesmo sem originais ou horário no PDF antigo', function () {
    $p = rmPedido($u = rmConta(), 'documento-sancoes');
    $dados = $p->dados;
    $dados['documento'] = 'sancoes';
    $dados['motor']['resultado']['pessoas'][0]['fontes'] = [
        ['chave' => 'ceis', 'rotulo' => 'CEIS', 'situacao' => 'negativa'],
        ['chave' => 'cnep', 'rotulo' => 'CNEP', 'situacao' => 'nao_respondeu'],
    ];
    $p->update(['dados' => $dados]);
    Storage::disk('local')->put($p->arquivo_path, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>fichadoimovel.com.br/v/teste</p>')->output());

    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('2 fontes consultadas')->assertSee('Horário não registrado')->assertSee('Sem resposta')
        ->assertSee('data-visor-aba="original"', false)->assertDontSee('data-ver-anexo', false)
        ->assertDontSee('data-cheia-aba="original"', false);
});
