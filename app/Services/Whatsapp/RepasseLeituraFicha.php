<?php

namespace App\Services\Whatsapp;

use App\Jobs\RepassarLeituraFichaJob;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Support\Whatsapp\ExtratorMensagem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Mande a foto da matrícula" da Ficha do Imóvel (docs/plataforma/whatsapp.md#leitura-da-matrícula-para-a-ficha).
 *
 * O número é o mesmo do atendimento comercial, então o repasse é mínimo: só começa quando a pessoa manda a frase do
 * link da Ficha, dura 24 horas e leva apenas foto, PDF e quatro respostas curtas. O resto da conversa fica no inbox e
 * nunca sai daqui. A Ficha recebe um código do contato, não o telefone, e responde pela mensagem que recebeu.
 */
class RepasseLeituraFicha
{
    /** A frase que o link `wa.me` da Ficha preenche, já sem acento e em minúsculas. */
    public const FRASE = 'quero ler minha matricula';

    public const COMANDOS = ['sim', 'nao', 'pronto', 'parar'];

    public const HORAS_SESSAO = 24;

    /** A resposta final pode sair depois do fim da sessão: a leitura leva minutos. */
    public const HORAS_RESPOSTA = 48;

    public static function ligado(): bool
    {
        $c = (array) config('services.ficha_leitura_whatsapp');

        return (bool) ($c['ligado'] ?? false) && filled($c['url'] ?? null) && filled($c['segredo'] ?? null);
    }

    public function avaliar(WhatsappConversa $conversa, WhatsappMensagem $mensagem, array $mensagemBruta): void
    {
        if (! self::ligado() || $mensagem->from_me || ! $mensagem->wasRecentlyCreated) {
            return;
        }
        $texto = self::normalizar($mensagem->tipo === 'text' ? $mensagem->corpo : null);
        $comeco = str_starts_with($texto, self::FRASE);
        if (! $comeco && ! Cache::has(self::chaveSessao($conversa->id))) {
            return;
        }

        $midia = ExtratorMensagem::midia($mensagemBruta);
        $corpo = match (true) {
            $comeco => ['tipo' => 'texto', 'texto' => 'iniciar'],
            in_array($texto, self::COMANDOS, true) => ['tipo' => 'texto', 'texto' => $texto],
            $midia !== null => ['tipo' => self::tipoDaMidia($midia), 'tamanho' => $midia['tamanho']],
            default => null, // Conversa comum: fica só no inbox, para uma pessoa responder.
        };
        if ($corpo === null) {
            return;
        }

        if ($comeco) {
            Cache::put(self::chaveSessao($conversa->id), true, now()->addHours(self::HORAS_SESSAO));
        }
        Cache::put(self::chaveMensagem($mensagem->id), $conversa->id, now()->addHours(self::HORAS_RESPOSTA));

        RepassarLeituraFichaJob::dispatch($conversa->id, [
            'mensagem' => $mensagem->id,
            'contato' => hash_hmac('sha256', (string) ($conversa->telefone_e164 ?: $conversa->remote_jid), (string) config('services.ficha_leitura_whatsapp.segredo')),
        ] + $corpo)
            // As fotos mandadas juntas chegam em paralelo: o "pronto" espera a última delas.
            ->delay($corpo['tipo'] === 'texto' && $corpo['texto'] === 'pronto' ? now()->addSeconds(10) : null);
    }

    /** A mensagem que a Ficha pode responder ou baixar: só as que este repasse entregou a ela. */
    public function repassada(int $id): ?WhatsappMensagem
    {
        $conversa = Cache::get(self::chaveMensagem($id));

        return $conversa === null ? null : WhatsappMensagem::with('conversa')->where('whatsapp_conversa_id', $conversa)->find($id);
    }

    public function encerrar(int $conversaId): void
    {
        Cache::forget(self::chaveSessao($conversaId));
    }

    private static function tipoDaMidia(array $midia): string
    {
        $mime = Str::lower(Str::before((string) $midia['mime'], ';'));

        return match (true) {
            $mime === 'application/pdf' => 'pdf',
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $midia['tipo'] !== 'sticker' => 'imagem',
            default => 'outro',
        };
    }

    private static function normalizar(?string $texto): string
    {
        return Str::squish((string) preg_replace('/[^a-z ]+/', ' ', Str::lower(Str::ascii((string) $texto))));
    }

    private static function chaveSessao(int $conversaId): string
    {
        return 'ficha-leitura-whatsapp:sessao:'.$conversaId;
    }

    private static function chaveMensagem(int $id): string
    {
        return 'ficha-leitura-whatsapp:mensagem:'.$id;
    }
}
