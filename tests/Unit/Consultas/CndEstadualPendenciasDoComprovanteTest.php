<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Contracts\FonteLeComprovante;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\CertidaoBadge;

/**
 * 🔴 CND Estadual de SC "Indeterminada" com o débito impresso no comprovante (lote 947, 2026-10-14).
 *
 * A InfoSimples devolve só `conseguiu_emitir_certidao_negativa: false` e a frase "este contribuinte
 * possui débitos". O card tratava como recusa sem motivo ("a SEFAZ não publica o motivo"), mas a
 * página da SEF/SC lista o órgão com pendência (TJSC) e o link do boleto. O motivo está publicado:
 * é lido do comprovante arquivado.
 */
function paginaSefScComPendencia(): string
{
    return '<html><body><div class="alert">Não foi possível emitir sua certidão — este contribuinte possui débitos.</div>'
        .'<div id="Body_Main_Main_pnlCertidao_grpDebitos"><span class="sat-panel-title-text">Órgãos com pendência</span>'
        .'<table id="Body_Main_Main_pnlCertidao_grpDebitos_gridView"><thead><tr><th scope="col">Órgão / contato</th></tr></thead>'
        .'<tbody><tr><td>TRIBUNAL DE JUSTIÇA DE SANTA CATARINA<br />Para obter detalhes do débito e emitir o boleto, '
        .'acesse: <a href="https://tjsc.thema.inf.br/grp/acessoexterno/programaAcessoExterno.faces?codigo=695343" '
        .'target="_blank">https://tjsc.thema.inf.br/grp/acessoexterno/programaAcessoExterno.faces?codigo=695343</a>. '
        .'Em caso de dúvidas envie e-mail para dof.gecof@tjsc.jus.br .</td></tr></tbody></table></div>'
        .'<a href="ListarDebitos.aspx">Ver todos os detalhes da(s) pendência(s)</a> - <small>Requer certificado digital ou conta</small>'
        .'</body></html>';
}

function comprovanteCndTemp(string $conteudo, string $extensao): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'cnd').'.'.$extensao;
    file_put_contents($caminho, $conteudo);

    return $caminho;
}

function blocoScSemEmissao(): array
{
    return [
        'uf' => null,
        'status' => 'Positiva',
        'mensagem' => 'Não foi possível emitir sua certidão — este contribuinte possui débitos.',
        'emissao_data' => null,
        'certidao_codigo' => null,
        'conseguiu_emitir' => false,
    ];
}

it('CND Estadual declara que lê o comprovante', function () {
    expect(new CndEstadualFonte)->toBeInstanceOf(FonteLeComprovante::class);
});

it('lê da página da SEF/SC o órgão com pendência, o contato e o link do boleto', function () {
    $bloco = (new CndEstadualFonte)->completarComComprovante(blocoScSemEmissao(), comprovanteCndTemp(paginaSefScComPendencia(), 'html'));

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['pendencias'])->toBe([[
            'orgao' => 'TRIBUNAL DE JUSTIÇA DE SANTA CATARINA',
            'contato' => 'Para obter detalhes do débito e emitir o boleto, acesse: '
                .'https://tjsc.thema.inf.br/grp/acessoexterno/programaAcessoExterno.faces?codigo=695343. '
                .'Em caso de dúvidas envie e-mail para dof.gecof@tjsc.jus.br.',
            'url' => 'https://tjsc.thema.inf.br/grp/acessoexterno/programaAcessoExterno.faces?codigo=695343',
        ]]);
});

it('sem tabela de pendências, emitida, ou comprovante em PDF: o bloco volta como veio', function () {
    $semTabela = comprovanteCndTemp('<html><body>Procure a Agência Fazendária.</body></html>', 'html');
    $emitida = ['status' => 'Negativa', 'conseguiu_emitir' => true, 'certidao_codigo' => '225050/2026'];
    $pdf = comprovanteCndTemp('%PDF-1.4 qualquer', 'pdf');

    expect((new CndEstadualFonte)->completarComComprovante(blocoScSemEmissao(), $semTabela))->toBe(blocoScSemEmissao())
        ->and((new CndEstadualFonte)->completarComComprovante($emitida, comprovanteCndTemp(paginaSefScComPendencia(), 'html')))->toBe($emitida)
        ->and((new CndEstadualFonte)->completarComComprovante(blocoScSemEmissao(), $pdf))->toBe(blocoScSemEmissao());
});

it('recusa COM órgão de pendência nomeado não é indeterminada: é débito', function () {
    $bloco = blocoScSemEmissao() + ['pendencias' => [['orgao' => 'TRIBUNAL DE JUSTIÇA DE SANTA CATARINA', 'contato' => '', 'url' => null]]];

    expect(CertidaoBadge::classificar($bloco, true))->toMatchArray(['label' => 'Irregular'])
        ->and(CertidaoBadge::classificar(blocoScSemEmissao(), true)['indeterminado'] ?? false)->toBeTrue();
});

it('o card mostra Positiva, o órgão e o link, e não diz que a SEFAZ esconde o motivo', function () {
    $r = new ConsultaResultado;
    $r->status = ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = [
        '_alvo_contexto' => ['uf' => 'SC', 'tipo_pessoa' => 'PJ'],
        'endereco' => ['uf' => 'SC'],
        'cnd_estadual' => blocoScSemEmissao() + ['pendencias' => [[
            'orgao' => 'TRIBUNAL DE JUSTIÇA DE SANTA CATARINA',
            'contato' => 'Para obter detalhes do débito e emitir o boleto, acesse: https://tjsc.thema.inf.br/x?codigo=1.',
            'url' => 'https://tjsc.thema.inf.br/x?codigo=1',
        ]]],
    ];

    $bloco = collect((new ResultadoDetalhePresenter)->blocos($r, ['cnd_estadual']))->firstWhere('chave', 'cnd_estadual');

    expect($bloco['badge']['label'])->toBe('Irregular')
        ->and(collect($bloco['itens'])->keyBy('label')->get('Situação informada')['valor'])->toBe('Positiva')
        ->and($bloco['listas'][0]['titulo'])->toBe('Órgãos com pendência')
        ->and($bloco['listas'][0]['linhas'][0])->toContain('TRIBUNAL DE JUSTIÇA DE SANTA CATARINA')
        ->toContain('https://tjsc.thema.inf.br/x?codigo=1')
        ->and((string) $bloco['nota'])->not->toContain('não publica o motivo');
});
