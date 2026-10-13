<?php

namespace App\Support;

/** Apresentação comercial; não altera contratos, provas ou identidade interna da origem. */
final class RegistroImoveisApresentacao
{
    public static function fonte(string $chave): bool
    {
        return config('orgaos.por_fonte.'.$chave) === 'onr';
    }

    public static function marca(): array
    {
        return ['nome' => 'Registro de Imóveis', 'site' => null, 'logo' => null, 'logo_fundo' => null];
    }

    public static function slug(string $chave): string
    {
        return match ($chave) {
            'onr_mapa_registro' => 'cartorio-imovel-rural',
            'pesquisa_previa_bens' => 'pesquisa-previa-bens',
            'registradores_matricula' => 'visualizacao-matricula',
            'registradores_certidao' => 'certidao-inteiro-teor',
            default => $chave,
        };
    }

    /** Mensagens públicas, inclusive erros antigos persistidos e retornados pelo provedor. */
    public static function texto(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }

        $texto = preg_replace('~https?://[^\s<>"\x27]*(?:onr\.org\.br|ridigital\.org\.br|registradores\.org\.br)[^\s<>"\x27]*~i', 'o serviço de registro de imóveis', $texto) ?? $texto;

        $texto = str_ireplace(
            ['Registradores/ONR', 'RI Digital / ONR', 'RI Digital/ONR', 'Operador Nacional do Registro de Imóveis (ONR)', 'RI Digital', 'onr_mapa_registro', 'rpa_onr', 'rpa_ridigital_vm', 'rpa_ridigital_certidao'],
            'serviço de registro de imóveis',
            $texto,
        );

        return preg_replace('/\bONR\b/i', 'serviço de registro de imóveis', $texto) ?? $texto;
    }
}
