<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Support\Mail\KitDocumentos;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * PDF de cartório sai SEMPRE sem os dados do requerente (Felipe, 30/11/2026), em todo caminho que
 * entrega o arquivo ao cliente: e-mail, WhatsApp, Meus Arquivos e relatório, além da tela e da API.
 *
 * O serviço da cópia é falso aqui (o runner do CI não tem PyMuPDF; o script tem teste próprio em
 * tests/Unit/documento_sem_requerente_test.py): o que se prova é que cada caminho passa por ele.
 */
beforeEach(function () {
    Storage::fake('local');
});

/** Serviço falso: a "cópia" é um arquivo com conteúdo marcado; `null` simula a cópia que falhou. */
function copiaFalsa(bool $falha = false): void
{
    app()->instance(DocumentoSemRequerente::class, new class($falha) extends DocumentoSemRequerente
    {
        public function __construct(private bool $falha) {}

        public function gerar(string $original): ?string
        {
            if ($this->falha) {
                return null;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'copia-teste-');
            file_put_contents($tmp, 'SEM REQUERENTE');

            return $tmp;
        }
    });
}

it('o e-mail com vários documentos manda a cópia do cartório e o original dos demais', function () {
    copiaFalsa();
    Storage::disk('local')->put('comprovantes/1/matricula.pdf', 'ORIGINAL COM REQUERENTE');
    Storage::disk('local')->put('comprovantes/1/cnd.pdf', 'CND');

    $mail = new MailMessage;
    [$anexou, $quantos] = KitDocumentos::anexar($mail, ['comprovantes/1/matricula.pdf', 'comprovantes/1/cnd.pdf'], 'kit.zip', 1,
        ['comprovantes/1/matricula.pdf' => 'registradores_matricula', 'comprovantes/1/cnd.pdf' => 'cnd_federal']);

    $zip = tempnam(sys_get_temp_dir(), 'zip-teste-');
    file_put_contents($zip, $mail->rawAttachments[0]['data']);
    $arquivo = new ZipArchive;
    $arquivo->open($zip);
    expect([$anexou, $quantos])->toBe([true, 2])
        ->and($arquivo->getFromName('matricula.pdf'))->toBe('SEM REQUERENTE')
        ->and($arquivo->getFromName('cnd.pdf'))->toBe('CND');
    $arquivo->close();
    unlink($zip);
});

it('se a cópia falha, o documento de cartório fica fora do e-mail, nunca vai o original', function () {
    copiaFalsa(falha: true);
    Storage::disk('local')->put('comprovantes/1/cadeia.pdf', 'ORIGINAL COM REQUERENTE');

    $mail = new MailMessage;
    $r = KitDocumentos::anexar($mail, ['comprovantes/1/cadeia.pdf'], 'kit.zip', 1, ['comprovantes/1/cadeia.pdf' => 'registradores_cadeia_dominial']);

    expect($r)->toBe([false, 0])->and($mail->rawAttachments)->toBe([]);
});

it('o e-mail e o WhatsApp da certidão pronta levam a cópia sem o requerente', function () {
    copiaFalsa();
    Storage::disk('local')->put('comprovantes/1/certidao.pdf', '%PDF ORIGINAL COM REQUERENTE');
    $user = User::factory()->create();
    $notificacao = new CertidaoProntaNotification('registradores_certidao', '19131243000197', 'Emitida', 'comprovantes/1/certidao.pdf', null);

    $mail = $notificacao->toMail($user);
    $aviso = $notificacao->toWhatsapp($user);
    $pdf = (new ReflectionMethod(App\Services\Whatsapp\AvisoWhatsappService::class, 'pdf'))
        ->invoke(app(App\Services\Whatsapp\AvisoWhatsappService::class), $aviso->arquivoPath, $aviso->fonteArquivo);

    expect($mail->rawAttachments[0]['data'] ?? null)->toBe('SEM REQUERENTE')
        ->and($mail->attachments)->toBe([])
        ->and($aviso->fonteArquivo)->toBe('registradores_certidao')
        ->and($pdf)->toBe('SEM REQUERENTE');
});

it('Meus Arquivos entrega a cópia sem o requerente no download e na visualização', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'tab-arquivos', 'fontes_selecionadas' => ['registradores_matricula']]);
    $path = "comprovantes/{$user->id}/matricula.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 original com requerente');
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]]]);
    $copia = tempnam(sys_get_temp_dir(), 'copia-arquivos-');
    file_put_contents($copia, 'SEM REQUERENTE');
    $this->mock(DocumentoSemRequerente::class)->shouldReceive('resposta')->twice()
        ->andReturnUsing(fn () => response()->file($copia));
    $id = app(App\Services\Arquivos\ArquivoUsuarioService::class)->identificador($path);

    foreach (['download', 'preview'] as $acao) {
        $r = $this->actingAs($user)->get(route('app.arquivos.'.$acao, $id))->assertOk();
        expect(file_get_contents($r->baseResponse->getFile()->getPathname()))->toBe('SEM REQUERENTE');
    }
    unlink($copia);
});
