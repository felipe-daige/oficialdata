<?php

use App\Models\FichaPedido;
use App\Models\User;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\PedidoTela;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * As telas do pedido (16/12/2026): um endereço curto por pedido, o andamento ao vivo e o resultado em campos. O que elas não
 * podem fazer: abrir pedido de outra conta, mostrar CPF ou CNPJ, dar "nada consta" ao que ninguém respondeu.
 */

function ptConta(string $email = 'ana@exemplo.com'): User
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email]);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);

    return $u;
}

function ptPedido(User $u, array $dados = [], string $status = FichaPedido::PRONTO, string $produto = 'posso-comprar'): FichaPedido
{
    if ($status === FichaPedido::PRONTO) {
        Storage::disk('local')->put('arquivos/1/pt.pdf', '%PDF-1.4 ficha');
    }

    return FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status, 'valor' => 173.1, 'emolumento' => 44.1,
        'pago_em' => now(), 'protocolo_oficialdata' => 900, 'arquivo_path' => $status === FichaPedido::PRONTO ? 'arquivos/1/pt.pdf' : null, 'avisado_pronto_em' => $status === FichaPedido::PRONTO ? now() : null,
        'dados' => $dados + ['modo' => 'compra', 'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Campinas', 'uf' => 'SP'], 'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']]]]);
}

function ptFonte(string $tema, string $situacao): array
{
    return ['chave' => 'x', 'rotulo' => 'Fonte X', 'grupo' => 'processos', 'tema' => $tema, 'situacao' => $situacao, 'status_texto' => 'CPF 111.444.777-35'];
}

function ptLaudo(): array
{
    return ['semaforo' => 'amarelo', 'gatilhos' => [], 'paginas' => 12, 'laudo' => ['sinal' => ['cor' => 'amarelo', 'rotulo' => 'Atenção', 'titulo' => '1 ponto para resolver antes de assinar.', 'frase' => 'Veja.'],
        'perguntas' => [['icone' => 'perfil', 'pergunta' => 'Quem vende é o dono?', 'cor' => 'verde', 'resposta' => 'Sim, confere']],
        'pontos' => [['cor' => 'amarelo', 'titulo' => 'Há outro dono', 'detalhe' => ['Documento 111.444.777-35'], 'significa' => 'Todos assinam.', 'fazer' => 'Inclua.', 'icone' => 'equipe']],
        'lista' => [['titulo' => 'Certidão de IPTU', 'apoio' => '', 'quem' => 'Prefeitura', 'curto' => true]], 'imovel' => ['matricula' => '48213', 'endereco' => 'Rua A']],
        'pessoas' => [['nome' => 'MARIA DA SILVA', 'documento' => '11144477735', 'papel' => 'vendedor', 'consultada' => true, 'fontes' => [ptFonte('processos', 'nao_respondeu')], 'processos' => [], 'protestos' => []]]];
}

function ptJson(string $html): array
{
    expect(preg_match('#<script type="application/json" id="ficha-dados">(.*?)</script>#s', $html, $m))->toBe(1);

    return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok']);
    $this->h = 'https://fichadoimovel.com.br';
    Http::preventStrayRequests();
});

it('o endereço curto abre o pedido só para a conta dele', function () {
    $u = ptConta();
    $p = ptPedido($u, ['motor' => ['resultado' => ptLaudo()]]);
    expect($p->codigo())->toHaveLength(12)->and($p->naArea())->toBe($this->h.'/app/pedido/'.substr($p->token, 0, 12));

    $this->get($p->naArea())->assertRedirect($this->h.'/entrar');
    $this->actingAs(ptConta('outra@exemplo.com'))->get($p->naArea())->assertNotFound();
    $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee($p->codigo());
    // Código curto demais ou com curinga não chega à busca.
    $this->actingAs($u)->get($this->h.'/app/pedido/'.substr($p->token, 0, 11))->assertNotFound();
    $this->actingAs($u)->get($this->h.'/app/pedido/%25%25%25%25%25%25%25%25%25%25%25%25')->assertNotFound();
    // O link do e-mail leva o dono ao endereço curto; sem conta, segue abrindo.
    $this->actingAs($u)->get($this->h.'/pedidos/'.$p->token)->assertRedirect($this->h.'/app/relatorios/'.$p->token);
});

it('o resultado traz o laudo em campos, com o PDF na página e sem CPF', function () {
    $u = ptConta();
    $p = ptPedido($u, ['motor' => ['resultado' => ptLaudo()]]);
    $html = $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee('data-nome="resultado-compra"', false)->assertSee('js/ficha-telas/resultado-laudo.js', false)
        ->assertSee('/pedidos/'.$p->token.'/documento?ver=1', false)->assertSee('data-ver="pdf"', false)->assertDontSee('data-andamento', false)->getContent();
    $d = ptJson($html);

    expect($html)->not->toContain('111.444.777-35')->not->toContain('11144477735')->not->toContain('—')
        ->and($d['laudo']['sinal']['titulo'])->toBe('1 ponto para resolver antes de assinar.')->and($d['laudo']['pontos'][0]['detalhe'][0])->toContain('(documento no PDF)')
        ->and($d['pessoas'][0])->toMatchArray(['nome' => 'Maria da Silva', 'chave' => 'vendedor', 'semResposta' => 1])
        // Ninguém respondeu: nunca "nada consta".
        ->and($d['pessoas'][0]['temas']['processos'])->toBe(['cinza', 'Faltou resposta']);
});

it('pedido antigo, sem os campos novos, abre a ficha simples', function () {
    $u = ptConta();
    $p = ptPedido($u, ['motor' => ['resultado' => ['semaforo' => 'verde', 'gatilhos' => [], 'paginas' => 9]]]);
    $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee('data-tela="simples"', false)->assertSee('Baixar o PDF')->assertDontSee('id="ficha-dados"', false);
});

it('o PDF abre dentro da página com ver=1 e baixa sem ele', function () {
    $p = ptPedido(ptConta());
    expect($this->get($this->h.'/pedidos/'.$p->token.'/documento')->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($this->get($this->h.'/pedidos/'.$p->token.'/documento?ver=1')->assertOk()->headers->get('Content-Disposition'))->toStartWith('inline');
});

it('andamento: uma chamada serve várias abas, e a tela diz quantas consultas responderam', function () {
    $p = ptPedido(ptConta(), [], FichaPedido::EM_PRODUCAO);
    $consulta = fn (string $estado) => ['nome' => 'TJSP', 'etapa' => 'processos', 'grupo' => 'processos', 'tema' => 'processos', 'estado' => $estado, 'achou' => $estado === 'feita', 'pessoa' => 'MARIA DA SILVA', 'papel' => 'vendedor'];
    Http::fake(['motor.teste/*' => Http::response(['data' => [['status' => 'processando', 'etapa' => 'processos', 'andamento' => [
        'etapas' => [['chave' => 'identificacao', 'estado' => 'feita'], ['chave' => 'principal', 'estado' => 'feita'], ['chave' => 'processos', 'estado' => 'atual']], 'consultas' => [$consulta('feita'), $consulta('agora'), $consulta('fila')]]]]])]);

    $r = $this->getJson($this->h.'/pedidos/'.$p->token.'/andamento')->assertOk()->assertJson(['status' => 'producao', 'final' => false]);
    $this->getJson($this->h.'/pedidos/'.$p->token.'/andamento')->assertOk();
    Http::assertSentCount(1);

    $perguntas = collect($r->json('tela.perguntas'))->keyBy('pergunta');
    expect($perguntas['Quem vende tem dívidas ou processos?'])->toMatchArray(['estado' => 'correndo', 'onde' => 'perguntando aos tribunais, 1 de 3'])
        // Achado no meio do caminho não vira resposta: ela só sai inteira, no fim.
        ->and($perguntas['Quem vende tem dívidas ou processos?']['resposta'])->toBeNull()
        ->and($r->json('tela.total'))->toBe(3)->and($r->json('tela.respondidas'))->toBe(1)->and($r->json('tela.fita.0.a'))->toBeTrue();
});

it('andamento com a OficialData fora do ar não derruba a tela', function () {
    $p = ptPedido(ptConta(), [], FichaPedido::EM_PRODUCAO);
    Http::fake(['motor.teste/*' => Http::response([], 500)]);
    $this->getJson($this->h.'/pedidos/'.$p->token.'/andamento')->assertOk()->assertExactJson(['status' => 'producao', 'final' => false, 'tela' => null]);
});

it('quando o resultado chega, o pedido é acompanhado na hora e a tela recebe a chegada', function () {
    $p = ptPedido(ptConta(), [], FichaPedido::EM_PRODUCAO);
    Http::fake(fn ($r) => str_ends_with($r->url(), '/documento') ? Http::response('%PDF-1.4 ficha', 200, ['Content-Type' => 'application/pdf'])
        : Http::response(['data' => [['status' => 'pronto', 'etapa' => 'montagem', 'preco' => 173.1, 'devolvido' => 0, 'documento_url' => '/v1/relatorios/900/documento', 'documento_expira_em' => now()->addMonths(6)->toIso8601String(), 'resultado' => ptLaudo()]]]));

    $r = $this->getJson($this->h.'/pedidos/'.$p->token.'/andamento')->assertOk()->assertJson(['status' => 'pronto', 'final' => true]);
    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO)->and($r->json('tela.final.frase'))->toBe('1 ponto para resolver antes de assinar.')
        ->and($r->json('tela.perguntas.0'))->toMatchArray(['estado' => 'respondida', 'resposta' => 'Sim, confere', 'cor' => 'verde'])
        ->and($r->getContent())->not->toContain('11144477735');
    Notification::assertSentTimes(App\Notifications\Ficha\RelatorioFichaProntoNotification::class, 1);
});

it('cada família tem molde e script, e o molde não traz dado de exemplo', function () {
    $telas = app(PedidoTela::class);
    $u = ptConta();
    $familias = [];
    foreach (array_merge(array_keys(App\Services\Ficha\PedidoFichaService::PRODUTOS), array_column(App\Support\Ficha\DocumentosFicha::todos(), 'produto')) as $produto) {
        $p = new FichaPedido(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $u->id, 'status' => FichaPedido::EM_PRODUCAO, 'dados' => ['tipo' => 'documento', 'pessoa' => ['nome' => 'MARIA', 'documento' => '11144477735'], 'uf' => 'SP']]);
        $tela = $telas->de($p, app(AreaFicha::class)->cartao($p));
        $familias[$tela['nome']] = $tela['script'];
    }
    expect(array_keys($familias))->toEqualCanonicalizing(['processando-relatorio', 'processando-kit', 'processando-locacao', 'processando-bens', 'processando-processos', 'processando-certidao', 'processando-endereco', 'processando-cartorio', 'processando-leitura']);
    foreach ($familias as $script) {
        expect(public_path("js/ficha-telas/{$script}.js"))->toBeFile();
    }
    foreach (glob(resource_path('views/ficha/telas/*.blade.php')) as $molde) {
        $s = file_get_contents($molde);
        expect($s)->toContain('id="ficha-molde"')->not->toContain('.dc.html')->not->toContain('Roberto')->not->toContain('—');
        // Nome do molde definido em algum script.
        $nome = basename($molde, '.blade.php');
        expect(collect(glob(public_path('js/ficha-telas/*.js')))->contains(fn ($f) => str_contains(file_get_contents($f), "F.definir('{$nome}'")))->toBeTrue("sem script: {$nome}");
    }
});

it('os dois graus do mesmo tribunal são uma gaveta: aberta enquanto um deles roda, e somando o que achou', function () {
    $p = ptPedido(ptConta(), ['tipo' => 'documento', 'documento' => 'processos', 'pessoa' => ['nome' => 'JOSE LIMA', 'documento' => '11144477735'], 'motor' => ['resultado' => ['pessoas' => [['nome' => 'JOSE LIMA', 'papel' => 'pessoa', 'fontes' => [ptFonte('processos', 'positiva')],
        'processos' => [['tribunal' => 'TJSP / e-SAJ: 1º grau', 'numero' => '10123456720258260114', 'classe' => 'Execução Fiscal', 'distribuicao' => '12/03/2025', 'valor' => 'R$ 1.200,50'], ['tribunal' => 'TJSP', 'numero' => '10123456720258260114', 'classe' => 'Execução Fiscal', 'distribuicao' => '', 'valor' => null]], 'protestos' => []]],
        'tribunais' => [['sigla' => 'TJSP', 'grau' => '1', 'esfera' => 'estadual', 'ufs' => ['SP'], 'estado' => 'achou', 'n' => 2], ['sigla' => 'TJSP', 'grau' => '2', 'esfera' => 'estadual', 'ufs' => ['SP'], 'estado' => 'nada', 'n' => 0]]]]], FichaPedido::PRONTO, 'documento-processos');
    $d = ptJson($this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('data-nome="resultado-pessoa"', false)->getContent());

    expect($d['tribunais'])->toHaveCount(1)
        ->and($d['tribunais'][0]['logo']['src'])->toStartWith('/')
        ->and($d['tribunais'][0])->toMatchArray(['sigla' => 'TJSP', 'esfera' => 'estadual', 'ufs' => ['SP'], 'estado' => 'achou', 'n' => 2])
        // O mesmo processo achado em dois sistemas conta uma vez.
        ->and($d['processos'])->toHaveCount(1)->and($d['processos'][0])->toMatchArray(['n' => 1200.5, 'ano' => '2025', 'fala' => 'Cobrança de imposto ou taxa', 'tribunal' => 'TJSP'])
        ->and($d['nome'])->toBe('Jose Lima');
});

it('depois de 6 meses os campos das telas também saem do pedido', function () {
    $p = ptPedido(ptConta(), ['motor' => ['resultado' => ptLaudo() + ['conta' => ['fiador' => ['conjuge_nome' => 'MARIA']], 'bens' => [['matricula' => '1']], 'tribunais' => [['sigla' => 'TJSP']]]]]);
    FichaPedido::whereKey($p->id)->update(['created_at' => now()->subMonths(7)]);
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    expect((string) json_encode($p->fresh()->dados))->not->toContain('MARIA')->and($p->fresh()->dados['motor']['resultado'])->not->toHaveKeys(['laudo', 'conta', 'bens', 'tribunais', 'pessoas']);
});

it('Posso alugar?: as consultas do fiador contam nas perguntas dele, não nas do inquilino', function () {
    $p = ptPedido(ptConta(), ['tipo' => 'locacao', 'uf' => 'SP', 'pessoa' => ['nome' => 'ANA ROCHA', 'documento' => '11144477735'], 'fiador' => ['nome' => 'MARCOS ROCHA', 'documento' => '52998224725']], FichaPedido::EM_PRODUCAO, 'posso-alugar');
    $x = fn (string $etapa, string $estado, ?string $papel = null) => ['nome' => 'F', 'etapa' => $etapa, 'grupo' => 'processos', 'tema' => 'processos', 'estado' => $estado, 'achou' => false, 'papel' => $papel];
    $tela = app(PedidoTela::class)->de($p, app(AreaFicha::class)->cartao($p), ['etapas' => [], 'consultas' => [$x('processos', 'feita'), $x('processos', 'feita'), $x('fiador', 'feita', 'fiador'), $x('fiador', 'fila', 'fiador'), $x('fiador_matricula', 'feita', 'fiador')]]);
    $q = collect($tela['dados']['perguntas'])->keyBy('pergunta');

    expect($tela['nome'])->toBe('processando-locacao')->and($q['Ana tem processos?'])->toMatchArray(['estado' => 'respondida', 'resposta' => '2 consultas feitas', 'dono' => 'inquilino'])
        ->and($q['Marcos tem processos ou dívidas?'])->toMatchArray(['estado' => 'correndo', 'onde' => 'perguntando aos tribunais, 1 de 2', 'dono' => 'fiador'])
        ->and($q['O imóvel oferecido é mesmo de Marcos?']['onde'])->toBe('lendo a matrícula');
});

it('empresa é chamada pelo nome, não pela primeira letra', function () {
    $tela = fn (string $nome, string $doc) => app(PedidoTela::class)->de($p = ptPedido(ptConta(uniqid().'@exemplo.com'), ['tipo' => 'documento', 'documento' => 'protestos', 'uf' => 'SP', 'pessoa' => ['nome' => $nome, 'documento' => $doc]], FichaPedido::PRONTO, 'documento-protestos'), app(AreaFicha::class)->cartao($p))['dados']['curto'];
    expect($tela('F. D. D. SERVICOS LTDA', '63112970000107'))->toBe('F. D. D. Servicos')->and($tela('MARIA DA SILVA', '11144477735'))->toBe('Maria');
});

it('matrícula lida antes dos atos abre a ficha simples, que tem a explicação', function () {
    $p = ptPedido(ptConta(), ['tipo' => 'documento', 'documento' => 'leitura-matricula', 'leitura' => ['anexo' => 'x'], 'motor' => ['leitura' => ['estado' => 'concluida', 'imovel' => ['matricula' => '1'], 'donos' => [['nome' => 'JOSE']]]]], FichaPedido::PRONTO, 'documento-leitura-matricula');
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('data-tela="simples"', false)->assertSee('Quem é dono');
});

function ptTelaProcessos(array $pessoa, array $tribunais = [], float $devolvido = 0.0, array $pedido = []): array
{
    $p = ptPedido(ptConta(uniqid().'@exemplo.com'), $pedido + ['tipo' => 'documento', 'documento' => 'processos', 'pessoa' => ['nome' => 'JOSE LIMA', 'documento' => '11144477735'],
        'motor' => ['resultado' => ['pessoas' => [$pessoa + ['nome' => 'JOSE LIMA', 'papel' => 'pessoa', 'fontes' => [], 'protestos' => []]], 'tribunais' => $tribunais]]], FichaPedido::PRONTO, 'documento-processos');
    $p->forceFill(['devolvido' => $devolvido])->save();

    return app(PedidoTela::class)->de($p->fresh(), app(AreaFicha::class)->cartao($p->fresh()))['dados'];
}

it('resultado de processos traz devolvido, faltaram e contagem', function () {
    $t = fn ($sigla, $grau, $esfera, $ufs, $estado, $n = 0) => ['sigla' => $sigla, 'grau' => $grau, 'esfera' => $esfera, 'ufs' => $ufs, 'estado' => $estado, 'n' => $n];
    $d = ptTelaProcessos(['processos' => []], [
        $t('TJSP', '1', 'estadual', ['SP'], 'achou', 1), $t('TJBA', '1', 'estadual', ['BA'], 'falhou'), $t('TJBA', '2', 'estadual', ['BA'], 'falhou'),
        $t('TRF3', '1', 'federal', ['MS', 'SP'], 'falhou'), $t('TRT9', '1', 'trabalhista', ['PR'], 'falhou'), $t('TJMG', '1', 'estadual', ['MG'], 'nada'),
    ], 0.95);

    expect($d['devolvido'])->toBe(0.95)->and($d['contagem'])->toBe(['total' => 5, 'nada' => 1, 'sem' => 3, 'com' => 1])
        ->and(array_column($d['faltaram'], 'nome'))->toBe(['Bahia', 'TRF3 (MS e SP)', 'TRT9 (PR)'])
        ->and($d['faltaram'][0]['sigla'])->toBe('TJBA');
});

it('o lado do processo vem do polo ou da classe', function () {
    $d = ptTelaProcessos(['processos' => [
        ['tribunal' => 'TJSP', 'numero' => '10000000020258260001', 'classe' => 'Execução Fiscal'],
        ['tribunal' => 'TJSP', 'numero' => '10000000020258260002', 'classe' => 'Procedimento Comum Cível', 'polo' => 'Autor', 'local' => 'Foro de Campinas'],
        ['tribunal' => 'TJSP', 'numero' => '10000000020258260003', 'classe' => 'Procedimento Comum Cível', 'polo' => 'Réu'],
        ['tribunal' => 'TJSP', 'numero' => '10000000020258260004', 'classe' => 'Procedimento Comum Cível'],
    ]]);
    $x = collect($d['processos'])->mapWithKeys(fn ($p) => [substr(preg_replace('/\D/', '', $p['numero']), -1) => $p]);

    expect($x['1'])->toMatchArray(['lado' => 'cobrado', 'cobranca' => true])
        ->and($x['2'])->toMatchArray(['lado' => 'autor', 'cobranca' => false, 'local' => 'Foro de Campinas'])
        ->and($x['3']['lado'])->toBe('processado')->and($x['4']['lado'])->toBeNull();
});

it('pessoa jurídica é marcada', function () {
    expect(ptTelaProcessos([])['pessoa']['mascara'])->toBe('•••.444.777-••')
        ->and(ptTelaProcessos([], [], 0, ['pessoa' => ['documento' => '12ABC345000167']])['pessoa']['mascara'])->toBe('••.ABC.345/0001-••')
        ->and(ptTelaProcessos(['tipo_pessoa' => 'PJ', 'processos' => []])['pessoa']['pj'])->toBeTrue()
        ->and(ptTelaProcessos(['processos' => []], [], 0.0, ['pessoa' => ['nome' => 'X LTDA', 'documento' => '63112970000107']])['pessoa']['pj'])->toBeTrue()
        ->and(ptTelaProcessos(['processos' => []])['pessoa']['pj'])->toBeFalse();
});

it('pedido antigo sem local, polo e devolvido segue funcionando', function () {
    $d = ptTelaProcessos(['processos' => [['tribunal' => 'TJSP', 'numero' => '10000000020258260001', 'classe' => 'Procedimento Comum Cível']]]);
    expect($d['processos'][0]['local'])->toBeNull()->and($d['processos'][0]['lado'])->toBeNull()->and($d['devolvido'])->toBe(0.0)->and($d['faltaram'])->toBe([]);
});

it('o local e a classe do processo saem sem CPF ou CNPJ', function () {
    $d = ptTelaProcessos(['processos' => [['tribunal' => 'TJSP', 'numero' => '10000000020258260001', 'classe' => 'Ação de 111.444.777-35', 'local' => 'Foro de Campinas · parte 111.444.777-35']]]);
    expect(json_encode($d['processos']))->not->toContain('111.444.777-35')->and($d['processos'][0]['local'])->toContain('Foro de Campinas');
});

it('mostra um único cartão também no pedido simples e no link público', function () {
    $u = ptConta();
    foreach ([[], ['motor' => ['resultado' => ptLaudo()]]] as $dados) {
        $p = ptPedido($u, $dados);
        $p->update(['devolvido' => 0.95]);
        $html = $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('Custo final')
            ->assertSeeInOrder(['<dt>Pedido</dt><dd>nº '.$p->id.'</dd>', '<dt>Código</dt><dd>'.$p->codigo().'</dd>', '<dt>Feito em</dt>', 'Custo final', 'R$ 172,15', 'Emolumento', 'R$ 44,10', 'Devolvido', '− R$ 0,95'], false)->assertDontSee('Quem pediu')->assertDontSee('Voltar aos pedidos')->getContent();
        expect(substr_count($html, 'Pagamento e dados do pedido'))->toBe(1)
            ->and(substr_count($html, 'Pedir de novo'))->toBe(1);
    }
});

it('não indica pagamento em espera, orçamento ou expiração', function (string $status, string $rotulo) {
    $p = ptPedido(ptConta(), [], $status);
    $p->update(['pago_em' => null]);
    if ($status === FichaPedido::AGUARDANDO_PAGAMENTO) {
        $p->setRelation('pagamento', (object) ['valor' => 30, 'payload' => []]);
    }
    $c = app(AreaFicha::class)->cartao($p);
    $html = view('ficha.partials.pagamento-pedido', ['c' => $c, 'daConta' => true, 'repetir' => false])->render();
    expect($html)->toContain('<dt>'.$rotulo.'</dt>')->not->toContain('Pedir de novo', 'Voltar aos pedidos');
    if ($status === FichaPedido::AGUARDANDO_PAGAMENTO) {
        expect($html)->toContain('<dt>Pix a pagar</dt><dd>R$ 30,00</dd>');
        expect($c['resumoPagamento'])->toContain(['Pix a pagar', 'R$ 30,00'])
            ->and($c['custoFinal'])->toBe('R$ 173,10');
    }
    expect($c['rotuloPagamento'])->toBe($rotulo)
        ->and(array_column($c['resumoPagamento'], 0))->not->toContain('Pago com');
})->with([
    [FichaPedido::AGUARDANDO_PAGAMENTO, 'Total do pedido'],
    [FichaPedido::AGUARDANDO_ORCAMENTO, 'Orçamento'],
    [FichaPedido::ORCADO, 'Orçamento'],
    [FichaPedido::EXPIRADO, 'Nada cobrado'],
]);

it('o rodapé do pagamento mostra o devolvido logo depois do total, e só quando há devolvido', function () {
    $p = ptPedido(ptConta(uniqid().'@exemplo.com'));
    $p->forceFill(['valor' => 4.90, 'emolumento' => 0, 'devolvido' => 0.95])->save();
    $cartao = app(AreaFicha::class)->cartao($p->fresh());
    expect($cartao['custoFinal'])->toBe('R$ 3,95')
        ->and($cartao['resumoPagamento'])->toContain(['Valor original', 'R$ 4,90'], ['Devolvido', 'R$ 0,95'])
        ->and(array_column($cartao['resumoPagamento'], 0))->not->toContain('Total', 'Ficha');
    $com = $cartao['resumoPagamento'];
    expect($com)->toContain(['Devolvido', 'R$ 0,95'])
        ->and(array_search(['Devolvido', 'R$ 0,95'], $com, true))->toBe(array_search(['Valor original', 'R$ 4,90'], $com, true) + 1);

    $p->forceFill(['devolvido' => 0])->save();
    $cartao = app(AreaFicha::class)->cartao($p->fresh());
    expect($cartao['custoFinal'])->toBe('R$ 4,90')
        ->and(array_column($cartao['resumoPagamento'], 0))->toBe(['Pago com']);
    $sem = $cartao['resumoPagamento'];
    expect(array_column($sem, 0))->not->toContain('Devolvido');
});

it('reconsulta da conta exige preço confirmado e cria só um novo pedido com as fontes cotadas', function () {
    $u = ptConta();
    app()->instance('ficha.consultas_pessoa', ['processos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    $u->forceFill(['credits' => 10])->save();
    $original = ptPedido($u, ['tipo' => 'documento', 'documento' => 'processos', 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1980-05-10']], FichaPedido::PRONTO, 'documento-processos');
    $url = $original->naArea().'/reconsultar';
    $this->actingAs($u)->postJson($url)->assertNotFound();
    $original->update(['devolvido' => 0.95]);
    $this->actingAs(ptConta('fora@exemplo.com'))->postJson($url)->assertNotFound();
    Http::fake(['*/v1/documentos/processos' => Http::response(['data' => [['protocolo' => 901]]], 202), '*/v1/orcamento/documento/processos' => Http::response(['data' => [['nosso' => 0.95, 'total' => 0.95, 'emolumento' => 0, 'liberado' => true, 'fontes' => ['fonte_a']]]])]);
    $chave = $this->actingAs($u)->postJson($url, ['fontes' => ['outra']])->assertOk()->assertJsonPath('total', 'R$ 0,95')->json('confirmacao');
    $this->postJson($url, ['confirmacao' => $chave])->assertStatus(422);
    $this->postJson($url, ['aceite_termos' => true, 'confirmacao' => str_repeat('a', 64)])->assertStatus(422);
    expect($original->reconsulta())->toBeNull();
    $novo = $this->postJson($url, ['aceite_termos' => true, 'confirmacao' => $chave])->assertOk()->json('url');
    $this->postJson($url, ['confirmacao' => $chave])->assertOk()->assertJsonPath('url', $novo);
    expect($original->reconsulta()->dados['fontes'])->toBe(['fonte_a'])
        ->and($original->reconsulta()->naArea())->toBe($novo)
        ->and((float) $u->fresh()->credits)->toBe(9.05)
        ->and($original->fresh()->dados)->toEqual($original->dados);
    Http::assertSent(fn ($r) => ($r['fontes'] ?? null) === ['fonte_a'] && $r['reconsultar'] === 'ficha-'.$original->id && $r['documento'] === '11144477735');
});

it('agrupa papéis por documento, sem misturar homônimos nem revelar fichas em link público', function () {
    $u = ptConta();
    $r = ptLaudo();
    $r['pessoas'][] = ['documento' => '52998224725', 'nome' => 'MARIA DA SILVA', 'papel' => 'co_dono'];
    $r['pessoas'][] = ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'papel' => 'conjuge'];
    $p = ptPedido($u, ['motor' => ['resultado' => $r]]);
    app(App\Services\Ficha\PessoasFicha::class)->recolher($p);
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertDontSee('data-identificacoes');
    $html = $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee('Vendedor · Cônjuge')
        ->assertSee('Co-dono')->assertSee('CPF •••.982.247-••')->assertSee('CPF •••.444.777-••')
        ->assertDontSee('11144477735')->assertDontSee('52998224725')->getContent();
    expect(substr_count($html, 'class="t-identidade"'))->toBe(2);
});

it('inclui o fiador e os titulares identificados na matrícula sem procurar por nome', function () {
    $u = ptConta();
    $p = ptPedido($u, ['vendedores' => [], 'pessoa' => ['documento' => '11144477735', 'nome' => 'ANA'], 'fiador' => ['documento' => '52998224725', 'nome' => 'JOAO']], FichaPedido::PRONTO, 'posso-alugar');
    $servico = app(App\Services\Ficha\PessoasFicha::class);
    $servico->recolher($p);
    $listar = fn ($p) => array_column(App\Support\Ficha\FichaDaPessoa::identificacoes($p), 'papel');
    expect($listar($p))->toEqualCanonicalizing(['Inquilino', 'Fiador']);
    $m = ptPedido($u, ['vendedores' => [], 'motor' => ['leitura' => ['donos' => [['nome' => 'ANA'], ['nome' => 'JOAO', 'documento' => '52998224725']], 'donos_anteriores' => [['documento' => '11144477735']]]]], FichaPedido::PRONTO, 'documento-leitura-matricula');
    expect($listar($m))->toEqualCanonicalizing(['Dono', 'Dono anterior']);
});

it('repete a consulta na gaveta com o documento da conta sem expor o CPF', function () {
    app()->instance('ficha.consultas_pessoa', ['processos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]], 'protestos' => ['SP' => ['PF' => 9.9]]]);
    Http::fake(['*/opcoes' => Http::response([]), '*/v1/orcamento/documento/processos' => Http::response(['data' => [['nosso' => 0.95, 'total' => 0.95, 'emolumento' => 0, 'liberado' => true, 'fontes' => ['fonte_a']]]])]);
    $u = ptConta();
    $p = ptPedido($u, ['pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1980-05-10'], 'imovel' => []], FichaPedido::PRONTO, 'documento-processos');
    $url = $this->h.'/app/certidoes/processos/pedir?repetir='.$p->codigo();
    $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee($url)->assertSee('data-form-painel')->assertSee('data-relatorio');
    $this->get($url.'&painel=1')->assertOk()->assertSee('MARIA DA SILVA')->assertSee('•••.444.777-••')->assertSee('1980-05-10')->assertDontSee('11144477735')->assertSee('name="repetir"', false);
    $this->postJson($this->h.'/documentos/processos/cotar', ['repetir' => $p->codigo(), 'pessoa' => ['nascimento' => '1980-05-10']])->assertOk();
    $this->get(str_replace('processos', 'protestos', $url))->assertNotFound();
    $this->actingAs(ptConta('outra@exemplo.com'))->get($url)->assertNotFound();
});

it('identifica a marca pela chave da fonte e usa iniciais sem marca cadastrada', function () {
    $fontes = [['chave' => 'cndt', 'rotulo' => 'CNDT'] + ptFonte('trabalhista', 'negativa'), ptFonte('outro', 'nao_respondeu')];
    $p = ptPedido(ptConta(), ['tipo' => 'documento', 'documento' => 'certidao-trabalhista',
        'motor' => ['resultado' => ['pessoas' => [['fontes' => $fontes]]]]], FichaPedido::PRONTO, 'documento-certidao-trabalhista');
    $dados = app(PedidoTela::class)->de($p, app(AreaFicha::class)->cartao($p))['dados'];

    expect($dados['fontes'][0]['logo']['src'])->toStartWith('/')
        ->and($dados['fontes'][1]['logo']['iniciais'])->toBe('FX');
});
