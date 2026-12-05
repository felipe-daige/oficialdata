<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\User;
use App\Support\EscopoConsulta;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O defeito que este arquivo guarda: a UF da consulta vinha EXCLUSIVAMENTE do cadastro do alvo, e
 * não havia como mudá-la. Isso tratava "onde a empresa é" e "onde eu quero consultar" como a mesma
 * coisa — e elas não são:
 *
 *   - Uma empresa de SP não conseguia pedir a CND Estadual do RJ, onde ela opera. Cenário normal
 *     de due diligence: a contraparte fatura onde não tem sede.
 *   - As certidões de TJ estadual gateiam por UF em `aplicavelPara()`. A do TJRJ era inalcançável
 *     para qualquer alvo que não fosse fluminense, inclusive quando é no Rio que corre o processo.
 *
 * A precedência é o coração da correção: como todo PJ consultado ganha UF de cadastro na consulta
 * cadastral grátis, um seletor que perdesse para o cadastro seria letra morta em produção.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

function alvoComCadastro(string $uf = 'SP', ?string $municipio = 'SAO PAULO'): array
{
    $user = User::factory()->create(['credits' => 50.0]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => $uf, 'municipio' => $municipio,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user, $pid];
}

/** O alvo montado pelo controller e entregue ao motor — é ele que as fontes leem. */
function alvoDespachado(): array
{
    $capturado = [];
    Bus::assertBatched(function ($batch) use (&$capturado) {
        $capturado = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob)?->alvo ?? [];

        return true;
    });

    return $capturado;
}

it('consulta na UF escolhida, não na do cadastro do alvo', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'uf' => 'RJ',
        ]],
    ])->assertOk();

    // Sem esta inversão de precedência a empresa paulista continuaria comprando a CND de SP —
    // o seletor da tela existiria e não mudaria nada.
    expect(alvoDespachado()['uf'])->toBe('RJ');
});

it('mantém o cadastro quando o usuário não escolhe nada', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
    ])->assertOk();

    // Escopo em branco é o caso normal: quem não mexeu no campo tem exatamente o comportamento
    // de antes da mudança.
    expect(alvoDespachado()['uf'])->toBe('SP');
});

it('leva também o município escolhido, que é quem resolve a CND Municipal e a comarca', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP', 'SAO PAULO');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'uf' => 'RJ', 'municipio' => 'NITEROI',
        ]],
    ])->assertOk();

    $alvo = alvoDespachado();

    // Trocar só a UF deixaria "SAO PAULO" colado no Rio: o par `rj:sao-paulo` não existe no
    // catálogo do provedor, e a fonte cairia em INDISPONÍVEL sem cobrar — seguro, mas ilegível.
    // Desde 2026-09-24 o município escolhido sai na grafia do IBGE (`MunicipiosIbge::canonico`).
    expect($alvo['uf'])->toBe('RJ')
        ->and($alvo['municipio'])->toBe('Niterói');
});

it('normaliza a UF escolhida para caixa alta', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'uf' => 'rj']],
    ])->assertOk();

    // Parte das origens distingue "rj" de "RJ"; mandar minúscula é 606/607 FATURADO.
    expect(alvoDespachado()['uf'])->toBe('RJ');
});

it('recusa UF inexistente antes de qualquer débito', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'uf' => 'XX']],
    ])->assertStatus(422);

    // Sigla inexistente chegaria ao provedor e voltaria FATURADA — 422 antes do débito é o ponto.
    expect((float) $user->fresh()->credits)->toBe(50.0);
    Bus::assertNothingBatched();
});

it('recusa município com dígito, que vira erro faturado na origem', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('SP');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'municipio' => 'S4O PAULO 2']],
    ])->assertStatus(422);

    Bus::assertNothingBatched();
});

it('declara escopo territorial só nas fontes em que a UF é parâmetro', function () {
    // A CND Estadual troca de endpoint por UF (`sefaz/{uf}/certidao-debitos`); a Municipal troca
    // de endpoint por UF E cidade. Já a CNDT é nacional — pedir UF nela seria campo decorativo.
    expect(EscopoConsulta::campos('cnd_estadual'))->toBe(['uf'])
        ->and(EscopoConsulta::campos('cnd_municipal'))->toBe(['uf', 'municipio'])
        ->and(EscopoConsulta::campos('cndt'))->toBe([])
        ->and(EscopoConsulta::campos('cnd_federal'))->toBe([]);
});

it('une o escopo das fontes marcadas em ordem estável', function () {
    // A ordem não pode depender de quais checkboxes o usuário marcou primeiro: a UF vem antes do
    // município porque é ela que dá sentido à cidade, e inverter faria digitar a cidade de um
    // estado ainda não escolhido.
    expect(EscopoConsulta::camposDe(['cnd_municipal', 'cnd_estadual']))->toBe(['uf', 'municipio'])
        ->and(EscopoConsulta::camposDe(['cnd_estadual', 'cnd_municipal']))->toBe(['uf', 'municipio'])
        ->and(EscopoConsulta::camposDe(['cnd_federal', 'cndt']))->toBe([]);
});

it('a comarca é campo de escopo próprio, e não o município com outro nome', function () {
    // 🔴 O TJMG emite POR COMARCA: são 298 para os 853 municípios de Minas, e o próprio PDF diz que
    // a certidão "abrange os processos apenas da comarca pesquisada". Reaproveitar `municipio`
    // colaria dois sentidos num alvo só — a CND Municipal quer a cidade da SEDE, o TJMG quer a
    // comarca competente, que raramente é a mesma — e trocar um para acertar o outro cobraria a
    // CND no município errado.
    expect(EscopoConsulta::campos('certidao_tjmg_civel'))->toBe(['comarca'])
        ->and(EscopoConsulta::campos('certidao_tjmg_criminal'))->toBe(['comarca'])
        ->and(EscopoConsulta::campos('certidao_tjsp'))->toBe(['uf', 'municipio'])
        // Ordem estável: a comarca é a escolha mais fina e vem depois da UF e do município.
        ->and(EscopoConsulta::camposDe(['certidao_tjmg_civel', 'cnd_municipal']))->toBe(['uf', 'municipio', 'comarca'])
        ->and(EscopoConsulta::rotulo('comarca'))->toBe('Comarca do TJMG');
});

it('a comarca escolhida chega ao alvo e torna a certidão do TJMG aplicável fora de MG', function () {
    // O caso que o seletor existe para resolver: a contraparte é de SP e o processo corre em
    // Minas. Sem campo na tela, a comarca só saía do município do CADASTRO — e como Santos não é
    // sede de comarca mineira, a fonte ficava indisponível sem o usuário ter como escolher.
    Bus::fake();
    Http::fake();
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'test-token');
    [$user, $pid] = alvoComCadastro('SP', 'SANTOS');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['certidao_tjmg_civel'],
        'tab_id' => 'tab-comarca',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'comarca' => 'uberlandia']],
    ])->assertOk();

    expect(alvoDespachado()['comarca'] ?? null)->toBe('uberlandia');

    // E a fonte de fato aceita o alvo — o alvo carregar o campo não bastaria se `aplicavelPara`
    // continuasse olhando só para o município.
    $fonte = new App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCivelFonte;
    expect($fonte->aplicavelPara(alvoDespachado()))->toBeTrue()
        ->and($fonte->params(alvoDespachado())['comarca_nome'])->toBe('UBERLÂNDIA');
});

it('recusa comarca fora do rol no executar e no preview, em vez de deixar a fonte sumir', function () {
    // Comarca desconhecida passando pela porta viraria `comarcaId() === null`, e a consulta que o
    // usuário acabou de montar sairia como "indisponível" sem dizer por quê. O erro tem de cair no
    // campo que ele pode corrigir.
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('MG', 'BELO HORIZONTE');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['certidao_tjmg_civel'],
        'tab_id' => 'tab-comarca-invalida',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'comarca' => 'comarca-que-nao-existe']],
    ])->assertStatus(422);

    Bus::assertNothingBatched();

    // Paridade com o preview: deixar passar aqui o que o executar recusa é porta lateral para o
    // mesmo erro.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['certidao_tjmg_civel'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [['tipo_pessoa' => 'PF', 'comarca' => 'comarca-que-nao-existe']],
    ])->assertStatus(422);
});

it('a escolha explícita vence o cadastro, e o cadastro é o default', function () {
    expect(EscopoConsulta::resolver('rj', 'SP', true))->toBe('RJ')
        ->and(EscopoConsulta::resolver('', 'SP', true))->toBe('SP')
        ->and(EscopoConsulta::resolver(null, 'SP', true))->toBe('SP')
        ->and(EscopoConsulta::resolver(null, null, true))->toBeNull();
});

it('o preview aceita e valida o escopo com o mesmo rigor do executar', function () {
    Bus::fake();
    Http::fake();
    [$user] = alvoComCadastro('MS');

    // Paridade de VALIDAÇÃO entre as duas rotas. O preview roda a cada tecla e alimenta cotação
    // de preço dinâmico (emolumento de cartório) — deixar passar aqui uma sigla que o executar
    // recusa é abrir uma porta lateral para o mesmo erro faturado.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_estadual'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo_pessoa' => 'PJ', 'uf' => 'XX']],
    ])->assertStatus(422);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_estadual'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo_pessoa' => 'PJ', 'municipio' => 'NITER0I 2']],
    ])->assertStatus(422);

    // E o par válido passa — senão o preview travaria a tela de quem escolheu certo.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_estadual'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo_pessoa' => 'PJ', 'uf' => 'RJ', 'municipio' => 'NITEROI']],
    ])->assertOk();
});

it('a UF escolhida destrava a fonte que só roda naquele estado', function () {
    Bus::fake();
    Http::fake();
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_completa']);
    // A JUCESP só fica pronta com login gov.br; credencial falsa, a fila é fake.
    config()->set('consultas.govbr.login_cpf', '52998224725');
    config()->set('consultas.govbr.login_senha', 'senha-de-teste');
    [$user, $pid] = alvoComCadastro('MS');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['jucesp_completa'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'uf' => 'SP']],
    ])->assertOk();

    // Antes, uma empresa sul-mato-grossense com filial em SP nunca alcançava a ficha da JUCESP:
    // o cadastro dizia MS, a fonte exigia SP, e não havia onde dizer o contrário.
    expect(alvoDespachado()['uf'])->toBe('SP');
});

it('🔴 UF pré-preenchida igual ao cadastro não vira escolha — a Receita segue podendo corrigir a sede', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = alvoComCadastro('MS', 'DOURADOS');

    // É o que a tela manda quando o usuário não mexe no campo: o próprio cadastro, com a grafia
    // da lista do IBGE no município.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_estadual'],
        'tab_id' => 'tab-escopo',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'uf' => 'MS', 'municipio' => 'Dourados',
        ]],
    ])->assertOk();

    $alvo = alvoDespachado();

    expect($alvo['uf'])->toBe('MS')
        ->and($alvo[EscopoConsulta::CHAVE_ESCOLHIDOS])->toBe([]);
});
