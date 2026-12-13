<?php

namespace App\Support;

/** Apresentação comercial; não altera contratos, provas ou identidade interna da origem. */
final class RegistroImoveisApresentacao
{
    public const PRAZO_PREVIA = 'A busca é automática e pode responder no fim de semana, conforme a disponibilidade das bases dos cartórios.';

    public const PRAZO_VISUALIZACAO = 'A imagem pode ser entregue no fim de semana, quando estiver disponível na base do cartório.';

    public const PRAZO_CERTIDAO = 'A emissão segue o prazo em dias ou horas úteis da serventia. Fins de semana e feriados sem expediente ficam fora da contagem.';

    public const PRAZO_PROTOCOLO = 'A análise e os atos do cartório seguem os prazos úteis da serventia.';

    public static function fonte(string $chave): bool
    {
        return config('orgaos.por_fonte.'.$chave) === 'onr';
    }

    public static function marca(): array
    {
        return ['nome' => 'Registro de Imóveis', 'site' => null, 'logo' => null, 'logo_fundo' => null];
    }

    /**
     * Mesma apresentação, com o símbolo do ONR — só nas specs da API (12/11/2026, pedido do
     * Felipe): os cartões da referência e o cabeçalho do contrato pedem marca oficial. O nome
     * continua "Registro de Imóveis"; tela de consulta e vitrine seguem com {@see marca()}.
     */
    public static function marcaApi(): array
    {
        return ['logo' => config('orgaos.marcas.onr.logo')] + self::marca();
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
