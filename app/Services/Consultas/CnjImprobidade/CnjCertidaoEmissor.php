<?php

namespace App\Services\Consultas\CnjImprobidade;

use App\Services\Consultas\Dto\ImprobidadeClasse;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Emite a Certidão oficial do CNJ (Negativa/Positiva) e a arquiva. É o diferencial frente à
 * revenda InfoSimples, que devolve um render próprio e não o documento com fé pública.
 *
 * 🔴 Falha aqui NÃO invalida a consulta — o veredito já foi entregue. Devolve `erro` preenchido e
 * o provider (Task 8) marca SUCESSO degradado (sem estorno). Nunca lança, nunca sinaliza `fatal`.
 *
 * Fluxo medido (Fase 0, docs/provedores/cnj/cnj-improbidade.md §Certidão):
 * `GET {base_url}certidao.php?tipoCertidao=N|P&cpfCnpj=<doc>&tipoPessoa=F|J` na mesma sessão (jar).
 * Sucesso = 200 + corpo começando com `%PDF` (Content-Type `application/x-download`, ~78 KB).
 */
class CnjCertidaoEmissor
{
    public function __construct(private CnjImprobidadeSessao $sessao) {}

    /**
     * @return array{codigo: ?string, arquivo: ?string, erro: ?string}
     */
    public function emitir(CookieJar $jar, string $documento, string $tipoPessoa, ImprobidadeClasse $veredito): array
    {
        $tipoCert = $veredito === ImprobidadeClasse::POSITIVA ? 'P' : 'N';
        $documento = preg_replace('/\D/', '', $documento);

        try {
            $resposta = $this->sessao->cliente($jar)->get($this->base().'certidao.php', [
                'tipoCertidao' => $tipoCert,
                'cpfCnpj' => $documento,
                'tipoPessoa' => $tipoPessoa,
            ]);

            $corpo = $resposta->body();

            if (! $resposta->ok() || ! str_starts_with($corpo, '%PDF')) {
                return $this->falha(sprintf(
                    'CNJ improbidade: emissão da certidão não devolveu PDF (status %d, %d bytes)',
                    $resposta->status(),
                    strlen($corpo),
                ));
            }

            // 🔴 GRAVA NO VOLUME COMPARTILHADO (`storage/app/rpa/…`), NÃO no disco `local`.
            //
            // O `ProcessarConsultaJob` adota este PDF via
            // `ComprovanteArquivador::adotarArquivoDoRpa()`, que lê por `storage_path('app/'.$caminho)`
            // e EXIGE o prefixo `rpa/` (ver `ComprovanteArquivador.php` §445-479). No Laravel 11 o
            // disco `local` tem raiz em `storage/app/private`, fora desse caminho — gravar por ele
            // deixava a certidão do CNJ órfã: emitida, arquivada e NUNCA adotada como
            // `comprovante_arquivo`. Mesma convenção do `RpaCndtProvider` (`pdfCaminhoLaravel`).
            $arquivo = sprintf(
                'rpa/improbidade/%s-%s-%s-%s.pdf',
                $documento,
                $tipoCert,
                now()->format('Ymd-His'),
                Str::random(6),
            );

            $absoluto = storage_path('app/'.$arquivo);

            if (! is_dir(dirname($absoluto))) {
                @mkdir(dirname($absoluto), 0775, true);
            }

            // Falha de escrita NÃO lança (contrato: SUCESSO degradado). `false` de
            // `file_put_contents` → `erro` preenchido, sem PDF.
            if (@file_put_contents($absoluto, $corpo) === false) {
                return $this->falha('CNJ improbidade: não foi possível arquivar o PDF da certidão');
            }

            return [
                'codigo' => $this->codigoDoPdf($corpo),
                'arquivo' => $arquivo,
                'erro' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('CNJ improbidade: falha ao emitir certidão', [
                'documento' => $documento,
                'tipo_certidao' => $tipoCert,
                'erro' => $e->getMessage(),
            ]);

            return $this->falha($e->getMessage());
        }
    }

    /**
     * O "número de controle" da Certidão do CNJ na camada de texto do PDF — formato
     * `XXXX.XXXX.XXXX.XXXX` (4 grupos de 4 hex maiúsculos, ponto-separados), conferível em
     * https://www.cnj.jus.br/improbidade_adm/autenticar_certidao.php. Os streams do texto vêm em
     * `FlateDecode` — regex direto no binário não acha. Infla cada bloco `stream…endstream`
     * (`gzuncompress`/`gzinflate`), concatena o que inflar + os bytes crus (há literais fora
     * de stream comprimido), higieniza para UTF-8 e casa a frase "número de controle …". Sem
     * match → `null` (SUCESSO degradado: a certidão já foi emitida e arquivada). Nunca lança.
     * A grafia da Certidão Positiva ainda não foi medida — se a frase diferir, devolve `null`
     * em vez de um código errado num documento oficial.
     */
    public function codigoDoPdf(string $pdfBytes): ?string
    {
        $texto = '';

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                foreach ([$bloco, trim($bloco)] as $candidato) {
                    $inflado = @gzuncompress($candidato);

                    if ($inflado === false) {
                        $inflado = @gzinflate($candidato);
                    }

                    if (is_string($inflado) && $inflado !== '') {
                        $texto .= "\n".$inflado;

                        break;
                    }
                }
            }
        }

        $texto .= "\n".$pdfBytes;
        $texto = (string) mb_convert_encoding($texto, 'UTF-8', 'UTF-8');

        // O content stream fragmenta o texto em literais (…)Tj entre operadores de layout,
        // então "número de controle" e o código caem em literais separados. Achata os literais
        // (mantendo o texto cru também — fakes de teste vêm em texto plano) e casa o FORMATO do
        // número de controle do CNJ: 4 grupos de 4 hex, ponto-separados. Formato exclusivo —
        // coordenada de PDF é decimal (42.52), nunca 4×4 hex pontilhado.
        preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/', $texto, $literais);
        $achatado = $texto."\n".implode('', array_map(
            static fn (string $s): string => str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $s),
            $literais[1] ?? [],
        ));

        // CNJ: "número de controle 6A99.E6FF.27E0.B039" — conferível em
        // https://www.cnj.jus.br/improbidade_adm/autenticar_certidao.php
        if (preg_match('/\b([0-9A-Fa-f]{4}(?:\.[0-9A-Fa-f]{4}){3})\b/', $achatado, $m) === 1) {
            return strtoupper($m[1]);
        }

        return null;
    }

    private function falha(string $motivo): array
    {
        return ['codigo' => null, 'arquivo' => null, 'erro' => $motivo];
    }

    private function base(): string
    {
        return rtrim((string) config('consultas.providers.cnj_improbidade.base_url'), '/').'/';
    }
}
