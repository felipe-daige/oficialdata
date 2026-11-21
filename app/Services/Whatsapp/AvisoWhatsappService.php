<?php

namespace App\Services\Whatsapp;

use App\Http\Controllers\Dashboard\WhatsappController;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Support\Whatsapp\AvisoWhatsapp;
use App\Support\Whatsapp\ImagemAviso;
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

    /** Limite de legenda de mídia no WhatsApp; texto puro não tem esse teto. */
    public const LEGENDA_MAX = 1024;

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

        // Imagem do tipo + legenda sempre que houver imagem; o PDF que cabe vai LOGO DEPOIS, como
        // segunda mensagem sem legenda (opção B do Felipe, 18/11/2026: o documento sozinho não
        // mostrava imagem nenhuma no iPhone). Sem imagem, o PDF leva a legenda; sem os dois, texto.
        // Texto ao cliente nunca leva travessão (18/11/2026), nem o que vem do nome da fonte.
        $aviso = new AvisoWhatsapp($aviso->chave, str_replace('—', '-', $aviso->texto), $aviso->arquivoPath,
            $aviso->nomeArquivo !== null ? str_replace('—', '-', $aviso->nomeArquivo) : null, $aviso->imagem);

        $pdf = $this->pdf($aviso->arquivoPath);
        $imagem = ImagemAviso::bytes($aviso->imagem);
        $nomePdf = $aviso->nomeArquivo ?: basename((string) $aviso->arquivoPath);

        $resposta = null;
        if ($imagem !== null) {
            $tipo = 'image';
            try {
                $resposta = $this->evolution->enviarMidia($telefone, 'image', $imagem, ImagemAviso::nomeArquivo((string) $aviso->imagem), 'image/jpeg', $this->legenda($aviso->texto));
            } catch (EnvioWhatsappException $e) {
                // Imagem é enfeite: a origem recusou a mídia (nada saiu), então o aviso segue no
                // formato sem imagem. Timeout/sem confirmação NÃO entram aqui — podem ter saído.
                if (! $e->recusada) {
                    throw $e;
                }
                Log::warning('AvisoWhatsapp: imagem recusada, segue sem imagem', [
                    'user' => $user->id, 'chave' => $aviso->chave, 'erro' => $e->getMessage(),
                ]);
            }
        }

        if ($resposta === null && $pdf !== null) {
            $tipo = 'document';
            $resposta = $this->evolution->enviarMidia($telefone, 'document', $pdf, $nomePdf, 'application/pdf', $this->legenda($aviso->texto));
            $pdf = null; // já foi
        } elseif ($resposta === null) {
            $tipo = 'text';
            $resposta = $this->evolution->enviarTexto($telefone, $aviso->texto);
        }

        $remoteJid = $resposta['key']['remoteJid'] ?? null;
        if (! is_string($remoteJid) || $remoteJid === '') {
            throw EnvioWhatsappException::semConfirmacao();
        }

        Log::info('AvisoWhatsapp enviado', [
            'user' => $user->id, 'chave' => $aviso->chave, 'tipo' => $tipo,
        ]);

        // O inbox guarda o que saiu de fato: a legenda cortada, não o texto inteiro.
        $registrado = $tipo === 'text' ? $aviso : new AvisoWhatsapp($aviso->chave, $this->legenda($aviso->texto));
        $mensagem = $this->registrar($telefone, $remoteJid, $resposta, $registrado, $tipo, $user);

        if ($pdf !== null) {
            $this->enviarPdfDepois($user, $telefone, $aviso, $pdf, $nomePdf);
        }

        return $mensagem;
    }

    /**
     * O PDF depois da imagem. 🔴 Nunca lança: a imagem JÁ saiu, e uma exceção aqui faria o job
     * tentar de novo e mandar a imagem duas vezes. Falhou, fica no log; o PDF segue no link da
     * legenda e no e-mail.
     */
    private function enviarPdfDepois(User $user, string $telefone, AvisoWhatsapp $aviso, string $pdf, string $nomePdf): void
    {
        try {
            $resposta = $this->evolution->enviarMidia($telefone, 'document', $pdf, $nomePdf, 'application/pdf', null);
            $remoteJid = $resposta['key']['remoteJid'] ?? null;
            if (! is_string($remoteJid) || $remoteJid === '') {
                throw EnvioWhatsappException::semConfirmacao();
            }
            $this->registrar($telefone, $remoteJid, $resposta, new AvisoWhatsapp($aviso->chave, $nomePdf), 'document', $user);
        } catch (\Throwable $e) {
            Log::warning('AvisoWhatsapp: imagem enviada, PDF não', [
                'user' => $user->id, 'chave' => $aviso->chave, 'erro' => $e->getMessage(),
            ]);
        }
    }

    private function registrar(
        string $telefone,
        string $remoteJid,
        array $resposta,
        AvisoWhatsapp $aviso,
        string $tipo,
        User $user,
    ): ?WhatsappMensagem {
        // O envio JÁ aconteceu: falhar no registro não pode virar retry (mandaria de novo).
        try {
            return DB::transaction(function () use ($telefone, $remoteJid, $resposta, $aviso, $tipo, $user) {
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
                        'tipo' => $tipo,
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

    /**
     * Legenda que cabe no limite do WhatsApp sem perder o link: o rodapé ("Ver … no OficialData:"
     * + URL) fica sempre, e saem blocos inteiros do fim, trocados por um aviso de que há mais.
     */
    private function legenda(string $texto): string
    {
        if (mb_strlen($texto) <= self::LEGENDA_MAX) {
            return $texto;
        }

        $corte = mb_strrpos($texto, "\n\nVer ");
        $rodape = $corte !== false ? mb_substr($texto, $corte) : '';
        $corpo = $corte !== false ? mb_substr($texto, 0, $corte) : $texto;
        $mais = "\n\nMais itens no OficialData.";
        $cabe = self::LEGENDA_MAX - mb_strlen($rodape) - mb_strlen($mais);

        $blocos = explode("\n\n", $corpo);
        $mantidos = [];
        foreach ($blocos as $bloco) {
            $tentativa = implode("\n\n", [...$mantidos, $bloco]);
            if (mb_strlen($tentativa) > $cabe) {
                break;
            }
            $mantidos[] = $bloco;
        }

        if (count($mantidos) >= 1 && count($mantidos) < count($blocos)) {
            return implode("\n\n", $mantidos).$mais.$rodape;
        }

        // Um bloco só, maior que o limite: corte seco, ainda preservando o rodapé.
        return rtrim(mb_substr($corpo, 0, max(0, self::LEGENDA_MAX - mb_strlen($rodape) - 3))).'...'.$rodape;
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
