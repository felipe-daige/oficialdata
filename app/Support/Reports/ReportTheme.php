<?php

namespace App\Support\Reports;

use App\Support\CertidaoBadge;
use App\Support\Marca;

/**
 * Tokens de identidade visual dos relatórios (PDF + XLSX).
 * Fonte única de cores/marca — alinhada ao design system DANFE e ao CertidaoBadge.
 */
final class ReportTheme
{
    public const OK = '#047857';

    // amber-700: com texto branco no badge, o #d97706 (amber-600) ficava claro demais e
    // com contraste borderline; #b45309 lê bem em tela e impresso.
    public const ALERTA = '#b45309';

    public const IRREGULAR = '#dc2626';

    public const NEUTRO = '#9ca3af';

    public const NAO_ENCONTRADA = '#6b7280';

    public const OUTRO = '#374151';

    /** Caminho do ícone embutido no header dos relatórios. */
    private const LOGO_PATH = 'binary_files/logo/oficialdata-icon-512.png';

    public static function brandName(): string
    {
        return Marca::nome();
    }

    /**
     * Resolve status operacional/cadastral → hex. Reproduz fielmente o mapeamento
     * que vivia inline no blade (sem regressão) e delega o desconhecido ao
     * CertidaoBadge (semântica de certidão).
     */
    public static function statusHex(?string $status): string
    {
        $s = mb_strtoupper(trim((string) $status));

        return match ($s) {
            'ATIVA', 'REGULAR', 'NEGATIVA', 'OK', 'HABILITADO', 'SUCESSO' => self::OK,
            'SUSPENSA', 'EM ANALISE', 'EM ANÁLISE', 'PROCESSANDO' => self::ALERTA,
            'BAIXADA', 'INAPTA', 'IRREGULAR', 'POSITIVA', 'ERRO', 'TIMEOUT', 'RESTRITO' => self::IRREGULAR,
            '' => self::NEUTRO,
            default => CertidaoBadge::classificar($status)['hex'],
        };
    }

    /** Cor da classificação de risco (baixo→crítico). */
    public static function riscoHex(?string $classificacao): string
    {
        return match (mb_strtolower(trim((string) $classificacao))) {
            'baixo' => self::OK,
            'medio', 'médio' => self::ALERTA,
            'alto' => self::IRREGULAR,
            'critico', 'crítico' => '#b91c1c',
            default => self::NEUTRO,
        };
    }

    /** Cor informativa para regime tributário em fichas cadastrais. */
    public static function regimeHex(?string $regime): string
    {
        $r = mb_strtoupper(trim((string) $regime));

        return match (true) {
            $r === '', $r === '—', str_contains($r, 'NÃO CONSULTADO'), str_contains($r, 'NAO CONSULTADO') => self::NEUTRO,
            str_contains($r, 'SIMPLES') || str_contains($r, 'MEI') => '#0f766e',
            str_contains($r, 'PRESUMIDO') => self::ALERTA,
            str_contains($r, 'REAL') => self::OUTRO,
            str_contains($r, 'NÃO INFORMADO') || str_contains($r, 'NAO INFORMADO') => '#6b7280',
            default => '#6b7280',
        };
    }

    /** Logo como data-URI base64 para embed no dompdf (isRemoteEnabled=false). */
    public static function logoBase64(): ?string
    {
        $path = public_path(self::LOGO_PATH);

        if (! is_file($path)) {
            return null;
        }

        $bin = @file_get_contents($path);

        if ($bin === false) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bin);
    }
}
