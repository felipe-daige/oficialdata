<?php

use App\Services\Consultas\Fontes\Investigacao\TitularEmailFonte;
use App\Services\Consultas\Fontes\Investigacao\TitularTelefoneFonte;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;

/**
 * As duas buscas reversas por CONTATO — `/telefone` e `/email`.
 *
 * As fixtures são as respostas REAIS medidas em 2026-08-27; medir de novo custa consulta do plano
 * do bot, então o parser muda contra o arquivo, nunca contra o chat.
 */
function respostaTelefone(): string
{
    return file_get_contents(base_path('tests/Fixtures/Skynet/telefone.txt'));
}

function respostaEmail(): string
{
    return file_get_contents(base_path('tests/Fixtures/Skynet/email.txt'));
}

function blocoTelefone(?string $texto = null): array
{
    $e = RespostaSkynet::telefone($texto ?? respostaTelefone());

    return (new TitularTelefoneFonte)->normalizar(['estruturado' => $e])['titular_telefone'];
}

function blocoEmail(?string $texto = null): array
{
    $e = RespostaSkynet::email($texto ?? respostaEmail());

    return (new TitularEmailFonte)->normalizar(['estruturado' => $e])['titular_email'];
}

// ───────────────────────────────────────────────────────────── /telefone

it('lê o titular e o endereço campo a campo', function () {
    $e = RespostaSkynet::telefone(respostaTelefone());

    expect($e['telefone'])->toBe('67999999999')
        ->and($e['nome'])->toBe('PESSOA TESTE TELEFONE')
        ->and($e['documento'])->toBe('11144477735')
        ->and($e['logradouro'])->toBe('R EXEMPLO')
        ->and($e['numero'])->toBe('906')
        ->and($e['bairro'])->toBe('CENTRO')
        ->and($e['municipio'])->toBe('CAMPO GRANDE')
        ->and($e['uf'])->toBe('MS')
        ->and($e['cep'])->toBe('79000000')
        // `SEM INFORMAÇÃO` é o sentinela de vazio do bot: deixá-lo passar faria a tela desenhar
        // "SEM INFORMAÇÃO" como se fosse um complemento de endereço.
        ->and($e['complemento'])->toBeNull();
});

// 🔴 O rodapé traz o nome da NOSSA conta na ponte. Gravá-lo poria o operador dentro do resultado
// que o cliente compra — mesmo cuidado que o `/placa` já toma.
it('descarta o rodapé USUÁRIO do resultado do telefone', function () {
    expect(json_encode(RespostaSkynet::telefone(respostaTelefone())))
        ->not->toContain('OPERADOR TESTE');
});

it('monta o endereço numa linha só, pulando o que a origem não informou', function () {
    $bloco = blocoTelefone();

    expect($bloco['endereco'])->toBe('R EXEMPLO, 906 · CENTRO · CAMPO GRANDE/MS · 79000000')
        // E mantém os campos separados: o dossiê endereça ofício por CEP e município, não pela
        // linha montada. Uma forma só obrigaria cada tela a remontar a outra.
        ->and($bloco['cep'])->toBe('79000000')
        ->and($bloco['titular_nome'])->toBe('PESSOA TESTE TELEFONE');
});

// Sem este portão, aviso de limite de plano e sessão recusada viravam `nao_encontrado`: cobrado,
// não estornável e gravado no acervo como "nada consta" sobre um número nunca consultado.
it('não reconhece aviso do bot como ficha de telefone', function () {
    expect(RespostaSkynet::reconhecida('/telefone', respostaTelefone()))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/telefone', 'Seu plano acabou. Renove para continuar.'))->toBeFalse();
});

it('parte do telefone, não do documento do alvo', function () {
    $fonte = new TitularTelefoneFonte;

    expect($fonte->aplicavelPara(['telefone' => '(67) 99984-4366']))->toBeTrue()
        // O canvas manda o contato projetado na ficha de `/cpf3`, cujo identificador É o número.
        ->and($fonte->aplicavelPara(['identificador' => '67999844366']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '52998224725']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->aplicavelPara(['telefone' => '999']))->toBeFalse()
        // O bot quer DDD + número TUDO JUNTO, sem o `+55`: mandar formatado gasta a consulta.
        ->and($fonte->params(['telefone' => '+55 67 99984-4366']))->toBe(['argumento' => '67999844366'])
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

// 🔴 A âncora é o DOCUMENTO do titular, não o número ecoado: a origem repete o telefone consultado
// no cabeçalho mesmo sem ter ninguém para ele. Ancorado no número, toda resposta viraria `sucesso`
// e gravaria ficha vazia por cima de uma busca que não achou.
it('o provider estrutura e classifica o /telefone pelo titular, não pelo número', function () {
    $provider = new ReflectionClass(SkynetProvider::class);
    $estruturar = $provider->getMethod('estruturar');
    $estruturar->setAccessible(true);
    $classificar = $provider->getMethod('classificar');
    $classificar->setAccessible(true);

    $instancia = app(SkynetProvider::class);
    $estruturado = $estruturar->invoke($instancia, '/telefone', respostaTelefone());

    expect($estruturado['documento'])->toBe('11144477735')
        ->and($classificar->invoke($instancia, '/telefone', $estruturado))->toBe('sucesso')
        ->and($classificar->invoke($instancia, '/telefone', ['telefone' => '67999999999']))->toBe('nao_encontrado')
        ->and($classificar->invoke($instancia, '/telefone', []))->toBe('nao_encontrado');
});

// ───────────────────────────────────────────────────────────────── /email

// 🔴 A grafia da chave é a diferença inteira entre os dois parsers. `parDaLinha()` casa a chave
// INTEIRA: reusar `nome()` (que procura `CPF`) devolveria candidatos com documento nulo, e a fonte,
// que descarta candidato sem documento, gravaria "nada consta" sobre uma busca que achou duas
// pessoas — paga, e falsa.
it('lê CPF/CNPJ no e-mail, onde o /nome lê CPF', function () {
    $comEmail = RespostaSkynet::email(respostaEmail());
    $comNome = RespostaSkynet::nome(respostaEmail());

    expect($comEmail['candidatos'])->toHaveCount(2)
        ->and($comEmail['candidatos'][0]['cpf'])->toBe('22255588846')
        // O parser errado "funciona" — e devolve gente sem documento. É por isso que o teste existe.
        ->and($comNome['candidatos'])->toBe([]);
});

it('lê os dois blocos da resposta múltipla', function () {
    $e = RespostaSkynet::email(respostaEmail());

    expect($e['total'])->toBe(2)
        ->and($e['candidatos'][0]['nome'])->toBe('PESSOA TESTE UM')
        ->and($e['candidatos'][0]['nascimento'])->toBe('05/09/1951')
        ->and($e['candidatos'][1]['nome'])->toBe('PESSOA TESTE DOIS')
        ->and($e['candidatos'][1]['cpf'])->toBe('33366699957')
        ->and($e['candidatos'][1]['sexo'])->toBe('FEMININO');
});

it('não reconhece aviso do bot como resposta de e-mail', function () {
    expect(RespostaSkynet::reconhecida('/email', respostaEmail()))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/email', 'Seu plano acabou. Renove para continuar.'))->toBeFalse();
});

it('parte do e-mail, não do documento do alvo', function () {
    $fonte = new TitularEmailFonte;

    expect($fonte->aplicavelPara(['email' => 'Alguem@Exemplo.COM']))->toBeTrue()
        ->and($fonte->aplicavelPara(['identificador' => 'alguem@exemplo.com']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '52998224725']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->aplicavelPara(['email' => 'nao-e-email']))->toBeFalse()
        // Caixa baixa: o bot recebe o endereço canônico.
        ->and($fonte->params(['email' => 'Alguem@Exemplo.COM']))->toBe(['argumento' => 'alguem@exemplo.com'])
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

// 🔴 A tentação seria promover o candidato único a "titular", como a `ConfirmacaoVeicularFonte` faz
// com o proprietário. A diferença é a natureza da origem: lá o registro é do Detran e nomeia UM
// dono; aqui é associação sem método declarado — e o smoke provou que um resultado único pode ser
// a pessoa errada. Um nome sozinho num campo "titular" é lido como fato.
it('devolve LISTA mesmo com um resultado só, e nunca nomeia um titular', function () {
    $texto = preg_replace('/• RESULTADO: 2.*?(?=• USUÁRIO)/s', '', respostaEmail());
    $bloco = blocoEmail($texto);

    expect($bloco['candidatos'])->toHaveCount(1)
        ->and($bloco)->not->toHaveKey('titular_nome')
        ->and($bloco)->not->toHaveKey('titular_documento')
        ->and($bloco['mensagem'])->toContain('pista a conferir');
});

// A origem manda PF e PJ na MESMA chave. CPF com dígito quebrado é ruído — oferecê-lo faria o
// usuário gastar a fonte seguinte num documento que não existe. CNPJ passa pelo tamanho.
it('descarta documento que não fecha, e então não finge ter achado', function () {
    $bloco = blocoEmail(str_replace(['22255588846', '33366699957'], ['11111111111', '22222222222'], respostaEmail()));

    expect($bloco['candidatos'])->toBe([])
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['status'])->toBe('Negativa');

    $comCnpj = blocoEmail(str_replace('22255588846', '11222333000181', respostaEmail()));
    expect(collect($comCnpj['candidatos'])->pluck('documento'))->toContain('11222333000181');
});

it('separa o total da origem do que foi devolvido', function () {
    $bloco = blocoEmail(str_replace('• RESULTADO: 2', '• RESULTADO: 40', respostaEmail()));

    expect($bloco['total_registros'])->toBe(2)
        ->and($bloco['total_origem'])->toBe(40)
        ->and($bloco['mensagem'])->toContain('40 no total');
});

// ─────────────────────────────────────────────── preço e registro

it('as duas custam R$ 1,00, sem desconto e fora do preço fixo por plano', function () {
    foreach (['titular_telefone', 'titular_email'] as $chave) {
        expect(config("advocacia.precos.{$chave}"))->toBe(1.00)
            ->and(config('advocacia.precos_sem_desconto'))->toContain($chave)
            ->and(config('advocacia.preco_plano_excecoes'))->toContain($chave);
    }
});

// 🔴 Fonte registrada, precificada e liberada mas ausente de `advocacia.grupos` simplesmente não
// existe para o catálogo: `pronta()` responde `true` e a tela nunca a oferece.
it('estão num grupo da vitrine e têm gate próprio por comando', function () {
    $emGrupos = collect(config('advocacia.grupos'))
        ->flatMap(fn (array $grupo) => (array) ($grupo['fontes'] ?? []))
        ->all();

    foreach (['titular_telefone', 'titular_email'] as $chave) {
        expect($emGrupos)->toContain($chave)
            ->and(config('advocacia.fontes_sensiveis'))->toHaveKey($chave)
            ->and(config('advocacia.esferas')[$chave])->toBe('privada')
            ->and(config('advocacia.fontes_publicas_liberadas'))->toContain($chave);
    }

    // Gate por COMANDO, não um só para a ponte inteira: ligar a busca por nome não pode publicar
    // junto o endereço residencial que o `/telefone` devolve. Cada chave tem a SUA env.
    $config = (string) file_get_contents(config_path('advocacia.php'));

    foreach ([
        'busca_cpf_por_nome' => 'SKYNET_NOME_HABILITADO',
        'titular_telefone' => 'SKYNET_TELEFONE_HABILITADO',
        'titular_email' => 'SKYNET_EMAIL_HABILITADO',
    ] as $chave => $env) {
        expect($config)->toContain("'{$chave}' => (bool) env('{$env}', false)");
    }
});

// 🔴 O campo tem de existir na tela E chegar ao alvo. Faltando qualquer um dos dois, a fonte é
// sempre inaplicável: o lote cobra, o job pula e estorna. Já aconteceu com `parcela_codigo`.
it('a tela desenha os inputs e o controller leva os campos até o alvo', function () {
    $js = (string) file_get_contents(public_path('js/campos-consulta.js'));
    $controller = (string) file_get_contents(app_path('Http/Controllers/Dashboard/ConsultaController.php'));

    expect(config('advocacia.requisitos_alvo.titular_telefone'))->toBe(['telefone'])
        ->and(config('advocacia.requisitos_alvo.titular_email'))->toBe(['email'])
        ->and($js)->toContain("chave: 'telefone'")
        ->and($js)->toContain("chave: 'email'")
        ->and($controller)->toContain("'telefone' => trim((string) (\$dadosPf['telefone'] ?? ''))")
        ->and($controller)->toContain("'email' => trim((string) (\$dadosPf['email'] ?? ''))")
        // Validado nos DOIS pontos: o preview de preço e o executar.
        ->and(substr_count($controller, "'dados_pf.*.telefone'"))->toBe(2)
        ->and(substr_count($controller, "'dados_pf.*.email'"))->toBe(2);
});

// A peneira que evita gastar consulta com argumento que o bot recusaria depois de cobrar.
it('normaliza contato do jeito que o bot recebe', function () {
    expect(ComandoSkynet::Telefone->normalizar('5567999844366'))->toBe('67999844366')
        ->and(ComandoSkynet::Telefone->normalizar('+55 67 3333-4444'))->toBe('6733334444')
        ->and(ComandoSkynet::Telefone->normalizar('99844366'))->toBeNull()
        ->and(ComandoSkynet::Email->normalizar('  Alguem@Exemplo.com '))->toBe('alguem@exemplo.com')
        ->and(ComandoSkynet::Email->normalizar('alguem@'))->toBeNull()
        ->and(ComandoSkynet::Telefone->comando())->toBe('/telefone')
        ->and(ComandoSkynet::Email->comando())->toBe('/email');
});
