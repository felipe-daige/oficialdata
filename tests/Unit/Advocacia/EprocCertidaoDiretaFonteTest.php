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
        ->and($fonte->aplicavelPara(['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA']))->toBeTrue();
});

it('params monta o POST do 1º grau cível PJ: modelo Cível, sem instância, com aceite dos termos', function () {
    $params = (new TjspCivelEprocDiretaFonte)->params([
        'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA',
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
        // 🔴 Lidos no HTML real (envio #6, 2026-09-23): 3 campos hidden sem valor default —
        // `certidao_terceiros`, `oldIdMunicipio`, `firstLoad`. Propósito exato desconhecido (não
        // são exigidos por nenhum erro de validação visto até aqui), mas um navegador real SEMPRE
        // os manda (vazios); mandamos também, por fidelidade, em vez de omitir a chave inteira.
        ->and($params['certidao_terceiros'])->toBe('')
        ->and($params['oldIdMunicipio'])->toBe('')
        ->and($params['firstLoad'])->toBe('');
});

it('params do 2º grau manda instancia=2; da criminal manda modelo Criminal', function () {
    $alvo = ['cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'];

    expect((new TjspCivelSegundoGrauEprocDiretaFonte)->params($alvo)['instancia'])->toBe('2')
        ->and((new TjspCriminalEprocDiretaFonte)->params($alvo)['modelo[]'])->toBe('2');
});

it('params de PF declara "não tem" pros campos que o alvo não traz, nunca inventa dado', function () {
    $params = (new TjspCivelEprocDiretaFonte)->params(['cpf' => '08403652178', 'nome' => 'Felipe Devecchi Daige']);

    expect($params['tipo_pessoa'])->toBe('1')
        ->and($params['cpf'])->toBe('08403652178')
        ->and($params['rg_nao_tem'])->toBe('1')
        ->and($params['nome_mae_nao_tem'])->toBe('1')
        ->and($params['nome_pai_nao_tem'])->toBe('1')
        ->and($params['data_nascimento_nao_tem'])->toBe('1')
        ->and($params['estado_civil_nao_tem'])->toBe('1')
        ->and($params['nacionalidade_nao_tem'])->toBe('1')
        ->and($params['endereco_nao_tem'])->toBe('1')
        ->and($params)->not->toHaveKey('rg');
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
