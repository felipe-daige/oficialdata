<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaResultado;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\Cartorio\MatriculaCopiaLeitura;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\ComprovantePrevia;
use App\Services\Investigacao\FichaPessoa;
use App\Support\Documento;
use App\Support\FonteSensivel;
use App\Support\Pdf\Comprovante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConsultaComprovanteController extends Controller
{
    public function __construct(private readonly ArquivoUsuarioService $arquivos) {}

    public function __invoke(Request $request, ConsultaResultado $resultado, string $fonte): StreamedResponse|BinaryFileResponse|RedirectResponse|Response
    {
        $resultado->loadMissing('lote');
        abort_unless((int) $resultado->lote?->user_id === (int) Auth::id(), 404);

        abort_unless(FonteSensivel::liberada('serasa') || $fonte !== 'serasa', 404);
        $creditoCompleto = in_array($fonte, ['serasa', 'quod_restritivo_acoes'], true) && FonteSensivel::liberada('serasa');

        $bloco = data_get($resultado->resultado_dados, $fonte);
        abort_unless(is_array($bloco), 404, 'Comprovante não encontrado para esta fonte.');

        // A planilha continua disponível também para buscas cujo PDF antigo limitava as matrículas.
        if ($request->boolean('planilha')) {
            abort_unless($fonte === 'pesquisa_previa_bens' && ! empty($bloco['imoveis']), 404);

            return $this->planilhaPrevia($bloco);
        }

        $request->validate([MatriculaCopiaLeitura::PARAMETRO => ['sometimes', 'in:0,1,true,false']]);
        $copiaLeitura = $request->boolean(MatriculaCopiaLeitura::PARAMETRO);
        abort_if($copiaLeitura && ! MatriculaCopiaLeitura::aceitaFonte($fonte), 422,
            'Opção disponível somente para visualização de matrícula.');
        abort_if($copiaLeitura && (! empty($bloco['comprovante_excluido_em'])
            || strtoupper((string) ($bloco['status_consulta'] ?? '')) === 'EM_EMISSAO'), 422,
            'O documento final precisa estar disponível para gerar a cópia de leitura.');

        if ($creditoCompleto && ! $request->boolean('miniatura')) {
            abort_if(! empty($bloco['comprovante_excluido_em']), 404);
            $alvo = $resultado->alvoContexto();
            $documento = Documento::normalizar($resultado->alvo_documento ?: ($alvo['documento'] ?? ''));
            $lote = $resultado->lote;
            $alvo['documento'] = $documento;
            $alvo['consultado_em'] = $resultado->consultado_em?->toIso8601String();
            $contexto = app(ComprovanteArquivador::class)->contexto($lote->user_id, $fonte, $bloco, $alvo);
            $credito = app(FichaPessoa::class)->creditoDoResultado($resultado, $documento);
            $pdf = app(Comprovante::class)->gerar($lote->user_id, $fonte, $contexto + $credito);
            $disposicao = $request->boolean('preview') ? 'inline' : 'attachment';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposicao.'; filename="comprovante-credito-completo.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $path = $bloco['comprovante_arquivo'] ?? null;
        $comAnexo = $bloco['comprovante_consulta_arquivo'] ?? null;
        if (! $copiaLeitura && empty($bloco['comprovante_excluido_em'])
            && $this->pathDoUsuario($path) && $this->pathDoUsuario($comAnexo)
            && Storage::disk('local')->exists($comAnexo)) {
            $path = $comAnexo;
        }
        if ($request->boolean('miniatura')) {
            // Comprovante NOSSO (nada consta, sem emissão) também tem prévia: é o mesmo papel que o
            // botão ao lado abre, e ele próprio diz que não é a certidão do órgão. Restringir à
            // origem deixava a capa presa em "Prévia indisponível" (lote 947, 2026-10-15).
            abort_unless(empty($bloco['comprovante_excluido_em'])
                && $this->pathDoUsuario($path) && Storage::disk('local')->exists($path), 404);
            $temporario = null;
            if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($fonte)) {
                $temporario = app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)->gerar(Storage::disk('local')->path($path));
                abort_if($temporario === null, 422, 'Não foi possível preparar a prévia.');
            }
            try {
                $imagem = app(ComprovantePrevia::class)->imagem($temporario ?? Storage::disk('local')->path($path));
            } finally {
                if ($temporario !== null) {
                    @unlink($temporario);
                }
            }
            abort_if($imagem === null, 404, 'Prévia indisponível.');

            return response($imagem, 200, [
                'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        if ($this->pathDoUsuario($path) && Storage::disk('local')->exists($path)) {
            $extensao = pathinfo($path, PATHINFO_EXTENSION) ?: 'bin';
            $nome = ComprovanteArquivador::rotuloDePath($path) ?? "comprovante-{$fonte}";

            if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($fonte)) {
                return app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
                    ->resposta(Storage::disk('local')->path($path), $copiaLeitura, $request->boolean('preview'));
            }

            if ($copiaLeitura) {
                $copia = app(MatriculaCopiaLeitura::class)->gerar(Storage::disk('local')->path($path));
                abort_if($copia === null, 422, MatriculaCopiaLeitura::ERRO);

                return response()->download($copia, "{$nome}-copia-leitura.pdf", [
                    'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                    'X-Documento-Versao' => 'copia-leitura', 'X-Content-Type-Options' => 'nosniff',
                ])->deleteFileAfterSend(true);
            }

            // ?preview=1: exibição inline (modal no desktop, aba nativa no celular) — fonte
            // única em ArquivoUsuarioService::previewResponse, que é quem garante o `Range`
            // exigido pelo visualizador de PDF do iOS. Formato sem preview cai no download.
            if ($request->boolean('preview')) {
                $preview = $this->arquivos->previewResponse($path, "{$nome}.{$extensao}", $extensao);
                if ($preview !== null) {
                    return $preview;
                }
            }

            return Storage::disk('local')->download(
                $path,
                "{$nome}.{$extensao}",
            );
        }

        $original = $bloco['comprovante'] ?? null;
        abort_if(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($fonte), 422,
            'O documento precisa estar arquivado para entrega sem identificação do requerente.');
        abort_if($copiaLeitura, 422, 'A cópia de leitura exige o PDF original arquivado na plataforma.');
        if (is_string($original) && filter_var($original, FILTER_VALIDATE_URL)) {
            return redirect()->away($original);
        }

        abort(404, 'O comprovante não está disponível no arquivo local nem na origem.');
    }

    private function planilhaPrevia(array $bloco): StreamedResponse
    {
        // Texto que começa com operador viraria fórmula ao abrir a planilha.
        $texto = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        $linhas = array_map(fn ($i) => [
            $texto($i['matricula'] ?? ''),
            $texto($i['cartorio'] ?? ''),
            $texto($i['cns'] ?? ''),
            $texto($i['uf'] ?? ''),
            implode('; ', array_filter([
                ($i['acervo_incompleto'] ?? false) ? 'acervo incompleto' : '',
                ($i['indisponivel'] ?? false) ? 'serventia indisponível na busca' : '',
            ])),
        ], array_values(array_filter((array) $bloco['imoveis'], 'is_array')));

        $documento = preg_replace('/[^A-Za-z0-9]/', '', (string) ($bloco['pesquisado_documento'] ?? ''));

        return \App\Support\CsvExport::download(
            'pesquisa-previa-'.($documento ?: 'matriculas').'.csv',
            ['Matrícula', 'Cartório', 'CNS', 'UF', 'Ressalva'],
            $linhas,
        );
    }

    private function pathDoUsuario(mixed $path): bool
    {
        return is_string($path)
            && str_starts_with($path, 'comprovantes/'.Auth::id().'/')
            && ! str_contains($path, '..');
    }
}
