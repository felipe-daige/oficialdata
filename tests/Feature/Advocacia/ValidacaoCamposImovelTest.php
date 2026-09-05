<?php

use App\Models\User;
use App\Support\Uf;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A máscara da tela NÃO é validação: o POST é chamável direto, e nas fontes de imóvel um caractere
 * fora do formato não vira erro de tela — vira `606`/`607` **FATURADO** na origem, com o cliente
 * pagando por um erro de digitação.
 *
 * Os testes batem no endpoint que realmente executa (`/app/consulta/nova/fontes/executar`), com
 * `Bus::fake()` e `Http::fake()` para nada rodar de verdade. O que importa aqui é o gate de
 * validação — se ele deixa passar, o dinheiro já saiu antes de qualquer outra checagem.
 */
beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();

    // Não há factory de Cliente/Participante no projeto — o helper de `tests/Pest.php` é o caminho
    // que os demais testes do vertical já usam.
    [$this->loteId, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);
});

/** @return \Illuminate\Testing\TestResponse */
function executarComImovel(array $sobrescreve = [])
{
    $dados = array_merge([
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ], $sobrescreve);

    return test()->actingAs(test()->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['registradores_matricula'],
        'participantes' => [test()->participanteId],
        'tab_id' => 'tab-test',
        'dados_pf' => [(string) test()->participanteId => $dados],
    ]);
}

it('recusa UF inexistente — "XX" passava por size:2 e virava chamada faturada', function () {
    executarComImovel(['imovel_uf' => 'XX'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('dados_pf.'.$this->participanteId.'.imovel_uf');
});

it('recusa cartório que não seja número inteiro — "1º RI" vira 607 faturado', function () {
    foreach (['1º', '01º RI', 'primeiro', '0'] as $ruim) {
        executarComImovel(['imovel_cartorio' => $ruim])
            ->assertStatus(422)
            ->assertJsonValidationErrors('dados_pf.'.$this->participanteId.'.imovel_cartorio');
    }
});

it('recusa município com dígito — num nome de cidade é sempre erro de digitação', function () {
    executarComImovel(['imovel_municipio' => 'Taquaritinga 123'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('dados_pf.'.$this->participanteId.'.imovel_municipio');
});

it('aceita município com acento, hífen e apóstrofo — grafias reais de municípios', function () {
    foreach (["Santa Bárbara d'Oeste", 'Mogi-Guaçu', 'São Paulo'] as $bom) {
        executarComImovel(['imovel_municipio' => $bom])
            ->assertJsonMissingValidationErrors('dados_pf.'.$this->participanteId.'.imovel_municipio');
    }
});

it('recusa matrícula com caractere fora do formato', function () {
    executarComImovel(['imovel_matricula' => '219 16; DROP'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('dados_pf.'.$this->participanteId.'.imovel_matricula');
});

it('não barra o imóvel bem preenchido', function () {
    executarComImovel()->assertJsonMissingValidationErrors([
        'dados_pf.'.$this->participanteId.'.imovel_matricula',
        'dados_pf.'.$this->participanteId.'.imovel_cartorio',
        'dados_pf.'.$this->participanteId.'.imovel_municipio',
        'dados_pf.'.$this->participanteId.'.imovel_uf',
    ]);
});

it('valida UF também nos campos rurais e de identidade PF', function () {
    foreach (['uf_sede', 'uf', 'uf_nascimento'] as $campo) {
        executarComImovel([$campo => 'ZZ'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('dados_pf.'.$this->participanteId.'.'.$campo);
    }
});

it('a lista de UFs do backend tem as 27 e normaliza siglas reais', function () {
    expect(Uf::TODAS)->toHaveCount(27)
        ->and(Uf::valida('sp'))->toBeTrue()
        ->and(Uf::valida(' RJ '))->toBeTrue()
        ->and(Uf::valida('XX'))->toBeFalse()
        ->and(Uf::normalizar(' sp '))->toBe('SP');
});

/**
 * Tela e backend têm que concordar: máscara que deixa passar o que o backend recusa produz 422
 * depois de o usuário preencher tudo; o inverso deixa passar chamada faturada.
 */
it('a lista de UFs do JS espelha a do backend', function () {
    // 🔴 `UFS` mora em `campos-consulta.js`, o registro único dos campos que uma fonte pode pedir
    // — `consulta-fontes.js` só o consome via `window.CamposConsulta`. Apontado para o arquivo
    // errado, este teste passava a medir nada e a divergência UF-tela × UF-backend voltava a ser
    // possível sem ninguém notar.
    preg_match(
        '/var UFS = \[(.*?)\];/s',
        file_get_contents(public_path('js/campos-consulta.js')),
        $m,
    );

    expect($m)->not->toBeEmpty();

    preg_match_all("/'([A-Z]{2})'/", $m[1], $siglas);

    expect($siglas[1])->toEqualCanonicalizing(Uf::TODAS);
});
