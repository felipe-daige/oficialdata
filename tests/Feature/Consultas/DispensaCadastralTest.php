<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Carbon;

/**
 * 🔴 A CONSULTA CADASTRAL GRÁTIS SÓ DEVE RODAR ONDE ALGUÉM A LÊ — OU ONDE ELA É O PRODUTO.
 *
 * `CatalogoFontesAvulsas::fontesExecutaveisPara()` injeta a fonte `cadastro` (minhareceita, R$ 0)
 * em todo alvo PJ. Medido em 2026-11-06 sobre 306 fontes PJ: 130 não leem NADA do cadastro, e em
 * 90 dias 185 dos 266 lotes que o rodaram não precisavam de nenhum campo dele.
 *
 * Na TELA a chamada ainda rende o card de situação cadastral, que é produto — então ela continua,
 * menos onde o alvo não é o assunto da consulta (telefone, placa, e-mail, nome, matrícula), em que
 * o card descreve OUTRA pessoa ou outra coisa: foi o lote #1081, que mostrou situação cadastral,
 * QSA e regime do CNPJ do escritório na linha do CPF da titular de um telefone, e foram os lotes
 * #971/#1060, em que o card falava do escritório ao lado da matrícula de um imóvel de terceiro.
 *
 * Na API não existe card: ou a chamada alimenta a fonte pedida, ou é só latência numa fonte que o
 * integrador não pediu.
 */
function catalogoFontes(): CatalogoFontesAvulsas
{
    return app(CatalogoFontesAvulsas::class);
}

function cadastralRoda(array $chaves, string $tipoPessoa = 'PJ', bool $modoApi = false): bool
{
    return in_array('cadastro', catalogoFontes()->fontesExecutaveisPara($chaves, $tipoPessoa, $modoApi), true);
}

// ── O que não pode mudar ──────────────────────────────────────────────────────

it('preserva a dispensa da CND Estadual, cuja UF vem do seletor multi-UF obrigatório', function () {
    expect(cadastralRoda(['cnd_estadual']))->toBeFalse()
        ->and(cadastralRoda(['cnd_estadual_propria']))->toBeFalse()
        ->and(cadastralRoda(['cnd_estadual'], 'PJ', modoApi: true))->toBeFalse();
});

it('mantém o cadastral na tela para a fonte comum, porque ali ele é o card de situação', function (string $chave) {
    expect(cadastralRoda([$chave]))->toBeTrue();
})->with(['cndt', 'cnd_federal', 'crf_fgts', 'ceis', 'tjgo_projudi_processos', 'car_imovel']);

it('nunca dispensa quando o usuário marcou a própria consulta cadastral', function () {
    expect(cadastralRoda(['cadastro']))->toBeTrue()
        ->and(cadastralRoda(['cadastro', 'titular_telefone']))->toBeTrue()
        ->and(cadastralRoda(['cadastro'], 'PJ', modoApi: true))->toBeTrue();
});

it('nunca injeta cadastral em alvo PF, com ou sem dispensa', function () {
    expect(cadastralRoda(['cndt'], 'PF'))->toBeFalse()
        ->and(cadastralRoda(['titular_telefone'], 'PF'))->toBeFalse();
});

it('mantém o cadastral quando a seleção tem quem lê o município, o endereço ou a abertura', function (string $chave) {
    expect(cadastralRoda([$chave]))->toBeTrue()
        ->and(cadastralRoda([$chave], 'PJ', modoApi: true))->toBeTrue();
})->with(['certidao_tjmg_civel', 'cnd_municipal', 'ceat_trt', 'bcb_valores_receber', 'certidao_tjrs_civel']);

// ── O que passa a mudar ───────────────────────────────────────────────────────

it('dispensa na tela onde o alvo NÃO é o assunto da consulta', function (string $chave) {
    expect(cadastralRoda([$chave]))->toBeFalse();
})->with([
    'titular_telefone', 'titular_email', 'confirmacao_veicular', 'busca_cpf_por_nome',
    // 🔴 2026-11-06, decisão do Felipe: nas duas de registro de imóveis o alvo é VEÍCULO. A
    // consulta é endereçada pela matrícula e o assunto é o imóvel — o card descrevia o escritório
    // do usuário ao lado da matrícula de um terceiro (lotes #971 e #1060). A API já dispensava
    // desde 2026-10-16; isto alinha a tela.
    'registradores_matricula', 'registradores_certidao',
    // 07/12/2026 (Felipe): o AVCB do imóvel é endereçado pelo endereço DIGITADO; o assunto é o
    // imóvel e o card cadastral descrevia a empresa do usuário (lote 1310).
    'avcb_imovel',
]);

it('volta a rodar quando o alvo-veículo vem acompanhado de uma fonte do próprio alvo', function () {
    // A dispensa é da SELEÇÃO, não da fonte: pedir a matrícula E a CNDT do alvo é perguntar sobre o
    // alvo também, e aí o card volta a ter assunto.
    expect(cadastralRoda(['titular_telefone', 'cndt']))->toBeTrue()
        ->and(cadastralRoda(['registradores_matricula', 'cndt']))->toBeTrue()
        ->and(cadastralRoda(['avcb_imovel', 'cndt']))->toBeTrue();
});

it('dispensa na API toda fonte que não lê nada do cadastro', function (string $chave) {
    expect(cadastralRoda([$chave], 'PJ', modoApi: true))->toBeFalse();
})->with(['cndt', 'car_imovel', 'car_demonstrativo', 'tjgo_projudi_processos', 'participacao_societaria']);

it('dispensa na API quem depende só de UF, porque a spec exige o parâmetro na requisição', function () {
    // Na TELA a UF é opcional e o cadastral a completa — ali ele continua.
    expect(cadastralRoda(['pesquisa_previa_bens'], 'PJ', modoApi: true))->toBeFalse()
        ->and(cadastralRoda(['pesquisa_previa_bens']))->toBeTrue()
        ->and(cadastralRoda(['sintegra'], 'PJ', modoApi: true))->toBeFalse()
        ->and(cadastralRoda(['sintegra']))->toBeTrue();
});

it('não promete no strip do SSE uma etapa cadastral que ninguém vai rodar', function () {
    // ⚠️ A sonda NÃO pode ser `titular_telefone`: ela mesma mora no grupo de etapa `cadastrais`
    // (`consultas.fonte_etapa`), então ali o passo é dela, não da consulta cadastral injetada —
    // medido ao escrever este teste. `confirmacao_veicular` é do grupo `patrimonio` e isola a
    // pergunta.
    $comCadastral = collect(catalogoFontes()->etapasDe(['cndt'], 'PJ'))->pluck('chave');
    $semCadastral = collect(catalogoFontes()->etapasDe(['confirmacao_veicular'], 'PJ'))->pluck('chave');
    expect($comCadastral)->toContain('cadastrais')
        ->and($semCadastral)->toContain('patrimonio')
        ->and($semCadastral)->not->toContain('cadastrais');
});

it('o atributo cadastral sai da união quando a fonte dispensa', function () {
    expect(catalogoFontes()->atributosDe(['cndt'], 'PJ'))->toContain('situacao_cadastral')
        ->and(catalogoFontes()->atributosDe(['titular_telefone'], 'PJ'))->not->toContain('situacao_cadastral');
});

// ── A guarda: a lista é MEDIDA, não opinada ───────────────────────────────────

it('🔴 dados_receita.tambem_leem cobre exatamente quem depende de razão social ou UF', function () {
    // Mesmo método do `DadosDaReceitaCoberturaTest`: tira o grupo de campos do alvo e pergunta
    // `aplicavelPara()`. Fonte nova que passe a depender e não seja declarada quebra aqui — senão
    // a dispensa silenciosamente tira o insumo dela e a consulta sai `nao_aplicavel` depois de o
    // cliente esperar o lote, que foi o desfecho dos lotes #653/#658.
    Carbon::setTestNow(Carbon::parse('2026-11-06 14:00:00', 'America/Sao_Paulo'));
    // O TJMS (portal eproc) recusa com a sessão gov.br caída, e o `app-test` não tem sessão.
    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjms', '2099-01-01T00:00:00-03:00');
    // As capacidades PJ do TJTO vêm de env e nascem desligadas no `phpunit.xml`; medir exige ligá-las,
    // senão as certidões declaradas ficam fora da medição e o teste acusa a lista.
    foreach ([1, 2] as $grau) {
        foreach ((array) config("consultas.providers.tjto_certidoes.capacidades.{$grau}") as $tipo => $_) {
            config()->set("consultas.providers.tjto_certidoes.capacidades.{$grau}.{$tipo}.PJ", true);
        }
    }

    $pracas = [['SP', 'SAO PAULO', '3550308'], ['MG', 'BELO HORIZONTE', '3106200'],
        ['RJ', 'RIO DE JANEIRO', '3304557'], ['RS', 'PORTO ALEGRE', '4314902'],
        ['BA', 'SALVADOR', '2927408'], ['SC', 'FLORIANOPOLIS', '4205407'],
        ['GO', 'GOIANIA', '5208707'],
        // TO: as certidões do TJTO só se aplicam lá, e sem esta praça nunca eram medidas.
        ['TO', 'PALMAS', '1721000']];

    $alvoCheio = fn (string $uf, string $municipio, string $codigo) => [
        'tipo_pessoa' => 'PJ', 'documento' => '50069090000145', 'cnpj' => '50069090000145',
        'cpf_solicitante' => '11144477735', 'nome_solicitante' => 'FULANO DE TAL',
        'email_solicitante' => 'fulano@exemplo.com', 'telefone_solicitante' => '11999999999',
        'uf' => $uf, 'municipio' => $municipio, 'codigo_municipal' => $codigo, 'comarca' => '',
        'razao_social' => 'EMPRESA EXEMPLO LTDA', 'nome' => 'EMPRESA EXEMPLO LTDA',
        'data_inicio_atividade' => '2010-01-01', 'data_abertura_empresa' => '2010-01-01',
        'natureza_juridica' => '206-2 Sociedade Empresária Limitada', 'matriz_filial' => 'matriz',
        'logradouro' => 'AVENIDA PAULISTA', 'numero_endereco' => '1000',
        'cep' => '01310100', 'bairro' => 'BELA VISTA',
    ];

    $grupos = [
        'municipio' => ['municipio', 'codigo_municipal'],
        'endereco' => ['logradouro', 'numero_endereco', 'cep', 'bairro'],
        'abertura' => ['data_inicio_atividade', 'data_abertura_empresa'],
        'razao_social' => ['razao_social', 'nome'],
        'uf' => ['uf'],
    ];

    $medido = [];
    foreach (app(FonteRegistry::class)->todas() as $fonte) {
        if ($fonte->chave() === 'cadastro' || $fonte->provider() === 'derivado'
            || ! in_array('PJ', $fonte->aceitaPessoa(), true)) {
            continue;
        }

        $base = null;
        foreach ($pracas as [$uf, $mun, $cod]) {
            $tentativa = $alvoCheio($uf, $mun, $cod);
            try {
                if ($fonte->aplicavelPara($tentativa)) {
                    $base = $tentativa;
                    break;
                }
            } catch (\Throwable) {
            }
        }
        if ($base === null) {
            continue; // não aplicável em praça nenhuma: nada a medir
        }

        $depende = [];
        foreach ($grupos as $grupo => $campos) {
            $sem = $base;
            foreach ($campos as $campo) {
                unset($sem[$campo]);
            }
            try {
                if (! $fonte->aplicavelPara($sem)) {
                    $depende[] = $grupo;
                }
            } catch (\Throwable) {
                $depende[] = $grupo;
            }
        }

        // Quem depende de município/endereço/abertura é do SELO (`fontes`) e não se repete aqui.
        $extra = array_values(array_intersect($depende, ['razao_social', 'uf']));
        if ($extra === [] || array_intersect($depende, ['municipio', 'endereco', 'abertura']) !== []) {
            continue;
        }
        // Já declarada no selo: a praça medida pode não exigir o município (a CEAT direta só
        // mede SP, onde o município escolhe o TRT, com o egresso de pé), mas o selo já segura a
        // cadastral para ela.
        if (array_key_exists($fonte->chave(), (array) config('dados_receita.fontes', []))) {
            continue;
        }
        $medido[$fonte->chave()] = $extra;
    }

    ksort($medido);
    $declarado = (array) config('dados_receita.tambem_leem', []);
    ksort($declarado);

    expect($declarado)->toBe($medido);
});
