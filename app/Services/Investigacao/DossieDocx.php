<?php

namespace App\Services\Investigacao;

use Illuminate\Support\Str;

/**
 * O dossiê em .docx — o formato de quem vai COLAR na petição.
 *
 * 🔴 Escrito à mão, em OOXML, e não com biblioteca. Um `.docx` é um zip com três XMLs; o texto do
 * dossiê é parágrafo e tabela, sem imagem, sem estilo condicional e sem numeração automática.
 * Trazer PHPWord (e as dezenas de dependências dele) para gerar isto seria pagar manutenção
 * permanente por uma conveniência de uma tarde.
 *
 * ⚠️ **Não é o relatório.** É o TEXTO do relatório: quem precisa da peça com hash, figura e
 * anexos usa o PDF. Aqui não há rodapé com hash em toda página — o Word repagina — então o
 * documento carrega o hash na abertura e diz, por escrito, que a versão de referência é o PDF.
 *
 * ⚠️ **O que sai daqui é editável, e é essa a intenção.** Por isso a advertência de integridade é o
 * primeiro parágrafo: um .docx alterado continua abrindo normalmente, e quem recebe precisa saber
 * qual das duas peças é a que se confere.
 */
final class DossieDocx
{
    /** @param  array<string,mixed>  $dados */
    public function gerar(array $dados): string
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'dossie').'.docx';
        $zip = new \ZipArchive;

        if ($zip->open($arquivo, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível montar o .docx.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rels());
        // ⚠️ Sem esta relação o Word abre o documento SEM os estilos — ou recusa o arquivo como
        // corrompido, dependendo da versão. `styles.xml` existir no zip não basta: a parte precisa
        // estar ligada ao `document.xml`.
        $zip->addFromString('word/_rels/document.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'.
            '</Relationships>');
        $zip->addFromString('word/styles.xml', $this->estilos());
        $zip->addFromString('word/document.xml', $this->documento($dados));
        $zip->close();

        $conteudo = (string) file_get_contents($arquivo);
        @unlink($arquivo);

        return $conteudo;
    }

    /** @param  array<string,mixed>  $dados */
    private function documento(array $dados): string
    {
        $investigacao = $dados['investigacao'];
        $corpo = [];

        $corpo[] = $this->paragrafo($investigacao->alvo_nome ?: $investigacao->alvo_documento, 'Titulo');
        $corpo[] = $this->paragrafo(
            'Dossiê de investigação · '.($investigacao->nome ?: 'Investigação '.$investigacao->id).
            ' · documento '.($dados['hashDoc'] ?? '').' · emitido em '.($dados['emitidoEm'] ?? ''),
            'Apoio',
        );
        $corpo[] = $this->paragrafo(
            'ESTA É A VERSÃO EDITÁVEL, feita para citação. A peça de referência é o PDF de mesmo '.
            'número, que carrega o hash em todas as páginas, a rede desenhada e os anexos com '.
            'SHA-256. Um .docx alterado abre normalmente e não denuncia a alteração: para conferir '.
            'integridade, use o pacote .zip.',
            'Aviso',
        );

        if (! empty($dados['leitura']['sumario'])) {
            $corpo[] = $this->paragrafo('Sumário executivo', 'Secao');
            $corpo[] = $this->paragrafo($dados['leitura']['sumario']);
            $corpo[] = $this->paragrafo(
                'Parágrafo redigido por IA ('.($dados['leitura']['modelo'] ?? '').') sobre os fatos '.
                'já apurados, sem consultar origem. Não é fonte.',
                'Apoio',
            );
        }

        $corpo[] = $this->paragrafo('O que foi investigado', 'Secao');
        $corpo[] = $this->tabela(
            ['#', 'Documento', 'Identificação', 'Bens', 'Processos', 'Consultas'],
            array_map(fn (array $ficha) => [
                (string) ($ficha['numero'] ?? ''),
                (string) ($ficha['documento_formatado'] ?? $ficha['documento']),
                (string) $ficha['rotulo'],
                (string) ($ficha['totais']['bens'] ?? 0),
                (string) ($ficha['totais']['processos'] ?? 0),
                (string) ($ficha['totais']['consultas'] ?? 0),
            ], $dados['fichas'] ?? []),
        );

        foreach (($dados['fichas'] ?? []) as $ficha) {
            $corpo = array_merge($corpo, $this->ficha($ficha));
        }

        if (! empty($dados['cronologia'])) {
            $corpo[] = $this->paragrafo('Cronologia', 'Secao');
            $corpo[] = $this->tabela(
                ['Quando', 'Natureza', 'O que', 'Documento'],
                array_map(fn (array $evento) => [
                    (string) $evento['quando'],
                    $evento['natureza'] === 'fato' ? 'Fato' : 'Descoberta',
                    trim($evento['titulo'].' — '.Str::limit((string) $evento['detalhe'], 90)),
                    (string) ($evento['documento'] ?? ''),
                ], $dados['cronologia']),
            );
            $corpo[] = $this->paragrafo(
                'Fato é quando a coisa aconteceu; descoberta é quando este acervo soube. Data de '.
                'consulta não é data de aquisição.',
                'Apoio',
            );
        }

        $corpo[] = $this->paragrafo('O que este levantamento não alcança', 'Secao');

        foreach (($dados['fichas'] ?? []) as $ficha) {
            $naoRodou = array_values(array_filter(
                $ficha['cobertura']['fontes'] ?? [],
                fn ($fonte) => ! ($fonte['ja_consultada'] ?? false),
            ));

            if ($naoRodou === []) {
                continue;
            }

            $corpo[] = $this->paragrafo(
                $ficha['rotulo'].' — não consultado: '.
                implode('; ', array_map(fn ($fonte) => (string) ($fonte['nome'] ?? ''), $naoRodou)).'.',
            );
        }

        $corpo[] = $this->paragrafo(
            'Base que não rodou não produziu resultado negativo — ela não produziu resultado nenhum. '.
            'Este documento não é certidão, não prova titularidade e não afirma identidade de sócio '.
            'com CPF mascarado.',
            'Aviso',
        );

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'.
            '<w:body>'.implode('', $corpo).'</w:body></w:document>';
    }

    /**
     * @param  array<string,mixed>  $ficha
     * @return list<string>
     */
    private function ficha(array $ficha): array
    {
        $lista = fn ($valor) => is_object($valor) && method_exists($valor, 'all') ? $valor->all() : (array) $valor;
        $bloco = [];

        $bloco[] = $this->paragrafo(
            'B'.($ficha['numero'] ?? '').' · '.$ficha['rotulo'].' — '.($ficha['documento_formatado'] ?? $ficha['documento']),
            'Secao',
        );

        $bens = $lista($ficha['bens'] ?? []);

        if ($bens !== []) {
            $bloco[] = $this->tabela(
                ['Bem', 'Identificador', 'Confiança', 'Fonte', 'Onde'],
                array_map(fn (array $bem) => [
                    (string) ($bem['tipo'] ?? ''),
                    (string) ($bem['identificador'] ?? $bem['descricao'] ?? ''),
                    (string) ($bem['confianca'] ?? ''),
                    (string) ($bem['fonte_rotulo'] ?? $bem['fonte'] ?? ''),
                    (string) ($bem['onde'] ?? ''),
                ], $bens),
            );
        }

        $processos = $lista($ficha['processos'] ?? []);

        if ($processos !== []) {
            $bloco[] = $this->tabela(
                ['Processo', 'Polo do alvo', 'Classe', 'Valor', 'Distribuição', 'Foro'],
                array_map(fn (array $processo) => [
                    (string) ($processo['numero'] ?? ''),
                    (string) ($processo['polo'] ?? '—'),
                    (string) ($processo['classe'] ?? ''),
                    (string) ($processo['valor'] ?? '—'),
                    (string) ($processo['distribuicao_em'] ?? '—'),
                    (string) ($processo['foro'] ?? ''),
                ], $processos),
            );
        }

        $certidoes = $lista($ficha['certidoes'] ?? []);

        if ($certidoes !== []) {
            $bloco[] = $this->tabela(
                ['Certidão', 'Emitida', 'Validade', 'Código de controle'],
                array_map(fn (array $certidao) => [
                    (string) ($certidao['orgao'] ?? $certidao['tipo'] ?? ''),
                    (string) ($certidao['emitida_em'] ?? '—'),
                    (string) ($certidao['validade_rotulo'] ?? '—'),
                    (string) ($certidao['codigo'] ?? '—'),
                ], $certidoes),
            );
        }

        foreach ($lista($ficha['correlacoes'] ?? []) as $correlacao) {
            $bloco[] = $this->paragrafo((string) ($correlacao['titulo'] ?? 'Correlação'), 'Apoio');
            $bloco[] = $this->paragrafo((string) ($correlacao['explica'] ?? ''));
            // A ressalva anda GRUDADA na correlação, no .docx também: separá-las é como o trecho
            // vira citação sem limite quando alguém copia só o parágrafo de cima.
            $bloco[] = $this->paragrafo('O que não afirma: '.(string) ($correlacao['nao_afirma'] ?? ''), 'Aviso');
        }

        return $bloco;
    }

    private function paragrafo(string $texto, string $estilo = 'Corpo'): string
    {
        return '<w:p><w:pPr><w:pStyle w:val="'.$estilo.'"/></w:pPr><w:r><w:t xml:space="preserve">'.
            $this->escapar($texto).'</w:t></w:r></w:p>';
    }

    /**
     * @param  list<string>  $cabecalho
     * @param  list<list<string>>  $linhas
     */
    private function tabela(array $cabecalho, array $linhas): string
    {
        $celula = fn (string $texto, bool $negrito) => '<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/></w:tcPr>'.
            '<w:p><w:pPr><w:pStyle w:val="Corpo"/></w:pPr><w:r>'.
            ($negrito ? '<w:rPr><w:b/></w:rPr>' : '').
            '<w:t xml:space="preserve">'.$this->escapar($texto).'</w:t></w:r></w:p></w:tc>';

        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';

        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $borda) {
            $xml .= '<w:'.$borda.' w:val="single" w:sz="4" w:color="D0D7E2"/>';
        }

        $xml .= '</w:tblBorders></w:tblPr>';
        $xml .= '<w:tr>'.implode('', array_map(fn ($t) => $celula($t, true), $cabecalho)).'</w:tr>';

        foreach ($linhas as $linha) {
            $xml .= '<w:tr>'.implode('', array_map(fn ($t) => $celula((string) $t, false), $linha)).'</w:tr>';
        }

        return $xml.'</w:tbl><w:p/>';
    }

    private function escapar(string $texto): string
    {
        // Caractere de controle em XML 1.0 não é escapável — ele invalida o documento inteiro, e o
        // Word recusa o arquivo sem dizer onde. Texto vindo de origem tem \x00-\x08 mais do que se
        // imagina.
        $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texto) ?? $texto;

        return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'.
            '<Default Extension="xml" ContentType="application/xml"/>'.
            '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'.
            '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'.
            '</Types>';
    }

    private function rels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'.
            '</Relationships>';
    }

    private function estilos(): string
    {
        $estilo = fn (string $id, string $nome, int $tamanho, bool $negrito, string $cor, int $antes) => '<w:style w:type="paragraph" w:styleId="'.$id.'">'.
            '<w:name w:val="'.$nome.'"/><w:pPr><w:spacing w:before="'.$antes.'" w:after="80"/></w:pPr>'.
            '<w:rPr>'.($negrito ? '<w:b/>' : '').'<w:color w:val="'.$cor.'"/><w:sz w:val="'.($tamanho * 2).'"/></w:rPr>'.
            '</w:style>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'.
            $estilo('Titulo', 'Título', 20, true, '1E4679', 0).
            $estilo('Secao', 'Seção', 13, true, '1E4679', 320).
            $estilo('Corpo', 'Corpo', 10, false, '0F172A', 0).
            $estilo('Apoio', 'Apoio', 8, false, '64748B', 0).
            $estilo('Aviso', 'Aviso', 9, true, '92400E', 160).
            '</w:styles>';
    }
}
