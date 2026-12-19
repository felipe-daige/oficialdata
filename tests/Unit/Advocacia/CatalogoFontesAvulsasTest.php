<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

beforeEach(function () {
    // Fontes InfoSimples só ficam prontas() com o gate ligado + token.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // As PF nativas ficam atrás do gate de smoke (params ainda não confirmados no painel);
    // os testes as liberam explicitamente para exercitar o pipeline.
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf', 'quitacao_eleitoral']);
});

test('grupo fiscal lista fontes operacionais e futuras em manutencao', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    $grupos = $catalogo->grupos();

    expect($grupos)->toHaveKey('fiscal');
    $chaves = array_column($grupos['fiscal']['fontes'], 'chave');
    // As entradas "só vitrine" do grupo (Simples/MEI/e-CAC/CPOM/NFS-e/DEC) saíram em 2026-07-28:
    // prometiam consulta sem integração escrita por trás. Restou o que existe de fato.
    // As societárias e as de licença SAÍRAM daqui em 2026-07-30 (grupo `societaria_licencas`): com a
    // ficha completa da JUCESP e o SIVISA o grupo chegava a 16 fontes misturando certidão de débito
    // com licença de funcionamento. O CCM ficou: é inscrição municipal de tributo.
    // 🔴 `cnd_municipal_direta` NÃO está aqui, e é de propósito. Entrou como card próprio em
    // 2026-08-27 de manhã e saiu da vitrine no mesmo dia: é a MESMA certidão, buscada no sistema da
    // própria prefeitura para os municípios que o provedor não cobre (hoje Piumhi/MG) — caminho de
    // EXECUÇÃO, não produto. Dois cards com o mesmo nome obrigavam o comprador a abrir duas
    // coberturas para responder "a minha cidade entra?". Quem escolhe o caminho é o município do
    // alvo, no `ProcessarConsultaJob`; a chave segue viva no registry, no histórico e no resultado.
    // 🔴 `analise_fiscal` também saiu, em 2026-09-03, e pelo MESMO motivo do
    // `cnd_municipal_direta`: era o mesmo dado da mesma chamada minhareceita, cobrado à parte só
    // para monetizar a descoberta do regime. Virou um card só — a Situação Cadastral, grátis, com
    // o raio-X tributário dentro. A chave segue viva no registry, nos kits e no histórico.
    expect($chaves)->toBe([
        'cadastro', 'cnd_federal',
        'cnd_estadual', 'cnd_municipal', 'crf_fgts', 'cndt', 'sintegra',
        // IE pelo CCC (2026-09-24) mora ao lado do SINTEGRA: é o mesmo dado, com as 27 UFs.
        'ccc_ie',
        'receita_situacao_fiscal', 'pref_sp_ccm',
    ]);

    // Cadastro é grátis (agora com o raio-X tributário junto); as certidões, R$ 4,90 (2026-10-06). Fontes
    // futuras aparecem, mas nunca entram em chavesDisponiveis/preço do carrinho.
    $precos = array_column($grupos['fiscal']['fontes'], 'preco', 'chave');
    $fontes = collect($grupos['fiscal']['fontes'])->keyBy('chave');
    expect($precos['cadastro'])->toBe(0.0)
        ->and($precos['cnd_federal'])->toBe(4.90)
        // `receita_situacao_fiscal` continua no catálogo: TEM classe, só está gated por GOV.BR.
        ->and($fontes['receita_situacao_fiscal']['selecionavel'])->toBeFalse()
        ->and($fontes['receita_situacao_fiscal']['requer_autenticacao'])->toBeTrue()
        ->and($catalogo->chavesDisponiveis())->not->toContain('receita_situacao_fiscal');
});

test('preço próprio da tabela vence a categoria só quando é MAIOR', function () {
    // Desde 2026-10-06 a categoria é o piso do Gratuito; baixar preço é o override do admin.
    config()->set('advocacia.precos.sintegra', 6.00);
    config()->set('advocacia.precos.cnd_federal', 2.50);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precoDe('sintegra'))->toBe(6.00)
        ->and($catalogo->precoDe('cnd_federal'))->toBe(4.90)
        ->and($catalogo->precoSelecao(['sintegra', 'cnd_federal', 'cnd_federal']))->toBe(10.90);
});

test('fonte infosimples nao pronta fica em manutencao e nao entra na selecao', function () {
    config()->set('consultas.infosimples_ativo', false);
    // Isolar a revenda. A cobertura própria municipal funciona mesmo com a InfoSimples desligada.
    config()->set('consultas.cnd_municipal.infosimples_ativo', true);
    // `certidao_tcu` também não responde a este gate desde 2026-09-05: migrou pro webservice
    // público do TCU (`tcu_certidoes`), que não depende de InfoSimples nem de token. Pinar de
    // volta pra `infosimples` mede o gate que este teste existe para medir — mesma técnica do
    // `PortalTransparenciaFontesTest`, em vez de mais uma exceção hardcoded na lista abaixo.
    config()->set('consultas.certidao_tcu_provider', 'infosimples');
    // `participacao_societaria` não responde a este gate: a prontidão dela é o dump da RFB estar
    // carregado localmente (`rfb:socios:disponivel`), não o InfoSimples nem o gate de smoke — é
    // fonte gratuita, sem contrato de provedor a errar. Zerar o dump mantém esta asserção medindo
    // o gate que ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    \Illuminate\Support\Facades\Cache::put('rfb:socios:disponivel', false, 300);
    // `pesquisa_previa_bens` também não responde a este gate: o provedor dela é o RPA do ONR
    // (`rpa.ativo` + `rpa.token`), não a InfoSimples. Entrou no catálogo PF em 2026-08 e passou a
    // aparecer aqui — desligar o RPA mantém a asserção medindo o gate da InfoSimples, que é o que
    // ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    config()->set('rpa.ativo', false);
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Só o cadastro fica selecionável; a vitrine mantém as demais como manutenção.
    expect($catalogo->chavesDisponiveis())->toBe(['cadastro'])
        ->and(array_keys($catalogo->grupos()))->toBe([
            'pessoa_fisica', 'judicial', 'integridade', 'ambiental', 'patrimonio',
            'imoveis_registro', 'imoveis_rural', 'processual', 'passivo', 'credito', 'fiscal',
            'societaria_licencas',
        ])
        ->and(collect($catalogo->grupos()['judicial']['fontes'])->every(
            fn (array $fonte) => $fonte['selecionavel'] === false
        ))->toBeTrue();
});

test('CND estadual dispensa cadastro automatico mas preserva selecao explicita', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    expect($catalogo->fontesExecutaveisPara(['cnd_estadual'], 'PJ'))->toBe(['cnd_estadual'])
        ->and($catalogo->atributosDe(['cnd_estadual'], 'PJ'))->not->toContain('situacao_cadastral')
        ->and(array_column($catalogo->etapasDe(['cnd_estadual'], 'PJ'), 'chave'))->not->toContain('cadastrais')
        ->and($catalogo->fontesExecutaveisPara(['cadastro', 'cnd_estadual'], 'PJ'))->toContain('cadastro')
        ->and($catalogo->atributosDe(['cadastro', 'cnd_estadual'], 'PJ'))->toContain('situacao_cadastral')
        ->and(array_column($catalogo->etapasDe(['cadastro', 'cnd_estadual'], 'PJ'), 'chave'))->toContain('cadastrais');
});

/**
 * 🔴 A dispensa do cadastral é da SELEÇÃO, não da presença de uma chave (2026-11-04).
 *
 * A regra anterior lia "tem CND estadual na lista?" e, com isso, UMA fonte dispensável derrubava o
 * cadastral das OUTRAS do mesmo pedido: num lote com `cnd_estadual` + `ceat_trt`, a CEAT ficava sem
 * o município da sede e saía `nao_aplicavel` depois de o cliente esperar — o desfecho dos lotes
 * #653/#658 entrando pela porta de trás. Quem depende do cadastro está declarado e MEDIDO em
 * `config/dados_receita.php`; a `cnd_federal` entra pelo indicador matriz/filial, que só a RFB dá.
 *
 * Na tela isso quase nunca aparecia, porque `CndEstadualMultiUf::grupos()` fatia o lote por UF
 * antes e manda as "outras" num grupo próprio. Mas `LoteRelatorio` e a reconsulta chamam estes
 * mesmos métodos com a seleção INTEIRA.
 */
test('a CND estadual só dispensa o cadastro quando ela é a seleção inteira', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Sozinha, ou com a irmã de caminho próprio: dispensa. A UF vem do seletor multi-UF, que é
    // obrigatório na tela — não há nada para a Receita completar.
    expect($catalogo->fontesExecutaveisPara(['cnd_estadual'], 'PJ'))->toBe(['cnd_estadual'])
        ->and($catalogo->fontesExecutaveisPara(['cnd_estadual', 'cnd_estadual_propria'], 'PJ'))
        ->not->toContain('cadastro');

    // Com fonte que LÊ o cadastro na mesma seleção, o cadastral volta — nas três respostas, que
    // precisam concordar: as fontes executadas, os atributos do job e as etapas do SSE.
    expect($catalogo->fontesExecutaveisPara(['cnd_estadual', 'ceat_trt'], 'PJ'))->toContain('cadastro')
        ->and($catalogo->atributosDe(['cnd_estadual', 'ceat_trt'], 'PJ'))->toContain('situacao_cadastral')
        ->and(array_column($catalogo->etapasDe(['cnd_estadual', 'ceat_trt'], 'PJ'), 'chave'))->toContain('cadastrais')
        ->and($catalogo->fontesExecutaveisPara(['cnd_estadual', 'cnd_federal'], 'PJ'))->toContain('cadastro');
});

test('fonte declarada em dados_receita nunca dispensa o cadastral, nem pela API', function () {
    // Guarda derivada: se um dia a `cnd_estadual` voltar a depender de dado cadastral e for
    // declarada no config medido, a dispensa tem de parar sozinha — sem ninguém lembrar daqui.
    config()->set('dados_receita.fontes', ['cnd_estadual' => ['municipio']] + (array) config('dados_receita.fontes'));

    expect(app(CatalogoFontesAvulsas::class)->fontesExecutaveisPara(['cnd_estadual'], 'PJ'))
        ->toContain('cadastro');
});

test('atributosDe inclui o cadastro por padrao nas demais fontes PJ', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    $atributos = $catalogo->atributosDe(['cnd_federal']);

    // Atributos do cadastro (ex.: situacao_cadastral) + o da fonte paga selecionada.
    expect($atributos)->toContain('situacao_cadastral')
        ->and($atributos)->toContain('cnd_federal');

    // Round-trip: o registry deriva de volta cadastro + cnd_federal (o que o job consome).
    $fontes = app(\App\Services\Consultas\FonteRegistry::class)->fontesDe($atributos);
    $chaves = array_map(fn ($f) => $f->chave(), $fontes);
    sort($chaves);
    expect($chaves)->toBe(['cadastro', 'cnd_federal']);
});

test('etapasDe deriva o strip dinamicamente dos grupos das fontes', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Só federais → 3 etapas (inicializacao, cadastrais, federais).
    $etapas = $catalogo->etapasDe(['cnd_federal', 'cndt']);
    expect(array_column($etapas, 'chave'))->toBe(['inicializacao', 'cadastrais', 'certidoes_federais'])
        ->and(array_column($etapas, 'numero'))->toBe([1, 2, 3]);

    // Estadual entra → 4 etapas, numeração contígua.
    $etapas = $catalogo->etapasDe(['cnd_federal', 'sintegra']);
    expect(array_column($etapas, 'chave'))->toBe(['inicializacao', 'cadastrais', 'certidoes_federais', 'certidoes_estaduais']);

    // Seleção vazia ainda tem inicializacao + cadastrais (cadastro sempre roda).
    expect(array_column($catalogo->etapasDe([]), 'chave'))->toBe(['inicializacao', 'cadastrais']);
});

test('filtra o catalogo e o pipeline pelo tipo de pessoa do alvo', function () {
    // `participacao_societaria` não responde a este gate: a prontidão dela é o dump da RFB estar
    // carregado localmente (`rfb:socios:disponivel`), não o InfoSimples nem o gate de smoke — é
    // fonte gratuita, sem contrato de provedor a errar. Zerar o dump mantém esta asserção medindo
    // o gate que ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    \Illuminate\Support\Facades\Cache::put('rfb:socios:disponivel', false, 300);
    // `pesquisa_previa_bens` também não responde a este gate: o provedor dela é o RPA do ONR
    // (`rpa.ativo` + `rpa.token`), não a InfoSimples. Entrou no catálogo PF em 2026-08 e passou a
    // aparecer aqui — desligar o RPA mantém a asserção medindo o gate da InfoSimples, que é o que
    // ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    config()->set('rpa.ativo', false);
    $catalogo = app(CatalogoFontesAvulsas::class);

    // `societaria_licencas` aparece nas DUAS visões: a busca por sócio e o SIVISA aceitam CPF.
    expect(array_keys($catalogo->grupos('PF')))->toBe([
        'pessoa_fisica', 'judicial', 'integridade', 'ambiental', 'patrimonio',
        'imoveis_registro', 'imoveis_rural', 'processual', 'passivo', 'credito', 'fiscal',
        'societaria_licencas',
    ])
        ->and($catalogo->chavesDisponiveis('PF'))->toBe(['cadastro_pf', 'quitacao_eleitoral'])
        // 🔴 `pessoa_fisica` aparece na visão PJ desde que a `busca_cpf_por_nome` entrou nela: a
        // entrada daquela fonte é um NOME, não o documento do alvo, e quem investiga um CNPJ e
        // quer o CPF do sócio que assinou faz exatamente a mesma pergunta. O grupo não é mais
        // "fontes que só servem a CPF" — é "perguntas sobre uma pessoa", e uma delas se faz de
        // dentro de uma investigação de empresa.
        ->and(array_keys($catalogo->grupos('PJ')))->toBe([
            'pessoa_fisica', 'judicial', 'integridade', 'ambiental', 'patrimonio',
            'imoveis_registro', 'imoveis_rural', 'processual', 'passivo', 'credito', 'fiscal',
            'societaria_licencas',
        ])
        ->and($catalogo->chavesDisponiveis('PJ'))->not->toContain('cadastro_pf')
        ->and($catalogo->fontesIncompativeis(['cadastro_pf'], 'PJ'))->toBe(['cadastro_pf'])
        ->and($catalogo->fontesIncompativeis(['cadastro'], 'PF'))->toBe(['cadastro']);

    // PF não recebe o cadastro CNPJ grátis de forma implícita.
    expect($catalogo->atributosDe(['cadastro_pf'], 'PF'))->toBe(['cadastro_pf'])
        ->and(array_column($catalogo->etapasDe(['cadastro_pf'], 'PF'), 'chave'))
        ->toBe(['inicializacao', 'cadastrais'])
        ->and(array_column($catalogo->etapasDe(['quitacao_eleitoral'], 'PF'), 'chave'))
        ->toBe(['inicializacao', 'certidoes_judiciais']);
});

test('rotula explicitamente as fontes por documento aceito', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $grupos = $catalogo->grupos();
    $fontes = collect($grupos)->flatMap(fn (array $grupo) => $grupo['fontes'])->keyBy('chave');

    expect($fontes['cadastro_pf']['documentos_aceitos_label'])->toBe('CPF')
        ->and($fontes['cadastro']['documentos_aceitos_label'])->toBe('CNPJ')
        // `car_imovel` ganhou classe em 2026-07-28: o alvo do lote é o CPF/CNPJ do consulente e
        // o nº do CAR entra como requisito de alvo, então o rótulo passou a citar os dois.
        ->and($fontes['car_imovel']['documentos_aceitos_label'])->toBe('CPF/CNPJ + CAR')
        ->and($fontes['sncr_ccir']['documentos_aceitos_label'])->toBe('CPF/CNPJ + imóvel')
        ->and($catalogo->rotuloDocumentosAceitos(['PJ', 'PF']))->toBe('CPF e CNPJ');
});

test('especificidades explicitam entrega assincrona, autenticacao e LGPD', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $txt = fn (string $chave) => implode(' | ', array_column($catalogo->especificidades($chave), 'texto'));

    // Entrega por e-mail (FonteEntregaEmail): anuncia que NÃO sai na hora.
    expect($txt('certidao_trf'))->toContain('por e-mail')->toContain('Não sai na hora');
    // 2 etapas (FonteDuasEtapas) + nota livre do config. Era o TJRJ da revenda, removido em
    // 2026-09-18 quando o robô próprio passou a cobrir as 4 competências do CJE; o TJMS é a mesma
    // família (FonteCertidaoInfoSimples + FonteDuasEtapas) e mantém o caso de pé.
    expect($txt('certidao_tjms'))->toContain('2 etapas')->toContain('Mato Grosso do Sul');

    // O produto NÃO retém credencial GOV.BR de usuário: a custódia é de certificado digital, e a
    // vitrine não pode sugerir um login que nunca será pedido.
    expect($txt('receita_situacao_fiscal'))->toContain('certificado digital')
        ->and($txt('receita_situacao_fiscal'))->not->toContain('GOV.BR');

    // Dado sensível continua anunciado (é decisão de compra); os campos de CPF NÃO — o formulário
    // do alvo já os pede logo depois, com os mesmos rótulos.
    expect($txt('antecedentes_pf'))->toContain('LGPD')
        ->and($txt('antecedentes_pf'))->not->toContain('nome da mãe');

    // Fonte single-call simples não tem especificidade.
    expect($catalogo->especificidades('pgfn_devedores'))->toBe([]);

    $lgpd = collect($catalogo->especificidades('antecedentes_pf'))->first(fn ($e) => str_contains($e['texto'], 'LGPD'));
    expect($lgpd['nivel'])->toBe('atencao');
});

// Lucia, 2026-10-02: alvo CPF sem UF no cadastro, a tela dizia "Complete os dados para confirmar o
// valor" e não mostrava campo nenhum. A UF era só ESCOPO (opcional, sem `*`, card recolhido), mas
// sem ela a prévia não tem preço (`PesquisaPreviaBensFonte::precoPara` devolve null) nem roda.
// Requisito de alvo é o que faz a tela abrir o card e marcar o campo.
test('pesquisa previa de bens exige a UF como requisito de alvo', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->requisitosAlvoDe('pesquisa_previa_bens'))->toContain('uf');

    $fonte = collect($catalogo->grupos())
        ->flatMap(fn ($g) => $g['fontes'])
        ->firstWhere('chave', 'pesquisa_previa_bens');

    expect($fonte)->not->toBeNull()
        ->and($fonte['requisitos_alvo'])->toContain('uf');
});
