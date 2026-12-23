<?php

namespace App\Support\Monitoramento;

use App\Support\Pdf\Documento;
use App\Support\Reports\AnexosPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Comprovantes do evento, nunca a certidão mais recente relida horas depois do aviso. */
class AnexosCertidoes
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const MAX_DOCUMENTOS = 40;

    /** @return array{path:string,nome:string,quantidade:int}|null */
    public function preparar(array $documentos, int $userId): ?array
    {
        if ($userId <= 0 || $documentos === []) {
            return null;
        }

        try {
            $disk = Storage::disk('local');
            $validos = [];
            $bytes = 0;
            foreach ($documentos as $doc) {
                if ((int) $doc['user_id'] !== $userId) {
                    continue;
                }
                $path = (string) $doc['path'];
                if (isset($validos[$path])) {
                    continue;
                }
                $absoluto = AnexosPdf::caminho($path, $userId);
                // Não seguir symlink para documento de outra conta.
                $raiz = realpath($disk->path("comprovantes/{$userId}"));
                $real = $absoluto !== null ? realpath($absoluto) : false;
                if ($real === false || $raiz === false || ! str_starts_with($real, $raiz.DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $tamanho = (int) $disk->size($path);
                $bytes += $tamanho;
                if ($bytes > self::MAX_BYTES || count($validos) >= self::MAX_DOCUMENTOS) {
                    return null;
                }
                if ($tamanho <= 0 || file_get_contents($real, false, null, 0, 5) !== '%PDF-') {
                    continue;
                }
                $paginas = AnexosPdf::paginas($real);
                if ($paginas === null || $paginas < 1) {
                    continue;
                }
                $validos[$path] = $doc + ['absoluto' => $real, 'paginas' => $paginas, 'sha256' => hash_file('sha256', $real)];
            }
            if ($validos === []) {
                return null;
            }
            if (count($validos) === 1) {
                $doc = reset($validos);

                return ['path' => (string) array_key_first($validos), 'nome' => Str::limit(Str::slug($doc['fonte'].' '.$doc['alvo']) ?: 'comprovante-certidao', 120, '').'.pdf', 'quantidade' => 1];
            }

            $hash = hash('sha256', json_encode($validos, JSON_THROW_ON_ERROR));
            $path = "comprovantes/{$userId}/resumos/{$hash}.pdf";

            return Cache::lock('certidoes:anexo:'.$hash, 180)->block(10, function () use ($disk, $validos, $path, $hash) {
                if (! $disk->exists($path)) {
                    // A junção que falha ou muda a contagem de páginas lança: nunca se anuncia anexo incompleto.
                    $pdf = Documento::render('pdf.comprovante.pacote', [
                        'paginas' => [['fluxo' => true]],
                        'titulo' => 'Comprovantes de Certidões',
                        'numero' => strtoupper(substr($hash, 0, 12)),
                        'documentos' => array_values($validos),
                    ], anexos: array_column($validos, 'absoluto'));
                    if (strlen($pdf) > self::MAX_BYTES || ! $disk->put($path, $pdf)) {
                        return null;
                    }
                }
                if ((int) $disk->size($path) > self::MAX_BYTES) {
                    return null;
                }

                return ['path' => $path, 'nome' => 'Comprovantes de certidoes.pdf', 'quantidade' => count($validos)];
            });
        } catch (\Throwable $e) {
            Log::warning('Anexo de certidões indisponível; resumo segue com links', [
                'user_id' => $userId, 'erro' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
