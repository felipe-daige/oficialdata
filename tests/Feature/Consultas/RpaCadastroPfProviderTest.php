<?php

use App\Services\Consultas\Providers\RpaCadastroPfProvider;
use App\Services\Rpa\RpaClient;

/**
 * O provider da situação cadastral de CPF pelo robô próprio. O RpaClient é falseado — nenhum teste
 * toca no portal. Prende-se o envelope (formato InfoSimples que CadastroPfFonte::normalizar lê) e as
 * regras de cobrança/breaker: robô nosso nunca é billable, e falha do robô não pode votar no breaker.
 */
function fakeRpaCadastroPf(array $resposta): RpaClient
{
    return new class($resposta) extends RpaClient
    {
        public function __construct(private array $r) {}

        public function cadastroPfConsultar(string $cpf, string $nascimento): array
        {
            return $this->r;
        }
    };
}

it('sucesso vira envelope InfoSimples com ano_obito 0 quando vivo', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf([
        'estado' => 'SUCESSO', 'situacao' => 'REGULAR', 'nome' => 'JOSE',
        'cpf' => '733.***.***-**', 'data_nascimento' => '22/06/1968',
        'ano_obito' => 0, 'codigo_controle' => 'F25B.41CB', 'arquivo' => 'comprovantes/1/x.html',
    ]));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '73312345678', 'birthdate' => '1968-06-22']);

    expect($r->status)->toBe('sucesso');
    expect($r->billable)->toBeFalse();
    expect($r->price)->toBe(0.0);
    expect($r->origemRespondeu)->toBeTrue();
    expect($r->raw['data'][0]['situacao_cadastral'])->toBe('REGULAR');
    expect($r->raw['data'][0]['ano_obito'])->toBe(0);
    expect($r->raw['data'][0]['consulta_comprovante'])->toBe('F25B.41CB');
});

it('titular falecido preserva o ano do óbito', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf([
        'estado' => 'SUCESSO', 'situacao' => 'TITULAR FALECIDO', 'nome' => 'F', 'cpf' => '048', 'ano_obito' => 2019,
    ]));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '04812345678', 'birthdate' => '1950-01-01']);

    expect($r->raw['data'][0]['ano_obito'])->toBe(2019);
    expect($r->raw['data'][0]['situacao_cadastral'])->toBe('TITULAR FALECIDO');
});

it('REGULAR sem nome é falha (retry), não sucesso vazio, e não cobra', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf(['estado' => 'SUCESSO', 'situacao' => 'REGULAR', 'nome' => null]));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '73312345678']);

    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
});

it('captcha falhou é retry, sem cobrar e sem votar no breaker', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf(['estado' => 'CAPTCHA_FALHOU']));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '73312345678']);

    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
    expect($r->origemRespondeu)->toBeFalse();
});

it('não encontrado é resposta da origem (origem respondeu, robô não cobra)', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf(['estado' => 'NAO_ENCONTRADO', 'mensagem' => 'não existe no CPF']));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '73312345678']);

    expect($r->status)->toBe('nao_encontrado');
    expect($r->origemRespondeu)->toBeTrue();
    expect($r->billable)->toBeFalse();
});

it('CPF ausente ou inválido é fatal antes de chamar o robô', function () {
    $p = new RpaCadastroPfProvider(fakeRpaCadastroPf(['estado' => 'SUCESSO', 'situacao' => 'REGULAR', 'nome' => 'X']));

    $r = $p->consultar('receita-federal/cpf', ['cpf' => '123']);

    expect($r->status)->toBe('fatal');
    expect($r->billable)->toBeFalse();
});
