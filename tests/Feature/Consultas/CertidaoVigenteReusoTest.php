<?php

use App\Models\Certidao;
use App\Models\User;
use App\Services\Consultas\CertidaoVigenteReuso;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Fontes\CndFederalDiretaFonte;
use App\Services\Consultas\Fontes\CndtFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * O reuso entrega a certidão VIGENTE do acervo em vez de reemitir — otimização de RELÓGIO
 * (155–386 s do robô da CND Federal contra milissegundos), não de custo. Cobra normalmente.
 */
beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.reaproveitar_vigente', [
        'cnd_federal' => ['chaves' => ['cnd_federal', 'cnd_federal_direta'], 'margem_dias' => 30],
    ]);

    $this->usuario = User::factory()->create();
    $this->arquivador = app(ComprovanteArquivador::class);
});

/** Cria a linha canônica + o PDF no disco, como uma emissão real teria deixado. */
function certidaoNoAcervo(int $userId, array $atributos = []): Certidao
{
    $path = "arquivos/{$userId}/cnd-original.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 certidao');

    return Certidao::create(array_merge([
        'user_id' => $userId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '63112970000107',
        'tipo' => 'cnd_federal_direta',
        'status' => 'Negativa',
        'certidao_codigo' => 'ABC123',
        'emitida_em' => now()->subDays(10),
        'valida_ate' => now()->addDays(170),
        'arquivo_path' => $path,
    ], $atributos));
}

it('entrega a certidão vigente do acervo, com o veredito e o código preservados', function () {
    certidaoNoAcervo($this->usuario->id);

    $bloco = (new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63.112.970/0001-07', $this->usuario->id, 'participante', $this->arquivador,
    );

    expect($bloco)->not->toBeNull();

    $dados = $bloco['cnd_federal_direta'];

    expect($dados['status'])->toBe('Negativa')
        ->and($dados['certidao_codigo'])->toBe('ABC123')
        ->and($dados['via'])->toBe('acervo')
        ->and($bloco['consultas_realizadas'])->toBe(['cnd_federal_direta']);
});

/**
 * 🔴 Dois `consulta_resultados` apontando para o MESMO arquivo se acoplam: apagar o de uma consulta
 * cega a outra. O reuso arquiva CÓPIA — ~78 KB é mais barato que o acoplamento.
 */
it('arquiva uma cópia própria em vez de repassar o ponteiro do original', function () {
    $original = certidaoNoAcervo($this->usuario->id);

    $bloco = (new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    );

    $copia = $bloco['cnd_federal_direta']['comprovante_arquivo'];

    expect($copia)->not->toBe($original->arquivo_path);
    Storage::disk('local')->assertExists($copia);
    Storage::disk('local')->assertExists($original->arquivo_path);
});

/**
 * 🔴 `certidoes.tipo` guarda quem EXECUTOU (`cnd_federal` pelo provedor, `cnd_federal_direta` pelo
 * robô) e o produto é UM. Sem cruzar as chaves o reuso pegaria metade dos casos, sem sintoma.
 */
it('cruza as duas chaves do mesmo produto', function () {
    certidaoNoAcervo($this->usuario->id, ['tipo' => 'cnd_federal']);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->not->toBeNull();
});

/**
 * 🔴 Margem não é folga técnica: CND vencendo em 5 dias é recusada em habilitação de licitação.
 * Entregá-la cumpriria o pedido na letra e falharia no propósito.
 */
it('não reaproveita certidão dentro da margem de vencimento', function () {
    certidaoNoAcervo($this->usuario->id, ['valida_ate' => now()->addDays(5)]);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

it('não reaproveita certidão vencida', function () {
    certidaoNoAcervo($this->usuario->id, ['valida_ate' => now()->subDay()]);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

/**
 * 🔴 O ponteiro sobrevive ao arquivo (exclusão em Meus Arquivos, wipe, limpeza de cota). Reaproveitar
 * às cegas gravaria consulta "concluída" com link morto — indistinguível de entrega boa.
 */
it('emite de novo quando o ponteiro existe mas o arquivo sumiu', function () {
    $certidao = certidaoNoAcervo($this->usuario->id);
    Storage::disk('local')->delete($certidao->arquivo_path);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

/** O acervo é da CONTA: `arquivos/{user_id}/` conta na cota dele e aparece em Meus Arquivos dele. */
it('nunca reaproveita certidão de outro usuário', function () {
    certidaoNoAcervo(User::factory()->create()->id);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

/** Lista fechada de propósito: ligar para toda fonte com validade mudaria dezenas delas em silêncio. */
it('ignora fonte fora da lista de reuso', function () {
    certidaoNoAcervo($this->usuario->id, ['tipo' => 'cndt']);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndtFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

/** Mesmo documento pode ser participante E cliente do mesmo usuário — são alvos distintos. */
it('não cruza alvo_tipo', function () {
    certidaoNoAcervo($this->usuario->id, ['alvo_tipo' => 'cliente']);

    expect((new CertidaoVigenteReuso)->bloco(
        new CndFederalDiretaFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});

/**
 * 🔴 Guarda do caso Caio (07/12/2026): a trava da pesquisa prévia olhava só o documento e a 1ª UF
 * barrava as outras. O reuso tem o mesmo formato (usuário + documento + tipo): para uma fonte que
 * serve vários territórios na MESMA chave (a CND estadual unificada recebe a UF por parâmetro), ele
 * entregaria a certidão de MG a quem pediu a de RS. Só fonte federal, sem parâmetro territorial,
 * pode entrar no reuso; o resto é ignorado mesmo que alguém o ponha na lista.
 */
it('nunca reaproveita certidão de fonte que muda por território, mesmo listada', function () {
    config()->set('consultas.reaproveitar_vigente', [
        'cnd_estadual' => ['chaves' => ['cnd_estadual'], 'margem_dias' => 30],
    ]);
    certidaoNoAcervo($this->usuario->id, ['tipo' => 'cnd_estadual']);

    expect((new CertidaoVigenteReuso)->bloco(
        new \App\Services\Consultas\Fontes\CndEstadualFonte, '63112970000107', $this->usuario->id, 'participante', $this->arquivador,
    ))->toBeNull();
});
