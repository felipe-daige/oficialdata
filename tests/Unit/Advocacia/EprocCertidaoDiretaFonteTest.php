<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspCivelEprocDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCivelSegundoGrauEprocDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalEprocDiretaFonte;

/** A resposta que o `EprocCertidoesProvider` devolve para uma certidão negativa de 1º grau. */
function respostaEproc(array $sobrescreve = []): array
{
    return ['data' => [array_merge([
        'numero_pedido' => '2502822',
        'certidao_codigo' => '2502822',
        'emissao_data' => '10/09/2026',
        'nada_consta' => true,
        'registros' => 'AÇÕES CÍVEIS EM GERAL',
        'instancia' => 'Comarcas e Turmas Recursais (Primeiro Grau)',
        'documento_certidao' => '63112970',
        'documento_consultado' => '63112970000107',
        'documento_confere' => true,
        'comprovante_bytes_base64' => base64_encode('%PDF-1.4 fake'),
    ], $sobrescreve)]];
}

it('🔴 protocoloPronto exige a trava explícita ligada — falsa por padrão', function () {
    // Mesmo padrão do RPA_ONR_PERMITIR_PROTOCOLO / RPA_TJMG_PERMITIR_PROTOCOLO: ato jurídico em
    // nome do consultado nunca liga sozinho. Config nasce ausente == false.
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_direta']);
    foreach ([new TjspCivelEprocDiretaFonte, new TjspCivelSegundoGrauEprocDiretaFonte, new TjspCriminalEprocDiretaFonte] as $fonte) {
        expect($fonte->protocoloPronto())->toBeFalse()
            ->and($fonte->provider())->toBe('eproc_certidoes')
            ->and($fonte->slugObter([]))->toBe('eproc-certidoes/tjsp/obter');
    }

    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    // 🔴 Trava ligada, mas sem sessão gov.br viva: protocolar daria `SESSAO_EXPIRADA` certo. A
    // vendida (revenda) segue protocolando até a manutenção registrar a sessão de pé.
    \App\Services\Rpa\SessaoEprocGovbr::registrarCaida('tjsp');
    expect((new TjspCivelEprocDiretaFonte)->protocoloPronto())->toBeFalse();

    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjsp', now()->addMinutes(40)->toIso8601String());
    // Ainda falsa pras que não estão liberadas na vitrine — protocoloPronto() carrega pronta().
    expect((new TjspCivelEprocDiretaFonte)->protocoloPronto())->toBeTrue()
        ->and((new TjspCivelSegundoGrauEprocDiretaFonte)->protocoloPronto())->toBeFalse();
});

it('aplicavelPara exige nome e documento; PF exige aceite dos termos e finalidade', function () {
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_direta']);
    $fonte = new TjspCivelEprocDiretaFonte;

    expect($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->aplicavelPara(['cnpj' => '63112970000107']))->toBeFalse('falta nome')
        ->and($fonte->aplicavelPara(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA']))->toBeFalse('falta endereço')
        ->and($fonte->aplicavelPara(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'SP', 'municipio' => 'SAO PAULO']))->toBeTrue();
});

it('🔴 o endereço declarado é o do ALVO, nunca um padrão — e sem ele a direta não se aplica', function () {
    // O formulário exige país/estado/município mesmo com "declaro não conhecer o endereço", e o
    // pedido sai sob `declaracaoVeracidadeDados`. Cravar São Paulo servia enquanto só o CNPJ da
    // casa era alvo; para cliente seria declarar endereço falso. Estado é o código IBGE da UF;
    // município é o id interno do TJSP (`resources/data/tjsp-eproc-municipios.json`).
    $fonte = new TjspCivelEprocDiretaFonte;
    $params = $fonte->params(['cnpj' => '11222333000181', 'razao_social' => 'ACME LTDA', 'uf' => 'go', 'municipio' => 'GOIANIA']);

    expect($params['estado_endereco'])->toBe('52')
        ->and($params['municipio_endereco'])->toBe('1272')
        ->and($params['oldIdMunicipio'])->toBe('1272')
        ->and($fonte->aplicavelPara(['cnpj' => '11222333000181', 'razao_social' => 'ACME LTDA', 'uf' => 'GO', 'municipio' => 'Cidade Inventada']))
        ->toBeFalse('município que o TJSP não lista não vira chute');
});

it('params monta o POST do 1º grau cível PJ: modelo Cível, sem instância, com aceite dos termos', function () {
    $params = (new TjspCivelEprocDiretaFonte)->params([
        'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'SP', 'municipio' => 'SAO PAULO',
    ]);

    // 🔴 Medido em TRÊS envios reais de 2026-09-22 (nenhum protocolou — os 3 bloquearam na
    // validação): 1º — `cnpj` pede a RAIZ (8 dígitos). 2º, com a raiz corrigida — 3 erros
    // (`instancia` é RADIO obrigatório em QUALQUER grau, não só 2º; `<select id="tipo_pessoa">`
    // vem `disabled`, quem valida é `tipo_pessoa_hidden`; `pais_endereco` não é dispensado por
    // `endereco_nao_tem=1`, BRASIL=`1`). 3º, com os 3 corrigidos — endereço não para por aí:
    // `estado_endereco`/`municipio_endereco` TAMBÉM não são dispensados. `municipio_endereco` é
    // AJAX (`GET /municipios/{estado}`, medido: SP=`35`, capital SÃO PAULO=`5347`) — endereço da
    // PRÓPRIA empresa, seguro porque hoje só protocolamos alvo nosso.
    // 🔴 4º achado, envio real #6 (2026-09-23): a chave é `modelo[]` (checkbox HTML real), não
    // `modelo` — o array antigo virava `modelo=1` no encode (chave errada, o backend nunca via o
    // valor), forte candidato pro 500 que os envios #5/#6 mostraram vindo do PRÓPRIO TJSP.
    expect($params['tipo_pessoa_hidden'])->toBe('2')
        ->and($params['cnpj'])->toBe('63112970')
        ->and($params['nome'])->toBe('F. D. D. SERVICOS LTDA')
        ->and($params['modelo[]'])->toBe('1')
        ->and($params)->not->toHaveKey('modelo')
        ->and($params['instancia'])->toBe('1')
        ->and($params['pais_endereco'])->toBe('1')
        ->and($params['estado_endereco'])->toBe('35')
        ->and($params['municipio_endereco'])->toBe('5347')
        ->and($params['declaracaoLGPD'])->toBe('1')
        ->and($params['declaracaoVeracidadeDados'])->toBe('1')
        ->and($params['email'])->not->toBeEmpty()
        // Os hidden que o JS da página preenche antes de o navegador submeter — ver o teste de
        // `certidao_terceiros` abaixo.
        ->and($params['oldIdMunicipio'])->toBe('5347')
        ->and($params['firstLoad'])->toBe('1');
});

it('🔴 params declara certidão para TERCEIRO, como o botão da tela faz — senão o pedido é do titular logado', function () {
    // Lido no JS do formulário real em 2026-09-29 (GET autenticado, nenhum ato): sem clicar em
    // "Solicitar Certidão para outra pessoa", `nome`/`cpf` vêm TRAVADOS no titular do gov.br e o
    // `tipo_pessoa` não sai de PF. O botão faz `$('#certidao_terceiros').val(true)` — a string
    // "true". Os envios #1–#6 mandavam `''` com PJ: combinação que navegador nenhum produz, e o
    // candidato mais forte para o 500 dos envios #5/#6.
    $pj = (new TjspCivelEprocDiretaFonte)->params(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA']);
    $pf = (new TjspCivelEprocDiretaFonte)->params(['cpf' => '08403652178', 'nome' => 'Fulano de Tal']);

    expect($pj['certidao_terceiros'])->toBe('true')
        ->and($pf['certidao_terceiros'])->toBe('true')
        // O botão de submit tem `name="enviar" value="Enviar"`, e navegador manda o botão clicado.
        ->and($pj['enviar'])->toBe('Enviar')
        // Campo de texto vazio viaja vazio; campo DESABILITADO não viaja — `endereco_nao_tem`
        // desabilita `outros_dados_endereco`.
        ->and($pj['telefone'])->toBe('')
        ->and($pj)->not->toHaveKey('outros_dados_endereco')
        ->and($pf)->not->toHaveKey('outros_dados_endereco');
});

it('params do 2º grau manda instancia=2; da criminal manda modelo Criminal', function () {
    $alvo = ['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'];

    expect((new TjspCivelSegundoGrauEprocDiretaFonte)->params($alvo)['instancia'])->toBe('2')
        ->and((new TjspCriminalEprocDiretaFonte)->params($alvo)['modelo[]'])->toBe('2');
});

/**
 * 🔴 No eproc, `nome_mae_nao_tem` e `nome_pai_nao_tem` declaram "não possuir esse genitor no registro
 * civil", e o PDF imprime a frase (TJMS, pedidos 13756-13758; o formulário do TJSP é o mesmo, lido em
 * 24/11/2026). PF pede "Requisitar somente com CPF", que não declara nada sobre a pessoa.
 */
it('🔴 PF pede somente com CPF: não declara filiação nem endereço', function () {
    $params = (new TjspCivelEprocDiretaFonte)->params(['cpf' => '08403652178', 'nome' => 'Fulano de Tal']);

    expect($params)->toMatchArray(['tipo_pessoa' => '1', 'tipo_pessoa_hidden' => '1', 'cpf' => '08403652178',
        'nome' => 'Fulano de Tal', 'requisicao_somente_com_cpf_checkbox' => '1', 'certidao_terceiros' => 'true']);
    foreach (array_keys($params) as $campo) {
        expect($campo)->not->toContain('nao_tem')->not->toContain('endereco')->not->toContain('Municipio');
    }
    expect($params)->not->toHaveKey('rg')->not->toHaveKey('nome_mae')->not->toHaveKey('data_nascimento');
});

it('PF no cível basta nome e CPF; PJ continua exigindo o endereço da sede', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@exemplo.test');
    $fonte = new TjspCivelEprocDiretaFonte;

    expect($fonte->aplicavelPara(['cpf' => '08403652178', 'nome' => 'Fulano de Tal']))->toBeTrue()
        ->and($fonte->aplicavelPara(['cpf' => '08403652178', 'razao_social' => '', 'nome' => 'Fulano de Tal']))->toBeTrue()
        ->and($fonte->params(['cpf' => '08403652178', 'razao_social' => '', 'nome' => 'Fulano de Tal'])['nome'])->toBe('Fulano de Tal')
        ->and($fonte->aplicavelPara(['cpf' => '08403652178', 'nome' => '']))->toBeFalse()
        ->and($fonte->aplicavelPara(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA']))->toBeFalse();
});

/** O formulário exige nome da mãe e nascimento na criminal e na eleitoral, mesmo no modo somente CPF. */
it('🔴 criminal por CPF leva mãe e nascimento do alvo; sem eles a direta não se aplica', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@exemplo.test');
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_criminal_eproc_direta']);
    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjsp', now()->addHour()->toIso8601String());
    $fonte = new TjspCriminalEprocDiretaFonte;
    $alvo = ['cpf' => '08403652178', 'nome' => 'Fulano de Tal', 'nome_mae' => 'Maria de Tal', 'birthdate' => '1990-03-07'];

    expect($fonte->params($alvo))->toMatchArray(['requisicao_somente_com_cpf_checkbox' => '1',
        'nome_mae' => 'Maria de Tal', 'data_nascimento' => '07/03/1990'])
        ->and($fonte->params(['birthdate' => '07/03/1990'] + $alvo)['data_nascimento'])->toBe('07/03/1990')
        ->and($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->aplicavelPara(['birthdate' => ''] + $alvo))->toBeFalse()
        ->and($fonte->aplicavelPara(['nome_mae' => ''] + $alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['nome_mae' => ''] + $alvo))->toContain('mãe')->toContain('nascimento')
        ->and((new TjspCivelEprocDiretaFonte)->params($alvo))->not->toHaveKey('nome_mae')->not->toHaveKey('data_nascimento');
});

it('a criminal do eproc pede mãe e nascimento antes da compra, em PF', function () {
    expect(config('advocacia.requisitos_pf.certidao_tjsp_criminal_eproc'))->toBe(['nome', 'nome_mae', 'birthdate']);
});

it('🔴 confere o pedido que a REVENDA protocolou, com a correlação dela', function () {
    // Os pedidos #23, #27 e #29 gravaram `{"numero_pedido": "…"}` — é o que o portal público pede,
    // e é o que torna a troca de conferente possível sem tocar no que já foi vendido.
    expect((new TjspCivelEprocDiretaFonte)->paramsObter(
        ['cnpj' => '63112970000107'],
        ['numero_pedido' => '2502822'],
    ))->toBe(['numero_pedido' => '2502822', 'cnpj' => '63112970000107']);

    expect((new TjspCriminalEprocDiretaFonte)->paramsObter(
        ['cpf' => '08403652178'],
        ['numero_pedido' => '2515707'],
    ))->toBe(['numero_pedido' => '2515707', 'cpf' => '08403652178']);
});

it('lê a certidão negativa e entrega o PDF junto', function () {
    $saida = (new TjspCivelEprocDiretaFonte)->mapearObter(respostaEproc()['data'][0]);

    expect($saida['pronta'])->toBeTrue()
        ->and($saida['bloco']['status'])->toBe('Negativa')
        ->and($saida['bloco']['nada_consta'])->toBeTrue()
        ->and($saida['bloco']['certidao_codigo'])->toBe('2502822')
        ->and($saida['bloco']['comprovante_bytes_base64'])->not->toBeEmpty()
        // 🔴 O eproc não declara vigência: os 90 dias que imprime são prazo de conferência.
        ->and($saida['bloco']['data_validade'])->toBeNull();
});

it('🔴 recusa o veredito quando a INSTÂNCIA não é a pedida', function () {
    // Os dois produtos cíveis são o mesmo endpoint com outro parâmetro, e o PDF é a única prova de
    // qual voltou. Sem esta trava, o card de 2º grau exibiria uma certidão de 1º grau como sua.
    $saida = (new TjspCivelSegundoGrauEprocDiretaFonte)->mapearObter(respostaEproc()['data'][0]);

    expect($saida['bloco']['status'])->toBe('INDETERMINADO')
        ->and($saida['bloco']['nada_consta'])->toBeNull()
        ->and($saida['bloco']['mensagem'])->toContain('outra instância');
});

it('🔴 recusa o veredito quando a NATUREZA não é a pedida', function () {
    // Foi o bug do TJMG em 2026-08-28: pedido criminal, certidão cível entregue, ninguém percebeu.
    $saida = (new TjspCriminalEprocDiretaFonte)->mapearObter(respostaEproc()['data'][0]);

    expect($saida['bloco']['status'])->toBe('INDETERMINADO')
        ->and($saida['bloco']['mensagem'])->toContain('outra natureza');
});

it('aceita a criminal quando a natureza dela confere', function () {
    $saida = (new TjspCriminalEprocDiretaFonte)->mapearObter(respostaEproc([
        'registros' => 'AÇÕES CRIMINAIS',
        'certidao_codigo' => '2515707',
    ])['data'][0]);

    expect($saida['bloco']['status'])->toBe('Negativa');
});

it('aceita o 2º grau, que não nomeia natureza nenhuma', function () {
    // O documento de 2ª instância descreve as Seções em vez de nomear a natureza: `registros` vem
    // nulo por construção, e exigir a frase faria toda certidão de lá voltar INDETERMINADA.
    $saida = (new TjspCivelSegundoGrauEprocDiretaFonte)->mapearObter(respostaEproc([
        'registros' => null,
        'instancia' => 'Tribunal de Justiça (Segundo Grau)',
        'certidao_codigo' => '2488753',
    ])['data'][0]);

    expect($saida['bloco']['status'])->toBe('Negativa')
        ->and($saida['bloco']['nada_consta'])->toBeTrue();
});

it('🔴 recusa a certidão que fala de OUTRO documento', function () {
    $saida = (new TjspCivelEprocDiretaFonte)->mapearObter(respostaEproc([
        'documento_confere' => false,
        'documento_certidao' => '11222333',
    ])['data'][0]);

    expect($saida['bloco']['status'])->toBe('INDETERMINADO')
        ->and($saida['bloco']['mensagem'])->toContain('outro documento');
});

it('🔴 PDF ilegível vira INDETERMINADO, nunca uma acusação', function () {
    $saida = (new TjspCivelEprocDiretaFonte)->mapearObter(respostaEproc(['nada_consta' => null])['data'][0]);

    expect($saida['pronta'])->toBeTrue()
        ->and($saida['bloco']['status'])->toBe('INDETERMINADO')
        ->and($saida['bloco']['nada_consta'])->toBeNull();
});

it('sem PDF e sem veredito, a etapa 2 não está pronta — reconfere', function () {
    $saida = (new TjspCivelEprocDiretaFonte)->mapearObter([
        'numero_pedido' => '2502822', 'nada_consta' => null, 'comprovante_bytes_base64' => null,
    ]);

    expect($saida['pronta'])->toBeFalse()
        ->and((new TjspCivelEprocDiretaFonte)->etapa2AindaProcessando(['errors' => ['ainda não emitida']]))->toBeTrue();
});

it('🔴 o resolver troca o CONFERENTE, e nunca o protocolo', function () {
    $registry = app(FonteRegistry::class);
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'];

    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_tjsp_direta', 'certidao_tjsp_civel_2grau_direta', 'certidao_tjsp_criminal_eproc_direta',
    ]);

    foreach ([
        'certidao_tjsp' => TjspCivelEprocDiretaFonte::class,
        'certidao_tjsp_civel_2grau' => TjspCivelSegundoGrauEprocDiretaFonte::class,
        'certidao_tjsp_criminal_eproc' => TjspCriminalEprocDiretaFonte::class,
    ] as $vendidaChave => $diretaClasse) {
        $vendida = $registry->get($vendidaChave);

        expect($resolver->conferenteDaEtapa2($vendida))->toBeInstanceOf($diretaClasse)
            // 🔴 protocolar continua na vendida: é o que garante que o pedido chegue ao tribunal.
            ->and($resolver->efetiva($vendida, $alvo))->toBe($vendida);
    }
});

it('a saída de emergência é a liberação: sem ela, a revenda confere de novo', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $vendida = app(FonteRegistry::class)->get('certidao_tjsp');

    expect(app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($vendida))->toBe($vendida);
});

it('🔴 preço é do PRODUTO: a direta lê a mesma escada da vendida', function () {
    // Zero aqui daria a certidão de graça a todo plano, o de entrada inclusive.
    config()->set('consultas.fontes.certidao_tjsp_direta', 2.00);

    expect((new TjspCivelEprocDiretaFonte)->custoCreditos())->toBe(2.00);
});

it('🟢 pedido cadastrado vira certidão EM ANDAMENTO com o número do pedido, e a etapa 2 começa em minutos', function () {
    $fonte = new TjspCivelEprocDiretaFonte;
    $raw = ['data' => [['numero_pedido' => '2678909', 'tipo_certidao' => 'Comarcas e Turmas Recursais (Primeiro Grau) - Cível']]];

    $bloco = $fonte->normalizar($raw, 'sucesso')[$fonte->chave()];

    expect($bloco['status'])->toBe(\App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['certidao_codigo'])->toBe('2678909')
        ->and($bloco['mensagem'])->toContain('TJSP')
        ->and($fonte->extrairCorrelacao($raw['data'][0]))->toBe(['numero_pedido' => '2678909'])
        // Medido no envio #7 (2026-09-29): o TJSP gerou a certidão 5 s depois do protocolo. Esperar os 15
        // min antigos seria deixar o cliente olhando para um card que já podia estar pronto.
        ->and($fonte->prazoInicialMinutos())->toBe(1);
});

it('🔴 cada pedido usa um sub-endereço próprio, gravado na correlação — senão a cópia do TJSP cai na quarentena', function () {
    // Medido no envio #7: o TJSP manda 2 e-mails por pedido ("Pedido Aceito" e "Certidão gerada").
    // Na caixa fixa eles não casariam com pedido nenhum (a entrega é pela etapa 2) e virariam
    // quarentena acionável. No sub-endereço, o ingestor acha o pedido e os ignora.
    config()->set('advocacia.catchall_pedidos', true);
    $fonte = new TjspCivelEprocDiretaFonte;
    $email = $fonte->params(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'SP', 'municipio' => 'SAO PAULO'])['email'];

    expect(\App\Support\EmailPedidoCertidao::ehSubEndereco($email))->toBeTrue()
        ->and($fonte->extrairCorrelacao(['numero_pedido' => '2678909', 'email_envio' => strtoupper($email)]))
        ->toBe(['numero_pedido' => '2678909', 'email_envio' => $email]);
});

it('🔴 a conferência espera os 5 dias ÚTEIS que o TJSP declara — não desiste antes', function () {
    // Lote 801 (2026-09-29): a criminal saiu em 2 s, mas as cíveis de uma empresa com processos
    // voltaram "será atendido em até 5 (cinco) dias úteis, excluindo a data da solicitação". Com
    // 10 conferências a escada acabava em ~3,5 dias corridos e o pedido falhava com a certidão
    // ainda em produção. Pedido na terça: 5 úteis + fim de semana = até a terça seguinte, 8 corridos.
    // O intervalo anda no expediente, então a soma só faz sentido com o relógio andando junto.
    $fonte = new TjspCivelEprocDiretaFonte;
    $inicio = \Illuminate\Support\Carbon::parse('2026-09-29 10:12:00', 'UTC');
    \Illuminate\Support\Carbon::setTestNow($inicio);
    \Illuminate\Support\Carbon::setTestNow(now()->addMinutes($fonte->prazoInicialMinutos()));
    for ($t = 1; $t < $fonte->maxVerificacoes(); $t++) {
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes($fonte->intervaloVerificacaoMinutos($t)));
    }
    $minutos = $inicio->diffInMinutes(now(), true);
    \Illuminate\Support\Carbon::setTestNow();

    expect($minutos)->toBeGreaterThanOrEqual(8 * 24 * 60);

    $bloco = $fonte->normalizar(['data' => [['numero_pedido' => '2678940']]], 'sucesso')[$fonte->chave()];
    expect($bloco['mensagem'])->toContain('5 dias úteis');
});
