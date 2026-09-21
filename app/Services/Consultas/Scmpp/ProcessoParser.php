<?php

namespace App\Services\Consultas\Scmpp;

/** Allowlist de dados públicos do contrato MNI 2.2.2 publicado pelo TJPR. */
class ProcessoParser
{
    public function parse(string $corpo, string $numero): ?array
    {
        if (stripos($corpo, '<!DOCTYPE') !== false || stripos($corpo, '<!ENTITY') !== false) {
            return null;
        }
        $xml = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $ok = $xml->loadXML($corpo, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        if (! $ok) {
            return null;
        }
        $xp = new \DOMXPath($xml);
        $xp->registerNamespace('soap', 'http://schemas.xmlsoap.org/soap/envelope/');
        $xp->registerNamespace('mni', 'http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/');
        $xp->registerNamespace('tip', 'http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2');
        $xp->registerNamespace('int', 'http://www.cnj.jus.br/intercomunicacao-2.2.2');
        $base = '/soap:Envelope/soap:Body/mni:consultarProcessoResposta';
        if (! in_array($xp->evaluate('string('.$base.'/tip:sucesso)'), ['true', '1'], true)) {
            return null;
        }
        $processo = $xp->query($base.'/tip:processo')->item(0);
        $dados = $processo ? $xp->query('int:dadosBasicos', $processo)->item(0) : null;
        if (! $dados instanceof \DOMElement
            || preg_replace('/\D/', '', $dados->getAttribute('numero')) !== $numero
            || $dados->getAttribute('nivelSigilo') !== '0') {
            return null;
        }

        $registro = [
            'processo' => $numero,
            'classe' => $dados->getAttribute('classeProcessual'),
            'vara' => $xp->evaluate('string(int:orgaoJulgador/@nomeOrgao)', $dados),
            'juiz' => $xp->evaluate('string(int:magistradoAtuante)', $dados),
            'distribuicao' => $this->data($dados->getAttribute('dataAjuizamento')),
            'ultimas_movimentacoes' => [],
            'partes_rotulos' => [],
            'origem_sistema' => 'SCMPP/Projudi',
            // O serviço entrega movimentos públicos. Ausência de corte explícito não prova que
            // todos os atos (inclusive restritos) tenham sido fornecidos.
            'ressalva_origem' => 'Movimentações públicas fornecidas pelo SCMPP/Projudi; peças e atos restritos não estão incluídos.',
        ];
        $valor = $xp->evaluate('string(int:valorCausa)', $dados);
        if (is_numeric($valor)) {
            $registro['normalizado_valor_acao'] = (float) $valor;
        }
        $assuntos = [];
        foreach ($xp->query('int:assunto', $dados) as $assunto) {
            $local = $xp->evaluate('string(int:assuntoLocal/@descricao)', $assunto);
            $codigo = $xp->evaluate('string(int:codigoNacional)', $assunto);
            $assuntos[] = $local !== '' ? $local : ($codigo !== '' ? 'Código CNJ '.$codigo : '');
        }
        $registro['assunto'] = implode('; ', array_filter($assuntos));

        foreach ($xp->query('int:polo', $dados) as $polo) {
            $rotulo = match ($polo->getAttribute('polo')) {
                'AT' => 'polo_ativo', 'PA' => 'polo_passivo', default => 'outros_interessados',
            };
            foreach ($xp->query('int:parte', $polo) as $parte) {
                $nome = $xp->evaluate('string(int:pessoa/@nome)', $parte);
                if ($nome === '') {
                    continue;
                }
                $advogados = [];
                foreach ($xp->query('int:advogado', $parte) as $advogado) {
                    $advogados[] = trim($advogado->getAttribute('nome').' '.$advogado->getAttribute('inscricao'));
                }
                $registro[$rotulo][] = $nome.($advogados ? ' Advogado: '.implode('; ', $advogados) : '');
                $registro['partes_rotulos'][] = $rotulo;
            }
        }
        $registro['partes_rotulos'] = array_values(array_unique($registro['partes_rotulos']));
        foreach ($xp->query('int:movimento', $processo) as $movimento) {
            if ((int) $movimento->getAttribute('nivelSigilo') > 0) {
                continue;
            }
            $data = $this->data($movimento->getAttribute('dataHora'));
            $texto = $xp->evaluate('string(int:movimentoLocal/@descricao)', $movimento);
            $codigo = $xp->evaluate('string(int:movimentoNacional/@codigoNacional)', $movimento);
            // Resolução TJPR 532-OE, art. 5º §6º: complementos permanecem ocultos
            // na consulta pública automatizada, mesmo quando enviados pela origem.
            if ($texto === '' && $codigo !== '') {
                $texto = 'Movimento CNJ '.$codigo;
            }
            $texto = trim($texto);
            if ($data === '' || $texto === '') {
                // Não entregar sucesso com evento silenciosamente descartado por parser.
                return null;
            }
            $registro['ultimas_movimentacoes'][] = ['data' => $data, 'movimento' => $texto,
                '_ordem' => $movimento->getAttribute('dataHora')];
        }

        usort($registro['ultimas_movimentacoes'], fn (array $a, array $b) => strcmp($b['_ordem'], $a['_ordem']));
        foreach ($registro['ultimas_movimentacoes'] as &$movimento) {
            unset($movimento['_ordem']);
        }
        unset($movimento);

        return $registro;
    }

    private function data(string $data): string
    {
        if (! preg_match('/^(\d{4})(\d{2})(\d{2})(?:\d{6})?$/D', $data, $m)
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }

        return $m[3].'/'.$m[2].'/'.$m[1];
    }
}
