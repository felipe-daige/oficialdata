<?php

use App\Services\Consultas\EprocCertidoes\CertidaoEprocDocumento;
use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\Services\Consultas\Providers\EprocCertidoesProvider;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\SessaoEprocGovbr;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set([
        'cache.default' => 'array',
        'advocacia.email_solicitante' => 'pedido@example.test',
        'advocacia.tjsc_eproc' => ['fonte' => true, 'protocolo' => true],
        'consultas.providers.eproc_certidoes.pausa_ms' => 0,
        'consultas.providers.eproc_certidoes.download_tjsc' => null,
    ]);
    Http::preventStrayRequests();
    SessaoEprocGovbr::registrarViva('tjsc', now()->addHour()->toIso8601String());
    $this->fonte = new TjscCivelEprocFonte(1);
    $this->alvo = [
        'cpf' => '52998224725', 'nome' => 'Maria Exemplo',
        'nome_mae' => 'Ana Exemplo', 'nome_pai' => 'José Exemplo',
        'uf' => 'SC', 'municipio' => 'Florianópolis', 'finalidade' => 'Análise para compra de imóvel',
    ];
});

it('bloqueia o pedido na fonte e no executor com qualquer trava fechada', function (string $trava) {
    $params = $this->fonte->params($this->alvo);
    config()->set("advocacia.tjsc_eproc.{$trava}", false);
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    $this->mock(RpaClient::class)->shouldNotReceive('protocolarEproc');

    expect($this->fonte->pronta())->toBeFalse()
        ->and($this->fonte->protocoloPronto())->toBeFalse()
        ->and((new EprocCertidoesProvider)->consultar($this->fonte->slug(), $params)->status)->toBe('fatal');
})->with(['fonte', 'protocolo']);

it('barra a venda se a sessão do TJSC cair mesmo com o TJSP disponível', function () {
    SessaoEprocGovbr::registrarViva('tjsp', now()->addHour()->toIso8601String());
    SessaoEprocGovbr::registrarCaida('tjsc');
    expect($this->fonte->motivoVendaBloqueada($this->alvo))->not->toBeNull()
        ->and($this->fonte->aplicavelPara($this->alvo))->toBeFalse()
        ->and($this->fonte->provider())->toBe('eproc_certidoes');
});

it('barra antes da venda quando falta um dado obrigatório', function (string $campo) {
    $alvo = $this->alvo;
    unset($alvo[$campo]);
    expect($this->fonte->motivoVendaBloqueada($alvo))->not->toBeNull()
        ->and(fn () => $this->fonte->params($alvo))->toThrow(InvalidArgumentException::class);
})->with(['nome_mae', 'nome_pai', 'finalidade', 'municipio']);

it('pede cível para terceiros em cada grau e só declara desconhecimento dos dados ausentes', function (int $grau) {
    $fonte = new TjscCivelEprocFonte($grau);
    $pf = $fonte->params($this->alvo);
    expect($pf)->toMatchArray([
        'instancia[]' => (string) $grau, 'modelo[]' => '1', 'certidao_terceiros' => 'true',
        'tipo_pessoa' => '1', 'tipo_pessoa_hidden' => '1', 'cpf' => $this->alvo['cpf'],
        'nome_mae' => 'Ana Exemplo', 'nome_pai' => 'José Exemplo', 'finalidade' => $this->alvo['finalidade'],
        'declaracaoVeracidadeDados' => 'on', 'declaracaoLGPD' => 'on',
    ])->not->toHaveKeys(['nome_pai_nao_tem', 'nome_mae_nao_tem', 'cnpj', 'instancia', 'rg']);

    $informados = ['rg' => '12345', 'orgao_expedidor' => 'SSP', 'estado_civil' => 'Solteiro',
        'nacionalidade' => 'Brasileira', 'outros_dados_endereco' => 'Rua A, 1', 'data_nascimento' => '19/04/1994'];
    $completos = $fonte->params($this->alvo + $informados);
    expect($completos)->toMatchArray($informados);
    foreach (['rg', 'data_nascimento', 'estado_civil', 'nacionalidade', 'endereco'] as $campo) {
        expect($pf[$campo.'_nao_tem'])->toBe('1')->and($completos)->not->toHaveKey($campo.'_nao_tem');
    }

    $empresa = ['cnpj' => '11222333000181', 'razao_social' => 'Empresa Exemplo',
        'uf' => 'PR', 'municipio' => 'Curitiba', 'finalidade' => 'Análise da empresa'];
    expect($fonte->aplicavelPara($empresa))->toBeFalse();
    $pj = $fonte->params($empresa + ['outros_dados_endereco' => 'Rua B, 200']);
    expect($pj)->toMatchArray([
        'instancia[]' => (string) $grau, 'modelo[]' => '1', 'certidao_terceiros' => 'true',
        'tipo_pessoa' => '2', 'tipo_pessoa_hidden' => '2', 'cnpj' => '11222333',
        'nome' => 'Empresa Exemplo', 'estado_endereco' => 'PARANÁ',
        'municipio_endereco' => 'Curitiba', 'outros_dados_endereco' => 'Rua B, 200',
    ])->not->toHaveKeys(['cpf', 'nome_pai', 'nome_mae', 'endereco_nao_tem']);
})->with([1, 2]);

it('recusa dados incompletos sem declarar desconhecimento de algo informado', function () {
    foreach (['rg' => '12345', 'orgao_expedidor' => 'SSP', 'nascimento' => '31/02/2000', 'nome_pai' => 'Não consta'] as $campo => $valor) {
        expect($this->fonte->motivoVendaBloqueada([$campo => $valor] + $this->alvo))->not->toBeNull();
    }
});

it('resposta ambígua do robô encerra a tentativa sem novo envio', function (string $falha) {
    $mock = $this->mock(RpaClient::class)->shouldReceive('protocolarEproc')->once()->with('tjsc', Mockery::type('array'));
    if ($falha === 'excecao') {
        $mock->andThrow(new RuntimeException('timeout'));
    } else {
        $mock->andReturn(['estado' => 'SUCESSO', 'respostaOrigem' => ['status' => 200], 'amostraResposta' => 'Pedido recebido']);
    }
    $r = (new EprocCertidoesProvider)->consultar($this->fonte->slug(), $this->fonte->params($this->alvo));
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
})->with(['excecao', 'html']);

it('reconhece a página real de sucesso, com aspas sobrando no logotipo', function () {
    $pagina = <<<'HTML'
    <!DOCTYPE html>
    <!--[if IE 9]>
    <html lang="pt-br" class="ie9 no-js"> <![endif]-->
    <!--[if !IE]><!-->
    <html lang="pt-br">
    <!--<![endif]-->
    <head><style>p { margin: 0 }</style><script>if (1 < 2) { var x = "'"; }</script></head><body>
    <img src="https://tribunal.exemplo/logo.png"" class="logo-default" alt="logo">
    <p>O seu pedido foi cadastrado com sucesso. Para emissão da(s) certidão(ões), serão encaminhadas instruções no e-mail informado, ou anote o(s) número(s) do seu pedido.</p>
    <p><strong>Número do Pedido</strong>: 1234567 <br>
    <strong>Tipo de Certidão</strong>: Comarcas e Turmas Recursais (Primeiro Grau) - Cível <br>
    <strong>CPF Consultado</strong>: 00000000000</p></body></html>
    HTML;
    $this->mock(RpaClient::class)->shouldReceive('protocolarEproc')->once()
        ->andReturn(['estado' => 'SUCESSO', 'respostaOrigem' => ['status' => 200, 'location' => null], 'amostraResposta' => $pagina]);
    $r = (new EprocCertidoesProvider)->consultar($this->fonte->slug(), $this->fonte->params($this->alvo));

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0])->toMatchArray([
        'numero_pedido' => '1234567', 'tipo_certidao' => 'Comarcas e Turmas Recursais (Primeiro Grau) - Cível',
    ]);
});

it('preserva o protocolo e só consulta o download configurado, sem novo pedido', function () {
    $this->mock(RpaClient::class)->shouldReceive('protocolarEproc')->once()
        ->andReturn(['estado' => 'SUCESSO', 'respostaOrigem' => ['status' => 200],
            'amostraResposta' => 'O seu pedido foi cadastrado com sucesso. Número do Pedido: 12345']);
    $portal = new EprocCertidoesProvider;
    $resp = $portal->consultar($this->fonte->slug(), $this->fonte->params($this->alvo));
    $correlacao = $this->fonte->extrairCorrelacao($resp->raw['data'][0]);
    expect($correlacao)->toMatchArray(['numero_pedido' => '12345', 'nome_pedido' => 'Maria Exemplo']);

    $params = $this->fonte->paramsObter($this->alvo, $correlacao);
    $slug = $this->fonte->slugObter([]);
    $pendente = $portal->consultar($slug, $params);
    expect($this->fonte->etapa2AindaProcessando($pendente->raw))->toBeTrue();
    Http::assertNothingSent();

    config()->set('consultas.providers.eproc_certidoes.download_tjsc', ['formulario' => '/tela-falsa', 'pdf' => '/pdf-falso']);
    Http::fake(['*/tela-falsa' => Http::response('formulário'), '*/pdf-falso?*' => Http::response('em análise')]);
    expect($portal->consultar($slug, $params)->status)->toBe('erro_participante');
    Http::assertSentCount(2);
});

it('só permite veredito com PDF do nome, documento, natureza e grau pedidos', function () {
    $dados = [
        'nome_pedido' => 'Maria Exemplo', 'nome_certidao' => 'MARIA EXEMPLO',
        'documento_consultado' => $this->alvo['cpf'], 'documento_certidao' => $this->alvo['cpf'],
        'documento_confere' => true, 'registros' => 'AÇÕES CÍVEIS EM GERAL',
        'instancia' => 'Primeiro Grau', 'nada_consta' => true,
    ];
    expect($this->fonte->mapearObter($dados)['pronta'])->toBeFalse();
    $dados['comprovante_bytes_base64'] = base64_encode('%PDF-1.4 simulado');
    expect($this->fonte->mapearObter($dados)['bloco']['status'])->toBe('Negativa');
    foreach (['nome_certidao' => 'Outra Pessoa', 'instancia' => 'Segundo Grau',
        'registros' => 'CRIMINAL', 'documento_certidao' => '11144477735', 'nada_consta' => null] as $campo => $valor) {
        $resultado = $this->fonte->mapearObter([$campo => $valor] + $dados);
        expect($resultado['bloco']['status'])->toBe('INDETERMINADO')
            ->and($resultado['bloco']['nada_consta'])->toBeNull()
            ->and($resultado['bloco']['comprovante_bytes_base64'])->toBeNull();
    }
});

it('conta cinco dias úteis depois do protocolo sem alterar o teto do cartório', function () {
    $inicio = CarbonImmutable::parse('2026-12-04 11:00', 'America/Sao_Paulo');
    $limite = $this->fonte->limiteConferenciaEm($inicio);
    expect($limite->setTimezone('America/Sao_Paulo')->toDateString())->toBe('2026-12-11')
        ->and($limite->diffInHours($inicio, true))->toBeGreaterThan(72)
        ->and(config('relatorios.imovel.escritura.timeout_documento_horas'))->toBe(72);
});

/** Texto da certidão 8170746 (empresa da casa, 01/01/2027), transcrito da imagem. Linhas coladas como no extrator. */
function textoCertidaoTjsc(string $veredito = 'NÃO CONSTAM'): string
{
    return 'Pedido: 8170746FOLHA: 1 / 1CERTIDÃO CíVEL Nº: 8170746Tribunal de Justiça (Segundo Grau)'
        .'Certifica-se que, em consulta aos registros dos sistemas de informação do Tribunal de Justiça de Santa'
        .'Catarina (Segundo Grau de Jurisdição), utilizando os dados fornecidos pelo(a) solicitante, '.$veredito
        .'processos CÍVEIS em tramitação, nesta instância, em relação a:NOME: F. D. D. SERVICOS LTDA'
        .'Raiz do CNPJ: 63.112.970País endereço da sede : BRASILEndereço da sede : Avenida Marcelino Pires, 6385'
        .'Certidão emitida às 00:15 de 01/01/2027.a) A pesquisa analisa o registro eletrônico de processos cíveis em geral, '
        .'distribuídos no Tribunal de Justiça de Santa Catarina, sem englobar os que tramitam no Primeiro Grau de Jurisdição.'
        .'c) A certidão será negativa quando não for possível a individualização dos processos por insuficiência de dados.'
        .'A confirmação de autenticidade desta certidão estará disponível pelo prazo de 90 dias, contados da emissão.';
}

/** PDF com fonte mapeada: sem ToUnicode o extrator troca acento por "?". */
function lerCertidaoTjsc(string $texto): CertidaoEprocDocumento
{
    $chars = array_values(array_unique(mb_str_split($texto)));
    $mapa = $hex = '';
    foreach ($chars as $i => $c) {
        $mapa .= sprintf("<%02X> <%04X>\n", $i + 1, mb_ord($c));
    }
    foreach (mb_str_split($texto) as $c) {
        $hex .= sprintf('%02X', array_search($c, $chars, true) + 1);
    }

    return CertidaoEprocDocumento::de("%PDF-1.4\n1 0 obj\n<< /Resources << /Font << /F1 2 0 R >> >> >>\nendobj\n"
        ."2 0 obj\n<< /Type /Font /Subtype /TrueType /ToUnicode 3 0 R >>\nendobj\n"
        ."3 0 obj\nstream\n".count($chars)." beginbfchar\n{$mapa}endbfchar\nendstream\nendobj\n"
        ."4 0 obj\nstream\nBT /F1 12 Tf <{$hex}> Tj ET\nendstream\nendobj\n%%EOF");
}

it('lê a negativa real de segundo grau e só a aceita no grau pedido', function () {
    $doc = lerCertidaoTjsc(textoCertidaoTjsc());
    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->registros())->toBe('CÍVEIS')
        ->and($doc->numeroCertidao())->toBe('8170746')
        ->and($doc->nome())->toBe('F. D. D. SERVICOS LTDA')
        ->and($doc->documento())->toBe('63112970')
        ->and($doc->emissao())->toBe('01/01/2027')
        ->and($doc->ehSegundoGrau())->toBeTrue()
        ->and($doc->conferenciaDias())->toBe(90);

    $dados = [
        'nome_pedido' => 'F. D. D. Servicos Ltda', 'nome_certidao' => $doc->nome(), 'documento_consultado' => '63112970',
        'documento_certidao' => $doc->documento(), 'documento_confere' => $doc->confereCom('63112970'),
        'registros' => $doc->registros(), 'instancia' => $doc->instancia(), 'nada_consta' => $doc->nadaConsta(),
        'comprovante_bytes_base64' => base64_encode('%PDF-1.4 simulado'),
    ];
    expect((new TjscCivelEprocFonte(2))->mapearObter($dados)['bloco']['status'])->toBe('Negativa')
        ->and((new TjscCivelEprocFonte(1))->mapearObter($dados)['bloco']['status'])->toBe('INDETERMINADO');
});

it('não toma por negativa uma certidão do TJSC com outra frase', function () {
    expect(lerCertidaoTjsc(textoCertidaoTjsc('CONSTAM'))->nadaConsta())->toBeFalse()
        ->and(lerCertidaoTjsc(textoCertidaoTjsc('seguem os'))->nadaConsta())->toBeNull();
});
