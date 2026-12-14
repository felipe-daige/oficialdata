<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/*
 * Conversa 50 (26/11/2026, Felipe): a Clara achou o CPF, a pessoa pediu "puxar a capivara, localizar e achar
 * processos" e o roteiro voltou com "CPF pelo nome completo" MARCADO, com o CPF já na conversa. "Diversas vezes
 * investigo a pessoa e vem essa fonte quando já tem o CPF." Fonte que descobre o CPF não se oferece a quem já o
 * tem; a API e o canvas, que a usam com o nome de OUTRA pessoa, seguem iguais.
 */

uses(DatabaseTransactions::class);

function cpcAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

/** Conversa com as falas da pessoa já gravadas; a última vai como mensagem do turno. */
function cpcContexto(array $falas): ContextoTurno
{
    $ator = cpcAtor();
    $conversa = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    $historico = app(HistoricoConversa::class);
    $ultima = array_pop($falas);
    foreach ($falas as $fala) {
        $historico->registrarUsuario($conversa, $fala);
        $historico->registrarAssistente($conversa, 'ok', []);
    }

    return new ContextoTurno($ator, $ator, $conversa, null, $ultima);
}

function cpcChaves(array $roteiro): array
{
    return collect($roteiro['perguntas'] ?? [])->flatMap(fn ($q) => $q['fontes'])->pluck('chave')->all();
}

function cpcRoteiro(array $falas): array
{
    return app(FerramentasAssistente::class)->executar('roteiro_consulta',
        ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PF', 'uf' => ''], cpcContexto($falas));
}

beforeEach(function () {
    // Skynet e robôs prontos como em produção: o phpunit trava os dois desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    config(['cache.default' => 'array']);
    $this->seed(ConsultaPerguntaSeeder::class);
});

it('conversa 50: com o CPF já na conversa, o roteiro não traz a pergunta nem a fonte de achar o CPF', function () {
    $r = cpcRoteiro([
        'quero encontrar o cpf de uma pessoa, só tenho uma parte',
        'NOEMIA DE ARAÚJO SILVA, inscrita no CPF sob o nº ***.964.921-**',
        'Quero consultar a pessoa do CPF 123.964.921-52 (NOEMIA DE ARAUJO SILVA).',
        'puxar a capivara, localizar e achar processos',
    ]);

    expect(collect($r['perguntas'])->pluck('pergunta')->all())->not->toContain('achar_cpf')
        ->and(cpcChaves($r))->not->toContain('busca_cpf_por_nome')
        ->and(collect($r['nao_se_aplica'])->pluck('pergunta')->all())->not->toContain('achar_cpf')
        ->and($r['orientacao'])->not->toContain('descobrir_cpf');
});

it('sem o CPF, achar o CPF continua sendo a primeira pergunta', function () {
    $r = cpcRoteiro(['quero encontrar o cpf de uma pessoa']);

    expect(collect($r['perguntas'])->pluck('pergunta')->all())->toContain('achar_cpf');
});

it('o grupo de pessoa física da Clara não oferece a busca pelo nome a quem já deu o CPF', function () {
    $comCpf = app(FerramentasAssistente::class)->executar('catalogo_fontes',
        ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica', 'uf' => '', 'destaque' => []],
        cpcContexto(['quero encontrar o cpf de uma pessoa, só tenho uma parte',
            'achei: o CPF é 529.982.247-25. Quais fontes de pessoa física servem para ela?']));
    $semCpf = app(FerramentasAssistente::class)->executar('catalogo_fontes',
        ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica', 'uf' => '', 'destaque' => []],
        cpcContexto(['quero achar o cpf de uma pessoa pelo nome']));

    expect(collect($comCpf['fontes'] ?? [])->pluck('chave')->all())->not->toContain('busca_cpf_por_nome')
        ->and(collect($semCpf['fontes'] ?? [])->pluck('chave')->all())->toContain('busca_cpf_por_nome');
});

it('pedida para um alvo que já é CPF, a busca pelo nome sai da cesta com o motivo', function () {
    $r = app(FerramentasAssistente::class)->executar('preparar_consulta', ['alvo_tipo' => 'documento', 'alvo_id' => 0,
        'documento' => '529.982.247-25', 'nome' => '', 'fontes' => ['busca_cpf_por_nome', 'investigativa_cpf'], 'dados_json' => '{}'],
        cpcContexto(['consulte o CPF 529.982.247-25']));

    expect(collect($r['fontes'] ?? [])->pluck('chave')->all())->not->toContain('busca_cpf_por_nome')
        ->and(collect($r['fora'] ?? [])->pluck('motivo')->implode(' '))->toContain('já é conhecido');
});
