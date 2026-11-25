<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class ComprovantesPdf
{
    public function anexos(ConsultaLote $lote): array
    {
        $anexos = [];
        $vistos = [];
        foreach ($lote->resultados()->with(['participante', 'cliente'])->get() as $resultado) {
            $alvo = $resultado->participante ?? $resultado->cliente;
            $contexto = $alvo === null ? $resultado->alvoContexto() : [];
            $identificacao = ($alvo?->razao_social ?: $alvo?->nome ?: ($contexto['nome'] ?? '')).' - '
                .\App\Support\Documento::formatar($alvo?->documento ?: ($contexto['documento'] ?? ''));
            $percorrer = function (array $dados, string $fonte = '') use (&$percorrer, &$anexos, &$vistos, $lote, $resultado, $identificacao): void {
                $investigativa = $fonte === 'investigativa_cpf' && empty($dados['comprovante_excluido_em']);
                if (! \App\Support\Reports\AnexosPdf::daOrigem($dados) && ! $investigativa) {
                    return;
                }
                $path = $dados['comprovante_arquivo'] ?? null;
                if (is_string($path) && $path !== '' && ! isset($vistos[$resultado->id.':'.$path])) {
                    $vistos[$resultado->id.':'.$path] = true;
                    $paginas = [];
                    try {
                        if (! str_contains($path, '..') && str_starts_with($path, 'comprovantes/'.$lote->user_id.'/') && Storage::disk('local')->exists($path)) {
                            $paginas = $this->paginas(Storage::disk('local')->path($path));
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                    $anexos[] = [
                        'titulo' => config('consultas.fonte_nome.'.$fonte, $fonte ?: 'Comprovante'),
                        'sintetico' => $investigativa || ! empty($dados['comprovante_sintetico']),
                        'resultado_id' => $resultado->id,
                        'fonte' => $fonte,
                        'enderecos_ilustrados' => $investigativa && $paginas !== []
                            ? (array) ($dados['comprovante_enderecos_ilustrados'] ?? []) : [],
                        'alvo' => $identificacao,
                        'url' => route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => $fonte]),
                        'paginas' => $paginas,
                        'aviso' => $paginas === [] ? 'Não foi possível incorporar este arquivo. Consulte o documento pelo link.'
                            : ($investigativa ? 'Comprovante da consulta gerado pela OficialData a partir de base privada; não é certidão oficial.' : null),
                    ];
                } elseif (empty($path) && (! empty($dados['comprovante']) || ! empty($dados['comprovante_pendente']) || ! empty($dados['comprovante_indisponivel']))) {
                    $url = $dados['comprovante'] ?? null;
                    $anexos[] = [
                        'titulo' => config('consultas.fonte_nome.'.$fonte, $fonte ?: 'Comprovante'),
                        'alvo' => $identificacao,
                        'url' => is_string($url) && preg_match('#^https?://#i', $url) ? $url : null,
                        'paginas' => [],
                        'aviso' => ! empty($dados['comprovante_pendente']) ? 'Documento ainda em emissão.' : 'Documento não disponível no acervo para inclusão neste PDF.',
                    ];
                }
                foreach ($dados as $chave => $valor) {
                    if (is_array($valor)) {
                        $percorrer($valor, $fonte === '' ? (string) $chave : $fonte);
                    }
                }
            };
            $percorrer($resultado->resultado_dados ?? []);
        }

        return $anexos;
    }

    public function paginas(string $path): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return ['data:'.$mime.';base64,'.base64_encode(file_get_contents($path))];
        }
        $tmp = sys_get_temp_dir().'/consulta-anexos-'.bin2hex(random_bytes(12));
        mkdir($tmp, 0700);
        try {
            if ($mime === 'text/html') {
                $html = file_get_contents($path);
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'chroot' => $tmp]);
                file_put_contents($tmp.'/origem.pdf', $pdf->output());
                $path = $tmp.'/origem.pdf';
            } elseif ($mime !== 'application/pdf') {
                return [];
            }
            $processo = new Process(['pdftoppm', '-jpeg', '-r', '120', '-scale-to', '1800', $path, $tmp.'/pagina']);
            $processo->setTimeout(120)->mustRun();
            $arquivos = glob($tmp.'/pagina-*.jpg');
            natsort($arquivos);

            return array_values(array_map(fn ($arquivo) => 'data:image/jpeg;base64,'.base64_encode(file_get_contents($arquivo)), $arquivos));
        } finally {
            foreach (glob($tmp.'/*') as $arquivo) {
                unlink($arquivo);
            }
            rmdir($tmp);
        }
    }
}
