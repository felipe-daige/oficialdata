<?php

use App\Services\Consultas\Fontes\Advocacia\TjrjCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrjCriminalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrjFalenciaDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrjFazendariaDiretaFonte;
use App\Services\Consultas\Tjrj\ComarcaCje;
use App\Support\CertidaoBadge;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('consultas.providers.tjrj_certidoes.url', 'https://www3.tjrj.jus.br/CJE');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjrj_civel', 'certidao_tjrj_falencia',
        'certidao_tjrj_criminal', 'certidao_tjrj_fazendaria']);
    config()->set('advocacia.fontes_pf_liberadas', []);
    // A fonte só fica pronta com chave do 2Captcha; o CI não tem nenhuma.
    config()->set('services.twocaptcha.key', 'chave-de-teste');
    config()->set('advocacia.tjrj.comarcas', ['Petrópolis' => 398, 'Volta Redonda' => 405]);
    config()->set('advocacia.tjrj.comarca_por_municipio', ['RIO DE JANEIRO' => 'Capital']);
});

function alvoTjrj(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO — o `+` de array não sobrescreve chave existente.
    return $extra + [
        'cnpj' => '33000167000101',
        'documento' => '33000167000101',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'PETROLEO BRASILEIRO S A PETROBRAS',
        'uf' => 'RJ',
        'municipio' => 'RIO DE JANEIRO',
    ];
}

/** O que o provider entrega depois de ler a certidão REAL `2026.6932155.102-1` (2026-09-17). */
function obterTjrj(array $extra = []): array
{
    return $extra + [
        'numero_requerimento' => '2026.6932155.102-1',
        'nada_consta' => true,
        // O PDF declara o MODELO no cabeçalho: `Cível` e `Falência e Concordata`, não os rótulos
        // da tela de competências ("Ações Cíveis").
        'natureza' => 'Cível',
        'comarca' => 'Capital',
        'periodo' => '14/09/2006 a 14/09/2026',
        'documento_certidao' => '33000167000101',
        'documento_consultado' => '33000167000101',
        // O CIC é o que valida a certidão no site do tribunal — não é o nº do requerimento.
        'certidao_codigo' => 'CADQ66207-ADK',
        'emissao_data' => '17/09/2026',
        'data_validade' => '16/12/2026',
        'validade_dias' => 90,
        'comprovante_bytes_base64' => base64_encode('%PDF-1.4 fake'),
    ];
}

it('manda a Capital pela PORTA e o interior pelo id do select', function () {
    $capital = (new TjrjCivelDiretaFonte)->params(alvoTjrj());
    $interior = (new TjrjCivelDiretaFonte)->params(alvoTjrj(['municipio' => 'PETROPOLIS']));

    expect($capital['ramo'])->toBe(ComarcaCje::RAMO_CAPITAL)
        ->and($capital['comarca'])->toBe('Capital')
        ->and($capital['comarca_id'])->toBeNull()
        ->and($interior['ramo'])->toBe(ComarcaCje::RAMO_INTERIOR)
        ->and($interior['comarca_id'])->toBe(398);
});

it('usa a finalidade do RAMO certo — as listas são diferentes', function () {
    // 🔴 Medido em 2026-09-17: a cível do interior tem 7 finalidades (`100` = Outros) e a da
    // Capital tem 68 (`172` = Auditoria). O id do ramo errado leva o assistente de volta à tela
    // sem recado — falha silenciosa.
    expect((new TjrjCivelDiretaFonte)->params(alvoTjrj())['finalidade'])->toBe('172')
        ->and((new TjrjCivelDiretaFonte)->params(alvoTjrj(['municipio' => 'PETROPOLIS']))['finalidade'])->toBe('100');
});

it('a falência usa a MESMA finalidade nos dois ramos, porque a lista dela tem 2 opções', function () {
    // `232` Concorrência e `233` Licitação, e mais nada: não existe "Outros" nesta competência.
    expect((new TjrjFalenciaDiretaFonte)->params(alvoTjrj())['finalidade'])->toBe('233')
        ->and((new TjrjFalenciaDiretaFonte)->params(alvoTjrj(['municipio' => 'PETROPOLIS']))['finalidade'])->toBe('233')
        ->and((new TjrjFalenciaDiretaFonte)->params(alvoTjrj())['competencia'])->toBe('FC')
        ->and((new TjrjCivelDiretaFonte)->params(alvoTjrj())['competencia'])->toBe('CV');
});

it('põe o CONSULTADO como requerente, e o e-mail em sub-endereço nosso', function () {
    // 🔴 O CJE limita 10 requerimentos/dia por REQUERENTE. Com a nossa PJ no campo, o teto valeria
    // para a plataforma inteira; com o consultado, vale por alvo e não morde.
    $params = (new TjrjCivelDiretaFonte)->params(alvoTjrj());

    expect($params['nome'])->toBe('PETROLEO BRASILEIRO S A PETROBRAS')
        ->and($params['documento'])->toBe('33000167000101')
        ->and($params['email'])->toEndWith('@'.config('app.dominio', 'oficialdata.com.br'))
        ->and($params['email'])->not->toBe(config('advocacia.email_solicitante'));
});

it('não se aplica fora do RJ nem a município sem comarca, e diz por quê ANTES do débito', function () {
    $fonte = new TjrjCivelDiretaFonte;
    $sp = alvoTjrj(['uf' => 'SP', 'municipio' => 'SAO PAULO']);
    $semComarca = alvoTjrj(['municipio' => 'CIDADE INEXISTENTE']);

    expect($fonte->aplicavelPara($sp))->toBeFalse()
        ->and($fonte->foraDeCobertura($sp))->toContain('outro estado')
        ->and($fonte->aplicavelPara($semComarca))->toBeFalse()
        ->and($fonte->foraDeCobertura($semComarca))->toContain('nada é cobrado');
});

it('cala quando ainda não dá para saber — "não sei" nunca vira aviso', function () {
    // Contrato do `FonteCoberturaAlvo`: alarme falso na etapa 3 tira da venda uma consulta que
    // teria rodado.
    expect((new TjrjCivelDiretaFonte)->foraDeCobertura(alvoTjrj(['uf' => '', 'municipio' => ''])))->toBeNull()
        ->and((new TjrjCivelDiretaFonte)->foraDeCobertura(alvoTjrj(['municipio' => ''])))->toBeNull();
});

it('só aceita PF quando o ramo for liberado — e explica que é recorte NOSSO', function () {
    expect((new TjrjCivelDiretaFonte)->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjrj_civel']);
    expect((new TjrjCivelDiretaFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('PF vai com nome e CPF, e nascimento e filiação só quando o cadastro os tem', function () {
    // Medido nos dois ramos em 2026-09-17: o CJE aceita pessoa física só com nome e CPF. O resto vai
    // quando existe — a busca é por semelhança, e dado a mais é homônimo a menos. Nunca se inventa.
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjrj_civel']);
    $fonte = new TjrjCivelDiretaFonte;
    $minimo = ['documento' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'FELIPE DEVECCHI DAIGE',
        'uf' => 'RJ', 'municipio' => 'RIO DE JANEIRO'];

    $semExtras = $fonte->params($minimo);
    $completo = $fonte->params($minimo + ['birthdate' => '2002-08-07', 'nome_mae' => 'MARIA DA SILVA']);

    expect($fonte->aplicavelPara($minimo))->toBeTrue()
        ->and($semExtras['tipo_pessoa'])->toBe('PF')
        ->and($semExtras['nome'])->toBe('FELIPE DEVECCHI DAIGE')
        ->and($semExtras)->not->toHaveKey('data_nascimento')
        ->and($semExtras)->not->toHaveKey('nome_mae')
        // A tela pede `d/m/Y`; o cadastro guarda ISO.
        ->and($completo['data_nascimento'])->toBe('07/08/2002')
        ->and($completo['nome_mae'])->toBe('MARIA DA SILVA')
        ->and($completo)->not->toHaveKey('nome_pai');
});

it('fala de DOMICÍLIO para pessoa e de SEDE para empresa quando está fora do mapa', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjrj_civel']);
    $fonte = new TjrjCivelDiretaFonte;
    $pf = ['documento' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO', 'uf' => 'RJ'];

    expect($fonte->motivoIndisponivel($pf + ['municipio' => 'CIDADE INEXISTENTE']))->toContain('domicílio desta pessoa')
        ->and($fonte->motivoIndisponivel($pf))->toContain('não tem o município do domicílio')
        ->and($fonte->motivoIndisponivel(alvoTjrj(['municipio' => 'CIDADE INEXISTENTE'])))->toContain('sede desta empresa');
});

it('🔴 avisa ANTES do pagamento quando o CPF não tem domicílio — e diz onde resolver', function () {
    // Para CNPJ o "não sei" é legítimo (a Receita traz a sede no job). Para CPF não há esse passo,
    // e 98% dos CPFs do cadastro não têm município: calar deixava o cliente pagar a espera.
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjrj_civel']);
    $fonte = new TjrjCivelDiretaFonte;
    $pf = ['documento' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO'];

    expect($fonte->foraDeCobertura($pf))->toContain('Onde consultar')
        ->and($fonte->foraDeCobertura($pf + ['uf' => 'RJ']))->toContain('Onde consultar')
        // Com o domicílio escolhido, roda.
        ->and($fonte->foraDeCobertura($pf + ['uf' => 'RJ', 'municipio' => 'NITEROI']))->toBeNull()
        // CNPJ sem município continua calado: a Receita resolve no job.
        ->and($fonte->foraDeCobertura(alvoTjrj(['municipio' => ''])))->toBeNull();
});

it('a falência NÃO aceita PF mesmo com a cível liberada — nunca foi pedida para CPF', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjrj_civel']);

    expect((new TjrjFalenciaDiretaFonte)->aceitaPessoa())->toBe(['PJ']);
});

it('a etapa 1 devolve "Em andamento" com o número do requerimento, nunca um veredito', function () {
    $bloco = (new TjrjCivelDiretaFonte)->normalizar(['data' => [['numero_requerimento' => '2026.6660712.642-1']]]);

    expect($bloco['certidao_tjrj_civel']['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['certidao_tjrj_civel']['certidao_codigo'])->toBe('2026.6660712.642-1')
        ->and($bloco['certidao_tjrj_civel']['nada_consta'] ?? null)->toBeNull();
});

it('guarda o número do requerimento e o e-mail do pedido na correlação', function () {
    $correlacao = (new TjrjCivelDiretaFonte)->extrairCorrelacao([
        'numero_requerimento' => '2026.6660712.642-1',
        'email_envio' => 'Certidoes-AB12@oficialdata.com.br',
    ]);

    expect($correlacao['numero_requerimento'])->toBe('2026.6660712.642-1')
        ->and($correlacao['email_envio'])->toBe('certidoes-ab12@oficialdata.com.br')
        // Sem número não há etapa 2: a correlação vazia faz o motor tratar como falha e estornar.
        ->and((new TjrjCivelDiretaFonte)->extrairCorrelacao([]))->toBe([]);
});

it('lê a NEGATIVA e diz no card ONDE e DESDE QUANDO', function () {
    // "Nada consta" sem a comarca e o período é a metade que engana: o documento cobre UMA comarca
    // e 20 anos, e o cliente lê o card antes do PDF.
    $mapeado = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj());

    expect($mapeado['pronta'])->toBeTrue()
        ->and($mapeado['bloco']['status'])->toBe('Negativa')
        ->and($mapeado['bloco']['nada_consta'])->toBeTrue()
        ->and($mapeado['bloco']['certidao_codigo'])->toBe('CADQ66207-ADK')
        ->and($mapeado['bloco']['mensagem'])->toContain('NADA CONSTA')
        ->and($mapeado['bloco']['mensagem'])->toContain('na Comarca da Capital')
        ->and($mapeado['bloco']['mensagem'])->toContain('14/09/2006 a 14/09/2026');
});

it('usa a validade que a ORIGEM publica, e só calcula quando ela falta', function () {
    // Recalcular por cima da data do tribunal criaria duas verdades para o mesmo documento.
    $daOrigem = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj());
    $semData = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['data_validade' => null]));

    expect($daOrigem['bloco']['data_validade'])->toBe('16/12/2026')
        ->and($semData['bloco']['data_validade'])->toBe('16/12/2026');
});

it('escreve "Comarca DE" para o interior e "Comarca DA" para a Capital', function () {
    $interior = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['comarca' => 'Petrópolis']));

    expect($interior['bloco']['mensagem'])->toContain('na Comarca de Petrópolis');
});

it('só acusa quando a JANELA diz que consta — ausência de frase vira INDETERMINADO', function () {
    // 🔴 A lição do `certidao_tcu` e do [[feedback-flag-nada-consta-mente]]: `null` (PDF ilegível)
    // jamais pode virar veredito, em nenhuma das duas direções.
    $positiva = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['nada_consta' => false]));
    $ilegivel = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['nada_consta' => null, 'natureza' => null]));

    expect($positiva['bloco']['status'])->toBe('Positiva')
        ->and($positiva['bloco']['nada_consta'])->toBeFalse()
        ->and($ilegivel['bloco']['status'])->toBe('INDETERMINADO')
        ->and($ilegivel['bloco']['nada_consta'])->toBeNull()
        // O documento vai junto mesmo indeterminado: o cliente pagou e lê o teor.
        ->and($ilegivel['bloco']['comprovante_bytes_base64'])->not->toBeNull();
});

it('recusa a certidão de OUTRA natureza e a de OUTRO documento', function () {
    $outraNatureza = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['natureza' => 'Falência e Concordata']));
    $outroDoc = (new TjrjCivelDiretaFonte)->mapearObter(obterTjrj(['documento_certidao' => '11222333000181']));

    expect($outraNatureza['bloco']['status'])->toBe('INDETERMINADO')
        ->and($outraNatureza['bloco']['mensagem'])->toContain('outra natureza')
        ->and($outroDoc['bloco']['status'])->toBe('INDETERMINADO')
        ->and($outroDoc['bloco']['mensagem'])->toContain('outro documento');
});

it('a falência aceita a natureza dela e recusa a cível', function () {
    // Os dois modelos medidos: `Falência e Concordata` (requerimento 2026.6932157.971-1, Petrópolis)
    // e `Cível` (2026.6932155.102-1, Capital).
    $certa = (new TjrjFalenciaDiretaFonte)->mapearObter(obterTjrj(['natureza' => 'Falência e Concordata']));
    $errada = (new TjrjFalenciaDiretaFonte)->mapearObter(obterTjrj(['natureza' => 'Cível']));

    expect($certa['bloco']['status'])->toBe('Negativa')
        ->and($errada['bloco']['status'])->toBe('INDETERMINADO');
});

it('não conclui nada enquanto a certidão não existe, e reconfere quando a origem reclama', function () {
    // A conferência do CJE é GRATUITA: insistir não custa, e desistir joga fora um documento pago.
    expect((new TjrjCivelDiretaFonte)->mapearObter(['numero_requerimento' => '2026.1.1-1'])['pronta'])->toBeFalse()
        ->and((new TjrjCivelDiretaFonte)->etapa2AindaProcessando(['errors' => ['O TJRJ ainda não emitiu a certidão']]))->toBeTrue()
        ->and((new TjrjCivelDiretaFonte)->etapa2AindaProcessando(['errors' => []]))->toBeFalse();
});

it('fica fora da venda sem portal configurado ou sem a chave liberada', function () {
    expect((new TjrjCivelDiretaFonte)->pronta())->toBeTrue();

    config()->set('consultas.providers.tjrj_certidoes.url', '');
    expect((new TjrjCivelDiretaFonte)->pronta())->toBeFalse();

    config()->set('consultas.providers.tjrj_certidoes.url', 'https://www3.tjrj.jus.br/CJE');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new TjrjCivelDiretaFonte)->pronta())->toBeFalse();
});

it('🔴 na Capital a fazendária é AFCapitalPessoa — `AFCapital` é a certidão de IMÓVEIS', function () {
    // A escolha aparece numa tela a mais (`/SelecionarTipo`), e o portal aceita as DUAS até o
    // Resumo sem reclamar: mandar `AFCapital` entregaria outro documento, calado.
    $params = (new TjrjFazendariaDiretaFonte)->params(alvoTjrj());

    expect($params['competencia'])->toBe('AF')
        ->and($params['competencia_capital'])->toBe('AFCapitalPessoa')
        ->and((new TjrjCivelDiretaFonte)->params(alvoTjrj())['competencia_capital'])->toBe('CVCapital')
        ->and((new TjrjCriminalDiretaFonte)->params(alvoTjrj())['competencia_capital'])->toBe('CRCapital');
});

it('cada competência leva a finalidade da SUA lista, por ramo', function () {
    // Medido em 2026-09-17: a criminal do interior tem 43 opções e nenhum "Outros" (`27` Licitação
    // é a genérica); a fazendária tem 13 (`16`); a Capital usa a lista de 68 nas duas.
    $capital = alvoTjrj();
    $interior = alvoTjrj(['municipio' => 'PETROPOLIS']);

    expect((new TjrjCriminalDiretaFonte)->params($interior)['finalidade'])->toBe('27')
        ->and((new TjrjCriminalDiretaFonte)->params($capital)['finalidade'])->toBe('172')
        ->and((new TjrjFazendariaDiretaFonte)->params($interior)['finalidade'])->toBe('16')
        ->and((new TjrjFazendariaDiretaFonte)->params($capital)['finalidade'])->toBe('177');
});

it('a criminal e a fazendária recusam documento de outra natureza', function () {
    $criminal = new TjrjCriminalDiretaFonte;
    $fazendaria = new TjrjFazendariaDiretaFonte;

    expect($criminal->mapearObter(obterTjrj(['natureza' => 'Criminal']))['bloco']['status'])->toBe('Negativa')
        ->and($criminal->mapearObter(obterTjrj(['natureza' => 'Cível']))['bloco']['status'])->toBe('INDETERMINADO')
        ->and($fazendaria->mapearObter(obterTjrj(['natureza' => 'Fazendária']))['bloco']['status'])->toBe('Negativa')
        ->and($fazendaria->mapearObter(obterTjrj(['natureza' => 'Cível']))['bloco']['status'])->toBe('INDETERMINADO');
});

it('🔴 Niterói e Campos levam a finalidade do INTERIOR, apesar da porta própria', function () {
    // O bug que a primeira certidão de Niterói pegou: com o id da Capital (172), o assistente volta
    // à tela dizendo "Favor selecionar a finalidade" e o requerimento morre — sem cobrar, mas sem
    // entregar. Vale para cível, criminal e fazendária; a falência usa 233 em todo lugar.
    foreach (['NITEROI', 'CAMPOS DOS GOYTACAZES'] as $municipio) {
        $alvo = alvoTjrj(['municipio' => $municipio]);

        expect((new TjrjCivelDiretaFonte)->params($alvo)['finalidade'])->toBe('100')
            ->and((new TjrjCriminalDiretaFonte)->params($alvo)['finalidade'])->toBe('27')
            ->and((new TjrjFazendariaDiretaFonte)->params($alvo)['finalidade'])->toBe('16')
            // ...e continuam entrando pela porta própria, sem id de comarca.
            ->and((new TjrjCivelDiretaFonte)->params($alvo)['ramo'])->toBe(ComarcaCje::RAMO_CAPITAL)
            ->and((new TjrjCivelDiretaFonte)->params($alvo)['comarca_id'])->toBeNull();
    }

    // A Capital de verdade segue com a lista grande.
    expect((new TjrjCivelDiretaFonte)->params(alvoTjrj())['finalidade'])->toBe('172');
});

it('a criminal aceita o modelo dela e recusa os outros três', function () {
    // Os quatro modelos medidos em certidões reais: Cível · Falência e Concordata · Criminal ·
    // Fazendário. Receber um pelo outro é o que este guard pega.
    $criminal = new TjrjCriminalDiretaFonte;

    expect($criminal->mapearObter(obterTjrj(['natureza' => 'Criminal']))['bloco']['status'])->toBe('Negativa')
        ->and($criminal->mapearObter(obterTjrj(['natureza' => 'Fazendário']))['bloco']['status'])->toBe('INDETERMINADO')
        ->and($criminal->mapearObter(obterTjrj(['natureza' => 'Falência e Concordata']))['bloco']['status'])->toBe('INDETERMINADO');
});

it('as quatro competências nascem PJ e com o mesmo recorte de comarca', function () {
    foreach ([new TjrjCriminalDiretaFonte, new TjrjFazendariaDiretaFonte] as $fonte) {
        expect($fonte->aceitaPessoa())->toBe(['PJ'])
            ->and($fonte->custoCreditos())->toBe(1.00)
            ->and($fonte->aplicavelPara(alvoTjrj(['municipio' => 'CIDADE INEXISTENTE'])))->toBeFalse()
            ->and($fonte->foraDeCobertura(alvoTjrj(['uf' => 'SP', 'municipio' => 'SAO PAULO'])))->toContain('outro estado');
    }
});

it('o card diz o que cada competência pesquisa', function () {
    $criminal = (new TjrjCriminalDiretaFonte)->mapearObter(obterTjrj(['natureza' => 'Criminal']))['bloco']['mensagem'];
    $fazenda = (new TjrjFazendariaDiretaFonte)->mapearObter(obterTjrj(['natureza' => 'Fazendária']))['bloco']['mensagem'];

    expect($criminal)->toContain('ações criminais')
        // 🔴 O menu do portal promete "Dívida Ativa Federal"; o DOCUMENTO real lista só Estado e
        // Municípios — dívida da União corre na Justiça Federal. Vale o que a certidão diz.
        ->and($fazenda)->toContain('dívida ativa do Estado do Rio e dos municípios')
        ->and($fazenda)->not->toContain('federal');
});
