<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento;

class SpCertidaoMobiliariaProvider extends SpDucProvider
{
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = (string) ($params['documento'] ?? '');
        if (! preg_match('/^(?:\d{11}|\d{14})$/D', $documento)) {
            return $this->falha('fatal', 400, 'Informe CPF ou CNPJ em dígitos.');
        }

        return $this->solicitar($documento, ['municipio' => 'São Paulo', 'uf' => 'SP']);
    }

    protected function iniciar(string $identificador): array
    {
        return $this->rpa->spCertidaoMobiliaria($identificador);
    }

    protected function traduzir(array $resposta, string $identificador, array $contexto): RespostaProvider
    {
        $estado = $resposta['estado'] ?? null;
        $mensagem = trim((string) ($resposta['mensagem'] ?? ''));
        if ($estado === 'VAZIO') {
            if (preg_match('/solicita[çc][ãa]o de an[áa]lise|an[áa]lise de d[ée]bitos aberta/iu', $mensagem)) {
                return new RespostaProvider('sucesso', 200, $contexto + ['status' => 'INDETERMINADO', 'mensagem' => $mensagem], $mensagem, false, 0.0, origemRespondeu: true);
            }
            if (preg_match('/sem cadastro|n[ãa]o cadastrad|cadastro inexistente/iu', $mensagem)) {
                return new RespostaProvider('nao_encontrado', 200, $contexto + ['mensagem' => $mensagem], $mensagem, false, 0.0, origemRespondeu: true);
            }
        }

        $bytes = base64_decode((string) ($resposta['pdfBase64'] ?? ''), true) ?: '';
        $texto = (string) ($resposta['texto'] ?? '');
        if ($estado !== 'SUCESSO' || ! str_starts_with($bytes, '%PDF') || ! self::confere($texto, $identificador)) {
            return $this->falha('retry', (int) ($resposta['http'] ?? 0), 'Não foi possível confirmar a certidão mobiliária do contribuinte.');
        }

        // Campos comuns do DUC. O formato da CTM ainda aguarda prova real.
        $pdf = CertidaoImovelSpDocumento::deTexto($texto);
        $regular = $pdf->situacao() === 'REGULAR' || preg_match('/^\h*Situa[çc][ãa]o:\h*REGULAR\.?\h*$/imu', $texto);

        return new RespostaProvider('sucesso', 200, $contexto + [
            'status' => $regular ? 'Negativa' : 'INDETERMINADO',
            'numero_controle' => $pdf->numero(),
            'chave_autenticidade' => $pdf->codigoAutenticidade(),
            'emissao_data' => $pdf->emissao(),
            'data_validade' => $pdf->validade(),
            'certidao_pdf_base64' => base64_encode($bytes),
            'certidao_pdf_sha256' => hash('sha256', $bytes),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private static function confere(string $texto, string $documento): bool
    {
        $cpf = strlen($documento) === 11;
        if (preg_match_all('~^\h*(CPF|CNPJ)(?:\h*\(?Raiz\)?)?\h*:\h*([^\r\n]*)~imu', $texto, $m) !== 1
            || strtoupper($m[1][0]) !== ($cpf ? 'CPF' : 'CNPJ')) {
            return false;
        }

        $padrao = $cpf ? '\d{3}\.?\d{3}\.?\d{3}-?\d{2}' : '\d{2}\.?\d{3}\.?\d{3}(?:/?\d{4}-?\d{2})?';
        if (! preg_match('~^'.$padrao.'$~D', trim($m[2][0]))) {
            return false;
        }

        $lido = preg_replace('/\D/', '', $m[2][0]);

        return $cpf ? $lido === $documento : substr($lido, 0, 8) === substr($documento, 0, 8);
    }
}
