<?php

use App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Support\Telegram\RespostaSkynet;

/**
 * Busca inversa: o CPF a partir do nome completo — a única fonte do catálogo que PRODUZ o documento
 * em vez de partir dele.
 *
 * A fixture é a resposta REAL medida em 2026-08-26; medir de novo custa consulta do plano do bot,
 * então o parser muda contra o arquivo, nunca contra o chat.
 */
function respostaNome(): string
{
    return file_get_contents(base_path('tests/Fixtures/Skynet/nome.txt'));
}

function blocoBuscaNome(?string $texto = null): array
{
    $estruturado = RespostaSkynet::nome($texto ?? respostaNome());

    return (new BuscaCpfPorNomeFonte)->normalizar(['estruturado' => $estruturado])['busca_cpf_por_nome'];
}

it('lê os candidatos da resposta de nome', function () {
    $e = RespostaSkynet::nome(respostaNome());

    expect($e['total'])->toBe(1)
        ->and($e['candidatos'])->toHaveCount(1)
        ->and($e['candidatos'][0]['cpf'])->toBe('52998224725')
        ->and($e['candidatos'][0]['nome'])->toBe('PESSOA TESTE')
        ->and($e['candidatos'][0]['nascimento'])->toBe('01/01/1990');
});

// Sem este portão, aviso de limite de plano e sessão recusada viravam `nao_encontrado`: cobrado,
// não estornável e gravado no acervo como "nada consta" sobre um nome nunca consultado.
it('não reconhece aviso do bot como resposta de busca', function () {
    expect(RespostaSkynet::reconhecida('/nome', respostaNome()))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/nome', 'Seu plano acabou. Renove para continuar.'))->toBeFalse()
        // Uma linha solta com `CPF:` no meio não basta: o portão exige DUAS chaves do vocabulário.
        ->and(RespostaSkynet::reconhecida('/nome', 'Informe o CPF: use /cpf3'))->toBeFalse();
});

it('o provider estrutura e classifica o /nome', function () {
    $provider = new ReflectionClass(SkynetProvider::class);

    $estruturar = $provider->getMethod('estruturar');
    $estruturar->setAccessible(true);
    $classificar = $provider->getMethod('classificar');
    $classificar->setAccessible(true);

    $instancia = app(SkynetProvider::class);
    $estruturado = $estruturar->invoke($instancia, '/nome', respostaNome());

    expect($estruturado['candidatos'])->toHaveCount(1)
        ->and($classificar->invoke($instancia, '/nome', $estruturado))->toBe('sucesso')
        // Nome sem ninguém é RESPOSTA, não falha: apagar isso faria o usuário pagar de novo pela
        // mesma pergunta já respondida com "não achei".
        ->and($classificar->invoke($instancia, '/nome', ['candidatos' => []]))->toBe('nao_encontrado');
});

it('explica quando a busca termina sem encontrar CPF', function () {
    $bloco = (new BuscaCpfPorNomeFonte)->normalizar([], 'nao_encontrado')['busca_cpf_por_nome'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['mensagem'])->toBe(
            'A busca foi concluída, mas nenhum CPF foi encontrado para o nome informado.'
        );
});

// 🔴 A fonte parte de um campo EXTRA do alvo, não do documento dele. Herdando `aplicavelPara()` da
// base, ela perguntaria pelo CPF do alvo — que é justamente o que ela existe para descobrir.
it('parte do nome pesquisado, não do documento do alvo', function () {
    $fonte = new BuscaCpfPorNomeFonte;

    expect($fonte->aplicavelPara(['nome_busca' => 'Pessoa Teste']))->toBeTrue()
        // O canvas manda o nó inteiro, cujo identificador É o nome (sócio mascarado, parte sem
        // documento) — a tela não precisa renomear campo para chamar esta fonte.
        ->and($fonte->aplicavelPara(['identificador' => 'Pessoa Teste']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '52998224725']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        // Recusar aqui é de graça. Nome de uma palavra devolveria o país inteiro e queimaria a
        // consulta do plano do mesmo jeito que um argumento malformado.
        ->and($fonte->aplicavelPara(['nome_busca' => 'Pessoa']))->toBeFalse()
        ->and($fonte->params(['nome_busca' => '  Pessoa   Teste  ']))->toBe(['argumento' => 'Pessoa Teste']);
});

// A entrada não é o documento do alvo: quem investiga um CNPJ e quer o CPF do sócio que assinou faz
// exatamente a mesma pergunta. Barrar PJ esconderia a fonte do caso em que ela abre o quadro.
it('serve alvo PF e PJ', function () {
    expect((new BuscaCpfPorNomeFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('entrega o CPF formatado com os desempatadores na mesma linha', function () {
    $bloco = blocoBuscaNome();

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['candidatos'][0]['cpf'])->toBe('52998224725')
        ->and($bloco['candidatos'][0]['cpf_formatado'])->toBe('529.982.247-25')
        // Homônimo é o caso normal desta busca: sem nascimento e sexo na mesma linha, o usuário
        // escolheria no chute e gastaria a fonte seguinte no documento errado.
        ->and($bloco['candidatos'][0]['nascimento'])->toBe('01/01/1990')
        ->and($bloco['candidatos'][0]['sexo'])->toBe('F - FEMININO');
});

// 🔴 CPF com dígito inválido é ruído de parse ou erro da origem. Oferecê-lo faria o usuário gastar
// a fonte seguinte num documento que não existe.
it('descarta candidato cujo CPF não fecha, e então não finge ter achado', function () {
    $texto = str_replace('52998224725', '11111111111', respostaNome());
    $bloco = blocoBuscaNome($texto);

    expect($bloco['candidatos'])->toBe([])
        ->and($bloco['total_registros'])->toBe(0)
        // Zero achados não pode sair com `nada_consta: false`: o chip de contagem pintaria "0 CPFs
        // encontrados" em verde de achado.
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['status'])->toBe('Negativa');
});

// ⚠️ `RESULTADO` é o total que o BOT diz ter achado, e pode ser maior que o que ele imprimiu.
// Somar os dois num número só faria a tela afirmar "1 encontrado" sobre uma busca que achou 40 — e
// o usuário concluiria que o homônimo que procura não existe.
it('separa o total da origem do que foi realmente devolvido', function () {
    $texto = str_replace('• RESULTADO: 1', '• RESULTADO: 40', respostaNome());
    $bloco = blocoBuscaNome($texto);

    expect($bloco['total_registros'])->toBe(1)
        ->and($bloco['total_origem'])->toBe(40)
        ->and($bloco['mensagem'])->toContain('40 resultados no total');
});

// O bot não devolve erro para argumento malformado: devolve "não encontrado" DEPOIS de consumir a
// consulta do plano. `ComandoSkynet` é a peneira, e ela é de graça.
it('normaliza o nome do jeito que o bot recebe', function () {
    expect(App\Support\Telegram\ComandoSkynet::Nome->normalizar('  Maria   das   Dores '))
        ->toBe('Maria das Dores')
        ->and(App\Support\Telegram\ComandoSkynet::Nome->normalizar('Maria'))->toBeNull()
        ->and(App\Support\Telegram\ComandoSkynet::Nome->comando())->toBe('/nome');
});

// ─────────────────────────────────────────────────────────── preço

// 🔴 O mesmo clique é vendido em DUAS superfícies: a vitrine (esta fonte) e a investigação
// (`BuscarCpfPorNome`, que lê `telegram.skynet.precos.nome`). Preços diferentes fariam a tela
// escolhida mudar o custo da pergunta — arbitragem de superfície.
it('custa o mesmo na vitrine e dentro da investigação', function () {
    expect(config('advocacia.precos.busca_cpf_por_nome'))->toBe(1.00)
        ->and((float) config('telegram.skynet.precos.nome'))->toBe(1.00)
        ->and((new BuscaCpfPorNomeFonte)->custoCreditos())->toBe(1.00)
        // Skynet é plano próprio, fora da economia InfoSimples: escapa do piso de R$ 0,40 fixo…
        ->and(config('advocacia.preco_plano_excecoes'))->toContain('busca_cpf_por_nome')
        // …e é preço ABSOLUTO, como o `/cpf3`: desconto só na vitrine reabriria a arbitragem.
        ->and(config('advocacia.precos_sem_desconto'))->toContain('busca_cpf_por_nome');
});

// ─────────────────────────────────────────────── registro na vitrine

// 🔴 O defeito que este teste guarda: `pronta()` responde `true`, o preço está na tabela, a chave
// está em `fontes_publicas_liberadas` — e a vitrine não oferece a fonte, porque `grupos()` itera
// por `advocacia.grupos` e ninguém a pôs lá. Nenhum dos outros pontos de registro denuncia a falta.
it('está num grupo da vitrine, senão o catálogo nunca a oferece', function () {
    $emGrupos = collect(config('advocacia.grupos'))
        ->flatMap(fn (array $grupo) => (array) ($grupo['fontes'] ?? []))
        ->all();

    expect($emGrupos)->toContain('busca_cpf_por_nome')
        // Abre o grupo: é o passo ANTERIOR a todas as outras, que exigem o CPF que ela produz.
        ->and(config('advocacia.grupos.pessoa_fisica.fontes')[0])->toBe('busca_cpf_por_nome');
});

// Devolve CPF, nascimento e sexo de gente que não é o alvo — inclusive homônimos sem relação
// nenhuma com o caso. Ligar a ficha de CPF não pode publicar junto a busca que parte de um nome.
it('é sensível e tem gate próprio', function () {
    expect(config('advocacia.fontes_sensiveis'))->toHaveKey('busca_cpf_por_nome')
        ->and(config('advocacia.esferas.busca_cpf_por_nome'))->toBe('privada');
});

// 🔴 O campo tem de existir na tela, senão a fonte fica INDISPONÍVEL para sempre: o lote cobra, o
// job pula e estorna. E tem de ser `nome_busca`, nunca `nome` — este último já é o nome do TITULAR
// do CPF do alvo, em `requisitos_pf`.
it('pede nome_busca e a tela desenha o input com rótulo próprio', function () {
    $js = (string) file_get_contents(public_path('js/campos-consulta.js'));

    expect(config('advocacia.requisitos_alvo.busca_cpf_por_nome'))->toBe(['nome_busca'])
        ->and($js)->toContain("chave: 'nome_busca'")
        ->and(config('advocacia.rotulos_campos.nome_busca'))->toBe('Nome completo pesquisado')
        // Os dois convivem no mesmo card (um CPF com o MPT marcado e esta fonte junto), então os
        // rótulos precisam diferir — dois campos "Nome completo" fazem preencher o errado.
        ->and(config('advocacia.rotulos_campos.nome'))->not->toBe(config('advocacia.rotulos_campos.nome_busca'));
});

// 🔴 O campo precisa CHEGAR ao alvo, não só ser aceito pelo POST. Faltando a injeção no
// `$montarAlvo`, a fonte é sempre inaplicável — já aconteceu com `parcela_codigo`.
it('o controller valida, injeta no alvo e devolve o campo no "consultar novamente"', function () {
    $controller = (string) file_get_contents(app_path('Http/Controllers/Dashboard/ConsultaController.php'));

    // Os campos do "consultar novamente" moram em `ReconsultaPelaTela` desde que saíram do controller.
    $reconsulta = (string) file_get_contents(app_path('Services/Consultas/ReconsultaPelaTela.php'));

    expect(substr_count($controller, "'dados_pf.*.nome_busca'"))->toBe(2)
        ->and($controller)->toContain("'nome_busca' => trim((string) (\$dadosPf['nome_busca'] ?? ''))")
        ->and($reconsulta)->toContain("'nome_busca',");
});
