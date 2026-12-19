<?php

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\User;
use App\Services\Ficha\PessoasFicha;
use App\Support\Ficha\ImoveisDaPessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// Imóveis ligados ao documento na ficha da pessoa (18/12/2026): só o que a conta já pediu, uma vez cada imóvel, e cada
// um com o que a fonte prova.

const IDP_MARIA = '11144477735';
const IDP_PEDRO = '52998224725';

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
    $this->conta = idpConta();
});

function idpConta(string $email = 'idp@exemplo.com'): User
{
    return User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email, 'email_verified_at' => now(), 'trial_used' => true]);
}

function idpPedido(User $u, string $produto, array $dados, string $status = FichaPedido::PRONTO, string $em = '2026-12-12 15:00:00'): FichaPedido
{
    $p = FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status, 'valor' => 9.9,
        'pago_em' => $em, 'arquivo_path' => $status === FichaPedido::PRONTO ? 'x.pdf' : null, 'dados' => $dados]);
    app(PessoasFicha::class)->recolher($p);

    return $p;
}

function idpLida(User $u, array $leitura, array $imovel = ['matricula' => '45812', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'], string $em = '2026-12-11 15:00:00'): FichaPedido
{
    return idpPedido($u, 'documento-matricula', ['tipo' => 'documento', 'documento' => 'matricula', 'imovel' => $imovel, 'motor' => ['leitura' => ['estado' => 'concluida', 'atos' => []] + $leitura + [
        'imovel' => ['matricula' => '45.812', 'cartorio' => '2º Registro de Imóveis de Campinas-SP', 'endereco' => 'Rua das Palmeiras, nº 210, Cambuí, Campinas-SP.', 'descricao' => 'Apartamento nº 72, no 7º andar, com sala e 2 quartos.'],
        'donos' => [], 'donos_anteriores' => []]]], em: $em);
}

function idpBem(array $b): array
{
    return $b + ['tipo' => 'imovel_matriculado', 'matricula' => null, 'identificador' => null, 'cartorio' => null, 'municipio' => null, 'uf' => 'SP', 'vinculo' => null, 'area_ha' => null, 'endereco' => null, 'fonte' => 'ONR', 'consultado_em' => '2026-12-12T12:00:00Z', 'de' => 'pessoa'];
}

function idpPrevia(User $u, array $bens, array $ufs = ['SP' => ['situacao' => 'positiva']], string $documento = IDP_MARIA): FichaPedido
{
    return idpPedido($u, 'documento-pesquisa-nacional', ['tipo' => 'documento', 'documento' => 'pesquisa-nacional', 'ufs' => array_keys($ufs), 'pessoa' => ['documento' => $documento, 'nome' => 'MARIA SOUZA PRADO', 'finalidade' => 'Compra de imóvel'],
        'motor' => ['resultado' => ['bens' => $bens, 'ufs' => $ufs]]]);
}

function idpDe(User $u, string $documento = IDP_MARIA): array
{
    $pessoa = FichaPessoa::where('user_id', $u->id)->where('documento', $documento)->sole();

    return ImoveisDaPessoa::de($pessoa->aparicoes()->with('pedido')->latest('updated_at')->latest('id')->get(), $pessoa);
}

it('a matrícula lida diz quem é dono hoje, de quem é cônjuge e quem já foi dono', function () {
    idpLida($this->conta, ['donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'fracao' => '50%', 'conjuge' => ['nome' => 'PEDRO LIMA NETO', 'documento' => IDP_PEDRO]]]]);
    idpLida($this->conta, ['imovel' => ['matricula' => '12.977', 'cartorio' => '1º Registro de Imóveis', 'endereco' => 'Rua das Acácias, 480, Limeira-SP', 'descricao' => 'Um terreno urbano com uma casa de moradia'],
        'donos_anteriores' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'ate' => '04/03/2021']]], []);

    $im = idpDe($this->conta);
    expect($im['total'])->toBe(2)->and($im['confirmar'])->toBe(0)->and($im['resumo'])->toBe('2 ligados');

    [$dona, $vendida] = $im['itens'];
    expect($dona)->toMatchArray(['ligacao' => 'dona', 'selo' => 'Dono hoje', 'maquete' => 'apartamento', 'nome' => 'Apartamento 72, Rua das Palmeiras, 210', 'lugar' => 'Campinas/SP', 'origem' => 'Da matrícula lida em 11/12/2026'])
        ->and(collect($dona['dados'])->pluck('valor', 'rotulo')->all())->toBe(['Matrícula' => '45.812', 'Cartório' => '2º Registro de Imóveis', 'Parte' => '50%'])
        ->and($dona['acao']['rotulo'])->toBe('Ver a matrícula')
        ->and($vendida)->toMatchArray(['ligacao' => 'vendida', 'maquete' => 'vendida', 'nome' => 'Casa, Rua das Acácias, 480', 'lugar' => 'Limeira/SP'])
        ->and(collect($vendida['dados'])->pluck('valor', 'rotulo')->all())->toHaveKey('Foi dono até', '04/03/2021');

    $doConjuge = idpDe($this->conta, IDP_PEDRO)['itens'];
    expect($doConjuge)->toHaveCount(1)->and($doConjuge[0]['ligacao'])->toBe('conjuge')
        ->and(collect($doConjuge[0]['dados'])->firstWhere('rotulo', 'Dono')['valor'])->toBe('Maria Souza Prado');
});

it('lê a matrícula enviada em PDF, sem cartório nem cidade no pedido', function () {
    idpPedido($this->conta, 'documento-leitura-matricula', ['tipo' => 'documento', 'documento' => 'leitura-matricula', 'leitura' => ['anexo' => 'x'], 'motor' => ['leitura' => ['estado' => 'concluida', 'atos' => [], 'donos_anteriores' => [],
        'imovel' => ['matricula' => '7.301', 'cartorio' => '4º Ofício de Registro de Imóveis de Lages-SC', 'endereco' => 'Rua Um, nº 2.035, Bairro Centro, Lages-SC.', 'descricao' => 'Apartamento nº 1.204, localizado no 12º pavimento do Bloco A'],
        'donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'fracao' => 'Totalidade do imóvel', 'conjuge' => null]]]]]);
    $item = idpDe($this->conta)['itens'][0];
    expect($item)->toMatchArray(['nome' => 'Apartamento 1204, Rua Um, 2035', 'lugar' => 'Lages/SC', 'maquete' => 'apartamento'])
        ->and(collect($item['dados'])->pluck('valor', 'rotulo')->all())->toBe(['Matrícula' => '7.301', 'Cartório' => '4º Ofício de Registro de Imóveis', 'Parte' => 'Totalidade']);
});

it('descobre o tipo do imóvel pelo texto, e na dúvida fica a casa comum', function (string $texto, string $maquete, string $nome) {
    idpLida($this->conta, ['imovel' => ['matricula' => '1', 'cartorio' => '', 'endereco' => '', 'descricao' => $texto], 'donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'fracao' => null, 'conjuge' => null]]]);
    expect(idpDe($this->conta)['itens'][0])->toMatchArray(['maquete' => $maquete, 'nome' => $nome]);
})->with([
    ['Sala comercial nº 305 do Edifício Central', 'sala', 'Sala comercial 305'],
    ['Loja nº 2, no térreo', 'sala', 'Loja 2'],
    ['Um barracão industrial', 'galpao', 'Galpão'],
    ['Um lote de terreno sob nº 14', 'terreno', 'Terreno'],
    ['Sítio Boa Vista, com 12 hectares', 'rural', 'Imóvel rural'],
    ['Terreno com uma casa de alvenaria com sala e cozinha', 'casa', 'Casa'],
    ['Vaga de garagem nº 8', 'apartamento', 'Vaga de garagem'],
    ['Unidade autônoma', 'casa', 'Matrícula 1'],
]);

it('a pesquisa nos cartórios é só pista, e a matrícula lida depois toma o lugar dela sem repetir o imóvel', function () {
    idpPrevia($this->conta, [
        idpBem(['matricula' => '45812', 'identificador' => '123456/45812', 'cartorio' => '2º Registro de Imóveis', 'municipio' => 'CAMPINAS']),
        idpBem(['matricula' => '45812', 'cartorio' => '1º Registro de Imóveis', 'municipio' => 'CAMPINAS']),
        idpBem(['tipo' => 'credito', 'rotulo' => 'Crédito a receber']),
    ]);
    $im = idpDe($this->conta);
    expect($im['total'])->toBe(2)->and($im['confirmar'])->toBe(2)->and($im['resumo'])->toBe('2 ligados, 2 a confirmar')->and($im['filtros'])->toBe([])
        ->and($im['itens'][0])->toMatchArray(['ligacao' => 'pista', 'selo' => 'Falta confirmar', 'maquete' => 'pista', 'nome' => 'Matrícula 45.812'])
        ->and(json_encode($im))->not->toContain('123456');

    idpLida($this->conta, ['donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'fracao' => 'Totalidade do imóvel', 'conjuge' => null]]], em: '2026-12-01 10:00:00');
    $im = idpDe($this->conta);
    // A do 2º cartório virou a matrícula lida; a do 1º é outro imóvel e continua como pista.
    expect(array_column($im['itens'], 'ligacao'))->toBe(['dona', 'pista'])->and(array_column($im['filtros'], 'n', 'chave'))->toBe(['todos' => 2, 'dona' => 1, 'pista' => 1]);
});

it('o cartão da pista pede a matrícula com o imóvel já preenchido', function () {
    idpPrevia($this->conta, [idpBem(['matricula' => '61440', 'cartorio' => '2º Registro de Imóveis', 'municipio' => 'Piracicaba'])]);
    $acao = idpDe($this->conta)['itens'][0]['acao'];
    expect($acao['rotulo'])->toBe('Pedir a matrícula')->and($acao['gaveta'])->toBeTrue();

    $this->actingAs($this->conta)->get($acao['url'].'&painel=1')->assertOk()
        ->assertSee('name="imovel[matricula]" value="61440"', false)->assertSee('name="imovel[cartorio]" value="2"', false)->assertSee('name="imovel[municipio]" value="Piracicaba"', false);
});

it('empresa, rural e vínculo que não é de dono ficam com o nome certo', function () {
    idpPrevia($this->conta, [
        idpBem(['matricula' => '90115', 'cartorio' => '1º Registro de Imóveis', 'municipio' => 'Campinas', 'de' => 'empresa', 'empresa' => 'LIMA PARTICIPACOES LTDA']),
        idpBem(['tipo' => 'imovel_rural', 'identificador' => 'SP-3512407-8F2A41C790DE', 'municipio' => 'Cordeirópolis', 'area_ha' => 12.4, 'vinculo' => 'proprietario']),
        idpBem(['tipo' => 'imovel_uniao', 'identificador' => 'ref:abc123', 'municipio' => 'Santos', 'vinculo' => 'ocupante']),
    ]);
    $itens = collect(idpDe($this->conta)['itens'])->keyBy('ligacao');
    expect($itens->keys()->all())->toBe(['empresa', 'rural', 'outro'])
        ->and(collect($itens['empresa']['dados'])->firstWhere('rotulo', 'Empresa')['valor'])->toBe('Lima Participacoes LTDA')
        ->and($itens['rural'])->toMatchArray(['maquete' => 'rural', 'nome' => 'Imóvel rural'])
        ->and(collect($itens['rural']['dados'])->pluck('valor', 'rotulo')->all())->toBe(['Número do CAR' => 'SP-3512407-8F2A41C790DE', 'Área' => '12,4 hectares'])
        ->and($itens['outro']['selo'])->toBe('Ocupante')->and(json_encode($itens))->not->toContain('ref:');
});

it('relatório: quem o cliente disse que vende só é dono depois que a matrícula confere; se ela nega, não aparece', function (string $cor, ?string $ligacao) {
    idpPedido($this->conta, 'posso-comprar', ['modo' => 'comprar', 'imovel' => ['matricula' => '45812', 'cartorio' => '2', 'municipio' => 'Campinas', 'uf' => 'SP'], 'iptu_inscricao' => '3414.22.07.0118',
        'vendedores' => [['documento' => IDP_MARIA, 'nome' => 'MARIA SOUZA PRADO']],
        'motor' => ['resultado' => ['laudo' => ['perguntas' => [['pergunta' => 'Quem vende é o dono?', 'cor' => $cor, 'resposta' => 'x']], 'imovel' => ['descricao' => 'Uma casa residencial', 'endereco' => null]]]]]);
    $im = idpDe($this->conta);
    expect($im['itens'][0]['ligacao'] ?? null)->toBe($ligacao);
    if ($ligacao !== null) {
        expect(collect($im['itens'][0]['dados'])->firstWhere('rotulo', 'Inscrição do IPTU')['valor'])->toBe('3414.22.07.0118');
    }
})->with([['verde', 'dona'], ['amarelo', 'pista'], ['vermelho', null]]);

it('a inscrição da certidão de IPTU entra como pista de quem foi informado como dono', function () {
    idpPrevia($this->conta, []);
    idpPedido($this->conta, 'documento-certidao-iptu', ['tipo' => 'documento', 'documento' => 'certidao-iptu', 'iptu' => ['prefeitura' => 'sp:campinas', 'inscricao' => '0871.015.000', 'municipio' => 'Campinas', 'uf' => 'SP'], 'proprietario' => ['documento' => IDP_MARIA, 'nome' => 'MARIA']]);
    $item = idpDe($this->conta)['itens'][0];
    expect($item)->toMatchArray(['ligacao' => 'pista', 'nome' => 'Imóvel com IPTU', 'lugar' => 'Campinas/SP'])->and($item['dados'])->toBe([['rotulo' => 'Inscrição do IPTU', 'valor' => '0871.015.000', 'largo' => false]]);
});

it('diz onde já se procurou, sem contar o estado que não respondeu', function () {
    idpPrevia($this->conta, [], ['SP' => ['situacao' => 'negativa'], 'MG' => ['situacao' => 'negativa'], 'RJ' => ['situacao' => 'nao_respondeu']]);
    $im = idpDe($this->conta);
    expect($im['cobertura'])->toBe(['texto' => 'Já procuramos em MG e SP.', 'falta' => 'Faltam 25 estados.'])->and($im['resumo'])->toBe('nenhum encontrado');
});

it('a página mostra os imóveis da conta, sem o documento inteiro, e nada do que outra conta pediu', function () {
    idpLida($this->conta, ['donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => IDP_MARIA, 'fracao' => '50%', 'conjuge' => null]]]);
    idpPrevia($this->conta, [idpBem(['matricula' => '61440', 'cartorio' => '2º Registro de Imóveis', 'municipio' => 'Piracicaba'])]);
    idpPrevia(idpConta('outra-idp@exemplo.com'), [idpBem(['matricula' => '99999', 'municipio' => 'Bauru'])]);
    $id = FichaPessoa::where('user_id', $this->conta->id)->where('documento', IDP_MARIA)->value('id');

    $html = $this->actingAs($this->conta)->get($this->h.'/app/pessoas/'.$id)->assertOk()
        ->assertSee('Imóveis ligados a este CPF')->assertSee('2 ligados, 1 a confirmar')->assertSee('href="#tema-imoveis"', false)
        ->assertSee('Apartamento 72, Rua das Palmeiras, 210')->assertSee('Matrícula 61.440')->assertSee('Só a matrícula mostra')->assertSee('Já procuramos em São Paulo.')->getContent();
    expect($html)->not->toContain('99.999')->not->toContain('Bauru')->not->toContain(IDP_MARIA)->not->toContain('—')->and(substr_count($html, 'class="pp-im"'))->toBe(2);
});

it('sem imóvel e sem pesquisa, oferece procurar já com a pessoa no formulário', function () {
    idpPedido($this->conta, 'documento-certidao-trabalhista', ['tipo' => 'documento', 'documento' => 'certidao-trabalhista', 'pessoa' => ['documento' => IDP_MARIA, 'nome' => 'MARIA SOUZA PRADO']]);
    $im = idpDe($this->conta);
    expect($im['total'])->toBe(0)->and($im['resumo'])->toBe('não pesquisado')->and($im['cobertura']['texto'])->toBe('Ainda não procuramos nos cartórios de imóveis.')->and($im['procurar'])->not->toBeNull();

    $this->actingAs($this->conta)->get($im['procurar']['url'].'&painel=1')->assertOk()->assertSee('MARIA SOUZA PRADO')->assertSee('name="da_pessoa[pessoa]"', false)->assertDontSee(IDP_MARIA);
});
