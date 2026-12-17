<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * "Endereço mais provável" e o convite para a fonte que falta (17/12/2026).
 *
 * Dados sintéticos: nenhum CPF, nome ou endereço de cliente real.
 */
const EP_CPF = '52998224725';

function epBureau(array $enderecos): array
{
    return ['status' => 'Positiva', 'registros' => array_map(fn ($e) => ['tipo' => 'Endereço', 'contato' => $e[0], 'visto_em' => $e[1]], $enderecos)];
}

function epLocalizacao(array $enderecos): array
{
    return ['status' => 'Encontrado', 'nome' => 'PESSOA TESTE', 'enderecos' => $enderecos];
}

function epAlvo(User $user, string $documento = EP_CPF): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => 'PESSOA TESTE',
    ]);
}

function epResultado(User $user, Participante $alvo, array $dados, string $quando = 'now'): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now()->modify($quando),
        'resultado_dados' => $dados,
    ]);
}

function epBloco(ConsultaResultado $resultado, string $chave): ?array
{
    return collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', $chave);
}

beforeEach(function () {
    config([
        'consultas.sollos_ativo' => true,
        'consultas.providers.sollos.token' => 'teste-sem-chamada',
        'telegram.ponte.ativa' => true,
        'telegram.skynet.comandos.cpf' => true,
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []),
            ['cadastro_quod', 'investigativa_cpf'],
        ))),
        'advocacia.fontes_exigem_deposito' => [],
    ]);
});

// ── Cruzamento ──────────────────────────────────────────────────────────────

it('junta o mesmo endereço escrito de jeitos diferentes e elege o visto mais recente', function () {
    $r = (new EnderecoMaisProvavel)->montar([
        'cadastro_quod' => epBureau([
            ['RUA PEIXOTO GOMIDE, 1014 - AP 13B - JARDIM PAULISTA - SAO PAULO/SP - CEP 01409-000', '03/12/2026'],
            ['AVENIDA PAULISTA, 900 - BELA VISTA - SAO PAULO/SP - CEP 01310-100', '10/05/2025'],
        ]),
        'investigativa_cpf' => epLocalizacao([
            ' R PEIXOTO GOMIDE, 1014 - APTO 13B - JARDIM PAULISTA, SAO PAULO-SP 01409000',
            'RUA DAS FLORES, 50 -  - CENTRO, CAMPINAS-SP 13010000',
        ]),
    ]);

    expect($r['principal']['endereco'])->toContain('PEIXOTO GOMIDE, 1014')
        ->and($r['principal']['visto_em'])->toBe('03/12/2026')
        ->and($r['principal']['bases'])->toBe(2)
        ->and($r['principal']['fontes'])->toBe(['bureau de crédito', 'busca de localização'])
        ->and($r['total'])->toBe(3)
        ->and($r['tambem_recentes'])->toBe([])
        ->and($r['sem_data'])->toBeFalse();
});

it('reconhece a mesma rua com erro de digitação, título e CEP diferente', function () {
    $r = (new EnderecoMaisProvavel)->montar([
        'cadastro_quod' => epBureau([['AV EXEMPLLO, 1285 - CENTRO - CUIABA/MT - CEP 78000-100', '01/11/2026']]),
        'investigativa_cpf' => epLocalizacao(['AVENIDA SENADOR EXEMPLO, 1285 -  - CENTRO, CUIABA-MT 78000200']),
    ]);

    expect($r['total'])->toBe(1)->and($r['principal']['bases'])->toBe(2);
});

it('lê o número que vem depois do hífen', function () {
    $r = (new EnderecoMaisProvavel)->montar([
        'cadastro_quod' => epBureau([['AVENIDA TESTE - 1501 APARTAMENTO 12 - CENTRO - CUIABA/MT - CEP 78000-300', '01/11/2026']]),
        'investigativa_cpf' => epLocalizacao(['AVENIDA TESTE, 1501 - APTO 12 - CENTRO, CUIABA-MT 78000300']),
    ]);

    expect($r['total'])->toBe(1)->and($r['principal']['bases'])->toBe(2);
});

it('não junta lugares diferentes', function (string $outro) {
    $r = (new EnderecoMaisProvavel)->montar([
        'cadastro_quod' => epBureau([['RUA DAS PALMEIRAS, 200 - AP 11 - CENTRO - CIDADE PEQUENA/MS - CEP 79950-000', '01/11/2026']]),
        'investigativa_cpf' => epLocalizacao([$outro]),
    ]);

    expect($r['total'])->toBe(2);
})->with([
    'outra cidade' => 'RUA DAS PALMEIRAS, 200 -  - CENTRO, OUTRA CIDADE-MS 79950000',
    'outro número' => 'RUA DAS PALMEIRAS, 210 -  - CENTRO, CIDADE PEQUENA-MS 79950000',
    'outra rua com o mesmo número e o CEP da cidade' => 'RUA DOS IPES, 200 -  - CENTRO, CIDADE PEQUENA-MS 79950000',
    'outro apartamento' => 'RUA DAS PALMEIRAS, 200 - AP 12 - CENTRO, CIDADE PEQUENA-MS 79950000',
]);

it('sem data nenhuma não elege endereço', function () {
    $r = (new EnderecoMaisProvavel)->montar([
        'investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000', 'RUA B, 2 -  - CENTRO, CAMPINAS-SP 13010000']),
    ]);

    expect($r['principal'])->toBeNull()->and($r['sem_data'])->toBeTrue()->and($r['total'])->toBe(2);
});

it('mostra como também recente o endereço visto até 90 dias antes do mais novo', function () {
    $r = (new EnderecoMaisProvavel)->montar([
        'cadastro_quod' => epBureau([
            ['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '10/12/2026'],
            ['RUA B, 2 - CENTRO - CAMPINAS/SP - CEP 13010-000', '01/10/2026'],
            ['RUA C, 3 - CENTRO - CAMPINAS/SP - CEP 13010-000', '01/01/2026'],
        ]),
    ]);

    expect($r['principal']['endereco'])->toContain('RUA A, 1')
        ->and(array_column($r['tambem_recentes'], 'visto_em'))->toBe(['01/10/2026']);
});

// ── Card do resultado ───────────────────────────────────────────────────────

it('no card da localização sem bureau, convida para o endereço com data', function () {
    $user = User::factory()->create();
    $resultado = epResultado($user, epAlvo($user), ['investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000'])]);

    $bloco = epBloco($resultado, 'investigativa_cpf');

    expect($bloco['endereco_provavel'] ?? null)->toBeNull()
        ->and($bloco['convite']['fonte'])->toBe('cadastro_quod')
        ->and($bloco['convite']['url'])->toBe('/app/consultas?fonte=cadastro_quod&documento='.EP_CPF);
});

it('no card do bureau sem localização, mostra o mais provável e convida para mais endereços', function () {
    $user = User::factory()->create();
    $resultado = epResultado($user, epAlvo($user), ['cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']])]);

    $bloco = epBloco($resultado, 'cadastro_quod');

    expect($bloco['endereco_provavel']['principal']['visto_em'])->toBe('03/12/2026')
        ->and($bloco['convite']['fonte'])->toBe('investigativa_cpf');
});

it('com as duas fontes, o bloco sai uma vez, no card do bureau, e sem convite', function () {
    $user = User::factory()->create();
    $resultado = epResultado($user, epAlvo($user), [
        'cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']]),
        'investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000']),
    ]);

    $bureau = epBloco($resultado, 'cadastro_quod');
    $localizacao = epBloco($resultado, 'investigativa_cpf');

    expect($bureau['endereco_provavel']['principal']['bases'])->toBe(2)
        ->and($localizacao['endereco_provavel'] ?? null)->toBeNull()
        ->and($bureau['convite'] ?? null)->toBeNull()
        ->and($localizacao['convite'] ?? null)->toBeNull();
});

it('cruza com a outra fonte consultada antes, em outro lote', function () {
    $user = User::factory()->create();
    $alvo = epAlvo($user);
    epResultado($user, $alvo, ['investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000'])], '-2 days');
    $novo = epResultado($user, $alvo, ['cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']])]);

    $bloco = epBloco($novo, 'cadastro_quod');

    expect($bloco['endereco_provavel']['principal']['bases'])->toBe(2)
        ->and($bloco['convite'] ?? null)->toBeNull();
});

it('acha o cadastro mesmo quando a tela carrega o alvo com poucas colunas', function () {
    $user = User::factory()->create();
    $alvo = epAlvo($user);
    $resultado = epResultado($user, $alvo, ['cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']])]);
    // Como a tela do lote faz: relação carregada sem `user_id`.
    $resultado->setRelation('participante', Participante::query()->select(['id', 'documento'])->find($alvo->id));

    expect(epBloco($resultado, 'cadastro_quod')['endereco_provavel']['principal']['visto_em'])->toBe('03/12/2026');
});

it('não usa resultado de outra conta com o mesmo CPF', function () {
    $outra = User::factory()->create();
    epResultado($outra, epAlvo($outra), ['cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']])]);

    $user = User::factory()->create();
    $resultado = epResultado($user, epAlvo($user), ['investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000'])]);

    $bloco = epBloco($resultado, 'investigativa_cpf');

    expect($bloco['endereco_provavel'] ?? null)->toBeNull()
        ->and($bloco['convite']['fonte'])->toBe('cadastro_quod');
});

it('não convida para fonte que a conta ainda não pode comprar', function () {
    // Saldo de bônus sem depósito: é o caso que a regra trava (saldo zero paga por Pix e passa).
    config(['advocacia.fontes_exigem_deposito' => ['cadastro_quod']]);
    $user = User::factory()->create();
    $user->forceFill(['credits' => 10])->save();
    $resultado = epResultado($user, epAlvo($user), ['investigativa_cpf' => epLocalizacao(['RUA A, 1 -  - CENTRO, CAMPINAS-SP 13010000'])]);

    expect(epBloco($resultado, 'investigativa_cpf')['convite'] ?? null)->toBeNull();
});

it('desenha o bloco e o convite na tela do resultado', function () {
    $user = User::factory()->create();
    $resultado = epResultado($user, epAlvo($user), ['cadastro_quod' => epBureau([['RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '03/12/2026']])]);
    $bloco = epBloco($resultado, 'cadastro_quod');

    $html = view('autenticado.consulta.partials._endereco-provavel', ['enderecoProvavel' => $bloco['endereco_provavel']])->render()
        .view('autenticado.consulta.partials._convite-fonte', ['convite' => $bloco['convite']])->render();

    expect($html)->toContain('Endereço mais provável')
        ->toContain('Visto em 03/12/2026')
        ->toContain('confirme por diligência antes de citar')
        ->toContain('Ver mais endereços e contatos')
        ->not->toContain('—');
});
