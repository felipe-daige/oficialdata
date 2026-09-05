<?php

use App\Support\EsferaFonte;

/**
 * A esfera é o filtro que fica ACIMA das categorias na vitrine: categoria diz "que assunto?",
 * esfera diz "quem manda nisso?". É por esfera que uma due diligence é montada — federal, estadual
 * e municipal são certidões independentes, e faltar uma é o furo mais comum de um dossiê.
 *
 * O que este arquivo guarda: o mapa é EXPLÍCITO (`config('advocacia.esferas')`), nunca derivado do
 * slug do provedor. Fonte nova entra no catálogo sem esfera e some do filtro em silêncio — quem
 * procurava "as estaduais deste CNPJ" simplesmente não a veria, e nada quebraria para avisar.
 */
it('mapeia a esfera de toda fonte publicada no catálogo', function () {
    $catalogo = collect(config('advocacia.grupos'))
        ->flatMap(fn (array $grupo) => (array) ($grupo['fontes'] ?? []))
        ->unique();

    $semEsfera = $catalogo->reject(fn (string $chave) => EsferaFonte::de($chave) !== null);

    expect($semEsfera->all())->toBe(
        [],
        'Fonte sem esfera some do filtro Federais/Estaduais/Municipais: '.$semEsfera->implode(', ')
    );
});

it('só admite os cinco valores conhecidos de esfera', function () {
    $valores = collect(config('advocacia.esferas'))->values()->unique();

    expect($valores->diff(array_keys(EsferaFonte::LABELS))->all())->toBe([]);
});

it('não classifica como estadual a fonte federal que atende num slug de sefaz', function () {
    // A SPU responde em `sefaz/spu/...` e é a Secretaria de Patrimônio da UNIÃO. Derivar a esfera
    // pelo prefixo do slug — a economia óbvia — poria as duas fontes de imóvel da União no balde
    // estadual, e o filtro mentiria justamente para quem monta o dossiê por esfera.
    expect(EsferaFonte::de('spu_dados_imoveis'))->toBe(EsferaFonte::FEDERAL);
    expect(EsferaFonte::de('spu_certidao_imoveis'))->toBe(EsferaFonte::FEDERAL);
});

it('separa o que não é governo brasileiro das três esferas da federação', function () {
    // OFAC é do Tesouro dos EUA, ONU é organismo multilateral, ICIJ é consórcio de jornalistas.
    foreach (['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'] as $chave) {
        expect(EsferaFonte::de($chave))->toBe(EsferaFonte::INTERNACIONAL);
    }

    // Registro público delegado não é prefeitura: quem compra certidão de protesto não está
    // comprando documento municipal.
    foreach (['protestos', 'registradores_matricula', 'onr_mapa_registro'] as $chave) {
        expect(EsferaFonte::de($chave))->toBe(EsferaFonte::CARTORIO);
    }
});

it('classifica o trio clássico da regularidade uma em cada esfera', function () {
    expect(EsferaFonte::de('cnd_federal'))->toBe(EsferaFonte::FEDERAL);
    expect(EsferaFonte::de('cnd_estadual'))->toBe(EsferaFonte::ESTADUAL);
    expect(EsferaFonte::de('cnd_municipal'))->toBe(EsferaFonte::MUNICIPAL);
});

it('devolve nulo para chave desconhecida em vez de chutar um balde', function () {
    expect(EsferaFonte::de('fonte_que_nao_existe'))->toBeNull();
    expect(EsferaFonte::label(null))->toBeNull();
});

it('oferece as três esferas da federação antes dos dois baldes de fora', function () {
    $ordem = array_column(EsferaFonte::opcoes(), 'valor');

    expect(array_slice($ordem, 0, 3))->toBe([
        EsferaFonte::FEDERAL,
        EsferaFonte::ESTADUAL,
        EsferaFonte::MUNICIPAL,
    ]);
});
