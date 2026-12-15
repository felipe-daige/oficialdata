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

it('o menu tem Pessoas logo abaixo de Meus relatórios, também no celular', function () {
    $html = $this->actingAs($this->conta)->get($this->h.'/app/relatorios')->assertOk()->getContent();

    $nav = substr($html, (int) strpos($html, 'class="a-nav"'));
    $relatorios = strpos($nav, 'href="'.$this->h.'/app/relatorios"');
    $pessoas = strpos($nav, 'href="'.$this->h.'/app/pessoas"');
    // No menu lateral e na barra do celular; no lateral, logo depois de Meus relatórios.
    expect(substr_count($html, 'href="'.$this->h.'/app/pessoas"'))->toBe(2)
        ->and($pessoas)->toBeGreaterThan($relatorios)
        ->and(substr_count(substr($nav, $relatorios, $pessoas - $relatorios), 'href='))->toBe(1);
});

it('"Já tenho a matrícula" fica no topo de Pessoas e de Meus relatórios, nunca no menu', function () {
    $ja = 'href="'.$this->h.'/app/certidoes/leitura-matricula/pedir"';
    $abrir = fn (string $caminho) => $this->actingAs($this->conta)->get($this->h.$caminho)->assertOk()->getContent();
    $parte = function (string $regex, string $html): string {
        expect(preg_match($regex, $html, $m))->toBe(1);

        return $m[0];
    };

    // Vazia: segundo botão, ao lado de Nova ficha. Só ali, sem repetir no topo nem no menu.
    $vazia = $abrir('/app/pessoas');
    expect($parte('#<section class="pp-vazio">.*?</section>#s', $vazia))->toContain('Nova ficha')->toContain($ja)
        ->and(substr_count($vazia, $ja))->toBe(1);

    // Meus relatórios: no topo, com ou sem pedido, e abre na gaveta (o nome em <strong> é o título dela).
    $topo = fn () => $parte('#<header class="a-cab a-cab--linha">.*?</header>#s', $abrir('/app/relatorios'));
    $naGaveta = '#'.preg_quote($ja, '#').' data-relatorio>.*?<strong>Já tenho a matrícula</strong>#s';
    expect($topo())->toMatch($naGaveta)
        ->and(substr_count($abrir('/app/relatorios'), $ja))->toBe(1)
        ->and($abrir('/app/certidoes/leitura-matricula/pedir?painel=1'))->toContain('js/ficha-campo-pdf.js')->toContain('id="ficha-leitura"');

    // Com gente na lista: no topo, junto da busca, e continua quando a busca não acha ninguém.
    paPedido($this->conta, paResultado());
    foreach (['/app/pessoas', '/app/pessoas?q=ninguem'] as $caminho) {
        $lista = $abrir($caminho);
        expect($parte('#<header class="a-cab a-cab--linha pp-cab">.*?</header>#s', $lista))->toContain($ja)
            ->and(substr_count($lista, $ja))->toBe(1);
    }
    expect($topo())->toMatch($naGaveta)
        ->and(substr_count($abrir('/app/relatorios'), $ja))->toBe(1);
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
        ->assertSee('Onde apareceu')->assertSee('Posso comprar?')->assertSee('Matrícula 48213')->assertSee($this->h.'/app/relatorios/'.$p->token, false)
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
        ->assertSee('o resultado está no PDF dele')->assertDontSee('foi conferido ainda')->assertDontSee('não consultado');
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
