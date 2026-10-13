<?php

use App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspFalenciasDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspFalenciasFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspInventariosDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspInventariosFonte;
use App\Support\CertidaoBadge;

/**
 * As 5 certidões de distribuição do TJSP pelo SAJ lido por nós — CAMINHO de execução das 5
 * vendidas, não produto novo. Contrato medido em 2026-09-11 (`SajCertidoesProvider`).
 */
beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);
    config()->set('consultas.providers.saj_certidoes.portais.tjsp', 'https://esaj.tjsp.jus.br');
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);
    config()->set('services.capsolver.key', 'chave-teste');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    // Estado de PARTIDA explícito: desde 2026-09-12 a config de produção JÁ traz as 5 chaves em
    // `fontes_pf_liberadas` (ver `$fontesPfValidadas`). Quem testa o gate fechado precisa fechá-lo.
    config()->set('advocacia.fontes_pf_liberadas', []);
});

$pj = fn () => ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'];
$pf = fn () => ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO DE TAL', 'rg' => '1234567', 'genero' => 'M'];

$certidaoLida = fn (array $sobrescrever = []) => $sobrescrever + [
    'numero_pedido' => '100278979',
    'certidao_codigo' => '4593223',
    'emissao_data' => '10/09/2026',
    'nada_consta' => true,
    'registros' => 'PEDIDOS DE FALÊNCIA, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E EXTRAJUDICIAIS',
    'anteriores_a' => '09/09/2026',
    'documento_certidao' => '63112970000107',
    'documento_consultado' => '63112970000107',
    'comprovante_bytes_base64' => base64_encode('%PDF-1.3 certidao'),
];

test('cada fonte protocola com o código de modelo do TRIBUNAL, não o da revenda', function () use ($pj) {
    // Lidos do <select> de `abrirCadastro.do` em 2026-09-11. O `1`/`2`/`4`/`6`/`7` da revenda são
    // códigos DELA; mandar um deles aqui pediria outra certidão, ou nenhuma.
    expect((new TjspFalenciasDiretaFonte)->params($pj())['modelo'])->toBe('58')
        ->and((new TjspInventariosDiretaFonte)->params($pj())['modelo'])->toBe('54')
        ->and((new TjspCivelDistribuicaoDiretaFonte)->params($pj())['modelo'])->toBe('52')
        ->and((new TjspCriminalDiretaFonte)->params($pj())['modelo'])->toBe('6')
        ->and((new TjspExecucaoPenalDiretaFonte)->params($pj())['modelo'])->toBe('94');
});

test('PJ vai com razão social, CNPJ e um e-mail único por pedido', function () use ($pj) {
    $params = (new TjspFalenciasDiretaFonte)->params($pj());

    expect($params['tipo_pessoa'])->toBe('PJ')
        ->and($params['nome'])->toBe('F. D. D. SERVICOS LTDA')
        ->and($params['documento'])->toBe('63112970000107')
        ->and($params['email'])->toMatch('/^certidoes-[0-9a-f]{8}@oficialdata\.com\.br$/');
});

test('a correlação guarda a data em ISO e o e-mail do pedido; sem número ou data não há correlação', function () {
    $fonte = new TjspFalenciasDiretaFonte;

    expect($fonte->extrairCorrelacao([
        'numero_pedido' => '100278979', 'pedido_data' => '10/09/2026', 'email_envio' => 'certidoes-c5c554c7@oficialdata.com.br',
    ]))->toBe([
        'numero_pedido' => '100278979', 'pedido_data' => '2026-09-10', 'email_envio' => 'certidoes-c5c554c7@oficialdata.com.br',
    ])
        ->and($fonte->extrairCorrelacao(['pedido_data' => '10/09/2026']))->toBe([])
        ->and($fonte->extrairCorrelacao(['numero_pedido' => '100278979']))->toBe([]);
});

test('a conferência manda o documento no param do TIPO dele, decidido pelo próprio documento', function () {
    $fonte = new TjspCriminalDiretaFonte;
    $correlacao = ['numero_pedido' => '99947821', 'pedido_data' => '2026-08-30'];

    // O alvo da etapa 2 é remontado do pedido e pode chegar sem `tipo_pessoa` confiável.
    expect($fonte->paramsObter(['documento' => '11144477735', 'tipo_pessoa' => 'PJ'], $correlacao))
        ->toBe(['cpf' => '11144477735', 'numero_pedido' => '99947821', 'pedido_data' => '2026-08-30'])
        ->and($fonte->paramsObter(['documento' => '63112970000107'], $correlacao))
        ->toBe(['cnpj' => '63112970000107', 'numero_pedido' => '99947821', 'pedido_data' => '2026-08-30']);
});

test('certidão com NADA CONSTAR da natureza pedida é Negativa, e os bytes do PDF seguem para o arquivo', function () use ($certidaoLida) {
    $mapa = (new TjspFalenciasDiretaFonte)->mapearObter($certidaoLida());

    expect($mapa['pronta'])->toBeTrue()
        ->and($mapa['bloco']['status'])->toBe('Negativa')
        ->and($mapa['bloco']['nada_consta'])->toBeTrue()
        ->and($mapa['bloco']['certidao_codigo'])->toBe('4593223')
        ->and($mapa['bloco']['emissao_data'])->toBe('10/09/2026')
        ->and($mapa['bloco']['comprovante_bytes_base64'])->toBe(base64_encode('%PDF-1.3 certidao'))
        // O TJSP não declara validade no documento — inventar uma viraria alerta de vencimento falso.
        ->and($mapa['bloco']['data_validade'])->toBeNull();
});

/**
 * 🔴 O TJMG entregou uma CÍVEL para um pedido CRIMINAL em 2026-08-28, e a leitura por "NEGATIVA"
 * transformava isso em ficha criminal limpa. A revenda não devolvia a natureza; o PDF devolve.
 */
test('certidão de OUTRA natureza nunca vira veredito do produto pedido', function () use ($certidaoLida) {
    $criminalNoLugarDeFalencias = $certidaoLida(['registros' => 'AÇÕES CRIMINAIS']);
    $civelNoLugarDeFalencias = $certidaoLida(['registros' => 'AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES, FALÊNCIAS, CONCORDATAS']);

    foreach ([$criminalNoLugarDeFalencias, $civelNoLugarDeFalencias] as $dados) {
        $mapa = (new TjspFalenciasDiretaFonte)->mapearObter($dados);

        expect($mapa['pronta'])->toBeTrue()
            ->and($mapa['bloco']['status'])->toBe('INDETERMINADO')
            ->and($mapa['bloco']['nada_consta'])->toBeFalse()
            ->and($mapa['bloco']['mensagem'])->toContain('outra natureza');
    }

    // E cada irmã aceita a própria.
    expect((new TjspCivelDistribuicaoDiretaFonte)->mapearObter($certidaoLida(['registros' => 'AÇÕES CÍVEIS, FAMÍLIA E SUCESSÕES, FALÊNCIAS']))['bloco']['status'])->toBe('Negativa')
        ->and((new TjspCriminalDiretaFonte)->mapearObter($certidaoLida(['registros' => 'AÇÕES CRIMINAIS']))['bloco']['status'])->toBe('Negativa')
        ->and((new TjspExecucaoPenalDiretaFonte)->mapearObter($certidaoLida(['registros' => 'EXECUÇÕES CRIMINAIS']))['bloco']['status'])->toBe('Negativa')
        ->and((new TjspInventariosDiretaFonte)->mapearObter($certidaoLida(['registros' => 'INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS']))['bloco']['status'])->toBe('Negativa');
});

test('certidão em nome de OUTRO documento nunca vira veredito', function () use ($certidaoLida) {
    $mapa = (new TjspFalenciasDiretaFonte)->mapearObter($certidaoLida(['documento_certidao' => '19131243000197']));

    expect($mapa['bloco']['status'])->toBe('INDETERMINADO')
        ->and($mapa['bloco']['nada_consta'])->toBeFalse();
});

test('sem "NADA CONSTAR" no texto a certidão é INDETERMINADO, jamais Positiva', function () use ($certidaoLida) {
    $mapa = (new TjspCriminalDiretaFonte)->mapearObter($certidaoLida(['nada_consta' => null, 'registros' => 'AÇÕES CRIMINAIS']));

    expect($mapa['pronta'])->toBeTrue()
        ->and($mapa['bloco']['status'])->toBe('INDETERMINADO')
        ->and($mapa['bloco']['nada_consta'])->toBeFalse();
});

test('sem código e sem veredito o tribunal ainda não emitiu', function () {
    expect((new TjspFalenciasDiretaFonte)->mapearObter(['numero_pedido' => '100278979'])['pronta'])->toBeFalse();
});

test('recado do tribunal na conferência é "ainda não" — conferir é grátis e o teto encerra', function () {
    $fonte = new TjspFalenciasDiretaFonte;

    expect($fonte->etapa2AindaProcessando(['errors' => ['Pedido não encontrado. Verifique se o número e a data do pedido foram informados corretamente.']]))->toBeTrue()
        ->and($fonte->etapa2AindaProcessando(['errors' => [], 'data' => []]))->toBeFalse();
});

test('preço é do PRODUTO: a direta custa o mesmo que a vendida, e nunca zero', function () {
    $pares = [
        [new TjspFalenciasDiretaFonte, new TjspFalenciasFonte],
        [new TjspInventariosDiretaFonte, new TjspInventariosFonte],
        [new TjspCivelDistribuicaoDiretaFonte, new TjspCivelDistribuicaoFonte],
        [new TjspCriminalDiretaFonte, new TjspCriminalFonte],
        [new TjspExecucaoPenalDiretaFonte, new TjspExecucaoPenalFonte],
    ];

    foreach ($pares as [$direta, $vendida]) {
        expect($direta->custoCreditos())->toBeGreaterThan(0.0, $direta->chave())
            ->toBe($vendida->custoCreditos(), $direta->chave());
    }
});

test('liberar a direta liga a CONFERÊNCIA; o protocolo tem chave própria e nasce desligado', function () {
    $fonte = new TjspFalenciasDiretaFonte;
    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->protocoloPronto())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_falencias_direta']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->protocoloPronto())->toBeFalse();

    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);
    expect($fonte->protocoloPronto())->toBeTrue();

    config()->set('services.capsolver.key', '');
    expect($fonte->protocoloPronto())->toBeFalse();
});

test('com o gate de PF fechado o protocolo direto aceita só PJ, e o de inventários não protocola', function () use ($pj, $pf) {
    $falencias = new TjspFalenciasDiretaFonte;

    expect($falencias->aplicavelPara($pj()))->toBeTrue()
        ->and($falencias->aplicavelPara($pf()))->toBeFalse()
        ->and($falencias->motivoIndisponivel($pf()))->toContain('pessoa física')
        ->and($falencias->aplicavelPara(['tipo_pessoa' => 'PJ', 'documento' => '63112970000107']))->toBeFalse()
        ->and((new TjspInventariosDiretaFonte)->aplicavelPara($pj()))->toBeFalse();
});

test('etapa 1 aceita vira bloco "em andamento" com o número do pedido, sob a chave da direta', function () {
    $bloco = (new TjspFalenciasDiretaFonte)->normalizar(['data' => [[
        'numero_pedido' => '100278979', 'pedido_data' => '10/09/2026', 'email_envio' => 'certidoes-c5c554c7@oficialdata.com.br',
    ]]], 'sucesso');

    expect($bloco['consultas_realizadas'])->toBe(['certidao_tjsp_falencias_direta'])
        ->and($bloco['certidao_tjsp_falencias_direta']['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['certidao_tjsp_falencias_direta']['certidao_codigo'])->toBe('100278979');
});

/** A tela de resultado do TJSP imprime "Prazo máximo para liberação da Certidão 05 dias." (protocolo 100278979). */
test('etapa 1 aceita no TJSP informa o prazo que o TJSP imprime', function () {
    $bloco = (new TjspCriminalDiretaFonte)->normalizar(['data' => [[
        'numero_pedido' => '100242980', 'pedido_data' => '10/09/2026',
    ]]], 'sucesso')['certidao_tjsp_criminal_direta'];

    expect($bloco['mensagem'])->toContain('TJSP')
        ->toContain('5 dias')
        ->not->toContain('TJMS');
});

/*
|--------------------------------------------------------------------------
| PF — o que o TRIBUNAL exige, não o que a revenda exige
|--------------------------------------------------------------------------
|
| Contrato lido de `consultarCamposPorModeloSelecionado.do?cdModelo=N` em 2026-09-11, de graça e
| sem captcha. Evidência: `assets-privados/smokes/2026-09-11-tjsp-sco-direto/etapa1-campos-por-modelo.json.txt`.
*/

/** Liberar a chave da DIRETA é o que autoriza o CPF a sair por aqui — mesmo gate do `pge_sp_divida_ativa`. */
function liberarPfDireta(string ...$chaves): void
{
    config()->set('advocacia.fontes_pf_liberadas', $chaves);
}

test('PF nasce desligada: sem a chave em fontes_pf_liberadas o CPF continua na vendida', function () use ($pf) {
    $falencias = new TjspFalenciasDiretaFonte;

    expect($falencias->aceitaPessoa())->toBe(['PJ'])
        ->and($falencias->aplicavelPara($pf()))->toBeFalse()
        ->and($falencias->motivoIndisponivel($pf()))->toContain('não foi provado para pessoa física');

    liberarPfDireta('certidao_tjsp_falencias_direta');

    expect($falencias->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($falencias->aplicavelPara($pf()))->toBeTrue();
});

/**
 * 🔴 O `606` de "gênero em toda PF" é validação da REVENDA. O tribunal declara `flGenero` como
 * `flObrigatorio: false` nos modelos 58, 54 e 52 — exigi-lo aqui recusaria de graça um pedido que
 * a origem aceita.
 */
test('a cível direta protocola PF sem gênero; a criminal não, porque o modelo 6 o exige', function () {
    liberarPfDireta('certidao_tjsp_civel_direta', 'certidao_tjsp_criminal_direta');

    $semGenero = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'FULANO DE TAL', 'rg' => '1234567'];

    expect((new TjspCivelDistribuicaoDiretaFonte)->aplicavelPara($semGenero))->toBeTrue()
        ->and((new TjspCriminalDiretaFonte)->aplicavelPara($semGenero))->toBeFalse()
        ->and((new TjspCriminalDiretaFonte)->motivoIndisponivel($semGenero))
        ->toContain('o gênero')->toContain('o nome da mãe')->toContain('a data de nascimento');
});

/**
 * O cadastro guarda RG e dígito em campos separados (é como o atestado da SSP-SP os pede); a tela
 * do TJSP tem um campo só. Recompor aqui é o que evita mandar o número sem o dígito.
 */
test('o RG do cadastro volta a ser um número só, com o dígito', function () {
    liberarPfDireta('certidao_tjsp_civel_direta');
    $alvo = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'FULANO DE TAL',
        'rg' => '12.345.678', 'rg_digito' => '9'];

    expect((new TjspCivelDistribuicaoDiretaFonte)->params($alvo)['rg'])->toBe('12345678-9');

    unset($alvo['rg_digito']);
    expect((new TjspCivelDistribuicaoDiretaFonte)->params($alvo)['rg'])->toBe('12345678');
});

test('o RG é obrigatório em TODO modelo do TJSP, e sem ele a fonte não protocola nem cobra', function () {
    liberarPfDireta('certidao_tjsp_civel_direta');
    $semRg = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'FULANO DE TAL', 'genero' => 'M'];

    expect((new TjspCivelDistribuicaoDiretaFonte)->aplicavelPara($semRg))->toBeFalse()
        ->and((new TjspCivelDistribuicaoDiretaFonte)->motivoIndisponivel($semRg))->toContain('o RG');
});

/**
 * 🔴 A orientação da tela: *"Não serão processadas as análises de pedidos que tiverem o campo RG
 * preenchido com o número do CPF."* Quem só tem CIN vai com a expressão que o tribunal publica.
 */
test('quem só tem CIN vai com a expressão do tribunal, e o CPF NUNCA vira RG', function () {
    liberarPfDireta('certidao_tjsp_civel_direta');
    $comCin = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735',
        'nome' => 'FULANO DE TAL', 'cin_expedicao' => '2024-03-01'];

    $params = (new TjspCivelDistribuicaoDiretaFonte)->params($comCin);

    expect($params['rg'])->toBe('DECLARA NÃO POSSUIR RG')
        ->and($params['rg'])->not->toContain('11144477735');
});

/**
 * 🔴 O achado que motivou o mapa por modelo: `validarDataNascimento.do` devolve `500` — "Nascidos
 * antes de 01/01/1968 só poderão solicitar Certidão diretamente no Fórum" — quando o nascimento vai
 * nos modelos 58, 54 e 52. A revenda manda filiação e nascimento "em qualquer modelo"; aqui só vai
 * o que o modelo DECLARA.
 */
test('nascimento e filiação só saem nos modelos que os declaram', function () {
    liberarPfDireta('certidao_tjsp_civel_direta', 'certidao_tjsp_criminal_direta', 'certidao_tjsp_execucao_penal_direta');

    $completo = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'FULANO DE TAL',
        'rg' => '1234567', 'genero' => 'M', 'nome_mae' => 'MARIA DE TAL', 'nome_pai' => 'JOSE DE TAL',
        'birthdate' => '20/04/1950'];

    $civel = (new TjspCivelDistribuicaoDiretaFonte)->params($completo);
    expect($civel)->not->toHaveKey('birthdate')
        ->and($civel)->not->toHaveKey('nome_mae')
        ->and($civel)->not->toHaveKey('nome_pai')
        ->and($civel['genero'])->toBe('M')
        ->and($civel['rg'])->toBe('1234567');

    // `Carbon::parse` leria `20/04/1950` como m/d/Y — a data vai em ISO e o provider a traduz.
    foreach ([new TjspCriminalDiretaFonte, new TjspExecucaoPenalDiretaFonte] as $fonte) {
        expect($fonte->params($completo))
            ->toMatchArray(['birthdate' => '1950-04-20', 'nome_mae' => 'MARIA DE TAL', 'nome_pai' => 'JOSE DE TAL']);
    }
});

/** O modelo 54 é o único que o tribunal declara `tpPessoa: "F"` — PJ nunca sai por ele. */
test('inventários é PF-only: sem a liberação não serve ninguém, com ela serve só PF', function () use ($pj, $pf) {
    $inventarios = new TjspInventariosDiretaFonte;

    expect($inventarios->aceitaPessoa())->toBe([])
        ->and($inventarios->aplicavelPara($pj()))->toBeFalse()
        ->and($inventarios->motivoIndisponivel($pj()))->toContain('só existe para pessoa física');

    liberarPfDireta('certidao_tjsp_inventarios_direta');

    expect($inventarios->aceitaPessoa())->toBe(['PF'])
        ->and($inventarios->aplicavelPara($pf()))->toBeTrue()
        ->and($inventarios->aplicavelPara($pj()))->toBeFalse();
});

/** Modelo 91 existe para CPF; a venda exige liberação específica após homologação. */
test('TJMS cível serve PF somente com liberação específica', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte;
    expect($fonte->aceitaPessoa())->toBe(['PJ']);
    liberarPfDireta('certidao_tjms_direta');

    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

/** O motivo nomeia o tribunal certo — a mensagem era fixa em "TJSP" e o TJMS a herdava. */
test('o motivo de indisponibilidade nomeia o tribunal de quem recusa', function () {
    $semNome = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'];

    expect((new TjspFalenciasDiretaFonte)->motivoIndisponivel($semNome))->toContain('TJSP')
        ->and((new \App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte)->motivoIndisponivel($semNome))
        ->toContain('TJMS')->not->toContain('TJSP');
});

/**
 * 🔴 O que está LIGADO em produção, pinado. As 5 entraram em `$fontesPfValidadas` (config, não env)
 * em 2026-09-12, depois dos pedidos 100309713 e 100309714 e das certidões 4624598 e 4624600.
 * Se alguém as tirar, o CPF volta em silêncio para a revenda paga — e é este teste que grita.
 */
test('as 5 diretas do TJSP nascem liberadas para PF na config versionada', function () {
    $config = require base_path('config/advocacia.php');

    expect($config['fontes_pf_liberadas'])->toContain(
        'certidao_tjsp_falencias_direta',
        'certidao_tjsp_inventarios_direta',
        'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal_direta',
        'certidao_tjsp_execucao_penal_direta',
    );
});
