<?php

/**
 * A tarja do card diz o nome do GRUPO (`_catalogo-fontes.blade.php`, `$grupo['label']`), então o
 * grupo não é organização interna: é a primeira coisa que o comprador lê sobre a fonte.
 *
 * Enquanto `imoveis` foi um balde só — "Imóveis e propriedade rural" —, a certidão de inteiro teor
 * do RI Digital saía carimbada PROPRIEDADE RURAL na vitrine, e um cliente escreveu perguntando se
 * a plataforma servia para imóvel urbano. Servia; o rótulo é que não dizia. Daí a separação entre
 * o que se pede ao REGISTRO (urbano e rural, pelo cartório) e o que só existe para imóvel RURAL
 * (SIGEF, CAR, CAFIR, NIRF, CCIR — e o mapa do ONR, que só aceita número de CAR).
 */
$fontesDoGrupo = fn (string $grupo): array => (array) config("advocacia.grupos.{$grupo}.fontes", []);

it('não publica mais o balde único que misturava registro com propriedade rural', function () {
    expect(config('advocacia.grupos.imoveis'))->toBeNull();
});

it('põe as fontes de registro num grupo que não promete propriedade rural', function () use ($fontesDoGrupo) {
    expect(config('advocacia.grupos.imoveis_registro.label'))->toBe('Registro de imóveis');

    // O grupo cresceu com o checklist de imóvel urbano de São Paulo (Anexo I do cliente): as seis
    // do GeoSampa entram pelo MESMO SQL do `pref_sp_valor_referencia`, e a certidão de obra fecha a
    // lista. Ficam aqui, e não em `ambiental` ou nas certidões federais, porque a pergunta é a
    // mesma das três primeiras — o que pesa sobre ESTE imóvel.
    expect($fontesDoGrupo('imoveis_registro'))->toBe([
        'pesquisa_previa_bens',
        'registradores_matricula',
        'registradores_certidao',
        // Cadeia dominial (24/11/2026): o histórico da matrícula, mesmo cartório das três acima.
        'registradores_cadeia_dominial',
        // Produtos do RI Digital (30/11 e 01/12/2026), do mesmo cartório: pesquisas, certidões por tipo,
        // monitor, protocolo e CNIB. Entram juntos, antes das perguntas que não são de registro.
        'registradores_pesquisa_qualificada',
        'registradores_certidao_onus',
        'registradores_certidao_vintenaria',
        'registradores_certidao_transcricao',
        'registradores_documento_arquivado',
        'registradores_monitor_registral',
        'registradores_eprotocolo',
        'pesquisa_previa_nacional',
        'cnib_indisponibilidade',
        'registradores_certidao_propriedade',
        'registradores_certidao_pacto',
        'registradores_certidao_condominio',
        'registradores_certidao_livro3_garantias',
        'registradores_certidao_livro3_auxiliar',
        'registradores_certidao_agronegocio',
        'registradores_certidao_quesitos',
        'registradores_certidao_negativa_penhor',
        'registradores_certidao_usucapiao',
        'registradores_certidao_situacao_juridica',
        'spu_dados_imoveis',
        'spu_certidao_imoveis',
        'pref_sp_valor_referencia',
        'cib_imovel',
        // Certidão de IPTU do imóvel (30/11/2026): a pergunta é a mesma, o que pesa sobre ESTE imóvel.
        'cnd_imovel_municipal',
        'situacao_fiscal_imovel',
        'imoveis_iptu',
        'avcb_imovel',
        'geosampa_melhoramento_viario',
        'geosampa_tombamento',
        'geosampa_areas_contaminadas',
        'geosampa_geotecnico',
        'geosampa_desapropriacao',
        'geosampa_metro_cptm',
        // As três achadas varrendo o WFS em 2026-09-09, que a planilha do cliente NÃO pede: imóvel
        // notificado por função social (PEUC), TCA e vegetação significativa. Mesmo grupo pela mesma
        // razão das seis acima — a pergunta é "o que pesa sobre ESTE imóvel".
        'geosampa_imovel_notificado',
        'geosampa_tca',
        'geosampa_vegetacao_significativa',
        // Única CERTIDÃO do grupo (as demais são dado cartográfico) e única FEDERAL: o CNO é
        // cadastro da Receita, então a obra pode estar em qualquer município.
        'cnd_obra',
    ]);
});

it('reúne os cadastros de imóveis rurais e o benefício do agricultor familiar', function () use ($fontesDoGrupo) {
    expect(config('advocacia.grupos.imoveis_rural.label'))->toBe('Imóvel rural');

    // `onr_mapa_registro` é do ONR como as três de registro, mas só aceita `car`
    // (OnrMapaRegistroImoveisFonte::params) — CAR é Cadastro Ambiental RURAL. Fica aqui, e não ao
    // lado das irmãs, porque a entrada é que decide para quem a fonte serve.
    expect($fontesDoGrupo('imoveis_rural'))->toBe([
        'sigef_parcelas',
        // Detalhe de UMA parcela do SIGEF: entra pelo código da parcela, identificador rural.
        'sigef_detalhes_parcela',
        'car_imovel',
        'mapa_propriedade',
        'car_demonstrativo',
        'onr_mapa_registro',
        'cafir_imovel',
        'nirf_imovel',
        'sncr_ccir',
        'garantia_safra',
    ]);
});

it('mostra registro antes de rural na vitrine', function () {
    // A ordem do config é a ordem visual da faixa de categorias. Registro primeiro: é o que as
    // três verticais compram, e rural é recorte de quem já sabe que o imóvel é rural.
    $chaves = array_keys((array) config('advocacia.grupos'));

    expect(array_search('imoveis_registro', $chaves, true))
        ->toBeLessThan(array_search('imoveis_rural', $chaves, true));
});

it('classifica a dívida municipal de São Paulo como passivo, não como imóvel', function () use ($fontesDoGrupo) {
    // Divergência viva antes desta mudança: a vitrine punha as duas em "imóveis" e o mapa de
    // etapas (`consultas.fonte_etapa`) já as tratava como passivo. São dívida do contribuinte,
    // não dado do imóvel.
    foreach (['pref_sp_divida_ativa', 'pref_sp_cadin'] as $chave) {
        expect($fontesDoGrupo('passivo'))->toContain($chave);
        expect(config("consultas.fonte_etapa.{$chave}"))->toBe('passivo');
    }
});

it('não repete fonte em dois grupos', function () {
    // Fonte repetida aparece duas vezes na vitrine e cobra duas vezes pela mesma pergunta.
    $todas = collect(config('advocacia.grupos'))
        ->flatMap(fn (array $grupo) => (array) ($grupo['fontes'] ?? []));

    expect($todas->duplicates()->values()->all())->toBe([]);
});

it('avisa no título que o mapa do ONR só responde por imóvel rural', function () {
    // O título antigo ("ONR — Cartório e matrícula do imóvel") não dizia que a única entrada
    // aceita é o número do CAR, e o card ficava indistinguível das fontes de matrícula urbana.
    $nome = (string) config('consultas.fonte_nome.onr_mapa_registro');

    expect($nome)->toContain('rural')->and($nome)->toContain('CAR');
});

it('não manda quem tem imóvel urbano para a fonte que exige CAR', function () {
    // Os dois cards do RI Digital diziam "se você só tem o imóvel, a fonte ONR — Cartório e
    // matrícula do imóvel descobre a serventia antes". Para imóvel urbano isso é falso: sem CAR
    // aquela fonte não responde. Quem não sabe a matrícula usa a Pesquisa Prévia, por CPF/CNPJ.
    foreach (['registradores_matricula', 'registradores_certidao'] as $chave) {
        $textos = collect((array) config("advocacia.catalogo_fontes.{$chave}.especificidades"))
            ->pluck('texto')->implode(' ');

        expect($textos)->not->toContain('ONR — Cartório e matrícula do imóvel');
        expect($textos)->toContain('Pesquisa Prévia');
    }
});

it('diz em cada fonte de registro que ela atende imóvel urbano e rural', function () {
    // A lacuna que o cliente preencheu sozinho: nada na vitrine afirmava o alcance, e o rótulo do
    // grupo empurrava para "rural".
    foreach (['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'] as $chave) {
        $rotulos = collect((array) config("advocacia.catalogo_fontes.{$chave}.especificidades"))
            ->pluck('rotulo');

        expect($rotulos)->toContain('Urbano e rural');
    }
});

it('dá cor própria aos dois grupos de imóvel no card', function () {
    // O mapa é FECHADO: grupo ausente cai no cinza de fallback e o card perde a cor da categoria
    // (monograma, tarja). Grupo novo entra junto.
    //
    // ⚠️ O teste lia o texto do partial `_catalogo-fontes.blade.php` porque o mapa morava lá
    // dentro. Ele mudou de casa para `App\Support\CorCategoria` e o teste ficou vermelho sem que
    // nada tivesse quebrado — grep de blade é frágil por construção. Agora pergunta à fonte.
    expect(\App\Support\CorCategoria::de('imoveis_registro'))->toStartWith('#')
        ->and(\App\Support\CorCategoria::de('imoveis_rural'))->toStartWith('#')
        // Fallback tem de ser DIFERENTE dos dois, senão o teste passaria com o mapa vazio.
        ->and(\App\Support\CorCategoria::de('imoveis_registro'))->not->toBe(\App\Support\CorCategoria::de('__inexistente__'))
        ->and(\App\Support\CorCategoria::de('imoveis_rural'))->not->toBe(\App\Support\CorCategoria::de('__inexistente__'));
});
