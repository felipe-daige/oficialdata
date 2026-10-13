<?php

use App\Support\Reports\FichaEmpresaPdf;
use Illuminate\Support\Facades\Blade;

it('preserva CNPJ, CPF mascarado, capital zero e data brasileira na ficha canônica', function () {
    $campos = FichaEmpresaPdf::campos(['capital_social' => 0, 'data_inicio_atividade' => '2020-02-03', 'uf' => 'SP']);
    $html = Blade::render('<x-empresa-pdf nome="Empresa fictícia" documento="00123456000199" :campos="$campos" :socios="$socios" fonte-socios="Receita Federal" />', [
        'campos' => $campos,
        'socios' => [['nome' => 'Sócia fictícia', 'cpf_cnpj' => '***123456**', 'qualificacao' => 'Administradora', 'data_entrada' => '04/05/2020']],
    ]);
    expect($html)->toContain('00.123.456/0001-99')->toContain('***123456**')
        ->toContain('Administradora')->toContain('04/05/2020')->toContain('03/02/2020')
        ->toContain('R$ 0,00')->toContain('Receita Federal');
});

it('distingue quadro ausente de lista vazia sem afirmar que não há sócios', function () {
    $ausente = Blade::render('<x-empresa-pdf nome="Empresa fictícia" />');
    $vazio = Blade::render('<x-empresa-pdf nome="Empresa fictícia" :socios="[]" />');
    expect($ausente)->toContain('Quadro societário não informado')
        ->and($vazio)->toContain('Nenhum integrante do quadro societário informado pela fonte')
        ->toContain('Isso não comprova ausência de sócios.');
});

it('preserva nomes longos e todos os integrantes do quadro sem truncar', function () {
    $socios = array_map(fn ($i) => ['nome' => 'Integrante fictício '.$i, 'qualificacao' => 'Sócio'], range(1, 45));
    $html = Blade::render('<x-empresa-pdf :nome="$nome" :socios="$socios" />', [
        'nome' => str_repeat('Empresa com razão social extensa ', 6), 'socios' => $socios,
    ]);
    expect($html)->toContain('Integrante fictício 45')
        ->toContain(str_repeat('Empresa com razão social extensa ', 6));
});
