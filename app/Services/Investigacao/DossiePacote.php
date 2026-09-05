<?php

namespace App\Services\Investigacao;

use App\Support\PdfReport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * O pacote do dossiê: PDF + anexos originais + manifesto com os hashes.
 *
 * 🔴 **É a peça que o PDF sozinho não consegue ser.** Um relatório que cita a certidão sem trazer
 * a certidão obriga quem recebe a confiar na transcrição; o Provimento 188/2018 do CFOAB fala em
 * constituir *acervo probatório*, e acervo é o documento, não a menção a ele.
 *
 * O manifesto repete os hashes que já estão impressos no Caderno C de propósito: quem recebe o ZIP
 * confere sem abrir o PDF (`sha256sum -c`), e quem recebe só o PDF confere sem ter o ZIP. As duas
 * listas divergirem é, por si, um sinal — e é para isso que existem duas.
 */
final class DossiePacote
{
    public function __construct(
        // Nome do campo evita colidir com o `$dados` (payload) que atravessa os métodos.
        private DossieDados $estrutura,
        private DossieDocx $docx,
    ) {}

    /**
     * Monta o .zip e devolve o caminho ABSOLUTO do arquivo gerado.
     *
     * @param  array<string,mixed>  $dados  payload de `DossieExport::montar()`
     * @param  string  $pdf  bytes do PDF já renderizado
     */
    public function gerar(array $dados, string $pdf, ?string $destino = null): string
    {
        $investigacao = $dados['investigacao'];
        $base = Str::slug('dossie-'.($investigacao->nome ?: $investigacao->alvo_documento).'-'.$investigacao->id);
        $destino ??= storage_path('app/'.$base.'.zip');

        @unlink($destino);

        $zip = new \ZipArchive;

        if ($zip->open($destino, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Não foi possível criar o pacote em {$destino}.");
        }

        $zip->addFromString($base.'.pdf', $pdf);

        $disco = Storage::disk('local');
        $manifesto = [
            'dossie' => [
                'investigacao' => $investigacao->id,
                'caso' => $investigacao->nome,
                'alvo_raiz' => $investigacao->alvo_documento,
                'emitido_em' => $dados['emitidoEm'] ?? null,
                'hash_documento' => $dados['hashDoc'] ?? null,
                'arquivo' => $base.'.pdf',
                // O PDF também tem hash: sem ele, o manifesto certifica os anexos e deixa de fora
                // justamente a peça que os interpreta.
                'sha256' => hash('sha256', $pdf),
            ],
            'formatos' => [],
            'anexos' => [],
            'ausentes' => [],
        ];

        // 🔴 Os formatos derivados entram no manifesto em seção PRÓPRIA. Eles não são custódia —
        // são a mesma verdade em outra forma, gerada aqui. Misturá-los com os anexos faria um CSV
        // que este sistema acabou de escrever parecer documento recebido de origem.
        foreach ($this->formatos($dados, $base) as $nome => $conteudo) {
            if ($conteudo === null || $conteudo === '') {
                continue;
            }

            $zip->addFromString($nome, $conteudo);
            $manifesto['formatos'][] = [
                'arquivo' => $nome,
                'bytes' => strlen($conteudo),
                'sha256' => hash('sha256', $conteudo),
            ];
        }

        foreach (($dados['anexos'] ?? []) as $anexo) {
            $registro = [
                'numero' => $anexo['numero'],
                'titulo' => $anexo['titulo'],
                'origem' => $anexo['origem'],
                'documento' => $anexo['documento'],
                'sha256' => $anexo['sha256'],
                'bytes' => $anexo['bytes'],
            ];

            // ⚠️ Anexo que sumiu do disco fica no manifesto, na lista de AUSENTES. Tirá-lo faria a
            // numeração do Caderno C pular sem explicação, e "o anexo A-07 não existe" é
            // informação — pode ser expurgo de cota, pode ser arquivo perdido.
            if (! $anexo['existe'] || ! $disco->exists($anexo['path'])) {
                $manifesto['ausentes'][] = $registro + ['motivo' => 'arquivo não está mais no acervo desta conta'];

                continue;
            }

            $nome = 'anexos/'.$anexo['numero'].'-'.Str::slug(pathinfo($anexo['arquivo'], PATHINFO_FILENAME)).'.'.
                (pathinfo($anexo['arquivo'], PATHINFO_EXTENSION) ?: 'bin');

            $zip->addFile($disco->path($anexo['path']), $nome);
            $manifesto['anexos'][] = $registro + ['arquivo' => $nome];
        }

        $zip->addFromString('manifesto.json', (string) json_encode(
            $manifesto,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));

        // Conferência de linha de comando, sem depender de ler o JSON: `sha256sum -c SHA256SUMS`.
        $linhas = [];

        foreach ($manifesto['anexos'] as $anexo) {
            $linhas[] = $anexo['sha256'].'  '.$anexo['arquivo'];
        }

        foreach ($manifesto['formatos'] as $formato) {
            $linhas[] = $formato['sha256'].'  '.$formato['arquivo'];
        }

        array_unshift($linhas, $manifesto['dossie']['sha256'].'  '.$manifesto['dossie']['arquivo']);
        $zip->addFromString('SHA256SUMS', implode("\n", $linhas)."\n");

        $zip->addFromString('LEIA-ME.txt', $this->leiaMe($manifesto, $dados));

        $zip->close();

        return $destino;
    }

    /**
     * A mesma verdade em outras formas — cada uma para uma pessoa diferente.
     *
     * | Arquivo | Para quem |
     * |---|---|
     * | `apresentacao.pdf` | a reunião: A4 deitado, um slide por página |
     * | `dados/entidades.csv` + `dados/vinculos.csv` | i2 Analyst's Notebook, Maltego |
     * | `dados/grafo.json` | quem consome por API |
     * | `rede-completa.png` | a rede grande, sem o teto da página |
     * | `.docx` | o advogado que cola trecho na petição |
     *
     * ⚠️ Falha em um formato não derruba o pacote: o dossiê é o PDF, o resto é conveniência. Um
     * `.docx` que não gerou é um arquivo a menos no ZIP, não um dossiê perdido.
     *
     * @param  array<string,mixed>  $dados
     * @return array<string,string|null>
     */
    private function formatos(array $dados, string $base): array
    {
        $formatos = [];

        foreach ([
            'apresentacao.pdf' => fn () => PdfReport::renderPaisagem('reports.dossie-investigacao.apresentacao', $dados)->output(),
            'rede-completa.png' => fn () => $this->estrutura->png($dados),
            $base.'.docx' => fn () => $this->docx->gerar($dados),
        ] as $nome => $constroi) {
            try {
                $formatos[$nome] = $constroi();
            } catch (\Throwable $e) {
                Log::warning('Formato do dossiê não pôde ser gerado', ['arquivo' => $nome, 'erro' => $e->getMessage()]);
                $formatos[$nome] = null;
            }
        }

        try {
            $estruturado = $this->estrutura->gerar($dados);
            $formatos['dados/entidades.csv'] = $estruturado['entidades'];
            $formatos['dados/vinculos.csv'] = $estruturado['vinculos'];
            $formatos['dados/grafo.json'] = $estruturado['json'];
        } catch (\Throwable $e) {
            Log::warning('Export estruturado do dossiê falhou', ['erro' => $e->getMessage()]);
        }

        return $formatos;
    }

    /**
     * @param  array<string,mixed>  $manifesto
     * @param  array<string,mixed>  $dados
     */
    private function leiaMe(array $manifesto, array $dados): string
    {
        $anexos = count($manifesto['anexos']);
        $ausentes = count($manifesto['ausentes']);
        $emissor = PdfReport::emissor();

        return <<<TXT
        DOSSIÊ DE INVESTIGAÇÃO — PACOTE DE ANEXOS
        {$emissor}

        Caso ..............: {$manifesto['dossie']['caso']}
        Alvo-raiz .........: {$manifesto['dossie']['alvo_raiz']}
        Emitido em ........: {$manifesto['dossie']['emitido_em']}
        Documento .........: {$manifesto['dossie']['hash_documento']}

        CONTEÚDO
          {$manifesto['dossie']['arquivo']} — o relatório
          anexos/ — {$anexos} documento(s) original(is)
          manifesto.json — origem, tamanho e SHA-256 de cada peça
          SHA256SUMS — conferência por linha de comando

        COMO CONFERIR A INTEGRIDADE
          Descompacte e rode, na raiz do pacote:
              sha256sum -c SHA256SUMS
          Toda linha deve responder OK. Uma linha "FAILED" significa que aquele arquivo mudou
          depois de empacotado.

        O QUE O HASH PROVA, E O QUE NÃO PROVA
          Prova que o arquivo é byte a byte o que esta conta arquivou no dia da consulta.
          NÃO prova que a origem o emitiu: isso é o código de controle da certidão, impresso na
          ficha do documento no relatório.

        ANEXOS AUSENTES: {$ausentes}
          Anexo listado no relatório e ausente aqui continua no manifesto, com o motivo. A
          numeração do Caderno C nunca pula em silêncio.

        LIMITES DESTE DOSSIÊ
          Não é certidão, não prova titularidade e não afirma identidade de sócio com CPF
          mascarado. Cada ficha declara o que não afirma; a folha de cobertura declara o que não
          foi procurado — e "não procuramos" nunca é "não achamos".
        TXT;
    }
}
