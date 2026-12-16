<?php

use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function alfConta(array $s = []): User
{
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => 'marina@exemplo.com', 'name' => 'Marina', 'sobrenome' => 'Costa']);
}

function alfPedido(User $u, string $status = FichaPedido::PRONTO, array $s = []): FichaPedido
{
    return FichaPedido::create($s + ['token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status,
        'dados' => ['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Campinas', 'uf' => 'SP'],
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']]], 'valor' => 133.51, 'emolumento' => 23.86]);
}

function alfRelatorio(FichaPedido $p, array $s = []): RelatorioPedido
{
    $r = RelatorioPedido::create($s + ['user_id' => $p->user_id, 'tipo' => 'imovel', 'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'arquivos/1/a.pdf', 'paginas' => 38,
        'composicao' => ['retencao' => ['expira_em' => '2027-06-03T12:00:00+00:00']]]);
    $p->update(['relatorio_pedido_id' => $r->id]);

    return $r;
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('a ficha pronta mostra o carimbo, os motivos do semáforo e a lista de antes de assinar, sem dado do vendedor', function () {
    $u = alfConta();
    $p = alfPedido($u);
    alfRelatorio($p, ['semaforo' => 'amarelo', 'achados' => ['semaforo' => ['cor' => 'amarelo', 'gatilhos' => [
        ['cor' => 'amarelo', 'texto' => 'Hipoteca em vigor (R.6): condiciona a venda.'],
        ['cor' => 'amarelo', 'texto' => 'Vendedor MARIA DA SILVA: pontos de atenção nas certidões e processos.'],
    ]]]]);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('t-topo', false)->assertSee('Matrícula 48213')->assertSee('4º Registro de Imóveis de Campinas, SP')
        ->assertSee('Amarelo')->assertSee('Hipoteca em vigor (R.6): condiciona a venda.')->assertSee('Antes de assinar, peça')
        ->assertSee('PDF de 38 páginas. Disponível até 03/06/2027.')
        ->assertSee('data-tela="simples"', false)->assertDontSee('11144477735')->getContent();
    expect($html)->not->toContain('—');
    $this->get($this->h.'/app/pedidos')->assertSee('title="2 pontos de atenção"', false);
});

it('a conta abre a ficha pela área; quem tem só o link vê a mesma ficha, sem o menu, com o convite para criar a senha', function () {
    $u = alfConta();
    $p = alfPedido($u, FichaPedido::EM_PRODUCAO);
    alfRelatorio($p, ['status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'arquivo_path' => null]);

    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertDontSee('a-rail', false)->assertSee('Criar a senha')
        ->assertSee('Lendo e traduzindo os registros')->assertSee('aria-current="step"', false);
    $this->actingAs(alfConta(['email' => 'outra@exemplo.com']))->get($this->h.'/app/relatorios/'.$p->token)->assertOk()
        ->assertDontSee('a-rail', false)->assertDontSee('Criar a senha')->assertSee('Minha conta');
    // Na conta, o endereço é o curto, com a trilha de volta a Pedidos; o longo leva a ele.
    $this->actingAs($u)->get($this->h.'/app/relatorios/'.$p->token)->assertRedirect($this->h.'/app/pedido/'.$p->codigo());
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('href="'.$this->h.'/app/pedidos">Pedidos</a>', false)
        ->assertSee('data-nome="processando-relatorio"', false)->assertSee('data-andamento="'.$this->h.'/pedidos/'.$p->token.'/andamento"', false)
        ->assertDontSee('Criar a senha');
});

it('o Pix pendente vira a faixa limão de Pedidos, com o prazo, e conta no menu', function () {
    $u = alfConta();
    $p = alfPedido($u, FichaPedido::AGUARDANDO_PAGAMENTO);

    $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSee('class="pd-espera" href="'.$this->h.'/app/pedido/'.$p->codigo().'"', false)
        ->assertSee('Esperando você: falta um Pix de R$ 133,51')->assertSee('Pagar agora')->assertSee('Vale até amanhã')->assertSee('<span aria-hidden="true">1</span>', false);
});

it('marcar o que já foi pedido fica guardado no pedido, e só vale para ficha pronta', function () {
    $u = alfConta();
    $p = alfPedido($u);
    alfRelatorio($p, ['semaforo' => 'verde', 'achados' => ['semaforo' => ['cor' => 'verde', 'gatilhos' => []]]]);
    $url = $this->h.'/pedidos/'.$p->token.'/feito';

    $this->postJson($url, ['item' => 2, 'feito' => true])->assertOk()->assertJson(['feitos' => [2]]);
    $this->postJson($url, ['item' => 0, 'feito' => true])->assertOk()->assertJson(['feitos' => [0, 2]]);
    $this->postJson($url, ['item' => 2, 'feito' => false])->assertOk()->assertJson(['feitos' => [0]]);
    $this->postJson($url, ['item' => 'x', 'feito' => true])->assertStatus(422);
    expect($p->fresh()->dados['feitos'])->toBe([0])->and($p->fresh()->dados['imovel']['matricula'])->toBe('48213');
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertSee('data-item="0" checked', false)->assertDontSee('data-item="1" checked', false);

    $outro = alfPedido($u, FichaPedido::EM_PRODUCAO);
    $this->postJson($this->h.'/pedidos/'.$outro->token.'/feito', ['item' => 0, 'feito' => true])->assertNotFound();
});

it('em Pedidos, cada relatório leva ao pedido e as certidões ficam na outra aba', function () {
    $html = $this->actingAs(alfConta())->get($this->h.'/app/pedidos')->assertOk()
        ->assertSee('value="relatorios" checked', false)->assertSee('href="'.$this->h.'/app/certidoes/inteiro-teor/pedir" data-relatorio', false)->getContent();
    expect($html)->not->toContain('—');
    // O que consultamos no CPF ou CNPJ de cada pessoa fica recolhido, antes de pedir.
    $this->get($this->h.'/app/pedidos')->assertSee('<details class="fi-cpf"', false)->assertSee(\App\Support\Ficha\ConsultasPessoaFicha::RESUMO)
        ->assertSeeInOrder(['O vendedor', 'Donos dos últimos 5 anos']);
    $this->get($this->h.'/app/pedidos?aba=certidoes')->assertOk()->assertSee('value="certidoes" checked', false);
});

it('sem pedidos, a área oferece as fichas com o preço e diz que o histórico está vazio', function () {
    $this->actingAs(alfConta())->get($this->h.'/app/pedidos')->assertOk()->assertSee('<h1>Pedidos</h1>', false)->assertSee('Novo pedido')
        ->assertSee('href="'.$this->h.'/app/relatorios/posso-comprar/pedir"', false)->assertSee('R$ 129 + emolumento')->assertSee('Vou comprar ou vender')
        ->assertSee('Nenhum pedido na conta ainda.')->assertDontSee('id="pd-busca"', false);
});

it('com pedido de colega, a lista oferece o filtro Só os meus e mostra quem pediu', function () {
    $dono = alfConta();
    $colega = User::factory()->create(['origem_cadastro' => 'ficha', 'name' => 'Bruno', 'sobrenome' => 'Reis']);
    alfPedido($dono, FichaPedido::PRONTO, ['autor_user_id' => $colega->id]);

    $this->actingAs($dono)->get($this->h.'/app/pedidos')->assertOk()->assertSee('Só os meus')->assertSee('Quem pediu')->assertSee('Bruno Reis');
    $sozinha = alfConta(['email' => 'so@exemplo.com']);
    alfPedido($sozinha);
    $this->actingAs($sozinha)->get($this->h.'/app/pedidos')->assertOk()->assertDontSee('Só os meus');
});

it('Plano e crédito diz o que o crédito ainda paga e liga cada ficha da régua ao extrato', function () {
    $u = alfConta(['credits' => 129.35, 'credito_campanha_restante' => 89.35, 'credito_campanha_expira_em' => now()->addDays(50)]);
    $p = alfPedido($u);
    $r = alfRelatorio($p);
    $grant = SaldoTransacao::create(['user_id' => $u->id, 'amount' => 199, 'balance_after' => 199, 'type' => 'credito_campanha', 'description' => 'Crédito do plano Corretor']);
    $debito = SaldoTransacao::create(['user_id' => $u->id, 'amount' => -133.51, 'balance_after' => 65.49, 'type' => 'relatorio', 'valor_campanha' => 109.65,
        'description' => 'Relatório · 111.444.777-35', 'source_type' => RelatorioPedido::class, 'source_id' => $r->id]);

    $this->actingAs($u)->get($this->h.'/app/plano')->assertOk()
        ->assertSeeInOrder(['Crédito</h2>', 'R$ 89,35', 'Saldo da conta</h2>', 'R$ 40,00'], false)->assertSee('<strong>1×</strong><em>Pronto para anunciar</em>', false)
        ->assertSee('data-mov="'.$debito->id.'"', false)->assertSee('Matrícula 48213, Campinas, SP')
        ->assertSee('- R$ 109,65')->assertSee('- R$ 23,86')->assertSee('+ R$ 199,00')->assertSee('O mês começou com R$ 199,00.')
        ->assertDontSee('111.444.777-35')->assertSee('Ver os planos');
    expect($grant->id)->toBeLessThan($debito->id);
});

it('Equipe mostra quanto cada pessoa pediu no mês, sem contar o Pix que venceu', function () {
    $dono = alfConta();
    alfPedido($dono);
    alfPedido($dono, FichaPedido::EXPIRADO);

    $this->actingAs($dono)->get($this->h.'/app/equipe')->assertOk()->assertSee('você pediu 1 ficha, R$ 133,51.')
        ->assertSee('R$ 133,51</strong> em 1 ficha neste mês', false)->assertSee('dono da conta');
});

it('a nova ficha logada usa a área e o recibo com crédito e saldo; sem conta, o site com os dados do comprador', function () {
    $u = alfConta(['credits' => 40, 'credito_campanha_restante' => 0]);
    $this->actingAs($u)->get($this->h.'/app/relatorios/posso-comprar/pedir')->assertOk()->assertSee('a-rail', false)
        ->assertSee('data-doc-alvo="mat"', false)->assertDontSee('name="comprador[email]"', false)->assertSee('&quot;conta&quot;:true', false);
    auth()->logout();
    $this->get($this->h.'/produtos/posso-comprar/pedir')->assertOk()->assertDontSee('a-rail', false)
        ->assertSee('name="comprador[email]"', false)->assertSee('a a--site', false);
});

it('motivo com CPF ou CNPJ no lugar do nome aparece sem o número', function () {
    $u = alfConta();
    $p = alfPedido($u);
    alfRelatorio($p, ['semaforo' => 'vermelho', 'achados' => ['semaforo' => ['cor' => 'vermelho', 'gatilhos' => [
        ['cor' => 'vermelho', 'texto' => 'Vendedor 11144477735: alto risco nas certidões e processos.'],
        ['cor' => 'amarelo', 'texto' => 'Ação contra 12.345.678/0001-95 já existia quando o imóvel foi transmitido.'],
    ]]]]);

    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('alto risco nas certidões')
        ->assertDontSee('11144477735')->assertDontSee('12.345.678/0001-95');
});

it('a régua soma todas as fichas desde o crédito do mês, mesmo além de 20, e a devolução não infla o começo', function () {
    $u = alfConta(['credits' => 100, 'credito_campanha_restante' => 100, 'credito_campanha_expira_em' => now()->addDays(50)]);
    $p = alfPedido($u);
    $r = alfRelatorio($p);
    SaldoTransacao::create(['user_id' => $u->id, 'amount' => 1199, 'balance_after' => 0, 'type' => 'credito_campanha']);
    foreach (range(1, 25) as $i) {
        SaldoTransacao::create(['user_id' => $u->id, 'amount' => -50, 'balance_after' => 0, 'type' => 'relatorio', 'valor_campanha' => 50, 'source_type' => RelatorioPedido::class, 'source_id' => $r->id]);
    }
    SaldoTransacao::create(['user_id' => $u->id, 'amount' => 151, 'balance_after' => 0, 'type' => 'relatorio_estorno', 'valor_campanha' => 151, 'source_type' => RelatorioPedido::class, 'source_id' => $r->id]);

    $tela = app(App\Support\Ficha\AreaFicha::class)->plano($u->fresh());
    expect($tela['pedacos'])->toHaveCount(25)->and($tela['inicioRegua'])->toBe(1199.0)
        ->and($tela['movimentos'][0]['oque'])->toBe('Devolução: Matrícula 48213, Campinas, SP');
});

it('vermelho em Pronto para anunciar fala com quem vende, e busca sem matrícula não promete cartório', function () {
    $u = alfConta();
    $p = alfPedido($u, FichaPedido::PRONTO, ['produto' => 'pronto-para-anunciar']);
    alfRelatorio($p, ['semaforo' => 'vermelho', 'achados' => ['semaforo' => ['cor' => 'vermelho', 'gatilhos' => [['cor' => 'vermelho', 'texto' => 'Penhora em vigor (Av.12).']]]]]);
    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertSee('Antes de anunciar, tenha em mãos')->assertDontSee('Antes de qualquer pagamento');

    $b = alfPedido($u, FichaPedido::PRONTO, ['produto' => 'imoveis-da-pessoa']);
    $b->update(['dados' => ['tipo' => 'bens', 'ufs' => ['SP']]]);
    alfRelatorio($b, ['tipo' => 'bens', 'achados' => ['termometro' => ['faixa' => 'localizados', 'contagens' => ['marca' => 1]]]]);
    $this->get($this->h.'/app/pedido/'.$b->codigo())->assertSee('1 marca registrada')->assertSee('nas bases consultadas')->assertDontSee('aparece em cartórios')->assertDontSee('Para confirmar');
});

it('com a certidão de IPTU negativa, o item do IPTU sai da lista da tela, como no PDF', function (string $produto, array $achados, bool $aparece) {
    $u = alfConta();
    $p = alfPedido($u, FichaPedido::PRONTO, ['produto' => $produto]);
    alfRelatorio($p, ['semaforo' => 'verde', 'achados' => $achados + ['semaforo' => ['cor' => 'verde', 'gatilhos' => []]]]);

    $r = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('Habite-se e averbação da construção');
    $aparece ? $r->assertSee('Certidão negativa de débitos de IPTU') : $r->assertDontSee('Certidão negativa de débitos de IPTU');
})->with([
    'compra, negativa' => ['posso-comprar', ['iptu_negativa' => true], false],
    'anunciar, negativa' => ['pronto-para-anunciar', ['iptu_negativa' => true], false],
    'compra, não negativa' => ['posso-comprar', ['iptu_negativa' => false], true],
    'relatório antigo, sem a marca' => ['posso-comprar', [], true],
]);

it('certidões avulsas: a área lista os documentos à venda e cada um abre o pedido com a conta', function () {
    $u = alfConta();
    $html = $this->actingAs($u)->get($this->h.'/app/certidoes')->assertOk()
        ->assertSee('Certidões e pesquisas')->assertSee('resumo-inteiro-teor')->assertSee('Solicitar certidão')
        // Desenho de 14/12/2026: filtros grandes com o que tem dentro, nomes claros.
        ->assertSeeInOrder(['Do imóvel', 'Matrícula, certidões e IPTU', 'Imóveis da pessoa', 'Onde o CPF ou CNPJ tem imóvel'])
        ->assertDontSee('Por CPF ou CNPJ · ')
        // Cartão: ícone do tipo (o selo da gaveta), para que serve, preço e prazo; fé pública como etiqueta.
        ->assertSee('data-selo', false)->assertSee('Penhora, hipoteca ou outra garantia registrada.')
        ->assertSee('a-doc-tile__fe">Fé pública', false)->assertSee('a-doc-tile__preco">R$ 7,90</b>', false)
        // O ONR, igual em quase todos, sobe para uma linha; o cartão só diz o emissor quando é outro.
        ->assertSee('Emitidos por: Cartório de imóveis (ONR)')->assertDontSee('a-doc-tile__emissor">Cartório de imóveis (ONR)', false)
        ->assertSee('a-doc-tile__emissor">Prefeitura da cidade', false)
        // Resumo: o que você informa, o emolumento explicado e o atalho entre matrícula e inteiro teor.
        ->assertSee('Você informa')->assertSee('O número da matrícula')->assertSee('Emolumento é o valor oficial do cartório')
        ->assertSee('Só quer ler?')->assertSee('Precisa para a escritura?')
        // A gaveta do pedido: X com destino dito para leitor de tela, selo e corpo preenchidos pelo ficha-painel.js.
        ->assertSee('data-painel-fechar', false)->assertSee('Fechar e voltar às certidões')->assertSee('data-painel-corpo', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/matricula/pedir"', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/inteiro-teor/pedir"', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/certidao-onus/pedir"', false)
        ->assertSee('href="'.$this->h.'/app/certidoes/outras-certidoes/pedir"', false)
        ->assertSee('Certidão de ônus e alienações')->assertSee('+ emolumento')
        // A certidão de IPTU é da prefeitura: preço fechado, sem cartório.
        ->assertSee('href="'.$this->h.'/app/certidoes/certidao-iptu/pedir"', false)->assertSee('Sem emolumento. A prefeitura não cobra.')
        ->getContent();
    // As certidões são uma aba de Pedidos (16/12/2026): é ele que acende nesta tela e no formulário do documento.
    $aceso = '#href="'.preg_quote($this->h, '#').'/app/pedidos"\s+aria-current="page"#';
    expect($html)->not->toContain('—')->toMatch($aceso)->toMatch('#a-doc-tile__preco">R\$ [\d.,]+ \+ emolumento</b>#')
        ->and($this->actingAs($u)->get($this->h.'/app/certidoes/certidao-onus/pedir')->assertOk()->getContent())->toMatch($aceso);
});

it('no celular, a barra põe Pedir no meio e leva equipe e perfil para Mais', function () {
    $u = alfConta();
    $barra = function (string $caminho) use ($u) {
        preg_match('#<nav class="a-nav-cel".*?</nav>#s', $this->actingAs($u)->get($this->h.$caminho)->assertOk()->getContent(), $m);

        return $m[0];
    };
    $texto = fn (string $html) => trim(preg_replace('/\s+/', ' ', strip_tags($html)));

    $relatorios = $barra('/app/pedidos');
    expect($texto($relatorios))->toBe('Pedidos Pessoas Pedir Plano Mais Equipe Meu perfil')
        ->and($relatorios)->not->toContain('a-nav-cel__mais-atual')
        ->and($barra('/app/equipe'))->toMatch('#<summary\s+class="a-nav-cel__mais-atual"\s*>#')
        ->toMatch('#href="'.preg_quote($this->h, '#').'/app/equipe"\s+aria-current="page"#')
        ->and($barra('/app/plano'))->not->toContain('a-nav-cel__mais-atual')
        ->and($barra('/app/certidoes'))->toMatch('#href="'.preg_quote($this->h, '#').'/app/pedidos"\s+aria-current="page"#');
});

it('abre o formulário da conta no painel com a cotação específica do documento', function () {
    $this->actingAs(alfConta())->get($this->h.'/app/certidoes/certidao-onus/pedir?painel=1')
        ->assertOk()->assertSee('pedido-incorporado')->assertSee('id="ficha-form"', false)
        ->assertSee('/documentos/certidao-onus/cotar')->assertSee('js/ficha-certidao.js')
        ->assertDontSee('aria-label="Qual documento"', false)->assertDontSee('class="a a-app"', false)
        // O topo da gaveta já diz o nome do documento: o formulário não repete.
        ->assertDontSee('<h2>Certidão de ônus e alienações</h2>', false);
    // Fora da gaveta, a página inteira continua com o título.
    $this->get($this->h.'/app/certidoes/certidao-onus/pedir')->assertOk()->assertSee('<h2>Certidão de ônus e alienações</h2>', false);
});

it('certidões avulsas: Pedidos leva a elas, com ou sem pedido na conta', function () {
    $u = alfConta();
    foreach ([0, 1] as $n) {
        $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSee('Certidões e consultas')
            ->assertSee('href="'.$this->h.'/app/certidoes/matricula/pedir"', false)->assertSee('href="'.$this->h.'/app/certidoes"', false);
        alfPedido($u);
    }
});

it('certidões avulsas: sem login vai a entrar, e com a venda desligada não existe', function () {
    $this->get($this->h.'/app/certidoes')->assertRedirect();
    config(['app.ficha_compra' => false]);
    $this->actingAs(alfConta())->get($this->h.'/app/certidoes')->assertNotFound();
});

it('redireciona os links antigos da conta para a área autenticada', function () {
    $this->get($this->h.'/app/historico?page=2')->assertMovedPermanently()->assertRedirect($this->h.'/app/pedidos?page=2');
    $this->get($this->h.'/conta/pedidos')->assertMovedPermanently()->assertRedirect($this->h.'/app/pedidos');
    $token = str_repeat('a', 40);
    // As duas listas iguais viraram uma (16/12/2026).
    $this->get($this->h.'/app/relatorios')->assertMovedPermanently()->assertRedirect($this->h.'/app/pedidos');
    $this->get($this->h.'/app/pedidos/'.$token)->assertNotFound();
    $this->get($this->h.'/conta/documentos')->assertMovedPermanently()->assertRedirect($this->h.'/app/certidoes');
    $this->get($this->h.'/conta/admin/pedidos?page=2')->assertMovedPermanently()->assertRedirect($this->h.'/app/admin/pedidos?page=2');
});

it('oferece criar relatório em painel mesmo quando a conta já tem pedidos', function () {
    $u = alfConta();
    alfPedido($u);
    $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSee('Novo pedido')->assertSee('data-relatorio', false)->assertSee('data-form-painel', false)
        ->assertDontSee('/app/historico');
    $this->get($this->h.'/app/relatorios/posso-comprar/pedir?painel=1')->assertOk()
        ->assertSee('pedido-incorporado')->assertDontSee('class="a a-app"', false);
});

it('Pedidos pagina a conta do mais recente para o mais antigo', function () {
    $url = $this->h.'/app/pedidos';
    $this->get($url)->assertRedirect();
    $user = alfConta();
    $this->actingAs($user)->get($url)->assertOk()->assertSee('Nenhum pedido na conta ainda.');
    $outro = alfPedido(alfConta(['email' => 'outra@exemplo.com']));
    $antigo = alfPedido($user);
    for ($i = 0; $i < 20; $i++) {
        $recente = alfPedido($user);
    }
    $this->get($url)->assertOk()->assertSee($recente->codigo())->assertDontSee($antigo->codigo())
        ->assertDontSee($outro->codigo())->assertSee('Mais antigos');
    $this->get($url.'?page=2')->assertOk()->assertSee($antigo->codigo())->assertDontSee($recente->codigo())
        ->assertDontSee($outro->codigo())->assertSee('Mais recentes');
});

/* Kit da escritura na área: a espera do cartório e a lista do que saiu. */

function alfKit(User $u, string $status): FichaPedido
{
    return alfPedido($u, $status, ['produto' => 'kit-da-escritura', 'dados' => ['modo' => 'escritura',
        'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Rio de Janeiro', 'uf' => 'RJ'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01', 'uf' => null]]]]);
}

it('área mostra o kit aguardando o cartório', function () {
    $u = alfConta();
    $p = alfKit($u, FichaPedido::EM_PRODUCAO);
    alfRelatorio($p, ['status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO, 'arquivo_path' => null,
        'composicao' => ['opcoes' => ['modo' => 'escritura']]]);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('Kit da escritura')->assertSee('Aguardando o cartório')->assertSee('Certidões do vendedor')
        ->assertDontSee('Lendo e traduzindo os registros')->getContent();
    expect($html)->not->toContain('—');
});

it('kit pronto diz quantos documentos saíram e onde pedir o que faltou, sem semáforo', function () {
    $u = alfConta();
    $p = alfKit($u, FichaPedido::PRONTO);
    alfRelatorio($p, ['semaforo' => null, 'composicao' => ['opcoes' => ['modo' => 'escritura'], 'retencao' => ['expira_em' => '2027-06-03T12:00:00+00:00']],
        'achados' => ['documentos' => [
            ['chave' => 'registradores_certidao', 'documento' => 'Certidão de inteiro teor da matrícula', 'orgao' => '4º RI', 'pessoa' => null, 'emissao' => '07/12/2026', 'resultado' => 'Com fé pública', 'emitida' => true, 'orientacao' => null],
            ['chave' => 'cndt', 'documento' => 'Certidão trabalhista (CNDT)', 'orgao' => 'TST', 'pessoa' => 'MARIA DA SILVA', 'emissao' => '07/12/2026', 'resultado' => 'Negativa', 'emitida' => true, 'orientacao' => null],
            ['chave' => 'certidao_tjrj_civel', 'documento' => 'Certidão cível do Tribunal de Justiça', 'orgao' => 'TJRJ', 'pessoa' => 'MARIA DA SILVA', 'emissao' => null, 'resultado' => 'Não emitida', 'emitida' => false, 'orientacao' => 'Peça em TJRJ.'],
        ]]]);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('2 de 3 documentos emitidos')->assertSee('Certidão cível do Tribunal de Justiça')->assertSee('Peça em TJRJ.')
        ->assertDontSee('Antes de assinar, peça')->assertDontSee('Amarelo')->getContent();
    expect($html)->not->toContain('—')->not->toContain('11144477735');
});

/* Catálogo "Criar relatório" da área: segue os mesmos portões da vitrine (Posso alugar?, Kit da escritura). */

it('catálogo da área mostra o Posso alugar? aberto e o kit só ao admin', function () {
    config(['app.papel' => 'ficha', 'app.ficha_posso_alugar' => 'todos', 'app.ficha_kit_escritura' => 'admin']);
    $cliente = alfConta();
    $admin = alfConta(['email' => 'admin@exemplo.com', 'is_admin' => true]);

    $this->actingAs($cliente)->get($this->h.'/app/pedidos')->assertOk()
        ->assertSee('/app/relatorios/posso-alugar/pedir', false)->assertDontSee('/app/relatorios/kit-da-escritura/pedir', false);
    $html = $this->actingAs($admin)->get($this->h.'/app/pedidos')->assertOk()
        ->assertSee('/app/relatorios/posso-alugar/pedir', false)->assertSee('/app/relatorios/kit-da-escritura/pedir', false)
        ->assertSee('Kit da escritura')->getContent();
    expect($html)->not->toContain('—');
});

it('todo relatório do catálogo aparece na área: disponível com link de pedido, o resto como em breve', function () {
    config(['app.ficha_posso_alugar' => 'todos', 'app.ficha_kit_escritura' => 'todos']);
    $u = alfConta();
    $this->actingAs($u);
    $html = $this->get($this->h.'/app/pedidos')->assertOk()->getContent();
    $produtos = App\Support\Ficha\ProdutosFicha::todos();

    foreach ($produtos as $p) {
        expect($html)->toContain($p['nome']);
        $p['disponivel']
            ? expect($html)->toContain('/app/relatorios/'.$p['slug'].'/pedir')
            : expect($html)->not->toContain('/produtos/'.$p['slug'])->and($html)->toContain('Em breve');
    }
    $pedir = $this->get($this->h.'/app/relatorios/posso-comprar/pedir')->assertOk()->getContent();
    foreach (array_filter($produtos, fn ($p) => $p['disponivel']) as $p) {
        expect($pedir)->toContain('/app/relatorios/'.$p['slug'].'/pedir');
    }
});

/* Vigia até a escritura na área: agenda, consultas e avisos lidos de `dados.motor.vigia` (MotorApi). */

function alfVigia(User $u, string $status = FichaPedido::EM_PRODUCAO, array $motor = []): FichaPedido
{
    return FichaPedido::create(['token' => Str::random(40), 'produto' => 'vigia-ate-a-escritura', 'user_id' => $u->id, 'autor_user_id' => $u->id,
        'status' => $status, 'protocolo_oficialdata' => 901, 'pago_em' => now()->subDays(8), 'valor' => 109.0, 'emolumento' => 60.0,
        'arquivo_path' => $status === FichaPedido::PRONTO ? 'arquivos/1/vigia.pdf' : null,
        'dados' => ['modo' => 'vigia', 'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], 'escritura_em' => '2027-01-29',
            'motor' => array_replace(['etapa' => 'vigia', 'vigia' => ['escritura_em' => '2027-01-29', 'vespera_em' => '2027-01-28T10:00:00+00:00',
                'proxima_rodada' => '2026-12-22T13:00:00+00:00',
                'rodadas' => [['data' => '2026-12-08T13:05:00+00:00', 'situacao' => 'base', 'nao_conferidas' => []],
                    ['data' => '2026-12-15T13:05:00+00:00', 'situacao' => 'parcial', 'nao_conferidas' => ['protestos']]],
                'alertas' => [['id' => 'a1', 'tipo' => 'processo', 'vendedor' => 'MARIA DA SILVA',
                    'texto' => 'MARIA DA SILVA: processo que não aparecia na primeira consulta. Execução, nº 5009999-11.2026.8.13.0024.', 'data' => '2026-12-15T13:05:00+00:00']]]], $motor)]]);
}

it('vigia em andamento mostra até quando vigia, as consultas e os avisos, sem CPF', function () {
    $u = alfConta();
    $p = alfVigia($u);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('Vigiando até 29/01/2027')->assertSee('Próxima consulta em 22/12/2026')
        ->assertSee('processo que não aparecia na primeira consulta')->assertSee('Primeira consulta')->assertSee('Consulta semanal')
        ->assertSee('Protestos não respondeu')->assertDontSee('11144477735')->getContent();
    expect($html)->not->toContain('—');

    $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSee('1 aviso');
});

it('vigia pronto lista os avisos e o PDF final', function () {
    $u = alfConta();
    $p = alfVigia($u, FichaPedido::PRONTO, ['resultado' => ['paginas' => 6]]);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('1 aviso no acompanhamento')->assertSee('processo que não aparecia na primeira consulta')
        ->assertSee('Baixar o PDF')->assertDontSee('11144477735')->getContent();
    expect($html)->not->toContain('—');
});

/* Monitor do cartório junto do Vigia (Felipe, 09/12/2026: opcional, pelo preço do avulso): o Vigia oferece e mostra o monitor. */

it('vigia em andamento oferece o monitor do cartório, com o imóvel e o vigia no endereço', function () {
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    $u = alfConta();
    $p = alfVigia($u);

    $html = $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertSee('Incluir o monitor do cartório')->getContent();
    expect($html)->toContain(e('/app/certidoes/monitor-registral/pedir?'.http_build_query(['uf' => 'MG', 'municipio' => 'Belo Horizonte', 'cartorio' => '4',
        'matricula' => '48213', 'vigia' => $p->token])));
});

it('o monitor pedido pelo vigia aparece nele com a situação, sem oferecer de novo', function () {
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    $u = alfConta();
    $p = alfVigia($u);
    FichaPedido::create(['token' => Str::random(40), 'produto' => 'documento-monitor-registral', 'user_id' => $u->id, 'autor_user_id' => $u->id,
        'status' => FichaPedido::EM_PRODUCAO, 'protocolo_oficialdata' => 902, 'pago_em' => now(), 'valor' => 110.3, 'emolumento' => 70.4,
        'dados' => ['tipo' => 'documento', 'documento' => 'monitor-registral', 'vigia' => $p->id,
            'monitor' => ['uf' => 'MG', 'municipio' => 'Belo Horizonte', 'cartorio' => 4, 'matricula' => '48213'],
            'motor' => ['monitor' => ['protocolo_onr' => 'MR1', 'inicio' => '09/12/2026', 'termino' => '08/01/2027']]]]);

    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()
        ->assertSee('Monitor do cartório')->assertSee('Acompanhando até 08/01/2027')->assertDontSee('Incluir o monitor do cartório');
});

it('vigia fora dos estados do monitor não oferece o monitor', function () {
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    $u = alfConta();
    $p = alfVigia($u);
    $d = $p->dados;
    $d['imovel']['uf'] = 'BA';
    $p->update(['dados' => $d]);

    $this->actingAs($u)->get($this->h.'/app/pedido/'.$p->codigo())->assertOk()->assertDontSee('Incluir o monitor do cartório');
});

/* Área com menos texto (10/12/2026). */

it('Pedidos lista tipo, situação, data e valor, com filtros do que existe', function () {
    $u = alfConta();
    $p = alfPedido($u);
    alfPedido($u, FichaPedido::EM_PRODUCAO);

    $html = $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSeeInOrder(['href="'.$this->h.'/app/pedido/'.$p->codigo().'"', 'Matrícula 48213', 'Relatório'], false)
        ->assertSee('Hoje, ')->assertSee('R$ 133,51')->assertSee('Processando')->assertSee('data-filtro="relatorio"', false)->assertSee('data-filtro="producao"', false)
        ->assertSee('id="pd-busca"', false)->assertDontSee('data-filtro="certidao"', false)->assertDontSee('Só os meus')->getContent();
    expect($html)->not->toContain('11144477735')->not->toContain('—');
});

it('sem plano, a tela do plano mostra os planos para assinar ali mesmo', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $this->actingAs(alfConta())->get($this->h.'/app/plano')->assertOk()
        ->assertSee('Sem plano')->assertSee('Você paga cada ficha no pedido.')
        ->assertSeeInOrder(['>Entrada<', 'R$ 99', '+R$ 30', 'R$ 129', '>Corretor<', 'R$ 149', '+R$ 50', 'R$ 199'], false)
        ->assertSee('href="'.$this->h.'/app/planos?plano=ficha_corretor"', false)->assertDontSee('Ver os planos');
});

/* Consultas avulsas de pessoa na área (entrega 2 da ficha da pessoa): só as que têm preço nas opções da API. */

it('certidões: as consultas da pessoa à venda numa aba própria, com o preço a partir de', function () {
    app()->instance('ficha.consultas_pessoa', ['protestos' => ['SP' => ['PF' => 9.9, 'PJ' => 12.9]], 'processos' => ['SP' => ['PF' => null, 'PJ' => null]]]);
    $html = $this->actingAs(alfConta())->get($this->h.'/app/certidoes')->assertOk()
        ->assertSee('Certidões da pessoa')->assertSee('Processos, protestos e tribunais')->assertDontSee('Consultas da pessoa · ')
        ->assertSee('href="'.$this->h.'/app/certidoes/protestos/pedir"', false)->assertDontSee('/documentos/processos/pedir', false)
        ->assertSee('a partir de R$ 9,90')->assertSee('Solicitar consulta')
        ->assertSee('Sem emolumento. O preço muda com o estado e com o tipo de pessoa.')->getContent();
    expect($html)->not->toContain('—')->toMatch('#Certidões da pessoa</strong>.*?<b class="a-docs-aba__n">1</b>#s')
        ->toMatch('#a-doc-tile__preco">a partir de R\$ 9,90</b>#');
    $css = file_get_contents(public_path('css/ficha-area.css'));
    expect($css)->toContain('.a-docs-tela:has(input[value="consulta"]:checked) [data-docs-grupo="consulta"]');
    // Sem pedido, abre na primeira aba; o "Ver todas" das consultas da pessoa abre na aba delas.
    expect($html)->toMatch('#value="imovel"\s+checked#')->not->toMatch('#value="consulta"\s+checked#');
    $this->actingAs(alfConta(['email' => 'outra@exemplo.com']))->get($this->h.'/app/certidoes?aba=consulta')->assertOk()
        ->assertSee('value="consulta" checked', false)->assertDontSee('value="imovel" checked', false);
});

it('Pedidos: as consultas da pessoa que vendem aparecem; sem nenhuma, o grupo some', function () {
    app()->instance('ficha.consultas_pessoa', ['protestos' => ['SP' => ['PF' => 9.9, 'PJ' => 9.9]]]);
    $u = alfConta();
    $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertSee('<h3 class="pd-grupo">Certidões da pessoa</h3>', false)->assertSee('a partir de R$ 9,90')
        ->assertSee('href="'.$this->h.'/app/certidoes/protestos/pedir"', false)->assertDontSee('/certidoes/processos/pedir', false);

    app()->instance('ficha.consultas_pessoa', []);
    $this->actingAs($u)->get($this->h.'/app/pedidos')->assertOk()->assertDontSee('Certidões da pessoa');
});
