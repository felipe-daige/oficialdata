<?php

use App\Support\Landing\AssuntosCatalogo;

function fonteDeTeste(string $chave, string $grupo, array $tipos = ['PF', 'PJ']): array
{
    return ['chave' => $chave, 'grupo' => $grupo, 'tipos_pessoa' => $tipos];
}

it('classifica cada fonte nos assuntos da home', function () {
    expect(AssuntosCatalogo::de(fonteDeTeste('registradores_matricula', 'Registro de imóveis')))->toBe(['pessoas', 'empresas', 'imoveis'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('car_imovel', 'Imóvel rural', ['PF'])))->toBe(['pessoas', 'imoveis'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('historico_veicular', 'Patrimônio e ativos')))->toBe(['pessoas', 'empresas', 'veiculos'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('certidao_tjsp', 'Certidões judiciais')))->toBe(['pessoas', 'empresas', 'juridico'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('tjsp_esaj_primeiro_grau', 'Pesquisa processual')))->toBe(['pessoas', 'empresas', 'juridico'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('pgfn_devedores', 'Passivo e insolvência')))->toBe(['pessoas', 'empresas', 'dividas'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('ceis', 'Integridade e sanções', ['PJ'])))->toBe(['empresas', 'dividas'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('ibama_embargos', 'Ambiental')))->toBe(['pessoas', 'empresas', 'dividas'])
        ->and(AssuntosCatalogo::de(fonteDeTeste('cadastro', 'Cadastro e certidões fiscais', ['PJ'])))->toBe(['empresas']);
});

it('conta as fontes de cada assunto, na ordem da home', function () {
    $fontes = [
        fonteDeTeste('a', 'Registro de imóveis', ['PF']),
        fonteDeTeste('b', 'Certidões judiciais', ['PF', 'PJ']),
        fonteDeTeste('c', 'Passivo e insolvência', ['PJ']),
    ];

    expect(AssuntosCatalogo::contagens($fontes))->toBe([
        'pessoas' => 2, 'empresas' => 2, 'imoveis' => 1, 'veiculos' => 0, 'juridico' => 1, 'dividas' => 1,
    ])->and(array_keys(AssuntosCatalogo::ROTULOS))->toBe(['pessoas', 'empresas', 'imoveis', 'veiculos', 'juridico', 'dividas']);
});
