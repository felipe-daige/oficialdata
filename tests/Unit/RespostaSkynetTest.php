<?php

use App\Support\Telegram\RespostaSkynet;

/**
 * Medido contra resposta REAL do bot em 2026-08-26. As fixtures existem para o parser mudar sem
 * gastar consulta do plano para reconferir o formato.
 */
$fixture = fn (string $nome) => file_get_contents(__DIR__.'/../Fixtures/Skynet/'.$nome.'.txt');

it('lê os candidatos de /nome', function () use ($fixture) {
    $r = RespostaSkynet::nome($fixture('nome'));

    expect($r['total'])->toBe(1)
        ->and($r['candidatos'])->toHaveCount(1)
        ->and($r['candidatos'][0]['nome'])->toBe('PESSOA TESTE')
        ->and($r['candidatos'][0]['cpf'])->toBe('52998224725')
        ->and($r['candidatos'][0]['nascimento'])->toBe('01/01/1990');
});

it('usa o maior índice RESULTADO como total quando a resposta traz vários blocos', function () {
    $texto = <<<'TXT'
• RESULTADO: 1
• NOME: PESSOA TESTE
• CPF: 52998224725
• SEXO: F
• NASCIMENTO: 01/01/1990
• RESULTADO: 2
• NOME: PESSOA TESTE
• CPF: 11144477735
• SEXO: M
• NASCIMENTO: 02/02/1991
TXT;

    $r = RespostaSkynet::nome($texto);

    expect($r['total'])->toBe(2)
        ->and($r['candidatos'])->toHaveCount(2);
});

it('lê a identidade da ficha de /cpf3', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    expect($r['cpf'])->toBe('52998224725')
        ->and($r['nome'])->toBe('PESSOA TESTE')
        ->and($r['nascimento'])->toBe('01/01/1990')
        ->and($r['idade'])->toBe(36)
        ->and($r['mae'])->toBe('MARIA TESTE')
        ->and($r['titulo_eleitoral'])->toBe('000000000000')
        ->and($r['estado_civil'])->toBe('CASADO(A)');
});

// 🔴 `SEM INFORMAÇÃO` é o sentinela de vazio do bot. Deixá-lo passar cru faria a tela desenhar
// "SEM INFORMAÇÃO" como se fosse um RG, e o banco guardar um pai que não existe.
it('transforma SEM INFORMAÇÃO em null, nunca em texto', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    expect($r['pai'])->toBeNull()
        ->and($r['rg'])->toBeNull()
        ->and($r['pis'])->toBeNull()
        ->and($r['rg_orgao'])->toBeNull();
});

it('lê endereços e e-mails como listas', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    expect($r['enderecos'])->toHaveCount(4)
        ->and($r['enderecos'][0])->toBe('RUA DE TESTE, 100 - CENTRO, CIDADE TESTE-SP 01000000')
        ->and($r['emails'])->toHaveCount(7)
        ->and($r['emails'])->toContain('pessoa2@example.test');
});

it('lê telefone com operadora, e seção vazia não vira telefone', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    // 10 do proprietário; comerciais e referenciais vieram `SEM INFORMAÇÃO`.
    expect($r['telefones'])->toHaveCount(10)
        ->and(collect($r['telefones'])->firstWhere('numero', '11900000006')['operadora'])->toBe('CLARO')
        ->and(collect($r['telefones'])->firstWhere('numero', '1100000001')['operadora'])->toBeNull()
        ->and(collect($r['telefones'])->pluck('tipo')->unique()->all())->toBe(['proprietario']);
});

it('lê os parentes em blocos', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    expect($r['parentes'])->toHaveCount(2)
        ->and($r['parentes'][0])->toBe(['nome' => 'MARIA TESTE', 'cpf' => null, 'parentesco' => 'MAE'])
        ->and($r['parentes'][1])->toBe(['nome' => 'PARENTE TESTE', 'cpf' => '11144477735', 'parentesco' => 'FILHA(O)']);
});

it('lê a participação societária', function () use ($fixture) {
    $r = RespostaSkynet::cpf($fixture('cpf3'));

    expect($r['societario'])->toBe([['cnpj' => '12345678000195', 'cargo' => 'SOCIO-ADMINISTRADOR']]);
});

// Vizinhos são gente sem ligação nenhuma com o caso: não entram na estrutura.
it('descarta os vizinhos', function () use ($fixture) {
    expect(RespostaSkynet::cpf($fixture('cpf3')))->not->toHaveKey('vizinhos');
});

// É bot de terceiro, não contrato: formato pode mudar sem aviso, e a consulta já foi paga.
it('não explode com resposta truncada ou estranha', function () {
    expect(RespostaSkynet::cpf(''))->toBeArray()
        ->and(RespostaSkynet::cpf('lixo sem estrutura')['cpf'])->toBeNull()
        ->and(RespostaSkynet::cpf("• CPF: 123\n• CAMPO NOVO QUE NAO EXISTIA: x")['cpf'])->toBe('123')
        ->and(RespostaSkynet::nome('')['candidatos'])->toBe([]);
});

// 🔴 Separa "não achei" de "não respondi". Sem isso, aviso de limite do plano virava `nada consta`
// sobre quem a origem nunca consultou — cobrado e gravado no acervo.
it('reconhece resposta de verdade e recusa aviso do bot', function () use ($fixture) {
    expect(RespostaSkynet::reconhecida('/cpf3', $fixture('cpf3')))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/nome', $fixture('nome')))->toBeTrue()
        ->and(RespostaSkynet::reconhecida('/cpf3', '❌ Você atingiu o limite de consultas do plano.'))->toBeFalse()
        ->and(RespostaSkynet::reconhecida('/cpf3', ''))->toBeFalse()
        // Uma chave só pode ser coincidência dentro de um aviso; ficha nunca tem menos que duas.
        ->and(RespostaSkynet::reconhecida('/cpf3', '• CPF: não autorizado'))->toBeFalse();
});

// O `/nome` sem resultado É uma resposta: traz `RESULTADO`, e o acervo pode registrar que a
// pergunta foi feita.
it('busca por nome sem resultado continua sendo resposta', function () {
    expect(RespostaSkynet::reconhecida('/nome', "• RESULTADO: 0\n• NOME: SEM INFORMAÇÃO"))->toBeTrue();
});

// 🔴 A ficha do bot traz `RENDA PRESUMIDA` e ela é DESCARTADA na leitura (2026-08-27): palpite
// sem método declarado, impresso com duas casas ao lado de dado conferido, é lido como fato.
it('não devolve renda presumida, mesmo quando o bot manda', function () {
    $r = RespostaSkynet::cpf("• CPF: 52998224725\n• NOME: PESSOA TESTE\n• RENDA PRESUMIDA: 12.345,67");

    expect($r)->not->toHaveKey('renda_presumida')
        ->and($r['cpf'])->toBe('52998224725');
});

// 🔴 O `ltrim` por BYTE deixava espaço inquebrável e zero-width grudados na chave: `CPF` deixava de
// casar com `CPF` e o campo sumia em silêncio — ficha parcial é o pior modo de falha aqui.
it('lê a chave mesmo com invisível colado no bullet', function () {
    $r = RespostaSkynet::cpf("•\u{00A0}CPF: 52998224725\n•\u{200B}NOME: PESSOA TESTE\n• MÃE: MARIA TESTE");

    expect($r['cpf'])->toBe('52998224725')
        ->and($r['nome'])->toBe('PESSOA TESTE')
        ->and($r['mae'])->toBe('MARIA TESTE');
});

// 🔴 A origem escreve `NULL` LITERAL no lugar do campo vazio, ao lado do `SEM INFORMAÇÃO` — medido
// em 2026-11-06 na ficha de um CPF real: `R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL,
// SIMOES FILHO-BA 43700000`. Passando cru, "NULL" virava NOME DE BAIRRO no PDF arquivado (que é
// lido semanas depois, quando o texto do chat já não existe) e entrava no geocodificador.
it('trata NULL literal como vazio, igual a SEM INFORMAÇÃO', function () {
    $r = RespostaSkynet::cpf(<<<'TXT'
    • CPF: 047.126.225-04
    • NOME: PESSOA TESTE
    • RG: NULL
    • MÃE: null
    • PROFISSÃO: SEM INFORMAÇÃO

    • E-MAILS:
    NULL

    • ENDEREÇOS:
    R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL, SIMOES FILHO-BA 43700000

    • TELEFONES PROPRIETÁRIO:
    71982197273 - NULL
    TXT);

    expect($r['rg'])->toBeNull()
        ->and($r['mae'])->toBeNull()
        ->and($r['emails'])->toBe([])
        ->and($r['telefones'][0]['operadora'])->toBeNull()
        ->and($r['enderecos'][0])->not->toContain('NULL');
});

// 🔴 Tirar o `NULL` NÃO pode colapsar os separadores: `EnderecoTexto::partes()` ancora na forma
// `LOGRADOURO, NÚMERO - COMPLEMENTO - BAIRRO, MUNICÍPIO-UF CEP` e um hífen a menos faria o bairro
// virar número — ou seja, prévia de mapa sem token, exatamente o que a classe existe para evitar.
it('tira o NULL do endereço sem quebrar a leitura das partes', function () {
    $r = RespostaSkynet::cpf(<<<'TXT'
    • CPF: 047.126.225-04
    • NOME: PESSOA TESTE

    • ENDEREÇOS:
    R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL, SIMOES FILHO-BA 43700000
    TXT);

    $partes = App\Support\Mapas\EnderecoTexto::partes($r['enderecos'][0]);

    expect($partes)->not->toBeNull()
        ->and($partes['logradouro'])->toBe('Rua Ceramica')
        ->and($partes['numero'])->toBe('103')
        ->and($partes['complemento'])->toBe('E PROX PANUFICADORA SAO')
        ->and($partes['bairro'])->toBe('')
        ->and($partes['municipio'])->toBe('Simoes Filho')
        ->and($partes['uf'])->toBe('BA')
        ->and($partes['cep'])->toBe('43700000');
});
