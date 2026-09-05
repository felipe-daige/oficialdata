<?php

use App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;
use App\Support\Telegram\RespostaSkynet;

/**
 * Confirmação de proprietário pela placa — o passo que fecha a `historico_veicular`.
 *
 * A fixture é a resposta REAL medida em 2026-08-27; medir de novo custa consulta do plano do bot,
 * então o parser muda contra o arquivo, nunca contra o chat.
 */
function respostaPlaca(): string
{
    return file_get_contents(base_path('tests/Fixtures/Skynet/placa.txt'));
}

function blocoConfirmacao(?string $texto = null): array
{
    $estruturado = RespostaSkynet::placa($texto ?? respostaPlaca());

    return (new ConfirmacaoVeicularFonte)->normalizar(['estruturado' => $estruturado])['confirmacao_veicular'];
}

it('lê a ficha de placa campo a campo', function () {
    $e = RespostaSkynet::placa(respostaPlaca());

    expect($e['placa'])->toBe('OOU3291')
        ->and($e['situacao'])->toBe('EM_CIRCULACAO')
        ->and($e['chassi'])->toBe('WDDWF4AW8GR102466')
        ->and($e['renavam'])->toBe('01072649702')
        ->and($e['marca_modelo'])->toBe('I/M.BENZ C180')
        ->and($e['municipio'])->toBe('DOURADOS')
        ->and($e['uf'])->toBe('MS')
        ->and($e['emissao_ultimo_crv'])->toBe('21/02/2024')
        ->and($e['atualizado_em'])->toBe('26/08/2026');
});

// 🔴 `escalares()` deixa a PRIMEIRA ocorrência vencer, então `NOME`/`CPF/CNPJ` devolveriam sempre o
// proprietário e o possuidor sumiria calado. Em alienação fiduciária e leasing os dois DIVERGEM, e
// é essa divergência que decide se há o que penhorar.
it('separa proprietário de possuidor, que são blocos distintos', function () {
    $e = RespostaSkynet::placa(respostaPlaca());

    expect($e['proprietario'])->toBe([
        'documento' => '08502818813',
        'nome' => 'HELENA MIEKO UKA RENNO FERREIRA',
    ])->and($e['possuidor']['documento'])->toBe('08502818813');
});

// O rodapé do bot traz o nome da NOSSA conta na ponte. Gravá-lo poria o operador dentro do
// resultado que o cliente compra.
it('descarta o rodapé USUÁRIO e não o confunde com o possuidor', function () {
    $e = RespostaSkynet::placa(respostaPlaca());

    expect($e['possuidor']['nome'])->toBe('HELENA MIEKO UKA RENNO FERREIRA')
        ->and(json_encode($e))->not->toContain('Felipe');
});

// `SEM RESTRICAO` é preenchedor de slot, não uma restrição — e não é o sentinela `SEM INFORMAÇÃO`,
// então `limpar()` não o derruba sozinho.
it('joga fora os slots vazios de restrição', function () {
    expect(RespostaSkynet::placa(respostaPlaca())['restricoes'])->toBe(['PRINCIPAL_CONDUTOR']);
});

// Sem este portão, aviso de limite de plano e sessão recusada viravam `nao_encontrado`: cobrado,
// não estornável e gravado no acervo como "nada consta" sobre um veículo nunca consultado.
it('não reconhece aviso do bot como ficha de placa', function () {
    expect(RespostaSkynet::reconhecida('/placa', respostaPlaca()))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/placa', 'Seu plano acabou. Renove para continuar.'))->toBeFalse();
});

it('o provider estrutura e classifica o /placa', function () {
    $provider = new ReflectionClass(SkynetProvider::class);

    $estruturar = $provider->getMethod('estruturar');
    $estruturar->setAccessible(true);
    $classificar = $provider->getMethod('classificar');
    $classificar->setAccessible(true);

    $instancia = app(SkynetProvider::class);
    $estruturado = $estruturar->invoke($instancia, '/placa', respostaPlaca());

    expect($estruturado['placa'])->toBe('OOU3291')
        ->and($classificar->invoke($instancia, '/placa', $estruturado))->toBe('sucesso')
        // Veículo sem bloco de pessoa continua sendo veículo achado: exigir o proprietário aqui
        // gravaria `nao_encontrado` — resposta FINAL — sobre um registro que a origem localizou.
        ->and($classificar->invoke($instancia, '/placa', ['placa' => 'ABC1D23']))->toBe('sucesso')
        ->and($classificar->invoke($instancia, '/placa', []))->toBe('nao_encontrado');
});

it('parte da placa, não do documento do alvo', function () {
    $fonte = new ConfirmacaoVeicularFonte;

    expect($fonte->aplicavelPara(['placa' => 'OOU-3291']))->toBeTrue()
        // O canvas manda o bem inteiro, cujo identificador É a placa.
        ->and($fonte->aplicavelPara(['identificador' => 'OOU3291']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '01073199185']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        // Recusar aqui é de graça; recusar depois custa uma consulta do plano do bot.
        ->and($fonte->aplicavelPara(['placa' => 'AB1234']))->toBeFalse()
        ->and($fonte->params(['placa' => 'oou-3291']))->toBe(['argumento' => 'OOU3291']);
});

// Repetir a mesma pessoa em "proprietário" e "possuidor" é ruído: o par só informa quando diverge.
it('cala o possuidor quando ele é o próprio proprietário', function () {
    $bloco = blocoConfirmacao();

    expect($bloco['proprietario_nome'])->toBe('HELENA MIEKO UKA RENNO FERREIRA')
        ->and($bloco['possuidor_nome'])->toBeNull()
        ->and($bloco['possuidor_documento'])->toBeNull();
});

it('a mensagem do card diz de quem é e trata a data do CRV como teto', function () {
    $mensagem = blocoConfirmacao()['mensagem'];

    expect($mensagem)->toContain('HELENA MIEKO UKA RENNO FERREIRA')
        ->and($mensagem)->toContain('21/02/2024')
        ->and($mensagem)->toContain('no máximo')
        // 🔴 A frase NÃO pode afirmar data de venda: o CRV também é reemitido em segunda via e
        // mudança de município. Prometer transferência datada aqui é afirmar o que a fonte não diz.
        ->and($mensagem)->toContain('não prova de transferência');
});

// 🔴 O enum do bot vazava inteiro para a tela: card, ficha do bem, dossiê e o detalhe de
// `/app/consultas` imprimiam `PRINCIPAL_CONDUTOR` e `EM_CIRCULACAO` com underline no meio. Traduzir
// na fonte é o que impede as quatro telas de divergirem — o parser segue fiel ao bot.
it('entrega situação e restrição em texto, não no enum cru do bot', function () {
    $bloco = blocoConfirmacao();

    expect($bloco['situacao'])->toBe('Em circulação')
        ->and($bloco['restricoes'])->toBe(['Principal condutor'])
        // O parser continua medindo o que a origem escreveu — quem traduz é a fonte.
        ->and(RespostaSkynet::placa(respostaPlaca())['situacao'])->toBe('EM_CIRCULACAO');
});

// Termo fora do dicionário não some: perde o acento, nunca o sentido. E o que não tem underline
// nenhum passa intocado — reescrever `I/M.BENZ C180` seria estragar dado que já lia bem.
it('traduz o termo desconhecido pelo caminho genérico e não mexe no que já lia bem', function () {
    $texto = str_replace(
        ['• SITUAÇÃO: EM_CIRCULACAO', '• RESTRIÇÃO 1: PRINCIPAL_CONDUTOR'],
        ['• SITUAÇÃO: PENDENCIA_DE_INSPECAO', '• RESTRIÇÃO 1: ALIENACAO_FIDUCIARIA'],
        respostaPlaca(),
    );

    $bloco = blocoConfirmacao($texto);

    expect($bloco['situacao'])->toBe('Pendencia de inspecao')
        ->and($bloco['restricoes'])->toBe(['Alienação fiduciária'])
        ->and($bloco['marca_modelo'])->toBe('I/M.BENZ C180');
});

// 🔴 O caso REAL que a tela mostrou: a base devolve o nome do arquivo de origem colado no termo.
// `FILE_VEICULOS` é encanamento do bot, não parte da restrição — imprimi-lo poria um pedaço da
// tubulação da origem dentro de uma ficha jurídica.
it('corta o sufixo do arquivo de origem e preserva a restrição inteira', function () {
    expect(App\Support\Veiculo::termo('ALIENACAO_FIDUCIARIA_FILE_VEICULOS'))->toBe('Alienação fiduciária')
        ->and(App\Support\Veiculo::termo('EM_CIRCULACAO'))->toBe('Em circulação')
        // Prefixo mais longo vence — termo curto não sequestra a leitura do específico.
        ->and(App\Support\Veiculo::termo('RESERVA_DE_DOMINIO'))->toBe('Reserva de domínio')
        ->and(App\Support\Veiculo::termo('GASOLINA'))->toBe('GASOLINA');
});

// ⚠️ Traduzir na ingestão não bastava: todo veículo consultado antes do dicionário já está no banco
// com o enum cru, e o jsonb não se reescreve — é o registro do que a origem respondeu.
it('deixa legível o que já está gravado, sem tocar no jsonb', function () {
    $gravado = [
        'situacao_veiculo' => 'EM_CIRCULACAO',
        'restricoes' => ['ALIENACAO_FIDUCIARIA_FILE_VEICULOS', 'PRINCIPAL_CONDUTOR'],
        'proprietario_nome' => 'HELENA MIEKO UKA RENNO FERREIRA',
        'marca_modelo' => 'I/M.BENZ C180',
    ];

    expect(App\Support\Veiculo::detalhesLegiveis($gravado))->toBe([
        'situacao_veiculo' => 'Em circulação',
        'restricoes' => ['Alienação fiduciária', 'Principal condutor'],
        // Nome e modelo são texto da origem: reescrevê-los estragaria dado que já lia bem.
        'proprietario_nome' => 'HELENA MIEKO UKA RENNO FERREIRA',
        'marca_modelo' => 'I/M.BENZ C180',
    ]);
});

// ─────────────────────────────────────────────────────────── o veredito

it('rebaixa o bem a ex-proprietário quando o dono de hoje é outro', function () {
    $bens = app(PatrimonioService::class)->extrair(
        ['confirmacao_veicular' => blocoConfirmacao()],
        '01073199185',
    );

    expect($bens)->toHaveCount(1)
        ->and($bens[0]['vinculo'])->toBe(Bem::VINCULO_EX_PROPRIETARIO)
        ->and($bens[0]['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
        // A confirmação SABE onde o carro está registrado; a descoberta por CPF não devolveu nem
        // UF nem município nos três veículos medidos.
        ->and($bens[0]['uf'])->toBe('MS')
        ->and($bens[0]['municipio'])->toBe('DOURADOS')
        ->and($bens[0]['detalhes']['proprietario_nome'])->toBe('HELENA MIEKO UKA RENNO FERREIRA')
        ->and($bens[0]['detalhes']['emissao_ultimo_crv'])->toBe('21/02/2024');
});

it('confirma a propriedade quando o dono de hoje é o próprio alvo', function () {
    $bens = app(PatrimonioService::class)->extrair(
        ['confirmacao_veicular' => blocoConfirmacao()],
        '085.028.188-13',
    );

    expect($bens[0]['vinculo'])->toBe(Bem::VINCULO_PROPRIETARIO)
        ->and($bens[0]['confianca'])->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
});

// 🔴 Sem alvo para comparar não há veredito, e inventar um é pior que não ter: o `rebaixaria` de
// `persistir()` protege contra perder evidência forte, mas nada protege contra evidência FALSA.
it('não inventa veredito quando não dá para comparar os documentos', function () {
    $semAlvo = app(PatrimonioService::class)->extrair(['confirmacao_veicular' => blocoConfirmacao()], null);

    $semDono = blocoConfirmacao();
    $semDono['proprietario_documento'] = null;
    $semDonoBens = app(PatrimonioService::class)->extrair(['confirmacao_veicular' => $semDono], '01073199185');

    expect($semAlvo[0]['vinculo'])->toBe(Bem::VINCULO_INDETERMINADO)
        ->and($semAlvo[0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($semDonoBens[0]['vinculo'])->toBe(Bem::VINCULO_INDETERMINADO)
        ->and($semDonoBens[0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO);
});

// 🔴 O TESTE QUE IMPORTA. `persistir()` casa o bem por (usuário, alvo, tipo, IDENTIFICADOR). Se a
// descoberta gravar `OOU-3291` e a confirmação devolver `OOU3291`, são dois carros na relação e o
// veredito de propriedade fica pendurado numa linha órfã ao lado do indício que devia substituir.
it('descoberta e confirmação chegam à MESMA chave de bem', function () {
    $svc = app(PatrimonioService::class);

    $daDescoberta = $svc->extrair(['historico_veicular' => [
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'registros' => [[
            'placa' => 'OOU-3291',
            'chassi' => 'WDDWF4AW8GR102466',
            'marca_modelo' => 'C180',
            'ano' => '2016',
        ]],
    ]], '01073199185');

    $daConfirmacao = $svc->extrair(['confirmacao_veicular' => blocoConfirmacao()], '01073199185');

    expect($daDescoberta[0]['identificador'])->toBe('OOU3291')
        ->and($daConfirmacao[0]['identificador'])->toBe($daDescoberta[0]['identificador'])
        ->and($daDescoberta[0]['tipo'])->toBe($daConfirmacao[0]['tipo']);
});

// ─────────────────────────────────────────────────────────── preço

it('tem escada por tier e não leva desconto por cima dela', function () {
    expect(config('advocacia.precos.confirmacao_veicular'))->toBe(1.00)
        ->and(config('advocacia.precos_por_plano.confirmacao_veicular'))->toBe([
            'enterprise' => 0.40,
            'corporativo' => 0.60,
            'escritorio' => 0.80,
        ])
        // Skynet é plano próprio, fora da economia InfoSimples: escapa do piso de R$ 0,40 fixo…
        ->and(config('advocacia.preco_plano_excecoes'))->toContain('confirmacao_veicular')
        // …mas NÃO é preço absoluto como o `/cpf3`: aqui o benefício de assinatura existe, e é a
        // escada acima que o entrega.
        ->and(config('advocacia.precos_sem_desconto'))->not->toContain('confirmacao_veicular');
});

// ─────────────────────────────────────────────── a oferta do canvas

// 🔴 O defeito que este teste guarda: a oferta do veículo saía como LINK para `/app/consultas`,
// igual às de imóvel. Só que imóvel é repasse de emolumento e tem formulário; esta tem preço fixo e
// UM parâmetro, que já está no bem clicado. O usuário abria o drawer, clicava, era jogado para
// outra tela e a consulta não acontecia.
it('a oferta do veículo executa em linha, com a placa do próprio bem', function () {
    $bem = new App\Models\BemEncontrado([
        'tipo' => Bem::TIPO_VEICULO,
        'identificador' => 'OOU3291',
        'vinculo' => Bem::VINCULO_INDETERMINADO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => 'C180 · 2016',
        'detalhes' => ['placa' => 'OOU3291'],
    ]);

    $ofertas = app(App\Services\Patrimonio\OfertasPatrimonio::class)->paraBem($bem, '01073199185');
    $veicular = collect($ofertas)->firstWhere('chave', 'confirmacao_veicular');

    expect($veicular)->not->toBeNull()
        ->and($veicular['execucao_inline'])->toBeTrue()
        ->and($veicular['chaves'])->toBe(['confirmacao_veicular'])
        // O parâmetro sai do BEM, nunca de digitação — e canônico, que é como o bot recebe.
        ->and($veicular['parametros_automaticos'])->toBe(['placa' => 'OOU3291'])
        // Fonte sensível: a tela precisa saber que tem de coletar/reaproveitar a finalidade.
        ->and($veicular['sensivel'])->toBeTrue()
        // Sem isto a tela desenha um botão que consulta e só devolve erro quando o gate está fechado.
        ->and($veicular)->toHaveKey('disponivel');
});

// Depois de confirmado, o proprietário está impresso na linha: seguir oferecendo a mesma resposta
// ao lado dela é vender de novo o que já foi entregue.
it('a oferta some depois que o bem já foi confirmado', function () {
    $bem = new App\Models\BemEncontrado([
        'tipo' => Bem::TIPO_VEICULO,
        'identificador' => 'OOU3291',
        'vinculo' => Bem::VINCULO_EX_PROPRIETARIO,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
        'detalhes' => ['placa' => 'OOU3291', 'proprietario_nome' => 'HELENA MIEKO UKA RENNO FERREIRA'],
    ]);

    $ofertas = app(App\Services\Patrimonio\OfertasPatrimonio::class)->paraBem($bem, '01073199185');

    expect(collect($ofertas)->firstWhere('chave', 'confirmacao_veicular'))->toBeNull();
});

// 🔴 O defeito que este teste guarda, e que só apareceu com a fonte JÁ liberada em produção:
// `pronta()` respondia `true`, o preço estava na tabela, a chave estava em
// `fontes_publicas_liberadas` — e a vitrine não a oferecia, porque `grupos()` itera por
// `advocacia.grupos` e ninguém a tinha posto lá. Fonte fora desta lista não existe para o catálogo,
// e nenhum dos outros seis pontos de registro denuncia a ausência.
it('está num grupo da vitrine, senão o catálogo nunca a oferece', function () {
    $emGrupos = collect(config('advocacia.grupos'))
        ->flatMap(fn (array $grupo) => (array) ($grupo['fontes'] ?? []))
        ->all();

    expect($emGrupos)->toContain('confirmacao_veicular')
        // Ao lado da irmã que descobre a placa: são o par, e separá-las esconderia o passo 2.
        ->and(config('advocacia.grupos.patrimonio.fontes'))->toContain('historico_veicular');
});

// A fonte nomeia o proprietário ATUAL — dado pessoal de terceiro que não é o alvo. Ligar a ficha
// de CPF não pode publicar junto a identificação de quem comprou o carro.
it('é sensível e tem gate próprio', function () {
    expect(config('advocacia.fontes_sensiveis'))->toHaveKey('confirmacao_veicular');
});
