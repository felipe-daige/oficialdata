<?php

namespace App\Support\Onr;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Documentos que o cliente anexa a um pedido do RI Digital (hoje a certidão para fins de usucapião).
 *
 * Ficam no disco privado em `anexos-onr/{conta}/{uuid}.pdf|jpg`, com um `{uuid}.json` ao lado (nome original,
 * sha256, tamanho). A tela recebe só o `uuid` (token); a cotação troca o token pelo caminho e pelo hash, e o
 * robô lê o arquivo pelo volume compartilhado e confere o hash antes de enviar ao ONR
 * (`docker/rpa-onr/src/onr/ridigital/anexos-onr.js`). Token de outra conta não existe na pasta da conta.
 */
final class AnexosOnr
{
    public const DIR = 'anexos-onr';

    /** Caixas da tela do ONR (`PorFinsDeUsucapiao:id<Caixa>`), na ordem dela, com o rótulo da nossa tela. */
    public const CAIXAS = [
        'requerimento' => 'Requerimento', 'planta' => 'Planta', 'art' => 'ART', 'pagamento_art' => 'Comprovante de pagamento da ART',
        'memorial' => 'Memorial descritivo', 'oficio' => 'Ofício', 'historico' => 'Histórico de posse',
        'certidao' => 'Certidão de confrontações', 'procuracao' => 'Procuração', 'peticao' => 'Petição',
    ];

    public const LIMITE_ARQUIVO_MB = 20;

    /** O ONR aceita 200 MB por pedido; a nossa tela fica bem abaixo. */
    public const LIMITE_TOTAL_MB = 100;

    /** @return array{token: string, nome: string, tamanho: int} */
    public static function guardar(User $owner, UploadedFile $arquivo): array
    {
        $bytes = (string) file_get_contents($arquivo->getRealPath());
        $ext = strtolower($arquivo->getClientOriginalExtension());
        $pdf = str_starts_with($bytes, '%PDF-');
        $jpeg = strlen($bytes) > 3 && str_starts_with($bytes, "\xFF\xD8\xFF");
        if (! ($pdf && $ext === 'pdf') && ! ($jpeg && in_array($ext, ['jpg', 'jpeg'], true))) {
            throw ValidationException::withMessages(['arquivo' => 'Envie o documento em PDF ou JPG.']);
        }
        if (strlen($bytes) > self::LIMITE_ARQUIVO_MB * 1024 * 1024) {
            throw ValidationException::withMessages(['arquivo' => 'Cada documento pode ter até '.self::LIMITE_ARQUIVO_MB.' MB.']);
        }
        $token = (string) Str::uuid();
        $pasta = self::DIR.'/'.$owner->accountOwner()->id;
        $nome = Str::limit(trim((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $arquivo->getClientOriginalName())), 120, '') ?: 'documento.'.($pdf ? 'pdf' : 'jpg');
        Storage::disk('local')->put("{$pasta}/{$token}.".($pdf ? 'pdf' : 'jpg'), $bytes);
        Storage::disk('local')->put("{$pasta}/{$token}.json", (string) json_encode([
            'nome' => $nome, 'sha256' => hash('sha256', $bytes), 'tamanho' => strlen($bytes), 'ext' => $pdf ? 'pdf' : 'jpg',
            'enviado_em' => now()->toIso8601String(),
        ]));

        return ['token' => $token, 'nome' => $nome, 'tamanho' => strlen($bytes)];
    }

    /** Um PDF da conta pelo token (o título do e-Protocolo), com o hash conferido; `null` se não for desta conta ou não for PDF. */
    public static function pdfDaConta(User $owner, string $token): ?array
    {
        if (! Str::isUuid($token)) {
            return null;
        }
        $pasta = self::DIR.'/'.$owner->accountOwner()->id;
        $disco = Storage::disk('local');
        $meta = json_decode((string) ($disco->exists("{$pasta}/{$token}.json") ? $disco->get("{$pasta}/{$token}.json") : ''), true);
        $arquivo = "{$pasta}/{$token}.pdf";
        if (! is_array($meta) || ($meta['ext'] ?? '') !== 'pdf' || ! $disco->exists($arquivo)
            || ! hash_equals((string) ($meta['sha256'] ?? ''), hash('sha256', (string) $disco->get($arquivo)))) {
            return null;
        }

        return ['arquivo' => $arquivo, 'sha256' => (string) $meta['sha256'], 'nome' => (string) ($meta['nome'] ?? 'titulo.pdf')];
    }

    /**
     * `{caixa: token}` da conta → `{caixa: {arquivo, sha256, nome}}`, ou `null` quando alguma caixa ou token não
     * existe, o arquivo mudou depois do envio ou o total passa do limite.
     *
     * @param  array<string, mixed>  $tokens
     * @return array<string, array{arquivo: string, sha256: string, nome: string}>|null
     */
    public static function resolver(User $owner, array $tokens): ?array
    {
        if ($tokens === []) {
            return null;
        }
        $pasta = self::DIR.'/'.$owner->accountOwner()->id;
        $disco = Storage::disk('local');
        $saida = [];
        $total = 0;
        foreach ($tokens as $caixa => $token) {
            if (! array_key_exists((string) $caixa, self::CAIXAS) || ! Str::isUuid((string) $token)) {
                return null;
            }
            $meta = json_decode((string) ($disco->exists("{$pasta}/{$token}.json") ? $disco->get("{$pasta}/{$token}.json") : ''), true);
            $arquivo = "{$pasta}/{$token}.".($meta['ext'] ?? '');
            if (! is_array($meta) || ! in_array($meta['ext'] ?? '', ['pdf', 'jpg'], true) || ! $disco->exists($arquivo)) {
                return null;
            }
            $bytes = (string) $disco->get($arquivo);
            if (! hash_equals((string) $meta['sha256'], hash('sha256', $bytes))) {
                return null;
            }
            $total += strlen($bytes);
            $saida[(string) $caixa] = ['arquivo' => $arquivo, 'sha256' => (string) $meta['sha256'], 'nome' => (string) $meta['nome']];
        }

        return $total <= self::LIMITE_TOTAL_MB * 1024 * 1024 ? $saida : null;
    }
}
