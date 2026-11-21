<?php

// Legendas curtas de certidão no WhatsApp, embaixo da imagem do tipo (18/11/2026).
// Mesmo padrão aprovado para processo: o principal em negrito e uma informação por linha.
use App\Models\Alerta;
use App\Models\User;
use App\Notifications\CertidaoLoteProntoNotification;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\MonitoramentoDigestNotification;
use App\Support\Whatsapp\ImagemAviso;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function lcRenovada(User $user, int $i, string $titulo = 'CND Federal (Receita/PGFN) · AGIL LTDA'): Alerta
{
    return app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada', 'severidade' => 'baixa',
        'titulo' => $titulo, 'descricao' => 'x', 'dedup_extra' => "lc{$i}",
        'detalhes_extra' => ['certidao_status' => 'Negativa', 'evento' => 'renovada', 'valida_ate' => '12/04/2027'],
    ]);
}

it('certidao pronta leva a imagem do tipo e uma informacao por linha', function () {
    $user = User::factory()->make(['name' => 'Lucia Souza']);
    $aviso = (new CertidaoProntaNotification(
        'registradores_certidao', '01540022838', 'Emitida', null, null, 888,
        ['razao_social' => 'LUCIA TESTE'], '2026-10-08T14:35:58+00:00', '2026-10-08T15:06:30+00:00',
    ))->toWhatsapp($user);

    expect($aviso->imagem)->toBe(ImagemAviso::CERTIDAO_PRONTA)
        ->and($aviso->texto)->toStartWith("Olá, Lucia. Sua certidão ficou pronta.\n\n*")
        ->and($aviso->texto)->toContain("\n*Titular:* LUCIA TESTE\n*Resultado:* Emitida\n")
        ->and($aviso->texto)->toContain("\nVer no OficialData:\nhttp")
        ->and($aviso->texto)->not->toContain('Meus Arquivos')
        ->and($aviso->texto)->not->toContain('—');
});

it('lote pronto mostra ate cinco certidoes e conta o resto', function () {
    $pedidos = collect(range(1, 7))->map(fn ($i) => (object) [
        'tipo' => 'cndt', 'alvo_documento' => '63112970000107', 'status_certidao' => 'Negativa', 'arquivo_path' => null, 'certidao_codigo' => null,
    ]);
    $aviso = (new CertidaoLoteProntoNotification($pedidos, 42))->toWhatsapp(User::factory()->make(['name' => 'Lucia']));

    expect($aviso->imagem)->toBe(ImagemAviso::CERTIDOES_PRONTAS)
        ->and($aviso->texto)->toStartWith("Olá, Lucia. Suas 7 certidões ficaram prontas.\n")
        ->and(substr_count($aviso->texto, ': Negativa'))->toBe(5)
        ->and($aviso->texto)->toContain('+ 2 no resultado')
        ->and($aviso->texto)->toContain("\nVer no OficialData:\nhttp")
        ->and($aviso->texto)->not->toContain('—');
});

it('monitoramento de certidoes separa fonte, titular e situacao em linhas e corta em tres', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $aviso = (new MonitoramentoDigestNotification(array_map(fn ($i) => lcRenovada($user, $i), range(1, 5))))->toWhatsapp($user);

    expect($aviso->imagem)->toBe(ImagemAviso::MONITORAMENTO_CERTIDOES)
        ->and($aviso->texto)->toStartWith("Olá, Maria.\n5 certidões renovadas hoje\n")
        ->and($aviso->texto)->toContain("\n*CND Federal (Receita/PGFN)*\n*Titular:* AGIL LTDA\n*Válida até:* 12/04/2027\n*Situação:* Renovada\n*Resultado:* Negativa\n")
        ->and(substr_count($aviso->texto, '*CND Federal (Receita/PGFN)*'))->toBe(3)
        ->and($aviso->texto)->toContain('+ 2 no e-mail')
        ->and($aviso->texto)->toContain("\nVer no OficialData:\nhttp")
        ->and($aviso->texto)->not->toContain('•')
        ->and($aviso->texto)->not->toContain('—');
});

it('descricao do monitoramento sai uma frase por linha', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $alerta = app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada', 'severidade' => 'alta',
        'titulo' => 'CNDT de AGIL', 'descricao' => 'x', 'dedup_extra' => 'lcf',
        'detalhes_extra' => ['certidao_status' => 'Positiva', 'evento' => 'apontamento',
            'certidao_nome' => 'CNDT (débitos trabalhistas)', 'alvo_nome' => 'AGIL LTDA',
            'mensagem' => '*Resultado:* Positiva. Válida até 15/05/2027. Próxima consulta: 16/12/2026.'],
    ]);

    $texto = (new MonitoramentoDigestNotification([$alerta]))->toWhatsapp($user)->texto;

    expect($texto)->toContain("*Situação:* Segue com apontamento\n*Resultado:* Positiva\n*Válida até:* 15/05/2027\n*Próxima consulta:* 16/12/2026\n");
});

it('frase que repete a situacao some e a nova tentativa vira rotulo', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $alerta = app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada', 'severidade' => 'baixa',
        'titulo' => 'CND de AGIL', 'descricao' => 'x', 'dedup_extra' => 'lcn',
        'detalhes_extra' => ['certidao_status' => '', 'evento' => 'nao_emitida_ainda',
            'certidao_nome' => 'CND Federal (Receita/PGFN)', 'alvo_nome' => 'AGIL LTDA',
            'mensagem' => 'A origem ainda não emitiu. Tentamos de novo em 16/12.'],
    ]);

    $texto = (new MonitoramentoDigestNotification([$alerta]))->toWhatsapp($user)->texto;

    expect($texto)->toStartWith("Olá, Maria.\n1 certidão ainda não emitida hoje\n")
        ->toContain("*Situação:* Ainda não emitida\n*Próxima tentativa:* 16/12\n")
        ->not->toContain('A origem ainda não emitiu');
});
