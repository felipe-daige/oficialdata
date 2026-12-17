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
            if (in_array($resposta['motivo'] ?? null, ['RECUSA_CTM', 'TITULAR_NAO_CONFIRMADO'], true)) {
                $contagens = [];
                if ($resposta['motivo'] === 'RECUSA_CTM') {
                    foreach (['ccm_pendentes', 'debitos_pendentes'] as $campo) {
                        $contagens[$campo] = (int) ($resposta['contagens'][$campo] ?? 0);
                    }
                }

                return new RespostaProvider('sucesso', 200, $contexto + [
                    'status' => array_sum($contagens) > 0 ? 'Positiva' : 'INDETERMINADO',
                    'emitida' => false,
                    'mensagem' => $mensagem,
                    'contagens' => $contagens,
                ], $mensagem, false, 0.0, origemRespondeu: true);
            }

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

        $pdf = CertidaoImovelSpDocumento::deTexto($texto);
        preg_match('/Certidão Número:\h*(\d+\h*-\h*\d{4})/iu', $texto, $numero);
        preg_match('/Código de Autenticidade:\h*([A-Z0-9]+)/iu', $texto, $codigo);
        preg_match('/^\h*Contribuinte:\h*(.+)$/imu', $texto, $nome);
        [$status, $complemento] = self::situacao($texto);

        return new RespostaProvider('sucesso', 200, $contexto + [
            'emitida' => true,
            'status' => $status,
            'mensagem' => $complemento,
            'contribuinte' => isset($nome[1]) ? trim($nome[1]) : null,
            'numero_controle' => $numero[1] ?? null,
            'chave_autenticidade' => $codigo[1] ?? null,
            'emissao_data' => $pdf->emissao(),
            'data_validade' => $pdf->validade(),
            'certidao_pdf_base64' => base64_encode($bytes),
            'certidao_pdf_sha256' => hash('sha256', $bytes),
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    private static function situacao(string $texto): array
    {
        $linha = preg_replace('/\s+/u', ' ', $texto);
        if (! preg_match('/presente data é:\s*REGULAR\.\s*(.*?)(?=A aceitação desta certidão|Certidão expedida com base|Certidão emitida às|Código de Autenticidade:|$)/iu', $linha, $m)) {
            return ['INDETERMINADO', null];
        }

        $complemento = trim($m[1]);
        if ($complemento === '') {
            return ['Negativa', null];
        }

        $efeitoNegativo = preg_match('/^Certidão positiva com efeitos de negativa emitida nos termos do artigo 151\b/iu', $complemento)
            || preg_match('/^Certificamos que o contribuinte possui créditos tributários que não constituem óbice para a certidão positiva com efeitos de negativa/iu', $complemento)
            || preg_match('/^Certificamos que constam autos de infração inscritos em dívida ativa que não constituem óbice para a expedição da CPD-EN/iu', $complemento);

        return [$efeitoNegativo ? 'Positiva com efeito de negativa' : 'INDETERMINADO', $complemento];
    }

    private static function confere(string $texto, string $documento): bool
    {
        if (preg_match_all('~^\h*CPF/CNPJ(?:\h+Raiz)?\h*:\h*([0-9./-]+)\h*$~imu', $texto, $m) !== 1) {
            return false;
        }

        $lido = preg_replace('/\D/', '', $m[1][0]);
        if (strlen($documento) === 11) {
            return $lido === $documento;
        }

        return in_array(strlen($lido), [8, 14], true) && substr($lido, 0, 8) === substr($documento, 0, 8);
    }
}
