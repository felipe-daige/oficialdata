<?php

namespace App\Support\Documento;

use App\Support\Ficha\MarcaFicha;
use App\Support\Marca;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Código de conferência pública dos relatórios em PDF — o QR do rodapé e a página `/v/{codigo}`.
 *
 * ## Por que não tem tabela
 *
 * O código é **autocontido e assinado**, não uma chave de banco. Ele carrega o tipo do documento,
 * o hash de integridade (o mesmo `PdfReport::hashDocumento()` já impresso no rodapé) e a data de
 * emissão; a autenticidade vem de um HMAC com a `APP_KEY`. Quem confere não precisa que a gente
 * tenha guardado nada — precisa saber que **aquele código saiu daqui** e a que documento se refere.
 *
 * Isso evita criar tabela nova (o projeto proíbe migration nova) e evita que o PDF fique
 * dependendo de uma linha que pode ser apagada por LGPD depois. O preço é não haver revogação:
 * um código válido continua válido. Para o uso real — provar que o relatório não foi forjado nem
 * teve número alterado — a troca compensa.
 *
 * ## Formato
 *
 *     {tipo}-{hash}-{aaaammdd}-{assinatura}
 *     bi-A1B2C3D4E5F6-20260820-3f9c1a2b7d
 *
 * O separador é `-` para o código caber cru na URL, sem base64: QR menor e o código continua
 * legível/digitável se o cliente preferir teclar em vez de escanear.
 */
final class Conferencia
{
    /** Bytes do HMAC truncado. 10 hex = 40 bits: forjar exige ~5·10^11 tentativas contra o servidor. */
    private const TAMANHO_ASSINATURA = 10;

    /** Tipos aceitos → rótulo mostrado na página pública. Slug curto porque entra no QR. */
    public const TIPOS = [
        'bi' => 'BI Fiscal: Relatório Executivo',
        'lote' => 'Resultado da consulta em lote',
        'res' => 'Resultado da consulta',
        'part' => 'Dossiê do participante',
        'cli' => 'Dossiê do cliente',
        'clr' => 'Clearance de documentos fiscais',
        'cat' => 'Catálogo de itens',
        'proc' => 'Relatório processual',
        'doc' => 'Relatório',
        'rel' => 'Relatório de pessoa ou empresa',
        'caso' => 'Dossiê do Caso',
        'calc' => 'Memória de cálculo',
        'custo' => 'Custo do processo',
    ];

    /** Monta o código assinado de um documento. */
    public static function codigo(string $tipo, string $hash, ?CarbonImmutable $emitidoEm = null): string
    {
        $tipo = self::normalizarTipo($tipo);
        $hash = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $hash) ?? '');
        $data = ($emitidoEm ?? CarbonImmutable::now())->format('Ymd');

        $corpo = $tipo.'-'.$hash.'-'.$data;

        return $corpo.'-'.self::assinar($corpo);
    }

    /**
     * URL pública completa que vai dentro do QR. PDF da Ficha do Imóvel confere no endereço dela (Felipe, 16/12/2026), que
     * pergunta a este app: quem assina e quem confere é sempre a OficialData. O domínio é fixo porque o PDF é montado aqui,
     * onde FICHA_URL pode estar vazia.
     */
    public static function url(string $tipo, string $hash, ?CarbonImmutable $emitidoEm = null, bool $ficha = false): string
    {
        $caminho = 'v/'.self::codigo($tipo, $hash, $emitidoEm);

        return $ficha ? 'https://'.MarcaFicha::DOMINIO.'/'.$caminho : Marca::url($caminho);
    }

    /**
     * Valida a assinatura e devolve o que o código afirma. `null` = código adulterado ou malformado.
     *
     * @return array{tipo: string, rotulo: string, hash: string, emitido_em: CarbonImmutable}|null
     */
    public static function verificar(string $codigo): ?array
    {
        $partes = explode('-', trim($codigo));
        if (count($partes) !== 4) {
            return null;
        }

        [$tipo, $hash, $data, $assinatura] = $partes;
        $corpo = $tipo.'-'.$hash.'-'.$data;

        // `hash_equals` porque comparação de string curta vaza tempo e a assinatura é o único
        // segredo em jogo aqui.
        if (! hash_equals(self::assinar($corpo), strtolower($assinatura))) {
            return null;
        }

        $emitidoEm = CarbonImmutable::canBeCreatedFromFormat($data, 'Ymd')
            ? CarbonImmutable::createFromFormat('Ymd', $data)->startOfDay()
            : null;

        if ($emitidoEm === null || ! array_key_exists($tipo, self::TIPOS)) {
            return null;
        }

        return [
            'tipo' => $tipo,
            'rotulo' => self::TIPOS[$tipo],
            'hash' => strtoupper($hash),
            'emitido_em' => $emitidoEm,
        ];
    }

    private static function assinar(string $corpo): string
    {
        return substr(hash_hmac('sha256', $corpo, self::chave()), 0, self::TAMANHO_ASSINATURA);
    }

    /**
     * Deriva a chave da `APP_KEY` em vez de usá-la crua: se um código vazado virasse oráculo, o
     * ataque ficaria contido neste uso e não tocaria sessão nem cookie criptografado.
     */
    private static function chave(): string
    {
        $appKey = (string) config('app.key');

        if ($appKey === '') {
            // Sem APP_KEY o HMAC vira constante pública e o código deixa de provar qualquer coisa.
            Log::warning('Conferencia: APP_KEY vazia, código de conferência não é confiável.');
        }

        return hash_hmac('sha256', 'documento-conferencia', $appKey);
    }

    private static function normalizarTipo(string $tipo): string
    {
        $tipo = strtolower(preg_replace('/[^a-zA-Z]/', '', $tipo) ?? '');

        return array_key_exists($tipo, self::TIPOS) ? $tipo : 'doc';
    }
}
