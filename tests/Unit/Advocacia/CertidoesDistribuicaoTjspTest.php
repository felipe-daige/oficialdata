<?php

use App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspFalenciasFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspInventariosFonte;
use App\Support\EmailPedidoCertidao;

beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);
});

$pj = fn () => ['tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ACME LTDA'];
// PF SEMPRE com documento de identidade: a origem exige `rg` ou `cin` quando o `cpf` vai no
// pedido (`606` billable sem ele — medido em 2026-08-30).
// PF SEMPRE com identidade E gênero: a origem exige os dois quando o `cpf` vai no pedido — os
// dois foram medidos como `606` billable, um por chamada paga, em 2026-08-30.
$pf = fn () => ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO DE TAL', 'rg' => '12345678', 'genero' => 'MASCULINO'];

test('cada fonte manda o SEU modelo e o par correto de pessoa', function () use ($pj, $pf) {
    expect((new TjspFalenciasFonte)->params($pj())['modelo'])->toBe('1')
        ->and((new TjspInventariosFonte)->params($pf())['modelo'])->toBe('2')
        ->and((new TjspCivelDistribuicaoFonte)->params($pj())['modelo'])->toBe('4')
        ->and((new TjspCriminalFonte)->params($pf())['modelo'])->toBe('6')
        ->and((new TjspExecucaoPenalFonte)->params($pf())['modelo'])->toBe('7');

    expect((new TjspFalenciasFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new TjspInventariosFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new TjspCivelDistribuicaoFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new TjspCriminalFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new TjspExecucaoPenalFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('PJ manda razao_social + cnpj; PF manda nome_completo + cpf', function () use ($pj, $pf) {
    $paramsPj = (new TjspFalenciasFonte)->params($pj());
    expect($paramsPj)->toHaveKeys(['cnpj', 'razao_social'])
        ->and($paramsPj)->not->toHaveKey('nome_completo')
        ->and($paramsPj['razao_social'])->toBe('ACME LTDA');

    $paramsPf = (new TjspFalenciasFonte)->params($pf());
    expect($paramsPf)->toHaveKeys(['cpf', 'nome_completo'])
        ->and($paramsPf['nome_completo'])->toBe('FULANO DE TAL');
});

test('nao manda credencial: esta familia nao tem GOV.BR nem A1', function () use ($pf) {
    $params = (new TjspExecucaoPenalFonte)->params($pf());

    expect($params)->not->toHaveKey('login_cpf')
        ->and($params)->not->toHaveKey('login_senha')
        ->and($params)->not->toHaveKey('pkcs12_cert')
        ->and($params)->not->toHaveKey('pkcs12_pass');
});

test('PF exige RG ou CIN: sem identidade a fonte nao se aplica e NAO cobra', function () {
    $semIdentidade = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO DE TAL', 'genero' => 'M'];
    $fonte = new TjspExecucaoPenalFonte;

    // Medido: sem `rg`/`cin` a origem devolve 606 BILLABLE. Barrar aqui é o que troca cobrança
    // por aviso gratuito.
    expect($fonte->aplicavelPara($semIdentidade))->toBeFalse()
        ->and($fonte->motivoIndisponivel($semIdentidade))->toContain('RG');

    // RG do cadastro tem precedência e vai sozinho — nunca os dois no mesmo pedido.
    $comRg = $fonte->params($semIdentidade + ['rg' => '12.345.678']);
    expect($comRg['rg'])->toBe('12345678')
        ->and($comRg)->not->toHaveKey('cin');

    // Sem RG, a CIN vale — numerada pelo CPF, e só quando o usuário declarou a expedição dela.
    $comCin = $fonte->params($semIdentidade + ['cin_expedicao' => '2024-03-01']);
    expect($comCin['cin'])->toBe('11144477735')
        ->and($comCin)->not->toHaveKey('rg');

    // Expedição sem CIN declarada não inventa identidade a partir do CPF.
    expect($fonte->aplicavelPara($semIdentidade + ['cin_expedicao' => '']))->toBeFalse();
});

test('PJ nao leva identidade: a exigencia e do ramo PF', function () use ($pj) {
    $params = (new TjspFalenciasFonte)->params($pj());

    expect($params)->not->toHaveKey('rg')
        ->and($params)->not->toHaveKey('cin');
});

test('cada pedido leva um email_envio DIFERENTE (janela de 30 min por endereco)', function () use ($pj) {
    $fonte = new TjspFalenciasFonte;

    $a = $fonte->params($pj())['email_envio'];
    $b = $fonte->params($pj())['email_envio'];

    expect($a)->not->toBe($b)
        ->and(EmailPedidoCertidao::ehSubEndereco($a))->toBeTrue()
        ->and(EmailPedidoCertidao::ehSubEndereco($b))->toBeTrue();
});

test('o endereco do pedido volta na correlacao — o mesmo que foi ao tribunal', function () use ($pj) {
    $fonte = new TjspFalenciasFonte;
    $enviado = $fonte->params($pj())['email_envio'];

    // Sem eco da origem: o mapa da execução responde pelo documento do alvo.
    $correlacao = $fonte->extrairCorrelacao([
        'numero_pedido' => '7253495',
        'pedido_data' => '22/12/2021',
        'cnpj' => '19.131.243/0001-97',
    ]);

    expect($correlacao['email_envio'])->toBe($enviado);
});

test('correlacao exige numero_pedido E pedido_data, e normaliza a data para ISO', function () use ($pj) {
    $fonte = new TjspCivelDistribuicaoFonte;
    $fonte->params($pj());

    expect($fonte->extrairCorrelacao(['numero_pedido' => '7253495']))->toBe([])
        ->and($fonte->extrairCorrelacao(['pedido_data' => '22/12/2021']))->toBe([]);

    $c = $fonte->extrairCorrelacao(['numero_pedido' => '7253495', 'pedido_data' => '22/12/2021']);
    expect($c['numero_pedido'])->toBe('7253495')
        ->and($c['pedido_data'])->toBe('2021-12-22'); // d/m/Y lido como BR, nunca m/d/Y
});

test('etapa 2 manda pedido_data em ISO + numero_pedido + documento, sem credencial', function () use ($pj, $pf) {
    $params = (new TjspFalenciasFonte)->paramsObter($pj(), [
        'numero_pedido' => '7253495',
        'pedido_data' => '22/12/2021',
    ]);

    expect($params)->toBe([
        'cnpj' => '19131243000197',
        'numero_pedido' => '7253495',
        'pedido_data' => '2021-12-22',
    ]);

    expect((new TjspExecucaoPenalFonte)->paramsObter($pf(), ['numero_pedido' => '1', 'pedido_data' => '2026-08-29']))
        ->toHaveKey('cpf');
});

test('etapa 2 sem pronunciamento nem codigo = ainda processando (repetir depois)', function () {
    expect((new TjspFalenciasFonte)->mapearObter(['mensagem' => 'Em processamento']))
        ->toBe(['pronta' => false, 'bloco' => []]);
});

test('conseguiu_emitir_certidao_negativa=true vira Negativa com os campos da familia NOVA', function () {
    $r = (new TjspFalenciasFonte)->mapearObter([
        'certidao_codigo' => 'ABC-123',
        'conseguiu_emitir_certidao_negativa' => true,
        'emissao_data' => '2026-08-29',
        'site_receipt' => 'https://origem/certidao.pdf',
        'mensagem' => 'Certidão emitida',
    ]);

    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('Negativa')
        ->and($r['bloco']['nada_consta'])->toBeTrue()
        ->and($r['bloco']['certidao_codigo'])->toBe('ABC-123')
        ->and($r['bloco']['emissao_data'])->toBe('2026-08-29')
        ->and($r['bloco']['comprovante'])->toBe('https://origem/certidao.pdf');
});

test('conseguiu_emitir_certidao_negativa=false NAO e Positiva: e INDETERMINADO', function () {
    $r = (new TjspCivelDistribuicaoFonte)->mapearObter([
        'certidao_codigo' => '',
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'Não foi possível emitir a certidão negativa.',
    ]);

    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('INDETERMINADO')
        ->and($r['bloco']['nada_consta'])->toBeFalse()
        ->and($r['bloco']['status'])->not->toBe('Positiva');
});

test('criminal (modelo 6) fica INDISPONIVEL e nao cobra sem mae ou nascimento', function () use ($pf) {
    $fonte = new TjspCriminalFonte;

    expect($fonte->aplicavelPara($pf()))->toBeFalse()
        ->and($fonte->motivoIndisponivel($pf()))->toContain('nome da mãe');

    $completo = $pf() + ['nome_mae' => 'MARIA', 'birthdate' => '22/04/1985'];
    expect($fonte->aplicavelPara($completo))->toBeTrue();

    $params = $fonte->params($completo);
    expect($params['genero'])->toBe('M')
        ->and($params['nome_mae'])->toBe('MARIA')
        ->and($params['birthdate'])->toBe('1985-04-22');
});

test('execucao penal (modelo 7) tambem exige nome da mae; so o nascimento e exclusivo do 6', function () use ($pf) {
    $fonte = new TjspExecucaoPenalFonte;

    // Medido: o 7 exige `nome_mae` como o 6 — o que ele dispensa é o nascimento.
    expect($fonte->aplicavelPara($pf()))->toBeFalse()
        ->and($fonte->motivoIndisponivel($pf()))->toContain('nome da mãe');

    $completo = $pf() + ['nome_mae' => 'MARIA'];
    expect($fonte->aplicavelPara($completo))->toBeTrue()
        ->and($fonte->params($completo))->toHaveKeys(['rg', 'genero', 'nome_mae']);
});

test('as 5 ficam gated ate o smoke: pronta()=false fora de fontes_publicas_liberadas', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjspFalenciasFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_falencias']);
    expect((new TjspFalenciasFonte)->pronta())->toBeTrue();
});

test('genero e obrigatorio em TODA PF, nao so no modelo 6 (medido: 606 no modelo 7)', function () {
    $semGenero = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO DE TAL', 'rg' => '12345678'];

    foreach ([new TjspExecucaoPenalFonte, new TjspInventariosFonte, new TjspFalenciasFonte] as $fonte) {
        expect($fonte->aplicavelPara($semGenero))->toBeFalse()
            ->and($fonte->motivoIndisponivel($semGenero))->toContain('gênero');

        expect($fonte->params($semGenero + ['genero' => 'Feminino'])['genero'])->toBe('F');
    }
});

test('dado que existe no cadastro VAI junto mesmo onde o modelo nao o exige', function () use ($pf) {
    // Descobrir a proxima exigencia da origem custa R$ 0,24 por tentativa. Mandar o que ja se tem
    // (campo do formulario de origem, nunca valor inventado) evita pagar por essa descoberta.
    $params = (new TjspFalenciasFonte)->params($pf() + ['nome_mae' => 'MARIA', 'birthdate' => '22/04/1985']);

    expect($params['nome_mae'])->toBe('MARIA')
        ->and($params['birthdate'])->toBe('1985-04-22');

    // Sem o dado, a chave nem aparece — string vazia seria param vazio, que a origem recusa.
    expect((new TjspFalenciasFonte)->params($pf()))->not->toHaveKey('nome_mae');
});

// 🔴 As duas fontes criminais nasceram `['PF']` por PRESUNÇÃO nossa, não por medição: a origem
// exige `nome_mae`/`genero`/`birthdate` só de PF, e alguém leu isso como "o modelo é PF-only".
// Custou 4 linhas em branco (A115–A118) no Anexo III do checklist do cliente, no documento que
// ele monta justamente para uma pessoa jurídica.
//
// Medido em 2026-09-10 com o CNPJ da nossa própria empresa (pedido 100242980, R$ 0,24): o
// `tribunal/tjsp/pedido-certidao` aceitou `modelo=6` + `cnpj` + `razao_social` e devolveu `200`
// ecoando `pessoa: "Jurídica"` e `modelo: "CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS"`, com
// todos os campos de PF nulos. O bloqueio era declaração nossa.
test('criminal e execucao penal aceitam PJ — a origem protocolou o modelo 6 como Juridica', function () {
    expect((new TjspCriminalFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new TjspExecucaoPenalFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('PJ no criminal nao carrega nenhuma exigencia do ramo PF', function () use ($pj) {
    // Todas medidas como `606` billable — e todas com a mensagem dizendo "para PF". Mandar
    // qualquer uma num pedido de CNPJ é inventar dado de pessoa que não existe.
    foreach ([new TjspCriminalFonte, new TjspExecucaoPenalFonte] as $fonte) {
        expect($fonte->aplicavelPara($pj()))->toBeTrue();

        $params = $fonte->params($pj());
        expect($params)->toHaveKeys(['cnpj', 'razao_social'])
            ->and($params)->not->toHaveKey('genero')
            ->and($params)->not->toHaveKey('nome_mae')
            ->and($params)->not->toHaveKey('birthdate')
            ->and($params)->not->toHaveKey('rg')
            ->and($params)->not->toHaveKey('nome_completo');
    }
});

// A venda em PJ só abriu DEPOIS da etapa 2, e é isso que este teste guarda. Etapa 1 aceita não é
// entrega: `200` no `pedido-certidao` significa que o tribunal recebeu o requerimento, e o TJMS
// ficou vendável em 2026-07-31 exatamente por essa confusão.
//
// Provado ponta a ponta em 2026-09-10, com o PDF ABERTO (a resposta não devolve `tipo_certidao`):
//   pedido 100242980 → certidão 4557964 — "distribuições de AÇÕES CRIMINAIS ... NADA CONSTAR"
//   pedido 100243044 → certidão 4558014 — "distribuições de EXECUÇÕES CRIMINAIS ... NADA CONSTAR"
// Os dois contra `F. D. D. SERVICOS LTDA, CNPJ: 63.112.970/0001-07`, com fé pública.
test('a vitrine de PJ vende as duas certidoes criminais do TJSP', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    $fontes = [];
    foreach (app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PJ') as $grupo) {
        foreach ($grupo['fontes'] as $fonte) {
            $fontes[$fonte['chave']] = $fonte['selecionavel'];
        }
    }

    expect($fontes)->toHaveKey('certidao_tjsp_criminal')
        ->and($fontes['certidao_tjsp_criminal'])->toBeTrue()
        ->and($fontes)->toHaveKey('certidao_tjsp_execucao_penal')
        ->and($fontes['certidao_tjsp_execucao_penal'])->toBeTrue();
});

test('🔴 o que a fonte NÃO aceita é barrado no predicado, não só na vitrine', function () use ($pj, $pf) {
    // A base respondia `true` para PJ sem olhar `aceitaPessoa()`. A de inventários é PF-only na
    // ORIGEM — o TJSP publica `tpPessoa: "F"` para o modelo 54 em
    // `consultarCamposPorModeloSelecionado.do`, e sucessão não existe para empresa. A vitrine já
    // barrava (o catálogo declara `['PF']`), mas quem não passa por ela — lote antigo, retry, API —
    // protocolaria um pedido que o tribunal não emite, e o `606` da origem é BILLABLE.
    expect((new TjspInventariosFonte)->aplicavelPara($pj()))->toBeFalse()
        ->and((new TjspInventariosFonte)->aplicavelPara($pf()))->toBeTrue();

    // As outras quatro aceitam PJ e seguem aceitando — a trava é por fonte, não geral.
    // (Em PF cada uma tem as SUAS exigências de identidade, que `faltandoPf()` cobra e outros
    // testes deste arquivo já guardam; aqui o que está sob prova é só o tipo de pessoa.)
    foreach ([new TjspFalenciasFonte, new TjspCivelDistribuicaoFonte, new TjspCriminalFonte, new TjspExecucaoPenalFonte] as $fonte) {
        expect($fonte->aplicavelPara($pj()))->toBeTrue($fonte->chave());
    }
});
