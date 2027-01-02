<?php

use App\Models\AccountMember;
use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Investigacao\CadastroPessoaEstudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ESTUDIO_IMOVEIS_URL = '/app/investigacao/estudio';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

function leituraImovelEstudio(User $user, array $alteracoes = [], string $cidade = 'Campinas'): array
{
    $conta = app(AccountService::class)->ensureForOwner($user)->account_id;
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'tab_id' => (string) Str::uuid(), 'status' => 'concluido',
        'origem' => 'consulta', 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    $arquivo = "comprovantes/{$user->id}/matricula-{$lote->id}.pdf";
    Storage::disk('local')->put($arquivo, "Matrícula do lote {$lote->id}");
    $resultado = $lote->resultados()->create([
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['registradores_matricula' => [
            'status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $arquivo,
            'identificadores' => ['matricula' => '12.345'],
            'dados' => ['cartorio' => '1º RI', 'municipio' => $cidade, 'uf' => 'SP'],
        ]],
    ]);
    $dados = $alteracoes + [
        'imovel' => ['matricula' => '12.345', 'descricao' => 'Casa da Rua Ipê', 'tipo' => 'casa'],
        'documento' => ['emitido_em' => today()->subDays(4)->format('d/m/Y')],
        'proprietarios_atuais' => [['nome' => 'Ana Ribeiro', 'documento' => '52998224725', 'fracao' => '100%', 'ato' => 'R.1']],
        'onus_vigentes' => [],
    ];
    $leitura = MatriculaLeitura::create([
        'account_id' => $conta, 'user_id' => $user->id, 'consulta_resultado_id' => $resultado->id,
        'arquivo_path' => $arquivo, 'arquivo_sha256' => hash('sha256', Storage::disk('local')->get($arquivo)),
        'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'valor_cobrado' => 0, 'leitura' => $dados,
    ]);

    return [$resultado, $leitura];
}

it('explica o estado da matrícula com os limites da leitura antiga', function (?string $tipo, string $venda, ?string $frase) {
    $onus = $tipo === null ? [] : [[
        'ato' => 'R.2', 'tipo' => $tipo, 'valor' => 'R$ 320.000,00', 'trecho' => 'Trecho do R.2',
    ]];
    [$resultado] = leituraImovelEstudio($this->admin, ['onus_vigentes' => $onus]);
    $saldo = SaldoTransacao::count();
    $r = $this->getJson(ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}")->assertOk()
        ->assertJsonPath('vendida.texto', $venda)->assertJsonPath('donos.0.parte.valor', 100)
        ->assertJsonPath('donos.0.pessoa_id', null)->assertJsonPath('imovel.bem_id', null);
    expect($r->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect($r->json('frase'))->toContain($frase ?? LeituraMatricula::SEM_ONUS);
    expect(BemEncontrado::count())->toBe(0)
        ->and(DB::table('pessoas')->where('documento', '52998224725')->count())->toBe(0)
        ->and(SaldoTransacao::count())->toBe($saldo);
})->with([
    'sem ônus' => [null, 'Nada impede no papel', null],
    'alienação' => ['alienacao_fiduciaria', 'Só se o banco liberar', 'está em garantia'],
    'hipoteca' => ['hipoteca', 'Só se o banco liberar', 'está em garantia'],
    'penhora' => ['penhora', 'Só com risco', 'penhora registrada'],
    'indisponibilidade' => ['indisponibilidade', 'Não por enquanto', 'indisponibilidade registrada'],
    'usufruto' => ['usufruto', 'Só com o usufrutuário', 'usufruto registrado'],
]);

it('mantém as partes expressas de uma herança e sinaliza o documento e o inventário ausentes', function () {
    [$resultado] = leituraImovelEstudio($this->admin, ['proprietarios_atuais' => [
        ['nome' => 'Ana Ribeiro', 'documento' => '52998224725', 'fracao' => '1/2', 'forma_aquisicao' => 'heranca_partilha'],
        ['nome' => 'Paulo Ribeiro', 'fracao' => '1/6', 'falecido' => true],
        ['nome' => 'Carlos Ribeiro', 'fracao' => 'metade'],
        ['nome' => 'Marina Ribeiro'],
    ]]);
    $r = $this->getJson(ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}")->assertOk()
        ->assertJsonPath('donos.0.parte.texto', '1/2')->assertJsonPath('donos.0.aquisicao', 'Herança/partilha')
        ->assertJsonPath('donos.1.documento', null)->assertJsonPath('donos.1.falecido', true)
        ->assertJsonPath('donos.2.parte.valor', 50)->assertJsonPath('donos.3.parte', null)
        ->assertJsonPath('passos.0.chave', 'documento')->assertJsonPath('passos.1.chave', 'inventario');
    expect($r->json('donos.1.parte.valor'))->toBeGreaterThan(16.6)->toBeLessThan(16.7);
});

it('projeta o casal na conclusão, preserva o vendedor com ficha e repete o clique sem duplicar', function () {
    $cadastro = app(CadastroPessoaEstudio::class);
    $anterior = $cadastro->cadastrar($this->admin->id, '12345678909', 'Carlos Nogueira');
    [$resultado, $leitura] = leituraImovelEstudio($this->admin, [
        'proprietarios_atuais' => [
            ['nome' => 'Ana Ribeiro', 'documento' => '52998224725', 'fracao' => '50%', 'ato' => 'R.2',
                'estado_civil' => 'casada', 'conjuge' => ['nome' => 'Paulo Ribeiro', 'documento' => '11144477735']],
            ['nome' => 'Paulo Ribeiro', 'documento' => '11144477735', 'fracao' => '50%', 'ato' => 'R.2'],
        ],
        'cadeia' => [['ato' => 'R.2', 'forma' => 'compra_e_venda',
            'transmitentes' => [['nome' => 'Carlos Nogueira', 'documento' => '12345678909']]]],
    ]);
    $dados = $leitura->leitura;
    $leitura->update(['status' => MatriculaLeitura::STATUS_PENDENTE, 'leitura' => null]);
    $this->partialMock(LeituraMatricula::class, function ($mock) use ($dados) {
        $mock->shouldReceive('ler')->once()->andReturn([
            'status' => 'concluida', 'leitura' => $dados, 'recusados' => 0, 'motivo' => null, 'medicao' => [],
        ]);
    });
    app(LeituraMatriculaService::class)->processar($leitura);
    expect($leitura->refresh()->concluida())->toBeTrue();
    $url = ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}";
    $r = $this->getJson($url)->assertOk()->assertJsonPath('donos.0.nova', true)
        ->assertJsonPath('outras.0.pessoa_id', $anterior['id']);
    $referencia = $r->json('donos.0.pessoa_id');
    expect($referencia)->toBeInt();
    for ($clique = 0; $clique < 2; $clique++) {
        $this->postJson($url.'/pessoa', ['chave' => 'dono:0', 'documento' => '12345678909'])->assertOk()
            ->assertJsonPath('pessoa_id', $referencia);
    }

    $bens = BemEncontrado::doUsuario($this->admin->id)->get();
    expect($bens)->toHaveCount(3);
    expect(data_get($bens->firstWhere('alvo_documento', '12345678909')->detalhes, 'matricula_explicada.situacao'))->toBe('foi');
    $this->getJson(ESTUDIO_IMOVEIS_URL.'/ficha/'.$referencia)->assertOk()
        ->assertJsonPath('dados.bens.0.situacao', 'confirmado');
});

it('não casa um homônimo sem documento e mantém a confirmação pendente após a declaração', function () {
    $ficha = app(CadastroPessoaEstudio::class)->cadastrar($this->admin->id, '52998224725', 'Ana Ribeiro');
    [$resultado] = leituraImovelEstudio($this->admin, ['proprietarios_atuais' => [['nome' => 'Ana Ribeiro']]]);
    $url = ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}";
    $this->getJson($url)->assertOk()->assertJsonPath('donos.0.pessoa_id', null);
    $this->postJson($url.'/pessoa', ['chave' => 'dono:0', 'documento' => '11111111111'])->assertUnprocessable();
    $this->postJson($url.'/pessoa', ['chave' => 'dono:0', 'documento' => '52998224725'])->assertOk()->assertJsonPath('pessoa_id', $ficha['id']);
    $bem = BemEncontrado::doUsuario($this->admin->id)->sole();
    expect(data_get($bem->detalhes, 'matricula_explicada.situacao'))->toBe('falta');
    $this->getJson($url)->assertOk()->assertJsonPath('donos.0.documento', null)
        ->assertJsonPath('donos.0.pessoa_id', $ficha['id']);
});

it('serve consultas urbanas e rurais, guardando a declaração do CIB e do CAR no bem', function (bool $rural) {
    $fonte = Mockery::mock(Fonte::class);
    $fonte->shouldReceive('pronta')->andReturn(true);
    $catalogo = $this->partialMock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('fonteDe')->andReturnUsing(fn ($chave) => in_array($chave, ['cib_imovel', 'car_imovel'], true) ? $fonte : null);
    $catalogo->shouldReceive('gruposPorChave')->andReturn([['fontes' => [
        ['chave' => 'cib_imovel', 'selecionavel' => true, 'preco' => 6.45],
        ['chave' => 'car_imovel', 'selecionavel' => true, 'preco' => 6.45],
    ]]]);
    $catalogo->shouldReceive('aceitaTipo')->andReturn(true);
    [$resultado] = leituraImovelEstudio($this->admin, [
        'imovel' => ['matricula' => '12.345', 'descricao' => 'Imóvel Teste', 'tipo' => $rural ? 'rural' : 'casa'],
    ], 'Cidade Sem Cobertura');
    $this->postJson(ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}/pessoa", ['chave' => 'dono:0'])->assertOk();
    $bem = BemEncontrado::doUsuario($this->admin->id)->sole();
    $url = ESTUDIO_IMOVEIS_URL."/imovel/{$bem->id}";
    $campo = $rural ? 'car' : 'cib';
    $i = 2;
    $pagina = $this->getJson($url)->assertOk()->assertJsonPath('tipo', $rural ? 'rural' : 'casa')
        ->assertJsonPath('consultas.0.abrir', '#matricula/'.$resultado->id)
        ->assertJsonPath("consultas.$i.falta.campo", $campo)
        ->assertJsonCount($rural ? 7 : 4, 'consultas')->assertJsonCount(1, 'donos');
    if (! $rural) {
        $pagina->assertJsonPath('consultas.1.selo', 'Cidade em Preparação');
    }
    $this->patchJson($url, ['campo' => $campo, 'valor' => 'inválido'])->assertUnprocessable();
    $valor = $rural ? 'SP-3522406-AABB1122CCDD3344' : 'ABCD1234';
    $this->patchJson($url, ['campo' => $campo, 'valor' => $valor])->assertOk()
        ->assertJsonPath("consultas.$i.campos.$campo", $valor)
        ->assertJsonPath("consultas.$i.selo", 'R$ 6,45');
    expect(data_get($bem->refresh()->detalhes, 'identificadores_usuario.'.$campo))->toBe($valor);
})->with(['urbano' => false, 'rural' => true]);

it('acha o cartório pelo código e libera a matrícula, e não oferece matrícula de imóvel da União', function () {
    $fonte = Mockery::mock(Fonte::class);
    $fonte->shouldReceive('pronta')->andReturn(true);
    $fonte->shouldReceive('foraDeCobertura')->andReturn(null);
    $catalogo = $this->partialMock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('fonteDe')->andReturn($fonte);
    $catalogo->shouldReceive('aceitaTipo')->andReturn(true);
    $catalogo->shouldReceive('gruposPorChave')->andReturnUsing(fn ($conta, $chaves) => [['fontes' => array_map(
        fn ($chave) => ['chave' => $chave, 'selecionavel' => true, 'preco' => 0.5], $chaves)]]);
    $this->mock(\App\Services\Consultas\Cartorio\ServentiaPorCns::class)->shouldReceive('resolver')
        ->andReturnUsing(fn ($cns, $rede = true) => $rede ? ['cidade' => 'Dourados', 'uf' => 'MS', 'cartorio' => null] : null);
    $criar = fn (string $tipo, string $id, array $detalhes, ?string $municipio = null, ?string $uf = null) => BemEncontrado::create([
        'user_id' => $this->admin->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => $tipo, 'identificador' => $id,
        'descricao' => 'Imóvel '.$id, 'fonte' => 'pesquisa_previa_bens', 'confianca' => App\Support\Bem::CONFIANCA_INDICIO, 'municipio' => $municipio, 'uf' => $uf, 'detalhes' => $detalhes]);
    $matriculado = $criar(App\Support\Bem::TIPO_IMOVEL_MATRICULADO, '1', ['matricula' => '9881', 'cns' => '164368', 'cartorio' => 'DOURADOS - REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO'], null, 'MS');
    $this->getJson(ESTUDIO_IMOVEIS_URL."/imovel/{$matriculado->id}")->assertOk()
        ->assertJsonPath('consultas.0.estado', 'consultar')
        ->assertJsonPath('consultas.0.campos', ['imovel_matricula' => '9881', 'imovel_cartorio' => '2', 'imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS']);

    $uniao = $criar(App\Support\Bem::TIPO_IMOVEL_UNIAO, '2', ['rip' => '123', 'inscricao_imobiliaria' => '01234567890'], 'São Paulo', 'SP');
    $r = $this->getJson(ESTUDIO_IMOVEIS_URL."/imovel/{$uniao->id}")->assertOk()->assertJsonPath('situacao.0.valor', 'Imóvel da União');
    $consultas = collect($r->json('consultas'))->keyBy('chave');
    expect($consultas->keys()->all())->toBe(['iptu', 'cib', 'riscos'])
        ->and($consultas['riscos'])->toMatchArray(['estado' => 'consultar', 'selo' => 'R$ 2,50', 'campos' => ['sql' => '01234567890']])
        ->and($consultas['riscos']['fontes'])->toHaveCount(5);
});

it('o imóvel da União separa rua e bairro do texto colado', function () {
    $bem = BemEncontrado::create(['user_id' => $this->admin->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => App\Support\Bem::TIPO_IMOVEL_UNIAO, 'identificador' => '9', 'descricao' => 'SERGIO LORETO,1020,SAO JOSE', 'fonte' => 'spu_dados_imoveis',
        'confianca' => App\Support\Bem::CONFIANCA_REGISTRO_OFICIAL, 'municipio' => 'Recife', 'uf' => 'PE', 'detalhes' => ['endereco' => 'SERGIO LORETO,1020,SAO JOSE']]);

    $cartao = app(App\Services\Investigacao\ImovelEstudio::class)->cartao($bem);
    expect($cartao)->toMatchArray(['titulo' => 'Imóvel da União', 'endereco' => 'Sergio Loreto, 1020'])
        ->and(array_column($cartao['linhas'], 'rotulo'))->toBe(['Endereço', 'Bairro', 'Cidade']);
});

it('o imóvel do IPTU leva a achar a matrícula e já traz a inscrição para a certidão', function () {
    $fonte = Mockery::mock(Fonte::class);
    $fonte->shouldReceive('pronta')->andReturn(true);
    $fonte->shouldReceive('foraDeCobertura')->andReturn(null);
    $catalogo = $this->partialMock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('fonteDe')->andReturn($fonte);
    $catalogo->shouldReceive('aceitaTipo')->andReturn(true);
    $catalogo->shouldReceive('gruposPorChave')->andReturnUsing(fn ($conta, $chaves) => [['fontes' => array_map(
        fn ($chave) => ['chave' => $chave, 'selecionavel' => true, 'preco' => 0.5], $chaves)]]);
    $bem = BemEncontrado::create(['user_id' => $this->admin->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => App\Support\Bem::TIPO_IMOVEL_IPTU, 'identificador' => 'ma:sao-luis:00000000000000001', 'descricao' => 'Rua Um, 10', 'fonte' => 'imoveis_iptu',
        'confianca' => App\Support\Bem::CONFIANCA_REGISTRO_OFICIAL, 'municipio' => 'São Luís', 'uf' => 'MA', 'detalhes' => ['inscricao_imobiliaria' => '00000000000000001', 'endereco' => 'RUA UM 10 CENTRO, CEP 65000-000, APTO 101', 'tipo_imovel' => 'apartamento',
            'endereco_partes' => ['logradouro' => 'RUA UM, 10', 'bairro' => 'CENTRO', 'complemento' => 'APTO 101', 'cep' => '65000-000', 'unidade' => '101']]]);

    $consultas = collect($this->getJson(ESTUDIO_IMOVEIS_URL."/imovel/{$bem->id}")->assertOk()->json('consultas'))->keyBy('chave');
    expect($consultas->keys()->all())->toBe(['matricula', 'iptu', 'cib'])
        ->and($consultas['matricula'])->toMatchArray(['titulo' => 'Achar Matrícula', 'estado' => 'consultar', 'fontes' => ['pesquisa_previa_bens'], 'campos' => ['uf' => 'MA']])
        ->and($consultas['iptu'])->toMatchArray(['estado' => 'consultar', 'fontes' => ['cnd_imovel_municipal'],
            'campos' => ['imovel_prefeitura' => 'ma:sao-luis', 'inscricao_imobiliaria' => '00000000000000001']]);

    // A busca no cartório já feita para a pessoa naquele estado não é oferecida de novo. A de outro estado não conta.
    $lote = ConsultaLote::create([
        'user_id' => $this->admin->id, 'tab_id' => (string) Str::uuid(), 'status' => 'concluido',
        'origem' => 'consulta', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);
    $busca = fn (string $uf) => ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725', 'alvo_tipo' => 'participante',
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => ['pesquisa_previa_bens' => ['status_consulta' => 'SUCESSO', 'uf' => $uf]]]);
    $matricula = fn () => collect($this->getJson(ESTUDIO_IMOVEIS_URL."/imovel/{$bem->id}")->json('consultas'))->firstWhere('chave', 'matricula');
    $busca('SP');
    expect($matricula()['estado'])->toBe('consultar');
    $busca('MA');
    expect($matricula())->toMatchArray(['estado' => 'pronta', 'abrir' => "#consulta/{$lote->id}/pesquisa_previa_bens"])
        ->and(app(App\Services\Investigacao\ImovelEstudio::class)->cartao($bem))->toMatchArray(['titulo' => 'Apartamento 101', 'endereco' => 'Rua Um, 10', 'achar' => true, 'atalho' => null,
            'linhas' => [['rotulo' => 'Endereço', 'valor' => 'Rua Um, 10'], ['rotulo' => 'Complemento', 'valor' => 'Apto 101'], ['rotulo' => 'Bairro', 'valor' => 'Centro'],
                ['rotulo' => 'Cidade', 'valor' => 'São Luís/MA'], ['rotulo' => 'CEP', 'valor' => '65000-000'], ['rotulo' => 'Inscrição do IPTU', 'valor' => '00000000000000001']]]);
});

it('mostra a cidade do imóvel da União pelo começo do RIP', function (string $rip, ?string $cidade) {
    $bem = BemEncontrado::create(['user_id' => $this->admin->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => App\Support\Bem::TIPO_IMOVEL_UNIAO, 'identificador' => $rip, 'descricao' => 'Rua Um, 10', 'fonte' => 'spu_dados_imoveis',
        'confianca' => App\Support\Bem::CONFIANCA_REGISTRO_OFICIAL, 'detalhes' => ['rip' => $rip]]);
    $fatos = collect($this->getJson(ESTUDIO_IMOVEIS_URL."/imovel/{$bem->id}")->assertOk()->json('fatos'))->pluck('valor', 'rotulo');
    expect($fatos['Cidade'] ?? null)->toBe($cidade);
})->with([['2531 0046503-39', 'Recife/PE'], ['0921.0009888-80', 'São Luís/MA'], ['2531', null], ['0000 0000000-00', null]]);

it('isola contas e cidades com número igual e recusa escrita em acesso de leitura', function () {
    [$campinas] = leituraImovelEstudio($this->admin);
    [$itapeva] = leituraImovelEstudio($this->admin, [
        'proprietarios_atuais' => [
            ['nome' => 'Ana Ribeiro', 'documento' => '52998224725'],
            ['nome' => 'Paulo Ribeiro', 'documento' => '11144477735'],
        ],
    ], 'Itapeva');
    foreach ([$campinas, $itapeva] as $resultado) {
        $this->postJson(ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}/pessoa", ['chave' => 'dono:0'])->assertOk();
    }
    $bens = BemEncontrado::doUsuario($this->admin->id)->get();
    expect($bens)->toHaveCount(3);
    $bem = $bens->firstWhere('municipio', 'Campinas');
    $url = ESTUDIO_IMOVEIS_URL."/imovel/{$bem->id}";
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'donos');

    $alheio = User::factory()->create(['is_admin' => true]);
    $this->actingAs($alheio)->getJson($url)->assertNotFound();
    $this->getJson(ESTUDIO_IMOVEIS_URL."/matricula/{$campinas->id}")->assertNotFound();

    $leitor = User::factory()->create(['is_admin' => true]);
    AccountMember::create([
        'account_id' => $this->admin->ownedAccount()->value('id'), 'user_id' => $leitor->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => ['consultas'], 'entrou_em' => now(),
    ]);
    $this->actingAs($leitor)->patchJson($url, ['campo' => 'cib', 'valor' => 'ABCD1234'])->assertForbidden();
    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
});

it('registra o cônjuge documentado e preserva o bem da leitura mais recente', function () {
    [$novo] = leituraImovelEstudio($this->admin, [
        'documento' => ['emitido_em' => '20/12/2026'],
        'proprietarios_atuais' => [[
            'nome' => 'Ana Ribeiro', 'documento' => '52998224725', 'fracao' => '1/2',
            'conjuge' => ['nome' => 'Paulo Ribeiro', 'documento' => '11144477735'],
        ]],
    ]);
    [$antigo] = leituraImovelEstudio($this->admin, ['documento' => ['emitido_em' => '01/10/2026']]);
    foreach ([$novo, $antigo] as $resultado) {
        $this->postJson(ESTUDIO_IMOVEIS_URL."/matricula/{$resultado->id}/pessoa", ['chave' => 'dono:0'])->assertOk();
    }

    expect(DB::table('pessoas')->where(['user_id' => $this->admin->id, 'documento' => '11144477735'])->value('nome'))->toBe('Paulo Ribeiro');
    $bem = BemEncontrado::doUsuario($this->admin->id)->sole();
    expect(data_get($bem->detalhes, 'matricula_explicada.resultado_id'))->toBe($novo->id)
        ->and(data_get($bem->detalhes, 'matricula_explicada.parte.texto'))->toBe('1/2');
});
