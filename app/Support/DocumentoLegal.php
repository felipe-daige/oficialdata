<?php

namespace App\Support;

use App\Models\ConsentLog;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Registro único dos documentos legais (Termos de Uso e Política de Privacidade).
 *
 * Antes, cada tela decidia sozinha onde estava o texto, qual versão exibir e qual
 * coluna do titular carimbar — signup, interstitial de re-aceite e centro de
 * privacidade repetiam a mesma tabela de-para em três lugares. Aqui fica o mapa:
 * slug -> título, texto, versão vigente, coluna do `users` e tipo na trilha.
 *
 * O TEXTO vive em `resources/views/legal/conteudo/{slug}.blade.php` — sem chrome,
 * sem CTA, sem breadcrumb. A página pública (`/termos`, `/privacidade`) e o leitor
 * em modal dentro do app incluem o MESMO parcial, então não existe versão do texto
 * que só uma das duas superfícies enxerga.
 */
final class DocumentoLegal
{
    public const TERMOS = 'termos';

    public const PRIVACIDADE = 'privacidade';

    /**
     * @var array<string, array<string, string>>
     */
    private const MAPA = [
        self::TERMOS => [
            'titulo' => 'Termos de Uso',
            'resumo' => 'Condições gerais para uso das páginas públicas, canais de contato e plataforma.',
            'view' => 'legal.conteudo.termos',
            'rota_publica' => 'termos',
            'config_versao' => 'legal.terms_version',
            'config_vigencia' => 'legal.terms_vigente_desde',
            'config_novidades' => 'legal.terms_novidades',
            'coluna_versao' => 'terms_version',
            'tipo_consent' => ConsentLog::TIPO_TERMOS,
        ],
        self::PRIVACIDADE => [
            'titulo' => 'Política de Privacidade',
            'resumo' => 'Como tratamos dados pessoais nos canais públicos e interações comerciais da OficialData.',
            'view' => 'legal.conteudo.privacidade',
            'rota_publica' => 'privacidade',
            'config_versao' => 'legal.privacy_version',
            'config_vigencia' => 'legal.privacy_vigente_desde',
            'config_novidades' => 'legal.privacy_novidades',
            'coluna_versao' => 'privacy_version',
            'tipo_consent' => ConsentLog::TIPO_PRIVACIDADE,
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function slugs(): array
    {
        return array_keys(self::MAPA);
    }

    public static function existe(string $slug): bool
    {
        return isset(self::MAPA[$slug]);
    }

    /**
     * @return array<string, string>
     */
    public static function meta(string $slug): array
    {
        if (! self::existe($slug)) {
            throw new \InvalidArgumentException("Documento legal desconhecido: {$slug}");
        }

        return self::MAPA[$slug];
    }

    public static function titulo(string $slug): string
    {
        return self::meta($slug)['titulo'];
    }

    public static function resumo(string $slug): string
    {
        return self::meta($slug)['resumo'];
    }

    public static function view(string $slug): string
    {
        return self::meta($slug)['view'];
    }

    public static function rotaPublica(string $slug): string
    {
        return route(self::meta($slug)['rota_publica']);
    }

    public static function versao(string $slug): string
    {
        return (string) config(self::meta($slug)['config_versao']);
    }

    public static function vigenteDesde(string $slug): ?CarbonImmutable
    {
        $data = config(self::meta($slug)['config_vigencia']);

        if (! $data) {
            return null;
        }

        try {
            return CarbonImmutable::parse($data);
        } catch (\Throwable) {
            // Data mal configurada não pode derrubar o leitor — o texto é o que importa.
            return null;
        }
    }

    /**
     * O que mudou na versão vigente — bullets exibidos no interstitial de re-aceite.
     *
     * @return array<int, string>
     */
    public static function novidades(string $slug): array
    {
        return array_values(array_filter((array) config(self::meta($slug)['config_novidades'], [])));
    }

    public static function colunaVersao(string $slug): string
    {
        return self::meta($slug)['coluna_versao'];
    }

    public static function tipoConsent(string $slug): string
    {
        return self::meta($slug)['tipo_consent'];
    }

    /** Versão aceita pelo titular (null = nunca aceitou). */
    public static function versaoAceita(User $user, string $slug): ?string
    {
        return $user->{self::colunaVersao($slug)};
    }

    public static function emDia(User $user, string $slug): bool
    {
        return self::versaoAceita($user, $slug) === self::versao($slug);
    }

    /**
     * Documentos cuja versão vigente o titular ainda não aceitou.
     *
     * @return array<int, string>
     */
    public static function desatualizados(User $user): array
    {
        return array_values(array_filter(
            self::slugs(),
            fn (string $slug) => ! self::emDia($user, $slug),
        ));
    }
}
