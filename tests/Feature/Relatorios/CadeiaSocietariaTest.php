<?php

use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\Conhecer\CadeiaSocietaria;
use App\Support\Cnpj;

const CADEIA_AVISO = 'Pessoas no fim da cadeia societária. A participação de cada uma precisa ser confirmada no contrato social.';

function cadeiaCnpj(int $n): string
{
    return Cnpj::daOrdem(str_pad((string) $n, 8, '0', STR_PAD_LEFT), 1);
}

function pessoaQsa(string $nome, ?string $mascara = '***111222**', string $tipo = 'PF'): array
{
    return ['nome' => $nome, 'cpf_cnpj' => $mascara, 'data_entrada' => '2020-01-15', 'qualificacao' => 'Sócio', 'tipo' => $tipo];
}

function empresaQsa(int $n, string $nome, ?string $cnpj = null): array
{
    return ['nome' => $nome, 'cpf_cnpj' => $cnpj ?? cadeiaCnpj($n), 'data_entrada' => '2019-03-01', 'qualificacao' => 'Sócio', 'tipo' => 'PJ'];
}

/**
 * Cada empresa é uma lista de sócios (responde `sucesso`) ou um status de falha. O dublê respeita o
 * orçamento como o serviço real: sem saldo, o CNPJ não volta.
 *
 * @param  array<int, array<int, array<string,mixed>>|string>  $empresas
 */
function cadeia(array $empresas, ?array &$pedidos = null): CadeiaSocietaria
{
    $respostas = [];
    foreach ($empresas as $n => $qsa) {
        $respostas[cadeiaCnpj($n)] = $qsa;
    }
    $pedidos = [];

    return new CadeiaSocietaria(new class($respostas, $pedidos) extends FichaCadastralPublica
    {
        public function __construct(private array $empresas, private array &$pedidos) {}

        public function respostasDeMuitas(array $cnpjs, int &$limite): array
        {
            $saida = [];
            foreach ($cnpjs as $cnpj) {
                if ($limite <= 0) {
                    break;
                }
                $limite--;
                $this->pedidos[] = $cnpj;
                $qsa = $this->empresas[$cnpj] ?? 'nao_encontrado';
                $saida[$cnpj] = ['status' => is_array($qsa) ? 'sucesso' : $qsa, 'cnpj' => $cnpj, 'consultado_em' => null, 'do_cache' => false,
                    'dados' => is_array($qsa) ? ['razao_social' => 'RAZAO '.$cnpj, 'situacao_cadastral' => 'ATIVA', 'qsa' => $qsa] : []];
            }

            return $saida;
        }
    });
}

function montarCadeia(CadeiaSocietaria $cadeia, array $qsa): array
{
    return $cadeia->montar(cadeiaCnpj(900), 'Horizonte', $qsa);
}

it('lista os sócios diretos no nível 1, sem consultar empresa', function () {
    $r = montarCadeia(cadeia([], $pedidos), [pessoaQsa('Ana Moura', '***111222**'), pessoaQsa('Bruno Lima', '***.333.444-**')]);

    expect($r['pessoas'])->toBe([
        ['nome' => 'Ana Moura', 'tipo' => 'PF', 'mascara' => '***111222**', 'qualificacao' => 'Sócio', 'entrada' => '2020-01-15', 'caminho' => ['Horizonte'], 'nivel' => 1],
        ['nome' => 'Bruno Lima', 'tipo' => 'PF', 'mascara' => '***333444**', 'qualificacao' => 'Sócio', 'entrada' => '2020-01-15', 'caminho' => ['Horizonte'], 'nivel' => 1],
    ])->and($r['empresas'])->toBe([])
        ->and($r['completa'])->toBeTrue()
        ->and($r['motivo'])->toBeNull()
        ->and($r['cortada'])->toBeFalse()
        ->and($r['consultado_em'])->not->toBe('')
        ->and($pedidos)->toBe([])
        ->and(CadeiaSocietaria::AVISO)->toBe(CADEIA_AVISO)
        ->and([CadeiaSocietaria::NIVEIS, CadeiaSocietaria::PESSOAS])->toBe([4, 30]);
});

it('atravessa a holding até a pessoa', function () {
    $r = montarCadeia(cadeia([1 => [pessoaQsa('Ana Moura')]], $pedidos), [empresaQsa(1, 'Moura Holding')]);

    expect($r['pessoas'][0]['caminho'])->toBe(['Horizonte', 'Moura Holding'])
        ->and($r['pessoas'][0]['nivel'])->toBe(2)
        ->and($r['empresas'])->toBe([['cnpj' => cadeiaCnpj(1), 'nome' => 'Moura Holding', 'nivel' => 1, 'situacao' => 'ATIVA', 'caminho' => ['Horizonte']]])
        ->and($r['completa'])->toBeTrue()
        ->and($pedidos)->toBe([cadeiaCnpj(1)]);
});

it('termina quando duas empresas são sócias uma da outra, consultando cada uma uma vez', function () {
    $r = montarCadeia(cadeia([
        1 => [empresaQsa(2, 'B'), pessoaQsa('Ana Moura')],
        2 => [empresaQsa(1, 'A')],
    ], $pedidos), [empresaQsa(1, 'A')]);

    expect($pedidos)->toBe([cadeiaCnpj(1), cadeiaCnpj(2)])
        ->and($r['pessoas'])->toHaveCount(1)
        ->and($r['empresas'])->toHaveCount(2)
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('Há empresas que são sócias umas das outras');
});

it('acha o círculo mesmo entre empresas do mesmo nível', function () {
    $r = montarCadeia(cadeia([
        1 => [empresaQsa(2, 'B'), pessoaQsa('Ana Moura')],
        2 => [empresaQsa(1, 'A')],
    ], $pedidos), [empresaQsa(1, 'A'), empresaQsa(2, 'B')]);

    expect($pedidos)->toHaveCount(2)
        ->and($r['motivo'])->toBe('Há empresas que são sócias umas das outras');
});

it('não chama de círculo a mesma empresa alcançada por dois caminhos', function () {
    $r = montarCadeia(cadeia([
        1 => [empresaQsa(3, 'C')],
        2 => [empresaQsa(3, 'C')],
        3 => [pessoaQsa('Ana Moura')],
    ], $pedidos), [empresaQsa(1, 'A'), empresaQsa(2, 'B')]);

    expect($pedidos)->toHaveCount(3)
        ->and($r['pessoas'])->toHaveCount(1)
        ->and($r['completa'])->toBeTrue();
});

it('não consulta a própria empresa listada como sócia, nem uma filial dela', function (string $cnpj) {
    $r = montarCadeia(cadeia([], $pedidos), [pessoaQsa('Ana Moura'), empresaQsa(900, 'Horizonte', $cnpj)]);

    expect($pedidos)->toBe([])
        ->and($r['empresas'])->toBe([])
        ->and($r['pessoas'])->toHaveCount(1)
        ->and($r['motivo'])->toBe('Há empresas que são sócias umas das outras');
})->with([fn () => cadeiaCnpj(900), fn () => Cnpj::daOrdem('00000900', 2)]);

it('trata matriz e filial da mesma empresa como uma só', function () {
    $r = montarCadeia(cadeia([1 => [pessoaQsa('Ana Moura')]], $pedidos),
        [empresaQsa(1, 'A'), empresaQsa(1, 'A Filial', Cnpj::daOrdem('00000001', 2))]);

    expect($pedidos)->toBe([cadeiaCnpj(1)])
        ->and($r['empresas'])->toHaveCount(1)
        ->and($r['completa'])->toBeTrue();
});

it('para no quarto nível', function () {
    $r = montarCadeia(cadeia([
        1 => [empresaQsa(2, 'B')],
        2 => [empresaQsa(3, 'C')],
        3 => [empresaQsa(4, 'D'), pessoaQsa('Quarto Nível')],
        4 => [pessoaQsa('Quinto Nível', '***999888**')],
    ], $pedidos), [empresaQsa(1, 'A')]);

    expect($pedidos)->toBe([cadeiaCnpj(1), cadeiaCnpj(2), cadeiaCnpj(3)])
        ->and(array_column($r['pessoas'], 'nivel'))->toBe([4])
        ->and($r['empresas'][3])->toBe(['cnpj' => cadeiaCnpj(4), 'nome' => 'D', 'nivel' => 4, 'situacao' => null, 'caminho' => ['Horizonte', 'A', 'B', 'C']])
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('Cadeia com mais de 4 níveis');
});

it('devolve no máximo 30 pessoas', function () {
    $qsa = array_map(fn ($i) => pessoaQsa('Pessoa '.$i), range(1, 31));
    $r = montarCadeia(cadeia([]), $qsa);

    expect($r['pessoas'])->toHaveCount(30)
        ->and($r['cortada'])->toBeTrue()
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('Há mais de 30 pessoas na cadeia');
});

it('consulta no máximo 30 empresas e conta as que faltaram como sem resposta', function () {
    $empresas = [];
    foreach (range(1, 31) as $n) {
        $empresas[$n] = [pessoaQsa('Ana Moura')];
    }
    $r = montarCadeia(cadeia($empresas, $pedidos), array_map(fn ($n) => empresaQsa($n, 'E'.$n), range(1, 31)));

    expect($pedidos)->toHaveCount(30)
        ->and($r['empresas'])->toHaveCount(31)
        ->and($r['empresas'][30]['situacao'])->toBeNull()
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('A cadeia tem mais empresas do que o relatório consulta');
});

it('mantém o aviso de Receita sem resposta mesmo com o orçamento esgotado', function () {
    $empresas = array_fill_keys(range(1, 30), [pessoaQsa('Ana Moura')]);
    $empresas[30] = 'indisponivel';
    $r = montarCadeia(cadeia($empresas), array_map(fn ($n) => empresaQsa($n, 'E'.$n), range(1, 30)));

    expect($r['motivo'])->toBe('A Receita não respondeu sobre uma empresa sócia');
});

it('mantém o sócio estrangeiro na lista e não fecha a cadeia', function () {
    $r = montarCadeia(cadeia([], $pedidos), [pessoaQsa('John Smith', null, 'estrangeiro')]);

    expect($r['pessoas'][0])->toMatchArray(['nome' => 'John Smith', 'tipo' => 'estrangeiro', 'mascara' => null])
        ->and($pedidos)->toBe([])
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('Sócio no exterior');
});

it('diz por que a sócia ficou sem cadastro', function (string $status, string $motivo) {
    $r = montarCadeia(cadeia([1 => $status]), [pessoaQsa('Ana Moura'), empresaQsa(1, 'A')]);

    expect($r['empresas'][0]['situacao'])->toBeNull()
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe($motivo);
})->with([
    ['indisponivel', 'A Receita não respondeu sobre uma empresa sócia'],
    ['nao_encontrado', 'A Receita não tem cadastro de uma empresa sócia'],
]);

it('não fecha a cadeia quando uma sócia vem sem quadro de sócios', function () {
    $r = montarCadeia(cadeia([1 => []]), [pessoaQsa('Ana Moura'), empresaQsa(1, 'A')]);

    expect($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('A Receita não informa sócios de uma empresa sócia');
});

it('não consulta sócia sem CNPJ válido', function (?string $cnpj) {
    $socio = ['cpf_cnpj' => $cnpj] + empresaQsa(1, 'Sem Documento');
    $r = montarCadeia(cadeia([], $pedidos), [pessoaQsa('Ana Moura'), $socio]);

    expect($pedidos)->toBe([])
        ->and($r['empresas'][0]['nome'])->toBe('Sem Documento')
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('Há empresa sócia sem CNPJ válido');
})->with([null, '', '11111111111111']);

it('não informa pessoa nenhuma quando a empresa não tem quadro de sócios', function () {
    $r = montarCadeia(cadeia([]), []);

    expect($r['pessoas'])->toBe([])
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('A Receita não informa sócios desta empresa');
});

it('junta a mesma pessoa vinda por dois caminhos, ficando o mais curto', function () {
    $r = montarCadeia(cadeia([1 => [pessoaQsa('ANA  MOURA')]]), [empresaQsa(1, 'A'), pessoaQsa('Ana Moura')]);

    expect($r['pessoas'])->toHaveCount(1)
        ->and($r['pessoas'][0])->toMatchArray(['nome' => 'Ana Moura', 'nivel' => 1, 'caminho' => ['Horizonte']]);
});

it('não junta homônimos com máscaras diferentes ou com máscara de um lado só', function () {
    $r = montarCadeia(cadeia([]), [pessoaQsa('Ana Moura', '***111222**'), pessoaQsa('Ana Moura', '***333444**'), pessoaQsa('Ana Moura', null)]);

    expect(array_column($r['pessoas'], 'mascara'))->toBe(['***111222**', '***333444**', null]);
});

it('não deixa o CPF inteiro sair', function () {
    $r = montarCadeia(cadeia([]), [pessoaQsa('Ana Moura', '12345678909')]);

    expect($r['pessoas'][0]['mascara'])->toBe('***456789**');
});

it('não fecha a cadeia com sócio sem nome ou sem tipo conhecido', function (array $socio, string $motivo) {
    $r = montarCadeia(cadeia([]), [pessoaQsa('Bruno Lima'), $socio]);

    expect($r['completa'])->toBeFalse()->and($r['motivo'])->toBe($motivo);
})->with([
    [['nome' => ' ', 'cpf_cnpj' => '***111222**', 'tipo' => 'PF'], 'Há sócio sem nome no cadastro'],
    [['nome' => 'Sigma', 'cpf_cnpj' => null, 'tipo' => null], 'Há sócio que o cadastro não diz se é pessoa ou empresa'],
]);

it('dá sempre o mesmo motivo quando há vários, qualquer que seja a ordem dos sócios', function () {
    $qsa = [pessoaQsa('John Smith', null, 'estrangeiro'), empresaQsa(1, 'A'), empresaQsa(2, 'B', '')];
    $montar = fn (array $socios) => montarCadeia(cadeia([1 => 'indisponivel']), $socios)['motivo'];

    expect($montar($qsa))->toBe('A Receita não respondeu sobre uma empresa sócia')
        ->and($montar(array_reverse($qsa)))->toBe('A Receita não respondeu sobre uma empresa sócia');
});

function cargoQsa(string $nome, ?string $qualificacao): array
{
    return ['qualificacao' => $qualificacao] + pessoaQsa($nome);
}

it('não fecha a cadeia de S.A. que só informa administradores', function (string $cargo) {
    $r = montarCadeia(cadeia([]), [cargoQsa('Ana Moura', 'Diretor'), cargoQsa('Bruno Lima', $cargo)]);

    expect(array_column($r['pessoas'], 'qualificacao'))->toBe(['Diretor', $cargo])
        ->and($r['completa'])->toBeFalse()
        ->and($r['motivo'])->toBe('A Receita informa só os administradores, não os sócios');
})->with(['Presidente', 'Administrador', 'Conselheiro de Administração', 'Procurador', 'Secretário', 'Tesoureiro']);

it('vê a S.A. no meio da cadeia', function () {
    $r = montarCadeia(cadeia([1 => [cargoQsa('Carla Dias', 'Presidente')]]), [empresaQsa(1, 'Beta SA'), pessoaQsa('Ana Moura')]);

    expect($r['pessoas'])->toHaveCount(2)
        ->and($r['motivo'])->toBe('A Receita informa só os administradores, não os sócios');
});

it('fecha a cadeia quando há ao menos um sócio no quadro', function (string $cargo) {
    $r = montarCadeia(cadeia([]), [cargoQsa('Ana Moura', $cargo), cargoQsa('Bruno Lima', 'Administrador')]);

    expect($r['completa'])->toBeTrue();
})->with(['Sócio', 'SÓCIO-ADMINISTRADOR', 'Sócia Administradora', 'Titular Pessoa Física Residente ou Domiciliado no Brasil', 'Empresário', 'Acionista']);

it('não afirma que só há administradores com qualificação desconhecida', function (?string $cargo) {
    $r = montarCadeia(cadeia([]), [cargoQsa('Ana Moura', 'Diretor'), cargoQsa('Bruno Lima', $cargo)]);

    expect($r['completa'])->toBeTrue();
})->with([null, '', 'Não informada']);

it('avisa que cortou pessoas mesmo quando outro motivo vence', function () {
    $qsa = array_map(fn ($i) => pessoaQsa('Pessoa '.$i), range(1, 31));
    $r = montarCadeia(cadeia([]), [...$qsa, empresaQsa(1, 'Sem Documento', '')]);

    expect($r['motivo'])->toBe('Há empresa sócia sem CNPJ válido')
        ->and($r['cortada'])->toBeTrue();
});

it('junta homônimos sem máscara dos dois lados', function () {
    $r = montarCadeia(cadeia([]), [pessoaQsa('Ana Moura', null), pessoaQsa('Ana Moura', null)]);

    expect($r['pessoas'])->toHaveCount(1);
});

it('nunca devolve empresa sem nome', function () {
    $r = montarCadeia(cadeia([1 => 'indisponivel']), [empresaQsa(1, ''), empresaQsa(2, '', '')]);

    expect(array_column($r['empresas'], 'nome'))->toBe([Cnpj::formatar(cadeiaCnpj(1)), 'Empresa sem CNPJ informado']);
});
