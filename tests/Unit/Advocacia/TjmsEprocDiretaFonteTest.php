<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\SessaoEprocGovbr;

/*
 * TJMS no portal eproc de certidões (`certidoes.tjms.jus.br`, mesmo sistema do TJSP), 23/11/2026.
 *
 * O SAJ do TJMS retirou os modelos 91 (cível), 93 (falências) e 95 (inventários): `abrirCadastro.do`
 * só oferece 92 e 94. O pedido passou ao portal eproc, com login gov.br da conta da casa. As três
 * chaves são as mesmas de antes; só a porta de execução mudou.
 *
 * Provado em ato real, R$ 0, todas Negativas com o PDF aberto: PJ 153-155 (CNPJ da casa) e PF
 * 13763, 13765 e 13767 (CPF do dono, modo "Requisitar somente com CPF").
 */
function alvoTjmsEprocPj(array $extra = []): array
{
    return array_merge(['documento' => '63112970000107', 'cnpj' => '63112970000107', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'MS', 'municipio' => 'Dourados'], $extra);
}

function alvoTjmsEprocPf(array $extra = []): array
{
    return array_merge(['documento' => '11144477735', 'cpf' => '11144477735', 'tipo_pessoa' => 'PF',
        'nome' => 'FULANO TESTE'], $extra);
}

beforeEach(function () {
    config([
        'consultas.saude.ativo' => false,
        'consultas.fontes_pausadas' => [],
        'advocacia.email_solicitante' => 'certidoes@exemplo.test',
        'consultas.providers.eproc_certidoes.protocolo_direto' => true,
        'consultas.providers.eproc_certidoes.portais.tjms' => 'https://certidoes.tjms.jus.br',
        // O teto diário conta pedidos no banco e tem teste próprio, com banco isolado
        // (`tests/Feature/Consultas/TetoDiarioTjmsEprocTest.php`); aqui fica desligado.
        'consultas.providers.eproc_certidoes.teto_diario.tjms' => 0,
    ]);
    SessaoEprocGovbr::registrarViva('tjms', now()->addHours(2)->toIso8601String());
});

dataset('tjms eproc', [
    'cível' => ['certidao_tjms_direta', '1'],
    'falência' => ['certidao_tjms_falencia', '4'],
    'inventários' => ['certidao_tjms_inventarios', '7'],
]);

it('as três chaves do TJMS pedem no portal eproc com o modelo certo', function (string $chave, string $modelo) {
    $fonte = app(FonteRegistry::class)->get($chave);

    expect($fonte->provider())->toBe('eproc_certidoes')
        ->and($fonte->slug())->toBe('eproc-certidoes/tjms/pedido')
        ->and($fonte->slugObter(alvoTjmsEprocPj()))->toBe('eproc-certidoes/tjms/obter')
        ->and($fonte->params(alvoTjmsEprocPj()))->toMatchArray([
            'modelo[]' => $modelo, 'instancia' => '1', 'cnpj' => '63112970',
            'estado_endereco' => '50', 'municipio_endereco' => '2525',
        ])
        ->and($fonte->params(alvoTjmsEprocPj()))->not->toHaveKey('requisicao_somente_com_cpf_checkbox');
})->with('tjms eproc');

/**
 * No eproc, `nome_mae_nao_tem` e `nome_pai_nao_tem` declaram "não possuir esse genitor no registro
 * civil", e o PDF imprime a frase. Pedir "somente com CPF" não declara nada sobre filiação.
 */
it('PF pede somente com CPF: sem endereço e sem declarar filiação', function (string $chave) {
    $params = app(FonteRegistry::class)->get($chave)->params(alvoTjmsEprocPf());

    expect($params)->toMatchArray(['cpf' => '11144477735', 'nome' => 'FULANO TESTE',
        'tipo_pessoa_hidden' => '1', 'requisicao_somente_com_cpf_checkbox' => '1', 'certidao_terceiros' => 'true']);
    foreach (array_keys($params) as $campo) {
        expect($campo)->not->toContain('nao_tem')->not->toContain('endereco')->not->toContain('Municipio');
    }
})->with('tjms eproc');

it('PF basta nome e CPF, só depois de liberada; PJ exige município', function (string $chave) {
    $fonte = app(FonteRegistry::class)->get($chave);

    config(['advocacia.fontes_pf_liberadas' => []]);
    expect($fonte->aceitaPessoa())->toBe(['PJ'])
        ->and($fonte->aplicavelPara(alvoTjmsEprocPf()))->toBeFalse();

    config(['advocacia.fontes_pf_liberadas' => [$chave]]);
    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(alvoTjmsEprocPf()))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoTjmsEprocPf(['nome' => ''])))->toBeFalse()
        ->and($fonte->aplicavelPara(alvoTjmsEprocPj()))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoTjmsEprocPj(['uf' => 'SP', 'municipio' => 'São Paulo'])))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoTjmsEprocPj(['municipio' => ''])))->toBeFalse();
})->with('tjms eproc');

it('as três estão liberadas para PF e PJ na configuração', function () {
    foreach (['certidao_tjms_direta', 'certidao_tjms_falencia', 'certidao_tjms_inventarios'] as $chave) {
        expect(config('advocacia.fontes_pf_liberadas'))->toContain($chave);
    }
    expect(config('advocacia.requisitos_pf.certidao_tjms'))->toBe(['nome'])
        ->and(config('advocacia.requisitos_pf.certidao_tjms_falencia'))->toBe(['nome'])
        ->and(config('advocacia.requisitos_pf.certidao_tjms_inventarios'))->toBe(['nome'])
        ->and(config('advocacia.requisitos_pf_alternativos.certidao_tjms'))->toBeNull();
});

/** Sessão caída recusa sem cobrar: a revenda pede o modelo 91, que o SAJ não oferece mais. */
it('com a sessão caída ninguém pede: nem a direta nem a revenda', function (string $alvoTipo) {
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'x',
        'advocacia.fontes_pf_liberadas' => ['certidao_tjms_direta']]);
    $alvo = $alvoTipo === 'PJ' ? alvoTjmsEprocPj() : alvoTjmsEprocPf();
    $vendida = app(FonteRegistry::class)->get('certidao_tjms');
    $resolver = app(CaminhoDiretoResolver::class);

    expect($resolver->efetiva($vendida, $alvo)->chave())->toBe('certidao_tjms_direta');

    SessaoEprocGovbr::registrarCaida('tjms');
    $efetiva = $resolver->efetiva($vendida, $alvo);

    expect($efetiva->aplicavelPara($alvo))->toBeFalse()
        ->and($efetiva->motivoIndisponivel($alvo))->toContain('TJMS')->toContain('nada foi cobrado');
})->with(['PJ', 'PF']);

it('PJ sem município não cai na revenda', function () {
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'x']);
    $alvo = alvoTjmsEprocPj(['municipio' => 'Cidade Que Não Existe']);
    $vendida = app(FonteRegistry::class)->get('certidao_tjms');

    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo)->aplicavelPara($alvo))->toBeFalse();
});

it('a certidão de outra natureza não vira veredito', function () {
    $dados = fn (string $registros) => ['nada_consta' => true, 'instancia' => 'Comarcas e Turmas Recursais (Primeiro Grau)',
        'registros' => $registros, 'documento_confere' => true, 'comprovante_bytes_base64' => 'JVBERi0='];
    $fonte = fn (string $chave) => app(FonteRegistry::class)->get($chave);

    expect($fonte('certidao_tjms_direta')->mapearObter($dados('AÇÕES CÍVEIS'))['bloco']['status'])->toBe('Negativa')
        ->and($fonte('certidao_tjms_direta')->mapearObter($dados('INVENTÁRIOS E ARROLAMENTOS'))['bloco']['status'])->toBe('INDETERMINADO')
        ->and($fonte('certidao_tjms_falencia')->mapearObter($dados('FALÊNCIA, RECUPERAÇÃO JUDICIAL E EXTRAJUDICIAL'))['bloco']['status'])->toBe('Negativa')
        ->and($fonte('certidao_tjms_falencia')->mapearObter($dados('AÇÕES CÍVEIS'))['bloco']['status'])->toBe('INDETERMINADO')
        ->and($fonte('certidao_tjms_inventarios')->mapearObter($dados('INVENTÁRIOS E ARROLAMENTOS'))['bloco']['status'])->toBe('Negativa')
        ->and($fonte('certidao_tjms_inventarios')->mapearObter($dados('AÇÕES CÍVEIS'))['bloco']['status'])->toBe('INDETERMINADO');
});

/** O prazo de 5 dias úteis é do e-mail do TJSP; o TJMS não declara prazo. */
it('etapa 1 fala do TJMS e não promete prazo', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_tjms_direta');
    $bloco = $fonte->normalizar(['data' => [['numero_pedido' => '13763']]], 'sucesso')['certidao_tjms_direta'];
    $aguardando = $fonte->mensagemAguardando(now()->addHour(), now());

    expect($bloco['mensagem'])->toContain('TJMS')->not->toMatch('/\d+\s+dias/u')
        ->and($bloco['certidao_codigo'])->toBe('13763')
        ->and($aguardando)->toContain('TJMS')->not->toContain('prazo até');
});

it('o agendador mantém a sessão do TJMS e as chaves provisórias não existem', function () {
    expect(file_get_contents(base_path('routes/console.php')))->toContain('tjsp-eproc:sessao-manter --tribunal=tjms');
    foreach (['certidao_tjms_civel_eproc_direta', 'certidao_tjms_falencia_eproc_direta', 'certidao_tjms_inventarios_eproc_direta'] as $chave) {
        expect(app(FonteRegistry::class)->get($chave))->toBeNull();
    }
});

/**
 * Sessão caída é estado de fora, conhecido antes do débito: a compra é recusada na porta (tela e API),
 * em vez de cobrar, falhar no job e estornar.
 */
it('com a sessão caída a venda é bloqueada antes do débito, e só com ela', function (string $chave, string $tipo) {
    config(['advocacia.fontes_pf_liberadas' => ['certidao_tjms_direta', 'certidao_tjms_falencia', 'certidao_tjms_inventarios']]);
    $alvo = $tipo === 'PJ' ? alvoTjmsEprocPj() : alvoTjmsEprocPf();
    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);

    expect($catalogo->fontesComVendaBloqueada([$chave], $alvo))->toBe([]);

    SessaoEprocGovbr::registrarCaida('tjms');

    expect($catalogo->fontesComVendaBloqueada([$chave], $alvo)[$chave] ?? '')
        ->toContain('sem sessão ativa')->toContain('nada foi cobrado');
})->with([
    'certidao_tjms', 'certidao_tjms_direta', 'certidao_tjms_falencia', 'certidao_tjms_inventarios',
])->with(['PJ', 'PF']);

it('com o protocolo desligado a venda do cível não é bloqueada pela sessão', function () {
    config(['consultas.providers.eproc_certidoes.protocolo_direto' => false]);
    SessaoEprocGovbr::registrarCaida('tjms');

    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->fontesComVendaBloqueada(['certidao_tjms'], alvoTjmsEprocPj()))->toBe([]);
});

it('falência e inventários saíram da janela de admin; crime militar continua nela', function () {
    expect(App\Support\JanelaFonte::fechadas())
        ->not->toContain('certidao_tjms_falencia')
        ->not->toContain('certidao_tjms_inventarios')
        ->toContain('certidao_tjms_crime_militar');
});

it('o card diz o que o PDF cobre: todas as comarcas, sem concordata e sem recorte por sede', function (string $chave) {
    $meta = config("advocacia.catalogo_fontes.{$chave}");
    $chips = collect($meta['especificidades'])->pluck('rotulo')->all();

    expect($meta['descricao'])->not->toContain('concordata')
        ->and(json_encode($meta, JSON_UNESCAPED_UNICODE))->not->toContain('pela sede do')->not->toContain('CONCORDATA')
        ->and($chips)->not->toBeEmpty();
})->with(['certidao_tjms_falencia', 'certidao_tjms_inventarios']);

/** Decisão do Felipe (24/11/2026): o cliente sabe antes da compra que o PDF traz o solicitante. */
it('o card avisa que o PDF traz o solicitante, sem edição', function (string $chave) {
    $chip = collect(config("advocacia.catalogo_fontes.{$chave}.especificidades"))->firstWhere('rotulo', 'Solicitante no PDF');

    expect($chip)->not->toBeNull()
        ->and($chip['texto'])->toContain('"Solicitado por"')->toContain('OficialData')->toContain('sem edição')
        ->and(mb_strlen($chip['rotulo']))->toBeLessThanOrEqual(20)
        ->and($chip['texto'])->not->toContain('—');
})->with(['certidao_tjms', 'certidao_tjms_falencia', 'certidao_tjms_inventarios']);
