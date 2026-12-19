<?php

use App\Models\AccountMember;
use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Ficha\PessoasFicha;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* Página Pessoas na área da Ficha: lista, ficha da pessoa, menu e apagar. Só a conta vê. */

function paConta(string $email = 'imob@exemplo.com'): User
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email, 'name' => 'Imob', 'credits' => 0]);
    app(AccountService::class)->ensureForOwner($u);

    return $u->fresh();
}

function paPedido(User $conta, array $resultado = [], string $status = FichaPedido::PRONTO): FichaPedido
{
    $p = FichaPedido::create(['token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $conta->id, 'status' => $status, 'valor' => 129,
        'dados' => ['modo' => 'compra', 'imovel' => ['matricula' => '48213', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'],
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA SOUZA PRADO', 'nascimento' => '1971-03-14']]]
            + ($resultado === [] ? [] : ['motor' => ['resultado' => $resultado]])]);
    app(PessoasFicha::class)->recolher($p);

    return $p;
}

function paResultado(): array
{
    $f = fn (string $chave, string $grupo, string $sit) => ['chave' => $chave, 'rotulo' => 'Fonte '.$chave, 'grupo' => $grupo, 'tema' => App\Services\Relatorios\LeitorResultados::temaDe($grupo), 'situacao' => $sit, 'status_texto' => null];

    return ['pessoas' => [
        ['documento' => '11144477735', 'nome' => 'MARIA SOUZA PRADO', 'tipo_pessoa' => 'PF', 'papel' => 'vendedor', 'origem' => 'informado', 'vinculo' => null, 'consultada' => true, 'motivo' => null,
            'fontes' => [$f('tjsp', 'processos', 'positiva'), $f('protestos', 'protesto', 'positiva'), $f('cndt', 'trabalhista', 'negativa')],
            'processos' => [['tribunal' => 'TJSP', 'numero' => '10123456720238260114', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '03/03/2023']],
            'protestos' => [['cartorio' => '1º Tabelião de Protesto', 'cidade' => 'Campinas', 'uf' => 'SP', 'data' => '05/08/2025', 'valor' => 12000.0]]],
        ['documento' => '52998224725', 'nome' => 'PEDRO LIMA NETO', 'tipo_pessoa' => 'PF', 'papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel', 'consultada' => true, 'motivo' => null,
            'fontes' => [$f('cndt', 'trabalhista', 'negativa')], 'processos' => [], 'protestos' => []],
    ]];
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
    $this->conta = paConta();
});

it('o menu tem Pessoas logo abaixo de Pedidos, também no celular', function () {
    $html = $this->actingAs($this->conta)->get($this->h.'/app/pedidos')->assertOk()->getContent();

    $nav = substr($html, (int) strpos($html, 'class="a-nav"'));
    $pedidos = strpos($nav, 'href="'.$this->h.'/app/pedidos"');
    $pessoas = strpos($nav, 'href="'.$this->h.'/app/pessoas"');
    // No menu lateral e na barra do celular; no lateral, logo depois de Pedidos.
    expect(substr_count($html, 'href="'.$this->h.'/app/pessoas"'))->toBe(2)
        ->and($pessoas)->toBeGreaterThan($pedidos)
        ->and(substr_count(substr($nav, $pedidos, $pessoas - $pedidos), 'href='))->toBe(1);
});

it('"Já tenho a matrícula" fica no topo de Pessoas, de Relatórios e de Consultas, nunca no menu', function () {
    $ja = 'href="'.$this->h.'/app/certidoes/leitura-matricula/pedir"';
    $abrir = fn (string $caminho) => $this->actingAs($this->conta)->get($this->h.$caminho)->assertOk()->getContent();
    $parte = function (string $regex, string $html): string {
        expect(preg_match($regex, $html, $m))->toBe(1);

        return $m[0];
    };

    // Vazia: ao lado de Nova ficha. Só ali, sem repetir no topo nem no menu.
    $vazia = $abrir('/app/pessoas');
    expect($parte('#<section class="pp-vazio">.*?</section>#s', $vazia))->toContain('Adicionar pessoa')->toContain('Nova ficha')->toContain($ja)
        ->and(substr_count($vazia, $ja))->toBe(1);

    // Onde se pede: no topo, uma vez só, e abre na gaveta (o nome em <strong> é o título dela). Meus pedidos só lista.
    $naGaveta = '#'.preg_quote($ja, '#').' data-relatorio>.*?<strong>Já tenho a matrícula</strong>#s';
    foreach (['/app/relatorios', '/app/consultas'] as $caminho) {
        $tela = $abrir($caminho);
        expect($parte('#<header class="a-cab vt-cab">.*?</header>#s', $tela))->toMatch($naGaveta)
            ->and(substr_count($tela, $ja))->toBe(1);
    }
    expect($abrir('/app/pedidos'))->not->toContain($ja)
        ->and($abrir('/app/certidoes/leitura-matricula/pedir?painel=1'))->toContain('js/campo-arquivo.js')->toContain('id="ficha-leitura"');

    // Com gente na lista: no topo, junto da busca, e continua quando a busca não acha ninguém.
    paPedido($this->conta, paResultado());
    foreach (['/app/pessoas', '/app/pessoas?q=ninguem'] as $caminho) {
        $lista = $abrir($caminho);
        expect($parte('#<header class="a-cab a-cab--linha pp-cab">.*?</header>#s', $lista))->toContain($ja)
            ->and(substr_count($lista, $ja))->toBe(1);
    }
});

it('lista: nome, documento mascarado, papel, marca do achado, selo e o vazio', function () {
    $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertOk()->assertSee('Ninguém por aqui ainda');

    paPedido($this->conta, paResultado());
    $r = $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertOk()
        ->assertSee('MARIA SOUZA PRADO')->assertSee('•••.444.777-••')->assertSee('Pendência')
        ->assertSee('PEDRO LIMA NETO')->assertSee('Co-dono, 50% do imóvel')->assertSee('Achado na matrícula')->assertSee('Sem pendência');

    expect($r->getContent())->not->toContain('11144477735')->not->toContain('—');
});

it('lista: busca pelo nome ou pelo documento inteiro e filtro por papel', function () {
    paPedido($this->conta, paResultado());

    $this->actingAs($this->conta)->get($this->h.'/app/pessoas?q=pedro')->assertSee('PEDRO LIMA NETO')->assertDontSee('MARIA SOUZA PRADO');
    $this->actingAs($this->conta)->get($this->h.'/app/pessoas?q=111.444.777-35')->assertSee('MARIA SOUZA PRADO')->assertDontSee('PEDRO LIMA NETO');
    $this->actingAs($this->conta)->get($this->h.'/app/pessoas?papel=co_dono')->assertSee('PEDRO LIMA NETO')->assertDontSee('MARIA SOUZA PRADO');
});

it('pedido ainda em produção: a pessoa aparece como Consultando', function () {
    paPedido($this->conta, [], FichaPedido::EM_PRODUCAO);

    $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertOk()->assertSee('MARIA SOUZA PRADO')->assertSee('Consultando');
});

it('ficha da pessoa: os 5 temas, processos, protestos, onde apareceu e o que pedir antes de assinar', function () {
    $p = paPedido($this->conta, paResultado());
    $pessoa = FichaPessoa::where('documento', '11144477735')->sole();

    $r = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$pessoa->id)->assertOk()
        ->assertSee('PESSOA FÍSICA')->assertSee('MARIA SOUZA PRADO')->assertSee('•••.444.777-••')->assertSee('14/03/1971')
        ->assertSeeInOrder(['Processos', 'Protestos', 'Dívidas', 'Certidões', 'Sanções'])
        ->assertSee('1 pode alcançar o imóvel')->assertSee('1 · R$ 12.000,00')
        ->assertSee('Execução de Título Extrajudicial')->assertSee('1º Tabelião de Protesto')
        ->assertSee('Onde apareceu')->assertSee('Posso comprar?')->assertSee('Matrícula 48213')->assertSee($this->h.'/app/pedido/'.$p->codigo(), false)
        ->assertSee('Antes de assinar')->assertSee('Apagar esta pessoa');

    expect($r->getContent())->not->toContain('11144477735')->not->toContain('—');
});

it('colega de equipe vê as pessoas da conta; outra conta recebe 404', function () {
    paPedido($this->conta, paResultado());
    $pessoa = FichaPessoa::where('documento', '11144477735')->sole();
    $colega = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'bia@exemplo.com']);
    AccountMember::create(['account_id' => app(AccountService::class)->ensureForOwner($this->conta)->account_id, 'user_id' => $colega->id,
        'papel' => AccountMember::PAPEL_OPERADOR, 'entrou_em' => now()]);
    $outra = paConta('outra@exemplo.com');

    $this->actingAs($colega)->get($this->h.'/app/pessoas')->assertOk()->assertSee('MARIA SOUZA PRADO');
    $this->actingAs($colega)->get($this->h.'/app/pessoas/'.$pessoa->id)->assertOk();
    $this->actingAs($outra)->get($this->h.'/app/pessoas')->assertOk()->assertDontSee('MARIA SOUZA PRADO');
    $this->actingAs($outra)->get($this->h.'/app/pessoas/'.$pessoa->id)->assertNotFound();
    $this->actingAs($outra)->post($this->h.'/app/pessoas/'.$pessoa->id.'/apagar')->assertNotFound();
});

it('apagar tira a pessoa e o que foi guardado dela; o pedido continua', function () {
    $p = paPedido($this->conta, paResultado());
    $pessoa = FichaPessoa::where('documento', '11144477735')->sole();

    $this->actingAs($this->conta)->post($this->h.'/app/pessoas/'.$pessoa->id.'/apagar')->assertRedirect($this->h.'/app/pessoas');

    expect(FichaPessoa::find($pessoa->id))->toBeNull()
        ->and(App\Models\FichaPessoaPedido::where('ficha_pessoa_id', $pessoa->id)->count())->toBe(0)
        ->and(FichaPedido::find($p->id))->not->toBeNull();
});

it('textos: cônjuge sem repetir a palavra, sem plano a guarda diz 6 meses, e pessoa sem nada conferido tem um aviso só', function () {
    $f = fn (string $c, string $g, string $sit) => ['chave' => $c, 'rotulo' => $c, 'grupo' => $g, 'situacao' => $sit, 'status_texto' => null];
    paPedido($this->conta, ['pessoas' => [['documento' => '52998224725', 'nome' => 'JOAO PRADO', 'tipo_pessoa' => 'PF', 'papel' => 'conjuge', 'origem' => 'matricula',
        'vinculo' => 'cônjuge de MARIA SOUZA PRADO', 'consultada' => true, 'motivo' => null, 'fontes' => [$f('cndt', 'trabalhista', 'negativa')], 'processos' => [], 'protestos' => []]]]);

    $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertSee('Cônjuge de MARIA SOUZA PRADO')->assertDontSee('Cônjuge, cônjuge');
    $maria = FichaPessoa::where('documento', '11144477735')->sole();
    $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$maria->id)->assertOk()
        ->assertSee('Guardada por 6 meses depois do último pedido')->assertDontSee('enquanto seu plano estiver ativo')
        ->assertSee('veja no pedido')->assertSee('O resultado está no pedido: Posso comprar?')->assertSee('Abrir Resultado')
        ->assertDontSee('foi conferido ainda')->assertDontSee('não consultado');
});

it('Vigia: em produção a pessoa está sendo acompanhada, não "Consultando"; pronto, o resumo manda ao PDF', function () {
    $p = paPedido($this->conta, [], FichaPedido::EM_PRODUCAO);
    $p->update(['produto' => 'vigia-ate-a-escritura']);

    $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertSee('Acompanhando')->assertDontSee('Consultando');
    $p->update(['status' => FichaPedido::PRONTO]);
    $this->actingAs($this->conta)->get($this->h.'/app/pessoas')->assertSee('Sem resumo')->assertDontSee('Acompanhando')->assertDontSee('Não conferida');
});

it('processo que não cobra dinheiro é atenção no resumo e também no detalhe, nunca vermelho', function () {
    $r = paResultado();
    $r['pessoas'][0]['processos'][0]['classe'] = 'Procedimento Comum Cível';
    $r['pessoas'][0]['fontes'] = [$r['pessoas'][0]['fontes'][0]];
    paPedido($this->conta, $r);
    $id = FichaPessoa::where('documento', '11144477735')->value('id');

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$id)->assertOk()->assertSee('1 processo')->getContent();
    expect($html)->toContain('pp-tema--atencao')->not->toContain('pp-tema--x');
});

/* Atalhos e "consultando" por tema (pedido do Felipe, 16/12/2026). */

function paAvulsa(App\Models\User $u, string $slug, string $status, array $motor = []): FichaPedido
{
    $p = FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'documento-'.$slug, 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status, 'valor' => 4.9, 'protocolo_oficialdata' => 900, 'pago_em' => now(),
        'arquivo_path' => $status === FichaPedido::PRONTO ? 'x.pdf' : null, 'dados' => ['tipo' => 'documento', 'documento' => $slug, 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA SOUZA PRADO']] + ($motor === [] ? [] : ['motor' => ['resultado' => $motor]])]);
    app(App\Services\Ficha\PessoasFicha::class)->recolher($p);

    return $p;
}

function paFontes(array $fontes): array
{
    return ['pessoas' => [['documento' => '11144477735', 'nome' => 'MARIA SOUZA PRADO', 'papel' => 'pessoa', 'consultada' => true, 'processos' => [], 'protestos' => [],
        'fontes' => array_map(fn ($f) => ['chave' => $f[0], 'rotulo' => $f[0], 'grupo' => $f[1], 'situacao' => $f[2], 'status_texto' => null], $fontes)]]];
}

it('mostra a marca do TST junto ao resultado da CNDT', function () {
    paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['cndt', 'trabalhista', 'negativa']]));
    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()->getContent();

    expect($html)->toMatch('~class="pp-fonte__nome">\s*<span[^>]*>\s*<span[^>]*title="Tribunal Superior do Trabalho \(TST\)"><img[^>]+></span>\s*</span>\s*<span>cndt</span>~');
});

it('cada tema tem o atalho dele: ver o que foi consultado, consultar o que falta, já com a pessoa no formulário', function () {
    app()->instance('ficha.consultas_pessoa', array_fill_keys(['processos', 'protestos', 'debitos-federais', 'certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal'], ['SP' => ['PF' => 4.9, 'PJ' => 4.9], 'MG' => ['PF' => 9.9, 'PJ' => null]]));
    $cert = paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['CNDT', 'trabalhista', 'negativa']]));
    $id = FichaPessoa::sole()->id;

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$id)->assertOk()
        ->assertSee('href="#tema-certidoes" aria-label="Ver certidões"', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/protestos/pedir?pessoa='.$id.'" data-relatorio', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/processos/pedir?pessoa='.$id.'" data-relatorio', false)
        // Sanções não se vendem avulsas: o Posso comprar? é quem consulta.
        ->assertSee('href="'.$this->h.'/app/relatorios/posso-comprar/pedir?pessoa='.$id.'" data-relatorio', false)
        ->assertSee("a partir de R$\u{00A0}4,90")->assertSee('data-form-painel', false)->assertDontSee('data-andamento', false)
        // A certidão já tirada leva ao resultado; as outras duas seguem à venda, e ela não se repete na lista.
        ->assertSee('href="'.$cert->naArea().'" aria-label="Abrir o resultado de certidões"', false)->assertSee('Certidão da Justiça Federal')
        ->assertSee('Reconsultar')->getContent();
    expect(substr_count($html, '/app/certidoes/certidao-trabalhista/pedir?pessoa='.$id.'" data-relatorio'))->toBe(3);
    expect(preg_match_all('~<a class="pp-acao pp-reconsultar"[^>]*>\s*<svg[^>]*>.*?</svg>\s*Reconsultar</a>\s*<a [^>]*>\s*<svg[^>]*>.*?</svg>\s*Abrir Resultado</a>~s', $html))->toBe(3);
    // A resposta não se repete para quem lê com leitor de tela (nem para quem copia o texto).
    expect(preg_replace('/\s+/', ' ', strip_tags($html)))->not->toContain('não consultado, não consultado')->not->toContain('abrir a ficha');
});

it('enquanto um pedido consulta a pessoa, o tema dele mostra que está consultando, e só ele', function () {
    app()->instance('ficha.consultas_pessoa', ['processos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]], 'protestos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    $p = paAvulsa($this->conta, 'processos', FichaPedido::EM_PRODUCAO);
    $id = FichaPessoa::sole()->id;

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$id)->assertOk()->assertSee('Consultando agora')->assertSee('Acompanhar')
        ->assertSee('data-andamento="'.$this->h.'/app/pessoas/'.$id.'/andamento"', false)->assertSee('href="'.$p->naArea().'"', false)
        // Pedir de novo o que já está rodando só atrapalha.
        ->assertDontSee('/app/certidoes/processos/pedir', false)->assertSee('/app/certidoes/protestos/pedir', false)->assertSee('Ainda consultando')->getContent();
    expect(substr_count($html, 'pp-tema--agora'))->toBe(1)->and($html)->toMatch('#pp-tema--agora" data-tema="processos"#');
});

it('o andamento da pessoa conta as fontes e muda a marca quando o resultado chega', function () {
    config(['app.papel' => 'ficha', 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok']);
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Http::fake(['motor.teste/*' => Illuminate\Support\Facades\Http::response(['data' => [['status' => 'processando', 'andamento' => ['tribunais' => [
        ['sigla' => 'TJSP', 'estado' => 'nada'], ['sigla' => 'TJMG', 'estado' => 'agora'], ['sigla' => 'TJRJ', 'estado' => 'fila']]]]]])]);
    $p = paAvulsa($this->conta, 'processos', FichaPedido::EM_PRODUCAO);
    $id = FichaPessoa::sole()->id;

    $r = $this->actingAs($this->conta)->getJson($this->h.'/app/pessoas/'.$id.'/andamento')->assertOk()->assertJsonPath('temas.processos', ['feitas' => 1, 'total' => 3]);
    // O cartão do pedido em "Onde apareceu" anda junto.
    $r->assertJsonPath('pedidos.'.$p->id, ['feitas' => 1, 'total' => 3]);
    expect($r->json('marca'))->toBe(App\Support\Ficha\FichaDaPessoa::ficha($this->conta, $id)['marca']);
    $p->update(['status' => FichaPedido::PRONTO, 'dados' => $p->dados + ['motor' => ['resultado' => paFontes([['TJSP / eproc: 1º grau', 'processos', 'negativa']])]]]);
    app(App\Services\Ficha\PessoasFicha::class)->recolher($p->fresh());
    expect($this->getJson($this->h.'/app/pessoas/'.$id.'/andamento')->assertOk()->assertJsonPath('temas', [])->json('marca'))->not->toBe($r->json('marca'));

    $this->actingAs(paConta('outra@exemplo.com'))->getJson($this->h.'/app/pessoas/'.$id.'/andamento')->assertNotFound();
});

it('a busca no Brasil inteiro mostra um tribunal por casa, e quem não respondeu não vira "sem processo"', function () {
    $fontes = [];
    foreach ([['TJSP', 1, 'negativa'], ['TJBA', 2, 'nao_respondeu'], ['TJSP', 2, 'negativa'], ['TJBA', 1, 'negativa'], ['TRF6', 1, 'nao_respondeu'], ['TJAC', 1, 'negativa']] as [$t, $g, $s]) {
        $fontes[] = ["{$t} / PJe: Processos do {$g}º grau", 'processos', $s];
    }
    $fontes[] = ['CEAT Digital: TRT10', 'processos', 'negativa'];
    $fontes[] = ['CEAT Digital: TRT2', 'processos', 'negativa'];
    paAvulsa($this->conta, 'processos', FichaPedido::PRONTO, paFontes($fontes));

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()
        ->assertSee('6 tribunais consultados')->assertSee('4 sem processo')->assertSee('1 em parte')->assertSee('1 sem resposta')
        ->assertSee('2 de 6 tribunais sem resposta')->assertSee('2 tribunais não responderam')->assertSee('TJBA, TRF6')
        ->assertSeeInOrder(['Justiça estadual', '>AC<', '>BA<', '>SP<', 'Justiça Federal', '>6ª<', 'Justiça do Trabalho', '>2ª<', '>10ª<'], false)->getContent();
    expect($html)->not->toContain('TJSP / PJe')->toContain('title="TJBA, Bahia: respondeu em parte"');
});

it('onde apareceu: um pedido por linha, com os papéis, a situação e Abrir Resultado', function () {
    $p = paPedido($this->conta, paResultado());
    $pessoa = FichaPessoa::where('documento', '11144477735')->sole();
    App\Models\FichaPessoaPedido::create(['ficha_pessoa_id' => $pessoa->id, 'ficha_pedido_id' => $p->id, 'papel' => 'dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel']);

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$pessoa->id)->assertOk()->assertSee('href="#pp-onde"', false)->assertSee('1 pedido')->assertSee('Entrou como')->assertSee('Dono, 50% do imóvel')->assertSee('Achado na matrícula')->getContent();
    expect(substr_count($html, 'class="pp-onde__pedido"'))->toBe(1)->and($html)->toMatch('#pp-onde__abrir" href="'.preg_quote($p->naArea(), '#').'">\s*<svg[^>]*>.*?</svg>\s*Abrir Resultado</a>#s');
});

it('tema sem consulta avulsa à venda leva ao Posso comprar?, que consulta os cinco', function () {
    app()->instance('ficha.consultas_pessoa', ['protestos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['CNDT', 'trabalhista', 'negativa']]));
    $t = collect(App\Support\Ficha\FichaDaPessoa::ficha($this->conta, FichaPessoa::sole()->id)['temas'])->keyBy('tema');

    expect($t['dividas']['consultar'])->toHaveCount(1)->and($t['dividas']['consultar'][0]['url'])->toContain('/app/relatorios/posso-comprar/pedir?pessoa=')
        ->and($t['protestos']['consultar'][0]['url'])->toContain('/app/certidoes/protestos/pedir')
        // Já consultado e sem outra avulsa: nada a oferecer.
        ->and($t['certidoes']['consultar'])->toBe([]);
});

/* Celular e lateral (Felipe, 16/12/2026). */

it('as ofertas levam a marca de quem emite e o preço inteiro, sem texto escondido no botão', function () {
    app()->instance('ficha.consultas_pessoa', ['protestos' => ['SP' => ['PF' => 9.9, 'PJ' => 9.9]], 'certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['CNDT', 'trabalhista', 'negativa']]));
    $id = FichaPessoa::sole()->id;

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$id)->assertOk()
        ->assertSee('data-titulo="Protestos em cartório"', false)->assertSee('Cartórios de protesto (Cenprot)')
        ->assertSee("R$\u{00A0}9,90")->assertSee('class="fi-orgaos', false)->getContent();
    expect($html)->toContain('aria-label="Ver relatório sobre sanções"')
        ->toContain('aria-label="Consultar sobre protestos"')
        ->toContain('hidden data-selo');
    // O nome ia escondido dentro do botão e saía repetido ao copiar ("Protestos em cartórioConsultar").
    expect($html)->not->toContain('<strong class="a-sr">');
    // Dívidas e sanções levam ao mesmo Posso comprar?: uma linha só, e o atalho de cada uma desce até ela.
    expect(substr_count($html, 'aria-label="Ver relatório: Vem na ficha Posso comprar?"'))->toBe(1)
        ->and($html)->toContain('Processos, dívidas e sanções')->toContain('id="tema-dividas"')->toContain('id="tema-sancoes"');
});

it('antes de assinar: o que pesou vira documento a pedir, e o que não respondeu tem o botão de consultar de novo', function () {
    app()->instance('ficha.consultas_pessoa', ['processos' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]], 'protestos' => ['SP' => ['PF' => 9.9, 'PJ' => 9.9]]]);
    $fontes = [['TJSP / PJe: Processos do 1º grau', 'processos', 'negativa'], ['TJBA / PJe: Processos do 1º grau', 'processos', 'nao_respondeu'], ['TJBA / PJe: Processos do 2º grau', 'processos', 'nao_respondeu'],
        ['TRF6 / PJe: Processos do 1º grau', 'processos', 'nao_respondeu'], ['Protestos (Cenprot)', 'protesto', 'positiva']];
    paAvulsa($this->conta, 'processos', FichaPedido::PRONTO, paFontes($fontes));

    $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()
        ->assertSee('Peça antes de assinar')->assertSee('Baixa dos protestos')->assertDontSee('tiradas de novo')
        // Conta tribunal, não sistema: os dois graus do TJBA são um.
        ->assertSee('2 tribunais não responderam. Não quer dizer que há pendência.')
        ->assertSeeInOrder(['Consultar de novo o que não respondeu', 'data-titulo="Processos da pessoa"', 'Consultar de novo'], false);
});

it('em "Onde apareceu" o pedido que ainda consulta mostra o andamento no cartão dele', function () {
    $p = paAvulsa($this->conta, 'processos', FichaPedido::EM_PRODUCAO);
    $pronto = paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['CNDT', 'trabalhista', 'negativa']]));

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()->getContent();
    expect($html)->toMatch('#class="pp-onde--vivo" data-pedido="'.$p->id.'"#')->toContain('data-conta-pedido')
        ->and(substr_count($html, 'pp-onde__vivo'))->toBe(1)->and($html)->toContain('data-pedido="'.$pronto->id.'"');
});

it('abre a consulta avulsa na gaveta e mostra a resposta no tema da mesma pessoa', function () {
    app()->instance('ficha.consultas_pessoa', array_fill_keys(['dividas', 'sancoes', 'protestos', 'certidao-civel-tj', 'certidao-justica-federal'], ['SP' => ['PF' => 5.98, 'PJ' => 9.9]]));
    paAvulsa($this->conta, 'certidao-trabalhista', FichaPedido::PRONTO, paFontes([['CNDT', 'trabalhista', 'negativa']]));
    $id = FichaPessoa::sole()->id;
    $url = $this->h.'/app/pessoas/'.$id;
    $pagina = $this->actingAs($this->conta)->get($url)->assertOk();
    foreach (['dividas', 'sancoes', 'protestos', 'certidao-civel-tj', 'certidao-justica-federal'] as $slug) {
        $link = $this->h.'/app/certidoes/'.$slug.'/pedir?pessoa='.$id;
        $pagina->assertSee($link, false);
        $form = $this->get($link.'&painel=1')->assertOk()->assertSee('gaveta-consulta')
            ->assertSee('gc-origem')->assertSee('da_pessoa[pessoa]', false)->assertDontSee('11144477735');
        if ($slug === 'certidao-civel-tj') {
            $form->assertSee('name="uf"', false)->assertDontSee('Consulta nacional');
        } else {
            $form->assertDontSee('name="uf"', false)->assertSee('Consulta nacional');
        }
    }
    paAvulsa($this->conta, 'dividas', FichaPedido::PRONTO, paFontes([['PGFN', 'divida', 'positiva']]));
    paAvulsa($this->conta, 'sancoes', FichaPedido::PRONTO, paFontes([['CEIS', 'sancao', 'positiva']]));
    $this->get($url)->assertOk()->assertSee('href="#tema-dividas"', false)->assertSee('href="#tema-sancoes"', false)
        ->assertSee('PGFN')->assertSee('CEIS')->assertSee('a conferir')->assertDontSee('Há sanção registrada');
});

it('cadastra e edita sem pedido nem HTTP e abre a avulsa preenchida', function () {
    Illuminate\Support\Facades\Http::fake();
    $url = $this->h.'/app/pessoas';
    $this->actingAs($this->conta)->get($url.'/nova')->assertOk()->assertSee('CPF ou CNPJ');
    $this->post($url, ['documento' => '111.444.777-35', 'nome' => 'Ana Lima'])->assertSessionHas('status', 'Pessoa cadastrada.');
    $p = FichaPessoa::sole();
    expect($p->documento)->toBe('11144477735')->and($p->tipo)->toBe('PF');
    $url .= '/'.$p->id;
    $this->get($url.'/editar?painel=1')->assertOk()->assertSee('Ana Lima')->assertDontSee($p->documento);
    $this->postJson($url, ['nome' => 'Ana Silva', 'nascimento' => '1990-02-01'])->assertOk()->assertJsonPath('url', $url);
    expect($p->fresh()->nascimento->toDateString())->toBe('1990-02-01');
    $this->post($url, ['nome' => 'Outra', 'documento' => '52998224725'])->assertSessionHasErrors('documento');
    expect(FichaPedido::count())->toBe(0);
    Illuminate\Support\Facades\Http::assertNothingSent();
    app()->instance('ficha.consultas_pessoa', ['protestos' => ['SP' => ['PF' => 5.98]]]);
    $link = $this->h.'/app/certidoes/protestos/pedir?pessoa='.$p->id;
    $this->get($url)->assertOk()->assertSee('Não consultada')->assertDontSee('Onde apareceu')->assertSee('6 meses a partir do cadastro')->assertSee($link, false)
        ->assertSeeInOrder(['Processos', 'Protestos', 'Dívidas', 'Certidões', 'Sanções']);
    $this->get($link.'&painel=1')->assertOk()->assertSee('da_pessoa[pessoa]', false)->assertSee('Ana Silva')->assertDontSee($p->documento);
});

it('cadastra CNPJ com letras sem nascimento', function () {
    $url = $this->h.'/app/pessoas';
    $dados = ['documento' => '12.ABC.345/01DE-35', 'nome' => 'Empresa ABC'];
    $this->actingAs($this->conta)->postJson($url, $dados + ['nascimento' => '1990-01-01'])->assertJsonValidationErrors('nascimento');
    $this->postJson($url, $dados)->assertOk();
    $this->get($url.'?q=12ABC34501DE35')->assertSee('Empresa ABC');
    expect(FichaPessoa::sole()->documento)->toBe('12ABC34501DE35')->and(FichaPessoa::sole()->tipo)->toBe('PJ');
});

it('recusa dados inválidos no cadastro', function ($campo, $valor) {
    $this->actingAs($this->conta)->postJson($this->h.'/app/pessoas', [$campo => $valor] + ['documento' => '11144477735', 'nome' => 'Ana Lima'])
        ->assertUnprocessable()->assertJsonValidationErrors($campo);
    expect(FichaPessoa::count())->toBe(0);
})->with([['documento', '11144477734'], ['nome', ''], ['nascimento', now()->addDay()->toDateString()]]);

it('completa somente lacunas e mantém o mesmo documento independente em outra conta', function () {
    $url = $this->h.'/app/pessoas';
    $dados = ['documento' => '11144477735', 'nome' => 'Ana Lima'];
    $this->actingAs($this->conta)->post($url, $dados);
    $p = FichaPessoa::sole();
    foreach (['1990-01-01', '1998-02-03'] as $data) {
        $this->post($url, ['nome' => 'Outro nome', 'nascimento' => $data] + $dados)
            ->assertRedirect($url.'/'.$p->id)->assertSessionHas('status', 'Esta pessoa já estava na sua conta.');
    }
    expect(FichaPessoa::sole()->nome)->toBe('Ana Lima')->and($p->fresh()->nascimento->toDateString())->toBe('1990-01-01');
    $this->actingAs(paConta('outra@example.org'))->get($url.'/'.$p->id.'/editar')->assertNotFound();
    $this->post($url.'/'.$p->id, $dados)->assertNotFound();
    $this->post($url, $dados)->assertSessionHas('status', 'Pessoa cadastrada.');
    expect(FichaPessoa::count())->toBe(2);
});

it('visitante não cadastra e colega cadastra na conta do dono', function () {
    $dados = ['documento' => '11144477735', 'nome' => 'Ana Lima'];
    $this->post($this->h.'/app/pessoas', $dados)->assertNotFound();
    expect(FichaPessoa::count())->toBe(0);
    $colega = User::factory()->create(['origem_cadastro' => 'ficha']);
    AccountMember::create(['account_id' => app(AccountService::class)->ensureForOwner($this->conta)->account_id, 'user_id' => $colega->id,
        'papel' => AccountMember::PAPEL_OPERADOR, 'entrou_em' => now()]);
    $this->actingAs($colega)->post($this->h.'/app/pessoas', $dados)->assertRedirect();
    expect(FichaPessoa::sole()->user_id)->toBe($this->conta->id);
});

it('ordena pela aparição ou cadastro e filtra só cadastradas sem pedido', function () {
    $url = $this->h.'/app/pessoas';
    $this->actingAs($this->conta)->post($url, ['documento' => '52998224725', 'nome' => 'Ana Lima']);
    $this->travel(1)->day();
    paPedido($this->conta);
    $this->travel(1)->day();
    $this->post($url, ['documento' => '12ABC34501DE35', 'nome' => 'Empresa ABC']);
    $this->get($url)->assertOk()->assertSeeInOrder(['Empresa ABC', 'MARIA SOUZA PRADO', 'Ana Lima']);
    $this->get($url.'?papel=cadastradas')->assertOk()->assertSee('Não consultada')->assertSee('Cadastradas <span>2</span>', false)->assertDontSee('MARIA SOUZA PRADO')
        ->assertSeeInOrder(['Empresa ABC', 'Cadastrada', now('America/Sao_Paulo')->format('d/m/Y'), 'Ana Lima']);
});
