<?php

namespace App\Services\Whatsapp;

use App\Http\Controllers\Dashboard\WhatsappController;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Support\Whatsapp\AvisoWhatsapp;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Manda um aviso do SISTEMA ao WhatsApp do cliente e o registra no inbox (`/app/whatsapp`).
 *
 * 🔴 Grava a conversa com o `remoteJid` que a Evolution DEVOLVEU (mesma regra do
 * {@see IniciarConversaService}): é o que faz a resposta da cliente cair nesta conversa, e não numa
 * órfã. A mensagem é `updateOrCreate` por `remote_message_id` porque o eco do webhook chega em
 * paralelo e grava a MESMA linha — duas inserções estourariam a unique.
 *
 * PDF vai como documento com o texto de legenda; acima do teto (ou sem arquivo) sai só o texto,
 * que já leva o link do resultado.
 */
class AvisoWhatsappService
{
    /** Mesmo teto do anexo do e-mail ({@see \App\Notifications\CertidaoProntaNotification}). */
    public const ANEXO_MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private readonly EvolutionWhatsappService $evolution) {}

    /**
     * @throws EnvioWhatsappException falha de transporte — o job tenta de novo
     */
    public function enviar(User $user, string $telefone, AvisoWhatsapp $aviso): ?WhatsappMensagem
    {
        // `null` = não deu para saber: segue (a checagem é conveniência, não autoridade).
        if ($this->evolution->numeroExiste($telefone) === false) {
            Log::info('AvisoWhatsapp: número sem WhatsApp, aviso pulado', [
                'user' => $user->id, 'chave' => $aviso->chave,
            ]);

            return null;
        }

        $pdf = $this->pdf($aviso->arquivoPath);

        $resposta = $pdf !== null
            ? $this->evolution->enviarMidia($telefone, 'document', $pdf, $aviso->nomeArquivo ?: basename((string) $aviso->arquivoPath), 'application/pdf', $aviso->texto)
            : $this->evolution->enviarTexto($telefone, $aviso->texto);

        $remoteJid = $resposta['key']['remoteJid'] ?? null;
        if (! is_string($remoteJid) || $remoteJid === '') {
            throw EnvioWhatsappException::semConfirmacao();
        }

        Log::info('AvisoWhatsapp enviado', [
            'user' => $user->id, 'chave' => $aviso->chave, 'anexo' => $pdf !== null,
        ]);

        return $this->registrar($telefone, $remoteJid, $resposta, $aviso, $pdf !== null, $user);
    }

    private function registrar(
        string $telefone,
        string $remoteJid,
        array $resposta,
        AvisoWhatsapp $aviso,
        bool $comAnexo,
        User $user,
    ): ?WhatsappMensagem {
        // O envio JÁ aconteceu: falhar no registro não pode virar retry (mandaria de novo).
        try {
            return DB::transaction(function () use ($telefone, $remoteJid, $resposta, $aviso, $comAnexo, $user) {
                $conversa = WhatsappConversa::firstOrNew([
                    'instance' => (string) config('services.evolution.instance'),
                    'remote_jid' => $remoteJid,
                ]);

                if (! $conversa->exists) {
                    [$clienteId, $participanteId, $leadResolvido] = ResolvedorContato::porTelefone($telefone);
                    $conversa->cliente_id = $clienteId;
                    $conversa->participante_id = $participanteId;
                    $conversa->lead_user_id = $leadResolvido ?? $user->id;
                    $conversa->canal = 'comercial';
                    $conversa->status = 'aberta';
                    $conversa->nao_lidas = 0;
                    $conversa->telefone_e164 = $telefone;
                    $conversa->nome_perfil = trim($user->name.' '.($user->sobrenome ?? '')) ?: null;
                }

                $conversa->ultima_mensagem_preview = Str::limit($aviso->texto, 120);
                $conversa->ultima_mensagem_em = now();
                $conversa->save();

                $mensagem = WhatsappMensagem::updateOrCreate(
                    [
                        'whatsapp_conversa_id' => $conversa->id,
                        'remote_message_id' => $resposta['key']['id'],
                    ],
                    [
                        'direcao' => 'enviada',
                        'from_me' => true,
                        'tipo' => $comAnexo ? 'document' : 'text',
                        'corpo' => $aviso->texto,
                        'enviada_por' => null, // sistema
                        'status_entrega' => 'enviada',
                        'payload' => $resposta,
                    ],
                );

                WhatsappController::bumpVersao($conversa->id);

                return $mensagem;
            });
        } catch (\Throwable $e) {
            Log::warning('AvisoWhatsapp: enviado, mas não registrado no inbox', [
                'user' => $user->id, 'chave' => $aviso->chave, 'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /** Bytes do PDF quando cabe como anexo; `null` manda só o texto. */
    private function pdf(?string $path): ?string
    {
        if ($path === null || $path === ''
            || mb_strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }

        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return null;
            }

            $tamanho = (int) $disk->size($path);

            return $tamanho > 0 && $tamanho <= self::ANEXO_MAX_BYTES ? $disk->get($path) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
