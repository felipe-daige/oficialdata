<?php

namespace App\Services\Consultas\Tjba;

use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Support\Documento;

/**
 * Confere o PDF oficial do TJBA contra o que a API disse, ANTES de ele virar o documento do cliente.
 *
 * 🔴 **Por que existe.** A API e o PDF são duas saídas do mesmo tribunal, e a origem já provou que
 * erra em silêncio: no juizado de PJ ela IGNORA o modelo pedido e devolve o acervo cível como se
 * fosse o criminal (`TjbaJuizadoCriminalFonte`). Anexar um PDF que ninguém leu é assinar embaixo do
 * que ele disser. Aqui se lê o texto (`pdftotext`, feito no robô) e se exigem quatro coisas:
 *
 *  1. o NÚMERO da certidão que a API devolveu;
 *  2. o DOCUMENTO consultado, na máscara que o tribunal imprime;
 *  3. a NATUREZA, pelo título — a regex vem da fonte (`TjbaDistribuicaoFonteBase::natureza()`);
 *  4. o VEREDITO, com a grafia do tribunal.
 *
 * Qualquer falha devolve o motivo em português, e o documento NÃO é adotado.
 *
 * ⚠️ **As grafias do veredito, medidas em PDF real (2026-09-18), não em tooltip:**
 *  - negativa: "verifiquei NÃO CONSTAR" (1º grau) · "verifiquei NADA CONSTAR" (2º grau, juizado,
 *    insolvência) — o PDF quebra "NADA / CONSTAR" em duas linhas, por isso o espaço é `\s+`;
 *  - positiva: "verifiquei CONSTAR" (1º grau) · "FORAM APONTADOS possíveis recursos…" (2º grau).
 *
 * `CONSTAR` é comparado em MAIÚSCULAS e com diferença de caixa: a negativa criminal de 2º grau traz
 * "impede emissão de certidão positiva quando constar a distribuição…" — em minúsculas, e isso não
 * é veredito.
 */
class ConferenciaDocumentoTjba
{
    private const NEGATIVA = '/\b(?:N[ÃA]O|NADA)\s+CONSTAR\b/u';

    private const POSITIVA = '/(?:verifiquei\s+CONSTAR\b|FORAM\s+APONTADOS)/u';

    /** Onde mora o título: o cabeçalho do documento, antes do "CERTIFICO". */
    private const CABECALHO = 600;

    /**
     * @param  array{numero: string, documento: string, situacao: string, natureza: string}  $esperado
     * @return string|null o motivo da recusa, ou null quando o PDF confere
     */
    public function conferir(?string $texto, array $esperado): ?string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $texto));

        if ($texto === '') {
            return 'O PDF do TJBA veio sem texto legível, e um documento que ninguém leu não é anexado.';
        }

        if (! str_contains($texto, (string) $esperado['numero'])) {
            return "O PDF do TJBA não traz o número da certidão ({$esperado['numero']}).";
        }

        if (! $this->temDocumento($texto, (string) $esperado['documento'])) {
            return 'O PDF do TJBA foi emitido em nome de outro documento.';
        }

        $natureza = (string) ($esperado['natureza'] ?? '');
        $cabecalho = mb_substr($texto, 0, self::CABECALHO);

        if ($natureza !== '' && preg_match($natureza, $cabecalho) !== 1) {
            return 'O PDF do TJBA é de outra natureza de certidão — não é o documento pedido.';
        }

        $negativa = preg_match(self::NEGATIVA, $texto) === 1;
        $positiva = preg_match(self::POSITIVA, $texto) === 1;

        $esperaPositiva = (string) $esperado['situacao'] === TjbaCertidoesProvider::POSITIVA;

        if ($esperaPositiva && (! $positiva || $negativa)) {
            return 'A API do TJBA disse que CONSTA, e o PDF oficial não diz o mesmo.';
        }

        if (! $esperaPositiva && (! $negativa || $positiva)) {
            return 'A API do TJBA disse que NADA CONSTA, e o PDF oficial não diz o mesmo.';
        }

        return null;
    }

    /**
     * O documento aparece MASCARADO (51.093.616/0001-95, 084.036.521-78). Compara-se sem a máscara,
     * mas só contra sequências que TÊM a forma de CPF/CNPJ — nunca contra o texto inteiro colado,
     * onde 14 dígitos seguidos de um número CNJ de processo casariam por acaso.
     */
    private function temDocumento(string $texto, string $documento): bool
    {
        $alvo = Documento::normalizar($documento);

        preg_match_all(
            '/\b[0-9A-Z]{2}\.[0-9A-Z]{3}\.[0-9A-Z]{3}\/[0-9A-Z]{4}-\d{2}\b|\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/u',
            $texto,
            $achados,
        );

        foreach ($achados[0] as $mascarado) {
            if (Documento::normalizar($mascarado) === $alvo) {
                return true;
            }
        }

        return false;
    }
}
