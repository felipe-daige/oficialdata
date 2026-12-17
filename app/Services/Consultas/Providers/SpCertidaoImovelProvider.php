<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento;
use Illuminate\Support\Facades\Log;

/**
 * Certidão de IPTU de São Paulo ("Certidão Conjunta de Débitos de Tributos Imobiliários"), pelo
 * formulário ANÔNIMO do DUC, via robô (`/sp-iptu/certidao`, Chrome honesto com a aba viva).
 *
 * Medido em 27/11/2026 com emissão real (nº 0002665489-2026). Contrato:
 * `docs/provedores/prefeituras/sp-certidao-imovel.md`. Cada emissão passa por dois captchas de
 * imagem que este provider resolve no 2Captcha e devolve ao robô:
 *  - `form`: o do formulário, 4 caracteres;
 *  - `f5`: o desafio de imagem da F5 depois do Emitir, 6 caracteres. Aparece para QUALQUER
 *    visitante (o Felipe viu o mesmo no navegador de casa), não só para o nosso IP.
 * O CapSolver errou letras nos dois; o 2Captcha (com tamanho e maiúsculas) acertou.
 *
 * 🔴 A F5 da Prodam pune insistência (Ruling M do DUC). Por isso: teto por tipo de captcha, teto de
 * emissões por hora, leitura de tamanho errado nunca enviada, e nada de reabrir a aba dentro da
 * mesma consulta. O que sobrar vira `retry` sem cobrança.
 */
class SpCertidaoImovelProvider extends SpDucProvider
{
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $sql = preg_replace('/\D/', '', (string) ($params['inscricao'] ?? '')) ?? '';
        $contexto = [
            'inscricao' => trim((string) ($params['inscricao_informada'] ?? '')) ?: $sql,
            'municipio' => trim((string) ($params['municipio'] ?? '')) ?: 'São Paulo',
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))) ?: 'SP',
        ];

        if (strlen($sql) !== 11) {
            return $this->falha('fatal', 400, 'Consulta sem o SQL do imóvel (11 dígitos).');
        }

        return $this->solicitar($sql, $contexto);
    }

    protected function iniciar(string $identificador): array
    {
        return $this->rpa->spIptuCertidao($identificador);
    }

    /** @param array<string, string> $contexto */
    protected function traduzir(array $resposta, string $sql, array $contexto): RespostaProvider
    {
        $estado = (string) ($resposta['estado'] ?? '');

        if ($estado === 'VAZIO') {
            $mensagem = trim((string) ($resposta['mensagem'] ?? ''));

            // SP não emite certidão positiva pela internet: a tela "Não foi possivel emitir a
            // certidão... O débito pode estar no SQL informado ou no SQL ascendente" (medida em
            // 28/11/2026) é a resposta sobre ESTE imóvel. Resposta conclusiva, sem documento.
            if (($resposta['motivo'] ?? null) === 'DEBITO') {
                return new RespostaProvider('sucesso', 200, $contexto + [
                    'emitida' => false,
                    'status' => 'Positiva',
                    'mensagem' => $mensagem,
                ], $mensagem, billable: false, price: 0.0, origemRespondeu: true);
            }

            // Medidos em 28/11/2026: "SQL informado não existe na Base" (dígito certo, lote que não
            // existe) e "Setor Quadra Lote informado incorretamente" (dígito errado; a fonte já
            // recusa antes, mas o diálogo diz o mesmo: não há imóvel com este SQL).
            if (preg_match('/n[ãa]o (encontrad|localizad|cadastrad|existe)|inexistente|informado incorretamente/iu', $mensagem) === 1) {
                return new RespostaProvider('nao_encontrado', 200, $contexto + ['mensagem' => $mensagem], $mensagem,
                    billable: false, price: 0.0, origemRespondeu: true);
            }

            // A prefeitura respondeu sobre ESTE SQL com uma frase que não conhecemos: repetir dá o
            // mesmo, e a recusa de um alvo não pode votar como queda e derrubar a fonte para as
            // outras cidades.
            return $this->falha('retry', 200, $mensagem !== ''
                ? "A Prefeitura de São Paulo não emitiu a certidão: {$mensagem}"
                : 'A Prefeitura de São Paulo não emitiu a certidão e não disse o motivo.',
                origemRespondeu: true, semRetentativa: true);
        }

        if ($estado !== 'SUCESSO') {
            Log::info('sp_certidao_anonima: robô sem certidão', ['codigo' => $resposta['codigo'] ?? null]);

            return $this->falha('retry', (int) ($resposta['http'] ?? 0), 'O robô da certidão de São Paulo não concluiu a emissão. A certidão será tentada de novo.');
        }

        $bytes = base64_decode((string) ($resposta['pdfBase64'] ?? ''), true) ?: '';

        // `%PDF` separa documento de página de erro: HTML gravado como certidão seria papel falso.
        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', 200, 'A Prefeitura de São Paulo concluiu a emissão, mas o arquivo da certidão não veio.');
        }

        $documento = CertidaoImovelSpDocumento::deTexto((string) ($resposta['texto'] ?? ''));

        // 🔴 Documento de outro imóvel nunca é entregue: o comprador levaria a certidão do vizinho.
        if ($documento->sql() !== $sql) {
            Log::warning('sp_certidao_anonima: certidão de outro SQL', ['pedido' => $sql, 'documento' => $documento->sql()]);

            return $this->falha('retry', 200, 'A certidão devolvida pela Prefeitura de São Paulo é de outro imóvel (SQL diferente).');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $documento->situacao() === 'REGULAR' ? 'Negativa' : null,
                'numero_certidao' => $documento->numero(),
                'codigo_autenticidade' => $documento->codigoAutenticidade(),
                'emissao_data' => $documento->emissao(),
                'data_validade' => $documento->validade(),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $documento->texto(),
            ],
            billable: false,
            price: 0.0,
            origemRespondeu: true,
        );
    }
}
