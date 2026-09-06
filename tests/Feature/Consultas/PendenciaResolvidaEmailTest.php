<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\ConsultaPendenteResolvida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * A entrega DIFERIDA carrega o resultado, não só o recado.
 *
 * 🔴 O e-mail do lote 573 (2026-09-04) dizia "Resultado disponível" e listava a fonte e o CNPJ —
 * e nada mais. A certidão tinha SAÍDO: PDF arquivado, veredito "Positiva com efeitos de negativa",
 * código de autenticidade. O cliente que esperou 40 minutos recebeu um convite para voltar ao
 * sistema e procurar sozinho, enquanto o lote que fecha na hora já entrega o kit em ZIP.
 *
 * Um e-mail de entrega que não entrega nada é um e-mail a mais na caixa.
 */
function loteComPendenciaEntregue(array $bloco, bool $comPdf = true): array
{
    $user = User::factory()->create();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '97551165000193',
        'razao_social' => 'ALVO TESTE LTDA',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);

    if ($comPdf) {
        $path = "comprovantes/{$user->id}/2026/09/CND Federal 97551165000193.pdf";
        Storage::disk('local')->put($path, '%PDF-1.7 cnd');
        $bloco['comprovante_arquivo'] = $path;
    }

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['cnd_federal'],
            'cnd_federal' => $bloco,
            '_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso']],
        ],
    ]);

    $pendencia = ConsultaPendencia::create([
        'user_id' => $user->id,
        'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $lote->id,
        'fonte' => 'cnd_federal',
        'alvo_tipo' => 'cliente',
        'alvo_id' => $cliente->id,
        'alvo_documento' => '97551165000193',
        'status' => ConsultaPendencia::STATUS_ENTREGUE,
        'tentativas' => 1,
        'valor_retido' => 0.40,
        'expira_em' => now()->addDays(3),
    ]);

    return [$user, $lote, collect([$pendencia])];
}

it('entrega o veredito da certidão no corpo do e-mail', function () {
    Storage::fake('local');
    [$user, $lote, $pendencias] = loteComPendenciaEntregue([
        'status' => 'Positiva com efeitos de negativa',
        'situacao' => 'Válida',
        'certidao_codigo' => '67E1.EEE9.503E.6FB1',
        'conseguiu_emitir' => true,
    ]);

    $mail = (new ConsultaPendenteResolvida($pendencias, $lote->id))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($html)->toContain('Positiva com efeitos de negativa')
        ->and($html)->toContain('CND Federal');
});

it('anexa o documento arquivado da fonte que voltou', function () {
    Storage::fake('local');
    [$user, $lote, $pendencias] = loteComPendenciaEntregue([
        'status' => 'Negativa', 'situacao' => 'Válida', 'conseguiu_emitir' => true,
    ]);

    $mail = (new ConsultaPendenteResolvida($pendencias, $lote->id))->toMail($user);

    // 🔴 Documento ÚNICO vai SOLTO, no formato dele — compactar um PDF sozinho só obriga o
    // cliente a descompactar para chegar a um arquivo (ver `KitDocumentos::anexar()`). O ZIP
    // continua valendo de dois documentos para cima, que é onde ele junta alguma coisa.
    expect($mail->rawAttachments)->toHaveCount(1)
        ->and($mail->rawAttachments[0]['name'])->toEndWith('.pdf')
        ->and($mail->rawAttachments[0]['options']['mime'] ?? null)->toBe('application/pdf')
        ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF');
});

it('sem documento arquivado, não promete anexo nenhum', function () {
    Storage::fake('local');
    [$user, $lote, $pendencias] = loteComPendenciaEntregue(
        ['status' => 'Negativa', 'situacao' => 'Válida'],
        comPdf: false,
    );

    $mail = (new ConsultaPendenteResolvida($pendencias, $lote->id))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->rawAttachments)->toBeEmpty()
        ->and($html)->not->toContain('anexo');
});

it('lê o resultado pelo PAR de caminhos do produto', function () {
    Storage::fake('local');

    // A pendência vive sob a chave VENDIDA; quem entregou foi o ROBÔ, sob a chave direta.
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '97551165000193', 'razao_social' => 'ALVO TESTE LTDA',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'fontes_selecionadas' => ['cnd_federal'], 'processado_em' => now(),
    ]);

    $path = "comprovantes/{$user->id}/2026/09/CND Federal robo.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7 robo');

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'consultas_realizadas' => ['cnd_federal_direta'],
            'cnd_federal_direta' => [
                'status' => 'Negativa', 'situacao' => 'Válida',
                'conseguiu_emitir' => true, 'comprovante_arquivo' => $path,
            ],
        ],
    ]);

    $pendencia = ConsultaPendencia::create([
        'user_id' => $user->id, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $lote->id, 'fonte' => 'cnd_federal',
        'alvo_tipo' => 'cliente', 'alvo_id' => $cliente->id, 'alvo_documento' => '97551165000193',
        'status' => ConsultaPendencia::STATUS_ENTREGUE, 'tentativas' => 1,
        'valor_retido' => 0.40, 'expira_em' => now()->addDays(3),
    ]);

    $mail = (new ConsultaPendenteResolvida(collect([$pendencia]), $lote->id))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->rawAttachments)->toHaveCount(1)
        ->and($html)->toContain('Negativa');
});
