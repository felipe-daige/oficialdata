<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\PrivCpfCadastro;
use App\Models\User;
use App\Services\PrivCpfDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

const PF_CPF = '52998224725';

function perfilSvc(): PrivCpfDataService
{
    return app(PrivCpfDataService::class);
}

it('lembra identidade PF e lê de volta (normalizando)', function () {
    perfilSvc()->lembrarIdentidade(PF_CPF, [
        'nome' => 'Fulano de Tal', 'birthdate' => '1990-05-20', 'nome_mae' => 'Mãe da Silva',
        'uf_nascimento' => 'sp', 'titulo_eleitoral' => '1234.5678.9012',
    ]);

    $c = perfilSvc()->identidadeConhecida(PF_CPF);
    expect($c['nome'])->toBe('Fulano de Tal');
    expect($c['birthdate'])->toBe('1990-05-20');
    expect($c['nome_mae'])->toBe('Mãe da Silva');
    expect($c['uf_nascimento'])->toBe('SP');            // upper
    expect($c['titulo_eleitoral'])->toBe('123456789012'); // só dígitos
});

it('COALESCE: o valor NOVO vence e o campo vazio preserva o guardado', function () {
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => '1990-05-20', 'nome' => 'Fulano']);
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => '2000-01-01', 'nome_mae' => 'Mãe Nova']);

    $c = perfilSvc()->identidadeConhecida(PF_CPF);
    expect($c['birthdate'])->toBe('2000-01-01'); // correção do usuário vence
    expect($c['nome_mae'])->toBe('Mãe Nova');     // antes vazio → preenche
    expect($c['nome'])->toBe('Fulano');           // não veio no 2º POST → preserva
});

it('reutiliza sexo da descoberta individualmente e em lote sem perder o valor em atualizações vazias', function () {
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => 'Pessoa Teste', 'sexo' => ' m ']);
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome_mae' => 'Mãe Teste', 'sexo' => null]);

    expect(perfilSvc()->identidadeConhecida(PF_CPF)['sexo'])->toBe('M')
        ->and(perfilSvc()->identidadesConhecidas([PF_CPF])[PF_CPF]['dados_pf']['sexo'])->toBe('M');
});

it('nascimento errado no perfil é CORRIGÍVEL pela ficha', function () {
    // 🔴 Regressão do lote #356: com `COALESCE(tabela, EXCLUDED)` o primeiro valor gravado era
    // imutável. Um nascimento parcial do `<input type="date">` ficava para sempre, o usuário
    // corrigia na tela, o back reenviava o valor podre e a origem cobrava `608` de novo.
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => '2020-03-10']);
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => '1978-11-02']);

    expect(perfilSvc()->identidadeConhecida(PF_CPF)['birthdate'])->toBe('1978-11-02');
});

it('nascimento fora da janela civil não é guardado nem devolvido no prefill', function () {
    // `0002-04-08` é o que o campo de data vale no 1º dígito do ano — e o `change` dispara ali.
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => 'Fulano', 'birthdate' => '0002-04-08']);
    expect(perfilSvc()->identidadeConhecida(PF_CPF))->not->toHaveKey('birthdate');

    // Data futura idem (o cadastro guardava a data de HOJE como nascimento).
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => now()->addDay()->format('Y-m-d')]);
    expect(perfilSvc()->identidadeConhecida(PF_CPF))->not->toHaveKey('birthdate');
});

it('prefill descarta nascimento podre já persistido antes da janela civil', function () {
    // Linha legada: entrou quando a validação só olhava a FORMA da data.
    PrivCpfCadastro::create(['cpf' => PF_CPF, 'nome' => 'Legado', 'birthdate' => '0001-05-04']);

    expect(perfilSvc()->identidadeConhecida(PF_CPF))->not->toHaveKey('birthdate');
});

it('endpoint POST perfil-pf recusa nascimento fora da janela civil', function () {
    $user = User::factory()->create();

    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF, 'birthdate' => '0002-04-08',
    ])->assertStatus(422);

    expect(PrivCpfCadastro::where('cpf', PF_CPF)->exists())->toBeFalse();
});

it('lembrar sem nada útil não cria linha', function () {
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => '', 'birthdate' => '', 'uf_nascimento' => '']);
    expect(PrivCpfCadastro::where('cpf', PF_CPF)->exists())->toBeFalse();
});

it('birthdate inválido é ignorado (não quebra)', function () {
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => 'Só Nome', 'birthdate' => '31/02/1990']);
    $c = perfilSvc()->identidadeConhecida(PF_CPF);
    expect($c['nome'])->toBe('Só Nome');
    expect($c)->not->toHaveKey('birthdate');
});

it('CPF inválido (11 dígitos errado) não persiste', function () {
    perfilSvc()->lembrarIdentidade('123', ['nome' => 'X']);
    expect(PrivCpfCadastro::count())->toBe(0);
});

it('endpoint perfil-pf devolve identidade conhecida', function () {
    $user = User::factory()->create();
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => 'Fulano', 'birthdate' => '1985-03-10']);

    actingAs($user)->getJson('/app/consulta/nova/perfil-pf?documento='.PF_CPF)
        ->assertOk()
        ->assertJson(['success' => true, 'dados_pf' => ['nome' => 'Fulano', 'birthdate' => '1985-03-10']]);
});

it('endpoint perfil-pf vazio p/ CPF desconhecido', function () {
    $user = User::factory()->create();
    $res = actingAs($user)->getJson('/app/consulta/nova/perfil-pf?documento='.PF_CPF);
    $res->assertOk()->assertJson(['success' => true]);
    expect($res->json('dados_pf'))->toBe([]); // {} vazio
});

it('endpoint POST perfil-pf salva o que foi digitado na ficha', function () {
    $user = User::factory()->create();

    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF, 'nome' => 'Beltrano', 'birthdate' => '1992-07-15',
    ])->assertOk()->assertJson(['success' => true, 'salvo' => true]);

    expect(perfilSvc()->identidadeConhecida(PF_CPF)['birthdate'])->toBe('1992-07-15');
});

it('sincroniza o nome informado com a ficha do participante quando autorizado', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => PF_CPF,
        'tipo_documento' => 'PF',
        'razao_social' => 'Nome incompleto',
    ]);

    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF,
        'nome' => 'Nome Completo Corrigido',
        'alvo_tipo' => 'participante',
        'alvo_id' => $participante->id,
        'atualizar_nome_ficha' => true,
    ])->assertOk()->assertJson([
        'salvo' => true,
        'nome_atualizado' => true,
        'nome_ficha' => 'Nome Completo Corrigido',
    ]);

    expect($participante->fresh()->razao_social)->toBe('Nome Completo Corrigido')
        ->and($participante->fresh()->nome_fantasia)->toBe('Nome Completo Corrigido');
});

it('sincroniza o nome informado com a ficha do cliente PF quando autorizado', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => PF_CPF,
        'nome' => 'Nome antigo',
    ]);

    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF,
        'nome' => 'Nome completo',
        'alvo_tipo' => 'cliente',
        'alvo_id' => $cliente->id,
        'atualizar_nome_ficha' => true,
    ])->assertOk()->assertJson(['nome_atualizado' => true]);

    expect($cliente->fresh()->nome)->toBe('Nome completo');
});

it('não sincroniza nome em alvo de outra conta nem em documento divergente', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $dono->id,
        'tipo_pessoa' => 'PF',
        'documento' => PF_CPF,
        'nome' => 'Nome protegido',
    ]);

    actingAs($intruso)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF,
        'nome' => 'Tentativa de troca',
        'alvo_tipo' => 'cliente',
        'alvo_id' => $cliente->id,
        'atualizar_nome_ficha' => true,
    ])->assertStatus(422);

    actingAs($dono)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => '11144477735',
        'nome' => 'Outro CPF',
        'alvo_tipo' => 'cliente',
        'alvo_id' => $cliente->id,
        'atualizar_nome_ficha' => true,
    ])->assertStatus(422);

    expect($cliente->fresh()->nome)->toBe('Nome protegido');
});

it('nome oficial (RFB) é autoritativo: sobrescreve, vence no prefill e vira flag conhecido', function () {
    // Usuário digitou um nome incompleto; a Receita devolve o nome civil completo.
    perfilSvc()->lembrarIdentidade(PF_CPF, ['nome' => 'Fulano Tal', 'birthdate' => '1990-05-20']);
    expect(perfilSvc()->nomeOficialConhecido(PF_CPF))->toBeNull();

    perfilSvc()->registrarNomeOficial(PF_CPF, 'FULANO DE TAL DA SILVA');
    // Overwrite autoritativo (não COALESCE): re-registrar troca o valor.
    perfilSvc()->registrarNomeOficial(PF_CPF, 'FULANO DE TAL DA SILVA JUNIOR');

    expect(perfilSvc()->nomeOficialConhecido(PF_CPF))->toBe('FULANO DE TAL DA SILVA JUNIOR');
    // Prefill usa o oficial no lugar do nome digitado (é o que o antecedentes exige exato).
    expect(perfilSvc()->identidadeConhecida(PF_CPF)['nome'])->toBe('FULANO DE TAL DA SILVA JUNIOR');
});

it('registrarNomeOficial cria a linha por CPF quando ainda não existe', function () {
    perfilSvc()->registrarNomeOficial(PF_CPF, 'MARIA DAS DORES');
    $c = perfilSvc()->identidadeConhecida(PF_CPF);
    expect($c['nome'])->toBe('MARIA DAS DORES')
        ->and(perfilSvc()->nomeOficialConhecido(PF_CPF))->toBe('MARIA DAS DORES');
});

it('nascimento oficial (RFB) sobrescreve o digitado e é normalizado', function () {
    // 🔴 Invertido de propósito: era o perfil COM nascimento errado que mais precisava do valor
    // oficial, e o COALESCE antigo justamente o barrava — deixando a data podre queimar `608`.
    perfilSvc()->lembrarIdentidade(PF_CPF, ['birthdate' => '1990-05-20']);
    perfilSvc()->registrarNomeOficial(PF_CPF, 'FULANO OFICIAL', '01/01/2000');
    expect(perfilSvc()->identidadeConhecida(PF_CPF)['birthdate'])->toBe('2000-01-01');

    // Sem nascimento na resposta da Receita, o guardado permanece.
    perfilSvc()->registrarNomeOficial(PF_CPF, 'FULANO OFICIAL', null);
    expect(perfilSvc()->identidadeConhecida(PF_CPF)['birthdate'])->toBe('2000-01-01');

    // CPF sem nascimento no perfil → captura o oficial, aceitando d/m/Y e normalizando p/ Y-m-d.
    perfilSvc()->registrarNomeOficial('11144477735', 'BELTRANO OFICIAL', '15/03/1985');
    expect(perfilSvc()->identidadeConhecida('11144477735')['birthdate'])->toBe('1985-03-15');
});

it('endpoint perfil-pf expõe flag nome_oficial_conhecido', function () {
    $user = User::factory()->create();

    actingAs($user)->getJson('/app/consulta/nova/perfil-pf?documento='.PF_CPF)
        ->assertOk()->assertJson(['nome_oficial_conhecido' => false]);

    perfilSvc()->registrarNomeOficial(PF_CPF, 'FULANO OFICIAL');

    actingAs($user)->getJson('/app/consulta/nova/perfil-pf?documento='.PF_CPF)
        ->assertOk()->assertJson(['nome_oficial_conhecido' => true, 'dados_pf' => ['nome' => 'FULANO OFICIAL']]);
});

it('guarda a UF de domicílio da ficha PF, distinta da UF de nascimento', function () {
    $user = User::factory()->create();

    // O cadastro do participante PF não tem endereço: sem este campo, as fontes com recorte
    // territorial (MPT/PRT) ficavam indisponíveis para todo CPF.
    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', [
        'documento' => PF_CPF, 'uf_nascimento' => 'ms', 'uf' => 'sp',
    ])->assertOk()->assertJson(['salvo' => true]);

    $c = perfilSvc()->identidadeConhecida(PF_CPF);
    expect($c['uf'])->toBe('SP')
        ->and($c['uf_nascimento'])->toBe('MS');
});

it('endpoint POST perfil-pf sem nada preenchido não cria linha', function () {
    $user = User::factory()->create();

    actingAs($user)->postJson('/app/consulta/nova/perfil-pf', ['documento' => PF_CPF])
        ->assertOk()->assertJson(['salvo' => false]);
    expect(PrivCpfCadastro::where('cpf', PF_CPF)->exists())->toBeFalse();
});
