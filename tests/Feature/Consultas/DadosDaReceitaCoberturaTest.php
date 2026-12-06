<?php

use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Carbon;

/**
 * 🔴 O SELO "RECEITA" DO CARD NÃO PODE DEPENDER DE ALGUÉM LEMBRAR.
 *
 * `config/dados_receita.php` diz quais consultas leem, do cadastro da Receita, um dado que o
 * usuário quase nunca tem à mão — município/UF da sede, endereço ou data de abertura. É o que a
 * vitrine marca no cabeçalho do card, e é o que o motor busca de graça antes de rodar a fonte.
 *
 * Este teste é a guarda: fonte nova que passe a depender desses campos e **não** seja declarada
 * quebra aqui, em vez de sair vendida sem aviso. É a mesma ideia do `MarcaOrgaoCoberturaTest` — o
 * catálogo cresce toda semana, e o que não é verificado envelhece calado.
 *
 * ⚠️ **Razão social fica FORA de propósito.** Ela também vem da RFB, mas o alvo quase sempre já a
 * tem (digitada no cadastro ou importada do XML/EFD), então marcar as ~19 fontes que só dependem
 * dela encheria metade da vitrine de um selo que raramente corresponde a uma busca de verdade. Por
 * isso o `nome` está presente em TODAS as sondas abaixo: quem só depende dele nunca vira falha.
 *
 * ⚠️ **Relógio fixo.** `CndEstadualFonte::aplicavelPara()` também gateia pela janela do portal (a
 * SEFAZ-SP atende seg a sex, 6h às 21h). Sem congelar o tempo, este teste passaria de dia e
 * falharia de madrugada — foi exatamente o que aconteceu com o `ProcessarConsultaJobTest` em
 * 2026-09-16.
 */

/**
 * Grupos de campo que a consulta cadastral grátis (minhareceita) preenche E que o usuário não
 * tem como digitar.
 *
 * 🔴 **`uf` NÃO é um deles, desde 2026-11-04.** Ela tem campo na tela — "Onde consultar" oferece
 * a UF em todo alvo, e a CND Estadual exige a seleção de estados no seletor multi-UF antes de
 * deixar comprar. Enquanto ela viajava dentro do grupo `municipio`, toda fonte que dependia só de
 * UF era medida como dependente do MUNICÍPIO e ganhava um selo que (a) nomeava o campo errado e
 * (b) prometia uma busca à Receita que, nas duas CNDs estaduais, o motor nem faz — com elas na
 * seleção o cadastral é dispensado. Ver o bloco de cabeçalho de `config/dados_receita.php`.
 */
const GRUPOS_RECEITA = [
    'municipio' => ['municipio', 'codigo_municipal'],
    'endereco' => ['logradouro', 'numero_endereco', 'cep', 'bairro'],
    'abertura' => ['data_inicio_atividade', 'data_abertura_empresa'],
];

/**
 * Praças para destravar a cobertura por UF: uma fonte do TJMG só é aplicável a alvo de MG, e
 * julgar todas contra São Paulo esconderia a dependência das outras.
 */
function alvoCheioDaPraca(string $uf, string $municipio, string $codigo): array
{
    return [
        'tipo_pessoa' => 'PJ',
        'documento' => '50069090000145',
        'cnpj' => '50069090000145',
        // Solicitante injetado à mão: sem ele a CEAT reprova por falta do CPF de quem pede, e a
        // reprovação seria lida como dependência de cadastro. Não toca o banco de propósito.
        'cpf_solicitante' => '11144477735',
        'nome_solicitante' => 'FULANO DE TAL',
        'uf' => $uf,
        'municipio' => $municipio,
        'codigo_municipal' => $codigo,
        // 🔴 VAZIA de propósito, porque é assim que ela chega na prática: "onde consultar" é
        // escolha opcional do usuário e ninguém digita a comarca da sede. Com comarca preenchida,
        // a certidão do TJMG se satisfaz com ela e a dependência do MUNICÍPIO desaparece da
        // medição — o card sairia sem selo justamente para quem deixou o campo em branco, que é
        // todo mundo. Chave presente e vazia, não ausente: é o que `montarAlvo()` monta.
        'comarca' => '',
        'razao_social' => 'EMPRESA EXEMPLO LTDA',
        'nome' => 'EMPRESA EXEMPLO LTDA',
        'data_inicio_atividade' => '2010-01-01',
        'data_abertura_empresa' => '2010-01-01',
        'natureza_juridica' => '206-2 Sociedade Empresária Limitada',
        'matriz_filial' => 'matriz',
        'logradouro' => 'AVENIDA PAULISTA',
        'numero_endereco' => '1000',
        'cep' => '01310100',
        'bairro' => 'BELA VISTA',
    ];
}

/** @return array<string, list<string>> chave da fonte => grupos de que ela depende, medidos */
function dependenciasMedidas(): array
{
    $registry = app(FonteRegistry::class);

    $pracas = [
        alvoCheioDaPraca('SP', 'SAO PAULO', '7107'),
        alvoCheioDaPraca('MG', 'BELO HORIZONTE', '4123'),
        alvoCheioDaPraca('RJ', 'RIO DE JANEIRO', '6001'),
        alvoCheioDaPraca('RS', 'PORTO ALEGRE', '8801'),
        alvoCheioDaPraca('SC', 'FLORIANOPOLIS', '8105'),
    ];

    $out = [];

    foreach ($registry->todas() as $fonte) {
        if (! in_array('PJ', array_map('strtoupper', $fonte->aceitaPessoa()), true)) {
            continue;
        }

        foreach ($pracas as $cheio) {
            // A fonte precisa ser aplicável NESTA praça para a medição significar alguma coisa:
            // fora da cobertura ela recusa por mapa, não por dado faltando.
            if (! $fonte->aplicavelPara($cheio)) {
                continue;
            }

            $precisa = [];

            foreach (GRUPOS_RECEITA as $grupo => $campos) {
                $sem = $cheio;

                foreach ($campos as $campo) {
                    unset($sem[$campo]);
                }

                if (! $fonte->aplicavelPara($sem)) {
                    $precisa[] = $grupo;
                }
            }

            if ($precisa !== []) {
                $out[$fonte->chave()] = $precisa;
            }

            break;
        }
    }

    ksort($out);

    return $out;
}

beforeEach(function () {
    // Uma quarta-feira às 10h: dia útil, dentro da janela de todo portal com horário declarado.
    $this->travelTo(Carbon::parse('2026-09-16 10:00:00', 'America/Sao_Paulo'));

    // 🔴 CREDENCIAL FALSA, de propósito (2026-11-04). O `app-test` não tem credencial de serviço
    // — é a camada 1 da guarda de emolumento — e por isso as fontes que exigem login do
    // solicitante (TJSP, TJSC e as 2º grau) respondiam `aplicavelPara() = false` AQUI e `true` em
    // produção: a medição declarava obsoleto o selo de quatro cards que dependem de município de
    // verdade, e o teste ficava vermelho sem nenhuma regressão por trás. Nada aqui chega à
    // origem: `aplicavelPara()` só lê config, e a suíte segue sem alcançar robô ou provedor.
    config()->set('consultas.govbr.login_cpf', '11144477735');
    config()->set('consultas.govbr.login_senha', 'credencial-de-teste');
    config()->set('advocacia.email_solicitante', 'teste@example.test');
    // Mesma razão: o TJMS (portal eproc) recusa com a sessão gov.br caída, e o `app-test` não tem sessão.
    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjms', '2099-01-01T00:00:00-03:00');
    // E a saída residencial: a CEAT Digital direta (e outras portas de TRT) só se aplica com ela de
    // pé, como em produção; o phpunit a trava desligada desde 05/12/2026.
    config()->set('rpa.proxy_residencial.ativo', true);
});

it('toda consulta que depende de município, endereço ou abertura está declarada', function () {
    $medido = dependenciasMedidas();
    $declarado = (array) config('dados_receita.fontes', []);

    $faltando = array_diff_key($medido, $declarado);

    expect($faltando)->toBe([], 'Fonte depende de dado cadastral da Receita e não está em '
        .'config/dados_receita.php — o card sairia sem o selo: '.json_encode($faltando));
});

it('nenhuma declaração está obsoleta — o que foi declarado ainda depende', function () {
    $medido = dependenciasMedidas();
    $declarado = (array) config('dados_receita.fontes', []);

    $sobrando = array_diff_key($declarado, $medido);

    expect($sobrando)->toBe([], 'Declarada em config/dados_receita.php mas já não depende de '
        .'dado cadastral — o selo estaria mentindo: '.json_encode(array_keys($sobrando)));
});

it('os grupos declarados são exatamente os medidos', function () {
    // Não basta a chave existir: o tooltip do selo NOMEIA o campo ("depende do município e da UF"
    // × "depende do endereço da sede"). Grupo errado é um aviso que diz a coisa errada.
    $medido = dependenciasMedidas();
    $declarado = (array) config('dados_receita.fontes', []);

    foreach (array_intersect_key($medido, $declarado) as $chave => $grupos) {
        sort($grupos);
        $declaradoOrdenado = (array) $declarado[$chave];
        sort($declaradoOrdenado);

        expect($declaradoOrdenado)->toBe($grupos, "Grupos divergentes em {$chave}");
    }
});

it('toda chave declarada existe no registro e aceita CNPJ', function () {
    $registry = app(FonteRegistry::class);

    foreach (array_keys((array) config('dados_receita.fontes', [])) as $chave) {
        $fonte = $registry->get($chave);

        // Sem mensagem no `toContain`/`toBeNull`: o matcher do Pest é VARIÁDICO — o segundo
        // argumento vira outro valor esperado, não um rótulo de falha. A chave vai no `it` do laço.
        expect($fonte)->not->toBeNull();
        expect(array_map('strtoupper', $fonte->aceitaPessoa()))->toContain('PJ');
    }
});

it('todo grupo declarado é um grupo conhecido', function () {
    foreach ((array) config('dados_receita.fontes', []) as $chave => $grupos) {
        foreach ((array) $grupos as $grupo) {
            expect(array_keys(GRUPOS_RECEITA))->toContain($grupo);
            // O grupo também precisa de frase, senão o tooltip sai com um buraco no meio.
            expect((array) config('dados_receita.grupos'))->toHaveKey($grupo);
        }
    }
});
